<?php
/**
 * Leula Events — Public Published Invitation Page
 * URL: invite.php?s=<slug>[&g=<guest_qr_token>]
 */
require_once __DIR__ . '/includes/invite_site_lib.php';
invite_ensure_tables();

$slug = trim((string)($_GET['s'] ?? ''));
$guestToken = trim((string)($_GET['g'] ?? ''));

$site = $slug !== '' ? db_fetch_one("SELECT * FROM invitation_sites WHERE slug = :s AND status = 'published' LIMIT 1", ['s' => $slug]) : null;
if (!$site) {
    http_response_code(404);
    ?><!DOCTYPE html>
    <html lang="en"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width,initial-scale=1.0"><title>Invitation Not Found &bull; <?= APP_NAME ?></title>
    <style>body{font-family:system-ui,sans-serif;background:#0B0B0E;color:#F4F4F5;display:flex;align-items:center;justify-content:center;min-height:100vh;margin:0;padding:24px;text-align:center}.card{max-width:420px;background:#14141B;border:1px solid #262632;border-radius:14px;padding:30px}h1{margin:0 0 8px;font-size:1.3rem}p{margin:0;color:#A1A1AA;font-size:0.9rem}</style>
    </head><body><div class="card"><h1>Invitation Not Found</h1><p>This invitation link is either invalid or has not been published yet.</p></div></body></html><?php
    exit;
}

$eventId = (int)$site['event_id'];
$event = invite_event_payload($eventId);
$templateId = $site['published_template_id'] ?: $site['template_id'] ?: 'jasmine_green';
$content = json_decode($site['published_content'] ?: $site['content'] ?: '{}', true) ?: [];
$guest = $guestToken !== '' ? invite_resolve_guest($eventId, $guestToken, '') : null;

$pageHeading = $content['sections']['basic']['eventTitle'] ?? ($event['title'] ?? 'Invitation');
$shareUrl = invite_public_url($slug, $guest ? $guest['qr_token'] : '');
$passUrl = $guest && !empty($guest['qr_token']) ? (APP_URL . '/pass.php?token=' . rawurlencode($guest['qr_token'])) : '';
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title><?= e($pageHeading) ?> &bull; <?= APP_NAME ?></title>
  <meta property="og:title" content="<?= e($pageHeading) ?>">
  <meta property="og:description" content="<?= e($content['sections']['basic']['message'] ?? 'You are warmly invited!') ?>">
  <meta property="og:url" content="<?= e($shareUrl) ?>">
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Allura&family=Bebas+Neue&family=Cinzel:wght@400;600;700&family=Cormorant+Garamond:ital,wght@0,400;0,500;0,600;1,400&family=DM+Serif+Display:ital@0;1&family=Great+Vibes&family=Inter:wght@300;400;500;600&family=Italiana&family=Jost:wght@300;400;500&family=Josefin+Sans:wght@300;400;600&family=Lato:wght@300;400;700&family=Libre+Baskerville:ital,wght@0,400;0,700;1,400&family=Marcellus&family=Montserrat:wght@300;400;500;600&family=Pinyon+Script&family=Playfair+Display:ital,wght@0,400;0,600;1,400&family=Poppins:wght@300;400;500;600&family=Raleway:wght@300;400;500;600&display=swap" rel="stylesheet">
  <link rel="stylesheet" href="assets/css/invite_templates.css?v=<?= time() ?>">
  <style>body{margin:0;background:#111116;min-height:100vh}</style>
</head>
<body>
<div id="inviteLiveMount"></div>
<script src="assets/js/qrcode.min.js"></script>
<script src="assets/js/invite_engine.js?v=<?= time() ?>"></script>
<script>
(function () {
  var cfg = <?= json_encode([
      'slug' => $slug,
      'templateId' => $templateId,
      'content' => $content,
      'guest' => $guest ? [
          'name' => $guest['full_name'],
          'token' => $guest['qr_token'],
          'ref' => $guest['reference_code'] ?? '',
          'category' => $guest['category_name'] ?? '',
          'permitted' => $guest['permitted_attendees']
      ] : null,
      'shareUrl' => $shareUrl,
      'passUrl' => $passUrl,
      'api' => 'api/invite_site.php',
  ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?>;
  var root = document.getElementById('inviteLiveMount');
  root.innerHTML = InviteEngine.render(cfg.content, cfg.templateId, {
    mode: 'live',
    guest: cfg.guest,
    shareUrl: cfg.shareUrl,
    passUrl: cfg.passUrl
  });
  InviteEngine.mount(root, {
    mode: 'live',
    content: cfg.content,
    slug: cfg.slug,
    guestToken: cfg.guest ? cfg.guest.token : '',
    api: cfg.api
  });
})();
</script>
</body>
</html>
