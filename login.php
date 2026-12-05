<?php
require_once __DIR__ . '/config/db.php';
sec_ensure_tables();
sec_enforce_session_timeouts();

// Redirect already-authenticated users by role
$existingUser = auth_user();
if ($existingUser) {
    if (!empty($_SESSION['auth_must_change_pw'])) {
        header('Location: change_password.php');
        exit;
    }
    $dest = ((int)($existingUser['role_id'] ?? 3) === 3) ? 'scanner.php' : 'dashboard.php';
    header('Location: ' . $dest);
    exit;
}

// Optional developer shortcuts flag (strictly absent in production)
$showDevShortcuts = (
    (defined('APP_DEV_LOGIN_HELPERS') && APP_DEV_LOGIN_HELPERS === true)
    || strtolower((string)getenv('APP_DEV_LOGIN_HELPERS')) === 'true'
);

$isJsonRequest = (
    stripos($_SERVER['HTTP_ACCEPT'] ?? '', 'application/json') !== false
    || strtolower($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '') === 'xmlhttprequest'
);

$error = '';
$emailValue = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $step = (string)($_POST['step'] ?? 'password');

    // Step 2: TOTP 2FA verification when pending
    if ($step === 'totp' && !empty($_SESSION['pending_2fa'])) {
        $pending = $_SESSION['pending_2fa'];
        $uid = (int)($pending['user_id'] ?? 0);
        $totpCode = trim((string)($_POST['totp_code'] ?? ''));
        $rateKeys = ['totp_ip|' . sec_client_ip(), 'totp_uid|' . $uid];

        $lockSeconds = sec_rate_check('totp', $rateKeys);
        if ($lockSeconds > 0) {
            $mins = max(1, (int)ceil($lockSeconds / 60));
            $error = "Too many verification attempts. Please wait {$mins} " . ($mins === 1 ? 'minute' : 'minutes') . ' and try again.';
        } elseif ($uid > 0 && sec_verify_totp_or_recovery($uid, $totpCode)) {
            sec_rate_clear('totp', $rateKeys);
            $user = db_fetch_one("SELECT * FROM users WHERE id = :id LIMIT 1", ['id' => $uid]);
            $remember = !empty($pending['remember']);
            unset($_SESSION['pending_2fa']);
            if ($user) {
                sec_establish_user_session($user, $remember);
                sec_log_event('AUTH_LOGIN_2FA', 'success', ['user_id' => $uid]);
                $redirectUrl = !empty($user['must_change_password'])
                    ? 'change_password.php'
                    : (((int)$user['role_id'] === 3) ? 'scanner.php' : 'dashboard.php');
                if ($isJsonRequest) {
                    header('Content-Type: application/json; charset=utf-8');
                    echo json_encode(['success' => true, 'redirect' => $redirectUrl]);
                    exit;
                }
                header('Location: ' . $redirectUrl);
                exit;
            }
        } else {
            $hit = sec_rate_hit('totp', $rateKeys, 5, 600, 900);
            sec_log_event('AUTH_LOGIN_2FA', 'failed', ['user_id' => $uid]);
            $error = $hit['locked_seconds'] > 0
                ? 'Too many verification attempts. Please wait 15 minutes and try again.'
                : 'Invalid authentication code. Try again or use a recovery code.';
        }
        if ($isJsonRequest) {
            header('Content-Type: application/json; charset=utf-8');
            http_response_code(401);
            echo json_encode(['success' => false, 'error' => $error, 'require_2fa' => true]);
            exit;
        }
    } else {
        // Step 1: Email + password verification (5 attempts in 10 min -> 15 min lockout)
        $emailValue = trim((string)($_POST['email'] ?? ''));
        $password = (string)($_POST['password'] ?? '');
        $remember = !empty($_POST['remember']);
        $rateKeys = ['ip|' . sec_client_ip()];
        if ($emailValue !== '') {
            $rateKeys[] = 'ip_email|' . sec_client_ip() . '|' . strtolower($emailValue);
            $rateKeys[] = 'email|' . strtolower($emailValue);
        }

        $lockSeconds = sec_rate_check('login', $rateKeys);
        if ($lockSeconds > 0) {
            $mins = max(1, (int)ceil($lockSeconds / 60));
            $error = "Too many failed sign-in attempts. Please wait {$mins} " . ($mins === 1 ? 'minute' : 'minutes') . ' and try again.';
            sec_log_event('AUTH_LOGIN_LOCKED', 'blocked', ['email_hash' => hash('sha256', strtolower($emailValue))]);
            if ($isJsonRequest) {
                header('Content-Type: application/json; charset=utf-8');
                http_response_code(429);
                header('Retry-After: ' . $lockSeconds);
                echo json_encode(['success' => false, 'error' => $error, 'locked' => true]);
                exit;
            }
        } elseif ($emailValue === '' || $password === '' || !filter_var($emailValue, FILTER_VALIDATE_EMAIL)) {
            $error = 'Incorrect email or password.';
            if ($isJsonRequest) {
                header('Content-Type: application/json; charset=utf-8');
                http_response_code(422);
                echo json_encode(['success' => false, 'error' => $error]);
                exit;
            }
        } else {
            $user = db_fetch_one("SELECT * FROM users WHERE email = :email LIMIT 1", ['email' => $emailValue]);
            $isValid = sec_verify_and_rehash(
                $password,
                $user ? (string)($user['password'] ?? '') : null,
                $user ? (int)$user['id'] : 0
            );

            if ($isValid && $user) {
                sec_rate_clear('login', $rateKeys);
                $uid = (int)$user['id'];
                // Check if TOTP 2FA is enabled for this user (safe if table not yet created)
                $totpRow = null;
                try {
                    $totpRow = db_fetch_one("SELECT enabled FROM sec_totp_secrets WHERE user_id = :uid AND enabled = 1 LIMIT 1", ['uid' => $uid]);
                } catch (Throwable $e) {
                    $totpRow = null;
                }
                if ($totpRow) {
                    $_SESSION['pending_2fa'] = [
                        'user_id'    => $uid,
                        'remember'   => $remember,
                        'created_at' => time(),
                    ];
                    if ($isJsonRequest) {
                        header('Content-Type: application/json; charset=utf-8');
                        echo json_encode(['success' => false, 'require_2fa' => true]);
                        exit;
                    }
                } else {
                    sec_establish_user_session($user, $remember);
                    sec_log_event('AUTH_LOGIN', 'success', ['user_id' => $uid]);
                    flash_set('success', 'Welcome back, ' . htmlspecialchars($user['name']) . '!');
                    $redirectUrl = !empty($user['must_change_password'])
                        ? 'change_password.php'
                        : (((int)$user['role_id'] === 3) ? 'scanner.php' : 'dashboard.php');

                    if ($isJsonRequest) {
                        header('Content-Type: application/json; charset=utf-8');
                        echo json_encode(['success' => true, 'redirect' => $redirectUrl]);
                        exit;
                    }
                    header('Location: ' . $redirectUrl);
                    exit;
                }
            } else {
                $hit = sec_rate_hit('login', $rateKeys, 5, 600, 900);
                // Progressive delay to slow online guessing
                if (PHP_SAPI !== 'cli') {
                    usleep(min(1000000, $hit['attempts'] * 150000));
                }
                sec_log_event('AUTH_LOGIN', 'failed', [
                    'email_hash' => hash('sha256', strtolower($emailValue)),
                    'attempts'   => $hit['attempts'],
                ]);
                if ($hit['locked_seconds'] > 0) {
                    $mins = max(1, (int)ceil($hit['locked_seconds'] / 60));
                    $error = "Too many failed sign-in attempts. Please wait {$mins} " . ($mins === 1 ? 'minute' : 'minutes') . ' and try again.';
                } else {
                    $error = 'Incorrect email or password.';
                }
                if ($isJsonRequest) {
                    header('Content-Type: application/json; charset=utf-8');
                    http_response_code($hit['locked_seconds'] > 0 ? 429 : 401);
                    if ($hit['locked_seconds'] > 0) header('Retry-After: ' . $hit['locked_seconds']);
                    echo json_encode(['success' => false, 'error' => $error, 'locked' => $hit['locked_seconds'] > 0]);
                    exit;
                }
            }
        }
    }
}
$pending2fa = !empty($_SESSION['pending_2fa']);
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
  <title>Sign in &middot; <?= APP_NAME ?></title>
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
  <link rel="stylesheet" href="assets/css/design_system.css?v=<?= time() ?>">
  <script src="assets/js/ui_kit.js?v=<?= time() ?>"></script>
  <style>
    /* Login Page Layout & Glass Card (matches Leula Events Design System) */
    .auth-shell {
      min-height: 100dvh;
      display: flex;
      align-items: center;
      justify-content: center;
      padding: calc(24px + env(safe-area-inset-top, 0px)) calc(16px + env(safe-area-inset-right, 0px)) calc(24px + env(safe-area-inset-bottom, 0px)) calc(16px + env(safe-area-inset-left, 0px));
      box-sizing: border-box;
      transition: opacity 220ms ease;
    }
    .auth-shell.is-exiting {
      opacity: 0;
    }
    .auth-card {
      width: min(420px, calc(100% - 32px));
      max-width: 100%;
      padding: 32px;
      border-radius: 20px;
      background: var(--glass-strong);
      -webkit-backdrop-filter: blur(var(--blur-strong)) saturate(160%);
      backdrop-filter: blur(var(--blur-strong)) saturate(160%);
      border: 1px solid var(--glass-border);
      box-shadow: var(--glass-shadow);
      box-sizing: border-box;
      animation: authRise 650ms cubic-bezier(0.2, 0.7, 0.2, 1) both;
    }
    .auth-card.is-shaking {
      animation: authShake 300ms ease both;
    }
    @keyframes authRise {
      from { opacity: 0; transform: translateY(14px); }
      to   { opacity: 1; transform: translateY(0); }
    }
    @keyframes authShake {
      0%, 100% { transform: translateX(0); }
      20%      { transform: translateX(-6px); }
      45%      { transform: translateX(6px); }
      70%      { transform: translateX(-4px); }
      88%      { transform: translateX(3px); }
    }

    .auth-head {
      text-align: center;
      margin-bottom: 24px;
    }
    .auth-logo {
      width: 44px;
      height: 44px;
      border-radius: 12px;
      background: var(--ds-accent-grad);
      color: #FFFFFF;
      display: inline-flex;
      align-items: center;
      justify-content: center;
      box-shadow: var(--ds-accent-shadow);
      margin: 0 auto 14px;
    }
    .auth-title {
      font-size: 26px;
      font-weight: 650;
      letter-spacing: -0.025em;
      line-height: 1.2;
      color: var(--ds-ink);
      margin: 0;
    }
    .auth-sub {
      font-size: 14px;
      color: var(--ds-ink-muted);
      margin: 6px 0 0;
    }

    /* Inline Form Error Alert */
    .auth-alert {
      display: none;
      align-items: flex-start;
      gap: 10px;
      padding: 11px 14px;
      margin-bottom: 18px;
      border-radius: 12px;
      background: var(--glass-subtle);
      border: 1px solid rgba(220, 38, 38, 0.35);
      color: var(--ds-danger);
      font-size: 13px;
      line-height: 1.45;
      animation: authFadeIn 200ms ease both;
    }
    .auth-alert.is-visible {
      display: flex;
    }
    .auth-alert svg {
      width: 17px;
      height: 17px;
      flex-shrink: 0;
      margin-top: 1px;
    }
    @keyframes authFadeIn {
      from { opacity: 0; transform: translateY(-4px); }
      to   { opacity: 1; transform: translateY(0); }
    }

    /* Fields */
    .auth-group {
      margin-bottom: 16px;
    }
    .auth-label-row {
      display: flex;
      align-items: center;
      justify-content: space-between;
      gap: 8px;
      margin-bottom: 6px;
    }
    .auth-label {
      display: block;
      font-size: 13px;
      font-weight: 500;
      color: var(--ds-ink-muted);
      margin: 0;
    }
    .auth-forgot {
      font-size: 13px;
      font-weight: 500;
      color: var(--ds-ink-muted);
      text-decoration: none;
      background: none;
      border: none;
      padding: 2px 0;
      cursor: pointer;
      transition: color 180ms ease;
    }
    .auth-forgot:hover {
      color: var(--ds-accent);
    }
    .auth-input-wrap {
      position: relative;
      display: flex;
      align-items: center;
    }
    .auth-input {
      width: 100%;
      height: 44px;
      padding: 0 14px;
      border-radius: 12px;
      border: 1px solid var(--ds-grid-line);
      background: var(--glass-subtle);
      color: var(--ds-ink);
      font-size: 14px;
      font-family: inherit;
      box-sizing: border-box;
      transition: border-color 200ms ease, box-shadow 200ms ease, background-color 200ms ease;
    }
    .auth-input.has-eye {
      padding-right: 46px;
    }
    .auth-input::placeholder {
      color: var(--ds-ink-muted);
      opacity: 0.75;
    }
    .auth-input:focus {
      outline: none !important;
      border-color: var(--ds-accent);
      box-shadow: 0 0 0 3px rgba(249, 115, 22, 0.15);
    }
    .auth-input.is-invalid {
      border-color: var(--ds-danger);
    }
    .auth-input.is-invalid:focus {
      box-shadow: 0 0 0 3px rgba(220, 38, 38, 0.15);
    }
    .auth-eye {
      position: absolute;
      right: 0;
      top: 0;
      width: 44px;
      height: 44px;
      border: none;
      background: transparent;
      color: var(--ds-ink-muted);
      display: inline-flex;
      align-items: center;
      justify-content: center;
      cursor: pointer;
      border-radius: 12px;
      transition: color 180ms ease;
    }
    .auth-eye:hover {
      color: var(--ds-ink);
    }
    .auth-field-err {
      display: none;
      font-size: 12px;
      color: var(--ds-danger);
      margin-top: 5px;
      line-height: 1.4;
    }
    .auth-field-err.is-visible {
      display: block;
    }

    /* Custom Glass Checkbox */
    .auth-check-label {
      display: inline-flex;
      align-items: center;
      gap: 10px;
      min-height: 44px;
      cursor: pointer;
      user-select: none;
      font-size: 13.5px;
      color: var(--ds-ink-2);
      margin-bottom: 10px;
    }
    .auth-check-input {
      position: absolute;
      opacity: 0;
      width: 1px;
      height: 1px;
    }
    .auth-check-box {
      width: 18px;
      height: 18px;
      border-radius: 6px;
      border: 1px solid var(--ds-grid-line);
      background: var(--glass-subtle);
      display: inline-flex;
      align-items: center;
      justify-content: center;
      flex-shrink: 0;
      transition: background-color 180ms ease, border-color 180ms ease;
    }
    .auth-check-box svg {
      width: 12px;
      height: 12px;
      stroke: #FFFFFF;
      stroke-width: 2.8;
      opacity: 0;
      transform: scale(0.75);
      transition: opacity 150ms ease, transform 150ms ease;
    }
    .auth-check-input:checked + .auth-check-box {
      background: var(--ds-accent);
      border-color: var(--ds-accent);
    }
    .auth-check-input:checked + .auth-check-box svg {
      opacity: 1;
      transform: scale(1);
    }
    .auth-check-input:focus-visible + .auth-check-box {
      outline: 2px solid rgba(249, 115, 22, 0.72);
      outline-offset: 2px;
    }

    /* Primary Submit Button */
    .auth-submit {
      width: 100%;
      height: 44px;
      border: none;
      border-radius: 12px;
      background: var(--ds-accent-grad);
      color: #FFFFFF;
      font-size: 14px;
      font-weight: 600;
      font-family: inherit;
      cursor: pointer;
      display: inline-flex;
      align-items: center;
      justify-content: center;
      gap: 8px;
      box-shadow: 0 2px 8px rgba(249, 115, 22, 0.25);
      transition: transform 120ms ease, opacity 180ms ease, background 180ms ease;
    }
    .auth-submit:hover:not(:disabled) {
      background: linear-gradient(135deg, #F97316 0%, #EA580C 100%);
    }
    .auth-submit:active:not(:disabled) {
      transform: scale(0.98);
    }
    .auth-submit:disabled {
      opacity: 0.75;
      cursor: not-allowed;
    }
    .auth-spinner {
      display: none;
      width: 16px;
      height: 16px;
      border: 2px solid rgba(255, 255, 255, 0.35);
      border-top-color: #FFFFFF;
      border-radius: 50%;
      animation: authSpin 650ms linear infinite;
    }
    .auth-submit.is-loading .auth-spinner {
      display: inline-block;
    }
    @keyframes authSpin {
      to { transform: rotate(360deg); }
    }

    /* Footer Link */
    .auth-footer {
      text-align: center;
      margin-top: 20px;
      font-size: 13.5px;
      color: var(--ds-ink-muted);
    }
    .auth-footer a {
      color: var(--ds-accent-deep);
      font-weight: 600;
      text-decoration: none;
    }
    .auth-footer a:hover {
      color: var(--ds-accent);
      text-decoration: underline;
    }

    /* Optional Dev-Only Collapsed Shortcuts (never rendered in production) */
    .auth-dev {
      margin-top: 16px;
      text-align: center;
      font-size: 12px;
      color: var(--ds-ink-muted);
    }
    .auth-dev summary {
      cursor: pointer;
      list-style: none;
      display: inline-block;
      padding: 4px 8px;
    }
    .auth-dev-btns {
      display: flex;
      gap: 6px;
      justify-content: center;
      flex-wrap: wrap;
      margin-top: 8px;
    }

    /* Responsive adjustments */
    @media (max-width: 479px) {
      .auth-card {
        width: calc(100% - 16px);
        padding: 24px;
      }
      .auth-title {
        font-size: 24px;
      }
    }
    @media (max-width: 767px) {
      .auth-card {
        -webkit-backdrop-filter: blur(12px) saturate(150%);
        backdrop-filter: blur(12px) saturate(150%);
      }
    }
    @supports not (backdrop-filter: blur(1px)) {
      .auth-card {
        background: var(--ds-solid-fallback) !important;
      }
    }
    @media (prefers-reduced-motion: reduce) {
      .auth-card, .auth-alert, .auth-spinner {
        animation: none !important;
      }
      .auth-input, .auth-submit, .auth-shell {
        transition: none !important;
      }
    }
  </style>
</head>
<body>
<!-- Ambient Fixed Blurred Blobs Layer -->
<div class="ds-bg-blobs" aria-hidden="true">
  <div class="ds-blob ds-blob-1"></div>
  <div class="ds-blob ds-blob-2"></div>
  <div class="ds-blob ds-blob-3"></div>
</div>

<!-- Single Floating Theme Toggle (top-right, matches rest of app) -->
<button type="button" class="ds-theme-toggle ds-floating-theme" data-ds-theme-toggle title="Switch to dark mode" aria-label="Switch to dark mode" aria-pressed="false">
  <svg class="ds-ico-sun" width="19" height="19" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="4"/><path d="M12 2v2M12 20v2M4.9 4.9l1.4 1.4M17.7 17.7l1.4 1.4M2 12h2M20 12h2M4.9 19.1l1.4-1.4M17.7 6.3l1.4-1.4"/></svg>
  <svg class="ds-ico-moon" width="19" height="19" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M20 14.5A8 8 0 019.5 4 8 8 0 1020 14.5z"/></svg>
</button>

<main class="auth-shell" id="authShell">
  <div class="auth-card" id="authCard">
    <div class="auth-head">
      <div class="auth-logo" aria-hidden="true">
        <?= svgIcon('qr', 22) ?>
      </div>
      <h1 class="auth-title">Welcome back</h1>
      <p class="auth-sub">Sign in to manage your events.</p>
    </div>

    <div class="auth-alert<?= $error ? ' is-visible' : '' ?>" id="loginErrorAlert" role="alert" aria-live="assertive">
      <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="10"/><line x1="12" y1="8" x2="12" y2="12"/><line x1="12" y1="16" x2="12.01" y2="16"/></svg>
      <span id="loginErrorText"><?= e($error) ?></span>
    </div>

    <?php if ($pending2fa): ?>
    <form method="POST" action="login.php" id="totpForm" novalidate>
      <input type="hidden" name="step" value="totp">
      <div class="auth-group">
        <div class="auth-label-row">
          <label class="auth-label" for="totpInput">Authentication code</label>
        </div>
        <div class="auth-input-wrap">
          <input type="text" name="totp_code" id="totpInput" class="auth-input" inputmode="numeric" autocomplete="one-time-code" placeholder="6-digit code or recovery code" required autofocus>
        </div>
      </div>
      <button type="submit" class="auth-submit">Verify and sign in</button>
    </form>
    <?php else: ?>
    <form method="POST" action="login.php" id="loginForm" novalidate>
      <div class="auth-group">
        <div class="auth-label-row">
          <label class="auth-label" for="emailInput">Email</label>
        </div>
        <div class="auth-input-wrap">
          <input
            type="email"
            name="email"
            id="emailInput"
            class="auth-input"
            autocomplete="username"
            inputmode="email"
            placeholder="you@example.com"
            required
            aria-describedby="emailError loginErrorAlert"
            value="<?= e($emailValue) ?>"
          >
        </div>
        <div class="auth-field-err" id="emailError">Enter a valid email address.</div>
      </div>

      <div class="auth-group">
        <div class="auth-label-row">
          <label class="auth-label" for="passwordInput">Password</label>
          <a href="forgot_password.php" class="auth-forgot">Forgot password?</a>
        </div>
        <div class="auth-input-wrap">
          <input
            type="password"
            name="password"
            id="passwordInput"
            class="auth-input has-eye"
            autocomplete="current-password"
            placeholder="Enter your password"
            required
            aria-describedby="passwordError loginErrorAlert"
          >
          <button type="button" class="auth-eye" id="togglePasswordBtn" aria-label="Show password" aria-pressed="false">
            <svg id="eyeShowIco" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"/><circle cx="12" cy="12" r="3"/></svg>
            <svg id="eyeHideIco" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" style="display:none;" aria-hidden="true"><path d="M17.94 17.94A10.07 10.07 0 0112 20c-7 0-11-8-11-8a18.45 18.45 0 015.06-5.94M9.9 4.24A9.12 9.12 0 0112 4c7 0 11 8 11 8a18.5 18.5 0 01-2.16 3.19m-6.72-1.07a3 3 0 11-4.24-4.24"/><line x1="1" y1="1" x2="23" y2="23"/></svg>
          </button>
        </div>
        <div class="auth-field-err" id="passwordError">Enter your password.</div>
      </div>

      <label class="auth-check-label" for="rememberInput">
        <input type="checkbox" name="remember" id="rememberInput" value="1" class="auth-check-input">
        <span class="auth-check-box" aria-hidden="true">
          <svg viewBox="0 0 24 24" fill="none" stroke-linecap="round" stroke-linejoin="round"><polyline points="20 6 9 17 4 12"/></svg>
        </span>
        <span>Keep me signed in</span>
      </label>

      <button type="submit" class="auth-submit" id="loginSubmitBtn">
        <span class="auth-spinner" aria-hidden="true"></span>
        <span id="loginSubmitLabel">Sign in</span>
      </button>
    </form>
    <?php endif; ?>

    <?php if ($showDevShortcuts): ?>
      <details class="auth-dev">
        <summary>Developer shortcuts</summary>
        <div class="auth-dev-btns">
          <button type="button" class="ds-btn ds-btn-sm" data-dev-email="admin@leulaevents.com">Super Admin</button>
          <button type="button" class="ds-btn ds-btn-sm" data-dev-email="organizer@leulaevents.com">Organizer</button>
          <button type="button" class="ds-btn ds-btn-sm" data-dev-email="officer@leulaevents.com">Gate Officer</button>
        </div>
      </details>
    <?php endif; ?>
  </div>
</main>

<!-- Calm Glass Forgot Password Info Modal -->
<div class="modal-backdrop" id="forgotModal" role="dialog" aria-modal="true" aria-labelledby="forgotModalTitle">
  <div class="modal" style="max-width:440px !important;">
    <div class="modal-header">
      <h2 class="modal-title" id="forgotModalTitle">Reset your password</h2>
      <button type="button" class="modal-close" id="closeForgotModal" aria-label="Close modal">&times;</button>
    </div>
    <div class="modal-body">
      <p style="margin:0;font-size:14px;color:var(--ds-ink-2);line-height:1.6;">
        For account security, password resets are handled by your Leula Events administrator. Contact your team administrator to reset your credentials.
      </p>
    </div>
    <div class="modal-footer">
      <button type="button" class="ds-btn ds-btn-primary" id="okForgotModal">Got it</button>
    </div>
  </div>
</div>

<script>
(function () {
  const form = document.getElementById('loginForm');
  const card = document.getElementById('authCard');
  const shell = document.getElementById('authShell');
  const emailInput = document.getElementById('emailInput');
  const passwordInput = document.getElementById('passwordInput');
  const emailErr = document.getElementById('emailError');
  const passwordErr = document.getElementById('passwordError');
  const alertBox = document.getElementById('loginErrorAlert');
  const alertText = document.getElementById('loginErrorText');
  const submitBtn = document.getElementById('loginSubmitBtn');
  const submitLabel = document.getElementById('loginSubmitLabel');
  const eyeBtn = document.getElementById('togglePasswordBtn');
  const eyeShow = document.getElementById('eyeShowIco');
  const eyeHide = document.getElementById('eyeHideIco');

  // Autofocus email on desktop only (avoid opening virtual keyboard on touch devices)
  const isTouch = window.matchMedia && window.matchMedia('(pointer: coarse)').matches;
  if (!isTouch && emailInput && !emailInput.value) {
    emailInput.focus();
  }

  // Show / hide password toggle
  if (eyeBtn && passwordInput) {
    eyeBtn.addEventListener('click', () => {
      const showing = passwordInput.type === 'text';
      passwordInput.type = showing ? 'password' : 'text';
      eyeBtn.setAttribute('aria-pressed', showing ? 'false' : 'true');
      eyeBtn.setAttribute('aria-label', showing ? 'Show password' : 'Hide password');
      if (eyeShow) eyeShow.style.display = showing ? 'block' : 'none';
      if (eyeHide) eyeHide.style.display = showing ? 'none' : 'block';
    });
  }

  // Dev shortcuts (only present when APP_DEV_LOGIN_HELPERS=true)
  document.querySelectorAll('[data-dev-email]').forEach((btn) => {
    btn.addEventListener('click', () => {
      if (emailInput) {
        emailInput.value = btn.getAttribute('data-dev-email') || '';
        validateEmail();
      }
      if (passwordInput) passwordInput.focus();
    });
  });

  // Validation helpers
  const EMAIL_RE = /^[^\s@]+@[^\s@]+\.[^\s@]+$/;
  function validateEmail() {
    const v = (emailInput.value || '').trim();
    const ok = v.length > 0 && EMAIL_RE.test(v);
    emailInput.classList.toggle('is-invalid', !ok);
    emailErr.classList.toggle('is-visible', !ok);
    emailErr.textContent = v.length === 0 ? 'Enter your email address.' : 'Enter a valid email address.';
    return ok;
  }
  function validatePassword() {
    const ok = (passwordInput.value || '').length > 0;
    passwordInput.classList.toggle('is-invalid', !ok);
    passwordErr.classList.toggle('is-visible', !ok);
    return ok;
  }

  emailInput.addEventListener('blur', validateEmail);
  passwordInput.addEventListener('blur', validatePassword);
  emailInput.addEventListener('input', () => { if (emailInput.classList.contains('is-invalid')) validateEmail(); });
  passwordInput.addEventListener('input', () => { if (passwordInput.classList.contains('is-invalid')) validatePassword(); });

  function showServerError(msg) {
    if (alertText) alertText.textContent = msg || 'Incorrect email or password.';
    if (alertBox) alertBox.classList.add('is-visible');
    if (card) {
      card.classList.remove('is-shaking');
      void card.offsetWidth;
      card.classList.add('is-shaking');
    }
  }

  function setLoading(loading) {
    submitBtn.disabled = loading;
    submitBtn.classList.toggle('is-loading', loading);
    submitLabel.textContent = loading ? 'Signing in...' : 'Sign in';
  }

  form.addEventListener('submit', async (e) => {
    e.preventDefault();
    if (alertBox) alertBox.classList.remove('is-visible');

    const okEmail = validateEmail();
    const okPass = validatePassword();
    if (!okEmail) { emailInput.focus(); return; }
    if (!okPass) { passwordInput.focus(); return; }

    setLoading(true);
    try {
      const res = await fetch('login.php', {
        method: 'POST',
        headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
        body: new FormData(form),
        credentials: 'same-origin'
      });
      const data = await res.json();
      if (data && data.require_2fa) {
        window.location.reload();
        return;
      }
      if (data && data.success && data.redirect) {
        if (shell) shell.classList.add('is-exiting');
        setTimeout(() => { window.location.href = data.redirect; }, 220);
        return;
      }
      passwordInput.value = '';
      setLoading(false);
      showServerError((data && data.error) || 'Incorrect email or password.');
      passwordInput.focus();
    } catch (err) {
      setLoading(false);
      showServerError('Unable to sign in right now. Please try again.');
    }
  });

  // Forgot password modal
  const forgotBtn = document.getElementById('forgotPasswordBtn');
  const forgotModal = document.getElementById('forgotModal');
  const closeForgot = document.getElementById('closeForgotModal');
  const okForgot = document.getElementById('okForgotModal');
  function closeForgotDialog() {
    if (!forgotModal) return;
    forgotModal.classList.remove('open');
    if (forgotBtn) forgotBtn.focus();
  }
  if (forgotBtn && forgotModal) {
    forgotBtn.addEventListener('click', () => {
      forgotModal.classList.add('open');
      if (okForgot) setTimeout(() => okForgot.focus(), 40);
    });
    if (closeForgot) closeForgot.addEventListener('click', closeForgotDialog);
    if (okForgot) okForgot.addEventListener('click', closeForgotDialog);
    forgotModal.addEventListener('click', (e) => { if (e.target === forgotModal) closeForgotDialog(); });
    document.addEventListener('keydown', (e) => {
      if (e.key === 'Escape' && forgotModal.classList.contains('open')) closeForgotDialog();
    });
  }
})();
</script>
</body>
</html>
