<?php
$pageTitle = 'Team';
$currentPage = 'users';
require_once __DIR__ . '/config/db.php';
require_role(1);

// Handle Add User
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'add_user') {
    $name = trim($_POST['name'] ?? '');
    $email = trim($_POST['email'] ?? '');
    $roleId = (int)($_POST['role_id'] ?? 3);
    $phone = trim($_POST['phone'] ?? '');
    $password = trim($_POST['password'] ?? '');
    if ($password === '') $password = 'password123';

    if (!empty($name) && filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $existing = db_fetch_one("SELECT id FROM users WHERE LOWER(email) = LOWER(:em) LIMIT 1", ['em' => $email]);
        if ($existing) {
            flash_set('danger', 'A team member with that email address already exists.');
        } else {
            db_insert('users', [
                'name' => $name,
                'email' => $email,
                'password' => password_hash($password, PASSWORD_BCRYPT),
                'role_id' => in_array($roleId, [1, 2, 3], true) ? $roleId : 3,
                'phone' => $phone,
                'status' => 'active',
                'is_active' => 1
            ]);
            audit_log('TEAM_MANAGEMENT', 'ADD_USER', "Added team member '{$name}' ({$email})");
            flash_set('success', 'Team member "' . $name . '" added.');
        }
        header('Location: users.php');
        exit;
    }
}

$teamUsers = db_fetch_all("SELECT * FROM users ORDER BY id ASC");

require_once __DIR__ . '/includes/header.php';
?>

<div class="ds-header">
  <div>
    <h1 class="ds-title">Team</h1>
    <p class="ds-subtitle">Manage staff accounts, roles, and gate scanner access</p>
  </div>
  <div class="ds-header-actions">
    <button type="button" class="ds-btn ds-btn-primary" data-modal-open="addUserModal">
      <?= svgIcon('plus', 15) ?> Add member
    </button>
  </div>
</div>

<?= ui_filter_bar([
  'table' => '#teamTable',
  'searchPlaceholder' => 'Search name, email, or phone...',
  'unitSingular' => 'member',
  'unitPlural' => 'members',
  'totalCount' => count($teamUsers),
  'filters' => [
    [
      'key' => 'role',
      'label' => 'Role',
      'options' => [
        ['value' => 'Super Administrator', 'label' => 'Super Administrator'],
        ['value' => 'Event Director', 'label' => 'Event Director'],
        ['value' => 'Gate Officer', 'label' => 'Gate Officer']
      ]
    ],
    [
      'key' => 'status',
      'label' => 'Status',
      'options' => [
        ['value' => 'active', 'label' => 'Active'],
        ['value' => 'inactive', 'label' => 'Inactive']
      ]
    ]
  ]
]) ?>

<div class="ds-table-card">
  <div class="ds-table-wrap">
    <table class="ds-table" id="teamTable" data-page-size="15">
      <thead>
        <tr>
          <th data-sort>Member</th>
          <th data-sort>Role</th>
          <th data-sort>Phone</th>
          <th data-sort>Status</th>
          <th style="text-align:right;width:64px;"></th>
        </tr>
      </thead>
      <tbody>
        <?php if (empty($teamUsers)): ?>
          <tr class="empty-row"><td colspan="5"><?= ui_empty_state('No team members yet.', 'Add member', null, 'data-modal-open="addUserModal"') ?></td></tr>
        <?php else: ?>
          <?php foreach ($teamUsers as $u):
            $roleId = (int)($u['role_id'] ?? 3);
            $roleLabel = $roleId === 1 ? 'Super Administrator' : ($roleId === 2 ? 'Event Director' : 'Gate Officer');
            $statusKey = (strtolower((string)($u['status'] ?? 'active')) === 'inactive' || (isset($u['is_active']) && (int)$u['is_active'] === 0)) ? 'inactive' : 'active';
            $userPayload = [
              'id' => (int)$u['id'],
              'name' => (string)$u['name'],
              'email' => (string)$u['email'],
              'phone' => (string)($u['phone'] ?? ''),
              'role_id' => $roleId,
              'status' => $statusKey
            ];
            $menuItems = [
              ['label' => 'Edit', 'onclick' => 'openEditUserModal(' . (int)$u['id'] . ')']
            ];
            if ((int)$u['id'] > 1) {
              $menuItems[] = ['label' => 'Remove', 'danger' => true, 'onclick' => "confirmDeleteUser(" . (int)$u['id'] . ", '" . addslashes(e($u['name'])) . "')"];
            }
          ?>
            <tr id="user-row-<?= (int)$u['id'] ?>" data-role="<?= e($roleLabel) ?>" data-status="<?= $statusKey ?>" data-user='<?= htmlspecialchars(json_encode($userPayload), ENT_QUOTES, 'UTF-8') ?>'>
              <td>
                <div style="display:flex;align-items:center;gap:10px;">
                  <div class="sidebar-avatar user-avatar-cell" style="width:32px;height:32px;font-size:12px;">
                    <?= strtoupper(substr($u['name'], 0, 1)) ?>
                  </div>
                  <div>
                    <div class="user-name-cell" style="font-weight:500;color:var(--ds-ink);"><?= e($u['name']) ?></div>
                    <div class="user-email-cell" style="font-size:12px;color:var(--ds-ink-muted);"><?= e($u['email']) ?></div>
                  </div>
                </div>
              </td>
              <td><span class="ds-pill user-role-cell"><?= e($roleLabel) ?></span></td>
              <td class="user-phone-cell" style="color:var(--ds-ink-2);"><?= e($u['phone'] ?: '—') ?></td>
              <td class="user-status-cell">
                <?php if ($statusKey === 'active'): ?>
                  <span class="ds-status is-success"><span class="ds-dot ds-dot-success"></span>Active</span>
                <?php else: ?>
                  <span class="ds-status"><span class="ds-dot ds-dot-muted"></span>Inactive</span>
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

