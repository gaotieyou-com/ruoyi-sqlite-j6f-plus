# -*- coding: utf-8 -*-
"""小程序轻量化后台 · Python 本地预览服务同功能实现（仅标准库）"""
import os, re, io, csv, json, time, secrets, zipfile
import xml.etree.ElementTree as ET
import urllib.parse
import db

BASE = db.BASE_DIR
DATA_DIR = db.DATA_DIR
UPLOAD_DIR = db.UPLOAD_DIR
MAX_IMPORT_ROWS = 20000
MAX_UPLOAD_SIZE = 10 * 1024 * 1024


def now_str():
    return time.strftime("%Y-%m-%d %H:%M:%S")


def base_url(handler):
    host = handler.headers.get("Host", "127.0.0.1")
    return "http://" + host


def mp_out(handler, data, code=0, msg="ok", extra=None):
    meta = {"time": now_str(), "timestamp": int(time.time())}
    if extra:
        meta.update(extra)
    handler._send({"code": int(code), "msg": msg, "data": data, "meta": meta})


def mp_err(handler, msg, code=400):
    mp_out(handler, None, code, msg)


def user_role_ids(conn, user):
    ids = [str(r[0]) for r in conn.execute(
        'SELECT role_id FROM sys_admin_role WHERE admin_id=?', (str(user.get("id", "0")),)).fetchall()]
    row = conn.execute('SELECT roleid FROM sys_admin WHERE id=?', (int(user.get("id", 0) or 0),)).fetchone()
    if row:
        for x in re.split(r"[,，]", str(row[0] or "")):
            x = x.strip()
            if x and x not in ids:
                ids.append(x)
    if user.get("username") == "admin":
        ids.append("1")
    return ids


def is_super_admin(conn, user):
    if user.get("username") == "admin":
        return True
    for rid in user_role_ids(conn, user):
        row = conn.execute('SELECT rolekey FROM sys_role WHERE id=?', (rid,)).fetchone()
        if row and row[0] in ("administrator", "admin"):
            return True
    return False


def user_perms(conn, user):
    out = []
    if is_super_admin(conn, user):
        for r in conn.execute('SELECT perms FROM sys_menu WHERE perms <> ""').fetchall():
            out.append(str(r[0]))
        return list(set(out))
    for rid in user_role_ids(conn, user):
        for r in conn.execute(
            'SELECT m.perms FROM sys_role_menu rm JOIN sys_menu m ON m.id = rm.menu_id '
            'WHERE rm.role_id = ? AND m.perms <> ""', (rid,)).fetchall():
            out.append(str(r[0]))
    return list(set(out))


def require_perm(handler, conn, sess, perm):
    if not handler._require_auth(sess):
        return False
    u = sess["user"]
    if is_super_admin(conn, u):
        return True
    perms = user_perms(conn, u)
    if perm not in perms and "*" not in perms:
        handler._err("无权限执行此操作（需要：" + perm + "）", 403)
        return False
    return True


def nav_menus(conn, user):
    all_menus = [
        {"id": "home", "name": "首页", "icon": "fa fa-home", "url": "/admin/home", "type": "item"},
        {"id": "mpdata", "name": "小程序数据", "icon": "fa fa-weixin", "children": [
            {"id": "mp_dataset", "name": "文字接口配置", "url": "/admin/mp_dataset/index", "perm": "mp:dataset:index"},
            {"id": "mp_apilist", "name": "接口清单生成", "url": "/admin/mp_apilist/index", "perm": "mp:apilist:index"},
            {"id": "mp_static", "name": "静态 JSON 下载", "url": "/admin/mp_static/index", "perm": "mp:static:index"},
            {"id": "mp_images", "name": "图片素材", "url": "/admin/mp_images/index", "perm": "mp:images:index"},
        ]},
        {"id": "mpguide", "name": "备案助手", "icon": "fa fa-book", "children": [
            {"id": "mp_guide", "name": "小程序备案教程", "url": "/admin/mp_guide/index", "perm": "mp:guide:index"},
        ]},
        {"id": "auth", "name": "权限管理", "icon": "fa fa-id-card-o", "children": [
            {"id": "admin", "name": "人员管理", "url": "/admin/admin/index", "perm": "admin:admin:index"},
            {"id": "role", "name": "角色管理", "url": "/admin/role/index", "perm": "admin:role:index"},
            {"id": "menu", "name": "菜单权限", "url": "/admin/menu/index", "perm": "admin:menu:index"},
            {"id": "struct", "name": "组织架构", "url": "/admin/struct/index", "perm": "admin:struct:index"},
            {"id": "loginlog", "name": "登录日志", "url": "/admin/loginlog/index", "perm": "admin:loginlog:index"},
        ]},
        {"id": "system", "name": "系统管理", "icon": "fa fa-cog", "children": [
            {"id": "config_site", "name": "网站设置", "url": "/admin/config/site", "perm": "admin:config:site"},
            {"id": "config", "name": "参数配置", "url": "/admin/config/index", "perm": "admin:config:index"},
            {"id": "dict", "name": "字典管理", "url": "/admin/dict/index", "perm": "admin:dict:index"},
            {"id": "notice", "name": "通知公告", "url": "/admin/notice/index", "perm": "admin:notice:index"},
        ]},
        {"id": "website", "name": "内容管理", "icon": "fa fa-globe", "children": [
            {"id": "weblist", "name": "内容信息", "url": "/admin/weblist/index", "perm": "admin:weblist:index"},
            {"id": "staticapi", "name": "内置接口测试", "url": "/admin/staticapi/index", "perm": "admin:webad:index"},
            {"id": "website", "name": "站点管理", "url": "/admin/website/index", "perm": "admin:website:index"},
            {"id": "webcat", "name": "栏目菜单", "url": "/admin/webcat/index", "perm": "admin:webcat:index"},
        ]},
        {"id": "official", "name": "微信公众平台", "icon": "fa fa-external-link", "url": "https://mp.weixin.qq.com/", "blank": True},
    ]
    perms = user_perms(conn, user)
    super_admin = is_super_admin(conn, user)
    out = []
    for m in all_menus:
        if "children" in m:
            kids = [c for c in m["children"] if super_admin or "perm" not in c or c["perm"] in perms]
            if kids:
                m["children"] = kids
                out.append(m)
        else:
            out.append(m)
    return out


