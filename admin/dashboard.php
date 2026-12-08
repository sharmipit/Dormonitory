<?php
require_once '../config/session.php';
require_admin(); // redirects to the management login when nobody is signed in
include('../config/db.php');

// Fetch admin name
$stmt = $pdo->prepare("SELECT first_name, last_name FROM admin WHERE admin_id = ?");
$stmt->execute([$_SESSION['admin_id']]);
$user = $stmt->fetch(PDO::FETCH_ASSOC);
$fullname = $user ? $user['first_name'] . ' ' . $user['last_name'] : 'Admin';

// Archived residents are not counted. If the archive column cannot be created, count everyone instead of crashing.
require_once '../config/schema.php';
$activeOnly = ensure_archive_column($pdo) ? ' AND archived_at IS NULL' : '';

// ── STAT 1: Total residents (archived residents are not counted) ──────────────
$totalResidents = (int) $pdo->query("SELECT COUNT(*) FROM resident WHERE 1=1" . $activeOnly)->fetchColumn();

// ── STAT 2: Occupancy % ───────────────────────────────────────────────────────
// Archiving frees a resident's room, so archived residents never hold a bed here
$totalCapacity = (int) $pdo->query("SELECT SUM(max_capacity) FROM room")->fetchColumn();
$totalAssigned = (int) $pdo->query("SELECT COUNT(*) FROM resident WHERE room_id IS NOT NULL" . $activeOnly)->fetchColumn();

// Calculate occupancy percentage; default to 0 if no capacity exists
$occupancyPct = $totalCapacity > 0
  ? round(($totalAssigned / $totalCapacity) * 100)
  : 0;

// Set occupancy status badge based on percentage thresholds
if ($occupancyPct >= 90)
  $occupancyBadge = 'Near full';
elseif ($occupancyPct >= 70)
  $occupancyBadge = 'Stable';
else
  $occupancyBadge = 'Available slots';

// ── STAT 3: Total visitors today ─────────────────────────────────────────────
$stmt = $pdo->query("SELECT COUNT(*) FROM visitor_log WHERE visit_date = CURDATE()");
$totalVisitors = (int) $stmt->fetchColumn();

// ── STAT 4: Available beds ────────────────────────────────────────────────────
$availableBeds = $totalCapacity - $totalAssigned;

