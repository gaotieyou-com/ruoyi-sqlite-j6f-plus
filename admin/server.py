# -*- coding: utf-8 -*-
"""ruoyi-sqlite / 若依风格 HTML + SQLite 版 · 本地服务
仅使用 Python 标准库，双击 start.bat 即可运行。
"""
import os, sys, json, time, random, string, secrets, threading, urllib.parse, csv, io
from http.server import ThreadingHTTPServer, BaseHTTPRequestHandler
from socketserver import TCPServer
import db

BASE_DIR = os.path.dirname(os.path.abspath(__file__))
STATIC_DIR = os.path.join(BASE_DIR, "static")
PORT = int(sys.argv[1]) if len(sys.argv) > 1 else 8891

SESSION_TTL = 7200
CAPTCHA_TTL = 300
SESSIONS = {}
LOCK = threading.Lock()

# 允许的模块白名单
MODULES = db.TABLES

# 浏览器/系统简单识别
def parse_ua(ua):
    browser = "Chrome"
    os_name = "Windows"
    if "Firefox" in ua: browser = "Firefox"
    elif "Edg" in ua: browser = "Edge"
    elif "Safari" in ua and "Chrome" not in ua: browser = "Safari"
    if "Mac" in ua: os_name = "macOS"
    elif "Linux" in ua: os_name = "Linux"
    elif "Android" in ua: os_name = "Android"
    elif "iPhone" in ua or "iPad" in ua: os_name = "iOS"
    return browser, os_name


def now_str():
    return time.strftime("%Y-%m-%d %H:%M:%S")


def clean_session():
    t = time.time()
    with LOCK:
        for k in list(SESSIONS.keys()):
            if t - SESSIONS[k].get("ts", 0) > SESSION_TTL:
                SESSIONS.pop(k, None)


def new_session():
    clean_session()
    token = secrets.token_hex(16)
    with LOCK:
        SESSIONS[token] = {"ts": time.time(), "user": None, "captcha": None, "captcha_ts": 0}
    return token


def get_session(handler):
    cookie = handler.headers.get("Cookie", "")
    for part in cookie.split(";"):
        part = part.strip()
        if part.startswith("RY_SESSION="):
            tok = part.split("=", 1)[1]
            with LOCK:
                s = SESSIONS.get(tok)
                if s:
                    s["ts"] = time.time()
                    return tok, s
    tok = new_session()
    return tok, SESSIONS[tok]


def make_captcha_code():
    chars = "abcdefghjkmnpqrstuvwxyzABCDEFGHJKLMNPQRSTUVWXYZ23456789"
    return "".join(random.choice(chars) for _ in range(4))


def captcha_svg(code):
    w, h = 130, 42
    colors = ["#c0392b", "#d35400", "#27ae60", "#2980b9", "#8e44ad", "#2c3e50", "#e67e22"]
    parts = [f'<svg xmlns="http://www.w3.org/2000/svg" width="{w}" height="{h}" viewBox="0 0 {w} {h}">',
             '<rect width="100%" height="100%" fill="#f4f6f8"/>']
    # 干扰线
    for _ in range(6):
        x1, y1 = random.randint(0, w), random.randint(0, h)
        x2, y2 = random.randint(0, w), random.randint(0, h)
        c = random.choice(["#3498db", "#e74c3c", "#9b59b6", "#e67e22", "#1abc9c"])
        parts.append(f'<line x1="{x1}" y1="{y1}" x2="{x2}" y2="{y2}" stroke="{c}" stroke-width="1.1" opacity="0.55"/>')
    # 字符
    for i, ch in enumerate(code):
        x = 14 + i * 29 + random.randint(-3, 3)
        y = 29 + random.randint(-3, 3)
        rot = random.randint(-22, 22)
        size = random.randint(23, 29)
        c = random.choice(colors)
        parts.append(f'<text x="{x}" y="{y}" font-family="Georgia,Arial,sans-serif" font-weight="bold" '
                     f'font-size="{size}" fill="{c}" transform="rotate({rot} {x} {y})">{ch}</text>')
    # 噪点
    for _ in range(18):
        x, y = random.randint(0, w), random.randint(0, h)
        parts.append(f'<circle cx="{x}" cy="{y}" r="0.8" fill="#7f8c8d" opacity="0.5"/>')
    parts.append("</svg>")
    return "".join(parts)


