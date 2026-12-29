<?php
/**
 * 自定义表格数据接口（替代旧「接口清单生成」数据集逻辑） + 「一键下载」打包模块
 * 固定 8 列模板：项目、分类、内容、备注1、备注2、备注3、图片、时间（默认当前时间）
 * 公开接口：http://127.0.0.1/api/{接口编码}
 */
if (!defined('BASE_DIR')) {
    define('BASE_DIR', __DIR__);
}

function j6f_ct_field_labels() {
    return array(
        'item' => '项目',
        'category' => '分类',
        'content' => '内容',
        'remark1' => '备注1',
        'remark2' => '备注2',
        'remark3' => '备注3',
        'image' => '图片',
        'time' => '时间'
    );
}

/* ---------------- 自定义表独立快照持久化层（目录在 admin/data 之外，防本地库覆盖线上后丢表） ---------------- */

function j6f_ct_store_dir() {
    static $dir = null;
    if ($dir !== null) return $dir;
    $candidates = array();
    if (defined('BASE_DIR')) {
        $candidates[] = dirname(BASE_DIR) . '/j6f_ct_store';
        $candidates[] = BASE_DIR . '/j6f_ct_store';
    }
    $candidates[] = rtrim(sys_get_temp_dir(), '/\\') . '/j6f_ct_store_' . substr(md5(BASE_DIR), 0, 8);
    foreach ($candidates as $d) {
        if (!is_dir($d)) @mkdir($d, 0755, true);
        if (is_dir($d) && is_writable($d)) {
            if (!is_file($d . '/.htaccess')) @file_put_contents($d . '/.htaccess', "Require all denied\nDeny from all\n", LOCK_EX);
            if (!is_file($d . '/index.php')) @file_put_contents($d . '/index.php', "<?php http_response_code(404); exit;\n", LOCK_EX);
            if (!is_dir($d . '/history')) @mkdir($d . '/history', 0755, true);
            $dir = $d;
            return $dir;
        }
    }
    $dir = '';
    return $dir;
}

function j6f_ct_store_atomic_write($file, $content) {
    $tmp = $file . '.tmp.' . getmypid() . '.' . substr(bin2hex(openssl_random_pseudo_bytes(4)), 0, 8);
    if (@file_put_contents($tmp, $content, LOCK_EX) === false) return false;
    if (!@rename($tmp, $file)) { @unlink($tmp); return false; }
    return true;
}

function j6f_ct_store_read_json($file) {
    if (!is_file($file)) return array();
    $raw = @file_get_contents($file);
    if ($raw === false || $raw === '') return array();
    $j = json_decode($raw, true);
    return is_array($j) ? $j : array();
}

function j6f_ct_store_manifest($dir) {
    $m = j6f_ct_store_read_json($dir . '/manifest.json');
    if (!isset($m['tables']) || !is_array($m['tables'])) $m['tables'] = array();
    if (!isset($m['deleted_ids']) || !is_array($m['deleted_ids'])) $m['deleted_ids'] = array();
    return $m;
}

function j6f_ct_store_table_file($dir, $tid) {
    return rtrim($dir, '/') . '/table_' . intval($tid) . '.json';
}

function j6f_ct_store_register_hooks() {
    static $registered = false;
    if ($registered) return;
    $registered = true;
    if (!isset($GLOBALS['j6f_ct_dirty_tables']) || !is_array($GLOBALS['j6f_ct_dirty_tables'])) $GLOBALS['j6f_ct_dirty_tables'] = array();
    if (!isset($GLOBALS['j6f_ct_deleted_tables']) || !is_array($GLOBALS['j6f_ct_deleted_tables'])) $GLOBALS['j6f_ct_deleted_tables'] = array();
    register_shutdown_function('j6f_ct_store_shutdown_sync');
}

function j6f_ct_mark_dirty($tid) {
    $tid = intval($tid);
    if ($tid <= 0) return;
    if (!isset($GLOBALS['j6f_ct_dirty_tables']) || !is_array($GLOBALS['j6f_ct_dirty_tables'])) $GLOBALS['j6f_ct_dirty_tables'] = array();
    $GLOBALS['j6f_ct_dirty_tables'][$tid] = true;
}

function j6f_ct_mark_deleted_tables($ids) {
    if (!isset($GLOBALS['j6f_ct_deleted_tables']) || !is_array($GLOBALS['j6f_ct_deleted_tables'])) $GLOBALS['j6f_ct_deleted_tables'] = array();
    foreach ((array)$ids as $id) {
        $id = intval($id);
        if ($id <= 0) continue;
        $GLOBALS['j6f_ct_deleted_tables'][$id] = true;
        if (isset($GLOBALS['j6f_ct_dirty_tables'][$id])) $GLOBALS['j6f_ct_dirty_tables'][$id] = false;
    }
}

/* 请求结束（含 ok()/exit 之后）把本次变更的表完整写入独立快照目录 */
function j6f_ct_store_shutdown_sync() {
    try {
        $dirty = isset($GLOBALS['j6f_ct_dirty_tables']) && is_array($GLOBALS['j6f_ct_dirty_tables']) ? $GLOBALS['j6f_ct_dirty_tables'] : array();
        $del = isset($GLOBALS['j6f_ct_deleted_tables']) && is_array($GLOBALS['j6f_ct_deleted_tables']) ? $GLOBALS['j6f_ct_deleted_tables'] : array();
        $anyDirty = false;
        foreach ($dirty as $v) { if ($v) { $anyDirty = true; break; } }
        if (!$anyDirty && !count($del)) return;
        $dir = j6f_ct_store_dir();
        if ($dir === '') return;
        $m = j6f_ct_store_manifest($dir);
        $now = date('Y-m-d H:i:s');

        foreach ($del as $id => $flag) {
            if (!$flag) continue;
            $id = intval($id);
            $m['tables'][(string)$id] = null;
            unset($m['tables'][(string)$id]);
            $m['deleted_ids'][(string)$id] = $now;
            $tf = j6f_ct_store_table_file($dir, $id);
            if (is_file($tf)) @rename($tf, $dir . '/history/deleted_table_' . $id . '_' . time() . '.json');
        }

        $syncedIds = array();
        foreach ($dirty as $tid => $flag) {
            if (!$flag) continue;
            $tid = intval($tid);
            if (isset($del[$tid]) && $del[$tid]) continue;
            $t = $dbRow = null;
            $db = new RDB();
            $t = $db->one('SELECT * FROM mp_ct_table WHERE id=?', array($tid));
            if (!$t) continue;
            $rows = $db->all('SELECT * FROM mp_ct_row WHERE table_id=? ORDER BY id ASC', array($tid));
            $payload = array('version' => 1, 'saved_at' => $now, 'table' => $t, 'rows' => is_array($rows) ? $rows : array());
            $json = json_encode($payload, JSON_UNESCAPED_UNICODE);
            $tf = j6f_ct_store_table_file($dir, $tid);
            $oldJson = is_file($tf) ? @file_get_contents($tf) : false;
            if ($oldJson !== $json) {
                if ($oldJson !== false && $oldJson !== '') {
                    @file_put_contents($dir . '/history/table_' . $tid . '_' . date('Ymd_His') . '_' . substr(md5((string)$oldJson), 0, 6) . '.json', $oldJson, LOCK_EX);
                }
                j6f_ct_store_atomic_write($tf, $json);
            }
            unset($m['deleted_ids'][(string)$tid]);
            $m['tables'][(string)$tid] = array('name' => (string)$t['name'], 'code' => (string)$t['code'], 'update_time' => (string)$t['update_time'], 'row_count' => count($rows));
            $syncedIds[] = $tid;
        }

        /* 清理超出上限的历史快照文件（仅保留最新 40 个） */
        $histFiles = glob($dir . '/history/*.json');
        if (is_array($histFiles) && count($histFiles) > 40) {
            usort($histFiles, function ($a, $b) { return filemtime($a) - filemtime($b); });
            $toDel = array_slice($histFiles, 0, count($histFiles) - 40);
            foreach ($toDel as $f) @unlink($f);
        }
        $m['version'] = time();
        j6f_ct_store_atomic_write($dir . '/manifest.json', json_encode($m, JSON_UNESCAPED_UNICODE));
        if (count($syncedIds)) {
            @file_put_contents($dir . '/sync.log', date('Y-m-d H:i:s') . " synced tables: " . implode(',', $syncedIds) . "\n", FILE_APPEND | LOCK_EX);
        }
    } catch (Exception $e) {
        @file_put_contents(j6f_ct_store_dir() . '/error.log', date('Y-m-d H:i:s') . ' sync: ' . $e->getMessage() . "\n", FILE_APPEND | LOCK_EX);
    } catch (Throwable $e) {
        @file_put_contents(j6f_ct_store_dir() . '/error.log', date('Y-m-d H:i:s') . ' sync(Throwable): ' . $e->getMessage() . "\n", FILE_APPEND | LOCK_EX);
    }
}

