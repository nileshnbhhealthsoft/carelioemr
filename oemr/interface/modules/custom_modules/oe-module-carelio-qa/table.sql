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

CREATE TABLE IF NOT EXISTS `hms_incident` (
  `incident_id` INT NOT NULL AUTO_INCREMENT,
  `incident_code` VARCHAR(64) NOT NULL,
  `pid` BIGINT DEFAULT NULL,
  `encounter_id` BIGINT DEFAULT NULL,
  `incident_type` ENUM('PATIENT_FALL','MEDICATION_ERROR','NEEDLE_STICK','PRESSURE_INJURY','TRANSFUSION_REACTION','NEAR_MISS','SECURITY','OTHER') NOT NULL DEFAULT 'OTHER',
  `severity` ENUM('LOW','MODERATE','HIGH','SENTINEL') NOT NULL DEFAULT 'MODERATE',
  `location_label` VARCHAR(120) NOT NULL DEFAULT 'Inpatient Ward',
  `description` TEXT NOT NULL,
  `root_cause_summary` TEXT DEFAULT NULL,
  `status` ENUM('REPORTED','UNDER_INVESTIGATION','CAPA_OPEN','CLOSED') NOT NULL DEFAULT 'CAPA_OPEN',
  `reported_by` BIGINT NOT NULL DEFAULT 1,
  `occurred_at` DATETIME NOT NULL,
  `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`incident_id`),
  UNIQUE KEY `uq_inc_code` (`incident_code`),
  KEY `idx_inc_status` (`status`),
  KEY `idx_inc_sev` (`severity`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `hms_corrective_action` (
  `action_id` INT NOT NULL AUTO_INCREMENT,
  `incident_id` INT NOT NULL,
  `action_title` VARCHAR(255) NOT NULL,
  `owner_user_id` BIGINT NOT NULL DEFAULT 1,
  `due_date` DATE NOT NULL,
  `status` ENUM('OPEN','IN_PROGRESS','COMPLETED','VERIFIED') NOT NULL DEFAULT 'OPEN',
  `completed_at` DATETIME DEFAULT NULL,
  `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`action_id`),
  KEY `idx_ca_inc` (`incident_id`),
  KEY `idx_ca_status` (`status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `hms_infection_case` (
  `case_id` INT NOT NULL AUTO_INCREMENT,
  `pid` BIGINT NOT NULL,
  `encounter_id` BIGINT NOT NULL DEFAULT 0,
  `organism` VARCHAR(150) NOT NULL,
  `specimen_source` VARCHAR(100) NOT NULL DEFAULT 'Blood Culture',
  `hai_classification` ENUM('HA_SSI','HA_CLABSI','HA_VAP','HA_CAUTI','CA_COMMUNITY','OUTBREAK_WATCH') NOT NULL DEFAULT 'OUTBREAK_WATCH',
  `ward_label` VARCHAR(120) DEFAULT 'Inpatient Ward',
  `status` ENUM('ACTIVE_SURVEILLANCE','ISOLATED','RESOLVED') NOT NULL DEFAULT 'ACTIVE_SURVEILLANCE',
  `flagged_by` BIGINT NOT NULL DEFAULT 1,
  `detected_at` DATETIME NOT NULL,
  PRIMARY KEY (`case_id`),
  KEY `idx_ic_pid` (`pid`),
  KEY `idx_ic_hai` (`hai_classification`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `hms_audit_check` (
  `audit_id` INT NOT NULL AUTO_INCREMENT,
  `audit_type` ENUM('HAND_HYGIENE','BUNDLE_COMPLIANCE','MED_SAFETY','FIRE_SAFETY') NOT NULL DEFAULT 'HAND_HYGIENE',
  `ward_label` VARCHAR(120) NOT NULL,
  `opportunities_observed` INT NOT NULL DEFAULT 10,
  `compliant_count` INT NOT NULL DEFAULT 9,
  `compliance_pct` DECIMAL(5,2) NOT NULL DEFAULT 90.00,
  `notes` VARCHAR(255) DEFAULT NULL,
  `auditor_id` BIGINT NOT NULL DEFAULT 1,
  `audited_at` DATETIME NOT NULL,
  PRIMARY KEY (`audit_id`),
  KEY `idx_ac_type` (`audit_type`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `hms_complaint` (
  `complaint_id` INT NOT NULL AUTO_INCREMENT,
  `pid` BIGINT DEFAULT NULL,
  `complainant_name` VARCHAR(150) NOT NULL,
  `category` ENUM('CLINICAL_CARE','COMMUNICATION','WAIT_TIME','BILLING','FACILITY') NOT NULL DEFAULT 'CLINICAL_CARE',
  `summary` TEXT NOT NULL,
  `resolution_notes` TEXT DEFAULT NULL,
  `status` ENUM('OPEN','INVESTIGATING','RESOLVED') NOT NULL DEFAULT 'OPEN',
  `logged_by` BIGINT NOT NULL DEFAULT 1,
  `logged_at` DATETIME NOT NULL,
  PRIMARY KEY (`complaint_id`),
  KEY `idx_comp_status` (`status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `hms_policy_document` (
  `policy_id` INT NOT NULL AUTO_INCREMENT,
  `policy_code` VARCHAR(64) NOT NULL,
  `title` VARCHAR(200) NOT NULL,
  `category` ENUM('INFECTION_CONTROL','MEDICATION_SAFETY','FALL_PREVENTION','ACCREDITATION') NOT NULL DEFAULT 'ACCREDITATION',
  `version` VARCHAR(20) NOT NULL DEFAULT '1.0',
  `effective_date` DATE NOT NULL,
  `next_review_date` DATE NOT NULL,
  `owner_role` VARCHAR(100) NOT NULL DEFAULT 'Quality & Risk Officer',
  `status` ENUM('ACTIVE','DRAFT','ARCHIVED') NOT NULL DEFAULT 'ACTIVE',
  PRIMARY KEY (`policy_id`),
  UNIQUE KEY `uq_pol_code` (`policy_code`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
