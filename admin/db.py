# -*- coding: utf-8 -*-
"""SQLite 数据库初始化与连接管理（仅依赖 Python 标准库）"""
import os, json, sqlite3, hashlib, secrets, time

BASE_DIR = os.path.dirname(os.path.abspath(__file__))
DB_PATH = os.path.join(BASE_DIR, "data", "ruoyi.db")
SEED_PATH = os.path.join(BASE_DIR, "seed.json")

# 模块名 -> 表名
TABLES = {
    "config": "sys_config",
    "dict": "sys_dict",
    "dict_data": "sys_dict_data",
    "redtype": "sys_redtype",
    "adposition": "sys_adposition",
    "notice": "sys_notice",
    "adlist": "sys_adlist",
    "admin": "sys_admin",
    "role": "sys_role",
    "struct": "sys_struct",
    "menu": "sys_menu",
    "loginlog": "sys_loginlog",
    "weblist": "sys_weblist",
    "webad": "sys_webad",
    "website": "sys_website",
    "webcat": "sys_webcat",
    "webpos": "sys_webpos",
    "wall": "sys_wall",
    "wallprize": "sys_wallprize",
    "wallusers": "sys_wallusers",
    "admin_struct": "sys_admin_struct",
    "admin_role": "sys_admin_role",
    "role_menu": "sys_role_menu",
    "mp_image": "mp_image",
    "mp_guide": "mp_guide",
    "mp_apilog": "mp_apilog",
}

MP_DEFAULTS_PATH = os.path.join(BASE_DIR, "mp_defaults.json")
UPLOAD_DIR = os.path.join(BASE_DIR, "uploads")
DATA_DIR = os.path.join(BASE_DIR, "data")

# 关系表（无自增 id）
RELATION_TABLES = {"admin_struct", "admin_role", "role_menu"}
MP_TABLES = {"mp_dataset", "mp_dataset_row", "mp_image", "mp_guide", "mp_apilog"}


def hash_password(password, salt=None):
    salt = salt or secrets.token_hex(8)
    h = hashlib.sha256((salt + ":" + password).encode("utf-8")).hexdigest()
    return f"{salt}${h}"


def verify_password(password, stored):
    if not stored:
        return False
    if "$" not in stored:
        return stored == hashlib.sha256(password.encode("utf-8")).hexdigest()
    salt, h = stored.split("$", 1)
    return secrets.compare_digest(hashlib.sha256((salt + ":" + password).encode("utf-8")).hexdigest(), h)


def connect():
    conn = sqlite3.connect(DB_PATH, timeout=15)
    conn.row_factory = sqlite3.Row
    conn.execute("PRAGMA foreign_keys = OFF")
    return conn


def _create_table(conn, name, columns, relation=False):
    if relation:
        cols = ", ".join(f'"{c}" TEXT NOT NULL DEFAULT ""' for c in columns)
        conn.execute(f'CREATE TABLE IF NOT EXISTS "{name}" ({cols})')
    else:
        cols = ", ".join(f'"{c}" TEXT NOT NULL DEFAULT ""' for c in columns if c != "id")
        conn.execute(f'CREATE TABLE IF NOT EXISTS "{name}" ("id" INTEGER PRIMARY KEY AUTOINCREMENT, {cols})')


