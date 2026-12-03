<?php
/**
 * 首次使用安装向导：环境自检 → 数据库 → 管理员账号 → 完成。
 * 已安装时默认拒绝重装（防止重置账号）；如需重新安装，删除 install.lock。
 * 数据库是增强项，失败不影响 API；账号写入 DB 后文件账号仍保留作回退。
 */
require_once __DIR__ . '/lib.php';

$lockPath  = adm_install_lock_path();
$rawStep   = (int)($_GET['step'] ?? 1);
$step      = max(1, min(5, $rawStep));   // 5 = 完成态
$err       = '';
$hasLock   = is_file($lockPath);

// 安装会话标记：从 step1 起标记"正在安装"，避免 step3 写入账号后被 adm_installed()
// 提前判定为已安装而锁死流程（否则用户永远看不到 step4、装不完）。
$installing = !empty($_SESSION['m3u8_installing']);

// 有安装锁 = 安装真正完成，无条件锁定（裝鎖是最权威的完成标志）。
// 仅有账号无锁 = 兼容旧部署视为已安装；但本次会话正在走向导时不锁。
$locked = $hasLock || (adm_installed() && !$installing);
if ($locked && ($_GET['unlock'] ?? '') !== '1' && $rawStep !== 5) {
    $step = 5;
}

// 仅在明确走向导步骤（1-4）时打标记；完成态(5)或有锁时不打，避免完成后又重新解锁
if ($rawStep >= 1 && $rawStep <= 4 && !$hasLock && ($_GET['unlock'] ?? '') !== '1') {
    $_SESSION['m3u8_installing'] = 1;
}

/* ---------- 环境自检 ---------- */
function inst_env_checks()
{
    $cacheDir = cfg('cache_dir');
    $dataDir  = data_dir();
    $logDir   = log_dir();
    $configDir = $dataDir . '/.cache';   // db.config.php / secrets.php / sqlite 都写这里
    $cacheOk  = is_dir($cacheDir) ? is_writable($cacheDir) : @mkdir($cacheDir, 0755, true);
    $dataOk   = is_dir($dataDir) ? is_writable($dataDir) : @mkdir($dataDir, 0755, true);
    $configOk = is_dir($configDir) ? is_writable($configDir) : @mkdir($configDir, 0755, true);
    $rows = [
        ['PHP 版本', version_compare(PHP_VERSION, '7.4', '>='), PHP_VERSION . '（需 ≥ 7.4，推荐 8.x）'],
        ['PDO 扩展', extension_loaded('pdo'), extension_loaded('pdo') ? '已加载' : '缺失：数据库功能不可用'],
        ['SQLite 驱动', extension_loaded('pdo_sqlite'), extension_loaded('pdo_sqlite') ? '已加载（推荐默认）' : '缺失：如用 MySQL 可忽略'],
        ['MySQL 驱动', extension_loaded('pdo_mysql'), extension_loaded('pdo_mysql') ? '已加载' : '缺失：仅在使用 MySQL 时需要'],
        ['curl 扩展', extension_loaded('curl'), extension_loaded('curl') ? '已加载' : '缺失：无法拉取源站'],
        ['json 扩展', extension_loaded('json'), extension_loaded('json') ? '已加载' : '缺失'],
        ['mbstring 扩展', extension_loaded('mbstring'), extension_loaded('mbstring') ? '已加载' : '缺失：配置校验甲乙'],
        ['session 支持', function_exists('session_start'), function_exists('session_start') ? '可用' : '不可用'],
        ['缓存目录可写', (bool)$cacheOk, $cacheDir],
        ['数据目录可写', (bool)$dataOk, $dataDir],
        ['配置目录可写', (bool)$configOk, $configDir . '（用于写账号/数据库配置；已受 nginx 保护）'],
    ];
    return $rows;
}

