<?php
$pageTitle = 'Invitation Studio & Template Library';
$currentPage = 'invitation_studio';
require_once __DIR__ . '/includes/invite_site_lib.php';
require_role(2);
invite_ensure_tables();

$userEvents = get_user_events();
$selectedEventId = (int)($_GET['event_id'] ?? get_active_event_id() ?? 0);
if ($selectedEventId > 0) {
    require_event_access($selectedEventId);
} elseif (!empty($userEvents)) {
    $selectedEventId = (int)$userEvents[0]['id'];
}
$initialView = (($_GET['view'] ?? '') === 'editor') ? 'editor' : 'gallery';
$csrf = invite_csrf_token();

require_once __DIR__ . '/includes/header.php';
?>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Allura&family=Bebas+Neue&family=Cinzel:wght@400;600;700&family=Cormorant+Garamond:ital,wght@0,400;0,500;0,600;1,400&family=DM+Serif+Display:ital@0;1&family=Great+Vibes&family=Inter:wght@300;400;500;600&family=Italiana&family=Jost:wght@300;400;500&family=Josefin+Sans:wght@300;400;600&family=Lato:wght@300;400;700&family=Libre+Baskerville:ital,wght@0,400;0,700;1,400&family=Marcellus&family=Montserrat:wght@300;400;500;600&family=Pinyon+Script&family=Playfair+Display:ital,wght@0,400;0,600;1,400&family=Poppins:wght@300;400;500;600&family=Raleway:wght@300;400;500;600&display=swap" rel="stylesheet">
<link rel="stylesheet" href="assets/css/invite_templates.css?v=<?= time() ?>">
<link rel="stylesheet" href="assets/css/invite_studio.css?v=<?= time() ?>">

<div id="isShell" class="is-shell mode-split">
  <!-- Studio Topbar -->
  <div class="is-topbar">
    <div class="is-brand">
      <div class="is-brand-badge">L</div>
      <div>
        <h1>Leula Invitation Studio</h1>
        <small>Premium Template Library &amp; Interactive Invitation Editor</small>
      </div>
    </div>

    <div class="is-top-controls">
      <select id="isEventSelect" class="is-select" title="Select Event">
        <?php foreach ($userEvents as $ev): ?>
          <option value="<?= (int)$ev['id'] ?>" <?= ((int)$ev['id'] === $selectedEventId) ? 'selected' : '' ?>>
            <?= e($ev['title']) ?>
          </option>
        <?php endforeach; ?>
      </select>

      <select id="isGuestSelect" class="is-select" title="Preview Personalized Guest">
        <option value="">General invitation</option>
      </select>

      <select id="isLangSelect" class="is-select" title="Template Language" style="max-width:130px;">
        <option value="en">English</option>
        <option value="sw">Kiswahili</option>
      </select>

      <button type="button" id="isBtnViewGallery" class="is-btn">Templates</button>
      <button type="button" id="isBtnViewEditor" class="is-btn">Editor</button>
      <button type="button" id="isBtnViewUpload" class="is-btn">📤 Upload Card</button>

      <span id="isSaveStatus" class="is-save-pill">Ready</span>
      <button type="button" id="isSaveBtn" class="is-btn is-btn-accent">Save for Digital Pass</button>
      <a id="isPublicLinkBtn" class="is-btn is-btn-brand" href="#" target="_blank" rel="noopener" style="display:none;">Open Digital Pass ↗</a>
    </div>
  </div>

  <!-- 1. TEMPLATE GALLERY -->
  <section id="isGallerySection" class="is-gallery-wrap">
    <div class="is-filter-bar">
      <input type="search" id="isTplSearch" class="is-input is-search" placeholder="Search templates by name, occasion, or style…">
      <select id="isStyleFilter" class="is-select" style="max-width:200px;"></select>
    </div>
    <div id="isCatPills" class="is-cat-pills"></div>
    <div id="isTplGrid" class="is-tpl-grid"></div>
  </section>

  <!-- 2. THREE-PART EDITOR WORKSPACE -->
  <section id="isEditorSection" class="is-workspace" style="display:none;">
    <div id="isEditorPane" class="is-editor-pane"></div>
    <div class="is-preview-pane">
      <div id="isPreviewStage" class="is-preview-stage"></div>
    </div>
  </section>

  <!-- 3. BOTTOM EDITING CONTROLS -->
  <div id="isBottomBar" class="is-bottom-bar" style="display:none;">
    <div class="is-seg">
      <button type="button" data-edit-mode="edit">Edit</button>
      <button type="button" data-edit-mode="split" class="is-active">Split</button>
      <button type="button" data-edit-mode="preview">Preview</button>
    </div>
    <label style="display:inline-flex;align-items:center;gap:8px;font-size:0.76rem;color:#A1A1AA;">
      Zoom <input type="range" id="isZoomRange" min="65" max="125" value="100" style="width:96px;accent-color:#E11D74;">
      <span id="isZoomVal">100%</span>
    </label>
    <button type="button" id="isFullPreviewBtn" class="is-btn is-btn-sm">Full-Screen Preview</button>
  </div>
</div>

<!-- Full-Screen Template / Live Preview Modal -->
<div id="isPreviewModal" class="is-modal" onclick="if(event.target===this) document.getElementById('isPreviewModalClose').click()">
  <div class="is-modal-box">
    <div class="is-modal-head">
      <strong id="isPreviewModalTitle" style="font-size:0.9rem;color:#FAFAFA;">Template Preview</strong>
      <div style="display:flex;gap:8px;">
        <button type="button" id="isPreviewModalUse" class="is-btn is-btn-sm is-btn-accent">Customize This Template</button>
        <button type="button" id="isPreviewModalClose" class="is-btn is-btn-sm">Close ✕</button>
      </div>
    </div>
    <div id="isPreviewModalBody" class="is-modal-body"></div>
  </div>
</div>

<script>
window.INVITE_STUDIO_BOOT = <?= json_encode([
    'eventId' => $selectedEventId,
    'initialView' => $initialView,
    'csrf' => $csrf,
    'apiUrl' => 'api/invite_site.php',
    'appUrl' => APP_URL,
], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?>;
</script>
<script src="assets/js/qrcode.min.js"></script>
<script src="assets/js/invite_engine.js?v=<?= time() ?>"></script>
<script src="assets/js/invite_studio.js?v=<?= time() ?>"></script>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
