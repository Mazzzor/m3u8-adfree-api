<?php
/**
 * 在线解析测试：输入源 URL → 跑全流程（默认不落盘）→ 展示去广告前后对比与结果预览。
 * 可选「写入缓存」，把结果直接写进 DADCache，便于播放器立刻验证。
 */
require_once __DIR__ . '/lib.php';
adm_guard();

$url    = '';
$doWrite = false;
$res    = null;
$error  = '';
$elapsed = 0;
$written = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!adm_csrf_ok()) {
        $error = '页面已过期，请重新提交';
    } else {
        $url     = trim((string)($_POST['url'] ?? ''));
        $doWrite = !empty($_POST['write']);
        if ($url === '') {
            $error = '请输入 m3u8 链接';
        } elseif (stripos($url, '.m3u8') === false) {
            $error = '链接里没有 .m3u8，不像播放列表地址';
        } elseif (!validate_url($url)) {
            $error = '链接不合法，或指向内网 / 回环地址（已被 block_private_hosts 拦截）';
        } else {
            $t0 = microtime(true);
            $res = m3u8_prepare($url);
            $elapsed = (int)round((microtime(true) - $t0) * 1000);

            if ($res['code'] !== 200) {
                $error = $res['error'] . '（code=' . $res['code'] . '）';
            } elseif ($doWrite) {
                // 统一目录：写入只按 md5 定位，不再依赖任何资源站分类
                $dir = cache_store_dir();
                if (!is_dir($dir)) @mkdir($dir, 0755, true);
                $md5  = md5($url);
                $path = $dir . '/' . $md5 . '.m3u8';
                $tmp  = $path . '.tmp' . getmypid();
                $okW  = @file_put_contents($tmp, $res['content']) !== false && @rename($tmp, $path);
                if ($okW) {
                    meta_write($md5, [
                        'url'     => $url,
                        'source'  => '统一引擎',
                        'created' => time(),
                        'size'    => (int)@filesize($path),
                    ]);
                    $written = domain() . cache_store_url_base() . $md5 . '.m3u8';
                } else {
                    @unlink($tmp);
                    $error = '写入缓存失败，请检查 DADCache 目录权限';
                }
            }
        }
    }
}

$st = $res['stats'] ?? [];

adm_page_start('在线解析测试', 'test');
?>

<div class="card">
    <h2>解析一条源地址 <span class="sub">真正发起网络请求，耗时取决于源站</span></h2>
    <form method="post">
        <input type="hidden" name="_csrf" value="<?= adm_h(adm_csrf()) ?>">
        <label class="field">
            <span>源 m3u8 地址（一级 index.m3u8 或二级 mixed.m3u8 都可以）</span>
            <input type="text" name="url" value="<?= adm_h($url) ?>" placeholder="https://vip.ffzy-plays.com/20261005/59102_540ce18c/index.m3u8" autofocus>
            <span class="desc">会走与 API 完全相同的流程：拉取 → 一级找二级 → 去广告 → 相对路径补全。</span>
        </label>
        <div class="check">
            <input type="checkbox" id="w" name="write" value="1" <?= $doWrite ? 'checked' : '' ?>>
            <label for="w"><span>同时写入缓存<span class="desc">用这个 URL 的 md5 作为文件名。注意：只有客户端请求的 URL 完全一致时才会命中同一条缓存。</span></span></label>
        </div>
        <div class="form-actions"><button type="submit">开始解析</button></div>
    </form>
</div>

<?php if ($error !== ''): ?>
    <div class="flash err" style="margin-top:14px"><?= adm_h($error) ?></div>
<?php endif; ?>

<?php if ($written !== null): ?>
    <div class="flash ok" style="margin-top:14px">
        已写入缓存：<a href="<?= adm_h($written) ?>" target="_blank" rel="noreferrer" class="mono"><?= adm_h($written) ?></a>
    </div>
<?php endif; ?>

<?php if ($res !== null && $res['code'] === 200): ?>
    <div class="grid g4" style="margin-top:14px">
        <div class="kpi"><div class="label">输入分片</div><div class="value"><?= (int)($st['ts_input'] ?? 0) ?></div><div class="hint">去广告前</div></div>
        <div class="kpi"><div class="label">输出分片</div><div class="value"><?= (int)($st['ts_output'] ?? 0) ?></div><div class="hint">去广告后</div></div>
        <div class="kpi"><div class="label">删除分片</div><div class="value"><?= max(0, (int)($st['ts_input'] ?? 0) - (int)($st['ts_output'] ?? 0)) ?></div><div class="hint">占 <?= ($st['ts_input'] ?? 0) > 0 ? number_format((1 - (int)$st['ts_output'] / max(1, (int)$st['ts_input'])) * 100, 1) : '0.0' ?>%</div></div>
        <div class="kpi"><div class="label">耗时</div><div class="value"><?= (int)$elapsed ?> ms</div><div class="hint">含两次网络请求</div></div>
    </div>

    <div class="grid g2" style="margin-top:14px">
        <div class="card">
            <h2>处理详情</h2>
            <table>
                <tbody>
                <tr><td style="width:120px">处理引擎</td><td><span class="tag brand">统一引擎</span></td></tr>
                <tr><td>内部策略</td><td class="mono"><?= adm_h($st['engine'] ?? '-') ?> <span class="note">· 引擎内部实现，仅调试可见</span></td></tr>
                <?php if (($st['engine'] ?? '') === 'FfTXT'): ?>
                    <tr><td>旧正则删除</td><td><?= (int)($st['regex_dropped'] ?? 0) ?> 个分片</td></tr>
                    <tr><td>分段识别删除</td><td><?= (int)($st['segment_dropped'] ?? 0) ?> 个分片 / 命中 <?= (int)($st['segment_hit'] ?? 0) ?> 段</td></tr>
                <?php else: ?>
                    <tr><td>前缀识别</td><td class="mono"><?= adm_h($st['prefix'] ?? '（空）') ?></td></tr>
                    <tr><td>占位删除</td><td><?= (int)($st['dropped'] ?? 0) ?> 个分片</td></tr>
                <?php endif; ?>
                <tr><td>二级地址</td><td class="mono" style="word-break:break-all"><?= $res['target'] !== '' ? adm_h($res['target']) : '<span class="note">无（本身就是二级）</span>' ?></td></tr>
                <tr><td>原始大小</td><td><?= adm_size((int)($st['body_len'] ?? 0)) ?></td></tr>
                <tr><td>输出大小</td><td><?= adm_size(strlen($res['content'])) ?> / <?= (int)($st['lines'] ?? 0) ?> 行</td></tr>
                </tbody>
            </table>
        </div>

        <div class="card">
            <h2>结果预览 <span class="sub">前 60 行</span></h2>
            <pre><?= adm_h(implode("\n", array_slice(explode("\n", $res['content']), 0, 60))) ?></pre>
            <p class="note">
                完整内容：
                <a href="api.php?action=download&amp;url=<?= adm_h(urlencode($url)) ?>">下载 .m3u8</a>
            </p>
        </div>
    </div>
<?php endif; ?>

<?php adm_page_end(); ?>
