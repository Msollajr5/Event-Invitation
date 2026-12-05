<?php
$pageTitle = 'Overview';
$currentPage = 'dashboard';
require_once __DIR__ . '/config/db.php';
require_role(2);

$user = auth_user();
$userEvents = get_user_events();
$selectedEventId = (int)($_GET['event_id'] ?? get_active_event_id() ?? ($userEvents[0]['id'] ?? 0));

if ($selectedEventId > 0) {
    require_event_access($selectedEventId);
    $_SESSION['active_event_id'] = $selectedEventId;
}

$currentEvent = $selectedEventId > 0
    ? db_fetch_one("SELECT * FROM events WHERE id = :id", ['id' => $selectedEventId])
    : null;

require_once __DIR__ . '/api/dashboard_metrics.php';
$metrics = $selectedEventId > 0
    ? get_dashboard_metrics_data($selectedEventId, 'all')
    : [
        'kpis' => ['invited' => 0, 'checked_in' => 0, 'remaining' => 0, 'attendance_rate' => 0],
        'timeline' => ['range' => 'all', 'bucket_minutes' => 30, 'buckets' => [], 'labels' => [], 'counts' => []],
        'categories' => [],
        'recent' => []
    ];

$kpis = $metrics['kpis'];
$eventMetaParts = array_filter([
    $currentEvent['title'] ?? '',
    !empty($currentEvent['start_date']) ? date('M d, Y', strtotime($currentEvent['start_date'])) : '',
    $currentEvent['venue_name'] ?? ''
]);
$eventMetaLine = !empty($eventMetaParts) ? implode(' · ', $eventMetaParts) : 'No active event selected';

// Donut geometry (r=58 => circumference = 364.42)
$donutCirc = 364.4;
$donutDash = round($donutCirc * ($kpis['attendance_rate'] / 100), 1);

require_once __DIR__ . '/includes/header.php';
?>

<!-- 1. Header -->
<div class="ds-header">
  <div>
    <h1 class="ds-title">Overview</h1>
    <p class="ds-subtitle"><?= e($eventMetaLine) ?></p>
  </div>
  <div class="ds-header-actions">
    <?= ui_event_switcher($userEvents, $selectedEventId, 'dashboard.php') ?>
    <a href="scanner.php?event_id=<?= $selectedEventId ?>" class="ds-btn ds-btn-primary">
      <?= svgIcon('qr', 17) ?> Open scanner
    </a>
  </div>
</div>

<!-- 2. Four Equal KPI Cards -->
<div class="ds-kpi-grid">
  <?= ui_kpi_card('Invited', number_format($kpis['invited']), 'Registered guests') ?>
  <?= ui_kpi_card('Checked in', number_format($kpis['checked_in']), 'Scanned at venue') ?>
  <?= ui_kpi_card('Remaining', number_format($kpis['remaining']), 'Not arrived yet') ?>
  <?= ui_kpi_card('Attendance', $kpis['attendance_rate'] . '%', 'Of invited guests') ?>
</div>

<!-- 3. Row 1: Check-ins over time (1.7fr) + Overall attendance (1fr) -->
<div class="ds-charts-top">
  <?php
    $rangeToggle = '<div class="ds-segmented" id="timelineRangeToggle" role="group" aria-label="Time range">'
      . '<button type="button" class="ds-seg-btn" data-range="1h">1h</button>'
      . '<button type="button" class="ds-seg-btn" data-range="3h">3h</button>'
      . '<button type="button" class="ds-seg-btn is-active" data-range="all">All</button>'
      . '</div>';
    $timelineBody = '<div id="timelineChartBox" class="ds-cbox"><div class="ds-chart-empty">No check-ins yet</div></div>';
    echo ui_chart_card('Check-ins over time', $timelineBody, '', $rangeToggle);

    if ($kpis['invited'] > 0) {
        $donutArc = $kpis['attendance_rate'] > 0
          ? '<circle cx="75" cy="75" r="58" fill="none" stroke="#F97316" stroke-width="10" stroke-linecap="round" class="ds-dn" stroke-dasharray="' . $donutDash . ' ' . $donutCirc . '" transform="rotate(-90 75 75)"/>'
          : '';
        $donutBody = '<div class="ds-donutwrap">'
          . '<svg width="150" height="150" viewBox="0 0 150 150" role="img" aria-label="' . e($kpis['attendance_rate'] . ' percent attended') . '">'
          . '<circle cx="75" cy="75" r="58" fill="none" stroke="var(--ds-grid-line)" stroke-width="10"/>'
          . $donutArc
          . '<text x="75" y="80" text-anchor="middle" style="fill:var(--ds-ink);font-size:28px;font-weight:650;font-variant-numeric:tabular-nums;">' . e($kpis['attendance_rate'] . '%') . '</text>'
          . '<text x="75" y="98" text-anchor="middle" style="fill:var(--ds-ink-muted);font-size:11px;">checked in</text>'
          . '</svg>'
          . '<div class="ds-donut-legend-side">'
          . '<div><span class="ds-dot ds-dot-accent" style="margin-right:8px;"></span><b>' . number_format($kpis['checked_in']) . '</b> checked in</div>'
          . '<div><span class="ds-dot ds-dot-muted" style="margin-right:8px;"></span><b>' . number_format($kpis['remaining']) . '</b> remaining</div>'
          . '</div>'
          . '</div>';
    } else {
        $donutBody = '<div class="ds-chart-empty">No guests invited yet</div>';
    }
    echo ui_chart_card('Overall attendance', $donutBody);
  ?>
