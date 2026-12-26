# -*- coding: utf-8 -*-
"""
固定根域名版扩展模块（Python 本地预览同功能实现）
- 固定 BASE_URL：http://127.0.0.1
- 三类根路径：/api/{code}、/uploads/{随机哈希文件名}、/data/{表名}.json
- 预留视频接口：/api/video、/api/video/{code}
- 仅共用现有 SQLite 数据库与后端，不做“一项目一库 + 子路径多库分发”
- 唯一新增控制表：mp_account_plan（账号套餐与到期时间表）
"""
import io
import json
import math
import os
import re
import time
import zipfile
import secrets
import urllib.parse

import db

PUBLIC_BASE = os.environ.get("J6F_BASE_URL", "http://127.0.0.1").rstrip("/")
RESERVED_CODES = ("video", "images", "manifest", "guide", "feedback")
PLAN_TABLE = "mp_account_plan"
FB_TABLE = "mp_feedback"
FB_CFG_TABLE = "mp_feedback_config"


# ---------------------------------------------------------------- 基础工具

def public_base():
    return PUBLIC_BASE.rstrip("/")


def templates():
    fp = os.path.join(db.BASE_DIR, "mp_doc_templates.json")
    with io.open(fp, encoding="utf-8") as f:
        return json.load(f)


def sdk_js_source():
    fp = os.path.join(db.BASE_DIR, "static", "api.js")
    if os.path.isfile(fp):
        with io.open(fp, encoding="utf-8") as f:
            return f.read()
    root_fp = os.path.join(os.path.dirname(db.BASE_DIR), "api.js")
    with io.open(root_fp, encoding="utf-8") as f:
        return f.read()


def safe_int(v, default=0):
    try:
        return int(str(v).strip())
    except Exception:
        return default


def clean_expire(v):
    s = str(v or "").strip().replace("T", " ")
    if not s:
        return ""
    if re.match(r"^\d{4}-\d{2}-\d{2}$", s):
        s += " 23:59:59"
    elif re.match(r"^\d{4}-\d{2}-\d{2} \d{2}:\d{2}$", s):
        s += ":00"
    if not re.match(r"^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}$", s):
        return None
    try:
        time.strptime(s, "%Y-%m-%d %H:%M:%S")
        return s
    except ValueError:
        return None


def normalize_image_path(path_or_url):
    p = str(path_or_url or "").strip()
    p = re.sub(r"^https?://[^/]+/", "", p, flags=re.I)
    p = p.lstrip("/")
    if p.startswith("admin/"):
        p = p[6:]
    if not p.startswith("uploads/"):
        p = "uploads/" + p
    return p


def image_public_url(row):
    path = row["path"] if isinstance(row, dict) or hasattr(row, "keys") else ""
    if not path and hasattr(row, "keys"):
        path = row["url"]
    return public_base() + "/" + normalize_image_path(path)


def image_preview_url(row):
    return "/" + normalize_image_path(row["path"] or row["url"])


def sync_orphan_images(conn):
    """扫描 uploads 目录，把磁盘有文件但 mp_image 缺记录的图片补录进 SQLite（返回补录数量）。"""
    upload_dir = getattr(db, "UPLOAD_DIR", os.path.join(os.path.dirname(os.path.abspath(__file__)), "uploads"))
    if not os.path.isdir(upload_dir):
        return 0
    known = set()
    for r in conn.execute("SELECT path, url FROM mp_image").fetchall():
        rel = str(r[0] or r[1] or "").strip().replace("\\", "/")
        rel = re.sub(r"^https?://[^/]+/", "", rel)
        rel = rel.lstrip("/")
        if rel.startswith("admin/"):
            rel = rel[6:]
        if not rel.startswith("uploads/"):
            rel = "uploads/" + rel
        known.add(rel.lower())
    dirs = [upload_dir]
    for name in sorted(os.listdir(upload_dir)):
        full = os.path.join(upload_dir, name)
        if os.path.isdir(full) and not os.path.islink(full) and not name.startswith("."):
            dirs.append(full)
    allowed = {".jpg", ".jpeg", ".png", ".gif", ".webp"}
    added = 0
    for d in dirs:
        for fn in sorted(os.listdir(d)):
            if fn.startswith("."):
                continue
            full = os.path.join(d, fn)
            if not os.path.isfile(full) or os.path.islink(full):
                continue
            ext = os.path.splitext(fn)[1].lower()
            if ext not in allowed:
                continue
            rel = "uploads/" + os.path.relpath(full, upload_dir).replace("\\", "/").lstrip("/")
            rel = re.sub(r"/+", "/", rel)
            if rel.lower() in known:
                continue
            if conn.execute("SELECT id FROM mp_image WHERE path=? LIMIT 1", (rel,)).fetchone():
                known.add(rel.lower())
                continue
            try:
                st = os.stat(full)
                ts = time.strftime("%Y-%m-%d %H:%M:%S", time.localtime(st.st_mtime))
                conn.execute("INSERT INTO mp_image (name,group_name,path,url,ext,size,owner,create_time) VALUES (?,?,?,?,?,?,?,?)",
                             (os.path.splitext(fn)[0], "default", rel, public_base() + "/" + rel,
                              ext.lstrip("."), str(st.st_size), "", ts))
                conn.commit()
                known.add(rel.lower())
                added += 1
            except Exception:
                conn.rollback()
    return added


def image_public_dict(row):
    d = dict(row)
    d["preview_url"] = image_preview_url(d)
    d["url"] = image_public_url(d)
    return d


# ---------------------------------------------------------------- 数据库结构升级

def ensure_schema(conn):
    conn.execute(
        'CREATE TABLE IF NOT EXISTS "mp_account_plan" ('
        '"id" INTEGER PRIMARY KEY AUTOINCREMENT, '
        '"username" TEXT NOT NULL DEFAULT \'\', '
        '"plan_name" TEXT NOT NULL DEFAULT \'\', '
        '"max_datasets" TEXT NOT NULL DEFAULT \'0\', '
        '"max_rows" TEXT NOT NULL DEFAULT \'0\', '
        '"max_images" TEXT NOT NULL DEFAULT \'0\', '
        '"expire_time" TEXT NOT NULL DEFAULT \'\', '
        '"status" TEXT NOT NULL DEFAULT \'1\', '
        '"remark" TEXT NOT NULL DEFAULT \'\', '
        '"create_time" TEXT NOT NULL DEFAULT \'\', '
        '"update_time" TEXT NOT NULL DEFAULT \'\')'
    )
    for tname, col, default_val in (
        ("mp_dataset", "resource_type", "table"),
        ("mp_dataset", "owner", ""),
        ("mp_image", "owner", ""),
    ):
        have = db.table_columns(conn, tname)
        if col not in have:
            conn.execute(f'ALTER TABLE "{tname}" ADD COLUMN "{col}" TEXT NOT NULL DEFAULT \'{default_val}\'')
    conn.execute("UPDATE mp_dataset SET resource_type='table' WHERE resource_type IS NULL OR resource_type=''")
    conn.execute('CREATE UNIQUE INDEX IF NOT EXISTS "idx_mp_plan_username" ON "mp_account_plan" ("username")')
    conn.execute(
        'CREATE TABLE IF NOT EXISTS "mp_feedback_config" ('
        '"id" INTEGER PRIMARY KEY AUTOINCREMENT, '
        '"slug" TEXT NOT NULL DEFAULT \'feedback\', '
        '"title" TEXT NOT NULL DEFAULT \'意见反馈\', '
        '"preset" TEXT NOT NULL DEFAULT \'feedback\', '
        '"notice" TEXT NOT NULL DEFAULT \'\', '
        '"allow_guest" TEXT NOT NULL DEFAULT \'1\', '
        '"need_audit" TEXT NOT NULL DEFAULT \'1\', '
        '"show_public" TEXT NOT NULL DEFAULT \'1\', '
        '"allow_image" TEXT NOT NULL DEFAULT \'1\', '
        '"status" TEXT NOT NULL DEFAULT \'1\', '
        '"create_time" TEXT NOT NULL DEFAULT \'\', '
        '"update_time" TEXT NOT NULL DEFAULT \'\')'
    )
    conn.execute(
        'CREATE TABLE IF NOT EXISTS "mp_feedback" ('
        '"id" INTEGER PRIMARY KEY AUTOINCREMENT, '
        '"slug" TEXT NOT NULL DEFAULT \'feedback\', '
        '"category" TEXT NOT NULL DEFAULT \'\', '
        '"nickname" TEXT NOT NULL DEFAULT \'\', '
        '"contact" TEXT NOT NULL DEFAULT \'\', '
        '"openid" TEXT NOT NULL DEFAULT \'\', '
        '"content" TEXT NOT NULL DEFAULT \'\', '
        '"images" TEXT NOT NULL DEFAULT \'[]\', '
        '"reply" TEXT NOT NULL DEFAULT \'\', '
        '"reply_by" TEXT NOT NULL DEFAULT \'\', '
        '"reply_time" TEXT NOT NULL DEFAULT \'\', '
        '"status" TEXT NOT NULL DEFAULT \'0\', '
        '"ip" TEXT NOT NULL DEFAULT \'\', '
        '"owner" TEXT NOT NULL DEFAULT \'\', '
        '"create_time" TEXT NOT NULL DEFAULT \'\', '
        '"update_time" TEXT NOT NULL DEFAULT \'\')'
    )
    conn.execute('CREATE INDEX IF NOT EXISTS "idx_mp_feedback_status" ON "mp_feedback" ("status", "id")')
    conn.execute('CREATE INDEX IF NOT EXISTS "idx_mp_feedback_ip" ON "mp_feedback" ("ip", "id")')
    _now_fb = time.strftime("%Y-%m-%d %H:%M:%S")
    if not conn.execute('SELECT id FROM "mp_feedback_config" WHERE id=1').fetchone():
        conn.execute(
            'INSERT INTO "mp_feedback_config" (id,slug,title,preset,notice,allow_guest,need_audit,show_public,allow_image,status,create_time,update_time) '
            'VALUES (1,?,?,?,?,?,?,?,?,?,?,?)',
            ("feedback", "意见反馈", "feedback", "感谢您的宝贵意见，我们会尽快查看并回复！", "1", "1", "1", "1", "1", _now_fb, _now_fb)
        )
    # 已存在老库时同步更新第6篇接口调用教程为根域名口径
    conn.execute("UPDATE mp_guide SET summary=?, content=?, update_time=? "
                 "WHERE title LIKE '六、%' AND content LIKE '%api.php?r=%'",
                 ("固定根域名 http://127.0.0.1，根路径读取静态 JSON、图片和公开接口，支持 api.js 与一键下载接口包。",
                  "【固定根地址】\n前端 BASE_URL 只填：http://127.0.0.1\n"
                  "· 表格静态 JSON：http://127.0.0.1/data/{表名}.json（原样返回 JSON 内容）\n"
                  "· 图片：http://127.0.0.1/uploads/xxx.jpg\n"
                  "· 公开接口：http://127.0.0.1/api/images、/api/feedback、/api/guide\n"
                  "· 预留视频接口：http://127.0.0.1/api/video\n\n"
                  "【返回格式说明】\n静态 JSON（/data/*.json）原样返回文件内容（数组或对象）；系统公开接口返回 { code: 0, msg: \"ok\", data: {} } 包装。\n\n"
                  "【后台一键接入】\n进入后台「接口清单生成」页面，可一键下载接口文档(.md)、下载 api.js 或完整 ZIP 接入包，"
                  "并复制面向 WorkBuddy、豆包工作、千问办公 的专用 AI 提示词，让 AI 自动把接口融入小程序项目。\n\n"
                  "【wx.request 示例】\nwx.request({ url: 'http://127.0.0.1/data/demo.json',\n"
                  "  success(res) { console.log(res.data); } });\n\n"
                  "【合法域名】\nrequest 合法域名与 downloadFile 合法域名均配置 http://127.0.0.1。",
                  time.strftime("%Y-%m-%d %H:%M:%S")))
    conn.commit()