def safe_code(code):
    code = str(code or "").strip().lower()
    return code if re.match(r"^[a-z0-9][a-z0-9_-]{0,63}$", code) else ""


def ds_by_code(conn, code):
    code = safe_code(code)
    if not code:
        return None
    return conn.execute('SELECT * FROM mp_dataset WHERE code=?', (code,)).fetchone()


def fields_of(ds):
    try:
        f = json.loads(ds["fields_json"] or "[]")
        return f if isinstance(f, list) else []
    except Exception:
        return []


def ds_rows(conn, ds, q):
    rows = conn.execute('SELECT * FROM mp_dataset_row WHERE dataset_id=? ORDER BY CAST(sort AS INTEGER), id',
                        (str(ds["id"]),)).fetchall()
    fields = []
    items = []
    keyword = str(q.get("keyword", [""])[0] if isinstance(q.get("keyword"), list) else q.get("keyword", "")).strip()
    filters = []
    for k, v in q.items():
        if not v:
            continue
        v = v[0] if isinstance(v, list) else v
        m = re.match(r"^like\[(.+)\]$", k)
        if m:
            filters.append(("like", m.group(1), str(v)))
        else:
            m = re.match(r"^where\[(.+)\]$", k)
            if m:
                filters.append(("where", m.group(1), str(v)))
    for r in rows:
        try:
            d = json.loads(r["data_json"] or "{}")
            if not isinstance(d, dict):
                d = {}
        except Exception:
            d = {}
        for k in d:
            if k not in fields:
                fields.append(k)
        if keyword and not any(keyword.lower() in str(v).lower() for v in d.values()):
            continue
        ok = True
        for mode, key, val in filters:
            cur = str(d.get(key, "")).lower()
            if mode == "like" and val.lower() not in cur:
                ok = False; break
            if mode == "where" and cur != val.lower():
                ok = False; break
        if not ok:
            continue
        d["_id"] = str(r["id"])
        items.append(d)
    sort = str(q.get("sort", [""])[0] if isinstance(q.get("sort"), list) else q.get("sort", ""))
    if sort and sort != "_id" and sort in fields:
        order = str(q.get("order", ["asc"])[0] if isinstance(q.get("order"), list) else q.get("order", "asc"))
        desc = order.lower() == "desc"
        items.sort(key=lambda x: str(x.get(sort, "")), reverse=desc)
    def qi(key, default):
        v = q.get(key, default)
        v = v[0] if isinstance(v, list) else v
        return int(v or default)
    total = len(items)
    page = max(1, qi("page", 1))
    limit = max(1, min(500, qi("limit", 20)))
    return {"total": total, "page": page, "limit": limit, "fields": fields,
            "rows": items[(page - 1) * limit: page * limit]}


def dataset_payload(conn, ds, q):
    data = ds_rows(conn, ds, q)
    fields = fields_of(ds) or data["fields"]
    return {"code": ds["code"], "name": ds["name"], "description": ds["description"],
            "fields": fields, "total": data["total"], "page": data["page"], "limit": data["limit"],
            "rows": data["rows"]}


def mp_log(conn, code, query, status, ip):
    try:
        conn.execute('INSERT INTO mp_apilog (code,query,ip,status,create_time) VALUES (?,?,?,?,?)',
                     (str(code), str(query)[:500], ip, str(status), now_str()))
        conn.commit()
    except Exception:
        pass


