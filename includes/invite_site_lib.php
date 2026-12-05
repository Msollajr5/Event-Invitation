<?php
/**
 * Leula Events — Invitation Studio shared backend library
 * Schema migration, content sanitizing, slug generation and event/guest helpers.
 * Reuses the existing events, guests, invitations and qr_tokens tables.
 */
require_once __DIR__ . '/../config/db.php';

const INVITE_SCHEMA_VERSION = 1;
const INVITE_MAX_CONTENT_BYTES = 1500000;
const INVITE_SECTION_KEYS = [
    'basic', 'family', 'announcement', 'ceremony', 'gallery', 'reception', 'schedule',
    'dresscode', 'qrpass', 'guestbook', 'gifts', 'thanks', 'music', 'envelope', 'share'
];

function invite_json(array $data, int $code = 200): void {
    if (!headers_sent()) {
        http_response_code($code);
        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: no-store');
    }
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

function invite_csrf_token(): string {
    if (empty($_SESSION['invite_csrf'])) {
        $_SESSION['invite_csrf'] = bin2hex(random_bytes(24));
    }
    return $_SESSION['invite_csrf'];
}

function invite_check_csrf(): void {
    $sent = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? ($_POST['csrf'] ?? '');
    if (!is_string($sent) || empty($_SESSION['invite_csrf']) || !hash_equals($_SESSION['invite_csrf'], $sent)) {
        invite_json(['success' => false, 'error' => 'Your editing session expired. Please reload the page.', 'code' => 'CSRF'], 419);
    }
}

/**
 * Create the Invitation Studio tables if they do not exist (MySQL + SQLite fallback).
 */
function invite_ensure_tables(): void {
    static $done = false;
    if ($done) return;
    $done = true;
    if (!empty($_SESSION['_invite_schema']) && (int)$_SESSION['_invite_schema'] === INVITE_SCHEMA_VERSION) {
        return;
    }
    $db = get_db();
    $driver = $db->getAttribute(PDO::ATTR_DRIVER_NAME);

    if ($driver === 'sqlite') {
        $stmts = [
            "CREATE TABLE IF NOT EXISTS invitation_sites (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                event_id INTEGER NOT NULL UNIQUE,
                template_id TEXT NOT NULL,
                slug TEXT NOT NULL UNIQUE,
                status TEXT NOT NULL DEFAULT 'draft',
                content TEXT NOT NULL,
                published_content TEXT,
                published_template_id TEXT,
                version INTEGER NOT NULL DEFAULT 1,
                created_by INTEGER,
                published_at DATETIME,
                created_at DATETIME,
                updated_at DATETIME
            )",
            "CREATE TABLE IF NOT EXISTS invitation_site_media (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                event_id INTEGER NOT NULL,
                kind TEXT NOT NULL DEFAULT 'image',
                file_path TEXT NOT NULL,
                mime TEXT,
                size_bytes INTEGER DEFAULT 0,
                original_name TEXT,
                uploaded_by INTEGER,
                created_at DATETIME
            )",
            "CREATE TABLE IF NOT EXISTS invitation_guestbook (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                event_id INTEGER NOT NULL,
                guest_id INTEGER,
                author_name TEXT NOT NULL,
                message TEXT NOT NULL,
                attending TEXT,
                status TEXT NOT NULL DEFAULT 'pending',
                ip_address TEXT,
                created_at DATETIME
            )",
        ];
        foreach ($stmts as $s) { $db->exec($s); }
    } else {
        $withFk = [
            'invitation_sites' => "CREATE TABLE IF NOT EXISTS `invitation_sites` (
                `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
                `event_id` BIGINT UNSIGNED NOT NULL,
                `template_id` VARCHAR(80) NOT NULL,
                `slug` VARCHAR(120) NOT NULL,
                `status` ENUM('draft','published') NOT NULL DEFAULT 'draft',
                `content` LONGTEXT NOT NULL,
                `published_content` LONGTEXT NULL,
                `published_template_id` VARCHAR(80) NULL,
                `version` INT UNSIGNED NOT NULL DEFAULT 1,
                `created_by` BIGINT UNSIGNED NULL,
                `published_at` DATETIME NULL,
                `created_at` DATETIME NULL,
                `updated_at` DATETIME NULL,
                PRIMARY KEY (`id`),
                UNIQUE KEY `invitation_sites_event_unique` (`event_id`),
                UNIQUE KEY `invitation_sites_slug_unique` (`slug`)
                %FK%
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
            'invitation_site_media' => "CREATE TABLE IF NOT EXISTS `invitation_site_media` (
                `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
                `event_id` BIGINT UNSIGNED NOT NULL,
                `kind` ENUM('image','audio') NOT NULL DEFAULT 'image',
                `file_path` VARCHAR(255) NOT NULL,
                `mime` VARCHAR(80) NULL,
                `size_bytes` INT UNSIGNED NOT NULL DEFAULT 0,
                `original_name` VARCHAR(255) NULL,
                `uploaded_by` BIGINT UNSIGNED NULL,
                `created_at` DATETIME NULL,
                PRIMARY KEY (`id`),
                KEY `invitation_site_media_event_idx` (`event_id`)
                %FK%
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
            'invitation_guestbook' => "CREATE TABLE IF NOT EXISTS `invitation_guestbook` (
                `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
                `event_id` BIGINT UNSIGNED NOT NULL,
                `guest_id` BIGINT UNSIGNED NULL,
                `author_name` VARCHAR(120) NOT NULL,
                `message` TEXT NOT NULL,
                `attending` ENUM('yes','no','maybe') NULL,
                `status` ENUM('pending','approved','hidden') NOT NULL DEFAULT 'pending',
                `ip_address` VARCHAR(45) NULL,
                `created_at` DATETIME NULL,
                PRIMARY KEY (`id`),
                KEY `invitation_guestbook_event_idx` (`event_id`, `status`)
                %FK%
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
        ];
        $fks = [
            'invitation_sites' => ", CONSTRAINT `invitation_sites_event_fk` FOREIGN KEY (`event_id`) REFERENCES `events` (`id`) ON DELETE CASCADE",
            'invitation_site_media' => ", CONSTRAINT `invitation_site_media_event_fk` FOREIGN KEY (`event_id`) REFERENCES `events` (`id`) ON DELETE CASCADE",
            'invitation_guestbook' => ", CONSTRAINT `invitation_guestbook_event_fk` FOREIGN KEY (`event_id`) REFERENCES `events` (`id`) ON DELETE CASCADE",
        ];
        foreach ($withFk as $name => $sql) {
            try {
                $db->exec(str_replace('%FK%', $fks[$name], $sql));
            } catch (Throwable $t) {
                // Some shared hosts reject FKs (engine/type mismatch) — create without the constraint.
                app_log_error("Invitation Studio: creating {$name} with FK failed, retrying without FK", $t);
                $db->exec(str_replace('%FK%', '', $sql));
            }
        }
    }
    $_SESSION['_invite_schema'] = INVITE_SCHEMA_VERSION;
}

/** Sanitize rich-text HTML produced by the editor's formatting toolbar. */
function invite_sanitize_html(string $html): string {
    $html = mb_substr($html, 0, 20000);
    $html = preg_replace('#<(script|style|iframe|object|embed|svg|math|form|input|textarea|select|button|link|meta)[^>]*>.*?</\1>#is', '', $html);
    $html = strip_tags($html, '<b><strong><i><em><u><br><p><div><span><a><ul><ol><li><font><h3><h4><blockquote>');
    // Remove event handlers and dangerous attributes
    $html = preg_replace('/\s(on[a-z]+|srcdoc|formaction|xlink:href)\s*=\s*("[^"]*"|\'[^\']*\'|[^\s>]+)/i', '', $html);
    // Only allow safe href schemes
    $html = preg_replace_callback('/\shref\s*=\s*("([^"]*)"|\'([^\']*)\'|([^\s>]+))/i', function ($m) {
        $url = trim(html_entity_decode($m[2] !== '' ? $m[2] : ($m[3] !== '' ? $m[3] : ($m[4] ?? '')), ENT_QUOTES));
        if (!preg_match('#^(https?://|mailto:|tel:)#i', $url)) {
            return ' href="#"';
        }
        return ' href="' . htmlspecialchars($url, ENT_QUOTES, 'UTF-8') . '" target="_blank" rel="noopener noreferrer"';
    }, $html);
    // Strip risky CSS inside style attributes
    $html = preg_replace_callback('/\sstyle\s*=\s*("([^"]*)"|\'([^\']*)\')/i', function ($m) {
        $css = $m[2] !== '' ? $m[2] : ($m[3] ?? '');
        if (preg_match('/(url\s*\(|expression|javascript:|@import|behavior)/i', $css)) {
            return '';
        }
        return ' style="' . htmlspecialchars($css, ENT_QUOTES, 'UTF-8') . '"';
    }, $html);
    return $html;
}

/** Recursively sanitize invitation content before storage. */
function invite_sanitize_content($value, string $key = '', int $depth = 0) {
    if ($depth > 8) return null;
    if (is_array($value)) {
        $out = [];
        $count = 0;
        foreach ($value as $k => $v) {
            if (++$count > 400) break;
            $safeKey = is_int($k) ? $k : preg_replace('/[^A-Za-z0-9_]/', '', (string)$k);
            if ($safeKey === '') continue;
            $out[$safeKey] = invite_sanitize_content($v, (string)$safeKey, $depth + 1);
        }
        return $out;
    }
    if (is_bool($value) || is_int($value) || is_float($value) || $value === null) {
        return $value;
    }
    $str = (string)$value;
    $lower = strtolower($key);
    if ($lower === 'html') {
        return invite_sanitize_html($str);
    }
    if (in_array($lower, ['url', 'image', 'imageurl', 'src'], true)) {
        // Media must be an uploaded file of this system; external map/registry links use dedicated keys.
        return preg_match('#^uploads/invitations/\d+/[A-Za-z0-9_.\-]+$#', $str) ? $str : '';
    }
    if (in_array($lower, ['mapurl', 'registryurl'], true)) {
        return preg_match('#^https?://#i', $str) ? mb_substr($str, 0, 600) : '';
    }
    return mb_substr(strip_tags($str), 0, 5000);
}

function invite_slugify(string $title): string {
    $s = strtolower(trim($title));
    $s = preg_replace('/[^a-z0-9]+/', '-', $s);
    $s = trim($s, '-');
    return substr($s !== '' ? $s : 'invitation', 0, 70);
}

function invite_unique_slug(string $title): string {
    for ($i = 0; $i < 6; $i++) {
        $slug = invite_slugify($title) . '-' . strtolower(bin2hex(random_bytes(3)));
        if (!db_fetch_one("SELECT id FROM invitation_sites WHERE slug = :s LIMIT 1", ['s' => $slug])) {
            return $slug;
        }
    }
    return 'invite-' . strtolower(bin2hex(random_bytes(8)));
}

function invite_event_payload(int $eventId): ?array {
    $row = db_fetch_one("
        SELECT e.id, e.title, e.description, e.start_date, e.end_date, e.start_time, e.end_time,
               e.venue_name, e.venue_address, e.google_maps_link,
               ec.name AS category_name, ec.slug AS category_slug
        FROM events e
        LEFT JOIN event_categories ec ON ec.id = e.event_category_id
        WHERE e.id = :id AND e.deleted_at IS NULL
        LIMIT 1
    ", ['id' => $eventId]);
    if (!$row) return null;
    foreach ($row as $k => $v) { $row[$k] = $v === null ? '' : (string)$v; }
    $row['id'] = (int)$row['id'];
    return $row;
}

function invite_event_guests(int $eventId): array {
    $rows = db_fetch_all("
        SELECT g.id AS guest_id, g.full_name, g.permitted_attendees, gc.name AS category_name,
               i.id AS invitation_id, i.reference_code, qt.token AS qr_token
        FROM invitations i
        JOIN guests g ON g.id = i.guest_id
        LEFT JOIN guest_categories gc ON gc.id = g.guest_category_id
        LEFT JOIN qr_tokens qt ON qt.invitation_id = i.id AND qt.is_revoked = 0
        WHERE i.event_id = :eid AND g.deleted_at IS NULL
        ORDER BY g.full_name ASC
        LIMIT 500
    ", ['eid' => $eventId]);
    foreach ($rows as &$r) {
        $r['guest_id'] = (int)$r['guest_id'];
        $r['invitation_id'] = (int)$r['invitation_id'];
        $r['permitted_attendees'] = (int)($r['permitted_attendees'] ?? 1);
    }
    return $rows;
}

/** Resolve a guest's invitation for an event via QR token or reference code (never across events). */
function invite_resolve_guest(int $eventId, string $token = '', string $reference = ''): ?array {
    $token = trim($token);
    $reference = strtoupper(trim($reference));
    if ($token === '' && $reference === '') return null;
    $row = db_fetch_one("
        SELECT i.id AS invitation_id, i.guest_id, i.reference_code, g.full_name, g.permitted_attendees,
               gc.name AS category_name, qt.token AS qr_token
        FROM invitations i
        JOIN guests g ON g.id = i.guest_id
        LEFT JOIN guest_categories gc ON gc.id = g.guest_category_id
        LEFT JOIN qr_tokens qt ON qt.invitation_id = i.id AND qt.is_revoked = 0
        WHERE i.event_id = :eid AND g.deleted_at IS NULL
          AND ((:tok1 <> '' AND qt.token = :tok2) OR (:ref1 <> '' AND UPPER(i.reference_code) = :ref2))
        LIMIT 1
    ", ['eid' => $eventId, 'tok1' => $token, 'tok2' => $token, 'ref1' => $reference, 'ref2' => $reference]);
    if (!$row) return null;
    $row['invitation_id'] = (int)$row['invitation_id'];
    $row['guest_id'] = (int)$row['guest_id'];
    $row['permitted_attendees'] = max(1, (int)($row['permitted_attendees'] ?? 1));
    return $row;
}

function invite_site_by_event(int $eventId): ?array {
    return db_fetch_one("SELECT * FROM invitation_sites WHERE event_id = :e LIMIT 1", ['e' => $eventId]);
}

function invite_public_url(string $slug, string $token = ''): string {
    $url = APP_URL . '/invite.php?s=' . rawurlencode($slug);
    if ($token !== '') $url .= '&g=' . rawurlencode($token);
    return $url;
}
