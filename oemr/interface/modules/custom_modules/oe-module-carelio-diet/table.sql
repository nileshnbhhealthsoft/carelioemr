CREATE TABLE IF NOT EXISTS `hms_diet_order` (
  `order_id` INT NOT NULL AUTO_INCREMENT,
  `pid` BIGINT NOT NULL,
  `encounter_id` BIGINT NOT NULL DEFAULT 0,
  `diet_type` ENUM('REGULAR','DIABETIC','LOW_SODIUM','RENAL','CARDIAC','SOFT','CLEAR_LIQUID','FULL_LIQUID','NPO_FASTING') NOT NULL DEFAULT 'REGULAR',
  `texture_modification` ENUM('REGULAR','MINCED','PUREED','THICKENED_LIQUIDS') NOT NULL DEFAULT 'REGULAR',
  `allergy_flags` VARCHAR(255) DEFAULT NULL,
  `supplements` VARCHAR(150) DEFAULT NULL,
  `notes` VARCHAR(255) DEFAULT NULL,
  `meal_cutoff_flagged` TINYINT(1) NOT NULL DEFAULT 0,
  `status` ENUM('ACTIVE','CANCELLED_NPO','CANCELLED_DISCHARGE','SUPERSEDED') NOT NULL DEFAULT 'ACTIVE',
  `ordered_by` BIGINT NOT NULL DEFAULT 1,
  `effective_time` DATETIME NOT NULL,
  `recorded_time` DATETIME NOT NULL,
  PRIMARY KEY (`order_id`),
  KEY `idx_do_pid_status` (`pid`, `status`),
  KEY `idx_do_enc` (`encounter_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `hms_nutrition_screen` (
  `screen_id` INT NOT NULL AUTO_INCREMENT,
  `pid` BIGINT NOT NULL,
  `encounter_id` BIGINT NOT NULL DEFAULT 0,
  `screening_tool` ENUM('MUST','MST','NRS_2002') NOT NULL DEFAULT 'MUST',
  `bmi_weight_score` TINYINT NOT NULL DEFAULT 0,
  `appetite_intake_score` TINYINT NOT NULL DEFAULT 0,
  `acute_disease_score` TINYINT NOT NULL DEFAULT 0,
  `total_score` TINYINT NOT NULL DEFAULT 0,
  `risk_level` ENUM('LOW','MEDIUM','HIGH_REFERRAL') NOT NULL DEFAULT 'LOW',
  `notes` VARCHAR(255) DEFAULT NULL,
  `screened_by` BIGINT NOT NULL DEFAULT 1,
  `screened_at` DATETIME NOT NULL,
  PRIMARY KEY (`screen_id`),
  KEY `idx_ns_pid` (`pid`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `hms_meal_ticket` (
  `ticket_id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `order_id` INT NOT NULL,
  `pid` BIGINT NOT NULL,
  `encounter_id` BIGINT NOT NULL DEFAULT 0,
  `ward_bed_label` VARCHAR(120) NOT NULL DEFAULT 'Inpatient Ward',
  `meal_date` DATE NOT NULL,
  `meal_period` ENUM('BREAKFAST','LUNCH','DINNER') NOT NULL DEFAULT 'LUNCH',
  `diet_type` VARCHAR(64) NOT NULL,
  `texture_modification` VARCHAR(64) NOT NULL,
  `allergy_flags` VARCHAR(255) DEFAULT NULL,
  `supplements` VARCHAR(150) DEFAULT NULL,
  `status` ENUM('QUEUED','PRINTED','DELIVERED','CANCELLED_NPO','CANCELLED_DISCHARGE') NOT NULL DEFAULT 'QUEUED',
  `created_at` DATETIME NOT NULL,
  PRIMARY KEY (`ticket_id`),
  UNIQUE KEY `uq_order_meal` (`order_id`, `meal_date`, `meal_period`),
  KEY `idx_mt_date_period` (`meal_date`, `meal_period`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE OR REPLACE VIEW `hms_diet_census_view` AS
SELECT d.diet_type,
       d.texture_modification,
       COUNT(*) AS active_patients,
       SUM(CASE WHEN d.allergy_flags IS NOT NULL AND d.allergy_flags <> '' THEN 1 ELSE 0 END) AS with_allergies,
       SUM(CASE WHEN d.supplements IS NOT NULL AND d.supplements <> '' THEN 1 ELSE 0 END) AS with_supplements
FROM hms_diet_order d
WHERE d.status = 'ACTIVE'
GROUP BY d.diet_type, d.texture_modification;
