<?php
/**
 * 配置管理：编辑 cache_ttl / 特征码 / 去广告双引擎 / Redis / 代理 / 请求头 / 日志。
 * 只写 config.local.php（覆盖层），不动 config.php 默认值，随时可回滚。
 */
require_once __DIR__ . '/lib.php';

// 恢复默认：必须在任何输出之前处理，且不依赖 session
if (($_GET['reset'] ?? '') === '1') {
    if (is_file(adm_local_path())) {
        @unlink(adm_local_path());
        header('Content-Type: text/html; charset=utf-8');
        echo '<!DOCTYPE html><html><head><meta charset="utf-8"><title>已恢复默认</title></head>';
        echo '<body style="font-family:system-ui,sans-serif;padding:40px;">';
        echo '<h1>配置已恢复默认</h1>';
        echo '<p><a href="config.php">回到配置页</a></p>';
        echo '</body></html>';
        exit;
    } else {
        header('Content-Type: text/html; charset=utf-8');
        echo '<!DOCTYPE html><html><head><meta charset="utf-8"><title>无覆盖配置</title></head>';
        echo '<body style="font-family:system-ui,sans-serif;padding:40px;">';
        echo '<h1>当前没有覆盖配置</h1>';
        echo '<p>无需恢复。</p>';
        echo '<p><a href="config.php">回到配置页</a></p>';
        echo '</body></html>';
        exit;
    }
}

adm_guard();

$errors = [];
$saved  = false;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!adm_csrf_ok()) {
        $errors[] = '页面已过期，请重新提交';
    } else {
        [$ok, $errs] = adm_save_config($_POST);
        if ($ok) {
            adm_flash('配置已保存到 config.local.php，立即生效');
            adm_redirect('config.php');
        }
        $errors = $errs;
    }
}

$c        = cfg();
$localOn  = is_file(adm_local_path());
$sources  = [];
foreach ((array)$c['sources'] as $k => $list) {
    $sources[] = $k . ': ' . implode(',', (array)$list);
}
$sourcesText = implode("\n", $sources);

// 校验失败时回填用户刚提交的值，避免重填
$v = function ($key, $default = '') use ($c) {
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && array_key_exists($key, $_POST)) {
        return (string)$_POST[$key];
    }
    return (string)$default;
};
$chk = function ($key, $default) {
    if ($_SERVER['REQUEST_METHOD'] === 'POST') return !empty($_POST[$key]);
    return (bool)$default;
};

adm_page_start('配置管理', 'config');
?>

<?php if ($errors): ?>
    <div class="flash err">
        保存失败，未写入任何文件：
        <ul><?php foreach ($errors as $e): ?><li><?= adm_h($e) ?></li><?php endforeach; ?></ul>
    </div>
<?php endif; ?>

<form method="post">
<input type="hidden" name="_csrf" value="<?= adm_h(adm_csrf()) ?>">

<div class="grid g2">
    <div class="card">
        <h2>缓存与安全</h2>

        <label class="field">
            <span>缓存有效期 cache_ttl（秒）</span>
            <input type="number" name="cache_ttl" value="<?= adm_h($v('cache_ttl', $c['cache_ttl'])) ?>" min="0" max="86400">
            <span class="desc">0 = 永不过期。注意：源站分片链接带时效参数时，过长的 TTL 会导致「缓存命中但分片 403」，建议 300–600。</span>
        </label>

        <label class="field">
            <span>清理概率 cache_gc_chance（1/N）</span>
            <input type="number" name="cache_gc_chance" value="<?= adm_h($v('cache_gc_chance', $c['cache_gc_chance'])) ?>" min="0" max="10000">
            <span class="desc">每次请求有 1/N 概率清理超过 2×TTL 的文件；0 = 不自动清理。</span>
        </label>

        <div class="check">
            <input type="checkbox" id="bph" name="block_private_hosts" value="1" <?= $chk('block_private_hosts', $c['block_private_hosts']) ? 'checked' : '' ?>>
            <label for="bph"><span>拦截内网 / 回环地址<span class="desc">防 SSRF。除非明确要解析内网源站，否则保持开启。</span></span></label>
        </div>
    </div>

    <div class="card">
        <h2>资源站特征码 <span class="sub">决定分流与缓存子目录</span></h2>
        <label class="field">
            <span>每行一个：<code>代号: 特征串1,特征串2</code></span>
            <textarea name="sources" rows="5" style="min-height:110px"><?= adm_h($v('sources', $sourcesText)) ?></textarea>
            <span class="desc">代号即缓存子目录名（LZ / Ff / Bf）。URL 命中任一特征串即判为该资源站；代号 <code>Ff</code> 走非凡去广告算法，其余走量子/暴风算法。</span>
        </label>
        <p class="note">改这里会影响已有缓存的目录归属，旧缓存仍留在原目录，可到「缓存管理」清理。</p>
    </div>