/* 若 admin/data/ruoyi.db 被覆盖/重建导致表或数据行丢失，从独立快照自动补回（已显式删除的不补） */
function j6f_ct_store_autorecover($db) {
    static $ran = false;
    if ($ran) return;
    $ran = true;
    try {
        $dir = j6f_ct_store_dir();
        if ($dir === '') return;
        $m = j6f_ct_store_manifest($dir);
        $cand = array();
        foreach ($m['tables'] as $k => $meta) {
            $id = intval($k);
            if ($id > 0 && !isset($m['deleted_ids'][(string)$id])) $cand[$id] = true;
        }
        /* 兜底：manifest 若未写完但磁盘上已有 table_<id>.json 快照，也纳入候选 */
        $files = glob($dir . '/table_*.json');
        if (is_array($files)) {
            foreach ($files as $f) {
                if (preg_match('/table_(\d+)\.json$/', basename($f), $mm)) {
                    $id = intval($mm[1]);
                    if ($id > 0 && !isset($m['deleted_ids'][(string)$id])) $cand[$id] = true;
                }
            }
        }
        if (!count($cand)) return;
        ksort($cand, SORT_NUMERIC);

        $restoredTables = 0;
        $restoredRows = 0;
        $db->exec_sql('BEGIN IMMEDIATE');
        try {
            foreach (array_keys($cand) as $tid) {
                $snap = j6f_ct_store_read_json(j6f_ct_store_table_file($dir, $tid));
                if (empty($snap['table']) || !is_array($snap['table'])) continue;
                $st = $snap['table'];
                $tRow = $db->one('SELECT id FROM mp_ct_table WHERE id=?', array($tid));
                if (!$tRow) {
                    $code = isset($st['code']) ? (string)$st['code'] : '';
                    $name = isset($st['name']) ? (string)$st['name'] : ('恢复表' . $tid);
                    $existCode = $code !== '' ? $db->one('SELECT id FROM mp_ct_table WHERE code=?', array($code)) : null;
                    if (!$existCode && $code !== '') {
                        /* 编码未被占用，原样恢复，保证公开 URL 不变 */
                    } else {
                        $code = j6f_ct_make_code($db, $code !== '' ? $code : $name, $name, $tid);
                    }
                    $db->run('INSERT INTO mp_ct_table (id,name,code,source_file,status,remark,owner,create_time,update_time) VALUES (?,?,?,?,?,?,?,?,?)',
                        array($tid, $name, $code, (string)(isset($st['source_file']) ? $st['source_file'] : ''), (string)(isset($st['status']) ? $st['status'] : '1'), (string)(isset($st['remark']) ? $st['remark'] : ''), (isset($st['owner']) && (string)$st['owner'] !== '') ? (string)$st['owner'] : 'admin', (string)(isset($st['create_time']) ? $st['create_time'] : ''), (string)(isset($st['update_time']) ? $st['update_time'] : '')));
                    $restoredTables++;
                }
                $existIds = array();
                foreach ($db->all('SELECT id FROM mp_ct_row WHERE table_id=?', array($tid)) as $er) {
                    $existIds[(string)intval($er['id'])] = true;
                }
                if (!empty($snap['rows']) && is_array($snap['rows'])) {
                    foreach ($snap['rows'] as $r) {
                        $rid = isset($r['id']) ? intval($r['id']) : 0;
                        if ($rid <= 0 || isset($existIds[(string)$rid])) continue;
                        $db->run('INSERT OR IGNORE INTO mp_ct_row (id,table_id,item,category,content,remark1,remark2,remark3,image,time,sort,create_time,update_time) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?)',
                            array($rid, $tid, (string)(isset($r['item']) ? $r['item'] : ''), (string)(isset($r['category']) ? $r['category'] : ''), (string)(isset($r['content']) ? $r['content'] : ''), (string)(isset($r['remark1']) ? $r['remark1'] : ''), (string)(isset($r['remark2']) ? $r['remark2'] : ''), (string)(isset($r['remark3']) ? $r['remark3'] : ''), (string)(isset($r['image']) ? $r['image'] : ''), (string)(isset($r['time']) ? $r['time'] : ''), (string)(isset($r['sort']) ? $r['sort'] : '0'), (string)(isset($r['create_time']) ? $r['create_time'] : ''), (string)(isset($r['update_time']) ? $r['update_time'] : '')));
                        $restoredRows++;
                    }
                }
            }
            $db->exec_sql('COMMIT');
        } catch (Exception $e) {
            try { $db->exec_sql('ROLLBACK'); } catch (Exception $e2) {}
            throw $e;
        }
        if ($restoredTables > 0 || $restoredRows > 0) {
            @file_put_contents($dir . '/recover.log', date('Y-m-d H:i:s') . " auto recovered tables={$restoredTables}, rows={$restoredRows}\n", FILE_APPEND | LOCK_EX);
        }
    } catch (Exception $e) {
        @file_put_contents(j6f_ct_store_dir() . '/error.log', date('Y-m-d H:i:s') . ' recover: ' . $e->getMessage() . "\n", FILE_APPEND | LOCK_EX);
    } catch (Throwable $e) {
        @file_put_contents(j6f_ct_store_dir() . '/error.log', date('Y-m-d H:i:s') . ' recover(Throwable): ' . $e->getMessage() . "\n", FILE_APPEND | LOCK_EX);
    }
}

function j6f_ct_ensure_schema($db) {
    static $done = false;
    if ($done) return;
    $db->exec_sql('CREATE TABLE IF NOT EXISTS mp_ct_table (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        name TEXT NOT NULL DEFAULT "",
        code TEXT NOT NULL UNIQUE,
        source_file TEXT NOT NULL DEFAULT "",
        status TEXT NOT NULL DEFAULT "1",
        remark TEXT NOT NULL DEFAULT "",
        create_time TEXT NOT NULL DEFAULT "",
        update_time TEXT NOT NULL DEFAULT ""
    )');
    $db->exec_sql('CREATE TABLE IF NOT EXISTS mp_ct_row (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        table_id INTEGER NOT NULL DEFAULT 0,
        item TEXT NOT NULL DEFAULT "",
        category TEXT NOT NULL DEFAULT "",
        content TEXT NOT NULL DEFAULT "",
        remark1 TEXT NOT NULL DEFAULT "",
        remark2 TEXT NOT NULL DEFAULT "",
        remark3 TEXT NOT NULL DEFAULT "",
        image TEXT NOT NULL DEFAULT "",
        time TEXT NOT NULL DEFAULT "",
        sort INTEGER NOT NULL DEFAULT 0,
        create_time TEXT NOT NULL DEFAULT "",
        update_time TEXT NOT NULL DEFAULT ""
    )');
    $db->exec_sql('CREATE INDEX IF NOT EXISTS idx_mp_ct_row_table ON mp_ct_row(table_id, id)');
    $db->exec_sql('CREATE INDEX IF NOT EXISTS idx_mp_ct_row_cat ON mp_ct_row(table_id, category)');
    j6f_ct_store_register_hooks();
    $cols = $db->all('PRAGMA table_info(mp_ct_table)');
    $hasOwner = false;
    foreach ($cols as $c) { if (isset($c['name']) && $c['name'] === 'owner') $hasOwner = true; }
    if (!$hasOwner) $db->exec_sql('ALTER TABLE mp_ct_table ADD COLUMN owner TEXT NOT NULL DEFAULT ""');
    j6f_ct_store_autorecover($db);
    $db->run("UPDATE mp_ct_table SET owner='admin' WHERE owner IS NULL OR owner=''");
    $done = true;
}

function j6f_ct_menu_sync($db) {
    $now = now_str();
    $m207 = $db->one('SELECT id FROM sys_menu WHERE id=?', array('207'));
    if (!$m207) {
        $db->run('INSERT INTO sys_menu (id,name,parent_id,listsort,url,target,type,status,is_refresh,perms,icon,create_time,update_time,note) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?)',
            array('207', '一键下载', '200', '5', '/admin/mp_download/index', '0', 'C', '1', '0', 'mp:download:index', 'fa fa-download', $now, $now, '按分类一键打包下载接口清单、静态JSON、图片素材、意见反馈'));
    }
    $db->run("UPDATE sys_menu SET note=? WHERE id='202'", array('上传Excel生成自定义数据表与接口'));
    foreach (array('1', '2') as $rid) {
        $has = $db->one('SELECT menu_id FROM sys_role_menu WHERE role_id=? AND menu_id=?', array($rid, '207'));
        if (!$has) $db->run('INSERT INTO sys_role_menu (role_id,menu_id) VALUES (?,?)', array($rid, '207'));
    }
    foreach (array('202' => '1', '203' => '2', '204' => '3', '206' => '4', '207' => '5', '205' => '6') as $mid => $ord) {
        $db->run('UPDATE sys_menu SET listsort=? WHERE id=? AND listsort<>?', array($ord, $mid, $ord));
    }
}

function j6f_ct_table_public($t) {
    $code = (string)$t['code'];
    return array(
        'id' => intval($t['id']),
        'name' => (string)$t['name'],
        'code' => $code,
        'url' => j6f_public_base() . '/api/' . $code,
        'status' => (string)$t['status'],
        'remark' => (string)(isset($t['remark']) ? $t['remark'] : ''),
        'source_file' => (string)(isset($t['source_file']) ? $t['source_file'] : ''),
        'row_count' => isset($t['row_count']) ? intval($t['row_count']) : 0,
        'create_time' => (string)$t['create_time'],
        'update_time' => (string)$t['update_time']
    );
}

function j6f_ct_row_public($r) {
    return array(
        'id' => intval($r['id']),
        '项目' => (string)$r['item'],
        '分类' => (string)$r['category'],
        '内容' => (string)$r['content'],
        '备注1' => (string)$r['remark1'],
        '备注2' => (string)$r['remark2'],
        '备注3' => (string)$r['remark3'],
        '图片' => (string)$r['image'],
        '时间' => (string)$r['time']
    );
}

