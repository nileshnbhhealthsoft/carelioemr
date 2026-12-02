-- Carelio Hospital EHR - Module 10 (Spec 18.10): RIS (Radiology & PACS)
-- Conforming to Client Specification Section 18.10 (Page 43)

CREATE TABLE IF NOT EXISTS `hms_worklist_entry` (
    `id` BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `accession_number` VARCHAR(32) NOT NULL UNIQUE,
    `procedure_order_id` BIGINT NULL,
    `pid` BIGINT NOT NULL,
    `encounter_id` BIGINT NULL,
    `modality` ENUM('CR', 'DX', 'CT', 'MR', 'US', 'XA') NOT NULL DEFAULT 'DX',
    `study_description` VARCHAR(255) NOT NULL,
    `scheduled_time` DATETIME NOT NULL,
    `station_aet` VARCHAR(64) NOT NULL DEFAULT 'ORTHANC_MWL',
    `status` ENUM('SENT_TO_PACS', 'IN_PROGRESS', 'COMPLETED', 'CANCELLED') NOT NULL DEFAULT 'SENT_TO_PACS',
    `created_by` BIGINT NOT NULL DEFAULT 1,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX `idx_wl_pid` (`pid`),
    INDEX `idx_wl_ord` (`procedure_order_id`),
    INDEX `idx_wl_mod` (`modality`),
    INDEX `idx_wl_status` (`status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `hms_study_link` (
    `id` BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `accession_number` VARCHAR(32) NOT NULL,
    `study_instance_uid` VARCHAR(128) NOT NULL UNIQUE,
    `orthanc_study_id` VARCHAR(64) NOT NULL,
    `series_count` INT NOT NULL DEFAULT 1,
    `instance_count` INT NOT NULL DEFAULT 1,
    `viewer_url` VARCHAR(255) NOT NULL,
    `linked_at` DATETIME NOT NULL,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX `idx_sl_acc` (`accession_number`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `hms_dose_log` (
    `id` BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `accession_number` VARCHAR(32) NOT NULL,
    `pid` BIGINT NOT NULL,
    `dose_area_product` DECIMAL(10,3) NULL,
    `ctdi_vol` DECIMAL(10,3) NULL,
    `fluoro_time_seconds` INT NULL,
    `operator_id` BIGINT NOT NULL DEFAULT 1,
    `recorded_at` DATETIME NOT NULL,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX `idx_dl_acc` (`accession_number`),
    INDEX `idx_dl_pid` (`pid`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `hms_report_template` (
    `id` BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `template_code` VARCHAR(64) NOT NULL UNIQUE,
    `modality` ENUM('CR', 'DX', 'CT', 'MR', 'US', 'XA') NOT NULL DEFAULT 'DX',
    `anatomy` VARCHAR(100) NOT NULL,
    `title` VARCHAR(150) NOT NULL,
    `template_text` LONGTEXT NOT NULL,
    `created_by` BIGINT NOT NULL DEFAULT 1,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX `idx_rt_mod` (`modality`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
