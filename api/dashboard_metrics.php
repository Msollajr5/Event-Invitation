<?php
/**
 * Dashboard Metrics Helper & JSON API
 * Returns real aggregated KPIs, evenly spaced zero-filled time buckets in Africa/Dar_es_Salaam
 * (15m for 1h, 30m for 3h, auto 30m/60m for All), category attendance, and last 8 check-ins.
 */
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/ui_components.php';

if (!function_exists('get_dashboard_metrics_data')) {
    function get_dashboard_metrics_data(int $eventId, string $range = 'all'): array {
        $tz = new DateTimeZone('Africa/Dar_es_Salaam');

        $totalInvited = (int)(db_fetch_one(
            "SELECT COUNT(*) as cnt FROM guests WHERE event_id = :id AND deleted_at IS NULL",
            ['id' => $eventId]
        )['cnt'] ?? 0);

        $totalCheckedIn = (int)(db_fetch_one(
            "SELECT COUNT(*) as cnt FROM check_ins WHERE event_id = :id",
            ['id' => $eventId]
        )['cnt'] ?? 0);

        $remaining = max(0, $totalInvited - $totalCheckedIn);
        $rate = $totalInvited > 0 ? round(($totalCheckedIn / $totalInvited) * 100) : 0;

        // 1. Check-ins over time with fixed even buckets (filling empty buckets as 0)
        $checkins = db_fetch_all(
            "SELECT checked_in_at FROM check_ins WHERE event_id = :id ORDER BY checked_in_at ASC",
            ['id' => $eventId]
        );

        $nowTs = time();
        $cutoffTs = null;
        if ($range === '1h') $cutoffTs = $nowTs - 3600;
        elseif ($range === '3h') $cutoffTs = $nowTs - 10800;

        $timestamps = [];
        foreach ($checkins as $row) {
            $raw = (string)($row['checked_in_at'] ?? '');
            if ($raw === '') continue;
            try {
                $dt = new DateTimeImmutable($raw, $tz);
                $ts = $dt->getTimestamp();
            } catch (Throwable $e) {
                $ts = strtotime($raw);
            }
            if (!$ts) continue;
            if ($cutoffTs !== null && $ts < $cutoffTs) continue;
            $timestamps[] = $ts;
        }

        $bucketMinutes = ($range === '1h') ? 15 : 30;
        $buckets = [];

        if (!empty($timestamps)) {
            $minTs = min($timestamps);
            $maxTs = max($timestamps);
            $spanHours = ($maxTs - $minTs) / 3600;

            // If check-ins are far apart (> 6 hours) in 'all' view, group by hour
            if ($range === 'all' && $spanHours > 6) {
                $bucketMinutes = 60;
            }
            $bucketSec = $bucketMinutes * 60;

            // Window: 1 hour before first check-in to 30 minutes after latest check-in (capped for 1h/3h)
            $winStart = (int)(floor(($minTs - 3600) / $bucketSec) * $bucketSec);
            if ($cutoffTs !== null) {
                $winStart = max($winStart, (int)(floor($cutoffTs / $bucketSec) * $bucketSec));
            }
            $winEnd = (int)(ceil(($maxTs + 1800) / $bucketSec) * $bucketSec);
            // Cap max buckets to 24 for clean legibility
            if (($winEnd - $winStart) / $bucketSec > 24) {
                $bucketMinutes = 60;
                $bucketSec = 3600;
                $winStart = (int)(floor(($minTs - 3600) / $bucketSec) * $bucketSec);
                $winEnd = (int)(ceil(($maxTs + 1800) / $bucketSec) * $bucketSec);
            }

            $countsByBucket = [];
            foreach ($timestamps as $ts) {
                $key = (int)(floor($ts / $bucketSec) * $bucketSec);
                $countsByBucket[$key] = ($countsByBucket[$key] ?? 0) + 1;
            }

            for ($t = $winStart; $t <= $winEnd; $t += $bucketSec) {
                $startDt = (new DateTimeImmutable('@' . $t))->setTimezone($tz);
                $endDt = (new DateTimeImmutable('@' . ($t + $bucketSec)))->setTimezone($tz);
                $buckets[] = [
                    'start_label' => $startDt->format('H:i'),
                    'end_label' => $endDt->format('H:i'),
                    'count' => (int)($countsByBucket[$t] ?? 0)
                ];
            }
        }

        // 2. Attendance by category (admitted / invited)
        $catRows = db_fetch_all("
            SELECT gc.name,
                   COUNT(DISTINCT g.id) as invited,
                   COUNT(DISTINCT c.guest_id) as admitted
            FROM guests g
            LEFT JOIN guest_categories gc ON g.guest_category_id = gc.id
            LEFT JOIN check_ins c ON c.guest_id = g.id AND c.event_id = g.event_id
            WHERE g.event_id = :id AND g.deleted_at IS NULL
            GROUP BY gc.id, gc.name
            ORDER BY invited DESC
        ", ['id' => $eventId]);

        $categories = [];
        foreach ($catRows as $cr) {
            $inv = (int)$cr['invited'];
            $adm = (int)$cr['admitted'];
            $categories[] = [
                'name' => $cr['name'] ?: 'Regular',
                'invited' => $inv,
                'admitted' => $adm,
                'pct' => $inv > 0 ? round(($adm / $inv) * 100) : 0
            ];
        }

        // 3. Recent activity (last 8 check-ins)
        $recentRows = db_fetch_all("
            SELECT c.id, c.checked_in_at, g.full_name as guest_name,
                   gc.name as category_name, qt.scan_count
            FROM check_ins c
            JOIN guests g ON c.guest_id = g.id
            LEFT JOIN guest_categories gc ON g.guest_category_id = gc.id
            LEFT JOIN invitations i ON c.invitation_id = i.id
            LEFT JOIN qr_tokens qt ON qt.invitation_id = i.id
            WHERE c.event_id = :id
            ORDER BY c.id DESC
            LIMIT 8
        ", ['id' => $eventId]);

        $recent = [];
        foreach ($recentRows as $r) {
            $isDupAttempt = ((int)($r['scan_count'] ?? 1) > 1);
            $recent[] = [
                'id' => (int)$r['id'],
                'guest_name' => (string)$r['guest_name'],
                'category' => (string)($r['category_name'] ?: 'Regular'),
                'time_ago' => ui_time_ago($r['checked_in_at'] ?? null),
                'checked_in_at' => (string)($r['checked_in_at'] ?? ''),
                'status' => $isDupAttempt ? 'Already scanned' : 'Checked in',
                'is_duplicate' => $isDupAttempt
            ];
        }

        return [
            'kpis' => [
                'invited' => $totalInvited,
                'checked_in' => $totalCheckedIn,
                'remaining' => $remaining,
                'attendance_rate' => $rate
            ],
            'timeline' => [
                'range' => $range,
                'bucket_minutes' => $bucketMinutes,
                'buckets' => $buckets,
                'labels' => array_column($buckets, 'start_label'),
                'counts' => array_column($buckets, 'count')
            ],
            'categories' => $categories,
            'recent' => $recent
        ];
    }
}

if (realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === realpath(__FILE__)) {
    header('Content-Type: application/json; charset=utf-8');

    $user = auth_user();
    if (!$user) {
        http_response_code(401);
        echo json_encode(['success' => false, 'error' => 'Authentication required.']);
        exit;
    }

    $eventId = (int)($_GET['event_id'] ?? get_active_event_id() ?? 0);
    $range = strtolower(trim((string)($_GET['range'] ?? 'all')));
    if (!in_array($range, ['1h', '3h', 'all'], true)) {
        $range = 'all';
    }

    if ($eventId <= 0 || !can_user_access_event($eventId)) {
        http_response_code(403);
        echo json_encode(['success' => false, 'error' => 'Event not accessible.']);
        exit;
    }

    echo json_encode([
        'success' => true,
        'event_id' => $eventId,
        'data' => get_dashboard_metrics_data($eventId, $range)
    ], JSON_UNESCAPED_UNICODE);
    exit;
}
