<?php
$pageTitle = 'Guest Directory';
$currentPage = 'guests';
require_once __DIR__ . '/config/db.php';
require_once __DIR__ . '/includes/ui_components.php';
require_role(2);

$userEvents = get_user_events();
$selectedEventId = (int)($_GET['event_id'] ?? get_active_event_id() ?? 1);
require_event_access($selectedEventId);

// Handle CSV Export (honors active FilterBar query params: q, category, status)
if (isset($_GET['action']) && $_GET['action'] === 'export_csv') {
    $qFilter = strtolower(trim((string)($_GET['q'] ?? '')));
    $catFilter = strtolower(trim((string)($_GET['category'] ?? '')));
    $statusFilter = strtolower(trim((string)($_GET['status'] ?? '')));

    $exportRows = db_fetch_all("
        SELECT g.id, g.full_name, g.email, g.phone, g.permitted_attendees, g.notes,
               gc.name as category_name,
               i.reference_code, i.is_checked_in,
               qt.token,
               (SELECT checked_in_at FROM check_ins WHERE guest_id = g.id AND event_id = g.event_id ORDER BY id DESC LIMIT 1) as checked_in_at
        FROM guests g
        LEFT JOIN guest_categories gc ON g.guest_category_id = gc.id
        LEFT JOIN invitations i ON i.guest_id = g.id AND i.event_id = g.event_id
        LEFT JOIN qr_tokens qt ON qt.invitation_id = i.id
        WHERE g.event_id = :eid AND g.deleted_at IS NULL
        ORDER BY g.id ASC
    ", ['eid' => $selectedEventId]);

    $csvRows = [];
    foreach ($exportRows as $r) {
        $catName = $r['category_name'] ?: 'Regular';
        $isCheckedIn = !empty($r['checked_in_at']) || !empty($r['is_checked_in']);
        $rowStatus = $isCheckedIn ? 'checked_in' : 'not_scanned';

        if ($catFilter !== '' && strtolower($catName) !== $catFilter) continue;
        if ($statusFilter !== '' && $rowStatus !== $statusFilter) continue;
        if ($qFilter !== '') {
            $hay = strtolower(implode(' ', [
                $r['full_name'] ?? '',
                $r['email'] ?? '',
                $r['phone'] ?? '',
                $r['reference_code'] ?? '',
                $r['token'] ?? '',
                $catName
            ]));
            if (!str_contains($hay, $qFilter)) continue;
        }

        $tok = $r['token'] ?: $r['reference_code'] ?: '';
        $link = $tok !== '' ? (rtrim(APP_URL, '/') . '/pass.php?token=' . rawurlencode($tok)) : '';
        $csvRows[] = [
            $r['id'],
            $r['full_name'],
            $catName,
            $r['email'] ?: '',
            $r['phone'] ?: '',
            (int)($r['permitted_attendees'] ?? 1),
            $r['notes'] ?: '',
            $r['reference_code'] ?: '',
            $r['token'] ?: '',
            $link,
            $isCheckedIn ? 'Checked in' : 'Not scanned',
            $r['checked_in_at'] ?: ''
        ];
    }

    ui_export_csv(
        'guest_roster_event_' . $selectedEventId . '.csv',
        ['Guest ID', 'Full Name', 'Category', 'Email', 'Phone', 'Permitted Attendees', 'Notes', 'Reference Code', 'QR Token', 'Pass Link', 'Status', 'Check-in Time'],
        $csvRows
    );
}

// Handle Add Individual Guest
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'add_guest') {
    $fullName = trim($_POST['full_name'] ?? '');
    $email = trim($_POST['email'] ?? '');
    $phone = trim($_POST['phone'] ?? '');
    $categoryId = (int)($_POST['category_id'] ?? 1);
    $attendees = max(1, (int)($_POST['permitted_attendees'] ?? 1));

    if (!empty($fullName)) {
        $parts = explode(' ', $fullName, 2);
        $firstName = $parts[0];
        $lastName = $parts[1] ?? '';

        $guestId = db_insert('guests', [
            'event_id' => $selectedEventId,
            'guest_category_id' => $categoryId,
            'first_name' => $firstName,
            'last_name' => $lastName,
            'full_name' => $fullName,
            'email' => $email,
            'phone' => $phone,
            'permitted_attendees' => $attendees,
            'status' => 'active'
        ]);

        $refCode = 'INV-' . strtoupper(substr(preg_replace('/[^A-Za-z]/', '', $firstName), 0, 3)) . '-' . rand(1000, 9999);
        $invId = db_insert('invitations', [
            'event_id' => $selectedEventId,
            'guest_id' => $guestId,
            'reference_code' => $refCode,
            'status' => 'delivered'
        ]);

        $tokenStr = 'TKN-' . strtoupper(bin2hex(random_bytes(6)));
        db_insert('qr_tokens', [
            'invitation_id' => $invId,
            'token' => $tokenStr
        ]);

        $u = auth_user();
        audit_log('GUEST_MANAGEMENT', 'GUEST_ADDED', "Added guest '{$fullName}' (Ref: {$refCode}) to event #{$selectedEventId} by {$u['name']}");
        flash_set('success', 'Guest "' . $fullName . '" registered and digital pass generated!');
        header('Location: guests.php?event_id=' . $selectedEventId);
        exit;
    }
}