def api_list(conn, base):
    api = base + "/api.php?r="
    out = [
        {"name": "接口列表 JSON", "code": "mp/list", "method": "GET", "url": api + "mp/list",
         "params": "", "desc": "返回全部已启用的文字接口清单与链接", "type": "system"},
        {"name": "完整接口清单", "code": "mp/manifest", "method": "GET", "url": api + "mp/manifest",
         "params": "", "desc": "一次性返回文字接口、图片、备案教程与静态 JSON 地址", "type": "system"},
        {"name": "图片素材列表", "code": "mp/images", "method": "GET", "url": api + "mp/images",
         "params": "group=default&page=1&limit=20", "desc": "供小程序获取图片直链", "type": "image"},
        {"name": "小程序备案教程", "code": "mp/guide", "method": "GET", "url": api + "mp/guide",
         "params": "id=&category=", "desc": "获取备案教程列表或详情", "type": "guide"},
    ]
    for ds in conn.execute("SELECT * FROM mp_dataset WHERE status='1' ORDER BY id").fetchall():
        out.append({"name": ds["name"], "code": ds["code"], "method": "GET",
                    "url": api + "mp/get&code=" + ds["code"],
                    "params": "page=1&limit=20&keyword=&where[字段]=值&like[字段]=值",
                    "desc": ds["description"] or "文字接口数据查询", "type": "dataset",
                    "fields": fields_of(ds),
                    "static_url": base + "/data/" + ds["code"] + ".json"
                    if os.path.isfile(os.path.join(DATA_DIR, ds["code"] + ".json")) else ""})
    return out


def build_static(conn, base, codes=None):
    os.makedirs(DATA_DIR, exist_ok=True)
    if codes:
        targets = [ds_by_code(conn, c) for c in codes]
        targets = [d for d in targets if d]
    else:
        targets = conn.execute("SELECT * FROM mp_dataset WHERE status='1' ORDER BY id").fetchall()
    built = []
    for ds in targets:
        payload = dataset_payload(conn, ds, {"page": 1, "limit": 500})
        out = {"code": 0, "msg": "ok", "data": payload,
               "meta": {"time": now_str(), "timestamp": int(time.time()), "static": True,
                        "api": "mp/get&code=" + ds["code"]}}
        fp = os.path.join(DATA_DIR, ds["code"] + ".json")
        with open(fp, "w", encoding="utf-8") as f:
            json.dump(out, f, ensure_ascii=False, indent=2)
        built.append({"code": ds["code"], "name": ds["name"], "file": "data/" + ds["code"] + ".json",
                      "url": base + "/data/" + ds["code"] + ".json", "rows": payload["total"]})
    lst = api_list(conn, base)
    with open(os.path.join(DATA_DIR, "api_list.json"), "w", encoding="utf-8") as f:
        json.dump({"code": 0, "msg": "ok", "data": {"base": base, "total": len(lst), "apis": lst},
                   "meta": {"time": now_str(), "timestamp": int(time.time())}}, f, ensure_ascii=False, indent=2)
    with open(os.path.join(DATA_DIR, "api_manifest.json"), "w", encoding="utf-8") as f:
        json.dump({"code": 0, "msg": "ok", "data": {
            "base": base, "apis": lst,
            "images": [dict(r) for r in conn.execute('SELECT id,name,group_name,url,ext,size,create_time FROM mp_image ORDER BY id DESC')],
            "guides": [dict(r) for r in conn.execute("SELECT id,category,title,summary,create_time FROM mp_guide WHERE status='1' ORDER BY sort,id")],
        }, "meta": {"time": now_str(), "timestamp": int(time.time())}}, f, ensure_ascii=False, indent=2)
    return {"success": True, "msg": "已生成 " + str(len(built)) + " 个静态 JSON 文件", "files": built,
            "list_url": base + "/data/api_list.json", "manifest_url": base + "/data/api_manifest.json"}


def parse_table(raw, filename, has_header):
    ext = os.path.splitext(filename or "")[1].lower().lstrip(".")
    lines = []
    if ext == "xlsx":
        lines = parse_xlsx(raw)
    elif ext == "json" or (isinstance(raw, str) and raw.lstrip().startswith(("[", "{"))) or (isinstance(raw, bytes) and raw.lstrip().startswith((b"[", b"{"))):
        d = json.loads(raw)
        if not isinstance(d, list) or not d or not isinstance(d[0], dict):
            raise ValueError("JSON 需要是对象数组，例如 [{\"title\":\"A\"}]")
        keys = []
        for r in d:
            for k in r.keys():
                if k not in keys:
                    keys.append(k)
        lines = [keys] + [[str(r.get(k, "")) for k in keys] for r in d]
    else:
        if isinstance(raw, bytes):
            raw = raw.decode("utf-8", "replace")
        text = raw.lstrip("\ufeff").replace("\r\n", "\n").replace("\r", "\n")
        delim = "\t" if (ext == "tsv" or text.split("\n", 1)[0].count("\t") > text.split("\n", 1)[0].count(",")) else ","
        reader = csv.reader(io.StringIO(text), delimiter=delim)
        lines = [[str(c).strip() for c in row] for row in reader if any(str(c).strip() for c in row)]
    if not lines:
        raise ValueError("表格内容为空")
    if has_header:
        header = lines.pop(0)
    else:
        header = ["字段" + str(i + 1) for i in range(len(lines[0]))]
    fields = []
    for i, h in enumerate(header):
        h = str(h or "").strip() or ("字段" + str(i + 1))
        if h in fields:
            h += "_" + str(i + 1)
        fields.append(h)
    rows = []
    for line in lines:
        row = {f: (str(line[i]) if i < len(line) else "") for i, f in enumerate(fields)}
        if any(v for v in row.values()):
            rows.append(row)
            if len(rows) >= MAX_IMPORT_ROWS:
                break
    return fields, rows


