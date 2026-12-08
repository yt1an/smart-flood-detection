<?php
declare(strict_types=1);

require_once __DIR__ . '/config/db.php';
require_once __DIR__ . '/includes/mailer.php';

$user = require_login();
$pdo = get_pdo();

$flashSuccess = '';
$flashError = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = (string)($_POST['action'] ?? '');

    try {
        if ($action === 'refresh_ping') {
            $deviceCode = trim((string)($_POST['device_code'] ?? 'ARD-UNO-01'));
            $stmt = $pdo->prepare('UPDATE devices SET last_seen_at = NOW(), is_connected = 1 WHERE device_code = ?');
            $stmt->execute([$deviceCode]);
            $flashSuccess = "Ping refreshed for {$deviceCode}.";
        } elseif ($action === 'test_buzzer') {
            $deviceCode = trim((string)($_POST['device_code'] ?? 'ARD-UNO-01'));
            $stmt = $pdo->prepare(
                'UPDATE devices SET buzzer_test_requested = 1, last_seen_at = NOW(), is_connected = 1 WHERE device_code = ?'
            );
            $stmt->execute([$deviceCode]);
            $flashSuccess = "Buzzer / alarm test signal queued for {$deviceCode}.";
        } elseif ($action === 'update_override') {
            $override = (string)($_POST['status_override'] ?? 'auto');
            if (in_array($override, ['auto', 'normal', 'warning', 'danger'], true)) {
                $stmt = $pdo->prepare('UPDATE thresholds SET status_override = ? WHERE id = 1');
                $stmt->execute([$override]);
                $flashSuccess = 'Flood status override updated to ' . strtoupper($override) . '.';
            } else {
                $flashError = 'Invalid status override value.';
            }
        } elseif ($action === 'update_thresholds') {
            $warning = (float)($_POST['warning_level_m'] ?? 2.0);
            $danger  = (float)($_POST['danger_level_m'] ?? 3.5);
            if ($warning < 0 || $danger <= $warning || $danger > 20) {
                $flashError = 'Warning level must be >= 0 and less than Danger level.';
            } else {
                $stmt = $pdo->prepare('UPDATE thresholds SET warning_level_m = ?, danger_level_m = ? WHERE id = 1');
                $stmt->execute([round($warning, 2), round($danger, 2)]);
                $flashSuccess = sprintf('Thresholds saved (Warning: %.2f m, Danger: %.2f m).', $warning, $danger);
            }
        } elseif ($action === 'update_notifications') {
            $buzzerEnabled = isset($_POST['buzzer_enabled']) ? 1 : 0;
            $popupEnabled  = isset($_POST['popup_enabled']) ? 1 : 0;
            $recipient     = trim((string)($_POST['notification_recipient'] ?? ''));
            $stmt = $pdo->prepare(
                'UPDATE thresholds SET buzzer_enabled = ?, popup_enabled = ?, notification_recipient = ? WHERE id = 1'
            );
            $stmt->execute([$buzzerEnabled, $popupEnabled, $recipient !== '' ? $recipient : null]);
            $flashSuccess = 'Alert & notification settings saved.';
        } elseif ($action === 'send_test_email') {
            $currentThresholds = get_thresholds($pdo);
            $savedRecipient = trim((string)($currentThresholds['notification_recipient'] ?? ''));
            if ($savedRecipient === '' || !filter_var($savedRecipient, FILTER_VALIDATE_EMAIL)) {
                $flashError = 'Please save a valid email address in SMS / Email Notification Recipient first.';
            } else {
                $mailResult = send_flood_alert_email(
                    $savedRecipient,
                    'warning',
                    2.25,
                    'ARD-UNO-01',
                    date('Y-m-d H:i:s')
                );
                if ($mailResult['ok']) {
                    $flashSuccess = "Test alert email sent to {$savedRecipient}.";
                } else {
                    $flashError = 'Test email failed: ' . ($mailResult['error'] ?? 'Unknown error');
                }
            }
        }
    } catch (Throwable $e) {
        $flashError = 'Database error while saving changes.';
    }
}

$thresholds = get_thresholds($pdo);
$device = $pdo->query('SELECT * FROM devices ORDER BY last_seen_at DESC, id ASC LIMIT 1')->fetch();
$latestReading = $pdo->query(
    'SELECT * FROM sensor_readings ORDER BY recorded_at DESC, id DESC LIMIT 1'
)->fetch();

$deviceCode = $device['device_code'] ?? 'ARD-UNO-01';
$connectionType = $device['connection_type'] ?? 'USB Serial';
$connected = $device ? is_device_connected($device['last_seen_at'], 30) : false;

