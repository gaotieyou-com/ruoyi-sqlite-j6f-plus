<?php
/**
 * 固定根域名版扩展模块（PHP 5.6+）
 * - 固定 BASE_URL：http://127.0.0.1
 * - 三类根路径：/api/{接口编码}、/uploads/{随机哈希文件名}、/data/{表名}.json
 * - 预留视频接口：/api/video、/api/video/{接口编码}
 * - 共用现有后端与同一个 SQLite 数据库，不做“一项目一库 + 子路径多库分发”
 * - 唯一新增业务控制表：mp_account_plan（账号套餐与到期时间表）
 *
 * 注意：本文件由 api.php 加载，禁止直接在浏览器访问。
 */
if (!defined('BASE_DIR')) {
    header('HTTP/1.1 403 Forbidden');
    exit('Forbidden');
}

/* 公开基础地址：默认留空 = Web 请求自动识别当前访问域名（本地即 http://127.0.0.1），无 HTTP_HOST 时回退 http://127.0.0.1。
   如需固定为自己的域名，可改为 'https://your-domain.com'，或设置环境变量 J6F_BASE_URL。 */
if (!defined('MP_PUBLIC_BASE')) define('MP_PUBLIC_BASE', '');

require_once __DIR__ . '/mp_ct.php';

function j6f_public_base() {
    $clean = function ($u) { return rtrim(preg_replace('/[^a-zA-Z0-9:\\/\.\-_]/', '', trim((string)$u)), '/'); };
    $env = getenv('J6F_BASE_URL');
    if (is_string($env) && trim($env) !== '') return $clean($env);
    $base = $clean(MP_PUBLIC_BASE);
    if ($base !== '') return $base;
    $host = isset($_SERVER['HTTP_HOST']) ? trim((string)$_SERVER['HTTP_HOST']) : '';
    if ($host !== '') {
        $https = (!empty($_SERVER['HTTPS']) && strtolower((string)$_SERVER['HTTPS']) !== 'off')
            || (isset($_SERVER['HTTP_X_FORWARDED_PROTO']) && strtolower((string)$_SERVER['HTTP_X_FORWARDED_PROTO']) === 'https')
            || (isset($_SERVER['SERVER_PORT']) && intval($_SERVER['SERVER_PORT']) === 443);
        return ($https ? 'https://' : 'http://') . $clean($host);
    }
    return 'http://127.0.0.1';
}

function j6f_reserved_codes() {
    return array('video', 'images', 'manifest', 'guide', 'feedback');
}

function j6f_templates() {
    static $cache = null;
    if ($cache !== null) return $cache;
    $fp = BASE_DIR . '/mp_doc_templates.json';
    $data = is_file($fp) ? json_decode(@file_get_contents($fp), true) : null;
    $cache = is_array($data) ? $data : array();
    return $cache;
}

function j6f_sdk_js_source() {
    $candidates = array(BASE_DIR . '/static/api.js', dirname(BASE_DIR) . '/api.js');
    $src = "var BASE_URL = 'http://127.0.0.1';\n";
    foreach ($candidates as $fp) {
        if (is_file($fp)) { $src = (string)@file_get_contents($fp); break; }
    }
    /* 下载 api.js 时自动写入当前后台访问的基础地址（本地默认 http://127.0.0.1） */
    $base = j6f_public_base();
    $replaced = preg_replace("/var BASE_URL = '[^']*';/", "var BASE_URL = '" . $base . "';", $src, 1);
    return $replaced !== null ? $replaced : $src;
}

function j6f_random_bytes16() {
    if (function_exists('openssl_random_pseudo_bytes')) {
        $b = openssl_random_pseudo_bytes(16);
        if (is_string($b) && strlen($b) === 16) return $b;
    }
    return substr(pack('H*', md5(uniqid((string)mt_rand(), true))), 0, 16);
}

function j6f_random_hex32() {
    if (function_exists('openssl_random_pseudo_bytes')) {
        $b = openssl_random_pseudo_bytes(16);
        if (is_string($b) && strlen($b) === 16) return bin2hex($b);
    }
    return substr(md5(uniqid((string)mt_rand(), true)), 0, 16) . substr(md5((string)microtime(true) . mt_rand()), 0, 16);
}

/* ---------------- 数据库结构升级与菜单 ---------------- */

/* ---------------- 菜单权限与数据归属公共辅助 ---------------- */

function j6f_current_owner() {
    return (isset($_SESSION['user']['username']) && $_SESSION['user']['username'] !== '')
        ? (string)$_SESSION['user']['username'] : 'admin';
}

function j6f_ordinary_perms() {
    return array(
        'mp:apilist:index', 'mp:static:index', 'mp:static:build',
        'mp:images:index', 'mp:images:upload',
        'mp:feedback:index', 'mp:feedback:edit', 'mp:feedback:delete',
        'mp:download:index', 'mp:guide:index', 'mp:guide:edit'
    );
}

function j6f_ordinary_menu_ids() {
    return array('200', '202', '203', '204', '206', '207', '210', '211', '20301', '20401', '21101', '20601', '20602');
}

function j6f_require_module_access($db, $module, $action) {
    $u = require_auth();
    if (is_super_admin($db, $u)) return $u;
    err('当前账号无权限访问系统管理模块（仅允许使用小程序数据相关功能）', 403);
}

function j6f_ensure_static_owner_table($db) {
    $db->exec_sql('CREATE TABLE IF NOT EXISTS "mp_static_owner" (
        "file_key" TEXT PRIMARY KEY,
        "owner" TEXT NOT NULL DEFAULT "",
        "create_time" TEXT NOT NULL DEFAULT "",
        "update_time" TEXT NOT NULL DEFAULT ""
    )');
    static $scanned = false;
    if ($scanned) return;
    $scanned = true;
    if (!is_dir(DATA_DIR)) return;
    $files = glob(DATA_DIR . '/*.json');
    if (!is_array($files)) return;
    foreach ($files as $fp) {
        $key = j6f_static_key(basename($fp, '.json'));
        if ($key === '' || in_array($key, j6f_static_sys_keys(), true)) continue;
        if ($db->one('SELECT file_key FROM mp_static_owner WHERE file_key=?', array($key))) continue;
        $owner = 'admin';
        $ds = $db->one('SELECT owner FROM mp_dataset WHERE code=? LIMIT 1', array($key));
        if ($ds && isset($ds['owner']) && (string)$ds['owner'] !== '') $owner = (string)$ds['owner'];
        $now = now_str();
        $db->run('INSERT OR IGNORE INTO mp_static_owner (file_key,owner,create_time,update_time) VALUES (?,?,?,?)',
            array($key, $owner, $now, $now));
    }
    $db->run("UPDATE mp_static_owner SET owner='admin' WHERE owner IS NULL OR owner=''");
}

function j6f_static_file_owner($db, $key) {
    j6f_ensure_static_owner_table($db);
    $r = $db->one('SELECT owner FROM mp_static_owner WHERE file_key=?', array((string)$key));
    return $r && isset($r['owner']) ? (string)$r['owner'] : '';
}

function j6f_claim_static_file($db, $key, $owner) {
    $now = now_str();
    $exist = $db->one('SELECT file_key FROM mp_static_owner WHERE file_key=?', array((string)$key));
    if ($exist) {
        $db->run('UPDATE mp_static_owner SET owner=?, update_time=? WHERE file_key=?', array((string)$owner, $now, (string)$key));
    } else {
        $db->run('INSERT INTO mp_static_owner (file_key,owner,create_time,update_time) VALUES (?,?,?,?)',
            array((string)$key, (string)$owner, $now, $now));
    }
}

function j6f_assert_static_owner($db, $key) {
    $owner = j6f_static_file_owner($db, $key);
    if ($owner === '' || $owner !== j6f_current_owner()) {
        err('无权访问该静态 JSON 文件（只能访问自己上传或生成的静态 JSON）', 403);
    }
}

function j6f_ensure_owner_isolation($db) {
    static $done = false;
    if ($done) return;
    $done = true;
    $now = now_str();
    /* 按需求补齐 cheshi 普通用户（原库中的 ceshi 也保持为普通用户），密码默认 123456 */
    if (!$db->one('SELECT id FROM sys_admin WHERE username=?', array('cheshi'))) {
        $cols = $db->columns('sys_admin');
        $want = array('username' => 'cheshi', 'realname' => '普通用户', 'password' => hash_pwd('123456'),
            'roleid' => '2', 'rolename' => '普通用户', 'status' => '1', 'note' => '普通用户',
            'create_time' => $now, 'update_time' => $now);
        $fs = array(); $ph = array(); $vals = array();
        foreach ($want as $k => $v) {
            if (in_array($k, $cols, true)) { $fs[] = qname($k); $ph[] = '?'; $vals[] = $v; }
        }
        if ($fs) {
            $db->run('INSERT INTO sys_admin (' . implode(',', $fs) . ') VALUES (' . implode(',', $ph) . ')', $vals);
            $aid = (string)$db->last_id();
            if (!$db->one('SELECT admin_id FROM sys_admin_role WHERE admin_id=?', array($aid))) {
                $db->run('INSERT INTO sys_admin_role (admin_id,role_id) VALUES (?,?)', array($aid, '2'));
            }
        }
    }
    $db->run("UPDATE sys_admin SET roleid='2', rolename='普通用户' WHERE username IN ('cheshi','ceshi') AND (roleid IS NULL OR roleid <> '1')");
    if (function_exists('j6f_ct_ensure_schema')) j6f_ct_ensure_schema($db);
    /* 历史无归属数据归到超级管理员名下，防止普通用户看到历史公共资源 */
    $db->run("UPDATE mp_dataset SET owner='admin' WHERE owner IS NULL OR owner=''");
    $db->run("UPDATE mp_image SET owner='admin' WHERE owner IS NULL OR owner=''");
    if ($db->one("SELECT name FROM sqlite_master WHERE type='table' AND name='mp_ct_table'")) {
        $db->run("UPDATE mp_ct_table SET owner='admin' WHERE owner IS NULL OR owner=''");
    }
    $db->run("UPDATE mp_feedback SET owner='admin' WHERE owner IS NULL OR owner=''");
    j6f_ensure_static_owner_table($db);
    /* 清理普通角色 2 的多余后台菜单授权，仅保留小程序业务所需菜单 */
    $allowedIds = j6f_ordinary_menu_ids();
    $marks = implode(',', array_fill(0, count($allowedIds), '?'));
    $delParams = array_merge(array('2'), $allowedIds);
    $db->run('DELETE FROM sys_role_menu WHERE role_id=? AND menu_id NOT IN (' . $marks . ')', $delParams);
    foreach ($allowedIds as $mid) {
        if (!$db->one('SELECT menu_id FROM sys_role_menu WHERE role_id=? AND menu_id=?', array('2', $mid))) {
            $db->run('INSERT INTO sys_role_menu (role_id,menu_id) VALUES (?,?)', array('2', $mid));
        }
    }
}

