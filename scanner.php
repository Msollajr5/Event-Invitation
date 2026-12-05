<?php
$pageTitle = 'QR Gate Verification Station';
$currentPage = 'scanner';
require_once __DIR__ . '/config/db.php';
require_auth();

$userEvents = get_user_events();
$eventId = (int)($_GET['event_id'] ?? get_active_event_id() ?? 1);
$gateId = (int)($_GET['gate_id'] ?? 1);

// Get gates for this event (with fallback if allowed_categories column is absent)
try {
    $gates = db_fetch_all("SELECT id, name, code, allowed_categories FROM gates WHERE event_id = :id ORDER BY id ASC", ['id' => $eventId]);
} catch (Throwable $t) {
    app_log_error('Scanner gates query fallback', $t);
    $gates = db_fetch_all("SELECT id, name, code, 'all' AS allowed_categories FROM gates WHERE event_id = :id ORDER BY id ASC", ['id' => $eventId]);
}
if (empty($gates)) {
    $gates = [['id' => 1, 'name' => 'Main Gate 1', 'code' => 'GATE-1', 'allowed_categories' => 'all']];
}

$currentGate = null;
foreach ($gates as $g) {
    if ((int)$g['id'] === $gateId) {
        $currentGate = $g;
        break;
    }
}
if (!$currentGate) {
    $currentGate = $gates[0];
    $gateId = (int)$currentGate['id'];
}

require_once __DIR__ . '/includes/header.php';
?>

<!-- Scanner Viewport Header -->
<div class="page-header" style="margin-bottom:20px;">
  <div>
    <div style="display:flex;align-items:center;gap:8px;margin-bottom:6px;">
      <span class="badge badge-success" style="padding:4px 10px;display:inline-flex;align-items:center;gap:5px;">
        <span style="width:6px;height:6px;border-radius:50%;background:#10b981;box-shadow:0 0 8px #10b981;"></span>
        ONLINE STATION
      </span>
      <span style="font-size:0.8rem;color:var(--text-muted);">&bull; Anti-Passback Active &bull; Category-Gated</span>
    </div>
    <h1 class="page-title">Gate Verification Terminal</h1>
    <p class="page-subtitle">Real-time camera QR scanning, category access verification, and manual guest search</p>
  </div>

  <div class="page-actions">
    <div style="display:flex;gap:10px;align-items:center;flex-wrap:wrap;">
      <?php if (!empty($userEvents)): ?>
        <div style="display:flex;align-items:center;gap:6px;background:var(--glass-subtle, rgba(255,255,255,0.4));border:1px solid var(--ds-border, var(--border));border-radius:10px;padding:4px 10px;">
          <span style="font-size:12px;font-weight:500;color:var(--ds-ink-muted);">Event:</span>
          <select id="scannerEventSelect" class="form-control" style="border:none !important;background:transparent !important;padding:4px;font-size:13px;font-weight:500;max-width:210px;cursor:pointer;" onchange="location.href='scanner.php?event_id='+encodeURIComponent(this.value)">
            <?php foreach ($userEvents as $ev): ?>
              <option value="<?= (int)$ev['id'] ?>" <?= ((int)$ev['id'] === $eventId) ? 'selected' : '' ?>>
                <?= e($ev['title']) ?>
              </option>
            <?php endforeach; ?>
          </select>
        </div>
      <?php endif; ?>

      <div style="display:flex;align-items:center;gap:6px;background:var(--glass-subtle, rgba(255,255,255,0.4));border:1px solid var(--ds-border, var(--border));border-radius:10px;padding:4px 10px;">
        <span style="font-size:12px;font-weight:500;color:var(--ds-ink-muted);">Gate:</span>
        <select id="gateSelect" class="form-control" style="border:none !important;background:transparent !important;padding:4px;font-size:13px;font-weight:500;min-width:160px;cursor:pointer;" onchange="updateGateSelection(this.value)">
          <?php foreach ($gates as $g): ?>
            <option value="<?= $g['id'] ?>" <?= ((int)$g['id'] === $gateId) ? 'selected' : '' ?> data-allowed="<?= e($g['allowed_categories'] ?? 'all') ?>">
              <?= e($g['name']) ?> (<?= strtoupper($g['allowed_categories'] ?? 'ALL') ?>)
            </option>
          <?php endforeach; ?>
        </select>
      </div>

      <div id="gateCategoryBadge" class="badge badge-info" style="font-size:0.75rem;padding:6px 12px;border-radius:20px;">
        Allowed: <?= strtoupper(e($currentGate['allowed_categories'] ?? 'ALL')) ?>
      </div>
    </div>
  </div>
</div>

<!-- Full-Screen Glass QR Scan Result Overlay -->
<div id="scanResultBanner" class="ds-scan-overlay" role="dialog" aria-modal="true" aria-live="assertive" style="display:none;">
</div>

