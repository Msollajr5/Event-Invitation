-- ============================================================================
-- Leula Events — Non-Destructive Hosted MySQL Schema Sync
-- Safe to run on an existing production database in phpMyAdmin.
-- Preserves ALL existing users, events, guests, invitations, and check-ins.
-- ============================================================================

SET NAMES utf8mb4;

CREATE TABLE IF NOT EXISTS `invitation_sites` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    `event_id` BIGINT UNSIGNED NOT NULL UNIQUE,
    `template_id` VARCHAR(80) NOT NULL DEFAULT 'jasmine_green',
    `slug` VARCHAR(140) NOT NULL UNIQUE,
    `status` VARCHAR(20) NOT NULL DEFAULT 'draft',
    `content` LONGTEXT NOT NULL,
    `published_content` LONGTEXT NULL,
    `published_template_id` VARCHAR(80) NULL,
    `version` INT UNSIGNED NOT NULL DEFAULT 1,
    `created_by` BIGINT UNSIGNED NULL,
    `published_at` DATETIME NULL,
    `created_at` DATETIME DEFAULT CURRENT_TIMESTAMP,
    `updated_at` DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `invitation_site_media` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    `event_id` BIGINT UNSIGNED NOT NULL,
    `kind` VARCHAR(20) NOT NULL DEFAULT 'image',
    `file_path` VARCHAR(255) NOT NULL,
    `mime` VARCHAR(80) NULL,
    `size_bytes` INT UNSIGNED NOT NULL DEFAULT 0,
    `original_name` VARCHAR(255) NULL,
    `uploaded_by` BIGINT UNSIGNED NULL,
    `created_at` DATETIME DEFAULT CURRENT_TIMESTAMP,
    KEY `idx_ism_event` (`event_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `invitation_guestbook` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    `event_id` BIGINT UNSIGNED NOT NULL,
    `guest_id` BIGINT UNSIGNED NULL,
    `author_name` VARCHAR(120) NOT NULL,
    `message` TEXT NOT NULL,
    `attending` VARCHAR(20) NOT NULL DEFAULT 'yes',
    `status` VARCHAR(20) NOT NULL DEFAULT 'approved',
    `ip_address` VARCHAR(64) NULL,
    `created_at` DATETIME DEFAULT CURRENT_TIMESTAMP,
    KEY `idx_igb_event` (`event_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `sec_remember_tokens` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    `user_id` INT UNSIGNED NOT NULL,
    `selector` VARCHAR(32) NOT NULL UNIQUE,
    `validator_hash` VARCHAR(64) NOT NULL,
    `expires_at` DATETIME NOT NULL,
    `created_at` DATETIME DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `sec_password_reset_tokens` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    `user_id` INT UNSIGNED NOT NULL,
    `token_hash` VARCHAR(64) NOT NULL UNIQUE,
    `expires_at` DATETIME NOT NULL,
    `used_at` DATETIME NULL,
    `created_at` DATETIME DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `sec_totp_secrets` (
    `user_id` INT UNSIGNED NOT NULL PRIMARY KEY,
    `secret` VARCHAR(64) NOT NULL,
    `enabled` TINYINT(1) NOT NULL DEFAULT 0,
    `recovery_hashes` TEXT NULL,
    `updated_at` DATETIME DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
