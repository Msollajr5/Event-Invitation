<?php
require_once __DIR__ . '/config/db.php';

$token = trim($_GET['token'] ?? 'DEMO-TOKEN-VIP-REG-01');

// Fetch pass and guest information
$pass = db_fetch_one("
    SELECT qt.*, i.id as invitation_id, i.reference_code, i.is_checked_in,
           g.id as guest_id, g.full_name as guest_name, g.permitted_attendees,
           gc.name as category_name, gc.color as category_color,
           e.id as event_id, e.title as event_title, e.start_date, e.start_time, e.end_time,
           e.venue_name, e.venue_address, e.google_maps_link, e.description
    FROM qr_tokens qt
    JOIN invitations i ON qt.invitation_id = i.id
    JOIN guests g ON i.guest_id = g.id
    LEFT JOIN guest_categories gc ON g.guest_category_id = gc.id
    JOIN events e ON i.event_id = e.id
    WHERE qt.token = :tok OR i.reference_code = :tok2
    LIMIT 1
", ['tok' => $token, 'tok2' => $token]);

// Handle iCalendar (.ics) download
if (isset($_GET['download']) && $_GET['download'] === 'ics' && $pass) {
    while (ob_get_level() > 0) {
        ob_end_clean();
    }
    $icsEsc = static function (?string $v): string {
        $s = str_replace('\\', '\\\\', (string)$v);
        $s = str_replace(["\r\n", "\r", "\n"], '\\n', $s);
        $s = str_replace([',', ';'], ['\\,', '\\;'], $s);
        return $s;
    };
    $startDateStr = trim((string)($pass['start_date'] ?? date('Y-m-d')));
    $endDateStr = trim((string)($pass['end_date'] ?? '')) ?: $startDateStr;
    $startTimeStr = trim((string)($pass['start_time'] ?? '18:00')) ?: '18:00';
    $endTimeStr = trim((string)($pass['end_time'] ?? '23:30')) ?: '23:30';
    $dtStart = date('Ymd\THis', strtotime($startDateStr . ' ' . $startTimeStr));
    $dtEnd = date('Ymd\THis', strtotime($endDateStr . ' ' . $endTimeStr));
    $passLink = rtrim(APP_URL, '/') . '/pass.php?token=' . rawurlencode((string)$pass['token']);

    header('Content-Type: text/calendar; charset=utf-8');
    header('Content-Disposition: attachment; filename="invitation.ics"');
    header('Cache-Control: no-store, no-cache, must-revalidate');
    echo "BEGIN:VCALENDAR\r\nVERSION:2.0\r\nPRODID:-//Leula Events//Digital Pass//EN\r\n";
    echo "BEGIN:VEVENT\r\n";
    echo "UID:" . preg_replace('/[^A-Za-z0-9._\-]/', '', (string)$pass['reference_code']) . "@leulaevents.com\r\n";
    echo "DTSTAMP:" . gmdate('Ymd\THis\Z') . "\r\n";
    echo "DTSTART:{$dtStart}\r\n";
    echo "DTEND:{$dtEnd}\r\n";
    echo "SUMMARY:" . $icsEsc($pass['event_title'] ?? 'Event Invitation') . "\r\n";
    echo "LOCATION:" . $icsEsc(trim(($pass['venue_name'] ?? '') . (!empty($pass['venue_address']) ? ', ' . $pass['venue_address'] : ''))) . "\r\n";
    echo "DESCRIPTION:" . $icsEsc("Digital entry pass for " . ($pass['guest_name'] ?? 'Guest') . ": " . $passLink) . "\r\n";
    echo "END:VEVENT\r\n";
    echo "END:VCALENDAR\r\n";
    exit;
}

// Check if this event has a saved Invitation Studio template (invitation_sites)
if ($pass) {
    try {
        $studioSite = db_fetch_one("SELECT * FROM invitation_sites WHERE event_id = :eid ORDER BY updated_at DESC, id DESC LIMIT 1", ['eid' => $pass['event_id']]);
    } catch (Throwable $t) {
        $studioSite = null;
    }
    if ($studioSite && !empty($studioSite['template_id'])) {
        $studioTplId = $studioSite['template_id'];
        $studioRawJson = !empty($studioSite['content']) ? $studioSite['content'] : ($studioSite['published_content'] ?? '{}');
        $studioContent = json_decode($studioRawJson ?: '{}', true) ?: [];
        $passQrUrl = APP_URL . '/pass.php?token=' . rawurlencode($pass['token'] ?: $pass['reference_code']);
        $pageTitleStr = $studioContent['sections']['basic']['eventTitle'] ?? ($pass['event_title'] ?? 'Digital Pass');
        ?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title><?= e($pageTitleStr) ?> &bull; <?= e($pass['guest_name']) ?></title>
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Allura&family=Bebas+Neue&family=Cinzel:wght@400;600;700&family=Cormorant+Garamond:ital,wght@0,400;0,500;0,600;1,400&family=DM+Serif+Display:ital@0;1&family=Great+Vibes&family=Inter:wght@300;400;500;600&family=Italiana&family=Jost:wght@300;400;500&family=Josefin+Sans:wght@300;400;600&family=Lato:wght@300;400;700&family=Libre+Baskerville:ital,wght@0,400;0,700;1,400&family=Marcellus&family=Montserrat:wght@300;400;500;600&family=Pinyon+Script&family=Playfair+Display:ital,wght@0,400;0,600;1,400&family=Poppins:wght@300;400;500;600&family=Raleway:wght@300;400;500;600&display=swap" rel="stylesheet">
  <link rel="stylesheet" href="assets/css/invite_templates.css?v=<?= time() ?>">
  <style>
    body { margin: 0; background: #111116; min-height: 100vh; font-family: 'Inter', system-ui, sans-serif; }
    .pass-action-bar { max-width: 680px; margin: 0 auto; padding: 12px 16px; display: flex; justify-content: space-between; align-items: center; gap: 10px; flex-wrap: wrap; }
    .pass-action-btn { display: inline-flex; align-items: center; gap: 6px; padding: 8px 14px; border-radius: 999px; border: 1px solid #2E2E3A; background: #1A1A22; color: #F4F4F5; font-size: 0.78rem; font-weight: 600; text-decoration: none; cursor: pointer; }
    .pass-action-btn:hover { background: #272733; }
    @media print { .pass-action-bar, .ie-music, .ie-envelope { display: none !important; } body { background: #FFFFFF; } }
  </style>
</head>
<body>
  <div class="pass-action-bar">
    <span style="color:#A1A1AA;font-size:0.78rem;">Digital Pass &bull; <strong style="color:#F4F4F5;"><?= e($pass['reference_code']) ?></strong></span>
    <div style="display:flex;gap:8px;flex-wrap:wrap;">
      <a class="pass-action-btn" href="pass.php?token=<?= urlencode($token) ?>&download=ics">📅 Add to Calendar</a>
      <button type="button" class="pass-action-btn" onclick="window.print()">🖨️ Print / Save PDF</button>
    </div>
  </div>
  <div id="studioDigitalPassMount"></div>
  <script src="assets/js/qrcode.min.js"></script>
  <script src="assets/js/invite_engine.js?v=<?= time() ?>"></script>
  <script>
  (function () {
    var cfg = <?= json_encode([
        'templateId' => $studioTplId,
        'content' => $studioContent,
        'guest' => [
            'name' => $pass['guest_name'],
            'token' => $pass['token'] ?: $pass['reference_code'],
            'ref' => $pass['reference_code'],
            'category' => $pass['category_name'] ?: 'Guest',
            'permitted' => (int)($pass['permitted_attendees'] ?? 1)
        ],
        'passUrl' => $passQrUrl,
        'slug' => $studioSite['slug'] ?? '',
    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?>;
    var root = document.getElementById('studioDigitalPassMount');
    root.innerHTML = InviteEngine.render(cfg.content, cfg.templateId, {
      mode: 'live',
      guest: cfg.guest,
      passUrl: cfg.passUrl
    });
    InviteEngine.mount(root, {
      mode: 'live',
      content: cfg.content,
      slug: cfg.slug,
      guestToken: cfg.guest.token,
      api: 'api/invite_site.php'
    });
  })();
  </script>
</body>
</html>
        <?php
        exit;
    }
}

// Fetch event-specific custom design from Canva Studio if saved
$designConfig = [];
$savedDesignRow = null;
if ($pass) {
    try {
        $savedDesignRow = db_fetch_one("SELECT id, canvas_data, canva_bg_data, canva_bg_mime FROM invitation_designs WHERE event_id = :eid ORDER BY id DESC LIMIT 1", ['eid' => $pass['event_id']]);
    } catch (Throwable $t) {
        try {
            $savedDesignRow = db_fetch_one("SELECT id, canvas_data FROM invitation_designs WHERE event_id = :eid ORDER BY id DESC LIMIT 1", ['eid' => $pass['event_id']]);
        } catch (Throwable $t2) {
            $savedDesignRow = null;
        }
    }
    if ($savedDesignRow && !empty($savedDesignRow['canvas_data'])) {
        $designConfig = json_decode($savedDesignRow['canvas_data'], true) ?: [];
    }
}

// Canva Cloned Card Mode Configuration
$cardMode = $designConfig['cardMode'] ?? 'canva';

// Resolve canvaBgData: check the BLOB column first, then fall back to JSON (legacy)
$canvaBgData = null;
if ($savedDesignRow && !empty($savedDesignRow['canva_bg_data'])) {
    $rawBlob = is_resource($savedDesignRow['canva_bg_data'])
        ? stream_get_contents($savedDesignRow['canva_bg_data'])
        : $savedDesignRow['canva_bg_data'];
    $mime = $savedDesignRow['canva_bg_mime'] ?: 'image/png';
    $canvaBgData = 'data:' . $mime . ';base64,' . base64_encode($rawBlob);
} elseif (!empty($designConfig['canvaBgData']) && $designConfig['canvaBgData'] !== '__STORED_IN_DB__') {
    $canvaBgData = $designConfig['canvaBgData'];
}
$qrXPercent = (float)($designConfig['qrXPercent'] ?? 50.0);
$qrYPercent = (float)($designConfig['qrYPercent'] ?? 78.0);
$qrSizePercent = (float)($designConfig['qrSizePercent'] ?? 28.0);
$qrRotation = (int)($designConfig['qrRotation'] ?? 0);
$qrPadding = (int)($designConfig['qrPadding'] ?? 10);
$qrRadius = (int)($designConfig['qrRadius'] ?? 18);
$qrBadgeStyle = $designConfig['qrBadgeStyle'] ?? 'badge-glass';
$canvaQrDark = $designConfig['canvaQrDark'] ?? '#09090B';
$canvaQrLight = $designConfig['canvaQrLight'] ?? '#FFFFFF';
$qrBgTransparent = !empty($designConfig['qrBgTransparent']);
$badgeTextColor = $designConfig['badgeTextColor'] ?? ($qrBadgeStyle === 'badge-dark' ? '#FFFFFF' : '#09090B');
$showAttendee = ($designConfig['showAttendee'] ?? true) !== false;
$showRef = ($designConfig['showRef'] ?? true) !== false;
$showTier = ($designConfig['showTier'] ?? true) !== false;

// Studio Mode Configuration
$fontFamily = $designConfig['fontFamily'] ?? "'Sora', sans-serif";
$headerColor1 = $designConfig['headerColor1'] ?? '#FF7A00';
$headerColor2 = $designConfig['headerColor2'] ?? '#E96800';
$headingColor = $designConfig['headingColor'] ?? '#FFFFFF';
$bodyBg = $designConfig['bodyBg'] ?? '#FFFFFF';
$textColor = $designConfig['textColor'] ?? '#09090B';
$accentColor = $designConfig['accentColor'] ?? '#FF7A00';
$borderColor = $designConfig['borderColor'] ?? null;
$borderFrame = $designConfig['borderFrame'] ?? 'none';
$seal = $designConfig['seal'] ?? 'ribbon';
$texture = $designConfig['texture'] ?? 'none';
$qrDark = $designConfig['qrDark'] ?? '#09090B';
$logoData = $designConfig['logoData'] ?? null;
$orientation = $designConfig['orientation'] ?? 'portrait';
$badgeText = !empty($designConfig['badge']) ? $designConfig['badge'] : (!empty($pass['category_name']) ? strtoupper($pass['category_name']) . ' PASS' : 'VIP DELEGATE PASS');
$quoteText = $designConfig['quote'] ?? 'Honored to request the pleasure of your company';
$footerNote = $designConfig['footer'] ?? 'Black Tie Required • Non-Transferable Digital QR Ticket';

// Cover Photo 6-Layout & Transparent Section Background Configuration
$coverImgData = $designConfig['coverImgData'] ?? null;
$coverLayout = $designConfig['coverLayout'] ?? 'top';
$coverHeight = (int)($designConfig['coverHeight'] ?? 190);
$coverPositionY = (int)($designConfig['coverPositionY'] ?? 50);
$coverPositionX = (int)($designConfig['coverPositionX'] ?? 50);
$coverScale = (int)($designConfig['coverScale'] ?? 100);
$coverOverlay = (int)($designConfig['coverOverlay'] ?? 0);
$coverOverlayColor = $designConfig['coverOverlayColor'] ?? '#000000';
$coverCropFit = $designConfig['coverCropFit'] ?? 'cover';
$coverBrightness = (int)($designConfig['coverBrightness'] ?? 100);
$coverContrast = (int)($designConfig['coverContrast'] ?? 100);
$coverOpacity = (int)($designConfig['coverOpacity'] ?? 100);
$coverTextContrast = $designConfig['coverTextContrast'] ?? 'none';
$coverTextShadow = $designConfig['coverTextShadow'] ?? 'none';
$coverTextOutline = $designConfig['coverTextOutline'] ?? 'none';
$coverTextColor = $designConfig['coverTextColor'] ?? '';
$sectionBackgrounds = is_array($designConfig['sectionBackgrounds'] ?? null) ? $designConfig['sectionBackgrounds'] : [];
$coverHalfSide = $designConfig['coverHalfSide'] ?? 'left';
$coverHalfRatio = (int)($designConfig['coverHalfRatio'] ?? 50);
$coverCustomX = (float)($designConfig['coverCustomX'] ?? 50);
$coverCustomY = (float)($designConfig['coverCustomY'] ?? 35);
$coverCustomW = (int)($designConfig['coverCustomW'] ?? 240);
$coverCustomH = (int)($designConfig['coverCustomH'] ?? 180);
$coverCustomRotation = (int)($designConfig['coverCustomRotation'] ?? 0);
$headerStyle = $designConfig['headerStyle'] ?? 'unified';
$showArtwork = !isset($designConfig['showArtwork']) || !empty($designConfig['showArtwork']);
$artworkOpacity = (int)($designConfig['artworkOpacity'] ?? 100);
$decorativeArtwork = $designConfig['decorativeArtwork'] ?? '';
$sampleCouple = $designConfig['sampleCouple'] ?? '';
$scriptFont = $designConfig['scriptFont'] ?? "'Great Vibes', cursive";
$templateId = $designConfig['template'] ?? '';
$textAlign = $designConfig['textAlign'] ?? 'center';
$photoLayers = is_array($designConfig['photoLayers'] ?? null) ? $designConfig['photoLayers'] : [];
$decorativeObjects = is_array($designConfig['decorativeObjects'] ?? null) ? $designConfig['decorativeObjects'] : [];
$visibleFields = is_array($designConfig['visibleFields'] ?? null) ? $designConfig['visibleFields'] : [];
$showDressCode = ($designConfig['showDressCode'] ?? true) !== false && (($visibleFields['dressCode'] ?? true) !== false);
$dressCode = $designConfig['dressCode'] ?? 'Black Tie Optional';
$dressCodeNote = $designConfig['dressCodeNote'] ?? '';
$dressCodeStyle = $designConfig['dressCodeStyle'] ?? 'luxury_serif';
$dressCodeIcon = $designConfig['dressCodeIcon'] ?? 'tuxedo';
$dressCodeColor = $designConfig['dressCodeColor'] ?? $accentColor;
$hostNames = $designConfig['hostNames'] ?? '';
$celebrantName = $designConfig['celebrantName'] ?? '';
$guestOfHonour = $designConfig['guestOfHonour'] ?? '';
$contactInfo = $designConfig['contactInfo'] ?? '';
$additionalInstructions = $designConfig['additionalInstructions'] ?? '';
$eventWebsite = $designConfig['eventWebsite'] ?? '';
$socialMedia = $designConfig['socialMedia'] ?? '';
$guestCatLabel = !empty($pass['category_name']) ? strtoupper($pass['category_name']) : ($designConfig['guestCategory'] ?? 'VIP');
$showQrCategoryLabel = ($designConfig['showQrCategoryLabel'] ?? true) !== false;
$customSections = is_array($designConfig['customSections'] ?? null) ? $designConfig['customSections'] : [];
$contentPadding = is_array($designConfig['contentPadding'] ?? null) ? $designConfig['contentPadding'] : ['top' => 28, 'right' => 24, 'bottom' => 20, 'left' => 24];
$layoutMode = $designConfig['layoutMode'] ?? 'auto';
$padTop = max(14, (int)($contentPadding['top'] ?? 28));
$padRight = max(18, (int)($contentPadding['right'] ?? 24));
$padBottom = max(14, (int)($contentPadding['bottom'] ?? 20));
$padLeft = max(18, (int)($contentPadding['left'] ?? 24));

// Check if dark surface
$isDark = false;
if (str_starts_with($bodyBg, '#') && strlen($bodyBg) === 7) {
    $rgb = hexdec(substr($bodyBg, 1));
    $r = ($rgb >> 16) & 0xff;
    $g = ($rgb >> 8) & 0xff;
    $b = $rgb & 0xff;
    $luma = 0.2126 * $r + 0.7152 * $g + 0.0722 * $b;
    $isDark = ($luma < 90);
}
?>
<!DOCTYPE html>
<html lang="en" data-theme="light">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title><?= $pass ? htmlspecialchars($pass['event_title']) : 'Digital Pass' ?> &bull; <?= APP_NAME ?></title>
  
  <!-- Luxury Typography Fonts Collection -->
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Alex+Brush&family=Allura&family=Bebas+Neue&family=Cinzel:wght@500;600;700;800;900&family=Cormorant+Garamond:ital,wght@0,400;0,600;0,700;1,400;1,600&family=DM+Serif+Display:ital@0;1&family=Great+Vibes&family=Inter:wght@400;500;600;700;800&family=Lato:ital,wght@0,400;0,700;1,400&family=Libre+Baskerville:ital,wght@0,400;0,700;1,400&family=Marcellus&family=Montserrat:wght@400;500;600;700;800;900&family=Outfit:wght@400;600;700;800&family=Parisienne&family=Playfair+Display:ital,wght@0,500;0,600;0,700;0,900;1,400;1,600&family=Plus+Jakarta+Sans:wght@500;600;700;800&family=Poppins:wght@400;500;600;700&family=Sora:wght@600;700;800&family=Space+Grotesk:wght@500;700&family=Tangerine:wght@700&display=swap" rel="stylesheet">
  
  <link rel="stylesheet" href="assets/css/portal.css?v=<?= time() ?>">
  <script src="assets/js/luxe_art.js?v=<?= time() ?>"></script>
  <script src="assets/js/templates_library.js?v=<?= time() ?>"></script>
  <link rel="stylesheet" href="assets/css/notifications.css?v=<?= time() ?>">
  <script src="assets/js/notifications.js?v=<?= time() ?>"></script>
  <script src="assets/js/qrcode.min.js"></script>
  <script src="https://cdn.jsdelivr.net/npm/html2canvas@1.4.1/dist/html2canvas.min.js"></script>

  <style>
    body {
      background: #F0F2F5;
      min-height: 100vh;
      display: flex;
      align-items: center;
      justify-content: center;
      padding: 30px 16px;
      font-family: 'Inter', sans-serif;
    }

    .pass-container {
      width: 100%;
      max-width: <?= $orientation === 'landscape' ? '640px' : '430px' ?>;
      margin: 0 auto;
    }

    /* ============================================================
       CANVA CLONED CARD STYLES
       ============================================================ */
    .canva-pass-card {
      position: relative;
      width: 100%;
      border-radius: 26px;
      overflow: hidden;
      box-shadow: 0 25px 60px rgba(0,0,0,0.25);
      background: #FFFFFF;
      margin-bottom: 20px;
      user-select: none;
    }

    .canva-pass-img {
      width: 100%;
      height: auto;
      display: block;
      border-radius: 26px;
    }

    /* Floating QR Badge Content on Canva Card */
    .canva-qr-badge-content {
      position: absolute;
      z-index: 10;
      display: flex;
      flex-direction: column;
      align-items: center;
      justify-content: center;
      user-select: none;
      box-sizing: border-box;
      transform-origin: center center;
    }

    /* Badge Aesthetics */
    .badge-glass {
      background: rgba(255, 255, 255, 0.85);
      backdrop-filter: blur(16px);
      -webkit-backdrop-filter: blur(16px);
      border: 1.5px solid rgba(255, 255, 255, 0.9);
      box-shadow: 0 12px 36px rgba(0, 0, 0, 0.22), 0 0 0 1px rgba(255, 122, 0, 0.2);
    }
    .badge-white {
      background: #FFFFFF;
      border: 1.5px solid rgba(0, 0, 0, 0.08);
      box-shadow: 0 12px 34px rgba(0, 0, 0, 0.25);
    }
    .badge-dark {
      background: rgba(15, 23, 42, 0.9);
      backdrop-filter: blur(16px);
      -webkit-backdrop-filter: blur(16px);
      border: 1.5px solid rgba(255, 255, 255, 0.2);
      box-shadow: 0 12px 36px rgba(0, 0, 0, 0.4);
      color: #FFFFFF;
    }
    .badge-dark .badge-text-primary {
      color: #FFFFFF !important;
    }
    .badge-dark .badge-text-secondary {
      color: rgba(255, 255, 255, 0.75) !important;
    }
    .badge-transparent {
      background: transparent !important;
      border: none !important;
      box-shadow: none !important;
      padding: 2px !important;
    }

    /* ============================================================
       STUDIO TEMPLATE STYLES
       ============================================================ */
    .digital-pass-card-custom {
      background: <?= $bodyBg ?>;
      border-radius: 28px;
      overflow: hidden;
      box-shadow: 0 25px 60px rgba(0,0,0,0.18);
      position: relative;
      margin-bottom: 20px;
      <?= $orientation === 'landscape' ? 'display:grid; grid-template-columns: 1.15fr 1fr;' : '' ?>
    }

    .frame-gold-single {
      border: 2px solid #D4AF37 !important;
      box-shadow: 0 25px 60px rgba(212,175,55,0.22) !important;
    }
    .frame-gold-double {
      border: 3px double #D4AF37 !important;
      outline: 1.5px solid #D4AF37;
      outline-offset: -6px;
    }
    .frame-glass-glow {
      border: 2px solid <?= $accentColor ?> !important;
      box-shadow: 0 0 35px <?= $accentColor ?>44 !important;
    }
    .frame-deco-corners {
      border: 2px solid #C28945 !important;
    }

    .texture-overlay {
      position: absolute;
      top: 0; left: 0; width: 100%; height: 100%;
      pointer-events: none;
      z-index: 1;
      background-size: cover;
      background-position: center;
    }
    .texture-dots {
      background-image: radial-gradient(rgba(0,0,0,0.07) 1.5px, transparent 1.5px);
      background-size: 16px 16px;
    }
    .texture-glow {
      background-image: radial-gradient(circle at 50% 50%, <?= $accentColor ?>22 0%, transparent 70%);
    }
    .texture-marble {
      background-image: radial-gradient(circle at 10% 20%, rgba(212,175,55,0.08) 0%, transparent 40%),
                        radial-gradient(circle at 90% 80%, rgba(255,122,0,0.08) 0%, transparent 40%);
    }
    .texture-stardust {
      background-image: radial-gradient(circle at 30% 30%, rgba(255,215,0,0.15) 1px, transparent 1px),
                        radial-gradient(circle at 70% 60%, rgba(255,215,0,0.12) 1.5px, transparent 1.5px);
      background-size: 32px 32px;
    }

    .digital-pass-header-custom {
      background: linear-gradient(135deg, <?= $headerColor1 ?>, <?= $headerColor2 ?>);
      color: #FFFFFF;
      padding: 30px 24px;
      text-align: center;
      position: relative;
      z-index: 2;
      <?= $orientation === 'landscape' ? 'display:flex; flex-direction:column; justify-content:center;' : '' ?>
    }

    .badge-pill-custom {
      display: inline-block;
      padding: 4px 14px;
      background: transparent;
      border: 1px solid rgba(255,255,255,0.35);
      border-radius: 99px;
      font-size: 0.72rem;
      font-weight: 800;
      letter-spacing: 1.2px;
      text-transform: uppercase;
      margin-bottom: 12px;
      color: #FFFFFF;
    }

    .event-title-custom {
      font-size: 1.45rem;
      font-weight: 800;
      line-height: 1.25;
      margin: 0 0 6px;
      color: #FFFFFF;
      font-family: <?= $fontFamily ?>;
    }

    .digital-pass-body-custom {
      padding: 24px 24px;
      text-align: center;
      position: relative;
      z-index: 2;
      color: <?= $textColor ?>;
    }

    .guest-name-custom {
      font-size: 1.45rem;
      font-weight: 800;
      color: <?= $textColor ?>;
      margin: 2px 0 12px;
      line-height: 1.2;
      font-family: <?= $fontFamily ?>;
    }

    .seal-pill-custom {
      display: inline-flex;
      align-items: center;
      gap: 5px;
      padding: 3px 10px;
      background: transparent;
      color: <?= $accentColor ?>;
      border: 1px solid <?= $accentColor ?>55;
      border-radius: 99px;
      font-size: 0.7rem;
      font-weight: 700;
      letter-spacing: 0.5px;
      text-transform: uppercase;
    }

    .qr-frame-custom {
      display: inline-block;
      padding: 10px;
      background: #FFFFFF;
      border-radius: 18px;
      border: 1.5px solid rgba(0,0,0,0.08);
      box-shadow: 0 6px 18px rgba(0,0,0,0.06);
      margin-bottom: 10px;
    }

    .meta-box-custom {
      background: transparent;
      border-top: 1px solid <?= $isDark ? 'rgba(255,255,255,0.14)' : 'rgba(0,0,0,0.08)' ?>;
      border-bottom: 1px solid <?= $isDark ? 'rgba(255,255,255,0.14)' : 'rgba(0,0,0,0.08)' ?>;
      border-radius: 10px;
      padding: 10px 14px;
      text-align: left;
      font-size: 0.82rem;
      margin-bottom: 14px;
      color: <?= $textColor ?>;
    }

    /* 6-Option Cover Photo Layout Styles for Public Pass */
    .card-cover-full-wrap {
      position: absolute;
      left: 0;
      right: 0;
      width: 100%;
      height: 100%;
      border-radius: inherit;
      overflow: hidden;
      z-index: 0;
      pointer-events: none;
    }

    /* When Cover Photo is active, keep all content section backgrounds transparent by default */
    .cover-layout-full .digital-pass-header-custom,
    .card-cover-full-active .digital-pass-header-custom {
      background: transparent !important;
      background-image: none !important;
      box-shadow: none !important;
    }
    .cover-layout-full .digital-pass-body-custom,
    .card-cover-full-active .digital-pass-body-custom {
      background: transparent !important;
      background-image: none !important;
    }
    .card-cover-full-img {
      width: 100%;
      height: 100%;
      object-fit: cover;
      display: block;
    }
    .card-cover-full-overlay {
      position: absolute;
      inset: 0;
      width: 100%;
      height: 100%;
    }
    .full-cover-shadow .guest-name-custom,
    .full-cover-shadow .event-title-custom,
    .full-cover-shadow #cardQuoteText,
    .full-cover-shadow #cardFooterNote {
      text-shadow: 0 2px 8px rgba(0,0,0,0.75), 0 1px 3px rgba(0,0,0,0.55);
    }

    .card-cover-bottom-wrap {
      position: relative;
      width: 100%;
      overflow: hidden;
      margin-top: 12px;
      border-radius: 16px;
      box-shadow: 0 4px 18px rgba(0, 0, 0, 0.15);
    }
    .card-cover-bottom-img {
      width: 100%;
      height: 100%;
      object-fit: cover;
      display: block;
    }

    .artboard-half-split {
      display: flex !important;
      flex-direction: row !important;
      overflow: hidden;
    }
    .artboard-half-split.split-side-right {
      flex-direction: row-reverse !important;
    }
    .artboard-half-split.split-vertical {
      flex-direction: column !important;
    }
    .artboard-half-split.split-vertical.split-side-bottom {
      flex-direction: column-reverse !important;
    }

    .card-cover-custom-wrap {
      position: absolute;
      z-index: 10;
      user-select: none;
      pointer-events: none;
    }
    .custom-cover-frame {
      position: relative;
      width: 100%;
      height: 100%;
      border-radius: 14px;
      overflow: hidden;
      box-shadow: 0 8px 30px rgba(0, 0, 0, 0.28);
      border: 2px solid rgba(255, 255, 255, 0.4);
    }
    .card-cover-custom-img {
      width: 100%;
      height: 100%;
      object-fit: cover;
      display: block;
    }
  </style>
</head>
<body>

<div class="pass-container">
  <?php if (!$pass): ?>
    <div class="card" style="padding:48px 24px;text-align:center;">
      <div style="width:64px;height:64px;border-radius:50%;background:rgba(220,38,38,0.12);color:#DC2626;display:flex;align-items:center;justify-content:center;margin:0 auto 16px;">
        <?= svgIcon('alert', 32) ?>
      </div>
      <h2 style="font-weight:800;color:var(--text-primary);margin-bottom:6px;">Invalid Pass Token</h2>
      <p style="color:var(--text-secondary);font-size:0.9rem;margin-bottom:20px;">
        The requested digital invitation ticket was not found in the registry.
      </p>
      <a href="index.php" class="btn btn-secondary">Return to Home</a>
    </div>
  <?php else: ?>
    <!-- Language Switcher & Portal Topbar -->
    <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:14px;padding:0 4px;">
      <a href="index.php" style="display:inline-flex;align-items:center;gap:6px;font-size:0.84rem;font-weight:700;color:var(--text-secondary);text-decoration:none;">
        <?= svgIcon('ticket', 15) ?> <span><?= APP_NAME ?></span>
      </a>
      <div style="display:inline-flex;background:#FFFFFF;border:1px solid rgba(0,0,0,0.1);border-radius:20px;padding:3px;box-shadow:0 2px 8px rgba(0,0,0,0.06);">
        <button type="button" id="langBtnEn" onclick="setLanguage('en')" style="border:none;border-radius:16px;padding:4px 12px;font-size:0.75rem;font-weight:700;cursor:pointer;background:#FF7A00;color:#FFFFFF;transition:all 0.2s ease;">
          English
        </button>
        <button type="button" id="langBtnSw" onclick="setLanguage('sw')" style="border:none;border-radius:16px;padding:4px 12px;font-size:0.75rem;font-weight:700;cursor:pointer;background:transparent;color:#4B5563;transition:all 0.2s ease;">
          Kiswahili
        </button>
      </div>
    </div>
    
    <!-- PASS CARD DISPLAY -->
    <?php if ($cardMode === 'canva' && !empty($canvaBgData)): ?>
      <?php
        $imgEd = is_array($designConfig['cardImageEdit'] ?? null) ? $designConfig['cardImageEdit'] : [];
        $imgFit = ($imgEd['fit'] ?? 'cover') === 'contain' ? 'contain' : 'cover';
        $imgZoom = max(100, min(200, (float)($imgEd['zoom'] ?? 100))) / 100;
        $imgPosX = max(0, min(100, (float)($imgEd['posX'] ?? 50)));
        $imgPosY = max(0, min(100, (float)($imgEd['posY'] ?? 50)));
        $imgBright = (float)($imgEd['brightness'] ?? 100);
        $imgContrast = (float)($imgEd['contrast'] ?? 100);
        $imgSat = (float)($imgEd['saturate'] ?? 100);
        $imgSepia = (float)($imgEd['sepia'] ?? 0);
        $imgBlur = (float)($imgEd['blur'] ?? 0);
        $tintColor = $imgEd['tintColor'] ?? '#000000';
        $tintOpacity = max(0, min(100, (float)($imgEd['tintOpacity'] ?? 0))) / 100;
        $isFixedFitPass = ($imgFit === 'contain' || $imgZoom > 1.0);
        $imgFilterCss = "brightness({$imgBright}%) contrast({$imgContrast}%) saturate({$imgSat}%) sepia({$imgSepia}%) blur({$imgBlur}px)";
        $imgTransformCss = $imgZoom != 1.0 ? "transform:scale({$imgZoom});transform-origin:{$imgPosX}% {$imgPosY}%;" : "";
        $cardOverlays = is_array($designConfig['cardOverlays'] ?? null) ? $designConfig['cardOverlays'] : [];
      ?>
      <!-- ========================================== -->
      <!-- VIEW 1: UPLOADED CARD WITH SMART QR & OVERLAYS -->
      <!-- ========================================== -->
      <div id="targetPassCard" class="canva-pass-card" style="<?= $isFixedFitPass ? ($orientation === 'landscape' ? 'height:400px;' : 'height:640px;') : '' ?>">
        <!-- Uploaded Card Image -->
        <img src="<?= htmlspecialchars($canvaBgData) ?>" alt="<?= htmlspecialchars($pass['event_title']) ?>" class="canva-pass-img" style="object-fit:<?= $imgFit ?>;object-position:<?= $imgPosX ?>% <?= $imgPosY ?>%;filter:<?= $imgFilterCss ?>;<?= $imgTransformCss ?><?= $isFixedFitPass ? 'height:100%;' : '' ?>">

        <?php if ($tintOpacity > 0): ?>
          <div style="position:absolute;inset:0;pointer-events:none;z-index:2;background:<?= htmlspecialchars($tintColor) ?>;opacity:<?= number_format($tintOpacity, 2) ?>;"></div>
        <?php endif; ?>

        <?php foreach ($cardOverlays as $ov):
          $ovX = (float)($ov['x'] ?? 50);
          $ovY = (float)($ov['y'] ?? 20);
          $ovW = (float)($ov['w'] ?? 60);
          $ovRot = (float)($ov['rotation'] ?? 0);
          $ovFont = $ov['fontFamily'] ?? "'Playfair Display', serif";
          $ovSize = (int)($ov['fontSize'] ?? 16);
          $ovColor = $ov['color'] ?? '#111827';
          $ovBgOp = max(0, min(100, (float)($ov['bgOpacity'] ?? 0))) / 100;
          $ovBgHex = ltrim($ov['bgColor'] ?? '#FFFFFF', '#');
          $ovR = hexdec(substr($ovBgHex, 0, 2) ?: 'FF');
          $ovG = hexdec(substr($ovBgHex, 2, 2) ?: 'FF');
          $ovB = hexdec(substr($ovBgHex, 4, 2) ?: 'FF');
          $ovBgCss = $ovBgOp > 0 ? "rgba({$ovR},{$ovG},{$ovB}," . number_format($ovBgOp, 2) . ")" : "transparent";
          $ovWeight = !empty($ov['bold']) ? '800' : '500';
          $ovStyle = !empty($ov['italic']) ? 'italic' : 'normal';
          $ovAlign = $ov['textAlign'] ?? 'center';
          $ovRad = (int)($ov['borderRadius'] ?? 8);
        ?>
          <div style="position:absolute;z-index:12;left:<?= $ovX ?>%;top:<?= $ovY ?>%;width:<?= $ovW ?>%;transform:translate(-50%,-50%) rotate(<?= $ovRot ?>deg);font-family:<?= htmlspecialchars($ovFont) ?>;font-size:<?= $ovSize ?>px;color:<?= htmlspecialchars($ovColor) ?>;background:<?= $ovBgCss ?>;font-weight:<?= $ovWeight ?>;font-style:<?= $ovStyle ?>;text-align:<?= htmlspecialchars($ovAlign) ?>;border-radius:<?= $ovRad ?>px;padding:<?= ($ov['type'] ?? 'text') === 'pill' ? '5px 12px' : '6px 12px' ?>;box-sizing:border-box;word-break:break-word;<?= ($ov['type'] ?? 'text') === 'pill' ? 'letter-spacing:0.8px;' : '' ?>">
            <?= htmlspecialchars($ov['text'] ?? '') ?>
          </div>
        <?php endforeach; ?>

        <!-- Positioned QR Code Overlay Badge -->
        <div class="canva-qr-badge-content <?= htmlspecialchars($qrBadgeStyle) ?>" style="
          left: <?= $qrXPercent ?>%;
          top: <?= $qrYPercent ?>%;
          transform: translate(-50%, -50%) rotate(<?= $qrRotation ?>deg);
          padding: <?= $qrPadding ?>px;
          border-radius: <?= $qrRadius ?>px;
        ">
          <?php if ($showTier): ?>
            <div class="badge badge-primary" style="font-size:0.68rem;padding:2px 8px;margin-bottom:6px;background:<?= $accentColor ?>;color:#FFFFFF;border:none;">
              <?= htmlspecialchars($badgeText) ?>
            </div>
          <?php endif; ?>

          <?php if ($qrBgTransparent): ?>
            <div id="passQrWrapper" style="padding:0;background:transparent;box-shadow:none;line-height:0;">
              <div id="passQr"></div>
            </div>
          <?php else: ?>
            <div id="passQrWrapper" style="padding:6px;background:<?= htmlspecialchars($canvaQrLight) ?>;border-radius:12px;box-shadow:0 4px 12px rgba(0,0,0,0.12);line-height:0;">
              <div id="passQr"></div>
            </div>
          <?php endif; ?>

          <?php 
            $isLightAttendee = ($badgeTextColor === '#FFFFFF' || strtolower($badgeTextColor) === '#ffffff');
            $textShadow = ($qrBgTransparent && $isLightAttendee) ? 'text-shadow:0 1px 4px rgba(0,0,0,0.85);' : '';
          ?>
          <?php if ($showAttendee): ?>
            <div class="badge-text-primary" style="font-weight:800;font-size:0.82rem;margin-top:6px;color:<?= htmlspecialchars($badgeTextColor) ?>;white-space:nowrap;<?= $textShadow ?>">
              <?= e($pass['guest_name']) ?>
            </div>
          <?php endif; ?>

          <?php if ($showRef): ?>
            <div class="badge-text-secondary" style="font-family:monospace;font-size:0.72rem;letter-spacing:0.8px;color:<?= htmlspecialchars($badgeTextColor) ?>;opacity:0.85;<?= $textShadow ?>">
              <?= e($pass['reference_code']) ?>
            </div>
          <?php endif; ?>
        </div>
      </div>

    <?php else: ?>

      <!-- ========================================== -->
      <!-- VIEW 2: BESPOKE STUDIO MULTI-ELEMENT CARD  -->
      <!-- ========================================== -->
      <?php
      $extraClasses = [];
      $hasCoverPhotoPass = !empty($coverImgData);
      $isUnifiedPass = ($headerStyle === 'unified') || $hasCoverPhotoPass;
      if ($isUnifiedPass) $extraClasses[] = 'artboard-unified';
      if ($borderFrame !== 'none') $extraClasses[] = 'frame-' . htmlspecialchars($borderFrame);
      if ($hasCoverPhotoPass) {
          if ($coverLayout === 'full' || $coverLayout === 'top_half' || $coverLayout === 'bottom_half') {
              $extraClasses[] = 'cover-layout-full card-cover-full-active';
          } elseif ($coverLayout === 'half') {
              $extraClasses[] = 'artboard-half-split';
              if ($orientation === 'portrait') {
                  if ($coverHalfSide === 'right') $extraClasses[] = 'split-side-right';
              } else {
                  $extraClasses[] = 'split-vertical';
                  if ($coverHalfSide === 'right' || $coverHalfSide === 'bottom') $extraClasses[] = 'split-side-bottom';
              }
          }
      }
      ?>
      <div id="targetPassCard" class="digital-pass-card-custom <?= implode(' ', $extraClasses) ?>" style="position:relative;<?= ($hasCoverPhotoPass && $coverLayout === 'full') ? 'background:transparent !important;' : 'background:' . htmlspecialchars($bodyBg) . ' !important;' ?><?= !empty($borderColor) ? 'border-color:' . htmlspecialchars($borderColor) . ';' : '' ?>">
        <div class="texture-overlay <?= $texture !== 'none' ? 'texture-' . htmlspecialchars($texture) : '' ?>"></div>

        <?php if ($showArtwork): ?>
          <div id="passDecorativeArtwork" class="card-decorative-artwork" data-template-id="<?= htmlspecialchars($templateId) ?>" data-accent="<?= htmlspecialchars($accentColor) ?>" style="position:absolute;inset:0;width:100%;height:100%;pointer-events:none;z-index:2;overflow:hidden;border-radius:inherit;opacity:<?= number_format($artworkOpacity / 100, 2) ?>;">
            <?= $decorativeArtwork ?>
          </div>
          <div id="passInteractiveDecorLayer" style="position:absolute;inset:0;pointer-events:none;z-index:3;overflow:hidden;"></div>
          <script>
            document.addEventListener('DOMContentLoaded', function() {
              var artEl = document.getElementById('passDecorativeArtwork');
              if (artEl && (!artEl.innerHTML || !artEl.innerHTML.trim()) && typeof generateTemplateArtworkSvg === 'function') {
                var tid = artEl.getAttribute('data-template-id');
                var acc = artEl.getAttribute('data-accent');
                if (tid) artEl.innerHTML = generateTemplateArtworkSvg(tid, acc);
              }
              var decorLayer = document.getElementById('passInteractiveDecorLayer');
              var decorObjs = <?= json_encode($decorativeObjects) ?>;
              if (decorLayer && Array.isArray(decorObjs) && typeof LuxeArt !== 'undefined' && typeof LuxeArt.standaloneMotifSvg === 'function') {
                decorObjs.forEach(function(obj) {
                  if (!obj) return;
                  var d = document.createElement('div');
                  d.style.cssText = 'position:absolute;left:' + (obj.x || 50) + '%;top:' + (obj.y || 20) + '%;width:' + (obj.size || 90) + 'px;height:' + (obj.size || 90) + 'px;transform:translate(-50%,-50%) rotate(' + (obj.rotation || 0) + 'deg);opacity:' + ((obj.opacity || 95) / 100) + ';';
                  d.innerHTML = LuxeArt.standaloneMotifSvg(obj.type, '<?= htmlspecialchars($accentColor) ?>', '<?= htmlspecialchars($headingColor) ?>');
                  decorLayer.appendChild(d);
                });
              }
            });
          </script>
        <?php endif; ?>

        <?php
          $floatingPhotos = [];
          $flowPhotos = [];
          foreach ($photoLayers as $pl) {
              if (empty($pl['src']) || ($pl['visible'] ?? true) === false || !empty($pl['isSample']) || str_starts_with((string)$pl['src'], 'data:image/svg+xml')) continue;
              if (($pl['dockMode'] ?? 'flow') === 'floating' && $layoutMode !== 'auto') {
                  $floatingPhotos[] = $pl;
              } else {
                  $flowPhotos[] = $pl;
              }
          }
        ?>
        <div id="passPhotoLayersContainer" style="position:absolute;inset:0;pointer-events:none;z-index:4;overflow:hidden;">
          <?php foreach ($floatingPhotos as $pl):
            $plShape = $pl['shape'] ?? 'arch';
            $plRadius = ($plShape === 'circle') ? '50%' : (($plShape === 'arch') ? '999px 999px 12px 12px' : (($plShape === 'oval') ? '50%/50%' : (($pl['cornerRadius'] ?? 14) . 'px')));
            $plClip = ($plShape === 'octagon') ? 'clip-path:polygon(28% 0%,72% 0%,100% 28%,100% 72%,72% 100%,28% 100%,0% 72%,0% 28%);' : (($plShape === 'diamond') ? 'clip-path:polygon(50% 0%,100% 50%,50% 100%,0% 50%);' : (($plShape === 'shield') ? 'clip-path:polygon(0% 0%,100% 0%,100% 65%,50% 100%,0% 65%);' : ''));
          ?>
            <div style="position:absolute;left:<?= (float)($pl['x'] ?? 50) ?>%;top:<?= (float)($pl['y'] ?? 30) ?>%;width:<?= (int)($pl['w'] ?? 80) ?>px;height:<?= (int)($pl['h'] ?? 96) ?>px;transform:translate(-50%,-50%) rotate(<?= (int)($pl['rotation'] ?? 0) ?>deg);z-index:<?= (int)($pl['zIndex'] ?? 5) ?>;">
              <div style="width:100%;height:100%;overflow:hidden;border-radius:<?= $plRadius ?>;<?= $plClip ?>border:<?= (float)($pl['borderWidth'] ?? 2) ?>px solid <?= htmlspecialchars($pl['borderColor'] ?? $accentColor) ?>;box-shadow:0 8px 22px rgba(0,0,0,0.16);">
                <img src="<?= htmlspecialchars($pl['src']) ?>" alt="Portrait" style="width:100%;height:100%;object-fit:cover;object-position:<?= (int)($pl['cropX'] ?? 50) ?>% <?= (int)($pl['cropY'] ?? 50) ?>%;transform:scale(<?= ((int)($pl['cropZoom'] ?? 100)) / 100 ?>);filter:brightness(<?= (int)($pl['brightness'] ?? 100) ?>%) contrast(<?= (int)($pl['contrast'] ?? 100) ?>%);opacity:<?= ((int)($pl['opacity'] ?? 100)) / 100 ?>;">
              </div>
            </div>
          <?php endforeach; ?>
        </div>

        <?php if (!empty($coverImgData) && ($coverLayout === 'full' || $coverLayout === 'top_half' || $coverLayout === 'bottom_half')): ?>
          <!-- Layout Options 1, 4 & 5: Full Card, Top Half, or Bottom Half Background Cover -->
          <?php
            $fullWrapPosStyle = 'top:0;bottom:0;height:100%;';
            if ($coverLayout === 'top_half') {
                $fullWrapPosStyle = 'top:0;bottom:auto;height:' . $coverHalfRatio . '%;';
            } elseif ($coverLayout === 'bottom_half') {
                $fullWrapPosStyle = 'top:auto;bottom:0;height:' . $coverHalfRatio . '%;';
            }
          ?>
          <div class="card-cover-full-wrap" style="<?= $fullWrapPosStyle ?>">
            <img src="<?= htmlspecialchars($coverImgData) ?>" alt="Cover" class="card-cover-full-img" style="object-fit:<?= htmlspecialchars($coverCropFit) ?>;object-position:<?= $coverPositionX ?>% <?= $coverPositionY ?>%;transform:scale(<?= $coverScale / 100 ?>);transform-origin:<?= $coverPositionX ?>% <?= $coverPositionY ?>%;filter:brightness(<?= $coverBrightness ?>%) contrast(<?= $coverContrast ?>%);opacity:<?= $coverOpacity / 100 ?>;">
            <div class="card-cover-full-overlay" data-overlay-color="<?= htmlspecialchars($coverOverlayColor) ?>" data-overlay-pct="<?= $coverOverlay ?>" style="background:rgba(0,0,0,<?= number_format($coverOverlay / 100, 2) ?>);"></div>
          </div>
        <?php endif; ?>

        <?php if (!empty($coverImgData) && $coverLayout === 'custom'): ?>
          <!-- Layout Option 6: Custom Position Floating Photo -->
          <div class="card-cover-custom-wrap" style="left:<?= $coverCustomX ?>%;top:<?= $coverCustomY ?>%;width:<?= $coverCustomW ?>px;height:<?= $coverCustomH ?>px;transform:translate(-50%,-50%) rotate(<?= $coverCustomRotation ?>deg);">
            <div class="custom-cover-frame">
              <img src="<?= htmlspecialchars($coverImgData) ?>" alt="Cover" class="card-cover-custom-img" style="object-fit:<?= htmlspecialchars($coverCropFit) ?>;object-position:<?= $coverPositionX ?>% <?= $coverPositionY ?>%;transform:scale(<?= $coverScale / 100 ?>);filter:brightness(<?= $coverBrightness ?>%) contrast(<?= $coverContrast ?>%);opacity:<?= $coverOpacity / 100 ?>;">
              <div class="card-cover-full-overlay" data-overlay-color="<?= htmlspecialchars($coverOverlayColor) ?>" data-overlay-pct="<?= $coverOverlay ?>" style="position:absolute;inset:0;background:rgba(0,0,0,<?= number_format($coverOverlay / 100, 2) ?>);"></div>
            </div>
          </div>
        <?php endif; ?>

        <!-- Pass Header -->
        <div class="digital-pass-header-custom" style="position:relative;overflow:hidden;padding:<?= $padTop ?>px <?= $padRight ?>px 10px <?= $padLeft ?>px;text-align:<?= htmlspecialchars($textAlign) ?>;<?= ($hasCoverPhotoPass || $isUnifiedPass) ? 'background:transparent !important;background-image:none !important;box-shadow:none !important;' : '' ?><?= (!empty($coverImgData) && ($coverLayout === 'top' || $coverLayout === 'half')) ? (($coverLayout === 'half' ? 'flex:0 0 ' . $coverHalfRatio . '%;' : '') . 'min-height:' . $coverHeight . 'px;') : '' ?>">
          <?php if (!empty($coverImgData) && ($coverLayout === 'top' || $coverLayout === 'half')): ?>
            <div style="position:absolute;inset:0;overflow:hidden;z-index:1;pointer-events:none;">
              <img src="<?= htmlspecialchars($coverImgData) ?>" alt="Cover" style="width:100%;height:100%;object-fit:<?= htmlspecialchars($coverCropFit) ?>;object-position:<?= $coverPositionX ?>% <?= $coverPositionY ?>%;transform:scale(<?= $coverScale / 100 ?>);transform-origin:<?= $coverPositionX ?>% <?= $coverPositionY ?>%;filter:brightness(<?= $coverBrightness ?>%) contrast(<?= $coverContrast ?>%);opacity:<?= $coverOpacity / 100 ?>;">
              <div class="card-cover-full-overlay" data-overlay-color="<?= htmlspecialchars($coverOverlayColor) ?>" data-overlay-pct="<?= $coverOverlay ?>" style="position:absolute;inset:0;background:rgba(0,0,0,<?= number_format($coverOverlay / 100, 2) ?>);"></div>
            </div>
          <?php endif; ?>

          <div style="position:relative;z-index:5;">
            <?php if (!empty($logoData) && (($visibleFields['logo'] ?? true) !== false)): ?>
              <div style="margin-bottom:8px;">
                <img src="<?= htmlspecialchars($logoData) ?>" style="max-height:42px;max-width:140px;object-fit:contain;filter:drop-shadow(0 2px 6px rgba(0,0,0,0.25));" alt="Logo">
              </div>
            <?php endif; ?>

            <?php if (!empty($flowPhotos)): ?>
              <div id="passInlinePhotoSlot" style="display:flex;justify-content:<?= $textAlign === 'left' ? 'flex-start' : ($textAlign === 'right' ? 'flex-end' : 'center') ?>;gap:8px;margin-bottom:6px;">
                <?php foreach ($flowPhotos as $pl):
                  $plShape = $pl['shape'] ?? 'arch';
                  $plRadius = ($plShape === 'circle') ? '50%' : (($plShape === 'arch') ? '999px 999px 10px 10px' : (($plShape === 'oval') ? '50%/50%' : (($pl['cornerRadius'] ?? 12) . 'px')));
                  $plClip = ($plShape === 'octagon') ? 'clip-path:polygon(28% 0%,72% 0%,100% 28%,100% 72%,72% 100%,28% 100%,0% 72%,0% 28%);' : (($plShape === 'diamond') ? 'clip-path:polygon(50% 0%,100% 50%,50% 100%,0% 50%);' : (($plShape === 'shield') ? 'clip-path:polygon(0% 0%,100% 0%,100% 65%,50% 100%,0% 65%);' : ''));
                ?>
                  <div style="width:<?= min(110, max(44, (int)($pl['w'] ?? 68))) ?>px;height:<?= min(130, max(50, (int)($pl['h'] ?? 78))) ?>px;overflow:hidden;border-radius:<?= $plRadius ?>;<?= $plClip ?>border:<?= (float)($pl['borderWidth'] ?? 2) ?>px solid <?= htmlspecialchars($pl['borderColor'] ?? $accentColor) ?>;box-shadow:0 6px 16px rgba(0,0,0,0.14);transform:rotate(<?= (int)($pl['rotation'] ?? 0) ?>deg);">
                    <img src="<?= htmlspecialchars($pl['src']) ?>" alt="Portrait" style="width:100%;height:100%;object-fit:cover;object-position:<?= (int)($pl['cropX'] ?? 50) ?>% <?= (int)($pl['cropY'] ?? 50) ?>%;transform:scale(<?= ((int)($pl['cropZoom'] ?? 100)) / 100 ?>);filter:brightness(<?= (int)($pl['brightness'] ?? 100) ?>%) contrast(<?= (int)($pl['contrast'] ?? 100) ?>%);opacity:<?= ((int)($pl['opacity'] ?? 100)) / 100 ?>;">
                  </div>
                <?php endforeach; ?>
              </div>
            <?php endif; ?>

            <?php if (!empty($hostNames) && (($visibleFields['hostNames'] ?? false) !== false)): ?>
              <div id="passHostNames" class="pass-text-el" style="font-size:0.65rem;letter-spacing:1.8px;text-transform:uppercase;font-weight:700;margin-bottom:4px;opacity:0.86;color:<?= htmlspecialchars($coverTextColor ?: $headingColor) ?>;">
                <?= htmlspecialchars($hostNames) ?>
              </div>
            <?php endif; ?>

            <span id="passBadge" class="badge-pill-custom pass-text-el" style="color:<?= htmlspecialchars($coverTextColor ?: $headingColor) ?>;border-color:<?= htmlspecialchars($coverTextColor ?: $headingColor) ?>55;">
              <?= htmlspecialchars($badgeText) ?>
            </span>

            <?php if (!empty($sampleCouple) && (($visibleFields['sampleCouple'] ?? true) !== false)): ?>
              <div id="passCoupleScript" class="card-couple-script pass-text-el" style="font-family:<?= htmlspecialchars($scriptFont) ?>;font-size:2.1rem;line-height:1.15;margin:4px 0 6px;color:<?= htmlspecialchars($coverTextColor ?: $headingColor) ?>;">
                <?= htmlspecialchars($sampleCouple) ?>
              </div>
            <?php endif; ?>

            <?php if (!empty($celebrantName) && (($visibleFields['celebrantName'] ?? false) !== false)): ?>
              <div id="passCelebrantName" class="pass-text-el" style="font-size:1.35rem;font-weight:800;margin:2px 0;color:<?= htmlspecialchars($coverTextColor ?: $accentColor) ?>;font-family:<?= htmlspecialchars($scriptFont) ?>;">
                <?= htmlspecialchars($celebrantName) ?>
              </div>
            <?php endif; ?>

            <h1 id="passTitle" class="event-title-custom pass-text-el" style="color:<?= htmlspecialchars($coverTextColor ?: $headingColor) ?>;">
              <?= e($pass['event_title']) ?>
            </h1>

            <?php if (!empty($guestOfHonour) && (($visibleFields['guestOfHonour'] ?? false) !== false)): ?>
              <div id="passGuestOfHonour" class="pass-text-el" style="font-size:0.74rem;font-weight:700;letter-spacing:0.8px;margin-top:4px;color:<?= htmlspecialchars($coverTextColor ?: $accentColor) ?>;">
                <?= htmlspecialchars($guestOfHonour) ?>
              </div>
            <?php endif; ?>

            <div id="passHeaderDateLine" class="pass-text-el" style="font-size:0.82rem;opacity:0.95;margin-top:4px;color:<?= htmlspecialchars($coverTextColor ?: $headingColor) ?>;">
              <?= date('l, M d, Y', strtotime($pass['start_date'])) ?> &bull; <?= e($pass['start_time']) ?><?= !empty($pass['end_time']) ? ' &ndash; ' . e($pass['end_time']) : '' ?>
            </div>
          </div>
        </div>

        <!-- Pass Body -->
        <div class="digital-pass-body-custom" style="position:relative;z-index:5;padding:12px <?= $padRight ?>px <?= $padBottom ?>px <?= $padLeft ?>px;text-align:<?= htmlspecialchars($textAlign) ?>;<?= ($hasCoverPhotoPass || $isUnifiedPass) ? 'background:transparent !important;' : '' ?>">
          <?php if ($seal !== 'none'): ?>
            <div style="display:flex;justify-content:center;margin-bottom:4px;">
              <span id="passSealBadge" class="seal-pill-custom pass-text-el">
                <?php if ($seal === 'crown'): ?>👑 ROYAL GUEST PASS
                <?php elseif ($seal === 'verified'): ?>🛡️ ACCREDITED ADMISSION
                <?php elseif ($seal === 'diamond'): ?>💎 DIAMOND ADMISSION
                <?php elseif ($seal === 'ticket'): ?>🎟️ OFFICIAL ADMISSION
                <?php else: ?>⭐ OFFICIAL VIP PASS<?php endif; ?>
              </span>
            </div>
          <?php endif; ?>

          <?php if (!empty($quoteText) && (($visibleFields['quote'] ?? true) !== false)): ?>
            <div id="cardQuoteText" class="pass-text-el" style="font-size:0.76rem;font-style:italic;opacity:0.85;margin:4px 0 6px;color:<?= htmlspecialchars($coverTextColor ?: $textColor) ?>;">
              <?= htmlspecialchars($quoteText) ?>
            </div>
          <?php endif; ?>

          <div id="cardAdmitBearer" class="pass-text-el" style="font-size:0.68rem;font-weight:800;text-transform:uppercase;letter-spacing:1.2px;opacity:0.65;margin-bottom:2px;color:<?= htmlspecialchars($coverTextColor ?: $textColor) ?>;">
            Admit Attendee Bearer
          </div>

          <h2 id="passGuestName" class="guest-name-custom pass-text-el" style="color:<?= htmlspecialchars($coverTextColor ?: $textColor) ?>;">
            <?= e($pass['guest_name']) ?>
          </h2>

          <?php if ($showQrCategoryLabel && (($visibleFields['guestCategory'] ?? true) !== false)): ?>
            <div style="margin-bottom:4px;">
              <span id="passQrCategoryBadge" class="pass-text-el" style="display:inline-block;font-size:0.62rem;font-weight:800;letter-spacing:1.6px;text-transform:uppercase;padding:2px 10px;border-radius:99px;background:transparent;border:1px solid <?= htmlspecialchars($coverTextColor ?: $accentColor) ?>66;color:<?= htmlspecialchars($coverTextColor ?: $accentColor) ?>;">
                <?= htmlspecialchars($guestCatLabel) ?> PASS
              </span>
            </div>
          <?php endif; ?>

          <div class="qr-frame-custom" style="<?= ($qrBgTransparent ? 'background:transparent;box-shadow:none;border:none;padding:0;' : '') . ((($visibleFields['qrCode'] ?? true) === false) ? 'display:none;' : '') ?>">
            <div id="passQr"></div>
          </div>

          <div class="pass-text-el" style="font-family:monospace;font-size:0.82rem;font-weight:700;letter-spacing:1px;margin-bottom:8px;opacity:0.85;color:<?= htmlspecialchars($coverTextColor ?: $textColor) ?>;">
            <?= e($pass['reference_code']) ?>
          </div>

          <div style="display:flex;align-items:center;justify-content:center;gap:8px;margin-bottom:12px;">
            <?php if ($pass['is_checked_in']): ?>
              <span id="cardCheckinBadge" class="badge badge-success"><?= svgIcon('check', 12) ?> CHECKED IN</span>
            <?php else: ?>
              <span id="cardActiveBadge" class="badge badge-primary" style="background:transparent;color:<?= htmlspecialchars($coverTextColor ?: $accentColor) ?>;border:1px solid <?= htmlspecialchars($coverTextColor ?: $accentColor) ?>55;">
                ACTIVE PASS &bull; <?= $pass['permitted_attendees'] ?> PERSON(S)
              </span>
            <?php endif; ?>
          </div>

          <div id="passMetaBox" class="meta-box-custom">
            <div id="passVenueName" class="pass-text-el" style="font-weight:700;margin-bottom:2px;color:<?= htmlspecialchars($coverTextColor ?: $textColor) ?>;">
              <?= e($pass['venue_name']) ?>
            </div>
            <div id="passVenueAddress" class="pass-text-el" style="font-size:0.78rem;opacity:0.85;line-height:1.4;color:<?= htmlspecialchars($coverTextColor ?: $textColor) ?>;">
              <?= e($pass['venue_address']) ?>
            </div>
          </div>

          <?php if ($showDressCode && !empty($dressCode)): ?>
            <!-- Dedicated Template-Matched Dress Code Section -->
            <div id="passDressCodeSection" class="pass-text-el" style="margin:8px auto 10px;padding:7px 14px;background:transparent;border-top:1px solid <?= htmlspecialchars($coverTextColor ?: $dressCodeColor) ?>66;border-bottom:1px solid <?= htmlspecialchars($coverTextColor ?: $dressCodeColor) ?>66;color:<?= htmlspecialchars($coverTextColor ?: $dressCodeColor) ?>;display:flex;align-items:center;justify-content:center;gap:8px;">
              <span id="passDressCodeIcon" data-icon="<?= htmlspecialchars($dressCodeIcon) ?>" data-color="<?= htmlspecialchars($coverTextColor ?: $dressCodeColor) ?>"></span>
              <div style="text-align:center;">
                <div style="font-size:0.55rem;font-weight:800;letter-spacing:2.2px;text-transform:uppercase;opacity:0.8;">DRESS CODE</div>
                <div style="font-size:0.78rem;font-weight:700;"><?= htmlspecialchars($dressCode) ?></div>
                <?php if (!empty($dressCodeNote)): ?>
                  <div style="font-size:0.65rem;font-style:italic;opacity:0.82;"><?= htmlspecialchars($dressCodeNote) ?></div>
                <?php endif; ?>
              </div>
            </div>
            <script>
              document.addEventListener('DOMContentLoaded', function() {
                var ic = document.getElementById('passDressCodeIcon');
                if (ic && typeof LuxeArt !== 'undefined' && typeof LuxeArt.dressCodeIcon === 'function') {
                  var t = ic.getAttribute('data-icon');
                  var c = ic.getAttribute('data-color');
                  if (t && t !== 'none') ic.innerHTML = LuxeArt.dressCodeIcon(t, c);
                }
              });
            </script>
          <?php endif; ?>

          <?php if (!empty($contactInfo) || !empty($additionalInstructions) || !empty($eventWebsite) || !empty($socialMedia)): ?>
            <div style="font-size:0.68rem;line-height:1.4;margin-bottom:8px;opacity:0.88;">
              <?php if (!empty($contactInfo) && !empty($visibleFields['contactInfo'])): ?>
                <div id="passContactInfo" class="pass-text-el" style="color:<?= htmlspecialchars($coverTextColor ?: $textColor) ?>;"><?= htmlspecialchars($contactInfo) ?></div>
              <?php endif; ?>
              <?php if (!empty($additionalInstructions) && !empty($visibleFields['additionalInstructions'])): ?>
                <div id="passAdditionalInstructions" class="pass-text-el" style="font-style:italic;color:<?= htmlspecialchars($coverTextColor ?: $textColor) ?>;"><?= htmlspecialchars($additionalInstructions) ?></div>
              <?php endif; ?>
              <?php if (!empty($eventWebsite) && !empty($visibleFields['eventWebsite'])): ?>
                <div id="passEventWebsite" class="pass-text-el" style="font-weight:600;color:<?= htmlspecialchars($coverTextColor ?: $textColor) ?>;"><?= htmlspecialchars($eventWebsite) ?></div>
              <?php endif; ?>
              <?php if (!empty($socialMedia) && !empty($visibleFields['socialMedia'])): ?>
                <div id="passSocialMedia" class="pass-text-el" style="color:<?= htmlspecialchars($coverTextColor ?: $textColor) ?>;"><?= htmlspecialchars($socialMedia) ?></div>
              <?php endif; ?>
            </div>
          <?php endif; ?>

          <?php if (!empty($customSections)): ?>
            <div id="passCustomSectionsContainer" style="width:100%;display:flex;flex-direction:column;align-items:<?= $textAlign === 'left' ? 'flex-start' : ($textAlign === 'right' ? 'flex-end' : 'center') ?>;gap:4px;margin:4px 0;">
              <?php foreach ($customSections as $cs):
                if (($cs['visible'] ?? true) === false) continue;
                $csType = $cs['type'] ?? 'custom_text';
                $csColor = htmlspecialchars($cs['color'] ?? $accentColor);
              ?>
                <?php if ($csType === 'custom_shape'): ?>
                  <div style="width:<?= (int)($cs['widthPercent'] ?? $cs['widthPct'] ?? 70) ?>%;transform:translate(<?= (int)($cs['offsetX'] ?? 0) ?>px, <?= (int)($cs['offsetY'] ?? 0) ?>px) scale(<?= ((int)($cs['scale'] ?? 100)) / 100 ?>) rotate(<?= (int)($cs['rotation'] ?? 0) ?>deg);display:flex;align-items:center;justify-content:center;gap:6px;padding:3px 0;">
                    <span style="flex:1;height:1px;background:linear-gradient(90deg,transparent,<?= $csColor ?>,transparent);"></span>
                    <span style="color:<?= $csColor ?>;font-size:10px;line-height:1;">✦</span>
                    <span style="flex:1;height:1px;background:linear-gradient(90deg,transparent,<?= $csColor ?>,transparent);"></span>
                  </div>
                <?php else: ?>
                  <div class="pass-custom-text-sec pass-text-el" style="width:<?= (int)($cs['widthPercent'] ?? $cs['widthPct'] ?? 90) ?>%;transform:translate(<?= (int)($cs['offsetX'] ?? 0) ?>px, <?= (int)($cs['offsetY'] ?? 0) ?>px) scale(<?= ((int)($cs['scale'] ?? 100)) / 100 ?>) rotate(<?= (int)($cs['rotation'] ?? 0) ?>deg);background:transparent;text-align:<?= htmlspecialchars($cs['textAlign'] ?? $cs['align'] ?? $textAlign) ?>;font-family:<?= htmlspecialchars($cs['fontFamily'] ?? $fontFamily) ?>;font-size:<?= ((int)($cs['fontSize'] ?? 74)) / 100 ?>rem;font-weight:<?= htmlspecialchars((string)($cs['fontWeight'] ?? 600)) ?>;<?= !empty($cs['fontStyle']) ? 'font-style:' . htmlspecialchars($cs['fontStyle']) . ';' : '' ?><?= !empty($cs['textDecoration']) ? 'text-decoration:' . htmlspecialchars($cs['textDecoration']) . ';' : '' ?><?= !empty($cs['textTransform']) ? 'text-transform:' . htmlspecialchars($cs['textTransform']) . ';' : '' ?><?= !empty($cs['letterSpacing']) ? 'letter-spacing:' . htmlspecialchars($cs['letterSpacing']) . ';' : '' ?>color:<?= htmlspecialchars($coverTextColor ?: ($cs['color'] ?? $textColor)) ?>;line-height:<?= htmlspecialchars((string)($cs['lineHeight'] ?? '1.35')) ?>;">
                    <?= htmlspecialchars($cs['text'] ?? '') ?>
                  </div>
                <?php endif; ?>
              <?php endforeach; ?>
            </div>
          <?php endif; ?>

          <?php if (!empty($footerNote)): ?>
            <div id="cardFooterNote" class="pass-text-el" style="font-size:0.7rem;opacity:0.75;line-height:1.4;border-top:1px dashed rgba(0,0,0,0.12);padding-top:10px;margin-top:10px;color:<?= htmlspecialchars($coverTextColor ?: $textColor) ?>;">
              <?= htmlspecialchars($footerNote) ?>
            </div>
          <?php endif; ?>

          <?php if (!empty($coverImgData) && $coverLayout === 'bottom'): ?>
            <!-- Layout Option 3: Bottom Cover Wrap -->
            <div class="card-cover-bottom-wrap" style="height:<?= $coverHeight ?>px;">
              <img src="<?= htmlspecialchars($coverImgData) ?>" alt="Cover" class="card-cover-bottom-img" style="object-fit:<?= htmlspecialchars($coverCropFit) ?>;object-position:<?= $coverPositionX ?>% <?= $coverPositionY ?>%;transform:scale(<?= $coverScale / 100 ?>);transform-origin:<?= $coverPositionX ?>% <?= $coverPositionY ?>%;filter:brightness(<?= $coverBrightness ?>%) contrast(<?= $coverContrast ?>%);opacity:<?= $coverOpacity / 100 ?>;">
              <div class="card-cover-full-overlay" data-overlay-color="<?= htmlspecialchars($coverOverlayColor) ?>" data-overlay-pct="<?= $coverOverlay ?>" style="position:absolute;inset:0;background:rgba(0,0,0,<?= number_format($coverOverlay / 100, 2) ?>);"></div>
            </div>
          <?php endif; ?>
        </div>
        <script>
          document.addEventListener('DOMContentLoaded', function() {
            function hexToRgba(hex, pct) {
              var p = Math.max(0, Math.min(100, Number(pct || 0)));
              if (p <= 0) return 'rgba(0,0,0,0)';
              var c = String(hex || '#000000').replace('#', '').trim();
              if (c.length === 3) c = c[0]+c[0]+c[1]+c[1]+c[2]+c[2];
              var num = parseInt(c, 16);
              if (isNaN(num)) return 'rgba(0,0,0,' + (p/100).toFixed(2) + ')';
              return 'rgba(' + ((num>>16)&255) + ',' + ((num>>8)&255) + ',' + (num&255) + ',' + (p/100).toFixed(2) + ')';
            }
            document.querySelectorAll('#targetPassCard .card-cover-full-overlay').forEach(function(ov) {
              var col = ov.getAttribute('data-overlay-color') || '#000000';
              var pct = parseFloat(ov.getAttribute('data-overlay-pct') || '0');
              ov.style.background = hexToRgba(col, pct);
            });
            var secMeta = <?= json_encode($designConfig['sectionMeta'] ?? []) ?>;
            var metaIdMap = {
              hostNames: 'passHostNames',
              badge: 'passBadge',
              sampleCouple: 'passCoupleScript',
              celebrantName: 'passCelebrantName',
              title: 'passTitle',
              guestOfHonour: 'passGuestOfHonour',
              seal: 'passSealBadge',
              quote: 'cardQuoteText',
              guest: 'passGuestName',
              guestCategory: 'passQrCategoryBadge',
              metaBox: 'passMetaBox',
              venue: 'passVenueName',
              fullAddress: 'passVenueAddress',
              dressCode: 'passDressCodeSection',
              contactInfo: 'passContactInfo',
              additionalInstructions: 'passAdditionalInstructions',
              eventWebsite: 'passEventWebsite',
              socialMedia: 'passSocialMedia',
              footer: 'cardFooterNote'
            };
            if (secMeta && typeof secMeta === 'object') {
              Object.keys(metaIdMap).forEach(function(secKey) {
                var m = secMeta[secKey];
                var el = document.getElementById(metaIdMap[secKey]);
                if (!m || !el) return;
                var ox = m.offsetX || 0, oy = m.offsetY || 0, sc = (m.scale || 100) / 100, rot = m.rotation || 0;
                if (ox !== 0 || oy !== 0 || sc !== 1 || rot !== 0) {
                  el.style.transform = 'translate(' + ox + 'px,' + oy + 'px) scale(' + sc + ') rotate(' + rot + 'deg)';
                }
                if (m.widthPercent && m.widthPercent < 100) el.style.width = m.widthPercent + '%';
                if (m.color) el.style.color = m.color;
                if (m.fontFamily) el.style.fontFamily = m.fontFamily;
                if (m.fontWeight) el.style.fontWeight = m.fontWeight;
                if (m.fontStyle) el.style.fontStyle = m.fontStyle;
                if (m.textDecoration) el.style.textDecoration = m.textDecoration;
                if (m.textTransform) el.style.textTransform = m.textTransform;
                if (m.textAlign) el.style.textAlign = m.textAlign;
                if (m.lineHeight) el.style.lineHeight = m.lineHeight;
                if (m.letterSpacing) el.style.letterSpacing = m.letterSpacing;
                if (m.opacity !== undefined && m.opacity < 100) el.style.opacity = (m.opacity / 100).toFixed(2);
                if (m.zIndex && m.zIndex !== 6) el.style.zIndex = m.zIndex;
              });
            }
            var secBgs = <?= json_encode($sectionBackgrounds) ?>;
            var map = {
              'title': ['passTitle', 'passBadge'],
              'names': ['passCoupleScript', 'passCelebrantName', 'passHostNames', 'passGuestName', 'passGuestOfHonour'],
              'message': ['cardQuoteText'],
              'dateTime': ['passMetaBox', 'passHeaderDateLine'],
              'venue': ['passVenueName', 'passVenueAddress'],
              'dressCode': ['passDressCodeSection'],
              'additionalInfo': ['passContactInfo', 'passAdditionalInstructions', 'passEventWebsite', 'passSocialMedia', 'cardFooterNote'],
              'guestCategory': ['passQrCategoryBadge', 'passSealBadge']
            };
            Object.keys(map).forEach(function(k) {
              var cfg = secBgs && secBgs[k];
              var css = 'transparent';
              if (cfg && cfg.mode && cfg.mode !== 'transparent' && Number(cfg.opacity) > 0) {
                if (cfg.mode === 'solid') css = hexToRgba(cfg.color1 || '#1C1917', cfg.opacity);
                else if (cfg.mode === 'gradient') css = 'linear-gradient(135deg,' + hexToRgba(cfg.color1 || '#1C1917', cfg.opacity) + ',' + hexToRgba(cfg.color2 || '#B8955A', cfg.opacity) + ')';
              }
              map[k].forEach(function(id) {
                var el = document.getElementById(id);
                if (el) el.style.background = css;
              });
            });
            var shadowMode = <?= json_encode($coverTextShadow) ?>;
            var outlineMode = <?= json_encode($coverTextOutline) ?>;
            var shadowCss = '';
            if (shadowMode === 'soft') shadowCss = '0 2px 8px rgba(0,0,0,0.65), 0 1px 2px rgba(0,0,0,0.45)';
            else if (shadowMode === 'strong') shadowCss = '0 2px 12px rgba(0,0,0,0.92), 0 1px 4px rgba(0,0,0,0.85), 0 0 18px rgba(0,0,0,0.55)';
            else if (shadowMode === 'light') shadowCss = '0 2px 10px rgba(255,255,255,0.92), 0 1px 4px rgba(255,255,255,0.85), 0 0 14px rgba(255,255,255,0.65)';
            var strokeCss = '';
            if (outlineMode === 'dark') strokeCss = '0.55px rgba(15, 15, 20, 0.82)';
            else if (outlineMode === 'light') strokeCss = '0.55px rgba(255, 255, 255, 0.85)';
            else if (outlineMode === 'gold') strokeCss = '0.55px rgba(212, 175, 55, 0.85)';
            document.querySelectorAll('#targetPassCard .pass-text-el').forEach(function(el) {
              if (shadowCss) el.style.textShadow = shadowCss;
              if (strokeCss) el.style.webkitTextStroke = strokeCss;
            });
          });
        </script>
      </div>

    <?php endif; ?>

    <!-- PASS ACTION CONTROLS -->
    <div class="card" style="padding:18px 20px;text-align:center;">
      <!-- Pass Status Pill -->
      <div style="display:flex;align-items:center;justify-content:center;gap:8px;margin-bottom:14px;">
        <?php if ($pass['is_checked_in']): ?>
          <span id="passStatusPill" class="badge badge-success" style="padding:6px 14px;font-size:0.82rem;">
            <?= svgIcon('check', 14) ?> ADMITTED &bull; CHECKED IN AT GATE
          </span>
        <?php else: ?>
          <span id="passStatusPill" class="badge badge-primary" style="padding:6px 14px;font-size:0.82rem;background:rgba(255,122,0,0.12);color:#FF7A00;border:1px solid rgba(255,122,0,0.25);">
            <?= svgIcon('ticket', 14) ?> VALID DIGITAL PASS &bull; <?= $pass['permitted_attendees'] ?> PERSON(S)
          </span>
        <?php endif; ?>
      </div>

      <!-- Action Buttons: Download Card PNG + Add to Calendar + Print -->
      <div style="display:grid;grid-template-columns:1fr 1fr;gap:8px;">
        <button type="button" class="btn btn-primary btn-sm" id="btnDownloadPng" onclick="downloadPassCard()" style="justify-content:center;font-size:0.8rem;">
          <?= svgIcon('download', 14) ?> <span>Download Card PNG</span>
        </button>
        <a href="pass.php?token=<?= urlencode($pass['token']) ?>&download=ics" class="btn btn-secondary btn-sm" id="btnAddCalendar" style="justify-content:center;font-size:0.8rem;">
          <?= svgIcon('calendar', 14) ?> <span>Add to Calendar (.ics)</span>
        </a>
      </div>

      <div style="margin-top:10px;">
        <button type="button" class="btn btn-secondary btn-sm" id="btnPrintCard" onclick="window.print()" style="width:100%;justify-content:center;font-size:0.78rem;">
          <?= svgIcon('eye', 13) ?> <span>Print Physical Card</span>
        </button>
      </div>
    </div>

  <?php endif; ?>
</div>

<script>
<?php if ($pass): ?>
const passToken = <?= json_encode($pass['token']) ?>;
let currentLang = localStorage.getItem('leula_pass_lang') || 'en';

const I18N = {
  en: {
    cordially_invited: "<?= !empty($quoteText) ? addslashes(htmlspecialchars($quoteText)) : 'Honored to request the pleasure of your company' ?>",
    admit_bearer: "Admit Attendee Bearer",
    active_pass: "ACTIVE PASS &bull; <?= $pass['permitted_attendees'] ?> PERSON(S)",
    checked_in: "CHECKED IN",
    admitted_gate: "ADMITTED &bull; CHECKED IN AT GATE",
    valid_digital_pass: "VALID DIGITAL PASS &bull; <?= $pass['permitted_attendees'] ?> PERSON(S)",
    btn_download_png: "Download Card PNG",
    btn_calendar: "Add to Calendar (.ics)",
    btn_print: "Print Physical Card",
    footer_note: "<?= !empty($footerNote) ? addslashes(htmlspecialchars($footerNote)) : 'Black Tie Required • Non-Transferable Digital QR Ticket' ?>"
  },
  sw: {
    cordially_invited: "Umealikwa kwa heshima kubwa kuhudhuria hafla hii",
    admit_bearer: "Mruhusu Mhudhuriaji Rasmi",
    active_pass: "PASI HALISI &bull; WATU <?= $pass['permitted_attendees'] ?>",
    checked_in: "UMESHAINGIA UKUMBINI",
    admitted_gate: "UMERUHUSIWA &bull; UMEHAKIKIWA GETINI",
    valid_digital_pass: "PASI HALISI YA KIDIJI TALI &bull; WATU <?= $pass['permitted_attendees'] ?>",
    btn_download_png: "Pakua Kadi (PNG)",
    btn_calendar: "Weka kwenye Kalenda (.ics)",
    btn_print: "Chapa Kadi ya Mwaliko",
    footer_note: "Mavazi Rasmi &bull; Kadi Halisi ya Kidijitali Isiyohamishika"
  }
};

function setLanguage(lang) {
  currentLang = lang;
  localStorage.setItem('leula_pass_lang', lang);

  const btnEn = document.getElementById('langBtnEn');
  const btnSw = document.getElementById('langBtnSw');
  if (btnEn && btnSw) {
    if (lang === 'sw') {
      btnSw.style.background = '#FF7A00';
      btnSw.style.color = '#FFFFFF';
      btnEn.style.background = 'transparent';
      btnEn.style.color = '#4B5563';
    } else {
      btnEn.style.background = '#FF7A00';
      btnEn.style.color = '#FFFFFF';
      btnSw.style.background = 'transparent';
      btnSw.style.color = '#4B5563';
    }
  }

  const t = I18N[lang] || I18N.en;

  // Update Card labels
  const quoteElem = document.getElementById('cardQuoteText');
  if (quoteElem) quoteElem.textContent = t.cordially_invited;

  const admitElem = document.getElementById('cardAdmitBearer');
  if (admitElem) admitElem.textContent = t.admit_bearer;

  const activeBadge = document.getElementById('cardActiveBadge');
  if (activeBadge) activeBadge.innerHTML = t.active_pass;

  const footerElem = document.getElementById('cardFooterNote');
  if (footerElem) footerElem.innerHTML = t.footer_note;

  // Update Status Pill
  const statusPill = document.getElementById('passStatusPill');
  if (statusPill) {
    <?php if ($pass['is_checked_in']): ?>
      statusPill.innerHTML = `<svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><polyline points="20 6 9 17 4 12"/></svg> ${t.admitted_gate}`;
    <?php else: ?>
      statusPill.innerHTML = `<svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M2 9a3 3 0 0 1 0 6v2a2 2 0 0 0 2 2h16a2 2 0 0 0 2-2v-2a3 3 0 0 1 0-6V7a2 2 0 0 0-2-2H4a2 2 0 0 0-2 2z"/><line x1="13" y1="5" x2="13" y2="19" stroke-dasharray="2"/></svg> ${t.valid_digital_pass}`;
    <?php endif; ?>
  }

  // Update Action Buttons
  const btnPng = document.getElementById('btnDownloadPng');
  if (btnPng) btnPng.querySelector('span').textContent = t.btn_download_png;

  const btnCal = document.getElementById('btnAddCalendar');
  if (btnCal) btnCal.querySelector('span').textContent = t.btn_calendar;

  const btnPrint = document.getElementById('btnPrintCard');
  if (btnPrint) btnPrint.querySelector('span').textContent = t.btn_print;
}

document.addEventListener('DOMContentLoaded', () => {
  const targetCard = document.getElementById('targetPassCard');
  const cardWidth = targetCard ? targetCard.offsetWidth : 420;
  const qrPercent = <?= $cardMode === 'canva' ? $qrSizePercent : 28.0 ?>;
  const qrPadding = <?= $cardMode === 'canva' ? $qrPadding : 10 ?>;
  const isTransparent = <?= $qrBgTransparent ? 'true' : 'false' ?>;
  const innerPad = isTransparent ? 0 : 12;
  const totalBadgePx = (qrPercent / 100) * cardWidth;
  const qrPixelDimension = Math.max(70, Math.round(totalBadgePx - (qrPadding * 2) - innerPad));
  const qrColor = "<?= $cardMode === 'canva' ? $canvaQrDark : $qrDark ?>";
  const lightColor = isTransparent ? "rgba(0,0,0,0)" : "<?= $canvaQrLight ?? '#FFFFFF' ?>";
  
  new QRCode(document.getElementById("passQr"), {
    text: "<?= APP_URL ?>/pass.php?token=<?= urlencode($pass['token']) ?>",
    width: qrPixelDimension,
    height: qrPixelDimension,
    colorDark: qrColor,
    colorLight: lightColor,
    correctLevel: QRCode.CorrectLevel.H
  });

  // Initialize selected language
  setLanguage(currentLang);
});

function downloadPassCard() {
  const target = document.getElementById('targetPassCard');
  if (!target) return;

  html2canvas(target, {
    scale: 3, // Ultra-sharp 3x HD
    useCORS: true,
    backgroundColor: null
  }).then(canvas => {
    const link = document.createElement('a');
    link.download = `invitation_pass_<?= preg_replace('/[^A-Za-z0-9]/', '_', $pass['guest_name']) ?>.png`;
    link.href = canvas.toDataURL('image/png');
    link.click();
    window.Toast.success('Card PNG downloaded successfully!');
  }).catch(err => {
    window.Toast.error('Download failed: ' + err);
  });
}
<?php endif; ?>
</script>

</body>
</html>
