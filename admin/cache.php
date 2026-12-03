<?php
/**
 * 缓存管理：搜索、单条删除/刷新、批量清理。
 */
require_once __DIR__ . '/lib.php';
adm_guard();

$q     = trim((string)($_GET['q'] ?? ''));
$page  = max(1, (int)($_GET['page'] ?? 1));
$per   = 30;
$rows  = adm_cache_rows();

if ($q !== '') {
    $needle = mb_strtolower($q);
    $rows = array_values(array_filter($rows, function ($r) use ($needle) {
        foreach ([$r['url'], $r['md5'], $r['source']] as $f) {
            if ($f !== '' && mb_strpos(mb_strtolower($f), $needle) !== false) return true;
        }
        return false;
    }));
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!adm_csrf_ok()) {
        adm_flash('页面已过期，操作未执行', 'err');
        adm_redirect('cache.php' . ($q !== '' ? '?q=' . urlencode($q) : ''));
    }
    $act = (string)($_POST['action'] ?? '');
    $back = 'cache.php' . ($q !== '' ? '?q=' . urlencode($q) : '');

    if ($act === 'delete') {
        $md5 = (string)($_POST['md5'] ?? '');
        $ok  = cache_delete($md5);   // 只能调一次：删成功后文件已不存在，第二次必然返回 false
        adm_flash($ok ? '已删除缓存 ' . $md5 : '没找到该缓存（可能已被清理）', $ok ? 'ok' : 'warn');
    } elseif ($act === 'refresh') {
        $md5 = (string)($_POST['md5'] ?? '');
        $meta = meta_read($md5);
        if (!$meta || empty($meta['url'])) {
            adm_flash('该缓存没有源 URL 记录，无法刷新，请直接删除', 'warn');
        } else {
            // 统一目录：刷新只按 md5 定位，不再依赖任何资源站分类
            $dir = cache_store_dir();
            if (!is_dir($dir)) @mkdir($dir, 0755, true);
            $path = $dir . '/' . $md5 . '.m3u8';
            $code = BG($meta['url'], $path);
            if ($code === 200) {
                meta_write($md5, ['url' => $meta['url'], 'source' => '统一引擎', 'created' => time(), 'size' => (int)@filesize($path)]);
                adm_flash('已重新解析并覆盖缓存', 'ok');
            } else {
                adm_flash('刷新失败，返回码 ' . $code, 'err');
            }
        }
    } elseif ($act === 'clear_expired') {
        $ttl = (int)cfg('cache_ttl');
        $n = 0;
        if ($ttl > 0) {
            // 注意：必须用全量清单，不能用被搜索词过滤过的 $rows，
            // 否则「清理过期」会只清当前搜索结果，行为不符合按钮文案。
            foreach (adm_cache_rows() as $r) {
                if ($r['age'] >= $ttl && cache_delete($r['md5'])) $n++;
            }
        }
        adm_flash($n > 0 ? "已清理 $n 条过期缓存" : '没有过期缓存', $n > 0 ? 'ok' : 'warn');
    } elseif ($act === 'clear_all') {
        if (($_POST['confirm'] ?? '') !== 'DELETE') {
            adm_flash('清空确认文字不正确，操作已取消', 'err');
        } else {
            $n = adm_cache_clear();
            adm_flash("已清空 $n 条缓存", 'ok');
        }
    }
    adm_redirect($back);
}

$total = count($rows);
$pages = (int)ceil($total / $per);
$page  = max(1, min($page, max(1, $pages)));
$slice = array_slice($rows, ($page - 1) * $per, $per);
$sum   = adm_cache_summary($rows);

$qs = function ($p) use ($q) {
    return 'cache.php?' . http_build_query(array_filter(['q' => $q, 'page' => $p], function ($v) { return $v !== '' && $v !== null; }));
};

adm_page_start('缓存管理', 'cache');
?>

<div class="grid g4" style="margin-bottom:14px">
    <div class="kpi"><div class="label">条数</div><div class="value"><?= (int)$sum['count'] ?></div></div>
    <div class="kpi"><div class="label">占用</div><div class="value"><?= adm_size($sum['size']) ?></div></div>
    <div class="kpi"><div class="label">已过期</div><div class="value"><?= (int)$sum['expired'] ?></div><div class="hint">TTL <?= (int)cfg('cache_ttl') ?> 秒</div></div>
    <div class="kpi"><div class="label">无来源记录</div><div class="value"><?= (int)$sum['no_meta'] ?></div><div class="hint">旧缓存无法反查链接</div></div>
</div>

