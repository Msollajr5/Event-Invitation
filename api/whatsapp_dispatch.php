<?php
/**
 * WhatsApp Pass Dispatch API
 * Supports Meta WhatsApp Cloud API (when WHATSAPP_PHONE_NUMBER_ID & WHATSAPP_ACCESS_TOKEN are configured)
 * and structured WhatsApp link/queue fallback with strict phone formatting and error logging.
 */
header('Content-Type: application/json; charset=utf-8');
require_once __DIR__ . '/../config/db.php';

$user = auth_user();
if (!$user) {
    http_response_code(401);
    echo json_encode(['success' => false, 'error' => 'Authentication required.']);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['success' => false, 'error' => 'Method not allowed.']);
    exit;
}

$raw = json_decode(file_get_contents('php://input'), true);
$data = is_array($raw) ? array_merge($_POST, $raw) : $_POST;
$action = trim((string)($data['action'] ?? 'send_one'));

if ($action !== 'send_one') {
    http_response_code(400);
    echo json_encode(['success' => false, 'error' => 'Unknown dispatch action.']);
    exit;
}

$eventId = (int)($data['event_id'] ?? 0);
$guestId = (int)($data['guest_id'] ?? 0);

if ($eventId <= 0 || $guestId <= 0) {
    http_response_code(400);
    echo json_encode(['success' => false, 'error' => 'Valid event_id and guest_id are required.']);
    exit;
}

if (!can_user_access_event($eventId)) {
    http_response_code(403);
    echo json_encode(['success' => false, 'error' => 'Unauthorized for this event.']);
    exit;
}

