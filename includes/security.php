<?php
/**
 * Leula Events — Central Application Security Library
 * Phase 1+: Argon2id/bcrypt-12 hashing, password policy, secure sessions & rotating
 * remember-me tokens, rate limiting, password reset tokens, RFC 6238 TOTP 2FA,
 * CSRF protection, and structured JSON security logging.
 */

if (!defined('SEC_IDLE_TIMEOUT'))       define('SEC_IDLE_TIMEOUT', 900);       // 15 minutes
if (!defined('SEC_ABSOLUTE_TIMEOUT'))   define('SEC_ABSOLUTE_TIMEOUT', 43200); // 12 hours
if (!defined('SEC_REMEMBER_DAYS'))      define('SEC_REMEMBER_DAYS', 30);
if (!defined('SEC_RESET_TTL'))          define('SEC_RESET_TTL', 1800);         // 30 minutes
if (!defined('SEC_MIN_PASSWORD_LEN'))   define('SEC_MIN_PASSWORD_LEN', 10);
if (!defined('SEC_MAX_PASSWORD_LEN'))   define('SEC_MAX_PASSWORD_LEN', 256);

// ============================================================================
// 1. Environment & HTTPS Helpers
// ============================================================================
function sec_is_https(): bool {
    return (!empty($_SERVER['HTTPS']) && strtolower((string)$_SERVER['HTTPS']) !== 'off')
        || (isset($_SERVER['HTTP_X_FORWARDED_PROTO']) && strtolower((string)$_SERVER['HTTP_X_FORWARDED_PROTO']) === 'https')
        || (isset($_SERVER['HTTP_CF_VISITOR']) && strpos((string)$_SERVER['HTTP_CF_VISITOR'], 'https') !== false)
        || (isset($_SERVER['SERVER_PORT']) && (int)$_SERVER['SERVER_PORT'] === 443);
}

function sec_client_ip(): string {
    $ip = $_SERVER['REMOTE_ADDR'] ?? '127.0.0.1';
    return preg_replace('/[^0-9a-fA-F:.,]/', '', (string)$ip) ?: '127.0.0.1';
}

function sec_request_id(): string {
    static $rid = null;
    if ($rid === null) {
        $rid = bin2hex(random_bytes(8));
    }
    return $rid;
}

function sec_app_secret(): string {
    if (defined('APP_SECRET_KEY') && is_string(APP_SECRET_KEY) && strlen(APP_SECRET_KEY) >= 32) {
        return APP_SECRET_KEY;
    }
    $env = getenv('APP_SECRET_KEY');
    if (is_string($env) && strlen($env) >= 32) {
        return $env;
    }
    // Persist an auto-generated local secret outside web root if none configured in env
    $secretFile = __DIR__ . '/../storage/.app_secret';
    if (is_file($secretFile)) {
        $val = trim((string)@file_get_contents($secretFile));
        if (strlen($val) >= 32) return $val;
    }
    $dir = dirname($secretFile);
    if (!is_dir($dir)) @mkdir($dir, 0750, true);
    $generated = bin2hex(random_bytes(32));
    @file_put_contents($secretFile, $generated, LOCK_EX);
    @chmod($secretFile, 0600);
    return $generated;
}

// ============================================================================
// 2. Password Hashing (Argon2id preferred, bcrypt cost 12 fallback) & Policy
// ============================================================================
function sec_password_algo(): array {
    if (defined('PASSWORD_ARGON2ID')) {
        return [
            'algo' => PASSWORD_ARGON2ID,
            'options' => [
                'memory_cost' => 65536, // 64 MiB
                'time_cost'   => 3,
                'threads'     => 1,
            ],
        ];
    }
    return [
        'algo' => PASSWORD_BCRYPT,
        'options' => ['cost' => 12],
    ];
}

function sec_hash_password(string $password): string {
    $cfg = sec_password_algo();
    return password_hash($password, $cfg['algo'], $cfg['options']);
}