def add_login_log(_unused_conn, username, ip, ua, status, msg):
    browser, os_name = parse_ua(ua)
    if username == "ceshi":
        loc, net = "山西省", "移动"
    else:
        loc, net = "本地", "内网"
    conn = db.connect()
    try:
        conn.execute(
            'INSERT INTO sys_loginlog (login_name, ipaddr, login_location, browser, os, net, status, msg, login_time) '
            'VALUES (?,?,?,?,?,?,?,?,?)',
            (username, ip, loc, browser, os_name, net, str(status), msg, now_str()))
        conn.commit()
    except Exception:
        pass
    finally:
        conn.close()


def build_filter_sql(module, filters, where):
    """将前端搜索条件转换为 SQL"""
    conn = db.connect()
    cols = set(db.table_columns(conn, db.TABLES[module]))
    conn.close()
    clauses, params = [], []
    if not isinstance(filters, dict):
        filters = {}

    for key, val in filters.items():
        if val is None or val == "":
            continue
        # like[realname]
        if key.startswith("like[") and key.endswith("]"):
            field = key[5:-1]
            if field in cols:
                clauses.append(f'CAST("{field}" AS TEXT) LIKE ?')
                params.append("%" + str(val) + "%")
        # where[status]
        elif key.startswith("where[") and key.endswith("]"):
            field = key[6:-1]
            if field in cols:
                clauses.append(f'CAST("{field}" AS TEXT) = ?')
                params.append(str(val))
        # between[create_time][start/end]
        elif key.startswith("between["):
            parts = key.split("][")
            if len(parts) == 3 and parts[0].startswith("between[") and parts[2].endswith("]"):
                field = parts[0][8:]
                bound = parts[2][:-1]
                if field in cols:
                    if bound == "start":
                        clauses.append(f'CAST("{field}" AS TEXT) >= ?')
                        params.append(str(val) + " 00:00:00" if len(str(val)) == 10 else str(val))
                    elif bound == "end":
                        clauses.append(f'CAST("{field}" AS TEXT) <= ?')
                        params.append(str(val) + " 23:59:59" if len(str(val)) == 10 else str(val))
        elif key in ("structId", "catid", "website", "pos_id", "role_id", "wall_id", "dict_type") and key in cols:
            clauses.append(f'CAST("{key}" AS TEXT) = ?')
            params.append(str(val))
        elif key == "structId" and "structid" in cols:
            # 人员管理按组织架构筛选（含子部门）
            ids = [str(val)]
            c2 = db.connect()
            try:
                rows = c2.execute('SELECT id, levels FROM sys_struct').fetchall()
                for r in rows:
                    if str(val) in (r["levels"] or "").split(","):
                        ids.append(str(r["id"]))
            finally:
                c2.close()
            ph = ",".join("?" for _ in ids)
            clauses.append(f'CAST("structid" AS TEXT) IN ({ph})')
            params += ids
        elif key in cols:
            clauses.append(f'CAST("{key}" AS TEXT) LIKE ?')
            params.append("%" + str(val) + "%")

    sql_where = (" WHERE " + " AND ".join(clauses)) if clauses else ""
    return sql_where, params


