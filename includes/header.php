<?php
// Layout Header — Leula Events Management Portal (Frosted Glass Light & Dark)
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/ui_components.php';

$user = auth_user();
$roleId = (int)($user['role_id'] ?? 3);
$flash = flash_get();
$currentPage = $currentPage ?? basename($_SERVER['PHP_SELF'], '.php');
$userEvents = get_user_events();
$activeEventId = get_active_event_id();
$activeEvent = get_active_event();

// Flat, clean sidebar items (no section headers, no LIVE badge, Sign out at bottom)
$allNavItems = [
    ['key' => 'dashboard',         'title' => 'Overview',      'url' => 'dashboard.php',         'icon' => 'dashboard',    'min_role' => 2],
    ['key' => 'events',            'title' => 'Events',        'url' => 'events.php',            'icon' => 'calendar',     'min_role' => 2],
    ['key' => 'guests',            'title' => 'Guests',        'url' => 'guests.php',            'icon' => 'users',        'min_role' => 2],
    ['key' => 'invitation_studio', 'title' => 'Card designer', 'url' => 'invitation_studio.php', 'icon' => 'palette',      'min_role' => 2],
    ['key' => 'invitations',       'title' => 'Passes',        'url' => 'invitations.php',       'icon' => 'ticket',       'min_role' => 2],
    ['key' => 'distribution',      'title' => 'WhatsApp',      'url' => 'distribution.php',      'icon' => 'send',         'min_role' => 2],
    ['key' => 'scanner',           'title' => 'Scanner',       'url' => 'scanner.php',           'icon' => 'qr',           'min_role' => 3],
    ['key' => 'attendance',        'title' => 'Attendance',    'url' => 'attendance.php',        'icon' => 'check-circle', 'min_role' => 3],
    ['key' => 'reports',           'title' => 'Reports',       'url' => 'reports.php',           'icon' => 'chart',        'min_role' => 2],
    ['key' => 'users',             'title' => 'Team',          'url' => 'users.php',             'icon' => 'shield',       'min_role' => 1],
    ['key' => 'settings',          'title' => 'Settings',      'url' => 'settings.php',          'icon' => 'settings',     'min_role' => 1],
];

$navItems = array_values(array_filter($allNavItems, static fn($item) => $roleId <= $item['min_role']));
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
  <title><?= e($pageTitle ?? 'Overview') ?> &middot; <?= APP_NAME ?></title>
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
  <link rel="stylesheet" href="assets/css/portal.css?v=<?= time() ?>">
  <link rel="stylesheet" href="assets/css/design_system.css?v=<?= time() ?>">
  <link rel="stylesheet" href="assets/css/notifications.css?v=<?= time() ?>">
  <script src="assets/js/ui_kit.js?v=<?= time() ?>"></script>
  <script src="assets/js/notifications.js?v=<?= time() ?>"></script>
</head>
<body>
<!-- Ambient Fixed Blurred Blobs Layer -->
<div class="ds-bg-blobs" aria-hidden="true">
  <div class="ds-blob ds-blob-1"></div>
  <div class="ds-blob ds-blob-2"></div>
  <div class="ds-blob ds-blob-3"></div>
</div>

<div class="portal-wrapper">
<div class="sidebar-overlay" id="sidebarOverlay"></div>

<aside class="sidebar" id="sidebar" aria-label="Sidebar">
  <div class="sidebar-logo">
    <a href="<?= ($roleId === 3) ? 'scanner.php' : 'dashboard.php' ?>" class="sidebar-logo-link">
      <div class="sidebar-logo-badge">
        <?= svgIcon('qr', 17) ?>
      </div>
      <span class="sidebar-logo-title">Leula Events</span>
    </a>
    <button type="button" class="ds-sidebar-collapse" id="sidebarCollapseBtn" title="Collapse sidebar" aria-label="Collapse sidebar" aria-expanded="true">
      <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><polyline points="15 18 9 12 15 6"/></svg>
    </button>
  </div>

  <nav class="sidebar-nav" aria-label="Primary navigation">
    <?php foreach ($navItems as $item):
      $isActive = ($currentPage === $item['key'] || ($item['key'] === 'events' && $currentPage === 'event-detail'));
    ?>
      <div class="nav-item">
        <a href="<?= e($item['url']) ?>" class="nav-link <?= $isActive ? 'active' : '' ?>" title="<?= e($item['title']) ?>" aria-label="<?= e($item['title']) ?>" data-rail-tip="<?= e($item['title']) ?>">
          <?= svgIcon($item['icon'], 17) ?>
          <span><?= e($item['title']) ?></span>
        </a>
      </div>
    <?php endforeach; ?>
  </nav>

  <div class="sidebar-footer">
    <a href="logout.php" id="globalLogoutBtn" class="sidebar-signout" title="Sign out" aria-label="Sign out" data-rail-tip="Sign out">
      <?= svgIcon('logout', 17) ?>
      <span>Sign out</span>
    </a>
  </div>
</aside>

<!-- Single Floating Theme Toggle (top-right on all screen sizes) -->
<button type="button" class="ds-theme-toggle ds-floating-theme" data-ds-theme-toggle title="Switch to dark mode" aria-label="Switch to dark mode" aria-pressed="false">
  <svg class="ds-ico-sun" width="19" height="19" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="4"/><path d="M12 2v2M12 20v2M4.9 4.9l1.4 1.4M17.7 17.7l1.4 1.4M2 12h2M20 12h2M4.9 19.1l1.4-1.4M17.7 6.3l1.4-1.4"/></svg>
  <svg class="ds-ico-moon" width="19" height="19" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M20 14.5A8 8 0 019.5 4 8 8 0 1020 14.5z"/></svg>
</button>

<div class="main-content">
  <button type="button" class="ds-mobile-menu-btn" id="sidebarToggle" aria-label="Open navigation menu" aria-expanded="false">
    <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><line x1="3" y1="6" x2="21" y2="6"/><line x1="3" y1="12" x2="21" y2="12"/><line x1="3" y1="18" x2="21" y2="18"/></svg>
  </button>

  <script>
    document.addEventListener('DOMContentLoaded', function() {
      var logoutBtn = document.getElementById('globalLogoutBtn');
      if (logoutBtn) {
        logoutBtn.addEventListener('click', function(e) {
          e.preventDefault();
          if (typeof showConfirmDialog === 'function') {
            showConfirmDialog({
              title: 'Sign out',
              subtitle: 'End your current session',
              message: 'Are you sure you want to sign out of Leula Events?',
              confirmText: 'Sign out',
              cancelText: 'Cancel',
              type: 'warning'
            }).then(function(confirmed) {
              if (confirmed === true || (confirmed && confirmed.confirmed)) {
                window.location.href = 'logout.php';
              }
            });
          } else {
            window.location.href = 'logout.php';
          }
        });
      }
    });
  </script>

  <div class="page-content">
    <?php if ($flash): ?>
      <script>
        document.addEventListener('DOMContentLoaded', function() {
          if (window.Toast) {
            window.Toast.<?= ($flash['type'] === 'danger' || $flash['type'] === 'error') ? 'error' : (($flash['type'] === 'warning') ? 'warning' : 'success') ?>(<?= json_encode($flash['message']) ?>);
          }
        });
      </script>
    <?php endif; ?>
