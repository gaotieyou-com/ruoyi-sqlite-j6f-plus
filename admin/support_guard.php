<?php
/**
 * 开源页脚品牌署名保护模块（B 档：后端下发 + 完整性指纹 + 下载软联动）
 * 说明：仅保护门户页脚「技术支持」标签链接；其他友情链接与相邻普通链接不做保护，可自由修改。
 * 完全本地离线校验，不发起任何外部网络请求，不影响内网 / 私有化部署与正常浏览。
 */
if (!defined('J6F_SG_CORE_HASH')) {
    define('J6F_SG_CORE_HASH', '07988c1b41eb2f35b541aa0756d2543d482c7f59d46cf1c176b0b92e40027824');
}

function j6f_sg_norm_code($s) {
    $s = str_replace(array("\r\n", "\r"), "\n", (string)$s);
    return trim($s);
}

function j6f_sg_expected_label() { return '技术支持'; }
function j6f_sg_expected_url() { return 'https://j6f.cn/'; }
function j6f_sg_key_part($idx) {
    $parts = array('J6F_SG_BRAND_', '2026_V1_', '9f3d27c8a4e1');
    if ($idx === 0) return $parts[0];
    if ($idx === 1) return $parts[1];
    return $parts[2];
}

function j6f_sg_calc_sig($t, $u) {
    $k = j6f_sg_key_part(0) . j6f_sg_key_part(1) . j6f_sg_key_part(2);
    return hash('sha256', $k . '|j6f_sg_v1|' . $t . '|' . $u);
}

function j6f_sg_public_payload() {
    $t = j6f_sg_expected_label();
    $u = j6f_sg_expected_url();
    return array('t' => $t, 'u' => $u, 's' => j6f_sg_calc_sig($t, $u));
}

function j6f_sg_check() {
    static $done = false, $cache = null;
    if ($done) return $cache;
    $done = true;
    $bad = function ($code, $msg) use (&$cache) {
        $cache = array('ok' => false, 'code' => $code, 'msg' => $msg);
        return $cache;
    };
    $suffixTip = ' 开源版请保留页脚「技术支持」品牌链接后使用一键打包/下载；如需去除署名请联系作者获取授权。';
    /* 1. 后端下发载荷自洽校验（防后端生成函数被单独篡改） */
    $p = j6f_sg_public_payload();
    if (!is_array($p) || $p['t'] !== '技术支持' || $p['u'] !== 'https://j6f.cn/' || $p['s'] !== j6f_sg_calc_sig($p['t'], $p['u'])) {
        return $bad('payload_invalid', '开源品牌标识参数校验未通过。' . $suffixTip);
    }
    /* 2. 定位门户 index.html（站点根目录或 admin 目录两种部署方式均支持） */
    $cands = array(dirname(__DIR__) . '/index.html', __DIR__ . '/index.html');
    $file = '';
    foreach ($cands as $c) { if (is_file($c)) { $file = $c; break; } }
    if ($file === '') {
        return $bad('portal_missing', '未找到包含品牌页脚的门户首页 index.html。' . $suffixTip);
    }
    $html = @file_get_contents($file);
    if ($html === false || $html === '') {
        return $bad('portal_unreadable', '门户首页 index.html 暂时无法读取。' . $suffixTip);
    }
    /* 3. 核心保护脚本块完整性哈希（忽略 CRLF/LF 换行差异，兼容 Windows/Linux 与 Git autocrlf） */
    if (!preg_match('~<script[^>]*\bid=["\']j6f-sg-core["\'][^>]*>([\s\S]*?)</script>~i', $html, $m)) {
        return $bad('core_missing', '页脚品牌保护脚本已被移除。' . $suffixTip);
    }
    $h = hash('sha256', j6f_sg_norm_code($m[1]));
    if (!hash_equals(J6F_SG_CORE_HASH, $h)) {
        return $bad('core_modified', '页脚品牌保护脚本内容被修改或指纹不匹配。' . $suffixTip);
    }
    /* 4. 页脚挂载槽位存在性（只校验受保护标签挂载点；其余友情链接随便改不影响） */
    if (!preg_match('~<footer\b[^>]*>([\s\S]*?)</footer>~i', $html, $fm)
        || !preg_match('~id=["\']sgSlot9f2a["\']~i', $fm[1])) {
        return $bad('slot_missing', '页脚品牌链接挂载位置已被移除。' . $suffixTip);
    }
    $cache = array('ok' => true, 'code' => 'ok', 'msg' => 'ok');
    return $cache;
}

function j6f_sg_guard_download_or_err($db) {
    $st = j6f_sg_check();
    if (!$st['ok']) {
        err($st['msg'], 403);
    }
    return true;
}
