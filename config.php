<?php
/**
 * m3u8 去广告 API - 公共函数库
 * 由样本还原重写：明文、无混淆、无远程更新、无过期锁。
 * 仅依赖 PHP + curl 扩展；Redis 为可选限流。
 */

define('M3U8_PLACEHOLDER', 'kkkkkkkkkkkkkkkkkkkkkkkkkkkkkkkk');
// 供 config.local.php / db.config.php / secrets.php 做「禁止直接访问」判断
define('M3U8_API', true);

$CONFIG = [

    // 资源站特征码 -> 缓存子目录（照样本保留三家）
    // 说明：Ff 原来还有一条裸 'play'，已移除 —— 它会把 playlist / player / display
    // 这类常见路径片段全判成非凡，进而用错去广告引擎（实测：非凡引擎处理暴风源站广告删不掉）。
    // 非凡只认 'ffzy'；换到不带 ffzy 的域名时靠结构嗅探（见 sniff_source），不要再用泛词兜。
    'sources' => [
        'LZ' => ['lz-', 'cdnlz', 'lzcdn'],
        'Ff' => ['ffzy'],
        'Bf' => ['cdnbf', 'bbffcdn', 'bbffvip', 'fengbao', 'bfllvip', 's3.bfllvip'],
        // 西瓜资源（xgplay）：正片被切成大量 5 片/20 秒的 DISCONTINUITY 小段，
        // 通用 FfTXT 的 hitLegacy 会把正片小段当广告误删（实测删 209/359 片）。
        // 西瓜广告是「连续多个短段」合并成 4–6 片 / 15–25 秒，走专用保守函数 XgTXT。
        'Xg' => ['xgplay'],
    ],

    // 分片文件扩展名白名单。主流资源站用 .ts；部分站（实测索尼资源 v14.rstu6.com）
    // 用 .jpeg/.jpg/.png 当分片后缀（本质是 ts 数据，用来绕过 CDN 缓存/防盗链）。
    // 这里只扩大识别范围，原有 .ts 行为完全不变。
    'segment_exts' => ['ts', 'jpeg', 'jpg', 'png'],

    // 缓存写在项目目录内，不依赖 DOCUMENT_ROOT
    'cache_dir'       => __DIR__ . '/DADCache',
    'cache_ttl'       => 1800,   // 秒；过期后重新解析，0 = 永不过期
    'cache_gc_chance' => 50,     // 1/N 概率触发过期文件清理，0 = 不清理

    // 限流（默认关）
    'redis_on' => false,
    'redis'    => [
        'host' => '127.0.0.1', 'port' => 6379, 'pass' => '',
        'limit' => 10, 'time' => 30,
    ],

    // 代理 IP 接口，domin 为空则直连
    'proxy' => ['domin' => '', 'Py' => 3, 'Pr' => 1, 'Ptime' => 300],

    // 源站请求参数
    'request' => [
        'ip'             => '',
        'httpheader'     => [],
        'ref'            => '',
        'ua'             => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/120.0.0.0 Safari/537.36',
        'header'         => '',   // 非空则把响应头一起返回（一般留空）
        'fields'         => '',   // 非空则 POST
        'cookie'         => '',
        'proxy'          => '',   // 固定代理 host:port
        'proxy_userpwd'  => '',
        'timeout'         => 8,
        'connect_timeout' => 5,
    ],

    // 非凡去广告：兼容旧方案 + 按段结构化补漏（两道可单独开关）
    'ff_ad' => [
        'legacy_regex' => true,   // 旧方案：样本原有 6 条固定/通用时长正则，原样保留
        'segment'      => true,   // 新方案：按 DISCONTINUITY 分段识别随机时长广告
        'min_segments' => 4,      // 广告段 EXTINF 分片数下限
        'max_segments' => 6,      // 上限
        'min_duration' => 15.0,   // 广告段总时长下限（秒）
        'max_duration' => 25.0,   // 上限
        // 轨道2（异目录广告段）：分片数更多但整段来自与主目录不同的目录。
        // 与上面原有判据是 OR 关系，不影响非凡等 4-6 片同目录广告段的历史行为。
        'alt_dir_min_segments' => 4,     // 异目录段片数下限
        'alt_dir_max_segments' => 12,    // 上限（modujx10 这类为 9 片）
        'alt_dir_out_ratio'    => 0.8,   // 段内"不在主目录"的分片占比达到此值才判广告
        // 明文短段广告（加密分界型）：正片 AES-128 加密、广告段 METHOD=NONE 且异目录短段。
        // 与上面各道是 OR 关系；全片明文流不会触发，零误删优先。
        'plain_key_ad' => true,
    ],

    // 量子/暴风去广告：整齐簇优先 → 数字序号 → 旧前缀逻辑（逐级回退）
    'bg_ad' => [
        'tidy'          => true,    // 整齐簇引擎（最通用，覆盖任意「整齐正片 + 乱入广告」）
        'tidy_min_segs' => 10,      // 分片少于这个数不判定（样本太小不可靠）
        'tidy_min_ratio'=> 0.85,    // 主簇占比下限
        'tidy_min_cont' => 0.90,    // 主簇编号连续率下限
        'numeric'   => true,        // 启用纯数字序号识别（正片目录投票 + 正则匹配）
        'auto_sniff'=> true,        // 未知域名按结构嗅探，选择内部去广告策略（结果写学习表）
        'ad_paths'  => ['adjump', '/ad/', '/ads/', '/adv/'], // 广告路径黑名单
        // 异目录短段广告（与 FfTXT 轨道2 同构）：人工特征码命中 Bf 时 BGTXT 也能删这类广告。
        // 判据阈值复用 ff_ad 的 alt_dir_* / min_duration / max_duration，保持全站一致。
        'alt_dir_ad' => true,
        // 明文短段广告（加密分界型），与 FfTXT 共用同一套判据
        'plain_key_ad' => true,
    ],

    // 拒绝把内网/回环地址当源站，防 SSRF
    'block_private_hosts' => true,

    // 运行期私有数据（访问日志 / 缓存元数据 / 代理 IP 缓存）。
    // 生产环境务必用 config.local.php 覆盖到站点根之外，否则 nginx 可直接下载这些文件。
    'data_dir' => __DIR__ . '/.data',

    // 缓存元数据：md5 文件名 -> 源 URL 的映射，后台搜索/统计依赖它。留空 = data_dir/meta
    'meta_dir' => '',

    // 后台与日志
    'admin' => [
        'log_dir'         => '',      // 留空 = data_dir/logs
        'access_log'      => true,    // 关掉后后台统计无数据
        'log_keep_days'   => 7,       // 访问日志保留天数
        'error_log_lines' => 10000,   // 错误日志最多保留行数
        'session_ttl'     => 1800,    // 后台会话有效期（秒）
    ],
];

/**
 * 递归合并配置：覆盖值里的「列表」（连续数字键）整体替换，不做逐项拼接，
 * 避免用户把特征码从 3 个改成 1 个后仍残留旧项。
 */
function cfg_merge(array $base, array $over)
{
    foreach ($over as $k => $v) {
        if (is_array($v) && isset($base[$k]) && is_array($base[$k])) {
            $isList = array_keys($v) === range(0, count($v) - 1);
            if ($isList && $v !== []) {
                $base[$k] = $v;
            } elseif ($isList) {
                $base[$k] = $v;
            } else {
                $base[$k] = cfg_merge($base[$k], $v);
            }
        } else {
            $base[$k] = $v;
        }
    }
    return $base;
}

// 后台写入的覆盖配置：PHP 文件直接返回数组，被直接访问也不会泄漏内容
$__cfg_local = __DIR__ . '/config.local.php';
if (is_file($__cfg_local)) {
    $__cfg_over = include $__cfg_local;
    if (is_array($__cfg_over)) {
        $CONFIG = cfg_merge($CONFIG, $__cfg_over);
    }
}
unset($__cfg_local, $__cfg_over);

function cfg($key = null, $default = null)
{
    $c = $GLOBALS['CONFIG'];
    if ($key === null) return $c;
    return array_key_exists($key, $c) ? $c[$key] : $default;
}

function json_out($arr)
{
    if (!headers_sent()) header('Content-Type: application/json; charset=utf-8');
    // 非法 UTF-8（如畸形 header 里的 ip）替换而不返回 false，避免空响应
    die(json_encode($arr, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE));
}

// 检查 Redis 扩展（仅开关打开时）
function Rs_($on)
{
    if ($on && !extension_loaded('redis')) {
        json_out(['code' => 500, 'msg' => 'php 未安装 redis 扩展插件']);
    }
}

// 当前站点根 URL
function domain()
{
    $https = (isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] === 'on')
        || (isset($_SERVER['HTTP_X_FORWARDED_PROTO']) && $_SERVER['HTTP_X_FORWARDED_PROTO'] === 'https');
    $host = $_SERVER['HTTP_HOST'] ?? ($_SERVER['SERVER_NAME'] ?? 'localhost');
    return ($https ? 'https://' : 'http://') . $host;
}

// 缓存目录对应的 URL 前缀（支持部署在站点子目录）
function cache_url_base()
{
    $d = str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? '/index.php'));
    $d = rtrim($d, '/');
    return ($d === '' || $d === '.') ? '/DADCache/' : $d . '/DADCache/';
}

/**
 * 统一缓存目录：对外只有一个入口，不再按资源站分目录存放。
 * 旧版 LZ / Ff / Bf 子目录不再写入，仅在兼容扫描 / 清理时读取。
 */
function cache_store_name()
{
    return 'all';
}

function cache_store_dir()
{
    return rtrim(str_replace('\\', '/', (string)cfg('cache_dir')), '/') . '/' . cache_store_name();
}

function cache_store_url_base()
{
    return rtrim(cache_url_base(), '/') . '/' . cache_store_name() . '/';
}

/**
 * 需要扫描的缓存目录 = 统一目录 + 历史遗留的资源站目录。
 * 只有第一项会被写入；其余仅用于升级后清理旧缓存，保证后台看得见、删得掉。
 */
function cache_scan_dirs()
{
    $dirs = [cache_store_dir()];
    $root = rtrim(str_replace('\\', '/', (string)cfg('cache_dir')), '/');
    foreach ((array)cfg('sources') as $sub => $_) {
        $d = $root . '/' . $sub;
        if (is_dir($d)) $dirs[] = $d;
    }
    return $dirs;
}

// 按 md5 找到缓存文件（含旧目录）；找不到返回空串
function cache_find_file($md5)
{
    $md5 = preg_replace('/[^a-f0-9]/i', '', (string)$md5);
    if ($md5 === '') return '';
    foreach (cache_scan_dirs() as $d) {
        $f = $d . '/' . $md5 . '.m3u8';
        if (is_file($f)) return $f;
    }
    return '';
}