function j6f_ct_code_reserved($db, $code) {
    $baseReserved = array_merge(j6f_reserved_codes(), array(
        'api', 'data', 'uploads', 'admin', 'login', 'logout', 'captcha', 'menu', 'options',
        'session', 'tree', 'dashboard', 'mp', 'static', 'status'
    ));
    if (in_array($code, $baseReserved, true)) return true;
    if (function_exists('j6f_is_feedback_slug')) {
        try { if (j6f_is_feedback_slug($db, $code)) return true; } catch (Exception $e) {}
    } elseif (function_exists('j6f_feedback_config')) {
        try {
            $fb = j6f_feedback_config($db);
            $slug = isset($fb['slug']) ? strtolower(trim((string)$fb['slug'])) : '';
            if ($slug !== '' && $slug === $code) return true;
        } catch (Exception $e) {}
    }
    return false;
}

function j6f_ct_make_code($db, $rawCode, $name, $excludeId = 0) {
    $raw = strtolower(trim((string)$rawCode));
    if ($raw !== '') {
        $c = mp_safe_code($raw);
        if (!$c) err('接口编码格式不正确：只能使用小写字母、数字、下划线或短横线，且以字母/数字开头（最长64位）');
        if (j6f_ct_code_reserved($db, $c)) err('接口编码「' . $c . '」是系统保留编码（或与意见反馈别名冲突），请换一个');
        $w = $excludeId > 0 ? ' AND id <> ' . intval($excludeId) : '';
        if ($db->one('SELECT id FROM mp_ct_table WHERE code=?' . $w, array($c))) {
            err('接口编码「' . $c . '」已被其他数据表占用，请换一个');
        }
        return $c;
    }
    /* 自动从名称提取英文/拼音片段；纯中文则生成随机小写编码 */
    $ascii = strtolower(preg_replace('/[^a-zA-Z0-9_-]+/', '', (string)$name));
    $base = '';
    if ($ascii !== '' && preg_match('/^[a-z0-9]/', $ascii)) $base = substr($ascii, 0, 40);
    if ($base === '' || j6f_ct_code_reserved($db, $base)) $base = 'tab' . substr(bin2hex(openssl_random_pseudo_bytes(4)), 0, 6);
    $cand = $base;
    $i = 2;
    while (true) {
        $wSql = 'SELECT id FROM mp_ct_table WHERE code=?' . ($excludeId > 0 ? ' AND id <> ?' : '');
        $wParams = $excludeId > 0 ? array($cand, intval($excludeId)) : array($cand);
        if (!($cand === '' || j6f_ct_code_reserved($db, $cand) || $db->one($wSql, $wParams))) break;
        if ($i > 999) { $cand = 'tab' . substr(bin2hex(openssl_random_pseudo_bytes(4)), 0, 8); break; }
        $cand = substr($base, 0, 55) . '_' . $i;
        $i++;
    }
    return mp_safe_code($cand);
}

function j6f_ct_val_from($src, $enKey, $cnLabel) {
    if (isset($src[$enKey])) return trim((string)$src[$enKey]);
    if (isset($src[$cnLabel])) return trim((string)$src[$cnLabel]);
    return '';
}

function j6f_ct_normalize_row($src, $timeDefault = '') {
    $out = array();
    foreach (j6f_ct_field_labels() as $k => $label) {
        $out[$k] = j6f_ct_val_from($src, $k, $label);
        if (strlen($out[$k]) > 20000) $out[$k] = substr($out[$k], 0, 20000);
    }
    if ($out['time'] === '') $out['time'] = $timeDefault !== '' ? $timeDefault : now_str();
    return $out;
}

function j6f_ct_insert_row($db, $tableId, $r, $now) {
    $db->run('INSERT INTO mp_ct_row (table_id,item,category,content,remark1,remark2,remark3,image,time,sort,create_time,update_time) VALUES (?,?,?,?,?,?,?,?,?,?,?,?)',
        array(intval($tableId), $r['item'], $r['category'], $r['content'], $r['remark1'], $r['remark2'], $r['remark3'], $r['image'], $r['time'], 0, $now, $now));
    return intval($db->last_id());
}

/* 将图片二进制原子落盘 + 写入 mp_image 表，返回公网根域名 URL；失败抛异常并清理文件 */
function j6f_ct_save_image_bytes($db, $raw, $origName, $owner, &$createdFiles) {
    $len = strlen($raw);
    if ($len <= 0) throw new Exception('图片内容为空：' . $origName);
    if ($len > 10 * 1024 * 1024) throw new Exception('单张图片超过 10MB：' . $origName);
    if (!function_exists('getimagesizefromstring')) throw new Exception('服务器缺少图片识别组件');
    $info = @getimagesizefromstring($raw);
    if (!$info || empty($info['mime'])) throw new Exception('文件不是有效图片：' . $origName);
    $mime = strtolower($info['mime']);
    $extMap = array('image/jpeg' => 'jpg', 'image/png' => 'png', 'image/gif' => 'gif', 'image/webp' => 'webp', 'image/bmp' => 'bmp');
    if (!isset($extMap[$mime])) throw new Exception('不支持的图片格式（仅支持 jpg/png/gif/webp/bmp）：' . $origName);
    $ext = $extMap[$mime];
    $dir = UPLOAD_DIR;
    if (!is_dir($dir)) @mkdir($dir, 0755, true);
    $fname = md5(uniqid(mt_rand(), true) . (string)$origName) . '.' . $ext;
    $full = rtrim($dir, '/\\') . '/' . $fname;
    $written = file_put_contents($full, $raw, LOCK_EX);
    if ($written !== $len) {
        if (file_exists($full)) @unlink($full);
        throw new Exception('图片写入磁盘失败：' . $origName);
    }
    $createdFiles[] = $full;
    $rel = 'uploads/' . $fname;
    $url = j6f_public_base() . '/' . $rel;
    $now = now_str();
    $dispName = pathinfo((string)$origName, PATHINFO_FILENAME);
    if ($dispName === '') $dispName = $fname;
    try {
        $db->run('INSERT INTO mp_image (name,group_name,path,url,ext,size,owner,create_time) VALUES (?,?,?,?,?,?,?,?)',
            array($dispName, 'excel', $rel, $url, $ext, (string)$len, (string)$owner, $now));
    } catch (Exception $e) {
        @unlink($full);
        throw $e;
    }
    return $url;
}

/* 解析 xlsx 内嵌浮动图片：返回 map [0起的数据行索引(不含表头)][0起的列索引] = [ {bytes, name}, ... ] */
function j6f_ct_xlsx_embedded_images($tmpPath) {
    $result = array();
    if (!class_exists('ZipArchive')) return $result;
    $zip = new ZipArchive();
    if ($zip->open($tmpPath) !== true) return $result;
    /* 找 sheet1 对应的 drawing（默认第一张工作表），找不到则取第一个 drawing */
    $drawingPath = '';
    $sheetXml = $zip->getFromName('xl/worksheets/sheet1.xml');
    $sheetRels = $zip->getFromName('xl/worksheets/_rels/sheet1.xml.rels');
    if ($sheetXml !== false && $sheetRels !== false) {
        $relsObj = @simplexml_load_string($sheetRels);
        $relMap = array();
        if ($relsObj !== false && $relsObj !== null) {
            foreach ($relsObj->xpath('//*[local-name()="Relationship"]') as $rel) {
                $rid = (string)$rel['Id'];
                $target = (string)$rel['Target'];
                if (strpos($target, 'drawing') !== false) $relMap[$rid] = $target;
            }
        }
        if ($relMap) {
            $sx = @simplexml_load_string($sheetXml);
            if ($sx !== false && $sx !== null) {
                $els = $sx->xpath('//*[local-name()="drawing"]');
                $drawingEl = ($els && count($els)) ? $els[0] : null;
                $rid = '';
                if ($drawingEl) {
                    $attrs = $drawingEl->attributes('http://schemas.openxmlformats.org/officeDocument/2006/relationships');
                    if (isset($attrs['id'])) $rid = (string)$attrs['id'];
                }
                $t = $rid !== '' && isset($relMap[$rid]) ? $relMap[$rid] : reset($relMap);
                if ($t) {
                    $t = ltrim($t, '/');
                    if (strpos($t, 'xl/') !== 0) $t = 'xl/' . ltrim($t, './');
                    while (strpos($t, '/../') !== false) $t = preg_replace('#/[^/]+/\.\./#', '/', $t);
                    $drawingPath = $t;
                }
            }
        }
    }
    if ($drawingPath === '' || $zip->getFromName($drawingPath) === false) {
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $name = $zip->getNameIndex($i);
            if (preg_match('#^xl/drawings/drawing\d+\.xml$#', $name)) { $drawingPath = $name; break; }
        }
    }
    if ($drawingPath === '') { $zip->close(); return $result; }

    $relDir = dirname($drawingPath);
    $relFile = $relDir . '/_rels/' . basename($drawingPath) . '.rels';
    $relsXml = $zip->getFromName($relFile);
    $relTargets = array();
    if ($relsXml !== false) {
        $ro = @simplexml_load_string($relsXml);
        if ($ro !== false && $ro !== null) {
            foreach ($ro->xpath('//*[local-name()="Relationship"]') as $rel) {
                $t = ltrim((string)$rel['Target'], '/');
                if (strpos($t, 'xl/') !== 0) {
                    $full = $relDir . '/' . $t;
                    while (strpos($full, '/../') !== false) $full = preg_replace('#/[^/]+/\.\./#', '/', $full);
                    $t = $full;
                }
                $relTargets[(string)$rel['Id']] = $t;
            }
        }
    }
    $dXml = @simplexml_load_string($zip->getFromName($drawingPath));
    if ($dXml !== false && $dXml !== null) {
        foreach ($dXml->xpath('//*[local-name()="oneCellAnchor" or local-name()="twoCellAnchor"]') as $anchor) {
            $froms = $anchor->xpath('./*[local-name()="from"]');
            $blips = $anchor->xpath('.//*[local-name()="blip"]');
            if (!$froms || !count($froms) || !$blips || !count($blips)) continue;
            $from = $froms[0];
            $blip = $blips[0];
            $row0 = 0; $col0 = -1;
            foreach ($from->xpath('./*[local-name()="row"]') as $c) $row0 = intval((string)$c);
            foreach ($from->xpath('./*[local-name()="col"]') as $c) $col0 = intval((string)$c);
            $attrs = $blip->attributes('http://schemas.openxmlformats.org/officeDocument/2006/relationships');
            $rid = isset($attrs['embed']) ? (string)$attrs['embed'] : '';
            if ($rid === '' || !isset($relTargets[$rid])) continue;
            $bytes = $zip->getFromName($relTargets[$rid]);
            if ($bytes === false || $row0 < 1 || $col0 < 0) continue;
            $dataIdx = $row0 - 1;
            if (!isset($result[$dataIdx])) $result[$dataIdx] = array();
            if (!isset($result[$dataIdx][$col0])) $result[$dataIdx][$col0] = array();
            $result[$dataIdx][$col0][] = array('bytes' => $bytes, 'name' => 'embed_r' . $row0 . '_c' . $col0 . '.png');
        }
    }
    $zip->close();
    return $result;
}

