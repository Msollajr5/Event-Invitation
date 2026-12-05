<?php
$pageTitle = 'Events Registry';
$currentPage = 'events';
require_once __DIR__ . '/config/db.php';
require_role(2);

$user = auth_user();
$userId = (int)($user['id'] ?? 1);
$roleId = (int)($user['role_id'] ?? 2);

// Handle POST actions
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    $action = $_POST['action'];

    // 1. CREATE EVENT
    if ($action === 'create_event') {
        $title = trim($_POST['title'] ?? '');
        $startDate = trim($_POST['start_date'] ?? date('Y-m-d'));
        $endDate = trim($_POST['end_date'] ?? $startDate);
        $startTime = trim($_POST['start_time'] ?? '18:00');
        $endTime = trim($_POST['end_time'] ?? '23:30');
        $venue = trim($_POST['venue_name'] ?? 'Main Venue');
        $address = trim($_POST['venue_address'] ?? '');
        $capacity = (int)($_POST['guest_capacity'] ?? 500);
        $desc = trim($_POST['description'] ?? '');

        if (!empty($title)) {
            $slug = strtolower(trim(preg_replace('/[^A-Za-z0-9-]+/', '-', $title))) . '-' . rand(100, 999);
            $eventId = db_insert('events', [
                'created_by' => $userId,
                'title' => $title,
                'slug' => $slug,
                'description' => $desc,
                'start_date' => $startDate,
                'end_date' => $endDate,
                'start_time' => $startTime,
                'end_time' => $endTime,
                'venue_name' => $venue,
                'venue_address' => $address,
                'guest_capacity' => $capacity,
                'status' => 'published',
                'is_published' => 1
            ]);

            // Auto-create default entrance gates
            db_insert('gates', [
                'event_id' => $eventId,
                'name' => 'Main Gate Entrance',
                'code' => 'GATE-MAIN',
                'allowed_categories' => 'all'
            ]);
            db_insert('gates', [
                'event_id' => $eventId,
                'name' => 'VIP Priority Gate',
                'code' => 'GATE-VIP',
                'allowed_categories' => 'vvip,vip'
            ]);

            // Set as active event in session
            $_SESSION['active_event_id'] = $eventId;

            audit_log('EVENT_MANAGEMENT', 'EVENT_CREATED', "Event '{$title}' (ID: {$eventId}) created by {$user['name']}");
            flash_set('success', 'Event "' . $title . '" has been created and published successfully!');
            header('Location: events.php');
            exit;
        }
    }

    // 2. EDIT EVENT
    elseif ($action === 'edit_event') {
        $eventId = (int)($_POST['event_id'] ?? 0);
        if (!can_user_access_event($eventId)) {
            flash_set('danger', 'Unauthorized: You cannot edit this event.');
            header('Location: events.php');
            exit;
        }

        $title = trim($_POST['title'] ?? '');
        $startDate = trim($_POST['start_date'] ?? date('Y-m-d'));
        $endDate = trim($_POST['end_date'] ?? $startDate);
        $startTime = trim($_POST['start_time'] ?? '18:00');
        $endTime = trim($_POST['end_time'] ?? '23:30');
        $venue = trim($_POST['venue_name'] ?? '');
        $address = trim($_POST['venue_address'] ?? '');
        $capacity = (int)($_POST['guest_capacity'] ?? 500);
        $desc = trim($_POST['description'] ?? '');
        $status = in_array($_POST['status'] ?? '', ['published', 'draft', 'archived']) ? $_POST['status'] : 'published';

        if (!empty($title)) {
            db_update('events', [
                'title' => $title,
                'start_date' => $startDate,
                'end_date' => $endDate,
                'start_time' => $startTime,
                'end_time' => $endTime,
                'venue_name' => $venue,
                'venue_address' => $address,
                'guest_capacity' => $capacity,
                'description' => $desc,
                'status' => $status
            ], 'id = :id', ['id' => $eventId]);

            audit_log('EVENT_MANAGEMENT', 'EVENT_UPDATED', "Event #{$eventId} ('{$title}') updated by {$user['name']}");
            flash_set('success', "Event '{$title}' updated successfully.");
            header('Location: events.php');
            exit;
        }
    }

    // 3. ARCHIVE / RESTORE EVENT
    elseif ($action === 'toggle_archive') {
        $eventId = (int)($_POST['event_id'] ?? 0);
        if (!can_user_access_event($eventId)) {
            flash_set('danger', 'Unauthorized action.');
            header('Location: events.php');
            exit;
        }

        $ev = db_fetch_one("SELECT id, title, status FROM events WHERE id = ?", [$eventId]);
        if ($ev) {
            $newStatus = ($ev['status'] === 'archived') ? 'published' : 'archived';
            db_update('events', ['status' => $newStatus], 'id = :id', ['id' => $eventId]);
            audit_log('EVENT_MANAGEMENT', 'EVENT_STATUS_CHANGED', "Event #{$eventId} status changed to '{$newStatus}' by {$user['name']}");
            flash_set('success', "Event '{$ev['title']}' has been " . ($newStatus === 'archived' ? 'archived' : 'restored to active status') . ".");
        }
        header('Location: events.php');
        exit;
    }

    // 4. DELETE EVENT (Soft delete with audit trail)
    elseif ($action === 'delete_event') {
        $eventId = (int)($_POST['event_id'] ?? 0);
        if (!can_user_access_event($eventId)) {
            flash_set('danger', 'Unauthorized action.');
            header('Location: events.php');
            exit;
        }

        $ev = db_fetch_one("SELECT id, title FROM events WHERE id = ?", [$eventId]);
        if ($ev) {
            try {
                db_update('events', [
                    'deleted_at' => date('Y-m-d H:i:s'),
                    'status' => 'archived'
                ], 'id = :id', ['id' => $eventId]);
            } catch (Throwable $t) {
                // If deleted_at doesn't exist on sqlite
                db_query("DELETE FROM events WHERE id = ?", [$eventId]);
            }

            audit_log('EVENT_MANAGEMENT', 'EVENT_DELETED', "Event #{$eventId} ('{$ev['title']}') was safely archived/deleted by {$user['name']}");
            flash_set('success', "Event '{$ev['title']}' has been deleted and archived.");
            
            // Switch active event in session if deleted
            if (isset($_SESSION['active_event_id']) && (int)$_SESSION['active_event_id'] === $eventId) {
                unset($_SESSION['active_event_id']);
            }
        }
        header('Location: events.php');
        exit;
    }
}