// Handle Delete Guest
if (isset($_GET['delete_id'])) {
    $delId = (int)$_GET['delete_id'];
    $guest = db_fetch_one("SELECT * FROM guests WHERE id = :gid AND event_id = :eid", ['gid' => $delId, 'eid' => $selectedEventId]);
    if ($guest) {
        $inv = db_fetch_one("SELECT id FROM invitations WHERE guest_id = :gid", ['gid' => $delId]);
        if ($inv) {
            db_query("DELETE FROM qr_tokens WHERE invitation_id = :iid", ['iid' => $inv['id']]);
            db_query("DELETE FROM check_ins WHERE invitation_id = :iid", ['iid' => $inv['id']]);
            db_query("DELETE FROM invitations WHERE id = :iid", ['iid' => $inv['id']]);
        }
        db_query("DELETE FROM guests WHERE id = :gid", ['gid' => $delId]);
        audit_log('GUEST_MANAGEMENT', 'DELETE_GUEST', "Removed guest '{$guest['full_name']}' (ID #{$delId}) and voided pass.");
        flash_set('success', 'Guest record removed successfully.');
    }
    header('Location: guests.php?event_id=' . $selectedEventId);
    exit;
}

// Fetch Guests for this event
$guests = db_fetch_all("
    SELECT g.*, gc.name as category_name, gc.color as category_color,
           i.id as invitation_id, i.reference_code, i.is_checked_in, qt.token
    FROM guests g
    LEFT JOIN guest_categories gc ON g.guest_category_id = gc.id
    LEFT JOIN invitations i ON i.guest_id = g.id
    LEFT JOIN qr_tokens qt ON qt.invitation_id = i.id
    WHERE g.event_id = :eid
    ORDER BY g.id DESC
", ['eid' => $selectedEventId]);

$categories = db_fetch_all("SELECT * FROM guest_categories ORDER BY id ASC");
$currentEvent = db_fetch_one("SELECT * FROM events WHERE id = ?", [$selectedEventId]);

require_once __DIR__ . '/includes/header.php';
?>

<!-- Page Header -->
<div class="ds-header">
  <div>
    <h1 class="ds-title">Guests</h1>
    <p class="ds-subtitle"><?= e($currentEvent['title'] ?? 'Event') ?></p>
  </div>
  <div class="ds-header-actions">
    <?= ui_event_switcher($userEvents, $selectedEventId, 'guests.php') ?>
    <?php
      $headerMoreItems = [
        ['label' => 'Categories', 'icon' => 'tag', 'attrs' => 'data-modal-open="manageCategoriesModal"']
      ];
      if (user_role_id() <= 2) {
        $headerMoreItems[] = ['label' => 'Export CSV', 'icon' => 'download', 'href' => 'guests.php?event_id=' . $selectedEventId . '&action=export_csv', 'attrs' => 'data-ds-export-link'];
      }
      echo ui_more_menu($headerMoreItems, 'More');
    ?>
    <button type="button" class="ds-btn ds-btn-primary" data-modal-open="addGuestModal">
      <?= svgIcon('plus', 15) ?> Add guest
    </button>
  </div>
</div>

<?= ui_filter_bar([
  'table' => '#guestsTable',
  'searchPlaceholder' => 'Search name, phone, email, or token...',
  'unitSingular' => 'guest',
  'unitPlural' => 'guests',
  'totalCount' => count($guests),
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
        ['value' => 'not_scanned', 'label' => 'Not scanned']
      ]
    ]
  ]
]) ?>