$waterLevelM = $latestReading ? (float)$latestReading['water_level_m'] : 0.0;
$floodStatus = calculate_flood_status($waterLevelM, $thresholds);
$sensorHeightM = 5.0;
$distanceCm = max(0.0, ($sensorHeightM - $waterLevelM) * 100.0);

$warningMin = (float)$thresholds['warning_level_m'];
$dangerMin  = (float)$thresholds['danger_level_m'];
$normalMax  = max(0.0, $warningMin - 0.1);
$warningMax = max($warningMin, $dangerMin - 0.1);
$override   = $thresholds['status_override'] ?? 'auto';
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Monitoring - Smart Flood Detection and Early Warning System</title>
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
              <a href="index.php" class="nav-link">
                <img src="images/icon-dashboard.png" alt="Dashboard icon" class="nav-icon">
                <span>Dashboard</span>
              </a>
            </li>
            <li class="nav-item">
              <a href="monitoring.php" class="nav-link active" aria-current="page">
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
        <h2 class="current-date"><?= e(date('l, F j, Y')) ?></h2>

        <div class="user-profile">
          <img src="images/avatar-placeholder.png" alt="User avatar for <?= e($user['full_name']) ?>" class="user-avatar">
          <div class="user-meta">
            <span class="user-name"><?= e($user['full_name']) ?></span>
            <span class="user-id"><?= e(ucfirst($user['role'])) ?></span>
          </div>
        </div>
      </header>

      <?php if ($flashSuccess !== ''): ?>
        <div class="flash-banner flash-banner--success" role="status"><?= e($flashSuccess) ?></div>
      <?php endif; ?>
      <?php if ($flashError !== ''): ?>
        <div class="flash-banner flash-banner--error" role="alert"><?= e($flashError) ?></div>
      <?php endif; ?>

      <!-- Top Row: 3 Status / Device Cards -->
      <section class="monitoring-top-grid" aria-label="Live Sensor and Device Overview">
        <!-- Card 1: Live Sensor Feed -->
        <article class="detail-panel monitoring-card">
          <header class="detail-panel__header">
            <h3 class="detail-panel__title">Live Sensor Feed</h3>
          </header>

          <div class="monitoring-card__body">
            <div class="sensor-reading-row">
              <span class="sensor-metric"><?= e(number_format($waterLevelM, 2)) ?> m</span>
              <span class="status-badge status-badge--<?= e($floodStatus) ?>"><?= e(strtoupper($floodStatus)) ?></span>
            </div>
            <p class="monitoring-meta">Estimated Clearance: <strong><?= e(number_format($distanceCm, 1)) ?> cm</strong> (Max Range: 5.0 m)</p>

            <div class="level-reference-strip" aria-label="Flood Status Levels">
              <span class="status-badge status-badge--normal">NORMAL</span>
              <span class="status-badge status-badge--warning">WARNING</span>
              <span class="status-badge status-badge--danger">DANGER</span>
            </div>
          </div>
        </article>

        <!-- Card 2: Device Management (Arduino Prototype) -->
        <article class="detail-panel monitoring-card">
          <header class="detail-panel__header">
            <h3 class="detail-panel__title">Device Management (Arduino Prototype)</h3>
          </header>

          <div class="monitoring-card__body">
            <dl class="device-specs">
              <div class="device-spec-row">
                <dt>Device ID</dt>
                <dd><?= e($deviceCode) ?></dd>
              </div>
              <div class="device-spec-row">
                <dt>Connection Type</dt>
                <dd><?= e($connectionType) ?></dd>
              </div>
              <div class="device-spec-row">
                <dt>Status</dt>
                <dd>
                  <span class="status-badge <?= $connected ? 'status-badge--normal' : 'status-badge--danger' ?>">
                    <?= $connected ? 'Connected' : 'Disconnected' ?>
                  </span>
                </dd>
              </div>
            </dl>

            <div class="card-actions-row">
              <form action="monitoring.php" method="post">
                <input type="hidden" name="action" value="test_buzzer">
                <input type="hidden" name="device_code" value="<?= e($deviceCode) ?>">
                <button type="submit" class="btn btn--secondary">Test Buzzer / Alarm</button>
              </form>
              <form action="monitoring.php" method="post">
                <input type="hidden" name="action" value="refresh_ping">
                <input type="hidden" name="device_code" value="<?= e($deviceCode) ?>">
                <button type="submit" class="btn btn--primary">Refresh Ping</button>
              </form>
            </div>
          </div>
        </article>

        <!-- Card 3: Active Flood Status Override / Test -->
        <article class="detail-panel monitoring-card">
          <header class="detail-panel__header">
            <h3 class="detail-panel__title">Active Flood Status Override / Test</h3>
          </header>

          <form class="monitoring-card__body" action="monitoring.php" method="post">
            <input type="hidden" name="action" value="update_override">
            <div class="form-group">
              <label for="status-override" class="form-label">Select Simulated Status</label>
              <select id="status-override" name="status_override" class="form-control">
                <option value="auto" <?= $override === 'auto' ? 'selected' : '' ?>>Auto (Sensor Thresholds)</option>
                <option value="normal" <?= $override === 'normal' ? 'selected' : '' ?>>Normal</option>
                <option value="warning" <?= $override === 'warning' ? 'selected' : '' ?>>Warning</option>
                <option value="danger" <?= $override === 'danger' ? 'selected' : '' ?>>Danger</option>
              </select>
            </div>

            <p class="monitoring-meta">Current Mode: <strong><?= e(strtoupper($override)) ?></strong></p>

            <div class="card-actions-row">
              <button type="submit" class="btn btn--primary btn--full">Update Status</button>
            </div>
          </form>
        </article>
      </section>

      <!-- Bottom Row: 2 Outlined Lavender Cards -->
      <section class="monitoring-bottom-grid" aria-label="Thresholds and Alert Settings">
        <!-- Left Card: Flood Level Categories & Thresholds -->
        <article class="detail-panel">
          <header class="detail-panel__header">
            <h3 class="detail-panel__title">Flood Level Categories &amp; Thresholds</h3>
            <p class="monitoring-subtitle">Configure water level thresholds (in meters) for automatic status classification.</p>
          </header>

          <form class="threshold-form" action="monitoring.php" method="post">
            <input type="hidden" name="action" value="update_thresholds">
            <table class="cms-table">
              <thead>
                <tr>
                  <th>Category</th>
                  <th>Description</th>
                  <th>Min (m)</th>
                  <th>Max (m)</th>
                </tr>
              </thead>
              <tbody>
                <tr>
                  <td><span class="status-badge status-badge--normal">NORMAL</span></td>
                  <td>Safe water level</td>
                  <td><span class="threshold-open">0.00</span></td>
                  <td><span class="threshold-open"><?= e(number_format($normalMax, 2)) ?></span></td>
                </tr>
                <tr>
                  <td><span class="status-badge status-badge--warning">WARNING</span></td>
                  <td>Rising water level</td>
                  <td>
                    <input type="number" step="0.05" min="0" name="warning_level_m" value="<?= e(number_format($warningMin, 2, '.', '')) ?>" class="form-control form-control--sm" aria-label="Warning minimum meters" required>
                  </td>
                  <td><span class="threshold-open"><?= e(number_format($warningMax, 2)) ?></span></td>
                </tr>
                <tr>
                  <td><span class="status-badge status-badge--danger">DANGER</span></td>
                  <td>Critical water level &amp; buzzer alarm</td>
                  <td>
                    <input type="number" step="0.05" min="0.1" name="danger_level_m" value="<?= e(number_format($dangerMin, 2, '.', '')) ?>" class="form-control form-control--sm" aria-label="Danger minimum meters" required>
                  </td>
                  <td><span class="threshold-open">and above</span></td>
                </tr>
              </tbody>
            </table>

            <div class="form-footer-actions">
              <button type="submit" class="btn btn--primary">Save Thresholds</button>
            </div>
          </form>
        </article>

        <!-- Right Card: Alert & Notification Settings -->
        <article class="detail-panel">
          <header class="detail-panel__header">
            <h3 class="detail-panel__title">Alert &amp; Notification Settings</h3>
            <p class="monitoring-subtitle">Manage automated hardware alarms and recipient notifications.</p>
          </header>

          <form class="notification-form" action="monitoring.php" method="post">

            <label class="checkbox-row">
              <input type="checkbox" name="buzzer_enabled" value="1" <?= !empty($thresholds['buzzer_enabled']) ? 'checked' : '' ?>>
              <span>Enable Buzzer Alarm on Danger</span>
            </label>

            <label class="checkbox-row">
              <input type="checkbox" name="popup_enabled" value="1" <?= !empty($thresholds['popup_enabled']) ? 'checked' : '' ?>>
              <span>Enable Dashboard Pop-up Alert</span>
            </label>

            <div class="form-group">
              <label for="alert-recipient" class="form-label">SMS / Email Notification Recipient</label>
              <input type="text" id="alert-recipient" name="notification_recipient" class="form-control" value="<?= e($thresholds['notification_recipient'] ?? '') ?>" placeholder="Phone number or email address">
            </div>

            <div class="form-footer-actions">
              <button type="submit" name="action" value="send_test_email" class="btn btn--secondary">Send Test Email</button>
              <button type="submit" name="action" value="update_notifications" class="btn btn--primary">Save Settings</button>
            </div>
          </form>
        </article>
      </section>
    </main>
  </div>
</body>
</html>
