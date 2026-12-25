<?php
/**
 * ruoyi-sqlite 版 · PHP 5.6+ / SQLite 单文件后端
 * 上传到支持 PHP 的服务器目录即可运行，无需 Python、无需安装 Composer 依赖。
 * 首次访问自动依据 seed.json 创建 data/ruoyi.db。
 */
error_reporting(E_ERROR | E_WARNING | E_PARSE);
@ini_set('display_errors', '0');
@ini_set('session.gc_maxlifetime', '7200');
session_set_cookie_params(7200, '/');
session_start();
date_default_timezone_set('Asia/Shanghai');
header('Cache-Control: no-store, no-cache, must-revalidate');

define('BASE_DIR', dirname(__FILE__));
/* 数据库位置：优先程序目录 data/；若把 data/ 统一放在上级（站点根）目录也能自动识别 */
$db_local = BASE_DIR . '/data/ruoyi.db';
$db_upper = dirname(BASE_DIR) . '/data/ruoyi.db';
define('DB_PATH', (!file_exists($db_local) && file_exists($db_upper)) ? $db_upper : $db_local);
define('SEED_PATH', BASE_DIR . '/seed.json');
define('CAPTCHA_TTL', 300);

$TABLES = array(
    'config'       => 'sys_config',
    'dict'         => 'sys_dict',
    'dict_data'    => 'sys_dict_data',
    'redtype'      => 'sys_redtype',
    'adposition'   => 'sys_adposition',
    'notice'       => 'sys_notice',
    'adlist'       => 'sys_adlist',
    'admin'        => 'sys_admin',
    'role'         => 'sys_role',
    'struct'       => 'sys_struct',
    'menu'         => 'sys_menu',
    'loginlog'     => 'sys_loginlog',
    'weblist'      => 'sys_weblist',
    'webad'        => 'sys_webad',
    'website'      => 'sys_website',
    'webcat'       => 'sys_webcat',
    'webpos'       => 'sys_webpos',
    'wall'         => 'sys_wall',
    'wallprize'    => 'sys_wallprize',
    'wallusers'    => 'sys_wallusers',
    'admin_struct' => 'sys_admin_struct',
    'admin_role'   => 'sys_admin_role',
    'role_menu'    => 'sys_role_menu',
);
$RELATIONS = array('admin_struct', 'admin_role', 'role_menu');

/* ---------------- 数据库封装：优先 SQLite3，回退 PDO_SQLITE ---------------- */
class RDB {
    public $driver = 'sqlite3';
    private $c = null;

    public function __construct() {
        if (class_exists('SQLite3')) {
            $this->driver = 'sqlite3';
            $this->c = new SQLite3(DB_PATH);
            $this->c->busyTimeout(5000);
        } elseif (class_exists('PDO')) {
            $this->driver = 'pdo';
            $this->c = new PDO('sqlite:' . DB_PATH);
            $this->c->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        } else {
            throw new Exception('服务器缺少 SQLite 扩展，请在宝塔 PHP 设置中启用 sqlite3 或 pdo_sqlite');
        }
    }

    private function stmt($sql, $params) {
        if ($this->driver === 'sqlite3') {
            $st = $this->c->prepare($sql);
            if (!$st) {
                throw new Exception($this->c->lastErrorMsg());
            }
            foreach ($params as $i => $v) {
                $st->bindValue($i + 1, $v, is_int($v) ? SQLITE3_INTEGER : SQLITE3_TEXT);
            }
            return $st;
        }
        $st = $this->c->prepare($sql);
        foreach ($params as $i => $v) {
            $st->bindValue($i + 1, $v, is_int($v) ? PDO::PARAM_INT : PDO::PARAM_STR);
        }
        return $st;
    }

    public function all($sql, $params = array()) {
        $st = $this->stmt($sql, $params);
        $out = array();
        if ($this->driver === 'sqlite3') {
            $res = $st->execute();
            if ($res) {
                while ($row = $res->fetchArray(SQLITE3_ASSOC)) {
                    $out[] = $row;
                }
            }
        } else {
            $st->execute();
            $out = $st->fetchAll(PDO::FETCH_ASSOC);
        }
        return $out;
    }

    public function one($sql, $params = array()) {
        $rows = $this->all($sql, $params);
        return $rows ? $rows[0] : null;
    }

    public function run($sql, $params = array()) {
        $this->stmt($sql, $params)->execute();
    }

    public function exec_sql($sql) {
        $this->c->exec($sql);
    }

    public function last_id() {
        return $this->driver === 'sqlite3' ? $this->c->lastInsertRowID() : $this->c->lastInsertId();
    }

    public function columns($table) {
        $out = array();
        foreach ($this->all('PRAGMA table_info("' . $table . '")') as $r) {
            $out[] = $r['name'];
        }
        return $out;
    }
}

function qname($k) {
    return '"' . str_replace('"', '""', $k) . '"';
}

function rand_hex($len) {
    $s = '';
    while (strlen($s) < $len) {
        if (function_exists('openssl_random_pseudo_bytes')) {
            $s .= bin2hex(openssl_random_pseudo_bytes((int)ceil($len / 2)));
        } else {
            $s .= sprintf('%08x%08x', mt_rand(), mt_rand());
        }
    }
    return substr($s, 0, $len);
}