</div>

<!-- 4. Row 2: Attendance by category (slate bars) + Recent activity -->
<div class="ds-charts-bottom">
  <?php
    if (!empty($metrics['categories'])) {
        $barsHtml = '<div class="ds-bars">';
        foreach ($metrics['categories'] as $cat) {
            $pct = max(0, min(100, (int)($cat['pct'] ?? 0)));
            $barsHtml .= '<div class="ds-bar-row">'
              . '<span class="ds-bar-name" title="' . e($cat['name']) . '">' . e($cat['name']) . '</span>'
              . '<div class="ds-bar-track"><div class="ds-bar-fill" style="width:' . $pct . '%"></div></div>'
              . '<span class="ds-bar-val">' . number_format((int)$cat['admitted']) . ' / ' . number_format((int)$cat['invited']) . '</span>'
              . '</div>';
        }
        $barsHtml .= '</div>';
    } else {
        $barsHtml = '<div class="ds-chart-empty">No guest categories yet</div>';
    }
    echo ui_chart_card('Attendance by category', $barsHtml);

    if (empty($metrics['recent'])) {
        $recentHtml = '<div class="ds-chart-empty">No recent check-ins yet</div>';
    } else {
        $rowsHtml = '';
        foreach ($metrics['recent'] as $item) {
            $dotClass = $item['is_duplicate'] ? 'ds-dot-danger' : 'ds-dot-success';
            $metaLabel = $item['is_duplicate']
                ? ('Already scanned · ' . $item['time_ago'])
                : ($item['category'] . ' · ' . $item['time_ago']);
            $metaStyle = $item['is_duplicate'] ? ' style="color:var(--ds-danger);"' : '';
            $rowsHtml .= '<div class="ds-activity-row">'
              . '<div class="ds-activity-left">'
              . '<span class="ds-dot ' . $dotClass . '" aria-hidden="true"></span>'
              . '<span class="ds-activity-name">' . e($item['guest_name']) . '</span>'
              . '</div>'
              . '<div class="ds-activity-right"' . $metaStyle . '>' . e($metaLabel) . '</div>'
              . '</div>';
        }
        $recentHtml = '<div class="ds-activity-list">' . $rowsHtml . '</div>';
    }
    $viewAllLink = '<a href="attendance.php?event_id=' . $selectedEventId . '" class="ds-link">View all</a>';
    echo ui_chart_card('Recent activity', $recentHtml, '', $viewAllLink);
  ?>
</div>

