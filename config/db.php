<?php
declare(strict_types=1);

require_once __DIR__ . '/env.php';

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

date_default_timezone_set(getenv('APP_TIMEZONE') ?: 'Asia/Manila');

/**
 * Returns a shared PDO instance connected to MySQL/MariaDB (XAMPP port 3307).
 */
function get_pdo(): PDO
{
    static $pdo = null;
    if ($pdo instanceof PDO) {
        return $pdo;
    }

    $host = getenv('DB_HOST') ?: '127.0.0.1';
    $port = getenv('DB_PORT') ?: '3307';
    $name = getenv('DB_NAME') ?: 'smart_flood_cms';
    $user = getenv('DB_USER') ?: 'root';
    $pass = getenv('DB_PASS') !== false ? getenv('DB_PASS') : '';

    $dsn = sprintf('mysql:host=%s;port=%s;dbname=%s;charset=utf8mb4', $host, $port, $name);

    $pdo = new PDO($dsn, $user, $pass, [
        PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES   => false,
    ]);

    return $pdo;
}

/**
 * Escapes HTML output safely.
 */
function e(?string $value): string
{
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}

/**
 * Sends a JSON response and exits.
 */
function json_response(array $data, int $status = 200): void
{
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

/**
 * Returns the currently authenticated user array or null.
 */
function current_user(): ?array
{
    return $_SESSION['user'] ?? null;
}

/**
 * Enforces an authenticated session on HTML pages.
 */
function require_login(): array
{
    $user = current_user();
    if (!$user) {
        header('Location: login.php');
        exit;
    }
    return $user;
}

/**
 * Enforces an authenticated session on JSON API endpoints.
 */
function require_login_api(): array
{
    $user = current_user();
    if (!$user) {
        json_response(['ok' => false, 'error' => 'Unauthorized'], 401);
    }
    return $user;
}

/**
 * Fetches active threshold configuration (id = 1).
 */
function get_thresholds(PDO $pdo): array
{
    $stmt = $pdo->query('SELECT * FROM thresholds ORDER BY id ASC LIMIT 1');
    $row = $stmt->fetch();
    if ($row) {
        return $row;
    }

    return [
        'id'                     => 1,
        'warning_level_m'        => 2.00,
        'danger_level_m'         => 3.50,
        'buzzer_enabled'         => 1,
        'popup_enabled'          => 1,
        'notification_recipient' => 'alerts@barangay-cms.local',
        'status_override'        => 'auto',
        'updated_at'             => date('Y-m-d H:i:s'),
    ];
}

/**
 * Calculates flood status ('normal', 'warning', 'danger') honoring manual overrides.
 */
function calculate_flood_status(float $waterLevelM, array $thresholds): string
{
    $override = $thresholds['status_override'] ?? 'auto';
    if (in_array($override, ['normal', 'warning', 'danger'], true)) {
        return $override;
    }

    $danger  = (float)($thresholds['danger_level_m'] ?? 3.50);
    $warning = (float)($thresholds['warning_level_m'] ?? 2.00);

    if ($waterLevelM >= $danger) {
        return 'danger';
    }
    if ($waterLevelM >= $warning) {
        return 'warning';
    }
    return 'normal';
}

/**
 * Checks whether a device was seen within the given timeout window (default 30s).
 */
function is_device_connected(?string $lastSeenAt, int $timeoutSeconds = 30): bool
{
    if (!$lastSeenAt) {
        return false;
    }
    $ts = strtotime($lastSeenAt);
    if ($ts === false) {
        return false;
    }
    return (time() - $ts) <= $timeoutSeconds;
}

/**
 * Formats a datetime string as a concise relative time label.
 */
function format_time_ago(?string $datetime): string
{
    if (!$datetime) {
        return 'Never';
    }
    $ts = strtotime($datetime);
    if ($ts === false) {
        return 'Unknown';
    }

    $diff = max(0, time() - $ts);
    if ($diff < 5) {
        return 'Just now';
    }
    if ($diff < 60) {
        return $diff . ' secs ago';
    }
    $mins = intdiv($diff, 60);
    if ($mins < 60) {
        return $mins . ($mins === 1 ? ' min ago' : ' mins ago');
    }
    $hours = intdiv($mins, 60);
    if ($hours < 24) {
        return $hours . ($hours === 1 ? ' hour ago' : ' hours ago');
    }
    $days = intdiv($hours, 24);
    return $days . ($days === 1 ? ' day ago' : ' days ago');
}

/**
 * Maps flood status to a human-readable label.
 */
function status_label(string $status): string
{
    return match ($status) {
        'danger'  => 'High Water Level',
        'warning' => 'Rising Water Level',
        default   => 'Normal Water Level',
    };
}