function hash_pwd($pwd) {
    $salt = rand_hex(16);
    return $salt . '$' . hash('sha256', $salt . ':' . $pwd);
}

function verify_pwd($pwd, $stored) {
    if (!$stored) {
        return false;
    }
    if (strpos($stored, '$') === false) {
        return hash('sha256', $pwd) === $stored;
    }
    $parts = explode('$', $stored, 2);
    return hash('sha256', $parts[0] . ':' . $pwd) === $parts[1];
}

function init_db() {
    if (file_exists(DB_PATH) && filesize(DB_PATH) > 0) {
        return;
    }
    if (!is_dir(dirname(DB_PATH))) {
        @mkdir(dirname(DB_PATH), 0755, true);
    }
    if (!file_exists(SEED_PATH)) {
        throw new Exception('缺少 seed.json，请上传完整项目目录');
    }
    $seed = json_decode(file_get_contents(SEED_PATH), true);
    if (!is_array($seed)) {
        throw new Exception('seed.json 格式错误');
    }
    $db = new RDB();
    foreach ($GLOBALS['TABLES'] as $mod => $t) {
        $rows = isset($seed[$mod]) ? $seed[$mod] : array();
        $rel = in_array($mod, $GLOBALS['RELATIONS'], true);
        $cols = array();
        foreach ($rows as $r) {
            foreach ((array)$r as $k => $v) {
                if ($k !== 'id' && !in_array($k, $cols, true)) {
                    $cols[] = $k;
                }
            }
        }
        if ($mod === 'admin' && !in_array('password', $cols, true)) {
            $cols[] = 'password';
        }
        if (!$cols && $rel) {
            $cols = array('role_id', 'menu_id');
        }
        if (!$cols) {
            $cols = array('name', 'status', 'note', 'create_time', 'update_time');
        }
        $defs = array();
        foreach ($cols as $c) {
            $defs[] = qname($c) . ' TEXT NOT NULL DEFAULT ""';
        }
        $sql = $rel
            ? 'CREATE TABLE IF NOT EXISTS ' . qname($t) . ' (' . implode(', ', $defs) . ')'
            : 'CREATE TABLE IF NOT EXISTS ' . qname($t) . ' ("id" INTEGER PRIMARY KEY AUTOINCREMENT, ' . implode(', ', $defs) . ')';
        $db->exec_sql($sql);
    }
    $cnt = $db->one('SELECT COUNT(*) AS c FROM sys_admin');
    if ($cnt && intval($cnt['c']) > 0) {
        return;
    }
    foreach ($GLOBALS['TABLES'] as $mod => $t) {
        $rows = isset($seed[$mod]) ? $seed[$mod] : array();
        $rel = in_array($mod, $GLOBALS['RELATIONS'], true);
        foreach ($rows as $r) {
            $r = (array)$r;
            if ($mod === 'admin') {
                $pwd = (isset($r['username']) && $r['username'] === 'ceshi') ? '123456' : 'admin123';
                $r['password'] = hash_pwd($pwd);
            }
            if (!$rel && isset($r['id']) && $r['id'] !== '') {
                $r['id'] = intval($r['id']);
            }
            $keys = array_keys($r);
            $fields = array();
            $ph = array();
            $vals = array();
            foreach ($keys as $k) {
                $fields[] = qname($k);
                $ph[] = '?';
                $vals[] = is_int($r[$k]) ? $r[$k] : (string)$r[$k];
            }
            $db->run('INSERT INTO ' . qname($t) . ' (' . implode(',', $fields) . ') VALUES (' . implode(',', $ph) . ')', $vals);
        }
    }
}

function out_json($data) {
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($data, JSON_UNESCAPED_UNICODE);
    exit;
}

function ok($extra = array()) {
    $data = array('success' => true, 'code' => 0, 'msg' => '操作成功');
    if (is_string($extra)) {
        $data['msg'] = $extra;
    } elseif (is_array($extra)) {
        $data = array_merge($data, $extra);
    }
    out_json($data);
}

function err($msg, $code = -1) {
    out_json(array('success' => false, 'code' => $code, 'msg' => $msg));
}

function require_auth() {
    if (empty($_SESSION['user'])) {
        err('请先登录', 101);
    }
    return $_SESSION['user'];
}

function body_json() {
    $raw = file_get_contents('php://input');
    if (!$raw) {
        return array();
    }
    $d = json_decode($raw, true);
    return is_array($d) ? $d : array();
}

function now_str() {
    return date('Y-m-d H:i:s');
}

function client_ip() {
    if (!empty($_SERVER['HTTP_X_FORWARDED_FOR'])) {
        $parts = explode(',', $_SERVER['HTTP_X_FORWARDED_FOR']);
        return trim($parts[0]);
    }
    return isset($_SERVER['REMOTE_ADDR']) ? $_SERVER['REMOTE_ADDR'] : '127.0.0.1';
}

