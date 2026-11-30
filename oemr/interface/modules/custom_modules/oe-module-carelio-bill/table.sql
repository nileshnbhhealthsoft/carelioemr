-- Carelio Hospital EHR - Module 6: BILL (Inpatient Billing, Packages & Pricing)

CREATE TABLE IF NOT EXISTS `hms_procedure_service` (
    `id` BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `snomed_concept_id` BIGINT NULL,
    `internal_service_code` VARCHAR(64) NOT NULL UNIQUE,
    `description` VARCHAR(255) NOT NULL,
    `service_category` ENUM('BED_NIGHT', 'MEDICATION', 'PROCEDURE', 'LAB', 'CONSUMABLE', 'PACKAGE') NOT NULL DEFAULT 'PROCEDURE',
    `base_price` DECIMAL(10,2) NOT NULL DEFAULT 0.00,
    `currency` VARCHAR(10) NOT NULL DEFAULT 'XCD',
    `insurance_billing_code` VARCHAR(64) NULL,
    `is_active` TINYINT(1) NOT NULL DEFAULT 1,
    `created_by` BIGINT NOT NULL DEFAULT 1,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX `idx_ps_snomed` (`snomed_concept_id`),
    INDEX `idx_ps_cat` (`service_category`),
    INDEX `idx_ps_active` (`is_active`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `hms_package` (
    `id` BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `package_code` VARCHAR(64) NOT NULL UNIQUE,
    `package_name` VARCHAR(255) NOT NULL,
    `specialty` VARCHAR(100) NULL,
    `total_package_price` DECIMAL(10,2) NOT NULL DEFAULT 0.00,
    `currency` VARCHAR(10) NOT NULL DEFAULT 'XCD',
    `duration_days` INT NOT NULL DEFAULT 1,
    `description` TEXT NULL,
    `is_active` TINYINT(1) NOT NULL DEFAULT 1,
    `created_by` BIGINT NOT NULL DEFAULT 1,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX `idx_pkg_active` (`is_active`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `hms_package_item` (
    `id` BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `package_id` BIGINT UNSIGNED NOT NULL,
    `service_id` BIGINT UNSIGNED NOT NULL,
    `quantity_included` INT NOT NULL DEFAULT 1,
    INDEX `idx_pi_pkg` (`package_id`),
    INDEX `idx_pi_svc` (`service_id`),
    CONSTRAINT `fk_pi_package` FOREIGN KEY (`package_id`) REFERENCES `hms_package`(`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_pi_service` FOREIGN KEY (`service_id`) REFERENCES `hms_procedure_service`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `hms_charge_event` (
    `id` BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `charge_uuid` CHAR(36) NOT NULL UNIQUE,
    `pid` BIGINT NOT NULL,
    `encounter_id` BIGINT NOT NULL,
    `service_type` ENUM('BED_NIGHT', 'MEDICATION', 'PROCEDURE', 'LAB', 'CONSUMABLE', 'PACKAGE') NOT NULL DEFAULT 'PROCEDURE',
    `service_code` VARCHAR(64) NULL,
    `description` VARCHAR(255) NOT NULL,
    `source_event_id` VARCHAR(100) NULL,
    `package_id` BIGINT UNSIGNED NULL,
    `quantity` INT NOT NULL DEFAULT 1,
    `amount` DECIMAL(10,2) NOT NULL DEFAULT 0.00,
    `currency` VARCHAR(10) NOT NULL DEFAULT 'XCD',
    `posted_to_ar` TINYINT(1) NOT NULL DEFAULT 0,
    `billing_id` BIGINT NULL,
    `billed_by` BIGINT NOT NULL DEFAULT 1,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX `idx_ce_pid` (`pid`),
    INDEX `idx_ce_enc` (`encounter_id`),
    INDEX `idx_ce_type` (`service_type`),
    INDEX `idx_ce_src` (`source_event_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
