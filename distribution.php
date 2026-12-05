<?php
$pageTitle = 'WhatsApp';
$currentPage = 'distribution';
require_once __DIR__ . '/config/db.php';
require_role(2);

$userEvents = get_user_events();
$selectedEventId = (int)($_GET['event_id'] ?? get_active_event_id() ?? ($userEvents[0]['id'] ?? 1));
require_event_access($selectedEventId);
$currentEvent = db_fetch_one("SELECT * FROM events WHERE id = :id", ['id' => $selectedEventId]);

$recipients = db_fetch_all("
    SELECT g.id, g.full_name, g.phone, g.email, gc.name as category_name,
           i.id as invitation_id, i.reference_code, i.status as inv_status, qt.token
    FROM guests g
    LEFT JOIN guest_categories gc ON g.guest_category_id = gc.id
    LEFT JOIN invitations i ON i.guest_id = g.id AND i.event_id = g.event_id
    LEFT JOIN qr_tokens qt ON qt.invitation_id = i.id
    WHERE g.event_id = :eid AND g.deleted_at IS NULL
    ORDER BY g.id ASC
", ['eid' => $selectedEventId]);

$categories = db_fetch_all("SELECT id, name FROM guest_categories ORDER BY id ASC");
$totalRecipients = count($recipients);

require_once __DIR__ . '/includes/header.php';
?>

<div class="ds-header">
  <div>
    <h1 class="ds-title">WhatsApp</h1>
    <p class="ds-subtitle"><?= e($currentEvent['title'] ?? 'Event') ?> &middot; Batch send passes to guests</p>
  </div>
  <div class="ds-header-actions">
    <?= ui_event_switcher($userEvents, $selectedEventId, 'distribution.php') ?>
    <button type="button" class="ds-btn ds-btn-primary" id="btnBatchDispatch" onclick="startBatchDispatch()" <?= $totalRecipients === 0 ? 'disabled' : '' ?>>
      <?= svgIcon('send', 15) ?> Send all passes
    </button>
  </div>
</div>

<!-- Batch Progress Panel -->
<div class="ds-card" id="batchProgressCard" style="display:none;margin-bottom:16px;">
  <div class="ds-card-body">
    <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:10px;gap:12px;flex-wrap:wrap;">
      <div>
        <div id="batchProgressTitle" style="font-size:14px;font-weight:600;color:var(--ds-ink);">Sending passes…</div>
        <div id="batchProgressSub" style="font-size:12px;color:var(--ds-ink-muted);margin-top:2px;">Preparing queue</div>
      </div>
      <div style="display:flex;align-items:center;gap:10px;">
        <span id="batchProgressCount" style="font-size:13px;font-weight:600;color:var(--ds-ink);">0 / <?= $totalRecipients ?> sent</span>
        <button type="button" class="ds-btn ds-btn-sm" id="btnRetryFailed" style="display:none;" onclick="retryFailedDispatches()">Retry failed</button>
      </div>
    </div>
    <div style="height:6px;background:var(--ds-surface-subtle);border-radius:99px;overflow:hidden;">
      <div id="batchProgressBar" style="height:100%;width:0%;background:var(--ds-accent);transition:width 0.2s ease;"></div>
    </div>
    <div id="batchSummaryBanner" style="display:none;margin-top:12px;font-size:13px;"></div>
  </div>
</div>

<?= ui_filter_bar([
  'table' => '#dispatchTable',
  'searchPlaceholder' => 'Search guest, phone, or reference...',
  'unitSingular' => 'recipient',
  'unitPlural' => 'recipients',
  'totalCount' => $totalRecipients,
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
        ['value' => 'delivered', 'label' => 'Sent'],
        ['value' => 'queued', 'label' => 'Pending'],
        ['value' => 'failed', 'label' => 'Failed']
      ]
    ]
  ]
]) ?>

