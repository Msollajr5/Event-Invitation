<?php
if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('CLI only');
}
require_once __DIR__ . '/../config/db.php';
sec_ensure_tables();

$passed = 0;
$failed = 0;
function assert_sec(string $name, bool $cond, string $detail = ''): void {
    global $passed, $failed;
    if ($cond) {
        $passed++;
        echo "[PASS] {$name}" . ($detail ? " — {$detail}" : '') . "\n";
    } else {
        $failed++;
        echo "[FAIL] {$name}" . ($detail ? " — {$detail}" : '') . "\n";
    }
}

// 1. Argon2id password hashing
$hash = sec_hash_password('Correct-Horse-Battery-99!');
assert_sec('Argon2id hash generated', str_starts_with($hash, '$argon2id$'));
assert_sec('Argon2id verifies valid password', password_verify('Correct-Horse-Battery-99!', $hash));
assert_sec('Argon2id rejects wrong password', !password_verify('Wrong-Password-99!', $hash));

// 2. Password policy
assert_sec('Rejects <10 chars', sec_validate_password_policy('Short123!') !== null);
assert_sec('Rejects blocklisted password123', sec_validate_password_policy('password123') !== null);
assert_sec('Accepts 128-char passphrase', sec_validate_password_policy(str_repeat('A9!x', 32)) === null);

// 3. Rate limiting (5 attempts in 10m -> 15m lockout)
$testKey = ['phase1_test_ip|198.51.100.9'];
sec_rate_clear('phase1_test', $testKey);
for ($i = 1; $i <= 4; $i++) {
    $r = sec_rate_hit('phase1_test', $testKey, 5, 600, 900);
    assert_sec("Rate limit attempt {$i} not yet locked", $r['locked_seconds'] === 0);
}
$r5 = sec_rate_hit('phase1_test', $testKey, 5, 600, 900);
assert_sec('Rate limit 5th attempt triggers 15-min lockout', $r5['locked_seconds'] === 900 && sec_rate_check('phase1_test', $testKey) > 800);
sec_rate_clear('phase1_test', $testKey);
assert_sec('Rate limit clears cleanly', sec_rate_check('phase1_test', $testKey) === 0);

// 4. TOTP 2FA + single-use recovery code
$secret = sec_totp_generate_secret();
$validCode = sec_totp_code($secret);
assert_sec('TOTP generates 6-digit code', preg_match('/^\d{6}$/', $validCode) === 1);
assert_sec('TOTP verifies current code', sec_totp_verify($secret, $validCode));
assert_sec('TOTP rejects invalid code', !sec_totp_verify($secret, '000000') || $validCode === '000000');

// 5. Password reset token lifecycle (32-byte random, SHA-256 stored, single-use, invalidates sessions)
$tmpEmail = 'sec_phase1_' . bin2hex(random_bytes(4)) . '@example.test';
$tmpUid = db_insert('users', [
    'name'     => 'Phase1 Test User',
    'email'    => $tmpEmail,
    'password' => password_hash('LegacyBcrypt123!', PASSWORD_BCRYPT), // cost 10 to test transparent rehash
    'role_id'  => 2,
]);
// Test transparent rehash from bcrypt to Argon2id
$rehashOk = sec_verify_and_rehash('LegacyBcrypt123!', db_fetch_one("SELECT password FROM users WHERE id = :id", ['id' => $tmpUid])['password'], $tmpUid);
$afterHash = db_fetch_one("SELECT password FROM users WHERE id = :id", ['id' => $tmpUid])['password'];
assert_sec('Transparent rehash upgrades legacy bcrypt to Argon2id', $rehashOk && str_starts_with($afterHash, '$argon2id$'));

$rawReset = sec_create_password_reset($tmpUid);
assert_sec('Reset token is 32 random bytes (64 hex chars)', preg_match('/^[a-f0-9]{64}$/', $rawReset) === 1);
$storedReset = db_fetch_one("SELECT token_hash FROM sec_password_reset_tokens WHERE user_id = :id ORDER BY id DESC LIMIT 1", ['id' => $tmpUid]);
assert_sec('Reset token stored hashed (never plaintext)', $storedReset && $storedReset['token_hash'] === hash('sha256', $rawReset));

$vBefore = (int)(db_fetch_one("SELECT session_version FROM users WHERE id = :id", ['id' => $tmpUid])['session_version'] ?? 1);
$consume1 = sec_consume_password_reset($rawReset, 'NewStrongPassphrase#2026');
$vAfter = (int)(db_fetch_one("SELECT session_version FROM users WHERE id = :id", ['id' => $tmpUid])['session_version'] ?? 1);
assert_sec('Reset token succeeds & invalidates active sessions', !empty($consume1['success']) && $vAfter > $vBefore);
$consume2 = sec_consume_password_reset($rawReset, 'AnotherPassphrase#2026');
assert_sec('Reset token is strictly single-use', empty($consume2['success']));

// Clean up temp test user
db_query("DELETE FROM sec_password_reset_tokens WHERE user_id = :id", ['id' => $tmpUid]);
db_query("DELETE FROM users WHERE id = :id", ['id' => $tmpUid]);

// 6. Session idle timeout enforcement
$_SESSION = [
    'user_id' => 999999,
    'user' => ['id' => 999999, 'name' => 'Test', 'role_id' => 2],
    'auth_started_at' => time() - 1000,
    'auth_last_active' => time() - 950, // > 15m idle
];
sec_enforce_session_timeouts();
assert_sec('Session expires after 15 minutes of inactivity', empty($_SESSION['user_id']));

// 7. CSRF token check
$_SESSION = [];
$tok = sec_csrf_token();
assert_sec('CSRF token verifies valid token', sec_verify_csrf($tok));
assert_sec('CSRF token rejects forged token', !sec_verify_csrf('forged-token'));

// 8. Web-root test script removed
assert_sec('test_rbac_access.php removed from web root', !file_exists(__DIR__ . '/../test_rbac_access.php'));

echo "\nPHASE 1 SECURITY SUITE: {$passed}/" . ($passed + $failed) . " PASSED\n";
exit($failed > 0 ? 1 : 0);