function getip()
{
    foreach (['HTTP_X_FORWARDED_FOR', 'HTTP_CLIENT_IP', 'REMOTE_ADDR'] as $k) {
        if (!empty($_SERVER[$k]) && strcasecmp($_SERVER[$k], 'unknown') !== 0) {
            $v = $_SERVER[$k];
            if (strpos($v, ',') !== false) $v = trim(explode(',', $v)[0]);
            return $v;
        }
    }
    return 'unknown';
}

// 生成随机国内 IP，用于 X-FORWARDED-FOR 伪装
function rand_ip()
{
    $ranges = [
        [607649792, 608174079],
        [1038614528, 1039007743],
        [1783627776, 1784676351],
        [2035023872, 2035154943],
        [2078801920, 2079064063],
        [-1950089216, -1948778497],
        [-1425539072, -1425014785],
        [-1236271104, -1235419137],
        [-770113536, -768606209],
        [-569376768, -564133889],
    ];
    $r = $ranges[mt_rand(0, count($ranges) - 1)];
    return long2ip(mt_rand($r[0], $r[1]));
}

function is_exist($str, $keys)
{
    foreach ($keys as $v) {
        if ($v !== '' && strpos($str, $v) !== false) return true;
    }
    return false;
}

/* ---------------- 分片识别（.ts 及伪装的 .jpeg/.jpg/.png） ---------------- */

// 允许的分片扩展名（小写，去掉可能配置的点号）
function segment_exts()
{
    $e = cfg('segment_exts');
    if (!is_array($e) || !$e) $e = ['ts', 'jpeg', 'jpg', 'png'];
    $out = [];
    foreach ($e as $x) {
        $x = strtolower(ltrim((string)$x, '.'));
        if ($x !== '') $out[$x] = true;
    }
    return $out ? array_keys($out) : ['ts', 'jpeg', 'jpg', 'png'];
}

// 取一个 URL 末尾的扩展名（去 query/fragment），无扩展名返回 ''
function segment_ext_of($url)
{
    $clean = (string)preg_replace('/[?#].*$/', '', (string)$url);
    $base  = basename($clean);
    $pos   = strrpos($base, '.');
    return $pos === false ? '' : strtolower(substr($base, $pos + 1));
}

// 判断一行是否分片 URL：非注释、且扩展名在白名单内（兼容原来的「含 .ts」判断）
function is_segment_line($line)
{
    $t = trim((string)$line);
    if ($t === '' || $t[0] === '#') return false;
    return in_array(segment_ext_of($t), segment_exts(), true);
}

// 统计文本里的分片行数（替代 substr_count($s, '.ts')）
function segment_count($content)
{
    $n = 0;
    foreach (explode("\n", normalize_newlines($content)) as $l) {
        if (is_segment_line($l)) $n++;
    }
    return $n;
}

// 分片文件名末尾编号（兼容 000123.ts / xxx_000123.jpeg），取不到返回 null
function segment_num($base)
{
    if (preg_match('/(\d+)\.[a-z0-9]+$/i', (string)$base, $m)
        && in_array(segment_ext_of($base), segment_exts(), true)) {
        return (int)$m[1];
    }
    return null;
}

/* ---------------------------------------------------------------
 * 资源站识别：三层，越往后越通用
 *   1) 特征码   —— 命中域名/路径片段，最快（含 re: 正则，覆盖 fengbao13/14/15 这类变体）
 *   2) 学习表   —— 之前用结构嗅探确认过的域名，直接复用，不用再嗅探
 *   3) 结构嗅探 —— 都不认识时看 playlist 长什么样（见 sniff_source）
 * 资源站换域名是常态，所以第 3 层才是兜底，不是靠不断加特征码。
 * --------------------------------------------------------------- */

function learned_path()
{
    return data_dir() . '/.cache/learned.json';
}

// 学习表：host => 资源站代号
function learned_sources($reload = false)
{
    static $cache = null;
    if ($reload) $cache = null;
    if ($cache !== null) return $cache;
    $f = learned_path();
    if (!is_file($f)) return $cache = [];
    $a = json_decode((string)@file_get_contents($f), true);
    return $cache = is_array($a) ? $a : [];
}

// 嗅探成功后记下域名，下次直接命中（失败静默，不影响主流程）
function learn_source($url, $src)
{
    $host = strtolower((string)parse_url($url, PHP_URL_HOST));
    if ($host === '' || $src === null) return false;
    $a = learned_sources();
    if (($a[$host] ?? null) === $src) return true;
    $a[$host] = $src;
    if (count($a) > 300) $a = array_slice($a, -300, null, true);
    $dir = dirname(learned_path());
    if (!is_dir($dir)) @mkdir($dir, 0755, true);
    $ok = @file_put_contents(
        learned_path(),
        json_encode($a, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT),
        LOCK_EX
    ) !== false;
    // 写完刷新静态缓存，否则同一请求内 match_source 读不到新条目
    learned_sources(true);
    return $ok;
}

// 只按人工特征码 sources 识别（不查学习表）；认不出返回 null
function match_source_rule($url)
{
    foreach ((array)cfg('sources') as $dir => $codes) {
        foreach ((array)$codes as $code) {
            $code = (string)$code;
            if ($code === '') continue;
            if (strncmp($code, 're:', 3) === 0) {
                $re = substr($code, 3);
                if ($re !== '' && @preg_match('~' . $re . '~i', $url) === 1) return $dir;
            } elseif (strpos($url, $code) !== false) {
                return $dir;
            }
        }
    }
    return null;
}

// 按 URL 特征码 / 学习表返回策略名；认不出返回 null
function match_source($url)
{
    $hit = match_source_rule($url);
    if ($hit !== null) return $hit;
    $host = strtolower((string)parse_url($url, PHP_URL_HOST));
    if ($host !== '') {
        $learned = learned_sources();
        if (isset($learned[$host]) && in_array($learned[$host], array_keys((array)cfg('sources')), true)) {
            return $learned[$host];
        }
    }
    return null;
}

/**
 * 结构嗅探：不依赖域名，只看 playlist 形态判断该用哪套去广告算法。
 * 判据保守——拿不准就返回 null（上层按原样报 404），宁可不动也不误删。
 *
 *   Bf：广告分片放在独立目录（/video/adjump/time/...）或主目录分片是纯数字序号
 *   Ff：存在 4–6 个分片的小段（非凡的固定时长广告段特征）
 */
function sniff_source($m3u8, $url = '')
{
    $c = cfg('bg_ad') ?: [];
    if (empty($c['auto_sniff'])) return null;

    $m3u8 = normalize_newlines($m3u8);
    $lines = explode("\n", $m3u8);
    $adPaths = $c['ad_paths'] ?? ['adjump', '/ad/', '/ads/', '/adv/'];

    $total = $numeric = $adHit = 0;
    $segs = [];
    $byDir = [];
    $segSizes = [];
    $segDirs = [];   // 每段的目录分布：[段号][目录] => 片数（用于异目录广告识别）
    $cur = 0;
    $curDirs = [];
    $bounds = 0;

    foreach ($lines as $ln) {
        $t = trim($ln);
        if ($t === '') continue;
        if (strpos($t, '#EXT-X-DISCONTINUITY') !== false) {
            if ($bounds > 0) { $segSizes[] = $cur; $segDirs[] = $curDirs; }   // 结束上一段
            $bounds++;
            $cur = 0;
            $curDirs = [];
            continue;
        }
        if ($t[0] === '#') {
            if (strpos($t, '#EXTINF:') === 0) $cur++;
            continue;
        }
        if (!is_segment_line($t)) continue;

        $total++;
        $clean = (string)(preg_replace('/[?#].*$/', '', $t) ?? '');
        $base  = basename($clean);
        $pos   = strrpos($clean, '/');
        $d     = $pos === false ? '' : substr($clean, 0, $pos + 1);
        $byDir[$d] = ($byDir[$d] ?? 0) + 1;
        $curDirs[$d] = ($curDirs[$d] ?? 0) + 1;
        if (preg_match('/^\d+\.[a-z0-9]+$/i', $base)
            && in_array(segment_ext_of($base), segment_exts(), true)) $numeric++;
        $segs[] = ['d' => $d, 'base' => $base];
        foreach ($adPaths as $p) {
            if ($p !== '' && stripos($t, $p) !== false) { $adHit++; break; }
        }
    }
    if ($bounds > 0) { $segSizes[] = $cur; $segDirs[] = $curDirs; }

    if ($total < 10) return null;   // 太少，不敢判断

    arsort($byDir);
    $mainDir   = (string)array_key_first($byDir);
    $mainCount = (int)reset($byDir);
    $mainRatio = $mainCount / $total;

    // 1) 有广告路径，且正片集中在主目录 → 暴风（numeric 模式）
    if ($adHit > 0 && $mainRatio >= 0.5) return 'Bf';

    // 2) 主目录几乎全是纯数字序号 → 暴风
    if ($numeric / $total >= 0.9 && $mainRatio >= 0.9) return 'Bf';

    // 3) 存在 4–6 分片的小段 → 非凡的广告段特征
    if ($bounds >= 2) {
        $small = 0;
        foreach ($segSizes as $n) {
            if ($n >= 4 && $n <= 6) { $small++; break; }
        }
        if ($small > 0) return 'Ff';
    }

    // 3b) 异目录短段：4–12 分片，且段内分片绝大多数不在主目录。
    //     例：魔都 modujx10 广告段 9 片全部来自 /20261101/... 异目录，正片在主目录。
    //     「目录不同」是硬条件 → 正片短段（在主目录）不会被误判。此路只认 FfTXT。
    $ffc = cfg('ff_ad') ?: [];
    $altMin = (int)($ffc['alt_dir_min_segments'] ?? 4);
    $altMax = (int)($ffc['alt_dir_max_segments'] ?? 12);
    $altRatio = (float)($ffc['alt_dir_out_ratio'] ?? 0.8);
    if ($bounds >= 2 && $mainDir !== '') {
        foreach ($segSizes as $idx => $n) {
            if ($n < $altMin || $n > $altMax) continue;
            $dirs = $segDirs[$idx] ?? [];
            $segTotal = array_sum($dirs);
            if ($segTotal < 1) continue;
            $out = 0;
            foreach ($dirs as $d => $cnt) if ($d !== $mainDir) $out += $cnt;
            if ($out / $segTotal >= $altRatio) return 'Ff';
        }
    }

    // 4) 主目录分片 = 共同前缀 + 连续递增数字，且存在异目录分片
    //    这是量子类站点的形态（a301760487c000000.ts…）——Bf 的 legacy 前缀逻辑能正确处理
    if ($mainRatio >= 0.9 && $mainCount >= 10) {
        $prefixes = [];
        $nums = [];
        foreach ($segs as $s) {
            if ($s['d'] !== $mainDir) continue;
            if (!preg_match('/^(.+?)(\d+)\.[a-z0-9]+$/i', $s['base'], $mm)) continue;
            if (!in_array(segment_ext_of($s['base']), segment_exts(), true)) continue;
            $prefixes[$mm[1]] = ($prefixes[$mm[1]] ?? 0) + 1;
            $nums[] = (int)$mm[2];
        }
        // 前缀高度集中（同一个前缀占比 ≥ 90%）
        if ($prefixes) {
            arsort($prefixes);
            $topPrefixCount = (int)reset($prefixes);
            $samePrefix = $topPrefixCount >= count($nums) * 0.9;
            if ($samePrefix && count($nums) >= 3) {
                sort($nums);
                $stepOk = 0;
                $steps = 0;
                for ($i = 1; $i < count($nums); $i++) {
                    $diff = $nums[$i] - $nums[$i - 1];
                    $steps++;
                    if ($diff >= 1 && $diff <= 5) $stepOk++;
                }
                // 80% 以上的步进是 1–5 的连续递增
                if ($steps > 0 && $stepOk >= $steps * 0.8) return 'Bf';
            }
        }
    }

    // 5) 兜底：没有分段 or 分段但没识别出广告段，且分片集中在主目录。
    //    一律按 Bf 处理——BGTXT 在「无广告」时只会补全路径、不删任何分片，
    //    结果与 FfTXT 等价；返回 null 反而会让这类流直接 404（实测过，属于退步）。
    //    唯一副作用：学习表会把这类域名记成 Bf，但它确实能被 BGTXT 正确处理。
    if ($mainRatio >= 0.9) return 'Bf';

    return null;
}

