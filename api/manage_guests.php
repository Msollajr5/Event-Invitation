<?php
/**
 * Guest Management JSON API (edit + delete with clean cascade)
 */
header('Content-Type: application/json; charset=utf-8');
require_once __DIR__ . '/../config/db.php';

$user = auth_user();
if (!$user) {
    http_response_code(401);
    echo json_encode(['success' => false, 'message' => 'Authentication required.']);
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

/**
 * Validate and normalize a phone number for WhatsApp (digits only, 9-15 digits).
 * Empty string is allowed if the user leaves phone blank.
 */
function normalize_whatsapp_phone(string $rawPhone): array {
    $trimmed = trim($rawPhone);
    if ($trimmed === '') {
        return ['valid' => true, 'formatted' => '', 'digits' => ''];
    }
    $digits = preg_replace('/[^0-9]/', '', $trimmed);
    // Normalize local TZ 0XXXXXXXXX -> 255XXXXXXXXX
    if (strlen($digits) === 10 && str_starts_with($digits, '0')) {
        $digits = '255' . substr($digits, 1);
    }
    if (strlen($digits) < 9 || strlen($digits) > 15) {
        return [
            'valid' => false,
            'error' => 'Enter a valid WhatsApp phone number with country code (e.g. 255712345678, 9–15 digits).'
        ];
    }
    return ['valid' => true, 'formatted' => '+' . $digits, 'digits' => $digits];
}

if ($action === 'delete') {
    $guestId = (int)($data['guest_id'] ?? 0);
    if ($guestId <= 0) {
        http_response_code(400);
        echo json_encode(['success' => false, 'message' => 'Invalid guest ID.']);
        exit;
    }

    $guest = db_fetch_one("SELECT * FROM guests WHERE id = :id", ['id' => $guestId]);
    if (!$guest) {
        http_response_code(404);
        echo json_encode(['success' => false, 'message' => 'Guest not found.']);
        exit;
    }

    if (!can_user_access_event((int)$guest['event_id'])) {
        http_response_code(403);
        echo json_encode(['success' => false, 'message' => 'Unauthorized to delete this guest.']);
        exit;
    }

    $pdo = get_db();
    try {
        $pdo->beginTransaction();

        $invs = db_fetch_all("SELECT id FROM invitations WHERE guest_id = :gid", ['gid' => $guestId]);
        foreach ($invs as $inv) {
            db_query("DELETE FROM qr_tokens WHERE invitation_id = :iid", ['iid' => $inv['id']]);
            db_query("DELETE FROM check_ins WHERE invitation_id = :iid", ['iid' => $inv['id']]);
            try {
                db_query("DELETE FROM message_logs WHERE invitation_id = :iid", ['iid' => $inv['id']]);
            } catch (Throwable $ignore) {}
            db_query("DELETE FROM invitations WHERE id = :iid", ['iid' => $inv['id']]);
        }
        db_query("DELETE FROM check_ins WHERE guest_id = :gid", ['gid' => $guestId]);
        db_query("DELETE FROM guests WHERE id = :gid", ['gid' => $guestId]);

        $pdo->commit();

        audit_log('GUEST_MANAGEMENT', 'DELETE_GUEST', "Removed guest '{$guest['full_name']}' (ID #{$guestId}) and voided pass by {$user['name']}");

        echo json_encode([
            'success' => true,
            'guest_id' => $guestId,
            'message' => "Guest '{$guest['full_name']}' deleted."
        ]);
        exit;
    } catch (Throwable $t) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        app_log_error("Failed to delete guest #{$guestId}", $t);
        http_response_code(500);
        echo json_encode(['success' => false, 'message' => 'Failed to delete guest. Please try again.']);
        exit;
    }
}

if ($action === 'edit') {
    $guestId = (int)($data['guest_id'] ?? 0);
    if ($guestId <= 0) {
        http_response_code(400);
        echo json_encode(['success' => false, 'message' => 'Invalid guest ID.']);
        exit;
    }

    $guest = db_fetch_one("SELECT * FROM guests WHERE id = :id", ['id' => $guestId]);
    if (!$guest) {
        http_response_code(404);
        echo json_encode(['success' => false, 'message' => 'Guest not found.']);
        exit;
    }

    if (!can_user_access_event((int)$guest['event_id'])) {
        http_response_code(403);
        echo json_encode(['success' => false, 'message' => 'Unauthorized to edit this guest.']);
        exit;
    }

    $fullName = trim((string)($data['full_name'] ?? ''));
    $phoneRaw = trim((string)($data['phone'] ?? ''));
    $email = trim((string)($data['email'] ?? ''));
    $categoryId = (int)($data['guest_category_id'] ?? $guest['guest_category_id'] ?? 1);
    $attendees = max(1, min(50, (int)($data['permitted_attendees'] ?? $guest['permitted_attendees'] ?? 1)));
    $notes = trim((string)($data['notes'] ?? ($guest['notes'] ?? '')));

    if ($fullName === '' || mb_strlen($fullName) < 2) {
        http_response_code(422);
        echo json_encode(['success' => false, 'message' => 'Guest full name is required (at least 2 characters).']);
        exit;
    }

    $phoneCheck = normalize_whatsapp_phone($phoneRaw);
    if (!$phoneCheck['valid']) {
        http_response_code(422);
        echo json_encode(['success' => false, 'message' => $phoneCheck['error']]);
        exit;
    }

    if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        http_response_code(422);
        echo json_encode(['success' => false, 'message' => 'Please enter a valid email address.']);
        exit;
    }

    $parts = explode(' ', $fullName, 2);
    $firstName = $parts[0];
    $lastName = $parts[1] ?? '';

    try {
        db_update('guests', [
            'first_name' => $firstName,
            'last_name' => $lastName,
            'full_name' => $fullName,
            'phone' => $phoneCheck['formatted'],
            'email' => $email,
            'guest_category_id' => $categoryId,
            'permitted_attendees' => $attendees,
            'notes' => $notes
        ], 'id = :id', ['id' => $guestId]);

        $cat = db_fetch_one("SELECT id, name, color FROM guest_categories WHERE id = :cid", ['cid' => $categoryId]);

        audit_log('GUEST_MANAGEMENT', 'EDIT_GUEST', "Updated guest #{$guestId} ('{$fullName}') by {$user['name']}");

        echo json_encode([
            'success' => true,
            'message' => "Saved changes for {$fullName}.",
            'guest' => [
                'id' => $guestId,
                'full_name' => $fullName,
                'phone' => $phoneCheck['formatted'],
                'phone_digits' => $phoneCheck['digits'],
                'email' => $email,
                'guest_category_id' => $categoryId,
                'category_name' => $cat['name'] ?? 'Regular',
                'category_color' => $cat['color'] ?? '#3b82f6',
                'permitted_attendees' => $attendees,
                'notes' => $notes
            ]
        ]);
        exit;
    } catch (Throwable $t) {
        app_log_error("Failed to update guest #{$guestId}", $t);
        http_response_code(500);
        echo json_encode(['success' => false, 'message' => 'Failed to save guest changes.']);
        exit;
    }
}

http_response_code(400);
echo json_encode(['success' => false, 'message' => 'Unknown action.']);