<!-- Guests Table Card -->
<div class="ds-table-card">
  <div class="ds-table-wrap">
    <table class="ds-table" id="guestsTable" data-page-size="15">
      <thead>
        <tr>
          <th data-sort>Guest</th>
          <th data-sort>Category</th>
          <th data-sort>Contact</th>
          <th>Pass token</th>
          <th data-sort>Pax</th>
          <th data-sort>Status</th>
          <th style="text-align:right;width:64px;"></th>
        </tr>
      </thead>
      <tbody>
        <?php if (empty($guests)): ?>
          <tr class="empty-row"><td colspan="7"><?= ui_empty_state('No guests added for this event yet.', 'Add guest', null, 'data-modal-open="addGuestModal"') ?></td></tr>
        <?php else: ?>
          <?php foreach ($guests as $g):
            $rawName = trim((string)($g['full_name'] ?? ''));
            $displayName = ($rawName !== '' && $rawName === mb_strtoupper($rawName, 'UTF-8'))
                ? mb_convert_case(mb_strtolower($rawName, 'UTF-8'), MB_CASE_TITLE, 'UTF-8')
                : $rawName;
            $passUrl = APP_URL . '/pass.php?token=' . urlencode($g['token'] ?: $g['reference_code'] ?: '');
            $waText = rawurlencode("Hello " . $displayName . ", here is your digital pass for " . ($currentEvent['title'] ?? 'the event') . ": " . $passUrl);
            $cleanPhone = preg_replace('/[^0-9]/', '', (string)($g['phone'] ?? ''));
            if (strlen($cleanPhone) === 10 && str_starts_with($cleanPhone, '0')) {
                $cleanPhone = '255' . substr($cleanPhone, 1);
            }
            $waLink = !empty($cleanPhone) ? "https://wa.me/{$cleanPhone}?text={$waText}" : '';
            $catName = $g['category_name'] ?: 'Regular';
            $statusKey = $g['is_checked_in'] ? 'checked_in' : 'not_scanned';
            $menuItems = [
              ['label' => 'Edit', 'icon' => 'edit', 'onclick' => 'openEditGuestModal(' . (int)$g['id'] . ')']
            ];
            if (!empty($g['token'])) {
              if ($waLink !== '') {
                $menuItems[] = ['label' => 'Resend pass', 'icon' => 'send', 'href' => $waLink, 'target' => '_blank'];
              } else {
                $menuItems[] = ['label' => 'Open pass', 'icon' => 'eye', 'href' => 'pass.php?token=' . urlencode($g['token']), 'target' => '_blank'];
              }
              $menuItems[] = ['label' => 'Copy pass link', 'icon' => 'copy', 'onclick' => "copyToClipboard('" . e($passUrl) . "', 'Pass link copied')"];
              $menuItems[] = ['label' => 'Revoke pass', 'icon' => 'ban', 'href' => 'invitations.php?event_id=' . (int)$selectedEventId];
            }
            if (user_role_id() <= 2) {
              $menuItems[] = ['divider' => true];
              $menuItems[] = ['label' => 'Delete', 'icon' => 'trash', 'danger' => true, 'onclick' => "confirmDeleteGuest(" . (int)$g['id'] . ", '" . addslashes(e($displayName)) . "', " . (int)$selectedEventId . ")"];
            }
          ?>
            <tr id="guest-row-<?= (int)$g['id'] ?>" data-category="<?= e($catName) ?>" data-status="<?= $statusKey ?>" data-guest='<?= htmlspecialchars(json_encode([
              'id' => (int)$g['id'],
              'full_name' => $displayName,
              'email' => (string)($g['email'] ?? ''),
              'phone' => (string)($g['phone'] ?? ''),
              'guest_category_id' => (int)($g['guest_category_id'] ?? 1),
              'permitted_attendees' => (int)($g['permitted_attendees'] ?? 1),
              'notes' => (string)($g['notes'] ?? ''),
              'pass_url' => $passUrl,
              'event_title' => (string)($currentEvent['title'] ?? 'the event')
            ]), ENT_QUOTES, 'UTF-8') ?>'>
              <td>
                <div class="guest-name-cell" style="font-weight:500;color:var(--ds-ink);"><?= e($displayName) ?></div>
                <div style="font-size:12px;color:var(--ds-ink-muted);"><?= e($g['reference_code'] ?: '—') ?></div>
              </td>
              <td>
                <span class="ds-pill guest-cat-cell"><?= e($catName) ?></span>
              </td>
              <td>
                <div class="guest-phone-cell" style="color:var(--ds-ink);"><?= e($g['phone'] ?: '—') ?></div>
                <div class="guest-email-cell" style="font-size:12px;color:var(--ds-ink-muted);"><?= e($g['email'] ?: '') ?></div>
              </td>
              <td><code style="font-size:12px;color:var(--ds-ink-muted);"><?= e($g['token'] ?: '—') ?></code></td>
              <td data-sort-val="<?= (int)$g['permitted_attendees'] ?>"><span class="guest-pax-cell"><?= (int)$g['permitted_attendees'] ?></span></td>
              <td>
                <?php if ($g['is_checked_in']): ?>
                  <span class="ds-status is-success"><span class="ds-dot ds-dot-success"></span>Checked in</span>
                <?php else: ?>
                  <span class="ds-status"><span class="ds-dot ds-dot-muted"></span>Not scanned</span>
                <?php endif; ?>
              </td>
              <td class="ds-col-actions"><?= ui_row_menu($menuItems, $displayName) ?></td>
            </tr>
          <?php endforeach; ?>
        <?php endif; ?>
      </tbody>
    </table>
  </div>
