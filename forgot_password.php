<?php
require_once __DIR__ . '/config/db.php';
sec_ensure_tables();

$sent = false;
$error = '';
$emailVal = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $emailVal = trim((string)($_POST['email'] ?? ''));
    $rateKeys = ['reset_ip|' . sec_client_ip()];
    if ($emailVal !== '') $rateKeys[] = 'reset_email|' . strtolower($emailVal);

    if (!sec_verify_csrf()) {
        $error = 'Your session expired. Please refresh and try again.';
    } elseif (sec_rate_check('password_reset', $rateKeys) > 0) {
        $error = 'Too many reset requests. Please wait 15 minutes and try again.';
    } elseif (!filter_var($emailVal, FILTER_VALIDATE_EMAIL)) {
        $error = 'Please enter a valid email address.';
    } else {
        sec_rate_hit('password_reset', $rateKeys, 5, 900, 900);
        $user = db_fetch_one("SELECT id, email FROM users WHERE email = :email LIMIT 1", ['email' => $emailVal]);
        if ($user) {
            $rawToken = sec_create_password_reset((int)$user['id']);
            // Never log the raw token; in production integrate SMTP/transactional mail provider here
            sec_log_event('PASSWORD_RESET_REQUESTED', 'issued', ['user_id' => (int)$user['id']]);
            unset($rawToken);
        } else {
            sec_log_event('PASSWORD_RESET_REQUESTED', 'no_account', ['email_hash' => hash('sha256', strtolower($emailVal))]);
        }
        // Always return identical response regardless of whether email exists
        $sent = true;
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
  <title>Reset password &middot; <?= APP_NAME ?></title>
  <link rel="stylesheet" href="assets/css/design_system.css?v=<?= time() ?>">
  <script src="assets/js/ui_kit.js?v=<?= time() ?>"></script>
  <style>
    .auth-shell{min-height:100dvh;display:flex;align-items:center;justify-content:center;padding:24px 16px;box-sizing:border-box}
    .auth-card{width:min(420px,calc(100% - 16px));padding:32px;border-radius:20px;background:var(--glass-strong);-webkit-backdrop-filter:blur(var(--blur-strong)) saturate(160%);backdrop-filter:blur(var(--blur-strong)) saturate(160%);border:1px solid var(--glass-border);box-shadow:var(--glass-shadow);box-sizing:border-box}
    .auth-title{font-size:24px;font-weight:650;margin:0 0 6px;color:var(--ds-ink)}
    .auth-sub{font-size:14px;color:var(--ds-ink-muted);margin:0 0 20px;line-height:1.5}
    .auth-label{display:block;font-size:13px;font-weight:500;color:var(--ds-ink-muted);margin-bottom:6px}
    .auth-input{width:100%;height:44px;padding:0 14px;border-radius:12px;border:1px solid var(--ds-grid-line);background:var(--glass-subtle);color:var(--ds-ink);font-size:14px;box-sizing:border-box;margin-bottom:14px}
    .auth-input:focus{outline:none!important;border-color:var(--ds-accent);box-shadow:0 0 0 3px rgba(249,115,22,.15)}
    .auth-submit{width:100%;height:44px;border:none;border-radius:12px;background:var(--ds-accent-grad);color:#fff;font-size:14px;font-weight:600;cursor:pointer;box-shadow:0 2px 8px rgba(249,115,22,.25)}
    .auth-msg{padding:12px 14px;border-radius:12px;font-size:13.5px;line-height:1.5;margin-bottom:16px;background:var(--glass-subtle);border:1px solid var(--glass-border);color:var(--ds-ink-2)}
    .auth-err{border-color:rgba(220,38,38,.35);color:var(--ds-danger)}
    .auth-back{display:block;text-align:center;margin-top:18px;font-size:13.5px;color:var(--ds-accent-deep);font-weight:600;text-decoration:none}
  </style>
</head>
<body>
<div class="ds-bg-blobs" aria-hidden="true"><div class="ds-blob ds-blob-1"></div><div class="ds-blob ds-blob-2"></div><div class="ds-blob ds-blob-3"></div></div>
<button type="button" class="ds-theme-toggle ds-floating-theme" data-ds-theme-toggle title="Switch to dark mode" aria-label="Switch to dark mode" aria-pressed="false">
  <svg class="ds-ico-sun" width="19" height="19" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="4"/><path d="M12 2v2M12 20v2M4.9 4.9l1.4 1.4M17.7 17.7l1.4 1.4M2 12h2M20 12h2M4.9 19.1l1.4-1.4M17.7 6.3l1.4-1.4"/></svg>
  <svg class="ds-ico-moon" width="19" height="19" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M20 14.5A8 8 0 019.5 4 8 8 0 1020 14.5z"/></svg>
</button>
<main class="auth-shell">
  <div class="auth-card">
    <h1 class="auth-title">Reset password</h1>
    <p class="auth-sub">Enter your email address and we will send password reset instructions if an account matches.</p>
    <?php if ($sent): ?>
      <div class="auth-msg" role="status">If an account exists for that email, a single-use reset link valid for 30 minutes has been issued.</div>
    <?php else: ?>
      <?php if ($error): ?><div class="auth-msg auth-err" role="alert"><?= e($error) ?></div><?php endif; ?>
      <form method="POST" action="forgot_password.php">
        <?= sec_csrf_field() ?>
        <label class="auth-label" for="fpEmail">Email</label>
        <input type="email" id="fpEmail" name="email" class="auth-input" autocomplete="username" required value="<?= e($emailVal) ?>">
        <button type="submit" class="auth-submit">Send reset link</button>
      </form>
    <?php endif; ?>
    <a href="login.php" class="auth-back">Back to sign in</a>
  </div>
</main>
</body>
</html>