<div class="ds-table-card">
  <div class="ds-table-wrap">
    <table class="ds-table" id="dispatchTable" data-page-size="15">
      <thead>
        <tr>
          <th data-sort>Guest</th>
          <th data-sort>Category</th>
          <th data-sort>Phone</th>
          <th data-sort>Reference</th>
          <th data-sort>Status</th>
          <th style="text-align:right;width:64px;"></th>
        </tr>
      </thead>
      <tbody>
        <?php if (empty($recipients)): ?>
          <tr class="empty-row">
            <td colspan="6"><?= ui_empty_state('No guests found for this event.', 'Add guests', 'guests.php?event_id=' . $selectedEventId) ?></td>
          </tr>
        <?php else: ?>
          <?php foreach ($recipients as $r):
            $passUrl = APP_URL . '/pass.php?token=' . urlencode($r['token'] ?: $r['reference_code'] ?: '');
            $waMsg = rawurlencode("Hello " . $r['full_name'] . ", here is your digital pass for " . ($currentEvent['title'] ?? 'the event') . ": " . $passUrl);
            $cleanPhone = preg_replace('/[^0-9]/', '', (string)($r['phone'] ?? ''));
            if (strlen($cleanPhone) === 10 && str_starts_with($cleanPhone, '0')) {
                $cleanPhone = '255' . substr($cleanPhone, 1);
            }
            $waLink = !empty($cleanPhone) ? "https://wa.me/{$cleanPhone}?text={$waMsg}" : '';
            $statusKey = ($r['inv_status'] ?? '') === 'delivered' ? 'delivered' : 'queued';
            $catName = $r['category_name'] ?: 'Regular';
            $menuItems = [];
            if ($waLink !== '') $menuItems[] = ['label' => 'Open WhatsApp', 'href' => $waLink, 'target' => '_blank'];
            $menuItems[] = ['label' => 'Copy pass link', 'onclick' => "copyToClipboard('" . e($passUrl) . "', 'Pass link copied')"];
          ?>
            <tr id="dispatch-row-<?= (int)$r['id'] ?>" data-guest-id="<?= (int)$r['id'] ?>" data-category="<?= e($catName) ?>" data-status="<?= $statusKey ?>">
              <td style="font-weight:500;"><?= e($r['full_name']) ?></td>
              <td><span class="ds-pill"><?= e($catName) ?></span></td>
              <td style="color:var(--ds-ink-2);"><?= e($r['phone'] ?: '—') ?></td>
              <td><code style="font-size:12px;color:var(--ds-ink-muted);"><?= e($r['reference_code'] ?: '—') ?></code></td>
              <td class="dispatch-status-cell">
                <?php if ($statusKey === 'delivered'): ?>
                  <span class="ds-status is-success"><span class="ds-dot ds-dot-success"></span>Sent</span>
                <?php else: ?>
                  <span class="ds-status"><span class="ds-dot ds-dot-muted"></span>Pending</span>
                <?php endif; ?>
              </td>
              <td style="text-align:right;"><?= ui_row_menu($menuItems) ?></td>
            </tr>
          <?php endforeach; ?>
        <?php endif; ?>
      </tbody>
    </table>
  </div>
</div>

<script>
const DISPATCH_EVENT_ID = <?= (int)$selectedEventId ?>;
const DISPATCH_GUESTS = <?= json_encode(array_map(static fn($r) => [
  'id' => (int)$r['id'],
  'name' => (string)$r['full_name'],
  'phone' => (string)($r['phone'] ?? '')
], $recipients), JSON_UNESCAPED_UNICODE) ?>;

let isBatchRunning = false;
let failedGuestQueue = [];

function sleep(ms) { return new Promise((resolve) => setTimeout(resolve, ms)); }

function setRowStatus(guestId, state, detail) {
  const row = document.getElementById(`dispatch-row-${guestId}`);
  if (!row) return;
  row.setAttribute('data-status', state);
  const cell = row.querySelector('.dispatch-status-cell');
  if (!cell) return;
  if (state === 'sending') {
    cell.innerHTML = '<span class="ds-status"><span class="ds-dot ds-dot-accent"></span>Sending…</span>';
  } else if (state === 'delivered') {
    cell.innerHTML = '<span class="ds-status is-success"><span class="ds-dot ds-dot-success"></span>Sent</span>';
  } else if (state === 'failed') {
    const titleAttr = detail ? ` title="${detail.replace(/"/g, '&quot;')}"` : '';
    cell.innerHTML = `<span class="ds-status is-danger"${titleAttr}><span class="ds-dot ds-dot-danger"></span>Failed</span>`;
  } else {
    cell.innerHTML = '<span class="ds-status"><span class="ds-dot ds-dot-muted"></span>Pending</span>';
  }
}

