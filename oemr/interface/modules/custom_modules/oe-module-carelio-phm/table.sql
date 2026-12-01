-- Carelio Hospital EHR - Module 7: PHM (Inpatient Pharmacy & Controlled Substances)

CREATE TABLE IF NOT EXISTS `hms_controlled_register` (
    `id` BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `drug_id` INT NOT NULL,
    `location_id` BIGINT UNSIGNED NULL,
    `transaction_type` ENUM('RECEIPT', 'DISPENSE_TO_PATIENT', 'RETURN', 'WASTE', 'AUDIT_COUNT') NOT NULL,
    `pid` BIGINT NULL,
    `dose_given` DECIMAL(10,2) NOT NULL DEFAULT 0.00,
    `dose_wasted` DECIMAL(10,2) NOT NULL DEFAULT 0.00,
    `balance_on_hand` DECIMAL(10,2) NOT NULL DEFAULT 0.00,
    `primary_user_id` BIGINT NOT NULL,
    `witness_user_id` BIGINT NOT NULL,
    `notes` TEXT NULL,
    `transaction_time` DATETIME NOT NULL,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX `idx_cr_drug` (`drug_id`),
    INDEX `idx_cr_loc` (`location_id`),
    INDEX `idx_cr_pid` (`pid`),
    INDEX `idx_cr_type` (`transaction_type`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `hms_local_drug` (
    `id` BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `local_brand_name` VARCHAR(150) NOT NULL,
    `active_ingredient` VARCHAR(150) NOT NULL,
    `strength` VARCHAR(50) NOT NULL,
    `unit` VARCHAR(30) NOT NULL DEFAULT 'mg',
    `rxnorm_concept_id` INT NOT NULL,
    `drug_id` INT NULL,
    `is_controlled` TINYINT(1) NOT NULL DEFAULT 0,
    `is_active` TINYINT(1) NOT NULL DEFAULT 1,
    `created_by` BIGINT NOT NULL DEFAULT 1,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY `uq_local_brand` (`local_brand_name`, `strength`),
    INDEX `idx_ld_rxcui` (`rxnorm_concept_id`),
    INDEX `idx_ld_ctrl` (`is_controlled`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `hms_drug_interaction` (
    `id` BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `rxnorm_cui_1` INT NOT NULL,
    `drug_name_1` VARCHAR(150) NOT NULL,
    `rxnorm_cui_2` INT NOT NULL,
    `drug_name_2` VARCHAR(150) NOT NULL,
    `severity` ENUM('CONTRAINDICATED', 'MAJOR', 'MODERATE', 'MINOR') NOT NULL DEFAULT 'MAJOR',
    `clinical_effect` TEXT NOT NULL,
    `recommended_action` TEXT NOT NULL,
    `is_active` TINYINT(1) NOT NULL DEFAULT 1,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX `idx_di_cui1` (`rxnorm_cui_1`),
    INDEX `idx_di_cui2` (`rxnorm_cui_2`),
    INDEX `idx_di_sev` (`severity`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
