<?php
declare(strict_types=1);

require_once __DIR__ . '/../config/db.php';

require_login_api();

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    json_response(['ok' => false, 'error' => 'Method not allowed.'], 405);
}

$rawBody = file_get_contents('php://input');
$jsonBody = [];
if ($rawBody !== false && trim($rawBody) !== '') {
    $decoded = json_decode($rawBody, true);
    if (is_array($decoded)) {
        $jsonBody = $decoded;
    }
}
$input = array_merge($_POST, $jsonBody);
$action = (string)($input['action'] ?? '');

try {
    $pdo = get_pdo();

    if ($action === 'refresh_ping') {
        $deviceCode = trim((string)($input['device_code'] ?? 'ARD-UNO-01'));
        $stmt = $pdo->prepare('UPDATE devices SET last_seen_at = NOW(), is_connected = 1 WHERE device_code = ?');
        $stmt->execute([$deviceCode]);

        json_response([
            'ok'      => true,
            'message' => "Ping refreshed for {$deviceCode}.",
        ]);
    }

    if ($action === 'test_buzzer') {
        $deviceCode = trim((string)($input['device_code'] ?? 'ARD-UNO-01'));
        $stmt = $pdo->prepare(
            'UPDATE devices SET buzzer_test_requested = 1, last_seen_at = NOW(), is_connected = 1 WHERE device_code = ?'
        );
        $stmt->execute([$deviceCode]);

        json_response([
            'ok'      => true,
            'message' => "Buzzer / alarm test signal queued for {$deviceCode}.",
        ]);
    }

    if ($action === 'update_override') {
        $override = (string)($input['status_override'] ?? 'auto');
        if (!in_array($override, ['auto', 'normal', 'warning', 'danger'], true)) {
            json_response(['ok' => false, 'error' => 'Invalid status override value.'], 400);
        }

        $stmt = $pdo->prepare('UPDATE thresholds SET status_override = ? WHERE id = 1');
        $stmt->execute([$override]);

        json_response([
            'ok'              => true,
            'status_override' => $override,
            'message'         => 'Flood status override updated to ' . strtoupper($override) . '.',
        ]);
    }

    if ($action === 'update_thresholds') {
        $warning = (float)($input['warning_level_m'] ?? 2.0);
        $danger  = (float)($input['danger_level_m'] ?? 3.5);

        if ($warning < 0 || $danger <= $warning || $danger > 20) {
            json_response([
                'ok'    => false,
                'error' => 'Warning level must be >= 0 and less than Danger level.',
            ], 400);
        }

        $stmt = $pdo->prepare('UPDATE thresholds SET warning_level_m = ?, danger_level_m = ? WHERE id = 1');
        $stmt->execute([round($warning, 2), round($danger, 2)]);

        json_response([
            'ok'      => true,
            'message' => sprintf('Thresholds saved (Warning: %.2f m, Danger: %.2f m).', $warning, $danger),
        ]);
    }

    if ($action === 'update_notifications') {
        $buzzerEnabled = !empty($input['buzzer_enabled']) ? 1 : 0;
        $popupEnabled  = !empty($input['popup_enabled']) ? 1 : 0;
        $recipient     = trim((string)($input['notification_recipient'] ?? ''));

        $stmt = $pdo->prepare(
            'UPDATE thresholds SET buzzer_enabled = ?, popup_enabled = ?, notification_recipient = ? WHERE id = 1'
        );
        $stmt->execute([$buzzerEnabled, $popupEnabled, $recipient !== '' ? $recipient : null]);

        json_response([
            'ok'      => true,
            'message' => 'Alert & notification settings saved.',
        ]);
    }

    json_response(['ok' => false, 'error' => 'Unknown action.'], 400);
} catch (Throwable $e) {
    json_response(['ok' => false, 'error' => 'Server error processing action.'], 500);
}
