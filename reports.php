<?php
$pageTitle = 'Reports & Analytics';
$currentPage = 'reports';
require_once __DIR__ . '/config/db.php';
require_once __DIR__ . '/includes/ui_components.php';
require_role(2);

$userEvents = get_user_events();
$selectedEventId = (int)($_GET['event_id'] ?? get_active_event_id() ?? 1);
require_event_access($selectedEventId);

$currentEvent = db_fetch_one("SELECT * FROM events WHERE id = ?", [$selectedEventId]);
$categories = db_fetch_all("SELECT * FROM guest_categories ORDER BY id ASC");

// Filter Parameters (support both FilterBar params: q, category, status and legacy category_id, checkin_status)
$qFilter = strtolower(trim((string)($_GET['q'] ?? '')));
$categoryNameFilter = strtolower(trim((string)($_GET['category'] ?? '')));
$categoryFilter = $_GET['category_id'] ?? '';
$checkinFilter = strtolower(trim((string)($_GET['status'] ?? ($_GET['checkin_status'] ?? ''))));

// Build Query Filters
$whereConditions = ["g.event_id = :eid", "g.deleted_at IS NULL"];
$params = ['eid' => $selectedEventId];

if (!empty($categoryFilter)) {
    $whereConditions[] = "g.guest_category_id = :cid";
    $params['cid'] = (int)$categoryFilter;
}

if ($checkinFilter === 'checked_in') {
    $whereConditions[] = "EXISTS (SELECT 1 FROM check_ins WHERE guest_id = g.id AND event_id = g.event_id)";
} elseif ($checkinFilter === 'not_checked_in') {
    $whereConditions[] = "NOT EXISTS (SELECT 1 FROM check_ins WHERE guest_id = g.id AND event_id = g.event_id)";
}

$whereSql = implode(' AND ', $whereConditions);