function j6f_ensure_schema($db) {
    $db->exec_sql('CREATE TABLE IF NOT EXISTS "mp_account_plan" (
        "id" INTEGER PRIMARY KEY AUTOINCREMENT,
        "username" TEXT NOT NULL DEFAULT "",
        "plan_name" TEXT NOT NULL DEFAULT "",
        "max_datasets" TEXT NOT NULL DEFAULT "0",
        "max_rows" TEXT NOT NULL DEFAULT "0",
        "max_images" TEXT NOT NULL DEFAULT "0",
        "expire_time" TEXT NOT NULL DEFAULT "",
        "status" TEXT NOT NULL DEFAULT "1",
        "remark" TEXT NOT NULL DEFAULT "",
        "create_time" TEXT NOT NULL DEFAULT "",
        "update_time" TEXT NOT NULL DEFAULT ""
    )');
    $adds = array(
        array('mp_dataset', 'resource_type', 'table'),
        array('mp_dataset', 'owner', ''),
        array('mp_image', 'owner', '')
    );
    foreach ($adds as $a) {
        $have = $db->columns($a[0]);
        if (!in_array($a[1], $have, true)) {
            $def = $a[2] === '' ? '' : $a[2];
            $db->exec_sql('ALTER TABLE ' . qname($a[0]) . ' ADD COLUMN ' . qname($a[1]) . ' TEXT NOT NULL DEFAULT "' . $def . '"');
        }
    }
    $db->exec_sql("UPDATE mp_dataset SET resource_type='table' WHERE resource_type IS NULL OR resource_type=''");
    $db->exec_sql('CREATE UNIQUE INDEX IF NOT EXISTS "idx_mp_plan_username" ON "mp_account_plan" ("username")');
    j6f_ensure_feedback_tables($db);

    /* 老库同步更新第6篇接口教程为固定根域名口径 */
    $g = $db->one("SELECT id FROM mp_guide WHERE title LIKE '六、%' AND content LIKE '%api.php?r=%' LIMIT 1");
    if ($g) {
        $content = "【固定根地址】\n前端 BASE_URL 只填：http://127.0.0.1\n"
            . "· 表格静态 JSON：http://127.0.0.1/data/{表名}.json（原样返回 JSON 内容）\n"
            . "· 图片：http://127.0.0.1/uploads/xxx.jpg\n"
            . "· 公开接口：http://127.0.0.1/api/images、/api/feedback、/api/guide\n"
            . "· 预留视频接口：http://127.0.0.1/api/video\n\n"
            . "【返回格式说明】\n静态 JSON（/data/*.json）原样返回文件内容（数组或对象）；系统公开接口返回 { code: 0, msg: \"ok\", data: {} } 包装。\n\n"
            . "【后台一键接入】\n进入后台「接口清单生成」页面，可一键下载接口文档(.md)、下载 api.js 或完整 ZIP 接入包，"
            . "并复制面向 WorkBuddy、豆包工作、千问办公 的专用 AI 提示词，让 AI 自动把接口融入小程序项目。\n\n"
            . "【wx.request 示例】\nwx.request({ url: 'http://127.0.0.1/data/demo.json',\n"
            . "  success(res) { console.log(res.data); } });\n\n"
            . "【合法域名】\nrequest 合法域名与 downloadFile 合法域名均配置 http://127.0.0.1。";
        $db->run('UPDATE mp_guide SET summary=?, content=?, update_time=? WHERE id=?', array(
            '固定根域名 http://127.0.0.1，根路径读取静态 JSON、图片和公开接口，支持 api.js 与一键下载接口包。',
            $content, now_str(), $g['id']
        ));
    }
    j6f_ensure_owner_isolation($db);
}

function j6f_ensure_feedback_tables($db) {
    $db->exec_sql('CREATE TABLE IF NOT EXISTS "mp_feedback_config" (
        "id" INTEGER PRIMARY KEY AUTOINCREMENT,
        "slug" TEXT NOT NULL DEFAULT "feedback",
        "title" TEXT NOT NULL DEFAULT "意见反馈",
        "preset" TEXT NOT NULL DEFAULT "feedback",
        "notice" TEXT NOT NULL DEFAULT "",
        "allow_guest" TEXT NOT NULL DEFAULT "1",
        "need_audit" TEXT NOT NULL DEFAULT "1",
        "show_public" TEXT NOT NULL DEFAULT "1",
        "allow_image" TEXT NOT NULL DEFAULT "1",
        "status" TEXT NOT NULL DEFAULT "1",
        "create_time" TEXT NOT NULL DEFAULT "",
        "update_time" TEXT NOT NULL DEFAULT ""
    )');
    $db->exec_sql('CREATE TABLE IF NOT EXISTS "mp_feedback" (
        "id" INTEGER PRIMARY KEY AUTOINCREMENT,
        "slug" TEXT NOT NULL DEFAULT "feedback",
        "category" TEXT NOT NULL DEFAULT "",
        "nickname" TEXT NOT NULL DEFAULT "",
        "contact" TEXT NOT NULL DEFAULT "",
        "openid" TEXT NOT NULL DEFAULT "",
        "content" TEXT NOT NULL DEFAULT "",
        "images" TEXT NOT NULL DEFAULT "[]",
        "reply" TEXT NOT NULL DEFAULT "",
        "reply_by" TEXT NOT NULL DEFAULT "",
        "reply_time" TEXT NOT NULL DEFAULT "",
        "status" TEXT NOT NULL DEFAULT "0",
        "ip" TEXT NOT NULL DEFAULT "",
        "owner" TEXT NOT NULL DEFAULT "",
        "create_time" TEXT NOT NULL DEFAULT "",
        "update_time" TEXT NOT NULL DEFAULT ""
    )');
    $db->exec_sql('CREATE INDEX IF NOT EXISTS "idx_mp_feedback_status" ON "mp_feedback" ("status", "id")');
    $db->exec_sql('CREATE INDEX IF NOT EXISTS "idx_mp_feedback_ip" ON "mp_feedback" ("ip", "id")');
    $has = $db->one('SELECT id FROM "mp_feedback_config" WHERE id=1');
    if (!$has) {
        $now = now_str();
        $db->run('INSERT INTO "mp_feedback_config" (id,slug,title,preset,notice,allow_guest,need_audit,show_public,allow_image,status,create_time,update_time) VALUES (1,?,?,?,?,?,?,?,?,?,?,?)',
            array('feedback', '意见反馈', 'feedback', '感谢您的宝贵意见，我们会尽快查看并回复！', '1', '1', '1', '1', '1', $now, $now));
    }
}

function j6f_feedback_config($db) {
    $row = $db->one('SELECT * FROM "mp_feedback_config" WHERE id=1');
    if ($row) return $row;
    j6f_ensure_feedback_tables($db);
    $row = $db->one('SELECT * FROM "mp_feedback_config" WHERE id=1');
    if ($row) return $row;
    return array('id' => 1, 'slug' => 'feedback', 'title' => '意见反馈', 'preset' => 'feedback',
        'notice' => '感谢您的宝贵意见，我们会尽快查看并回复！', 'allow_guest' => '1', 'need_audit' => '1',
        'show_public' => '1', 'allow_image' => '1', 'status' => '1');
}

function j6f_feedback_menu_title($db) {
    $cfg = j6f_feedback_config($db);
    return trim((string)$cfg['title']) !== '' ? (string)$cfg['title'] : '意见反馈';
}

function j6f_is_feedback_slug($db, $code) {
    $code = strtolower(trim((string)$code));
    if ($code === '') return false;
    if ($code === 'feedback') return true;
    $cfg = j6f_feedback_config($db);
    $slug = strtolower(trim((string)$cfg['slug']));
    return ($slug !== '' && $code === $slug && !in_array($code, j6f_reserved_codes(), true));
}

function j6f_fb_images_decode($raw) {
    if (is_array($raw)) $arr = $raw;
    else {
        $arr = json_decode((string)$raw, true);
        if (!is_array($arr)) $arr = array();
    }
    $out = array();
    foreach ($arr as $u) {
        $u = trim((string)$u);
        if ($u !== '') $out[] = $u;
        if (count($out) >= 6) break;
    }
    return $out;
}

function j6f_fb_strlen($s) {
    if (function_exists('mb_strlen')) return mb_strlen((string)$s, 'UTF-8');
    return strlen((string)$s);
}

function j6f_fb_strcut($s, $n) {
    if (function_exists('mb_substr')) return mb_substr((string)$s, 0, $n, 'UTF-8');
    return substr((string)$s, 0, $n * 3);
}

function j6f_handle_feedback_public_get($db) {
    $cfg = j6f_feedback_config($db);
    $base = j6f_public_base();
    if (strval($cfg['status']) !== '1') mp_err($cfg['title'] . '暂未开放', 403);
    $info = array(
        'title' => $cfg['title'], 'slug' => $cfg['slug'], 'preset' => $cfg['preset'],
        'notice' => $cfg['notice'], 'show_public' => (strval($cfg['show_public']) === '1'),
        'allow_image' => (strval($cfg['allow_image']) === '1'), 'allow_guest' => (strval($cfg['allow_guest']) === '1')
    );
    $type = j6f_q('type');
    $wantCfgOnly = ($type === 'config' || j6f_q('action') === 'config');
    $rows = array(); $total = 0; $page = 1; $limit = 20;
    if (!$wantCfgOnly && strval($cfg['show_public']) === '1') {
        $page = max(1, intval(j6f_q('page', '1')));
        $limit = max(1, min(50, intval(j6f_q('limit', '20'))));
        $cnt = $db->one("SELECT COUNT(*) AS c FROM mp_feedback WHERE status='1'");
        $total = $cnt ? intval($cnt['c']) : 0;
        $raw = $db->all("SELECT * FROM mp_feedback WHERE status='1' ORDER BY id DESC LIMIT ? OFFSET ?",
            array($limit, ($page - 1) * $limit));
        foreach ($raw as $r) {
            $nick = trim((string)$r['nickname']);
            if ($nick === '') $nick = '热心网友';
            $rows[] = array(
                'id' => intval($r['id']), 'category' => (string)$r['category'],
                'nickname' => $nick, 'content' => (string)$r['content'],
                'images' => j6f_fb_images_decode($r['images']), 'reply' => (string)$r['reply'],
                'reply_time' => (string)$r['reply_time'], 'create_time' => (string)$r['create_time']
            );
        }
    }
    $info['total'] = $total; $info['page'] = $page; $info['limit'] = $limit; $info['rows'] = $rows;
    mp_ok($info, 'ok', array('api' => 'api/feedback', 'base' => $base));
    exit;
}