def ensure_menus(conn):
    now = time.strftime("%Y-%m-%d %H:%M:%S")
    fb_cfg = feedback_config(conn)
    rows = [
        ("205", "200", "账号套餐与到期", "C", "/admin/mp_plan/index", "mp:plan:index", "fa fa-calendar-check-o", "6", "共用数据库下的账号额度与有效期控制"),
        ("20501", "205", "套餐编辑与续期", "F", "", "mp:plan:edit", "", "1", ""),
        ("206", "200", fb_cfg["title"], "C", "/admin/mp_feedback/index", "mp:feedback:index", "fa fa-commenting-o", "5", "自定义名称的意见反馈/留言板栏目"),
        ("20601", "206", "反馈回复与审核", "F", "", "mp:feedback:edit", "", "1", ""),
        ("20602", "206", "反馈删除", "F", "", "mp:feedback:delete", "", "2", ""),
        ("207", "200", "一键下载", "C", "/admin/mp_download/index", "mp:download:index", "fa fa-download", "5", "按分类一键打包下载接口清单、静态JSON、图片素材、意见反馈"),
    ]
    for r in rows:
        if not conn.execute("SELECT id FROM sys_menu WHERE id=?", (r[0],)).fetchone():
            conn.execute('INSERT INTO sys_menu (id,parent_id,name,type,url,perms,icon,listsort,note,create_time,update_time) '
                         'VALUES (?,?,?,?,?,?,?,?,?,?,?)', r + (now, now))
        role_ids = ("1",) if r[0] in ("205", "20501") else ("1", "2")
        for rid in role_ids:
            if not conn.execute("SELECT menu_id FROM sys_role_menu WHERE role_id=? AND menu_id=?", (rid, r[0])).fetchone():
                conn.execute("INSERT INTO sys_role_menu (role_id,menu_id) VALUES (?,?)", (rid, r[0]))
    conn.execute("UPDATE sys_menu SET name=?, update_time=? WHERE id='206'", (fb_cfg["title"], now))
    conn.execute("UPDATE sys_menu SET name=? WHERE id='203' AND name<>?", ("静态 JSON", "静态 JSON"))
    conn.commit()




# ---------------------------------------------------------------- 静态 JSON 上传与管理

STATIC_JSON_SYS_KEYS = ("api_list", "api_manifest")


def _static_key(raw_name):
    name = str(raw_name or "").strip().lower()
    if name.endswith(".json"):
        name = name[:-5]
    if not re.match(r"^[a-z0-9][a-z0-9_-]{0,63}$", name):
        return None
    return name


def _static_root():
    import mp_api
    return os.path.abspath(mp_api.DATA_DIR)


def list_static_files(conn):
    root = _static_root()
    base = public_base()
    ds_map = {}
    try:
        for r in conn.execute("SELECT code, name FROM mp_dataset").fetchall():
            ds_map[str(r["code"]).lower()] = r["name"]
    except Exception:
        pass
    out = []
    if os.path.isdir(root):
        for fn in sorted(os.listdir(root)):
            if not fn.lower().endswith(".json"):
                continue
            key = _static_key(fn)
            if not key or key in STATIC_JSON_SYS_KEYS:
                continue
            fp = os.path.normpath(os.path.join(root, key + ".json"))
            if not fp.startswith(root + os.sep) or not os.path.isfile(fp):
                continue
            st = os.stat(fp)
            is_ds = key in ds_map
            out.append({
                "name": key + ".json", "key": key, "size": st.st_size,
                "size_text": (f"{st.st_size/1024:.1f} KB" if st.st_size >= 1024 else f"{st.st_size} B"),
                "update_time": time.strftime("%Y-%m-%d %H:%M:%S", time.localtime(st.st_mtime)),
                "url": f"{base}/data/{key}.json",
                "kind": "dataset" if is_ds else "upload",
                "dataset_name": ds_map.get(key, ""),
            })
    out.sort(key=lambda x: (x["kind"] != "upload", x["name"]))
    return out


def static_extra_files_md(conn):
    files = [f for f in list_static_files(conn) if f["kind"] == "upload"]
    base = public_base()
    lines = ["", "#### 直接上传的静态 JSON 文件（原样返回文件内容，无需登录）"]
    if not files:
        lines.append("- 当前暂无直接上传的静态 JSON 文件（可在后台「静态 JSON」页面上传 `.json` 文件）。")
    else:
        for f in files:
            lines.append(f"- `{f['name']}`（{f['size_text']}）：`GET {f['url']}`")
    lines.append("- 注意：上传的静态 JSON 返回的是文件原始内容（可能是数组 `[...]` 或自定义对象，不一定带 `code:0` 包装），小程序端请直接用 `wx.request({ url: '" + base + "/data/文件名.json' })` 读取 `res.data`，或用 `api.js` 的 `getApi` 以外的原生请求读取。")
    lines.append("- 系统清单也可直接读取：`" + base + "/data/api_list.json` 与 `" + base + "/data/api_manifest.json`。")
    lines.append("")
    return "\n".join(lines)


def handle_static_admin_get(handler, r, qs, sess, conn):
    import mp_api
    if not mp_api.require_perm(handler, conn, sess, "mp:static:index"):
        return True
    want_name = qval(qs, "name", "").strip()
    if want_name:
        key = _static_key(want_name)
        root = _static_root()
        fp = os.path.normpath(os.path.join(root, (key or "") + ".json"))
        if not key or not fp.startswith(root + os.sep) or not os.path.isfile(fp):
            handler._err("文件不存在或名称不合法", 404)
            return True
        with open(fp, "r", encoding="utf-8") as f:
            text = f.read()
        if len(text.encode("utf-8")) > 2 * 1024 * 1024:
            handler._err("文件超过 2MB，请直接下载后查看", 413)
            return True
        handler._ok(name=key + ".json", content=text)
        return True
    handler._ok(rows=list_static_files(conn), my_plan=plan_status(conn, sess.get("user")), base_url=public_base())
    return True