</div>

<div class="card" style="margin-top:14px">
    <h2>非凡去广告引擎 <span class="sub">两道可单独开关，叠加执行</span></h2>
    <div class="grid g2">
        <div>
            <div class="check">
                <input type="checkbox" id="ffl" name="ff_legacy_regex" value="1" <?= $chk('ff_legacy_regex', $c['ff_ad']['legacy_regex']) ? 'checked' : '' ?>>
                <label for="ffl"><span>旧方案（legacy_regex）<span class="desc">样本原有 6 条固定/通用时长正则，兼容既有站点。关掉可能让老站点漏删广告。</span></span></label>
            </div>
            <div class="check">
                <input type="checkbox" id="ffs" name="ff_segment" value="1" <?= $chk('ff_segment', $c['ff_ad']['segment']) ? 'checked' : '' ?>>
                <label for="ffs"><span>新方案（segment）<span class="desc">按 #EXT-X-DISCONTINUITY 分段，用「分片数 + 段总时长」识别随机时长广告段。</span></span></label>
            </div>
        </div>
        <div>
            <div class="grid g2">
                <label class="field">
                    <span>分片数下限</span>
                    <input type="number" name="ff_min_segments" value="<?= adm_h($v('ff_min_segments', $c['ff_ad']['min_segments'])) ?>" min="1" max="100">
                </label>
                <label class="field">
                    <span>分片数上限</span>
                    <input type="number" name="ff_max_segments" value="<?= adm_h($v('ff_max_segments', $c['ff_ad']['max_segments'])) ?>" min="1" max="200">
                </label>
                <label class="field">
                    <span>段时长下限（秒）</span>
                    <input type="number" step="0.1" name="ff_min_duration" value="<?= adm_h($v('ff_min_duration', $c['ff_ad']['min_duration'])) ?>" min="0" max="3600">
                </label>
                <label class="field">
                    <span>段时长上限（秒）</span>
                    <input type="number" step="0.1" name="ff_max_duration" value="<?= adm_h($v('ff_max_duration', $c['ff_ad']['max_duration'])) ?>" min="0" max="3600">
                </label>
            </div>
            <p class="note">真实非凡站点实测广告段为 5 分片 / 18–22 秒，默认 4–6 片 / 15–25 秒可全部命中且不误删正片。改宽了会误删正片，改窄了会漏删。</p>
        </div>
    </div>
</div>

