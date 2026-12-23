CREATE TABLE IF NOT EXISTS `mod_clinic_setup` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `site_id` VARCHAR(100) NOT NULL UNIQUE,
  `clinic_name` VARCHAR(255) DEFAULT NULL,
  `clinic_tagline` VARCHAR(255) DEFAULT NULL,
  `clinic_phone` VARCHAR(64) DEFAULT NULL,
  `clinic_address` VARCHAR(255) DEFAULT NULL,
  `rx_header_text` TEXT DEFAULT NULL,
  `rx_footer_text` TEXT DEFAULT NULL,
  `updated_by` BIGINT DEFAULT NULL,
  `updated_at` DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `mod_clinic_template` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `site_id` VARCHAR(100) NOT NULL,
  `template_type` ENUM('prescription', 'pdf_header', 'letterhead', 'signature', 'other') NOT NULL DEFAULT 'prescription',
  `template_name` VARCHAR(255) NOT NULL,
  `file_name` VARCHAR(255) NOT NULL,
  `file_path` VARCHAR(500) NOT NULL,
  `mime_type` VARCHAR(120) DEFAULT NULL,
  `is_active` TINYINT(1) NOT NULL DEFAULT 1,
  `uploaded_by` BIGINT DEFAULT NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY `idx_clinic_tpl_site` (`site_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