<div class="scanner-container" style="display:grid;grid-template-columns:1.2fr 1fr;gap:24px;">
  <!-- Left Side: Live Scanner Box & Camera Controls -->
  <div>
    <div class="card" style="padding:0;overflow:hidden;background:#09090B;border:1px solid #27272A;border-radius:14px;box-shadow:0 10px 25px rgba(0,0,0,0.3);">
      <!-- Camera Bar -->
      <div style="padding:12px 18px;background:#18181B;display:flex;align-items:center;justify-content:space-between;border-bottom:1px solid #27272A;flex-wrap:wrap;gap:10px;">
        <div style="display:flex;align-items:center;gap:10px;">
          <div style="display:flex;align-items:center;gap:6px;color:#FFFFFF;font-size:0.86rem;font-weight:700;">
            <span id="cameraStatusDot" style="width:8px;height:8px;border-radius:50%;background:#71717A;display:inline-block;"></span>
            <span id="cameraStatusText">Camera Inactive</span>
          </div>

          <!-- Camera Selector Dropdown -->
          <select id="cameraSourceSelect" style="display:none;background:#27272A;color:#FFFFFF;border:1px solid #3F3F46;border-radius:6px;padding:4px 8px;font-size:0.78rem;outline:none;cursor:pointer;max-width:180px;">
            <option value="">Detecting cameras...</option>
          </select>
        </div>

        <div style="display:flex;gap:8px;flex-wrap:wrap;">
          <button id="scanImageBtn" type="button" class="btn btn-secondary btn-sm" onclick="document.getElementById('qrImageFileInput').click()" style="background:#27272A;color:#FFFFFF;border-color:#3F3F46;padding:5px 10px;" title="Scan QR from image file">
            <?= svgIcon('upload', 13) ?>
            <span style="font-size:0.78rem;">Scan Image</span>
          </button>
          <input type="file" id="qrImageFileInput" accept="image/*" style="display:none;" onchange="scanQrFromImageFile(this)">
          <input type="file" id="qrNativeCameraInput" accept="image/*" capture="environment" style="display:none;" onchange="scanQrFromImageFile(this)">
          <button id="switchFacingBtn" type="button" class="btn btn-secondary btn-sm" style="display:none;background:#27272A;color:#FFFFFF;border-color:#3F3F46;padding:5px 10px;" title="Switch Front/Rear Camera">
            <?= svgIcon('refresh', 13) ?>
            <span style="font-size:0.78rem;">Flip</span>
          </button>
          <button id="toggleCameraBtn" type="button" class="btn btn-primary btn-sm" style="padding:6px 16px;">
            Start Camera
          </button>
        </div>
      </div>

      <!-- Video Feed & Centered Scan Viewport -->
      <div class="scanner-box" id="scannerViewport">
        <div id="reader"></div>
        <div class="scanner-reticle" id="scannerReticle" style="display:none;" aria-hidden="true">
          <div class="scanner-reticle-box">
            <span class="sc-corner sc-tl"></span>
            <span class="sc-corner sc-tr"></span>
            <span class="sc-corner sc-bl"></span>
            <span class="sc-corner sc-br"></span>
            <div class="scanner-laser" id="scannerLaser"></div>
          </div>
          <div class="scanner-reticle-tip">Align QR code inside the frame</div>
        </div>
        
        <div id="cameraStandby">
          <div style="width:72px;height:72px;border-radius:50%;background:rgba(255,122,0,0.12);color:#FF7A00;display:flex;align-items:center;justify-content:center;margin:0 auto 16px;box-shadow:0 0 20px rgba(255,122,0,0.2);">
            <?= svgIcon('qr', 38) ?>
          </div>
          <div style="font-size:1.15rem;font-weight:700;color:#FFFFFF;margin-bottom:6px;">High-Speed QR Scanner</div>
          <p style="font-size:0.85rem;max-width:320px;margin:0 auto 18px;color:#9CA3AF;">
            Tap <strong>Enable Camera</strong> for live scanning, or <strong>Take QR Photo</strong> on any phone.
          </p>
          <div style="display:flex;gap:10px;justify-content:center;flex-wrap:wrap;">
            <button type="button" onclick="startCamera()" class="btn btn-primary">
              <?= svgIcon('eye', 16) ?> Enable Camera
            </button>
            <button type="button" onclick="document.getElementById('qrNativeCameraInput').click()" class="btn btn-secondary" style="background:#27272A;color:#FFFFFF;border-color:#3F3F46;">
              📷 Take QR Photo
            </button>
          </div>
        </div>

        <!-- Camera Error Notification inside viewport -->
        <div id="cameraErrorBanner" style="display:none;position:absolute;bottom:12px;left:12px;right:12px;background:rgba(220,38,38,0.92);color:#FFF;padding:10px 14px;border-radius:8px;font-size:0.82rem;font-weight:600;z-index:10;backdrop-filter:blur(6px);">
          <div style="display:flex;align-items:center;gap:8px;">
            <?= svgIcon('alert', 16) ?>
            <span id="cameraErrorMessage" style="flex:1;">Camera access permission needed</span>
            <button type="button" onclick="document.getElementById('cameraErrorBanner').style.display='none'" style="background:transparent;border:none;color:#FFF;cursor:pointer;padding:2px 6px;">&times;</button>
          </div>
        </div>
      </div>
    </div>

    <!-- Manual Keypad & Guest Name/Phone Search -->
    <div class="card" style="margin-top:20px;">
      <div class="card-header" style="display:flex;justify-content:space-between;align-items:center;">
        <div>
          <h3 class="card-title">Manual Guest & Token Lookup</h3>
          <p style="font-size:0.8rem;color:var(--text-muted);margin:2px 0 0;">Search by QR token, reference code, guest name or phone</p>
        </div>
        <span class="badge badge-secondary" style="font-size:0.75rem;">Instant Verification</span>
      </div>
      <div class="card-body">
        <form id="manualVerifyForm" onsubmit="event.preventDefault(); submitManualVerify();" style="position:relative;">
          <div style="display:flex;gap:10px;">
            <div style="flex:1;position:relative;">
              <input type="text" id="manualTokenInput" class="form-control" placeholder="Type token, ref code, or search guest name / phone..." style="font-size:0.92rem;font-weight:600;padding-right:32px;" autocomplete="off" oninput="handleManualSearchInput(this.value)">
              <div id="manualSearchSpinner" style="display:none;position:absolute;right:10px;top:50%;transform:translateY(-50%);width:16px;height:16px;border:2px solid rgba(255,122,0,0.3);border-top-color:#FF7A00;border-radius:50%;animation:spin 0.6s linear infinite;"></div>
            </div>
            <button type="submit" class="btn btn-primary" style="padding:10px 22px;">
              <?= svgIcon('check', 16) ?> Verify
            </button>
          </div>

          <!-- Live Autocomplete Dropdown -->
          <div id="guestSearchResults" style="display:none;position:absolute;top:100%;left:0;right:80px;background:var(--glass-strong, #fff);border:1px solid var(--ds-border);border-radius:10px;margin-top:4px;box-shadow:var(--glass-shadow);z-index:50;max-height:240px;overflow-y:auto;">
          </div>
        </form>
      </div>
    </div>
  </div>

  <!-- Right Side: Real-time Verification Result Card & Station Audit Log -->
  <div>
    <!-- Result Card -->
    <div class="card" id="resultCard" style="min-height:360px;display:flex;flex-direction:column;align-items:center;justify-content:center;text-align:center;padding:28px 24px;border-radius:14px;transition:all 0.3s ease;">
      <div id="resultStandby">
        <div style="width:76px;height:76px;border-radius:50%;background:rgba(255,122,0,0.06);border:2px dashed rgba(255,122,0,0.3);display:flex;align-items:center;justify-content:center;margin:0 auto 16px;color:#FF7A00;">
          <?= svgIcon('qr', 38) ?>
        </div>
        <h4 style="font-weight:800;color:var(--text-primary);margin-bottom:6px;font-size:1.15rem;">Ready to Scan</h4>
        <p style="font-size:0.86rem;color:var(--text-secondary);max-width:280px;margin:0 auto;line-height:1.5;">
          Point the camera at an attendee's QR pass or select a guest from the manual search.
        </p>
      </div>

      <div id="resultContent" style="display:none;width:100%;">
        <!-- Injected dynamically via JS -->
      </div>
    </div>

    <!-- Station Audit History -->
    <div class="card" style="margin-top:20px;border-radius:14px;">
      <div class="card-header" style="display:flex;justify-content:space-between;align-items:center;">
        <div>
          <h3 class="card-title">Live Station Activity</h3>
          <p style="font-size:0.78rem;color:var(--text-muted);margin:0;">Recent scan verification history</p>
        </div>
        <span class="badge badge-secondary" id="sessionCountBadge">0 scans</span>
      </div>
      <div class="card-body" style="padding:8px 12px;max-height:260px;overflow-y:auto;" id="sessionLogList">
        <p style="text-align:center;color:var(--text-muted);font-size:0.82rem;padding:24px 0;" id="emptyLogMsg">
          No scans recorded in this verification session yet.
        </p>
      </div>
    </div>
  </div>