<div class="card" style="margin-top:14px">
    <h2>量子 / 暴风引擎 <span class="sub">三道依次尝试，失败自动回退</span></h2>
    <div class="grid g2">
        <div>
            <div class="check">
                <input type="checkbox" id="bt" name="bg_tidy" value="1" <?= $chk('bg_tidy', $c['bg_ad']['tidy'] ?? true) ? 'checked' : '' ?>>
                <label for="bt"><span>① 整齐簇（推荐）<span class="desc">正片是「同目录 + 同命名骨架 + 编号连续递增」，广告插进来必然破坏这个规律，簇外的全部删掉。不需要知道是哪个资源站。</span></span></label>
            </div>
            <div class="check">
                <input type="checkbox" id="bn" name="bg_numeric" value="1" <?= $chk('bg_numeric', $c['bg_ad']['numeric'] ?? true) ? 'checked' : '' ?>>
                <label for="bn"><span>② 数字序号识别<span class="desc">正片是 0000000.ts 这种纯数字文件名时启用；簇引擎不适用时作为第二道。</span></span></label>
            </div>
            <div class="check">
                <input type="checkbox" id="bs" name="bg_auto_sniff" value="1" <?= $chk('bg_auto_sniff', $c['bg_ad']['auto_sniff'] ?? true) ? 'checked' : '' ?>>
                <label for="bs"><span>③ 未知域名自动嗅探<span class="desc">特征码不认识的域名，按 playlist 结构判断类型，结果记入学习表，下次直接命中。资源站换域名就靠它。</span></span></label>
            </div>
            <p class="note">三道都不适用时，回退到样本原本的「前缀 + 等长」逻辑；该逻辑若前缀匹配率 &lt;50% 会自动放弃（宁可漏删也不误删）。</p>
        </div>
        <div>
            <div class="grid g3">
                <label class="field">
                    <span>簇判定最小分片数</span>
                    <input type="number" name="bg_tidy_min_segs" value="<?= adm_h($v('bg_tidy_min_segs', $c['bg_ad']['tidy_min_segs'] ?? 10)) ?>" min="3" max="1000">
                </label>
                <label class="field">
                    <span>主簇占比下限（%）</span>
                    <input type="number" step="0.1" name="bg_tidy_min_ratio" value="<?= adm_h($v('bg_tidy_min_ratio', round(($c['bg_ad']['tidy_min_ratio'] ?? 0.85) * 100, 1))) ?>" min="50" max="100">
                </label>
                <label class="field">
                    <span>编号连续率下限（%）</span>
                    <input type="number" step="0.1" name="bg_tidy_min_cont" value="<?= adm_h($v('bg_tidy_min_cont', round(($c['bg_ad']['tidy_min_cont'] ?? 0.90) * 100, 1))) ?>" min="50" max="100">
                </label>
            </div>
            <label class="field">
                <span>广告路径黑名单（逗号或换行分隔）</span>
                <textarea name="bg_ad_paths" rows="3" style="min-height:70px"><?= adm_h($v('bg_ad_paths', implode("\n", (array)($c['bg_ad']['ad_paths'] ?? ['adjump', '/ad/', '/ads/', '/adv/'])))) ?></textarea>
                <span class="desc">路径里出现这些片段的直接判广告。留空则用默认 <code>adjump /ad/ /ads/ /adv/</code>。发现新站用别的目录名（如 <code>/gg/</code>）就加进来。</span>
            </label>
        </div>
    </div>
</div>

<div class="grid g2" style="margin-top:14px">
    <div class="card">
        <h2>限流（Redis）</h2>
        <div class="check">
            <input type="checkbox" id="ro" name="redis_on" value="1" <?= $chk('redis_on', $c['redis_on']) ? 'checked' : '' ?>>
            <label for="ro"><span>启用 Redis 计数限流<span class="desc">需要 PHP redis 扩展；扩展缺失时 API 会直接返回 500 提示，不会静默降级。</span></span></label>
        </div>
        <div class="grid g2">
            <label class="field"><span>主机</span><input type="text" name="redis_host" value="<?= adm_h($v('redis_host', $c['redis']['host'])) ?>"></label>
            <label class="field"><span>端口</span><input type="number" name="redis_port" value="<?= adm_h($v('redis_port', $c['redis']['port'])) ?>" min="1" max="65535"></label>
            <label class="field"><span>密码（可空）</span><input type="password" name="redis_pass" value="<?= adm_h($v('redis_pass', $c['redis']['pass'])) ?>"></label>
            <label class="field"><span>窗口内次数上限</span><input type="number" name="redis_limit" value="<?= adm_h($v('redis_limit', $c['redis']['limit'])) ?>" min="1"></label>
            <label class="field"><span>窗口（秒）</span><input type="number" name="redis_time" value="<?= adm_h($v('redis_time', $c['redis']['time'])) ?>" min="1"></label>
        </div>
    </div>

    <div class="card">
        <h2>代理池</h2>
        <label class="field">
            <span>代理接口地址（留空 = 直连）</span>
            <input type="text" name="proxy_domin" value="<?= adm_h($v('proxy_domin', $c['proxy']['domin'])) ?>" placeholder="https://example.com/ip.php">
            <span class="desc">支持返回 <code>{"data":[{"ip":"1.2.3.4","port":8080}]}</code> 或每行一个 <code>ip:port</code>。</span>
        </label>
        <div class="grid g3">
            <label class="field"><span>重试次数</span><input type="number" name="proxy_py" value="<?= adm_h($v('proxy_py', $c['proxy']['Py'])) ?>" min="0" max="50"></label>
            <label class="field"><span>代理缓存（秒）</span><input type="number" name="proxy_ptime" value="<?= adm_h($v('proxy_ptime', $c['proxy']['Ptime'])) ?>" min="0"></label>
        </div>
        <div class="check">
            <input type="checkbox" id="pr" name="proxy_pr" value="1" <?= $chk('proxy_pr', $c['proxy']['Pr']) ? 'checked' : '' ?>>
            <label for="pr"><span>代理全失败后回退直连</span></label>
        </div>
    </div>
