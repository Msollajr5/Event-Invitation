<?php
require_once __DIR__ . '/config/db.php';
require_auth();
sec_ensure_tables();

$user = auth_user();
$uid = (int)$user['id'];
$forced = !empty($_SESSION['auth_must_change_pw']);
$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $current = (string)($_POST['current_password'] ?? '');
    $newPass = (string)($_POST['new_password'] ?? '');
    $confirm = (string)($_POST['confirm_password'] ?? '');

    if (!sec_verify_csrf()) {
        $error = 'Your session expired. Please refresh and try again.';
    } elseif ($newPass !== $confirm) {
        $error = 'New passwords do not match.';
    } else {
        $row = db_fetch_one("SELECT * FROM users WHERE id = :id LIMIT 1", ['id' => $uid]);
        $policyErr = sec_validate_password_policy($newPass);
        if (!$row || !password_verify($current, (string)$row['password'])) {
            $error = 'Current password is incorrect.';
        } elseif ($policyErr !== null) {
            $error = $policyErr;
        } elseif ($current === $newPass) {
            $error = 'New password must be different from your current password.';
        } else {
            db_update('users', [
                'password'             => sec_hash_password($newPass),
                'must_change_password' => 0,
            ], 'id = :id', ['id' => $uid]);
            sec_invalidate_all_user_sessions($uid);
            $freshUser = db_fetch_one("SELECT * FROM users WHERE id = :id LIMIT 1", ['id' => $uid]);
            sec_establish_user_session($freshUser, false);
            sec_log_event('PASSWORD_CHANGED', 'success', ['user_id' => $uid]);
            flash_set('success', 'Your password has been updated.');
            $dest = ((int)$user['role_id'] === 3) ? 'scanner.php' : 'dashboard.php';
            header('Location: ' . $dest);
            exit;
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
  <title>Change password &middot; <?= APP_NAME ?></title>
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
    .auth-err{padding:11px 14px;border-radius:12px;font-size:13px;margin-bottom:16px;background:var(--glass-subtle);border:1px solid rgba(220,38,38,.35);color:var(--ds-danger)}
  </style>
</head>
<body>
<div class="ds-bg-blobs" aria-hidden="true"><div class="ds-blob ds-blob-1"></div><div class="ds-blob ds-blob-2"></div><div class="ds-blob ds-blob-3"></div></div>
<main class="auth-shell">
  <div class="auth-card">
    <h1 class="auth-title"><?= $forced ? 'Update your password' : 'Change password' ?></h1>
    <p class="auth-sub"><?= $forced ? 'You must set a new password before continuing.' : 'Minimum 10 characters. All other sessions will be signed out.' ?></p>
    <?php if ($error): ?><div class="auth-err" role="alert"><?= e($error) ?></div><?php endif; ?>
    <form method="POST" action="change_password.php">
      <?= sec_csrf_field() ?>
      <label class="auth-label" for="cpCur">Current password</label>
      <input type="password" id="cpCur" name="current_password" class="auth-input" autocomplete="current-password" required>
      <label class="auth-label" for="cpNew">New password</label>
      <input type="password" id="cpNew" name="new_password" class="auth-input" autocomplete="new-password" minlength="10" required>
      <label class="auth-label" for="cpConf">Confirm new password</label>
      <input type="password" id="cpConf" name="confirm_password" class="auth-input" autocomplete="new-password" minlength="10" required>
      <button type="submit" class="auth-submit">Save new password</button>
    </form>
  </div>
</main>
</body>
</html>
