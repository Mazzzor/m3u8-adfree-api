<?php
/**
 * 后台公共库：会话、鉴权、配置读写、缓存扫描、统计。
 * 依赖上一级 config.php（复用全部函数与 $CONFIG）。
 */
require_once dirname(__DIR__) . '/config.php';
require_once dirname(__DIR__) . '/db.php';

/* ---------------- 会话 ---------------- */

const ADM_SESSION_TTL = 1800;   // 30 分钟无操作自动退出

if (session_status() !== PHP_SESSION_ACTIVE && !headers_sent()) {
    @ini_set('session.use_strict_mode', '1');
    @ini_set('session.use_only_cookies', '1');
    @ini_set('session.cookie_httponly', '1');
    @ini_set('session.cookie_samesite', 'Strict');
    if (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] === 'on') {
        @ini_set('session.cookie_secure', '1');
    }
    session_name('M3U8ADM');
    @session_start();
}
// CLI 或已输出内容时没有会话：给个空数组，避免后续函数报警告
if (!isset($_SESSION) || !is_array($_SESSION)) {
    $_SESSION = [];
}

function adm_session_ttl()
{
    $t = (int)(cfg('admin')['session_ttl'] ?? ADM_SESSION_TTL);
    return $t > 0 ? $t : ADM_SESSION_TTL;
}

function adm_user()
{
    if (empty($_SESSION['u'])) return null;
    $last = (int)($_SESSION['last'] ?? 0);
    if ($last > 0 && time() - $last > adm_session_ttl()) {
        adm_logout();
        return null;
    }
    $_SESSION['last'] = time();
    return (string)$_SESSION['u'];
}

function adm_login($user, $hash)
{
    session_regenerate_id(true);
    $_SESSION['u']    = $user;
    $_SESSION['last'] = time();
    $_SESSION['csrf'] = bin2hex(random_bytes(16));
}

function adm_logout()
{
    $_SESSION = [];
    if (ini_get('session.use_cookies')) {
        $p = session_get_cookie_params();
        setcookie(session_name(), '', time() - 42000, $p['path'], $p['domain'], (bool)$p['secure'], (bool)$p['httponly']);
    }
    @session_destroy();
}

// 未登录：页面跳登录，接口返 401
function adm_guard($json = false)
{
    if (adm_user() !== null) return;
    if ($json) {
        http_response_code(401);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['ok' => false, 'msg' => '未登录或会话已过期'], JSON_UNESCAPED_UNICODE);
        exit;
    }
    header('Location: login.php');
    exit;
}

/* ---------------- CSRF ---------------- */

function adm_csrf()
{
    if (empty($_SESSION['csrf'])) $_SESSION['csrf'] = bin2hex(random_bytes(16));
    return $_SESSION['csrf'];
}

function adm_csrf_ok()
{
    $t = $_POST['_csrf'] ?? ($_SERVER['HTTP_X_CSRF_TOKEN'] ?? '');
    return is_string($t) && !empty($_SESSION['csrf']) && hash_equals($_SESSION['csrf'], $t);
}

/* ---------------- 账号 ---------------- */

function adm_install_lock_path()
{
    // 跟随 data_dir：与 db.config.php / secrets.php / m3u8.db 同目录，避免默认部署时路径分裂。
    // 生产环境 config.local.php 把 data_dir 指向 m3u8api-data，结果不变。
    return data_dir() . '/.cache/install.lock';
}

// 是否已完成首次安装：有安装锁，或（兼容旧部署）已有文件账号
function adm_installed()
{
    if (is_file(adm_install_lock_path())) return true;
    $s = adm_secrets();
    return !empty($s['user']) && !empty($s['pass']);
}

function adm_secrets()
{
    // 数据库优先
    if (db_ok()) {
        $row = db_one('SELECT username, pass_hash FROM admins ORDER BY id ASC LIMIT 1');
        if ($row && !empty($row['pass_hash'])) {
            return ['user' => (string)$row['username'], 'pass' => (string)$row['pass_hash']];
        }
    }
    // 文件回退：新路径（数据目录 .cache/）优先，兼容旧路径（admin/secrets.php）
    foreach ([adm_secrets_path(), __DIR__ . '/secrets.php'] as $f) {
        if (!is_file($f)) continue;
        $a = @include $f;
        if (is_array($a) && !empty($a['user'])) return $a;
    }
    return [];
}