</div>

<!-- Modal: Edit Guest -->
<div class="modal-backdrop" id="editGuestModal">
  <div class="modal">
    <div class="modal-header">
      <h3 class="modal-title">Edit Guest</h3>
      <button type="button" class="modal-close" data-modal-close>&times;</button>
    </div>
    <form id="editGuestForm" onsubmit="saveGuestEdits(event)">
      <input type="hidden" id="edit_guest_id">
      <div class="modal-body">
        <div id="editGuestError" style="display:none;background:rgba(220,38,38,0.08);border:1px solid rgba(220,38,38,0.25);color:#DC2626;padding:10px 12px;border-radius:8px;font-size:0.84rem;margin-bottom:14px;"></div>

        <div class="form-group">
          <label class="form-label">Full Name <span style="color:var(--danger)">*</span></label>
          <input type="text" id="edit_guest_name" class="form-control" required minlength="2" placeholder="Full name">
        </div>

        <div class="form-group">
          <label class="form-label">WhatsApp Phone Number</label>
          <input type="text" id="edit_guest_phone" class="form-control" placeholder="+255712345678 (country code + number)">
          <small style="color:var(--text-muted);font-size:0.75rem;">Include country code (9–15 digits, e.g. +255712345678 or 0712345678).</small>
        </div>

        <div class="form-group">
          <label class="form-label">Email Address</label>
          <input type="email" id="edit_guest_email" class="form-control" placeholder="guest@example.com">
        </div>

        <div class="form-grid-2">
          <div class="form-group">
            <label class="form-label">Category</label>
            <select id="edit_guest_category" class="form-control">
              <?php foreach ($categories as $cat): ?>
                <option value="<?= $cat['id'] ?>"><?= e($cat['name']) ?></option>
              <?php endforeach; ?>
            </select>
          </div>
          <div class="form-group">
            <label class="form-label">Permitted Attendees</label>
            <input type="number" id="edit_guest_attendees" class="form-control" min="1" max="50" value="1">
          </div>
        </div>

        <div class="form-group" style="margin-bottom:0;">
          <label class="form-label">Notes / Table</label>
          <input type="text" id="edit_guest_notes" class="form-control" placeholder="Optional seat or table note">
        </div>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-secondary" data-modal-close>Cancel</button>
        <button type="submit" class="btn btn-primary" id="saveGuestEditBtn">Save Changes</button>
      </div>
    </form>
  </div>
</div>

