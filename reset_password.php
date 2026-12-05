<?php
require_once __DIR__ . '/config/db.php';
sec_ensure_tables();

$token = trim((string)($_GET['token'] ?? $_POST['token'] ?? ''));
$error = '';
$done = false;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $newPass = (string)($_POST['password'] ?? '');
    $confirm = (string)($_POST['password_confirm'] ?? '');
    if (!sec_verify_csrf()) {
        $error = 'Your session expired. Please refresh and try again.';
    } elseif ($newPass !== $confirm) {
        $error = 'Passwords do not match.';
    } else {
        $res = sec_consume_password_reset($token, $newPass);
        if (!empty($res['success'])) {
            $done = true;
        } else {
            $error = $res['error'] ?? 'Could not reset password.';
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
  <title>Choose a new password &middot; <?= APP_NAME ?></title>
  <link rel="stylesheet" href="assets/css/design_system.css?v=<?= time() ?>">
  <script src="assets/js/ui_kit.js?v=<?= time() ?>"></script>
  <style>
    .auth-shell{min-height:100dvh;display:flex;align-items:center;justify-content:center;padding:24px 16px;box-sizing:border-box}
    .auth-card{width:min(420px,calc(100% - 16px));padding:32px;border-radius:20px;background:var(--glass-strong);-webkit-backdrop-filter:blur(var(--blur-strong)) saturate(160%);backdrop-filter:blur(var(--blur-strong)) saturate(160%);border:1px solid var(--glass-border);box-shadow:var(--glass-shadow);box-sizing:border-box}
    .auth-title{font-size:24px;font-weight:650;margin:0 0 6px;color:var(--ds-ink)}
    .auth-sub{font-size:14px;color:var(--ds-ink-muted);margin:0 0 20px}
    .auth-label{display:block;font-size:13px;font-weight:500;color:var(--ds-ink-muted);margin-bottom:6px}
    .auth-input{width:100%;height:44px;padding:0 14px;border-radius:12px;border:1px solid var(--ds-grid-line);background:var(--glass-subtle);color:var(--ds-ink);font-size:14px;box-sizing:border-box;margin-bottom:14px}
    .auth-input:focus{outline:none!important;border-color:var(--ds-accent);box-shadow:0 0 0 3px rgba(249,115,22,.15)}
    .auth-submit{width:100%;height:44px;border:none;border-radius:12px;background:var(--ds-accent-grad);color:#fff;font-size:14px;font-weight:600;cursor:pointer;box-shadow:0 2px 8px rgba(249,115,22,.25)}
    .auth-msg{padding:12px 14px;border-radius:12px;font-size:13.5px;margin-bottom:16px;background:var(--glass-subtle);border:1px solid var(--glass-border);color:var(--ds-ink-2)}
    .auth-err{border-color:rgba(220,38,38,.35);color:var(--ds-danger)}
    .auth-back{display:block;text-align:center;margin-top:18px;font-size:13.5px;color:var(--ds-accent-deep);font-weight:600;text-decoration:none}
  </style>
</head>
<body>
<div class="ds-bg-blobs" aria-hidden="true"><div class="ds-blob ds-blob-1"></div><div class="ds-blob ds-blob-2"></div><div class="ds-blob ds-blob-3"></div></div>
<main class="auth-shell">
  <div class="auth-card">
    <h1 class="auth-title">Choose a new password</h1>
    <p class="auth-sub">Use at least 10 characters. All existing sessions will be signed out.</p>
    <?php if ($done): ?>
      <div class="auth-msg" role="status">Your password has been updated. Please sign in with your new password.</div>
      <a href="login.php" class="auth-back">Go to sign in</a>
    <?php else: ?>
      <?php if ($error): ?><div class="auth-msg auth-err" role="alert"><?= e($error) ?></div><?php endif; ?>
      <form method="POST" action="reset_password.php">
        <?= sec_csrf_field() ?>
        <input type="hidden" name="token" value="<?= e($token) ?>">
        <label class="auth-label" for="rpNew">New password</label>
        <input type="password" id="rpNew" name="password" class="auth-input" autocomplete="new-password" minlength="10" required>
        <label class="auth-label" for="rpConf">Confirm new password</label>
        <input type="password" id="rpConf" name="password_confirm" class="auth-input" autocomplete="new-password" minlength="10" required>
        <button type="submit" class="auth-submit">Update password</button>
      </form>
    <?php endif; ?>
  </div>
</main>
</body>
</html>