function j6f_handle_feedback_public_post($db, $input) {
    $cfg = j6f_feedback_config($db);
    $base = j6f_public_base();
    if (strval($cfg['status']) !== '1') mp_err($cfg['title'] . '已暂停接收提交', 403);
    if (!is_array($input)) $input = array();
    $content = trim((string)(isset($input['content']) ? $input['content'] : ''));
    $clen = j6f_fb_strlen($content);
    if ($clen < 2 || $clen > 1000) mp_err('反馈内容长度需在 2~1000 字之间', 400);
    $nickname = j6f_fb_strcut(trim((string)(isset($input['nickname']) ? $input['nickname'] : '')), 50);
    $contact = j6f_fb_strcut(trim((string)(isset($input['contact']) ? $input['contact'] : (isset($input['phone']) ? $input['phone'] : ''))), 100);
    $category = j6f_fb_strcut(trim((string)(isset($input['category']) ? $input['category'] : (isset($input['type']) ? $input['type'] : ''))), 30);
    $openid = j6f_fb_strcut(trim((string)(isset($input['openid']) ? $input['openid'] : '')), 64);
    if (strval($cfg['allow_guest']) !== '1' && $contact === '') {
        mp_err('请填写联系方式（微信/手机号），以便我们与您联系', 400);
    }
    $ip = client_ip();
    $dup = $db->one('SELECT create_time FROM mp_feedback WHERE ip=? AND content=? ORDER BY id DESC LIMIT 1', array($ip, $content));
    if ($dup && !empty($dup['create_time'])) {
        $ts = strtotime((string)$dup['create_time']);
        if ($ts && (time() - $ts) < 60) mp_err('相同内容已提交过了，请勿重复提交', 429);
    }
    $images = array();
    if (strval($cfg['allow_image']) === '1') {
        $rawImg = isset($input['images']) ? $input['images'] : array();
        $cand = array();
        if (is_array($rawImg)) {
            $cand = $rawImg;
        } elseif (is_string($rawImg) && trim($rawImg) !== '') {
            $st = trim($rawImg);
            if (substr($st, 0, 1) === '[') {
                $dj = json_decode($st, true);
                $cand = is_array($dj) ? $dj : array($st);
            } else {
                $cand = explode(',', $st);
            }
        }
        foreach ($cand as $u) {
            $u = trim((string)$u);
            if (preg_match('#^https?://#i', $u) || strpos($u, '/uploads/') === 0) $images[] = $u;
            if (count($images) >= 6) break;
        }
    }
    $now = now_str();
    $st = (strval($cfg['need_audit']) === '1') ? '0' : '1';
    /* 归属：登录用户优先归到当前登录账号；也支持显式传入有效后台账号 owner；默认归到 admin */
    $fbOwner = '';
    if (!empty($_SESSION['user']['username'])) {
        $fbOwner = (string)$_SESSION['user']['username'];
    } else {
        $wantOwner = trim((string)(isset($input['owner']) ? $input['owner'] : (isset($input['username']) ? $input['username'] : '')));
        if ($wantOwner !== '' && $db->one('SELECT id FROM sys_admin WHERE username=?', array($wantOwner))) {
            $fbOwner = $wantOwner;
        }
    }
    if ($fbOwner === '') $fbOwner = 'admin';
    $db->run('INSERT INTO mp_feedback (slug,category,nickname,contact,openid,content,images,reply,reply_by,reply_time,status,ip,owner,create_time,update_time) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)',
        array($cfg['slug'], $category, $nickname, $contact, $openid, $content, json_encode($images, JSON_UNESCAPED_UNICODE),
            '', '', '', $st, $ip, $fbOwner, $now, $now));
    $nid = intval($db->last_id());
    try { mp_log($db, 'api/feedback', 'POST submit', 0); } catch (Exception $e) {}
    $msg = ($st === '0' && strval($cfg['show_public']) === '1') ? '提交成功，审核通过后将公开展示' : '提交成功，感谢您的反馈！';
    mp_ok(array('id' => $nid, 'status' => $st, 'audit' => ($st === '0')), $msg, array('api' => 'api/feedback', 'base' => $base));
    exit;
}

function j6f_fb_ids_list($body) {
    $raw = isset($body['ids']) ? $body['ids'] : (isset($body['id']) ? $body['id'] : array());
    $vals = is_array($raw) ? $raw : explode(',', (string)$raw);
    $out = array();
    foreach ($vals as $v) {
        $s = trim((string)$v);
        if ($s !== '' && ctype_digit($s)) $out[] = intval($s);
        if (count($out) >= 200) break;
    }
    return array_values(array_unique($out));
}

function j6f_handle_feedback_admin_get($r, $db) {
    require_perm($db, 'mp:feedback:index');
    $cfg = j6f_feedback_config($db);
    $pubUrl = j6f_public_base() . '/api/feedback';
    $stPlan = j6f_plan_status($db, $_SESSION['user']);
    if ($r === 'mp/admin/feedback/config') {
        ok(array('cfg' => $cfg, 'public_url' => $pubUrl, 'base_url' => j6f_public_base(), 'my_plan' => $stPlan));
    }
    $stFilter = trim((string)(isset($_GET['status']) ? $_GET['status'] : ''));
    $kw = trim((string)(isset($_GET['keyword']) ? $_GET['keyword'] : ''));
    $page = max(1, intval(isset($_GET['page']) ? $_GET['page'] : 1));
    $limit = max(1, min(100, intval(isset($_GET['limit']) ? $_GET['limit'] : 10)));
    $conds = array('owner=?'); $params = array(j6f_current_owner());
    if (in_array($stFilter, array('0', '1', '2'), true)) { $conds[] = 'status=?'; $params[] = $stFilter; }
    if ($kw !== '') {
        $conds[] = '(content LIKE ? OR nickname LIKE ? OR contact LIKE ? OR reply LIKE ? OR category LIKE ?)';
        $like = '%' . $kw . '%';
        array_push($params, $like, $like, $like, $like, $like);
    }
    $where = ' WHERE ' . implode(' AND ', $conds);
    $cnt = $db->one('SELECT COUNT(*) AS c FROM mp_feedback' . $where, $params);
    $total = $cnt ? intval($cnt['c']) : 0;
    $raw = $db->all('SELECT * FROM mp_feedback' . $where . ' ORDER BY id DESC LIMIT ? OFFSET ?', array_merge($params, array($limit, ($page - 1) * $limit)));
    $rows = array();
    foreach ($raw as $d) {
        $d['images_list'] = j6f_fb_images_decode($d['images']);
        $rows[] = $d;
    }
    $stats = array('all' => 0, 'pending' => 0, 'passed' => 0, 'hidden' => 0);
    $sc = $db->all('SELECT status, COUNT(*) AS c FROM mp_feedback WHERE owner=? GROUP BY status', array(j6f_current_owner()));
    foreach ($sc as $item) {
        $c = intval($item['c']);
        $stats['all'] += $c;
        $k = strval($item['status']);
        if ($k === '0') $stats['pending'] = $c;
        elseif ($k === '1') $stats['passed'] = $c;
        elseif ($k === '2') $stats['hidden'] = $c;
    }
    ok(array('rows' => $rows, 'total' => $total, 'page' => $page, 'limit' => $limit, 'stats' => $stats,
        'cfg' => $cfg, 'public_url' => $pubUrl, 'base_url' => j6f_public_base(), 'my_plan' => $stPlan));
    exit;
}

function j6f_handle_feedback_admin_post($r, $body, $db) {
    $u = require_auth();
    if (!is_array($body)) $body = array();
    if ($r === 'mp/feedback/config') {
        require_perm($db, 'mp:feedback:edit');
        if (!is_super_admin($db, $u)) err('意见反馈栏目全局设置仅超级管理员可修改', 403);
        j6f_assert_plan_write($db, $u, 'active');
        $cfg = j6f_feedback_config($db);
        $title = trim((string)(isset($body['title']) ? $body['title'] : ''));
        $slug = strtolower(trim((string)(isset($body['slug']) ? $body['slug'] : '')));
        if ($title === '' || j6f_fb_strlen($title) > 30) err('栏目名称需填写 1~30 个字（如 意见反馈 或 留言板）');
        if (!preg_match('/^[a-z][a-z0-9_-]{0,31}$/', $slug)) err('英文接口标识需以小写字母开头，由小写字母/数字/下划线/短横线组成（如 feedback）');
        $ban = array('video', 'images', 'manifest', 'guide', 'mp', 'login', 'session', 'captcha', 'menu', 'admin', 'api');
        if ($slug !== 'feedback' && in_array($slug, $ban, true)) err('英文标识 ' . $slug . ' 为系统保留编码，请换一个标识（如 feedback / board）');
        if ($slug !== 'feedback' && $db->one('SELECT id FROM mp_dataset WHERE code=?', array($slug))) {
            err('英文标识 ' . $slug . ' 已被现有数据接口占用，请换一个标识');
        }
        $preset = trim((string)(isset($body['preset']) ? $body['preset'] : (isset($cfg['preset']) ? $cfg['preset'] : 'custom')));
        if ($preset === '') $preset = 'custom';
        $notice = j6f_fb_strcut(trim((string)(isset($body['notice']) ? $body['notice'] : $cfg['notice'])), 200);
        $g = function ($k, $def) use ($body, $cfg) {
            return (strval(isset($body[$k]) ? $body[$k] : $cfg[$k]) === '1') ? '1' : '0';
        };
        $now = now_str();
        $db->run('UPDATE mp_feedback_config SET slug=?, title=?, preset=?, notice=?, allow_guest=?, need_audit=?, show_public=?, allow_image=?, status=?, update_time=? WHERE id=?',
            array($slug, $title, $preset, $notice, $g('allow_guest', '1'), $g('need_audit', '1'), $g('show_public', '1'),
                  $g('allow_image', '1'), $g('status', '1'), $now, intval($cfg['id'])));
        $db->run('UPDATE sys_menu SET name=?, update_time=? WHERE id=?', array($title, $now, '206'));
        ok(array('msg' => '栏目设置已保存，左侧菜单名称已同步为「' . $title . '」',
            'cfg' => j6f_feedback_config($db), 'public_url' => j6f_public_base() . '/api/feedback'));
    }
    if ($r === 'mp/feedback/reply') {
        require_perm($db, 'mp:feedback:edit');
        j6f_assert_plan_write($db, $u, 'active');
        $rid = trim((string)(isset($body['id']) ? $body['id'] : ''));
        $curOwner = j6f_current_owner();
        if ($rid === '' || !ctype_digit($rid) || !$db->one('SELECT id FROM mp_feedback WHERE id=? AND owner=?', array(intval($rid), $curOwner))) {
            err('该条记录不存在或不属于当前账号');
        }
        $reply = j6f_fb_strcut(trim((string)(isset($body['reply']) ? $body['reply'] : '')), 2000);
        $st = trim((string)(isset($body['status']) ? $body['status'] : ($reply !== '' ? '1' : '0')));
        if (!in_array($st, array('0', '1', '2'), true)) $st = '1';
        $now = now_str();
        $uname = isset($_SESSION['user']['username']) ? (string)$_SESSION['user']['username'] : '';
        $db->run('UPDATE mp_feedback SET reply=?, reply_by=?, reply_time=?, status=?, update_time=? WHERE id=? AND owner=?',
            array($reply, ($reply !== '' ? $uname : ''), ($reply !== '' ? $now : ''), $st, $now, intval($rid), $curOwner));
        ok('回复与状态已保存');
    }
    if ($r === 'mp/feedback/status' || $r === 'mp/feedback/delete') {
        $perm = ($r === 'mp/feedback/delete') ? 'mp:feedback:delete' : 'mp:feedback:edit';
        require_perm($db, $perm);
        j6f_assert_plan_write($db, $u, 'active');
        $ids = j6f_fb_ids_list($body);
        if (!$ids) err('请先勾选要操作的记录');
        $marks = implode(',', array_fill(0, count($ids), '?'));
        $curOwner = j6f_current_owner();
        if ($r === 'mp/feedback/delete') {
            $params = array_merge($ids, array($curOwner));
            $db->run('DELETE FROM mp_feedback WHERE id IN (' . $marks . ') AND owner=?', $params);
            ok('已删除当前账号名下选中的记录');
        }
        $st = trim((string)(isset($body['status']) ? $body['status'] : '1'));
        if (!in_array($st, array('0', '1', '2'), true)) $st = '1';
        $params = array_merge(array($st, now_str()), $ids, array($curOwner));
        $db->run('UPDATE mp_feedback SET status=?, update_time=? WHERE id IN (' . $marks . ') AND owner=?', $params);
        ok('已更新 ' . count($ids) . ' 条记录状态');
    }
    return false;
}