function adm_secrets_path()
{
    // 账号配置含密码散列，放数据目录 .cache/（nginx 已挡 404，且 PHP 可写）。
    // admin/ 目录在线上属主 root、PHP 以 www 运行不可写，不能作为写入目标。
    return data_dir() . '/.cache/secrets.php';
}

function adm_secrets_write(array $s)
{
    $code  = "<?php\n// 后台账号（password_hash 散列），由后台生成，可直接改但改了要保证返回数组\n";
    $code .= "if (!defined('M3U8_API')) { http_response_code(404); exit; }\n";
    $code .= "return " . var_export($s, true) . ";\n";
    return adm_write_atomic(adm_secrets_path(), $code);
}

// 把管理员账号写入数据库（安装向导用）。覆盖同名账号，保留其余账号。
function adm_secrets_db_write($user, $hash)
{
    if (!db_ok()) return false;
    $row = db_one('SELECT id FROM admins WHERE username = ?', [$user]);
    if ($row) {
        return db_exec('UPDATE admins SET pass_hash = ? WHERE username = ?', [$hash, $user]);
    }
    return db_exec('INSERT INTO admins (username, pass_hash, created_at) VALUES (?,?,?)', [$user, $hash, time()]);
}

// 登录失败计数：同一 IP 连续 5 次失败锁 15 分钟
function adm_lock_file()
{
    return log_dir() . '/login-lock.json';
}

function adm_lock_read()
{
    $f = adm_lock_file();
    if (!is_file($f)) return [];
    $a = json_decode((string)@file_get_contents($f), true);
    return is_array($a) ? $a : [];
}

function adm_lock_write(array $a)
{
    @file_put_contents(adm_lock_file(), json_encode($a, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT), LOCK_EX);
}

function adm_lock_state($ip)
{
    $a = adm_lock_read();
    $r = $a[$ip] ?? null;
    if (!$r) return ['fails' => 0, 'until' => 0];
    return ['fails' => (int)($r['fails'] ?? 0), 'until' => (int)($r['until'] ?? 0)];
}

function adm_lock_fail($ip)
{
    $a = adm_lock_read();
    $r = $a[$ip] ?? ['fails' => 0, 'until' => 0];
    $r['fails'] = (int)$r['fails'] + 1;
    $r['last']  = time();
    if ($r['fails'] >= 5) {
        $r['until'] = time() + 900;
        $r['fails'] = 0;
    }
    $a[$ip] = $r;
    adm_lock_write($a);
    return $r;
}

function adm_lock_clear($ip)
{
    $a = adm_lock_read();
    unset($a[$ip]);
    adm_lock_write($a);
}

/* ---------------- 通用工具 ---------------- */