def module_list(module, body):
    if module not in MODULES or db.relation_table(module):
        return {"success": False, "code": -1, "msg": "模块不存在"}
    conn = db.connect()
    try:
        cols = db.table_columns(conn, db.TABLES[module])
        sql_where, params = build_filter_sql(module, body.get("filters", {}), None)
        total = conn.execute(f'SELECT COUNT(*) FROM "{db.TABLES[module]}"{sql_where}', params).fetchone()[0]
        page = max(1, int(body.get("page", 1) or 1))
        limit = max(1, min(200, int(body.get("limit", 10) or 10)))
        sort = body.get("sort") or "id"
        if sort not in cols:
            sort = "id"
        order = "DESC" if str(body.get("order", "asc")).lower() == "desc" else "ASC"
        rows = conn.execute(
            f'SELECT * FROM "{db.TABLES[module]}"{sql_where} ORDER BY "{sort}" {order} LIMIT ? OFFSET ?',
            params + [limit, (page - 1) * limit]).fetchall()
        return {"success": True, "code": 0, "msg": "操作成功", "total": total,
                "rows": [dict(r) for r in rows]}
    finally:
        conn.close()


def module_save(module, row):
    if module not in MODULES or db.relation_table(module):
        return {"success": False, "code": -1, "msg": "模块不存在"}
    conn = db.connect()
    try:
        tname = db.TABLES[module]
        cols = db.table_columns(conn, tname)
        data = {k: ("" if v is None else str(v)) for k, v in row.items() if k in cols and k != "id"}
        rid = row.get("id")
        if rid not in (None, "", "undefined"):
            sets = ", ".join(f'"{k}" = ?' for k in data)
            conn.execute(f'UPDATE "{tname}" SET {sets} WHERE id = ?', list(data.values()) + [int(rid)])
            new_id = int(rid)
            msg = "修改成功"
        else:
            keys = list(data.keys())
            if keys:
                sql = f'INSERT INTO "{tname}" ({", ".join(fchr(k) for k in keys)}) VALUES ({", ".join("?" for _ in keys)})'
                cur = conn.execute(sql, [data[k] for k in keys])
            else:
                cur = conn.execute(f'INSERT INTO "{tname}" DEFAULT VALUES')
            new_id = cur.lastrowid
            msg = "新增成功"
        conn.commit()
        return {"success": True, "code": 0, "msg": msg, "id": new_id}
    except Exception as e:
        return {"success": False, "code": -1, "msg": "保存失败：" + str(e)}
    finally:
        conn.close()


def fchr(k):
    return '"' + k.replace('"', '""') + '"'


def module_delete(module, ids):
    if module not in MODULES or db.relation_table(module):
        return {"success": False, "code": -1, "msg": "模块不存在"}
    conn = db.connect()
    try:
        tname = db.TABLES[module]
        ints = [int(x) for x in ids if str(x).isdigit()]
        if ints:
            conn.execute(f'DELETE FROM "{tname}" WHERE id IN ({",".join("?" for _ in ints)})', ints)
        conn.commit()
        return {"success": True, "code": 0, "msg": f"删除成功 {len(ints)} 条"}
    except Exception as e:
        return {"success": False, "code": -1, "msg": "删除失败：" + str(e)}
    finally:
        conn.close()


def module_tree(module, body=None):
    body = body or {}
    conn = db.connect()
    try:
        if module == "struct":
            rows = [dict(r) for r in conn.execute('SELECT * FROM sys_struct ORDER BY listsort, id')]
            key_name = "name"
        elif module == "menu":
            rows = [dict(r) for r in conn.execute('SELECT * FROM sys_menu ORDER BY listsort, id')]
            key_name = "name"
        elif module == "webcat":
            rows = [dict(r) for r in conn.execute('SELECT * FROM sys_webcat ORDER BY listsort, id')]
            key_name = "title"
        else:
            return []
        nodes = []
        for r in rows:
            nodes.append({
                "id": str(r["id"]),
                "pId": str(r.get("parent_id") or 0),
                "name": r.get(key_name) or "",
                "title": r.get("title") or "",
                "type": r.get("type") or "",
                "status": r.get("status") or "1",
                "url": r.get("url") or "",
                "listsort": r.get("listsort") or "",
                "perms": r.get("perms") or "",
                "note": r.get("note") or "",
                "create_time": r.get("create_time") or "",
                "update_time": r.get("update_time") or "",
                "open": str(r.get("parent_id") or "0") in ("0", ""),
            })
        return nodes
    finally:
        conn.close()


