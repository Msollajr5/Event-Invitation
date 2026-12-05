<?php
require_once __DIR__ . '/config/db.php';

$user = auth_user();
if ($user) {
    if ((int)($user['role_id'] ?? 3) === 3) {
        header('Location: scanner.php');
    } else {
        header('Location: dashboard.php');
    }
    exit;
}

header('Location: login.php');
exit;