function adm_h($v)
{
    return htmlspecialchars((string)$v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function adm_size($n)
{
    $n = (float)$n;
    $u = ['B', 'KB', 'MB', 'GB', 'TB'];
    $i = 0;
    while ($n >= 1024 && $i < 4) { $n /= 1024; $i++; }
    return ($i === 0 ? (string)(int)$n : number_format($n, $i > 1 ? 2 : 1)) . ' ' . $u[$i];
}

function adm_ago($ts)
{
    $d = time() - (int)$ts;
    if ($d < 0) return '刚刚';
    if ($d < 60) return $d . ' 秒前';
    if ($d < 3600) return floor($d / 60) . ' 分钟前';
    if ($d < 86400) return floor($d / 3600) . ' 小时前';
    return floor($d / 86400) . ' 天前';
}

function adm_dt($ts)
{
    return $ts ? date('Y-m-d H:i:s', (int)$ts) : '-';
}

// 原子写文件，失败自动保留原文件
function adm_write_atomic($path, $content)
{
    $dir = dirname($path);
    if (!is_dir($dir)) @mkdir($dir, 0755, true);
    $tmp = $path . '.tmp' . getmypid();
    if (@file_put_contents($tmp, $content) === false) return false;
    if (is_file($path)) @copy($path, $path . '.bak');
    if (!@rename($tmp, $path)) {
        @unlink($path);
        if (!@rename($tmp, $path)) { @unlink($tmp); return false; }
    }
    @chmod($path, 0640);
    return true;
}

function adm_redirect($to)
{
    header('Location: ' . $to);
    exit;
}

// 一次性提示
function adm_flash($msg, $type = 'ok')
{
    $_SESSION['flash'] = ['msg' => $msg, 'type' => $type];
}

function adm_flash_take()
{
    if (empty($_SESSION['flash'])) return null;
    $f = $_SESSION['flash'];
    unset($_SESSION['flash']);
    return $f;
}

/* ---------------- 配置覆盖（config.local.php） ---------------- */

function adm_local_path()
{
    return dirname(__DIR__) . '/config.local.php';
}

// 当前生效配置里「可编辑字段」的默认值（从 config.php 的默认数组取，不受覆盖影响）
function adm_defaults()
{
    static $d = null;
    if ($d !== null) return $d;
    $d = [
        'cache_ttl'            => 1800,
        'cache_gc_chance'      => 50,
        'block_private_hosts'  => true,
        'sources'              => ['LZ' => ['lz-', 'cdnlz', 'lzcdn'], 'Ff' => ['ffzy', 'play'], 'Bf' => ['cdnbf', 'bbffcdn', 'bbffvip']],
        'ff_ad'                => ['legacy_regex' => true, 'segment' => true, 'min_segments' => 4, 'max_segments' => 6, 'min_duration' => 15.0, 'max_duration' => 25.0],
        'bg_ad'                => ['tidy' => true, 'tidy_min_segs' => 10, 'tidy_min_ratio' => 0.85, 'tidy_min_cont' => 0.90,
                                   'numeric' => true, 'auto_sniff' => true,
                                   'ad_paths' => ['adjump', '/ad/', '/ads/', '/adv/']],
        'redis_on'             => false,
        'redis'                => ['host' => '127.0.0.1', 'port' => 6379, 'pass' => '', 'limit' => 10, 'time' => 30],
        'proxy'                => ['domin' => '', 'Py' => 3, 'Pr' => 1, 'Ptime' => 300],
        'request'              => ['ip' => '', 'ref' => '', 'ua' => '', 'cookie' => '', 'timeout' => 8, 'connect_timeout' => 5],
        'admin'                => ['access_log' => true, 'log_keep_days' => 7, 'session_ttl' => 1800, 'error_log_lines' => 10000],
    ];
    return $d;
}

// 可编辑项 -> 是否与默认值不同（用于在页面上标「已改」）
function adm_is_overridden($path, $cur)
{
    $d = adm_defaults();
    $ref = $d;
    foreach (explode('.', $path) as $seg) {
        if (!is_array($ref) || !array_key_exists($seg, $ref)) return false;
        $ref = $ref[$seg];
    }
    return $ref != $cur;
}

/**
 * 保存覆盖配置。只允许白名单字段，做类型与范围校验。
 * 返回 [ok(bool), errors(array)]
 */
function adm_save_config(array $in)
{
    $d = adm_defaults();
    $e = [];

    $int = function ($v, $min, $max, $name, &$e) {
        $v = trim((string)$v);
        if ($v === '' || !preg_match('/^-?\d+$/', $v)) { $e[] = $name . ' 必须是整数'; return 0; }
        $v = (int)$v;
        if ($v < $min || $v > $max) { $e[] = $name . " 必须在 $min ~ $max 之间"; return $min; }
        return $v;
    };
    $float = function ($v, $min, $max, $name, &$e) {
        $v = trim((string)$v);
        if ($v === '' || !is_numeric($v)) { $e[] = $name . ' 必须是数字'; return (float)$min; }
        $v = (float)$v;
        if ($v < $min || $v > $max) { $e[] = $name . " 必须在 $min ~ $max 之间"; return (float)$min; }
        return $v;
    };
    $str = function ($v, $max, $name, &$e) {
        $v = (string)$v;
        if (mb_strlen($v) > $max) { $e[] = $name . " 长度不能超过 $max"; return mb_substr($v, 0, $max); }
        return $v;
    };

    $ov = [];
    $ov['cache_ttl']           = $int($in['cache_ttl'] ?? '', 0, 86400, '缓存有效期', $e);
    $ov['cache_gc_chance']     = $int($in['cache_gc_chance'] ?? '', 0, 10000, '清理概率', $e);
    $ov['block_private_hosts'] = !empty($in['block_private_hosts']);

    // 资源站特征码：每行 "LZ: lz-,cdnlz"
    $sources = [];
    foreach (preg_split('/\r?\n/', (string)($in['sources'] ?? '')) as $line) {
        $line = trim($line);
        if ($line === '') continue;
        if (strpos($line, ':') === false && strpos($line, '：') === false) { $e[] = '特征码行格式应为 "代号: a,b,c"：' . $line; continue; }
        $line = str_replace('：', ':', $line);
        [$code, $codes] = explode(':', $line, 2);
        $code = trim($code);
        if (!preg_match('/^[A-Za-z0-9_]{1,16}$/', $code)) { $e[] = '特征码代号只能字母数字下划线：' . $code; continue; }
        $list = [];
        foreach (explode(',', $codes) as $c) {
            $c = trim($c);
            if ($c !== '') $list[] = $c;
        }
        if (!$list) { $e[] = '特征码代号 ' . $code . ' 没有填特征串'; continue; }
        $sources[$code] = array_values(array_unique($list));
    }
    if (!$sources) { $e[] = '资源站特征码不能全部为空'; $sources = $d['sources']; }
    $ov['sources'] = $sources;

    $ov['ff_ad'] = [
        'legacy_regex' => !empty($in['ff_legacy_regex']),
        'segment'      => !empty($in['ff_segment']),
        'min_segments' => $int($in['ff_min_segments'] ?? '', 1, 100, '广告段分片数下限', $e),
        'max_segments' => $int($in['ff_max_segments'] ?? '', 1, 200, '广告段分片数上限', $e),
        'min_duration' => $float($in['ff_min_duration'] ?? '', 0, 3600, '广告段时长下限', $e),
        'max_duration' => $float($in['ff_max_duration'] ?? '', 0, 3600, '广告段时长上限', $e),
    ];
    if ($ov['ff_ad']['min_segments'] > $ov['ff_ad']['max_segments']) $e[] = '广告段分片数：下限不能大于上限';
    if ($ov['ff_ad']['min_duration'] > $ov['ff_ad']['max_duration']) $e[] = '广告段时长：下限不能大于上限';
    if (!$ov['ff_ad']['legacy_regex'] && !$ov['ff_ad']['segment']) $e[] = '去广告两道引擎至少开一个，否则非凡站不会去广告';

    $ov['redis_on'] = !empty($in['redis_on']);
    $ov['redis'] = [
        'host'  => $str($in['redis_host'] ?? '127.0.0.1', 128, 'Redis 主机', $e),
        'port'  => $int($in['redis_port'] ?? '', 1, 65535, 'Redis 端口', $e),
        'pass'  => $str($in['redis_pass'] ?? '', 256, 'Redis 密码', $e),
        'limit' => $int($in['redis_limit'] ?? '', 1, 1000000, '限流次数', $e),
        'time'  => $int($in['redis_time'] ?? '', 1, 86400, '限流窗口', $e),
    ];

    $ov['proxy'] = [
        'domin' => $str($in['proxy_domin'] ?? '', 512, '代理接口地址', $e),
        'Py'    => $int($in['proxy_py'] ?? '', 0, 50, '代理重试次数', $e),
        'Pr'    => (int)!empty($in['proxy_pr']),
        'Ptime' => $int($in['proxy_ptime'] ?? '', 0, 86400, '代理缓存时长', $e),
    ];

    $ov['request'] = [
        'ip'              => $str($in['req_ip'] ?? '', 64, '伪造 IP', $e),
        'ref'             => $str($in['req_ref'] ?? '', 512, 'Referer', $e),
        'ua'              => $str($in['req_ua'] ?? '', 512, 'User-Agent', $e),
        'cookie'          => $str($in['req_cookie'] ?? '', 2048, 'Cookie', $e),
        'timeout'         => $int($in['req_timeout'] ?? '', 1, 300, '请求超时', $e),
        'connect_timeout' => $int($in['req_connect_timeout'] ?? '', 1, 300, '连接超时', $e),
    ];

    // bg_ad（量子/暴风）
    $adPathsRaw = trim((string)($in['bg_ad_paths'] ?? ''));
    $adPaths = [];
    if ($adPathsRaw !== '') {
        foreach (preg_split('/[\r\n,]+/', $adPathsRaw) as $p) {
            $p = trim($p);
            if ($p !== '') $adPaths[] = $p;
        }
    }
    if (empty($adPaths)) $adPaths = ['adjump', '/ad/', '/ads/', '/adv/'];

    $ov['bg_ad'] = [
        'tidy'           => !empty($in['bg_tidy']),
        // 字段缺失（旧页面/接口调用）时用默认值，只有「存在但为空」才算用户清空 → 报错
        'tidy_min_segs'  => $int($in['bg_tidy_min_segs'] ?? '10', 3, 1000, '簇最小分片数', $e),
        'tidy_min_ratio' => (float)$int($in['bg_tidy_min_ratio'] ?? '85', 50, 100, '主簇占比下限(%)', $e) / 100.0,
        'tidy_min_cont'  => (float)$int($in['bg_tidy_min_cont'] ?? '90', 50, 100, '编号连续率下限(%)', $e) / 100.0,
        'numeric'        => !empty($in['bg_numeric']),
        'auto_sniff'     => !empty($in['bg_auto_sniff']),
        'ad_paths'       => $adPaths,
    ];

    $ov['admin'] = [
        'access_log'      => !empty($in['adm_access_log']),
        'log_keep_days'   => $int($in['adm_log_keep_days'] ?? '', 1, 365, '日志保留天数', $e),
        'session_ttl'     => $int($in['adm_session_ttl'] ?? '', 60, 86400, '会话有效期', $e),
        'error_log_lines' => $int($in['adm_error_log_lines'] ?? '', 100, 200000, '错误日志行数', $e),
    ];

    if ($e) return [false, $e];

    // 保留已有的「非表单字段」覆盖项（如 data_dir / meta_dir / log_dir），
    // 否则后台点一次保存就会把服务器上挪出站点根的路径冲掉，日志又暴露到 web 下。
    $existing = [];
    if (is_file(adm_local_path())) {
        $tmp = include adm_local_path();
        if (is_array($tmp)) $existing = $tmp;
    }
    $merged = $existing ? cfg_merge($existing, $ov) : $ov;

    $code  = "<?php\n// 由后台「配置管理」生成；删掉本文件即恢复 config.php 里的默认值\n";
    $code .= "if (!defined('M3U8_API')) { http_response_code(404); exit; }\n";
    $code .= "return " . var_export($merged, true) . ";\n";
    if (!adm_write_atomic(adm_local_path(), $code)) {
        return [false, ['写入 config.local.php 失败，请检查目录写权限']];
    }
    return [true, []];
}

/* ---------------- 缓存清单 ---------------- */

function adm_cache_rows()
{
    $rows = [];
    $ttl  = (int)cfg('cache_ttl');
    // 统一目录 + 历史 LZ/Ff/Bf 目录都扫，保证升级前的旧缓存看得见、删得掉
    foreach (cache_scan_dirs() as $dir) {
        $files = glob($dir . '/*.m3u8') ?: [];
        foreach ($files as $f) {
            $md5  = basename($f, '.m3u8');
            if (!preg_match('/^[a-f0-9]{32}$/i', $md5)) continue;
            $meta = meta_read($md5);
            $mt   = (int)@filemtime($f);
            $age  = time() - $mt;
            $rows[] = [
                'md5'      => $md5,
                'source'   => '统一引擎',   // 对外只有一个引擎，不再显示 Bf/LZ/Ff
                'size'     => (int)@filesize($f),
                'mtime'    => $mt,
                'age'      => $age,
                'ttl_left' => $ttl > 0 ? max(0, $ttl - $age) : -1,
                'expired'  => $ttl > 0 && $age >= $ttl,
                'url'      => (string)($meta['url'] ?? ''),
            ];
        }
    }
    // 同一 md5 可能同时留在统一目录和旧目录，只保留一份（统一目录优先）
    $seen = [];
    $rows = array_values(array_filter($rows, function ($r) use (&$seen) {
        if (isset($seen[$r['md5']])) return false;
        $seen[$r['md5']] = true;
        return true;
    }));
    usort($rows, function ($a, $b) { return $b['mtime'] <=> $a['mtime']; });
    return $rows;
}

function adm_cache_summary(array $rows = null)
{
    if ($rows === null) $rows = adm_cache_rows();
    $sum = ['count' => count($rows), 'size' => 0, 'expired' => 0, 'no_meta' => 0, 'by_source' => []];
    foreach ($rows as $r) {
        $sum['size'] += $r['size'];
        if ($r['expired']) $sum['expired']++;
        if ($r['url'] === '') $sum['no_meta']++;
        $s = $r['source'];
        if (!isset($sum['by_source'][$s])) $sum['by_source'][$s] = ['count' => 0, 'size' => 0];
        $sum['by_source'][$s]['count']++;
        $sum['by_source'][$s]['size'] += $r['size'];
    }
    return $sum;
}

// 清空所有缓存文件（统一目录 + 历史资源站目录都清，保留目录结构与 .meta 本身）
function adm_cache_clear()
{
    $n = 0;
    foreach (cache_scan_dirs() as $dir) {
        foreach (glob($dir . '/*.m3u8') ?: [] as $f) {
            if (@unlink($f)) $n++;
        }
    }
    gc_meta(true);
    return $n;
}

/* ---------------- 统计 ---------------- */

function adm_stats_from_db($days)
{
    // 拉明细行在 PHP 聚合，逻辑与文件日志完全一致（避免复杂 SQL 聚合失真）。
    // 只取近 N 天，最多 5 万条，后台页面并非 API 主链路，性能可接受。
    $rows = db_all(
        'SELECT day, hit, code, source, ip, ms FROM access_log WHERE day >= ? ORDER BY id DESC LIMIT 50000',
        [date('Y-m-d', strtotime('-' . ($days - 1) . ' days'))]
    );
    if (!$rows) return null;
    $out = [
        'days' => [], 'total' => 0, 'hit' => 0, 'errors' => 0,
        'codes' => [], 'ips' => [], 'sources' => [], 'ms_sum' => 0,
    ];
    $map = [];
    for ($i = $days - 1; $i >= 0; $i--) {
        $d = date('Y-m-d', strtotime('-' . $i . ' days'));
        $map[$d] = ['date' => $d, 'total' => 0, 'hit' => 0, 'errors' => 0];
    }
    foreach ($rows as $r) {
        $d = (string)$r['day'];
        if (!isset($map[$d])) continue;
        $row = &$map[$d];
        $row['total']++;
        $hit  = (int)$r['hit'];
        $code = (int)$r['code'];
        if ($hit) { $row['hit']++; $out['hit']++; }
        if ($code !== 200) { $row['errors']++; $out['errors']++; }
        $out['codes'][(string)$code] = ($out['codes'][(string)$code] ?? 0) + 1;
        $ip = (string)$r['ip'];
        if ($ip !== '' && $ip !== 'unknown') $out['ips'][$ip] = ($out['ips'][$ip] ?? 0) + 1;
        $s = (string)$r['source'];
        if ($s !== '') $out['sources'][$s] = ($out['sources'][$s] ?? 0) + 1;
        $out['ms_sum'] += (int)$r['ms'];
        $out['total']++;
        unset($row);
    }
    $out['days'] = array_values($map);
    arsort($out['ips']);
    arsort($out['sources']);
    $out['ips']     = array_slice($out['ips'], 0, 10, true);
    $out['hit_rate'] = $out['total'] > 0 ? $out['hit'] / $out['total'] : 0;
    $out['avg_ms']   = $out['total'] > 0 ? (int)round($out['ms_sum'] / $out['total']) : 0;
    return $out;
}

function adm_stats($days = 7)
{
    $days = max(1, min(90, (int)$days));
    // 数据库有数据时优先用 DB，否则回退文件日志
    if (db_ok()) {
        $s = adm_stats_from_db($days);
        if ($s !== null) return $s;
    }
    $out = [
        'days'    => [],
        'total'   => 0,
        'hit'     => 0,
        'errors'  => 0,
        'codes'   => [],
        'ips'     => [],
        'sources' => [],
        'ms_sum'  => 0,
    ];
    for ($i = $days - 1; $i >= 0; $i--) {
        $d = date('Y-m-d', strtotime('-' . $i . ' days'));
        $f = log_dir() . '/access-' . $d . '.log';
        $row = ['date' => $d, 'total' => 0, 'hit' => 0, 'errors' => 0];
        if (is_file($f)) {
            $fh = @fopen($f, 'r');
            if ($fh) {
                while (($line = fgets($fh)) !== false) {
                    $j = json_decode(trim($line), true);
                    if (!is_array($j)) continue;
                    $row['total']++;
                    if (!empty($j['hit'])) $row['hit']++;
                    $code = (int)($j['code'] ?? 0);
                    if ($code !== 200) $row['errors']++;
                    $out['codes'][(string)$code] = ($out['codes'][(string)$code] ?? 0) + 1;
                    $ip = (string)($j['ip'] ?? '');
                    if ($ip !== '' && $ip !== 'unknown') $out['ips'][$ip] = ($out['ips'][$ip] ?? 0) + 1;
                    $s = (string)($j['source'] ?? '');
                    if ($s !== '') $out['sources'][$s] = ($out['sources'][$s] ?? 0) + 1;
                    $out['ms_sum'] += (int)($j['ms'] ?? 0);
                }
                fclose($fh);
            }
        }
        $out['total']  += $row['total'];
        $out['hit']    += $row['hit'];
        $out['errors'] += $row['errors'];
        $out['days'][]  = $row;
    }
    arsort($out['ips']);
    arsort($out['sources']);
    $out['ips']     = array_slice($out['ips'], 0, 10, true);
    $out['hit_rate'] = $out['total'] > 0 ? $out['hit'] / $out['total'] : 0;
    $out['avg_ms']   = $out['total'] > 0 ? (int)round($out['ms_sum'] / $out['total']) : 0;
    return $out;
}

// 读某天的访问日志（倒序，分页）
function adm_log_entries($date, $page = 1, $per = 50)
{
    $f = log_dir() . '/access-' . preg_replace('/[^0-9-]/', '', $date) . '.log';
    if (!is_file($f)) return ['rows' => [], 'total' => 0, 'pages' => 0, 'page' => 1];
    $lines = @file($f, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [];
    $lines = array_reverse($lines);
    $total = count($lines);
    $pages = (int)ceil($total / $per);
    $page  = max(1, min($page, max(1, $pages)));
    $slice = array_slice($lines, ($page - 1) * $per, $per);
    $rows  = [];
    foreach ($slice as $l) {
        $j = json_decode($l, true);
        if (is_array($j)) $rows[] = $j;
    }
    return ['rows' => $rows, 'total' => $total, 'pages' => $pages, 'page' => $page];
}

function adm_access_files()
{
    $out = [];
    foreach (glob(log_dir() . '/access-*.log') ?: [] as $f) {
        if (preg_match('/access-(\d{4}-\d{2}-\d{2})\.log$/', $f, $m)) {
            $out[] = ['date' => $m[1], 'size' => (int)@filesize($f)];
        }
    }
    usort($out, function ($a, $b) { return strcmp($b['date'], $a['date']); });
    return $out;
}

// 错误日志尾部（debug.log）
function adm_error_tail($lines = 100)
{
    $f = dirname(__DIR__) . '/debug.log';
    if (!is_file($f)) return [];
    $arr = @file($f, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [];
    return array_slice($arr, -max(1, (int)$lines));
}

/* ---------------- 页面框架 ---------------- */

function adm_page_start($title, $active)
{
    $u = adm_user();
    $nav = [
        'index'  => ['index.php', '总览'],
        'cache'  => ['cache.php', '缓存管理'],
        'config' => ['config.php', '配置管理'],
        'test'   => ['test.php', '在线解析'],
        'sites'  => ['sites.php', '支持站点'],
        'logs'   => ['logs.php', '日志统计'],
        'install'=> ['install.php', '安装向导'],
    ];
    $flash = adm_flash_take();
    echo '<!DOCTYPE html><html lang="zh-CN"><head><meta charset="utf-8">';
    echo '<meta name="viewport" content="width=device-width,initial-scale=1">';
    echo '<title>' . adm_h($title) . ' · m3u8 去广告后台</title>';
    echo '<link rel="stylesheet" href="assets/style.css?v=1">';
    echo '</head><body>';
    echo '<div class="layout">';
    echo '<aside class="side">';
    echo '<div class="brand"><b>m3u8</b><span>去广告后台</span></div>';
    echo '<nav>';
    foreach ($nav as $k => $v) {
        $cls = $k === $active ? ' class="on"' : '';
        echo '<a href="' . $v[0] . '"' . $cls . '>' . adm_h($v[1]) . '</a>';
    }
    echo '</nav>';
    echo '<div class="side-foot">';
    echo '<div class="who">' . adm_h((string)$u) . '</div>';
    echo '<a class="logout" href="logout.php">退出</a>';
    echo '</div>';
    echo '</aside>';
    echo '<main class="main">';
    echo '<header class="top"><h1>' . adm_h($title) . '</h1></header>';
    if ($flash) {
        echo '<div class="flash ' . adm_h($flash['type']) . '">' . adm_h($flash['msg']) . '</div>';
    }
}

function adm_page_end()
{
    echo '</main></div></body></html>';
}