function parse_ua($ua) {
    $browser = 'Chrome';
    $os = 'Windows';
    if (strpos($ua, 'Firefox') !== false) {
        $browser = 'Firefox';
    } elseif (strpos($ua, 'Edg') !== false) {
        $browser = 'Edge';
    } elseif (strpos($ua, 'Safari') !== false && strpos($ua, 'Chrome') === false) {
        $browser = 'Safari';
    }
    if (strpos($ua, 'Mac') !== false) {
        $os = 'macOS';
    } elseif (strpos($ua, 'Linux') !== false) {
        $os = 'Linux';
    } elseif (strpos($ua, 'Android') !== false) {
        $os = 'Android';
    } elseif (strpos($ua, 'iPhone') !== false || strpos($ua, 'iPad') !== false) {
        $os = 'iOS';
    }
    return array($browser, $os);
}

function add_login_log($username, $status, $msg) {
    $ua = isset($_SERVER['HTTP_USER_AGENT']) ? $_SERVER['HTTP_USER_AGENT'] : '';
    list($browser, $os) = parse_ua($ua);
    $loc = ($username === 'ceshi') ? '山西省' : '本地';
    $net = ($username === 'ceshi') ? '移动' : '内网';
    try {
        $db = new RDB();
        $db->run(
            'INSERT INTO sys_loginlog (login_name, ipaddr, login_location, browser, os, net, status, msg, login_time) VALUES (?,?,?,?,?,?,?,?,?)',
            array($username, client_ip(), $loc, $browser, $os, $net, (string)$status, $msg, now_str())
        );
    } catch (Exception $e) {
    }
}

function make_captcha_code() {
    $chars = 'abcdefghjkmnpqrstuvwxyzABCDEFGHJKLMNPQRSTUVWXYZ23456789';
    $code = '';
    for ($i = 0; $i < 4; $i++) {
        $code .= $chars[mt_rand(0, strlen($chars) - 1)];
    }
    return $code;
}

function captcha_svg($code) {
    $w = 130;
    $h = 42;
    $colors = array('#c0392b', '#d35400', '#27ae60', '#2980b9', '#8e44ad', '#2c3e50', '#e67e22');
    $lineColors = array('#3498db', '#e74c3c', '#9b59b6', '#e67e22', '#1abc9c');
    $parts = array('<svg xmlns="http://www.w3.org/2000/svg" width="130" height="42" viewBox="0 0 130 42">',
                   '<rect width="100%" height="100%" fill="#f4f6f8"/>');
    for ($i = 0; $i < 6; $i++) {
        $x1 = mt_rand(0, $w); $y1 = mt_rand(0, $h);
        $x2 = mt_rand(0, $w); $y2 = mt_rand(0, $h);
        $c = $lineColors[mt_rand(0, count($lineColors) - 1)];
        $parts[] = '<line x1="' . $x1 . '" y1="' . $y1 . '" x2="' . $x2 . '" y2="' . $y2 . '" stroke="' . $c . '" stroke-width="1.1" opacity="0.55"/>';
    }
    for ($i = 0; $i < strlen($code); $i++) {
        $x = 14 + $i * 29 + mt_rand(-3, 3);
        $y = 29 + mt_rand(-3, 3);
        $rot = mt_rand(-22, 22);
        $size = mt_rand(23, 29);
        $c = $colors[mt_rand(0, count($colors) - 1)];
        $parts[] = '<text x="' . $x . '" y="' . $y . '" font-family="Georgia,Arial,sans-serif" font-weight="bold" font-size="'
            . $size . '" fill="' . $c . '" transform="rotate(' . $rot . ' ' . $x . ' ' . $y . ')">' . $code[$i] . '</text>';
    }
    for ($i = 0; $i < 18; $i++) {
        $x = mt_rand(0, $w); $y = mt_rand(0, $h);
        $parts[] = '<circle cx="' . $x . '" cy="' . $y . '" r="0.8" fill="#7f8c8d" opacity="0.5"/>';
    }
    $parts[] = '</svg>';
    return implode('', $parts);
}

function nav_menus() {
    return array(
        array('id' => 'home', 'name' => '首页', 'icon' => 'fa fa-home', 'url' => '/admin/home', 'type' => 'item'),
        array('id' => 'system', 'name' => '系统管理', 'icon' => 'fa fa-cog', 'children' => array(
            array('id' => 'config_site', 'name' => '网站设置', 'url' => '/admin/config/site'),
            array('id' => 'config', 'name' => '参数配置', 'url' => '/admin/config/index'),
            array('id' => 'dict', 'name' => '字典管理', 'url' => '/admin/dict/index'),
            array('id' => 'redtype', 'name' => '跳转模块', 'url' => '/admin/redtype/index'),
            array('id' => 'adposition', 'name' => '推荐位置', 'url' => '/admin/adposition/index'),
            array('id' => 'notice', 'name' => '通知公告', 'url' => '/admin/notice/index'),
            array('id' => 'adlist', 'name' => '推荐信息', 'url' => '/admin/adlist/index'),
        )),
        array('id' => 'auth', 'name' => '权限管理', 'icon' => 'fa fa-id-card-o', 'children' => array(
            array('id' => 'admin', 'name' => '人员管理', 'url' => '/admin/admin/index'),
            array('id' => 'role', 'name' => '角色管理', 'url' => '/admin/role/index'),
            array('id' => 'struct', 'name' => '组织架构', 'url' => '/admin/struct/index'),
            array('id' => 'menu', 'name' => '菜单管理', 'url' => '/admin/menu/index'),
            array('id' => 'loginlog', 'name' => '登录日志', 'url' => '/admin/loginlog/index'),
        )),
        array('id' => 'website', 'name' => '网站管理', 'icon' => 'fa fa-globe', 'children' => array(
            array('id' => 'weblist', 'name' => '内容信息', 'url' => '/admin/weblist/index'),
            array('id' => 'webad', 'name' => '接口管理', 'url' => '/admin/webad/index'),
            array('id' => 'staticapi', 'name' => '静态接口管理', 'url' => '/admin/staticapi/index'),
            array('id' => 'website', 'name' => '站点管理', 'url' => '/admin/website/index'),
            array('id' => 'webcat', 'name' => '栏目菜单', 'url' => '/admin/webcat/index'),
            array('id' => 'webpos', 'name' => '广告位置', 'url' => '/admin/webpos/index'),
        )),
        array('id' => 'wechat', 'name' => '微信应用', 'icon' => 'fa fa-weixin', 'children' => array(
            array('id' => 'wall', 'name' => '现场抽奖', 'url' => '/admin/wall/index'),
        )),
        array('id' => 'official', 'name' => '官方网站', 'icon' => 'fa fa-send', 'url' => 'http://www.j6f.cn', 'blank' => true),
    );
}

