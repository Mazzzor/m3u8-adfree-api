<?php
/**
 * 后台接口：只提供「页面不好直接做的」几件事——下载、AJAX 删除、统计 JSON。
 * 页面表单都提交给自身，不经过这里，减少攻击面。
 */
require_once __DIR__ . '/lib.php';

$action = (string)($_GET['action'] ?? '');
$needPost = ['cache_delete', 'cache_clear_expired'];
$isPost   = in_array($action, $needPost, true);

// 统一鉴权：未登录一律 401（下载类也不放行）
adm_guard(true);

if ($isPost) {
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        http_response_code(405);
        json_out(['ok' => false, 'msg' => '请用 POST']);
    }
    if (!adm_csrf_ok()) {
        http_response_code(400);
        json_out(['ok' => false, 'msg' => 'CSRF 校验失败，请刷新页面']);
    }
}

switch ($action) {

    // 下载「在线测试」生成的 m3u8（不写缓存）
    case 'download':
        $url = trim((string)($_GET['url'] ?? ''));
        if ($url === '' || !validate_url($url)) {
            http_response_code(400);
            exit('链接不合法');
        }
        $r = m3u8_prepare($url);
        if ($r['code'] !== 200) {
            http_response_code($r['code'] === 404 ? 404 : 502);
            exit('解析失败：' . $r['error']);
        }
        header('Content-Type: application/vnd.apple.mpegurl; charset=utf-8');
        header('Content-Disposition: attachment; filename="cleaned-' . md5($url) . '.m3u8"');
        header('Content-Length: ' . strlen($r['content']));
        echo $r['content'];
        exit;

    // 下载某天访问日志
    case 'log_download':
        $date = preg_replace('/[^0-9\-]/', '', (string)($_GET['date'] ?? ''));
        $file = log_dir() . '/access-' . $date . '.log';
        if ($date === '' || !is_file($file)) {
            http_response_code(404);
            exit('日志不存在');
        }
        $lines = @file($file, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [];
        $lines = array_slice($lines, -1000);
        header('Content-Type: text/plain; charset=utf-8');
        header('Content-Disposition: attachment; filename="access-' . $date . '.log"');
        echo implode("\n", $lines);
        exit;

    // AJAX 删除单条缓存
    case 'cache_delete':
        $md5 = (string)($_POST['md5'] ?? '');
        $ok  = cache_delete($md5);
        json_out(['ok' => $ok, 'msg' => $ok ? '已删除' : '未找到该缓存']);

    // 清理过期缓存（AJAX）
    case 'cache_clear_expired':
        $ttl = (int)cfg('cache_ttl');
        $n = 0;
        if ($ttl > 0) {
            foreach (adm_cache_rows() as $r) {
                if ($r['age'] >= $ttl && cache_delete($r['md5'])) $n++;
            }
        }
        json_out(['ok' => true, 'msg' => $n > 0 ? "已清理 {$n} 条过期缓存" : '没有过期缓存', 'n' => $n]);

    // 统计数据（供以后接图表用）
    case 'stats':
        $days = max(1, min(90, (int)($_GET['days'] ?? 7)));
        json_out(['ok' => true, 'data' => adm_stats($days)]);

    default:
        http_response_code(400);
        json_out(['ok' => false, 'msg' => '未知 action']);
}