function sec_verify_and_rehash(string $password, ?string $storedHash, int $userId): bool {
    // Timing-safe dummy hash when user does not exist so response time stays uniform
    static $dummyHash = null;
    if ($dummyHash === null) {
        $dummyHash = '$2y$12$eImiTXuWVxfM37uY4JANjQ.2e9bQ8W5u/X5y6k0bQ9y1r2z3A4B5C';
    }
    if (empty($storedHash)) {
        password_verify($password, $dummyHash);
        return false;
    }
    if (!password_verify($password, $storedHash)) {
        return false;
    }
    $cfg = sec_password_algo();
    if ($userId > 0 && password_needs_rehash($storedHash, $cfg['algo'], $cfg['options'])) {
        try {
            $newHash = sec_hash_password($password);
            db_update('users', ['password' => $newHash], 'id = :id', ['id' => $userId]);
        } catch (Throwable $e) {
            app_log_error('Password rehash failed for user #' . $userId, $e);
        }
    }
    return true;
}

function sec_validate_password_policy(string $password): ?string {
    $len = strlen($password);
    if ($len < SEC_MIN_PASSWORD_LEN) {
        return 'Password must be at least ' . SEC_MIN_PASSWORD_LEN . ' characters long.';
    }
    if ($len > SEC_MAX_PASSWORD_LEN) {
        return 'Password must not exceed ' . SEC_MAX_PASSWORD_LEN . ' characters.';
    }
    static $blocklist = [
        'password123', 'password1234', '1234567890', '12345678901', 'qwerty1234',
        'qwerty12345', 'admin12345', 'admin123456', 'welcome123', 'welcome1234',
        'letmein123', 'leulaevents', 'leula12345', 'iloveyou123', 'changeme123',
        'passw0rd123', '0000000000', '1111111111', 'abcdefghij', 'zaq12wsxcde3',
    ];
    $lower = strtolower(trim($password));
    if (in_array($lower, $blocklist, true)) {
        return 'This password is too common. Please choose a stronger password.';
    }
    return null;
}