EXCEL_MAX_FILE_BYTES = 5 * 1024 * 1024
EXCEL_MAX_ROWS = 20000
EXCEL_MAX_COLS = 100


def parse_excel_matrix(raw_bytes, filename):
    """把上传的 xlsx / csv / tsv 解析成二维数组 matrix（只读解析，不写库）。"""
    import csv as _csv
    import mp_api
    name = str(filename or "").strip()
    ext = os.path.splitext(name)[1].lower().lstrip(".")
    if ext not in ("xlsx", "csv", "tsv"):
        raise ValueError("仅支持 .xlsx、.csv、.tsv 格式；旧版 .xls 请先在 Excel/WPS 中另存为 .xlsx")
    if not raw_bytes:
        raise ValueError("上传的文件内容为空")
    if len(raw_bytes) > EXCEL_MAX_FILE_BYTES:
        raise ValueError("Excel 文件不能超过 5MB")
    if ext == "xlsx":
        raw_lines = mp_api.parse_xlsx(raw_bytes)
        lines = [[("" if c is None else str(c).strip()) for c in row] for row in raw_lines]
    else:
        try:
            text = raw_bytes.decode("utf-8-sig")
        except UnicodeDecodeError:
            text = raw_bytes.decode("gbk", "replace")
        text = text.replace("\r\n", "\n").replace("\r", "\n")
        first_line = text.split("\n", 1)[0]
        if ext == "tsv" or first_line.count("\t") > first_line.count(","):
            delim = "\t"
        elif first_line.count(";") > first_line.count(","):
            delim = ";"
        else:
            delim = ","
        reader = _csv.reader(io.StringIO(text), delimiter=delim)
        lines = [[str(c or "").strip() for c in row] for row in reader]
    lines = [r for r in lines if any(str(c).strip() for c in r)]
    if not lines:
        raise ValueError("表格里没有可转换的数据行")
    truncated = False
    if len(lines) > EXCEL_MAX_ROWS:
        lines = lines[:EXCEL_MAX_ROWS]
        truncated = True
    ncols = min(EXCEL_MAX_COLS, max(len(r) for r in lines))
    matrix = []
    for r in lines:
        row = [("" if i >= len(r) else str(r[i])) for i in range(ncols)]
        matrix.append(row)
    return matrix, truncated


def handle_static_admin_post(handler, r, body, sess, conn):
    import mp_api
    body = body or {}
    if not mp_api.require_perm(handler, conn, sess, "mp:static:index"):
        return True
    if r in ("mp/static/upload", "mp/static/delete_file"):
        ok_q, msg_q = check_write_permission(conn, sess.get("user"), "active")
        if not ok_q:
            handler._err(msg_q, 403)
            return True
    root = _static_root()
    os.makedirs(root, exist_ok=True)

    if r == "mp/static/excel_parse":
        import base64, binascii
        if not mp_api.require_perm(handler, conn, sess, "mp:static:index"):
            return True
        b64 = str(body.get("file_base64") or body.get("base64") or "")
        if "," in b64[:128] and b64[:5] == "data:":
            b64 = b64.split(",", 1)[1]
        try:
            raw_bytes = base64.b64decode(b64, validate=False)
        except (binascii.Error, ValueError):
            handler._err("文件编码解析失败，请重新选择文件", 400)
            return True
        fname = str(body.get("filename") or body.get("name") or "data.xlsx")
        try:
            matrix, truncated = parse_excel_matrix(raw_bytes, fname)
        except Exception as e:
            handler._err(str(e) or "Excel 解析失败", 400)
            return True
        handler._ok(matrix=matrix, rows_count=len(matrix), cols_count=len(matrix[0]) if matrix else 0,
                    truncated=truncated, msg="解析成功，可在线预览并生成 JSON")
        return True
    if r == "mp/static/upload":
        key = _static_key(body.get("name") or body.get("filename"))
        if not key:
            handler._err("文件名只能包含小写字母、数字、下划线、短横线，且以字母或数字开头（会自动转为小写并补 .json）")
            return True
        if key in STATIC_JSON_SYS_KEYS:
            handler._err("api_list 和 api_manifest 是系统清单保留文件名，请换一个文件名")
            return True
        raw_content = body.get("content")
        if raw_content is None and "data" in body:
            raw_content = body.get("data")
        if isinstance(raw_content, (dict, list)):
            parsed = raw_content
        elif isinstance(raw_content, str):
            if not raw_content.strip():
                handler._err("JSON 内容不能为空")
                return True
            if len(raw_content.encode("utf-8")) > 5 * 1024 * 1024:
                handler._err("单个 JSON 文件不能超过 5MB")
                return True
            try:
                parsed = json.loads(raw_content)
            except Exception as e:
                handler._err("JSON 格式不合法：" + str(e))
                return True
        else:
            handler._err("请提供 JSON 内容（对象 {} 或数组 []）")
            return True
        if not isinstance(parsed, (dict, list)):
            handler._err("JSON 根节点需为对象 {} 或数组 []，不支持纯数字/纯字符串/布尔值")
            return True
        fp = os.path.normpath(os.path.join(root, key + ".json"))
        if not fp.startswith(root + os.sep):
            handler._err("文件名不合法")
            return True
        overwrite = body.get("overwrite")
        ow = overwrite is True or str(overwrite).lower() in ("1", "true", "yes")
        if os.path.exists(fp) and not ow:
            handler._err("同名文件 " + key + ".json 已存在，是否覆盖？", 409)
            return True
        text = json.dumps(parsed, ensure_ascii=False, indent=2)
        with open(fp, "w", encoding="utf-8", newline="") as f:
            f.write(text)
        url = public_base() + "/data/" + key + ".json"
        handler._ok(msg="已保存 " + key + ".json（公网地址：" + url + "）", name=key + ".json", url=url,
                    size=len(text.encode("utf-8")))
        return True

    if r == "mp/static/delete_file":
        raw_names = body.get("names")
        if isinstance(raw_names, str):
            raw_names = [raw_names]
        if not isinstance(raw_names, list) or not raw_names:
            single = body.get("name")
            raw_names = [single] if single else []
        keys = []
        for x in raw_names:
            k = _static_key(x)
            if not k or k in STATIC_JSON_SYS_KEYS:
                handler._err("包含不合法或系统保留的文件名：" + str(x))
                return True
            keys.append(k)
        deleted = 0
        for k in keys:
            fp = os.path.normpath(os.path.join(root, k + ".json"))
            if fp.startswith(root + os.sep) and os.path.isfile(fp):
                os.remove(fp)
                deleted += 1
        handler._ok(msg=f"已删除 {deleted} 个静态 JSON 文件")
        return True
    return False

# ---------------------------------------------------------------- 意见反馈 / 留言板

FB_SLUG_BAN = {"video", "images", "manifest", "guide", "mp", "login", "session", "captcha", "menu", "admin", "api"}


def feedback_config(conn):
    row = conn.execute(f'SELECT * FROM "{FB_CFG_TABLE}" WHERE id=1').fetchone()
    if not row:
        now = time.strftime("%Y-%m-%d %H:%M:%S")
        conn.execute(
            f'INSERT INTO "{FB_CFG_TABLE}" (id,slug,title,preset,notice,allow_guest,need_audit,show_public,allow_image,status,create_time,update_time) '
            'VALUES (1,?,?,?,?,?,?,?,?,?,?,?)',
            ("feedback", "意见反馈", "feedback", "感谢您的宝贵意见，我们会尽快查看并回复！", "1", "1", "1", "1", "1", now, now))
        conn.commit()
        row = conn.execute(f'SELECT * FROM "{FB_CFG_TABLE}" WHERE id=1').fetchone()
    return dict(row)


def feedback_menu_title(conn):
    try:
        return feedback_config(conn).get("title") or "意见反馈"
    except Exception:
        return "意见反馈"


def is_feedback_slug(code):
    code = str(code or "").strip().lower()
    if not code:
        return False
    if code == "feedback":
        return True
    # 只有确实配置了自定义 slug 且不等于内置保留词时才视为别名（不在此查询库，交由调用处传 slug）
    return False


def is_feedback_slug_db(conn, code):
    code = str(code or "").strip().lower()
    if code == "feedback":
        return True
    if not code or code in RESERVED_CODES or code in FB_SLUG_BAN:
        return False
    try:
        slug = str(feedback_config(conn).get("slug") or "").strip().lower()
        return bool(slug) and code == slug
    except Exception:
        return False


