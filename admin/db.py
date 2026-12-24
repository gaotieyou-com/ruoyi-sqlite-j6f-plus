# -*- coding: utf-8 -*-
"""SQLite 数据库初始化与连接管理（仅依赖 Python 标准库）"""
import os, json, sqlite3, hashlib, secrets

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
}

# 关系表（无自增 id）
RELATION_TABLES = {"admin_struct", "admin_role", "role_menu"}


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
    finally:
        conn.close()


def relation_table(mod):
    return mod in RELATION_TABLES


def table_columns(conn, tname):
    return [r[1] for r in conn.execute(f'PRAGMA table_info("{tname}")').fetchall()]


if __name__ == "__main__":
    init_db(force=True)
    print("SQLite initialized:", DB_PATH)