// ============================================================================
// 3. Schema Helpers for Security Tables (Idempotent, MySQL & SQLite safe)
// ============================================================================
function sec_ensure_tables(): void {
    static $done = false;
    if ($done) return;
    $done = true;

    try {
        $pdo = get_db();
        $driver = $pdo->getAttribute(PDO::ATTR_DRIVER_NAME);
        $autoInc = ($driver === 'sqlite') ? 'INTEGER PRIMARY KEY AUTOINCREMENT' : 'INT AUTO_INCREMENT PRIMARY KEY';

        $pdo->exec("
            CREATE TABLE IF NOT EXISTS sec_remember_tokens (
                id {$autoInc},
                user_id INT NOT NULL,
                selector VARCHAR(32) NOT NULL UNIQUE,
                validator_hash VARCHAR(64) NOT NULL,
                expires_at DATETIME NOT NULL,
                created_at DATETIME DEFAULT CURRENT_TIMESTAMP
            )
        ");

        $pdo->exec("
            CREATE TABLE IF NOT EXISTS sec_password_reset_tokens (
                id {$autoInc},
                user_id INT NOT NULL,
                token_hash VARCHAR(64) NOT NULL UNIQUE,
                expires_at DATETIME NOT NULL,
                used_at DATETIME NULL,
                created_at DATETIME DEFAULT CURRENT_TIMESTAMP
            )
        ");

        $pdo->exec("
            CREATE TABLE IF NOT EXISTS sec_totp_secrets (
                user_id INT PRIMARY KEY,
                secret VARCHAR(64) NOT NULL,
                enabled TINYINT(1) NOT NULL DEFAULT 0,
                recovery_hashes TEXT NULL,
                updated_at DATETIME DEFAULT CURRENT_TIMESTAMP
            )
        ");

        // Ensure users.must_change_password, users.session_version, events.deleted_at, guests.deleted_at exist
        $ensureCol = static function (PDO $pdo, string $driver, string $table, string $col, string $def): void {
            try {
                $cols = [];
                if ($driver === 'sqlite') {
                    foreach ($pdo->query("PRAGMA table_info({$table})")->fetchAll(PDO::FETCH_ASSOC) as $c) {
                        $cols[strtolower($c['name'])] = true;
                    }
                } else {
                    foreach ($pdo->query("SHOW COLUMNS FROM `{$table}`")->fetchAll(PDO::FETCH_ASSOC) as $c) {
                        $cols[strtolower($c['Field'])] = true;
                    }
                }
                if (empty($cols[strtolower($col)])) {
                    $pdo->exec("ALTER TABLE `{$table}` ADD COLUMN `{$col}` {$def}");
                }
            } catch (Throwable $ignored) {}
        };
        $ensureCol($pdo, $driver, 'users', 'must_change_password', 'TINYINT(1) NOT NULL DEFAULT 0');
        $ensureCol($pdo, $driver, 'users', 'session_version', 'INT NOT NULL DEFAULT 1');
        $ensureCol($pdo, $driver, 'events', 'deleted_at', 'DATETIME NULL DEFAULT NULL');
        $ensureCol($pdo, $driver, 'guests', 'deleted_at', 'DATETIME NULL DEFAULT NULL');
    } catch (Throwable $e) {
        app_log_error('sec_ensure_tables warning', $e);
    }
}

// ============================================================================
// 4. Secure Session Initialization, Timeouts & Rotating Remember-Me Tokens
// ============================================================================
function sec_remember_cookie_name(): string {
    return sec_is_https() ? '__Host-leula_rem' : 'leula_rem';
}

function sec_init_session(): void {
    if (session_status() !== PHP_SESSION_NONE) return;

    $sessDir = __DIR__ . '/../storage/sessions';
    if (!is_dir($sessDir)) {
        @mkdir($sessDir, 0755, true);
    }
    if (is_dir($sessDir) && is_writable($sessDir)) {
        @session_save_path($sessDir);
    }

    @ini_set('session.use_strict_mode', '1');
    @ini_set('session.use_only_cookies', '1');
    @ini_set('session.cookie_httponly', '1');

    $isHttps = sec_is_https();
    $cookieName = $isHttps ? '__Host-leula_sess' : 'leula_sess';
    @session_name($cookieName);

    if (PHP_SAPI !== 'cli') {
        @session_set_cookie_params([
            'lifetime' => 0,
            'path'     => '/',
            'domain'   => '',
            'secure'   => $isHttps,
            'httponly' => true,
            'samesite' => 'Lax',
        ]);
    }

    if (!@session_start()) {
        @session_save_path(sys_get_temp_dir());
        @session_start();
    }
}

function sec_establish_user_session(array $user, bool $remember = false): void {
    sec_ensure_tables();
    if (session_status() === PHP_SESSION_ACTIVE && PHP_SAPI !== 'cli') {
        @session_regenerate_id(true);
    }
    $roleId = (int)($user['role_id'] ?? 3);
    $now = time();
    $_SESSION['user_id'] = (int)$user['id'];
    $_SESSION['user'] = [
        'id'      => (int)$user['id'],
        'name'    => (string)$user['name'],
        'email'   => (string)$user['email'],
        'role_id' => $roleId,
        'role'    => ($roleId === 1 ? 'Super Administrator' : ($roleId === 2 ? 'Event Director' : 'Verification Officer')),
    ];
    $_SESSION['auth_started_at'] = $now;
    $_SESSION['auth_last_active'] = $now;
    $_SESSION['auth_session_ver'] = (int)($user['session_version'] ?? 1);
    $_SESSION['auth_must_change_pw'] = !empty($user['must_change_password']);
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));

    if ($remember) {
        sec_issue_remember_token((int)$user['id']);
    }
}

function sec_issue_remember_token(int $userId): void {
    sec_ensure_tables();
    $selector = bin2hex(random_bytes(12));
    $validator = bin2hex(random_bytes(32));
    $validatorHash = hash('sha256', $validator);
    $expiresAt = date('Y-m-d H:i:s', time() + (SEC_REMEMBER_DAYS * 86400));

    try {
        db_insert('sec_remember_tokens', [
            'user_id'        => $userId,
            'selector'       => $selector,
            'validator_hash' => $validatorHash,
            'expires_at'     => $expiresAt,
            'created_at'     => date('Y-m-d H:i:s'),
        ]);
        if (PHP_SAPI !== 'cli' && !headers_sent()) {
            setcookie(sec_remember_cookie_name(), $selector . ':' . $validator, [
                'expires'  => time() + (SEC_REMEMBER_DAYS * 86400),
                'path'     => '/',
                'domain'   => '',
                'secure'   => sec_is_https(),
                'httponly' => true,
                'samesite' => 'Lax',
            ]);
        }
    } catch (Throwable $e) {
        app_log_error('Failed to issue remember-me token', $e);
    }
}

function sec_try_remember_login(): void {
    if (!empty($_SESSION['user_id'])) return;
    $cookieName = sec_remember_cookie_name();
    $raw = $_COOKIE[$cookieName] ?? '';
    if (!is_string($raw) || strpos($raw, ':') === false) return;

    [$selector, $validator] = explode(':', $raw, 2);
    if (!preg_match('/^[a-f0-9]{24}$/', $selector) || !preg_match('/^[a-f0-9]{64}$/', $validator)) {
        return;
    }

    sec_ensure_tables();
    try {
        $row = db_fetch_one(
            "SELECT * FROM sec_remember_tokens WHERE selector = :sel AND expires_at > :now LIMIT 1",
            ['sel' => $selector, 'now' => date('Y-m-d H:i:s')]
        );
        if (!$row) return;

        // Always delete used selector (single-use rotating token)
        db_query("DELETE FROM sec_remember_tokens WHERE id = :id", ['id' => (int)$row['id']]);

        if (!hash_equals((string)$row['validator_hash'], hash('sha256', $validator))) {
            // Possible token theft — revoke all remember-me tokens for this user
            db_query("DELETE FROM sec_remember_tokens WHERE user_id = :uid", ['uid' => (int)$row['user_id']]);
            sec_log_event('AUTH_REMEMBER_THEFT_SUSPECTED', 'denied', ['target_user_id' => (int)$row['user_id']]);
            return;
        }

        $user = db_fetch_one("SELECT * FROM users WHERE id = :id LIMIT 1", ['id' => (int)$row['user_id']]);
        if ($user) {
            sec_establish_user_session($user, true); // rotates into a fresh token
            sec_log_event('AUTH_REMEMBER_LOGIN', 'success', ['user_id' => (int)$user['id']]);
        }
    } catch (Throwable $e) {
        app_log_error('Remember-me check error', $e);
    }
}

function sec_enforce_session_timeouts(): void {
    if (empty($_SESSION['user_id'])) {
        sec_try_remember_login();
        return;
    }
    $now = time();
    $started = (int)($_SESSION['auth_started_at'] ?? $now);
    $lastActive = (int)($_SESSION['auth_last_active'] ?? $now);

    $idleExpired = ($now - $lastActive) > SEC_IDLE_TIMEOUT;
    $absExpired  = ($now - $started) > SEC_ABSOLUTE_TIMEOUT;

    // Also verify session_version hasn't been bumped (e.g., after password change/reset)
    $versionMismatch = false;
    if (isset($_SESSION['auth_session_ver'])) {
        try {
            $row = db_fetch_one("SELECT session_version FROM users WHERE id = :id LIMIT 1", ['id' => (int)$_SESSION['user_id']]);
            if ($row && isset($row['session_version']) && (int)$row['session_version'] !== (int)$_SESSION['auth_session_ver']) {
                $versionMismatch = true;
            }
        } catch (Throwable $e) {}
    }

    if ($idleExpired || $absExpired || $versionMismatch) {
        $reason = $versionMismatch ? 'session_revoked' : ($absExpired ? 'absolute_timeout' : 'idle_timeout');
        sec_log_event('SESSION_EXPIRED', 'expired', ['reason' => $reason]);
        sec_destroy_session(false);
        // Attempt remember-me re-auth only on natural idle timeout (not revocation)
        if (!$versionMismatch) {
            sec_try_remember_login();
        }
        return;
    }

    $_SESSION['auth_last_active'] = $now;
}

function sec_invalidate_all_user_sessions(int $userId): void {
    sec_ensure_tables();
    try {
        db_query("UPDATE users SET session_version = COALESCE(session_version, 1) + 1 WHERE id = :id", ['id' => $userId]);
        db_query("DELETE FROM sec_remember_tokens WHERE user_id = :id", ['id' => $userId]);
    } catch (Throwable $e) {
        app_log_error('Session invalidation warning', $e);
    }
}

function sec_destroy_session(bool $revokeRememberCookie = true): void {
    if ($revokeRememberCookie) {
        $remName = sec_remember_cookie_name();
        $raw = $_COOKIE[$remName] ?? '';
        if (is_string($raw) && strpos($raw, ':') !== false) {
            [$selector] = explode(':', $raw, 2);
            try {
                db_query("DELETE FROM sec_remember_tokens WHERE selector = :sel", ['sel' => $selector]);
            } catch (Throwable $e) {}
        }
        if (PHP_SAPI !== 'cli' && !headers_sent()) {
            setcookie($remName, '', ['expires' => time() - 3600, 'path' => '/', 'secure' => sec_is_https(), 'httponly' => true, 'samesite' => 'Lax']);
        }
        unset($_COOKIE[$remName]);
    }

    $_SESSION = [];
    if (PHP_SAPI !== 'cli' && ini_get('session.use_cookies') && !headers_sent()) {
        $p = session_get_cookie_params();
        setcookie(session_name(), '', [
            'expires'  => time() - 3600,
            'path'     => $p['path'] ?: '/',
            'domain'   => $p['domain'] ?: '',
            'secure'   => (bool)$p['secure'],
            'httponly' => true,
            'samesite' => 'Lax',
        ]);
    }
    if (session_status() === PHP_SESSION_ACTIVE) {
        @session_destroy();
    }
}

// ============================================================================
// 5. Server-Side Rate Limiter (File-Locked, Works Across All Endpoints)
// ============================================================================
function sec_rate_file(string $bucket): string {
    $dir = __DIR__ . '/../storage/rate_limits';
    if (!is_dir($dir)) @mkdir($dir, 0755, true);
    $safe = preg_replace('/[^a-z0-9_\-]/i', '_', $bucket);
    return $dir . '/' . $safe . '.json';
}

function sec_rate_check(string $bucket, array $keys): int {
    $file = sec_rate_file($bucket);
    if (!is_file($file)) return 0;
    $data = json_decode((string)@file_get_contents($file), true);
    if (!is_array($data)) return 0;
    $now = time();
    $maxRem = 0;
    foreach ($keys as $k) {
        $hk = hash('sha256', $k);
        if (!empty($data[$hk]['locked_until']) && (int)$data[$hk]['locked_until'] > $now) {
            $maxRem = max($maxRem, (int)$data[$hk]['locked_until'] - $now);
        }
    }
    return $maxRem;
}

/**
 * Record an attempt and return ['locked_seconds' => int, 'attempts' => int]
 */
function sec_rate_hit(string $bucket, array $keys, int $maxAttempts = 5, int $windowSeconds = 600, int $lockSeconds = 900): array {
    $file = sec_rate_file($bucket);
    $fp = @fopen($file, 'c+');
    if (!$fp) return ['locked_seconds' => 0, 'attempts' => 1];
    @flock($fp, LOCK_EX);
    $raw = stream_get_contents($fp);
    $data = $raw ? json_decode($raw, true) : [];
    if (!is_array($data)) $data = [];

    $now = time();
    foreach ($data as $hk => $rec) {
        if ((int)($rec['locked_until'] ?? 0) < $now && ($now - (int)($rec['last_attempt'] ?? 0)) > max($windowSeconds, 3600)) {
            unset($data[$hk]);
        }
    }

    $lockedRem = 0;
    $maxCount = 0;
    foreach ($keys as $k) {
        $hk = hash('sha256', $k);
        $rec = $data[$hk] ?? ['attempts' => 0, 'window_start' => $now, 'last_attempt' => $now, 'locked_until' => 0];
        if (($now - (int)($rec['window_start'] ?? 0)) > $windowSeconds) {
            $rec['attempts'] = 0;
            $rec['window_start'] = $now;
        }
        $rec['attempts'] = (int)$rec['attempts'] + 1;
        $rec['last_attempt'] = $now;
        if ($rec['attempts'] >= $maxAttempts) {
            $rec['locked_until'] = $now + $lockSeconds;
            $lockedRem = max($lockedRem, $lockSeconds);
        }
        $maxCount = max($maxCount, $rec['attempts']);
        $data[$hk] = $rec;
    }

    ftruncate($fp, 0);
    rewind($fp);
    fwrite($fp, json_encode($data));
    fflush($fp);
    @flock($fp, LOCK_UN);
    fclose($fp);

    return ['locked_seconds' => $lockedRem, 'attempts' => $maxCount];
}

function sec_rate_clear(string $bucket, array $keys): void {
    $file = sec_rate_file($bucket);
    if (!is_file($file)) return;
    $fp = @fopen($file, 'c+');
    if (!$fp) return;
    @flock($fp, LOCK_EX);
    $raw = stream_get_contents($fp);
    $data = $raw ? json_decode($raw, true) : [];
    if (is_array($data)) {
        foreach ($keys as $k) {
            unset($data[hash('sha256', $k)]);
        }
        ftruncate($fp, 0);
        rewind($fp);
        fwrite($fp, json_encode($data));
        fflush($fp);
    }
    @flock($fp, LOCK_UN);
    fclose($fp);
}

// ============================================================================
// 6. Password Reset Tokens (32-byte random, SHA-256 hashed, 30-min single-use)
// ============================================================================
function sec_create_password_reset(int $userId): string {
    sec_ensure_tables();
    $rawToken = bin2hex(random_bytes(32)); // 32 random bytes
    $tokenHash = hash('sha256', $rawToken);
    $expiresAt = date('Y-m-d H:i:s', time() + SEC_RESET_TTL);
    // Invalidate previous unused tokens for this user
    db_query("DELETE FROM sec_password_reset_tokens WHERE user_id = :uid AND used_at IS NULL", ['uid' => $userId]);
    db_insert('sec_password_reset_tokens', [
        'user_id'    => $userId,
        'token_hash' => $tokenHash,
        'expires_at' => $expiresAt,
        'created_at' => date('Y-m-d H:i:s'),
    ]);
    return $rawToken;
}

function sec_consume_password_reset(string $rawToken, string $newPassword): array {
    sec_ensure_tables();
    if (!preg_match('/^[a-f0-9]{64}$/', $rawToken)) {
        return ['success' => false, 'error' => 'Invalid or expired reset link.'];
    }
    $policyErr = sec_validate_password_policy($newPassword);
    if ($policyErr !== null) {
        return ['success' => false, 'error' => $policyErr];
    }
    $hash = hash('sha256', $rawToken);
    $row = db_fetch_one(
        "SELECT * FROM sec_password_reset_tokens WHERE token_hash = :h AND used_at IS NULL AND expires_at > :now LIMIT 1",
        ['h' => $hash, 'now' => date('Y-m-d H:i:s')]
    );
    if (!$row) {
        return ['success' => false, 'error' => 'This password reset link is invalid or has expired.'];
    }

    $uid = (int)$row['user_id'];
    db_update('sec_password_reset_tokens', ['used_at' => date('Y-m-d H:i:s')], 'id = :id', ['id' => (int)$row['id']]);
    db_update('users', [
        'password'             => sec_hash_password($newPassword),
        'must_change_password' => 0,
    ], 'id = :id', ['id' => $uid]);
    sec_invalidate_all_user_sessions($uid);
    sec_log_event('PASSWORD_RESET_COMPLETED', 'success', ['user_id' => $uid]);
    return ['success' => true];
}

// ============================================================================
// 7. RFC 6238 TOTP Two-Factor Authentication + Hashed Recovery Codes
// ============================================================================
function sec_base32_encode(string $bytes): string {
    $alphabet = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';
    $bits = '';
    for ($i = 0, $n = strlen($bytes); $i < $n; $i++) {
        $bits .= str_pad(decbin(ord($bytes[$i])), 8, '0', STR_PAD_LEFT);
    }
    $out = '';
    for ($i = 0, $n = strlen($bits); $i < $n; $i += 5) {
        $chunk = str_pad(substr($bits, $i, 5), 5, '0', STR_PAD_RIGHT);
        $out .= $alphabet[bindec($chunk)];
    }
    return $out;
}

function sec_base32_decode(string $b32): string {
    $alphabet = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';
    $clean = strtoupper(preg_replace('/[^A-Z2-7]/', '', $b32));
    $bits = '';
    for ($i = 0, $n = strlen($clean); $i < $n; $i++) {
        $pos = strpos($alphabet, $clean[$i]);
        if ($pos === false) continue;
        $bits .= str_pad(decbin($pos), 5, '0', STR_PAD_LEFT);
    }
    $out = '';
    for ($i = 0, $n = strlen($bits); $i + 8 <= $n; $i += 8) {
        $out .= chr(bindec(substr($bits, $i, 8)));
    }
    return $out;
}

function sec_totp_generate_secret(): string {
    return sec_base32_encode(random_bytes(20)); // 160-bit secret
}

function sec_totp_code(string $base32Secret, ?int $timeSlice = null): string {
    $slice = $timeSlice ?? (int)floor(time() / 30);
    $key = sec_base32_decode($base32Secret);
    $msg = pack('N*', 0) . pack('N*', $slice);
    $hmac = hash_hmac('sha1', $msg, $key, true);
    $offset = ord(substr($hmac, -1)) & 0x0F;
    $part = substr($hmac, $offset, 4);
    $val = unpack('N', $part)[1] & 0x7FFFFFFF;
    return str_pad((string)($val % 1000000), 6, '0', STR_PAD_LEFT);
}

function sec_totp_verify(string $base32Secret, string $code, int $window = 1): bool {
    $clean = preg_replace('/[^0-9]/', '', $code);
    if (strlen($clean) !== 6) return false;
    $slice = (int)floor(time() / 30);
    for ($i = -$window; $i <= $window; $i++) {
        if (hash_equals(sec_totp_code($base32Secret, $slice + $i), $clean)) {
            return true;
        }
    }
    return false;
}

function sec_totp_uri(string $email, string $secret, string $issuer = 'Leula Events'): string {
    return 'otpauth://totp/' . rawurlencode($issuer . ':' . $email)
        . '?secret=' . rawurlencode($secret)
        . '&issuer=' . rawurlencode($issuer)
        . '&digits=6&period=30';
}

function sec_generate_recovery_codes(int $count = 8): array {
    $plain = [];
    $hashes = [];
    for ($i = 0; $i < $count; $i++) {
        $code = strtoupper(bin2hex(random_bytes(4)));
        $formatted = substr($code, 0, 4) . '-' . substr($code, 4, 4);
        $plain[] = $formatted;
        $hashes[] = hash('sha256', strtoupper(str_replace('-', '', $formatted)));
    }
    return ['plain' => $plain, 'hashes' => $hashes];
}

function sec_verify_totp_or_recovery(int $userId, string $input): bool {
    sec_ensure_tables();
    $row = db_fetch_one("SELECT * FROM sec_totp_secrets WHERE user_id = :uid AND enabled = 1 LIMIT 1", ['uid' => $userId]);
    if (!$row) return true;
    if (sec_totp_verify((string)$row['secret'], $input, 1)) {
        return true;
    }
    // Check single-use recovery codes
    $norm = strtoupper(preg_replace('/[^A-Z0-9]/i', '', $input));
    $hashes = json_decode((string)($row['recovery_hashes'] ?? '[]'), true);
    if (is_array($hashes) && $norm !== '') {
        $needle = hash('sha256', $norm);
        foreach ($hashes as $idx => $h) {
            if (is_string($h) && hash_equals($h, $needle)) {
                unset($hashes[$idx]);
                db_update('sec_totp_secrets', [
                    'recovery_hashes' => json_encode(array_values($hashes)),
                    'updated_at'      => date('Y-m-d H:i:s'),
                ], 'user_id = :uid', ['uid' => $userId]);
                sec_log_event('TOTP_RECOVERY_USED', 'success', ['user_id' => $userId]);
                return true;
            }
        }
    }
    return false;
}

// ============================================================================
// 8. Global CSRF Protection
// ============================================================================
function sec_csrf_token(): string {
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return (string)$_SESSION['csrf_token'];
}

function sec_csrf_field(): string {
    return '<input type="hidden" name="_csrf" value="' . htmlspecialchars(sec_csrf_token(), ENT_QUOTES, 'UTF-8') . '">';
}

function sec_verify_csrf(?string $token = null): bool {
    $expected = $_SESSION['csrf_token'] ?? '';
    if ($expected === '') return false;
    $sent = $token;
    if ($sent === null) {
        $sent = $_SERVER['HTTP_X_CSRF_TOKEN']
            ?? $_POST['_csrf']
            ?? $_POST['csrf']
            ?? '';
    }
    return is_string($sent) && $sent !== '' && hash_equals($expected, $sent);
}

// ============================================================================
// 9. Structured JSON Security Logging (PII-Safe)
// ============================================================================
function sec_mask_phone(?string $phone): string {
    $p = trim((string)$phone);
    if ($p === '') return '';
    $digits = preg_replace('/[^0-9]/', '', $p);
    if (strlen($digits) <= 6) return '***';
    $prefix = substr($digits, 0, 4);
    $suffix = substr($digits, -3);
    return '+' . $prefix . ' *** ' . $suffix;
}

function sec_log_event(string $action, string $result, array $context = []): void {
    try {
        $logDir = __DIR__ . '/../storage/logs';
        if (!is_dir($logDir)) @mkdir($logDir, 0755, true);
        $u = $_SESSION['user'] ?? null;
        // Strip any sensitive keys defensively
        foreach (['password', 'token', 'secret', 'authorization', 'csrf'] as $bad) {
            unset($context[$bad]);
        }
        $entry = [
            'time'       => gmdate('c'),
            'request_id' => sec_request_id(),
            'user_id'    => $u ? (int)$u['id'] : ($context['user_id'] ?? null),
            'role_id'    => $u ? (int)$u['role_id'] : null,
            'ip'         => sec_client_ip(),
            'action'     => $action,
            'result'     => $result,
            'context'    => $context,
        ];
        @file_put_contents($logDir . '/security.jsonl', json_encode($entry, JSON_UNESCAPED_SLASHES) . PHP_EOL, FILE_APPEND | LOCK_EX);
    } catch (Throwable $e) {}
}
