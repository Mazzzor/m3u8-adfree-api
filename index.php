<?php
/**
 * m3u8 去广告 API 入口
 * 用法：GET /index.php?url=<源 m3u8 地址>
 * 返回：{code:200, msg:"缓存"/"成功解析", domain:"去广告", type:"m3u8", url:<本站去广告后的 m3u8>, ip}
 */
// 调试开关：环境变量 M3U8_DEBUG=1 时把全部错误写入 debug.log，且不污染 JSON 输出
// 生产环境仍抑制页面错误，但可通过日志定位问题
if (getenv('M3U8_DEBUG') === '1') {
    error_reporting(E_ALL);
    ini_set('display_errors', '0');
    ini_set('log_errors', '1');
    ini_set('error_log', __DIR__ . '/debug.log');
} else {
    error_reporting(0);
}
require_once __DIR__ . '/config.php';

header('Content-Type: application/json; charset=utf-8');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Headers: Content-Type');

$__t0 = microtime(true);

// 统一出口：顺手记一条访问日志（后台统计依赖它）
function api_exit(array $arr, array $logCtx = [])
{
    global $__t0;
    if (empty($logCtx['code'])) $logCtx['code'] = (int)($arr['code'] ?? 0);
    $logCtx['ms'] = (int)round((microtime(true) - $__t0) * 1000);
    api_log($logCtx);
    json_out($arr);
}

// 限流开关由 config.php 的 $CONFIG['redis_on'] 控制（需 php-redis 扩展）
Rs_($CONFIG['redis_on']);

$m3u8Url = (isset($_GET['url']) && is_string($_GET['url'])) ? trim($_GET['url']) : '';
if ($m3u8Url === '' || stripos($m3u8Url, '.m3u8') === false) {
    api_exit(['code' => 400, 'msg' => '请输入量子、非凡、暴风、链接地址'], ['code' => 400, 'ip' => getip()]);
}
if (!validate_url($m3u8Url)) {
    api_exit(['code' => 400, 'msg' => '链接格式不合法'], ['code' => 400, 'ip' => getip()]);
}

// 访问次数限制
$ip = getip();
$countInfo = null;
if ($CONFIG['redis_on']) {
    $rl = redis_limit($ip);
    if ($rl !== null) {
        $c = $CONFIG['redis'];
        $countInfo = ['count' => $c['time'] . ' 秒内限制访问 ' . $c['limit'] . ' 次，第 ' . $rl['count'] . ' 次请求'];
        if ($rl['count'] > $c['limit']) {
            api_exit([
                'code' => 201,
                'msg'  => '请求太频繁，请 ' . $rl['ttl'] . ' 秒后再试',
                'ip'   => $ip,
                'UA'   => $_SERVER['HTTP_USER_AGENT'] ?? '',
            ], ['code' => 201, 'ip' => $ip, 'source' => '统一引擎']);
        }
    }
}

$md5      = md5($m3u8Url);
$file     = $md5 . '.m3u8';
$cacheDir = $CONFIG['cache_dir'];
$ttl      = (int)$CONFIG['cache_ttl'];
$path     = '';
$hit      = false;

/**
 * 查缓存：只认统一目录 DADCache/all/。
 * 升级前按资源站分目录的旧缓存，能原子迁移就迁移过来 —— 对外 URL 永远只有
 * 一种形态，用户也不会因为这次升级瞬间全部回源。迁移失败就走重新解析，
 * 结果同样写进统一目录。
 */
$dir  = cache_store_dir();
$path = $dir . '/' . $file;
$hit  = is_file($path) && ($ttl <= 0 || time() - filemtime($path) < $ttl);
if (!$hit) {
    $legacy = cache_find_file($md5);
    if ($legacy !== '' && ($ttl <= 0 || time() - filemtime($legacy) < $ttl)) {
        if (!is_dir($dir)) @mkdir($dir, 0755, true);
        $tmp = $path . '.tmp' . getmypid();
        if (@copy($legacy, $tmp) && @rename($tmp, $path)) {
            $hit = true;
        } else {
            @unlink($tmp);
        }
    }
}

if (!$hit) {
    // 统一入口：m3u8_prepare 是唯一去广告入口，认不出来也照样返回播放地址
    $r = m3u8_prepare($m3u8Url);
    if ($r['code'] !== 200) {
        $map = [
            500 => ['code' => 500, 'msg' => '视频数据 500 错误！'],
            404 => ['code' => 404, 'msg' => '视频数据 404 错误！'],
            403 => ['code' => 403, 'msg' => '未知错误！'],
        ];
        api_exit($map[$r['code']] ?? ['code' => 403, 'msg' => '未知错误！'],
            ['code' => $r['code'], 'ip' => $ip, 'source' => '统一引擎']);
    }
    // 写文件到统一目录（先写临时文件再 rename：并发请求时不会让播放器读到半个文件）
    $dir = cache_store_dir();
    if (!is_dir($dir)) @mkdir($dir, 0755, true);
    $path = $dir . '/' . $md5 . '.m3u8';
    $tmp  = $path . '.tmp' . getmypid();
    $okWrite = @file_put_contents($tmp, $r['content']) !== false
        && @rename($tmp, $path);
    if (!$okWrite) {
        @unlink($tmp);
        api_exit(['code' => 500, 'msg' => '写入缓存失败'],
            ['code' => 500, 'ip' => $ip, 'source' => '统一引擎']);
    }
    meta_write($md5, [
        'url'     => $m3u8Url,
        'source'  => '统一引擎',
        'created' => time(),
        'size'    => (int)@filesize($path),
    ]);
}

cache_gc();
if (mt_rand(1, 100) === 1) log_gc();

$response = [
    'code'   => 200,
    'msg'    => $hit ? '缓存' : '成功解析',
    'domain' => '去广告',
    'type'   => 'm3u8',
    'url'    => domain() . cache_store_url_base() . $file,
    'ip'     => $ip,
];
if ($countInfo !== null) $response = array_merge($response, $countInfo);

api_exit($response, ['code' => 200, 'hit' => $hit ? 1 : 0, 'ip' => $ip, 'source' => '统一引擎']);
