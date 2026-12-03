CREATE TABLE IF NOT EXISTS `hms_bed` (
  `bed_id` INT NOT NULL AUTO_INCREMENT,
  `location_id` BIGINT UNSIGNED NOT NULL,
  `ward_location_id` BIGINT UNSIGNED DEFAULT NULL,
  `bed_label` VARCHAR(100) NOT NULL,
  `current_status` ENUM('READY','RESERVED','OCCUPIED','AWAITING_CLEANING','CLEANING_IN_PROGRESS','AWAITING_INSPECTION','MAINTENANCE_BLOCKED','INFECTION_BLOCKED','UNSTAFFED') NOT NULL DEFAULT 'READY',
  `is_staffed` TINYINT(1) NOT NULL DEFAULT 1,
  `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`bed_id`),
  UNIQUE KEY `uq_bed_location` (`location_id`),
  KEY `idx_bed_ward` (`ward_location_id`),
  KEY `idx_bed_status` (`current_status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `hms_bed_state` (
  `state_id` INT NOT NULL AUTO_INCREMENT,
  `bed_id` INT NOT NULL,
  `blocking_reason` ENUM('HOUSEKEEPING','MAINTENANCE','INFECTION_CONTROL','STAFF_SHORTAGE') NOT NULL,
  `notes` TEXT DEFAULT NULL,
  `blocked_by` BIGINT NOT NULL DEFAULT 1,
  `blocked_at` DATETIME NOT NULL,
  `released_at` DATETIME DEFAULT NULL,
  PRIMARY KEY (`state_id`),
  KEY `idx_bs_bed_open` (`bed_id`, `released_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `hms_movement_event` (
  `movement_id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `pid` BIGINT NOT NULL,
  `encounter_id` BIGINT NOT NULL,
  `movement_type` ENUM('ADMISSION','INTERNAL_TRANSFER','PROCEDURE_TEMPORARY_ABSENCE','DISCHARGE','DECEASED') NOT NULL,
  `source_bed_id` INT DEFAULT NULL,
  `target_bed_id` INT DEFAULT NULL,
  `effective_time` DATETIME NOT NULL,
  `recorded_time` DATETIME NOT NULL,
  `authorized_by` BIGINT NOT NULL DEFAULT 1,
  `transfer_reason` VARCHAR(255) DEFAULT NULL,
  `is_active_occupancy` TINYINT(1) NOT NULL DEFAULT 0,
  `active_bed_lock` INT DEFAULT NULL,
  `active_pid_lock` BIGINT DEFAULT NULL,
  `supersedes_movement_id` BIGINT UNSIGNED DEFAULT NULL,
  PRIMARY KEY (`movement_id`),
  UNIQUE KEY `uq_active_bed` (`active_bed_lock`),
  UNIQUE KEY `uq_active_patient` (`active_pid_lock`),
  KEY `idx_mv_pid` (`pid`),
  KEY `idx_mv_enc` (`encounter_id`),
  KEY `idx_mv_time` (`effective_time`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `hms_bed_reservation` (
  `reservation_id` INT NOT NULL AUTO_INCREMENT,
  `bed_id` INT NOT NULL,
  `pid` BIGINT NOT NULL,
  `reserved_by` BIGINT NOT NULL DEFAULT 1,
  `reserved_at` DATETIME NOT NULL,
  `expires_at` DATETIME NOT NULL,
  `status` ENUM('ACTIVE','CLAIMED','EXPIRED','CANCELLED') NOT NULL DEFAULT 'ACTIVE',
  PRIMARY KEY (`reservation_id`),
  KEY `idx_res_bed_status` (`bed_id`, `status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `hms_admission_request` (
  `request_id` INT NOT NULL AUTO_INCREMENT,
  `pid` BIGINT NOT NULL,
  `encounter_id` BIGINT DEFAULT NULL,
  `requesting_doctor_id` BIGINT NOT NULL DEFAULT 1,
  `requested_care_level` ENUM('ACUTE','STEPDOWN','ICU','ISOLATION') NOT NULL DEFAULT 'ACUTE',
  `acuity_priority` ENUM('EMERGENCY','URGENT','ROUTINE') NOT NULL DEFAULT 'URGENT',
  `target_specialty` VARCHAR(100) DEFAULT NULL,
  `notes` VARCHAR(255) DEFAULT NULL,
  `request_time` DATETIME NOT NULL,
  `status` ENUM('PENDING','BED_ASSIGNED','CANCELLED') NOT NULL DEFAULT 'PENDING',
  PRIMARY KEY (`request_id`),
  KEY `idx_ar_status` (`status`, `acuity_priority`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `hms_boarding_clock` (
  `clock_id` INT NOT NULL AUTO_INCREMENT,
  `pid` BIGINT NOT NULL,
  `encounter_id` BIGINT NOT NULL,
  `ed_admission_decision_time` DATETIME NOT NULL,
  `ward_arrival_time` DATETIME DEFAULT NULL,
  `total_minutes_boarded` INT NOT NULL DEFAULT 0,
  `escalation_level` ENUM('NORMAL','OVER_4_HOURS','OVER_8_HOURS') NOT NULL DEFAULT 'NORMAL',
  PRIMARY KEY (`clock_id`),
  KEY `idx_bc_open` (`ward_arrival_time`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `hms_staffed_bed` (
  `id` INT NOT NULL AUTO_INCREMENT,
  `ward_location_id` BIGINT UNSIGNED NOT NULL,
  `shift_date` DATE NOT NULL,
  `shift_type` ENUM('DAY','NIGHT') NOT NULL DEFAULT 'DAY',
  `rostered_nurses` INT NOT NULL DEFAULT 2,
  `max_staffed_beds` INT NOT NULL DEFAULT 10,
  `override_reason` VARCHAR(255) DEFAULT NULL,
  `updated_by` BIGINT NOT NULL DEFAULT 1,
  `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_ward_shift` (`ward_location_id`, `shift_date`, `shift_type`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `hms_placement_rule` (
  `rule_id` INT NOT NULL AUTO_INCREMENT,
  `location_id` BIGINT UNSIGNED NOT NULL,
  `rule_type` ENUM('GENDER_MATCH','AGE_LIMIT','ISOLATION_ONLY') NOT NULL,
  `rule_value` VARCHAR(100) NOT NULL,
  `is_active` TINYINT(1) NOT NULL DEFAULT 1,
  PRIMARY KEY (`rule_id`),
  KEY `idx_pr_loc` (`location_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `hms_adt_outbox` (
  `outbox_id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `movement_id` BIGINT UNSIGNED NOT NULL,
  `target_service` ENUM('DIET','FAC_CLEANING','BILLING') NOT NULL,
  `payload_json` TEXT DEFAULT NULL,
  `delivered` TINYINT(1) NOT NULL DEFAULT 0,
  `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`outbox_id`),
  KEY `idx_outbox_mv` (`movement_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `hms_task` (
  `task_id` INT NOT NULL AUTO_INCREMENT,
  `bed_id` INT NOT NULL,
  `task_type` ENUM('ROUTINE_BED_CLEAN','TERMINAL_DISINFECTION_ISOLATION','LINEN_RESTOCK') NOT NULL DEFAULT 'ROUTINE_BED_CLEAN',
  `triggered_by_movement_id` BIGINT UNSIGNED DEFAULT NULL,
  `status` ENUM('PENDING','IN_PROGRESS','COMPLETED','INSPECTED') NOT NULL DEFAULT 'PENDING',
  `assigned_housekeeper_id` BIGINT DEFAULT NULL,
  `created_at` DATETIME NOT NULL,
  `completed_at` DATETIME DEFAULT NULL,
  PRIMARY KEY (`task_id`),
  KEY `idx_task_bed_status` (`bed_id`, `status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `hms_isolation_flag` (
  `isolation_id` INT NOT NULL AUTO_INCREMENT,
  `pid` BIGINT NOT NULL,
  `precaution_type` ENUM('CONTACT','DROPLET','AIRBORNE','PROTECTIVE_REVERSE') NOT NULL,
  `organism_isolated` VARCHAR(150) DEFAULT NULL,
  `flagged_by` BIGINT NOT NULL DEFAULT 1,
  `effective_from` DATETIME NOT NULL,
  `resolved_at` DATETIME DEFAULT NULL,
  PRIMARY KEY (`isolation_id`),
  KEY `idx_iso_pid_open` (`pid`, `resolved_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `hms_roster_shift` (
  `roster_id` INT NOT NULL AUTO_INCREMENT,
  `ward_location_id` BIGINT UNSIGNED NOT NULL,
  `shift_date` DATE NOT NULL,
  `shift_period` ENUM('MORNING','EVENING','NIGHT') NOT NULL DEFAULT 'MORNING',
  `assigned_staff_id` BIGINT NOT NULL,
  `role_in_shift` ENUM('NURSE_IN_CHARGE','STAFF_NURSE','HEALTHCARE_ASSISTANT') NOT NULL DEFAULT 'STAFF_NURSE',
  PRIMARY KEY (`roster_id`),
  KEY `idx_rs_ward_date` (`ward_location_id`, `shift_date`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