<!-- Modal: Add Individual Guest -->
<div class="modal-backdrop" id="addGuestModal">
  <div class="modal">
    <div class="modal-header">
      <h3 class="modal-title">Register Guest & Generate Pass</h3>
      <button type="button" class="modal-close" data-modal-close>&times;</button>
    </div>
    <form method="POST" action="guests.php?event_id=<?= $selectedEventId ?>">
      <input type="hidden" name="action" value="add_guest">
      <div class="modal-body">
        <div class="form-group">
          <label class="form-label">Full Name <span style="color:var(--danger)">*</span></label>
          <input type="text" name="full_name" class="form-control" placeholder="Dr. Reginald Massawe" required>
        </div>

        <div class="form-grid-2">
          <div class="form-group">
            <label class="form-label">Guest Category</label>
            <select name="category_id" class="form-control">
              <?php foreach ($categories as $cat): ?>
                <option value="<?= $cat['id'] ?>"><?= e($cat['name']) ?></option>
              <?php endforeach; ?>
            </select>
          </div>
          <div class="form-group">
            <label class="form-label">Permitted Attendees</label>
            <input type="number" name="permitted_attendees" class="form-control" value="1" min="1" max="10">
          </div>
        </div>

        <div class="form-group">
          <label class="form-label">WhatsApp Phone Number</label>
          <input type="text" name="phone" class="form-control" placeholder="+255 712 000 000">
        </div>

        <div class="form-group">
          <label class="form-label">Email Address</label>
          <input type="email" name="email" class="form-control" placeholder="reginald.m@tanzaniatech.org">
        </div>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-secondary" data-modal-close>Cancel</button>
        <button type="submit" class="btn btn-primary"><?= svgIcon('check', 16) ?> Issue Digital Pass</button>
      </div>
    </form>
  </div>
</div>

<!-- Modal: Manage Categories -->
<div class="modal-backdrop" id="manageCategoriesModal">
  <div class="modal modal-lg">
    <div class="modal-header">
      <h3 class="modal-title">Access Categories & Badge Colors</h3>
      <button type="button" class="modal-close" data-modal-close>&times;</button>
    </div>
    <div class="modal-body">
      <p style="font-size:0.85rem;color:var(--text-secondary);margin-bottom:16px;">
        Define security tiers and badge styling. Gates can be restricted to specific categories (e.g. VIP Priority Gate).
      </p>

      <!-- Category List Table -->
      <table class="data-table" style="margin-bottom:20px;">
        <thead>
          <tr>
            <th>Badge Preview</th>
            <th>Name</th>
            <th>Color Code</th>
            <th>Slug</th>
            <th style="text-align:right;">Actions</th>
          </tr>
        </thead>
        <tbody id="categoryListBody">
          <?php foreach ($categories as $cat): ?>
            <tr id="cat-tr-<?= $cat['id'] ?>">
              <td>
                <span class="badge" style="background:<?= e($cat['color'] ?: '#3b82f6') ?>;color:#fff;font-weight:700;">
                  <?= e($cat['name']) ?>
                </span>
              </td>
              <td><strong><?= e($cat['name']) ?></strong></td>
              <td><code><?= e($cat['color'] ?: '#3b82f6') ?></code></td>
              <td><code><?= e($cat['slug']) ?></code></td>
              <td style="text-align:right;">
                <button type="button" class="btn btn-secondary btn-sm" onclick="editCategoryPrompt(<?= $cat['id'] ?>, '<?= htmlspecialchars(addslashes($cat['name']), ENT_QUOTES, 'UTF-8') ?>', '<?= e($cat['color'] ?: '#3b82f6') ?>')">
                  <?= svgIcon('edit', 12) ?> Edit
                </button>
                <button type="button" class="btn btn-secondary btn-sm" style="color:var(--danger)" onclick="deleteCategoryPrompt(<?= $cat['id'] ?>, '<?= htmlspecialchars(addslashes($cat['name']), ENT_QUOTES, 'UTF-8') ?>')">
                  <?= svgIcon('trash', 12) ?>
                </button>
              </td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>

      <!-- Add New Category Form -->
      <div style="background:var(--surface-3);padding:16px;border-radius:10px;border:1px solid var(--border-color);">
        <h4 style="font-size:0.95rem;font-weight:700;margin-bottom:12px;">Create New Category</h4>
        <div style="display:grid;grid-template-columns:2fr 1fr 1fr auto;gap:10px;align-items:end;">
          <div>
            <label class="form-label" style="font-size:0.75rem;">Category Name</label>
            <input type="text" id="newCatName" class="form-control" placeholder="e.g. Media / Press">
          </div>
          <div>
            <label class="form-label" style="font-size:0.75rem;">Badge Color</label>
            <div style="display:flex;align-items:center;gap:6px;">
              <input type="color" id="newCatColor" value="#ec4899" style="width:36px;height:36px;padding:2px;border-radius:6px;border:1px solid var(--border-color);cursor:pointer;">
              <input type="text" id="newCatColorHex" value="#ec4899" class="form-control" style="font-size:0.8rem;" oninput="document.getElementById('newCatColor').value=this.value">
            </div>
          </div>
          <div>
            <label class="form-label" style="font-size:0.75rem;">Description</label>
            <input type="text" id="newCatDesc" class="form-control" placeholder="Optional notes">
          </div>
          <div>
            <button type="button" onclick="submitCreateCategory()" class="btn btn-primary" style="height:38px;">
              <?= svgIcon('plus', 14) ?> Add
            </button>
          </div>
        </div>
      </div>
    </div>
    <div class="modal-footer">
      <button type="button" class="btn btn-secondary" data-modal-close>Close</button>
    </div>
  </div>
