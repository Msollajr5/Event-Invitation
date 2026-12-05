<?php
/**
 * Event Management JSON API (delete with full cascade)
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

if ($action === 'delete') {
    $eventId = (int)($data['event_id'] ?? 0);
    if ($eventId <= 0) {
        http_response_code(400);
        echo json_encode(['success' => false, 'message' => 'Invalid event ID.']);
        exit;
    }

    if (!can_user_access_event($eventId)) {
        http_response_code(403);
        echo json_encode(['success' => false, 'message' => 'You do not have permission to delete this event.']);
        exit;
    }

    $ev = db_fetch_one("SELECT id, title FROM events WHERE id = :id", ['id' => $eventId]);
    if (!$ev) {
        http_response_code(404);
        echo json_encode(['success' => false, 'message' => 'Event not found.']);
        exit;
    }

    $pdo = get_db();
    try {
        $pdo->beginTransaction();

        // 1. Delete QR tokens and message logs for this event's invitations
        $invIds = db_fetch_all("SELECT id FROM invitations WHERE event_id = :eid", ['eid' => $eventId]);
        if (!empty($invIds)) {
            $ids = array_map(static fn($r) => (int)$r['id'], $invIds);
            $placeholders = implode(',', array_fill(0, count($ids), '?'));
            $stmt = $pdo->prepare("DELETE FROM qr_tokens WHERE invitation_id IN ({$placeholders})");
            $stmt->execute($ids);

            try {
                $stmt2 = $pdo->prepare("DELETE FROM message_logs WHERE invitation_id IN ({$placeholders})");
                $stmt2->execute($ids);
            } catch (Throwable $ignore) {
                // Table may not exist in all installs
            }
        }

        // 2. Delete check-ins, invitations, guests, gates, card designs & studio data
        foreach ([
            "DELETE FROM check_ins WHERE event_id = :eid",
            "DELETE FROM invitations WHERE event_id = :eid",
            "DELETE FROM guests WHERE event_id = :eid",
            "DELETE FROM gates WHERE event_id = :eid",
            "DELETE FROM invitation_designs WHERE event_id = :eid",
        ] as $sql) {
            db_query($sql, ['eid' => $eventId]);
        }

        // Optional Invitation Studio tables
        foreach ([
            "DELETE FROM invitation_guestbook WHERE event_id = :eid",
            "DELETE FROM invitation_site_media WHERE event_id = :eid",
            "DELETE FROM invitation_sites WHERE event_id = :eid",
        ] as $sql) {
            try {
                db_query($sql, ['eid' => $eventId]);
            } catch (Throwable $ignore) {
                // Table may not exist yet
            }
        }

        // 3. Delete event itself
        db_query("DELETE FROM events WHERE id = :eid", ['eid' => $eventId]);

        $pdo->commit();

        if (!empty($_SESSION['active_event_id']) && (int)$_SESSION['active_event_id'] === $eventId) {
            unset($_SESSION['active_event_id']);
        }

        audit_log('EVENT_MANAGEMENT', 'EVENT_DELETED', "Event #{$eventId} ('{$ev['title']}') and all associated guests, passes, and card designs deleted by {$user['name']}");

        echo json_encode([
            'success' => true,
            'event_id' => $eventId,
            'message' => "Event '{$ev['title']}' deleted successfully."
        ]);
        exit;
    } catch (Throwable $t) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        app_log_error("Failed to delete event #{$eventId}", $t);
        http_response_code(500);
        echo json_encode(['success' => false, 'message' => 'Failed to delete event. Please try again.']);
        exit;
    }
}

http_response_code(400);
echo json_encode(['success' => false, 'message' => 'Unknown action.']);