def parse_xlsx(raw):
    import xml.etree.ElementTree as ET
    import zipfile
    try:
        z = zipfile.ZipFile(io.BytesIO(raw))
    except Exception:
        raise ValueError("xlsx 文件无法打开")
    shared = []
    if "xl/sharedStrings.xml" in z.namelist():
        root = ET.fromstring(z.read("xl/sharedStrings.xml"))
        for si in root:
            shared.append("".join(t.text or "" for t in si.iter() if t.tag.endswith("}t") or t.tag == "t"))
    sheet = next((n for n in z.namelist() if re.match(r"^xl/worksheets/sheet\d+\.xml$", n)), None)
    if not sheet:
        raise ValueError("xlsx 缺少工作表")
    root = ET.fromstring(z.read(sheet))
    lines = []
    for row in root.iter():
        if not row.tag.endswith("}row") and row.tag != "row":
            continue
        cells = {}
        for c in row:
            if not (c.tag.endswith("}c") or c.tag == "c"):
                continue
            ref = c.attrib.get("r", "")
            col = re.sub(r"[0-9]", "", ref)
            idx = 0
            for ch in col:
                idx = idx * 26 + (ord(ch) - 64)
            idx = max(0, idx - 1)
            t = c.attrib.get("t", "")
            v = ""
            if t == "inlineStr":
                v = "".join(x.text or "" for x in c.iter() if x.tag.endswith("}t") or x.tag == "t")
            elif t == "s":
                el = next((x for x in c if x.tag.endswith("}v") or x.tag == "v"), None)
                si = int(el.text or 0) if el is not None else 0
                v = shared[si] if si < len(shared) else ""
            else:
                el = next((x for x in c if x.tag.endswith("}v") or x.tag == "v"), None)
                v = el.text or "" if el is not None else ""
            cells[idx] = str(v).strip()
        if cells:
            line = [cells.get(i, "") for i in range(max(cells.keys()) + 1)]
            lines.append(line)
    z.close()
    return lines


