-- Carelio Hospital EHR - Module 8: HIM (Records and Document Management)
-- Conforming to Client Specification Section 18.8 (Pages 41-42)

CREATE TABLE IF NOT EXISTS `hms_release_log` (
    `id` BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `pid` BIGINT NOT NULL,
    `requestor_name` VARCHAR(150) NOT NULL,
    `requestor_entity` ENUM('COURT', 'INSURER', 'POLICE', 'PATIENT', 'OTHER_HOSPITAL') NOT NULL DEFAULT 'PATIENT',
    `authorization_document_id` INT NOT NULL,
    `disclosed_summary` TEXT NOT NULL,
    `release_status` ENUM('RELEASED', 'BLOCKED_NO_AUTH') NOT NULL DEFAULT 'RELEASED',
    `released_by` BIGINT NOT NULL,
    `released_at` DATETIME NOT NULL,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX `idx_rl_pid` (`pid`),
    INDEX `idx_rl_entity` (`requestor_entity`),
    INDEX `idx_rl_auth_doc` (`authorization_document_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `hms_record_completion` (
    `id` BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `encounter_id` BIGINT NOT NULL,
    `pid` BIGINT NOT NULL,
    `responsible_provider_id` BIGINT NOT NULL,
    `item_needed` ENUM('DISCHARGE_SUMMARY', 'OPERATIVE_NOTE', 'CONSENT_FORM', 'CO_SIGNATURE') NOT NULL DEFAULT 'DISCHARGE_SUMMARY',
    `status` ENUM('OPEN', 'OVERDUE', 'COMPLETED') NOT NULL DEFAULT 'OPEN',
    `deadline` DATETIME NOT NULL,
    `completed_at` DATETIME NULL,
    `completed_by` BIGINT NULL,
    `reminder_sent_at` DATETIME NULL,
    `notes` TEXT NULL,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX `idx_rc_enc` (`encounter_id`),
    INDEX `idx_rc_pid` (`pid`),
    INDEX `idx_rc_prov` (`responsible_provider_id`),
    INDEX `idx_rc_status` (`status`),
    INDEX `idx_rc_deadline` (`deadline`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