// 只放行 http/https 公网地址
function validate_url($url)
{
    $p = parse_url($url);
    if (!is_array($p) || empty($p['host'])) return false;
    if (!in_array(strtolower($p['scheme'] ?? ''), ['http', 'https'], true)) return false;
    if (cfg('block_private_hosts')) {
        $h = strtolower($p['host']);
        if ($h === 'localhost' || $h === '::1' || $h === '[::1]') return false;
        if (preg_match('/^127\./', $h) || preg_match('/^10\./', $h)
            || preg_match('/^192\.168\./', $h) || preg_match('/^169\.254\./', $h)
            || preg_match('/^172\.(1[6-9]|2[0-9]|3[01])\./', $h)) return false;
    }
    return true;
}

// 取 scheme://host[:port]，不破坏协议（样本用 explode 拼，等价）
function url_domain($url)
{
    $p = parse_url($url);
    $s = strtolower($p['scheme'] ?? 'http');
    $h = $p['host'] ?? '';
    $port = isset($p['port']) ? ':' . $p['port'] : '';
    return $s . '://' . $h . $port;
}

// 统一换行：CRLF 源站会让按 \n 匹配广告段的正则整体失效
function normalize_newlines($s)
{
    return str_replace(["\r\n", "\r"], "\n", (string)$s);
}

// 取 URL 所在目录前缀。样本用 dirname() 会压坏协议；纯字符串截取又会丢掉裸 host，这里用 parse_url
function url_dir($url)
{
    $clean = (string)(preg_replace('/[?#].*$/', '', (string)$url) ?? '');
    $p = parse_url($clean);
    if (!is_array($p) || empty($p['host'])) {
        $pos = strrpos($clean, '/');
        return $pos === false ? $clean . '/' : substr($clean, 0, $pos + 1);
    }
    $scheme = strtolower($p['scheme'] ?? 'http');
    $base = $scheme . '://' . $p['host'] . (isset($p['port']) ? ':' . $p['port'] : '');
    $path = $p['path'] ?? '';
    if ($path === '' || $path === '/') return $base . '/';
    $pos = strrpos($path, '/');
    return $base . ($pos === false ? '/' : substr($path, 0, $pos + 1));
}

// 相对分片/密钥地址补全
function absolute_url($line, $domain, $urldir)
{
    $line = trim(str_replace('\\', '/', $line));
    if (preg_match('#^https?://#i', $line)) return $line;
    if (substr($line, 0, 2) === '//') {
        $scheme = parse_url($urldir, PHP_URL_SCHEME) ?: 'https';
        return $scheme . ':' . $line;
    }
    if (isset($line[0]) && $line[0] === '/') return $domain . $line;
    return $urldir . $line;
}

// #EXT-X-KEY 里的相对 URI 补全
function fix_key_uri($line, $domain, $urldir)
{
    if (stripos($line, 'URI=') === false) return $line;
    $out = preg_replace_callback('/URI="([^"]+)"/i', function ($m) use ($domain, $urldir) {
        $u = $m[1];
        if (preg_match('#^https?://#i', $u) || substr($u, 0, 2) === '//') return $m[0];
        return 'URI="' . absolute_url($u, $domain, $urldir) . '"';
    }, $line);
    return is_string($out) ? $out : $line;
}

// 代理池取 IP：支持 JSON 接口 {data:[{ip,port}]} 或纯文本行
function Get_ip($url)
{
    $ch = curl_init();
    curl_setopt_array($ch, [
        CURLOPT_URL            => $url,
        CURLOPT_SSL_VERIFYPEER => false,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT        => 3,
    ]);
    $output = curl_exec($ch);
    curl_close($ch);
    if (empty($output)) return '';

    $Prip = '';
    if (strpos($output, '{') !== false) {
        $response = json_decode($output, true);
        $list = $response['data'] ?? [];
        foreach ($list as $v) {
            if (!empty($v['ip'])) $Prip = $v['ip'] . ':' . ($v['port'] ?? '');
        }
    } else {
        foreach (preg_split('/\r?\n/', $output) as $line) {
            if (trim($line) !== '') $Prip = trim($line);
        }
    }
    return $Prip;
}

// 统一的 cURL 请求
function Curl($url, $Pyip = [])
{
    $p = cfg('request');
    $ip = $p['ip'] !== '' ? $p['ip'] : rand_ip();
    $header = ['X-FORWARDED-FOR: ' . $ip, 'CLIENT-IP: ' . $ip];
    if (!empty($p['httpheader']) && is_array($p['httpheader'])) {
        $header = array_merge($header, $p['httpheader']);
    }
    $referer = $p['ref'] !== '' ? $p['ref'] : $url;
    $ua = $p['ua'] !== '' ? $p['ua'] : ($_SERVER['HTTP_USER_AGENT'] ?? 'Mozilla/5.0');
    $proxy = $p['proxy'];
    if (isset($Pyip['proxy']) && $Pyip['proxy'] !== '') $proxy = $Pyip['proxy'];

    $ch = curl_init();
    curl_setopt_array($ch, [
        CURLOPT_URL            => $url,
        CURLOPT_HTTPHEADER     => $header,
        CURLOPT_REFERER        => $referer,
        CURLOPT_USERAGENT      => $ua,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_CONNECTTIMEOUT => (int)$p['connect_timeout'],
        CURLOPT_TIMEOUT        => (int)$p['timeout'],
        CURLOPT_SSL_VERIFYPEER => false,
        CURLOPT_SSL_VERIFYHOST => false,
        CURLOPT_FOLLOWLOCATION => true,
        CURLOPT_MAXREDIRS      => 5,
        CURLOPT_AUTOREFERER    => true,
        CURLOPT_ENCODING       => '',
        CURLOPT_HEADER         => $p['header'] !== '',
    ]);
    if ($p['fields'] !== '') {
        curl_setopt($ch, CURLOPT_POST, true);
        curl_setopt($ch, CURLOPT_POSTFIELDS, $p['fields']);
    }
    if ($p['cookie'] !== '') curl_setopt($ch, CURLOPT_COOKIE, $p['cookie']);
    if ($proxy !== '') {
        curl_setopt($ch, CURLOPT_PROXYAUTH, CURLAUTH_BASIC);
        curl_setopt($ch, CURLOPT_PROXYTYPE, CURLPROXY_HTTP);
        curl_setopt($ch, CURLOPT_PROXY, $proxy);
        if ($p['proxy_userpwd'] !== '') {
            curl_setopt($ch, CURLOPT_PROXYUSERPWD, $p['proxy_userpwd']);
        }
    }
    $data = curl_exec($ch);
    curl_close($ch);
    return $data;
}

// 带代理重试的拉取；失败可按配置回退本地直连
function bgcurl($url)
{
    $px = cfg('proxy');
    $output = '';
    if (!empty($px['domin']) && stripos($px['domin'], 'http') !== false) {
        $store = data_dir() . '/.cache/proxy_ip';
        $ipport = '';
        $attempts = 0;
        do {
            if ($attempts === 0 && is_file($store) && filesize($store) > 0
                && time() - filemtime($store) < (int)$px['Ptime']) {
                $ipport = trim((string)file_get_contents($store));
            } else {
                $ipport = trim((string)Get_ip($px['domin']));
            }
            if ($ipport !== '') $output = Curl($url, ['proxy' => $ipport]);
            $attempts++;
        } while (substr((string)$output, 0, 7) !== '#EXTM3U' && $attempts <= (int)$px['Py'] + 1);

        if (is_string($output) && strpos($output, 'EXTM3U') !== false) {
            if ($ipport !== '') @file_put_contents($store, $ipport);
        } elseif ((int)$px['Pr'] === 1) {
            $output = Curl($url);
        }
    } else {
        $output = Curl($url);
    }
    return str_replace("\n\n", "\n", (string)$output);
}

// Redis 计数限流；Redis 不可用时静默放行，不阻断服务
function redis_limit($ip)
{
    $c = cfg('redis');
    try {
        $r = new Redis();
        $r->connect($c['host'], (int)$c['port'], 1.0);
        if (!empty($c['pass'])) $r->auth($c['pass']);
        $exists = $r->exists($ip);
        $r->incr($ip);
        if (!$exists) $r->expire($ip, (int)$c['time']);
        return ['count' => (int)$r->get($ip), 'ttl' => (int)$r->ttl($ip)];
    } catch (Throwable $e) {
        return null;
    }
}

// 概率触发的过期缓存清理，避免缓存目录无限膨胀
function cache_gc()
{
    $chance = (int)cfg('cache_gc_chance');
    $ttl = (int)cfg('cache_ttl');
    if ($chance < 1 || $ttl < 1 || mt_rand(1, $chance) !== 1) return;
    $files = glob(cfg('cache_dir') . '/*/*.m3u8');
    if (!$files) return;
    foreach ($files as $f) {
        if (time() - filemtime($f) > $ttl * 2) {
            @unlink($f);
            @unlink(meta_path_for_file($f));
        }
    }
    gc_meta();
}