def init_db(force=False):
    os.makedirs(os.path.dirname(DB_PATH), exist_ok=True)
    seed = json.load(open(SEED_PATH, encoding="utf-8"))
    conn = connect()
    try:
        if force:
            for (tname,) in conn.execute("SELECT name FROM sqlite_master WHERE type='table' AND name NOT LIKE 'sqlite_%'").fetchall():
                conn.execute(f'DROP TABLE IF EXISTS "{tname}"')
            conn.commit()
        for mod, tname in TABLES.items():
            if mod in MP_TABLES:
                continue
            rows = seed.get(mod, []) or []
            cols = []
            for r in rows:
                for k in r.keys():
                    if k not in cols and k != "id":
                        cols.append(k)
            if mod == "admin" and "password" not in cols:
                cols.append("password")
            if not cols and not relation_table(mod):
                cols = ["name", "status", "note", "create_time", "update_time"]
            _create_table(conn, tname, cols, relation_table(mod))

        # 检查是否需要导入种子数据
        cnt = conn.execute('SELECT COUNT(*) FROM "sys_admin"').fetchone()[0]
        if cnt == 0:
            for mod, tname in TABLES.items():
                if mod in MP_TABLES:
                    continue
                rows = seed.get(mod, []) or []
                for r in rows:
                    r = dict(r)
                    if mod == "admin":
                        pwd = "123456" if r.get("username") == "ceshi" else "admin123"
                        r["password"] = hash_password(pwd)
                    keys = [k for k in r.keys() if k != "id" or not relation_table(mod)]
                    if relation_table(mod):
                        keys = list(r.keys())
                    cols_sql = ", ".join(f'"{k}"' for k in keys)
                    ph = ", ".join("?" for _ in keys)
                    conn.execute(f'INSERT INTO "{tname}" ({cols_sql}) VALUES ({ph})',
                                 [str(r.get(k, "")) if r.get(k) is not None else "" for k in keys])
            conn.commit()
        ensure_mp_schema(conn)
        ensure_mp_menus(conn)
        mp_seed_defaults(conn)
    finally:
        conn.close()


MP_SCHEMA = {
    "mp_dataset": ['code', 'name', 'description', 'fields_json', 'row_count', 'status', 'resource_type', 'owner', 'create_time', 'update_time'],
    "mp_dataset_row": ['dataset_id', 'sort', 'data_json', 'create_time', 'update_time'],
    "mp_image": ['name', 'group_name', 'path', 'url', 'ext', 'size', 'owner', 'create_time'],
    "mp_guide": ['category', 'title', 'summary', 'content', 'sort', 'status', 'create_time', 'update_time'],
    "mp_apilog": ['code', 'query', 'ip', 'status', 'create_time'],
    # 唯一新增业务配置表：账号套餐与到期时间表（共用现有 SQLite 数据库，不再按项目分库）
    "mp_account_plan": ['username', 'plan_name', 'max_datasets', 'max_rows', 'max_images',
                        'expire_time', 'status', 'remark', 'create_time', 'update_time'],
}


def ensure_mp_schema(conn):
    for tname, cols in MP_SCHEMA.items():
        _create_table(conn, tname, cols, False)
        have = set(table_columns(conn, tname))
        for c in cols:
            if c not in have:
                conn.execute(f'ALTER TABLE "{tname}" ADD COLUMN "{c}" TEXT NOT NULL DEFAULT ""')
    conn.execute('CREATE UNIQUE INDEX IF NOT EXISTS "idx_mp_dataset_code" ON "mp_dataset" ("code")')
    conn.execute('CREATE INDEX IF NOT EXISTS "idx_mp_dataset_row_ds" ON "mp_dataset_row" ("dataset_id")')
    conn.execute('CREATE UNIQUE INDEX IF NOT EXISTS "idx_mp_plan_username" ON "mp_account_plan" ("username")')
    conn.commit()
    import mp_extra
    mp_extra.ensure_schema(conn)


def mp_defaults():
    if os.path.isfile(MP_DEFAULTS_PATH):
        try:
            with open(MP_DEFAULTS_PATH, encoding="utf-8") as f:
                return json.load(f)
        except Exception:
            pass
    return {"guides": [], "menus": [], "demo_images": [], "demo_dataset": {}}


