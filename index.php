<?php
declare(strict_types=1);

require_once __DIR__ . '/config/db.php';

$user = require_login();
$pdo = get_pdo();
$thresholds = get_thresholds($pdo);

$device = $pdo->query('SELECT * FROM devices ORDER BY last_seen_at DESC, id ASC LIMIT 1')->fetch();
$latestReading = $pdo->query(
    'SELECT * FROM sensor_readings ORDER BY recorded_at DESC, id DESC LIMIT 1'
)->fetch();

$connected = $device ? is_device_connected($device['last_seen_at'], 30) : false;
$lastUpdatedText = $device ? ('Last updated: ' . format_time_ago($device['last_seen_at'])) : 'No device registered';

$waterLevelM = $latestReading ? (float)$latestReading['water_level_m'] : 0.0;
$floodStatus = calculate_flood_status($waterLevelM, $thresholds);
$recordedAtLabel = $latestReading
    ? 'As of ' . date('F j, Y g:i A', strtotime($latestReading['recorded_at']))
    : 'No readings recorded yet';

$latestAlert = $pdo->query('SELECT * FROM alerts ORDER BY created_at DESC, id DESC LIMIT 1')->fetch();
if ($floodStatus === 'danger') {
    $alertTitle = 'Danger Alert';
    $alertSubtitle = $latestAlert ? $latestAlert['message'] : 'Critical water level threshold reached';
    $alertCardClass = 'status-card--red';
} elseif ($floodStatus === 'warning') {
    $alertTitle = 'Warning Alert';
    $alertSubtitle = $latestAlert ? $latestAlert['message'] : 'Water level is rising';
    $alertCardClass = 'status-card--warning';
} else {
    $alertTitle = 'All Clear';
    $alertSubtitle = $latestAlert
        ? ('Last alert: ' . format_time_ago($latestAlert['created_at']))
        : 'No active flood alerts';
    $alertCardClass = 'status-card--green';
}

// 12-hour chart buckets (0..12)
$now = time();
$buckets = [];
for ($i = 0; $i <= 12; $i++) {
    $buckets[$i] = ['hour' => $i, 'level' => null, 'status' => 'normal'];
}
$chartStmt = $pdo->query(
    'SELECT water_level_m, flood_status, recorded_at
     FROM sensor_readings
     WHERE recorded_at >= DATE_SUB(NOW(), INTERVAL 12 HOUR)
     ORDER BY recorded_at ASC'
);
foreach ($chartStmt->fetchAll() as $row) {
    $ts = strtotime($row['recorded_at']);
    if ($ts === false) {
        continue;
    }
    $hoursAgo = (int)floor(($now - $ts) / 3600);
    $idx = max(0, min(12, 12 - $hoursAgo));
    $lvl = (float)$row['water_level_m'];
    if ($buckets[$idx]['level'] === null || $lvl > $buckets[$idx]['level']) {
        $buckets[$idx]['level'] = round($lvl, 2);
        $buckets[$idx]['status'] = $row['flood_status'];
    }
}

$alertsStmt = $pdo->query(
    'SELECT a.id, a.alert_level, a.message, a.created_at, d.device_code
     FROM alerts a
     LEFT JOIN devices d ON d.id = a.device_id
     ORDER BY a.created_at DESC, a.id DESC
     LIMIT 6'
);
$recentAlerts = $alertsStmt->fetchAll();

$fillPercent = (int)round(min(100, max(5, ($waterLevelM / 5.0) * 100)));
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Smart Flood Detection and Early Warning System - Dashboard</title>
  <link rel="stylesheet" href="assets/css/styles.css">