function j6f_ct_header_field_map() {
    return array(
        '项目' => 'item', '项目名' => 'item', '项目名称' => 'item', 'item' => 'item', 'project' => 'item',
        '分类' => 'category', '分类名' => 'category', '分类名称' => 'category', '类别' => 'category', '栏目' => 'category', 'category' => 'category',
        '内容' => 'content', '内容详情' => 'content', '正文' => 'content', '详情' => 'content', 'content' => 'content',
        '备注1' => 'remark1', '备注一' => 'remark1', '备注01' => 'remark1', '备注' => 'remark1', 'remark1' => 'remark1', 'note1' => 'remark1',
        '备注2' => 'remark2', '备注二' => 'remark2', '备注02' => 'remark2', 'remark2' => 'remark2', 'note2' => 'remark2',
        '备注3' => 'remark3', '备注三' => 'remark3', '备注03' => 'remark3', 'remark3' => 'remark3', 'note3' => 'remark3',
        '图片' => 'image', '图片地址' => 'image', '图片url' => 'image', '图片链接' => 'image', '配图' => 'image', '封面' => 'image', 'image' => 'image', 'img' => 'image',
        '时间' => 'time', '日期' => 'time', '发布时间' => 'time', '创建时间' => 'time', 'time' => 'time', 'date' => 'time'
    );
}

function j6f_ct_parse_time_value($v) {
    $v = trim((string)$v);
    if ($v === '') return now_str();
    if (is_numeric($v) && floatval($v) > 20000 && floatval($v) < 80000) {
        return date('Y-m-d H:i:s', (int)round((floatval($v) - 25569) * 86400) - 8 * 3600);
    }
    return $v;
}

/* 把用户附带上传的图片文件 map（{文件名: base64}）和图片 ZIP 合并成 basename / stem 索引 */
function j6f_ct_build_extra_image_index($body) {
    $byName = array();
    $byStem = array();
    $zipTmp = '';
    if (!empty($body['images_base64']) && is_array($body['images_base64'])) {
        foreach ($body['images_base64'] as $fname => $b64) {
            $fname = basename(str_replace('\\', '/', (string)$fname));
            $raw = base64_decode((string)$b64, true);
            if ($raw === false || $raw === '' || strlen($raw) > 12 * 1024 * 1024) continue;
            $low = strtolower($fname);
            $byName[$low] = $raw;
            $stem = strtolower(pathinfo($fname, PATHINFO_FILENAME));
            if ($stem !== '' && !isset($byStem[$stem])) $byStem[$stem] = $raw;
        }
    }
    if (!empty($body['images_zip_base64'])) {
        if (!class_exists('ZipArchive')) err('服务器不支持 ZIP 解压图片包');
        $zraw = base64_decode((string)$body['images_zip_base64'], true);
        if ($zraw === false || strlen($zraw) > 60 * 1024 * 1024) err('图片 ZIP 包过大或格式不正确（最大 60MB）');
        $zipTmpBase = tempnam(sys_get_temp_dir(), 'ctzip'); $zipTmp = $zipTmpBase . '.zip'; @rename($zipTmpBase, $zipTmp);
        file_put_contents($zipTmp, $zraw);
        $zip = new ZipArchive();
        if ($zip->open($zipTmp) !== true) { @unlink($zipTmp); err('无法打开图片 ZIP 包，请重新压缩'); }
        $total = 0;
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $name = $zip->getNameIndex($i);
            if ($name === false || substr($name, -1) === '/' || strpos($name, '__MACOSX/') !== false) continue;
            $base = basename(str_replace('\\', '/', $name));
            if ($base === '' || $base[0] === '.') continue;
            if (!preg_match('/\.(jpe?g|png|gif|webp|bmp)$/i', $base)) continue;
            $raw = $zip->getFromIndex($i);
            if ($raw === false) continue;
            $total += strlen($raw);
            if ($total > 100 * 1024 * 1024) { $zip->close(); @unlink($zipTmp); err('图片包内图片总大小超过 100MB，请分批导入'); }
            $byName[strtolower($base)] = $raw;
            $stem = strtolower(pathinfo($base, PATHINFO_FILENAME));
            if ($stem !== '' && !isset($byStem[$stem])) $byStem[$stem] = $raw;
        }
        $zip->close();
        @unlink($zipTmp);
    }
    return array('byName' => $byName, 'byStem' => $byStem);
}

/* ---------------- 后台 GET 接口 ---------------- */

function j6f_ct_handle_admin_get($r, $db) {
    $ctGets = array('mp/admin/ct/tables', 'mp/ct/tables', 'mp/admin/ct/rows', 'mp/ct/rows', 'mp/ct/template', 'mp/ct/export', 'mp/download/bundle');
    if (!in_array($r, $ctGets, true)) return false;
    j6f_ct_ensure_schema($db);
    if ($r === 'mp/download/bundle') {
        require_perm($db, 'mp:download:index');
        if (function_exists('j6f_sg_guard_download_or_err')) { j6f_sg_guard_download_or_err($db); } else { err('开源页脚品牌保护模块未加载，请恢复 admin/support_guard.php 后使用一键打包下载（或联系作者获取去署名授权）', 403); }
        j6f_ct_bundle_download($db);
        exit;
    }
    require_perm($db, 'mp:apilist:index');
    $curOwner = j6f_current_owner();

    if ($r === 'mp/ct/template') {
        j6f_ct_send_template();
        exit;
    }
    if ($r === 'mp/ct/export') {
        $tid = intval(j6f_q('table_id', '0'));
        if ($tid <= 0) err('缺少 table_id');
        $t = $db->one('SELECT * FROM mp_ct_table WHERE id=? AND owner=?', array($tid, $curOwner));
        if (!$t) err('数据表不存在或不属于当前账号', 404);
        $rows = $db->all('SELECT * FROM mp_ct_row WHERE table_id=? ORDER BY id ASC', array($tid));
        $out = array();
        foreach ($rows as $row) $out[] = j6f_ct_row_public($row);
        $csv = j6f_ct_array_to_csv($out);
        j6f_ct_send_binary($csv, 'text/csv; charset=UTF-8', $t['code'] . '.csv');
        exit;
    }
    if ($r === 'mp/admin/ct/tables' || $r === 'mp/ct/tables') {
        $rows = $db->all('SELECT t.*, (SELECT COUNT(*) FROM mp_ct_row r WHERE r.table_id=t.id) AS row_count FROM mp_ct_table t WHERE t.owner=? ORDER BY t.id DESC', array($curOwner));
        $out = array();
        foreach ($rows as $row) $out[] = j6f_ct_table_public($row);
        ok(array('rows' => $out, 'fields' => array_values(j6f_ct_field_labels()), 'field_labels' => j6f_ct_field_labels(), 'base_url' => j6f_public_base()));
    }
    /* mp/admin/ct/rows */
    $tid = intval(j6f_q('table_id', '0'));
    $t = $db->one('SELECT * FROM mp_ct_table WHERE id=? AND owner=?', array($tid, $curOwner));
    if (!$t) err('数据表不存在、已删除或不属于当前账号', 404);
    $page = max(1, intval(j6f_q('page', '1')));
    $limit = max(1, min(200, intval(j6f_q('limit', '10'))));
    $kw = j6f_q('keyword');
    $cat = j6f_q('category');
    $item = j6f_q('item');
    $where = array('table_id=?');
    $params = array($tid);
    if ($cat !== '') { $where[] = 'category LIKE ?'; $params[] = '%' . $cat . '%'; }
    if ($item !== '') { $where[] = 'item LIKE ?'; $params[] = '%' . $item . '%'; }
    if ($kw !== '') {
        $where[] = '(item LIKE ? OR category LIKE ? OR content LIKE ? OR remark1 LIKE ? OR remark2 LIKE ? OR remark3 LIKE ?)';
        $like = '%' . $kw . '%';
        array_push($params, $like, $like, $like, $like, $like, $like);
    }
    $wsql = implode(' AND ', $where);
    $crow = $db->one('SELECT COUNT(*) AS c FROM mp_ct_row WHERE ' . $wsql, $params);
    $total = $crow ? intval($crow['c']) : 0;
    $qparams = $params;
    $qparams[] = $limit;
    $qparams[] = ($page - 1) * $limit;
    $raw = $db->all('SELECT * FROM mp_ct_row WHERE ' . $wsql . ' ORDER BY id ASC LIMIT ? OFFSET ?', $qparams);
    $list = array();
    foreach ($raw as $row) {
        $itemOut = j6f_ct_row_public($row);
        $itemOut['image'] = $row['image'];
        $itemOut['item'] = $row['item'];
        $itemOut['category'] = $row['category'];
        $itemOut['content'] = $row['content'];
        $itemOut['remark1'] = $row['remark1'];
        $itemOut['remark2'] = $row['remark2'];
        $itemOut['remark3'] = $row['remark3'];
        $itemOut['time'] = $row['time'];
        $list[] = $itemOut;
    }
    ok(array('rows' => $list, 'total' => $total, 'page' => $page, 'limit' => $limit, 'table' => j6f_ct_table_public($t)));
    return true;
}