def get_options(source, extra=""):
    conn = db.connect()
    try:
        mapping = {
            "website": ("sys_website", "id", "title"),
            "webcat": ("sys_webcat", "id", "title"),
            "webpos": ("sys_webpos", "id", "title"),
            "adposition": ("sys_adposition", "id", "title"),
            "struct": ("sys_struct", "id", "name"),
            "role": ("sys_role", "id", "name"),
            "redtype": ("sys_redtype", "id", "title"),
            "notice": ("sys_notice", "id", "title"),
        }
        if source in mapping:
            t, k, v = mapping[source]
            return [{"value": str(r[k]), "label": str(r[v])} for r in conn.execute(f'SELECT "{k}","{v}" FROM "{t}" ORDER BY id')]
        if source == "dict":
            return [{"value": str(r["dict_value"]), "label": str(r["dict_label"]), "cls": str(r["list_class"])}
                    for r in conn.execute('SELECT * FROM sys_dict_data WHERE dict_type = ? ORDER BY listsort', (extra,))]
        if source == "config_groups":
            rows = conn.execute('SELECT value FROM sys_config WHERE type = "sys_config_group"').fetchall()
            items = []
            for r in rows:
                for line in (r["value"] or "").replace("\r", "").split("\n"):
                    if ":" in line:
                        k, v = line.split(":", 1)
                        items.append({"value": k.strip(), "label": v.strip()})
            return items
        return []
    finally:
        conn.close()


