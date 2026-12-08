<?php
declare(strict_types=1);

require_once __DIR__ . '/config/db.php';

$user = require_login();
$pdo = get_pdo();

$period = (string)($_GET['period'] ?? 'daily');
if (!in_array($period, ['daily', 'weekly', 'monthly'], true)) {
    $period = 'daily';
}

$dateInput = (string)($_GET['date'] ?? date('Y-m-d'));
if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $dateInput)) {
    $dateInput = date('Y-m-d');
}

$statusFilter = (string)($_GET['status'] ?? 'all');
if (!in_array($statusFilter, ['all', 'normal', 'warning', 'danger'], true)) {
    $statusFilter = 'all';
}

// Compute date range based on period
$endDate = $dateInput . ' 23:59:59';
if ($period === 'weekly') {
    $startDate = date('Y-m-d 00:00:00', strtotime($dateInput . ' -6 days'));
} elseif ($period === 'monthly') {
    $startDate = date('Y-m-01 00:00:00', strtotime($dateInput));
    $endDate   = date('Y-m-t 23:59:59', strtotime($dateInput));
} else {
    $startDate = $dateInput . ' 00:00:00';
}

$where = ['sr.recorded_at BETWEEN ? AND ?'];
$params = [$startDate, $endDate];

if ($statusFilter !== 'all') {
    $where[] = 'sr.flood_status = ?';
    $params[] = $statusFilter;
}

$whereSql = implode(' AND ', $where);

// Fetch matching rows
$sql = "SELECT sr.id, sr.water_level_m, sr.flood_status, sr.recorded_at,
               d.device_code,
               a.remarks AS alert_remarks, a.message AS alert_message
        FROM sensor_readings sr
        LEFT JOIN devices d ON d.id = sr.device_id
        LEFT JOIN alerts a ON a.reading_id = sr.id
        WHERE {$whereSql}
        ORDER BY sr.recorded_at DESC, sr.id DESC
        LIMIT 200";

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$rows = $stmt->fetchAll();

// Summary stats
$statsSql = "SELECT
                COALESCE(MAX(sr.water_level_m), 0) AS peak_level,
                COALESCE(AVG(sr.water_level_m), 0) AS avg_level,
                SUM(CASE WHEN sr.flood_status IN ('warning', 'danger') THEN 1 ELSE 0 END) AS alert_count
             FROM sensor_readings sr
             WHERE {$whereSql}";
$statsStmt = $pdo->prepare($statsSql);
$statsStmt->execute($params);
$stats = $statsStmt->fetch() ?: ['peak_level' => 0, 'avg_level' => 0, 'alert_count' => 0];