function build_filter($db, $module, $filters) {
    if (!is_array($filters)) {
        $filters = array();
    }
    $cols = array_flip($db->columns($GLOBALS['TABLES'][$module]));
    $clauses = array();
    $params = array();
    foreach ($filters as $key => $val) {
        if ($val === null || $val === '') {
            continue;
        }
        $val = is_scalar($val) ? (string)$val : '';
        if (preg_match('/^like\[(.+)\]$/', $key, $m)) {
            if (isset($cols[$m[1]])) {
                $clauses[] = 'CAST(' . qname($m[1]) . ' AS TEXT) LIKE ?';
                $params[] = '%' . $val . '%';
            }
        } elseif (preg_match('/^where\[(.+)\]$/', $key, $m)) {
            if (isset($cols[$m[1]])) {
                $clauses[] = 'CAST(' . qname($m[1]) . ' AS TEXT) = ?';
                $params[] = $val;
            }
        } elseif (preg_match('/^between\[(.+)\]\[(start|end)\]$/', $key, $m)) {
            if (isset($cols[$m[1]])) {
                $suffix = ($m[2] === 'start') ? ' 00:00:00' : ' 23:59:59';
                $op = ($m[2] === 'start') ? '>=' : '<=';
                $clauses[] = 'CAST(' . qname($m[1]) . ' AS TEXT) ' . $op . ' ?';
                $params[] = (strlen($val) === 10) ? ($val . $suffix) : $val;
            }
        } elseif (in_array($key, array('structId', 'catid', 'website', 'pos_id', 'role_id', 'wall_id', 'dict_type'), true) && isset($cols[$key])) {
            $clauses[] = 'CAST(' . qname($key) . ' AS TEXT) = ?';
            $params[] = $val;
        } elseif ($key === 'structId' && isset($cols['structid'])) {
            $ids = array($val);
            foreach ($db->all('SELECT id, levels FROM sys_struct') as $r) {
                if (in_array($val, explode(',', (string)$r['levels']), true)) {
                    $ids[] = (string)$r['id'];
                }
            }
            $ph = array();
            foreach ($ids as $i) {
                $ph[] = '?';
            }
            $clauses[] = 'CAST("structid" AS TEXT) IN (' . implode(',', $ph) . ')';
            $params = array_merge($params, $ids);
        } elseif (isset($cols[$key])) {
            $clauses[] = 'CAST(' . qname($key) . ' AS TEXT) LIKE ?';
            $params[] = '%' . $val . '%';
        }
    }
    return array($clauses ? (' WHERE ' . implode(' AND ', $clauses)) : '', $params);
}

function module_list($db, $module, $body) {
    if (!isset($GLOBALS['TABLES'][$module]) || in_array($module, $GLOBALS['RELATIONS'], true)) {
        return array('success' => false, 'code' => -1, 'msg' => '模块不存在');
    }
    $t = $GLOBALS['TABLES'][$module];
    $cols = $db->columns($t);
    $filters = isset($body['filters']) ? $body['filters'] : array();
    $fw = build_filter($db, $module, $filters);
    $where = $fw[0];
    $params = $fw[1];
    $cnt = $db->one('SELECT COUNT(*) AS c FROM ' . qname($t) . $where, $params);
    $total = $cnt ? intval($cnt['c']) : 0;
    $page = isset($body['page']) ? max(1, intval($body['page'])) : 1;
    $limit = isset($body['limit']) ? max(1, min(200, intval($body['limit']))) : 10;
    $sort = isset($body['sort']) && $body['sort'] ? $body['sort'] : 'id';
    if (!in_array($sort, $cols, true)) {
        $sort = 'id';
    }
    $order = (isset($body['order']) && strtolower($body['order']) === 'desc') ? 'DESC' : 'ASC';
    $rows = $db->all('SELECT * FROM ' . qname($t) . $where . ' ORDER BY ' . qname($sort) . ' ' . $order . ' LIMIT ? OFFSET ?',
        array_merge($params, array($limit, ($page - 1) * $limit)));
    return array('success' => true, 'code' => 0, 'msg' => '操作成功', 'total' => $total, 'rows' => $rows);
}

