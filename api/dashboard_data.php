<?php
declare(strict_types=1);

require_once __DIR__ . '/../config/db.php';

$user = require_login_api();

try {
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

    // Latest alert summary
    $latestAlert = $pdo->query(
        'SELECT * FROM alerts ORDER BY created_at DESC, id DESC LIMIT 1'
    )->fetch();

    if ($floodStatus === 'danger') {
        $alertTitle = 'Danger Alert';
        $alertSubtitle = $latestAlert ? $latestAlert['message'] : 'Critical water level threshold reached';
    } elseif ($floodStatus === 'warning') {
        $alertTitle = 'Warning Alert';
        $alertSubtitle = $latestAlert ? $latestAlert['message'] : 'Water level is rising';
    } else {
        $alertTitle = 'All Clear';
        $alertSubtitle = $latestAlert
            ? ('Last alert: ' . format_time_ago($latestAlert['created_at']))
            : 'No active flood alerts';
    }

    // Build 13-bucket 12-hour series (0 = 12h ago, 12 = current hour)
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

    // Recent alerts list
    $alertsStmt = $pdo->query(
        'SELECT a.id, a.alert_level, a.message, a.remarks, a.created_at, d.device_code
         FROM alerts a
         LEFT JOIN devices d ON d.id = a.device_id
         ORDER BY a.created_at DESC, a.id DESC
         LIMIT 6'
    );
    $alerts = [];
    foreach ($alertsStmt->fetchAll() as $row) {
        $alerts[] = [
            'id'          => (int)$row['id'],
            'alert_level' => $row['alert_level'],
            'message'     => $row['message'],
            'remarks'     => $row['remarks'],
            'device_code' => $row['device_code'] ?? 'ARD-UNO-01',
            'time_label'  => date('M j, g:i A', strtotime($row['created_at'])),
        ];
    }

    json_response([
        'ok'         => true,
        'date_label' => date('l, F j, Y'),
        'user'       => [
            'full_name' => $user['full_name'],
            'role'      => ucfirst($user['role']),
        ],
        'device'     => [
            'device_code'       => $device['device_code'] ?? 'ARD-UNO-01',
            'connected'         => $connected,
            'status_text'       => $connected ? 'Connected' : 'Disconnected',
            'last_updated_text' => $lastUpdatedText,
        ],
        'reading'    => [
            'water_level_m'     => number_format($waterLevelM, 1),
            'water_level_num'   => $waterLevelM,
            'recorded_at_label' => $recordedAtLabel,
            'flood_status'      => $floodStatus,
            'status_label'      => status_label($floodStatus),
        ],
        'alert_summary' => [
            'title'    => $alertTitle,
            'subtitle' => $alertSubtitle,
            'level'    => $floodStatus,
        ],
        'thresholds' => [
            'warning_level_m' => (float)$thresholds['warning_level_m'],
            'danger_level_m'  => (float)$thresholds['danger_level_m'],
            'status_override' => $thresholds['status_override'],
            'popup_enabled'   => (bool)$thresholds['popup_enabled'],
        ],
        'chart_series' => array_values($buckets),
        'alerts'       => $alerts,
    ]);
} catch (Throwable $e) {
    json_response(['ok' => false, 'error' => 'Failed to load dashboard data.'], 500);
}