</div>

<!-- html5-qrcode Library -->
<script src="assets/js/html5-qrcode.min.js"></script>

<script>
let html5QrCode = null;
let isCameraActive = false;
let sessionScanCount = 0;
let isVerifying = false; // Mutex lock preventing concurrent duplicate scanning
let searchDebounceTimer = null;
let currentCameraId = null;
let currentFacingMode = "environment"; // default to rear camera

function updateGateSelection(gateId) {
  const select = document.getElementById('gateSelect');
  const opt = select.options[select.selectedIndex];
  const allowed = opt.getAttribute('data-allowed') || 'all';
  document.getElementById('gateCategoryBadge').textContent = 'Allowed: ' + allowed.toUpperCase();
}

let userSelectedCamera = false;

// Camera device enumeration (called ONLY after camera permission is granted so mobile browsers never lock on page load)
async function discoverCameras() {
  const cameraSelect = document.getElementById('cameraSourceSelect');
  const flipBtn = document.getElementById('switchFacingBtn');
  if (!navigator.mediaDevices || !navigator.mediaDevices.enumerateDevices) return;

  try {
    const all = await navigator.mediaDevices.enumerateDevices();
    const devices = all.filter(d => d.kind === 'videoinput' && d.deviceId);
    if (devices.length > 0) {
      cameraSelect.innerHTML = '';
      devices.forEach((dev, idx) => {
        const option = document.createElement('option');
        option.value = dev.deviceId;
        option.text = dev.label || `Camera ${idx + 1}`;
        if (currentCameraId && dev.deviceId === currentCameraId) option.selected = true;
        cameraSelect.appendChild(option);
      });
      cameraSelect.style.display = 'inline-block';
      if (devices.length > 1) {
        flipBtn.style.display = 'inline-flex';
      }
      cameraSelect.onchange = function() {
        currentCameraId = this.value;
        userSelectedCamera = true;
        if (isCameraActive) {
          stopCamera().then(() => startCamera());
        }
      };
    }
  } catch (err) {
    console.log("Camera discovery note:", err);
  }
}

function toggleCamera() {
  if (isCameraActive) {
    stopCamera();
  } else {
    startCamera();
  }
}

function getQrScannerConfig() {
  return {
    fps: 10,
    disableFlip: false
  };
}

function createFreshScanner() {
  if (html5QrCode) {
    try { html5QrCode.clear(); } catch (e) {}
  }
  const readerEl = document.getElementById('reader');
  if (readerEl) readerEl.innerHTML = '';
  const ctorCfg = { verbose: false };
  if (typeof Html5QrcodeSupportedFormats !== 'undefined') {
    ctorCfg.formatsToSupport = [Html5QrcodeSupportedFormats.QR_CODE];
  }
  html5QrCode = new Html5Qrcode("reader", ctorCfg);
  return html5QrCode;
}