function module_save($db, $module, $row) {
    if (!isset($GLOBALS['TABLES'][$module]) || in_array($module, $GLOBALS['RELATIONS'], true)) {
        return array('success' => false, 'code' => -1, 'msg' => '模块不存在');
    }
    $t = $GLOBALS['TABLES'][$module];
    $cols = $db->columns($t);
    $data = array();
    foreach ((array)$row as $k => $v) {
        if ($k !== 'id' && in_array($k, $cols, true)) {
            $data[$k] = ($v === null) ? '' : (string)$v;
        }
    }
    $rid = isset($row['id']) ? $row['id'] : null;
    if ($rid !== null && $rid !== '' && $rid !== 'undefined') {
        $sets = array();
        $vals = array();
        foreach ($data as $k => $v) {
            $sets[] = qname($k) . ' = ?';
            $vals[] = $v;
        }
        $vals[] = intval($rid);
        $db->run('UPDATE ' . qname($t) . ' SET ' . implode(', ', $sets) . ' WHERE id = ?', $vals);
        return array('success' => true, 'code' => 0, 'msg' => '修改成功', 'id' => intval($rid));
    }
    $fields = array();
    $ph = array();
    $vals = array();
    foreach ($data as $k => $v) {
        $fields[] = qname($k);
        $ph[] = '?';
        $vals[] = $v;
    }
    if ($fields) {
        $db->run('INSERT INTO ' . qname($t) . ' (' . implode(', ', $fields) . ') VALUES (' . implode(', ', $ph) . ')', $vals);
    } else {
        $db->run('INSERT INTO ' . qname($t) . ' DEFAULT VALUES');
    }
    return array('success' => true, 'code' => 0, 'msg' => '新增成功', 'id' => $db->last_id());
}

function module_delete($db, $module, $ids) {
    if (!isset($GLOBALS['TABLES'][$module]) || in_array($module, $GLOBALS['RELATIONS'], true)) {
        return array('success' => false, 'code' => -1, 'msg' => '模块不存在');
    }
    $t = $GLOBALS['TABLES'][$module];
    $ints = array();
    foreach ((array)$ids as $x) {
        if (ctype_digit((string)$x)) {
            $ints[] = intval($x);
        }
    }
    if ($ints) {
        $ph = array();
        foreach ($ints as $i) {
            $ph[] = '?';
        }
        $db->run('DELETE FROM ' . qname($t) . ' WHERE id IN (' . implode(',', $ph) . ')', $ints);
    }
    return array('success' => true, 'code' => 0, 'msg' => '删除成功 ' . count($ints) . ' 条');
}

function module_tree($db, $module) {
    $cfg = array(
        'struct' => array('sys_struct', 'name'),
        'menu'   => array('sys_menu', 'name'),
        'webcat' => array('sys_webcat', 'title'),
    );
    if (!isset($cfg[$module])) {
        return array();
    }
    $rows = $db->all('SELECT * FROM ' . qname($cfg[$module][0]) . ' ORDER BY listsort, id');
    $nodes = array();
    foreach ($rows as $r) {
        $pid = (string)(isset($r['parent_id']) ? $r['parent_id'] : '0');
        $nodes[] = array(
            'id' => (string)$r['id'],
            'pId' => ($pid !== '' ? $pid : '0'),
            'name' => isset($r[$cfg[$module][1]]) ? (string)$r[$cfg[$module][1]] : '',
            'title' => isset($r['title']) ? (string)$r['title'] : '',
            'type' => isset($r['type']) ? (string)$r['type'] : '',
            'status' => isset($r['status']) && $r['status'] !== '' ? (string)$r['status'] : '1',
            'url' => isset($r['url']) ? (string)$r['url'] : '',
            'listsort' => isset($r['listsort']) ? (string)$r['listsort'] : '',
            'perms' => isset($r['perms']) ? (string)$r['perms'] : '',
            'note' => isset($r['note']) ? (string)$r['note'] : '',
            'create_time' => isset($r['create_time']) ? (string)$r['create_time'] : '',
            'update_time' => isset($r['update_time']) ? (string)$r['update_time'] : '',
            'open' => ($pid === '0' || $pid === ''),
        );
    }
    return $nodes;
}

function get_options($db, $source, $extra) {
    $mapping = array(
        'website'    => array('sys_website', 'id', 'title'),
        'webcat'     => array('sys_webcat', 'id', 'title'),
        'webpos'     => array('sys_webpos', 'id', 'title'),
        'adposition' => array('sys_adposition', 'id', 'title'),
        'struct'     => array('sys_struct', 'id', 'name'),
        'role'       => array('sys_role', 'id', 'name'),
        'redtype'    => array('sys_redtype', 'id', 'title'),
        'notice'     => array('sys_notice', 'id', 'title'),
    );
    if (isset($mapping[$source])) {
        $m = $mapping[$source];
        $rows = $db->all('SELECT ' . qname($m[1]) . ', ' . qname($m[2]) . ' FROM ' . qname($m[0]) . ' ORDER BY id');
        $out = array();
        foreach ($rows as $r) {
            $out[] = array('value' => (string)$r[$m[1]], 'label' => (string)$r[$m[2]]);
        }
        return $out;
    }
    if ($source === 'dict') {
        $rows = $db->all('SELECT * FROM sys_dict_data WHERE dict_type = ? ORDER BY listsort', array($extra));
        $out = array();
        foreach ($rows as $r) {
            $out[] = array('value' => (string)$r['dict_value'], 'label' => (string)$r['dict_label'], 'cls' => (string)$r['list_class']);
        }
        return $out;
    }
    if ($source === 'config_groups') {
        $rows = $db->all('SELECT value FROM sys_config WHERE type = "sys_config_group"');
        $out = array();
        foreach ($rows as $r) {
            foreach (explode("\n", str_replace("\r", '', (string)$r['value'])) as $line) {
                if (strpos($line, ':') !== false) {
                    $p = explode(':', $line, 2);
                    $out[] = array('value' => trim($p[0]), 'label' => trim($p[1]));
                }
            }
        }
        return $out;
    }
    return array();
}

