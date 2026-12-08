-- Smart Flood Detection and Early Warning System CMS
-- Database Schema & Seed Data (MySQL / MariaDB)

CREATE DATABASE IF NOT EXISTS `smart_flood_cms`
  CHARACTER SET utf8mb4
  COLLATE utf8mb4_unicode_ci;

USE `smart_flood_cms`;

-- 1. CMS Users
CREATE TABLE IF NOT EXISTS `users` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `full_name` VARCHAR(120) NOT NULL,
  `username` VARCHAR(60) NOT NULL,
  `password_hash` VARCHAR(255) NOT NULL,
  `email` VARCHAR(150) NOT NULL,
  `role` ENUM('admin', 'operator') NOT NULL DEFAULT 'operator',
  `status` ENUM('active', 'inactive') NOT NULL DEFAULT 'active',
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_users_username` (`username`),
  UNIQUE KEY `uq_users_email` (`email`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 2. Hardware Devices (Arduino UNO / Nano ESP32)
CREATE TABLE IF NOT EXISTS `devices` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `device_code` VARCHAR(50) NOT NULL,
  `device_name` VARCHAR(120) NOT NULL,
  `connection_type` ENUM('USB Serial', 'Wi-Fi') NOT NULL DEFAULT 'USB Serial',
  `last_seen_at` DATETIME NULL DEFAULT NULL,
  `is_connected` TINYINT(1) NOT NULL DEFAULT 0,
  `buzzer_test_requested` TINYINT(1) NOT NULL DEFAULT 0,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_devices_code` (`device_code`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 3. Flood Thresholds & Notification Settings
CREATE TABLE IF NOT EXISTS `thresholds` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `warning_level_m` DECIMAL(5,2) NOT NULL DEFAULT 2.00,
  `danger_level_m` DECIMAL(5,2) NOT NULL DEFAULT 3.50,
  `buzzer_enabled` TINYINT(1) NOT NULL DEFAULT 1,
  `popup_enabled` TINYINT(1) NOT NULL DEFAULT 1,
  `notification_recipient` VARCHAR(255) NULL DEFAULT NULL,
  `status_override` ENUM('auto', 'normal', 'warning', 'danger') NOT NULL DEFAULT 'auto',
  `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 4. Sensor Readings
CREATE TABLE IF NOT EXISTS `sensor_readings` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `device_id` INT UNSIGNED NOT NULL,
  `water_level_m` DECIMAL(5,2) NOT NULL,
  `flood_status` ENUM('normal', 'warning', 'danger') NOT NULL DEFAULT 'normal',
  `recorded_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_readings_device_time` (`device_id`, `recorded_at`),
  KEY `idx_readings_status` (`flood_status`),
  CONSTRAINT `fk_readings_device`
    FOREIGN KEY (`device_id`) REFERENCES `devices` (`id`)
    ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 5. Flood Alerts
CREATE TABLE IF NOT EXISTS `alerts` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `device_id` INT UNSIGNED NOT NULL,
  `reading_id` INT UNSIGNED NULL DEFAULT NULL,
  `alert_level` ENUM('warning', 'danger') NOT NULL,
  `message` VARCHAR(255) NOT NULL,
  `remarks` VARCHAR(255) NULL DEFAULT NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_alerts_device_time` (`device_id`, `created_at`),
  CONSTRAINT `fk_alerts_device`
    FOREIGN KEY (`device_id`) REFERENCES `devices` (`id`)
    ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT `fk_alerts_reading`
    FOREIGN KEY (`reading_id`) REFERENCES `sensor_readings` (`id`)
    ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================================
-- Seed Data (Idempotent)
-- ============================================================================

-- Default admin account: username = admin, password = admin123
INSERT IGNORE INTO `users` (`id`, `full_name`, `username`, `password_hash`, `email`, `role`, `status`) VALUES
  (1, 'Juan Dela Cruz', 'admin', '$2y$10$us2dV/OLp5hAdaxANKEnnuUTIhSCx9SXaJRZC7fmceaaz4HUbBcBa', 'admin@floodcms.local', 'admin', 'active'),
  (2, 'Maria Santos', 'msantos', '$2y$10$us2dV/OLp5hAdaxANKEnnuUTIhSCx9SXaJRZC7fmceaaz4HUbBcBa', 'maria.santos@floodcms.local', 'operator', 'active'),
  (3, 'Pedro Reyes', 'preyes', '$2y$10$us2dV/OLp5hAdaxANKEnnuUTIhSCx9SXaJRZC7fmceaaz4HUbBcBa', 'pedro.reyes@floodcms.local', 'operator', 'inactive');

INSERT IGNORE INTO `devices` (`id`, `device_code`, `device_name`, `connection_type`, `last_seen_at`, `is_connected`, `buzzer_test_requested`) VALUES
  (1, 'ARD-UNO-01', 'Arduino UNO Water Sensor', 'USB Serial', NOW(), 1, 0);

INSERT IGNORE INTO `thresholds` (`id`, `warning_level_m`, `danger_level_m`, `buzzer_enabled`, `popup_enabled`, `notification_recipient`, `status_override`) VALUES
  (1, 2.00, 3.50, 1, 1, 'alerts@barangay-cms.local', 'auto');

INSERT IGNORE INTO `sensor_readings` (`id`, `device_id`, `water_level_m`, `flood_status`, `recorded_at`) VALUES
  (1, 1, 0.80, 'normal',  DATE_SUB(NOW(), INTERVAL 11 HOUR)),
  (2, 1, 1.15, 'normal',  DATE_SUB(NOW(), INTERVAL 9 HOUR)),
  (3, 1, 2.10, 'warning', DATE_SUB(NOW(), INTERVAL 7 HOUR)),
  (4, 1, 2.85, 'warning', DATE_SUB(NOW(), INTERVAL 5 HOUR)),
  (5, 1, 3.60, 'danger',  DATE_SUB(NOW(), INTERVAL 3 HOUR)),
  (6, 1, 1.40, 'normal',  DATE_SUB(NOW(), INTERVAL 1 HOUR)),
  (7, 1, 0.90, 'normal',  DATE_SUB(NOW(), INTERVAL 10 MINUTE));

INSERT IGNORE INTO `alerts` (`id`, `device_id`, `reading_id`, `alert_level`, `message`, `remarks`, `created_at`) VALUES
  (1, 1, 3, 'warning', 'Water level reached 2.10 m (Warning)', 'Rising water detected; monitoring interval tightened.', DATE_SUB(NOW(), INTERVAL 7 HOUR)),
  (2, 1, 4, 'warning', 'Water level reached 2.85 m (Warning)', 'Dashboard warning banner displayed to operators.', DATE_SUB(NOW(), INTERVAL 5 HOUR)),
  (3, 1, 5, 'danger',  'CRITICAL: Water level reached 3.60 m (Danger)', 'Buzzer alarm activated; SMS/Email alert dispatched.', DATE_SUB(NOW(), INTERVAL 3 HOUR));
