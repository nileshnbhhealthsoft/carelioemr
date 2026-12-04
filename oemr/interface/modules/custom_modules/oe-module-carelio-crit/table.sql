CREATE TABLE IF NOT EXISTS `hms_flowsheet_row` (
  `row_id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `pid` BIGINT NOT NULL,
  `encounter_id` BIGINT NOT NULL DEFAULT 0,
  `recorded_time` DATETIME NOT NULL,
  `entry_time` DATETIME NOT NULL,
  `parameter_name` VARCHAR(64) NOT NULL,
  `parameter_value` VARCHAR(64) NOT NULL,
  `units` VARCHAR(32) DEFAULT NULL,
  `data_source` ENUM('MANUAL_ENTRY','DEVICE_FEED') NOT NULL DEFAULT 'MANUAL_ENTRY',
  `is_validated` TINYINT(1) NOT NULL DEFAULT 1,
  `entered_by` BIGINT NOT NULL DEFAULT 1,
  PRIMARY KEY (`row_id`),
  KEY `idx_fs_pid_time` (`pid`, `recorded_time`),
  KEY `idx_fs_enc` (`encounter_id`),
  KEY `idx_fs_param` (`parameter_name`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `hms_device_assignment` (
  `assignment_id` INT NOT NULL AUTO_INCREMENT,
  `bed_id` INT NOT NULL,
  `device_type` ENUM('VENTILATOR','BEDSIDE_MONITOR','INFUSION_PUMP','DIALYSIS') NOT NULL DEFAULT 'BEDSIDE_MONITOR',
  `device_identifier` VARCHAR(100) NOT NULL,
  `assigned_from` DATETIME NOT NULL,
  `assigned_to` DATETIME DEFAULT NULL,
  `assigned_by` BIGINT NOT NULL DEFAULT 1,
  PRIMARY KEY (`assignment_id`),
  KEY `idx_da_bed` (`bed_id`, `assigned_to`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `hms_device_reading` (
  `reading_id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `assignment_id` INT NOT NULL,
  `pid` BIGINT NOT NULL DEFAULT 0,
  `encounter_id` BIGINT NOT NULL DEFAULT 0,
  `raw_data` JSON NOT NULL,
  `is_validated` TINYINT(1) NOT NULL DEFAULT 0,
  `validated_by` BIGINT DEFAULT NULL,
  `validated_at` DATETIME DEFAULT NULL,
  `received_at` DATETIME NOT NULL,
  PRIMARY KEY (`reading_id`),
  KEY `idx_dr_assign` (`assignment_id`),
  KEY `idx_dr_val` (`is_validated`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `hms_fluid_balance` (
  `balance_id` INT NOT NULL AUTO_INCREMENT,
  `pid` BIGINT NOT NULL,
  `encounter_id` BIGINT NOT NULL DEFAULT 0,
  `shift_start` DATETIME NOT NULL,
  `shift_end` DATETIME NOT NULL,
  `iv_intake_ml` INT NOT NULL DEFAULT 0,
  `blood_intake_ml` INT NOT NULL DEFAULT 0,
  `enteral_intake_ml` INT NOT NULL DEFAULT 0,
  `total_intake_ml` INT NOT NULL DEFAULT 0,
  `urine_output_ml` INT NOT NULL DEFAULT 0,
  `drain_output_ml` INT NOT NULL DEFAULT 0,
  `aspirate_output_ml` INT NOT NULL DEFAULT 0,
  `total_output_ml` INT NOT NULL DEFAULT 0,
  `net_balance_ml` INT NOT NULL DEFAULT 0,
  `recorded_by` BIGINT NOT NULL DEFAULT 1,
  `recorded_at` DATETIME NOT NULL,
  PRIMARY KEY (`balance_id`),
  KEY `idx_fb_pid` (`pid`),
  KEY `idx_fb_enc` (`encounter_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `hms_severity_score` (
  `score_id` INT NOT NULL AUTO_INCREMENT,
  `pid` BIGINT NOT NULL,
  `encounter_id` BIGINT NOT NULL DEFAULT 0,
  `score_type` ENUM('APACHE_II','SOFA','PEWS') NOT NULL DEFAULT 'SOFA',
  `score_value` INT NOT NULL DEFAULT 0,
  `details_json` JSON DEFAULT NULL,
  `calculated_by` BIGINT NOT NULL DEFAULT 1,
  `calculated_at` DATETIME NOT NULL,
  PRIMARY KEY (`score_id`),
  KEY `idx_ss_pid` (`pid`),
  KEY `idx_ss_enc` (`encounter_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