class Handler(BaseHTTPRequestHandler):
    server_version = "RuoYiSQLite/1.0"

    def log_message(self, fmt, *args):
        if "--verbose" in sys.argv:
            sys.stderr.write("[%s] %s\n" % (now_str(), fmt % args))

    def _send(self, data, ctype="application/json; charset=utf-8", code=200, extra_headers=None):
        if isinstance(data, (dict, list)):
            data = json.dumps(data, ensure_ascii=False).encode("utf-8")
        elif isinstance(data, str):
            data = data.encode("utf-8")
        self.send_response(code)
        self.send_header("Content-Type", ctype)
        self.send_header("Content-Length", str(len(data)))
        self.send_header("Cache-Control", "no-store")
        for k, v in (extra_headers or {}).items():
            self.send_header(k, v)
        self.end_headers()
        try:
            self.wfile.write(data)
        except BrokenPipeError:
            pass

    def _json_body(self):
        try:
            n = int(self.headers.get("Content-Length", "0"))
            raw = self.rfile.read(n).decode("utf-8") if n else "{}"
            return json.loads(raw) if raw.strip() else {}
        except Exception:
            return {}

    def _form_body(self):
        try:
            n = int(self.headers.get("Content-Length", "0"))
            raw = self.rfile.read(n).decode("utf-8") if n else ""
            return {k: v[0] for k, v in urllib.parse.parse_qs(raw, keep_blank_values=True).items()}
        except Exception:
            return {}

    def _ok(self, **kw):
        out = {"success": True, "code": 0, "msg": "操作成功"}
        out.update(kw)
        self._send(out)

    def _err(self, msg, code=-1, http_code=200):
        self._send({"success": False, "code": code, "msg": msg}, code=http_code)

    def _require_auth(self, sess):
        if not sess.get("user"):
            self._err("请先登录", 101)
            return False
        return True

    def do_GET(self):
        parsed = urllib.parse.urlparse(self.path)
        path = parsed.path
        qs = urllib.parse.parse_qs(parsed.query)
        tok, sess = get_session(self)

        if path in ("/api/captcha", "/captcha/admin"):
            code = make_captcha_code()
            with LOCK:
                sess["captcha"] = code.lower()
                sess["captcha_ts"] = time.time()
            self._send(captcha_svg(code), "image/svg+xml; charset=utf-8",
                       extra_headers={"Set-Cookie": f"RY_SESSION={tok}; Path=/; Max-Age={SESSION_TTL}"})
            return

        if path == "/api/session":
            self._send({"logged": bool(sess.get("user")),
                        "user": sess.get("user"),
                        "default_account": "ceshi"},
                       extra_headers={"Set-Cookie": f"RY_SESSION={tok}; Path=/; Max-Age={SESSION_TTL}"})
            return

        if path == "/api/menu":
            if not self._require_auth(sess): return
            u = sess["user"]
            self._ok(user={"name": u["realname"], "username": u["username"], "dept": "研发部门"},
                     menus=self._nav_menus())
            return

        if path == "/api/dashboard":
            if not self._require_auth(sess): return
            conn = db.connect()
            try:
                stats = {}
                for k, t in db.TABLES.items():
                    stats[k] = conn.execute(f'SELECT COUNT(*) FROM "{t}"').fetchone()[0]
                logs = [dict(r) for r in conn.execute('SELECT * FROM sys_loginlog ORDER BY id DESC LIMIT 8')]
                notices = [dict(r) for r in conn.execute('SELECT * FROM sys_notice ORDER BY id DESC LIMIT 5')]
                self._ok(stats=stats, logs=logs, notices=notices)
            finally:
                conn.close()
            return

        if path == "/api/options":
            if not self._require_auth(sess): return
            src = qs.get("source", [""])[0]
            extra = qs.get("extra", [""])[0]
            if src.startswith("dict:") and not extra:
                extra, src = src[5:], "dict"
            self._ok(options=get_options(src, extra))
            return

        if path == "/api/role/menu":
            if not self._require_auth(sess): return
            rid = qs.get("role_id", [""])[0]
            conn = db.connect()
            try:
                rows = conn.execute('SELECT menu_id FROM sys_role_menu WHERE role_id = ?', (rid,)).fetchall()
            finally:
                conn.close()
            return self._ok(checked=[r["menu_id"] for r in rows])

        if path == "/api/tree":
            if not self._require_auth(sess): return
            mod = qs.get("module", ["struct"])[0]
            self._ok(nodes=module_tree(mod))
            return

        if path == "/api/logout":
            with LOCK:
                sess["user"] = None
                sess["captcha"] = None
            self._ok(msg="已退出登录")
            return

        if path == "/api/cache/clear":
            if not self._require_auth(sess): return
            self._ok(msg="缓存清理成功")
            return

        if path == "/api/export":
            if not self._require_auth(sess): return
            mod = qs.get("module", [""])[0]
            if mod not in MODULES:
                self._err("模块不存在"); return
            conn = db.connect()
            try:
                rows = [dict(r) for r in conn.execute(f'SELECT * FROM "{db.TABLES[mod]}" ORDER BY id')]
            finally:
                conn.close()
            buf = io.StringIO()
            if rows:
                w = csv.DictWriter(buf, fieldnames=list(rows[0].keys()))
                w.writeheader()
                w.writerows(rows)
            data = ("\ufeff" + buf.getvalue()).encode("utf-8")
            self._send(data, "text/csv; charset=utf-8",
                       extra_headers={"Content-Disposition": f'attachment; filename="{mod}.csv"'})
            return

        # 静态资源
        if path.startswith("/static/"):
            rel = path[len("/static/"):]
            full = os.path.normpath(os.path.join(STATIC_DIR, rel))
            if full.startswith(STATIC_DIR) and os.path.isfile(full):
                ext = os.path.splitext(full)[1].lower()
                ctype = {".html": "text/html; charset=utf-8", ".css": "text/css; charset=utf-8",
                         ".js": "application/javascript; charset=utf-8", ".png": "image/png",
                         ".jpg": "image/jpeg", ".jpeg": "image/jpeg", ".svg": "image/svg+xml",
                         ".ico": "image/x-icon"}.get(ext, "application/octet-stream")
                with open(full, "rb") as f:
                    self._send(f.read(), ctype)
                return
            self._send("Not Found", "text/plain; charset=utf-8", 404)
            return

        # 所有 /admin/... 与根路径返回前端单页
        with open(os.path.join(STATIC_DIR, "index.html"), "rb") as f:
            html = f.read().decode("utf-8").replace(
                "window.RY_BACKEND = window.RY_BACKEND || 'php';",
                "window.RY_BACKEND = 'python';")
            self._send(html, "text/html; charset=utf-8",
                       extra_headers={"Set-Cookie": f"RY_SESSION={tok}; Path=/; Max-Age={SESSION_TTL}"})

    def do_POST(self):
        parsed = urllib.parse.urlparse(self.path)
        path = parsed.path
        tok, sess = get_session(self)
        body = self._json_body()

        if path == "/api/login":
            code = str(body.get("captcha", "")).strip().lower()
            expected = sess.get("captcha")
            ts = sess.get("captcha_ts", 0)
            if not expected or time.time() - ts > CAPTCHA_TTL:
                return self._err("验证码已过期，请点击刷新", -1)
            with LOCK:
                sess["captcha"] = None
            if code != expected:
                add_login_log(db.connect(), str(body.get("username", "")), self.client_address[0],
                              self.headers.get("User-Agent", ""), 0, "验证码错误")
                return self._err("验证码错误", -1)
            conn = db.connect()
            try:
                row = conn.execute('SELECT * FROM sys_admin WHERE username = ?', (body.get("username", ""),)).fetchone()
            finally:
                conn.close()
            if not row or not db.verify_password(str(body.get("password", "")), row["password"]):
                add_login_log(db.connect(), str(body.get("username", "")), self.client_address[0],
                              self.headers.get("User-Agent", ""), 0, "用户名或密码错误")
                return self._err("用户名或密码错误", -1)
            if str(row["status"]) != "1":
                return self._err("该账号已停用", -1)
            user = {"id": str(row["id"]), "username": row["username"],
                    "realname": row["realname"], "note": row["note"]}
            with LOCK:
                sess["user"] = user
            conn = db.connect()
            try:
                conn.execute('UPDATE sys_admin SET last_time=?, last_ip=? WHERE id=?',
                             (now_str(), self.client_address[0], row["id"]))
                conn.commit()
            finally:
                conn.close()
            add_login_log(db.connect(), row["username"], self.client_address[0],
                          self.headers.get("User-Agent", ""), 1, "登陆成功")
            return self._ok(msg="登录成功", user=user)

        if path == "/api/cache/clear":
            if not self._require_auth(sess): return
            return self._ok(msg="缓存清理成功")

        if path == "/api/unlock":
            if not self._require_auth(sess): return
            conn = db.connect()
            try:
                row = conn.execute('SELECT password FROM sys_admin WHERE username=?', (sess["user"]["username"],)).fetchone()
            finally:
                conn.close()
            if row and db.verify_password(str(body.get("password", "")), row["password"]):
                return self._ok(msg="解锁成功")
            return self._err("密码不正确")

        if path == "/api/role/menu":
            if not self._require_auth(sess): return
            rid = str(body.get("role_id", ""))
            ids = [str(x) for x in (body.get("menu_ids") or [])]
            conn = db.connect()
            try:
                conn.execute('DELETE FROM sys_role_menu WHERE role_id = ?', (rid,))
                for mid in ids:
                    conn.execute('INSERT INTO sys_role_menu (role_id, menu_id) VALUES (?, ?)', (rid, mid))
                conn.commit()
            finally:
                conn.close()
            return self._ok(msg="权限保存成功")

        if path == "/api/password":
            if not self._require_auth(sess): return
            old, new = str(body.get("old", "")), str(body.get("new", ""))
            if len(new) < 5:
                return self._err("新密码长度不能少于5位")
            conn = db.connect()
            try:
                row = conn.execute('SELECT * FROM sys_admin WHERE username=?', (sess["user"]["username"],)).fetchone()
                if not row or not db.verify_password(old, row["password"]):
                    return self._err("原密码不正确")
                conn.execute('UPDATE sys_admin SET password=? WHERE id=?',
                             (db.hash_password(new), row["id"]))
                conn.commit()
            finally:
                conn.close()
            return self._ok(msg="密码修改成功")

        if path == "/api/loginlog/clear":
            if not self._require_auth(sess): return
            conn = db.connect()
            try:
                conn.execute('DELETE FROM sys_loginlog')
                conn.commit()
            finally:
                conn.close()
            return self._ok(msg="登录日志已清空")

        if not self._require_auth(sess):
            return

        if path == "/api/list":
            return self._ok(**module_list(body.get("module", ""), body))
        if path == "/api/save":
            res = module_save(body.get("module", ""), body.get("row", {}))
            self._send(res)
            return
        if path == "/api/delete":
            res = module_delete(body.get("module", ""), body.get("ids") or [])
            self._send(res)
            return
        if path == "/api/tree":
            return self._ok(nodes=module_tree(body.get("module", "struct")))
        self._err("接口不存在", 404)

    @staticmethod
    def _nav_menus():
        return [
            {"id": "home", "name": "首页", "icon": "fa fa-home", "url": "/admin/home", "type": "item"},
            {"id": "system", "name": "系统管理", "icon": "fa fa-cog", "children": [
                {"id": "config_site", "name": "网站设置", "url": "/admin/config/site"},
                {"id": "config", "name": "参数配置", "url": "/admin/config/index"},
                {"id": "dict", "name": "字典管理", "url": "/admin/dict/index"},
                {"id": "redtype", "name": "跳转模块", "url": "/admin/redtype/index"},
                {"id": "adposition", "name": "推荐位置", "url": "/admin/adposition/index"},
                {"id": "notice", "name": "通知公告", "url": "/admin/notice/index"},
                {"id": "adlist", "name": "推荐信息", "url": "/admin/adlist/index"},
            ]},
            {"id": "auth", "name": "权限管理", "icon": "fa fa-id-card-o", "children": [
                {"id": "admin", "name": "人员管理", "url": "/admin/admin/index"},
                {"id": "role", "name": "角色管理", "url": "/admin/role/index"},
                {"id": "struct", "name": "组织架构", "url": "/admin/struct/index"},
                {"id": "menu", "name": "菜单管理", "url": "/admin/menu/index"},
                {"id": "loginlog", "name": "登录日志", "url": "/admin/loginlog/index"},
            ]},
            {"id": "website", "name": "网站管理", "icon": "fa fa-globe", "children": [
                {"id": "weblist", "name": "内容信息", "url": "/admin/weblist/index"},
                {"id": "webad", "name": "接口管理", "url": "/admin/webad/index"},
                {"id": "staticapi", "name": "静态接口管理", "url": "/admin/staticapi/index"},
                {"id": "website", "name": "站点管理", "url": "/admin/website/index"},
                {"id": "webcat", "name": "栏目菜单", "url": "/admin/webcat/index"},
                {"id": "webpos", "name": "广告位置", "url": "/admin/webpos/index"},
            ]},
            {"id": "wechat", "name": "微信应用", "icon": "fa fa-weixin", "children": [
                {"id": "wall", "name": "现场抽奖", "url": "/admin/wall/index"},
            ]},
            {"id": "official", "name": "官方网站", "icon": "fa fa-send", "url": "http://www.j6f.cn", "blank": True},
        ]


def main():
    db.init_db()
    ThreadingHTTPServer.allow_reuse_address = True
    httpd = ThreadingHTTPServer(("127.0.0.1", PORT), Handler)
    print("=" * 56)
    print("  ruoyi-sqlite / 若依 HTML + SQLite 版")
    print(f"  访问地址: http://127.0.0.1:{PORT}")
    print("  默认账号: ceshi   默认密码: 123456  (验证码必填)")
    print(f"  数据库:   {db.DB_PATH}")
    print("  按 Ctrl+C 停止服务")
    print("=" * 56)
    try:
        httpd.serve_forever()
    except KeyboardInterrupt:
        print("\n服务已停止")
    finally:
        httpd.server_close()


if __name__ == "__main__":
    main()