/* ---------------- 静态 JSON 上传与管理 ---------------- */

function j6f_static_sys_keys() {
    return array('api_list', 'api_manifest');
}

function j6f_static_key($rawName) {
    $name = strtolower(trim((string)$rawName));
    if (substr($name, -5) === '.json') $name = substr($name, 0, -5);
    if (!preg_match('/^[a-z0-9][a-z0-9_-]{0,63}$/', $name)) return '';
    return $name;
}

function j6f_list_static_files($db, $owner = '') {
    j6f_ensure_static_owner_table($db);
    $base = j6f_public_base();
    $dsMap = array();
    $dsRows = $db->all('SELECT code, name FROM mp_dataset');
    foreach ($dsRows as $d) $dsMap[strtolower((string)$d['code'])] = $d['name'];
    $out = array();
    if (is_dir(DATA_DIR)) {
        $files = scandir(DATA_DIR);
        foreach ($files as $fn) {
            if (strtolower(substr($fn, -5)) !== '.json') continue;
            $key = j6f_static_key($fn);
            if ($key === '' || in_array($key, j6f_static_sys_keys(), true)) continue;
            $fp = DATA_DIR . '/' . $key . '.json';
            if (!is_file($fp)) continue;
            $fileOwner = j6f_static_file_owner($db, $key);
            if ($owner !== '' && $fileOwner !== (string)$owner) continue;
            $sz = filesize($fp);
            $isDs = isset($dsMap[$key]);
            $out[] = array(
                'name' => $key . '.json', 'key' => $key, 'size' => $sz,
                'size_text' => ($sz >= 1024 ? sprintf('%.1f KB', $sz / 1024) : $sz . ' B'),
                'update_time' => date('Y-m-d H:i:s', filemtime($fp)),
                'url' => $base . '/data/' . $key . '.json',
                'kind' => ($isDs ? 'dataset' : 'upload'),
                'dataset_name' => ($isDs ? $dsMap[$key] : '')
            );
        }
    }
    usort($out, function ($a, $b) {
        if ($a['kind'] !== $b['kind']) return ($a['kind'] === 'upload') ? -1 : 1;
        return strcmp($a['name'], $b['name']);
    });
    return $out;
}

function j6f_static_extra_files_md($db, $owner = '') {
    $files = j6f_list_static_files($db, $owner);
    $base = j6f_public_base();
    $out = "\n#### 直接上传的静态 JSON 文件（原样返回文件内容，无需登录）\n";
    $has = false;
    foreach ($files as $f) {
        if ($f['kind'] !== 'upload') continue;
        $has = true;
        $out .= '- `' . $f['name'] . '`（' . $f['size_text'] . '）：`GET ' . $f['url'] . "`\n";
    }
    if (!$has) $out .= "- 当前暂无直接上传的静态 JSON 文件（可在后台「静态 JSON」页面上传 `.json` 文件）。\n";
    $out .= "- 注意：上传的静态 JSON 返回文件原始内容（可能是数组 `[...]` 或自定义对象，不一定带 `code:0` 包装），小程序端请直接用 `wx.request({ url: '" . $base . "/data/文件名.json' })` 读取 `res.data`。\n";
    $out .= '- 系统清单也可直接读取：`' . $base . "/data/api_list.json` 与 `" . $base . "/data/api_manifest.json`。\n\n";
    return $out;
}

function j6f_handle_static_admin_get($db) {
    require_perm($db, 'mp:static:index');
    $want = j6f_q('name', '');
    if ($want !== '') {
        $key = j6f_static_key($want);
        $fp = DATA_DIR . '/' . $key . '.json';
        if ($key === '' || !is_file($fp)) err('文件不存在或名称不合法', 404);
        j6f_assert_static_owner($db, $key);
        if (filesize($fp) > 2 * 1024 * 1024) err('文件超过 2MB，请直接下载后查看', 413);
        ok(array('name' => $key . '.json', 'content' => (string)@file_get_contents($fp)));
    }
    ok(array('rows' => j6f_list_static_files($db, j6f_current_owner()), 'my_plan' => j6f_plan_status($db, $_SESSION['user']), 'base_url' => j6f_public_base()));
    exit;
}


function j6f_parse_excel_matrix($raw_bytes, $filename, &$truncated) {
    $truncated = false;
    $name = trim((string)$filename);
    $ext = strtolower(pathinfo($name, PATHINFO_EXTENSION));
    if (!in_array($ext, array('xlsx', 'csv', 'tsv'), true)) {
        throw new Exception('仅支持 .xlsx、.csv、.tsv 格式；旧版 .xls 请先在 Excel/WPS 中另存为 .xlsx');
    }
    $len = strlen($raw_bytes);
    if ($len <= 0) throw new Exception('上传的文件内容为空');
    if ($len > 5 * 1024 * 1024) throw new Exception('Excel 文件不能超过 5MB');
    if ($ext === 'xlsx') {
        $tmp = tempnam(sys_get_temp_dir(), 'j6fx_');
        if (!$tmp) throw new Exception('无法创建临时解析文件');
        file_put_contents($tmp, $raw_bytes);
        try {
            $lines = mp_parse_xlsx($tmp);
        } catch (Exception $e) {
            @unlink($tmp);
            throw $e;
        }
        @unlink($tmp);
        $norm = array();
        foreach ($lines as $row) {
            $nr = array();
            foreach ((array)$row as $c) $nr[] = trim((string)$c);
            $hasVal = false;
            foreach ($nr as $c) { if ($c !== '') { $hasVal = true; break; } }
            if ($hasVal) $norm[] = $nr;
        }
        $lines = $norm;
    } else {
        $delim = ($ext === 'tsv') ? "\t" : '';
        $lines = mp_parse_delimited($raw_bytes, $delim);
    }
    if (!$lines) throw new Exception('表格里没有可转换的数据行');
    if (count($lines) > 20000) { $lines = array_slice($lines, 0, 20000); $truncated = true; }
    $ncols = 0;
    foreach ($lines as $row) $ncols = max($ncols, count($row));
    $ncols = min(100, $ncols);
    $matrix = array();
    foreach ($lines as $row) {
        $nr = array();
        for ($i = 0; $i < $ncols; $i++) $nr[] = isset($row[$i]) ? (string)$row[$i] : '';
        $matrix[] = $nr;
    }
    return $matrix;
}