def _feedback_public_url(conn):
    return public_base() + "/api/feedback"


def _fb_images_decode(raw):
    if isinstance(raw, list):
        return [str(x) for x in raw][:6]
    try:
        v = json.loads(raw or "[]")
        return [str(x) for x in v][:6] if isinstance(v, list) else []
    except Exception:
        return []


def _feedback_public_row(r):
    nick = str(r["nickname"] or "").strip() or "热心网友"
    imgs = _fb_images_decode(r["images"])
    return {
        "id": int(r["id"]), "category": str(r["category"] or ""),
        "nickname": nick, "content": str(r["content"] or ""),
        "images": imgs, "reply": str(r["reply"] or ""),
        "reply_time": str(r["reply_time"] or ""), "create_time": str(r["create_time"] or ""),
    }


def feedback_public_get(handler, conn, qs):
    import mp_api
    cfg = feedback_config(conn)
    base = public_base()
    if str(cfg["status"]) != "1":
        mp_api.mp_err(handler, cfg["title"] + "暂未开放", 403)
        return True
    info = {
        "title": cfg["title"], "slug": cfg["slug"], "preset": cfg["preset"],
        "notice": cfg["notice"], "show_public": str(cfg["show_public"]) == "1",
        "allow_image": str(cfg["allow_image"]) == "1", "allow_guest": str(cfg["allow_guest"]) == "1",
    }
    want_cfg_only = qval(qs, "type") == "config" or qval(qs, "action") == "config"
    rows, total, page, limit = [], 0, 1, 20
    if not want_cfg_only and str(cfg["show_public"]) == "1":
        page = max(1, safe_int(qval(qs, "page", "1"), 1))
        limit = max(1, min(50, safe_int(qval(qs, "limit", "20"), 20)))
        total = int(conn.execute(f'SELECT COUNT(*) FROM "{FB_TABLE}" WHERE status=\'1\'').fetchone()[0])
        raw = conn.execute(f'SELECT * FROM "{FB_TABLE}" WHERE status=\'1\' ORDER BY id DESC LIMIT ? OFFSET ?',
                           (limit, (page - 1) * limit)).fetchall()
        rows = [_feedback_public_row(x) for x in raw]
    info.update({"total": total, "page": page, "limit": limit, "rows": rows})
    mp_api.mp_out(handler, info, 0, "ok", {"api": "api/feedback", "base": base})
    return True


def handle_feedback_public_post(handler, body, sess, conn):
    import mp_api
    cfg = feedback_config(conn)
    base = public_base()
    if str(cfg["status"]) != "1":
        mp_api.mp_err(handler, cfg["title"] + "已暂停接收提交", 403)
        return True
    body = body or {}
    content = str(body.get("content") or "").strip()
    if len(content) < 2 or len(content) > 1000:
        mp_api.mp_err(handler, "反馈内容长度需在 2~1000 字之间", 400)
        return True
    nickname = str(body.get("nickname") or "").strip()[:50]
    contact = str(body.get("contact") or body.get("phone") or "").strip()[:100]
    category = str(body.get("category") or body.get("type") or "").strip()[:30]
    openid = str(body.get("openid") or "").strip()[:64]
    if str(cfg["allow_guest"]) != "1" and not contact:
        mp_api.mp_err(handler, "请填写联系方式（微信/手机号），以便我们与您联系", 400)
        return True
    ip = handler.client_address[0] if getattr(handler, "client_address", None) else "127.0.0.1"
    # 防重复刷库：同 IP 60 秒内相同内容只接受一次
    dup = conn.execute(f'SELECT create_time FROM "{FB_TABLE}" WHERE ip=? AND content=? ORDER BY id DESC LIMIT 1',
                       (ip, content)).fetchone()
    if dup and dup["create_time"]:
        try:
            last_ts = time.mktime(time.strptime(dup["create_time"], "%Y-%m-%d %H:%M:%S"))
            if time.time() - last_ts < 60:
                mp_api.mp_err(handler, "相同内容已提交过了，请勿重复提交", 429)
                return True
        except Exception:
            pass
    images = []
    if str(cfg["allow_image"]) == "1":
        raw_img = body.get("images")
        cand = []
        if isinstance(raw_img, list):
            cand = raw_img
        elif isinstance(raw_img, str) and raw_img.strip():
            s = raw_img.strip()
            if s.startswith("["):
                try:
                    cand = json.loads(s)
                except Exception:
                    cand = [s]
            else:
                cand = s.split(",")
            if not isinstance(cand, list):
                cand = [s]
        for u in cand:
            u = str(u).strip()
            if u.startswith("https://") or u.startswith("http://") or u.startswith("/uploads/"):
                images.append(u)
            if len(images) >= 6:
                break
    now = time.strftime("%Y-%m-%d %H:%M:%S")
    st = "0" if str(cfg["need_audit"]) == "1" else "1"
    cur = conn.execute(
        f'INSERT INTO "{FB_TABLE}" (slug,category,nickname,contact,openid,content,images,reply,reply_by,reply_time,status,ip,owner,create_time,update_time) '
        'VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)',
        (cfg["slug"], category, nickname, contact, openid, content, json.dumps(images, ensure_ascii=False),
         "", "", "", st, ip, "", now, now))
    conn.commit()
    try:
        mp_api.mp_log(conn, "api/feedback", "POST submit", 0, ip)
    except Exception:
        pass
    msg = "提交成功，审核通过后将公开展示" if (st == "0" and str(cfg["show_public"]) == "1") else "提交成功，感谢您的反馈！"
    mp_api.mp_out(handler, {"id": int(cur.lastrowid), "status": st, "audit": st == "0"}, 0, msg,
                  {"api": "api/feedback", "base": base})
    return True


def _fb_ids_list(body):
    raw = body.get("ids")
    if raw is None:
        raw = body.get("id")
    if isinstance(raw, list):
        vals = raw
    else:
        vals = str(raw or "").split(",")
    out = []
    for v in vals:
        s = str(v).strip()
        if s.isdigit():
            out.append(int(s))
    return out[:200]


def handle_feedback_admin_get(handler, r, qs, sess, conn):
    import mp_api
    base = public_base()
    st_plan = plan_status(conn, sess.get("user"))
    if r == "mp/admin/feedback/config":
        if not mp_api.require_perm(handler, conn, sess, "mp:feedback:index"):
            return True
        cfg = feedback_config(conn)
        handler._ok(cfg=cfg, public_url=_feedback_public_url(conn), base_url=base, my_plan=st_plan)
        return True
    if not mp_api.require_perm(handler, conn, sess, "mp:feedback:index"):
        return True
    cfg = feedback_config(conn)
    st_filter = qval(qs, "status", "").strip()
    kw = qval(qs, "keyword", "").strip()
    page = max(1, safe_int(qval(qs, "page", "1"), 1))
    limit = max(1, min(100, safe_int(qval(qs, "limit", "10"), 10)))
    conds, params = [], []
    if st_filter in ("0", "1", "2"):
        conds.append("status=?")
        params.append(st_filter)
    if kw:
        conds.append("(content LIKE ? OR nickname LIKE ? OR contact LIKE ? OR reply LIKE ? OR category LIKE ?)")
        like = "%" + kw + "%"
        params.extend([like, like, like, like, like])
    where = (" WHERE " + " AND ".join(conds)) if conds else ""
    total = int(conn.execute(f'SELECT COUNT(*) FROM "{FB_TABLE}"' + where, params).fetchone()[0])
    raw = conn.execute(f'SELECT * FROM "{FB_TABLE}"' + where + " ORDER BY id DESC LIMIT ? OFFSET ?",
                       params + [limit, (page - 1) * limit]).fetchall()
    rows = []
    for x in raw:
        d = dict(x)
        d["images_list"] = _fb_images_decode(d.get("images"))
        rows.append(d)
    sc = conn.execute(f'SELECT status, COUNT(*) AS c FROM "{FB_TABLE}" GROUP BY status').fetchall()
    stats = {"all": 0, "pending": 0, "passed": 0, "hidden": 0}
    for item in sc:
        cnt = int(item["c"])
        stats["all"] += cnt
        if str(item["status"]) == "0":
            stats["pending"] = cnt
        elif str(item["status"]) == "1":
            stats["passed"] = cnt
        elif str(item["status"]) == "2":
            stats["hidden"] = cnt
    handler._ok(rows=rows, total=total, page=page, limit=limit, stats=stats, cfg=cfg,
                public_url=_feedback_public_url(conn), base_url=base, my_plan=st_plan)
    return True


