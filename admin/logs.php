<?php
/**
 * 日志统计：访问日志按天查看（分页）、错误日志尾部、按天汇总。
 */
require_once __DIR__ . '/lib.php';
adm_guard();

$files   = adm_access_files();
$date    = (string)($_GET['date'] ?? '');
$page    = max(1, (int)($_GET['page'] ?? 1));
if ($date === '' && $files) $date = $files[0]['date'];
if ($date !== '' && !preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) $date = '';

$tab   = ($_GET['tab'] ?? 'access') === 'error' ? 'error' : 'access';
$per   = 50;
$data  = $date !== '' ? adm_log_entries($date, $page, $per) : ['rows' => [], 'total' => 0, 'pages' => 0, 'page' => 1];
$errs  = adm_error_tail((int)(cfg('admin')['error_log_lines'] ?? 200));
$errs  = array_slice($errs, -200);
$st    = adm_stats(1);

// 当天汇总
$dayHit = 0; $dayErr = 0; $dayMs = 0;
foreach ($data['rows'] as $r) {
    if (!empty($r['hit'])) $dayHit++;
    if ((int)($r['code'] ?? 0) !== 200) $dayErr++;
    $dayMs += (int)($r['ms'] ?? 0);
}
$rowsShown = count($data['rows']);

$qs = function ($p, $d = null) use ($date, $tab) {
    return 'logs.php?' . http_build_query(array_filter([
        'date' => $d ?? $date,
        'page' => $p,
        'tab'  => $tab,
    ], function ($v) { return $v !== '' && $v !== null; }));
};

adm_page_start('日志统计', 'logs');
?>

<div class="card">
    <h2>日志文件 <span class="sub">按天滚动，保留 <?= (int)cfg('admin')['log_keep_days'] ?> 天</span></h2>
    <?php if (!$files): ?>
        <div class="empty">还没有访问日志。API 被调用后会自动生成 access-YYYY-MM-DD.log。</div>
    <?php else: ?>
        <div class="row">
            <?php foreach ($files as $f): ?>
                <a class="btn <?= $f['date'] === $date ? '' : 'ghost' ?> sm"
                   href="logs.php?date=<?= adm_h($f['date']) ?>&tab=access">
                    <?= adm_h($f['date']) ?> · <?= adm_size($f['size']) ?>
                </a>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
</div>

<div class="row" style="margin:14px 0 10px">
    <a class="btn <?= $tab === 'access' ? '' : 'ghost' ?> sm" href="<?= adm_h($qs(1)) ?>">访问日志</a>
    <a class="btn <?= $tab === 'error' ? '' : 'ghost' ?> sm" href="logs.php?date=<?= adm_h($date) ?>&tab=error">错误日志</a>
</div>