// Handle Filtered CSV Export
if (isset($_GET['action']) && $_GET['action'] === 'export_report_csv') {
    $exportRows = db_fetch_all("
        SELECT g.id, g.full_name, g.email, g.phone, g.permitted_attendees,
               gc.name as category_name,
               i.reference_code,
               (SELECT checked_in_at FROM check_ins WHERE guest_id = g.id AND event_id = g.event_id ORDER BY id DESC LIMIT 1) as checked_in_time,
               (SELECT gt.name FROM check_ins c LEFT JOIN gates gt ON c.gate_id = gt.id WHERE c.guest_id = g.id AND c.event_id = g.event_id ORDER BY c.id DESC LIMIT 1) as gate_name
        FROM guests g
        LEFT JOIN guest_categories gc ON g.guest_category_id = gc.id
        LEFT JOIN invitations i ON i.guest_id = g.id AND i.event_id = g.event_id
        WHERE {$whereSql}
        ORDER BY g.full_name ASC
    ", $params);

    $csvRows = [];
    foreach ($exportRows as $r) {
        $catName = $r['category_name'] ?: 'Regular';
        if ($categoryNameFilter !== '' && strtolower($catName) !== $categoryNameFilter) continue;
        if ($qFilter !== '') {
            $hay = strtolower(implode(' ', [
                $r['full_name'] ?? '',
                $r['reference_code'] ?? '',
                $r['gate_name'] ?? '',
                $r['email'] ?? '',
                $r['phone'] ?? '',
                $catName
            ]));
            if (!str_contains($hay, $qFilter)) continue;
        }
        $isIn = !empty($r['checked_in_time']);
        $csvRows[] = [
            $r['id'],
            $r['full_name'],
            $catName,
            $r['reference_code'] ?: '',
            $r['email'] ?: '',
            $r['phone'] ?: '',
            (int)($r['permitted_attendees'] ?? 1),
            $isIn ? 'Checked in' : 'Not checked in',
            $isIn ? ($r['gate_name'] ?: 'Main Gate') : '',
            $isIn ? $r['checked_in_time'] : ''
        ];
    }

    ui_export_csv(
        'attendance_report_event_' . $selectedEventId . '.csv',
        ['Guest ID', 'Full Name', 'Category', 'Reference Code', 'Email', 'Phone', 'Permitted Attendees', 'Status', 'Gate', 'Check-in Time'],
        $csvRows
    );
}

// Core Metrics for this event
$totalGuests = (int)(db_fetch_one("SELECT COUNT(*) as cnt FROM guests WHERE event_id = :id AND deleted_at IS NULL", ['id' => $selectedEventId])['cnt'] ?? 0);
$totalCheckedIn = (int)(db_fetch_one("SELECT COUNT(*) as cnt FROM check_ins WHERE event_id = :id", ['id' => $selectedEventId])['cnt'] ?? 0);
$conversionRate = $totalGuests > 0 ? round(($totalCheckedIn / $totalGuests) * 100, 1) : 0;

// Gate Performance
try {
    $gateStats = db_fetch_all("
        SELECT g.name, g.code, g.allowed_categories, COUNT(c.id) as scans,
               MIN(c.checked_in_at) as first_scan,
               MAX(c.checked_in_at) as last_scan
        FROM gates g
        LEFT JOIN check_ins c ON c.gate_id = g.id
        WHERE g.event_id = :id
        GROUP BY g.id, g.name, g.code, g.allowed_categories
    ", ['id' => $selectedEventId]);
} catch (Throwable $t) {
    app_log_error('Reports gateStats query fallback', $t);
    $gateStats = db_fetch_all("
        SELECT g.name, g.code, 'all' AS allowed_categories, COUNT(c.id) as scans,
               MIN(c.checked_in_at) as first_scan,
               MAX(c.checked_in_at) as last_scan
        FROM gates g
        LEFT JOIN check_ins c ON c.gate_id = g.id
        WHERE g.event_id = :id
        GROUP BY g.id, g.name, g.code
    ", ['id' => $selectedEventId]);
}

// Filtered Report Guests
$reportGuests = db_fetch_all("
    SELECT g.*, gc.name as category_name, gc.color as category_color,
           i.reference_code,
           (SELECT checked_in_at FROM check_ins WHERE guest_id = g.id ORDER BY id DESC LIMIT 1) as checked_in_time,
           (SELECT gt.name FROM check_ins c LEFT JOIN gates gt ON c.gate_id = gt.id WHERE c.guest_id = g.id ORDER BY c.id DESC LIMIT 1) as gate_name
    FROM guests g
    LEFT JOIN guest_categories gc ON g.guest_category_id = gc.id
    LEFT JOIN invitations i ON i.guest_id = g.id
    WHERE {$whereSql}
    ORDER BY g.full_name ASC
    LIMIT 100
", $params);

require_once __DIR__ . '/includes/header.php';
?>

<!-- Page Header -->
<div class="ds-header">
  <div>
    <h1 class="ds-title">Reports</h1>
    <p class="ds-subtitle"><?= e($currentEvent['title'] ?? 'Event') ?> &middot; Attendance summary &amp; export</p>
  </div>
  <div class="ds-header-actions">
    <?= ui_event_switcher($userEvents, $selectedEventId, 'reports.php') ?>
    <a href="reports.php?event_id=<?= $selectedEventId ?>&action=export_report_csv" class="ds-btn ds-btn-primary" data-ds-export-link>
      <?= svgIcon('download', 15) ?> Export CSV
    </a>
  </div>
</div>

<!-- KPI Row -->
<div class="ds-kpi-grid">
  <?= ui_kpi_card('Invited', number_format($totalGuests)) ?>
  <?= ui_kpi_card('Checked in', number_format($totalCheckedIn)) ?>
  <?= ui_kpi_card('Remaining', number_format(max(0, $totalGuests - $totalCheckedIn))) ?>
  <?= ui_kpi_card('Attendance rate', $conversionRate . '%') ?>
</div>

<?= ui_filter_bar([
  'table' => '#reportsTable',
  'searchPlaceholder' => 'Search guest, reference, or gate...',
  'unitSingular' => 'guest',
  'unitPlural' => 'guests',
  'totalCount' => count($reportGuests),
  'filters' => [
    [
      'key' => 'category',
      'label' => 'Category',
      'options' => array_map(static fn($c) => ['value' => $c['name'], 'label' => $c['name']], $categories)
    ],
    [
      'key' => 'status',
      'label' => 'Status',
      'options' => [
        ['value' => 'checked_in', 'label' => 'Checked in'],
        ['value' => 'not_checked_in', 'label' => 'Not checked in']
      ]
    ]
  ]
]) ?>

<!-- Filtered Guest Records Table -->
<div class="ds-table-card">
  <div class="ds-table-wrap">
    <table class="ds-table" id="reportsTable" data-page-size="15">
      <thead>
        <tr>
          <th data-sort>Guest</th>
          <th data-sort>Category</th>
          <th data-sort>Reference</th>
          <th data-sort>Status</th>
          <th data-sort>Gate</th>
          <th data-sort>Check-in time</th>
        </tr>
      </thead>
      <tbody>
        <?php if (empty($reportGuests)): ?>
          <tr class="empty-row"><td colspan="6"><?= ui_empty_state('No attendance records for this event yet.', 'Add guests', 'guests.php?event_id=' . $selectedEventId) ?></td></tr>
        <?php else: ?>
          <?php foreach ($reportGuests as $rg):
            $catName = $rg['category_name'] ?: 'Regular';
            $isIn = !empty($rg['checked_in_time']);
          ?>
            <tr data-category="<?= e($catName) ?>" data-status="<?= $isIn ? 'checked_in' : 'not_checked_in' ?>">
              <td style="font-weight:500;"><?= e($rg['full_name']) ?></td>
              <td><span class="ds-pill"><?= e($catName) ?></span></td>
              <td><code style="font-size:12px;color:var(--ds-ink-muted);"><?= e($rg['reference_code'] ?: '—') ?></code></td>
              <td>
                <?php if ($isIn): ?>
                  <span class="ds-status is-success"><span class="ds-dot ds-dot-success"></span>Checked in</span>
                <?php else: ?>
                  <span class="ds-status"><span class="ds-dot ds-dot-muted"></span>Not checked in</span>
                <?php endif; ?>
              </td>
              <td style="color:var(--ds-ink-2);"><?= e($isIn ? ($rg['gate_name'] ?: 'Main Gate') : '—') ?></td>
              <td style="color:var(--ds-ink-muted);white-space:nowrap;" data-sort-val="<?= e($rg['checked_in_time'] ?: '') ?>">
                <?= $isIn ? date('M d, Y H:i', strtotime($rg['checked_in_time'])) : '—' ?>
              </td>
            </tr>
          <?php endforeach; ?>
        <?php endif; ?>
      </tbody>
    </table>
  </div>
</div>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