$row = db_fetch_one("
    SELECT g.id as guest_id, g.full_name, g.phone, g.event_id,
           e.title as event_title, e.start_date, e.start_time, e.venue_name,
           i.id as invitation_id, i.reference_code,
           qt.token
    FROM guests g
    JOIN events e ON e.id = g.event_id
    LEFT JOIN invitations i ON i.guest_id = g.id AND i.event_id = g.event_id
    LEFT JOIN qr_tokens qt ON qt.invitation_id = i.id
    WHERE g.id = :gid AND g.event_id = :eid
    LIMIT 1
", ['gid' => $guestId, 'eid' => $eventId]);

if (!$row) {
    http_response_code(404);
    echo json_encode(['success' => false, 'error' => 'Guest not found for this event.']);
    exit;
}

// 1. Format & validate phone number for WhatsApp (digits only, country code included, no spaces or '+')
$defaultCc = defined('DEFAULT_COUNTRY_CODE') ? preg_replace('/[^0-9]/', '', (string)DEFAULT_COUNTRY_CODE) : (preg_replace('/[^0-9]/', '', (string)(getenv('DEFAULT_COUNTRY_CODE') ?: '255')));
$rawPhone = trim((string)($row['phone'] ?? ''));
$digits = preg_replace('/[^0-9]/', '', $rawPhone);

if ($digits !== '' && strlen($digits) === 10 && str_starts_with($digits, '0')) {
    $digits = $defaultCc . substr($digits, 1);
} elseif ($digits !== '' && strlen($digits) === 9 && !str_starts_with($digits, '0')) {
    $digits = $defaultCc . $digits;
}

if ($digits === '' || strlen($digits) < 9 || strlen($digits) > 15) {
    $errMsg = $rawPhone === ''
        ? "Missing phone number for {$row['full_name']}"
        : "Invalid WhatsApp phone format ('{$rawPhone}') for {$row['full_name']}";
    app_log_error("WhatsApp dispatch skipped: {$errMsg}");
    echo json_encode([
        'success' => false,
        'guest_id' => $guestId,
        'guest_name' => $row['full_name'],
        'error' => $errMsg
    ]);
    exit;
}

// Ensure invitation + QR token exist
$invitationId = (int)($row['invitation_id'] ?? 0);
$token = (string)($row['token'] ?? '');
if ($invitationId <= 0) {
    $refCode = 'INV-' . strtoupper(substr(preg_replace('/[^A-Za-z]/', '', $row['full_name']), 0, 3)) . '-' . rand(1000, 9999);
    $invitationId = db_insert('invitations', [
        'event_id' => $eventId,
        'guest_id' => $guestId,
        'reference_code' => $refCode,
        'status' => 'generated'
    ]);
}
if ($token === '') {
    $token = 'TKN-' . strtoupper(bin2hex(random_bytes(6)));
    db_insert('qr_tokens', [
        'invitation_id' => $invitationId,
        'token' => $token
    ]);
}

$passUrl = rtrim(APP_URL, '/') . '/pass.php?token=' . urlencode($token);
$messageText = sprintf(
    "Hello %s, here is your digital invitation pass for %s (%s at %s): %s",
    $row['full_name'],
    $row['event_title'],
    !empty($row['start_date']) ? date('M d, Y', strtotime($row['start_date'])) : 'Upcoming',
    $row['venue_name'] ?: 'Main Venue',
    $passUrl
);

$waPhoneId = defined('WHATSAPP_PHONE_NUMBER_ID') ? trim((string)WHATSAPP_PHONE_NUMBER_ID) : trim((string)(getenv('WHATSAPP_PHONE_NUMBER_ID') ?: ''));
$waAccessToken = defined('WHATSAPP_ACCESS_TOKEN') ? trim((string)WHATSAPP_ACCESS_TOKEN) : trim((string)(getenv('WHATSAPP_ACCESS_TOKEN') ?: ''));
$waLink = 'https://wa.me/' . $digits . '?text=' . rawurlencode($messageText);

$mode = 'wa_queue';
$externalId = null;

// 2. If Meta WhatsApp Cloud API credentials are configured, send via Cloud API
if ($waPhoneId !== '' && $waAccessToken !== '') {
    $mode = 'cloud_api';
    if (!function_exists('curl_init')) {
        $err = 'PHP cURL extension is not available for WhatsApp Cloud API.';
        app_log_error($err);
        echo json_encode(['success' => false, 'guest_id' => $guestId, 'guest_name' => $row['full_name'], 'error' => $err]);
        exit;
    }

    $endpoint = "https://graph.facebook.com/v19.0/" . rawurlencode($waPhoneId) . "/messages";
    $payload = json_encode([
        'messaging_product' => 'whatsapp',
        'recipient_type' => 'individual',
        'to' => $digits,
        'type' => 'text',
        'text' => [
            'preview_url' => true,
            'body' => $messageText
        ]
    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

    $ch = curl_init($endpoint);
    curl_setopt_array($ch, [
        CURLOPT_POST => true,
        CURLOPT_POSTFIELDS => $payload,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT => 15,
        CURLOPT_HTTPHEADER => [
            'Authorization: Bearer ' . $waAccessToken,
            'Content-Type: application/json'
        ]
    ]);
    $respBody = curl_exec($ch);
    $curlErr = curl_error($ch);
    $httpCode = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    $decoded = is_string($respBody) ? json_decode($respBody, true) : null;
    if ($curlErr || $httpCode < 200 || $httpCode >= 300) {
        $apiErr = $curlErr ?: ($decoded['error']['message'] ?? "WhatsApp API HTTP {$httpCode}");
        app_log_error("WhatsApp Cloud API error for guest #{$guestId} ({$digits}): {$apiErr}");
        try {
            db_insert('message_logs', [
                'invitation_id' => $invitationId,
                'channel' => 'whatsapp',
                'recipient' => $digits,
                'status' => 'failed',
                'error_message' => mb_substr($apiErr, 0, 500),
                'created_at' => date('Y-m-d H:i:s')
            ]);
        } catch (Throwable $ignore) {}

        echo json_encode([
            'success' => false,
            'mode' => $mode,
            'guest_id' => $guestId,
            'guest_name' => $row['full_name'],
            'phone' => $digits,
            'error' => $apiErr
        ]);
        exit;
    }

    $externalId = $decoded['messages'][0]['id'] ?? null;
}

// 3. Persist delivered status & log
$now = date('Y-m-d H:i:s');
db_update('invitations', [
    'status' => 'delivered',
    'sent_via' => 'whatsapp',
    'sent_at' => $now,
    'delivered_at' => $now
], 'id = :id', ['id' => $invitationId]);

try {
    db_insert('message_logs', [
        'invitation_id' => $invitationId,
        'channel' => 'whatsapp',
        'recipient' => $digits,
        'status' => 'sent',
        'provider_message_id' => $externalId,
        'created_at' => $now
    ]);
} catch (Throwable $ignore) {
    // Optional table
}

echo json_encode([
    'success' => true,
    'mode' => $mode,
    'guest_id' => $guestId,
    'guest_name' => $row['full_name'],
    'phone' => $digits,
    'pass_url' => $passUrl,
    'wa_url' => $waLink,
    'message_id' => $externalId
]);