/* ---------------- 后台 POST 接口 ---------------- */

function j6f_ct_handle_admin_post($r, $body, $db) {
    $ctPosts = array('mp/ct/table/save', 'mp/ct/table/delete', 'mp/ct/row/save', 'mp/ct/row/batch_add', 'mp/ct/row/delete', 'mp/ct/import');
    if (!in_array($r, $ctPosts, true)) return false;
    $u = require_perm($db, 'mp:apilist:index');
    j6f_ct_ensure_schema($db);
    $owner = isset($u['username']) ? (string)$u['username'] : 'admin';
    $now = now_str();

    if ($r === 'mp/ct/table/save') {
        j6f_assert_plan_write($db, $u, 'active');
        $id = intval(isset($body['id']) ? $body['id'] : 0);
        $name = trim((string)(isset($body['name']) ? $body['name'] : ''));
        if ($name === '') err('请填写数据表名称');
        $name = mb_substr($name, 0, 60, 'UTF-8');
        $remark = trim((string)(isset($body['remark']) ? $body['remark'] : ''));
        $status = isset($body['status']) && (string)$body['status'] === '0' ? '0' : '1';
        $code = j6f_ct_make_code($db, isset($body['code']) ? $body['code'] : '', $name, $id);
        if ($id > 0) {
            $t = $db->one('SELECT * FROM mp_ct_table WHERE id=? AND owner=?', array($id, $owner));
            if (!$t) err('数据表不存在或不属于当前账号', 404);
            $db->run('UPDATE mp_ct_table SET name=?, code=?, status=?, remark=?, update_time=? WHERE id=? AND owner=?', array($name, $code, $status, $remark, $now, $id, $owner));
        } else {
            $db->run('INSERT INTO mp_ct_table (name,code,source_file,status,remark,owner,create_time,update_time) VALUES (?,?,?,?,?,?,?,?)',
                array($name, $code, '', $status, $remark, $owner, $now, $now));
            $id = intval($db->last_id());
        }
        $t = $db->one('SELECT * FROM mp_ct_table WHERE id=?', array($id));
        j6f_ct_mark_dirty($id);
        ok(array('msg' => '数据表已保存，接口地址：' . j6f_public_base() . '/api/' . $code, 'table' => j6f_ct_table_public($t)));
    }

    if ($r === 'mp/ct/table/delete') {
        j6f_assert_plan_write($db, $u, 'active');
        $ids = j6f_fb_ids_list($body);
        if (!$ids) err('请选择要删除的数据表');
        $in = implode(',', array_map('intval', $ids));
        $ownRows = $db->all('SELECT id FROM mp_ct_table WHERE id IN (' . $in . ') AND owner=?', array($owner));
        if (count($ownRows) !== count($ids)) err('包含不属于当前账号的数据表，操作已取消', 403);
        $db->run('DELETE FROM mp_ct_row WHERE table_id IN (' . $in . ')');
        $db->run('DELETE FROM mp_ct_table WHERE id IN (' . $in . ') AND owner=?', array($owner));
        j6f_ct_mark_deleted_tables($ids);
        ok(array('msg' => '已删除 ' . count($ids) . ' 张数据表及其全部数据行'));
    }

    if ($r === 'mp/ct/row/save') {
        j6f_assert_plan_write($db, $u, 'active');
        $tid = intval(isset($body['table_id']) ? $body['table_id'] : 0);
        $t = $db->one('SELECT * FROM mp_ct_table WHERE id=? AND owner=?', array($tid, $owner));
        if (!$t) err('请先选择所属数据表（或目标数据表不属于当前账号）', 403);
        $id = intval(isset($body['id']) ? $body['id'] : 0);
        $rdata = j6f_ct_normalize_row($body);
        if ($id > 0) {
            $old = $db->one('SELECT * FROM mp_ct_row WHERE id=? AND table_id=?', array($id, $tid));
            if (!$old) err('该数据行不存在或不属于当前数据表');
            $db->run('UPDATE mp_ct_row SET item=?,category=?,content=?,remark1=?,remark2=?,remark3=?,image=?,time=?,update_time=? WHERE id=? AND table_id=?',
                array($rdata['item'], $rdata['category'], $rdata['content'], $rdata['remark1'], $rdata['remark2'], $rdata['remark3'], $rdata['image'], $rdata['time'], $now, $id, $tid));
        } else {
            $id = j6f_ct_insert_row($db, $tid, $rdata, $now);
        }
        j6f_ct_mark_dirty($tid);
        ok(array('msg' => '保存成功', 'id' => $id));
    }

    if ($r === 'mp/ct/row/batch_add') {
        j6f_assert_plan_write($db, $u, 'active');
        $tid = intval(isset($body['table_id']) ? $body['table_id'] : 0);
        $t = $db->one('SELECT * FROM mp_ct_table WHERE id=? AND owner=?', array($tid, $owner));
        if (!$t) err('请先选择目标数据表（或目标数据表不属于当前账号）', 403);
        $rowsIn = isset($body['rows']) && is_array($body['rows']) ? $body['rows'] : array();
        if (!$rowsIn) err('没有可添加的数据行');
        if (count($rowsIn) > 2000) err('单次批量添加最多 2000 行，请分批操作');
        $added = 0;
        $db->exec_sql('BEGIN IMMEDIATE');
        try {
            foreach ($rowsIn as $src) {
                if (!is_array($src)) continue;
                $rd = j6f_ct_normalize_row($src);
                if ($rd['item'] === '' && $rd['category'] === '' && $rd['content'] === '' && $rd['remark1'] === '' && $rd['image'] === '') continue;
                j6f_ct_insert_row($db, $tid, $rd, $now);
                $added++;
            }
            $db->exec_sql('COMMIT');
        } catch (Exception $e) {
            try { $db->exec_sql('ROLLBACK'); } catch (Exception $e2) {}
            err('批量添加失败：' . $e->getMessage());
        }
        j6f_ct_mark_dirty($tid);
        ok(array('msg' => '批量添加完成，新增 ' . $added . ' 条数据', 'added' => $added));
    }

    if ($r === 'mp/ct/row/delete') {
        j6f_assert_plan_write($db, $u, 'active');
        $ids = j6f_fb_ids_list($body);
        if (!$ids) err('请选择要删除的数据行');
        $tid = intval(isset($body['table_id']) ? $body['table_id'] : 0);
        $in = implode(',', array_map('intval', $ids));
        $ownTids = array();
        foreach ($db->all('SELECT id FROM mp_ct_table WHERE owner=?', array($owner)) as $ot) $ownTids[intval($ot['id'])] = true;
        if ($tid > 0 && !isset($ownTids[$tid])) err('目标数据表不属于当前账号', 403);
        $delIds = array(); $affected = array();
        foreach ($db->all('SELECT id, table_id FROM mp_ct_row WHERE id IN (' . $in . ')') as $r0) {
            $rtid = intval($r0['table_id']);
            if (!isset($ownTids[$rtid])) continue;
            if ($tid > 0 && $rtid !== $tid) continue;
            $delIds[] = intval($r0['id']);
            $affected[$rtid] = true;
        }
        if ($delIds) {
            $din = implode(',', array_map('intval', $delIds));
            $db->run('DELETE FROM mp_ct_row WHERE id IN (' . $din . ')');
        }
        foreach (array_keys($affected) as $atid) j6f_ct_mark_dirty($atid);
        ok(array('msg' => '已删除当前账号名下选中的 ' . count($delIds) . ' 条数据'));
    }

    /* mp/ct/import：上传 Excel + 可选附带图片/ZIP 批量导入图片 */
    j6f_assert_plan_write($db, $u, 'active');
    $b64 = isset($body['file_base64']) ? (string)$body['file_base64'] : '';
    if ($b64 === '') err('请先选择或拖入 Excel 文件');
    if (strlen($b64) > 9 * 1024 * 1024) err('Excel 文件过大（最大 5MB）');
    $raw = base64_decode($b64, true);
    if ($raw === false || $raw === '') err('文件解码失败，请重新选择 Excel 文件');
    if (strlen($raw) > 5 * 1024 * 1024) err('Excel 文件最大支持 5MB');
    $filename = trim((string)(isset($body['filename']) ? $body['filename'] : 'upload.xlsx'));
    $ext = strtolower(pathinfo($filename, PATHINFO_EXTENSION));
    if (!in_array($ext, array('xlsx', 'csv', 'tsv'), true)) {
        err($ext === 'xls' ? '暂不支持旧版 .xls 格式，请在 Excel 中「另存为」.xlsx 后再拖拽上传' : '仅支持 .xlsx、.csv、.tsv 文件');
    }
    if ($ext === 'xlsx' && substr($raw, 0, 2) !== 'PK') err('xlsx 文件内容损坏，请重新导出');

    $mode = isset($body['mode']) ? (string)$body['mode'] : 'create';
    if (!in_array($mode, array('create', 'append', 'overwrite'), true)) $mode = 'create';
    $targetTableId = intval(isset($body['table_id']) ? $body['table_id'] : 0);
    if ($mode !== 'create' && $targetTableId <= 0) err('追加/覆盖导入需要指定目标数据表');

    /* 先解析矩阵，失败则直接返回，不建表不写库 */
    $tmp = tempnam(sys_get_temp_dir(), 'ctimp');
    file_put_contents($tmp, $raw);
    $truncated = false;
    try {
        $mat = j6f_parse_excel_matrix($raw, $filename, $truncated);
    } catch (Exception $e) {
        @unlink($tmp);
        err('Excel 解析失败：' . $e->getMessage());
    }
    if (!$mat || count($mat) === 0) { @unlink($tmp); err('Excel 内没有可导入的数据行'); }

    $alias = j6f_ct_header_field_map();
    $colToField = array();
    $headerMatched = 0;
    foreach ($mat[0] as $ci => $hv) {
        $hn = strtolower(preg_replace('/[\s\*：:（）()]+/u', '', (string)$hv));
        if (isset($alias[$hn]) && !in_array($alias[$hn], $colToField, true)) {
            $colToField[$ci] = $alias[$hn];
            $headerMatched++;
        }
    }
    $hasHeader = $headerMatched >= 3;
    if (!$hasHeader) {
        $colToField = array();
        $keys = array_keys(j6f_ct_field_labels());
        for ($i = 0; $i < min(8, count($keys)); $i++) $colToField[$i] = $keys[$i];
    }
    $dataRows = $hasHeader ? array_slice($mat, 1) : $mat;
    if (!count($dataRows)) { @unlink($tmp); err('表头下方没有数据行，请先在 Excel 中填入数据'); }
    if (count($dataRows) > 10000) { @unlink($tmp); err('单次导入最多 10000 行，请拆分后导入'); }

    $imgIdx = j6f_ct_build_extra_image_index($body);
    $embedImgs = array();
    if ($ext === 'xlsx') $embedImgs = j6f_ct_xlsx_embedded_images($tmp);
    @unlink($tmp);

    $imgCol = array_search('image', $colToField, true);
    if ($imgCol === false) $imgCol = 6;

    $createdFiles = array();
    $urlCache = array(); /* 相同文件名图片在本次导入中复用同一 URL，避免重复落库 */
    $imagesUploaded = 0;

    $resolveImage = function ($val, $dataIdx) use ($db, &$imgIdx, &$embedImgs, &$createdFiles, &$urlCache, &$imagesUploaded, $imgCol, $owner) {
        $val = trim((string)$val);
        if ($val !== '' && preg_match('#^https?://#i', $val)) return $val;
        if (isset($embedImgs[$dataIdx]) && isset($embedImgs[$dataIdx][$imgCol]) && !isset($urlCache['embed_' . $dataIdx])) {
            /* 优先：附带图片文件精确匹配 > Excel 内嵌图片 */
            if ($val === '' || !isset($imgIdx['byName'][strtolower(basename($val))])) {
                $emb = $embedImgs[$dataIdx][$imgCol][0];
                $u = j6f_ct_save_image_bytes($db, $emb['bytes'], $emb['name'], $owner, $createdFiles);
                $urlCache['embed_' . $dataIdx] = $u;
                $imagesUploaded++;
                return $u;
            }
        }
        if ($val === '') {
            if (isset($urlCache['embed_' . $dataIdx])) return $urlCache['embed_' . $dataIdx];
            return '';
        }
        $base = strtolower(basename(str_replace('\\', '/', $val)));
        $rawImg = null;
        $key = '';
        if (isset($imgIdx['byName'][$base])) { $rawImg = $imgIdx['byName'][$base]; $key = 'name:' . $base; }
        else {
            $stem = strtolower(pathinfo($base, PATHINFO_FILENAME));
            if ($stem !== '' && isset($imgIdx['byStem'][$stem])) { $rawImg = $imgIdx['byStem'][$stem]; $key = 'stem:' . $stem; }
        }
        if ($rawImg !== null) {
            if (isset($urlCache[$key])) return $urlCache[$key];
            $u = j6f_ct_save_image_bytes($db, $rawImg, basename($val), $owner, $createdFiles);
            $urlCache[$key] = $u;
            $imagesUploaded++;
            return $u;
        }
        if (preg_match('#^(/?admin/)?uploads/#i', $val)) {
            return j6f_public_base() . '/' . preg_replace('#^(/admin/|admin/|/)#i', '', $val);
        }
        return $val;
    };

    $tableRow = null;
    $imported = 0;
    $db->exec_sql('BEGIN IMMEDIATE');
    try {
        if ($mode === 'create') {
            $tname = trim((string)(isset($body['name']) ? $body['name'] : ''));
            if ($tname === '') $tname = pathinfo($filename, PATHINFO_FILENAME);
            $tname = mb_substr($tname, 0, 60, 'UTF-8');
            $code = j6f_ct_make_code($db, isset($body['code']) ? $body['code'] : '', $tname, 0);
            $remark = trim((string)(isset($body['remark']) ? $body['remark'] : ''));
            $db->run('INSERT INTO mp_ct_table (name,code,source_file,status,remark,owner,create_time,update_time) VALUES (?,?,?,?,?,?,?,?)',
                array($tname, $code, $filename, '1', $remark, $owner, $now, $now));
            $tableId = intval($db->last_id());
        } else {
            $tableRow = $db->one('SELECT * FROM mp_ct_table WHERE id=? AND owner=?', array($targetTableId, $owner));
            if (!$tableRow) throw new Exception('目标数据表不存在或不属于当前账号');
            $tableId = $targetTableId;
            if ($mode === 'overwrite') {
                $db->run('DELETE FROM mp_ct_row WHERE table_id=?', array($tableId));
            }
            $db->run('UPDATE mp_ct_table SET source_file=?, update_time=? WHERE id=?', array($filename, $now, $tableId));
        }
        foreach ($dataRows as $dataIdx => $line) {
            $src = array();
            foreach ($colToField as $ci => $fk) {
                $val = isset($line[$ci]) ? trim((string)$line[$ci]) : '';
                if ($fk === 'image') {
                    $src['image'] = $resolveImage($val, $dataIdx);
                } elseif ($fk === 'time') {
                    $src['time'] = j6f_ct_parse_time_value($val);
                } else {
                    $src[$fk] = $val;
                }
            }
            $rd = j6f_ct_normalize_row($src);
            if ($rd['item'] === '' && $rd['category'] === '' && $rd['content'] === '' && $rd['remark1'] === '' && $rd['image'] === '') continue;
            j6f_ct_insert_row($db, $tableId, $rd, $now);
            $imported++;
        }
        if ($imported <= 0) throw new Exception('未识别到有效数据行，请检查是否包含「项目、分类、内容…」列');
        $db->exec_sql('COMMIT');
        j6f_ct_mark_dirty($tableId);
    } catch (Exception $e) {
        try { $db->exec_sql('ROLLBACK'); } catch (Exception $e2) {}
        foreach ($createdFiles as $f) { if (file_exists($f)) @unlink($f); }
        /* 若回滚删掉了本次插入图片对应的 mp_image 记录，已保证一致；若是旧事务里文件已回滚 unlink，无残留 */
        err('导入失败（已回滚，不影响原有数据）：' . $e->getMessage());
    }

    $t = $db->one('SELECT * FROM mp_ct_table WHERE id=?', array($tableId));
    ok(array(
        'msg' => '导入成功：' . $imported . ' 条数据，' . $imagesUploaded . ' 张图片已落库',
        'table' => j6f_ct_table_public($t),
        'imported' => $imported,
        'images_uploaded' => $imagesUploaded,
        'has_header' => $hasHeader,
        'mode' => $mode
    ));
    return true;
}