<!-- Modal: Add Team Member -->
<div class="modal-backdrop" id="addUserModal">
  <div class="modal">
    <div class="modal-header">
      <h3 class="modal-title">Add team member</h3>
      <button type="button" class="modal-close" data-modal-close>&times;</button>
    </div>
    <form method="POST" action="users.php">
      <input type="hidden" name="action" value="add_user">
      <div class="modal-body">
        <div class="form-group">
          <label class="form-label">Full name</label>
          <input type="text" name="name" class="form-control" placeholder="Amina Bakari" required>
        </div>
        <div class="form-group">
          <label class="form-label">Email address</label>
          <input type="email" name="email" class="form-control" placeholder="officer@leulaevents.com" required>
        </div>
        <div class="form-grid-2">
          <div class="form-group">
            <label class="form-label">Role</label>
            <select name="role_id" class="form-control">
              <option value="3">Gate Officer</option>
              <option value="2">Event Director</option>
              <option value="1">Super Administrator</option>
            </select>
          </div>
          <div class="form-group">
            <label class="form-label">Phone</label>
            <input type="text" name="phone" class="form-control" placeholder="+255 712 000 000">
          </div>
        </div>
        <div class="form-group" style="margin-bottom:0;">
          <label class="form-label">Initial password</label>
          <input type="password" name="password" class="form-control" placeholder="Leave blank for password123">
        </div>
      </div>
      <div class="modal-footer">
        <button type="button" class="ds-btn" data-modal-close>Cancel</button>
        <button type="submit" class="ds-btn ds-btn-primary">Add member</button>
      </div>
    </form>
  </div>
</div>

<!-- Modal: Edit Team Member -->
<div class="modal-backdrop" id="editUserModal">
  <div class="modal">
    <div class="modal-header">
      <h3 class="modal-title">Edit team member</h3>
      <button type="button" class="modal-close" data-modal-close>&times;</button>
    </div>
    <form id="editUserForm" onsubmit="saveUserEdits(event)">
      <input type="hidden" id="edit_user_id">
      <div class="modal-body">
        <div id="editUserError" style="display:none;background:var(--ds-danger-soft);border:1px solid rgba(220,38,38,0.25);color:var(--ds-danger);padding:10px 12px;border-radius:8px;font-size:13px;margin-bottom:14px;"></div>

        <div class="form-group">
          <label class="form-label">Full name</label>
          <input type="text" id="edit_user_name" class="form-control" required minlength="2">
        </div>

        <div class="form-group">
          <label class="form-label">Email address</label>
          <input type="email" id="edit_user_email" class="form-control" required>
        </div>

        <div class="form-grid-2">
          <div class="form-group">
            <label class="form-label">Role</label>
            <select id="edit_user_role" class="form-control">
              <option value="3">Gate Officer</option>
              <option value="2">Event Director</option>
              <option value="1">Super Administrator</option>
            </select>
          </div>
          <div class="form-group">
            <label class="form-label">Status</label>
            <select id="edit_user_status" class="form-control">
              <option value="active">Active</option>
              <option value="inactive">Inactive</option>
            </select>
          </div>
        </div>

        <div class="form-group">
          <label class="form-label">Phone</label>
          <input type="text" id="edit_user_phone" class="form-control" placeholder="+255 712 000 000">
        </div>

        <div class="form-group" style="margin-bottom:0;">
          <label class="form-label">New password (optional)</label>
          <input type="password" id="edit_user_password" class="form-control" placeholder="Leave blank to keep current password" minlength="6">
        </div>
      </div>
      <div class="modal-footer">
        <button type="button" class="ds-btn" data-modal-close>Cancel</button>
        <button type="submit" class="ds-btn ds-btn-primary" id="saveUserEditBtn">Save changes</button>
      </div>
    </form>
  </div>
</div>