def handle_get(handler, r, qs, sess, conn):
    base = base_url(handler)
    # 注意：导出/下载/模板属于需登录的后台路由，不能落入公开 mp/ 分支
    mp_admin_get = ("mp/export/csv", "mp/static/download", "mp/template/csv")
    if r.startswith("mp/") and not r.startswith("mp/admin/") and r not in mp_admin_get:
        def q(key, default=""):
            v = qs.get(key, [default])[0]
            return v
        if r == "mp/list":
            mp_log(conn, r, urllib.parse.urlencode(qs, doseq=True), 0, handler.client_address[0])
            mp_out(handler, api_list(conn, base), 0, "ok", {"api": r})
            return True
        if r == "mp/manifest":
            mp_out(handler, {"base": base, "apis": api_list(conn, base),
                             "images": [dict(x) for x in conn.execute('SELECT id,name,group_name,url,ext,size,create_time FROM mp_image ORDER BY id DESC')],
                             "guides": [dict(x) for x in conn.execute("SELECT id,category,title,summary,create_time FROM mp_guide WHERE status='1' ORDER BY sort,id")]},
                   0, "ok", {"api": r})
            return True
        if r in ("mp/get", "mp/info"):
            ds = ds_by_code(conn, q("code"))
            if not ds or str(ds["status"]) != "1":
                mp_log(conn, q("code"), urllib.parse.urlencode(qs, doseq=True), 404, handler.client_address[0])
                mp_err(handler, "接口不存在或已停用：" + q("code"), 404)
                return True
            if r == "mp/info":
                cnt = conn.execute('SELECT COUNT(*) FROM mp_dataset_row WHERE dataset_id=?', (str(ds["id"]),)).fetchone()[0]
                mp_out(handler, {"code": ds["code"], "name": ds["name"], "description": ds["description"],
                                 "fields": fields_of(ds), "row_count": cnt,
                                 "url": base + "/api.php?r=mp/get&code=" + ds["code"]}, 0, "ok", {"api": r})
                return True
            mp_log(conn, ds["code"], urllib.parse.urlencode(qs, doseq=True), 0, handler.client_address[0])
            mp_out(handler, dataset_payload(conn, ds, qs), 0, "ok", {"api": r, "code": ds["code"]})
            return True
        if r == "mp/images":
            group, page, limit = q("group"), max(1, int(q("page", "1") or 1)), max(1, min(100, int(q("limit", "20") or 20)))
            where, params = "", []
            if group and group != "all":
                where, params = " WHERE group_name = ?", [group]
            total = conn.execute('SELECT COUNT(*) FROM mp_image' + where, params).fetchone()[0]
            rows = [dict(x) for x in conn.execute(
                'SELECT id,name,group_name,url,ext,size,create_time FROM mp_image' + where + ' ORDER BY id DESC LIMIT ? OFFSET ?',
                params + [limit, (page - 1) * limit])]
            mp_out(handler, {"total": total, "page": page, "limit": limit, "rows": rows}, 0, "ok", {"api": r})
            return True
        if r == "mp/guide":
            gid, cat = q("id"), q("category")
            if gid.isdigit():
                row = conn.execute("SELECT * FROM mp_guide WHERE id=? AND status='1'", (int(gid),)).fetchone()
                if not row:
                    mp_err(handler, "教程不存在", 404)
                else:
                    mp_out(handler, dict(row), 0, "ok", {"api": r})
                return True
            where, params = "status='1'", []
            if cat:
                where += " AND category = ?"
                params.append(cat)
            rows = [dict(x) for x in conn.execute('SELECT * FROM mp_guide WHERE ' + where + ' ORDER BY sort, id', params)]
            mp_out(handler, {"total": len(rows), "rows": rows}, 0, "ok", {"api": r})
            return True
        if r == "mp/file":
            name = q("name")
            if not re.match(r"^[a-z0-9_-]+\.json$", name, re.I):
                mp_err(handler, "文件名不合法", 400)
            elif not os.path.isfile(os.path.join(DATA_DIR, name)):
                mp_err(handler, "文件不存在，请先在后台生成", 404)
            else:
                with open(os.path.join(DATA_DIR, name), "rb") as f:
                    handler._send(f.read(), "application/json; charset=utf-8")
            return True
        mp_err(handler, "小程序接口不存在：" + r, 404)
        return True

    if not handler._require_auth(sess):
        return True
    if r == "menu":
        u = sess["user"]
        handler._ok(user={"name": u["realname"], "username": u["username"], "dept": "研发部门"},
                    menus=nav_menus(conn, u), perms=user_perms(conn, u), super_admin=is_super_admin(conn, u))
        return True
    if r == "mp/admin/datasets":
        if not require_perm(handler, conn, sess, "mp:dataset:index"):
            return True
        rows = [dict(x) for x in conn.execute(
            'SELECT d.*, (SELECT COUNT(*) FROM mp_dataset_row r WHERE r.dataset_id = d.id) AS real_count '
            'FROM mp_dataset d ORDER BY d.id DESC')]
        for d in rows:
            d["fields"] = fields_of(d)
            d["api_url"] = base + "/api.php?r=mp/get&code=" + d["code"]
            d["static_url"] = base + "/data/" + d["code"] + ".json"
            d["static_exists"] = "1" if os.path.isfile(os.path.join(DATA_DIR, d["code"] + ".json")) else "0"
        handler._ok(rows=rows, total=len(rows), base_url=base)
        return True
    if r == "mp/admin/rows":
        if not require_perm(handler, conn, sess, "mp:dataset:index"):
            return True
        ds = ds_by_code(conn, qs.get("code", [""])[0])
        if not ds:
            handler._err("接口不存在")
        else:
            handler._ok(**dataset_payload(conn, ds, qs))
        return True
    if r == "mp/admin/images":
        if not require_perm(handler, conn, sess, "mp:images:index"):
            return True
        rows = [dict(x) for x in conn.execute('SELECT * FROM mp_image ORDER BY id DESC')]
        handler._ok(rows=rows, total=len(rows))
        return True
    if r == "mp/admin/guides":
        if not require_perm(handler, conn, sess, "mp:guide:index"):
            return True
        rows = [dict(x) for x in conn.execute('SELECT * FROM mp_guide ORDER BY sort, id')]
        handler._ok(rows=rows, total=len(rows), public_url=base + "/api.php?r=mp/guide")
        return True
    if r == "mp/admin/apilog":
        if not require_perm(handler, conn, sess, "mp:apilist:index"):
            return True
        handler._ok(rows=[dict(x) for x in conn.execute('SELECT * FROM mp_apilog ORDER BY id DESC LIMIT 50')])
        return True
    if r == "mp/export/csv":
        if not require_perm(handler, conn, sess, "mp:dataset:index"):
            return True
        ds = ds_by_code(conn, qs.get("code", [""])[0])
        if not ds:
            handler._err("接口不存在")
        else:
            payload = dataset_payload(conn, ds, {"page": 1, "limit": 500})
            fields = payload["fields"]
            buf = io.StringIO()
            w = csv.DictWriter(buf, fieldnames=fields)
            w.writeheader()
            w.writerows([{k: row.get(k, "") for k in fields} for row in payload["rows"]])
            handler._send(("\ufeff" + buf.getvalue()).encode("utf-8"), "text/csv; charset=utf-8",
                          extra_headers={"Content-Disposition": 'attachment; filename="' + ds["code"] + '.csv"'})
        return True
    if r == "mp/static/download":
        if not require_perm(handler, conn, sess, "mp:static:index"):
            return True
        name = qs.get("name", [""])[0]
        if not re.match(r"^[a-z0-9_-]+\.json$", name, re.I) or not os.path.isfile(os.path.join(DATA_DIR, name)):
            handler._err("文件不存在或名称不合法")
        else:
            with open(os.path.join(DATA_DIR, name), "rb") as f:
                handler._send(f.read(), "application/json; charset=utf-8",
                              extra_headers={"Content-Disposition": 'attachment; filename="' + name + '"'})
        return True
    if r == "mp/template/csv":
        if not require_perm(handler, conn, sess, "mp:dataset:index"):
            return True
        handler._send(("\ufeff" + '"标题","内容","排序","状态"\r\n"第一条文字数据","这里填写正文内容","1","1"\r\n').encode("utf-8"),
                      "text/csv; charset=utf-8", extra_headers={"Content-Disposition": 'attachment; filename="import_template.csv"'})
        return True
    return False