// Handle CSV Export
if (($_GET['export'] ?? '') === 'csv') {
    $filename = sprintf('flood-history-%s-%s.csv', $period, $dateInput);
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="' . $filename . '"');

    $out = fopen('php://output', 'w');
    fputcsv($out, ['Record ID', 'Date & Time', 'Device ID', 'Water Level (m)', 'Flood Status', 'Alert Action / Remarks']);
    foreach ($rows as $row) {
        $remarks = $row['alert_remarks'] ?: $row['alert_message'] ?: 'Routine sensor reading logged.';
        fputcsv($out, [
            'REC-' . str_pad((string)$row['id'], 4, '0', STR_PAD_LEFT),
            date('Y-m-d H:i:s', strtotime($row['recorded_at'])),
            $row['device_code'] ?? 'ARD-UNO-01',
            number_format((float)$row['water_level_m'], 2),
            ucfirst($row['flood_status']),
            $remarks,
        ]);
    }
    fclose($out);
    exit;
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>History - Smart Flood Detection and Early Warning System</title>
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
              <a href="monitoring.php" class="nav-link">
                <img src="images/icon-monitoring.png" alt="Monitoring icon" class="nav-icon">
                <span>Monitoring</span>
              </a>
            </li>
            <li class="nav-item">
              <a href="history.php" class="nav-link active" aria-current="page">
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

      <!-- Top Card: Reports & Filtering Bar -->
      <section class="detail-panel history-filter-panel" aria-label="Reports and Filtering">
        <header class="detail-panel__header">
          <h3 class="detail-panel__title">Reports &amp; Filtering</h3>
        </header>

        <form class="filter-bar" action="history.php" method="get">
          <div class="filter-field">
            <label for="report-period" class="form-label">Report Period</label>
            <select id="report-period" name="period" class="form-control">
              <option value="daily" <?= $period === 'daily' ? 'selected' : '' ?>>Daily</option>
              <option value="weekly" <?= $period === 'weekly' ? 'selected' : '' ?>>Weekly</option>
              <option value="monthly" <?= $period === 'monthly' ? 'selected' : '' ?>>Monthly</option>
            </select>
          </div>

          <div class="filter-field">
            <label for="filter-date" class="form-label">Date</label>
            <input type="date" id="filter-date" name="date" class="form-control" value="<?= e($dateInput) ?>">
          </div>

          <div class="filter-field">
            <label for="filter-status" class="form-label">Status</label>
            <select id="filter-status" name="status" class="form-control">
              <option value="all" <?= $statusFilter === 'all' ? 'selected' : '' ?>>All</option>
              <option value="normal" <?= $statusFilter === 'normal' ? 'selected' : '' ?>>Normal</option>
              <option value="warning" <?= $statusFilter === 'warning' ? 'selected' : '' ?>>Warning</option>
              <option value="danger" <?= $statusFilter === 'danger' ? 'selected' : '' ?>>Danger</option>
            </select>
          </div>

          <div class="filter-actions">
            <button type="submit" class="btn btn--primary">Filter Records</button>
            <button type="submit" name="export" value="csv" class="btn btn--secondary">Export Report (CSV)</button>
          </div>
        </form>

        <div class="summary-mini-strip" aria-label="Period Summary">
          <div class="summary-stat-box">
            <span class="summary-stat-label">Peak Water Level</span>
            <span class="summary-stat-value"><?= e(number_format((float)$stats['peak_level'], 2)) ?> m</span>
          </div>
          <div class="summary-stat-box">
            <span class="summary-stat-label">Total Alerts Triggered</span>
            <span class="summary-stat-value"><?= e((string)(int)$stats['alert_count']) ?></span>
          </div>
          <div class="summary-stat-box">
            <span class="summary-stat-label">Average Water Level</span>
            <span class="summary-stat-value"><?= e(number_format((float)$stats['avg_level'], 2)) ?> m</span>
          </div>
        </div>
      </section>

      <!-- Bottom Card: Sensor Reading & Alert History Table -->
      <section class="detail-panel history-table-panel" aria-label="Sensor Reading and Alert History">
        <header class="detail-panel__header">
          <h3 class="detail-panel__title">Sensor Reading &amp; Alert History</h3>
        </header>

        <div class="table-responsive">
          <table class="cms-table">
            <thead>
              <tr>
                <th>Record ID</th>
                <th>Date &amp; Time</th>
                <th>Device ID</th>
                <th>Water Level (m)</th>
                <th>Flood Status</th>
                <th>Alert Action / Remarks</th>
              </tr>
            </thead>
            <tbody>
              <?php if (empty($rows)): ?>
                <tr>
                  <td colspan="6" class="table-empty">No sensor records found for the selected filter.</td>
                </tr>
              <?php else: ?>
                <?php foreach ($rows as $row): ?>
                  <?php
                    $remarks = $row['alert_remarks'] ?: $row['alert_message'] ?: 'Routine sensor reading logged.';
                  ?>
                  <tr>
                    <td>REC-<?= e(str_pad((string)$row['id'], 4, '0', STR_PAD_LEFT)) ?></td>
                    <td><?= e(date('M j, Y g:i A', strtotime($row['recorded_at']))) ?></td>
                    <td><?= e($row['device_code'] ?? 'ARD-UNO-01') ?></td>
                    <td><?= e(number_format((float)$row['water_level_m'], 2)) ?> m</td>
                    <td><span class="status-badge status-badge--<?= e($row['flood_status']) ?>"><?= e(ucfirst($row['flood_status'])) ?></span></td>
                    <td><?= e($remarks) ?></td>
                  </tr>
                <?php endforeach; ?>
              <?php endif; ?>
            </tbody>
          </table>
        </div>
      </section>
    </main>
  </div>
</body>
</html>