<script>
(function () {
  const EVENT_ID = <?= (int)$selectedEventId ?>;
  const INITIAL = <?= json_encode($metrics, JSON_UNESCAPED_UNICODE) ?>;

  function drawTimeline(tl) {
    const box = document.getElementById('timelineChartBox');
    if (!box) return;

    const buckets = (tl && Array.isArray(tl.buckets)) ? tl.buckets : [];
    const n = buckets.length;
    const totalCount = buckets.reduce((sum, b) => sum + (Number(b.count) || 0), 0);

    if (!n || totalCount === 0) {
      box.innerHTML = '<div class="ds-chart-empty">No check-ins yet</div>';
      return;
    }

    const counts = buckets.map((b) => Number(b.count) || 0);
    const maxVal = Math.max.apply(null, counts);
    const top = Math.max(4, Math.ceil(maxVal / 4) * 4);
    const X0 = 44, X1 = 630, Y0 = 20, Y1 = 180;
    const W = (X1 - X0) / n;
    const H = Y1 - Y0;
    const nonZeroCount = counts.filter((c) => c > 0).length;
    const useBars = nonZeroCount < 8;

    const cx = (i) => X0 + W * i + W / 2;
    const cy = (val) => Y1 - (H * val) / top;

    let svg = '<svg class="ds-chart-svg" viewBox="0 0 640 226" role="img" aria-label="Check-ins over time">'
      + '<defs>'
      + '<linearGradient id="dsAreaGrad" x1="0" y1="0" x2="0" y2="1">'
      + '<stop offset="0" stop-color="#F97316" stop-opacity=".18"/>'
      + '<stop offset="1" stop-color="#F97316" stop-opacity="0"/>'
      + '</linearGradient>'
      + '<linearGradient id="dsBarGrad" x1="0" y1="0" x2="0" y2="1">'
      + '<stop offset="0" stop-color="#FB923C"/>'
      + '<stop offset="1" stop-color="#F97316"/>'
      + '</linearGradient>'
      + '</defs>';

    // 4 horizontal gridlines with integer Y-axis labels starting at 0
    for (let t = 0; t <= 4; t++) {
      const yy = Y1 - (H * t) / 4;
      const tickVal = Math.round((top * t) / 4);
      svg += `<line x1="${X0}" y1="${yy}" x2="${X1}" y2="${yy}" stroke="var(--ds-grid-line)"/>`
           + `<text x="${X0 - 10}" y="${yy + 4}" text-anchor="end">${tickVal}</text>`;
    }

    if (useBars) {
      counts.forEach((c, i) => {
        if (!c) return;
        const bw = Math.min(52, W * 0.5);
        const h = (H * c) / top;
        const xPos = cx(i) - bw / 2;
        const yPos = Y1 - h;
        svg += `<rect x="${xPos.toFixed(1)}" y="${yPos.toFixed(1)}" width="${bw.toFixed(1)}" height="${h.toFixed(1)}" rx="6" fill="url(#dsBarGrad)"/>`
             + `<text x="${cx(i).toFixed(1)}" y="${(yPos - 7).toFixed(1)}" text-anchor="middle" style="fill:var(--ds-ink);font-weight:600">${c}</text>`;
      });
    } else {
      let dPath = `M${cx(0).toFixed(1)} ${cy(counts[0]).toFixed(1)}`;
      for (let i = 1; i < n; i++) {
        const mx = ((cx(i - 1) + cx(i)) / 2).toFixed(1);
        dPath += ` C${mx} ${cy(counts[i - 1]).toFixed(1)} ${mx} ${cy(counts[i]).toFixed(1)} ${cx(i).toFixed(1)} ${cy(counts[i]).toFixed(1)}`;
      }
      svg += `<path class="ds-af" d="${dPath} L${cx(n - 1).toFixed(1)} ${Y1} L${cx(0).toFixed(1)} ${Y1}Z" fill="url(#dsAreaGrad)"/>`
           + `<path class="ds-ln" pathLength="1" d="${dPath}" fill="none" stroke="#F97316" stroke-width="2" stroke-linecap="round"/>`;
    }

    // Evenly spaced X-axis time labels
    const step = Math.max(1, Math.ceil(n / 6));
    for (let j = 0; j < n; j += step) {
      svg += `<text x="${cx(j).toFixed(1)}" y="206" text-anchor="middle">${buckets[j].start_label}</text>`;
    }

    // Invisible hover/tap hit targets per bucket
    for (let q = 0; q < n; q++) {
      svg += `<rect class="ds-hit" data-idx="${q}" x="${(X0 + W * q).toFixed(1)}" y="${Y0}" width="${W.toFixed(1)}" height="${H + 10}" fill="transparent"/>`;
    }

    svg += '</svg><div class="ds-tip" id="timelineTooltip"></div>';
    box.innerHTML = svg;

    const tip = document.getElementById('timelineTooltip');
    box.querySelectorAll('.ds-hit').forEach((rect) => {
      function showTip() {
        const idx = parseInt(rect.getAttribute('data-idx'), 10);
        const b = buckets[idx];
        if (!b || !tip) return;
        const c = Number(b.count) || 0;
        tip.textContent = `${b.start_label} to ${b.end_label} · ${c} ${c === 1 ? 'check-in' : 'check-ins'}`;
        const pct = Math.min(86, Math.max(14, (cx(idx) / 640) * 100));
        tip.style.left = pct + '%';
        tip.style.opacity = '1';
      }
      rect.addEventListener('mouseenter', showTip);
      rect.addEventListener('click', showTip);
      rect.addEventListener('mouseleave', () => { if (tip) tip.style.opacity = '0'; });
    });
  }

  drawTimeline(INITIAL.timeline);

  // 1h / 3h / All segmented toggle fetches real buckets and redraws
  const toggle = document.getElementById('timelineRangeToggle');
  if (toggle) {
    toggle.addEventListener('click', async (e) => {
      const btn = e.target.closest('[data-range]');
      if (!btn || !EVENT_ID) return;
      const range = btn.getAttribute('data-range');
      toggle.querySelectorAll('.ds-seg-btn').forEach((b) => b.classList.toggle('is-active', b === btn));
      try {
        const res = await fetch(`api/dashboard_metrics.php?event_id=${encodeURIComponent(EVENT_ID)}&range=${encodeURIComponent(range)}`);
        const json = await res.json();
        if (json && json.success && json.data) {
          drawTimeline(json.data.timeline);
        }
      } catch (err) {
        console.error('Failed to load timeline metrics:', err);
      }
    });
  }
})();
</script>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