/* ---------------- 缓存元数据（md5 -> 源 URL） ---------------- */

/* ---------------- 运行期私有目录 ---------------- */

// 私有数据根目录；生产建议覆盖到站点根之外
function data_dir()
{
    $d = (string)cfg('data_dir', '');
    if ($d === '') $d = cfg('cache_dir') . '/.data';
    $d = rtrim(str_replace('\\', '/', $d), '/');
    if (!is_dir($d)) @mkdir($d, 0755, true);
    return $d;
}

function meta_dir()
{
    $d = (string)cfg('meta_dir', '');
    if ($d === '') $d = data_dir() . '/.cache/meta';
    $d = rtrim(str_replace('\\', '/', $d), '/');
    if (!is_dir($d)) @mkdir($d, 0755, true);
    return $d;
}

function meta_path($md5)
{
    return meta_dir() . '/' . preg_replace('/[^a-f0-9]/i', '', (string)$md5) . '.json';
}

// 由缓存文件路径推出它对应的 meta 文件路径
function meta_path_for_file($cachePath)
{
    return meta_path(basename((string)$cachePath, '.m3u8'));
}

function meta_write($md5, array $data)
{
    $p = meta_path($md5);
    $json = json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
    if ($json === false) return false;
    // 原子写：并发时后台不会读到半截 JSON
    $tmp = $p . '.tmp' . getmypid();
    if (@file_put_contents($tmp, (string)$json) === false) { @unlink($tmp); return false; }
    if (!@rename($tmp, $p)) { @unlink($tmp); return false; }
    return true;
}

function meta_read($md5)
{
    $p = meta_path($md5);
    if (!is_file($p)) return null;
    $arr = json_decode((string)@file_get_contents($p), true);
    return is_array($arr) ? $arr : null;
}

// 清掉没有对应缓存文件的 meta（缓存被手工删除时会留下孤儿）
function gc_meta($force = false)
{
    $dir = meta_dir();
    $files = glob($dir . '/*.json');
    if (!$files) return 0;
    $ttl  = (int)cfg('cache_ttl');
    $life = $ttl > 0 ? $ttl * 2 : 86400;
    $n = 0;
    foreach ($files as $f) {
        $md5 = basename($f, '.json');
        $hit = cache_find_file($md5) !== '';
        if (!$hit && ($force || time() - filemtime($f) > $life)) {
            @unlink($f);
            $n++;
        }
    }
    return $n;
}

// 删除单条缓存（连同 meta），返回是否真的删掉了缓存文件
function cache_delete($md5)
{
    $md5 = preg_replace('/[^a-f0-9]/i', '', (string)$md5);
    if ($md5 === '') return false;
    $done = false;
    // 兼容新旧目录：统一目录 + 历史 LZ/Ff/Bf 目录都清一遍
    foreach (cache_scan_dirs() as $d) {
        $f = $d . '/' . $md5 . '.m3u8';
        if (is_file($f)) { @unlink($f); $done = true; }
    }
    @unlink(meta_path($md5));
    return $done;
}

/* ---------------- 访问日志 ---------------- */

function log_dir()
{
    $d = (string)(cfg('admin')['log_dir'] ?? '');
    if ($d === '') $d = data_dir() . '/logs';
    $d = rtrim(str_replace('\\', '/', $d), '/');
    if (!is_dir($d)) @mkdir($d, 0755, true);
    return $d;
}

