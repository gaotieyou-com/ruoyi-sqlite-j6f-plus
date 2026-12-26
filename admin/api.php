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
define('UPLOAD_DIR', BASE_DIR . '/uploads');
define('DATA_DIR', dirname(DB_PATH));
define('MAX_IMPORT_ROWS', 20000);
define('MAX_UPLOAD_SIZE', 10 * 1024 * 1024);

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
    'mp_dataset'   => 'mp_dataset',
    'mp_dataset_row'=> 'mp_dataset_row',
    'mp_image'     => 'mp_image',
    'mp_guide'     => 'mp_guide',
    'mp_apilog'    => 'mp_apilog',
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
        $db = new RDB();
        ensure_mp_schema($db);
        ensure_mp_menus($db);
        mp_seed_defaults($db);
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
        if (strpos($mod, 'mp_') === 0) continue; /* 小程序表由 ensure_mp_schema 统一建表 */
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
        if (strpos($mod, 'mp_') === 0) continue;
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
    ensure_mp_schema($db);
    ensure_mp_menus($db);
    mp_seed_defaults($db);
}

function ensure_mp_menus($db) {
    $items = array(
        array('200', '0', '小程序数据', 'M', '', '', 'fa fa-weixin', '5', '小程序接口与素材'),
        array('201', '200', '文字接口配置', 'C', '/admin/mp_dataset/index', 'mp:dataset:index', 'fa fa-file-text-o', '1', '文字接口与表格导入'),
        array('202', '200', '接口清单生成', 'C', '/admin/mp_apilist/index', 'mp:apilist:index', 'fa fa-cubes', '2', '一键生成接口列表 JSON'),
        array('203', '200', '静态 JSON 下载', 'C', '/admin/mp_static/index', 'mp:static:index', 'fa fa-cloud-download', '3', '生成 /data/XXX.json'),
        array('204', '200', '图片素材', 'C', '/admin/mp_images/index', 'mp:images:index', 'fa fa-picture-o', '4', '图片上传与直链'),
        array('210', '0', '备案助手', 'M', '', '', 'fa fa-book', '6', '小程序备案教程'),
        array('211', '210', '小程序备案教程', 'C', '/admin/mp_guide/index', 'mp:guide:index', 'fa fa-graduation-cap', '1', '备案教程栏目维护'),
        array('20101', '201', '接口编辑与导入', 'F', '', 'mp:dataset:edit', '', '1', ''),
        array('20301', '203', '生成静态文件', 'F', '', 'mp:static:build', '', '1', ''),
        array('20401', '204', '图片上传与删除', 'F', '', 'mp:images:upload', '', '1', ''),
        array('21101', '211', '教程编辑', 'F', '', 'mp:guide:edit', '', '1', '')
    );
    foreach ($items as $it) {
        $row = $db->one('SELECT id FROM sys_menu WHERE id=?', array($it[0]));
        if (!$row) {
            $db->run('INSERT INTO sys_menu (id,name,parent_id,listsort,url,target,type,status,is_refresh,perms,icon,create_time,update_time,note) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?)',
                array($it[0], $it[2], $it[1], $it[7], $it[4], '0', $it[3], '1', '0', $it[5], $it[6], now_str(), now_str(), $it[8]));
        }
        foreach (array('1', '2') as $rid) {
            $has = $db->one('SELECT menu_id FROM sys_role_menu WHERE role_id=? AND menu_id=?', array($rid, $it[0]));
            if (!$has) $db->run('INSERT INTO sys_role_menu (role_id,menu_id) VALUES (?,?)', array($rid, $it[0]));
        }
    }
}

/* ---------------- 小程序轻量化后台：自动建表与默认数据（上传覆盖即可自动升级） ---------------- */
function ensure_mp_schema($db) {
    $schema = array(
        'mp_dataset' => 'CREATE TABLE IF NOT EXISTS "mp_dataset" (
            "id" INTEGER PRIMARY KEY AUTOINCREMENT,
            "code" TEXT NOT NULL DEFAULT "",
            "name" TEXT NOT NULL DEFAULT "",
            "description" TEXT NOT NULL DEFAULT "",
            "fields_json" TEXT NOT NULL DEFAULT "[]",
            "row_count" TEXT NOT NULL DEFAULT "0",
            "status" TEXT NOT NULL DEFAULT "1",
            "create_time" TEXT NOT NULL DEFAULT "",
            "update_time" TEXT NOT NULL DEFAULT ""
        )',
        'mp_dataset_row' => 'CREATE TABLE IF NOT EXISTS "mp_dataset_row" (
            "id" INTEGER PRIMARY KEY AUTOINCREMENT,
            "dataset_id" TEXT NOT NULL DEFAULT "",
            "sort" TEXT NOT NULL DEFAULT "0",
            "data_json" TEXT NOT NULL DEFAULT "{}",
            "create_time" TEXT NOT NULL DEFAULT "",
            "update_time" TEXT NOT NULL DEFAULT ""
        )',
        'mp_image' => 'CREATE TABLE IF NOT EXISTS "mp_image" (
            "id" INTEGER PRIMARY KEY AUTOINCREMENT,
            "name" TEXT NOT NULL DEFAULT "",
            "group_name" TEXT NOT NULL DEFAULT "default",
            "path" TEXT NOT NULL DEFAULT "",
            "url" TEXT NOT NULL DEFAULT "",
            "ext" TEXT NOT NULL DEFAULT "",
            "size" TEXT NOT NULL DEFAULT "0",
            "create_time" TEXT NOT NULL DEFAULT ""
        )',
        'mp_guide' => 'CREATE TABLE IF NOT EXISTS "mp_guide" (
            "id" INTEGER PRIMARY KEY AUTOINCREMENT,
            "category" TEXT NOT NULL DEFAULT "备案流程",
            "title" TEXT NOT NULL DEFAULT "",
            "summary" TEXT NOT NULL DEFAULT "",
            "content" TEXT NOT NULL DEFAULT "",
            "sort" TEXT NOT NULL DEFAULT "0",
            "status" TEXT NOT NULL DEFAULT "1",
            "create_time" TEXT NOT NULL DEFAULT "",
            "update_time" TEXT NOT NULL DEFAULT ""
        )',
        'mp_apilog' => 'CREATE TABLE IF NOT EXISTS "mp_apilog" (
            "id" INTEGER PRIMARY KEY AUTOINCREMENT,
            "code" TEXT NOT NULL DEFAULT "",
            "query" TEXT NOT NULL DEFAULT "",
            "ip" TEXT NOT NULL DEFAULT "",
            "status" TEXT NOT NULL DEFAULT "0",
            "create_time" TEXT NOT NULL DEFAULT ""
        )'
    );
    foreach ($schema as $t => $sql) {
        $db->exec_sql($sql);
        $want = array();
        if (preg_match_all('/"([a-z_]+)"\s+TEXT/', $sql, $m)) {
            $want = $m[1];
        }
        $have = $db->columns($t);
        foreach ($want as $c) {
            if (!in_array($c, $have, true)) {
                $db->exec_sql('ALTER TABLE ' . qname($t) . ' ADD COLUMN ' . qname($c) . ' TEXT NOT NULL DEFAULT ""');
            }
        }
    }
    $db->exec_sql('CREATE UNIQUE INDEX IF NOT EXISTS "idx_mp_dataset_code" ON "mp_dataset" ("code")');
    $db->exec_sql('CREATE INDEX IF NOT EXISTS "idx_mp_dataset_row_ds" ON "mp_dataset_row" ("dataset_id")');
}