<div class="card">
    <h2>
        <span>缓存列表<?= $q !== '' ? '（搜索：' . adm_h($q) . '）' : '' ?></span>
        <span class="sub">共 <?= (int)$total ?> 条</span>
    </h2>

    <form method="get" class="row" style="margin-bottom:12px">
        <input type="text" name="q" value="<?= adm_h($q) ?>" placeholder="按源链接 / md5 搜索" style="max-width:420px">
        <button type="submit">搜索</button>
        <?php if ($q !== ''): ?><a class="btn ghost" href="cache.php">清除搜索</a><?php endif; ?>
    </form>

    <div class="table-wrap">
        <table>
            <thead>
            <tr>
                <th>引擎</th>
                <th>源链接</th>
                <th>大小</th>
                <th>缓存时间</th>
                <th>剩余</th>
                <th style="width:150px">操作</th>
            </tr>
            </thead>
            <tbody>
            <?php if (!$slice): ?>
                <tr><td colspan="6" class="empty">没有匹配的缓存</td></tr>
            <?php endif; ?>
            <?php foreach ($slice as $r): ?>
                <tr>
                    <td><span class="tag brand"><?= adm_h($r['source']) ?></span></td>
                    <td class="url mono" title="<?= adm_h($r['url'] !== '' ? $r['url'] : $r['md5']) ?>">
                        <?php if ($r['url'] !== ''): ?>
                            <a href="<?= adm_h($r['url']) ?>" target="_blank" rel="noreferrer"><?= adm_h($r['url']) ?></a>
                        <?php else: ?>
                            <span style="color:var(--ink-3)"><?= adm_h($r['md5']) ?></span>
                        <?php endif; ?>
                    </td>
                    <td class="mono"><?= adm_size($r['size']) ?></td>
                    <td title="<?= adm_h(adm_dt($r['mtime'])) ?>"><?= adm_ago($r['mtime']) ?></td>
                    <td>
                        <?php if ($r['ttl_left'] < 0): ?>
                            <span class="tag">永不过期</span>
                        <?php elseif ($r['expired']): ?>
                            <span class="tag err">已过期</span>
                        <?php else: ?>
                            <span class="tag ok"><?= (int)$r['ttl_left'] ?>s</span>
                        <?php endif; ?>
                    </td>
                    <td>
                        <form method="post" style="display:inline" onsubmit="return confirm('确定删除这条缓存？');">
                            <input type="hidden" name="_csrf" value="<?= adm_h(adm_csrf()) ?>">
                            <input type="hidden" name="action" value="delete">
                            <input type="hidden" name="md5" value="<?= adm_h($r['md5']) ?>">
                            <button class="btn ghost danger sm" type="submit">删除</button>
                        </form>
                        <?php if ($r['url'] !== ''): ?>
                        <form method="post" style="display:inline" onsubmit="return confirm('重新拉取源站并覆盖这条缓存？');">
                            <input type="hidden" name="_csrf" value="<?= adm_h(adm_csrf()) ?>">
                            <input type="hidden" name="action" value="refresh">
                            <input type="hidden" name="md5" value="<?= adm_h($r['md5']) ?>">
                            <button class="btn ghost sm" type="submit">刷新</button>
                        </form>
                        <?php endif; ?>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>

    <?php if ($pages > 1): ?>
        <div class="pager">
            <?php if ($page > 1): ?><a href="<?= adm_h($qs($page - 1)) ?>">上一页</a><?php endif; ?>
            <span class="cur"><?= (int)$page ?> / <?= (int)$pages ?></span>
            <?php if ($page < $pages): ?><a href="<?= adm_h($qs($page + 1)) ?>">下一页</a><?php endif; ?>
        </div>
    <?php endif; ?>
</div>

<div class="card" style="margin-top:14px">
    <h2>批量操作</h2>
    <div class="row">
        <form method="post" onsubmit="return confirm('清理所有已过期缓存？');">
            <input type="hidden" name="_csrf" value="<?= adm_h(adm_csrf()) ?>">
            <input type="hidden" name="action" value="clear_expired">
            <button class="btn ghost" type="submit">清理过期缓存</button>
        </form>
    </div>
    <hr style="border:0;border-top:1px solid var(--line);margin:14px 0">
    <form method="post" onsubmit="return confirm('这会删除全部缓存文件，确定继续？');">
        <input type="hidden" name="_csrf" value="<?= adm_h(adm_csrf()) ?>">
        <input type="hidden" name="action" value="clear_all">
        <div class="row">
            <input type="text" name="confirm" placeholder="输入 DELETE 确认" style="max-width:200px">
            <button class="btn danger" type="submit">清空全部缓存</button>
        </div>
    </form>
    <p class="note">清空后下一次 API 请求会重新解析源站。缓存目录本身与 .meta 不会删除。</p>
</div>

<?php adm_page_end(); ?>
