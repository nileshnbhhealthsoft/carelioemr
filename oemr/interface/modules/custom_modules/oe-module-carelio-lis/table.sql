-- Carelio Hospital EHR - Module 11 (Spec 18.11): LIS (Laboratory Information System)
-- Conforming to Client Specification Section 18.11 (Page 44)

CREATE TABLE IF NOT EXISTS `hms_test_map` (
    `id` BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `openemr_procedure_code` VARCHAR(64) NOT NULL UNIQUE,
    `openelis_test_id` VARCHAR(64) NOT NULL,
    `loinc_code` VARCHAR(64) NOT NULL,
    `test_name` VARCHAR(150) NOT NULL,
    `specimen_type` ENUM('BLOOD', 'URINE', 'CSF', 'SWAB', 'TISSUE') NOT NULL DEFAULT 'BLOOD',
    `sample_container` VARCHAR(100) NOT NULL DEFAULT 'Lavender EDTA tube',
    `units` VARCHAR(31) NULL,
    `reference_range` VARCHAR(64) NULL,
    `is_active` TINYINT(1) NOT NULL DEFAULT 1,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX `idx_tm_loinc` (`loinc_code`),
    INDEX `idx_tm_elis` (`openelis_test_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `hms_lis_accession` (
    `id` BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `accession_uuid` CHAR(36) NOT NULL UNIQUE,
    `procedure_order_id` BIGINT NULL,
    `pid` BIGINT NOT NULL,
    `encounter_id` BIGINT NULL,
    `test_code` VARCHAR(64) NOT NULL,
    `test_name` VARCHAR(150) NOT NULL,
    `specimen_barcode` VARCHAR(64) NOT NULL UNIQUE,
    `specimen_type` ENUM('BLOOD', 'URINE', 'CSF', 'SWAB', 'TISSUE') NOT NULL DEFAULT 'BLOOD',
    `sample_container` VARCHAR(100) NOT NULL DEFAULT 'Lavender EDTA tube',
    `collected_by` BIGINT NOT NULL DEFAULT 1,
    `collected_at` DATETIME NOT NULL,
    `received_in_lab_at` DATETIME NULL,
    `status` ENUM('COLLECTED', 'IN_TRANSIT', 'RECEIVED_IN_LAB', 'REJECTED', 'ANALYSED') NOT NULL DEFAULT 'COLLECTED',
    `rejection_reason` VARCHAR(255) NULL,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX `idx_la_pid` (`pid`),
    INDEX `idx_la_ord` (`procedure_order_id`),
    INDEX `idx_la_status` (`status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