function j6f_handle_static_admin_post($r, $body, $db) {
    $u = require_auth();
    require_perm($db, 'mp:static:index');
    if ($r !== 'mp/static/excel_parse') j6f_assert_plan_write($db, $u, 'active');
    if (!is_array($body)) $body = array();
    if (!is_dir(DATA_DIR)) @mkdir(DATA_DIR, 0755, true);

    if ($r === 'mp/static/excel_parse') {
        require_perm($db, 'mp:static:index');
        $b64 = isset($body['file_base64']) ? (string)$body['file_base64'] : (isset($body['base64']) ? (string)$body['base64'] : '');
        if (strpos($b64, 'data:') === 0 && strpos($b64, ',') !== false) $b64 = substr($b64, strpos($b64, ',') + 1);
        $raw = base64_decode($b64, false);
        if ($raw === false) err('文件编码解析失败，请重新选择文件', 400);
        $fname = isset($body['filename']) ? (string)$body['filename'] : (isset($body['name']) ? (string)$body['name'] : 'data.xlsx');
        try {
            $matrix = j6f_parse_excel_matrix($raw, $fname, $truncated);
        } catch (Exception $e) {
            err($e->getMessage() ? $e->getMessage() : 'Excel 解析失败', 400);
        }
        ok(array('msg' => '解析成功，可在线预览并生成 JSON', 'matrix' => $matrix,
            'rows_count' => count($matrix), 'cols_count' => count($matrix) ? count($matrix[0]) : 0,
            'truncated' => $truncated));
    }
    if ($r === 'mp/static/upload') {
        $key = j6f_static_key(isset($body['name']) ? $body['name'] : (isset($body['filename']) ? $body['filename'] : ''));
        if ($key === '') err('文件名只能包含字母、数字、下划线、短横线，且以字母或数字开头（会自动转为小写并补 .json）');
        if (in_array($key, j6f_static_sys_keys(), true)) err('api_list 和 api_manifest 是系统清单保留文件名，请换一个文件名');
        $rawContent = isset($body['content']) ? $body['content'] : (isset($body['data']) ? $body['data'] : null);
        $text = '';
        if (is_array($rawContent)) {
            $text = json_encode($rawContent, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
        } elseif (is_string($rawContent)) {
            $st = trim($rawContent);
            if ($st === '') err('JSON 内容不能为空');
            if (strlen($rawContent) > 5 * 1024 * 1024) err('单个 JSON 文件不能超过 5MB');
            $first = substr($st, 0, 1);
            if ($first !== '{' && $first !== '[') err('JSON 根节点需为对象 {} 或数组 []，不支持纯数字/纯字符串/布尔值');
            $decoded = json_decode($rawContent);
            if (json_last_error() !== JSON_ERROR_NONE || ($decoded === null && $st !== 'null')) {
                err('JSON 格式不合法（错误码 ' . json_last_error() . '），请检查引号、逗号或括号是否闭合');
            }
            $text = json_encode($decoded, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
        } else {
            err('请提供 JSON 内容（对象 {} 或数组 []）');
        }
        $fp = DATA_DIR . '/' . $key . '.json';
        $curOwner = j6f_current_owner();
        $existOwner = j6f_static_file_owner($db, $key);
        if (file_exists($fp) && $existOwner !== $curOwner) {
            err('同名文件属于其他账号，不能覆盖（请换一个文件名）', 403);
        }
        $owVal = isset($body['overwrite']) ? $body['overwrite'] : false;
        $ow = ($owVal === true || $owVal === 1 || strval($owVal) === '1' || strtolower(strval($owVal)) === 'true');
        if (file_exists($fp) && !$ow) err('同名文件 ' . $key . '.json 已存在，是否覆盖？', 409);
        @file_put_contents($fp, $text, LOCK_EX);
        j6f_claim_static_file($db, $key, $curOwner);
        $url = j6f_public_base() . '/data/' . $key . '.json';
        ok(array('msg' => '已保存 ' . $key . '.json（公网地址：' . $url . '）', 'name' => $key . '.json', 'url' => $url, 'size' => strlen($text)));
    }
    if ($r === 'mp/static/delete_file') {
        $rawNames = isset($body['names']) ? $body['names'] : array();
        if (is_string($rawNames)) $rawNames = array($rawNames);
        if (!is_array($rawNames) || !$rawNames) {
            $rawNames = isset($body['name']) && $body['name'] !== '' ? array($body['name']) : array();
        }
        $keys = array();
        foreach ($rawNames as $x) {
            $k = j6f_static_key($x);
            if ($k === '' || in_array($k, j6f_static_sys_keys(), true)) err('包含不合法或系统保留的文件名：' . strval($x));
            j6f_assert_static_owner($db, $k);
            $keys[] = $k;
        }
        $n = 0;
        foreach ($keys as $k) {
            $fp = DATA_DIR . '/' . $k . '.json';
            if (is_file($fp) && @unlink($fp)) $n++;
            $db->run('DELETE FROM mp_static_owner WHERE file_key=?', array($k));
        }
        ok('已删除 ' . $n . ' 个静态 JSON 文件');
    }
    return false;
}

function j6f_ensure_menus($db) {
    j6f_ensure_feedback_tables($db);
    $fbTitle = j6f_feedback_menu_title($db);
    $rows = array(
        array('205', '200', '账号套餐与到期', 'C', '/admin/mp_plan/index', 'mp:plan:index', 'fa fa-calendar-check-o', '6', '共用数据库下的账号额度与有效期控制', '1'),
        array('20501', '205', '套餐编辑与续期', 'F', '', 'mp:plan:edit', '', '1', '', '1'),
        array('206', '200', $fbTitle, 'C', '/admin/mp_feedback/index', 'mp:feedback:index', 'fa fa-commenting-o', '5', '自定义名称的意见反馈/留言板栏目', '0'),
        array('20601', '206', '反馈回复与审核', 'F', '', 'mp:feedback:edit', '', '1', '', '0'),
        array('20602', '206', '反馈删除', 'F', '', 'mp:feedback:delete', '', '2', '', '0')
    );
    foreach ($rows as $it) {
        $exists = $db->one('SELECT id FROM sys_menu WHERE id=?', array($it[0]));
        if (!$exists) {
            $db->run('INSERT INTO sys_menu (id,name,parent_id,listsort,url,target,type,status,is_refresh,perms,icon,create_time,update_time,note) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?)',
                array($it[0], $it[2], $it[1], $it[7], $it[4], '0', $it[3], '1', '0', $it[5], $it[6], now_str(), now_str(), $it[8]));
        }
        $roleIds = ($it[9] === '1') ? array('1') : array('1', '2');
        foreach ($roleIds as $rid) {
            $has = $db->one('SELECT menu_id FROM sys_role_menu WHERE role_id=? AND menu_id=?', array($rid, $it[0]));
            if (!$has) $db->run('INSERT INTO sys_role_menu (role_id,menu_id) VALUES (?,?)', array($rid, $it[0]));
        }
    }
    $db->run('UPDATE sys_menu SET name=?, update_time=? WHERE id=?', array($fbTitle, now_str(), '206'));
    $db->run("UPDATE sys_menu SET name='静态 JSON' WHERE id='203' AND name<>'静态 JSON'");
}

/* 扫描 admin/uploads 目录，把磁盘上存在但 mp_image 表里缺失的图片自动补录进数据库（防覆盖/防孤儿丢图） */
function j6f_sync_orphan_images($db) {
    if (!is_dir(UPLOAD_DIR)) return 0;
    $known = array();
    foreach ($db->all('SELECT id, path, url FROM mp_image') as $r) {
        $known[strtolower(j6f_image_rel_path($r))] = true;
    }
    $dirs = array(UPLOAD_DIR);
    foreach (glob(UPLOAD_DIR . '/*', GLOB_ONLYDIR) ?: array() as $d) {
        $bn = basename($d);
        if ($bn === '' || $bn[0] === '.' || is_link($d)) continue;
        $dirs[] = $d;
    }
    $allowed = array('jpg' => 1, 'jpeg' => 1, 'png' => 1, 'gif' => 1, 'webp' => 1);
    $added = 0;
    foreach ($dirs as $dir) {
        $items = @scandir($dir);
        if (!$items) continue;
        foreach ($items as $f) {
            if ($f === '.' || $f === '..' || $f[0] === '.') continue;
            $full = $dir . '/' . $f;
            if (!is_file($full) || is_link($full)) continue;
            $ext = strtolower(pathinfo($f, PATHINFO_EXTENSION));
            if (!isset($allowed[$ext])) continue;
            $rel = 'uploads/' . ltrim(substr(str_replace('\\', '/', $full), strlen(str_replace('\\', '/', UPLOAD_DIR))), '/');
            $rel = preg_replace('#/+#', '/', $rel);
            if (isset($known[strtolower($rel)])) continue;
            if ($db->one('SELECT id FROM mp_image WHERE path = ? LIMIT 1', array($rel))) {
                $known[strtolower($rel)] = true;
                continue;
            }
            try {
                $db->run('INSERT INTO mp_image (name,group_name,path,url,ext,size,owner,create_time) VALUES (?,?,?,?,?,?,?,?)',
                    array(pathinfo($f, PATHINFO_FILENAME), 'default', $rel, j6f_public_base() . '/' . $rel, $ext,
                          (string)(int)@filesize($full), 'admin', date('Y-m-d H:i:s', @filemtime($full) ?: time())));
                $known[strtolower($rel)] = true;
                $added++;
            } catch (Exception $e) {
                /* 单个文件补录失败不阻断列表加载 */
            }
        }
    }
    return $added;
}

/* ---------------- 图片地址归一 ---------------- */

function j6f_image_rel_path($row) {
    $p = isset($row['path']) && $row['path'] !== '' ? $row['path'] : (isset($row['url']) ? $row['url'] : '');
    $p = preg_replace('#^https?://[^/]+/#i', '', trim((string)$p));
    $p = ltrim($p, '/');
    if (strpos($p, 'admin/') === 0) $p = substr($p, 6);
    if (strpos($p, 'uploads/') !== 0) $p = 'uploads/' . $p;
    return $p;
}

function j6f_image_public_url($row) {
    return j6f_public_base() . '/' . j6f_image_rel_path($row);
}

function j6f_image_preview_url($row) {
    /* 后台缩略图预览直接访问 admin/uploads 实体目录，避免依赖根重写是否已生效 */
    return rtrim(mp_base_url(), '/') . '/' . j6f_image_rel_path($row);
}

function j6f_image_public_item($row) {
    return array(
        'id' => isset($row['id']) ? $row['id'] : '',
        'name' => isset($row['name']) ? $row['name'] : '',
        'group_name' => isset($row['group_name']) ? $row['group_name'] : 'default',
        'url' => j6f_image_public_url($row),
        'ext' => isset($row['ext']) ? $row['ext'] : '',
        'size' => isset($row['size']) ? $row['size'] : '',
        'create_time' => isset($row['create_time']) ? $row['create_time'] : ''
    );
}

/* ---------------- 套餐额度与有效期控制 ---------------- */

function j6f_expire_ts($s) {
    $s = trim((string)$s);
    if ($s === '') return 0;
    $ts = strtotime($s);
    return $ts ? intval($ts) : 0;
}

function j6f_clean_expire($v) {
    $s = str_replace('T', ' ', trim((string)$v));
    if ($s === '') return '';
    if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $s)) $s .= ' 23:59:59';
    elseif (preg_match('/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}$/', $s)) $s .= ':00';
    if (!preg_match('/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}$/', $s)) return null;
    if (!strtotime($s)) return null;
    return $s;
}

function j6f_plan_for_user($db, $username) {
    $username = trim((string)$username);
    $row = $db->one('SELECT * FROM mp_account_plan WHERE username = ?', array($username));
    if ($row) return array($row, false);
    if ($username !== '*' && $username !== '') {
        $row = $db->one('SELECT * FROM mp_account_plan WHERE username = ?', array('*'));
        if ($row) return array($row, true);
    }
    return array(null, false);
}

function j6f_plan_status($db, $user) {
    $username = isset($user['username']) ? trim((string)$user['username']) : '';
    $isSuper = $user ? is_super_admin($db, $user) : false;
    list($plan, $isDefault) = j6f_plan_for_user($db, $username);
    $ud = $db->one('SELECT COUNT(*) AS c FROM mp_dataset WHERE owner = ?', array($username));
    $ui = $db->one('SELECT COUNT(*) AS c FROM mp_image WHERE owner = ?', array($username));
    $ur = $db->one('SELECT COALESCE(SUM(CAST(row_count AS INTEGER)),0) AS c FROM mp_dataset WHERE owner = ?', array($username));
    $used = array(
        'datasets' => $ud ? intval($ud['c']) : 0,
        'images' => $ui ? intval($ui['c']) : 0,
        'rows' => $ur ? intval($ur['c']) : 0
    );
    if ($isSuper) {
        return array('username' => $username, 'is_super' => true, 'has_plan' => !empty($plan),
            'plan_name' => '超级管理员（不限额）', 'unlimited' => true, 'active' => true, 'expired' => false,
            'days_left' => null, 'reason' => '', 'expire_time' => $plan ? $plan['expire_time'] : '', 'status' => '1',
            'is_default' => $isDefault, 'limits' => array('datasets' => 0, 'rows' => 0, 'images' => 0),
            'used' => $used, 'now' => now_str());
    }
    if (!$plan) {
        return array('username' => $username, 'is_super' => false, 'has_plan' => false,
            'plan_name' => '默认（未限制）', 'unlimited' => true, 'active' => true, 'expired' => false,
            'days_left' => null, 'reason' => '', 'expire_time' => '', 'status' => '1', 'is_default' => false,
            'limits' => array('datasets' => 0, 'rows' => 0, 'images' => 0), 'used' => $used, 'now' => now_str());
    }
    $now = time();
    $expS = trim((string)$plan['expire_time']);
    $expTs = j6f_expire_ts($expS);
    $expired = ($expTs > 0 && $expTs <= $now);
    $enabled = (strval($plan['status']) === '1');
    $reason = '';
    if (!$enabled) $reason = '账号套餐已停用，请联系管理员开通或续期';
    elseif ($expired) $reason = '账号套餐已于 ' . $expS . ' 到期，请联系管理员续期';
    $daysLeft = $expTs ? (int)ceil(($expTs - $now) / 86400) : null;
    return array('username' => $username, 'is_super' => false, 'has_plan' => true,
        'plan_name' => ($plan['plan_name'] !== '' ? $plan['plan_name'] : '自定义套餐'), 'unlimited' => false,
        'active' => ($enabled && !$expired), 'expired' => $expired, 'days_left' => $daysLeft, 'reason' => $reason,
        'expire_time' => $expS, 'status' => (string)$plan['status'], 'is_default' => $isDefault,
        'limits' => array(
            'datasets' => max(0, intval($plan['max_datasets'])),
            'rows' => max(0, intval($plan['max_rows'])),
            'images' => max(0, intval($plan['max_images']))
        ),
        'used' => $used, 'now' => now_str());
}