def handle_post(handler, r, body, sess, conn):
    base = base_url(handler)
    if r.startswith("mp/") and not r.startswith("mp/admin/"):
        if r == "mp/dataset/save":
            if not require_perm(handler, conn, sess, "mp:dataset:index"):
                return True
            rid = str(body.get("id") or "").strip()
            code = safe_code(body.get("code"))
            name = str(body.get("name") or "").strip()
            if not code:
                handler._err("接口标识只能由小写字母、数字、下划线、短横线组成")
                return True
            if not name:
                handler._err("请填写接口名称")
                return True
            dup = conn.execute('SELECT id FROM mp_dataset WHERE code=?' + (' AND id<>?' if rid else ''),
                               (code, int(rid)) if rid else (code,)).fetchone()
            if dup:
                handler._err("接口标识已存在：" + code)
                return True
            fields = body.get("fields") or []
            if isinstance(fields, str):
                try:
                    fields = json.loads(fields)
                except Exception:
                    fields = []
            fields = [str(x).strip() for x in fields if str(x).strip()]
            fjson = json.dumps(list(dict.fromkeys(fields)), ensure_ascii=False)
            desc = str(body.get("description") or "").strip()
            status = "0" if str(body.get("status", "1")) == "0" else "1"
            now = now_str()
            if rid:
                conn.execute('UPDATE mp_dataset SET code=?,name=?,description=?,status=?,fields_json=?,update_time=? WHERE id=?',
                             (code, name, desc, status, fjson, now, int(rid)))
                handler._ok(msg="接口已更新", id=int(rid), code=code)
            else:
                conn.execute('INSERT INTO mp_dataset (code,name,description,fields_json,row_count,status,create_time,update_time) VALUES (?,?,?,?,?,?,?,?)',
                             (code, name, desc, fjson, "0", status, now, now))
                handler._ok(msg="接口已创建", id=conn.execute('SELECT last_insert_rowid()').fetchone()[0], code=code)
            conn.commit()
            return True
        if r == "mp/dataset/delete":
            if not require_perm(handler, conn, sess, "mp:dataset:index"):
                return True
            n = 0
            for rid in body.get("ids") or []:
                if not str(rid).isdigit():
                    continue
                ds = conn.execute('SELECT * FROM mp_dataset WHERE id=?', (int(rid),)).fetchone()
                if not ds:
                    continue
                conn.execute('DELETE FROM mp_dataset_row WHERE dataset_id=?', (str(ds["id"]),))
                conn.execute('DELETE FROM mp_dataset WHERE id=?', (int(rid),))
                fp = os.path.join(DATA_DIR, ds["code"] + ".json")
                if os.path.isfile(fp):
                    os.remove(fp)
                n += 1
            conn.commit()
            handler._ok(msg="已删除 " + str(n) + " 个接口")
            return True
        if r == "mp/import":
            if not require_perm(handler, conn, sess, "mp:dataset:index"):
                return True
            data = dict(body)
            if handler.headers.get("Content-Type", "").startswith("multipart/form-data"):
                data.update(handler._multipart_fields())
                up = handler._multipart_file()
                raw, filename = up[0], up[1]
            else:
                raw = str(data.get("content") or "").encode("utf-8")
                filename = str(data.get("filename") or "paste.tsv")
            if not raw:
                handler._err("请选择表格文件或粘贴表格内容")
                return True
            has_header = str(data.get("has_header", "1")) not in ("0", "false")
            mode = str(data.get("mode") or "replace")
            code = safe_code(data.get("code"))
            name = str(data.get("name") or "").strip()
            desc = str(data.get("description") or "").strip()
            try:
                fields, rows = parse_table(raw, filename, has_header)
            except Exception as e:
                handler._err("表格解析失败：" + str(e))
                return True
            if not rows:
                handler._err("未解析到有效数据行")
                return True
            now = now_str()
            ds = ds_by_code(conn, code) if code else None
            if ds:
                did = ds["id"]
                conn.execute('UPDATE mp_dataset SET name=?,description=?,fields_json=?,status=?,update_time=? WHERE id=?',
                             (name or ds["name"], desc or ds["description"], json.dumps(fields, ensure_ascii=False), "1", now, did))
                if mode != "append":
                    conn.execute('DELETE FROM mp_dataset_row WHERE dataset_id=?', (str(did),))
                start = conn.execute('SELECT COUNT(*) FROM mp_dataset_row WHERE dataset_id=?', (str(did),)).fetchone()[0]
            else:
                code = code or ("api_" + secrets.token_hex(4))
                conn.execute('INSERT INTO mp_dataset (code,name,description,fields_json,row_count,status,create_time,update_time) VALUES (?,?,?,?,?,?,?,?)',
                             (code, name or code, desc, json.dumps(fields, ensure_ascii=False), "0", "1", now, now))
                did = conn.execute('SELECT last_insert_rowid()').fetchone()[0]
                start = 0
            for i, row in enumerate(rows):
                conn.execute('INSERT INTO mp_dataset_row (dataset_id,sort,data_json,create_time,update_time) VALUES (?,?,?,?,?)',
                             (str(did), str(start + i + 1), json.dumps(row, ensure_ascii=False), now, now))
            cnt = conn.execute('SELECT COUNT(*) FROM mp_dataset_row WHERE dataset_id=?', (str(did),)).fetchone()[0]
            conn.execute('UPDATE mp_dataset SET row_count=? WHERE id=?', (str(cnt), did))
            conn.commit()
            handler._ok(msg="导入成功：" + str(len(rows)) + " 行，字段 " + str(len(fields)) + " 个",
                        code=code, id=did, rows=len(rows), fields=fields)
            return True
        if r == "mp/row/save":
            if not require_perm(handler, conn, sess, "mp:dataset:index"):
                return True
            ds = ds_by_code(conn, body.get("code"))
            if not ds:
                handler._err("接口不存在")
                return True
            rid = str(body.get("id") or "").strip()
            clean = {str(k).strip(): ("" if v is None else str(v)) for k, v in (body.get("row") or {}).items()
                     if k not in ("_id", "id")}
            j = json.dumps(clean, ensure_ascii=False)
            now = now_str()
            if rid.isdigit():
                conn.execute('UPDATE mp_dataset_row SET data_json=?,update_time=? WHERE id=? AND dataset_id=?',
                             (j, now, int(rid), str(ds["id"])))
            else:
                sort = conn.execute('SELECT COUNT(*) FROM mp_dataset_row WHERE dataset_id=?', (str(ds["id"]),)).fetchone()[0] + 1
                conn.execute('INSERT INTO mp_dataset_row (dataset_id,sort,data_json,create_time,update_time) VALUES (?,?,?,?,?)',
                             (str(ds["id"]), str(sort), j, now, now))
            cnt = conn.execute('SELECT COUNT(*) FROM mp_dataset_row WHERE dataset_id=?', (str(ds["id"]),)).fetchone()[0]
            conn.execute('UPDATE mp_dataset SET row_count=?,update_time=? WHERE id=?', (str(cnt), now, ds["id"]))
            conn.commit()
            handler._ok(msg="数据已保存")
            return True
        if r == "mp/row/delete":
            if not require_perm(handler, conn, sess, "mp:dataset:index"):
                return True
            ds = ds_by_code(conn, body.get("code"))
            if not ds:
                handler._err("接口不存在")
                return True
            n = 0
            for rid in body.get("ids") or []:
                if str(rid).isdigit():
                    conn.execute('DELETE FROM mp_dataset_row WHERE id=? AND dataset_id=?', (int(rid), str(ds["id"])))
                    n += 1
            cnt = conn.execute('SELECT COUNT(*) FROM mp_dataset_row WHERE dataset_id=?', (str(ds["id"]),)).fetchone()[0]
            conn.execute('UPDATE mp_dataset SET row_count=? WHERE id=?', (str(cnt), ds["id"]))
            conn.commit()
            handler._ok(msg="已删除 " + str(n) + " 行")
            return True
        if r == "mp/static/build":
            if not require_perm(handler, conn, sess, "mp:static:index"):
                return True
            handler._send(build_static(conn, base, body.get("codes")))
            return True
        if r == "mp/upload":
            if not require_perm(handler, conn, sess, "mp:images:index"):
                return True
            up = handler._multipart_file()
            raw, filename = up[0], up[1]
            if not raw:
                handler._err("请选择要上传的图片")
                return True
            if len(raw) > MAX_UPLOAD_SIZE:
                handler._err("图片不能超过 10MB")
                return True
            ext = os.path.splitext(filename)[1].lower().lstrip(".")
            if ext not in ("jpg", "jpeg", "png", "gif", "webp"):
                handler._err("仅支持 jpg / png / gif / webp 图片")
                return True
            sub = time.strftime("%Ym")
            folder = os.path.join(UPLOAD_DIR, sub)
            os.makedirs(folder, exist_ok=True)
            fname = secrets.token_hex(8) + "." + ext
            with open(os.path.join(folder, fname), "wb") as f:
                f.write(raw)
            path = "uploads/" + sub + "/" + fname
            url = base + "/" + path
            fields = handler._multipart_fields()
            group = str(fields.get("group") or body.get("group") or "default")
            name = str(fields.get("name") or body.get("name") or os.path.splitext(filename)[0])
            conn.execute('INSERT INTO mp_image (name,group_name,path,url,ext,size,create_time) VALUES (?,?,?,?,?,?,?)',
                         (name, group, path, url, ext, str(len(raw)), now_str()))
            conn.commit()
            row = dict(conn.execute('SELECT * FROM mp_image WHERE id=?', (conn.execute('SELECT last_insert_rowid()').fetchone()[0],)).fetchone())
            handler._ok(msg="图片上传成功", row=row)
            return True
        if r == "mp/image/delete":
            if not require_perm(handler, conn, sess, "mp:images:index"):
                return True
            n = 0
            for rid in body.get("ids") or []:
                if not str(rid).isdigit():
                    continue
                row = conn.execute('SELECT * FROM mp_image WHERE id=?', (int(rid),)).fetchone()
                if not row:
                    continue
                conn.execute('DELETE FROM mp_image WHERE id=?', (int(rid),))
                fp = os.path.abspath(os.path.join(BASE, str(row["path"]).lstrip("/")))
                up = os.path.abspath(UPLOAD_DIR)
                if fp.startswith(up + os.sep) and os.path.isfile(fp):
                    os.remove(fp)
                n += 1
            conn.commit()
            handler._ok(msg="已删除 " + str(n) + " 张图片")
            return True
        if r == "mp/guide/save":
            if not require_perm(handler, conn, sess, "mp:guide:index"):
                return True
            rid = str(body.get("id") or "").strip()
            title = str(body.get("title") or "").strip()
            if not title:
                handler._err("请填写教程标题")
                return True
            cat = str(body.get("category") or "备案流程").strip()
            summary = str(body.get("summary") or "").strip()
            content = str(body.get("content") or "")
            sort = str(int(body.get("sort") or 0))
            status = "0" if str(body.get("status", "1")) == "0" else "1"
            now = now_str()
            if rid.isdigit():
                conn.execute('UPDATE mp_guide SET category=?,title=?,summary=?,content=?,sort=?,status=?,update_time=? WHERE id=?',
                             (cat, title, summary, content, sort, status, now, int(rid)))
            else:
                conn.execute('INSERT INTO mp_guide (category,title,summary,content,sort,status,create_time,update_time) VALUES (?,?,?,?,?,?,?,?)',
                             (cat, title, summary, content, sort, status, now, now))
            conn.commit()
            handler._ok(msg="教程已保存")
            return True
        if r == "mp/guide/delete":
            if not require_perm(handler, conn, sess, "mp:guide:index"):
                return True
            n = 0
            for rid in body.get("ids") or []:
                if str(rid).isdigit():
                    conn.execute('DELETE FROM mp_guide WHERE id=?', (int(rid),))
                    n += 1
            conn.commit()
            handler._ok(msg="已删除 " + str(n) + " 篇教程")
            return True
        if r == "mp/apilog/clear":
            if not require_perm(handler, conn, sess, "mp:apilist:index"):
                return True
            conn.execute('DELETE FROM mp_apilog')
            conn.commit()
            handler._ok(msg="调用日志已清空")
            return True
        handler._err("小程序管理接口不存在：" + r, 404)
        return True
    return False