/* ---------------- 前台公开只读接口（无需登录，仅白名单字段） ---------------- */
function ppick($row, $fields) {
    $out = array();
    foreach ($fields as $f) {
        $out[$f] = isset($row[$f]) ? (string)$row[$f] : '';
    }
    return $out;
}

function portal_overview($db) {
    $site = $db->one("SELECT * FROM sys_website WHERE is_default = '1' ORDER BY id LIMIT 1");
    if (!$site) {
        $site = $db->one('SELECT * FROM sys_website ORDER BY id LIMIT 1');
    }
    $namecfg = $db->one("SELECT value FROM sys_config WHERE type = 'sys_config_sysname' LIMIT 1");
    $cats = array();
    foreach ($db->all("SELECT * FROM sys_webcat WHERE status = '1' ORDER BY listsort, id") as $r) {
        $cats[] = ppick($r, array('id', 'title', 'parent_id', 'website', 'listsort', 'type', 'url', 'checkcode'));
    }
    $notices = array();
    foreach ($db->all("SELECT * FROM sys_notice WHERE status = '1' ORDER BY id DESC LIMIT 10") as $r) {
        $notices[] = ppick($r, array('id', 'title', 'type', 'create_time'));
    }
    $dict = array();
    foreach ($db->all("SELECT * FROM sys_dict_data WHERE dict_type = 'sys_notice_type' ORDER BY listsort") as $r) {
        $dict[$r['dict_value']] = (string)$r['dict_label'];
    }
    $stats = array();
    foreach (array('cat' => 'sys_webcat', 'content' => 'sys_weblist', 'notice' => 'sys_notice', 'site' => 'sys_website') as $k => $t) {
        $c = $db->one('SELECT COUNT(*) AS c FROM ' . qname($t));
        $stats[$k] = $c ? intval($c['c']) : 0;
    }
    return array(
        'site'      => $site ? ppick($site, array('id', 'code', 'title', 'name')) : array('id' => '0', 'code' => '', 'title' => 'ruoyi-sqlite', 'name' => 'ruoyi-sqlite'),
        'site_name' => $namecfg ? (string)$namecfg['value'] : 'ruoyi-sqlite',
        'cats'      => $cats,
        'notices'   => $notices,
        'dict'      => $dict,
        'stats'     => $stats,
    );
}

function portal_content_list($db, $q) {
    $where = array("status = '1'");
    $params = array();
    $catid = isset($q['catid']) ? trim((string)$q['catid']) : '';
    if ($catid !== '' && ctype_digit($catid)) {
        /* 选中父栏目时，同时包含其子栏目内容 */
        $ids = array($catid);
        foreach ($db->all('SELECT id, parent_id FROM sys_webcat') as $r) {
            if ((string)$r['parent_id'] === $catid) {
                $ids[] = (string)$r['id'];
            }
        }
        $ph = array();
        foreach ($ids as $i) {
            $ph[] = '?';
            $params[] = $i;
        }
        $where[] = 'CAST(catid AS TEXT) IN (' . implode(',', $ph) . ')';
    }
    $kw = isset($q['keyword']) ? trim((string)$q['keyword']) : '';
    if ($kw !== '') {
        $where[] = '(title LIKE ? OR remark LIKE ?)';
        $params[] = '%' . $kw . '%';
        $params[] = '%' . $kw . '%';
    }
    $w = implode(' AND ', $where);
    $cnt = $db->one('SELECT COUNT(*) AS c FROM sys_weblist WHERE ' . $w, $params);
    $total = $cnt ? intval($cnt['c']) : 0;
    $page = isset($q['page']) ? max(1, intval($q['page'])) : 1;
    $limit = isset($q['limit']) ? max(1, min(60, intval($q['limit']))) : 9;
    $rows = $db->all('SELECT * FROM sys_weblist WHERE ' . $w . ' ORDER BY subtime DESC, id DESC LIMIT ? OFFSET ?',
        array_merge($params, array($limit, ($page - 1) * $limit)));
    $titles = array();
    foreach ($db->all('SELECT id, title FROM sys_webcat') as $r) {
        $titles[(string)$r['id']] = (string)$r['title'];
    }
    $out = array();
    $fields = array('id', 'title', 'remark', 'thumbimg', 'catid', 'website', 'click', 'author', 'froms', 'create_time', 'subtime', 'linkurl');
    foreach ($rows as $r) {
        $item = ppick($r, $fields);
        $item['cat_title'] = isset($titles[$item['catid']]) ? $titles[$item['catid']] : '';
        $out[] = $item;
    }
    return array('total' => $total, 'page' => $page, 'limit' => $limit, 'rows' => $out);
}