def handle_feedback_admin_post(handler, r, body, sess, conn):
    import mp_api
    body = body or {}
    if r == "mp/feedback/config":
        if not mp_api.require_perm(handler, conn, sess, "mp:feedback:edit"):
            return True
        ok_q, msg_q = check_write_permission(conn, sess.get("user"), "active")
        if not ok_q:
            handler._err(msg_q, 403)
            return True
        title = str(body.get("title") or "").strip()
        slug = str(body.get("slug") or "").strip().lower()
        if not title or len(title) > 30:
            handler._err("栏目名称需填写 1~30 个字（如 意见反馈 或 留言板）")
            return True
        if not re.match(r"^[a-z][a-z0-9_-]{0,31}$", slug):
            handler._err("英文接口标识需以小写字母开头，由小写字母/数字/下划线/短横线组成（如 feedback）")
            return True
        if slug != "feedback" and slug in FB_SLUG_BAN.union(set(RESERVED_CODES)):
            handler._err("英文标识 " + slug + " 为系统保留编码，请换一个标识（如 feedback / board）")
            return True
        if slug != "feedback" and conn.execute("SELECT 1 FROM mp_dataset WHERE code=?", (slug,)).fetchone():
            handler._err("英文标识 " + slug + " 已被现有数据接口占用，请换一个标识")
            return True
        cfg = feedback_config(conn)
        preset = str(body.get("preset") or cfg["preset"] or "custom").strip()
        notice = str(body.get("notice") if body.get("notice") is not None else cfg["notice"]).strip()[:200]
        now = mp_api.now_str()
        vals = (
            slug, title, preset, notice,
            "1" if str(body.get("allow_guest", cfg["allow_guest"])) == "1" else "0",
            "1" if str(body.get("need_audit", cfg["need_audit"])) == "1" else "0",
            "1" if str(body.get("show_public", cfg["show_public"])) == "1" else "0",
            "1" if str(body.get("allow_image", cfg["allow_image"])) == "1" else "0",
            "1" if str(body.get("status", cfg["status"])) == "1" else "0",
            now, int(cfg["id"]),
        )
        conn.execute(
            f'UPDATE "{FB_CFG_TABLE}" SET slug=?, title=?, preset=?, notice=?, allow_guest=?, need_audit=?, '
            'show_public=?, allow_image=?, status=?, update_time=? WHERE id=?', vals)
        conn.execute("UPDATE sys_menu SET name=?, update_time=? WHERE id='206'", (title, now))
        conn.commit()
        handler._ok(msg="栏目设置已保存，左侧菜单名称已同步为「" + title + "」",
                    cfg=feedback_config(conn), public_url=_feedback_public_url(conn))
        return True

    if r == "mp/feedback/reply":
        if not mp_api.require_perm(handler, conn, sess, "mp:feedback:edit"):
            return True
        ok_q, msg_q = check_write_permission(conn, sess.get("user"), "active")
        if not ok_q:
            handler._err(msg_q, 403)
            return True
        rid = str(body.get("id") or "").strip()
        row = conn.execute(f'SELECT id FROM "{FB_TABLE}" WHERE id=?', (int(rid) if rid.isdigit() else 0,)).fetchone()
        if not row:
            handler._err("该条记录不存在")
            return True
        reply = str(body.get("reply") if body.get("reply") is not None else "").strip()[:2000]
        st = str(body.get("status") or ("1" if reply else "0")).strip()
        if st not in ("0", "1", "2"):
            st = "1"
        now = mp_api.now_str()
        uname = str((sess.get("user") or {}).get("username") or "")
        reply_time = now if reply else ""
        conn.execute(f'UPDATE "{FB_TABLE}" SET reply=?, reply_by=?, reply_time=?, status=?, update_time=? WHERE id=?',
                     (reply, uname if reply else "", reply_time, st, now, int(rid)))
        conn.commit()
        handler._ok(msg="回复与状态已保存")
        return True

    if r in ("mp/feedback/status", "mp/feedback/delete"):
        perm = "mp:feedback:delete" if r.endswith("delete") else "mp:feedback:edit"
        if not mp_api.require_perm(handler, conn, sess, perm):
            return True
        ok_q, msg_q = check_write_permission(conn, sess.get("user"), "active")
        if not ok_q:
            handler._err(msg_q, 403)
            return True
        ids = _fb_ids_list(body)
        if not ids:
            handler._err("请先勾选要操作的记录")
            return True
        marks = ",".join("?" for _ in ids)
        if r.endswith("delete"):
            cur = conn.execute(f'DELETE FROM "{FB_TABLE}" WHERE id IN ({marks})', ids)
            msg = f"已删除 {cur.rowcount or 0} 条记录"
        else:
            st = str(body.get("status") or "1").strip()
            if st not in ("0", "1", "2"):
                st = "1"
            cur = conn.execute(f'UPDATE "{FB_TABLE}" SET status=?, update_time=? WHERE id IN ({marks})',
                               [st, mp_api.now_str()] + ids)
            msg = f"已更新 {cur.rowcount or 0} 条记录状态"
        conn.commit()
        handler._ok(msg=msg)
        return True
    return False

# ---------------------------------------------------------------- 套餐额度与有效期

def plan_for_user(conn, username):
    username = str(username or "").strip()
    row = conn.execute(f'SELECT * FROM {PLAN_TABLE} WHERE username=?', (username,)).fetchone()
    if row:
        return dict(row), False
    if username != "*":
        row = conn.execute(f'SELECT * FROM {PLAN_TABLE} WHERE username=?', ("*",)).fetchone()
        if row:
            return dict(row), True
    return None, False


def _expire_ts(s):
    if not s:
        return None
    try:
        return int(time.mktime(time.strptime(s, "%Y-%m-%d %H:%M:%S")))
    except Exception:
        return None


def plan_status(conn, user):
    import mp_api
    user = user or {}
    username = str(user.get("username") or "").strip()
    now = int(time.time())
    now_s = mp_api.now_str()
    is_super = mp_api.is_super_admin(conn, user) if user else False
    plan, is_default = plan_for_user(conn, username) if username else (None, False)
    used_d = conn.execute('SELECT COUNT(*) FROM mp_dataset WHERE owner=?', (username,)).fetchone()[0] if username else 0
    used_i = conn.execute('SELECT COUNT(*) FROM mp_image WHERE owner=?', (username,)).fetchone()[0] if username else 0
    used_r = 0
    if username:
        r = conn.execute('SELECT COALESCE(SUM(CAST(d.row_count AS INTEGER)),0) FROM mp_dataset d WHERE d.owner=?',
                         (username,)).fetchone()
        used_r = int(r[0] or 0)
    if is_super:
        return {"username": username, "is_super": True, "has_plan": bool(plan), "plan_name": "超级管理员（不限额）",
                "unlimited": True, "active": True, "expired": False, "days_left": None, "reason": "",
                "expire_time": plan["expire_time"] if plan else "", "status": "1", "is_default": is_default,
                "limits": {"datasets": 0, "rows": 0, "images": 0},
                "used": {"datasets": used_d, "rows": used_r, "images": used_i}, "now": now_s}
    if not plan:
        return {"username": username, "is_super": False, "has_plan": False, "plan_name": "默认（未限制）",
                "unlimited": True, "active": True, "expired": False, "days_left": None, "reason": "",
                "expire_time": "", "status": "1", "is_default": False,
                "limits": {"datasets": 0, "rows": 0, "images": 0},
                "used": {"datasets": used_d, "rows": used_r, "images": used_i}, "now": now_s}
    exp_s = str(plan.get("expire_time") or "").strip()
    exp_ts = _expire_ts(exp_s)
    expired = bool(exp_ts and exp_ts <= now)
    enabled = str(plan.get("status", "1")) == "1"
    active = enabled and not expired
    reason = ""
    if not enabled:
        reason = "账号套餐已停用，请联系管理员开通或续期"
    elif expired:
        reason = f"账号套餐已于 {exp_s} 到期，请联系管理员续期"
    days_left = int(math.ceil((exp_ts - now) / 86400.0)) if exp_ts else None
    return {"username": username, "is_super": False, "has_plan": True,
            "plan_name": plan.get("plan_name") or "自定义套餐", "unlimited": False,
            "active": active, "expired": expired, "days_left": days_left, "reason": reason,
            "expire_time": exp_s, "status": str(plan.get("status", "1")), "is_default": is_default,
            "limits": {"datasets": max(0, safe_int(plan.get("max_datasets"), 0)),
                       "rows": max(0, safe_int(plan.get("max_rows"), 0)),
                       "images": max(0, safe_int(plan.get("max_images"), 0))},
            "used": {"datasets": used_d, "rows": used_r, "images": used_i}, "now": now_s}