// ── CHART: 7-day ins and outs ─────────────────────────────────────────────────
$stmt = $pdo->query("
  SELECT 
    DATE(log_time) AS day,
    SUM(log_type = 'inside') AS ins,
    SUM(log_type = 'outside') AS outs
  FROM resident_log
  WHERE log_time >= CURDATE() - INTERVAL 6 DAY
  GROUP BY DATE(log_time)
  ORDER BY day ASC
");
$rawTrend = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Build a full 7-day array with default 0 values
$trendData = [];
for ($i = 6; $i >= 0; $i--) {
  $date = date('Y-m-d', strtotime("-$i days"));
  $trendData[] = [
    'label' => date('D', strtotime($date)),
    'date' => $date,
    'ins' => 0,
    'outs' => 0,
  ];
}

// Merge actual DB results into the 7-day array
foreach ($rawTrend as $row) {
  foreach ($trendData as &$point) {
    if ($point['date'] === $row['day']) {
      $point['ins'] = (int) $row['ins'];
      $point['outs'] = (int) $row['outs'];
    }
  }
}
unset($point);

// Nothing logged in the last 7 days -> show an empty state instead of a flat chart
$hasTrend = array_sum(array_column($trendData, 'ins')) + array_sum(array_column($trendData, 'outs')) > 0;
$trendJson = json_encode($trendData);

// ── Live Traffic: 5 latest resident movements (with the details shown in the dialog) ──
$stmt = $pdo->query("
  SELECT 
    rl.log_type,
    rl.log_time,
    r.resident_id,
    r.first_name,
    r.last_name,
    rm.room_number
  FROM resident_log rl
  JOIN resident r ON rl.resident_id = r.resident_id
  LEFT JOIN room rm ON rm.room_id = rl.room_id
  ORDER BY rl.log_time DESC
  LIMIT 5
");
$liveTraffic = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Changes the version number in the CSS link so browsers never keep an old copy of the file
$assetVersion = '5';
?>

<!doctype html>
<html lang="en">

<head>
  <meta charset="UTF-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1.0" />
  <title>Dashboard | Dormonitory</title>
  <link rel="icon" type="image/png" href="/Dormonitory/assets/img/favicon.ico">
  <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" />
  <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet" />
  <link rel="stylesheet" href="/Dormonitory/assets/css/sidebar-navbar-styles.css" />
  <link rel="stylesheet" href="/Dormonitory/assets/css/components.css?v=<?= $assetVersion ?>" />
  <link rel="stylesheet" href="/Dormonitory/assets/css/shared-ui.css?v=<?= $assetVersion ?>" />
  <link rel="stylesheet" href="/Dormonitory/assets/css/admin/dashboard.css?v=<?= $assetVersion ?>" />
</head>

<body>
  <!-- Sidebar and navbar injected here via JS -->
  <div id="sidebar-navbar"></div>

  <div class="layout pg-dash">
    <div class="main">

      <!-- Greeting + quick actions in one card, separated by a divider -->
      <section class="welcome-card">
        <h1>Hi, <?php echo htmlspecialchars($fullname); ?></h1>
        <p>Here's what's happening with your property today.</p>

        <div class="welcome-divider" role="separator"></div>

        <div class="actions-grid">
          <a href="resident-management.php" class="action-btn">
            <span class="action-icon"><i class="bi bi-person-fill"></i></span>
            <span class="action-label">Manage Residents</span>
          </a>
          <a href="room-management.php" class="action-btn">
            <span class="action-icon"><i class="bi bi-door-open"></i></span>
            <span class="action-label">Manage Rooms</span>
          </a>
          <a href="visitor-management.php" class="action-btn">
            <span class="action-icon"><i class="bi bi-person-badge-fill"></i></span>
            <span class="action-label">View Visitor Log</span>
          </a>
          <!-- Opens the report generation modal -->
          <button class="action-btn" type="button" onclick="DM.open('reportModal')">
            <span class="action-icon"><i class="bi bi-file-earmark-text"></i></span>
            <span class="action-label">Generate Report</span>
          </button>
        </div>
      </section>

      <!-- Stat cards: residents, occupancy, visitors, available beds (identical layout, so content changes never break them) -->
      <div class="stat-grid">

        <div class="stat-card">
          <div class="stat-head">
            <div class="stat-icon"><i class="bi bi-people"></i></div>
            <span class="stat-label">Total Residents</span>
          </div>
          <div class="stat-value"><?php echo $totalResidents; ?></div>
          <div class="stat-badge">Registered residents</div>
          <i class="bi bi-people stat-deco"></i>
        </div>

        <div class="stat-card">
          <div class="stat-head">
            <div class="stat-icon"><i class="bi bi-door-open"></i></div>
            <span class="stat-label">Current Occupancy</span>
          </div>
          <div class="stat-value"><?php echo $occupancyPct; ?>%</div>
          <div class="stat-badge">
            <?php echo $occupancyBadge; ?> ·
            <?php echo $totalAssigned; ?>/<?php echo $totalCapacity; ?> beds
          </div>
          <i class="bi bi-door-open stat-deco"></i>
        </div>

        <div class="stat-card">
          <div class="stat-head">
            <div class="stat-icon"><i class="bi bi-person-badge-fill"></i></div>
            <span class="stat-label">Total Visitors</span>
          </div>
          <div class="stat-value"><?php echo $totalVisitors; ?></div>
          <div class="stat-badge">Today</div>
          <i class="bi bi-person-badge-fill stat-deco"></i>
        </div>

        <div class="stat-card">
          <div class="stat-head">
            <div class="stat-icon"><i class="bi bi-door-closed"></i></div>
            <span class="stat-label">Available Beds</span>
          </div>
          <div class="stat-value"><?php echo $availableBeds; ?></div>
          <div class="stat-badge">Open slots</div>
          <i class="bi bi-door-closed stat-deco"></i>
        </div>

      </div>

      <div class="main-grid">

        <!-- CHART CARD -->
        <div class="chart-card">
          <div class="chart-header">
            <div>
              <div class="chart-title">Resident Movement Trends</div>
              <div class="chart-subtitle">Ins &amp; outs — last 7 days</div>
            </div>
          </div>
          <div class="chart-wrap">
            <?php if ($hasTrend): ?>
              <canvas id="occupancyChart"></canvas>
            <?php else: ?>
              <div class="dm-empty is-fill">
                <div class="dm-empty-icon"><i class="bi bi-graph-up"></i></div>
                <strong>No movement yet</strong>
                <p>Entries and exits from the last 7 days will appear here.</p>
              </div>
            <?php endif; ?>
          </div>
        </div>

        <!-- LIVE TRAFFIC CARD (click a row to see the full details of that movement) -->
        <div class="traffic-card">
          <div class="traffic-header">
            <div class="traffic-title">Live Traffic Monitor</div>
            <span class="live-badge">Live Updates</span>
          </div>

          <div class="traffic-list" id="trafficList">
            <?php if (empty($liveTraffic)): ?>
              <div class="dm-empty is-compact">
                <div class="dm-empty-icon"><i class="bi bi-door-closed"></i></div>
                <strong>No movement logs yet</strong>
                <p>Resident entries and exits will show up here as they happen.</p>
              </div>
            <?php else: ?>
              <?php foreach ($liveTraffic as $entry): ?>
                <?php
                $fullName = trim($entry['first_name'] . ' ' . $entry['last_name']);
                $name = htmlspecialchars($fullName);
                $ts = strtotime($entry['log_time']);
                $time = date('h:i A', $ts);
                $type = strtolower($entry['log_type']) === 'inside' ? 'inside' : 'outside';
                $badgeClass = $type === 'inside' ? 'status-inside' : 'status-outside';
                $badgeText = strtoupper($type);
                // One JSON blob per row; the script below reads it, so names with quotes never break anything
                $payload = [
                  'name' => $fullName,
                  'residentId' => (int) $entry['resident_id'],
                  'room' => $entry['room_number'] ?? '',
                  'type' => $type,
                  'date' => date('M d, Y', $ts),
                  'time' => $time,
                ];
                ?>
                <div class="traffic-item" tabindex="0" role="button"
                  aria-label="View details of <?= htmlspecialchars($fullName, ENT_QUOTES, 'UTF-8') ?>"
                  data-t="<?= htmlspecialchars(json_encode($payload), ENT_QUOTES, 'UTF-8') ?>">
                  <div class="ui-avatar"><i class="bi bi-person-fill"></i></div>
                  <div class="person-info">
                    <div class="person-name"><?= $name ?></div>
                    <div class="person-meta"><?= $time ?></div>
                  </div>
                  <span class="status-tag <?= $badgeClass ?>"><?= $badgeText ?></span>
                </div>
              <?php endforeach; ?>
            <?php endif; ?>
          </div>
        </div>

      </div>
    </div>
  </div>

  <!-- TRAFFIC DETAILS MODAL (read only) -->
  <div class="dm-overlay" id="trafficModal" role="dialog" aria-modal="true" aria-labelledby="tm_name" aria-hidden="true">
    <div class="dm-modal">
      <div class="dm-scroll">
        <div class="dm-head">
          <div class="dm-badge"><i class="bi bi-person-fill"></i></div>
          <div>
            <h3 class="dm-title" id="tm_name">Resident</h3>
            <p class="dm-sub" id="tm_sub">ID: —</p>
          </div>
          <button type="button" class="dm-x" data-dm-close aria-label="Close">&times;</button>
        </div>
        <dl class="dm-rows">
          <div class="dm-row"><dt>Resident</dt><dd id="tm_resident">—</dd></div>
          <div class="dm-row"><dt>Resident ID</dt><dd id="tm_id">—</dd></div>
          <div class="dm-row"><dt>Room</dt><dd id="tm_room">—</dd></div>
          <div class="dm-row"><dt>Movement</dt><dd id="tm_type">—</dd></div>
          <div class="dm-row"><dt>Date</dt><dd id="tm_date">—</dd></div>
          <div class="dm-row"><dt>Time</dt><dd id="tm_time">—</dd></div>
        </dl>
        <div class="dm-actions">
          <button type="button" class="dm-btn is-primary" data-dm-close>Close</button>
        </div>
      </div>
    </div>
  </div>

  <!-- REPORT MODAL -->
  <div class="dm-overlay" id="reportModal" role="dialog" aria-modal="true" aria-labelledby="reportTitle" aria-hidden="true">
    <div class="dm-modal">
      <div class="dm-scroll">
        <div class="dm-head">
          <div class="dm-badge"><i class="bi bi-file-earmark-text"></i></div>
          <div>
            <h3 class="dm-title" id="reportTitle">Generate Report</h3>
            <p class="dm-sub">Download a PDF of resident and visitor activity</p>
          </div>
          <button type="button" class="dm-x" data-dm-close aria-label="Close">&times;</button>
        </div>
        <form method="GET" action="/Dormonitory/admin/generate-report.php" id="reportForm">
          <div class="dm-field">
            <label for="reportType">Report Type</label>
            <select name="type" id="reportType" class="ui-select" data-placeholder required data-dm-focus>
              <option value="">— Select Report —</option>
              <option value="daily">Daily Report</option>
              <option value="weekly">Weekly Report</option>
              <option value="monthly">Monthly Report</option>
              <option value="yearly">Yearly Report</option>
            </select>
          </div>
          <div class="dm-actions">
            <button type="button" class="dm-btn is-ghost" data-dm-close>Cancel</button>
            <button type="submit" class="dm-btn is-primary">Generate</button>
          </div>
        </form>
      </div>
    </div>
  </div>

  <!-- REPORT READY: shown after Generate is pressed (the PDF downloads and this page stays open) -->
  <div class="dm-overlay" id="reportDoneModal" role="alertdialog" aria-modal="true" aria-labelledby="reportDoneTitle" aria-hidden="true">
    <div class="dm-modal">
      <div class="dm-scroll dm-center">
        <div class="dm-badge is-ok"><i class="bi bi-check-circle-fill"></i></div>
        <h3 class="dm-title" id="reportDoneTitle">Report Ready</h3>
        <p class="dm-text" id="reportDoneText">Your report is being downloaded as a PDF.</p>
        <div class="dm-actions">
          <button type="button" class="dm-btn is-primary" data-dm-close>Close</button>
        </div>
      </div>
    </div>
  </div>

  <script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.0/dist/chart.umd.min.js"></script>
  <script src="/Dormonitory/assets/js/modals.js?v=<?= $assetVersion ?>"></script>
  <script src="/Dormonitory/assets/js/dm-select.js?v=<?= $assetVersion ?>"></script>
  <script>
    // Pass PHP trend data to JS
    const trendData = <?= $trendJson ?>;
    const chartCanvas = document.getElementById('occupancyChart');

    // Initialize the 7-day ins/outs line chart (only when there is data to draw)
    if (chartCanvas) {
      const ctx = chartCanvas.getContext('2d');

      // Create modern gradients for the reveal effect
      const insGradient = ctx.createLinearGradient(0, 0, 0, 400);
      insGradient.addColorStop(0, 'rgba(70, 70, 214, 0.3)');
      insGradient.addColorStop(1, 'rgba(70, 70, 214, 0)');

      const outsGradient = ctx.createLinearGradient(0, 0, 0, 400);
      outsGradient.addColorStop(0, 'rgba(229, 83, 83, 0.25)');
      outsGradient.addColorStop(1, 'rgba(229, 83, 83, 0)');

      new Chart(ctx, {
        type: 'line',
        data: {
          labels: trendData.map(d => d.label),
          datasets: [
            {
              label: '     Entries',
              data: trendData.map(d => d.ins),
              fill: true,
              backgroundColor: insGradient,
              borderColor: '#4646d6',
              borderWidth: 3,
              tension: 0.45,
              pointRadius: 4,
              pointHoverRadius: 7,
              pointBackgroundColor: '#fff',
              pointBorderWidth: 3,
            },
            {
              label: '     Exits',
              data: trendData.map(d => d.outs),
              fill: true,
              backgroundColor: outsGradient,
              borderColor: '#e55353',
              borderWidth: 3,
              tension: 0.45,
              pointRadius: 4,
              pointHoverRadius: 7,
              pointBackgroundColor: '#fff',
              pointBorderWidth: 3,
            }
          ]
        },
        options: {
          responsive: true,
          maintainAspectRatio: false,
          interaction: { mode: 'index', intersect: false },
          plugins: {
            legend: {
              position: 'top',
              align: 'end',
              labels: {
                boxWidth: 8,
                padding: 30,
                usePointStyle: true,
                pointStyle: 'circle',
                font: { family: 'Inter', size: 12, weight: '600' }
              }
            },
            tooltip: {
              backgroundColor: '#1e1e2d',
              titleColor: '#ffffff',
              titleFont: { family: 'Inter', size: 14, weight: 'bold' },
              bodyFont: { family: 'Inter', size: 13 },
              bodySpacing: 8,
              padding: 15,
              cornerRadius: 12,
              displayColors: true,
              usePointStyle: true,
              borderColor: 'rgba(255,255,255,0.1)',
              borderWidth: 1,
              callbacks: {
                label: function (context) {
                  let label = (context.dataset.label || '').trim();
                  if (label) { label += ': '; }
                  label += context.parsed.y + ' residents';
                  return label;
                }
              }
            }
          },
          scales: {
            x: {
              grid: { display: false },
              ticks: { color: '#94a3b8', font: { family: 'Inter' } }
            },
            y: {
              beginAtZero: true,
              grid: { color: 'rgba(0,0,0,0.03)', drawBorder: false },
              ticks: { color: '#94a3b8', stepSize: 1, font: { family: 'Inter' } }
            }
          }
        }
      });
    }

    // ── Live Traffic details dialog ─────────────────────────
    const $ = (id) => document.getElementById(id);
    const dash = (v) => (v && String(v).trim() ? v : '—');

    function openTraffic(d) {
      $('tm_name').textContent = d.name;
      $('tm_sub').textContent = 'ID: ' + d.residentId;
      $('tm_resident').textContent = d.name;
      $('tm_id').textContent = d.residentId;
      $('tm_room').textContent = d.room ? 'Room ' + d.room : '—';
      $('tm_date').textContent = dash(d.date);
      $('tm_time').textContent = dash(d.time);

      // Same badge look as the rest of the system
      const badge = document.createElement('span');
      badge.className = 'ui-badge ' + (d.type === 'inside' ? 'is-ok' : 'is-bad');
      badge.textContent = d.type === 'inside' ? 'Entered (Inside)' : 'Exited (Outside)';
      $('tm_type').replaceChildren(badge);

      DM.open('trafficModal');
    }

    // Clicking (or pressing Enter / Space on) a row opens its details
    const trafficList = $('trafficList');
    trafficList.addEventListener('click', (e) => {
      const item = e.target.closest('.traffic-item[data-t]');
      if (item) openTraffic(JSON.parse(item.dataset.t));
    });
    trafficList.addEventListener('keydown', (e) => {
      if (e.key !== 'Enter' && e.key !== ' ') return;
      const item = e.target.closest('.traffic-item[data-t]');
      if (!item) return;
      e.preventDefault();
      openTraffic(JSON.parse(item.dataset.t));
    });

    // The PDF arrives as a download, so this page stays open: close the form and confirm it worked.
    // The browser only fires "submit" when the form is valid (a report type is chosen).
    document.getElementById('reportForm').addEventListener('submit', function () {
      const type = this.elements['type'].value;
      document.getElementById('reportDoneText').textContent = `Your ${type} report is being downloaded as a PDF.`;
      setTimeout(() => {
        DM.close('reportModal');
        DM.open('reportDoneModal');
      }, 400);
    });

    // Auto-refresh every 30s for live traffic, but never while a dialog or dropdown is open
    setInterval(() => {
      if (!document.querySelector('.dm-overlay.open') && !document.querySelector('.ui-sel-menu:not([hidden])')) location.reload();
    }, 30000);
  </script>

  <script src="/Dormonitory/assets/js/sidebar-navbar.js"></script>

</body>

</html>