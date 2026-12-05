<?php
$pageTitle = 'Attendance';
$currentPage = 'attendance';
require_once __DIR__ . '/config/db.php';
require_once __DIR__ . '/includes/ui_components.php';
require_auth();

$userEvents = get_user_events();
$eventId = (int)($_GET['event_id'] ?? get_active_event_id() ?? ($userEvents[0]['id'] ?? 1));
require_event_access($eventId);
$currentEvent = db_fetch_one("SELECT * FROM events WHERE id = :id", ['id' => $eventId]);

// Handle Attendance CSV Export
if (isset($_GET['action']) && $_GET['action'] === 'export_attendance_csv') {
    $qFilter = strtolower(trim((string)($_GET['q'] ?? '')));
    $catFilter = strtolower(trim((string)($_GET['category'] ?? '')));
    $gateFilter = strtolower(trim((string)($_GET['gate'] ?? '')));

    $rows = db_fetch_all("
        SELECT c.id, c.attendee_count, c.checked_in_at,
               g.full_name as guest_name, g.phone,
               gc.name as category_name,
               gt.name as gate_name,
               u.name as officer_name
        FROM check_ins c
        JOIN guests g ON c.guest_id = g.id
        LEFT JOIN guest_categories gc ON g.guest_category_id = gc.id
        LEFT JOIN gates gt ON c.gate_id = gt.id
        LEFT JOIN users u ON c.verified_by = u.id
        WHERE c.event_id = :id
        ORDER BY c.id DESC
    ", ['id' => $eventId]);

    $csvRows = [];
    foreach ($rows as $r) {
        $catName = $r['category_name'] ?: 'Regular';
        $gateName = $r['gate_name'] ?: 'Main Gate';
        if ($catFilter !== '' && strtolower($catName) !== $catFilter) continue;
        if ($gateFilter !== '' && strtolower($gateName) !== $gateFilter) continue;
        if ($qFilter !== '') {
            $hay = strtolower(implode(' ', [$r['guest_name'] ?? '', $catName, $gateName, $r['officer_name'] ?? '']));
            if (!str_contains($hay, $qFilter)) continue;
        }
        $csvRows[] = [
            $r['id'],
            $r['guest_name'],
            $catName,
            $r['phone'] ?: '',
            $gateName,
            (int)($r['attendee_count'] ?? 1),
            $r['officer_name'] ?: 'Gate Officer',
            $r['checked_in_at'] ?: ''
        ];
    }

    ui_export_csv(
        'attendance_log_event_' . $eventId . '.csv',
        ['Check-in ID', 'Guest Name', 'Category', 'Phone', 'Gate', 'Guests Admitted', 'Verified By', 'Check-in Time'],
        $csvRows
    );
}

$totalGuests = (int)(db_fetch_one("SELECT COUNT(*) as cnt FROM guests WHERE event_id = :id AND deleted_at IS NULL", ['id' => $eventId])['cnt'] ?? 0);
$totalCheckedIn = (int)(db_fetch_one("SELECT COUNT(*) as cnt FROM check_ins WHERE event_id = :id", ['id' => $eventId])['cnt'] ?? 0);
$remaining = max(0, $totalGuests - $totalCheckedIn);
$checkInRate = $totalGuests > 0 ? round(($totalCheckedIn / $totalGuests) * 100, 1) : 0;

$checkinLog = db_fetch_all("
    SELECT c.*, g.full_name as guest_name, gc.name as category_name,
           gt.name as gate_name, u.name as officer_name
    FROM check_ins c
    JOIN guests g ON c.guest_id = g.id
    LEFT JOIN guest_categories gc ON g.guest_category_id = gc.id
    LEFT JOIN gates gt ON c.gate_id = gt.id
    LEFT JOIN users u ON c.verified_by = u.id
    WHERE c.event_id = :id
    ORDER BY c.id DESC
", ['id' => $eventId]);

$categories = db_fetch_all("SELECT id, name FROM guest_categories ORDER BY id ASC");
$gates = db_fetch_all("SELECT id, name FROM gates WHERE event_id = :id ORDER BY id ASC", ['id' => $eventId]);

require_once __DIR__ . '/includes/header.php';
?>

<div class="ds-header">
  <div>
    <h1 class="ds-title">Attendance</h1>
    <p class="ds-subtitle"><?= e($currentEvent['title'] ?? 'Event') ?> &middot; Check-in log</p>
  </div>
  <div class="ds-header-actions">
    <?= ui_event_switcher($userEvents, $eventId, 'attendance.php') ?>
    <a href="attendance.php?event_id=<?= $eventId ?>&action=export_attendance_csv" class="ds-btn" data-ds-export-link>Export CSV</a>
    <a href="scanner.php?event_id=<?= $eventId ?>" class="ds-btn ds-btn-primary">
      <?= svgIcon('qr', 15) ?> Open scanner
    </a>
  </div>
</div>

<div class="ds-kpi-grid">
  <?= ui_kpi_card('Invited', number_format($totalGuests)) ?>
  <?= ui_kpi_card('Checked in', number_format($totalCheckedIn)) ?>
  <?= ui_kpi_card('Remaining', number_format($remaining)) ?>
  <?= ui_kpi_card('Attendance rate', $checkInRate . '%') ?>
</div>

<?= ui_filter_bar([
  'table' => '#attendanceTable',
  'searchPlaceholder' => 'Search guest, gate, or officer...',
  'unitSingular' => 'check-in',
  'unitPlural' => 'check-ins',
  'totalCount' => count($checkinLog),
  'filters' => [
    [
      'key' => 'category',
      'label' => 'Category',
      'options' => array_map(static fn($c) => ['value' => $c['name'], 'label' => $c['name']], $categories)
    ],
    [
      'key' => 'gate',
      'label' => 'Gate',
      'options' => array_map(static fn($g) => ['value' => $g['name'], 'label' => $g['name']], $gates)
    ]
  ]
]) ?>

<div class="ds-table-card">
  <div class="ds-table-wrap">
    <table class="ds-table" id="attendanceTable" data-page-size="15">
      <thead>
        <tr>
          <th data-sort>Guest</th>
          <th data-sort>Category</th>
          <th data-sort>Gate</th>
          <th data-sort>Guests</th>
          <th data-sort>Time</th>
          <th>Status</th>
          <th style="text-align:right;width:64px;"></th>
        </tr>
      </thead>
      <tbody>
        <?php if (empty($checkinLog)): ?>
          <tr class="empty-row">
            <td colspan="7"><?= ui_empty_state('No check-ins recorded for this event yet.', 'Open scanner', 'scanner.php?event_id=' . $eventId) ?></td>
          </tr>
        <?php else: ?>
          <?php foreach ($checkinLog as $log):
            $catName = $log['category_name'] ?: 'Regular';
            $gateName = $log['gate_name'] ?: 'Main Gate';
          ?>
            <tr id="checkin-row-<?= (int)$log['id'] ?>" data-category="<?= e($catName) ?>" data-gate="<?= e($gateName) ?>">
              <td style="font-weight:500;"><?= e($log['guest_name']) ?></td>
              <td><span class="ds-pill"><?= e($catName) ?></span></td>
              <td style="color:var(--ds-ink-2);"><?= e($gateName) ?></td>
              <td data-sort-val="<?= (int)$log['attendee_count'] ?>"><?= (int)$log['attendee_count'] ?></td>
              <td style="color:var(--ds-ink-muted);white-space:nowrap;" data-sort-val="<?= e($log['checked_in_at']) ?>">
                <?= e(ui_time_ago($log['checked_in_at'])) ?>
              </td>
              <td><span class="ds-status is-success"><span class="ds-dot ds-dot-success"></span>Checked in</span></td>
              <td style="text-align:right;">
                <?= ui_row_menu([
                  ['label' => 'Reverse check-in', 'danger' => true, 'onclick' => "reverseCheckin(" . (int)$log['id'] . ", '" . addslashes(e($log['guest_name'])) . "', " . (int)$log['invitation_id'] . ")"]
                ]) ?>
              </td>
            </tr>
          <?php endforeach; ?>
        <?php endif; ?>
      </tbody>
    </table>
  </div>
</div>

<script>
async function reverseCheckin(checkinId, guestName, invitationId) {
  const result = await window.showConfirmDialog({
    title: 'Reverse check-in',
    subtitle: 'Permit re-entry at gate',
    message: `Reverse the check-in for <strong>${guestName}</strong>? They will be able to scan in again.`,
    confirmText: 'Reverse check-in',
    cancelText: 'Cancel',
    type: 'danger',
    input: true,
    inputLabel: 'Reason (required):',
    inputPlaceholder: 'e.g. Accidental scan',
    inputRequired: true
  });

  if (!result || !result.confirmed) return;
  const reason = (result.value || '').trim();
  if (!reason) return;

  try {
    const fd = new URLSearchParams();
    fd.append('check_in_id', checkinId);
    fd.append('invitation_id', invitationId);
    fd.append('reason', reason);

    const res = await fetch('api/reverse_checkin.php', {
      method: 'POST',
      headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
      body: fd.toString()
    });
    const data = await res.json();

    if (data.success) {
      if (window.Toast) window.Toast.success(data.message || 'Check-in reversed.');
      const row = document.getElementById(`checkin-row-${checkinId}`);
      if (row) {
        row.remove();
        const tbl = document.getElementById('attendanceTable');
        if (tbl && tbl._dsRefresh) tbl._dsRefresh();
      }
    } else {
      if (window.Toast) window.Toast.error(data.message || 'Unable to reverse check-in.');
    }
  } catch (err) {
    if (window.Toast) window.Toast.error('Network error.');
  }
}
</script>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