/* ---------------- 公开接口 /api/{code} ---------------- */

function j6f_ct_try_public_api($db, $code) {
    j6f_ct_ensure_schema($db);
    $t = $db->one('SELECT * FROM mp_ct_table WHERE code=?', array($code));
    if (!$t) return false;
    if ((string)$t['status'] !== '1') mp_err('该接口已停用：' . $code, 403);
    $page = max(1, intval(j6f_q('page', '1')));
    $limit = max(1, min(200, intval(j6f_q('limit', '20'))));
    $kw = j6f_q('keyword');
    $cat = j6f_q('category');
    $item = j6f_q('item') !== '' ? j6f_q('item') : j6f_q('project');
    $where = array('table_id=?');
    $params = array(intval($t['id']));
    if ($cat !== '') { $where[] = 'category LIKE ?'; $params[] = '%' . $cat . '%'; }
    if ($item !== '') { $where[] = 'item LIKE ?'; $params[] = '%' . $item . '%'; }
    if ($kw !== '') {
        $where[] = '(item LIKE ? OR category LIKE ? OR content LIKE ? OR remark1 LIKE ?)';
        $like = '%' . $kw . '%';
        array_push($params, $like, $like, $like, $like);
    }
    $wsql = implode(' AND ', $where);
    $crow = $db->one('SELECT COUNT(*) AS c FROM mp_ct_row WHERE ' . $wsql, $params);
    $total = $crow ? intval($crow['c']) : 0;
    $qparams = $params;
    $qparams[] = $limit;
    $qparams[] = ($page - 1) * $limit;
    $raw = $db->all('SELECT * FROM mp_ct_row WHERE ' . $wsql . ' ORDER BY id ASC LIMIT ? OFFSET ?', $qparams);
    $rows = array();
    foreach ($raw as $r) $rows[] = j6f_ct_row_public($r);
    mp_ok(array(
        'code' => $t['code'],
        'name' => $t['name'],
        'fields' => array_values(j6f_ct_field_labels()),
        'field_keys' => array_keys(j6f_ct_field_labels()),
        'total' => $total,
        'page' => $page,
        'limit' => $limit,
        'rows' => $rows
    ), 'ok', array('api' => 'api/' . $code, 'base' => j6f_public_base()));
    return true;
}