def admin_save_enhanced(conn, row):
    rid = str(row.get("id") or "").strip()
    pwd = str(row.get("password") or "").strip()
    data = {k: ("" if v is None else str(v)) for k, v in row.items() if k != "id"}
    if pwd:
        data["password"] = db.hash_password(pwd)
    elif rid:
        data.pop("password", None)
    else:
        data["password"] = db.hash_password("123456")
    cols = set(db.table_columns(conn, "sys_admin"))
    data = {k: v for k, v in data.items() if k in cols}
    if rid:
        sets = ", ".join(f'"{k}" = ?' for k in data)
        conn.execute(f'UPDATE sys_admin SET {sets} WHERE id = ?', list(data.values()) + [int(rid)])
        aid = int(rid)
        msg = "修改成功"
    else:
        keys = list(data.keys())
        cur = conn.execute(f'INSERT INTO sys_admin ({", ".join(db.fchr(k) for k in keys)}) VALUES ({", ".join("?" for _ in keys)})',
                           [data[k] for k in keys])
        aid = cur.lastrowid
        msg = "新增成功"
    if row.get("role"):
        ro = conn.execute('SELECT id,name FROM sys_role WHERE id=?', (int(row["role"]),)).fetchone()
        conn.execute('UPDATE sys_admin SET roleid=?,rolename=? WHERE id=?',
                     (str(ro[0]) if ro else "", str(ro[1]) if ro else "", aid))
        conn.execute('DELETE FROM sys_admin_role WHERE admin_id=?', (str(aid),))
        if ro:
            conn.execute('INSERT INTO sys_admin_role (admin_id,role_id) VALUES (?,?)', (str(aid), str(ro[0])))
    if row.get("struct"):
        so = conn.execute('SELECT id,name FROM sys_struct WHERE id=?', (int(row["struct"]),)).fetchone()
        conn.execute('UPDATE sys_admin SET structid=?,structname=? WHERE id=?',
                     (str(so[0]) if so else "", str(so[1]) if so else "", aid))
        conn.execute('DELETE FROM sys_admin_struct WHERE admin_id=?', (str(aid),))
        if so:
            conn.execute('INSERT INTO sys_admin_struct (admin_id,struct_id) VALUES (?,?)', (str(aid), str(so[0])))
    conn.commit()
    return {"success": True, "code": 0, "msg": msg, "id": aid}
