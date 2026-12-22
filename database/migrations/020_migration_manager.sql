-- Migration Manager — tracking tables (idempotent)

SET NAMES utf8mb4;

CREATE TABLE IF NOT EXISTS `migration_history` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `migration_name` VARCHAR(255) NOT NULL,
    `checksum` VARCHAR(64) NOT NULL,
    `applied_at` DATETIME NOT NULL,
    `applied_by` INT UNSIGNED DEFAULT NULL,
    UNIQUE KEY `uk_migration_name` (`migration_name`),
    INDEX `idx_mh_applied` (`applied_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `migration_logs` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `migration_name` VARCHAR(255) NOT NULL,
    `status` ENUM('success','failure') NOT NULL,
    `message` TEXT,
    `applied_by` INT UNSIGNED DEFAULT NULL,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX `idx_ml_name` (`migration_name`),
    INDEX `idx_ml_status` (`status`),
    INDEX `idx_ml_date` (`created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
