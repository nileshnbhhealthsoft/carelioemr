CREATE TABLE IF NOT EXISTS `hms_report_definition` (
  `report_id` INT NOT NULL AUTO_INCREMENT,
  `metric_code` VARCHAR(64) NOT NULL,
  `metric_name` VARCHAR(200) NOT NULL,
  `category` ENUM('CENSUS_BED', 'CLINICAL_QUALITY', 'COMMITTEE', 'MINISTRY_OF_HEALTH', 'FINANCIAL_REV') NOT NULL DEFAULT 'CENSUS_BED',
  `numerator_sql` TEXT NOT NULL,
  `denominator_sql` TEXT DEFAULT NULL,
  `exclusions_text` TEXT DEFAULT NULL,
  `data_source` VARCHAR(255) DEFAULT 'Read-Only Replica / OpenEMR HMS',
  `reporting_window` ENUM('DAILY', 'MONTHLY', 'QUARTERLY') NOT NULL DEFAULT 'MONTHLY',
  `metric_owner` VARCHAR(150) NOT NULL DEFAULT 'Chief Medical Officer',
  `version` INT NOT NULL DEFAULT 1,
  `is_active` TINYINT(1) NOT NULL DEFAULT 1,
  `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`report_id`),
  UNIQUE KEY `uq_metric_version` (`metric_code`, `version`),
  KEY `idx_rpt_cat_active` (`category`, `is_active`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `hms_report_export_log` (
  `export_id` INT NOT NULL AUTO_INCREMENT,
  `report_id` INT DEFAULT NULL,
  `metric_name` VARCHAR(200) NOT NULL,
  `export_type` ENUM('DASHBOARD_VIEW', 'DRILL_DOWN', 'CSV_EXPORT', 'BOARD_PACK', 'MOH_RETURN') NOT NULL DEFAULT 'DRILL_DOWN',
  `parameters_json` TEXT DEFAULT NULL,
  `row_count` INT NOT NULL DEFAULT 0,
  `reason` VARCHAR(255) NOT NULL,
  `exported_by` INT NOT NULL DEFAULT 0,
  `exported_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`export_id`),
  KEY `idx_export_type_at` (`export_type`, `exported_at`),
  KEY `idx_export_user` (`exported_by`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
