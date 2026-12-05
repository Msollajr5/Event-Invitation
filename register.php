<?php
require_once __DIR__ . '/config/db.php';
sec_ensure_tables();

if (auth_user()) {
    header('Location: dashboard.php');
    exit;
}

$error = '';
$nameVal = '';
$emailVal = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $nameVal = trim((string)($_POST['name'] ?? ''));
    $emailVal = trim((string)($_POST['email'] ?? ''));
    $password = (string)($_POST['password'] ?? '');
    $rateKeys = ['reg_ip|' . sec_client_ip()];

    if (!sec_verify_csrf()) {
        $error = 'Your session expired. Please refresh and try again.';
    } elseif (sec_rate_check('register', $rateKeys) > 0) {
        $error = 'Too many registration attempts. Please try again later.';
    } elseif ($nameVal === '' || strlen($nameVal) < 2 || strlen($nameVal) > 120) {
        $error = 'Please enter your full name (2–120 characters).';
    } elseif (!filter_var($emailVal, FILTER_VALIDATE_EMAIL) || strlen($emailVal) > 190) {
        $error = 'Please enter a valid email address.';
    } else {
        $policyErr = sec_validate_password_policy($password);
        if ($policyErr !== null) {
            $error = $policyErr;
        } else {
            sec_rate_hit('register', $rateKeys, 5, 3600, 3600);
            $existing = db_fetch_one("SELECT id FROM users WHERE email = :email LIMIT 1", ['email' => $emailVal]);
            if ($existing) {
                // Generic message to avoid account enumeration
                sec_log_event('AUTH_REGISTER', 'duplicate_email', ['email_hash' => hash('sha256', strtolower($emailVal))]);
                $error = 'Unable to create an account with these details. If you already have an account, please sign in.';
            } else {
                $userId = db_insert('users', [
                    'name'     => $nameVal,
                    'email'    => $emailVal,
                    'password' => sec_hash_password($password),
                    'role_id'  => 2, // Fixed to Event Director; never accepts role_id from client
                ]);
                $newUser = db_fetch_one("SELECT * FROM users WHERE id = :id LIMIT 1", ['id' => $userId]);
                sec_establish_user_session($newUser ?: ['id' => $userId, 'name' => $nameVal, 'email' => $emailVal, 'role_id' => 2], false);
                sec_log_event('AUTH_REGISTER', 'success', ['user_id' => $userId]);
                flash_set('success', 'Welcome to Leula Events, ' . htmlspecialchars($nameVal) . '!');
                header('Location: dashboard.php');
                exit;
            }
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
  <title>Create an account &middot; <?= APP_NAME ?></title>
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
  <link rel="stylesheet" href="assets/css/design_system.css?v=<?= time() ?>">
  <script src="assets/js/ui_kit.js?v=<?= time() ?>"></script>
  <style>
    .auth-shell{min-height:100dvh;display:flex;align-items:center;justify-content:center;padding:calc(24px + env(safe-area-inset-top,0px)) 16px calc(24px + env(safe-area-inset-bottom,0px));box-sizing:border-box}
    .auth-card{width:min(440px,calc(100% - 16px));padding:32px;border-radius:20px;background:var(--glass-strong);-webkit-backdrop-filter:blur(var(--blur-strong)) saturate(160%);backdrop-filter:blur(var(--blur-strong)) saturate(160%);border:1px solid var(--glass-border);box-shadow:var(--glass-shadow);box-sizing:border-box}
    .auth-head{text-align:center;margin-bottom:22px}
    .auth-logo{width:44px;height:44px;border-radius:12px;background:var(--ds-accent-grad);color:#fff;display:inline-flex;align-items:center;justify-content:center;box-shadow:var(--ds-accent-shadow);margin:0 auto 14px}
    .auth-title{font-size:24px;font-weight:650;letter-spacing:-.025em;margin:0;color:var(--ds-ink)}
    .auth-sub{font-size:14px;color:var(--ds-ink-muted);margin:6px 0 0}
    .auth-alert{display:flex;gap:10px;padding:11px 14px;margin-bottom:16px;border-radius:12px;background:var(--glass-subtle);border:1px solid rgba(220,38,38,.35);color:var(--ds-danger);font-size:13px}
    .auth-group{margin-bottom:14px}
    .auth-label{display:block;font-size:13px;font-weight:500;color:var(--ds-ink-muted);margin-bottom:6px}
    .auth-input{width:100%;height:44px;padding:0 14px;border-radius:12px;border:1px solid var(--ds-grid-line);background:var(--glass-subtle);color:var(--ds-ink);font-size:14px;font-family:inherit;box-sizing:border-box}
    .auth-input:focus{outline:none!important;border-color:var(--ds-accent);box-shadow:0 0 0 3px rgba(249,115,22,.15)}
    .auth-hint{font-size:12px;color:var(--ds-ink-muted);margin-top:5px}
    .auth-submit{width:100%;height:44px;border:none;border-radius:12px;background:var(--ds-accent-grad);color:#fff;font-size:14px;font-weight:600;cursor:pointer;box-shadow:0 2px 8px rgba(249,115,22,.25);margin-top:8px}
    .auth-footer{text-align:center;margin-top:18px;font-size:13.5px;color:var(--ds-ink-muted)}
    .auth-footer a{color:var(--ds-accent-deep);font-weight:600;text-decoration:none}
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
    <div class="auth-head">
      <div class="auth-logo" aria-hidden="true"><?= svgIcon('qr', 22) ?></div>
      <h1 class="auth-title">Create an account</h1>
      <p class="auth-sub">Set up your organizer account for Leula Events.</p>
    </div>
    <?php if ($error): ?>
      <div class="auth-alert" role="alert"><?= e($error) ?></div>
    <?php endif; ?>
    <form method="POST" action="register.php">
      <?= sec_csrf_field() ?>
      <div class="auth-group">
        <label class="auth-label" for="regName">Full name</label>
        <input type="text" id="regName" name="name" class="auth-input" autocomplete="name" required value="<?= e($nameVal) ?>">
      </div>
      <div class="auth-group">
        <label class="auth-label" for="regEmail">Email</label>
        <input type="email" id="regEmail" name="email" class="auth-input" autocomplete="username" required value="<?= e($emailVal) ?>">
      </div>
      <div class="auth-group">
        <label class="auth-label" for="regPass">Password</label>
        <input type="password" id="regPass" name="password" class="auth-input" autocomplete="new-password" minlength="10" required>
        <div class="auth-hint">Minimum 10 characters. Avoid common passwords.</div>
      </div>
      <button type="submit" class="auth-submit">Create account</button>
    </form>
    <p class="auth-footer">Already have an account? <a href="login.php">Sign in</a></p>
  </div>
</main>
</body>
</html>