</div>

<div class="grid g2" style="margin-top:14px">
    <div class="card">
        <h2>源站请求</h2>
        <label class="field"><span>伪造 IP（留空 = 随机国内 IP）</span><input type="text" name="req_ip" value="<?= adm_h($v('req_ip', $c['request']['ip'])) ?>" placeholder="1.2.3.4"></label>
        <label class="field"><span>Referer（留空 = 用源 URL）</span><input type="text" name="req_ref" value="<?= adm_h($v('req_ref', $c['request']['ref'])) ?>"></label>
        <label class="field"><span>User-Agent</span><input type="text" name="req_ua" value="<?= adm_h($v('req_ua', $c['request']['ua'])) ?>"></label>
        <label class="field"><span>Cookie（可空）</span><input type="text" name="req_cookie" value="<?= adm_h($v('req_cookie', $c['request']['cookie'])) ?>"></label>
        <div class="grid g2">
            <label class="field"><span>请求超时（秒）</span><input type="number" name="req_timeout" value="<?= adm_h($v('req_timeout', $c['request']['timeout'])) ?>" min="1" max="300"></label>
            <label class="field"><span>连接超时（秒）</span><input type="number" name="req_connect_timeout" value="<?= adm_h($v('req_connect_timeout', $c['request']['connect_timeout'])) ?>" min="1" max="300"></label>
        </div>
    </div>

    <div class="card">
        <h2>后台与日志</h2>
        <div class="check">
            <input type="checkbox" id="al" name="adm_access_log" value="1" <?= $chk('adm_access_log', $c['admin']['access_log']) ? 'checked' : '' ?>>
            <label for="al"><span>记录访问日志<span class="desc">关闭后「总览 / 日志统计」将没有数据。</span></span></label>
        </div>
        <div class="grid g3">
            <label class="field"><span>日志保留天数</span><input type="number" name="adm_log_keep_days" value="<?= adm_h($v('adm_log_keep_days', $c['admin']['log_keep_days'])) ?>" min="1" max="365"></label>
            <label class="field"><span>会话有效期（秒）</span><input type="number" name="adm_session_ttl" value="<?= adm_h($v('adm_session_ttl', $c['admin']['session_ttl'] ?? 1800)) ?>" min="60" max="86400"></label>
            <label class="field"><span>错误日志行数上限</span><input type="number" name="adm_error_log_lines" value="<?= adm_h($v('adm_error_log_lines', $c['admin']['error_log_lines'])) ?>" min="100" max="200000"></label>
        </div>
        <p class="note">
            配置写入 <code>config.local.php</code>（<?= $localOn ? '<span class="tag ok">当前生效</span>' : '<span class="tag">尚未创建</span>' ?>），
            删掉该文件即恢复 <code>config.php</code> 的默认值。
        </p>
        <?php if ($localOn): ?>
            <p class="note"><a href="config.php?reset=1" onclick="return confirm('恢复默认配置？config.local.php 将被删除。');">恢复默认配置</a></p>
        <?php endif; ?>
    </div>
</div>

<div class="form-actions">
    <button type="submit">保存配置</button>
    <a class="btn ghost" href="config.php">放弃修改</a>
</div>
</form>

<?php
// 恢复默认：删除覆盖层
if (isset($_GET['reset']) && $_GET['reset'] === '1') {
    if (is_file(adm_local_path())) {
        @unlink(adm_local_path());
        adm_flash('已恢复默认配置（config.local.php 已删除）');
    } else {
        adm_flash('当前没有覆盖配置', 'warn');
    }
    adm_redirect('config.php');
}
adm_page_end();
?>