</div>

<script>
// 1-Click Category Change via AJAX
async function changeGuestCategory(guestId, newCategoryId, guestName) {
  const selectElem = document.getElementById(`cat-select-${guestId}`);
  const opt = selectElem.options[selectElem.selectedIndex];
  const newColor = opt.getAttribute('data-color') || '#3b82f6';

  try {
    const fd = new URLSearchParams();
    fd.append('guest_id', guestId);
    fd.append('category_id', newCategoryId);

    const res = await fetch('api/update_guest_category.php', {
      method: 'POST',
      headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
      body: fd.toString()
    });

    const data = await res.json();
    if (data.success) {
      selectElem.style.background = `${newColor}15`;
      selectElem.style.color = newColor;
      selectElem.style.borderColor = `${newColor}50`;
      if (window.Toast) {
        window.Toast.success(data.message || `Updated ${guestName} to ${data.category_name}`);
      }
    } else {
      if (window.Toast) window.Toast.error(data.message || 'Failed to update category.');
    }
  } catch (err) {
    if (window.Toast) window.Toast.error('Network error updating category.');
  }
}

// Category Management AJAX Functions
async function submitCreateCategory() {
  const name = document.getElementById('newCatName').value.trim();
  const color = document.getElementById('newCatColor').value;
  const desc = document.getElementById('newCatDesc').value.trim();

  if (!name) {
    if (window.Toast) window.Toast.warning('Please enter a category name.');
    return;
  }

  const fd = new URLSearchParams();
  fd.append('action', 'create');
  fd.append('name', name);
  fd.append('color', color);
  fd.append('description', desc);

  try {
    const res = await fetch('api/manage_categories.php', {
      method: 'POST',
      headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
      body: fd.toString()
    });
    const data = await res.json();

    if (data.success) {
      if (window.Toast) window.Toast.success(data.message);
      setTimeout(() => location.reload(), 800);
    } else {
      if (window.Toast) window.Toast.error(data.message);
    }
  } catch (e) {
    if (window.Toast) window.Toast.error('Failed to create category.');
  }
}

async function editCategoryPrompt(id, currentName, currentColor) {
  const result = await window.showConfirmDialog({
    title: 'EDIT ACCESS CATEGORY',
    subtitle: 'Category Settings',
    message: `Update name and color for <strong>${currentName}</strong>`,
    input: true,
    inputLabel: 'Category Name:',
    inputValue: currentName,
    inputRequired: true,
    confirmText: 'Save Changes'
  });

  const confirmed = (result === true) || (result && result.confirmed);
  if (!confirmed) return;
  const newName = (result.value || '').trim();
  if (!newName) return;

  const fd = new URLSearchParams();
  fd.append('action', 'edit');
  fd.append('id', id);
  fd.append('name', newName);
  fd.append('color', currentColor);

  try {
    const res = await fetch('api/manage_categories.php', {
      method: 'POST',
      headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
      body: fd.toString()
    });
    const data = await res.json();

    if (data.success) {
      if (window.Toast) window.Toast.success(data.message);
      setTimeout(() => location.reload(), 800);
    } else {
      if (window.Toast) window.Toast.error(data.message);
    }
  } catch (e) {
    if (window.Toast) window.Toast.error('Error updating category.');
  }
}

