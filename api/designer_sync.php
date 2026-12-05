<?php
/**
 * Real-Time Card Designer Event & Guest Synchronization API
 * Connects Event Selector -> Events DB and Guest Selector -> Guests/Invitations/QR Tokens DB
 */
header('Content-Type: application/json; charset=utf-8');
require_once __DIR__ . '/../config/db.php';
require_role(2);

$action = trim($_GET['action'] ?? $_POST['action'] ?? '');
$eventId = (int)($_GET['event_id'] ?? $_POST['event_id'] ?? 0);

if ($eventId <= 0) {
    http_response_code(400);
    echo json_encode(['success' => false, 'error' => 'Valid event_id is required.', 'code' => 'INVALID_EVENT_ID']);
    exit;
}

require_event_access($eventId);

function extract_guest_seat_info(?string $notes): string {
    if (!$notes) return '';
    if (preg_match('/(?:table|seat|gate|zone|section)\s*[:#\-]?\s*[^\n,;]+/i', $notes, $m)) {
        return trim($m[0]);
    }
    return '';
}

if ($action === 'get_event') {
    $event = db_fetch_one("
        SELECT e.id, e.title, e.description, e.start_date, e.end_date, e.start_time, e.end_time,
               e.venue_name, e.venue_address,
               ec.name AS category_name, ec.slug AS category_slug
        FROM events e
        LEFT JOIN event_categories ec ON ec.id = e.event_category_id
        WHERE e.id = :id AND e.deleted_at IS NULL
        LIMIT 1
    ", ['id' => $eventId]);

    if (!$event) {
        http_response_code(404);
        echo json_encode(['success' => false, 'error' => 'Event not found.', 'code' => 'EVENT_NOT_FOUND']);
        exit;
    }

    $guests = db_fetch_all("
        SELECT g.id AS guest_id, g.full_name, g.notes, g.permitted_attendees,
               gc.name AS category_name,
               i.id AS invitation_id, i.reference_code,
               qt.token AS qr_token, qt.is_revoked
        FROM invitations i
        JOIN guests g ON g.id = i.guest_id
        LEFT JOIN guest_categories gc ON gc.id = g.guest_category_id
        LEFT JOIN qr_tokens qt ON qt.invitation_id = i.id AND qt.is_revoked = 0
        WHERE i.event_id = :eid AND g.deleted_at IS NULL
        ORDER BY g.id ASC
        LIMIT 100
    ", ['eid' => $eventId]);

    foreach ($guests as &$g) {
        $g['guest_id'] = (int)$g['guest_id'];
        $g['invitation_id'] = (int)$g['invitation_id'];
        $g['seat_info'] = extract_guest_seat_info($g['notes'] ?? '');
        unset($g['notes']);
    }
    unset($g);

    $savedDesignRow = db_fetch_one(
        "SELECT id, name, orientation, canvas_data, background_color, canva_bg_mime FROM invitation_designs WHERE event_id = :eid ORDER BY id DESC LIMIT 1",
        ['eid' => $eventId]
    );
    $savedDesign = null;
    if ($savedDesignRow) {
        $cfg = json_decode($savedDesignRow['canvas_data'] ?? '{}', true);
        if (is_array($cfg)) {
            if (isset($cfg['canvaBgData']) && $cfg['canvaBgData'] === '__STORED_IN_DB__') {
                $cfg['canvaBgData'] = '__FETCH:' . APP_URL . '/api/poster.php?design_id=' . (int)$savedDesignRow['id'] . '__';
            }
            $savedDesign = [
                'id' => (int)$savedDesignRow['id'],
                'name' => $savedDesignRow['name'],
                'orientation' => $savedDesignRow['orientation'],
                'background_color' => $savedDesignRow['background_color'],
                'config' => $cfg
            ];
        }
    }

    echo json_encode([
        'success' => true,
        'event' => [
            'id' => (int)$event['id'],
            'title' => (string)($event['title'] ?? ''),
            'category_name' => (string)($event['category_name'] ?? ''),
            'category_slug' => (string)($event['category_slug'] ?? ''),
            'description' => (string)($event['description'] ?? ''),
            'start_date' => (string)($event['start_date'] ?? ''),
            'end_date' => (string)($event['end_date'] ?? ''),
            'start_time' => (string)($event['start_time'] ?? ''),
            'end_time' => (string)($event['end_time'] ?? ''),
            'venue_name' => (string)($event['venue_name'] ?? ''),
            'venue_address' => (string)($event['venue_address'] ?? ''),
        ],
        'guests' => $guests,
        'savedDesign' => $savedDesign
    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

if ($action === 'get_guest') {
    $guestId = (int)($_GET['guest_id'] ?? $_POST['guest_id'] ?? 0);
    if ($guestId <= 0) {
        http_response_code(400);
        echo json_encode(['success' => false, 'error' => 'Valid guest_id is required.', 'code' => 'INVALID_GUEST_ID']);
        exit;
    }

    // Strict validation: guest MUST belong to the selected event
    $guest = db_fetch_one("
        SELECT g.id AS guest_id, g.event_id AS guest_event_id, g.full_name, g.notes, g.permitted_attendees,
               gc.name AS category_name,
               i.id AS invitation_id, i.event_id AS invitation_event_id, i.reference_code,
               qt.token AS qr_token, qt.is_revoked
        FROM invitations i
        JOIN guests g ON g.id = i.guest_id
        LEFT JOIN guest_categories gc ON gc.id = g.guest_category_id
        LEFT JOIN qr_tokens qt ON qt.invitation_id = i.id AND qt.is_revoked = 0
        WHERE i.event_id = :eid AND g.id = :gid AND g.deleted_at IS NULL
        LIMIT 1
    ", ['eid' => $eventId, 'gid' => $guestId]);

    if (!$guest) {
        http_response_code(403);
        echo json_encode([
            'success' => false,
            'error' => 'Selected guest does not belong to this event.',
            'code' => 'GUEST_EVENT_MISMATCH'
        ]);
        exit;
    }

    $qrToken = $guest['qr_token'] ?? '';
    if (empty($qrToken) && !empty($guest['invitation_id'])) {
        $qrToken = 'TKN-' . strtoupper(bin2hex(random_bytes(6)));
        db_insert('qr_tokens', [
            'invitation_id' => (int)$guest['invitation_id'],
            'token' => $qrToken,
            'is_revoked' => 0,
            'created_at' => date('Y-m-d H:i:s'),
        ]);
    }

    $seatInfo = extract_guest_seat_info($guest['notes'] ?? '');
    echo json_encode([
        'success' => true,
        'guest' => [
            'guest_id' => (int)$guest['guest_id'],
            'event_id' => (int)$eventId,
            'full_name' => (string)($guest['full_name'] ?? ''),
            'category_name' => (string)($guest['category_name'] ?? ''),
            'seat_info' => $seatInfo,
            'permitted_attendees' => (int)($guest['permitted_attendees'] ?? 1),
            'invitation_id' => (int)$guest['invitation_id'],
            'reference_code' => (string)($guest['reference_code'] ?? ''),
            'qr_token' => $qrToken,
            'qr_url' => APP_URL . '/pass.php?token=' . rawurlencode($qrToken)
        ]
    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

if ($action === 'validate_qr') {
    $guestId = (int)($_GET['guest_id'] ?? 0);
    $token = trim($_GET['token'] ?? '');
    if ($guestId <= 0 || $token === '') {
        http_response_code(400);
        echo json_encode(['success' => false, 'valid' => false, 'error' => 'guest_id and token are required.']);
        exit;
    }
    $row = db_fetch_one("
        SELECT qt.id, qt.token, qt.is_revoked, i.event_id, i.guest_id
        FROM qr_tokens qt
        JOIN invitations i ON i.id = qt.invitation_id
        WHERE qt.token = :tok AND i.event_id = :eid AND i.guest_id = :gid AND qt.is_revoked = 0
        LIMIT 1
    ", ['tok' => $token, 'eid' => $eventId, 'gid' => $guestId]);

    echo json_encode([
        'success' => true,
        'valid' => (bool)$row
    ]);
    exit;
}

if ($action === 'apply_selection') {
    $guestId = (int)($_GET['guest_id'] ?? $_POST['guest_id'] ?? 0);
    if ($guestId <= 0) {
        http_response_code(400);
        echo json_encode(['success' => false, 'error' => 'Please select a guest before applying changes.', 'code' => 'MISSING_GUEST_ID']);
        exit;
    }

    $event = db_fetch_one("
        SELECT e.id, e.title, e.description, e.start_date, e.end_date, e.start_time, e.end_time,
               e.venue_name, e.venue_address,
               ec.name AS category_name, ec.slug AS category_slug
        FROM events e
        LEFT JOIN event_categories ec ON ec.id = e.event_category_id
        WHERE e.id = :id AND e.deleted_at IS NULL
        LIMIT 1
    ", ['id' => $eventId]);

    if (!$event) {
        http_response_code(404);
        echo json_encode(['success' => false, 'error' => 'Selected event was not found.', 'code' => 'EVENT_NOT_FOUND']);
        exit;
    }

    $guest = db_fetch_one("
        SELECT g.id AS guest_id, g.full_name, g.notes, g.permitted_attendees,
               gc.name AS category_name,
               i.id AS invitation_id, i.reference_code,
               qt.token AS qr_token
        FROM invitations i
        JOIN guests g ON g.id = i.guest_id
        LEFT JOIN guest_categories gc ON gc.id = g.guest_category_id
        LEFT JOIN qr_tokens qt ON qt.invitation_id = i.id AND qt.is_revoked = 0
        WHERE i.event_id = :eid AND g.id = :gid AND g.deleted_at IS NULL
        LIMIT 1
    ", ['eid' => $eventId, 'gid' => $guestId]);

    if (!$guest) {
        http_response_code(403);
        echo json_encode(['success' => false, 'error' => 'Selected guest does not belong to the selected event.', 'code' => 'GUEST_EVENT_MISMATCH']);
        exit;
    }

    $qrToken = $guest['qr_token'] ?? '';
    if (empty($qrToken) && !empty($guest['invitation_id'])) {
        $qrToken = 'TKN-' . strtoupper(bin2hex(random_bytes(6)));
        db_insert('qr_tokens', [
            'invitation_id' => (int)$guest['invitation_id'],
            'token' => $qrToken,
            'is_revoked' => 0,
            'created_at' => date('Y-m-d H:i:s'),
        ]);
    }
    if (empty($qrToken)) {
        http_response_code(422);
        echo json_encode(['success' => false, 'error' => 'Guest does not have a valid QR token.', 'code' => 'MISSING_QR_TOKEN']);
        exit;
    }

    $guests = db_fetch_all("
        SELECT g.id AS guest_id, g.full_name, g.notes, g.permitted_attendees,
               gc.name AS category_name,
               i.id AS invitation_id, i.reference_code,
               qt.token AS qr_token
        FROM invitations i
        JOIN guests g ON g.id = i.guest_id
        LEFT JOIN guest_categories gc ON gc.id = g.guest_category_id
        LEFT JOIN qr_tokens qt ON qt.invitation_id = i.id AND qt.is_revoked = 0
        WHERE i.event_id = :eid AND g.deleted_at IS NULL
        ORDER BY g.id ASC
        LIMIT 100
    ", ['eid' => $eventId]);
    foreach ($guests as &$gItem) {
        $gItem['guest_id'] = (int)$gItem['guest_id'];
        $gItem['invitation_id'] = (int)$gItem['invitation_id'];
        $gItem['seat_info'] = extract_guest_seat_info($gItem['notes'] ?? '');
        unset($gItem['notes']);
    }
    unset($gItem);

    echo json_encode([
        'success' => true,
        'event' => [
            'id' => (int)$event['id'],
            'title' => (string)($event['title'] ?? ''),
            'category_name' => (string)($event['category_name'] ?? ''),
            'category_slug' => (string)($event['category_slug'] ?? ''),
            'description' => (string)($event['description'] ?? ''),
            'start_date' => (string)($event['start_date'] ?? ''),
            'end_date' => (string)($event['end_date'] ?? ''),
            'start_time' => (string)($event['start_time'] ?? ''),
            'end_time' => (string)($event['end_time'] ?? ''),
            'venue_name' => (string)($event['venue_name'] ?? ''),
            'venue_address' => (string)($event['venue_address'] ?? ''),
        ],
        'guest' => [
            'guest_id' => (int)$guest['guest_id'],
            'event_id' => (int)$eventId,
            'full_name' => (string)($guest['full_name'] ?? ''),
            'category_name' => (string)($guest['category_name'] ?? ''),
            'seat_info' => extract_guest_seat_info($guest['notes'] ?? ''),
            'permitted_attendees' => (int)($guest['permitted_attendees'] ?? 1),
            'invitation_id' => (int)$guest['invitation_id'],
            'reference_code' => (string)($guest['reference_code'] ?? ''),
            'qr_token' => $qrToken,
            'qr_url' => APP_URL . '/pass.php?token=' . rawurlencode($qrToken)
        ],
        'guests' => $guests
    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

http_response_code(400);
echo json_encode(['success' => false, 'error' => 'Unknown action.']);