<?php if ($tab === 'access'): ?>
    <div class="grid g4" style="margin-bottom:14px">
        <div class="kpi"><div class="label">当天请求</div><div class="value"><?= (int)$data['total'] ?></div></div>
        <div class="kpi"><div class="label">本页命中</div><div class="value"><?= (int)$dayHit ?><span style="font-size:13px;color:var(--ink-3)"> / <?= (int)$rowsShown ?></span></div></div>
        <div class="kpi"><div class="label">本页非 200</div><div class="value"><?= (int)$dayErr ?></div></div>
        <div class="kpi"><div class="label">本页平均耗时</div><div class="value"><?= $rowsShown > 0 ? (int)round($dayMs / $rowsShown) : 0 ?><span style="font-size:13px;color:var(--ink-3)"> ms</span></div></div>
    </div>

    <div class="card">
        <h2>
            <span><?= adm_h($date ?: '无日期') ?> 访问明细</span>
            <span class="sub">第 <?= (int)$data['page'] ?> / <?= max(1, (int)$data['pages']) ?> 页</span>
        </h2>
        <div class="table-wrap">
            <table>
                <thead>
                <tr><th>时间</th><th>IP</th><th>资源站</th><th>结果</th><th>命中</th><th>耗时</th></tr>
                </thead>
                <tbody>
                <?php if (!$data['rows']): ?>
                    <tr><td colspan="6" class="empty">这一天没有记录</td></tr>
                <?php endif; ?>
                <?php foreach ($data['rows'] as $r): ?>
                    <tr>
                        <td class="mono"><?= adm_h(date('m-d H:i:s', (int)($r['t'] ?? 0))) ?></td>
                        <td class="mono"><?= adm_h((string)($r['ip'] ?? '-')) ?></td>
                        <td><?= ($r['source'] ?? '') !== '' ? '<span class="tag brand">' . adm_h((string)$r['source']) . '</span>' : '<span class="tag">-</span>' ?></td>
                        <td>
                            <?php $code = (int)($r['code'] ?? 0); ?>
                            <span class="tag <?= $code === 200 ? 'ok' : ($code >= 500 ? 'err' : 'warn') ?>"><?= (int)$code ?></span>
                        </td>
                        <td><?= !empty($r['hit']) ? '<span class="tag ok">缓存</span>' : '<span class="tag">解析</span>' ?></td>
                        <td class="mono"><?= (int)($r['ms'] ?? 0) ?> ms</td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>

        <?php if ($data['pages'] > 1): ?>
            <div class="pager">
                <?php if ($data['page'] > 1): ?><a href="<?= adm_h($qs($data['page'] - 1)) ?>">上一页</a><?php endif; ?>
                <span class="cur"><?= (int)$data['page'] ?> / <?= (int)$data['pages'] ?></span>
                <?php if ($data['page'] < $data['pages']): ?><a href="<?= adm_h($qs($data['page'] + 1)) ?>">下一页</a><?php endif; ?>
            </div>
        <?php endif; ?>

        <?php if ($date !== '' && is_file(log_dir() . '/access-' . $date . '.log')): ?>
            <p class="note"><a href="api.php?action=log_download&amp;date=<?= adm_h($date) ?>">下载当天完整日志</a></p>
        <?php endif; ?>
    </div>

    <div class="card" style="margin-top:14px">
        <h2>访问来源 Top <span class="sub">近 7 天</span></h2>
        <?php $s7 = adm_stats(7); ?>
        <div class="grid g2">
            <div>
                <table>
                    <thead><tr><th>IP</th><th>次数</th></tr></thead>
                    <tbody>
                    <?php if (!$s7['ips']): ?>
                        <tr><td colspan="2" class="empty">暂无数据</td></tr>
                    <?php endif; ?>
                    <?php foreach ($s7['ips'] as $ip => $n): ?>
                        <tr><td class="mono"><?= adm_h($ip) ?></td><td><?= (int)$n ?></td></tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
            <div>
                <table>
                    <thead><tr><th>资源站</th><th>次数</th></tr></thead>
                    <tbody>
                    <?php if (!$s7['sources']): ?>
                        <tr><td colspan="2" class="empty">暂无数据</td></tr>
                    <?php endif; ?>
                    <?php foreach ($s7['sources'] as $s => $n): ?>
                        <tr><td><span class="tag brand"><?= adm_h($s) ?></span></td><td><?= (int)$n ?></td></tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>

<?php else: ?>
    <div class="card">
        <h2>错误日志 <span class="sub">debug.log 最近 200 行</span></h2>
        <?php if (!$errs): ?>
            <div class="empty">
                没有错误记录。只有以 <code>M3U8_DEBUG=1</code> 启动 PHP（或 Web 服务器环境变量里设置）时，
                才会把错误写进 <code>m3u8-api/debug.log</code>。
            </div>
        <?php else: ?>
            <pre><?= adm_h(implode("\n", $errs)) ?></pre>
            <p class="note">完整文件：<code><?= adm_h(dirname(__DIR__) . '/debug.log') ?></code>（建议定期清空）</p>
        <?php endif; ?>
    </div>

    <div class="card" style="margin-top:14px">
        <h2>近 1 天状态码分布</h2>
        <table>
            <thead><tr><th>状态码</th><th>次数</th></tr></thead>
            <tbody>
            <?php if (!$st['codes']): ?>
                <tr><td colspan="2" class="empty">暂无数据</td></tr>
            <?php endif; ?>
            <?php foreach ($st['codes'] as $code => $n): ?>
                <tr>
                    <td><span class="tag <?= (int)$code === 200 ? 'ok' : ((int)$code >= 500 ? 'err' : 'warn') ?>"><?= adm_h($code) ?></span></td>
                    <td><?= (int)$n ?></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
<?php endif; ?>

<?php adm_page_end(); ?>