async function deleteCategoryPrompt(id, name) {
  const result = await window.showConfirmDialog({
    title: 'DELETE ACCESS CATEGORY?',
    subtitle: 'Security Tier Removal',
    message: `Are you sure you want to delete <strong>${name}</strong>?<br><br>Categories with active guests assigned cannot be deleted.`,
    confirmText: 'Delete Category',
    type: 'danger'
  });

  const confirmed = (result === true) || (result && result.confirmed);
  if (!confirmed) return;

  const fd = new URLSearchParams();
  fd.append('action', 'delete');
  fd.append('id', id);

  try {
    const res = await fetch('api/manage_categories.php', {
      method: 'POST',
      headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
      body: fd.toString()
    });
    const data = await res.json();

    if (data.success) {
      if (window.Toast) window.Toast.success(data.message);
      const row = document.getElementById(`cat-tr-${id}`);
      if (row) row.remove();
    } else {
      if (window.Toast) window.Toast.error(data.message);
    }
  } catch (e) {
    if (window.Toast) window.Toast.error('Failed to delete category.');
  }
}

function openEditGuestModal(guestId) {
  const row = document.getElementById(`guest-row-${guestId}`);
  if (!row) return;
  let g = {};
  try { g = JSON.parse(row.getAttribute('data-guest') || '{}'); } catch (e) {}

  document.getElementById('edit_guest_id').value = guestId;
  document.getElementById('edit_guest_name').value = g.full_name || '';
  document.getElementById('edit_guest_phone').value = g.phone || '';
  document.getElementById('edit_guest_email').value = g.email || '';
  document.getElementById('edit_guest_category').value = g.guest_category_id || 1;
  document.getElementById('edit_guest_attendees').value = g.permitted_attendees || 1;
  document.getElementById('edit_guest_notes').value = g.notes || '';

  const errEl = document.getElementById('editGuestError');
  if (errEl) { errEl.style.display = 'none'; errEl.textContent = ''; }

  const modal = document.getElementById('editGuestModal');
  if (modal) { modal.classList.add('open'); document.body.style.overflow = 'hidden'; }
}

