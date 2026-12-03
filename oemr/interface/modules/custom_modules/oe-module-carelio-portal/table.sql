CREATE TABLE IF NOT EXISTS `hms_portal_share_rule` (
  `rule_id` INT NOT NULL AUTO_INCREMENT,
  `rule_code` VARCHAR(64) NOT NULL,
  `category` ENUM('LAB_RESULT', 'CLINICAL_NOTE', 'RADIOLOGY_REPORT') NOT NULL DEFAULT 'LAB_RESULT',
  `sensitivity_tag` VARCHAR(64) NOT NULL DEFAULT 'ROUTINE',
  `delay_hours` INT NOT NULL DEFAULT 0,
  `requires_provider_review` TINYINT(1) NOT NULL DEFAULT 0,
  `description` VARCHAR(255) DEFAULT NULL,
  `is_active` TINYINT(1) NOT NULL DEFAULT 1,
  `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`rule_id`),
  UNIQUE KEY `uq_portal_rule_code` (`rule_code`),
  KEY `idx_portal_rule_cat` (`category`, `is_active`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `hms_portal_release_queue` (
  `release_id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `pid` BIGINT NOT NULL,
  `encounter_id` BIGINT DEFAULT NULL,
  `category` ENUM('LAB_RESULT', 'CLINICAL_NOTE', 'RADIOLOGY_REPORT') NOT NULL DEFAULT 'LAB_RESULT',
  `source_ref_id` VARCHAR(64) DEFAULT NULL,
  `item_title` VARCHAR(255) NOT NULL,
  `rule_id` INT DEFAULT NULL,
  `available_at` DATETIME NOT NULL,
  `provider_reviewed_by` BIGINT DEFAULT NULL,
  `provider_reviewed_at` DATETIME DEFAULT NULL,
  `blocked_by_restriction` TINYINT(1) NOT NULL DEFAULT 0,
  `status` ENUM('RELEASED', 'HELD_DELAY', 'HELD_REVIEW', 'BLOCKED_RESTRICTED') NOT NULL DEFAULT 'HELD_DELAY',
  `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`release_id`),
  KEY `idx_prq_pid` (`pid`),
  KEY `idx_prq_status` (`status`),
  KEY `idx_prq_avail` (`available_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `hms_survey` (
  `survey_id` INT NOT NULL AUTO_INCREMENT,
  `survey_code` VARCHAR(64) NOT NULL,
  `title` VARCHAR(200) NOT NULL,
  `questions_json` JSON NOT NULL,
  `is_active` TINYINT(1) NOT NULL DEFAULT 1,
  `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`survey_id`),
  UNIQUE KEY `uq_survey_code` (`survey_code`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `hms_survey_response` (
  `response_id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `survey_id` INT NOT NULL,
  `pid` BIGINT NOT NULL,
  `encounter_id` BIGINT NOT NULL,
  `answers_json` JSON NOT NULL,
  `overall_score` DECIMAL(4,2) NOT NULL DEFAULT 5.00,
  `submitted_by` BIGINT NOT NULL DEFAULT 0,
  `submitted_at` DATETIME NOT NULL,
  PRIMARY KEY (`response_id`),
  KEY `idx_sr_survey` (`survey_id`),
  KEY `idx_sr_enc` (`encounter_id`),
  KEY `idx_sr_pid` (`pid`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