function j6f_assert_plan_write($db, $user, $action, $ctx = array()) {
    $st = j6f_plan_status($db, $user);
    if ($st['is_super']) return;
    if (!$st['active']) err($st['reason'] !== '' ? $st['reason'] : '账号套餐不可用，请联系管理员', 403);
    if (!$st['has_plan']) return;
    $lim = $st['limits'];
    if ($action === 'dataset_create' && $lim['datasets'] > 0 && ($st['used']['datasets'] + 1) > $lim['datasets']) {
        err('已达套餐接口数量上限（' . $st['used']['datasets'] . '/' . $lim['datasets'] . '），请删除闲置接口或联系管理员升级套餐', 403);
    }
    if ($action === 'image_upload' && $lim['images'] > 0 && ($st['used']['images'] + 1) > $lim['images']) {
        err('已达套餐图片数量上限（' . $st['used']['images'] . '/' . $lim['images'] . '），请清理图片或联系管理员升级套餐', 403);
    }
    if ($action === 'rows_import' || $action === 'row_create') {
        $cur = isset($ctx['current']) ? max(0, intval($ctx['current'])) : 0;
        $add = isset($ctx['add']) ? max(1, intval($ctx['add'])) : 1;
        if ($lim['rows'] > 0 && ($cur + $add) > $lim['rows']) {
            err('超出套餐单接口数据行数上限（当前 ' . $cur . ' 行 + 本次 ' . $add . ' 行，上限 ' . $lim['rows'] . ' 行），请联系管理员升级套餐', 403);
        }
    }
}

/* ---------------- 公开根路径接口 ---------------- */

function j6f_q($key, $default = '') {
    return isset($_GET[$key]) ? trim((string)$_GET[$key]) : $default;
}

function j6f_video_catalog($db) {
    $base = j6f_public_base();
    $rows = array();
    foreach ($db->all("SELECT * FROM mp_dataset WHERE status = '1' AND resource_type = 'video' ORDER BY id") as $ds) {
        $rows[] = array(
            'code' => $ds['code'], 'name' => $ds['name'], 'description' => $ds['description'],
            'fields' => mp_fields($ds),
            'url' => $base . '/api/video/' . $ds['code'],
            'api_url' => $base . '/api/' . $ds['code'],
            'json_url' => $base . '/data/' . $ds['code'] . '.json'
        );
    }
    return array('base' => $base, 'type' => 'video_index', 'reserved' => true,
        'tip' => '预留视频接口固定目录已启用；当前未配置启用的视频数据源时返回空列表。',
        'total' => count($rows), 'rows' => $rows);
}

function j6f_api_list_root($db, $owner = '') {
    $base = j6f_public_base();
    j6f_ct_ensure_schema($db);
    $out = array();
    $out[] = array('name' => '图片素材列表', 'code' => 'images', 'method' => 'GET', 'url' => $base . '/api/images', 'desc' => '后台图片素材库公开只读列表，支持 group/page/limit');
    $out[] = array('name' => function_exists('j6f_feedback_menu_title') ? j6f_feedback_menu_title($db) : '意见反馈', 'code' => 'feedback', 'method' => 'GET / POST', 'url' => $base . '/api/feedback', 'desc' => '意见反馈公开查询与提交');
    $out[] = array('name' => '视频接口（预留）', 'code' => 'video', 'method' => 'GET', 'url' => $base . '/api/video', 'desc' => '预留视频目录与 /api/video/{编码} 详情，未配置时返回空列表');
    $out[] = array('name' => '备案教程', 'code' => 'guide', 'method' => 'GET', 'url' => $base . '/api/guide', 'desc' => '小程序备案教程公开只读接口');
    $out[] = array('name' => '资源总清单', 'code' => 'manifest', 'method' => 'GET', 'url' => $base . '/api/manifest', 'desc' => '接口与静态资源总清单');
    $ts = ($owner !== '')
        ? $db->all("SELECT * FROM mp_ct_table WHERE status='1' AND owner=? ORDER BY id DESC", array($owner))
        : $db->all("SELECT * FROM mp_ct_table WHERE status='1' ORDER BY id DESC");
    foreach ($ts as $t) {
        $rowsC = $db->one('SELECT COUNT(*) AS c FROM mp_ct_row WHERE table_id=?', array(intval($t['id'])));
        $cnt = $rowsC ? intval($rowsC['c']) : 0;
        $out[] = array(
            'name' => $t['name'],
            'code' => $t['code'],
            'method' => 'GET',
            'url' => $base . '/api/' . $t['code'],
            'api' => 'api/' . $t['code'],
            'type' => 'custom_table',
            'count' => $cnt,
            'fields' => array_values(j6f_ct_field_labels()),
            'params' => 'page=1&limit=20&category=&item=&keyword=',
            'desc' => '自定义表格接口：字段为 项目、分类、内容、备注1、备注2、备注3、图片、时间；返回 data.rows（中文键）与 data.total'
        );
    }
    return $out;
}

function j6f_handle_clean_public($r, $db) {
    $base = j6f_public_base();
    if ($r === 'open/feedback' || ($r === 'open/api' && j6f_is_feedback_slug($db, j6f_q('code')))) {
        j6f_handle_feedback_public_get($db);
    }
    if ($r === 'open/api') {
        $code = strtolower(j6f_q('code'));
        if (function_exists('j6f_ct_try_public_api') && j6f_ct_try_public_api($db, $code)) exit;
        $ds = (!in_array($code, j6f_reserved_codes(), true)) ? mp_ds_by_code($db, $code) : null;
        if (!$ds || strval($ds['status']) !== '1') {
            mp_log($db, $code, http_build_query($_GET), 404);
            mp_err('接口不存在或已停用：' . $code, 404);
        }
        $payload = mp_dataset_payload($db, $ds, $_GET);
        $payload['resource_type'] = !empty($ds['resource_type']) ? $ds['resource_type'] : 'table';
        mp_log($db, $code, http_build_query($_GET), 0);
        mp_ok($payload, 'ok', array('api' => 'api/' . $code, 'base' => $base));
        exit;
    }
    if ($r === 'open/video') {
        $code = strtolower(j6f_q('code'));
        if ($code === '') mp_ok(j6f_video_catalog($db), 'ok', array('api' => 'api/video', 'base' => $base));
        $ds = mp_ds_by_code($db, $code);
        if (!$ds || strval($ds['status']) !== '1') mp_err('视频接口不存在或已停用：' . $code, 404);
        $payload = mp_dataset_payload($db, $ds, $_GET);
        $payload['resource_type'] = 'video';
        mp_log($db, 'video/' . $code, http_build_query($_GET), 0);
        mp_ok($payload, 'ok', array('api' => 'api/video/' . $code, 'base' => $base, 'type' => 'video'));
        exit;
    }
    if ($r === 'open/images') {
        $group = j6f_q('group');
        $where = ''; $params = array();
        if ($group !== '' && $group !== 'all') { $where = ' WHERE group_name = ?'; $params[] = $group; }
        $page = max(1, intval(j6f_q('page', '1')));
        $limit = max(1, min(100, intval(j6f_q('limit', '20'))));
        $cnt = $db->one('SELECT COUNT(*) AS c FROM mp_image' . $where, $params);
        $total = $cnt ? intval($cnt['c']) : 0;
        $raw = $db->all('SELECT * FROM mp_image' . $where . ' ORDER BY id DESC LIMIT ? OFFSET ?',
            array_merge($params, array($limit, ($page - 1) * $limit)));
        $rows = array();
        foreach ($raw as $r0) $rows[] = j6f_image_public_item($r0);
        mp_ok(array('base' => $base, 'total' => $total, 'page' => $page, 'limit' => $limit, 'rows' => $rows),
            'ok', array('api' => 'api/images', 'base' => $base));
        exit;
    }
    if ($r === 'open/manifest') {
        $imgs = array();
        foreach ($db->all('SELECT * FROM mp_image ORDER BY id DESC') as $r0) $imgs[] = j6f_image_public_item($r0);
        $vc = j6f_video_catalog($db);
        mp_ok(array('base' => $base, 'apis' => j6f_api_list_root($db), 'images' => $imgs,
            'videos' => $vc['rows'],
            'guides' => $db->all("SELECT id,category,title,summary,create_time FROM mp_guide WHERE status='1' ORDER BY sort,id")),
            'ok', array('api' => 'api/manifest', 'base' => $base));
        exit;
    }
    if ($r === 'open/guide') {
        $id = j6f_q('id'); $cat = j6f_q('category');
        if ($id !== '' && ctype_digit($id)) {
            $row = $db->one("SELECT * FROM mp_guide WHERE id = ? AND status='1'", array(intval($id)));
            if (!$row) mp_err('教程不存在', 404);
            mp_ok($row, 'ok', array('api' => 'api/guide'));
        }
        $w = array("status='1'"); $params = array();
        if ($cat !== '') { $w[] = 'category = ?'; $params[] = $cat; }
        $rows = $db->all('SELECT * FROM mp_guide WHERE ' . implode(' AND ', $w) . ' ORDER BY sort, id', $params);
        mp_ok(array('total' => count($rows), 'rows' => $rows), 'ok', array('api' => 'api/guide', 'base' => $base));
        exit;
    }
    if ($r === 'open/json') {
        $name = strtolower(j6f_q('name'));
        if (substr($name, -5) === '.json') $name = substr($name, 0, -5);
        if (!mp_safe_code($name)) mp_err('表名或接口编码不合法', 400);
        $fp = DATA_DIR . '/' . $name . '.json';
        if (is_file($fp) && j6f_q('dynamic') !== '1') {
            header('Content-Type: application/json; charset=utf-8');
            echo file_get_contents($fp);
            exit;
        }
        $ds = mp_ds_by_code($db, $name);
        if (!$ds || strval($ds['status']) !== '1') mp_err('表格 JSON 不存在或接口已停用：' . $name, 404);
        mp_ok(mp_dataset_payload($db, $ds, array('page' => 1, 'limit' => 500)), 'ok',
            array('api' => 'data/' . $name . '.json', 'base' => $base, 'dynamic_fallback' => true));
        exit;
    }
    return false;
}