async function saveGuestEdits(e) {
  e.preventDefault();
  const errEl = document.getElementById('editGuestError');
  const saveBtn = document.getElementById('saveGuestEditBtn');
  const guestId = parseInt(document.getElementById('edit_guest_id').value, 10);
  const fullName = document.getElementById('edit_guest_name').value.trim();
  const phone = document.getElementById('edit_guest_phone').value.trim();
  const email = document.getElementById('edit_guest_email').value.trim();
  const categoryId = parseInt(document.getElementById('edit_guest_category').value, 10);
  const attendees = parseInt(document.getElementById('edit_guest_attendees').value, 10) || 1;
  const notes = document.getElementById('edit_guest_notes').value.trim();

  const showErr = (msg) => {
    if (errEl) { errEl.textContent = msg; errEl.style.display = 'block'; }
  };

  if (fullName.length < 2) {
    showErr('Guest full name is required.');
    return;
  }
  if (phone) {
    const digits = phone.replace(/[^0-9]/g, '');
    if (digits.length < 9 || digits.length > 15) {
      showErr('Enter a valid WhatsApp phone number with country code (9–15 digits, e.g. +255712345678).');
      return;
    }
  }
  if (email && !/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(email)) {
    showErr('Please enter a valid email address.');
    return;
  }

  if (errEl) errEl.style.display = 'none';
  if (saveBtn) { saveBtn.disabled = true; saveBtn.textContent = 'Saving...'; }

  try {
    const res = await fetch('api/manage_guests.php', {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({
        action: 'edit',
        guest_id: guestId,
        full_name: fullName,
        phone,
        email,
        guest_category_id: categoryId,
        permitted_attendees: attendees,
        notes
      })
    });
    const data = await res.json();
    if (!data.success) {
      showErr(data.message || 'Failed to update guest.');
      return;
    }

    const updated = data.guest;
    const row = document.getElementById(`guest-row-${guestId}`);
    if (row && updated) {
      let existing = {};
      try { existing = JSON.parse(row.getAttribute('data-guest') || '{}'); } catch (ex) {}
      const merged = Object.assign(existing, {
        full_name: updated.full_name,
        phone: updated.phone,
        email: updated.email,
        guest_category_id: updated.guest_category_id,
        permitted_attendees: updated.permitted_attendees,
        notes: updated.notes
      });
      row.setAttribute('data-guest', JSON.stringify(merged));

      const nameEl = row.querySelector('.guest-name-cell');
      if (nameEl) nameEl.textContent = updated.full_name;
      const emailEl = row.querySelector('.guest-email-cell');
      if (emailEl) emailEl.textContent = updated.email || '';
      const phoneEl = row.querySelector('.guest-phone-cell');
      if (phoneEl) phoneEl.textContent = updated.phone || '—';
      const paxEl = row.querySelector('.guest-pax-cell');
      if (paxEl) paxEl.textContent = String(updated.permitted_attendees);
      const catEl = row.querySelector('.guest-cat-cell');
      if (catEl && updated.category_name) catEl.textContent = updated.category_name;
      if (updated.category_name) row.setAttribute('data-category', updated.category_name);
      const tbl = document.getElementById('guestsTable');
      if (tbl && tbl._dsRefresh) tbl._dsRefresh();

      const waLink = row.querySelector('.guest-wa-link');
      if (waLink && updated.phone_digits) {
        const waText = encodeURIComponent(`Hello ${updated.full_name}, here is your digital pass for ${merged.event_title || 'the event'}: ${merged.pass_url || ''}`);
        waLink.href = `https://wa.me/${updated.phone_digits}?text=${waText}`;
      }
    }

    const modal = document.getElementById('editGuestModal');
    if (modal) { modal.classList.remove('open'); document.body.style.overflow = ''; }
    if (window.Toast) window.Toast.success(data.message || 'Guest updated.');
  } catch (err) {
    console.error('Edit guest error:', err);
    showErr('Network error while saving changes.');
  } finally {
    if (saveBtn) { saveBtn.disabled = false; saveBtn.textContent = 'Save Changes'; }
  }
}

async function confirmDeleteGuest(guestId, guestName, eventId) {
  const result = await window.showConfirmDialog({
    title: 'Delete Guest?',
    subtitle: 'Revoke digital pass & remove guest',
    message: `Are you sure you want to delete <strong>${guestName}</strong>?<br><br>Their digital pass, QR code, and check-in record will be permanently removed.`,
    confirmText: 'Delete Guest',
    cancelText: 'Cancel',
    type: 'danger'
  });

  const confirmed = (result === true) || (result && result.confirmed);
  if (!confirmed) return;

  try {
    const res = await fetch('api/manage_guests.php', {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({ action: 'delete', guest_id: guestId })
    });
    const data = await res.json();
    if (data.success) {
      const row = document.getElementById(`guest-row-${guestId}`);
      if (row) {
        row.style.transition = 'opacity 0.2s ease';
        row.style.opacity = '0';
        setTimeout(() => {
          row.remove();
          const tbody = document.querySelector('#guestsTable tbody');
          if (tbody && tbody.querySelectorAll('tr:not(.empty-row)').length === 0) {
            tbody.innerHTML = '<tr class="empty-row"><td colspan="7">No guests registered for this event yet. Click "Add Guest" above to begin.</td></tr>';
          }
        }, 200);
      }
      if (window.Toast) window.Toast.success(data.message || 'Guest deleted.');
    } else {
      if (window.Toast) window.Toast.error(data.message || 'Failed to delete guest.');
    }
  } catch (err) {
    console.error('Delete guest error:', err);
    if (window.Toast) window.Toast.error('Network error while deleting guest.');
  }
}

function filterByCategory(category) {
  const input = document.querySelector('[data-table-search="#guestsTable"]');
  if (input) {
    input.value = category;
    input.dispatchEvent(new Event('input'));
  }
}
</script>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