// Fetch Scoped Events List (Admin sees all, Director only sees created_by)
$whereClause = "WHERE e.deleted_at IS NULL";
$params = [];

if ($roleId === 2) {
    $whereClause .= " AND e.created_by = :uid";
    $params['uid'] = $userId;
}

try {
    $events = db_fetch_all("
        SELECT e.*,
               (SELECT COUNT(*) FROM guests WHERE event_id = e.id) as guest_count,
               (SELECT COUNT(*) FROM check_ins WHERE event_id = e.id) as checkin_count,
               (SELECT COUNT(*) FROM gates WHERE event_id = e.id) as gate_count
        FROM events e
        {$whereClause}
        ORDER BY e.start_date DESC
    ", $params);
} catch (Throwable $t) {
    // Fallback if deleted_at column missing
    $fallbackWhere = ($roleId === 2) ? "WHERE e.created_by = :uid" : "";
    $events = db_fetch_all("
        SELECT e.*,
               (SELECT COUNT(*) FROM guests WHERE event_id = e.id) as guest_count,
               (SELECT COUNT(*) FROM check_ins WHERE event_id = e.id) as checkin_count,
               (SELECT COUNT(*) FROM gates WHERE event_id = e.id) as gate_count
        FROM events e
        {$fallbackWhere}
        ORDER BY e.start_date DESC
    ", $params);
}

require_once __DIR__ . '/includes/header.php';
?>

<!-- Page Header -->
<div class="ds-header">
  <div>
    <h1 class="ds-title">Events</h1>
    <p class="ds-subtitle">Manage events, schedules and venues</p>
  </div>
  <div class="ds-header-actions">
    <button type="button" class="ds-btn ds-btn-primary" data-modal-open="createEventModal">
      <?= svgIcon('plus', 15) ?> New event
    </button>
  </div>
</div>

<!-- Single Glass Card: Toolbar + Table -->
<div class="ds-table-card">
  <?= ui_filter_bar([
    'table' => '#eventsTable',
    'searchPlaceholder' => 'Search events by title, venue, or date...',
    'unitSingular' => 'event',
    'unitPlural' => 'events',
    'totalCount' => count($events),
    'filters' => [
      [
        'key' => 'status',
        'label' => 'Status',
        'options' => [
          ['value' => 'published', 'label' => 'Published'],
          ['value' => 'draft', 'label' => 'Draft'],
          ['value' => 'archived', 'label' => 'Archived']
        ]
      ]
    ]
  ]) ?>

  <div class="ds-table-wrap">
    <table class="ds-table" id="eventsTable" data-page-size="15">
      <thead>
        <tr>
          <th data-sort>Event</th>
          <th data-sort>Date</th>
          <th data-sort>Venue</th>
          <th data-sort>Guests</th>
          <th data-sort>Status</th>
          <th style="text-align:right;width:64px;"></th>
        </tr>
      </thead>
      <tbody>
        <?php if (empty($events)): ?>
          <tr class="empty-row"><td colspan="6"><?= ui_empty_state('No events created yet.', 'New event', null, 'data-modal-open="createEventModal"') ?></td></tr>
        <?php else: ?>
          <?php foreach ($events as $evt):
            $statusKey = ($evt['status'] === 'archived') ? 'archived' : (($evt['status'] === 'draft') ? 'draft' : 'published');
            $evtJson = htmlspecialchars(json_encode($evt), ENT_QUOTES, 'UTF-8');
            $safeTitle = htmlspecialchars(addslashes($evt['title']), ENT_QUOTES, 'UTF-8');
          ?>
            <tr id="event-row-<?= (int)$evt['id'] ?>" data-status="<?= $statusKey ?>">
              <td>
                <a href="dashboard.php?event_id=<?= (int)$evt['id'] ?>" style="font-weight:500;color:var(--ds-ink);">
                  <?= e($evt['title']) ?>
                </a>
                <div style="font-size:12px;color:var(--ds-ink-muted);">Capacity: <?= number_format($evt['guest_capacity']) ?></div>
              </td>
              <td data-sort-val="<?= e($evt['start_date']) ?>" style="white-space:nowrap;">
                <div><?= date('M d, Y', strtotime($evt['start_date'])) ?></div>
                <div style="font-size:12px;color:var(--ds-ink-muted);"><?= e($evt['start_time']) ?></div>
              </td>
              <td>
                <div><?= e($evt['venue_name']) ?></div>
                <div style="font-size:12px;color:var(--ds-ink-muted);"><?= e($evt['venue_address']) ?></div>
              </td>
              <td data-sort-val="<?= (int)$evt['guest_count'] ?>">
                <div style="font-weight:500;"><?= number_format($evt['guest_count']) ?> invited</div>
                <div style="font-size:12px;color:var(--ds-ink-muted);"><?= (int)$evt['checkin_count'] ?> checked in</div>
              </td>
              <td>
                <?php if ($statusKey === 'published'): ?>
                  <span class="ds-status is-success"><span class="ds-dot ds-dot-success"></span>Published</span>
                <?php elseif ($statusKey === 'draft'): ?>
                  <span class="ds-status"><span class="ds-dot ds-dot-muted"></span>Draft</span>
                <?php else: ?>
                  <span class="ds-status"><span class="ds-dot ds-dot-muted"></span>Archived</span>
                <?php endif; ?>
              </td>
              <td style="text-align:right;">
                <?= ui_row_menu([
                  ['label' => 'Edit', 'onclick' => "openEditEventModal({$evtJson})"],
                  ['label' => 'Manage guests', 'href' => 'guests.php?event_id=' . (int)$evt['id']],
                  ['label' => 'Card designer', 'href' => 'invitation_studio.php?event_id=' . (int)$evt['id']],
                  ['label' => 'Open scanner', 'href' => 'scanner.php?event_id=' . (int)$evt['id']],
                  ['label' => 'Delete', 'danger' => true, 'onclick' => "confirmDeleteEvent(" . (int)$evt['id'] . ", '{$safeTitle}', " . (int)$evt['guest_count'] . ")"]
                ]) ?>
              </td>
            </tr>
          <?php endforeach; ?>
        <?php endif; ?>
      </tbody>
    </table>
  </div>
</div>

<!-- Modal: Create new event -->
<div class="modal-backdrop" id="createEventModal" role="dialog" aria-modal="true" aria-labelledby="createEventModalTitle">
  <div class="modal">
    <div class="modal-header">
      <h3 class="modal-title" id="createEventModalTitle">Create new event</h3>
      <button type="button" class="modal-close" data-modal-close aria-label="Close modal">&times;</button>
    </div>
    <form method="POST" action="events.php" id="createEventForm" novalidate>
      <input type="hidden" name="action" value="create_event">
      <div class="modal-body">
        <div class="form-group">
          <label class="form-label" for="create_title">Event title<span class="ds-req" aria-hidden="true">*</span></label>
          <input type="text" id="create_title" name="title" class="form-control" placeholder="Annual Fintech Gala &amp; Awards 2026" required>
          <div class="ds-field-error" data-error-for="create_title">Please enter an event title.</div>
        </div>

        <div class="form-grid-2">
          <div class="form-group">
            <label class="form-label" for="create_start_date">Start date<span class="ds-req" aria-hidden="true">*</span></label>
            <input type="date" id="create_start_date" name="start_date" class="form-control" value="<?= date('Y-m-d', strtotime('+7 days')) ?>" required>
            <div class="ds-field-error" data-error-for="create_start_date">Please select a start date.</div>
          </div>
          <div class="form-group">
            <label class="form-label" for="create_end_date">End date</label>
            <input type="date" id="create_end_date" name="end_date" class="form-control" value="<?= date('Y-m-d', strtotime('+7 days')) ?>">
          </div>
        </div>

        <div class="form-grid-2">
          <div class="form-group">
            <label class="form-label" for="create_start_time">Start time</label>
            <input type="time" id="create_start_time" name="start_time" class="form-control" value="18:00" required>
          </div>
          <div class="form-group">
            <label class="form-label" for="create_end_time">End time</label>
            <input type="time" id="create_end_time" name="end_time" class="form-control" value="23:30">
          </div>
        </div>

        <div class="form-grid-2">
          <div class="form-group">
            <label class="form-label" for="create_venue_name">Venue name<span class="ds-req" aria-hidden="true">*</span></label>
            <input type="text" id="create_venue_name" name="venue_name" class="form-control" placeholder="Serena Grand Ballroom" required>
            <div class="ds-field-error" data-error-for="create_venue_name">Please enter a venue name.</div>
          </div>
          <div class="form-group">
            <label class="form-label" for="create_guest_capacity">Guest capacity</label>
            <input type="number" id="create_guest_capacity" name="guest_capacity" class="form-control" value="500" min="1" required>
            <div class="ds-field-error" data-error-for="create_guest_capacity">Please enter a valid capacity (at least 1).</div>
          </div>
        </div>

        <div class="form-group">
          <label class="form-label" for="create_venue_address">Venue address</label>
          <input type="text" id="create_venue_address" name="venue_address" class="form-control" placeholder="Ohio Street, City Centre, Dar es Salaam">
        </div>

        <div class="form-group">
          <label class="form-label" for="create_description">Description</label>
          <textarea id="create_description" name="description" class="form-control" rows="3" placeholder="Dress code, arrival instructions, or protocol guidelines"></textarea>
        </div>
      </div>
      <div class="modal-footer">
        <button type="button" class="ds-btn" data-modal-close>Cancel</button>
        <button type="submit" class="ds-btn ds-btn-primary"><?= svgIcon('check', 16) ?> Create &amp; publish event</button>
      </div>
    </form>
  </div>
</div>

<!-- Modal: Edit event -->
<div class="modal-backdrop" id="editEventModal" role="dialog" aria-modal="true" aria-labelledby="editEventModalTitle">
  <div class="modal">
    <div class="modal-header">
      <h3 class="modal-title" id="editEventModalTitle">Edit event</h3>
      <button type="button" class="modal-close" data-modal-close aria-label="Close modal">&times;</button>
    </div>
    <form method="POST" action="events.php" id="editEventForm" novalidate>
      <input type="hidden" name="action" value="edit_event">
      <input type="hidden" name="event_id" id="edit_event_id">

      <div class="modal-body">
        <div class="form-group">
          <label class="form-label" for="edit_title">Event title<span class="ds-req" aria-hidden="true">*</span></label>
          <input type="text" name="title" id="edit_title" class="form-control" required>
          <div class="ds-field-error" data-error-for="edit_title">Please enter an event title.</div>
        </div>

        <div class="form-grid-2">
          <div class="form-group">
            <label class="form-label" for="edit_start_date">Start date<span class="ds-req" aria-hidden="true">*</span></label>
            <input type="date" name="start_date" id="edit_start_date" class="form-control" required>
            <div class="ds-field-error" data-error-for="edit_start_date">Please select a start date.</div>
          </div>
          <div class="form-group">
            <label class="form-label" for="edit_end_date">End date</label>
            <input type="date" name="end_date" id="edit_end_date" class="form-control">
          </div>
        </div>

        <div class="form-grid-2">
          <div class="form-group">
            <label class="form-label" for="edit_start_time">Start time</label>
            <input type="time" name="start_time" id="edit_start_time" class="form-control" required>
          </div>
          <div class="form-group">
            <label class="form-label" for="edit_end_time">End time</label>
            <input type="time" name="end_time" id="edit_end_time" class="form-control">
          </div>
        </div>

        <div class="form-grid-2">
          <div class="form-group">
            <label class="form-label" for="edit_venue_name">Venue name<span class="ds-req" aria-hidden="true">*</span></label>
            <input type="text" name="venue_name" id="edit_venue_name" class="form-control" required>
            <div class="ds-field-error" data-error-for="edit_venue_name">Please enter a venue name.</div>
          </div>
          <div class="form-group">
            <label class="form-label" for="edit_guest_capacity">Guest capacity</label>
            <input type="number" name="guest_capacity" id="edit_guest_capacity" class="form-control" min="1" required>
            <div class="ds-field-error" data-error-for="edit_guest_capacity">Please enter a valid capacity (at least 1).</div>
          </div>
        </div>

        <div class="form-group">
          <label class="form-label" for="edit_venue_address">Venue address</label>
          <input type="text" name="venue_address" id="edit_venue_address" class="form-control">
        </div>

        <div class="form-group">
          <label class="form-label" for="edit_status">Status</label>
          <select name="status" id="edit_status" class="form-control">
            <option value="published">Published</option>
            <option value="draft">Draft</option>
            <option value="archived">Archived</option>
          </select>
        </div>

        <div class="form-group">
          <label class="form-label" for="edit_description">Description</label>
          <textarea name="description" id="edit_description" class="form-control" rows="3"></textarea>
        </div>
      </div>
      <div class="modal-footer">
        <button type="button" class="ds-btn" data-modal-close>Cancel</button>
        <button type="submit" class="ds-btn ds-btn-primary"><?= svgIcon('check', 16) ?> Save changes</button>
      </div>
    </form>
  </div>
</div>

<!-- Hidden Form for Delete Action -->
<form id="deleteEventForm" method="POST" action="events.php" style="display:none;">
  <input type="hidden" name="action" value="delete_event">
  <input type="hidden" name="event_id" id="delete_event_id">
</form>

<script>
function wireEventFormValidation(formId) {
  const form = document.getElementById(formId);
  if (!form) return;
  const fields = Array.from(form.querySelectorAll('input[required], select[required], textarea[required]'));

  function checkField(field) {
    const errEl = form.querySelector(`[data-error-for="${field.id}"]`);
    let valid = true;
    const val = (field.value || '').trim();
    if (!val) valid = false;
    else if (field.type === 'number' && Number(val) < 1) valid = false;
    field.classList.toggle('is-invalid', !valid);
    if (errEl) errEl.classList.toggle('is-visible', !valid);
    return valid;
  }

  fields.forEach((f) => {
    f.addEventListener('input', () => checkField(f));
    f.addEventListener('change', () => checkField(f));
  });

  form.addEventListener('submit', (e) => {
    let firstBad = null;
    fields.forEach((f) => {
      if (!checkField(f) && !firstBad) firstBad = f;
    });
    if (firstBad) {
      e.preventDefault();
      firstBad.focus();
    }
  });
}

document.addEventListener('DOMContentLoaded', () => {
  wireEventFormValidation('createEventForm');
  wireEventFormValidation('editEventForm');
});

function openEditEventModal(evt) {
  document.getElementById('edit_event_id').value = evt.id;
  document.getElementById('edit_title').value = evt.title || '';
  document.getElementById('edit_start_date').value = evt.start_date || '';
  document.getElementById('edit_end_date').value = evt.end_date || evt.start_date || '';
  document.getElementById('edit_start_time').value = evt.start_time || '18:00';
  document.getElementById('edit_end_time').value = evt.end_time || '23:30';
  document.getElementById('edit_venue_name').value = evt.venue_name || '';
  document.getElementById('edit_guest_capacity').value = evt.guest_capacity || 500;
  document.getElementById('edit_venue_address').value = evt.venue_address || '';
  document.getElementById('edit_status').value = evt.status || 'published';
  document.getElementById('edit_description').value = evt.description || '';

  const form = document.getElementById('editEventForm');
  if (form) {
    form.querySelectorAll('.is-invalid').forEach((el) => el.classList.remove('is-invalid'));
    form.querySelectorAll('.ds-field-error.is-visible').forEach((el) => el.classList.remove('is-visible'));
  }

  const modal = document.getElementById('editEventModal');
  if (modal) {
    if (typeof window.openPortalModal === 'function') window.openPortalModal(modal);
    else { modal.classList.add('open'); document.body.style.overflow = 'hidden'; }
  }
}

async function confirmDeleteEvent(eventId, eventTitle, guestCount) {
  const result = await window.showConfirmDialog({
    title: 'Delete Event?',
    subtitle: 'Permanent Deletion',
    message: `Are you sure you want to delete <strong>${eventTitle}</strong>?<br><br>
              <div style="background:rgba(220,38,38,0.08);padding:10px 14px;border-radius:8px;border-left:3px solid #DC2626;font-size:0.84rem;color:var(--text-secondary);text-align:left;">
                <strong>Warning:</strong> This event currently has <strong>${guestCount}</strong> registered guests. Deleting it will permanently remove its guests, passes, check-ins, and saved card design.
              </div>`,
    confirmText: 'Delete Event',
    cancelText: 'Cancel',
    type: 'danger'
  });

  const confirmed = (result === true) || (result && result.confirmed);
  if (!confirmed) return;

  try {
    const res = await fetch('api/manage_events.php', {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({ action: 'delete', event_id: eventId })
    });
    const data = await res.json();
    if (data.success) {
      const row = document.getElementById(`event-row-${eventId}`);
      if (row) {
        row.style.transition = 'opacity 0.2s ease';
        row.style.opacity = '0';
        setTimeout(() => {
          row.remove();
          const tbody = document.querySelector('#eventsTable tbody');
          if (tbody && tbody.querySelectorAll('tr:not(.empty-row)').length === 0) {
            tbody.innerHTML = '<tr class="empty-row"><td colspan="7">No events registered yet. Click "Create New Event" to get started.</td></tr>';
          }
        }, 200);
      }
      if (window.Toast) window.Toast.success(data.message || 'Event deleted.');
    } else {
      if (window.Toast) window.Toast.error(data.message || 'Failed to delete event.');
    }
  } catch (err) {
    console.error('Delete event error:', err);
    if (window.Toast) window.Toast.error('Network error while deleting event.');
  }
}
</script>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