function mp_seed_defaults($db) {
    $mark = $db->one("SELECT id FROM sys_config WHERE type = 'mp_seeded' LIMIT 1");
    if ($mark) return;
    $c = $db->one('SELECT COUNT(*) AS c FROM mp_guide');
    if ($c && intval($c['c']) === 0) {
        $guides = array(
            array('备案流程', '一、小程序备案总览与时间线',
                '未备案的小程序将无法上架与发布新版本，按「主体认证 → 填报备案信息 → 平台初审 → 管局审核 → 备案号展示」五步完成，通常 1~20 个工作日。',
                "【重要前提】\n1. 小程序已完成微信认证（企业/组织主体），且认证主体与备案主体一致。\n2. 小程序名称、头像、简介不得涉及未取得许可的前置审批类目。\n3. 已完成服务器域名配置（HTTPS + 已备案域名），本后台上传至该域名即可。\n\n【流程时间线】\nStep 1 主体信息核验：在微信公众平台「设置 → 小程序备案」填写主体证件、法人/负责人信息，微信支付验证或法人扫脸核验，约 1~3 天。\nStep 2 填写小程序信息：名称、服务类目、简介、前置审批/特殊资质、负责人与应急联系人。\nStep 3 平台初审：腾讯客服审核，一般 1~3 个工作日，退回后按意见修改重提。\nStep 4 管局审核：各省通信管理局审核，一般 5~20 个工作日，会发送短信核验，务必在 24 小时内完成短信核验。\nStep 5 备案完成：获得「粤ICP备XXXXXXXX号-X」备案号，须在小程序「关于」页面显著位置展示，并在 30 日内完成工信部备案核验。\n\n【本后台配合】\n备案教程栏目可直接在后台编辑；小程序可通过公开接口 mp/guide 拉取最新教程展示给用户。"),
            array('备案材料', '二、备案所需材料清单（按主体类型）',
                '企业主体需营业执照、法人身份证、负责人身份证与核验；个人主体暂不支持小程序备案（需为组织/企业/个体工商户）。',
                "【企业 / 个体工商户】\n1. 营业执照原件扫描件（清晰、四角完整、在有效期内）。\n2. 法定代表人身份证正反面照片 + 手机号。\n3. 小程序负责人身份证正反面 + 手机号 + 任职证明（部分省份要求）。\n4. 应急联系人姓名与手机号（不可与负责人相同）。\n5. 如服务类目涉及特殊行业：增值电信业务经营许可证、食品经营许可证、ICP 许可证、软件著作权等对应资质。\n6. 域名证书与服务器信息（若使用 API 或静态 JSON 域名，需已完成网站备案）。\n\n【事业单位 / 社会组织】\n1. 事业单位法人证书 / 社会组织登记证书。\n2. 法定代表人身份证与负责人信息。\n3. 对应类目的资质文件。\n\n【避坑提示】\n· 证件照片不要加水印或过度压缩，建议 JPG/PNG 且小于 2MB。\n· 主体名称必须与微信认证主体、营业执照完全一致，一字不差。\n· 负责人手机号需本人实名，管局会发短信核验。"),
            array('信息填报', '三、服务类目与小程序信息填写要点',
                '服务类目必须与实际功能一致；选择「工具 / 信息查询」类目时，后台文字接口与图片素材功能一般无需额外前置资质。',
                "【类目选择】\n1. 进入「微信公众平台 → 小程序备案 → 填写备案信息 → 服务类目」。\n2. 轻量化数据查询、图文展示类小程序常选：工具 → 信息查询 / 效率 / 备忘录；或「资讯 → 信息资讯」。\n3. 涉及「新闻、医疗、教育、金融、直播、电商、餐饮」等类目需提供对应主管部门批文或许可证，切勿错选导致驳回。\n\n【填写规范】\n· 小程序名称：不得含「中国」「国家」「最高级」等敏感词，不得与已备案名称重复。\n· 服务内容描述：写明「提供XX信息查询、图文展示与用户留言等轻量化服务」，与后台实际接口一一对应。\n· 小程序图标与封面：不得使用国旗、国徽、党徽及侵权图片。\n\n【域名与接口】\n· 本后台的公开接口统一返回 {code, msg, data, meta}，配置 request 合法域名为你的 HTTPS 域名即可。\n· 若小程序使用静态 JSON 文件（/data/xxx.json），同样需在 request 合法域名白名单中。\n· 图片域名需加入 downloadFile 合法域名，或在「 socket / 业务域名」按需配置。"),
            array('审核与核验', '四、提交审核、短信核验与备案号展示',
                '管局审核期间会发送工信部短信核验码，需在 24 小时内完成；通过后必须在小程序内展示备案号并跳转工信部备案系统。',
                "【提交后做什么】\n1. 微信平台初审：留意「小程序备案」状态与站内信，被驳回时按「驳回原因」逐条修改后重新提交。\n2. 管局短信核验：收到 [工信部] 短信后，按链接进入 https://beian.miit.gov.cn 输入核验码；超时未核验会直接退回。\n3. 备案通过：在「设置 → 小程序备案」复制备案号，例如「京ICP备2026XXXXXX号-1X」。\n\n【必须展示】\n在小程序「关于 / 我的」页面显著位置展示：\n  备案号：XXICP备XXXXXXXX号-X\n并支持点击跳转工信部备案查询系统（web-view 或复制后浏览器打开）。\n\n【变更与注销】\n· 小程序主体、名称、负责人变更需同步提交备案变更。\n· 不再运营的小程序应及时注销备案，避免主体下号段占用。\n· 本后台把备案号写入「网站设置 → 基本设置」或直接作为文字接口维护，小程序动态拉取展示即可，无需发版。"),
            array('常见问题', '五、备案高频驳回原因与解决办法',
                '最常见驳回：主体不一致、类目与功能不符、证件模糊、负责人手机号无法核验、名称涉及前置审批。',
                "Q1：提示「主体信息不一致」？\nA：微信认证主体、营业执照、备案填报主体三者必须完全一致；若曾变更企业名称，先完成微信认证主体变更再备案。\n\nQ2：提示「服务类目需前置审批」？\nA：更换为与实际功能匹配且无需前置审批的类目，或补齐许可证后再提交。\n\nQ3：收不到工信部短信核验？\nA：确认负责人手机号无误、未拦截 106 开头短信；可在备案系统重新发送核验码，24 小时内完成。\n\nQ4：备案要多久？\nA：平台初审通常 1~3 个工作日，管局审核一般 5~20 个工作日，各省快慢不同。\n\nQ5：已经上线的小程序没备案怎么办？\nA：尽快在公众平台补办备案，未备案的新版本发布会被拦截；部分存量小程序会被限制搜索或新用户访问。\n\nQ6：后台接口需要额外备案吗？\nA：接口所用域名必须已完成网站备案（ICP 备案）并开启 HTTPS；本后台上传到已备案域名的子目录即可，共用该域名备案。"),
            array('小程序对接', '六、本后台接口与小程序调用速查',
                '统一返回格式、接口清单、静态 JSON 与图片直链，复制即可在小程序 wx.request 中使用。',
                "【统一响应格式】\n{ \"code\": 0, \"msg\": \"ok\", \"data\": {}, \"meta\": { \"time\": \"...\", \"timestamp\": 0 } }\n成功 code = 0，失败为非 0，data 为 null。\n\n【常用接口】\n· GET  api.php?r=mp/list                     接口列表 JSON（一键生成）\n· GET  api.php?r=mp/get&code=xxx&page=1&limit=20   读取文字接口数据\n· GET  api.php?r=mp/info&code=xxx            获取字段与说明\n· GET  api.php?r=mp/images&group=default     图片列表\n· GET  api.php?r=mp/guide                    备案教程列表\n· GET  api.php?r=mp/manifest                 完整接口清单\n\n【wx.request 示例】\nwx.request({\n  url: 'https://你的域名/admin/api.php?r=mp/get',\n  data: { code: 'notice', page: 1, limit: 20 },\n  success(res) {\n    if (res.data.code === 0) console.log(res.data.data.rows);\n  }\n});\n\n【非接口小程序（只读静态 JSON）】\n后台「静态 JSON 下载」一键生成 /data/xxx.json：\nwx.request({ url: 'https://你的域名/admin/data/notice.json', success: ... });\n\n【图片直链】\n后台「图片素材」上传后复制 URL，直接用于 <image src=\"...\"> 或 wx.downloadFile。")
        );
        foreach ($guides as $i => $g) {
            $db->run('INSERT INTO mp_guide (category,title,summary,content,sort,status,create_time,update_time) VALUES (?,?,?,?,?,?,?,?)',
                array($g[0], $g[1], $g[2], $g[3], (string)$i, '1', now_str(), now_str()));
        }
    }
    $c = $db->one('SELECT COUNT(*) AS c FROM mp_dataset');
    if ($c && intval($c['c']) === 0) {
        $fields = array('title', 'content', 'sort', 'status');
        $db->run('INSERT INTO mp_dataset (code,name,description,fields_json,row_count,status,create_time,update_time) VALUES (?,?,?,?,?,?,?,?)',
            array('demo_text', '示例文字接口', '演示如何配置文字数据并生成统一 JSON，可在后台直接修改或删除',
                  json_encode($fields, JSON_UNESCAPED_UNICODE), '2', '1', now_str(), now_str()));
        $dsid = $db->last_id();
        foreach (array(
            array('title' => '欢迎使用小程序轻量化后台', 'content' => '上传 PHP 服务器即可自动运行，支持角色权限管理。', 'sort' => '1', 'status' => '1'),
            array('title' => '配置文字接口', 'content' => '支持 Excel / CSV 批量导入，一键生成接口清单与静态 JSON。', 'sort' => '2', 'status' => '1')
        ) as $i => $row) {
            $db->run('INSERT INTO mp_dataset_row (dataset_id,sort,data_json,create_time,update_time) VALUES (?,?,?,?,?)',
                array((string)$dsid, (string)($i + 1), json_encode($row, JSON_UNESCAPED_UNICODE), now_str(), now_str()));
        }
    }
    $c = $db->one('SELECT COUNT(*) AS c FROM mp_image');
    if ($c && intval($c['c']) === 0) {
        $samples = array('qrcode.png' => '示例二维码', 'profile.jpg' => '示例头像');
        foreach ($samples as $f => $name) {
            $src = BASE_DIR . '/static/images/' . $f;
            if (!file_exists($src)) continue;
            if (!is_dir(UPLOAD_DIR . '/demo')) @mkdir(UPLOAD_DIR . '/demo', 0755, true);
            $dst = UPLOAD_DIR . '/demo/' . $f;
            if (!file_exists($dst)) @copy($src, $dst);
            $db->run('INSERT INTO mp_image (name,group_name,path,url,ext,size,create_time) VALUES (?,?,?,?,?,?,?)',
                array($name, 'demo', 'uploads/demo/' . $f, mp_base_url() . '/uploads/demo/' . $f,
                      strtolower(pathinfo($f, PATHINFO_EXTENSION)), (string)filesize($dst), now_str()));
        }
    }
    $db->run("INSERT INTO sys_config (title,type,style,is_sys,groups,value,extra,note,listsort,create_time,update_time) VALUES ('小程序初始化标记','mp_seeded','text','1','','1','','','0',?,?)",
        array(now_str(), now_str()));
}