async function startCamera() {
  const reticle = document.getElementById('scannerReticle');
  const standby = document.getElementById('cameraStandby');
  const btn = document.getElementById('toggleCameraBtn');
  const statusDot = document.getElementById('cameraStatusDot');
  const statusText = document.getElementById('cameraStatusText');
  const errBanner = document.getElementById('cameraErrorBanner');

  errBanner.style.display = 'none';

  if (typeof Html5Qrcode === 'undefined') {
    document.getElementById('cameraErrorMessage').textContent = 'QR scanner library failed to load. Please reload the page.';
    errBanner.style.display = 'block';
    return;
  }

  const isSecure = window.isSecureContext || location.protocol === 'https:' || location.hostname === 'localhost' || location.hostname === '127.0.0.1';
  if (!isSecure || !navigator.mediaDevices || !navigator.mediaDevices.getUserMedia) {
    document.getElementById('cameraErrorMessage').innerHTML =
      'Live phone camera requires <strong>HTTPS</strong>. Open via <strong>https://</strong> or tap <strong>📷 Take QR Photo</strong> to scan with your phone camera.';
    errBanner.style.display = 'block';
    return;
  }

  btn.disabled = true;
  statusText.textContent = 'Opening Camera...';

  const config = getQrScannerConfig();
  const attempts = [];
  if (userSelectedCamera && currentCameraId) {
    attempts.push(currentCameraId);
  }
  // Always prefer rear camera via facingMode first on mobile
  attempts.push({ facingMode: currentFacingMode });
  attempts.push({ facingMode: currentFacingMode === 'environment' ? 'user' : 'environment' });

  let started = false;
  let lastErr = null;
  for (const constraint of attempts) {
    try {
      const scanner = createFreshScanner();
      await scanner.start(constraint, config, onScanSuccess, () => {});
      started = true;
      break;
    } catch (e) {
      lastErr = e;
    }
  }

  // Final fallback: enumerate cameras explicitly if facingMode constraints failed
  if (!started) {
    try {
      const cams = await Html5Qrcode.getCameras();
      if (cams && cams.length > 0) {
        const rear = cams.find(d => /back|rear|environment/i.test(d.label || '')) || cams[0];
        const scanner = createFreshScanner();
        await scanner.start(rear.id, config, onScanSuccess, () => {});
        currentCameraId = rear.id;
        started = true;
      }
    } catch (e) {
      lastErr = e;
    }
  }

  btn.disabled = false;

  if (started) {
    isCameraActive = true;
    standby.style.display = 'none';
    if (reticle) reticle.style.display = 'flex';
    // Ensure iOS Safari plays video inline without fullscreen jump
    const vid = document.querySelector('#reader video');
    if (vid) {
      vid.setAttribute('playsinline', 'true');
      vid.setAttribute('webkit-playsinline', 'true');
      vid.muted = true;
    }
    btn.textContent = 'Stop Camera';
    btn.classList.replace('btn-primary', 'btn-danger');
    statusDot.style.background = '#059669';
    statusDot.style.boxShadow = '0 0 8px #059669';
    statusText.textContent = 'Camera Active (Scanning)';
    discoverCameras();
  } else {
    isCameraActive = false;
    statusText.textContent = 'Camera Inactive';
    const rawMsg = (lastErr && lastErr.message) ? lastErr.message : String(lastErr || 'Permission denied');
    document.getElementById('cameraErrorMessage').innerHTML =
      'Camera could not open (' + escapeHtml(rawMsg) + '). Allow camera permission in browser settings, or tap <strong>📷 Take QR Photo</strong>.';
    errBanner.style.display = 'block';
    if (window.Toast) {
      window.Toast.warning("Camera blocked or unavailable. Tap 'Take QR Photo' to scan with your phone camera.");
    }
  }
}

async function stopCamera() {
  if (html5QrCode && isCameraActive) {
    try {
      await html5QrCode.stop();
    } catch (e) {}
  }
  isCameraActive = false;
  document.getElementById('cameraStandby').style.display = 'flex';
  const reticle = document.getElementById('scannerReticle');
  if (reticle) reticle.style.display = 'none';
  const btn = document.getElementById('toggleCameraBtn');
  btn.textContent = 'Start Camera';
  btn.classList.replace('btn-danger', 'btn-primary');
  const statusDot = document.getElementById('cameraStatusDot');
  statusDot.style.background = '#71717A';
  statusDot.style.boxShadow = 'none';
  document.getElementById('cameraStatusText').textContent = 'Camera Inactive';
}

async function scanQrFromImageFile(inputEl) {
  const file = inputEl && inputEl.files && inputEl.files[0];
  if (!file) return;
  const errBanner = document.getElementById('cameraErrorBanner');
  errBanner.style.display = 'none';
  try {
    if (isCameraActive) await stopCamera();
    if (!html5QrCode) {
      html5QrCode = new Html5Qrcode("reader", { verbose: false });
    }
    const decodedText = await html5QrCode.scanFile(file, false);
    onScanSuccess(decodedText);
  } catch (err) {
    document.getElementById('cameraErrorMessage').textContent = 'No readable QR code found in the selected image.';
    errBanner.style.display = 'block';
    if (window.Toast) window.Toast.error('Could not decode a QR code from that image.');
  } finally {
    inputEl.value = '';
  }
}

document.getElementById('toggleCameraBtn').addEventListener('click', toggleCamera);

// Camera Flip Switch
document.getElementById('switchFacingBtn').addEventListener('click', async () => {
  const cameraSelect = document.getElementById('cameraSourceSelect');
  if (cameraSelect.options.length > 1) {
    const nextIdx = (cameraSelect.selectedIndex + 1) % cameraSelect.options.length;
    cameraSelect.selectedIndex = nextIdx;
    currentCameraId = cameraSelect.value;
    if (isCameraActive) {
      await stopCamera();
      await startCamera();
    }
  } else {
    currentFacingMode = (currentFacingMode === "environment") ? "user" : "environment";
    if (isCameraActive) {
      await stopCamera();
      await startCamera();
    }
  }
});