def check_write_permission(conn, user, action, ctx=None):
    """返回 (是否允许, 错误说明)。文档下载、查询等只读动作不调用本校验。"""
    ctx = ctx or {}
    st = plan_status(conn, user)
    if st["is_super"]:
        return True, ""
    if not st["active"]:
        return False, st["reason"] or "账号套餐不可用，请联系管理员"
    if not st["has_plan"]:
        return True, ""
    lim = st["limits"]
    if action == "dataset_create" and lim["datasets"] > 0 and st["used"]["datasets"] + 1 > lim["datasets"]:
        return False, f"已达套餐接口数量上限（{st['used']['datasets']}/{lim['datasets']}），请删除闲置接口或联系管理员升级套餐"
    if action == "image_upload" and lim["images"] > 0 and st["used"]["images"] + 1 > lim["images"]:
        return False, f"已达套餐图片数量上限（{st['used']['images']}/{lim['images']}），请清理图片或联系管理员升级套餐"
    if action in ("rows_import", "row_create"):
        current = max(0, safe_int(ctx.get("current", 0), 0))
        add = max(1, safe_int(ctx.get("add", 1), 1))
        if lim["rows"] > 0 and current + add > lim["rows"]:
            return False, f"超出套餐单接口数据行数上限（当前 {current} 行 + 本次 {add} 行，上限 {lim['rows']} 行），请联系管理员升级套餐"
    return True, ""


# ---------------------------------------------------------------- 公开根路径接口

def qval(qs, key, default=""):
    v = qs.get(key, default)
    if isinstance(v, list):
        return str(v[0]) if v else default
    return str(v if v is not None else default)


def video_catalog(conn):
    base = public_base()
    rows = []
    for ds in conn.execute("SELECT * FROM mp_dataset WHERE status='1' AND resource_type='video' ORDER BY id").fetchall():
        rows.append({"code": ds["code"], "name": ds["name"], "description": ds["description"],
                     "fields": json.loads(ds["fields_json"] or "[]") if (ds["fields_json"] or "").startswith("[") else [],
                     "url": f"{base}/api/video/{ds['code']}", "api_url": f"{base}/api/{ds['code']}",
                     "json_url": f"{base}/data/{ds['code']}.json"})
    return {"base": base, "type": "video_index", "reserved": True,
            "tip": "预留视频接口固定目录已启用；当前未配置启用的视频数据源时返回空列表。",
            "total": len(rows), "rows": rows}


def handle_clean_get(handler, r, qs, sess, conn):
    """处理根路径公开只读接口：open/api、open/video、open/images、open/manifest、open/guide、open/json。"""
    import mp_api
    ip = handler.client_address[0] if getattr(handler, "client_address", None) else "127.0.0.1"
    base = public_base()
    if r == "open/feedback" or (r == "open/api" and is_feedback_slug_db(conn, qval(qs, "code"))):
        return feedback_public_get(handler, conn, qs)
    if r == "open/api":
        code = qval(qs, "code").strip().lower()
        ds = mp_api.ds_by_code(conn, code) if code not in RESERVED_CODES else None
        if not ds or str(ds["status"]) != "1":
            mp_api.mp_log(conn, code, urllib.parse.urlencode(qs, doseq=True), 404, ip)
            mp_api.mp_err(handler, "接口不存在或已停用：" + code, 404)
            return True
        payload = mp_api.dataset_payload(conn, ds, qs)
        payload["resource_type"] = ds["resource_type"] if "resource_type" in ds.keys() and ds["resource_type"] else "table"
        mp_api.mp_log(conn, code, urllib.parse.urlencode(qs, doseq=True), 0, ip)
        mp_api.mp_out(handler, payload, 0, "ok", {"api": "api/" + code, "base": base})
        return True
    if r == "open/video":
        code = qval(qs, "code").strip().lower()
        if not code:
            mp_api.mp_out(handler, video_catalog(conn), 0, "ok", {"api": "api/video", "base": base})
            return True
        ds = mp_api.ds_by_code(conn, code)
        if not ds or str(ds["status"]) != "1":
            mp_api.mp_err(handler, "视频接口不存在或已停用：" + code, 404)
            return True
        payload = mp_api.dataset_payload(conn, ds, qs)
        payload["resource_type"] = "video"
        mp_api.mp_log(conn, "video/" + code, urllib.parse.urlencode(qs, doseq=True), 0, ip)
        mp_api.mp_out(handler, payload, 0, "ok", {"api": "api/video/" + code, "base": base, "type": "video"})
        return True
    if r == "open/images":
        group = qval(qs, "group")
        page = max(1, safe_int(qval(qs, "page", "1"), 1))
        limit = max(1, min(100, safe_int(qval(qs, "limit", "20"), 20)))
        where, params = "", []
        if group and group != "all":
            where, params = " WHERE group_name = ?", [group]
        total = conn.execute("SELECT COUNT(*) FROM mp_image" + where, params).fetchone()[0]
        raw_rows = conn.execute("SELECT * FROM mp_image" + where + " ORDER BY id DESC LIMIT ? OFFSET ?",
                                params + [limit, (page - 1) * limit]).fetchall()
        rows = [image_public_dict(x) for x in raw_rows]
        for row in rows:
            row.pop("preview_url", None)
        mp_api.mp_out(handler, {"base": base, "total": total, "page": page, "limit": limit, "rows": rows},
                      0, "ok", {"api": "api/images", "base": base})
        return True
    if r == "open/manifest":
        apis = api_list_root(conn)
        imgs = [{k: v for k, v in image_public_dict(x).items() if k != "preview_url"}
                for x in conn.execute("SELECT * FROM mp_image ORDER BY id DESC").fetchall()]
        guides = [dict(x) for x in conn.execute("SELECT id,category,title,summary,create_time FROM mp_guide WHERE status='1' ORDER BY sort,id").fetchall()]
        mp_api.mp_out(handler, {"base": base, "apis": apis, "images": imgs, "videos": video_catalog(conn)["rows"], "guides": guides},
                      0, "ok", {"api": "api/manifest", "base": base})
        return True
    if r == "open/guide":
        gid, cat = qval(qs, "id"), qval(qs, "category")
        if gid.isdigit():
            row = conn.execute("SELECT * FROM mp_guide WHERE id=? AND status='1'", (int(gid),)).fetchone()
            if not row:
                mp_api.mp_err(handler, "教程不存在", 404)
            else:
                mp_api.mp_out(handler, dict(row), 0, "ok", {"api": "api/guide", "base": base})
            return True
        where, params = "status='1'", []
        if cat:
            where += " AND category=?"
            params.append(cat)
        rows = [dict(x) for x in conn.execute("SELECT * FROM mp_guide WHERE " + where + " ORDER BY sort,id", params).fetchall()]
        mp_api.mp_out(handler, {"total": len(rows), "rows": rows}, 0, "ok", {"api": "api/guide", "base": base})
        return True
    if r == "open/json":
        name = qval(qs, "name").strip().lower()
        if name.endswith(".json"):
            name = name[:-5]
        if not mp_api.safe_code(name):
            mp_api.mp_err(handler, "表名或接口编码不合法", 400)
            return True
        fp = os.path.join(mp_api.DATA_DIR, name + ".json")
        if os.path.isfile(fp) and qval(qs, "dynamic") != "1":
            with open(fp, "rb") as f:
                handler._send(f.read(), "application/json; charset=utf-8")
            return True
        ds = mp_api.ds_by_code(conn, name)
        if not ds or str(ds["status"]) != "1":
            mp_api.mp_err(handler, "表格 JSON 不存在或接口已停用：" + name, 404)
            return True
        mp_api.mp_out(handler, mp_api.dataset_payload(conn, ds, {"page": 1, "limit": 500}),
                      0, "ok", {"api": "data/" + name + ".json", "base": base, "dynamic_fallback": True})
        return True
    return False


def normalize_clean_route(r, qs):
    """把 api.php?r=api/xxx、PATH_INFO=/api/xxx、r=video 等归一为 open/* 路由。"""
    r = str(r or "").strip("/")
    qs = dict(qs or {})
    m = re.match(r"^api/video(?:/([a-zA-Z0-9_-]+))?/?$", r)
    if m:
        if m.group(1):
            qs["code"] = [m.group(1).lower()]
        return "open/video", qs
    if r == "video":
        return "open/video", qs
    m = re.match(r"^api/([a-zA-Z0-9][a-zA-Z0-9_-]*)$", r)
    if m:
        sub = m.group(1).lower()
        if sub == "video":
            return "open/video", qs
        if sub in ("images", "manifest", "guide"):
            return "open/" + sub, qs
        if sub not in ("session", "captcha", "login", "logout"):
            qs["code"] = [sub]
            return "open/api", qs
    if r.startswith("open/"):
        return r, qs
    return r, qs