/* 将 ?r=api/xxx、PATH_INFO=/api/xxx、r=video 等归一为 open/* */
function j6f_normalize_route($r, &$query) {
    $r = trim((string)$r, '/');
    if (preg_match('#^api/video(?:/([a-zA-Z0-9_-]+))?/?$#', $r, $m)) {
        if (!empty($m[1])) $query['code'] = strtolower($m[1]);
        return 'open/video';
    }
    if ($r === 'video') return 'open/video';
    if ($r === 'feedback' || $r === 'api/feedback') return 'open/feedback';
    if (preg_match('#^api/([a-zA-Z0-9][a-zA-Z0-9_-]*)$#', $r, $m)) {
        $sub = strtolower($m[1]);
        if ($sub === 'video') return 'open/video';
        if ($sub === 'feedback') return 'open/feedback';
        if (in_array($sub, array('images', 'manifest', 'guide'), true)) return 'open/' . $sub;
        $adminTop = array('session', 'captcha', 'login', 'logout', 'dashboard', 'menu', 'options', 'tree', 'export', 'cache', 'role', 'password', 'unlock');
        if (!in_array($sub, $adminTop, true)) {
            $query['code'] = $sub;
            return 'open/api';
        }
    }
    if (strpos($r, 'open/') === 0) return $r;
    return preg_replace('/^api\//', '', $r);
}

/* ---------------- 文档、AI 提示词与 api.js 接入包 ---------------- */

function j6f_interface_catalog_md($db, $owner = '') {
    if ($owner === '') $owner = j6f_current_owner();
    $base = j6f_public_base();
    j6f_ct_ensure_schema($db);
    $md = "以下是 127.0.0.1 后台当前账号已配置的自定义数据表接口与静态资源（固定根域名 `{$base}`）：\n\n";
    $ts = $db->all("SELECT * FROM mp_ct_table WHERE status='1' AND owner=? ORDER BY id ASC", array($owner));
    if (!count($ts)) {
        $md .= "- 当前暂未配置自定义表格接口（在后台「接口清单生成」上传 Excel 后即可自动生成 `GET {$base}/api/{接口编码}`）。\n\n";
    } else {
        foreach ($ts as $t) {
            $cntR = $db->one('SELECT COUNT(*) AS c FROM mp_ct_row WHERE table_id=?', array(intval($t['id'])));
            $cnt = $cntR ? intval($cntR['c']) : 0;
            $first = $db->one('SELECT * FROM mp_ct_row WHERE table_id=? ORDER BY id ASC LIMIT 1', array(intval($t['id'])));
            $sample = $first ? json_encode(j6f_ct_row_public($first), JSON_UNESCAPED_UNICODE) : '{"项目":"","分类":"","内容":"","备注1":"","备注2":"","备注3":"","图片":"","时间":""}';
            $md .= "### 自定义表格：{$t['name']}（编码 `{$t['code']}`）\n";
            $md .= "- 请求地址：`GET {$base}/api/{$t['code']}`\n";
            $md .= "- 接口编码：`{$t['code']}`；当前数据条数：{$cnt}\n";
            $md .= "- 请求参数：`page`（默认1）、`limit`（默认20，最大200）、`category`（按分类筛选）、`item`（按项目筛选，兼容 `project`）、`keyword`（关键词搜索）\n";
            $md .= "- 数据字段：`data.rows` 为数组，每项含中文字段键：`项目`、`分类`、`内容`、`备注1`、`备注2`、`备注3`、`图片`、`时间`（另有 `id`）；总条数在 `data.total`\n";
            $md .= "- 外层包装：`{ \"code\": 0, \"msg\": \"ok\", \"data\": { \"total\": ..., \"rows\": [...] } }`\n";
            $md .= "- api.js 调用：`api.getApi('{$t['code']}', { page: 1, limit: 20 }).then(function(data) { var list = data.rows; })`\n";
            $md .= "- 单条数据示例：\n\n```json\n" . $sample . "\n```\n\n";
        }
    }
    $md .= "### 系统公开接口\n\n- 图片素材列表：`GET {$base}/api/images`\n- 意见反馈：`GET/POST {$base}/api/feedback`\n- 备案教程：`GET {$base}/api/guide`\n- 预留视频：`GET {$base}/api/video`\n\n";
    $md .= "### 静态 JSON 直链（原样返回，无 code 包装）\n\n";
    $ownFiles = j6f_list_static_files($db, $owner);
    $found = 0;
    foreach ($ownFiles as $f) {
        $bn = $f['name'];
        $nm = $f['key'];
        $md .= "- {$nm}：{$base}/data/{$bn}（api.getJson('{$bn}')）\n";
        $found++;
    }
    if (!$found) $md .= "- 当前账号暂无已生成的静态 JSON 文件（可在后台「静态 JSON」栏目上传或 Excel 转换）\n";
    return $md . "\n";
}

function j6f_api_doc_markdown($db, $owner = '') {
    $base = j6f_public_base();
    $s = "# 127.0.0.1 小程序接口文档\n\n";
    $s .= "- 文档生成时间：" . now_str() . "\n- 前端唯一基础地址 `BASE_URL`：`" . $base . "`\n\n";
    $s .= "## 1. 核心架构与防冲突约定\n\n"
        . "- 共用现有后端与同一个 SQLite 数据库，不做“一项目一 SQLite 库”，也不做“子路径多库分发”。\n"
        . "- 静态表格 JSON 通过文件表名区分、图片使用 128 位随机哈希文件名、系统接口使用固定编码，天然防冲突。\n"
        . "- 套餐额度与到期时间仅控制后台账号的管理写入行为；公开只读接口保持可用。\n\n";
    $s .= "## 2. 数据访问地址\n\n| 数据类型 | 根路径格式 | 示例 |\n| --- | --- | --- |\n";
    $s .= "| 静态表格 JSON | `{$base}/data/{表名}.json` | `{$base}/data/notice.json` |\n";
    $s .= "| 图片直链 | `{$base}/uploads/xxx.jpg` | `{$base}/uploads/a1b2c3d4...f9.jpg` |\n";
    $s .= "| 自定义表格接口 | `{$base}/api/{接口编码}` | 后台「接口清单生成」上传 Excel 自动生成 |\n";
    $s .= "| 系统公开接口 | `{$base}/api/{接口编码}` | `{$base}/api/images` |\n\n";
    $s .= "## 3. 系统公开接口与预留视频\n\n"
        . "- 图片素材列表：`GET {$base}/api/images?group=default&page=1&limit=20`\n"
        . "- 意见反馈 / 留言板：`GET/POST {$base}/api/feedback`\n"
        . "- 视频接口目录（预留）：`GET {$base}/api/video` 与 `GET {$base}/api/video/{编码}`\n"
        . "- 资源总清单：`GET {$base}/api/manifest`\n"
        . "- 备案教程：`GET {$base}/api/guide`\n\n";
    $s .= "## 4. 返回格式说明（重要区别）\n\n"
        . "**静态表格 JSON（`/data/*.json`）**：原样返回文件内容（数组或对象），不带 `code` 外层包装：\n"
        . "```json\n[ { \"序号\": \"1\", \"名称\": \"示例\" } ]\n```\n"
        . "**自定义表格接口与系统公开接口（`/api/{接口编码}`）**：统一返回 `{code,msg,data,meta}` 包装，判断 `Number(res.data.code) === 0`，列表在 `data.rows`（自定义表格字段键为 项目/分类/内容/备注1/备注2/备注3/图片/时间）：\n"
        . "```json\n{ \"code\": 0, \"msg\": \"ok\", \"data\": { \"total\": 1, \"rows\": [] }, \"meta\": { \"time\": \"...\", \"timestamp\": 0 } }\n```\n\n";
    $s .= "## 5. 系统接口清单\n\n" . j6f_interface_catalog_md($db, $owner) . "\n";
    $s .= "## 6. api.js 快速使用示例\n\n"
        . "```js\nconst api = require('../../utils/api.js');\n"
        . "// 读取静态 JSON（api.getJson 直接返回原始 JSON 内容，不做 code 解包）\n"
        . "api.getJson('notice').then(json => { console.log(json); });\n"
        . "api.getApi('接口编码', { page: 1, limit: 20 }).then(data => console.log(data.rows)); // 自定义表格\n"
        . "api.getImages({ group: 'default' }).then(data => console.log(data.rows));\n"
        . "api.getFeedback({ page: 1 }).then(data => console.log(data.rows));\n"
        . "api.submitFeedback({ content: '很好用', contact: '13800000000' }).then(console.log);\n```\n\n";
    $s .= "## 7. 微信开发者工具配置\n\n"
        . "- 将 `{$base}` 同时加入 `request 合法域名` 与 `downloadFile 合法域名`。\n"
        . "- 本地联调未配置白名单前，可在微信开发者工具中临时勾选「不校验合法域名」。\n";
    return $s;
}

function j6f_scope_markdown() {
    $t = j6f_templates();
    return isset($t['scope_markdown']) ? $t['scope_markdown'] : '';
}

function j6f_prompt_for_tool($db, $tool, $owner = '') {
    $t = j6f_templates();
    $allowed = array('common', 'workbuddy', 'doubao', 'qwen');
    if (!in_array($tool, $allowed, true)) $tool = 'common';
    $baseUrl = j6f_public_base();
    $base = isset($t['prompt_base']) ? (string)$t['prompt_base'] : '';
    $addons = isset($t['prompt_addons']) && is_array($t['prompt_addons']) ? $t['prompt_addons'] : array();
    $addon = isset($addons[$tool]) ? (string)$addons[$tool] : (isset($addons['common']) ? (string)$addons['common'] : '');
    $addon = str_replace('{{BASE_URL}}', $baseUrl, $addon);
    $prompt = str_replace(array('{{BASE_URL}}', '{{INTERFACE_LIST}}'), array($baseUrl, j6f_interface_catalog_md($db, $owner)), $base) . "\n" . $addon;
    $prompt .= "\n\n## 六、随附 api.js 完整源码（请原样保存到项目公共目录使用，BASE_URL 固定为 " . $baseUrl . "）\n\n```js\n" . j6f_sdk_js_source() . "\n```\n";
    return $prompt;
}

function j6f_prompt_all_md($db, $owner = '') {
    $t = j6f_templates();
    $tnames = isset($t['tool_names']) && is_array($t['tool_names']) ? $t['tool_names'] : array();
    $p = "# 小程序 AI 接入提示词合集（固定根域名 " . j6f_public_base() . "）\n\n> 任选一种工具，复制对应章节全文到 WorkBuddy、豆包工作 或 千问办公 执行（提示词已内嵌 api.js 源码与接口清单）。\n";
    foreach (array('workbuddy', 'doubao', 'qwen', 'common') as $k) {
        $title = isset($tnames[$k]) ? $tnames[$k] : $k;
        $p .= "\n\n---\n\n# " . $title . "\n\n" . j6f_prompt_for_tool($db, $k, $owner);
    }
    return $p;
}