/* ---------- 表单处理 ---------- */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && !$locked) {
    if (!adm_csrf_ok()) {
        $err = '页面已过期，请刷新后重试';
    } elseif ($step === 2) {
        $driver = (string)($_POST['driver'] ?? 'sqlite');
        $cfg = ['driver' => $driver];
        if ($driver === 'sqlite') {
            $cfg['sqlite_path'] = data_dir() . '/.cache/m3u8.db';
        } else {
            $cfg['host'] = trim((string)($_POST['db_host'] ?? '127.0.0.1'));
            $cfg['port'] = (int)($_POST['db_port'] ?? 3306);
            $cfg['name'] = trim((string)($_POST['db_name'] ?? ''));
            $cfg['user'] = trim((string)($_POST['db_user'] ?? ''));
            $cfg['pass'] = (string)($_POST['db_pass'] ?? '');
        }
        [$ok, $msg] = db_test($cfg);
        if (!$ok) {
            $err = '数据库连接失败：' . $msg;
        } elseif (!db_config_write($cfg)) {
            $err = '数据库配置写入失败，请检查配置目录（m3u8api-data/.cache）写权限';
        } else {
            // 清掉 PDO 静态连接缓存，让后续用新配置重连
            [$sok, $smsg] = db_schema();
            if (!$sok) {
                @unlink(db_config_path());
                $err = '建表失败：' . $smsg;
            } else {
                adm_redirect('install.php?step=3');
            }
        }
    } elseif ($step === 3) {
        if (!db_ok()) {
            $err = '数据库未就绪，请返回第 2 步';
        } else {
            $user = trim((string)($_POST['user'] ?? ''));
            $pass = (string)($_POST['pass'] ?? '');
            $pass2 = (string)($_POST['pass2'] ?? '');
            if (!preg_match('/^[A-Za-z0-9_]{3,32}$/', $user)) {
                $err = '账号需 3-32 位字母、数字或下划线';
            } elseif (strlen($pass) < 6) {
                $err = '密码至少 6 位';
            } elseif ($pass !== $pass2) {
                $err = '两次输入的密码不一致';
            } else {
                $hash = password_hash($pass, PASSWORD_DEFAULT);
                if (!adm_secrets_db_write($user, $hash)) {
                    $err = '账号写入数据库失败';
                } else {
                    // 同步落一份文件账号作回退：DB 未来故障时仍能登录（红线：DB 是增强不是依赖）
                    @adm_secrets_write(['user' => $user, 'pass' => $hash]);
                    adm_redirect('install.php?step=4');
                }
            }
        }
    } elseif ($step === 4) {
        $dir = dirname($lockPath);
        if (!is_dir($dir)) @mkdir($dir, 0755, true);
        $info = [
            'installed_at' => date('Y-m-d H:i:s'),
            'php'          => PHP_VERSION,
            'db_driver'    => (string)(db_config()['driver'] ?? 'none'),
        ];
        if (@file_put_contents($lockPath, json_encode($info, JSON_UNESCAPED_UNICODE), LOCK_EX) === false) {
            $err = '安装锁写入失败，请检查数据目录权限';
        } else {
            unset($_SESSION['m3u8_installing']);  // 安装完成，解除会话标记
            adm_redirect('install.php?step=5');
        }
    }
}