def api_list_root(conn):
    import mp_api
    base = public_base()
    out = [
        {"name": "图片素材列表", "code": "images", "method": "GET", "url": f"{base}/api/images",
         "params": "group=default&page=1&limit=20", "desc": "供小程序获取根域名图片直链", "type": "system"},
        {"name": "预留视频接口目录", "code": "video", "method": "GET", "url": f"{base}/api/video",
         "params": "", "desc": "预留视频接口目录，详情访问 /api/video/{接口编码}", "type": "video"},
        {"name": "小程序备案教程", "code": "guide", "method": "GET", "url": f"{base}/api/guide",
         "params": "id=&category=", "desc": "获取备案教程列表或详情", "type": "guide"},
        {"name": "完整资源清单", "code": "manifest", "method": "GET", "url": f"{base}/api/manifest",
         "params": "", "desc": "一次性返回接口、图片、视频入口与教程", "type": "system"},
    ]
    for ds in conn.execute("SELECT * FROM mp_dataset WHERE status='1' ORDER BY id").fetchall():
        rt = ds["resource_type"] if "resource_type" in ds.keys() and ds["resource_type"] else "table"
        out.append({"name": ds["name"], "code": ds["code"], "method": "GET",
                    "url": f"{base}/api/{ds['code']}",
                    "params": "page=1&limit=20&keyword=&where[字段]=值&like[字段]=值",
                    "desc": ds["description"] or ("视频接口数据查询" if rt == "video" else "文字接口数据查询"),
                    "type": rt, "fields": mp_api.fields_of(ds),
                    "video_url": f"{base}/api/video/{ds['code']}" if rt == "video" else "",
                    "static_url": f"{base}/data/{ds['code']}.json"})
    return out


# ---------------------------------------------------------------- 文档、提示词与接入包

def interface_catalog_md(conn):
    base = public_base()
    lines = []
    ds_rows = conn.execute("SELECT * FROM mp_dataset WHERE status='1' ORDER BY id").fetchall()
    if not ds_rows:
        lines.append("（当前无启用的动态编码接口；上方系统公开接口与下方静态 JSON 可直接使用。）")
    for i, ds in enumerate(ds_rows, 1):
        rt = ds["resource_type"] if "resource_type" in ds.keys() and ds["resource_type"] else "table"
        fields = json.loads(ds["fields_json"] or "[]") if (ds["fields_json"] or "").startswith("[") else []
        ftxt = ", ".join(f"`{f}`" for f in fields) if fields else "（动态字段，以返回 `data.fields` 为准）"
        lines.append(f"#### {i}. {ds['name']}（编码：`{ds['code']}`）")
        lines.append(f"- 资源类型：{'视频接口（预留）' if rt == 'video' else '表格/文字接口'}")
        lines.append(f"- 接口地址：`GET {base}/api/{ds['code']}`")
        if rt == "video":
            lines.append(f"- 视频专用入口：`GET {base}/api/video/{ds['code']}`")
        lines.append(f"- 表格 JSON：`GET {base}/data/{ds['code']}.json`")
        lines.append(f"- 字段：`{'` 、 `'.join(fields)}`" if fields else ftxt)
        if ds["description"]:
            lines.append(f"- 说明：{ds['description']}")
        lines.append(f"- 示例：`{base}/api/{ds['code']}?page=1&limit=20`")
        lines.append("")
    fcfg = feedback_config(conn)
    lines.append(f"#### {len(ds_rows) + 1}. {fcfg['title']}（意见反馈 / 留言板模块）")
    lines.append(f"- 栏目状态：{'启用中' if str(fcfg['status']) == '1' else '已停用'}；自定义标识：`{fcfg['slug']}`（固定入口 `/api/feedback` 始终可用）")
    lines.append(f"- 公开读取（栏目配置 + 已审核公开列表，联系方式自动脱敏）：`GET {base}/api/feedback?page=1&limit=20`")
    lines.append("- 公开提交（POST JSON，免登录）：`" + base + "/api/feedback`")
    lines.append('- 提交 JSON 字段：`content`（必填，2~1000字）、`nickname`（昵称）、`contact`（联系方式）、`category`（分类标签）、`images`（图片URL数组，最多6张）')
    lines.append('- 返回示例：`{ "code": 0, "msg": "提交成功，感谢您的反馈！", "data": { "id": 1, "status": "0", "audit": true } }`')
    lines.append("- 若配置了自定义英文标识，也可通过 `http://127.0.0.1/api/" + fcfg['slug'] + "` 访问（支持 GET 列表与 POST 提交）。")
    lines.append("")
    lines.append(static_extra_files_md(conn))
    return "\n".join(lines)


def api_doc_markdown(conn, include_prompt=False):
    base = public_base()
    lines = [
        "# 127.0.0.1 小程序接口文档",
        "",
        f"- 文档生成时间：{time.strftime('%Y-%m-%d %H:%M:%S')}",
        f"- 前端唯一基础地址 `BASE_URL`：`{base}`",
        "- 后台管理地址（仅管理员使用）：`/admin/`",
        "",
        "## 1. 核心架构与防冲突约定",
        "",
        "- 共用现有后端与同一个 SQLite 数据库，不做“一项目一 SQLite 库”，也不做“子路径多库分发”。",
        "- 静态表格 JSON 通过文件表名区分、图片使用 128 位随机哈希文件名、系统接口使用固定编码，天然防冲突。",
        "- 套餐额度与到期时间仅控制后台账号的管理写入行为；公开只读接口保持可用。",
        "",
        "## 2. 数据访问地址",
        "",
        "| 数据类型 | 根路径格式 | 示例 |",
        "| --- | --- | --- |",
        f"| 静态表格 JSON | `{base}/data/{{表名}}.json` | `{base}/data/notice.json` |",
        f"| 图片直链 | `{base}/uploads/xxx.jpg` | `{base}/uploads/a1b2c3d4...f9.jpg` |",
        f"| 系统公开接口 | `{base}/api/{{接口编码}}` | `{base}/api/images` |",
        "",
        "## 3. 系统公开接口与预留视频",
        "",
        f"- 图片素材列表：`GET {base}/api/images?group=default&page=1&limit=20`",
        f"- 意见反馈 / 留言板：`GET/POST {base}/api/feedback`",
        f"- 视频接口目录（预留）：`GET {base}/api/video` 与 `GET {base}/api/video/{{编码}}`",
        f"- 资源总清单：`GET {base}/api/manifest`",
        f"- 备案教程：`GET {base}/api/guide`",
        "",
        "## 4. 返回格式说明（重要区别）",
        "",
        "**静态表格 JSON（`/data/*.json`）**：原样返回文件内容（数组或对象），不带 `code` 外层包装：",
        "```json",
        '[ { "序号": "1", "名称": "示例" } ]',
        "```",
        "**系统公开接口（`/api/images`、`/api/feedback` 等）**：统一返回 `{code,msg,data,meta}` 包装，判断 `Number(res.data.code) === 0`，列表在 `data.rows`。",
        "",
        "## 5. 系统接口清单",
        "",
        interface_catalog_md(conn),
        "## 6. api.js 快速使用示例",
        "",
        "```js",
        "const api = require('../../utils/api.js'); // 按实际目录调整",
        "api.getJson('notice').then(json => console.log(json)); // 原样 JSON",
        "api.getImages({ group: 'default', page: 1, limit: 20 }).then(data => console.log(data.rows));",
        "api.getFeedback({ page: 1 }).then(data => console.log(data.rows));",
        "```",
        "",
        "## 7. 微信开发者工具配置",
        "",
        f"- 微信公众平台 → 开发管理 → 开发设置 → 服务器域名：将 `{base}` 加入 `request 合法域名` 与 `downloadFile 合法域名`。",
        "- 本地联调未配置白名单前，可在微信开发者工具 → 详情 → 本地设置中临时勾选「不校验合法域名」。",
    ]
    if include_prompt:
        lines += ["", "---", "", "# 附：可直接复制给 AI 的接入提示词", "", prompt_for_tool(conn, "common")]
    return "\n".join(lines)


def prompt_for_tool(conn, tool="common"):
    t = templates()
    addon = t["prompt_addons"].get(tool) or t["prompt_addons"]["common"]
    body = t["prompt_base"].replace("{{BASE_URL}}", public_base()).replace("{{INTERFACE_LIST}}", interface_catalog_md(conn))
    sdk = sdk_js_source()
    return (body + "\n" + addon +
            "\n\n## 附录：`api.js` 完整源码（可直接保存到小程序项目 `utils/api.js`）\n\n```js\n" + sdk + "\n```\n")


def scope_markdown():
    return templates()["scope_markdown"]


def build_sdk_zip(conn):
    buf = io.BytesIO()
    with zipfile.ZipFile(buf, "w", compression=zipfile.ZIP_DEFLATED) as zf:
        zf.writestr("api.js", sdk_js_source().encode("utf-8"))
        zf.writestr("接口文档.md", api_doc_markdown(conn).encode("utf-8"))
        prompts_txt = ["# 小程序 AI 接入提示词合集（固定根域名 http://127.0.0.1）",
                       "\n> 使用方法：任选一种工具，复制对应章节全文到 WorkBuddy、豆包工作 或 千问办公 的对话框执行（提示词已内嵌 api.js 源码与接口清单，可独立使用）。\n"]
        for key in ("common", "workbuddy", "doubao", "qwen"):
            prompts_txt.append("\n\n---\n\n# " + templates()["tool_names"][key] + "\n\n" + prompt_for_tool(conn, key))
        zf.writestr("AI接入提示词.md", "\n".join(prompts_txt).encode("utf-8"))
        zf.writestr("原型范围说明.md", scope_markdown().encode("utf-8"))
    return buf.getvalue()