/* ---------------- 模板下载与 CSV 导出 ---------------- */

function j6f_ct_send_binary($content, $ctype, $filenameUtf8) {
    $ascii = preg_replace('/[^A-Za-z0-9_.-]+/', '_', $filenameUtf8);
    if ($ascii === '' || $ascii === '.') $ascii = 'download';
    while (ob_get_level() > 0) { @ob_end_clean(); }
    header('Content-Type: ' . $ctype);
    header("Content-Disposition: attachment; filename=\"" . $ascii . "\"; filename*=UTF-8''" . rawurlencode($filenameUtf8));
    header('Content-Length: ' . strlen($content));
    header('Cache-Control: no-cache, must-revalidate');
    echo $content;
    exit;
}

function j6f_ct_xlsx_col_letter($ci) {
    $s = '';
    $ci = $ci + 1;
    while ($ci > 0) {
        $m = ($ci - 1) % 26;
        $s = chr(65 + $m) . $s;
        $ci = (int)(($ci - $m) / 26);
    }
    return $s;
}

function j6f_ct_xlsx_inline_sheet($rows) {
    $xml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>' . "\n";
    $xml .= '<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><cols>';
    $widths = array(18, 16, 32, 18, 18, 18, 34, 22);
    foreach ($widths as $i => $w) $xml .= '<col min="' . ($i + 1) . '" max="' . ($i + 1) . '" width="' . $w . '" customWidth="1"/>';
    $xml .= '</cols><sheetData>';
    foreach ($rows as $ri => $row) {
        $rNum = $ri + 1;
        $xml .= '<row r="' . $rNum . '">';
        foreach ($row as $ci => $val) {
            $ref = j6f_ct_xlsx_col_letter($ci) . $rNum;
            $esc = htmlspecialchars((string)$val, ENT_QUOTES | ENT_XML1, 'UTF-8');
            $xml .= '<c r="' . $ref . '" t="inlineStr"' . ($ri === 0 ? ' s="1"' : '') . '><is><t xml:space="preserve">' . $esc . '</t></is></c>';
        }
        $xml .= '</row>';
    }
    $xml .= '</sheetData></worksheet>';
    return $xml;
}

