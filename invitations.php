<?php
$pageTitle = 'Passes';
$currentPage = 'invitations';
require_once __DIR__ . '/config/db.php';
require_once __DIR__ . '/includes/ui_components.php';
require_role(2);

$userEvents = get_user_events();
$selectedEventId = (int)($_GET['event_id'] ?? get_active_event_id() ?? ($userEvents[0]['id'] ?? 1));
require_event_access($selectedEventId);
$currentEvent = db_fetch_one("SELECT * FROM events WHERE id = :id", ['id' => $selectedEventId]);

// Handle Passes CSV Export
if (isset($_GET['action']) && $_GET['action'] === 'export_passes_csv') {
    $qFilter = strtolower(trim((string)($_GET['q'] ?? '')));
    $catFilter = strtolower(trim((string)($_GET['category'] ?? '')));
    $statusFilter = strtolower(trim((string)($_GET['status'] ?? '')));

    $rows = db_fetch_all("
        SELECT i.reference_code, i.is_checked_in,
               g.full_name as guest_name, g.phone, g.email,
               gc.name as category_name,
               qt.token, qt.scan_count, qt.last_scanned_at
        FROM invitations i
        JOIN guests g ON i.guest_id = g.id AND g.deleted_at IS NULL
        LEFT JOIN guest_categories gc ON g.guest_category_id = gc.id
        LEFT JOIN qr_tokens qt ON qt.invitation_id = i.id
        WHERE i.event_id = :eid
        ORDER BY i.id DESC
    ", ['eid' => $selectedEventId]);

    $csvRows = [];
    foreach ($rows as $r) {
        $catName = $r['category_name'] ?: 'Regular';
        $rowStatus = !empty($r['is_checked_in']) ? 'checked_in' : 'active';
        if ($catFilter !== '' && strtolower($catName) !== $catFilter) continue;
        if ($statusFilter !== '' && $rowStatus !== $statusFilter) continue;
        if ($qFilter !== '') {
            $hay = strtolower(implode(' ', [$r['guest_name'] ?? '', $r['reference_code'] ?? '', $r['token'] ?? '', $r['phone'] ?? '', $r['email'] ?? '', $catName]));
            if (!str_contains($hay, $qFilter)) continue;
        }
        $tok = $r['token'] ?: $r['reference_code'] ?: '';
        $passUrl = $tok !== '' ? (rtrim(APP_URL, '/') . '/pass.php?token=' . rawurlencode($tok)) : '';
        $csvRows[] = [
            $r['reference_code'] ?: '',
            $r['guest_name'],
            $catName,
            $r['phone'] ?: '',
            $r['email'] ?: '',
            $r['token'] ?: '',
            $passUrl,
            !empty($r['is_checked_in']) ? 'Checked in' : 'Not scanned',
            (int)($r['scan_count'] ?? 0),
            $r['last_scanned_at'] ?: ''
        ];
    }

    ui_export_csv(
        'passes_event_' . $selectedEventId . '.csv',
        ['Reference Code', 'Guest Name', 'Category', 'Phone', 'Email', 'QR Token', 'Pass Link', 'Status', 'Scan Count', 'Last Scanned'],
        $csvRows
    );
}

$invitations = db_fetch_all("
    SELECT i.*, g.full_name as guest_name, g.phone, g.email,
           gc.name as category_name, e.title as event_title,
           qt.token, qt.scan_count, qt.last_scanned_at
    FROM invitations i
    JOIN guests g ON i.guest_id = g.id
    LEFT JOIN guest_categories gc ON g.guest_category_id = gc.id
    JOIN events e ON i.event_id = e.id
    LEFT JOIN qr_tokens qt ON qt.invitation_id = i.id
    WHERE i.event_id = :eid
    ORDER BY i.id DESC
", ['eid' => $selectedEventId]);

$categories = db_fetch_all("SELECT id, name FROM guest_categories ORDER BY id ASC");

require_once __DIR__ . '/includes/header.php';
?>

<div class="ds-header">
  <div>
    <h1 class="ds-title">Passes</h1>
    <p class="ds-subtitle"><?= e($currentEvent['title'] ?? 'Event') ?> &middot; Digital QR entry passes</p>
  </div>
  <div class="ds-header-actions">
    <?= ui_event_switcher($userEvents, $selectedEventId, 'invitations.php') ?>
    <a href="invitations.php?event_id=<?= $selectedEventId ?>&action=export_passes_csv" class="ds-btn" data-ds-export-link>Export CSV</a>
  </div>
</div>

<?= ui_filter_bar([
  'table' => '#invitationsTable',
  'searchPlaceholder' => 'Search guest, token, or reference...',
  'unitSingular' => 'pass',
  'unitPlural' => 'passes',
  'totalCount' => count($invitations),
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
        ['value' => 'active', 'label' => 'Not scanned']
      ]
    ]
  ]
]) ?>

<div class="ds-table-card">
  <div class="ds-table-wrap">
    <table class="ds-table" id="invitationsTable" data-page-size="15">
      <thead>
        <tr>
          <th data-sort>Guest</th>
          <th data-sort>Category</th>
          <th data-sort>Reference</th>
          <th>Token</th>
          <th data-sort>Status</th>
          <th data-sort>Scans</th>
          <th style="text-align:right;width:64px;"></th>
        </tr>
      </thead>
      <tbody>
        <?php if (empty($invitations)): ?>
          <tr class="empty-row">
            <td colspan="7"><?= ui_empty_state('No passes generated for this event yet.', 'Add guests', 'guests.php?event_id=' . $selectedEventId) ?></td>
          </tr>
        <?php else: ?>
          <?php foreach ($invitations as $inv):
            $passUrl = APP_URL . '/pass.php?token=' . urlencode($inv['token'] ?: $inv['reference_code'] ?: '');
            $catName = $inv['category_name'] ?: 'Regular';
            $statusVal = $inv['is_checked_in'] ? 'checked_in' : 'active';
          ?>
            <tr data-category="<?= e($catName) ?>" data-status="<?= $statusVal ?>">
              <td>
                <div style="font-weight:500;"><?= e($inv['guest_name']) ?></div>
                <div style="font-size:12px;color:var(--ds-ink-muted);"><?= e($inv['phone'] ?: $inv['email'] ?: '—') ?></div>
              </td>
              <td><span class="ds-pill"><?= e($catName) ?></span></td>
              <td><code style="font-size:12px;color:var(--ds-ink-2);"><?= e($inv['reference_code']) ?></code></td>
              <td><code style="font-size:12px;color:var(--ds-ink-muted);"><?= e($inv['token'] ?: '—') ?></code></td>
              <td>
                <?php if ($inv['is_checked_in']): ?>
                  <span class="ds-status is-success"><span class="ds-dot ds-dot-success"></span>Checked in</span>
                <?php else: ?>
                  <span class="ds-status"><span class="ds-dot ds-dot-muted"></span>Not scanned</span>
                <?php endif; ?>
              </td>
              <td data-sort-val="<?= (int)($inv['scan_count'] ?? 0) ?>"><?= (int)($inv['scan_count'] ?? 0) ?></td>
              <td style="text-align:right;">
                <?= ui_row_menu([
                  ['label' => 'Open pass', 'href' => 'pass.php?token=' . urlencode($inv['token'] ?: ''), 'target' => '_blank'],
                  ['label' => 'Copy link', 'onclick' => "copyToClipboard('" . e($passUrl) . "', 'Pass link copied')"]
                ]) ?>
              </td>
            </tr>
          <?php endforeach; ?>
        <?php endif; ?>
      </tbody>
    </table>
  </div>
</div>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