def ensure_mp_menus(conn):
    now = time.strftime("%Y-%m-%d %H:%M:%S")
    defaults = mp_defaults()
    for m in defaults.get("menus", []):
        exists = conn.execute('SELECT id FROM sys_menu WHERE id=?', (m["id"],)).fetchone()
        if not exists:
            conn.execute(
                'INSERT INTO sys_menu (id,name,parent_id,listsort,url,target,type,status,is_refresh,perms,icon,create_time,update_time,note) '
                'VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?)',
                (m["id"], m["name"], m["parent_id"], m["listsort"], m["url"], "0", m["type"], "1", "0",
                 m["perms"], m["icon"], now, now, m["note"]))
        role_ids = ("1",) if m.get("admin_only") else ("1", "2")
        for rid in role_ids:
            if not conn.execute('SELECT menu_id FROM sys_role_menu WHERE role_id=? AND menu_id=?', (rid, m["id"])).fetchone():
                conn.execute('INSERT INTO sys_role_menu (role_id,menu_id) VALUES (?,?)', (rid, m["id"]))
    conn.commit()
    import mp_extra
    # 清理已下线的「文字接口配置」菜单 201 与按钮权限 20101（含旧库残留）
    for mid in ("201", "20101"):
        conn.execute("DELETE FROM sys_role_menu WHERE menu_id=?", (mid,))
        conn.execute("DELETE FROM sys_menu WHERE id=?", (mid,))
    conn.commit()
    for mid, ordv in (("202", "1"), ("203", "2"), ("204", "3"), ("206", "4"), ("207", "5"), ("205", "6")):
        conn.execute("UPDATE sys_menu SET listsort=? WHERE id=? AND listsort<>?", (ordv, mid, ordv))
    conn.commit()
    mp_extra.ensure_menus(conn)
    mp_extra.ensure_schema(conn)


def mp_seed_defaults(conn):
    now = time.strftime("%Y-%m-%d %H:%M:%S")
    if conn.execute("SELECT id FROM sys_config WHERE type = 'mp_seeded' LIMIT 1").fetchone():
        return
    defaults = mp_defaults()
    for i, g in enumerate(defaults.get("guides", [])):
        conn.execute(
            'INSERT INTO mp_guide (category,title,summary,content,sort,status,create_time,update_time) VALUES (?,?,?,?,?,?,?,?)',
            (g.get("category", "备案流程"), g["title"], g.get("summary", ""), g.get("content", ""),
             str(i), "1", now, now))
    ds = defaults.get("demo_dataset", {})
    if ds.get("code"):
        conn.execute(
            'INSERT INTO mp_dataset (code,name,description,fields_json,row_count,status,create_time,update_time) VALUES (?,?,?,?,?,?,?,?)',
            (ds["code"], ds["name"], ds.get("description", ""), json.dumps(ds.get("fields", []), ensure_ascii=False),
             str(len(ds.get("rows", []))), "1", now, now))
        dsid = conn.execute('SELECT id FROM mp_dataset WHERE code=?', (ds["code"],)).fetchone()[0]
        for i, row in enumerate(ds.get("rows", [])):
            conn.execute(
                'INSERT INTO mp_dataset_row (dataset_id,sort,data_json,create_time,update_time) VALUES (?,?,?,?,?)',
                (str(dsid), str(i + 1), json.dumps(row, ensure_ascii=False), now, now))
    os.makedirs(os.path.join(UPLOAD_DIR, "demo"), exist_ok=True)
    for im in defaults.get("demo_images", []):
        src = os.path.join(BASE_DIR, "static", "images", im["file"])
        if not os.path.isfile(src):
            continue
        dst = os.path.join(UPLOAD_DIR, "demo", im["file"])
        if not os.path.isfile(dst):
            with open(src, "rb") as f1, open(dst, "wb") as f2:
                f2.write(f1.read())
        conn.execute(
            'INSERT INTO mp_image (name,group_name,path,url,ext,size,create_time) VALUES (?,?,?,?,?,?,?)',
            (im["name"], "demo", "uploads/demo/" + im["file"], "/uploads/demo/" + im["file"],
             im["file"].rsplit(".", 1)[-1].lower(), str(os.path.getsize(dst)), now))
    conn.execute(
        "INSERT INTO sys_config (title,type,style,is_sys,groups,value,extra,note,listsort,create_time,update_time) "
        "VALUES ('小程序初始化标记','mp_seeded','text','1','','1','','','0',?,?)", (now, now))
    conn.commit()


def relation_table(mod):
    return mod in RELATION_TABLES


def table_columns(conn, tname):
    return [r[1] for r in conn.execute(f'PRAGMA table_info("{tname}")').fetchall()]


if __name__ == "__main__":
    init_db(force=True)
    print("SQLite initialized:", DB_PATH)
