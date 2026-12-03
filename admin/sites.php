<?php
/**
 * 支持站点：列出本 API 已适配 / 已收录的影视资源站，以及实测状态。
 */
require_once __DIR__ . '/lib.php';
adm_guard();

$sites = require dirname(__DIR__) . '/sites.php';

$cnt = ['ok' => 0, 'timing' => 0, 'pending' => 0];
foreach ($sites as $s) {
    $st = $s['status'];
    if (isset($cnt[$st])) $cnt[$st]++;
}

$labels = [
    'ok'      => ['已验证', 'ok'],
    'timing'  => ['链接时效', 'warn'],
    'pending' => ['待复核', 'err'],
];

$filter = $_GET['status'] ?? 'all';
if (!isset($labels[$filter])) $filter = 'all';
?>
<?php adm_page_start('支持站点', 'sites'); ?>

<div class="grid g4" style="margin-bottom:14px">
    <div class="kpi">
        <div class="label">收录站点</div>
        <div class="value"><?= count($sites) ?></div>
        <div class="hint">来自 ldddh 影视资源站分类</div>
    </div>
    <div class="kpi">
        <div class="label">已验证</div>
        <div class="value" style="color:var(--ok)"><?= $cnt['ok'] ?></div>
        <div class="hint">实测去广告通过</div>
    </div>
    <div class="kpi">
        <div class="label">链接时效</div>
        <div class="value" style="color:var(--warn)"><?= $cnt['timing'] ?></div>
        <div class="hint">接口可用，样本过期</div>
    </div>
    <div class="kpi">
        <div class="label">待复核</div>
        <div class="value" style="color:var(--err)"><?= $cnt['pending'] ?></div>
        <div class="hint">未取到可用样本</div>
    </div>
</div>

<div class="card">
    <h2>站点清单 <span class="sub">点击状态筛选</span></h2>
    <div class="row" style="margin:4px 0 14px">
        <a class="btn ghost sm" href="?status=all"<?= $filter === 'all' ? ' style="opacity:.5"' : '' ?>>全部 <?= count($sites) ?></a>
        <?php foreach ($labels as $k => $v): ?>
            <a class="btn ghost sm" href="?status=<?= $k ?>"<?= $filter === $k ? ' style="opacity:.5"' : '' ?>><?= $v[0] ?> <?= $cnt[$k] ?></a>
        <?php endforeach; ?>
    </div>

    <table>
        <thead>
            <tr>
                <th>资源站</th>
                <th>官网域名</th>
                <th>采集接口</th>
                <th>引擎</th>
                <th>分片</th>
                <th>状态</th>
                <th>备注</th>
            </tr>
        </thead>
        <tbody>
        <?php foreach ($sites as $s): ?>
            <?php if ($filter !== 'all' && $s['status'] !== $filter) continue; ?>
            <?php $lab = $labels[$s['status']]; ?>
            <tr>
                <td><b><?= adm_h($s['name']) ?></b></td>
                <td class="mono"><?= adm_h($s['site']) ?></td>
                <td class="mono" style="max-width:260px;word-break:break-all"><?= adm_h($s['api']) ?></td>
                <td><?= $s['engine'] !== '' ? '<span class="tag brand">' . adm_h($s['engine']) . '</span>' : '<span class="mono" style="color:var(--ink-3)">—</span>' ?></td>
                <td class="mono"><?= adm_h($s['ext']) ?></td>
                <td><span class="tag <?= $lab[1] ?>"><?= $lab[0] ?></span></td>
                <td class="note" style="margin:0"><?= adm_h($s['note']) ?></td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
</div>

<div class="card" style="margin-top:14px">
    <h2>说明</h2>
    <ul class="note" style="line-height:1.9;margin:0">
        <li>这里是<b>资源站官网名</b>，m3u8 播放走的是各自的 CDN 域名且频繁更换，因此识别靠<b>结构嗅探</b>，不靠这里的域名做硬匹配。</li>
        <li><span class="tag ok">已验证</span>：实测拿到真实 m3u8，嗅探 + 去广告校验均通过。</li>
        <li><span class="tag warn">链接时效</span>：采集接口可用，但返回的 m3u8 链接有时效，本轮样本恰好过期；历史上成功过。</li>
        <li><span class="tag err">待复核</span>：本轮未取到可用样本，<b>不代表引擎不支持</b>——拿到真实播放地址后靠结构嗅探自动识别。</li>
        <li>索尼资源分片为 <code>.jpeg</code> 伪装后缀（本质是 ts 数据），已加入分片扩展名白名单，实测 874 片全保留、0 误删。</li>
        <li>清单维护在 <code>sites.php</code>；体检脚本 <code>survey_sites.php</code> 可逐站取样本复核（采集接口与链接均有时效，结果会波动）。</li>
    </ul>
</div>

<?php adm_page_end(); ?>