function j6f_ct_build_xlsx_bytes($rows, $sheetName = '数据模板') {
    if (!class_exists('ZipArchive')) return '';
    $tmp = tempnam(sys_get_temp_dir(), 'ctxlsx');
    if (!$tmp) return '';
    $zip = new ZipArchive();
    if ($zip->open($tmp, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) { @unlink($tmp); return ''; }
    $sheetName = htmlspecialchars($sheetName, ENT_QUOTES | ENT_XML1, 'UTF-8');
    $zip->addFromString('[Content_Types].xml', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"><Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/><Default Extension="xml" ContentType="application/xml"/><Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/><Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/><Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/></Types>');
    $zip->addFromString('_rels/.rels', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/></Relationships>');
    $zip->addFromString('xl/workbook.xml', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships"><sheets><sheet name="' . $sheetName . '" sheetId="1" r:id="rId1"/></sheets></workbook>');
    $zip->addFromString('xl/_rels/workbook.xml.rels', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/><Relationship Id="rId2" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/></Relationships>');
    $zip->addFromString('xl/styles.xml', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><fonts count="2"><font><sz val="11"/><name val="Calibri"/></font><font><b/><sz val="11"/><name val="Calibri"/></font></fonts><fills count="1"><fill><patternFill patternType="none"/></fill></fills><borders count="1"><border><left/><right/><top/><bottom/><diagonal/></border></borders><cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs><cellXfs count="2"><xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0"/><xf numFmtId="0" fontId="1" fillId="0" borderId="0" xfId="0" applyFont="1"/></cellXfs></styleSheet>');
    $zip->addFromString('xl/worksheets/sheet1.xml', j6f_ct_xlsx_inline_sheet($rows));
    $zip->close();
    $data = file_get_contents($tmp);
    @unlink($tmp);
    return $data === false ? '' : $data;
}

function j6f_ct_send_template() {
    $rows = array(
        j6f_ct_field_labels() ? array_values(j6f_ct_field_labels()) : array(),
        array('示例项目A', '默认分类', '这里是内容文字', '备注一内容', '备注二内容', '备注三内容', 'a001.jpg', date('Y-m-d H:i:s')),
        array('示例项目B', '活动专区', '第二条示例内容（时间可留空，自动填当前时间）', '', '', '', 'http://127.0.0.1/uploads/demo/sample.png', '')
    );
    $bytes = j6f_ct_build_xlsx_bytes($rows, '模板');
    if ($bytes !== '') {
        j6f_ct_send_binary($bytes, 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', 'j6f-table-template.xlsx');
    }
    $csv = j6f_ct_array_to_csv(array(
        array('项目' => '示例项目A', '分类' => '默认分类', '内容' => '示例内容', '备注1' => '', '备注2' => '', '备注3' => '', '图片' => 'a001.jpg', '时间' => date('Y-m-d H:i:s'))
    ));
    j6f_ct_send_binary($csv, 'text/csv; charset=UTF-8', 'j6f-table-template.csv');
}

function j6f_ct_array_to_csv($rows) {
    $labels = array_values(j6f_ct_field_labels());
    $fp = fopen('php://temp', 'r+');
    fputcsv($fp, $labels);
    foreach ($rows as $r) {
        $line = array();
        foreach ($labels as $k) $line[] = isset($r[$k]) ? $r[$k] : '';
        fputcsv($fp, $line);
    }
    rewind($fp);
    $csv = stream_get_contents($fp);
    fclose($fp);
    return "\xEF\xBB\xBF" . $csv;
}

/* ---------------- 「一键下载」按分类打包 ---------------- */

function j6f_ct_bundle_build($db, $cat, $owner = '') {
    j6f_ct_ensure_schema($db);
    j6f_ensure_static_owner_table($db);
    if ($owner === '') $owner = j6f_current_owner();
    $base = j6f_public_base();
    $all = ($cat === 'all');
    $files = array();
    $summary = array('tables' => 0, 'static' => 0, 'images' => 0, 'feedback' => 0);

    if ($all || $cat === 'tables') {
        $dir = $all ? '01_接口清单生成/' : '';
        $ts = $db->all('SELECT t.*, (SELECT COUNT(*) FROM mp_ct_row r WHERE r.table_id=t.id) AS row_count FROM mp_ct_table t WHERE t.owner=? ORDER BY t.id ASC', array($owner));
        $manifest = array();
        $md = "# 接口清单（自定义数据表接口）\n\n固定根域名：`{$base}`\n\n统一请求格式：`GET http://127.0.0.1/api/{接口编码}`，返回 `{\"code\":0,\"msg\":\"ok\",\"data\":{\"total\":总数,\"page\":页码,\"limit\":每页条数,\"rows\":[...]},\"meta\":{...}}`。\n\n每行数据字段为中文键：`项目`、`分类`、`内容`、`备注1`、`备注2`、`备注3`、`图片`、`时间`。\n\n支持的查询参数：`page`（默认1）、`limit`（默认20，最大200）、`category`（按分类模糊筛选）、`item` 或 `project`（按项目模糊筛选）、`keyword`（关键词模糊搜索）。\n\n---\n\n## 接口列表\n\n";
        foreach ($ts as $t) {
            $summary['tables']++;
            $pub = j6f_ct_table_public($t);
            $rowsRaw = $db->all('SELECT * FROM mp_ct_row WHERE table_id=? ORDER BY id ASC', array(intval($t['id'])));
            $rowsOut = array();
            foreach ($rowsRaw as $rr) $rowsOut[] = j6f_ct_row_public($rr);
            $safeName = preg_replace('/[\\\\\/:*?"<>|]+/u', '_', $t['name']);
            if ($safeName === '') $safeName = $t['code'];
            $fnameBase = $dir . $safeName . '_' . $t['code'];
            $files[$fnameBase . '.json'] = json_encode($rowsOut, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
            $files[$fnameBase . '.csv'] = j6f_ct_array_to_csv($rowsOut);
            $stLabel = $pub['status'] === '1' ? '启用中' : '已停用';
            $md .= "### {$t['name']}（编码：`{$t['code']}`，{$stLabel}，共 {$pub['row_count']} 条）\n\n- 接口地址：`GET {$pub['url']}`\n- 调用示例（api.js）：`api.getApi('{$t['code']}', { page: 1, limit: 20 }).then(function(d){ console.log(d.rows); })` 或原生 `wx.request` 取 `res.data.data.rows`\n- 示例首条数据：\n\n```json\n" . json_encode(count($rowsOut) ? $rowsOut[0] : array('项目' => '', '分类' => '', '内容' => '', '备注1' => '', '备注2' => '', '备注3' => '', '图片' => '', '时间' => ''), JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT) . "\n```\n\n";
            $manifest[] = array('name' => $pub['name'], 'code' => $pub['code'], 'url' => $pub['url'], 'status' => $pub['status'], 'row_count' => $pub['row_count'], 'fields' => $pub['row_count'] >= 0 ? array_values(j6f_ct_field_labels()) : array(), 'files' => array($safeName . '_' . $t['code'] . '.json', $safeName . '_' . $t['code'] . '.csv'));
        }
        $files[$dir . '接口清单.md'] = $md;
        $files[$dir . '接口清单.json'] = json_encode($manifest, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
    }

    if ($all || $cat === 'static') {
        $dir = $all ? '02_静态JSON/' : '';
        $smd = "# 静态 JSON 地址清单\n\n固定根域名：`{$base}`\n\n访问地址：`GET {$base}/data/{文件名}`（不带扩展名也可访问 `{$base}/data/{表名}` 路由别名，推荐直接写完整文件名 `xxx.json`）。\n\n注意：静态 JSON **原样返回文件内容**（可能是数组或对象，外层没有 `code` 字段），小程序端用 `api.getJson('{名称}.json')` 或 `wx.request` 取 `res.data`。\n\n";
        $ownStatic = j6f_list_static_files($db, $owner);
        foreach ($ownStatic as $sf) {
            $jf = DATA_DIR . '/' . $sf['key'] . '.json';
            $bn = $sf['name'];
            if (!is_file($jf)) continue;
            $content = file_get_contents($jf);
            if ($content === false) continue;
            $files[$dir . $bn] = $content;
            $summary['static']++;
            $smd .= "- `{$bn}`：{$base}/data/{$bn}（" . strlen($content) . " 字节）\n";
        }
        $files[$dir . '静态JSON地址清单.md'] = $smd;
    }

    if ($all || $cat === 'images') {
        $dir = $all ? '03_图片素材/' : '';
        $irows = $db->all('SELECT * FROM mp_image WHERE owner=? ORDER BY id ASC', array($owner));
        $imgList = array();
        $csvRows = array();
        foreach ($irows as $ir) {
            $rel = j6f_image_rel_path($ir);
            $pubUrl = j6f_image_public_url($ir);
            $full = BASE_DIR . '/' . $rel;
            if (!is_file($full)) $full = rtrim(UPLOAD_DIR, '/\\') . '/' . basename($rel);
            if (is_file($full)) {
                $content = file_get_contents($full);
                if ($content !== false && strlen($content) <= 30 * 1024 * 1024) {
                    $files[$dir . 'uploads/' . substr($rel, strlen('uploads/'))] = $content;
                    $summary['images']++;
                }
            }
            $imgList[] = array('id' => intval($ir['id']), 'name' => $ir['name'], 'group_name' => $ir['group_name'], 'url' => $pubUrl, 'path' => $rel, 'size' => intval($ir['size']), 'create_time' => $ir['create_time']);
            $csvRows[] = array('项目' => $ir['name'], '分类' => $ir['group_name'], '内容' => $pubUrl, '备注1' => $rel, '备注2' => $ir['size'], '备注3' => $ir['ext'], '图片' => $pubUrl, '时间' => $ir['create_time']);
        }
        $files[$dir . '图片清单.json'] = json_encode($imgList, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
        $files[$dir . '图片清单.csv'] = j6f_ct_array_to_csv($csvRows);
        $files[$dir . '图片接口说明.md'] = "# 图片素材接口说明\n\n- 图片直链格式：`{$base}/uploads/xxx.jpg`（随机哈希文件名天然防冲突，直接放入 `<image src>`）\n- 图片列表接口：`GET {$base}/api/images`（参数 `group`、`page`、`limit`），返回 `{\"code\":0,\"data\":{\"rows\":[...]}}`\n- 本压缩包已将图片原文件保存于 `uploads/` 目录，并附 `图片清单.json` / `图片清单.csv`。\n";
    }

    if ($all || $cat === 'feedback') {
        $dir = $all ? '04_意见反馈/' : '';
        if (function_exists('j6f_ensure_feedback_tables')) j6f_ensure_feedback_tables($db);
        $cfg = j6f_feedback_config($db);
        $frows = $db->all('SELECT id, nickname, category, content, images, contact, reply, status, create_time FROM mp_feedback WHERE owner=? ORDER BY id DESC', array($owner));
        $cfgOut = array(
            'title' => $cfg['title'], 'slug' => $cfg['slug'], 'status' => $cfg['status'],
            'need_audit' => $cfg['need_audit'], 'show_public' => $cfg['show_public'],
            'public_submit_url' => $base . '/api/feedback',
            'public_url' => $base . '/api/feedback', 'custom_slug_url' => $base . '/api/' . $cfg['slug']
        );
        $files[$dir . '意见反馈配置.json'] = json_encode($cfgOut, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
        $files[$dir . '意见反馈记录.json'] = json_encode($frows, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
        $csvF = "\xEF\xBB\xBF编号,昵称,分类,反馈内容,图片,联系方式,后台回复,状态,提交时间\r\n";
        foreach ($frows as $fr) {
            $line = array($fr['id'], $fr['nickname'], $fr['category'], $fr['content'], $fr['images'], $fr['contact'], $fr['reply'], $fr['status'], $fr['create_time']);
            $csvF .= j6f_ct_csv_line($line);
        }
        $files[$dir . '意见反馈记录.csv'] = $csvF;
        $files[$dir . '意见反馈接口说明.md'] = "# 意见反馈 / 留言板 接口说明\n\n栏目名称：{$cfg['title']}\n\n1. **提交反馈（公开）**：`POST {$base}/api/feedback`\n   - 参数（JSON 或表单）：`content`（反馈内容，必填）、`nickname`（昵称）、`contact`（联系方式）、`category`（分类）、`images`（图片 URL 数组或逗号分隔字符串）\n   - 返回：`{\"code\":0,\"msg\":\"提交成功...\",\"data\":{\"id\":1,\"status\":\"1\"}}`\n2. **查询反馈列表（公开）**：`GET {$base}/api/feedback`（自定义别名：`GET {$base}/api/{$cfg['slug']}`）\n   - 参数：`page`、`limit`；返回 `data.rows`。\n3. **api.js 调用**：`api.submitFeedback({ content, nickname, contact })`、`api.getFeedback({ page: 1, limit: 20 })`。\n\n> 本压缩包内的《意见反馈记录.json/csv》为后台管理员导出备份，含联系方式等字段，请勿放到小程序公开目录。\n";
    }

    /* 接入代码、接口文档与 AI 提示词：所有分类包都附带，且严格按当前账号生成 */
    if (is_file(BASE_DIR . '/api.js')) {
        $files['api.js'] = file_get_contents(BASE_DIR . '/api.js');
    } elseif (is_file(dirname(BASE_DIR) . '/api.js')) {
        $files['api.js'] = file_get_contents(dirname(BASE_DIR) . '/api.js');
    }
    if (function_exists('j6f_api_doc_markdown')) {
        $files['接口文档.md'] = j6f_api_doc_markdown($db, $owner);
    }
    if (function_exists('j6f_prompt_all_md')) {
        $files['AI接入提示词.md'] = j6f_prompt_all_md($db, $owner);
    }
    if ($all) {
        $readme = "# 127.0.0.1 小程序数据接口一键下载包\n\nBASE_URL = `http://127.0.0.1`\n\n本压缩包按后台「小程序数据」下的 4 个功能分类分别整理为子目录：\n\n- `01_接口清单生成/`：自定义数据表接口清单、每张表的 JSON 与 Excel 可直接打开的 CSV、api.js 与接口文档。\n- `02_静态JSON/`：后台「静态 JSON」栏目上传/转换生成的全部静态 JSON 文件与地址清单。\n- `03_图片素材/`：已落库图片原文件（`uploads/`）及 `图片清单.json/csv` 和公网直链。\n- `04_意见反馈/`：意见反馈配置、反馈记录备份（JSON/CSV）及公开提交/查询接口说明。\n\n## 接入速记\n1. 前端 `BASE_URL` 统一只填 `http://127.0.0.1`。\n2. 自定义数据表接口：`http://127.0.0.1/api/{接口编码}`（参数 `page/limit/category/item/keyword`，返回 `data.rows`）。\n3. 图片：`http://127.0.0.1/uploads/xxx.jpg`；静态 JSON：`http://127.0.0.1/data/{表名}.json`（原样返回）。\n";
        $files['README.md'] = $readme;
    }
    return array($files, $summary);
}

function j6f_ct_csv_line($vals) {
    $out = array();
    foreach ($vals as $v) {
        $s = str_replace('"', '""', (string)$v);
        if (preg_match('/[",\r\n]/', $s) || $s === '') $s = '"' . $s . '"';
        $out[] = $s;
    }
    return implode(',', $out) . "\r\n";
}

function j6f_ct_bundle_download($db) {
    $cat = j6f_q('cat', 'all');
    if (!in_array($cat, array('all', 'tables', 'static', 'images', 'feedback'), true)) err('未知下载分类');
    list($files, $summary) = j6f_ct_bundle_build($db, $cat, j6f_current_owner());
    if (!count($files)) err('该分类暂无可下载内容');
    $zip = j6f_zip_store($files);
    $names = array(
        'all' => 'j6f-全部接口一键下载.zip',
        'tables' => 'j6f-接口清单生成.zip',
        'static' => 'j6f-静态JSON.zip',
        'images' => 'j6f-图片素材.zip',
        'feedback' => 'j6f-意见反馈.zip'
    );
    j6f_ct_send_binary($zip, 'application/zip', $names[$cat]);
}
