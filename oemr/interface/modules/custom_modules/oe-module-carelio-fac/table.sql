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

CREATE TABLE IF NOT EXISTS `hms_asset` (
  `asset_id` INT NOT NULL AUTO_INCREMENT,
  `asset_tag` VARCHAR(64) NOT NULL,
  `asset_name` VARCHAR(150) NOT NULL,
  `category` ENUM('VENTILATOR','DIALYSIS','DEFIBRILLATOR','MONITOR','GENERATOR','GAS_SYSTEM','GENERAL') NOT NULL DEFAULT 'GENERAL',
  `manufacturer` VARCHAR(120) DEFAULT NULL,
  `model` VARCHAR(100) DEFAULT NULL,
  `serial_number` VARCHAR(100) DEFAULT NULL,
  `location_label` VARCHAR(120) NOT NULL DEFAULT 'ICU / Main Building',
  `calibration_interval_days` INT NOT NULL DEFAULT 180,
  `next_due_date` DATE DEFAULT NULL,
  `status` ENUM('ACTIVE','IN_MAINTENANCE','OUT_OF_SERVICE','RETIRED') NOT NULL DEFAULT 'ACTIVE',
  `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`asset_id`),
  UNIQUE KEY `uq_asset_tag` (`asset_tag`),
  KEY `idx_asset_due` (`next_due_date`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `hms_maintenance_schedule` (
  `maint_id` INT NOT NULL AUTO_INCREMENT,
  `asset_id` INT NOT NULL,
  `task_type` VARCHAR(100) NOT NULL DEFAULT 'Preventive Calibration',
  `due_date` DATE NOT NULL,
  `completed_at` DATETIME DEFAULT NULL,
  `performed_by` BIGINT DEFAULT NULL,
  `calibration_passed` TINYINT(1) NOT NULL DEFAULT 1,
  `notes` VARCHAR(255) DEFAULT NULL,
  `status` ENUM('SCHEDULED','OVERDUE','COMPLETED') NOT NULL DEFAULT 'SCHEDULED',
  PRIMARY KEY (`maint_id`),
  KEY `idx_ms_asset` (`asset_id`, `status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `hms_work_order` (
  `wo_id` INT NOT NULL AUTO_INCREMENT,
  `wo_number` VARCHAR(64) NOT NULL,
  `location_label` VARCHAR(120) NOT NULL,
  `asset_id` INT DEFAULT NULL,
  `category` ENUM('PLUMBING','ELECTRICAL','OXYGEN_GAS','HVAC','BIOMEDICAL','GENERAL') NOT NULL DEFAULT 'GENERAL',
  `priority` ENUM('EMERGENCY','URGENT','ROUTINE') NOT NULL DEFAULT 'URGENT',
  `description` VARCHAR(255) NOT NULL,
  `requested_by` BIGINT NOT NULL DEFAULT 1,
  `assigned_to` BIGINT DEFAULT NULL,
  `status` ENUM('OPEN','IN_PROGRESS','COMPLETED','CLOSED') NOT NULL DEFAULT 'OPEN',
  `created_at` DATETIME NOT NULL,
  `completed_at` DATETIME DEFAULT NULL,
  PRIMARY KEY (`wo_id`),
  UNIQUE KEY `uq_wo_num` (`wo_number`),
  KEY `idx_wo_status` (`status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `hms_waste_log` (
  `waste_id` INT NOT NULL AUTO_INCREMENT,
  `waste_category` ENUM('BIOHAZARD','SHARPS','PHARMACEUTICAL','GENERAL') NOT NULL DEFAULT 'BIOHAZARD',
  `weight_kg` DECIMAL(8,2) NOT NULL DEFAULT 0.00,
  `manifest_number` VARCHAR(64) DEFAULT NULL,
  `source_ward` VARCHAR(120) DEFAULT 'Hospital Wide',
  `logged_by` BIGINT NOT NULL DEFAULT 1,
  `logged_at` DATETIME NOT NULL,
  PRIMARY KEY (`waste_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `hms_visitor_log` (
  `visitor_id` INT NOT NULL AUTO_INCREMENT,
  `visitor_name` VARCHAR(150) NOT NULL,
  `id_number` VARCHAR(64) DEFAULT NULL,
  `visiting_ward_or_person` VARCHAR(150) NOT NULL,
  `badge_number` VARCHAR(32) DEFAULT NULL,
  `checked_in_at` DATETIME NOT NULL,
  `checked_out_at` DATETIME DEFAULT NULL,
  `logged_by` BIGINT NOT NULL DEFAULT 1,
  PRIMARY KEY (`visitor_id`),
  KEY `idx_vl_open` (`checked_out_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `hms_vehicle_booking` (
  `booking_id` INT NOT NULL AUTO_INCREMENT,
  `vehicle_name` VARCHAR(100) NOT NULL,
  `driver_name` VARCHAR(100) DEFAULT NULL,
  `purpose` VARCHAR(200) NOT NULL,
  `departure_time` DATETIME NOT NULL,
  `status` ENUM('BOOKED','IN_TRANSIT','COMPLETED','CANCELLED') NOT NULL DEFAULT 'BOOKED',
  `booked_by` BIGINT NOT NULL DEFAULT 1,
  PRIMARY KEY (`booking_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