</head>
<body>
  <div class="dashboard-shell">
    <!-- Left Vertical Sidebar -->
    <aside class="sidebar" aria-label="Primary Navigation">
      <div class="sidebar-top">
        <header class="sidebar-header">
          <h1 class="system-title">Smart Flood Detection and Early Warning System</h1>
          <p class="system-subtitle">Content Management System</p>
        </header>

        <nav class="sidebar-nav">
          <ul class="nav-list">
            <li class="nav-item">
              <a href="index.php" class="nav-link active" aria-current="page">
                <img src="images/icon-dashboard.png" alt="Dashboard icon" class="nav-icon">
                <span>Dashboard</span>
              </a>
            </li>
            <li class="nav-item">
              <a href="monitoring.php" class="nav-link">
                <img src="images/icon-monitoring.png" alt="Monitoring icon" class="nav-icon">
                <span>Monitoring</span>
              </a>
            </li>
            <li class="nav-item">
              <a href="history.php" class="nav-link">
                <img src="images/icon-history.png" alt="History icon" class="nav-icon">
                <span>History</span>
              </a>
            </li>
            <li class="nav-item">
              <a href="settings.php" class="nav-link">
                <img src="images/icon-settings.png" alt="Account Settings icon" class="nav-icon">
                <span>Account Settings</span>
              </a>
            </li>
          </ul>
        </nav>
      </div>

      <footer class="sidebar-footer">
        <a href="logout.php" class="logout-btn">Logout</a>
      </footer>
    </aside>

    <!-- Main Content Area -->
    <main class="main-content">
      <!-- Top Bar -->
      <header class="top-bar">
        <h2 class="current-date" id="current-date"><?= e(date('l, F j, Y')) ?></h2>

        <div class="user-profile">
          <img src="images/avatar-placeholder.png" alt="User avatar for <?= e($user['full_name']) ?>" class="user-avatar">
          <div class="user-meta">
            <span class="user-name"><?= e($user['full_name']) ?></span>
            <span class="user-id"><?= e(ucfirst($user['role'])) ?></span>
          </div>
        </div>
      </header>

      <!-- Top Row: 3 Status Cards -->
      <section class="status-cards-grid" aria-label="Current System Status">
        <!-- Card 1: Connection Status -->
        <article class="status-card <?= $connected ? 'status-card--green' : 'status-card--red' ?>" id="device-status-card">
          <div class="status-card__text">
            <p class="status-card__label">Device Connection Status:</p>
            <p class="status-card__meta" id="device-last-updated"><?= e($lastUpdatedText) ?></p>
            <p class="status-card__value" id="device-status-value"><?= $connected ? 'Connected' : 'Disconnected' ?></p>
          </div>
          <div class="status-card__icon-wrap">
            <img src="images/icon-wifi.png" alt="Device connected icon" class="status-card__icon">
          </div>
        </article>

        <!-- Card 2: Water Level -->
        <article class="status-card status-card--blue" id="water-level-card">
          <div class="status-card__text">
            <p class="status-card__label">Current Water Level:</p>
            <p class="status-card__meta" id="water-level-meta"><?= e($recordedAtLabel) ?></p>
            <p class="status-card__value" id="water-level-value"><?= e(number_format($waterLevelM, 1)) ?> m</p>
          </div>
          <div class="status-card__icon-wrap">
            <img src="images/icon-waves.png" alt="Water level waves icon" class="status-card__icon">
          </div>
        </article>

        <!-- Card 3: Flood Alerts -->
        <article class="status-card <?= e($alertCardClass) ?>" id="flood-alert-card">
          <div class="status-card__text">
            <p class="status-card__label">Flood Alerts:</p>
            <p class="status-card__meta" id="alert-card-meta"><?= e($alertSubtitle) ?></p>
            <p class="status-card__value" id="alert-card-value"><?= e($alertTitle) ?></p>
          </div>
          <div class="status-card__icon-wrap">
            <img src="images/icon-alert.png" alt="Flood alert warning icon" class="status-card__icon">
          </div>
        </article>
      </section>

      <!-- Bottom Row: 3 Detail Panels -->
      <section class="detail-panels-grid" aria-label="Flood Monitoring Details">
        <!-- Panel 1: Visual Indicator -->
        <article class="detail-panel detail-panel--indicator">
          <header class="detail-panel__header">
            <h3 class="detail-panel__title">Visual Indicator:</h3>
            <p class="detail-panel__status" id="indicator-status"><?= e(status_label($floodStatus)) ?></p>
          </header>

          <div class="indicator-body">
            <div class="water-tank" role="img" aria-label="Water level gauge">
              <div class="water-tank__danger <?= $floodStatus === 'danger' ? 'is-active' : '' ?>" id="water-tank-danger"></div>
              <div class="water-tank__fill" id="water-tank-fill" data-level="<?= e((string)$fillPercent) ?>"></div>
            </div>

            <div class="severity-scale" id="severity-scale" aria-hidden="true">
              <div class="severity-scale__line"></div>
              <span class="severity-dot severity-dot--red <?= $floodStatus === 'danger' ? 'is-current' : '' ?>"></span>
              <span class="severity-dot severity-dot--amber <?= $floodStatus === 'warning' ? 'is-current' : '' ?>"></span>
              <span class="severity-dot severity-dot--green <?= $floodStatus === 'normal' ? 'is-current' : '' ?>"></span>
            </div>
          </div>
        </article>

        <!-- Panel 2: 12-Hour Status Chart -->
        <article class="detail-panel detail-panel--chart">
          <header class="detail-panel__header">
            <h3 class="detail-panel__title">Flood status for the past 12 hours:</h3>
            <p class="detail-panel__status" id="chart-status-label"><?= e(status_label($floodStatus)) ?></p>
          </header>

          <div class="chart-mockup" role="img" aria-label="12-hour flood status chart">
            <div class="chart-y-label">Water Level (Meters)</div>

            <div class="chart-plot-area">
              <div class="chart-y-axis">
                <span class="y-tick">5.0</span>
                <span class="y-tick">4.5</span>
                <span class="y-tick">4.0</span>
                <span class="y-tick">3.5</span>
                <span class="y-tick">3.0</span>
                <span class="y-tick">2.5</span>
                <span class="y-tick">2.0</span>
                <span class="y-tick">1.5</span>
                <span class="y-tick">1.0</span>
                <span class="y-tick">0.5</span>
              </div>

              <div class="chart-grid-canvas">
                <div class="chart-grid-line"></div>
                <div class="chart-grid-line"></div>
                <div class="chart-grid-line"></div>
                <div class="chart-grid-line"></div>
                <div class="chart-grid-line"></div>
                <div class="chart-grid-line"></div>
                <div class="chart-grid-line"></div>
                <div class="chart-grid-line"></div>
                <div class="chart-grid-line"></div>
                <div class="chart-grid-line"></div>

                <div class="chart-bars-layer" id="chart-bars-layer">
                  <?php foreach ($buckets as $b): ?>
                    <?php
                      $hasVal = $b['level'] !== null;
                      $pct = $hasVal ? min(100, max(4, (int)round(($b['level'] / 5.0) * 100))) : 0;
                    ?>
                    <div class="chart-bar-col" title="<?= $hasVal ? e(number_format((float)$b['level'], 2) . ' m') : 'No reading' ?>">
                      <?php if ($hasVal): ?>
                        <div class="chart-bar chart-bar--<?= e($b['status']) ?>" data-pct="<?= e((string)$pct) ?>"></div>
                      <?php endif; ?>
                    </div>
                  <?php endforeach; ?>
                </div>
              </div>
            </div>

            <div class="chart-x-axis">
              <?php for ($h = 0; $h <= 12; $h++): ?>
                <span class="x-tick"><?= $h ?></span>
              <?php endfor; ?>
            </div>

            <div class="chart-x-label">Time (Hours)</div>
          </div>
        </article>

        <!-- Panel 3: Alert History -->
        <article class="detail-panel detail-panel--history">
          <header class="detail-panel__header">
            <h3 class="detail-panel__title">Alert History:</h3>
          </header>
          <div class="alert-history-body" id="alert-history-list" aria-label="Recent flood alerts">
            <?php if (empty($recentAlerts)): ?>
              <p class="alert-empty-state">No alerts recorded yet.</p>
            <?php else: ?>
              <ul class="alert-feed-list">
                <?php foreach ($recentAlerts as $alert): ?>
                  <li class="alert-feed-item">
                    <div class="alert-feed-top">
                      <span class="status-badge status-badge--<?= e($alert['alert_level']) ?>"><?= e(strtoupper($alert['alert_level'])) ?></span>
                      <span class="alert-feed-time"><?= e(date('M j, g:i A', strtotime($alert['created_at']))) ?></span>
                    </div>
                    <p class="alert-feed-msg"><?= e($alert['message']) ?></p>
                  </li>
                <?php endforeach; ?>
              </ul>
            <?php endif; ?>
          </div>
        </article>
      </section>
    </main>
  </div>

  <script src="assets/js/dashboard.js"></script>
</body>
</html>
