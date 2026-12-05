<?php
/**
 * Leula Events — Invitation Studio & Public Invitation API
 * Authenticated endpoints: load, save, publish, upload, guestbook_moderate
 * Public endpoints: guestbook_list, guestbook_post
 */
require_once __DIR__ . '/../includes/invite_site_lib.php';
invite_ensure_tables();

$action = trim($_GET['action'] ?? $_POST['action'] ?? '');
$publicActions = ['guestbook_list', 'guestbook_post'];

if (!in_array($action, $publicActions, true)) {
    // Authenticated studio actions (Super Admin / Event Director)
    if (!auth_user() || user_role_id() > 2) {
        invite_json(['success' => false, 'error' => 'Unauthorized.'], 403);
    }
    $eventId = (int)($_GET['event_id'] ?? $_POST['event_id'] ?? 0);
    $rawBody = null;
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && stripos($_SERVER['CONTENT_TYPE'] ?? '', 'application/json') !== false) {
        $rawBody = json_decode(file_get_contents('php://input'), true);
        if (is_array($rawBody) && isset($rawBody['event_id']) && $eventId <= 0) {
            $eventId = (int)$rawBody['event_id'];
        }
    }
    if ($eventId <= 0 || !can_user_access_event($eventId)) {
        invite_json(['success' => false, 'error' => 'Event not found or access denied.'], 403);
    }

    if ($action === 'load') {
        $ev = invite_event_payload($eventId);
        if (!$ev) invite_json(['success' => false, 'error' => 'Event not found.'], 404);
        $site = invite_site_by_event($eventId);
        $guests = invite_event_guests($eventId);
        $gb = db_fetch_all("SELECT id, author_name, message, attending, status, created_at FROM invitation_guestbook WHERE event_id = :e ORDER BY id DESC LIMIT 100", ['e' => $eventId]);
        $siteOut = null;
        if ($site) {
            $siteOut = [
                'id' => (int)$site['id'],
                'template_id' => $site['template_id'],
                'slug' => $site['slug'],
                'status' => $site['status'],
                'version' => (int)$site['version'],
                'content' => json_decode($site['content'] ?: '{}', true) ?: [],
                'published_at' => $site['published_at'],
                'updated_at' => $site['updated_at'],
                'public_url' => invite_public_url($site['slug']),
            ];
        }
        invite_json([
            'success' => true,
            'event' => $ev,
            'guests' => $guests,
            'site' => $siteOut,
            'guestbook' => $gb,
            'csrf' => invite_csrf_token(),
        ]);
    }

    if ($action === 'save' || $action === 'publish') {
        invite_check_csrf();
        $body = is_array($rawBody) ? $rawBody : $_POST;
        $templateId = preg_replace('/[^a-z0-9_]/i', '', (string)($body['template_id'] ?? 'jasmine_green'));
        if ($templateId === '') $templateId = 'jasmine_green';
        $contentRaw = $body['content'] ?? [];
        if (is_string($contentRaw)) $contentRaw = json_decode($contentRaw, true);
        if (!is_array($contentRaw)) invite_json(['success' => false, 'error' => 'Invalid content payload.'], 400);

        $sanitized = invite_sanitize_content($contentRaw);
        $jsonStr = json_encode($sanitized, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        if ($jsonStr === false || strlen($jsonStr) > INVITE_MAX_CONTENT_BYTES) {
            invite_json(['success' => false, 'error' => 'Invitation content exceeds size limit.'], 413);
        }

        $now = date('Y-m-d H:i:s');
        $ev = invite_event_payload($eventId);
        $existing = invite_site_by_event($eventId);
        $isPublish = ($action === 'publish');

        if ($existing) {
            $nextVer = (int)$existing['version'] + 1;
            $update = [
                'template_id' => $templateId,
                'content' => $jsonStr,
                'status' => 'published',
                'published_content' => $jsonStr,
                'published_template_id' => $templateId,
                'published_at' => $now,
                'version' => $nextVer,
                'updated_at' => $now,
            ];
            db_update('invitation_sites', $update, 'id = :id', ['id' => (int)$existing['id']]);
            $slug = $existing['slug'];
            $status = 'published';
        } else {
            $slug = invite_unique_slug($ev['title'] ?? 'invitation');
            $nextVer = 1;
            $status = 'published';
            db_insert('invitation_sites', [
                'event_id' => $eventId,
                'template_id' => $templateId,
                'slug' => $slug,
                'status' => $status,
                'content' => $jsonStr,
                'published_content' => $jsonStr,
                'published_template_id' => $templateId,
                'version' => $nextVer,
                'created_by' => (int)($_SESSION['user_id'] ?? 1),
                'published_at' => $now,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }

        audit_log('INVITATION_SITE', $isPublish ? 'PUBLISH_INVITATION' : 'SAVE_INVITATION_DRAFT', "Event #{$eventId} ({$templateId}) v{$nextVer}");
        invite_json([
            'success' => true,
            'slug' => $slug,
            'status' => $status,
            'version' => $nextVer,
            'updated_at' => $now,
            'published_at' => $isPublish ? $now : ($existing['published_at'] ?? null),
            'public_url' => invite_public_url($slug),
        ]);
    }

    if ($action === 'upload') {
        invite_check_csrf();
        $kind = ($_POST['kind'] ?? 'image') === 'audio' ? 'audio' : 'image';
        $uploadErr = $_FILES['file']['error'] ?? UPLOAD_ERR_NO_FILE;
        if (empty($_FILES['file']) || $uploadErr !== UPLOAD_ERR_OK) {
            if ($uploadErr === UPLOAD_ERR_INI_SIZE || $uploadErr === UPLOAD_ERR_FORM_SIZE) {
                invite_json(['success' => false, 'code' => 'FILE_TOO_LARGE', 'error' => 'File exceeds server PHP upload limit.'], 413);
            }
            invite_json(['success' => false, 'error' => 'Please select a valid file to upload.'], 400);
        }
        $file = $_FILES['file'];
        $maxBytes = $kind === 'audio' ? 15 * 1024 * 1024 : 12 * 1024 * 1024;
        if ((int)$file['size'] <= 0 || (int)$file['size'] > $maxBytes) {
            invite_json(['success' => false, 'code' => 'FILE_TOO_LARGE', 'error' => $kind === 'audio' ? 'Audio must be under 15 MB.' : 'Image must be under 12 MB.'], 413);
        }

        $finfo = function_exists('finfo_open') ? @finfo_open(FILEINFO_MIME_TYPE) : null;
        $mime = $finfo ? (string)@finfo_file($finfo, $file['tmp_name']) : (string)($file['type'] ?? '');
        if ($finfo) @finfo_close($finfo);

        // Fallback magic-byte image detection for shared hosting without fileinfo or phone uploads
        if ($kind === 'image' && ($mime === '' || $mime === 'application/octet-stream') && function_exists('getimagesize')) {
            $imgInfo = @getimagesize($file['tmp_name']);
            if (!empty($imgInfo['mime'])) {
                $mime = (string)$imgInfo['mime'];
            }
        }

        $allowed = $kind === 'audio'
            ? ['audio/mpeg' => 'mp3', 'audio/mp3' => 'mp3', 'audio/ogg' => 'ogg', 'audio/wav' => 'wav', 'audio/x-wav' => 'wav', 'audio/mp4' => 'm4a', 'audio/x-m4a' => 'm4a', 'audio/aac' => 'm4a']
            : ['image/jpeg' => 'jpg', 'image/pjpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp', 'image/gif' => 'gif'];

        if (!isset($allowed[$mime])) {
            invite_json(['success' => false, 'error' => 'Unsupported file format (' . htmlspecialchars($mime) . '). Use JPG, PNG, or WEBP.'], 400);
        }
        $ext = $allowed[$mime];
        $relDir = "uploads/invitations/{$eventId}";
        $absDir = dirname(__DIR__) . '/' . $relDir;
        if (!is_dir($absDir) && !@mkdir($absDir, 0755, true)) {
            invite_json(['success' => false, 'error' => 'Could not create upload directory.'], 500);
        }
        $filename = $kind . '_' . date('YmdHis') . '_' . bin2hex(random_bytes(5)) . '.' . $ext;
        $relPath = $relDir . '/' . $filename;
        $absPath = $absDir . '/' . $filename;

        if (!move_uploaded_file($file['tmp_name'], $absPath)) {
            invite_json(['success' => false, 'error' => 'Failed to save uploaded file.'], 500);
        }
        $mediaId = db_insert('invitation_site_media', [
            'event_id' => $eventId,
            'kind' => $kind,
            'file_path' => $relPath,
            'mime' => $mime,
            'size_bytes' => (int)$file['size'],
            'original_name' => mb_substr((string)($file['name'] ?? $filename), 0, 200),
            'uploaded_by' => (int)($_SESSION['user_id'] ?? 1),
            'created_at' => date('Y-m-d H:i:s'),
        ]);
        invite_json(['success' => true, 'media_id' => $mediaId, 'url' => $relPath, 'kind' => $kind]);
    }

    if ($action === 'guestbook_moderate') {
        invite_check_csrf();
        $body = is_array($rawBody) ? $rawBody : $_POST;
        $msgId = (int)($body['id'] ?? 0);
        $status = (string)($body['status'] ?? '');
        if ($msgId <= 0 || !in_array($status, ['approved', 'hidden', 'delete'], true)) {
            invite_json(['success' => false, 'error' => 'Invalid moderation action.'], 400);
        }
        if ($status === 'delete') {
            db_query("DELETE FROM invitation_guestbook WHERE id = :id AND event_id = :e", ['id' => $msgId, 'e' => $eventId]);
        } else {
            db_update('invitation_guestbook', ['status' => $status], 'id = :id AND event_id = :e', ['id' => $msgId, 'e' => $eventId]);
        }
        invite_json(['success' => true]);
    }

    invite_json(['success' => false, 'error' => 'Unknown action.'], 400);
}

// =========================================================================
// PUBLIC ENDPOINTS (Published Invitation: Guestbook)
// =========================================================================
$rawBody = ($_SERVER['REQUEST_METHOD'] === 'POST') ? (json_decode(file_get_contents('php://input'), true) ?: $_POST) : $_GET;
$slug = trim((string)($rawBody['slug'] ?? $_GET['slug'] ?? ''));
if ($slug === '') invite_json(['success' => false, 'error' => 'Missing invitation slug.'], 400);

$site = db_fetch_one("SELECT * FROM invitation_sites WHERE slug = :s AND status = 'published' LIMIT 1", ['s' => $slug]);
if (!$site) invite_json(['success' => false, 'error' => 'Published invitation not found.'], 404);
$eventId = (int)$site['event_id'];
$pubContent = json_decode($site['published_content'] ?: $site['content'] ?: '{}', true) ?: [];

if ($action === 'guestbook_list') {
    $rows = db_fetch_all("SELECT id, author_name, message, attending, created_at FROM invitation_guestbook WHERE event_id = :e AND status = 'approved' ORDER BY id DESC LIMIT 60", ['e' => $eventId]);
    invite_json(['success' => true, 'messages' => $rows]);
}

if ($action === 'guestbook_post') {
    $gbCfg = $pubContent['sections']['guestbook'] ?? [];
    if (empty($gbCfg['enabled'])) {
        invite_json(['success' => false, 'error' => 'Guestbook is disabled for this invitation.'], 403);
    }
    $name = trim(strip_tags((string)($rawBody['name'] ?? '')));
    $msg = trim(strip_tags((string)($rawBody['message'] ?? '')));
    $att = (string)($rawBody['attending'] ?? '');
    if (!in_array($att, ['yes', 'no', 'maybe'], true)) $att = null;
    if ($name === '' || $msg === '') {
        invite_json(['success' => false, 'error' => 'Please enter both your name and a message.'], 400);
    }
    $guest = invite_resolve_guest($eventId, (string)($rawBody['token'] ?? ''), '');
    $moderated = !isset($gbCfg['moderation']) || !empty($gbCfg['moderation']);
    $status = $moderated ? 'pending' : 'approved';
    db_insert('invitation_guestbook', [
        'event_id' => $eventId,
        'guest_id' => $guest ? $guest['guest_id'] : null,
        'author_name' => mb_substr($name, 0, 120),
        'message' => mb_substr($msg, 0, 1000),
        'attending' => $att,
        'status' => $status,
        'ip_address' => $_SERVER['REMOTE_ADDR'] ?? null,
        'created_at' => date('Y-m-d H:i:s'),
    ]);
    invite_json([
        'success' => true,
        'status' => $status,
        'message' => $moderated ? 'Thank you! Your message will appear once approved by the host.' : 'Thank you! Your message has been added to the guestbook.',
    ]);
}

invite_json(['success' => false, 'error' => 'Unknown action.'], 400);
