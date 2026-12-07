CREATE TABLE IF NOT EXISTS `hms_pregnancy` (
  `pregnancy_id` INT NOT NULL AUTO_INCREMENT,
  `mother_pid` BIGINT NOT NULL,
  `gravida` INT NOT NULL DEFAULT 1,
  `para` INT NOT NULL DEFAULT 0,
  `lmp_date` DATE DEFAULT NULL,
  `edd_date` DATE DEFAULT NULL,
  `risk_status` ENUM('LOW','HIGH') NOT NULL DEFAULT 'LOW',
  `status` ENUM('ACTIVE','DELIVERED','CLOSED') NOT NULL DEFAULT 'ACTIVE',
  `created_by` BIGINT NOT NULL DEFAULT 1,
  `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`pregnancy_id`),
  KEY `idx_preg_mother` (`mother_pid`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `hms_antenatal_visit` (
  `visit_id` INT NOT NULL AUTO_INCREMENT,
  `pregnancy_id` INT NOT NULL,
  `gestational_weeks` DECIMAL(4,1) NOT NULL,
  `fundal_height_cm` INT DEFAULT NULL,
  `fetal_presentation` VARCHAR(64) DEFAULT 'Cephalic',
  `maternal_bp` VARCHAR(32) DEFAULT NULL,
  `notes` VARCHAR(255) DEFAULT NULL,
  `recorded_by` BIGINT NOT NULL DEFAULT 1,
  `visit_date` DATETIME NOT NULL,
  PRIMARY KEY (`visit_id`),
  KEY `idx_av_preg` (`pregnancy_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `hms_partogram_entry` (
  `entry_id` INT NOT NULL AUTO_INCREMENT,
  `pregnancy_id` INT NOT NULL,
  `recorded_at` DATETIME NOT NULL,
  `cervical_dilation_cm` INT NOT NULL DEFAULT 4,
  `fetal_descent_station` VARCHAR(16) NOT NULL DEFAULT '-1',
  `fetal_heart_rate_bpm` INT NOT NULL DEFAULT 140,
  `contraction_count_10min` INT NOT NULL DEFAULT 3,
  `contraction_intensity` ENUM('MILD','MODERATE','STRONG') NOT NULL DEFAULT 'MODERATE',
  `liquor_status` ENUM('INTACT','CLEAR','MECONIUM','BLOODY') NOT NULL DEFAULT 'INTACT',
  `oxytocin_drops_per_min` INT NOT NULL DEFAULT 0,
  `entered_by` BIGINT NOT NULL DEFAULT 1,
  PRIMARY KEY (`entry_id`),
  KEY `idx_pg_preg` (`pregnancy_id`, `recorded_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `hms_delivery` (
  `delivery_id` INT NOT NULL AUTO_INCREMENT,
  `pregnancy_id` INT NOT NULL,
  `delivery_time` DATETIME NOT NULL,
  `delivery_mode` ENUM('SVD','VACUUM','FORCEPS','EMERGENCY_CS','ELECTIVE_CS') NOT NULL DEFAULT 'SVD',
  `placenta_complete` TINYINT(1) NOT NULL DEFAULT 1,
  `postpartum_blood_loss_ml` INT NOT NULL DEFAULT 250,
  `notes` VARCHAR(255) DEFAULT NULL,
  `delivered_by` BIGINT NOT NULL DEFAULT 1,
  PRIMARY KEY (`delivery_id`),
  KEY `idx_del_preg` (`pregnancy_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `hms_newborn_link` (
  `link_id` INT NOT NULL AUTO_INCREMENT,
  `delivery_id` INT DEFAULT NULL,
  `mother_pid` BIGINT NOT NULL,
  `newborn_pid` BIGINT NOT NULL,
  `newborn_encounter_id` BIGINT NOT NULL DEFAULT 0,
  `birth_order` INT NOT NULL DEFAULT 1,
  `birth_weight_grams` INT NOT NULL DEFAULT 3200,
  `head_circumference_cm` DECIMAL(4,1) NOT NULL DEFAULT 34.5,
  `sex` VARCHAR(16) NOT NULL DEFAULT 'Female',
  `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`link_id`),
  UNIQUE KEY `uq_nb_pid` (`newborn_pid`),
  KEY `idx_nb_mother` (`mother_pid`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `hms_apgar` (
  `apgar_id` INT NOT NULL AUTO_INCREMENT,
  `newborn_pid` BIGINT NOT NULL,
  `minute_interval` ENUM('1_MIN','5_MIN','10_MIN') NOT NULL DEFAULT '1_MIN',
  `heart_rate_score` TINYINT NOT NULL DEFAULT 2,
  `respiratory_effort_score` TINYINT NOT NULL DEFAULT 2,
  `muscle_tone_score` TINYINT NOT NULL DEFAULT 2,
  `reflex_irritability_score` TINYINT NOT NULL DEFAULT 2,
  `color_score` TINYINT NOT NULL DEFAULT 2,
  `total_score` TINYINT NOT NULL DEFAULT 10,
  `scored_by` BIGINT NOT NULL DEFAULT 1,
  `scored_at` DATETIME NOT NULL,
  PRIMARY KEY (`apgar_id`),
  KEY `idx_apg_nb` (`newborn_pid`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `hms_birth_notification` (
  `notification_id` INT NOT NULL AUTO_INCREMENT,
  `newborn_pid` BIGINT NOT NULL,
  `registration_number` VARCHAR(64) NOT NULL,
  `country_code` VARCHAR(16) NOT NULL DEFAULT 'LC',
  `payload_json` JSON NOT NULL,
  `generated_by` BIGINT NOT NULL DEFAULT 1,
  `generated_at` DATETIME NOT NULL,
  PRIMARY KEY (`notification_id`),
  UNIQUE KEY `uq_bn_reg` (`registration_number`),
  KEY `idx_bn_nb` (`newborn_pid`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