function portal_article($db, $kind, $id) {
    if (!ctype_digit((string)$id)) {
        return null;
    }
    if ($kind === 'notice') {
        $r = $db->one('SELECT * FROM sys_notice WHERE id = ? AND status = ?', array(intval($id), '1'));
        return $r ? ppick($r, array('id', 'title', 'type', 'content', 'create_time')) : null;
    }
    $r = $db->one('SELECT * FROM sys_weblist WHERE id = ? AND status = ?', array(intval($id), '1'));
    if (!$r) {
        return null;
    }
    $out = ppick($r, array('id', 'title', 'remark', 'thumbimg', 'catid', 'click', 'author', 'froms', 'create_time', 'subtime', 'linkurl'));
    $cat = $db->one('SELECT title FROM sys_webcat WHERE id = ?', array($out['catid']));
    $out['cat_title'] = $cat ? (string)$cat['title'] : '';
    return $out;
}

/* ---------------- 路由分发 ---------------- */
try {
    init_db();
    $r = isset($_GET['r']) ? trim($_GET['r'], '/') : '';
    if ($r === '' && !empty($_SERVER['PATH_INFO'])) {
        $r = trim($_SERVER['PATH_INFO'], '/');
    }
    $r = preg_replace('/^api\//', '', $r);
    $method = isset($_SERVER['REQUEST_METHOD']) ? strtoupper($_SERVER['REQUEST_METHOD']) : 'GET';

    if ($method === 'GET') {
        if ($r === 'captcha' || $r === 'captcha/admin') {
            $code = make_captcha_code();
            $_SESSION['captcha'] = strtolower($code);
            $_SESSION['captcha_ts'] = time();
            header('Content-Type: image/svg+xml; charset=utf-8');
            echo captcha_svg($code);
            exit;
        }
        if ($r === 'session') {
            out_json(array('logged' => !empty($_SESSION['user']), 'user' => isset($_SESSION['user']) ? $_SESSION['user'] : null, 'default_account' => 'ceshi'));
        }
        if ($r === 'logout') {
            $_SESSION['user'] = null;
            $_SESSION['captcha'] = null;
            ok('已退出登录');
        }
        /* 前台首页公开接口（只读、字段白名单，不返回任何后台权限数据） */
        if (strpos($r, 'portal') === 0) {
            $db = new RDB();
            if ($r === 'portal' || $r === 'portal/overview') {
                ok(array('data' => portal_overview($db)));
            }
            if ($r === 'portal/list') {
                ok(array('data' => portal_content_list($db, $_GET)));
            }
            if ($r === 'portal/article') {
                $kind = isset($_GET['kind']) ? $_GET['kind'] : 'content';
                $a = portal_article($db, $kind, isset($_GET['id']) ? $_GET['id'] : '');
                if (!$a) {
                    err('内容不存在或已下线', 404);
                }
                ok(array('data' => $a));
            }
            err('接口不存在', 404);
        }
        require_auth();
        $db = new RDB();
        if ($r === 'menu') {
            $u = $_SESSION['user'];
            ok(array('user' => array('name' => $u['realname'], 'username' => $u['username'], 'dept' => '研发部门'), 'menus' => nav_menus()));
        }
        if ($r === 'dashboard') {
            $stats = array();
            foreach ($GLOBALS['TABLES'] as $k => $t) {
                $row = $db->one('SELECT COUNT(*) AS c FROM ' . qname($t));
                $stats[$k] = $row ? intval($row['c']) : 0;
            }
            ok(array('stats' => $stats,
                     'logs' => $db->all('SELECT * FROM sys_loginlog ORDER BY id DESC LIMIT 8'),
                     'notices' => $db->all('SELECT * FROM sys_notice ORDER BY id DESC LIMIT 5')));
        }
        if ($r === 'options') {
            $src = isset($_GET['source']) ? $_GET['source'] : '';
            $extra = isset($_GET['extra']) ? $_GET['extra'] : '';
            if (strpos($src, 'dict:') === 0 && $extra === '') {
                $extra = substr($src, 5);
                $src = 'dict';
            }
            ok(array('options' => get_options($db, $src, $extra)));
        }
        if ($r === 'role/menu') {
            $rid = isset($_GET['role_id']) ? $_GET['role_id'] : '';
            $rows = $db->all('SELECT menu_id FROM sys_role_menu WHERE role_id = ?', array($rid));
            $checked = array();
            foreach ($rows as $row) {
                $checked[] = $row['menu_id'];
            }
            ok(array('checked' => $checked));
        }
        if ($r === 'tree') {
            $mod = isset($_GET['module']) ? $_GET['module'] : 'struct';
            ok(array('nodes' => module_tree($db, $mod)));
        }
        if ($r === 'cache/clear') {
            ok('缓存清理成功');
        }
        if ($r === 'export') {
            $mod = isset($_GET['module']) ? $_GET['module'] : '';
            if (!isset($GLOBALS['TABLES'][$mod])) {
                err('模块不存在');
            }
            $rows = $db->all('SELECT * FROM ' . qname($GLOBALS['TABLES'][$mod]) . ' ORDER BY id');
            $lines = array();
            if ($rows) {
                $keys = array_keys($rows[0]);
                $esc = function ($v) {
                    $v = (string)$v;
                    return '"' . str_replace('"', '""', $v) . '"';
                };
                $lines[] = implode(',', array_map($esc, $keys));
                foreach ($rows as $row) {
                    $cells = array();
                    foreach ($keys as $k) {
                        $cells[] = $esc(isset($row[$k]) ? $row[$k] : '');
                    }
                    $lines[] = implode(',', $cells);
                }
            }
            header('Content-Type: text/csv; charset=utf-8');
            header('Content-Disposition: attachment; filename="' . $mod . '.csv"');
            echo "\xEF\xBB\xBF" . implode("\r\n", $lines);
            exit;
        }
        err('接口不存在', 404);
    }

    /* POST */
    $body = body_json();
    if ($r === 'login') {
        $code = strtolower(trim(isset($body['captcha']) ? $body['captcha'] : ''));
        $expected = isset($_SESSION['captcha']) ? $_SESSION['captcha'] : '';
        $ts = isset($_SESSION['captcha_ts']) ? $_SESSION['captcha_ts'] : 0;
        if (!$expected || (time() - $ts) > CAPTCHA_TTL) {
            err('验证码已过期，请点击刷新');
        }
        $_SESSION['captcha'] = null;
        $username = isset($body['username']) ? (string)$body['username'] : '';
        $password = isset($body['password']) ? (string)$body['password'] : '';
        if ($code !== $expected) {
            add_login_log($username, 0, '验证码错误');
            err('验证码错误');
        }
        $db = new RDB();
        $row = $db->one('SELECT * FROM sys_admin WHERE username = ?', array($username));
        if (!$row || !verify_pwd($password, $row['password'])) {
            add_login_log($username, 0, '用户名或密码错误');
            err('用户名或密码错误');
        }
        if (strval($row['status']) !== '1') {
            err('该账号已停用');
        }
        $user = array('id' => (string)$row['id'], 'username' => $row['username'], 'realname' => $row['realname'], 'note' => $row['note']);
        $_SESSION['user'] = $user;
        $db->run('UPDATE sys_admin SET last_time=?, last_ip=? WHERE id=?', array(now_str(), client_ip(), intval($row['id'])));
        add_login_log($row['username'], 1, '登陆成功');
        ok(array('msg' => '登录成功', 'user' => $user));
    }

    require_auth();
    $db = new RDB();
    if ($r === 'cache/clear') {
        ok('缓存清理成功');
    }
    if ($r === 'unlock') {
        $u = $_SESSION['user'];
        $row = $db->one('SELECT password FROM sys_admin WHERE username=?', array($u['username']));
        if ($row && verify_pwd(isset($body['password']) ? (string)$body['password'] : '', $row['password'])) {
            ok('解锁成功');
        }
        err('密码不正确');
    }
    if ($r === 'password') {
        $u = $_SESSION['user'];
        $old = isset($body['old']) ? (string)$body['old'] : '';
        $new = isset($body['new']) ? (string)$body['new'] : '';
        if (strlen($new) < 5) {
            err('新密码长度不能少于5位');
        }
        $row = $db->one('SELECT * FROM sys_admin WHERE username=?', array($u['username']));
        if (!$row || !verify_pwd($old, $row['password'])) {
            err('原密码不正确');
        }
        $db->run('UPDATE sys_admin SET password=? WHERE id=?', array(hash_pwd($new), intval($row['id'])));
        ok('密码修改成功');
    }
    if ($r === 'role/menu') {
        $rid = isset($body['role_id']) ? (string)$body['role_id'] : '';
        $ids = isset($body['menu_ids']) && is_array($body['menu_ids']) ? $body['menu_ids'] : array();
        $db->run('DELETE FROM sys_role_menu WHERE role_id = ?', array($rid));
        foreach ($ids as $mid) {
            $db->run('INSERT INTO sys_role_menu (role_id, menu_id) VALUES (?, ?)', array($rid, (string)$mid));
        }
        ok('权限保存成功');
    }
    if ($r === 'loginlog/clear') {
        $db->run('DELETE FROM sys_loginlog');
        ok('登录日志已清空');
    }
    if ($r === 'list') {
        out_json(module_list($db, isset($body['module']) ? $body['module'] : '', $body));
    }
    if ($r === 'save') {
        $row = isset($body['row']) ? $body['row'] : array();
        out_json(module_save($db, isset($body['module']) ? $body['module'] : '', $row));
    }
    if ($r === 'delete') {
        $ids = isset($body['ids']) ? $body['ids'] : array();
        out_json(module_delete($db, isset($body['module']) ? $body['module'] : '', $ids));
    }
    if ($r === 'tree') {
        ok(array('nodes' => module_tree($db, isset($body['module']) ? $body['module'] : 'struct')));
    }
    err('接口不存在', 404);
} catch (Exception $e) {
    out_json(array('success' => false, 'code' => -1, 'msg' => '服务异常：' . $e->getMessage()));
}