$csrf   = adm_csrf();
$env    = inst_env_checks();
$dbCfg  = db_config();
$driver = (string)($dbCfg['driver'] ?? 'sqlite');
$adminExists = !empty(adm_secrets()['user']);
?>
<!DOCTYPE html>
<html lang="zh-CN">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title>首次安装 · m3u8 去广告后台</title>
<link rel="stylesheet" href="assets/style.css?v=1">
<style>
.inst-wrap{max-width:760px;margin:36px auto;padding:0 16px}
.inst-head{text-align:center;margin-bottom:22px}
.inst-head b{font-size:26px;letter-spacing:.5px}
.inst-head p{color:var(--ink-3);margin:6px 0 0;font-size:13px}
.steps{display:flex;gap:6px;justify-content:center;margin:0 0 20px;flex-wrap:wrap}
.steps span{padding:6px 14px;border-radius:20px;font-size:12px;background:#eef0f3;color:var(--ink-3)}
.steps span.on{background:var(--brand);color:#fff}
.steps span.done{background:var(--ok-bg);color:var(--ok)}
.inst-foot{text-align:center;color:var(--ink-3);font-size:12px;margin-top:20px}
.big-ok{font-size:40px;color:var(--ok);text-align:center;margin:6px 0}
</style>
</head>
<body>
<div class="inst-wrap">
  <div class="inst-head"><b>m3u8 去广告</b><p>首次使用安装向导</p></div>
  <div class="steps">
    <span class="<?= $step===1?'on':($step>1?'done':'') ?>">1 环境自检</span>
    <span class="<?= $step===2?'on':($step>2?'done':'') ?>">2 数据库</span>
    <span class="<?= $step===3?'on':($step>3?'done':'') ?>">3 管理员账号</span>
    <span class="<?= $step===4?'on':($step>4?'done':'') ?>">4 完成</span>
  </div>

  <?php if ($err): ?><div class="flash err"><?= adm_h($err) ?></div><?php endif; ?>

  <?php if ($step === 5): ?>
    <div class="card" style="text-align:center">
      <div class="big-ok">✓</div>
      <h2 style="justify-content:center">安装已完成</h2>
      <?php if (is_file($lockPath)): ?>
        <p class="note">检测到安装锁（<?= adm_h((string)(@json_decode((string)@file_get_contents($lockPath), true)['installed_at'] ?? '已安装')) ?>），为保护现有账号，安装向导已锁定。</p>
      <?php elseif (!empty(adm_secrets()['user'])): ?>
        <p class="note">检测到已设置的后台账号，视为已完成安装。为保护现有账号，安装向导已锁定。如需重装，请先删除账号配置。</p>
      <?php else: ?>
        <p class="note">所有配置已写入，数据库类型：<?= adm_h($driver) ?>。</p>
      <?php endif; ?>
      <div class="form-actions" style="justify-content:center">
        <a class="btn" href="login.php">进入后台登录</a>
      </div>
    </div>

  <?php elseif ($step === 1): ?>
    <div class="card">
      <h2>环境自检 <span class="sub">请确认全部为"正常"再继续</span></h2>
      <table>
        <thead><tr><th>检查项</th><th>状态</th><th>说明</th></tr></thead>
        <tbody>
        <?php foreach ($env as $c): ?>
          <tr>
            <td><?= adm_h($c[0]) ?></td>
            <td><?= $c[1] ? '<span class="tag ok">正常</span>' : '<span class="tag err">异常</span>' ?></td>
            <td class="mono"><?= adm_h($c[2]) ?></td>
          </tr>
        <?php endforeach; ?>
        </tbody>
      </table>
      <p class="note">数据库为增强功能：即使数据库故障，API 解析与播放地址返回也不受影响；后台账号与统计会自动回退到文件存储。</p>
      <div class="form-actions">
        <a class="btn" href="install.php?step=2">下一步：数据库设置</a>
      </div>
    </div>

  <?php elseif ($step === 2): ?>
    <form method="post">
      <input type="hidden" name="_csrf" value="<?= adm_h($csrf) ?>">
      <div class="card">
        <h2>数据库设置 <span class="sub">推荐 SQLite，零运维</span></h2>
        <label class="field">
          <span>数据库类型</span>
          <select name="driver" id="dbdriver" onchange="document.getElementById('mysqlbox').style.display=this.value==='mysql'?'block':'none'">
            <option value="sqlite" <?= $driver==='sqlite'?'selected':'' ?>>SQLite（推荐：单文件、无需另装服务）</option>
            <option value="mysql" <?= $driver==='mysql'?'selected':'' ?>>MySQL（需已有数据库与账号）</option>
          </select>
          <span class="desc">SQLite 数据库文件将存放在数据目录内，已被 nginx 保护，外部无法下载。</span>
        </label>
        <div id="mysqlbox" style="display:<?= $driver==='mysql'?'block':'none' ?>">
          <div class="grid g2">
            <label class="field"><span>主机</span><input type="text" name="db_host" value="<?= adm_h($dbCfg['host'] ?? '127.0.0.1') ?>"></label>
            <label class="field"><span>端口</span><input type="number" name="db_port" value="<?= adm_h($dbCfg['port'] ?? 3306) ?>"></label>
            <label class="field"><span>数据库名</span><input type="text" name="db_name" value="<?= adm_h($dbCfg['name'] ?? '') ?>"></label>
            <label class="field"><span>用户名</span><input type="text" name="db_user" value="<?= adm_h($dbCfg['user'] ?? '') ?>"></label>
          </div>
          <label class="field"><span>密码</span><input type="password" name="db_pass" value=""></label>
        </div>
        <div class="form-actions">
          <a class="btn ghost" href="install.php?step=1">上一步</a>
          <button type="submit">测试连接并建表</button>
        </div>
      </div>
    </form>

  <?php elseif ($step === 3): ?>
    <form method="post">
      <input type="hidden" name="_csrf" value="<?= adm_h($csrf) ?>">
      <div class="card">
        <h2>设置管理员账号 <span class="sub">数据库已就绪</span></h2>
        <?php if ($adminExists): ?><div class="flash warn">检测到已有账号，提交将覆盖为新的管理员账号。</div><?php endif; ?>
        <label class="field"><span>账号</span><input type="text" name="user" required autocomplete="off" placeholder="3-32 位字母/数字/下划线"></label>
        <label class="field"><span>密码</span><input type="password" name="pass" required autocomplete="new-password" placeholder="至少 6 位"></label>
        <label class="field"><span>确认密码</span><input type="password" name="pass2" required autocomplete="new-password"></label>
        <div class="form-actions">
          <a class="btn ghost" href="install.php?step=2">上一步</a>
          <button type="submit">保存账号</button>
        </div>
      </div>
    </form>

  <?php elseif ($step === 4): ?>
    <div class="card">
      <h2>准备完成</h2>
      <p>数据库、管理员账号均已就绪。点击下方按钮写入安装锁并完成安装。</p>
      <form method="post">
        <input type="hidden" name="_csrf" value="<?= adm_h($csrf) ?>">
        <div class="form-actions">
          <a class="btn ghost" href="install.php?step=3">上一步</a>
          <button type="submit">完成安装</button>
        </div>
      </form>
    </div>
  <?php endif; ?>

  <div class="inst-foot">m3u8 去广告后台 · 安装向导</div>
</div>
</body>
</html>