function out_json($data) {
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($data, JSON_UNESCAPED_UNICODE);
    exit;
}

function load_linkmeng_markdown() {
    $candidates = array(
        dirname(__DIR__) . '/linkmeng/README.md',
        __DIR__ . '/linkmeng/README.md'
    );
    foreach ($candidates as $p) {
        if (is_file($p)) {
            $s = @file_get_contents($p);
            if ($s !== false && trim($s) !== '') {
                return $s;
            }
        }
    }
    return implode("\n", array(
        '# LinkMeng · 上云优惠与服务器推荐',
        '',
        '## 一、官方优惠入口',
        '',
        '| 云厂商 | 活动名称 | 专属入口 | 权益说明 |',
        '| :--- | :--- | :--- | :--- |',
        '| **阿里云** | 云小站官方上云特惠 | [立即进入阿里云云小站](https://www.aliyun.com/minisite/goods?userCode=qqbc2usq) | 云小站专属折扣优惠，汇集爆款云产品 |',
        '| **腾讯云** | 腾讯云官方上云活动 | [立即进入腾讯云活动页](https://cloud.tencent.com/act/cps/redirect?redirect=2446&cps_key=50f8a4cb23c2e06ea4eb495d47786825&from=console) | 腾讯云官方活动专属推广通道 |',
        '',
        '## 二、本项目选购与部署建议',
        '',
        '本项目后台采用 **PHP + SQLite**（兼容 Python 本地预览），前端为轻量级静态门户，对服务器配置要求较低：',
        '',
        '1. **服务器类型**：个人或小型小程序项目优先选择「轻量应用服务器」，带宽和流量包通常比同价位传统云服务器更实用。',
        '2. **最低配置参考**：1 核 1G / 1 核 2G 即可起步；若同时运行较多站点或管理后台任务，建议 2 核 2G。',
        '3. **运行环境**：PHP 5.6 ~ 8.x，需开启 sqlite3 或 pdo_sqlite 扩展；Nginx 或 Apache（宝塔面板、LNMP 一键包均可）；admin/data/ 与 admin/uploads/ 需可写（权限 755）。',
        '4. **域名与备案**：大陆境内服务器绑定域名需完成 ICP 备案，小程序 wx.request 还需配置 HTTPS 合法域名；免备案可选中国香港或海外节点。',
        '5. **优惠与续费提示**：新客专享、首购特惠通常仅限未购买过对应产品的账号；部分低价活动机续费价格高于首购价，下单前请查看续费规则。',
        '6. **早鸟备案期间使用提示**：如临时使用，确认图片和文字资源符合政策前提下，上传审核后可直接启用 https://j6f.cn 添加到微信小程序白名单，只需9.9一年。',
        '',
        '## 三、免责声明',
        '',
        '- 本文档仅整理云厂商公开活动入口及推广链接，不代表云厂商官方担保或承诺固定折扣。',
        '- 实际可购买配置、地域、带宽、流量、活动有效期及返佣到账规则，请以阿里云、腾讯云官网订单页与活动规则说明为准。'
    ));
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

/* ---------------- 权限体系：角色 → 菜单 → 权限标识 ---------------- */
function user_role_ids($db, $user) {
    $ids = array();
    $uid = isset($user['id']) ? (string)$user['id'] : '0';
    foreach ($db->all('SELECT role_id FROM sys_admin_role WHERE admin_id = ?', array($uid)) as $r) {
        $ids[] = (string)$r['role_id'];
    }
    $row = $db->one('SELECT roleid, rolename FROM sys_admin WHERE id = ?', array(intval($uid)));
    if ($row) {
        foreach (explode(',', str_replace('，', ',', (string)$row['roleid'])) as $x) {
            $x = trim($x);
            if ($x !== '' && !in_array($x, $ids, true)) $ids[] = $x;
        }
    }
    if (isset($user['username']) && $user['username'] === 'admin') $ids[] = '1';
    return $ids;
}

function is_super_admin($db, $user) {
    if (isset($user['username']) && $user['username'] === 'admin') return true;
    foreach (user_role_ids($db, $user) as $rid) {
        $r = $db->one('SELECT rolekey FROM sys_role WHERE id = ?', array($rid));
        if ($r && ($r['rolekey'] === 'administrator' || $r['rolekey'] === 'admin')) return true;
    }
    return false;
}

function user_perms($db, $user) {
    $out = array();
    if (is_super_admin($db, $user)) {
        foreach ($db->all('SELECT perms FROM sys_menu WHERE perms <> ""') as $r) {
            $out[] = (string)$r['perms'];
        }
        return array_unique($out);
    }
    foreach (user_role_ids($db, $user) as $rid) {
        foreach ($db->all('SELECT m.perms FROM sys_role_menu rm JOIN sys_menu m ON m.id = rm.menu_id WHERE rm.role_id = ? AND m.perms <> ""', array($rid)) as $r) {
            $out[] = (string)$r['perms'];
        }
    }
    return array_unique($out);
}

function require_perm($db, $perm) {
    $u = require_auth();
    if (is_super_admin($db, $u)) return $u;
    $perms = user_perms($db, $u);
    if (!in_array($perm, $perms, true) && !in_array('*', $perms, true)) {
        err('无权限执行此操作（需要：' . $perm . '）', 403);
    }
    return $u;
}

function mp_base_url() {
    $https = (!empty($_SERVER['HTTPS']) && strtolower($_SERVER['HTTPS']) !== 'off')
        || (isset($_SERVER['HTTP_X_FORWARDED_PROTO']) && strtolower($_SERVER['HTTP_X_FORWARDED_PROTO']) === 'https');
    $scheme = $https ? 'https' : 'http';
    $host = isset($_SERVER['HTTP_HOST']) && $_SERVER['HTTP_HOST'] !== ''
        ? $_SERVER['HTTP_HOST'] : (isset($_SERVER['SERVER_NAME']) ? $_SERVER['SERVER_NAME'] : 'localhost');
    $script = isset($_SERVER['SCRIPT_NAME']) ? str_replace('\\', '/', $_SERVER['SCRIPT_NAME']) : '/api.php';
    $dir = rtrim(dirname($script), '/');
    if ($dir === '.') $dir = '';
    return $scheme . '://' . $host . $dir;
}

function mp_out($data, $code, $msg, $extra) {
    $res = array(
        'code' => intval($code),
        'msg'  => $msg,
        'data' => $data,
        'meta' => array('time' => now_str(), 'timestamp' => time())
    );
    if (is_array($extra)) $res['meta'] = array_merge($res['meta'], $extra);
    out_json($res);
}
function mp_ok($data, $msg, $extra) { mp_out($data, 0, $msg === null ? 'ok' : $msg, $extra); }
function mp_err($msg, $code) { mp_out(null, $code ? $code : 400, $msg, null); }

function mp_safe_code($code) {
    $code = strtolower(trim((string)$code));
    return preg_match('/^[a-z0-9][a-z0-9_-]{0,63}$/', $code) ? $code : '';
}

function mp_log($db, $code, $query, $status) {
    try {
        $db->run('INSERT INTO mp_apilog (code,query,ip,status,create_time) VALUES (?,?,?,?,?)',
            array((string)$code, substr((string)$query, 0, 500), client_ip(), (string)$status, now_str()));
        $cnt = intval($db->one('SELECT COUNT(*) AS c FROM mp_apilog')['c']);
        if ($cnt > 2000) $db->exec_sql('DELETE FROM mp_apilog WHERE id NOT IN (SELECT id FROM mp_apilog ORDER BY id DESC LIMIT 1000)');
    } catch (Exception $e) {}
}

function mp_fields($ds) {
    $f = json_decode(isset($ds['fields_json']) ? $ds['fields_json'] : '[]', true);
    return is_array($f) ? $f : array();
}

function mp_ds_by_code($db, $code) {
    $code = mp_safe_code($code);
    if ($code === '') return null;
    return $db->one('SELECT * FROM mp_dataset WHERE code = ?', array($code));
}

function mp_ds_rows($db, $dsid, $q) {
    $fields = array();
    $rows = $db->all('SELECT * FROM mp_dataset_row WHERE dataset_id = ? ORDER BY CAST(sort AS INTEGER), id', array((string)$dsid));
    foreach ($rows as $r) {
        $d = json_decode($r['data_json'], true);
        if (!is_array($d)) $d = array();
        foreach ($d as $k => $v) {
            if (!in_array($k, $fields, true)) $fields[] = $k;
        }
    }
    $keyword = isset($q['keyword']) ? trim((string)$q['keyword']) : '';
    $filters = array();
    foreach ($q as $k => $v) {
        if ($v === '' || $v === null) continue;
        if (preg_match('/^like\[(.+)\]$/', $k, $m)) $filters[] = array('like', $m[1], (string)$v);
        elseif (preg_match('/^where\[(.+)\]$/', $k, $m)) $filters[] = array('where', $m[1], (string)$v);
    }
    $items = array();
    foreach ($rows as $r) {
        $d = json_decode($r['data_json'], true);
        if (!is_array($d)) $d = array();
        if ($keyword !== '') {
            $hit = false;
            foreach ($d as $v) {
                if (strpos(strtolower((string)$v), strtolower($keyword)) !== false) { $hit = true; break; }
            }
            if (!$hit) continue;
        }
        $ok = true;
        foreach ($filters as $fl) {
            $val = strtolower(isset($d[$fl[1]]) ? (string)$d[$fl[1]] : '');
            $need = strtolower($fl[2]);
            if ($fl[0] === 'like' ? (strpos($val, $need) === false) : ($val !== $need)) { $ok = false; break; }
        }
        if (!$ok) continue;
        $d['_id'] = (string)$r['id'];
        $items[] = $d;
    }
    $sort = isset($q['sort']) ? trim((string)$q['sort']) : '';
    if ($sort !== '' && $sort !== '_id' && in_array($sort, $fields, true)) {
        $desc = isset($q['order']) && strtolower($q['order']) === 'desc';
        usort($items, function ($a, $b) use ($sort, $desc) {
            $x = isset($a[$sort]) ? (string)$a[$sort] : '';
            $y = isset($b[$sort]) ? (string)$b[$sort] : '';
            $cmp = is_numeric($x) && is_numeric($y) ? ((float)$x < (float)$y ? -1 : ((float)$x > (float)$y ? 1 : 0)) : strcmp($x, $y);
            return $desc ? -$cmp : $cmp;
        });
    }
    $total = count($items);
    $page = isset($q['page']) ? max(1, intval($q['page'])) : 1;
    $limit = isset($q['limit']) ? max(1, min(500, intval($q['limit']))) : 20;
    return array('total' => $total, 'page' => $page, 'limit' => $limit, 'fields' => $fields,
                 'rows' => array_slice($items, ($page - 1) * $limit, $limit));
}

function mp_dataset_payload($db, $ds, $q) {
    $data = mp_ds_rows($db, $ds['id'], $q);
    $fields = mp_fields($ds);
    if (!$fields) $fields = $data['fields'];
    return array(
        'code'   => $ds['code'],
        'name'   => $ds['name'],
        'description' => $ds['description'],
        'fields' => $fields,
        'total'  => $data['total'],
        'page'   => $data['page'],
        'limit'  => $data['limit'],
        'rows'   => $data['rows']
    );
}

function mp_api_list($db) {
    $base = mp_base_url();
    $api = $base . '/api.php?r=';
    $list = array(
        array('name' => '接口列表 JSON', 'code' => 'mp/list', 'method' => 'GET', 'url' => $api . 'mp/list',
              'params' => '', 'desc' => '返回全部已启用的文字接口清单与链接', 'type' => 'system'),
        array('name' => '完整接口清单', 'code' => 'mp/manifest', 'method' => 'GET', 'url' => $api . 'mp/manifest',
              'params' => '', 'desc' => '一次性返回文字接口、图片、备案教程与静态 JSON 地址', 'type' => 'system'),
        array('name' => '图片素材列表', 'code' => 'mp/images', 'method' => 'GET', 'url' => $api . 'mp/images',
              'params' => 'group=default&page=1&limit=20', 'desc' => '供小程序获取图片直链', 'type' => 'image'),
        array('name' => '小程序备案教程', 'code' => 'mp/guide', 'method' => 'GET', 'url' => $api . 'mp/guide',
              'params' => 'id=&category=', 'desc' => '获取备案教程列表或详情', 'type' => 'guide')
    );
    foreach ($db->all("SELECT * FROM mp_dataset WHERE status = '1' ORDER BY id") as $ds) {
        $list[] = array('name' => $ds['name'], 'code' => $ds['code'], 'method' => 'GET',
            'url' => $api . 'mp/get&code=' . $ds['code'],
            'params' => 'page=1&limit=20&keyword=&where[字段]=值&like[字段]=值',
            'desc' => $ds['description'] !== '' ? $ds['description'] : '文字接口数据查询',
            'type' => 'dataset', 'fields' => mp_fields($ds),
            'static_url' => (file_exists(DATA_DIR . '/' . $ds['code'] . '.json') ? $base . '/data/' . $ds['code'] . '.json' : ''));
    }
    return $list;
}

function mp_build_static($db, $codes) {
    $base = mp_base_url();
    if (!is_dir(DATA_DIR)) @mkdir(DATA_DIR, 0755, true);
    $targets = array();
    if (is_array($codes) && $codes) {
        foreach ($codes as $code) {
            $ds = mp_ds_by_code($db, $code);
            if ($ds) $targets[] = $ds;
        }
    } else {
        $targets = $db->all("SELECT * FROM mp_dataset WHERE status = '1' ORDER BY id");
    }
    $built = array();
    foreach ($targets as $ds) {
        $q = array('page' => 1, 'limit' => 500);
        $payload = mp_dataset_payload($db, $ds, $q);
        $file = DATA_DIR . '/' . $ds['code'] . '.json';
        $out = array('code' => 0, 'msg' => 'ok', 'data' => $payload,
                     'meta' => array('time' => now_str(), 'timestamp' => time(), 'static' => true, 'api' => 'mp/get&code=' . $ds['code']));
        if (@file_put_contents($file, json_encode($out, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT)) === false) {
            return array('success' => false, 'msg' => '写入失败，请检查 data/ 目录写权限：' . $file);
        }
        $built[] = array('code' => $ds['code'], 'name' => $ds['name'], 'file' => 'data/' . $ds['code'] . '.json',
                         'url' => $base . '/data/' . $ds['code'] . '.json', 'rows' => $payload['total']);
    }
    $list = mp_api_list($db);
    @file_put_contents(DATA_DIR . '/api_list.json',
        json_encode(array('code' => 0, 'msg' => 'ok', 'data' => array('base' => $base, 'total' => count($list), 'apis' => $list),
                          'meta' => array('time' => now_str(), 'timestamp' => time())), JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT));
    @file_put_contents(DATA_DIR . '/api_manifest.json',
        json_encode(array('code' => 0, 'msg' => 'ok', 'data' => array(
            'base' => $base, 'apis' => $list,
            'images' => $db->all('SELECT id,name,group_name,url,ext,size,create_time FROM mp_image ORDER BY id DESC'),
            'guides' => $db->all("SELECT id,category,title,summary,create_time FROM mp_guide WHERE status='1' ORDER BY sort,id")
        ), 'meta' => array('time' => now_str(), 'timestamp' => time())), JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT));
    return array('success' => true, 'msg' => '已生成 ' . count($built) . ' 个静态 JSON 文件', 'files' => $built,
                 'list_url' => $base . '/data/api_list.json', 'manifest_url' => $base . '/data/api_manifest.json');
}

/* ---------------- 表格解析（CSV / TSV / 粘贴内容 / JSON / XLSX） ---------------- */
function mp_detect_delim($text) {
    $first = strtok($text, "\r\n");
    if ($first === false) $first = '';
    return (substr_count($first, "\t") > substr_count($first, ',')) ? "\t" : ',';
}

function mp_parse_delimited($text, $delim) {
    $text = preg_replace('/^\xEF\xBB\xBF/', '', (string)$text);
    $text = str_replace("\r\n", "\n", str_replace("\r", "\n", $text));
    if (function_exists('mb_check_encoding') && !mb_check_encoding($text, 'UTF-8') && function_exists('mb_convert_encoding')) {
        $text = mb_convert_encoding($text, 'UTF-8', 'GBK');
    }
    if ($delim === '') $delim = mp_detect_delim($text);
    $fp = fopen('php://temp', 'r+');
    fwrite($fp, $text);
    rewind($fp);
    $out = array();
    while (($row = fgetcsv($fp, 200000, $delim)) !== false) {
        if (count($row) === 1 && trim((string)$row[0]) === '') continue;
        foreach ($row as $i => $v) $row[$i] = trim((string)$v);
        $out[] = $row;
    }
    fclose($fp);
    return $out;
}

function mp_parse_xlsx($path) {
    if (!class_exists('ZipArchive') || !class_exists('SimpleXMLElement')) {
        throw new Exception('服务器缺少 zip / SimpleXML 扩展，无法解析 xlsx，请另存为 CSV 后导入');
    }
    $zip = new ZipArchive();
    if ($zip->open($path) !== true) throw new Exception('xlsx 文件无法打开');
    $shared = array();
    if ($zip->locateName('xl/sharedStrings.xml') !== false) {
        $sx = simplexml_load_string($zip->getFromName('xl/sharedStrings.xml'));
        if ($sx) {
            foreach ($sx->si as $si) {
                $s = '';
                foreach ($si->t as $t) $s .= (string)$t;
                if ($s === '' && isset($si->r)) {
                    foreach ($si->r as $r) $s .= (string)$r->t;
                }
                $shared[] = $s;
            }
        }
    }
    $sheet = 'xl/worksheets/sheet1.xml';
    if ($zip->locateName($sheet) === false) {
        for ($i = 1; $i <= 10; $i++) {
            if ($zip->locateName('xl/worksheets/sheet' . $i . '.xml') !== false) { $sheet = 'xl/worksheets/sheet' . $i . '.xml'; break; }
        }
    }
    $xml = simplexml_load_string($zip->getFromName($sheet));
    $zip->close();
    if (!$xml) throw new Exception('xlsx 内容解析失败');
    $ns = $xml->getNamespaces(true);
    $rows = array();
    foreach ($xml->sheetData->row as $row) {
        $cells = array();
        foreach ($row->c as $c) {
            $ref = (string)$c['r'];
            $col = preg_replace('/[0-9]/', '', $ref);
            $idx = 0;
            for ($i = 0; $i < strlen($col); $i++) $idx = $idx * 26 + (ord($col[$i]) - 64);
            $idx = max(0, $idx - 1);
            $t = (string)$c['t'];
            $v = '';
            if ($t === 'inlineStr') {
                foreach ($c->is->t as $tt) $v .= (string)$tt;
            } elseif ($t === 's') {
                $si = intval((string)$c->v);
                $v = isset($shared[$si]) ? $shared[$si] : '';
            } else {
                $v = (string)$c->v;
            }
            $cells[$idx] = trim($v);
        }
        if ($cells) {
            $max = max(array_keys($cells));
            $line = array();
            for ($i = 0; $i <= $max; $i++) $line[] = isset($cells[$i]) ? $cells[$i] : '';
            $rows[] = $line;
        }
    }
    return $rows;
}

function mp_table_to_rows($raw, $filename, $has_header) {
    $ext = strtolower(pathinfo((string)$filename, PATHINFO_EXTENSION));
    $lines = array();
    if ($ext === 'xlsx') {
        $lines = mp_parse_xlsx($raw);
    } elseif ($ext === 'json' || substr(ltrim((string)$raw), 0, 1) === '[' || substr(ltrim((string)$raw), 0, 1) === '{') {
        $d = json_decode((string)$raw, true);
        if (!is_array($d)) throw new Exception('JSON 格式错误');
        if (isset($d[0]) && is_array($d[0])) {
            $keys = array();
            foreach ($d as $r) foreach (array_keys((array)$r) as $k) if (!in_array($k, $keys, true)) $keys[] = $k;
            $lines[] = $keys;
            foreach ($d as $r) $lines[] = array_map(function ($k) use ($r) { return isset($r[$k]) ? (string)$r[$k] : ''; }, $keys);
        } else {
            throw new Exception('JSON 需要是对象数组，例如 [{"title":"A","content":"B"}]');
        }
    } else {
        $lines = mp_parse_delimited($raw, $ext === 'tsv' ? "\t" : '');
    }
    if (!$lines) throw new Exception('表格内容为空');
    if ($has_header) {
        $header = array_shift($lines);
    } else {
        $n = 0;
        foreach ($lines[0] as $v) { $n++; }
        $header = array();
        for ($i = 1; $i <= $n; $i++) $header[] = '字段' . $i;
    }
    $fields = array();
    foreach ($header as $i => $h) {
        $h = trim((string)$h);
        if ($h === '') $h = '字段' . ($i + 1);
        if (in_array($h, $fields, true)) $h .= '_' . ($i + 1);
        $fields[] = $h;
    }
    $out = array();
    foreach ($lines as $line) {
        $row = array();
        $any = false;
        foreach ($fields as $i => $f) {
            $v = isset($line[$i]) ? (string)$line[$i] : '';
            $row[$f] = $v;
            if ($v !== '') $any = true;
        }
        if ($any) $out[] = $row;
        if (count($out) >= MAX_IMPORT_ROWS) break;
    }
    return array('fields' => $fields, 'rows' => $out);
}

function nav_menus($db, $user) {
    $all = array(
        array('id' => 'home', 'name' => '首页', 'icon' => 'fa fa-home', 'url' => '/admin/home', 'type' => 'item'),
        array('id' => 'mpdata', 'name' => '小程序数据', 'icon' => 'fa fa-weixin', 'children' => array(
            array('id' => 'mp_dataset', 'name' => '文字接口配置', 'url' => '/admin/mp_dataset/index', 'perm' => 'mp:dataset:index'),
            array('id' => 'mp_apilist', 'name' => '接口清单生成', 'url' => '/admin/mp_apilist/index', 'perm' => 'mp:apilist:index'),
            array('id' => 'mp_static', 'name' => '静态 JSON 下载', 'url' => '/admin/mp_static/index', 'perm' => 'mp:static:index'),
            array('id' => 'mp_images', 'name' => '图片素材', 'url' => '/admin/mp_images/index', 'perm' => 'mp:images:index'),
        )),
        array('id' => 'mpguide', 'name' => '备案助手', 'icon' => 'fa fa-book', 'children' => array(
            array('id' => 'mp_guide', 'name' => '小程序备案教程', 'url' => '/admin/mp_guide/index', 'perm' => 'mp:guide:index'),
        )),
        array('id' => 'auth', 'name' => '权限管理', 'icon' => 'fa fa-id-card-o', 'children' => array(
            array('id' => 'admin', 'name' => '人员管理', 'url' => '/admin/admin/index', 'perm' => 'admin:admin:index'),
            array('id' => 'role', 'name' => '角色管理', 'url' => '/admin/role/index', 'perm' => 'admin:role:index'),
            array('id' => 'menu', 'name' => '菜单权限', 'url' => '/admin/menu/index', 'perm' => 'admin:menu:index'),
            array('id' => 'struct', 'name' => '组织架构', 'url' => '/admin/struct/index', 'perm' => 'admin:struct:index'),
            array('id' => 'loginlog', 'name' => '登录日志', 'url' => '/admin/loginlog/index', 'perm' => 'admin:loginlog:index'),
        )),
        array('id' => 'system', 'name' => '系统管理', 'icon' => 'fa fa-cog', 'children' => array(
            array('id' => 'config_site', 'name' => '网站设置', 'url' => '/admin/config/site', 'perm' => 'admin:config:site'),
            array('id' => 'config', 'name' => '参数配置', 'url' => '/admin/config/index', 'perm' => 'admin:config:index'),
            array('id' => 'dict', 'name' => '字典管理', 'url' => '/admin/dict/index', 'perm' => 'admin:dict:index'),
            array('id' => 'notice', 'name' => '通知公告', 'url' => '/admin/notice/index', 'perm' => 'admin:notice:index'),
        )),
        array('id' => 'website', 'name' => '内容管理', 'icon' => 'fa fa-globe', 'children' => array(
            array('id' => 'weblist', 'name' => '内容信息', 'url' => '/admin/weblist/index', 'perm' => 'admin:weblist:index'),
            array('id' => 'staticapi', 'name' => '内置接口测试', 'url' => '/admin/staticapi/index', 'perm' => 'admin:webad:index'),
            array('id' => 'website', 'name' => '站点管理', 'url' => '/admin/website/index', 'perm' => 'admin:website:index'),
            array('id' => 'webcat', 'name' => '栏目菜单', 'url' => '/admin/webcat/index', 'perm' => 'admin:webcat:index'),
        )),
        array('id' => 'official', 'name' => '微信公众平台', 'icon' => 'fa fa-external-link', 'url' => 'https://mp.weixin.qq.com/', 'blank' => true),
    );
    $perms = user_perms($db, $user);
    $super = is_super_admin($db, $user);
    $out = array();
    foreach ($all as $m) {
        if (isset($m['children'])) {
            $kids = array();
            foreach ($m['children'] as $c) {
                if ($super || !isset($c['perm']) || in_array($c['perm'], $perms, true)) $kids[] = $c;
            }
            if ($kids) {
                $m['children'] = $kids;
                $out[] = $m;
            }
        } else {
            $out[] = $m;
        }
    }
    return $out;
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
        /* 小程序公开只读接口：统一 {code,msg,data,meta} 格式，无需登录
           导出/下载/模板属于需登录的后台路由，不能落入此分支 */
        $mp_admin_get = array('mp/export/csv', 'mp/static/download', 'mp/template/csv');
        if (strpos($r, 'mp/') === 0 && strpos($r, 'mp/admin/') !== 0 && !in_array($r, $mp_admin_get, true)) {
            $db = new RDB();
            if ($r === 'mp/list') {
                mp_log($db, 'mp/list', http_build_query($_GET), 0);
                mp_ok(mp_api_list($db), 'ok', array('api' => 'mp/list'));
            }
            if ($r === 'mp/manifest') {
                $base = mp_base_url();
                mp_ok(array('base' => $base, 'apis' => mp_api_list($db),
                    'images' => $db->all('SELECT id,name,group_name,url,ext,size,create_time FROM mp_image ORDER BY id DESC'),
                    'guides' => $db->all("SELECT id,category,title,summary,create_time FROM mp_guide WHERE status='1' ORDER BY sort,id")),
                    'ok', array('api' => 'mp/manifest'));
            }
            if ($r === 'mp/get' || $r === 'mp/info') {
                $code = isset($_GET['code']) ? $_GET['code'] : '';
                $ds = mp_ds_by_code($db, $code);
                if (!$ds || strval($ds['status']) !== '1') {
                    mp_log($db, $code, http_build_query($_GET), 404);
                    mp_err('接口不存在或已停用：' . $code, 404);
                }
                if ($r === 'mp/info') {
                    mp_ok(array('code' => $ds['code'], 'name' => $ds['name'], 'description' => $ds['description'],
                        'fields' => mp_fields($ds), 'row_count' => intval($db->one('SELECT COUNT(*) AS c FROM mp_dataset_row WHERE dataset_id=?', array($ds['id']))['c']),
                        'url' => mp_base_url() . '/api.php?r=mp/get&code=' . $ds['code']),
                        'ok', array('api' => 'mp/info'));
                }
                mp_log($db, $ds['code'], http_build_query($_GET), 0);
                mp_ok(mp_dataset_payload($db, $ds, $_GET), 'ok', array('api' => 'mp/get', 'code' => $ds['code']));
            }
            if ($r === 'mp/images') {
                $where = array(); $params = array();
                $group = isset($_GET['group']) ? trim((string)$_GET['group']) : '';
                if ($group !== '' && $group !== 'all') { $where[] = 'group_name = ?'; $params[] = $group; }
                $w = $where ? (' WHERE ' . implode(' AND ', $where)) : '';
                $page = max(1, intval(isset($_GET['page']) ? $_GET['page'] : 1));
                $limit = max(1, min(100, intval(isset($_GET['limit']) ? $_GET['limit'] : 20)));
                $total = intval($db->one('SELECT COUNT(*) AS c FROM mp_image' . $w, $params)['c']);
                $rows = $db->all('SELECT id,name,group_name,url,ext,size,create_time FROM mp_image' . $w . ' ORDER BY id DESC LIMIT ? OFFSET ?',
                    array_merge($params, array($limit, ($page - 1) * $limit)));
                mp_ok(array('total' => $total, 'page' => $page, 'limit' => $limit, 'rows' => $rows), 'ok', array('api' => 'mp/images'));
            }
            if ($r === 'mp/guide') {
                $id = isset($_GET['id']) ? trim((string)$_GET['id']) : '';
                $cat = isset($_GET['category']) ? trim((string)$_GET['category']) : '';
                if ($id !== '' && ctype_digit($id)) {
                    $row = $db->one("SELECT * FROM mp_guide WHERE id = ? AND status='1'", array(intval($id)));
                    if (!$row) mp_err('教程不存在', 404);
                    mp_ok($row, 'ok', array('api' => 'mp/guide'));
                }
                $w = array("status='1'"); $params = array();
                if ($cat !== '') { $w[] = 'category = ?'; $params[] = $cat; }
                $rows = $db->all('SELECT * FROM mp_guide WHERE ' . implode(' AND ', $w) . ' ORDER BY sort, id', $params);
                mp_ok(array('total' => count($rows), 'rows' => $rows), 'ok', array('api' => 'mp/guide'));
            }
            if ($r === 'mp/file') {
                $name = isset($_GET['name']) ? $_GET['name'] : '';
                if (!preg_match('/^[a-z0-9_-]+\.json$/i', $name)) mp_err('文件名不合法', 400);
                $f = DATA_DIR . '/' . $name;
                if (!file_exists($f)) mp_err('文件不存在，请先在后台生成', 404);
                header('Content-Type: application/json; charset=utf-8');
                echo file_get_contents($f);
                exit;
            }
            mp_err('小程序接口不存在：' . $r, 404);
        }
        require_auth();
        $db = new RDB();
        if ($r === 'menu') {
            $u = $_SESSION['user'];
            ok(array('user' => array('name' => $u['realname'], 'username' => $u['username'], 'dept' => '研发部门'),
                     'menus' => nav_menus($db, $u), 'perms' => user_perms($db, $u),
                     'super_admin' => is_super_admin($db, $u)));
        }
        /* 小程序管理后台只读接口 */
        if ($r === 'mp/admin/datasets') {
            require_perm($db, 'mp:dataset:index');
            $rows = $db->all('SELECT d.*, (SELECT COUNT(*) FROM mp_dataset_row r WHERE r.dataset_id = d.id) AS real_count FROM mp_dataset d ORDER BY d.id DESC');
            foreach ($rows as &$d) {
                $d['fields'] = mp_fields($d);
                $d['api_url'] = mp_base_url() . '/api.php?r=mp/get&code=' . $d['code'];
                $d['static_url'] = mp_base_url() . '/data/' . $d['code'] . '.json';
                $d['static_exists'] = file_exists(DATA_DIR . '/' . $d['code'] . '.json') ? '1' : '0';
            }
            unset($d);
            ok(array('rows' => $rows, 'total' => count($rows), 'base_url' => mp_base_url()));
        }
        if ($r === 'mp/admin/rows') {
            require_perm($db, 'mp:dataset:index');
            $ds = mp_ds_by_code($db, isset($_GET['code']) ? $_GET['code'] : '');
            if (!$ds) err('接口不存在');
            ok(mp_dataset_payload($db, $ds, $_GET));
        }
        if ($r === 'mp/admin/images') {
            require_perm($db, 'mp:images:index');
            $rows = $db->all('SELECT * FROM mp_image ORDER BY id DESC');
            ok(array('rows' => $rows, 'total' => count($rows)));
        }
        if ($r === 'mp/admin/guides') {
            require_perm($db, 'mp:guide:index');
            $rows = $db->all('SELECT * FROM mp_guide ORDER BY sort, id');
            ok(array('rows' => $rows, 'total' => count($rows), 'public_url' => mp_base_url() . '/api.php?r=mp/guide'));
        }
        if ($r === 'mp/admin/apilog') {
            require_perm($db, 'mp:apilist:index');
            ok(array('rows' => $db->all('SELECT * FROM mp_apilog ORDER BY id DESC LIMIT 50')));
        }
        if ($r === 'mp/export/csv') {
            require_perm($db, 'mp:dataset:index');
            $ds = mp_ds_by_code($db, isset($_GET['code']) ? $_GET['code'] : '');
            if (!$ds) err('接口不存在');
            $payload = mp_dataset_payload($db, $ds, array('page' => 1, 'limit' => 500));
            $fields = $payload['fields'];
            $esc = function ($v) { return '"' . str_replace('"', '""', (string)$v) . '"'; };
            $lines = array(implode(',', array_map($esc, $fields)));
            foreach ($payload['rows'] as $row) {
                $cells = array();
                foreach ($fields as $f) $cells[] = $esc(isset($row[$f]) ? $row[$f] : '');
                $lines[] = implode(',', $cells);
            }
            header('Content-Type: text/csv; charset=utf-8');
            header('Content-Disposition: attachment; filename="' . $ds['code'] . '.csv"');
            echo "\xEF\xBB\xBF" . implode("\r\n", $lines);
            exit;
        }
        if ($r === 'mp/static/download') {
            require_perm($db, 'mp:static:index');
            $name = isset($_GET['name']) ? $_GET['name'] : '';
            if (!preg_match('/^[a-z0-9_-]+\.json$/i', $name)) err('文件名不合法');
            $f = DATA_DIR . '/' . $name;
            if (!file_exists($f)) err('文件不存在，请先生成');
            header('Content-Type: application/json; charset=utf-8');
            header('Content-Disposition: attachment; filename="' . $name . '"');
            echo file_get_contents($f);
            exit;
        }
        if ($r === 'mp/template/csv') {
            require_perm($db, 'mp:dataset:index');
            header('Content-Type: text/csv; charset=utf-8');
            header('Content-Disposition: attachment; filename="import_template.csv"');
            echo "\xEF\xBB\xBF" . '"标题","内容","排序","状态"' . "\r\n" . '"第一条文字数据","这里填写正文内容","1","1"' . "\r\n";
            exit;
        }
        if ($r === 'dashboard') {
            $stats = array();
            foreach ($GLOBALS['TABLES'] as $k => $t) {
                $row = $db->one('SELECT COUNT(*) AS c FROM ' . qname($t));
                $stats[$k] = $row ? intval($row['c']) : 0;
            }
            ok(array('stats' => $stats,
                     'logs' => $db->all('SELECT * FROM sys_loginlog ORDER BY id DESC LIMIT 8'),
                     'notices' => $db->all('SELECT * FROM sys_notice ORDER BY id DESC LIMIT 5'),
                     'linkmeng' => load_linkmeng_markdown()));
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
    if (strpos($r, 'mp/') === 0 && strpos($r, 'mp/admin/') !== 0) {
        $p = $_POST;
        $f = $_FILES;
        if ($r === 'mp/dataset/save') {
            require_perm($db, 'mp:dataset:index');
            $id = isset($body['id']) ? trim((string)$body['id']) : '';
            $code = mp_safe_code(isset($body['code']) ? $body['code'] : '');
            if ($code === '') err('接口标识只能由小写字母、数字、下划线、短横线组成，且以字母或数字开头');
            $name = trim((string)(isset($body['name']) ? $body['name'] : ''));
            if ($name === '') err('请填写接口名称');
            $desc = trim((string)(isset($body['description']) ? $body['description'] : ''));
            $status = (isset($body['status']) && strval($body['status']) === '0') ? '0' : '1';
            $fields = isset($body['fields']) ? $body['fields'] : array();
            if (is_string($fields)) $fields = json_decode($fields, true);
            if (!is_array($fields)) $fields = array();
            $fields = array_values(array_unique(array_filter(array_map(function ($x) { return trim((string)$x); }, $fields), function ($x) { return $x !== ''; })));
            $dup = $db->one('SELECT id FROM mp_dataset WHERE code = ?' . ($id !== '' ? ' AND id <> ?' : ''),
                $id !== '' ? array($code, intval($id)) : array($code));
            if ($dup) err('接口标识已存在：' . $code);
            $fjson = json_encode($fields, JSON_UNESCAPED_UNICODE);
            if ($id !== '') {
                $db->run('UPDATE mp_dataset SET code=?, name=?, description=?, status=?, fields_json=?, update_time=? WHERE id=?',
                    array($code, $name, $desc, $status, $fjson, now_str(), intval($id)));
                ok('接口已更新', array('id' => intval($id), 'code' => $code));
            }
            $db->run('INSERT INTO mp_dataset (code,name,description,fields_json,row_count,status,create_time,update_time) VALUES (?,?,?,?,?,?,?,?)',
                array($code, $name, $desc, $fjson, '0', $status, now_str(), now_str()));
            ok('接口已创建', array('id' => $db->last_id(), 'code' => $code));
        }
        if ($r === 'mp/dataset/delete') {
            require_perm($db, 'mp:dataset:index');
            $ids = isset($body['ids']) ? (array)$body['ids'] : array();
            $n = 0;
            foreach ($ids as $id) {
                if (!ctype_digit((string)$id)) continue;
                $ds = $db->one('SELECT * FROM mp_dataset WHERE id = ?', array(intval($id)));
                if (!$ds) continue;
                $db->run('DELETE FROM mp_dataset_row WHERE dataset_id = ?', array((string)$ds['id']));
                $db->run('DELETE FROM mp_dataset WHERE id = ?', array(intval($id)));
                $f = DATA_DIR . '/' . $ds['code'] . '.json';
                if (file_exists($f)) @unlink($f);
                $n++;
            }
            ok('已删除 ' . $n . ' 个接口');
        }
        if ($r === 'mp/import') {
            require_perm($db, 'mp:dataset:index');
            $name = trim((string)(isset($p['name']) ? $p['name'] : (isset($body['name']) ? $body['name'] : '')));
            $code = mp_safe_code(isset($p['code']) ? $p['code'] : (isset($body['code']) ? $body['code'] : ''));
            $mode = isset($p['mode']) ? $p['mode'] : (isset($body['mode']) ? $body['mode'] : 'replace');
            $has_header = isset($p['has_header']) ? strval($p['has_header']) : (isset($body['has_header']) ? strval($body['has_header']) : '1');
            $has_header = !($has_header === '0' || $has_header === 'false');
            $desc = trim((string)(isset($p['description']) ? $p['description'] : (isset($body['description']) ? $body['description'] : '')));
            $raw = ''; $filename = '';
            if (isset($f['file']) && is_array($f['file']) && intval($f['file']['error']) === 0) {
                $raw = file_get_contents($f['file']['tmp_name']);
                $filename = $f['file']['name'];
            } elseif (isset($body['content'])) {
                $raw = (string)$body['content'];
                $filename = isset($body['filename']) ? (string)$body['filename'] : 'paste.tsv';
            } elseif (isset($p['content'])) {
                $raw = (string)$p['content'];
                $filename = isset($p['filename']) ? (string)$p['filename'] : 'paste.tsv';
            } else {
                err('请选择表格文件或粘贴表格内容');
            }
            $parsed = mp_table_to_rows($raw, $filename, $has_header);
            if (!$parsed['rows']) err('未解析到有效数据行，请检查表头与内容');
            if ($code === '') $code = 'api_' . substr(rand_hex(8), 0, 8);
            $ds = mp_ds_by_code($db, $code);
            if ($ds) {
                $id = $ds['id'];
                $db->run('UPDATE mp_dataset SET name=?, description=?, fields_json=?, status=?, update_time=? WHERE id=?',
                    array($name !== '' ? $name : $ds['name'], $desc !== '' ? $desc : $ds['description'],
                          json_encode($parsed['fields'], JSON_UNESCAPED_UNICODE), '1', now_str(), $id));
                if ($mode !== 'append') $db->run('DELETE FROM mp_dataset_row WHERE dataset_id = ?', array((string)$id));
                $start = intval($db->one('SELECT COUNT(*) AS c FROM mp_dataset_row WHERE dataset_id=?', array((string)$id))['c']);
            } else {
                $db->run('INSERT INTO mp_dataset (code,name,description,fields_json,row_count,status,create_time,update_time) VALUES (?,?,?,?,?,?,?,?)',
                    array($code, $name !== '' ? $name : $code, $desc, json_encode($parsed['fields'], JSON_UNESCAPED_UNICODE),
                          '0', '1', now_str(), now_str()));
                $id = $db->last_id();
                $start = 0;
            }
            foreach ($parsed['rows'] as $i => $row) {
                $db->run('INSERT INTO mp_dataset_row (dataset_id,sort,data_json,create_time,update_time) VALUES (?,?,?,?,?)',
                    array((string)$id, (string)($start + $i + 1), json_encode($row, JSON_UNESCAPED_UNICODE), now_str(), now_str()));
            }
            $cnt = intval($db->one('SELECT COUNT(*) AS c FROM mp_dataset_row WHERE dataset_id=?', array((string)$id))['c']);
            $db->run('UPDATE mp_dataset SET row_count=? WHERE id=?', array((string)$cnt, $id));
            ok('导入成功：' . count($parsed['rows']) . ' 行，字段 ' . count($parsed['fields']) . ' 个',
                array('code' => $code, 'id' => $id, 'rows' => count($parsed['rows']), 'fields' => $parsed['fields']));
        }
        if ($r === 'mp/row/save') {
            require_perm($db, 'mp:dataset:index');
            $ds = mp_ds_by_code($db, isset($body['code']) ? $body['code'] : '');
            if (!$ds) err('接口不存在');
            $id = isset($body['id']) ? trim((string)$body['id']) : '';
            $data = isset($body['row']) && is_array($body['row']) ? $body['row'] : array();
            $clean = array();
            foreach ($data as $k => $v) {
                if ($k === '_id' || $k === 'id') continue;
                $clean[trim((string)$k)] = is_scalar($v) || $v === null ? (string)$v : json_encode($v, JSON_UNESCAPED_UNICODE);
            }
            $j = json_encode($clean, JSON_UNESCAPED_UNICODE);
            if ($id !== '' && ctype_digit($id)) {
                $db->run('UPDATE mp_dataset_row SET data_json=?, update_time=? WHERE id=? AND dataset_id=?',
                    array($j, now_str(), intval($id), (string)$ds['id']));
            } else {
                $sort = intval($db->one('SELECT COUNT(*) AS c FROM mp_dataset_row WHERE dataset_id=?', array((string)$ds['id']))['c']) + 1;
                $db->run('INSERT INTO mp_dataset_row (dataset_id,sort,data_json,create_time,update_time) VALUES (?,?,?,?,?)',
                    array((string)$ds['id'], (string)$sort, $j, now_str(), now_str()));
            }
            $cnt = intval($db->one('SELECT COUNT(*) AS c FROM mp_dataset_row WHERE dataset_id=?', array((string)$ds['id']))['c']);
            $db->run('UPDATE mp_dataset SET row_count=?, update_time=? WHERE id=?', array((string)$cnt, now_str(), $ds['id']));
            ok('数据已保存');
        }
        if ($r === 'mp/row/delete') {
            require_perm($db, 'mp:dataset:index');
            $ds = mp_ds_by_code($db, isset($body['code']) ? $body['code'] : '');
            if (!$ds) err('接口不存在');
            $ids = isset($body['ids']) ? (array)$body['ids'] : array();
            $n = 0;
            foreach ($ids as $id) {
                if (!ctype_digit((string)$id)) continue;
                $db->run('DELETE FROM mp_dataset_row WHERE id=? AND dataset_id=?', array(intval($id), (string)$ds['id']));
                $n++;
            }
            $cnt = intval($db->one('SELECT COUNT(*) AS c FROM mp_dataset_row WHERE dataset_id=?', array((string)$ds['id']))['c']);
            $db->run('UPDATE mp_dataset SET row_count=? WHERE id=?', array((string)$cnt, $ds['id']));
            ok('已删除 ' . $n . ' 行');
        }
        if ($r === 'mp/static/build') {
            require_perm($db, 'mp:static:index');
            $codes = isset($body['codes']) && is_array($body['codes']) ? $body['codes'] : null;
            out_json(mp_build_static($db, $codes));
        }
        if ($r === 'mp/upload') {
            require_perm($db, 'mp:images:index');
            $file = isset($f['file']) ? $f['file'] : (isset($f['image']) ? $f['image'] : null);
            if (!$file || !isset($file['error']) || intval($file['error']) !== 0) err('请选择要上传的图片');
            if (intval($file['size']) > MAX_UPLOAD_SIZE) err('图片不能超过 10MB');
            $ext = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
            $allow = array('jpg', 'jpeg', 'png', 'gif', 'webp');
            if (!in_array($ext, $allow, true)) err('仅支持 jpg / png / gif / webp 图片');
            if (function_exists('getimagesize') && !@getimagesize($file['tmp_name'])) err('文件内容不是有效图片');
            $sub = date('Ym');
            $dir = UPLOAD_DIR . '/' . $sub;
            if (!is_dir($dir) && !@mkdir($dir, 0755, true)) err('无法创建 uploads 目录，请检查写权限');
            $fname = rand_hex(16) . '.' . $ext;
            $dest = $dir . '/' . $fname;
            if (!@move_uploaded_file($file['tmp_name'], $dest)) {
                if (!@rename($file['tmp_name'], $dest)) err('图片保存失败，请检查 uploads/ 目录写权限');
            }
            $path = 'uploads/' . $sub . '/' . $fname;
            $url = mp_base_url() . '/' . $path;
            $group = trim((string)(isset($p['group']) ? $p['group'] : (isset($body['group']) ? $body['group'] : 'default')));
            if ($group === '') $group = 'default';
            $name = trim((string)(isset($p['name']) ? $p['name'] : ''));
            if ($name === '') $name = pathinfo($file['name'], PATHINFO_FILENAME);
            $db->run('INSERT INTO mp_image (name,group_name,path,url,ext,size,create_time) VALUES (?,?,?,?,?,?,?)',
                array($name, $group, $path, $url, $ext, (string)intval($file['size']), now_str()));
            $row = $db->one('SELECT * FROM mp_image WHERE id = ?', array($db->last_id()));
            ok('图片上传成功', array('row' => $row));
        }
        if ($r === 'mp/image/delete') {
            require_perm($db, 'mp:images:index');
            $ids = isset($body['ids']) ? (array)$body['ids'] : array();
            $n = 0;
            foreach ($ids as $id) {
                if (!ctype_digit((string)$id)) continue;
                $row = $db->one('SELECT * FROM mp_image WHERE id=?', array(intval($id)));
                if (!$row) continue;
                $db->run('DELETE FROM mp_image WHERE id=?', array(intval($id)));
                $fp = BASE_DIR . '/' . ltrim((string)$row['path'], '/');
                if (file_exists($fp) && strpos(realpath($fp), realpath(UPLOAD_DIR)) === 0) @unlink($fp);
                $n++;
            }
            ok('已删除 ' . $n . ' 张图片');
        }
        if ($r === 'mp/guide/save') {
            require_perm($db, 'mp:guide:index');
            $id = isset($body['id']) ? trim((string)$body['id']) : '';
            $title = trim((string)(isset($body['title']) ? $body['title'] : ''));
            if ($title === '') err('请填写教程标题');
            $cat = trim((string)(isset($body['category']) ? $body['category'] : '备案流程'));
            $summary = trim((string)(isset($body['summary']) ? $body['summary'] : ''));
            $content = (string)(isset($body['content']) ? $body['content'] : '');
            $sort = (string)(isset($body['sort']) ? intval($body['sort']) : 0);
            $status = (isset($body['status']) && strval($body['status']) === '0') ? '0' : '1';
            if ($id !== '' && ctype_digit($id)) {
                $db->run('UPDATE mp_guide SET category=?,title=?,summary=?,content=?,sort=?,status=?,update_time=? WHERE id=?',
                    array($cat, $title, $summary, $content, $sort, $status, now_str(), intval($id)));
                ok('教程已更新');
            }
            $db->run('INSERT INTO mp_guide (category,title,summary,content,sort,status,create_time,update_time) VALUES (?,?,?,?,?,?,?,?)',
                array($cat, $title, $summary, $content, $sort, $status, now_str(), now_str()));
            ok('教程已新增');
        }
        if ($r === 'mp/guide/delete') {
            require_perm($db, 'mp:guide:index');
            $ids = isset($body['ids']) ? (array)$body['ids'] : array();
            $n = 0;
            foreach ($ids as $id) {
                if (ctype_digit((string)$id)) { $db->run('DELETE FROM mp_guide WHERE id=?', array(intval($id))); $n++; }
            }
            ok('已删除 ' . $n . ' 篇教程');
        }
        if ($r === 'mp/apilog/clear') {
            require_perm($db, 'mp:apilist:index');
            $db->run('DELETE FROM mp_apilog');
            ok('调用日志已清空');
        }
        err('小程序管理接口不存在：' . $r, 404);
    }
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
        require_perm($db, 'admin:role:auth');
        $rid = isset($body['role_id']) ? (string)$body['role_id'] : '';
        $ids = isset($body['menu_ids']) && is_array($body['menu_ids']) ? $body['menu_ids'] : array();
        $db->run('DELETE FROM sys_role_menu WHERE role_id = ?', array($rid));
        foreach ($ids as $mid) {
            $db->run('INSERT INTO sys_role_menu (role_id, menu_id) VALUES (?, ?)', array($rid, (string)$mid));
        }
        ok('权限保存成功');
    }
    if ($r === 'loginlog/clear') {
        require_perm($db, 'admin:loginlog:trash');
        $db->run('DELETE FROM sys_loginlog');
        ok('登录日志已清空');
    }
    if ($r === 'list') {
        out_json(module_list($db, isset($body['module']) ? $body['module'] : '', $body));
    }
    if ($r === 'save') {
        $mod = isset($body['module']) ? $body['module'] : '';
        $row = isset($body['row']) ? $body['row'] : array();
        if ($mod === 'admin') {
            require_perm($db, 'admin:admin:edit');
            $rid = isset($row['id']) ? trim((string)$row['id']) : '';
            $pwd = isset($row['password']) ? trim((string)$row['password']) : '';
            if ($pwd !== '') $row['password'] = hash_pwd($pwd);
            elseif ($rid !== '') unset($row['password']);
            else $row['password'] = hash_pwd('123456');
            $res = module_save($db, $mod, $row);
            if ($res['success']) {
                $aid = isset($row['id']) && $row['id'] !== '' ? intval($row['id']) : intval($res['id']);
                if (isset($row['role'])) {
                    $ro = $db->one('SELECT id,name FROM sys_role WHERE id=?', array(intval($row['role'])));
                    $db->run('UPDATE sys_admin SET roleid=?, rolename=? WHERE id=?', array($ro ? (string)$ro['id'] : '', $ro ? (string)$ro['name'] : '', $aid));
                    $db->run('DELETE FROM sys_admin_role WHERE admin_id=?', array((string)$aid));
                    if ($ro) $db->run('INSERT INTO sys_admin_role (admin_id,role_id) VALUES (?,?)', array((string)$aid, (string)$ro['id']));
                }
                if (isset($row['struct'])) {
                    $so = $db->one('SELECT id,name FROM sys_struct WHERE id=?', array(intval($row['struct'])));
                    $db->run('UPDATE sys_admin SET structid=?, structname=? WHERE id=?', array($so ? (string)$so['id'] : '', $so ? (string)$so['name'] : '', $aid));
                    $db->run('DELETE FROM sys_admin_struct WHERE admin_id=?', array((string)$aid));
                    if ($so) $db->run('INSERT INTO sys_admin_struct (admin_id,struct_id) VALUES (?,?)', array((string)$aid, (string)$so['id']));
                }
            }
            out_json($res);
        }
        out_json(module_save($db, $mod, $row));
    }
    if ($r === 'delete') {
        $mod = isset($body['module']) ? $body['module'] : '';
        if ($mod === 'admin' && !is_super_admin($db, $_SESSION['user'])) err('只有超级管理员可以删除人员', 403);
        $ids = isset($body['ids']) ? $body['ids'] : array();
        out_json(module_delete($db, $mod, $ids));
    }
    if ($r === 'tree') {
        ok(array('nodes' => module_tree($db, isset($body['module']) ? $body['module'] : 'struct')));
    }
    err('接口不存在', 404);
} catch (Exception $e) {
    out_json(array('success' => false, 'code' => -1, 'msg' => '服务异常：' . $e->getMessage()));
}