/* 纯 PHP 存储式 ZIP 生成（无需 ZipArchive 扩展，兼容 PHP 5.6，支持中文文件名 UTF-8 标志） */
function j6f_zip_store($files) {
    $local = '';
    $central = '';
    $count = 0;
    foreach ($files as $name => $content) {
        $content = (string)$content;
        $crc = crc32($content);
        $len = strlen($content);
        $nlen = strlen($name);
        $offset = strlen($local);
        /* 本地文件头：sig, ver, flag, method, time, date, crc, csize, usize, nlen, elen */
        $local .= pack('VvvvvvVVVvv', 0x04034b50, 20, 0x0800, 0, 0, 0, $crc, $len, $len, $nlen, 0) . $name . $content;
        /* 中央目录项：sig, vmade, vneed, flag, method, time, date, crc, csize, usize, nlen, elen, clen, disk, iattr, eattr, off */
        $central .= pack('VvvvvvvVVVvvvvvVV', 0x02014b50, 20, 20, 0x0800, 0, 0, 0, $crc, $len, $len, $nlen, 0, 0, 0, 0, 0, $offset)
            . $name;
        $count++;
    }
    $clen = strlen($central);
    /* EOCD：sig, disk, cdisk, entries_disk, entries, cdsize, cdoff, comment_len */
    $eocd = pack('VvvvvVVv', 0x06054b50, 0, 0, $count, $count, $clen, strlen($local), 0);
    return $local . $central . $eocd;
}

function j6f_build_sdk_zip($db, $owner = '') {
    if ($owner === '') $owner = j6f_current_owner();
    $t = j6f_templates();
    $tnames = isset($t['tool_names']) && is_array($t['tool_names']) ? $t['tool_names'] : array();
    $p = "# 小程序 AI 接入提示词合集（固定根域名 http://127.0.0.1）\n\n> 任选一种工具，复制对应章节全文到 WorkBuddy、豆包工作 或 千问办公 执行（提示词已内嵌 api.js 源码与接口清单）。\n";
    foreach (array('common', 'workbuddy', 'doubao', 'qwen') as $k) {
        $title = isset($tnames[$k]) ? $tnames[$k] : $k;
        $p .= "\n\n---\n\n# " . $title . "\n\n" . j6f_prompt_for_tool($db, $k, $owner);
    }
    return j6f_zip_store(array(
        'api.js' => j6f_sdk_js_source(),
        '接口文档.md' => j6f_api_doc_markdown($db, $owner),
        'AI接入提示词.md' => $p,
        '原型范围说明.md' => j6f_scope_markdown()
    ));
}

function j6f_send_download($content, $ctype, $filename) {
    if (ob_get_length()) @ob_clean();
    header('Content-Type: ' . $ctype);
    header('Content-Disposition: attachment; filename="' . $filename . '"');
    header('Content-Length: ' . strlen($content));
    echo $content;
    exit;
}

/* ---------------- 后台管理接口（需登录） ---------------- */

function j6f_handle_admin_get($r, $db) {
    if (function_exists('j6f_ct_handle_admin_get') && j6f_ct_handle_admin_get($r, $db)) exit;
    if ($r === 'mp/admin/feedback' || $r === 'mp/admin/feedback/config') {
        return j6f_handle_feedback_admin_get($r, $db);
    }
    if ($r === 'mp/admin/static/files' || $r === 'mp/admin/static/content') {
        return j6f_handle_static_admin_get($db);
    }
    if ($r === 'mp/admin/myplan') {
        $u = require_auth();
        ok(array('my_plan' => j6f_plan_status($db, $u), 'base_url' => j6f_public_base()));
    }
    if ($r === 'mp/admin/plans') {
        require_auth();
        if (!is_super_admin($db, $_SESSION['user'])) err('仅超级管理员可管理账号套餐', 403);
        $rows = array();
        foreach ($db->all('SELECT * FROM mp_account_plan ORDER BY id DESC') as $p) {
            $ud = $db->one('SELECT COUNT(*) AS c FROM mp_dataset WHERE owner=?', array($p['username']));
            $ui = $db->one('SELECT COUNT(*) AS c FROM mp_image WHERE owner=?', array($p['username']));
            $p['used_datasets'] = $ud ? intval($ud['c']) : 0;
            $p['used_images'] = $ui ? intval($ui['c']) : 0;
            $expTs = j6f_expire_ts($p['expire_time']);
            $p['expired'] = ($expTs > 0 && $expTs <= time()) ? true : false;
            $p['days_left'] = $expTs ? (int)ceil(($expTs - time()) / 86400) : null;
            $p['active'] = (strval($p['status']) === '1' && !$p['expired']);
            $rows[] = $p;
        }
        ok(array('rows' => $rows, 'total' => count($rows),
            'accounts' => $db->all('SELECT username, realname, status FROM sys_admin ORDER BY id'),
            'my_plan' => j6f_plan_status($db, $_SESSION['user']), 'base_url' => j6f_public_base()));
    }
    if ($r === 'mp/admin/apidoc') {
        
        $t = j6f_templates();
        $curOwner = j6f_current_owner();
        $prompts = array(
            'common' => j6f_prompt_for_tool($db, 'common', $curOwner),
            'workbuddy' => j6f_prompt_for_tool($db, 'workbuddy', $curOwner),
            'doubao' => j6f_prompt_for_tool($db, 'doubao', $curOwner),
            'qwen' => j6f_prompt_for_tool($db, 'qwen', $curOwner)
        );
        ok(array('base_url' => j6f_public_base(), 'markdown' => j6f_api_doc_markdown($db, $curOwner),
            'prompt' => $prompts['common'], 'prompts' => $prompts,
            'tool_names' => isset($t['tool_names']) ? $t['tool_names'] : array(), 'scope' => j6f_scope_markdown()));
    }
    if ($r === 'mp/doc/download') {
        if (function_exists('j6f_sg_guard_download_or_err')) { j6f_sg_guard_download_or_err($db); } else { err('开源页脚品牌保护模块未加载，请恢复 admin/support_guard.php 后使用下载功能（或联系作者获取去署名授权）', 403); }
        $type = j6f_q('type', 'md');
        $curOwner = j6f_current_owner();
        if ($type === 'zip') j6f_send_download(j6f_build_sdk_zip($db, $curOwner), 'application/zip', 'j6f-api-kit.zip');
        if ($type === 'js') j6f_send_download(j6f_sdk_js_source(), 'application/javascript; charset=utf-8', 'api.js');
        if ($type === 'prompt') {
            $tool = j6f_q('tool', 'common');
            if (!in_array($tool, array('common', 'workbuddy', 'doubao', 'qwen'), true)) $tool = 'common';
            j6f_send_download(j6f_prompt_for_tool($db, $tool, $curOwner), 'text/markdown; charset=utf-8', 'j6f-ai-prompt-' . $tool . '.md');
        }
        j6f_send_download(j6f_api_doc_markdown($db, $curOwner), 'text/markdown; charset=utf-8', 'j6f-api-docs.md');
    }
    return false;
}

function j6f_handle_admin_post($r, $body, $db) {
    if (strpos($r, 'mp/feedback/') === 0) {
        return j6f_handle_feedback_admin_post($r, $body, $db);
    }
    if ($r === 'mp/static/upload' || $r === 'mp/static/delete_file' || $r === 'mp/static/excel_parse') {
        return j6f_handle_static_admin_post($r, $body, $db);
    }
    if (!in_array($r, array('mp/plan/save', 'mp/plan/delete', 'mp/plan/renew'), true)) return false;
    $u = require_auth();
    if (!is_super_admin($db, $u)) err('仅超级管理员可修改账号套餐', 403);
    $now = now_str();
    if ($r === 'mp/plan/save') {
        $username = trim((string)(isset($body['username']) ? $body['username'] : ''));
        if ($username !== '*' && !preg_match('/^[A-Za-z0-9_@.\-]{1,64}$/', $username)) {
            err('登录账号格式不正确（如 ceshi），也可填 * 作为默认套餐');
        }
        if ($username !== '*' && !$db->one('SELECT id FROM sys_admin WHERE username=?', array($username))) {
            err('系统中不存在登录账号：' . $username . '，请先在人员管理中创建');
        }
        $exp = j6f_clean_expire(isset($body['expire_time']) ? $body['expire_time'] : '');
        if ($exp === null) err('到期时间格式不正确，请使用 YYYY-MM-DD HH:MM:SS 或 YYYY-MM-DD，留空表示长期有效');
        $planName = trim((string)(isset($body['plan_name']) ? $body['plan_name'] : '自定义套餐'));
        if ($planName === '') $planName = '自定义套餐';
        $maxD = max(0, intval(isset($body['max_datasets']) ? $body['max_datasets'] : 0));
        $maxR = max(0, intval(isset($body['max_rows']) ? $body['max_rows'] : 0));
        $maxI = max(0, intval(isset($body['max_images']) ? $body['max_images'] : 0));
        $status = (isset($body['status']) && strval($body['status']) === '0') ? '0' : '1';
        $remark = substr((string)(isset($body['remark']) ? $body['remark'] : ''), 0, 1000);
        $id = trim((string)(isset($body['id']) ? $body['id'] : ''));
        $dup = $db->one('SELECT id FROM mp_account_plan WHERE username=?' . ($id !== '' && ctype_digit($id) ? ' AND id<>?' : ''),
            ($id !== '' && ctype_digit($id)) ? array($username, intval($id)) : array($username));
        if ($dup) err('该账号已配置套餐（或已存在 * 默认套餐），请直接编辑原记录');
        if ($id !== '' && ctype_digit($id)) {
            $db->run('UPDATE mp_account_plan SET username=?,plan_name=?,max_datasets=?,max_rows=?,max_images=?,expire_time=?,status=?,remark=?,update_time=? WHERE id=?',
                array($username, $planName, (string)$maxD, (string)$maxR, (string)$maxI, $exp, $status, $remark, $now, intval($id)));
            ok(array('msg' => '套餐已保存', 'id' => intval($id)));
        }
        $db->run('INSERT INTO mp_account_plan (username,plan_name,max_datasets,max_rows,max_images,expire_time,status,remark,create_time,update_time) VALUES (?,?,?,?,?,?,?,?,?,?)',
            array($username, $planName, (string)$maxD, (string)$maxR, (string)$maxI, $exp, $status, $remark, $now, $now));
        ok(array('msg' => '套餐已保存', 'id' => $db->last_id()));
    }
    if ($r === 'mp/plan/delete') {
        $ids = isset($body['ids']) ? (array)$body['ids'] : array();
        $n = 0;
        foreach ($ids as $x) {
            if (ctype_digit((string)$x)) { $db->run('DELETE FROM mp_account_plan WHERE id=?', array(intval($x))); $n++; }
        }
        ok('已删除 ' . $n . ' 条套餐配置');
    }
    if ($r === 'mp/plan/renew') {
        $id = isset($body['id']) ? intval($body['id']) : 0;
        $days = max(1, min(3650, intval(isset($body['days']) ? $body['days'] : 30)));
        $row = $db->one('SELECT * FROM mp_account_plan WHERE id=?', array($id));
        if (!$row) err('套餐记录不存在');
        $baseTs = max(time(), j6f_expire_ts($row['expire_time']));
        $newExp = date('Y-m-d H:i:s', $baseTs + $days * 86400);
        $db->run("UPDATE mp_account_plan SET expire_time=?, status='1', update_time=? WHERE id=?", array($newExp, $now, $id));
        ok(array('msg' => '已续期 ' . $days . ' 天，新到期时间：' . $newExp, 'expire_time' => $newExp));
    }
    return false;
}
