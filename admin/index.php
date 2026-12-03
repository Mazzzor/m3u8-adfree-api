<?php
/**
 * 后台总览：缓存规模、今日请求与命中率、近 7 天趋势、环境自检。
 */
require_once __DIR__ . '/lib.php';
adm_guard();

$rows    = adm_cache_rows();
$sum     = adm_cache_summary($rows);
$st      = adm_stats(7);
$today   = end($st['days']) ?: ['total' => 0, 'hit' => 0, 'errors' => 0];
$errors  = adm_error_tail(8);
$localOn = is_file(adm_local_path());
$maxDay  = 1;
foreach ($st['days'] as $d) { if ($d['total'] > $maxDay) $maxDay = $d['total']; }

$dbDriver = (string)(db_config()['driver'] ?? '');
$dbState  = db_ok();
$checks = [
    ['缓存目录可写', is_writable(cfg('cache_dir')), cfg('cache_dir')],
    ['日志目录可写', is_writable(log_dir()), log_dir()],
    ['curl 扩展', extension_loaded('curl'), extension_loaded('curl') ? '已加载' : '缺失，无法拉取源站'],
    ['redis 扩展', extension_loaded('redis'), cfg('redis_on') ? (extension_loaded('redis') ? '已加载' : '开关已开但扩展缺失') : '未启用'],
    ['后台密码', !empty(adm_secrets()['user']), !empty(adm_secrets()['user']) ? '已设置' : '缺失'],
    ['数据库', $dbState, $dbDriver === '' ? '未配置（文件存储，功能不受影响）' : ($dbDriver . ' · ' . ($dbState ? '连接正常' : '连接失败，已回退文件'))],
];

adm_page_start('总览', 'index');
?>

<div class="grid g4" style="margin-bottom:14px">
    <div class="kpi">
        <div class="label">缓存文件</div>
        <div class="value"><?= (int)$sum['count'] ?></div>
        <div class="hint">占用 <?= adm_size($sum['size']) ?><?= $sum['expired'] ? ' · 已过期 ' . (int)$sum['expired'] : '' ?></div>
    </div>
    <div class="kpi">
        <div class="label">今日请求</div>
        <div class="value"><?= (int)$today['total'] ?></div>
        <div class="hint">错误 <?= (int)$today['errors'] ?> 次</div>
    </div>
    <div class="kpi">
        <div class="label">近 7 天命中率</div>
        <div class="value"><?= number_format($st['hit_rate'] * 100, 1) ?>%</div>
        <div class="hint">命中 <?= (int)$st['hit'] ?> / 共 <?= (int)$st['total'] ?></div>
    </div>
    <div class="kpi">
        <div class="label">平均响应</div>
        <div class="value"><?= (int)$st['avg_ms'] ?> ms</div>
        <div class="hint">缓存有效期 <?= (int)cfg('cache_ttl') ?> 秒</div>
    </div>
</div>

<div class="grid g3" style="margin-bottom:14px">
    <div class="card" style="grid-column: span 2">
        <h2>近 7 天请求量 <span class="sub">按天统计，来自访问日志</span></h2>
        <?php if ($st['total'] === 0): ?>
            <div class="empty">暂无访问记录（API 尚未被调用，或日志开关已关闭）</div>
        <?php else: ?>
            <div class="bars">
                <?php foreach ($st['days'] as $d): ?>
                    <div class="bar" title="<?= adm_h($d['date']) ?>：<?= (int)$d['total'] ?> 次">
                        <i style="height:<?= max(2, (int)round($d['total'] / $maxDay * 84)) ?>px"></i>
                        <em><?= adm_h(substr($d['date'], 5)) ?></em>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </div>

    <div class="card">
        <h2>缓存分布</h2>
        <?php if (!$sum['by_source']): ?>
            <div class="empty">还没有缓存文件</div>
        <?php else: ?>
            <table>
                <thead><tr><th>资源站</th><th>条数</th><th>占用</th></tr></thead>
                <tbody>
                <?php foreach ($sum['by_source'] as $s => $v): ?>
                    <tr>
                        <td><span class="tag brand"><?= adm_h($s) ?></span></td>
                        <td><?= (int)$v['count'] ?></td>
                        <td><?= adm_size($v['size']) ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        <?php endif; ?>
        <?php if ($sum['no_meta'] > 0): ?>
            <p class="note">有 <?= (int)$sum['no_meta'] ?> 条缓存没有源 URL 记录（旧数据），后台无法按链接搜索。</p>
        <?php endif; ?>
    </div>
</div>

<div class="grid g2">
    <div class="card">
        <h2>环境自检</h2>
        <table>
            <tbody>
            <?php foreach ($checks as $c): ?>
                <tr>
                    <td style="width:120px"><?= adm_h($c[0]) ?></td>
                    <td>
                        <?php if ($c[1]): ?>
                            <span class="tag ok">正常</span>
                        <?php else: ?>
                            <span class="tag err">异常</span>
                        <?php endif; ?>
                        <span class="mono" style="color:var(--ink-3);margin-left:6px"><?= adm_h((string)$c[2]) ?></span>
                    </td>
                </tr>
            <?php endforeach; ?>
            <tr>
                <td>配置来源</td>
                <td>
                    <?php if ($localOn): ?>
                        <span class="tag brand">后台覆盖</span>
                        <span class="note" style="margin:0 0 0 6px">config.local.php</span>
                    <?php else: ?>
                        <span class="tag">默认值</span>
                        <span class="note" style="margin:0 0 0 6px">config.php</span>
                    <?php endif; ?>
                </td>
            </tr>
            <tr>
                <td>PHP</td>
                <td class="mono"><?= adm_h(PHP_VERSION) ?></td>
            </tr>
            </tbody>
        </table>
    </div>

    <div class="card">
        <h2>最近错误日志 <span class="sub">debug.log</span></h2>
        <?php if (!$errors): ?>
            <div class="empty">没有错误记录（只有 M3U8_DEBUG=1 时才会写这个日志）</div>
        <?php else: ?>
            <pre><?= adm_h(implode("\n", $errors)) ?></pre>
            <p class="note"><a href="logs.php">查看完整日志 →</a></p>
        <?php endif; ?>
    </div>
</div>

<div class="card" style="margin-top:14px">
    <h2>快捷操作</h2>
    <div class="row">
        <a class="btn ghost" href="cache.php">管理缓存</a>
        <a class="btn ghost" href="config.php">修改配置</a>
        <a class="btn ghost" href="test.php">在线解析测试</a>
        <a class="btn ghost" href="sites.php">支持站点</a>
        <a class="btn ghost" href="../index.php?url=" target="_blank">打开 API 入口</a>
    </div>
</div>

<?php adm_page_end(); ?>
