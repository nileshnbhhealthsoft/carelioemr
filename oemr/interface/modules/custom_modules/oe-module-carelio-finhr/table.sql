CREATE TABLE IF NOT EXISTS `hms_roster_shift` (
  `roster_id` INT NOT NULL AUTO_INCREMENT,
  `ward_location_id` BIGINT UNSIGNED NOT NULL,
  `shift_date` DATE NOT NULL,
  `shift_period` ENUM('MORNING','EVENING','NIGHT') NOT NULL DEFAULT 'MORNING',
  `assigned_staff_id` BIGINT NOT NULL,
  `role_in_shift` ENUM('NURSE_IN_CHARGE','STAFF_NURSE','HEALTHCARE_ASSISTANT') NOT NULL DEFAULT 'STAFF_NURSE',
  `hours_worked` DECIMAL(4,1) NOT NULL DEFAULT 8.0,
  PRIMARY KEY (`roster_id`),
  KEY `idx_rs_ward_date` (`ward_location_id`, `shift_date`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `hms_staff_credential` (
  `cred_id` INT NOT NULL AUTO_INCREMENT,
  `user_id` BIGINT NOT NULL,
  `registration_number` VARCHAR(64) NOT NULL,
  `practitioner_type` ENUM('PHYSICIAN','NURSE','PHARMACIST','ALLIED_HEALTH') NOT NULL DEFAULT 'PHYSICIAN',
  `licence_expiry_date` DATE NOT NULL,
  `clinical_privileges` VARCHAR(255) DEFAULT 'Standard Inpatient & Outpatient Orders',
  `status` ENUM('ACTIVE','EXPIRING_SOON','LAPSED','SUSPENDED') NOT NULL DEFAULT 'ACTIVE',
  `updated_by` BIGINT NOT NULL DEFAULT 1,
  `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`cred_id`),
  UNIQUE KEY `uq_sc_user` (`user_id`),
  KEY `idx_sc_exp` (`licence_expiry_date`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `hms_payroll_run` (
  `payroll_id` INT NOT NULL AUTO_INCREMENT,
  `period_start` DATE NOT NULL,
  `period_end` DATE NOT NULL,
  `staff_count` INT NOT NULL DEFAULT 0,
  `total_hours` DECIMAL(8,1) NOT NULL DEFAULT 0.0,
  `gross_amount_xcd` DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  `statutory_deductions_xcd` DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  `net_amount_xcd` DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  `status` ENUM('DRAFT','APPROVED','EXPORTED_ERP') NOT NULL DEFAULT 'DRAFT',
  `generated_by` BIGINT NOT NULL DEFAULT 1,
  `generated_at` DATETIME NOT NULL,
  PRIMARY KEY (`payroll_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `hms_erp_export` (
  `export_id` INT NOT NULL AUTO_INCREMENT,
  `batch_uuid` CHAR(36) NOT NULL,
  `export_type` ENUM('BILLING_CHARGES','INV_PAYABLES','PAYROLL_LEDGER') NOT NULL,
  `record_count` INT NOT NULL DEFAULT 0,
  `total_amount_xcd` DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  `payload_json` LONGTEXT DEFAULT NULL,
  `status` ENUM('QUEUED','SENT_TO_ERP','FAILED') NOT NULL DEFAULT 'SENT_TO_ERP',
  `exported_by` BIGINT NOT NULL DEFAULT 1,
  `exported_at` DATETIME NOT NULL,
  PRIMARY KEY (`export_id`),
  UNIQUE KEY `uq_erp_uuid` (`batch_uuid`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