// Stop camera gracefully when leaving the page to free hardware
window.addEventListener('beforeunload', () => {
  if (isCameraActive && html5QrCode) {
    try { html5QrCode.stop(); } catch (e) {}
  }
});
window.addEventListener('pagehide', () => {
  if (isCameraActive && html5QrCode) {
    try { html5QrCode.stop(); } catch (e) {}
  }
});

function extractTokenFromScan(decodedText) {
  const raw = (decodedText || '').trim();
  if (!raw) return '';
  try {
    const url = new URL(raw, window.location.origin);
    const paramToken = url.searchParams.get('token') || url.searchParams.get('g');
    if (paramToken) return paramToken.trim();
  } catch (e) {}
  const m = raw.match(/[?&](?:token|g)=([^&#]+)/i);
  if (m && m[1]) {
    try { return decodeURIComponent(m[1]).trim(); } catch (e) { return m[1].trim(); }
  }
  return raw;
}

function onScanSuccess(decodedText) {
  // Concurrency guard: debounce rapid scans
  if (isVerifying) return;
  const token = extractTokenFromScan(decodedText);
  if (!token) return;
  verifyPassToken(token);
}

function submitManualVerify() {
  const val = document.getElementById('manualTokenInput').value.trim();
  if (!val) {
    if (window.Toast) window.Toast.warning('Please enter a pass token, reference code, or guest name.');
    return;
  }
  document.getElementById('guestSearchResults').style.display = 'none';
  verifyPassToken(val);
}

function verifyPassToken(token) {
  if (!token || isVerifying) return;
  isVerifying = true;

  const eventId = <?= (int)$eventId ?>;
  const gateId = document.getElementById('gateSelect').value;

  const resultStandby = document.getElementById('resultStandby');
  const resultContent = document.getElementById('resultContent');
  const resultCard = document.getElementById('resultCard');

  resultStandby.style.display = 'none';
  resultContent.style.display = 'block';
  resultCard.style.borderColor = 'var(--border-color)';
  resultContent.innerHTML = `
    <div style="padding:48px 0;">
      <div style="margin:0 auto 14px;width:38px;height:38px;border:3px solid rgba(255,122,0,0.2);border-top-color:#FF7A00;border-radius:50%;animation:spin 0.7s linear infinite;"></div>
      <div style="font-weight:700;color:var(--text-primary);font-size:0.95rem;">Verifying Pass in Registry...</div>
      <div style="font-size:0.8rem;color:var(--text-muted);margin-top:4px;">Checking anti-passback and gate clearance</div>
    </div>
  `;

  fetch(`api/verify.php?token=${encodeURIComponent(token)}&event_id=${eventId}&gate_id=${gateId}`, {
    credentials: 'same-origin'
  })
    .then(async res => {
      const txt = await res.text();
      try {
        return JSON.parse(txt);
      } catch (e) {
        throw new Error(`HTTP ${res.status}: Server returned non-JSON response`);
      }
    })
    .then(data => {
      renderVerificationResult(data, token);
    })
    .catch(err => {
      resultContent.innerHTML = `
        <div style="color:var(--danger);font-weight:700;padding:24px 0;">
          <div style="font-size:1.1rem;margin-bottom:6px;">Verification Service Error</div>
          <p style="font-size:0.84rem;color:var(--text-secondary);">${escapeHtml(err && err.message ? err.message : 'Could not reach the verification service. Please try again.')}</p>
        </div>
      `;
    })
    .finally(() => {
      // Debounce window to unlock scanner for next pass
      setTimeout(() => {
        isVerifying = false;
      }, 1200);
    });
}

let scanBannerActive = false;

function showScanBanner(kind, title, subtitle, extraHtml) {
  const banner = document.getElementById('scanResultBanner');
  if (!banner) return;
  scanBannerActive = true;

  // Pause active camera while overlay is visible so it does not double-scan
  if (isCameraActive) {
    stopCamera();
  }

  const isSuccess = kind === 'success';
  const stateCls = isSuccess ? 'is-success' : 'is-error';
  const iconSvg = isSuccess
    ? '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24"><path d="M5 12.5l4.5 4.5L19 7.5"/></svg>'
    : '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24"><path d="M6 6l12 12M18 6L6 18"/></svg>';

  banner.style.display = 'flex';
  document.body.style.overflow = 'hidden';
  banner.innerHTML = `
    <div class="ds-scan-card">
      <div class="ds-scan-icon ${stateCls}">${iconSvg}</div>
      <h2 class="ds-scan-title ${stateCls}">${escapeHtml(title)}</h2>
      ${subtitle ? `<p class="ds-scan-sub">${subtitle}</p>` : ''}
      ${extraHtml ? `<div class="ds-scan-meta">${extraHtml}</div>` : '<div class="ds-scan-meta"></div>'}
      <button type="button" class="ds-btn ds-btn-primary" id="scanAnotherBtn" onclick="scanAnotherQrCode()" style="width:100%;height:44px;font-size:15px;">
        Scan another QR code
      </button>
    </div>
  `;
  const btn = document.getElementById('scanAnotherBtn');
  if (btn) setTimeout(() => btn.focus(), 60);
}

function scanAnotherQrCode() {
  const banner = document.getElementById('scanResultBanner');
  if (banner) {
    banner.style.display = 'none';
    banner.innerHTML = '';
  }
  document.body.style.overflow = '';
  scanBannerActive = false;
  isVerifying = false;

  const standby = document.getElementById('resultStandby');
  const content = document.getElementById('resultContent');
  const card = document.getElementById('resultCard');
  if (standby) standby.style.display = 'block';
  if (content) { content.style.display = 'none'; content.innerHTML = ''; }
  if (card) card.style.borderColor = '';

  startCamera();
}

document.addEventListener('keydown', (e) => {
  if (e.key === 'Escape' && scanBannerActive) {
    scanAnotherQrCode();
  }
});

function renderVerificationResult(data, token) {
  const resultContent = document.getElementById('resultContent');
  const resultCard = document.getElementById('resultCard');
  sessionScanCount++;
  document.getElementById('sessionCountBadge').textContent = `${sessionScanCount} scans`;
  document.getElementById('emptyLogMsg')?.remove();

  const d = data.data || {};

  if (data.status === 'VALID') {
    if (window.playChime) window.playChime('success');
    resultCard.style.borderColor = 'rgba(5,150,105,0.4)';

    const guestSubtitle = d.guest_name
      ? `<strong>${escapeHtml(d.guest_name)}</strong>${d.guest_category ? ' &bull; ' + escapeHtml(d.guest_category) : ''}`
      : '';
    const extraInfo = `<div style="font-size:0.85rem;color:#374151;">Admitted ${d.checked_in_attendees || 1} guest(s) &bull; ${escapeHtml(d.entrance_gate || 'Main Gate')}</div>`;
    showScanBanner('success', 'Thanks for coming', guestSubtitle, extraInfo);

    resultContent.innerHTML = `
      <div style="width:64px;height:64px;border-radius:50%;background:rgba(5,150,105,0.12);color:#059669;display:flex;align-items:center;justify-content:center;margin:0 auto 12px;">
        <svg xmlns="http://www.w3.org/2000/svg" width="34" height="34" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3" stroke-linecap="round" stroke-linejoin="round"><polyline points="20 6 9 17 4 12"/></svg>
      </div>
      <h3 style="font-size:1.25rem;font-weight:800;color:#059669;margin-bottom:4px;">Thanks for coming</h3>
      <div style="font-size:1.05rem;font-weight:700;color:var(--text-primary);margin-bottom:10px;">${escapeHtml(d.guest_name || '')}</div>
      <div style="font-size:0.82rem;color:var(--text-muted);">${escapeHtml(d.entrance_gate || 'Main Gate')} &bull; ${escapeHtml(d.checked_in_at || '')}</div>
    `;

    appendSessionLog(d.guest_name || 'Guest', 'CHECKED IN', '#059669', d.guest_category);
  }
  else if (data.status === 'DUPLICATE') {
    if (window.playChime) window.playChime('error');
    resultCard.style.borderColor = 'rgba(220,38,38,0.4)';

    const safeGuestName = escapeHtml(d.guest_name || '');
    const scanTime = d.first_checked_in_at ? escapeHtml(d.first_checked_in_at) : '';
    const checkinId = d.check_in_id || 0;
    const invId = d.invitation_id || 0;

    const dupSubtitle = safeGuestName
      ? `${safeGuestName}${scanTime ? ' — scanned at ' + scanTime : ''}`
      : (scanTime ? `Original scan time: ${scanTime}` : 'This pass has already been checked in.');
    const reverseHtml = `
      <div style="margin-top:8px;">
        <button type="button" class="btn btn-secondary btn-sm" onclick="reversePassFromScanner(${checkinId}, ${invId}, '${safeGuestName.replace(/'/g, "\\'")}', '${token.replace(/'/g, "\\'")}')" style="color:#B91C1C;border-color:rgba(220,38,38,0.35);">
          Reverse check-in
        </button>
      </div>
    `;
    showScanBanner('error', 'Already scanned', dupSubtitle, reverseHtml);

    resultContent.innerHTML = `
      <div style="width:64px;height:64px;border-radius:50%;background:rgba(220,38,38,0.12);color:#DC2626;display:flex;align-items:center;justify-content:center;margin:0 auto 12px;">
        <svg xmlns="http://www.w3.org/2000/svg" width="34" height="34" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3" stroke-linecap="round" stroke-linejoin="round"><line x1="18" y1="6" x2="6" y2="18"/><line x1="6" y1="6" x2="18" y2="18"/></svg>
      </div>
      <h3 style="font-size:1.25rem;font-weight:800;color:#DC2626;margin-bottom:4px;">Already scanned</h3>
      <div style="font-size:1rem;font-weight:700;color:var(--text-primary);margin-bottom:6px;">${safeGuestName}</div>
      <div style="font-size:0.82rem;color:var(--text-muted);">First scanned: <strong>${scanTime || 'Earlier'}</strong></div>
    `;

    appendSessionLog(d.guest_name || 'Duplicate Pass', 'ALREADY SCANNED', '#DC2626', d.guest_category);
  }
  else if (data.status === 'UNAUTHORIZED_CATEGORY') {
    if (window.playChime) window.playChime('error');
    resultCard.style.borderColor = 'rgba(220,38,38,0.4)';
    showScanBanner('error', 'Invalid QR code', `${escapeHtml(d.guest_name || '')} — not authorized for ${escapeHtml(d.entrance_gate || 'this gate')}`, '');

    resultContent.innerHTML = `
      <h3 style="font-weight:800;color:#DC2626;margin-bottom:4px;">Gate Restriction</h3>
      <div style="font-size:0.95rem;color:var(--text-secondary);">${escapeHtml(d.guest_name || '')} (${escapeHtml(d.guest_category || '')})</div>
    `;

    appendSessionLog(d.guest_name, 'WRONG GATE', '#DC2626', d.guest_category);
  }
  else if (data.status === 'WRONG_EVENT') {
    if (window.playChime) window.playChime('error');
    resultCard.style.borderColor = 'rgba(220,38,38,0.4)';
    showScanBanner('error', 'Invalid QR code', `Pass belongs to another event: ${escapeHtml(d.event_title || '')}`, '');

    resultContent.innerHTML = `
      <h3 style="font-weight:800;color:#DC2626;margin-bottom:4px;">Wrong Event Pass</h3>
      <div style="font-size:0.95rem;color:var(--text-secondary);">${escapeHtml(d.event_title || '')}</div>
    `;

    appendSessionLog(d.guest_name || 'Cross-Event Pass', 'WRONG EVENT', '#DC2626');
  }
  else if (data.status === 'REVOKED') {
    if (window.playChime) window.playChime('error');
    resultCard.style.borderColor = 'rgba(220,38,38,0.4)';
    showScanBanner('error', 'Invalid QR code', `This pass has been revoked${d.guest_name ? ' (' + escapeHtml(d.guest_name) + ')' : ''}.`, '');

    resultContent.innerHTML = `
      <h3 style="font-weight:800;color:#DC2626;margin-bottom:4px;">Revoked Pass</h3>
      <div style="font-size:0.95rem;color:var(--text-secondary);">${escapeHtml(d.guest_name || '')}</div>
    `;

    appendSessionLog(d.guest_name || 'Revoked Pass', 'REVOKED', '#DC2626');
  }
  else {
    // INVALID
    if (window.playChime) window.playChime('error');
    resultCard.style.borderColor = 'rgba(220,38,38,0.4)';
    showScanBanner('error', 'Invalid QR code', 'This QR code was not found in the guest registry.', '');

    resultContent.innerHTML = `
      <div style="width:64px;height:64px;border-radius:50%;background:rgba(220,38,38,0.12);color:#DC2626;display:flex;align-items:center;justify-content:center;margin:0 auto 12px;">
        <svg xmlns="http://www.w3.org/2000/svg" width="34" height="34" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3" stroke-linecap="round" stroke-linejoin="round"><line x1="18" y1="6" x2="6" y2="18"/><line x1="6" y1="6" x2="18" y2="18"/></svg>
      </div>
      <h3 style="font-weight:800;color:#DC2626;margin-bottom:4px;">Invalid QR code</h3>
      <p style="font-size:0.84rem;color:var(--text-secondary);margin:0;">Unrecognized token.</p>
    `;

    appendSessionLog(token.substring(0, 16), 'INVALID', '#DC2626');
  }

  document.getElementById('manualTokenInput').value = '';
}

// Live Autocomplete Guest Lookup
function handleManualSearchInput(val) {
  clearTimeout(searchDebounceTimer);
  const dropdown = document.getElementById('guestSearchResults');
  const spinner = document.getElementById('manualSearchSpinner');

  const trimmed = val.trim();
  if (trimmed.length < 2) {
    dropdown.style.display = 'none';
    spinner.style.display = 'none';
    return;
  }

  spinner.style.display = 'block';
  searchDebounceTimer = setTimeout(() => {
    fetch(`api/search_guest.php?event_id=<?= (int)$eventId ?>&q=${encodeURIComponent(trimmed)}`)
      .then(r => r.json())
      .then(res => {
        spinner.style.display = 'none';
        const items = res.results || [];
        if (items.length === 0) {
          dropdown.innerHTML = `<div style="padding:12px 14px;color:var(--text-muted);font-size:0.82rem;">No matching guests found. Press Verify to search token directly.</div>`;
          dropdown.style.display = 'block';
          return;
        }

        dropdown.innerHTML = items.map(g => `
          <div onclick="selectSearchedGuest('${escapeHtml(g.qr_token || g.reference_code || g.phone)}')" style="padding:10px 14px;border-bottom:1px solid var(--border-color);cursor:pointer;display:flex;justify-content:space-between;align-items:center;" onmouseover="this.style.background='var(--surface-3, #f4f4f5)'" onmouseout="this.style.background='transparent'">
            <div>
              <div style="font-weight:700;font-size:0.88rem;color:var(--text-primary);">${escapeHtml(g.full_name)}</div>
              <div style="font-size:0.75rem;color:var(--text-muted);">${escapeHtml(g.phone || '')} &bull; ${escapeHtml(g.reference_code || '')}</div>
            </div>
            <div style="display:flex;align-items:center;gap:6px;">
              <span class="badge" style="background:${g.category_color || '#3b82f6'};color:#fff;font-size:0.7rem;padding:2px 8px;">${escapeHtml(g.category_name || 'Regular')}</span>
              ${g.is_checked_in ? '<span class="badge badge-warning" style="font-size:0.7rem;">Checked-In</span>' : '<span class="badge badge-success" style="font-size:0.7rem;">Ready</span>'}
            </div>
          </div>
        `).join('');
        dropdown.style.display = 'block';
      })
      .catch(() => {
        spinner.style.display = 'none';
      });
  }, 250);
}

function selectSearchedGuest(tokenOrRef) {
  document.getElementById('guestSearchResults').style.display = 'none';
  document.getElementById('manualTokenInput').value = tokenOrRef;
  verifyPassToken(tokenOrRef);
}

// Close search dropdown on click outside
document.addEventListener('click', (e) => {
  const form = document.getElementById('manualVerifyForm');
  if (form && !form.contains(e.target)) {
    document.getElementById('guestSearchResults').style.display = 'none';
  }
});

async function reversePassFromScanner(checkinId, invitationId, guestName, token) {
  const result = await window.showConfirmDialog({
    title: 'REVERSE CHECK-IN FOR RE-ENTRY',
    subtitle: 'Authorized Gate Officer Action',
    message: `Reverse check-in for <strong>${guestName}</strong>?<br><br>This will clear the previous admission and permit re-entry.`,
    confirmText: 'Reverse Check-in',
    cancelText: 'Keep As Duplicate',
    type: 'danger',
    input: true,
    inputLabel: 'Reason for Reversal (Required):',
    inputPlaceholder: 'e.g. Scanned wrong pass earlier, guest stepped out...',
    inputRequired: true
  });

  if (!result || !result.confirmed) return;

  const reason = (result.value || '').trim();
  if (!reason) {
    if (window.Toast) window.Toast.warning('A reason is required to reverse check-in.');
    return;
  }

  try {
    const fd = new URLSearchParams();
    if (checkinId) fd.append('check_in_id', checkinId);
    if (invitationId) fd.append('invitation_id', invitationId);
    fd.append('reason', reason);

    const res = await fetch('api/reverse_checkin.php', {
      method: 'POST',
      headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
      body: fd.toString()
    });
    const data = await res.json();

    if (data.success) {
      if (window.Toast) window.Toast.success(data.message || 'Check-in reversed successfully.');
      if (token) {
        verifyPassToken(token);
      }
    } else {
      if (window.Toast) window.Toast.error(data.message || 'Failed to reverse check-in.');
    }
  } catch (err) {
    if (window.Toast) window.Toast.error('Network error communicating with check-in reversal API.');
  }
}

function appendSessionLog(title, status, color, category) {
  const list = document.getElementById('sessionLogList');
  const now = new Date().toLocaleTimeString();
  const item = document.createElement('div');
  item.style.cssText = 'display:flex;justify-content:space-between;align-items:center;padding:8px 10px;border-bottom:1px solid var(--border-color);font-size:0.82rem;';
  item.innerHTML = `
    <div>
      <div style="font-weight:700;color:var(--text-primary);">${escapeHtml(title)}</div>
      <div style="font-size:0.72rem;color:var(--text-muted);">${now} ${category ? '&bull; ' + escapeHtml(category) : ''}</div>
    </div>
    <span class="badge" style="background:${color}18;color:${color};border:1px solid ${color}40;font-weight:700;font-size:0.74rem;">${status}</span>
  `;
  list.insertBefore(item, list.firstChild);
}

function escapeHtml(str) {
  if (!str) return '';
  return String(str)
    .replace(/&/g, '&amp;')
    .replace(/</g, '&lt;')
    .replace(/>/g, '&gt;')
    .replace(/"/g, '&quot;')
    .replace(/'/g, '&#039;');
}
</script>

<style>
#scannerViewport {
  position: relative;
  width: 100%;
  aspect-ratio: 4 / 3;
  min-height: 360px;
  max-height: 460px;
  background: #000000;
  overflow: hidden;
}
#reader {
  position: absolute;
  inset: 0;
  width: 100% !important;
  height: 100% !important;
}
#reader video {
  width: 100% !important;
  height: 100% !important;
  object-fit: cover !important;
  border-radius: 0 !important;
}
#reader #qr-shaded-region {
  border-color: rgba(0, 0, 0, 0.45) !important;
}
#cameraStandby {
  position: absolute;
  inset: 0;
  display: flex;
  flex-direction: column;
  align-items: center;
  justify-content: center;
  text-align: center;
  padding: 32px 24px;
  color: #A1A1AA;
  background: radial-gradient(circle at center, #141418 0%, #09090B 100%);
  z-index: 3;
}
.scanner-reticle {
  position: absolute;
  inset: 0;
  z-index: 4;
  pointer-events: none;
  display: flex;
  flex-direction: column;
  align-items: center;
  justify-content: center;
  gap: 12px;
}
.scanner-reticle-box {
  position: relative;
  width: min(240px, 68%);
  aspect-ratio: 1 / 1;
}
.sc-corner {
  position: absolute;
  width: 26px;
  height: 26px;
  border-color: #FF7A00;
  border-style: solid;
}
.sc-tl { top: 0; left: 0; border-width: 3px 0 0 3px; border-top-left-radius: 8px; }
.sc-tr { top: 0; right: 0; border-width: 3px 3px 0 0; border-top-right-radius: 8px; }
.sc-bl { bottom: 0; left: 0; border-width: 0 0 3px 3px; border-bottom-left-radius: 8px; }
.sc-br { bottom: 0; right: 0; border-width: 0 3px 3px 0; border-bottom-right-radius: 8px; }
.scanner-reticle-box .scanner-laser {
  position: absolute;
  left: 8px;
  right: 8px;
  top: 50%;
  height: 2px;
  background: linear-gradient(90deg, transparent, #FF7A00, transparent);
  box-shadow: 0 0 12px #FF7A00;
  animation: scannerSweep 2s ease-in-out infinite;
}
.scanner-reticle-tip {
  background: rgba(9, 9, 11, 0.72);
  color: #F4F4F5;
  font-size: 0.76rem;
  font-weight: 600;
  padding: 5px 12px;
  border-radius: 999px;
  border: 1px solid rgba(255, 255, 255, 0.14);
}
@keyframes scannerSweep {
  0%, 100% { transform: translateY(-90px); }
  50% { transform: translateY(90px); }
}
@keyframes spin {
  100% { transform: rotate(360deg); }
}
@media (max-width: 900px) {
  .scanner-container {
    grid-template-columns: 1fr !important;
  }
  #scannerViewport {
    aspect-ratio: 1 / 1;
    min-height: 320px;
  }
}
</style>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
