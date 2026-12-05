<?php
/**
 * Team Member Management JSON API (edit + delete)
 */
header('Content-Type: application/json; charset=utf-8');
require_once __DIR__ . '/../config/db.php';

$currentUser = auth_user();
if (!$currentUser) {
    http_response_code(401);
    echo json_encode(['success' => false, 'message' => 'Authentication required.']);
    exit;
}

if ((int)($currentUser['role_id'] ?? 3) !== 1) {
    http_response_code(403);
    echo json_encode(['success' => false, 'message' => 'Only Super Administrators can manage team members.']);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['success' => false, 'message' => 'Method not allowed.']);
    exit;
}

$raw = json_decode(file_get_contents('php://input'), true);
$data = is_array($raw) ? array_merge($_POST, $raw) : $_POST;
$action = trim((string)($data['action'] ?? ''));

function role_label_for_id(int $roleId): string {
    if ($roleId === 1) return 'Super Administrator';
    if ($roleId === 2) return 'Event Director';
    return 'Gate Officer';
}

if ($action === 'edit') {
    $userId = (int)($data['user_id'] ?? 0);
    if ($userId <= 0) {
        http_response_code(400);
        echo json_encode(['success' => false, 'message' => 'Invalid team member ID.']);
        exit;
    }

    $target = db_fetch_one("SELECT * FROM users WHERE id = :id", ['id' => $userId]);
    if (!$target) {
        http_response_code(404);
        echo json_encode(['success' => false, 'message' => 'Team member not found.']);
        exit;
    }

    $name = trim((string)($data['name'] ?? ''));
    $email = trim((string)($data['email'] ?? ''));
    $phone = trim((string)($data['phone'] ?? ''));
    $roleId = (int)($data['role_id'] ?? $target['role_id'] ?? 3);
    $status = strtolower(trim((string)($data['status'] ?? ($target['status'] ?? 'active'))));
    $newPassword = (string)($data['password'] ?? '');

    if ($name === '' || mb_strlen($name) < 2) {
        http_response_code(422);
        echo json_encode(['success' => false, 'message' => 'Full name is required (at least 2 characters).']);
        exit;
    }

    if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        http_response_code(422);
        echo json_encode(['success' => false, 'message' => 'Please enter a valid email address.']);
        exit;
    }

    // Check email uniqueness
    $dup = db_fetch_one("SELECT id FROM users WHERE LOWER(email) = LOWER(:em) AND id != :id LIMIT 1", [
        'em' => $email,
        'id' => $userId
    ]);
    if ($dup) {
        http_response_code(422);
        echo json_encode(['success' => false, 'message' => 'Another team member already uses this email address.']);
        exit;
    }

    if (!in_array($roleId, [1, 2, 3], true)) {
        $roleId = 3;
    }
    if (!in_array($status, ['active', 'inactive'], true)) {
        $status = 'active';
    }

    // Protect primary Super Admin (#1) from losing admin role or being deactivated
    if ($userId === 1) {
        $roleId = 1;
        $status = 'active';
    }

    if ($newPassword !== '' && strlen($newPassword) < 6) {
        http_response_code(422);
        echo json_encode(['success' => false, 'message' => 'New password must be at least 6 characters.']);
        exit;
    }

    $updateFields = [
        'name' => $name,
        'email' => $email,
        'phone' => $phone,
        'role_id' => $roleId,
        'status' => $status,
        'is_active' => ($status === 'active') ? 1 : 0
    ];
    if ($newPassword !== '') {
        $updateFields['password'] = password_hash($newPassword, PASSWORD_BCRYPT);
    }

    try {
        db_update('users', $updateFields, 'id = :id', ['id' => $userId]);

        // Keep session in sync if editing own account
        if ((int)$currentUser['id'] === $userId) {
            $_SESSION['user']['name'] = $name;
            $_SESSION['user']['email'] = $email;
            $_SESSION['user']['role_id'] = $roleId;
            $_SESSION['user']['role'] = role_label_for_id($roleId);
        }

        audit_log('TEAM_MANAGEMENT', 'EDIT_USER', "Updated team member #{$userId} ('{$name}', role #{$roleId}) by {$currentUser['name']}");

        echo json_encode([
            'success' => true,
            'message' => "Saved changes for {$name}.",
            'user' => [
                'id' => $userId,
                'name' => $name,
                'email' => $email,
                'phone' => $phone,
                'role_id' => $roleId,
                'role_label' => role_label_for_id($roleId),
                'status' => $status
            ]
        ]);
        exit;
    } catch (Throwable $t) {
        app_log_error("Failed to update team member #{$userId}", $t);
        http_response_code(500);
        echo json_encode(['success' => false, 'message' => 'Failed to save team member changes.']);
        exit;
    }
}

if ($action === 'delete') {
    $userId = (int)($data['user_id'] ?? 0);
    if ($userId <= 1) {
        http_response_code(400);
        echo json_encode(['success' => false, 'message' => 'Primary Super Admin account cannot be removed.']);
        exit;
    }
    if ((int)$currentUser['id'] === $userId) {
        http_response_code(400);
        echo json_encode(['success' => false, 'message' => 'You cannot remove your own active account.']);
        exit;
    }

    $target = db_fetch_one("SELECT id, name, email FROM users WHERE id = :id", ['id' => $userId]);
    if (!$target) {
        http_response_code(404);
        echo json_encode(['success' => false, 'message' => 'Team member not found.']);
        exit;
    }

    try {
        db_query("DELETE FROM users WHERE id = :id", ['id' => $userId]);
        audit_log('TEAM_MANAGEMENT', 'DELETE_USER', "Removed team member {$target['name']} (ID #{$userId}) by {$currentUser['name']}");
        echo json_encode([
            'success' => true,
            'user_id' => $userId,
            'message' => "Team member '{$target['name']}' removed."
        ]);
        exit;
    } catch (Throwable $t) {
        app_log_error("Failed to delete team member #{$userId}", $t);
        http_response_code(500);
        echo json_encode(['success' => false, 'message' => 'Failed to remove team member.']);
        exit;
    }
}

http_response_code(400);
echo json_encode(['success' => false, 'message' => 'Unknown action.']);
