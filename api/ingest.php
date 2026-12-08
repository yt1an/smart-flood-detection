<?php
declare(strict_types=1);

require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/mailer.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    json_response(['ok' => false, 'error' => 'Method not allowed. Use POST.'], 405);
}

$rawBody = file_get_contents('php://input');
$jsonBody = [];
if ($rawBody !== false && trim($rawBody) !== '') {
    $decoded = json_decode($rawBody, true);
    if (is_array($decoded)) {
        $jsonBody = $decoded;
    }
}

$input = array_merge($_GET, $_POST, $jsonBody);

// Optional API key verification when INGEST_API_KEY is configured
$expectedKey = getenv('INGEST_API_KEY');
if ($expectedKey !== false && $expectedKey !== '') {
    $providedKey = (string)($input['api_key'] ?? ($_SERVER['HTTP_X_API_KEY'] ?? ''));
    if (!hash_equals($expectedKey, $providedKey)) {
        json_response(['ok' => false, 'error' => 'Invalid API key'], 403);
    }
}

$deviceCode = trim((string)($input['device_code'] ?? ''));
$waterLevelRaw = $input['water_level_m'] ?? null;

if ($deviceCode === '' || $waterLevelRaw === null || !is_numeric($waterLevelRaw)) {
    json_response([
        'ok'    => false,
        'error' => 'Missing or invalid device_code or water_level_m.',
    ], 400);
}

$waterLevelM = round(max(0.0, min(20.0, (float)$waterLevelRaw)), 2);
$connectionType = ($input['connection_type'] ?? '') === 'Wi-Fi' ? 'Wi-Fi' : 'USB Serial';

try {
    $pdo = get_pdo();
    $pdo->beginTransaction();

    // Find or register device
    $stmt = $pdo->prepare('SELECT * FROM devices WHERE device_code = ? LIMIT 1');
    $stmt->execute([$deviceCode]);
    $device = $stmt->fetch();

    if (!$device) {
        $insDev = $pdo->prepare(
            'INSERT INTO devices (device_code, device_name, connection_type, last_seen_at, is_connected, buzzer_test_requested)
             VALUES (?, ?, ?, NOW(), 1, 0)'
        );
        $insDev->execute([$deviceCode, $deviceCode, $connectionType]);
        $deviceId = (int)$pdo->lastInsertId();
        $buzzerTestRequested = false;
    } else {
        $deviceId = (int)$device['id'];
        $buzzerTestRequested = (bool)$device['buzzer_test_requested'];
        $updDev = $pdo->prepare(
            'UPDATE devices SET last_seen_at = NOW(), is_connected = 1, buzzer_test_requested = 0 WHERE id = ?'
        );
        $updDev->execute([$deviceId]);
    }

    $thresholds = get_thresholds($pdo);
    $floodStatus = calculate_flood_status($waterLevelM, $thresholds);

    // Insert reading
    $insReading = $pdo->prepare(
        'INSERT INTO sensor_readings (device_id, water_level_m, flood_status, recorded_at)
         VALUES (?, ?, ?, NOW())'
    );
    $insReading->execute([$deviceId, $waterLevelM, $floodStatus]);
    $readingId = (int)$pdo->lastInsertId();

    // Insert alert if warning or danger, deduplicating identical consecutive alerts within 60 seconds
    $alertCreated = false;
    if ($floodStatus === 'warning' || $floodStatus === 'danger') {
        $recentAlertStmt = $pdo->prepare(
            'SELECT id, alert_level FROM alerts
             WHERE device_id = ? AND created_at >= DATE_SUB(NOW(), INTERVAL 60 SECOND)
             ORDER BY created_at DESC, id DESC LIMIT 1'
        );
        $recentAlertStmt->execute([$deviceId]);
        $recentAlert = $recentAlertStmt->fetch();

        if (!$recentAlert || $recentAlert['alert_level'] !== $floodStatus) {
            $message = $floodStatus === 'danger'
                ? sprintf('CRITICAL: Water level reached %.2f m (Danger)', $waterLevelM)
                : sprintf('Water level reached %.2f m (Warning)', $waterLevelM);
            $remarks = $floodStatus === 'danger'
                ? 'Critical threshold exceeded; buzzer/dashboard alert active.'
                : 'Rising water level detected; monitoring closely.';

            $insAlert = $pdo->prepare(
                'INSERT INTO alerts (device_id, reading_id, alert_level, message, remarks, created_at)
                 VALUES (?, ?, ?, ?, ?, NOW())'
            );
            $insAlert->execute([$deviceId, $readingId, $floodStatus, $message, $remarks]);
            $alertCreated = true;
        }
    }

    $pdo->commit();

    // Send email alert for WARNING / DANGER with a 5-minute cooldown per alert level
    $emailSent = false;
    $emailError = null;
    if ($floodStatus === 'warning' || $floodStatus === 'danger') {
        $recipient = trim((string)($thresholds['notification_recipient'] ?? ''));
        if ($recipient !== '' && filter_var($recipient, FILTER_VALIDATE_EMAIL)) {
            $safeCode = preg_replace('/[^a-zA-Z0-9_-]/', '_', $deviceCode);
            $cooldownFile = sys_get_temp_dir() . DIRECTORY_SEPARATOR . "smart_flood_email_{$safeCode}_{$floodStatus}.txt";
            $lastSent = is_file($cooldownFile) ? (int)@file_get_contents($cooldownFile) : 0;

            if ((time() - $lastSent) >= 300) {
                $mailResult = send_flood_alert_email(
                    $recipient,
                    $floodStatus,
                    $waterLevelM,
                    $deviceCode,
                    date('Y-m-d H:i:s')
                );
                if ($mailResult['ok']) {
                    $emailSent = true;
                    @file_put_contents($cooldownFile, (string)time());
                } else {
                    $emailError = $mailResult['error'];
                }
            }
        }
    }

    json_response([
        'ok'                    => true,
        'device_code'           => $deviceCode,
        'water_level_m'         => $waterLevelM,
        'flood_status'          => $floodStatus,
        'reading_id'            => $readingId,
        'alert_created'         => $alertCreated,
        'email_sent'            => $emailSent,
        'email_error'           => $emailError,
        'buzzer_enabled'        => (bool)$thresholds['buzzer_enabled'],
        'buzzer_test_requested' => $buzzerTestRequested,
    ]);
} catch (Throwable $e) {
    if (isset($pdo) && $pdo->inTransaction()) {
        $pdo->rollBack();
    }
    json_response(['ok' => false, 'error' => 'Server error while ingesting reading.'], 500);
}
