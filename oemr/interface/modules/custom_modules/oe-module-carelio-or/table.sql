CREATE TABLE IF NOT EXISTS `hms_theatre_list` (
  `list_id` INT NOT NULL AUTO_INCREMENT,
  `theatre_id` INT NOT NULL DEFAULT 0,
  `theatre_name` VARCHAR(120) NOT NULL DEFAULT 'Main OR-1',
  `theatre_date` DATE NOT NULL,
  `created_by` BIGINT NOT NULL DEFAULT 1,
  `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`list_id`),
  KEY `idx_tl_date` (`theatre_date`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `hms_theatre_case` (
  `case_id` INT NOT NULL AUTO_INCREMENT,
  `list_id` INT NOT NULL,
  `pid` BIGINT NOT NULL,
  `encounter_id` BIGINT NOT NULL DEFAULT 0,
  `primary_surgeon_id` BIGINT NOT NULL DEFAULT 1,
  `anesthetist_id` BIGINT DEFAULT NULL,
  `planned_procedure` VARCHAR(255) NOT NULL,
  `snomed_code` VARCHAR(64) DEFAULT NULL,
  `priority` ENUM('ELECTIVE','URGENT','EMERGENCY') NOT NULL DEFAULT 'ELECTIVE',
  `status` ENUM('SCHEDULED','IN_ROOM','IN_SURGERY','IN_PACU','COMPLETED','CANCELLED') NOT NULL DEFAULT 'SCHEDULED',
  `is_return_to_theatre` TINYINT(1) NOT NULL DEFAULT 0,
  `time_patient_in_room` DATETIME DEFAULT NULL,
  `time_anesthesia_start` DATETIME DEFAULT NULL,
  `time_incision` DATETIME DEFAULT NULL,
  `time_closure` DATETIME DEFAULT NULL,
  `time_patient_to_pacu` DATETIME DEFAULT NULL,
  `operative_note` TEXT DEFAULT NULL,
  `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`case_id`),
  KEY `idx_tc_list` (`list_id`),
  KEY `idx_tc_pid` (`pid`),
  KEY `idx_tc_status` (`status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `hms_who_checklist` (
  `checklist_id` INT NOT NULL AUTO_INCREMENT,
  `case_id` INT NOT NULL,
  `phase_1_signin_completed` TINYINT(1) NOT NULL DEFAULT 0,
  `signin_timestamp` DATETIME DEFAULT NULL,
  `phase_2_timeout_completed` TINYINT(1) NOT NULL DEFAULT 0,
  `timeout_timestamp` DATETIME DEFAULT NULL,
  `phase_3_signout_completed` TINYINT(1) NOT NULL DEFAULT 0,
  `signout_timestamp` DATETIME DEFAULT NULL,
  `verified_by` BIGINT NOT NULL DEFAULT 1,
  PRIMARY KEY (`checklist_id`),
  UNIQUE KEY `uq_who_case` (`case_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `hms_anesthesia_record` (
  `anesthesia_id` INT NOT NULL AUTO_INCREMENT,
  `case_id` INT NOT NULL,
  `anesthesia_type` ENUM('GENERAL','SPINAL','EPIDURAL','MAC','LOCAL') NOT NULL DEFAULT 'GENERAL',
  `airway_type` ENUM('ETT','LMA','MASK','NONE') NOT NULL DEFAULT 'ETT',
  `asa_grade` ENUM('I','II','III','IV','V') NOT NULL DEFAULT 'II',
  `estimated_blood_loss_ml` INT NOT NULL DEFAULT 0,
  `iv_fluids_ml` INT NOT NULL DEFAULT 0,
  `notes` TEXT DEFAULT NULL,
  `recorded_by` BIGINT NOT NULL DEFAULT 1,
  `recorded_at` DATETIME NOT NULL,
  PRIMARY KEY (`anesthesia_id`),
  UNIQUE KEY `uq_anes_case` (`case_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `hms_implant` (
  `implant_id` INT NOT NULL AUTO_INCREMENT,
  `case_id` INT NOT NULL,
  `pid` BIGINT NOT NULL,
  `implant_type` VARCHAR(150) NOT NULL,
  `manufacturer` VARCHAR(150) NOT NULL,
  `model_number` VARCHAR(100) DEFAULT NULL,
  `lot_serial_number` VARCHAR(64) NOT NULL,
  `recorded_by` BIGINT NOT NULL DEFAULT 1,
  `recorded_at` DATETIME NOT NULL,
  PRIMARY KEY (`implant_id`),
  KEY `idx_imp_case` (`case_id`),
  KEY `idx_imp_pid` (`pid`),
  KEY `idx_imp_lot` (`lot_serial_number`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `hms_recovery_score` (
  `score_id` INT NOT NULL AUTO_INCREMENT,
  `case_id` INT NOT NULL,
  `aldrete_score` INT NOT NULL DEFAULT 8,
  `discharge_criteria_met` TINYINT(1) NOT NULL DEFAULT 0,
  `pacu_notes` VARCHAR(255) DEFAULT NULL,
  `scored_by` BIGINT NOT NULL DEFAULT 1,
  `scored_at` DATETIME NOT NULL,
  PRIMARY KEY (`score_id`),
  KEY `idx_rec_case` (`case_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
