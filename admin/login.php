<?php
/**
 * 后台登录：密码校验 + 失败限速 + 会话建立。
 */
require_once __DIR__ . '/lib.php';

// 首次使用：未安装强制进入安装向导
if (!adm_installed()) {
    adm_redirect('install.php');
}

// 已登录直接进后台
if (adm_user() !== null) {
    adm_redirect('index.php');
}

$ip    = getip();
$err   = '';
$lock  = adm_lock_state($ip);
$locked = $lock['until'] > time();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!adm_csrf_ok()) {
        $err = '页面已过期，请重新提交';
    } elseif ($locked) {
        $err = '尝试过于频繁，请 ' . max(1, (int)ceil(($lock['until'] - time()) / 60)) . ' 分钟后再试';
    } else {
        $u = trim((string)($_POST['user'] ?? ''));
        $p = (string)($_POST['pass'] ?? '');
        $s = adm_secrets();
        $okUser = isset($s['user']) && is_string($s['user']) && hash_equals($s['user'], $u);
        $okPass = isset($s['pass']) && is_string($s['pass']) && password_verify($p, $s['pass']);

        if ($okUser && $okPass) {
            adm_lock_clear($ip);
            adm_login($u, $s['pass']);
            adm_flash('登录成功');
            adm_redirect('index.php');
        }
        $st = adm_lock_fail($ip);
        $err = '账号或密码错误';
        if ($st['until'] > time()) $err .= '，已锁定 15 分钟';
    }
}

$csrf = adm_csrf();
?>
<!DOCTYPE html>
<html lang="zh-CN">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title>登录 · m3u8 去广告后台</title>
<link rel="stylesheet" href="assets/style.css?v=1">
</head>
<body class="login-body">
<form class="login-card" method="post" autocomplete="off">
    <div class="login-brand"><b>m3u8</b><span>去广告后台</span></div>
    <?php if ($err): ?><div class="flash err"><?= adm_h($err) ?></div><?php endif; ?>
    <?php if ($locked): ?><div class="flash warn">该 IP 已临时锁定，请稍后再试</div><?php endif; ?>
    <label>账号
        <input type="text" name="user" value="" required <?= $locked ? 'disabled' : '' ?> autofocus>
    </label>
    <label>密码
        <input type="password" name="pass" value="" required <?= $locked ? 'disabled' : '' ?>>
    </label>
    <input type="hidden" name="_csrf" value="<?= adm_h($csrf) ?>">
    <button type="submit" <?= $locked ? 'disabled' : '' ?>>登录</button>
    <p class="login-tip">连续 5 次失败将锁定该 IP 15 分钟；会话 30 分钟无操作自动退出。</p>
</form>
</body>
</html>
