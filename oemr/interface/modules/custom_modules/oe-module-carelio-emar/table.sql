CREATE TABLE IF NOT EXISTS `hms_med_order_schedule` (
  `schedule_id` INT NOT NULL AUTO_INCREMENT,
  `prescription_id` INT NOT NULL,
  `pid` BIGINT NOT NULL,
  `encounter_id` BIGINT DEFAULT NULL,
  `drug_name` VARCHAR(255) NOT NULL,
  `scheduled_time` DATETIME NOT NULL,
  `dose_amount` VARCHAR(100) NOT NULL,
  `route` VARCHAR(32) NOT NULL DEFAULT 'PO',
  `is_high_risk` TINYINT(1) NOT NULL DEFAULT 0,
  `is_prn` TINYINT(1) NOT NULL DEFAULT 0,
  `status` ENUM('SCHEDULED','GIVEN','REFUSED','HELD','OMITTED','DELAYED') NOT NULL DEFAULT 'SCHEDULED',
  `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`schedule_id`),
  KEY `idx_mos_rx` (`prescription_id`),
  KEY `idx_mos_pid_time` (`pid`, `scheduled_time`),
  KEY `idx_mos_status` (`status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `hms_administration` (
  `admin_id` CHAR(36) NOT NULL,
  `schedule_id` INT DEFAULT NULL,
  `pid` BIGINT NOT NULL,
  `encounter_id` BIGINT NOT NULL,
  `drug_name` VARCHAR(255) NOT NULL,
  `dose_given` VARCHAR(100) NOT NULL,
  `route` VARCHAR(32) NOT NULL DEFAULT 'PO',
  `admin_action` ENUM('GIVEN','REFUSED','HELD','OMITTED','SELF_ADMINISTERED') NOT NULL DEFAULT 'GIVEN',
  `actual_time` DATETIME NOT NULL,
  `administered_by` BIGINT NOT NULL DEFAULT 1,
  `barcode_verified` TINYINT(1) NOT NULL DEFAULT 0,
  `administration_site` VARCHAR(100) DEFAULT NULL,
  `hold_or_omission_reason` VARCHAR(255) DEFAULT NULL,
  `late_entry_reason` VARCHAR(255) DEFAULT NULL,
  `pre_dose_observation` VARCHAR(255) DEFAULT NULL,
  `supersedes_admin_id` CHAR(36) DEFAULT NULL,
  `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`admin_id`),
  KEY `idx_adm_sched` (`schedule_id`),
  KEY `idx_adm_pid` (`pid`),
  KEY `idx_adm_enc` (`encounter_id`),
  KEY `idx_adm_time` (`actual_time`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `hms_double_check` (
  `check_id` INT NOT NULL AUTO_INCREMENT,
  `admin_id` CHAR(36) NOT NULL,
  `primary_nurse_id` BIGINT NOT NULL,
  `secondary_nurse_id` BIGINT NOT NULL,
  `pump_rate_verified` TINYINT(1) NOT NULL DEFAULT 1,
  `dosage_calculation_verified` TINYINT(1) NOT NULL DEFAULT 1,
  `signed_at` DATETIME NOT NULL,
  PRIMARY KEY (`check_id`),
  KEY `idx_dc_admin` (`admin_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `hms_bsa_calc` (
  `calc_id` INT NOT NULL AUTO_INCREMENT,
  `pid` BIGINT NOT NULL,
  `weight_kg` DECIMAL(5,2) NOT NULL,
  `height_cm` DECIMAL(5,2) NOT NULL,
  `calculated_bsa` DECIMAL(4,2) NOT NULL,
  `calculated_by` BIGINT NOT NULL DEFAULT 1,
  `calculated_at` DATETIME NOT NULL,
  PRIMARY KEY (`calc_id`),
  KEY `idx_bsa_pid` (`pid`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `hms_med_reconciliation` (
  `recon_id` INT NOT NULL AUTO_INCREMENT,
  `pid` BIGINT NOT NULL,
  `encounter_id` BIGINT DEFAULT NULL,
  `stage` ENUM('ADMISSION','TRANSFER','DISCHARGE') NOT NULL DEFAULT 'ADMISSION',
  `med_source` VARCHAR(150) NOT NULL DEFAULT 'Patient / Pharmacy / Outpatient List',
  `discrepancies_found` TEXT DEFAULT NULL,
  `decision_summary` TEXT NOT NULL,
  `reviewed_by` BIGINT NOT NULL DEFAULT 1,
  `reviewed_at` DATETIME NOT NULL,
  PRIMARY KEY (`recon_id`),
  KEY `idx_mr_pid` (`pid`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