def _send_download(handler, data, ctype, filename):
    handler._send(data, ctype, extra_headers={"Content-Disposition": f'attachment; filename="{filename}"'})


def handle_admin_get(handler, r, qs, sess, conn):
    """处理套餐管理、意见反馈、文档/提示词预览与下载接口；返回 True 表示已处理。"""
    import mp_api
    if r == "mp/admin/feedback" or r == "mp/admin/feedback/config":
        return handle_feedback_admin_get(handler, r, qs, sess, conn)
    if r in ("mp/admin/static/files", "mp/admin/static/content"):
        return handle_static_admin_get(handler, r, qs, sess, conn)
    base = public_base()
    if r == "mp/admin/myplan":
        st = plan_status(conn, sess.get("user"))
        handler._ok(my_plan=st, base_url=base)
        return True
    if r == "mp/admin/plans":
        if not handler._require_auth(sess):
            return True
        u = sess.get("user") or {}
        if not mp_api.is_super_admin(conn, u):
            handler._err("仅超级管理员可管理账号套餐", 403)
            return True
        rows = []
        for p in conn.execute(f"SELECT * FROM {PLAN_TABLE} ORDER BY id DESC").fetchall():
            pd = dict(p)
            target_name = pd["username"]
            st = plan_status(conn, {"username": target_name}) if target_name != "*" else None
            if target_name == "*":
                used_d = 0
                used_i = 0
            else:
                # 统计该套餐目标账号自身用量（不使用默认套餐归属）
                used_d = conn.execute("SELECT COUNT(*) FROM mp_dataset WHERE owner=?", (target_name,)).fetchone()[0]
                used_i = conn.execute("SELECT COUNT(*) FROM mp_image WHERE owner=?", (target_name,)).fetchone()[0]
            pd["used_datasets"] = used_d
            pd["used_images"] = used_i
            pd["expired"] = bool(_expire_ts(pd["expire_time"]) and _expire_ts(pd["expire_time"]) <= int(time.time()))
            pd["days_left"] = (int(math.ceil((_expire_ts(pd["expire_time"]) - int(time.time())) / 86400.0))
                               if _expire_ts(pd["expire_time"]) else None)
            pd["active"] = (str(pd["status"]) == "1" and not pd["expired"])
            rows.append(pd)
        accounts = [dict(x) for x in conn.execute("SELECT username, realname, status FROM sys_admin ORDER BY id").fetchall()]
        handler._ok(rows=rows, total=len(rows), accounts=accounts,
                    my_plan=plan_status(conn, u), base_url=base)
        return True
    if r == "mp/admin/apidoc":
        if not handler._require_auth(sess):
            return True
        prompts = {k: prompt_for_tool(conn, k) for k in ("common", "workbuddy", "doubao", "qwen")}
        handler._ok(base_url=base, markdown=api_doc_markdown(conn),
                    prompt=prompts["common"], prompts=prompts,
                    tool_names=templates()["tool_names"], scope=scope_markdown())
        return True
    if r == "mp/doc/download":
        if not handler._require_auth(sess):
            return True
        kind = qval(qs, "type", "md")
        if kind == "zip":
            _send_download(handler, build_sdk_zip(conn), "application/zip", "j6f-api-kit.zip")
        elif kind == "js":
            _send_download(handler, sdk_js_source(), "application/javascript; charset=utf-8", "api.js")
        elif kind == "prompt":
            tool = qval(qs, "tool", "common")
            if tool not in ("common", "workbuddy", "doubao", "qwen"):
                tool = "common"
            _send_download(handler, prompt_for_tool(conn, tool), "text/markdown; charset=utf-8",
                           f"j6f-ai-prompt-{tool}.md")
        else:
            _send_download(handler, api_doc_markdown(conn), "text/markdown; charset=utf-8", "j6f-api-docs.md")
        return True
    return False


def handle_admin_post(handler, r, body, sess, conn):
    """处理套餐新增/编辑/删除/续期（仅超级管理员）以及意见反馈管理操作。"""
    import mp_api
    if r.startswith("mp/feedback/"):
        return handle_feedback_admin_post(handler, r, body, sess, conn)
    if r in ("mp/static/upload", "mp/static/delete_file", "mp/static/excel_parse"):
        return handle_static_admin_post(handler, r, body, sess, conn)
    if r not in ("mp/plan/save", "mp/plan/delete", "mp/plan/renew"):
        return False
    if not handler._require_auth(sess):
        return True
    u = sess.get("user") or {}
    if not mp_api.is_super_admin(conn, u):
        handler._err("仅超级管理员可修改账号套餐", 403)
        return True
    now = mp_api.now_str()
    if r == "mp/plan/save":
        username = str(body.get("username") or "").strip()
        if username != "*" and not re.match(r"^[A-Za-z0-9_@.\-]{1,64}$", username):
            handler._err("登录账号格式不正确（如 ceshi），也可填 * 作为默认套餐")
            return True
        if username != "*":
            acc = conn.execute("SELECT id FROM sys_admin WHERE username=?", (username,)).fetchone()
            if not acc:
                handler._err("系统中不存在登录账号：" + username + "，请先在人员管理中创建")
                return True
        exp = clean_expire(body.get("expire_time"))
        if exp is None:
            handler._err("到期时间格式不正确，请使用 YYYY-MM-DD HH:MM:SS 或 YYYY-MM-DD，留空表示长期有效")
            return True
        plan_name = str(body.get("plan_name") or "自定义套餐").strip()[:64]
        max_d = max(0, safe_int(body.get("max_datasets"), 0))
        max_r = max(0, safe_int(body.get("max_rows"), 0))
        max_i = max(0, safe_int(body.get("max_images"), 0))
        status = "0" if str(body.get("status", "1")) == "0" else "1"
        remark = str(body.get("remark") or "").strip()[:500]
        rid = str(body.get("id") or "").strip()
        dup = conn.execute(f"SELECT id FROM {PLAN_TABLE} WHERE username=?" + (" AND id<>?" if rid.isdigit() else ""),
                           (username, int(rid)) if rid.isdigit() else (username,)).fetchone()
        if dup:
            handler._err("该账号已配置套餐（或已存在 * 默认套餐），请直接编辑原记录")
            return True
        if rid.isdigit():
            conn.execute(f"UPDATE {PLAN_TABLE} SET username=?,plan_name=?,max_datasets=?,max_rows=?,max_images=?,expire_time=?,status=?,remark=?,update_time=? WHERE id=?",
                         (username, plan_name, str(max_d), str(max_r), str(max_i), exp, status, remark, now, int(rid)))
            new_id = int(rid)
        else:
            cur = conn.execute(f"INSERT INTO {PLAN_TABLE} (username,plan_name,max_datasets,max_rows,max_images,expire_time,status,remark,create_time,update_time) VALUES (?,?,?,?,?,?,?,?,?,?)",
                               (username, plan_name, str(max_d), str(max_r), str(max_i), exp, status, remark, now, now))
            new_id = cur.lastrowid
        conn.commit()
        handler._ok(msg="套餐已保存", id=new_id)
        return True
    if r == "mp/plan/delete":
        ids = [int(x) for x in (body.get("ids") or []) if str(x).isdigit()]
        if ids:
            conn.execute(f"DELETE FROM {PLAN_TABLE} WHERE id IN ({','.join('?' for _ in ids)})", ids)
            conn.commit()
        handler._ok(msg=f"已删除 {len(ids)} 条套餐配置")
        return True
    if r == "mp/plan/renew":
        rid = safe_int(body.get("id"), 0)
        days = max(1, min(3650, safe_int(body.get("days"), 30)))
        row = conn.execute(f"SELECT * FROM {PLAN_TABLE} WHERE id=?", (rid,)).fetchone()
        if not row:
            handler._err("套餐记录不存在")
            return True
        old_ts = _expire_ts(row["expire_time"]) or int(time.time())
        base_ts = max(int(time.time()), old_ts)
        new_exp = time.strftime("%Y-%m-%d %H:%M:%S", time.localtime(base_ts + days * 86400))
        conn.execute(f"UPDATE {PLAN_TABLE} SET expire_time=?,status='1',update_time=? WHERE id=?", (new_exp, now, rid))
        conn.commit()
        handler._ok(msg=f"已续期 {days} 天，新到期时间：{new_exp}", expire_time=new_exp)
        return True
    return False