<script>
function openEditUserModal(userId) {
  const row = document.getElementById(`user-row-${userId}`);
  if (!row) return;
  let u = {};
  try { u = JSON.parse(row.getAttribute('data-user') || '{}'); } catch (e) {}

  document.getElementById('edit_user_id').value = userId;
  document.getElementById('edit_user_name').value = u.name || '';
  document.getElementById('edit_user_email').value = u.email || '';
  document.getElementById('edit_user_phone').value = u.phone || '';
  document.getElementById('edit_user_role').value = String(u.role_id || 3);
  document.getElementById('edit_user_status').value = u.status || 'active';
  document.getElementById('edit_user_password').value = '';

  // Primary Super Admin (#1) role & status are protected
  const isPrimary = (Number(userId) === 1);
  document.getElementById('edit_user_role').disabled = isPrimary;
  document.getElementById('edit_user_status').disabled = isPrimary;

  const errEl = document.getElementById('editUserError');
  if (errEl) { errEl.style.display = 'none'; errEl.textContent = ''; }

  const modal = document.getElementById('editUserModal');
  if (modal) { modal.classList.add('open'); document.body.style.overflow = 'hidden'; }
}

async function saveUserEdits(e) {
  e.preventDefault();
  const errEl = document.getElementById('editUserError');
  const saveBtn = document.getElementById('saveUserEditBtn');
  const userId = parseInt(document.getElementById('edit_user_id').value, 10);
  const name = document.getElementById('edit_user_name').value.trim();
  const email = document.getElementById('edit_user_email').value.trim();
  const phone = document.getElementById('edit_user_phone').value.trim();
  const roleId = parseInt(document.getElementById('edit_user_role').value, 10);
  const status = document.getElementById('edit_user_status').value;
  const password = document.getElementById('edit_user_password').value;

  const showErr = (msg) => {
    if (errEl) { errEl.textContent = msg; errEl.style.display = 'block'; }
  };

  if (name.length < 2) { showErr('Full name is required.'); return; }
  if (!/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(email)) { showErr('Please enter a valid email address.'); return; }
  if (password && password.length < 6) { showErr('New password must be at least 6 characters.'); return; }

  if (errEl) errEl.style.display = 'none';
  if (saveBtn) { saveBtn.disabled = true; saveBtn.textContent = 'Saving...'; }

  try {
    const res = await fetch('api/manage_users.php', {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({
        action: 'edit',
        user_id: userId,
        name,
        email,
        phone,
        role_id: roleId,
        status,
        password
      })
    });
    const data = await res.json();
    if (!data.success) {
      showErr(data.message || 'Failed to update team member.');
      return;
    }

    const updated = data.user;
    const row = document.getElementById(`user-row-${userId}`);
    if (row && updated) {
      row.setAttribute('data-user', JSON.stringify({
        id: updated.id,
        name: updated.name,
        email: updated.email,
        phone: updated.phone,
        role_id: updated.role_id,
        status: updated.status
      }));
      row.setAttribute('data-role', updated.role_label);
      row.setAttribute('data-status', updated.status);

      const av = row.querySelector('.user-avatar-cell');
      if (av) av.textContent = (updated.name || 'U').charAt(0).toUpperCase();
      const nm = row.querySelector('.user-name-cell');
      if (nm) nm.textContent = updated.name;
      const em = row.querySelector('.user-email-cell');
      if (em) em.textContent = updated.email;
      const ph = row.querySelector('.user-phone-cell');
      if (ph) ph.textContent = updated.phone || '—';
      const rl = row.querySelector('.user-role-cell');
      if (rl) rl.textContent = updated.role_label;
      const st = row.querySelector('.user-status-cell');
      if (st) {
        st.innerHTML = updated.status === 'active'
          ? '<span class="ds-status is-success"><span class="ds-dot ds-dot-success"></span>Active</span>'
          : '<span class="ds-status"><span class="ds-dot ds-dot-muted"></span>Inactive</span>';
      }

      const tbl = document.getElementById('teamTable');
      if (tbl && tbl._dsRefresh) tbl._dsRefresh();
    }

    const modal = document.getElementById('editUserModal');
    if (modal) { modal.classList.remove('open'); document.body.style.overflow = ''; }
    if (window.Toast) window.Toast.success(data.message || 'Team member updated.');
  } catch (err) {
    console.error('Edit user error:', err);
    showErr('Network error while saving changes.');
  } finally {
    if (saveBtn) { saveBtn.disabled = false; saveBtn.textContent = 'Save changes'; }
  }
}

async function confirmDeleteUser(userId, userName) {
  const result = await window.showConfirmDialog({
    title: 'Remove team member',
    subtitle: 'Revoke portal access',
    message: `Are you sure you want to remove <strong>${userName}</strong> from the team?`,
    confirmText: 'Remove',
    cancelText: 'Cancel',
    type: 'danger'
  });

  const confirmed = (result === true) || (result && result.confirmed);
  if (!confirmed) return;

  try {
    const res = await fetch('api/manage_users.php', {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({ action: 'delete', user_id: userId })
    });
    const data = await res.json();
    if (data.success) {
      const row = document.getElementById(`user-row-${userId}`);
      if (row) {
        row.remove();
        const tbl = document.getElementById('teamTable');
        if (tbl && tbl._dsRefresh) tbl._dsRefresh();
      }
      if (window.Toast) window.Toast.success(data.message || 'Team member removed.');
    } else {
      if (window.Toast) window.Toast.error(data.message || 'Failed to remove team member.');
    }
  } catch (err) {
    if (window.Toast) window.Toast.error('Network error while removing team member.');
  }
}
</script>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