async function sendSinglePass(guest) {
  const res = await fetch('api/whatsapp_dispatch.php', {
    method: 'POST',
    headers: { 'Content-Type': 'application/json' },
    body: JSON.stringify({ action: 'send_one', event_id: DISPATCH_EVENT_ID, guest_id: guest.id })
  });
  const data = await res.json();
  if (!res.ok || !data.success) throw new Error(data.error || `HTTP ${res.status}`);
  return data;
}

async function runDispatchQueue(targets) {
  if (isBatchRunning || !targets.length) return;
  isBatchRunning = true;

  const btn = document.getElementById('btnBatchDispatch');
  const retryBtn = document.getElementById('btnRetryFailed');
  const card = document.getElementById('batchProgressCard');
  const titleEl = document.getElementById('batchProgressTitle');
  const subEl = document.getElementById('batchProgressSub');
  const countEl = document.getElementById('batchProgressCount');
  const barEl = document.getElementById('batchProgressBar');
  const summaryEl = document.getElementById('batchSummaryBanner');

  if (btn) btn.disabled = true;
  if (retryBtn) retryBtn.style.display = 'none';
  if (card) card.style.display = 'block';
  if (summaryEl) summaryEl.style.display = 'none';

  const total = targets.length;
  let sentCount = 0;
  let processed = 0;
  const failures = [];

  titleEl.textContent = 'Sending WhatsApp passes…';
  countEl.textContent = `0 / ${total} sent`;
  barEl.style.width = '0%';

  for (let i = 0; i < targets.length; i++) {
    const guest = targets[i];
    subEl.textContent = `Sending to ${guest.name} (${i + 1} of ${total})…`;
    setRowStatus(guest.id, 'sending');

    let delivered = false;
    let lastError = '';
    for (let attempt = 1; attempt <= 2; attempt++) {
      try {
        await sendSinglePass(guest);
        delivered = true;
        break;
      } catch (err) {
        lastError = err.message || 'Dispatch failed';
        console.error(`[WhatsApp Dispatch] Attempt ${attempt} failed for ${guest.name} (#${guest.id}):`, lastError);
        if (attempt === 1) {
          subEl.textContent = `Retrying ${guest.name}…`;
          await sleep(900);
        }
      }
    }

    processed++;
    if (delivered) {
      sentCount++;
      setRowStatus(guest.id, 'delivered');
    } else {
      failures.push({ guest, error: lastError });
      setRowStatus(guest.id, 'failed', lastError);
    }

    barEl.style.width = `${Math.round((processed / total) * 100)}%`;
    countEl.textContent = `${sentCount} / ${total} sent`;
    if (i < targets.length - 1) await sleep(600);
  }

  failedGuestQueue = failures.map((f) => f.guest);
  titleEl.textContent = failures.length === 0 ? 'Batch dispatch complete' : 'Batch dispatch finished with errors';
  subEl.textContent = `Processed ${total} recipient(s)`;
  summaryEl.style.display = 'block';
  summaryEl.style.color = failures.length > 0 ? 'var(--ds-danger)' : 'var(--ds-success)';
  summaryEl.textContent = `${sentCount} sent, ${failures.length} failed.`;
  if (failures.length > 0 && retryBtn) retryBtn.style.display = 'inline-flex';

  const tbl = document.getElementById('dispatchTable');
  if (tbl && tbl._dsRefresh) tbl._dsRefresh();

  if (btn) btn.disabled = false;
  isBatchRunning = false;
}

async function startBatchDispatch() {
  if (!DISPATCH_GUESTS.length) return;
  const result = await window.showConfirmDialog({
    title: 'Send all passes',
    subtitle: 'WhatsApp batch dispatch',
    message: `Send digital QR passes via WhatsApp to all <strong>${DISPATCH_GUESTS.length}</strong> guest(s) in this event?`,
    confirmText: 'Send passes',
    cancelText: 'Cancel',
    type: 'primary'
  });
  if (result === true || (result && result.confirmed)) {
    runDispatchQueue(DISPATCH_GUESTS);
  }
}

function retryFailedDispatches() {
  if (failedGuestQueue.length) runDispatchQueue(failedGuestQueue.slice());
}
</script>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