// 一行 JSON 记录一次请求，后台据此算请求量 / 命中率 / 来源 IP
function api_log(array $row)
{
    $a = cfg('admin');
    if (empty($a['access_log'])) return;
    $row = array_merge([
        't'      => time(),
        'hit'    => 0,
        'code'   => 0,
        'source' => '',
        'ip'     => '',
        'ms'     => 0,
    ], $row);
    $line = json_encode($row, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
    if ($line === false) return;
    // 文件日志：始终是主存储，数据库不可用时后台统计靠它回退
    @file_put_contents(log_dir() . '/access-' . date('Y-m-d') . '.log', $line . "\n", FILE_APPEND | LOCK_EX);
    // 数据库：仅作增强，失败静默，绝不影响 API 返回
    if (defined('M3U8_API') && function_exists('db_ok') && db_ok()) {
        @db_exec(
            'INSERT INTO access_log (t, day, hit, code, source, ip, ms) VALUES (?,?,?,?,?,?,?)',
            [$row['t'], date('Y-m-d', (int)$row['t']), (int)$row['hit'], (int)$row['code'],
             (string)$row['source'], (string)$row['ip'], (int)$row['ms']]
        );
    }
}

// 删掉超过保留天数的访问日志
function log_gc()
{
    $keep = (int)(cfg('admin')['log_keep_days'] ?? 7);
    if ($keep < 1) return 0;
    $n = 0;
    foreach (glob(log_dir() . '/access-*.log') ?: [] as $f) {
        if (preg_match('/access-(\d{4}-\d{2}-\d{2})\.log$/', $f, $m)) {
            if (strtotime($m[1]) < strtotime('-' . $keep . ' days')) { @unlink($f); $n++; }
        }
    }
    return $n;
}

/**
 * 整齐簇引擎：正片分片天然「整齐」，广告插进来必然破坏整齐性。
 *
 * 整齐的数学定义（实测 6 条真实样本得出）：
 *   同一目录 + 同一命名骨架 + 编号严格 +1 递增
 *
 * 实测数据：
 *   暴风 fengbao13  主簇 98.9%  连续率 100%  广告全在 /video/adjump/time/
 *   暴风 bfllvip    主簇 99.0%  连续率 100%  广告全在 /video/adjump/time/
 *   量子 lzcdn28    主簇 98.4%  连续率 100%  广告全在 /2026.../84_.../
 *   非凡 ffzy       分组数=376（每片骨架都不同）→ 天然判不整齐，回退原引擎
 *
 * 防反向误判（广告数量多于正片时不会把广告当正片）：
 *   - 主簇最小编号必须 <= max(10, 簇分片数)
 *   - 编号超过 12 位视为无效（广告常用时间戳当编号，如 17932819848870000000）
 *
 * 返回 null 表示「不整齐」，调用方回退原引擎。
 */
function tidy_cluster($m3u8, &$info = null)
{
    $c = cfg('bg_ad') ?: [];
    $info = ['ok' => false, 'reason' => '', 'main' => null, 'groups' => 0,
             'ratio' => 0.0, 'cont' => 0.0, 'min_num' => null, 'drop' => []];

    $m3u8 = normalize_newlines($m3u8);
    $lines = explode("\n", $m3u8);

    // 收集分片：行号 / 目录 / 命名骨架 / 编号
    $segs = [];
    $curDur = null;
    foreach ($lines as $i => $line) {
        $t = trim($line);
        if ($t === '') continue;
        if (strpos($t, '#EXTINF:') === 0) {
            if (preg_match('/^#EXTINF:\s*([0-9.]+)/', $t, $m)) $curDur = (float)$m[1];
            continue;
        }
        if (!is_segment_line($t)) continue;

        $clean = (string)(preg_replace('/[?#].*$/', '', $t) ?? '');
        $base  = basename($clean);
        $pos   = strrpos($clean, '/');
        $dir   = $pos === false ? '' : substr($clean, 0, $pos + 1);

        // 编号：末尾连续数字；超过 12 位视为无效（防溢出 + 排除时间戳编号）
        $num = null;
        if (preg_match('/(\d+)\.[a-z0-9]+$/i', $base, $mm)
            && in_array(segment_ext_of($base), segment_exts(), true)) {
            $raw = $mm[1];
            if (strlen($raw) <= 12) $num = (int)$raw;
        }
        // 骨架：数字换成 #，字母保留
        $skel = preg_replace('/\d+/', '#', $base);

        $segs[] = ['line' => $i, 'dir' => $dir, 'skel' => $skel, 'num' => $num, 'dur' => $curDur];
        $curDur = null;
    }

    $total = count($segs);
    if ($total < (int)($c['tidy_min_segs'] ?? 10)) {
        $info['reason'] = '分片太少';
        return null;
    }

    // 按「目录 + 骨架」分组
    $groups = [];
    foreach ($segs as $idx => $s) {
        $key = $s['dir'] . "\x00" . $s['skel'];
        $groups[$key][] = $idx;
    }
    $info['groups'] = count($groups);
    arsort($groups);

    $mainKey  = (string)array_key_first($groups);
    $mainIdx  = $groups[$mainKey];
    $mainN    = count($mainIdx);
    $ratio    = $mainN / $total;
    $info['ratio'] = $ratio;
    $info['main']  = str_replace("\x00", ' | ', $mainKey);

    // 判据 1：主簇占比
    $minRatio = (float)($c['tidy_min_ratio'] ?? 0.85);
    if ($ratio < $minRatio) {
        $info['reason'] = sprintf('主簇占比 %.1f%% < %.0f%%', $ratio * 100, $minRatio * 100);
        return null;
    }

    // 判据 2：簇内编号连续性
    $nums = [];
    foreach ($mainIdx as $idx) {
        if ($segs[$idx]['num'] !== null) $nums[] = $segs[$idx]['num'];
    }
    if (count($nums) < 3) {
        $info['reason'] = '主簇里没有可用编号（可能全是 hex 命名）';
        return null;
    }
    sort($nums);
    $steps = 0; $cont = 0;
    for ($i = 1; $i < count($nums); $i++) {
        $steps++;
        if ($nums[$i] - $nums[$i - 1] === 1) $cont++;
    }
    $contRate = $steps > 0 ? $cont / $steps : 0;
    $info['cont'] = $contRate;
    $minCont = (float)($c['tidy_min_cont'] ?? 0.90);
    if ($contRate < $minCont) {
        $info['reason'] = sprintf('编号连续率 %.1f%% < %.0f%%', $contRate * 100, $minCont * 100);
        return null;
    }

    // 判据 3：主簇编号必须从小数字起步（防「广告数量多于正片」时反向误判）
    $minNum = $nums[0];
    $info['min_num'] = $minNum;
    $startLimit = max(10, $mainN);
    if ($minNum > $startLimit) {
        $info['reason'] = sprintf('主簇最小编号 %d > %d，不像正片起点', $minNum, $startLimit);
        return null;
    }

    // 通过：簇外全部标记删除
    $keep = array_flip($mainIdx);
    $drop = [];
    foreach ($segs as $idx => $s) {
        if (!isset($keep[$idx])) $drop[] = $s['line'];
    }
    $info['ok']   = true;
    $info['drop'] = $drop;
    return $drop;
}

/**
 * 异目录短段广告判据（与 FfTXT 第二道的轨道2 同构），返回要删除的行号数组。
 *
 * 用途：当人工特征码把站点判成 Bf 走 BGTXT() 时，内容嗅探被跳过，
 * 原本只在 FfTXT() 里生效的「异目录短段广告」识别就没机会运行。
 * 这道判据把同一套逻辑补到 BGTXT()，使全站覆盖不再依赖策略归类。
 *
 * 判据（全部满足才删，缺一不可）：
 *   1) 流里至少 2 个 #EXT-X-DISCONTINUITY（按段分析）
 *   2) 段内 4-12 个 EXTINF 分片（阈值复用 ff_ad.alt_dir_*）
 *   3) 段总时长落在 min_duration ~ max_duration（默认 15-25 秒）
 *   4) 段内分片绝大多数（默认 >=80%）不在全流主目录
 *
 * 零误删硬条件：正片短段都在主目录，永远不满足第 4 条；
 * 只有分片来自另一个目录（广告插入的典型形态）才会命中。
 */
function alt_dir_ad_drop_lines($lines, &$stats = null)
{
    $c = cfg('ff_ad') ?: [];

    // 全流主目录 = 分片出现最多的目录（正片所在）
    $allDirs = [];
    foreach ($lines as $line) {
        $t = trim($line);
        if (!is_segment_line($t)) continue;
        $clean = (string)preg_replace('/[?#].*$/', '', $t);
        $slash = strrpos($clean, '/');
        $d = $slash === false ? '' : substr($clean, 0, $slash + 1);
        $allDirs[$d] = ($allDirs[$d] ?? 0) + 1;
    }
    arsort($allDirs);
    $mainDir = $allDirs ? (string)array_key_first($allDirs) : '';

    $bounds = [];
    foreach ($lines as $i => $line) {
        if (strpos($line, '#EXT-X-DISCONTINUITY') !== false) $bounds[] = $i;
    }
    $nb = count($bounds);
    if ($nb < 2 || $mainDir === '') return [];

    $minSeg   = (int)($c['alt_dir_min_segments'] ?? 4);
    $maxSeg   = (int)($c['alt_dir_max_segments'] ?? 12);
    $outRatio = (float)($c['alt_dir_out_ratio'] ?? 0.8);
    $minDur   = (float)($c['min_duration'] ?? 15.0);
    $maxDur   = (float)($c['max_duration'] ?? 25.0);

    $drop = [];
    for ($k = 0; $k < $nb; $k++) {
        // 最后一段：从最后一个 DISCONTINUITY 之后一直数到文件结尾。
        $start = $bounds[$k] + 1;
        if ($k + 1 < $nb) {
            $end = $bounds[$k + 1] - 1;
        } else {
            $end = count($lines) - 1;
            while ($end >= $start) {
                $tail = trim($lines[$end]);
                // 排除尾部空行与 #EXT-X-ENDLIST，避免删掉结束标记
                if ($tail === '' || strpos($tail, '#EXT-X-ENDLIST') === 0) { $end--; continue; }
                break;
            }
        }
        if ($end < $start) continue;

        $count = 0; $total = 0.0; $hasTs = false; $segDirs = [];
        for ($i = $start; $i <= $end; $i++) {
            $t = trim($lines[$i]);
            if (strpos($t, '#EXTINF:') === 0) {
                if (preg_match('/^#EXTINF:\s*([0-9.]+)/', $t, $m)) $total += (float)$m[1];
                $count++;
            } elseif (is_segment_line($t)) {
                $hasTs = true;
                $clean = (string)preg_replace('/[?#].*$/', '', $t);
                $slash = strrpos($clean, '/');
                $d = $slash === false ? '' : substr($clean, 0, $slash + 1);
                $segDirs[$d] = ($segDirs[$d] ?? 0) + 1;
            }
        }
        if (!$hasTs) continue;
        if ($count < $minSeg || $count > $maxSeg) continue;
        if ($total < $minDur || $total > $maxDur) continue;

        $segTotal = array_sum($segDirs);
        $out = 0;
        foreach ($segDirs as $d => $n) if ($d !== $mainDir) $out += $n;
        if ($segTotal > 0 && $out / $segTotal >= $outRatio) {
            // 返回纯行号列表（值 = 行号），调用方用 array_flip 建行号集合
            for ($i = $start; $i <= $end; $i++) $drop[] = $i;
            if ($stats !== null) {
                $stats['alt_dir_hit'] = ($stats['alt_dir_hit'] ?? 0) + 1;
            }
        }
    }
    return $drop;
}

/**
 * 明文短段广告判据（加密分界型，全站通用）。
 *
 * 背景：部分资源站（实测奶香 aim3u8）正片整段 AES-128 加密，广告段却是 METHOD=NONE 明文，
 * 且广告来自另一个目录、只有 4 片 / 14~15 秒。现有段判据有两个盲点：
 *   1) 只从 DISCONTINUITY 之后开始数段，漏掉片头第一段；
 *   2) 时长下限 15 秒，卡掉 14 秒的段。
 *
 * 硬条件（全部满足才删）：
 *   1) 同一流里同时存在「明文段」和「加密段」；
 *   2) 加密段分片数占全流 >= 70%（正片主体）；
 *   3) 候选段是明文段，4-12 片，总时长 10-25 秒；
 *   4) 候选段分片绝大多数（>=80%）不在全流主目录。
 * 零误删：全片明文流无加密段 → 不触发；正片短段都在主目录 → 不命中。
 */
function plain_key_ad_drop_lines($lines, &$stats = null)
{
    $c        = cfg('ff_ad') ?: [];
    $minSeg   = (int)($c['alt_dir_min_segments'] ?? 4);
    $maxSeg   = (int)($c['alt_dir_max_segments'] ?? 12);
    $minDur   = 10.0;   // 比通用 15s 低，覆盖 14s 的短广告段
    $maxDur   = (float)($c['max_duration'] ?? 25.0);
    $outRatio = (float)($c['alt_dir_out_ratio'] ?? 0.8);
    $encMin   = 0.70;

    // 全流主目录 = 分片出现最多的目录（正片所在）
    $allDirs = [];
    foreach ($lines as $line) {
        $t = trim($line);
        if (!is_segment_line($t)) continue;
        $clean = (string)preg_replace('/[?#].*$/', '', $t);
        $slash = strrpos($clean, '/');
        $d = $slash === false ? '' : substr($clean, 0, $slash + 1);
        $allDirs[$d] = ($allDirs[$d] ?? 0) + 1;
    }
    arsort($allDirs);
    $mainDir = $allDirs ? (string)array_key_first($allDirs) : '';
    if ($mainDir === '') return [];

    // 段边界：k=0 从文件开头算起 —— 覆盖片头第一段（现有判据的盲点）
    $bounds = [];
    foreach ($lines as $i => $line) {
        if (strpos($line, '#EXT-X-DISCONTINUITY') !== false) $bounds[] = $i;
    }
    $nb = count($bounds) + 1;
    $segs = [];
    $keyMode = '';   // KEY 状态跨段继承（HLS 语义）
    for ($k = 0; $k < $nb; $k++) {
        $start = ($k === 0) ? 0 : $bounds[$k - 1] + 1;
        $end   = ($k + 1 < $nb) ? $bounds[$k] - 1 : count($lines) - 1;
        while ($end >= $start) {
            $tail = trim($lines[$end]);
            if ($tail === '' || strpos($tail, '#EXT-X-ENDLIST') === 0) { $end--; continue; }
            break;
        }
        if ($end < $start) continue;

        $count = 0; $total = 0.0; $segDirs = []; $hasTs = false; $segKey = '';
        for ($i = $start; $i <= $end; $i++) {
            $t = trim($lines[$i]);
            if (strpos($t, '#EXT-X-KEY:') === 0) {
                $keyMode = (stripos($t, 'METHOD=NONE') !== false) ? 'plain' : 'encrypted';
                $segKey  = $keyMode;
                continue;
            }
            if (strpos($t, '#EXTINF:') === 0) {
                if (preg_match('/^#EXTINF:\s*([0-9.]+)/', $t, $m)) $total += (float)$m[1];
                $count++;
                if ($segKey === '') $segKey = $keyMode;
                continue;
            }
            if (is_segment_line($t)) {
                $hasTs = true;
                $clean = (string)preg_replace('/[?#].*$/', '', $t);
                $slash = strrpos($clean, '/');
                $d = $slash === false ? '' : substr($clean, 0, $slash + 1);
                $segDirs[$d] = ($segDirs[$d] ?? 0) + 1;
            }
        }
        if (!$hasTs || $count === 0) continue;
        if ($segKey === '') $segKey = ($keyMode === '' ? 'plain' : $keyMode);
        $segs[] = [
            'start' => $start, 'end' => $end, 'count' => $count,
            'total' => $total, 'dirs' => $segDirs, 'key' => $segKey,
        ];
    }
    if (count($segs) < 2) return [];

    $allCount = 0; $encCount = 0;
    foreach ($segs as $s) {
        $allCount += $s['count'];
        if ($s['key'] === 'encrypted') $encCount += $s['count'];
    }
    if ($allCount === 0 || $encCount / $allCount < $encMin) return [];

    $drop = [];
    foreach ($segs as $s) {
        if ($s['key'] !== 'plain') continue;
        if ($s['count'] < $minSeg || $s['count'] > $maxSeg) continue;
        if ($s['total'] < $minDur || $s['total'] > $maxDur) continue;
        $segTotal = array_sum($s['dirs']); $out = 0;
        foreach ($s['dirs'] as $d => $n) if ($d !== $mainDir) $out += $n;
        if ($segTotal === 0 || $out / $segTotal < $outRatio) continue;
        // 只删 EXTINF / 分片 / KEY 行，保留 #EXTM3U 等头部与 DISCONTINUITY / ENDLIST
        for ($i = $s['start']; $i <= $s['end']; $i++) {
            $t = trim($lines[$i]);
            if (strpos($t, '#EXTINF:') === 0 || is_segment_line($t)
                || strpos($t, '#EXT-X-KEY:') === 0) $drop[] = $i;
        }
        if ($stats !== null) $stats['plain_key_hit'] = ($stats['plain_key_hit'] ?? 0) + 1;
    }
    return $drop;
}

/**
 * 量子 / 暴风去广告。
 *
 * 旧逻辑（样本原版，保留兼容）：取第一个分片「去掉末 N 位」作为前缀，
 *   之后凡是「含该前缀且总长度相同」的才算正片。
 *   缺陷：分片是纯数字序号（0000000.ts…0002399.ts）时，前缀会退化成 "000"，
 *   编号进位到 0010000 之后不再含连续 000，正片被误判为广告整批删掉。
 *
 * 新增两道（均可由 $CONFIG['bg_ad'] 开关）：
 *   1) numeric  数字序号识别：同目录下「纯数字文件名 + 扩展名一致」即正片，
 *      广告（如 /video/adjump/time/1793...ts）目录与命名都不同，自然被排除。
 *   2) adpath   广告路径黑名单：路径含 adjump / /ad/ /ads/ 等直接判广告。
 * 只要 numeric 生效，就不再走旧前缀逻辑；否则回退旧逻辑，保持既有站点行为不变。
 */
function BGTXT($m3u8, $domain, $urldir, &$stats = null)
{
    $m3u8 = normalize_newlines($m3u8);
    $c    = cfg('bg_ad') ?: [];
    $stats = ['engine' => 'BGTXT', 'mode' => 'legacy', 'prefix' => '', 'dropped' => 0, 'ts_before' => 0];
    $prefix = null;   // 旧前缀模式的识别前缀（numeric 模式下不使用）
    $js     = 0;
    $tsCount = segment_count($m3u8);
    $stats['ts_before'] = $tsCount;

    $lines = explode("\n", $m3u8);

    // ---- 第 0 道：整齐簇（最通用，能覆盖任意「整齐正片 + 乱入广告」的站点）----
    if (!empty($c['tidy'])) {
        $tcInfo = null;
        $dropLines = tidy_cluster($m3u8, $tcInfo);
        if ($dropLines !== null) {
            $dropSet = array_flip($dropLines);
            $out = [];
            foreach ($lines as $i => $line) {
                $t = trim($line);
                if (isset($dropSet[$i])) {
                    $out[] = M3U8_PLACEHOLDER;
                } elseif (strpos($t, '.key') !== false) {
                    $out[] = fix_key_uri(rtrim($line, "\r"), $domain, $urldir);
                } elseif (is_segment_line($t)) {
                    $out[] = absolute_url($t, $domain, $urldir);
                } else {
                    $out[] = rtrim($line, "\r");
                }
            }
            $result = implode("\n", $out);
            $stats['mode']   = 'tidy';
            $stats['tidy']   = $tcInfo;
            $stats['prefix'] = (string)($tcInfo['main'] ?? '');
            $stats['dropped'] = substr_count($result, M3U8_PLACEHOLDER);
            $stats['ts_after'] = segment_count(str_replace(M3U8_PLACEHOLDER, '', $result));
            return $result;
        }
        $stats['tidy_skip'] = $tcInfo['reason'] ?? '';
    }

    // ---- 第 0.5 道：异目录短段广告（与 FfTXT 轨道2 同构）----
    // 触发前提：整齐簇判据没通过（随机命名等场景）。人工特征码命中 Bf 时会走本函数、
    // 跳过内容嗅探，单靠 tidy/numeric 认不出「来自另一目录的短广告段」。
    // 这里补上同一套判据，使异目录广告识别不再依赖策略归类。
    // 零误删由「段内分片绝大多数不在主目录」这一硬条件保证：正片短段都在主目录。
    if (!empty($c['alt_dir_ad'])) {
        $altDrop = alt_dir_ad_drop_lines($lines, $stats);
        if (!empty($altDrop)) {
            $dropSet = array_flip($altDrop);
            $out = [];
            foreach ($lines as $i => $line) {
                $t = trim($line);
                if (isset($dropSet[$i])) {
                    $out[] = M3U8_PLACEHOLDER;
                } elseif (strpos($t, '.key') !== false) {
                    $out[] = fix_key_uri(rtrim($line, "\r"), $domain, $urldir);
                } elseif (is_segment_line($t)) {
                    $out[] = absolute_url($t, $domain, $urldir);
                } else {
                    $out[] = rtrim($line, "\r");
                }
            }
            $result = implode("\n", $out);
            $stats['mode']   = 'alt_dir_ad';
            $stats['dropped'] = substr_count($result, M3U8_PLACEHOLDER);
            $stats['ts_after'] = segment_count(str_replace(M3U8_PLACEHOLDER, '', $result));
            return $result;
        }
    }

    // ---- 第 0.6 道：明文短段广告（加密分界型，全站通用）----
    // 正片 AES-128 加密、广告段 METHOD=NONE 且来自异目录的短段。覆盖片头第一段，
    // 补上现有段判据「只从 DISCONTINUITY 之后数段」与「时长下限 15s」的两个盲点。
    if (!empty($c['plain_key_ad'])) {
        $pkDrop = plain_key_ad_drop_lines($lines, $stats);
        if (!empty($pkDrop)) {
            $dropSet = array_flip($pkDrop);
            $out = [];
            foreach ($lines as $i => $line) {
                if (isset($dropSet[$i])) continue;
                $t = trim($line);
                if (strpos($t, '.key') !== false) {
                    $out[] = fix_key_uri(rtrim($line, "\r"), $domain, $urldir);
                } elseif (is_segment_line($t)) {
                    $out[] = absolute_url($t, $domain, $urldir);
                } else {
                    $out[] = rtrim($line, "\r");
                }
            }
            $result = implode("\n", $out);
            $stats['mode']    = 'plain_key_ad';
            $stats['ts_after'] = segment_count($result);
            $stats['dropped']  = max(0, $tsCount - (int)$stats['ts_after']);
            return $result;
        }
    }

    // 收集分片行
    $segs = [];
    foreach ($lines as $i => $line) {
        $t = trim($line);
        if (!is_segment_line($t)) continue;
        $segs[$i] = $t;
    }

    // 广告路径黑名单
    $adPaths = $c['ad_paths'] ?? ['adjump', '/ad/', '/ads/', '/adv/'];
    $isAdPath = function ($u) use ($adPaths) {
        $low = strtolower($u);
        foreach ($adPaths as $p) {
            if ($p !== '' && strpos($low, strtolower($p)) !== false) return true;
        }
        return false;
    };

    // ---- 方案 1：数字序号识别 ----
    $numericOk = !empty($c['numeric']);
    $dirOf = null;   // 正片所在目录
    $extOf = '.ts';
    if ($numericOk) {
        // 统计「纯数字文件名」的目录，取出现次数最多的那个作为正片目录
        $dirVote = [];
        foreach ($segs as $t) {
            if ($isAdPath($t)) continue;
            $clean = (string)(preg_replace('/[?#].*$/', '', $t) ?? '');
            $base  = basename($clean);
            if (!preg_match('/^(\d+)\.[a-z0-9]+$/i', $base, $mm)) continue;
            if (!in_array(segment_ext_of($base), segment_exts(), true)) continue;
            $pos = strrpos($clean, '/');
            $d   = $pos === false ? '' : substr($clean, 0, $pos + 1);
            $dirVote[$d] = ($dirVote[$d] ?? 0) + 1;
        }
        if ($dirVote) {
            arsort($dirVote);
            $dirOf = (string)array_key_first($dirVote);
            $stats['mode'] = 'numeric';
            $stats['prefix'] = $dirOf;
        } else {
            $numericOk = false;   // 没有纯数字分片，退回旧逻辑
        }
    }

    $out = [];
    if ($numericOk) {
        foreach ($lines as $i => $line) {
            $t = trim($line);
            if (isset($segs[$i])) {
                $clean = (string)(preg_replace('/[?#].*$/', '', $segs[$i]) ?? '');
                $base  = basename($clean);
                $pos   = strrpos($clean, '/');
                $d     = $pos === false ? '' : substr($clean, 0, $pos + 1);
                $keep  = !$isAdPath($segs[$i])
                    && preg_match('/^\d+\.[a-z0-9]+$/i', $base)
                    && in_array(segment_ext_of($base), segment_exts(), true)
                    && $d === $dirOf;
                $out[] = $keep ? absolute_url($segs[$i], $domain, $urldir) : M3U8_PLACEHOLDER;
            } elseif (strpos($t, '.key') !== false) {
                $out[] = fix_key_uri(rtrim($line, "\r"), $domain, $urldir);
            } else {
                $out[] = rtrim($line, "\r");
            }
        }
    } else {
        // ---- 回退：旧前缀逻辑（样本原样 + 一道安全护栏）----
        foreach ($lines as $line) {
            $ts = trim($line);
            if (!is_segment_line($ts) || strpos($ts, 'index') !== false) continue;
            $js = strlen($ts);
            if ($tsCount < 100 && $tsCount > 10)              $cut = 5;
            elseif ($tsCount < 1000 && $tsCount > 100)        $cut = 6;
            elseif ($tsCount < 10000 && $tsCount > 1000)      $cut = 7;
            else                                              $cut = 8;
            // 短文件名（如相对路径 0001.ts）时限制截断长度，否则前缀会被清空、全部分片误杀
            $cut = min($cut, max(1, strlen($ts) - 1));
            $prefix = str_replace(substr($ts, -$cut), '', $ts);
            break;
        }

        // 安全护栏：前缀逻辑的前提是「绝大多数分片共享同一前缀」。
        // 若实际匹配率过低（随机 hex 命名等），说明这套逻辑不适用，宁可一个都不删。
        $matchN = 0; $tsN = 0;
        foreach ($lines as $line) {
            $t = trim($line);
            if (!is_segment_line($t)) continue;
            $tsN++;
            if ($prefix !== null && $prefix !== '' && strstr($t, $prefix) !== false
                && $js === strlen($t) && !$isAdPath($t)) $matchN++;
        }
        $legacySafe = ($tsN > 0 && ($matchN / $tsN) >= 0.5);
        $stats['legacy_safe'] = $legacySafe;
        $stats['legacy_match'] = $tsN > 0 ? round($matchN / $tsN, 3) : 0;
        if (!$legacySafe) $stats['mode'] = 'legacy_skip';

        foreach ($lines as $line) {
            $t = trim($line);
            if (is_segment_line($t)) {
                // 护栏不通过时「全部保留」——宁可漏删广告，也不能乱删正片
                $keep = $legacySafe
                    ? ($prefix !== null && $prefix !== ''
                        && strstr($t, $prefix) !== false && $js === strlen($t)
                        && !$isAdPath($t))
                    : true;
                $out[] = $keep ? absolute_url($t, $domain, $urldir) : M3U8_PLACEHOLDER;
            } elseif (strpos($t, '.key') !== false) {
                $out[] = fix_key_uri(rtrim($line, "\r"), $domain, $urldir);
            } else {
                $out[] = rtrim($line, "\r");
            }
        }
        $stats['prefix'] = (string)$prefix;
    }
    $result = implode("\n", $out);
    if ($stats !== null) {
        $stats['dropped'] = substr_count($result, M3U8_PLACEHOLDER);
        $stats['prefix']  = (string)$prefix;
        $stats['ts_after'] = segment_count(str_replace(M3U8_PLACEHOLDER, '', $result));
    }
    return $result;
}

/**
 * 非凡去广告：两道兼容叠加，均可由 $CONFIG['ff_ad'] 单独开关。
 *  1) legacy_regex 旧方案：样本原有 6 条固定/通用时长正则，原样保留，兼容既有站点。
 *  2) segment 新方案：按 #EXT-X-DISCONTINUITY 分段，用「分片数 + 段总时长」识别
 *     随机时长广告段，补上旧正则隔段漏删的部分（真实站点已把广告时长随机化）。
 * 最后统一做相对路径补全，行为与旧版一致。
 */
function FfTXT($m3u8, $domain, $urldir, &$stats = null)
{
    $m3u8 = normalize_newlines($m3u8);
    $c = cfg('ff_ad');
    $stats = [
        'engine'          => 'FfTXT',
        'legacy_regex'    => !empty($c['legacy_regex']),
        'segment'         => !empty($c['segment']),
        'ts_before'       => segment_count($m3u8),
        'regex_dropped'   => 0,
        'segment_dropped' => 0,
        'segment_hit'     => 0,
    ];

    // --- 明文短段广告（加密分界型，全站通用）---
    // 用原始行号判定，放在其余各道之前，避免前面的删除操作打乱行号。
    if (!empty($c) && !empty($c['plain_key_ad'])) {
        $pkLines = explode("\n", $m3u8);
        $pkDrop  = plain_key_ad_drop_lines($pkLines, $stats);
        if (!empty($pkDrop)) {
            $pkSet = array_flip($pkDrop);
            $out = [];
            foreach ($pkLines as $i => $line) {
                if (isset($pkSet[$i])) continue;
                $t = trim($line);
                if (is_segment_line($t)) {
                    $out[] = absolute_url($t, $domain, $urldir);
                } elseif (strpos($t, '.key') !== false) {
                    $out[] = fix_key_uri(rtrim($line, "\r"), $domain, $urldir);
                } else {
                    $out[] = rtrim($line, "\r");
                }
            }
            $result = implode("\n", $out);
            $stats['mode']     = 'plain_key_ad';
            $stats['ts_after'] = segment_count($result);
            $stats['dropped']  = max(0, (int)$stats['ts_before'] - (int)$stats['ts_after']);
            return $result;
        }
    }

    // --- 第一道：旧方案，6 条正则保持原样 ---
    if (!empty($c['legacy_regex'])) {
        $patterns = [
            '/#EXT-X-DISCONTINUITY\n#EXTINF:6\.666667,\n(.*)\n#EXTINF:3\.333333,\n(.*)\n#EXTINF:3\.333333,\n(.*)\n#EXTINF:3\.333333,\n(.*)\n#EXTINF:3\.333333,\n(.*)\n#EXT-X-DISCONTINUITY/',
            '/#EXT-X-DISCONTINUITY\n#EXTINF:6\.666667,\n(.*)\n#EXTINF:3\.333333,\n(.*)\n#EXTINF:3\.333333,\n(.*)\n#EXTINF:3\.333333,\n(.*)\n#EXTINF:3\.333333,\n(.*)\n#EXTINF:0\.300000,\n(.*)\n#EXT-X-DISCONTINUITY/',
            '/#EXT-X-DISCONTINUITY\n#EXTINF:5\.800000,\n(.*)\n#EXTINF:3\.333333,\n(.*)\n#EXTINF:4\.300000,\n(.*)\n#EXTINF:3\.333333,\n(.*)\n#EXTINF:1\.333333,\n(.*)\n#EXT-X-DISCONTINUITY/',
            '/#EXT-X-DISCONTINUITY\n#EXTINF:[0-9]+(\.[0-9]{1,6})?,\n(.*)\n#EXTINF:[0-9]+(\.[0-9]{1,6})?,\n(.*)\n#EXTINF:[0-9]+(\.[0-9]{1,6})?,\n(.*)\n#EXTINF:[0-9]+(\.[0-9]{1,6})?,\n(.*)\n#EXT-X-DISCONTINUITY/',
            '/#EXT-X-DISCONTINUITY\n#EXTINF:[0-9]+(\.[0-9]{1,6})?,\n(.*)\n#EXTINF:[0-9]+(\.[0-9]{1,6})?,\n(.*)\n#EXTINF:[0-9]+(\.[0-9]{1,6})?,\n(.*)\n#EXTINF:[0-9]+(\.[0-9]{1,6})?,\n(.*)\n#EXTINF:[0-9]+(\.[0-9]{1,6})?,\n(.*)\n#EXT-X-DISCONTINUITY/',
            '/#EXT-X-DISCONTINUITY\n#EXTINF:[0-9]+(\.[0-9]{1,6})?,\n(.*)\n#EXTINF:[0-9]+(\.[0-9]{1,6})?,\n(.*)\n#EXTINF:[0-9]+(\.[0-9]{1,6})?,\n(.*)\n#EXTINF:[0-9]+(\.[0-9]{1,6})?,\n(.*)\n#EXTINF:[0-9]+(\.[0-9]{1,6})?,\n(.*)\n#EXTINF:[0-9]+(\.[0-9]{1,6})?,\n(.*)\n#EXT-X-DISCONTINUITY/',
        ];
        $cleaned = preg_replace($patterns, "#EXT-X-DISCONTINUITY\n#EXT-X-DISCONTINUITY", $m3u8);
        if (is_string($cleaned)) {
            $stats['regex_dropped'] = max(0, segment_count($m3u8) - segment_count($cleaned));
            $m3u8 = $cleaned;
        }
    }

    // --- 第二道：按段结构化补漏 ---
    if (!empty($c['segment'])) {
        $lines = explode("\n", $m3u8);
        $bounds = [];
        foreach ($lines as $i => $line) {
            if (strpos($line, '#EXT-X-DISCONTINUITY') !== false) $bounds[] = $i;
        }

        // 全流主目录（正片所在）：分片出现最多的目录。用于「目录不同」硬条件。
        $allDirs = [];
        foreach ($lines as $line) {
            $t = trim($line);
            if (!is_segment_line($t)) continue;
            $clean = (string)preg_replace('/[?#].*$/', '', $t);
            $slash = strrpos($clean, '/');
            $d = $slash === false ? '' : substr($clean, 0, $slash + 1);
            $allDirs[$d] = ($allDirs[$d] ?? 0) + 1;
        }
        arsort($allDirs);
        $mainDir = $allDirs ? (string)array_key_first($allDirs) : '';

        $drop = [];
        $nb = count($bounds);
        // 覆盖到最后一段：末尾广告段（最后一个 DISCONTINUITY 之后）此前被 $nb-1 漏掉。
        for ($k = 0; $k < $nb; $k++) {
            // 只有一个分段标记时，末尾段可能就是整条流，不能删（零误删优先）
            if ($k === $nb - 1 && $nb < 2) continue;
            $start = $bounds[$k] + 1;
            if ($k + 1 < $nb) {
                $end = $bounds[$k + 1] - 1;
            } else {
                // 最后一段数到文件结尾，但把尾部空行与 #EXT-X-ENDLIST 排除在删除范围外
                $end = count($lines) - 1;
                while ($end >= $start) {
                    $tail = trim($lines[$end]);
                    if ($tail === '' || strpos($tail, '#EXT-X-ENDLIST') === 0) { $end--; continue; }
                    break;
                }
            }
            if ($end < $start) continue;

            $count = 0;
            $total = 0.0;
            $hasTs = false;
            $segDirs = [];
            for ($i = $start; $i <= $end; $i++) {
                $t = trim($lines[$i]);
                if (strpos($t, '#EXTINF:') === 0) {
                    if (preg_match('/^#EXTINF:\s*([0-9.]+)/', $t, $m)) $total += (float)$m[1];
                    $count++;
                } elseif (is_segment_line($t)) {
                    $hasTs = true;
                    $clean = (string)preg_replace('/[?#].*$/', '', $t);
                    $slash = strrpos($clean, '/');
                    $d = $slash === false ? '' : substr($clean, 0, $slash + 1);
                    $segDirs[$d] = ($segDirs[$d] ?? 0) + 1;
                }
            }
            $durOk = $total >= (float)$c['min_duration'] && $total <= (float)$c['max_duration'];

            // 轨道1（原有）：4–6 片 + 时长命中 → 删。保持非凡等历史行为不变。
            $hitLegacy = $hasTs && $durOk
                && $count >= (int)$c['min_segments'] && $count <= (int)$c['max_segments'];

            // 轨道2（新增）：4–12 片 + 时长命中 + 段内分片绝大多数不在主目录 → 删。
            // 「目录不同」是零误删硬条件：正片短段都在主目录，永远不会被这一轨删掉。
            $hitAltDir = false;
            if ($hasTs && $durOk && $mainDir !== ''
                && $count >= (int)($c['alt_dir_min_segments'] ?? 4)
                && $count <= (int)($c['alt_dir_max_segments'] ?? 12)) {
                $segTotal = array_sum($segDirs);
                $out = 0;
                foreach ($segDirs as $d => $n) if ($d !== $mainDir) $out += $n;
                if ($segTotal > 0 && $out / $segTotal >= (float)($c['alt_dir_out_ratio'] ?? 0.8)) {
                    $hitAltDir = true;
                }
            }

            if ($hitLegacy || $hitAltDir) {
                for ($i = $start; $i <= $end; $i++) $drop[$i] = true;
                $stats['segment_hit']++;
                $stats['segment_dropped'] += $count;
                if ($hitAltDir && !$hitLegacy) $stats['segment_alt_dir_hit'] = ($stats['segment_alt_dir_hit'] ?? 0) + 1;
            }
        }
        if (!empty($drop)) {
            $kept = [];
            foreach ($lines as $i => $line) {
                if (!isset($drop[$i])) $kept[] = $line;
            }
            $m3u8 = implode("\n", $kept);
        }
    }

    // --- 相对路径 / KEY 补全（与旧版一致） ---
    $out = [];
    foreach (explode("\n", $m3u8) as $line) {
        $t = trim($line);
        if (is_segment_line($t)) {
            $out[] = absolute_url($t, $domain, $urldir);
        } elseif (strpos($t, '.key') !== false) {
            $out[] = fix_key_uri(rtrim($line, "\r"), $domain, $urldir);
        } else {
            $out[] = rtrim($line, "\r");
        }
    }
    $result = implode("\n", $out);
    if ($stats !== null) {
        $stats['ts_after'] = segment_count($result);
        $stats['dropped']  = max(0, (int)$stats['ts_before'] - (int)$stats['ts_after']);
    }
    return $result;
}

/**
 * 西瓜资源专用去广告（XgTXT）。
 *
 * 背景：西瓜的正片被切成大量 5 片/20 秒的 DISCONTINUITY 小段，通用 FfTXT 的
 * hitLegacy（4–6 片 + 15–25 秒）会把正片小段当广告整批删掉——实测误删 209/359 片。
 * 西瓜的真广告形态是「一个广告被 DISCONTINUITY 拆成多个短段（如 3 片 + 2 片）」，
 * 合并后总片数 4–6、总时长 15–25 秒；而正片段本身是完整的 5 片单段。
 *
 * 判据（保守，零误删优先）：
 *   - 按 DISCONTINUITY 切段，统计每段片数与总时长；
 *   - 只把「连续多个 <4 片的短段」合并成一个候选；
 *   - 候选满足 4–6 片且 15–25 秒 → 判广告删除；
 *   - 单个完整段（哪怕 5 片 20 秒）永不删除 —— 这是西瓜正片的形态。
 */
function XgTXT($m3u8, $domain, $urldir, &$stats = null)
{
    $m3u8 = normalize_newlines($m3u8);
    $c = cfg('ff_ad') ?: [];
    $stats = [
        'engine' => 'XgTXT', 'ts_before' => segment_count($m3u8),
        'ad_group' => 0, 'dropped' => 0,
    ];

    $lines = explode("\n", $m3u8);
    $minSeg = 4;
    $maxSeg = 6;
    $minDur = (float)($c['min_duration'] ?? 15.0);
    $maxDur = (float)($c['max_duration'] ?? 25.0);

    // 段边界：每个 DISCONTINUITY 的行号 + 结束哨兵
    $bounds = [];
    foreach ($lines as $i => $line) {
        if (strpos($line, '#EXT-X-DISCONTINUITY') !== false) $bounds[] = $i;
    }
    $nb = count($bounds);
    if ($nb === 0) {
        $stats['ts_after'] = segment_count($m3u8);
        return xg_abs_all($m3u8, $domain, $urldir);
    }

    // 每段：片数 + 总时长（行号区间 [start, end]）
    $segments = [];
    for ($k = 0; $k < $nb; $k++) {
        $start = $bounds[$k] + 1;
        $end = ($k + 1 < $nb) ? ($bounds[$k + 1] - 1) : (count($lines) - 1);
        while ($end >= $start && trim($lines[$end]) === '') $end--;
        $cnt = 0; $dur = 0.0;
        for ($i = $start; $i <= $end; $i++) {
            $t = trim($lines[$i]);
            if (strpos($t, '#EXTINF:') === 0) {
                if (preg_match('/^#EXTINF:\s*([0-9.]+)/', $t, $m)) $dur += (float)$m[1];
                $cnt++;
            }
        }
        $segments[] = ['start' => $start, 'end' => $end, 'cnt' => $cnt, 'dur' => $dur];
    }

    // 合并连续短段（每段 <4 片）成候选，整体判广告
    $drop = [];
    $k = 0;
    while ($k < $nb) {
        if ($segments[$k]['cnt'] >= $minSeg) { $k++; continue; }
        $j = $k; $totCnt = 0; $totDur = 0.0;
        while ($j < $nb && $segments[$j]['cnt'] < $minSeg) {
            $totCnt += $segments[$j]['cnt'];
            $totDur += $segments[$j]['dur'];
            $j++;
        }
        if ($totCnt >= $minSeg && $totCnt <= $maxSeg && $totDur >= $minDur && $totDur <= $maxDur) {
            for ($x = $k; $x < $j; $x++) {
                for ($i = $segments[$x]['start']; $i <= $segments[$x]['end']; $i++) $drop[$i] = true;
            }
            $stats['ad_group']++;
            $stats['dropped'] += $totCnt;
        }
        $k = $j;
    }

    $out = [];
    foreach ($lines as $i => $line) {
        if (isset($drop[$i])) {
            $out[] = M3U8_PLACEHOLDER;
        } elseif (strpos($line, '.key') !== false) {
            $out[] = fix_key_uri(rtrim($line, "\r"), $domain, $urldir);
        } else {
            $out[] = rtrim($line, "\r");
        }
    }
    $result = implode("\n", $out);
    // 相对路径分片补全绝对 URL（与 FfTXT 一致）
    $result = xg_abs_all($result, $domain, $urldir);
    $stats['ts_after'] = segment_count($result);
    return $result;
}

// XgTXT 内部：逐行把相对分片补成绝对 URL
function xg_abs_all($m3u8, $domain, $urldir)
{
    $out = [];
    foreach (explode("\n", $m3u8) as $line) {
        $t = trim($line);
        if (is_segment_line($t)) {
            $out[] = absolute_url($t, $domain, $urldir);
        } else {
            $out[] = rtrim($line, "\r");
        }
    }
    return implode("\n", $out);
}

// 删掉占位分片及其紧邻的 #EXTINF，压缩空行
function TXT($content)
{
    $lines = explode("\n", str_replace("\r\n", "\n", $content));
    $out = [];
    foreach ($lines as $line) {
        if (strpos($line, M3U8_PLACEHOLDER) !== false) {
            $last = count($out) - 1;
            if ($last >= 0 && strpos(ltrim($out[$last]), '#EXTINF') === 0) array_pop($out);
            continue;
        }
        $out[] = $line;
    }
    $s = implode("\n", $out);
    $cleaned = preg_replace("/\n{2,}/", "\n", $s);
    return is_string($cleaned) ? $cleaned : $s;
}

/**
 * 统一去广告引擎（唯一入口）：拉取 → 去广告 → 校验，不落盘。
 * API 主流程、BG() 写缓存、后台「在线测试」都只走这一条路。
 *
 * 流程：拉一级 → （若有）拉二级 → 内部策略识别 → 去广告 → 校验。
 * 内部识别（特征码/学习表 → 结构嗅探）只用于挑选更合适的保守策略，
 * 不再是「能否返回」的门槛：认不出来也照常返回播放地址，绝不把用户卡在 404。
 * 两套策略自带护栏，没有高置信广告特征时只补全绝对 URL、一个分片都不删
 * —— 宁可漏删广告，也绝不误删正片。
 */
function m3u8_prepare($url)
{
    $r = [
        'code'    => 200,
        'content' => '',
        'stats'   => [],
        'target'  => '',
        'entry'   => $url,
        'error'   => '',
    ];

    $domain = url_domain($url);

    // ---- 1. 拉一级 ----
    $first = normalize_newlines((string)bgcurl($url));
    if ($first === '') { $r['code'] = 500; $r['error'] = '源站无响应'; return $r; }
    if (strpos($first, '404 Not Found') !== false || stripos($first, '<html') !== false) {
        $r['code'] = 404; $r['error'] = '源站返回 404/HTML'; return $r;
    }

    // ---- 2. 一级里若还有 m3u8 行，跟进二级 ----
    $second = null;
    foreach (explode("\n", $first) as $line) {
        $t = trim($line);
        if ($t === '' || $t[0] === '#' || stripos($t, '.m3u8') === false) continue;
        $second = $t;
        break;
    }

    if ($second !== null) {
        $target = absolute_url($second, $domain, url_dir($url));
        $body   = normalize_newlines((string)bgcurl($target));
        $urldir = url_dir($target);
        $r['target'] = $target;
    } else {
        $body   = $first;
        $urldir = url_dir($url);
    }

    if ($body === '') { $r['code'] = 500; $r['error'] = '播放列表为空'; return $r; }
    if (strpos($body, '404 Not Found') !== false || stripos($body, '<html') !== false) {
        $r['code'] = 404; $r['error'] = '播放列表返回 404/HTML'; return $r;
    }

    // ---- 3. 内部策略识别（仅用于挑选去广告策略，不再是能否返回的条件）----
    // 优先级：人工特征码 > 当前内容嗅探 > 旧学习表记录。
    // 嗅探基于本次真实 playlist，是纯内存操作（不额外请求网络），因此用它来纠正
    // 学习表里的过时记录——否则站点结构变了/判据升级后，旧记录会一直挡着新判据。
    $ruleHit = match_source_rule($url);        // 人工特征码（最高优先，不被嗅探覆盖）
    if ($ruleHit !== null) {
        $strategy = $ruleHit;
    } else {
        $sniffed = sniff_source($body, $url);   // 基于当前内容的嗅探
        $learned = match_source($url);          // 旧学习表记录
        if ($sniffed !== null) {
            $strategy = $sniffed;
            if ($sniffed !== $learned) learn_source($url, $sniffed);  // 纠正过时记录
        } else {
            $strategy = $learned;               // 嗅探拿不准时沿用旧记录（保守）
        }
    }
    // 认不出来也不返回 404：交给下面的保守兜底策略，照样给出可播放地址。

    // ---- 4. 去广告（统一引擎，内部策略自动选择）----
    $stats = [];
    if ($strategy === 'Xg') {
        // 西瓜资源专用：正片是大量 5 片小段，走保守的连续短段合并判据
        $content = XgTXT($body, $domain, $urldir, $stats);
    } elseif ($strategy === 'Ff') {
        $content = FfTXT($body, $domain, $urldir, $stats);
    } else {
        $content = BGTXT($body, $domain, $urldir, $stats);
    }

    $before  = segment_count($content);
    $content = TXT($content);

    $stats['source']   = '统一引擎';          // 对外只有一个引擎，不再暴露 Bf/LZ/Ff
    $stats['strategy'] = $strategy ?? 'auto'; // 仅内部调试用，不对外展示
    $stats['body_len']  = strlen($body);
    $stats['ts_input']  = $before;
    $stats['ts_output'] = segment_count($content);
    $stats['lines']     = substr_count($content, "\n") + 1;

    // ---- 5. 校验 ----
    if (substr(ltrim($content), 0, 7) !== '#EXTM3U' || segment_count($content) === 0) {
        $r['code'] = 403;
        $r['error'] = '去广告结果不合法（缺少 #EXTM3U 或分片）';
        $r['stats'] = $stats;
        return $r;
    }

    $r['content'] = $content;
    $r['stats']   = $stats;
    return $r;
}

/**
 * 主流程：拉取 -> 去广告 -> 写缓存文件（原子写）
 * 返回 200 成功；500 源站取不到/写失败；404 源站 404；403 结果非法
 */
function BG($url, $cacheFile)
{
    $r = m3u8_prepare($url);
    if ($r['code'] !== 200) return $r['code'];
    $tmp = $cacheFile . '.tmp' . getmypid();
    if (@file_put_contents($tmp, $r['content']) === false) { @unlink($tmp); return 500; }
    if (!@rename($tmp, $cacheFile)) { @unlink($tmp); return 500; }
    return 200;
}
