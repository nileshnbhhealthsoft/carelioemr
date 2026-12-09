CREATE TABLE IF NOT EXISTS `hms_vendor` (
  `vendor_id` INT NOT NULL AUTO_INCREMENT,
  `vendor_code` VARCHAR(64) NOT NULL,
  `vendor_name` VARCHAR(150) NOT NULL,
  `contact_person` VARCHAR(100) DEFAULT NULL,
  `phone` VARCHAR(50) DEFAULT NULL,
  `email` VARCHAR(120) DEFAULT NULL,
  `is_active` TINYINT(1) NOT NULL DEFAULT 1,
  `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`vendor_id`),
  UNIQUE KEY `uq_vendor_code` (`vendor_code`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `hms_item` (
  `item_id` INT NOT NULL AUTO_INCREMENT,
  `item_code` VARCHAR(64) NOT NULL,
  `item_name` VARCHAR(200) NOT NULL,
  `category` ENUM('SURGICAL','CONSUMABLE','LINEN','IMPLANT') NOT NULL DEFAULT 'CONSUMABLE',
  `unit_of_measure` ENUM('BOX','PIECE','PACK') NOT NULL DEFAULT 'BOX',
  `reorder_threshold` INT NOT NULL DEFAULT 10,
  `unit_cost` DECIMAL(10,2) NOT NULL DEFAULT 0.00,
  `is_active` TINYINT(1) NOT NULL DEFAULT 1,
  `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`item_id`),
  UNIQUE KEY `uq_item_code` (`item_code`),
  KEY `idx_item_cat` (`category`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `hms_stock_level` (
  `stock_id` INT NOT NULL AUTO_INCREMENT,
  `item_id` INT NOT NULL,
  `location_id` BIGINT UNSIGNED NOT NULL DEFAULT 0,
  `location_label` VARCHAR(120) NOT NULL DEFAULT 'Central Store',
  `quantity_on_hand` INT NOT NULL DEFAULT 0,
  `batch_number` VARCHAR(64) NOT NULL DEFAULT 'BATCH-001',
  `expiry_date` DATE DEFAULT NULL,
  `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`stock_id`),
  UNIQUE KEY `uq_item_loc_batch` (`item_id`, `location_id`, `batch_number`),
  KEY `idx_sl_expiry` (`expiry_date`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `hms_requisition` (
  `requisition_id` INT NOT NULL AUTO_INCREMENT,
  `source_store_id` BIGINT UNSIGNED NOT NULL DEFAULT 0,
  `requesting_ward_id` BIGINT UNSIGNED NOT NULL DEFAULT 0,
  `ward_name` VARCHAR(120) NOT NULL DEFAULT 'General Ward',
  `item_id` INT NOT NULL,
  `quantity_requested` INT NOT NULL DEFAULT 1,
  `quantity_dispatched` INT NOT NULL DEFAULT 0,
  `status` ENUM('SUBMITTED','APPROVED','DISPATCHED','RECEIVED') NOT NULL DEFAULT 'SUBMITTED',
  `requested_by` BIGINT NOT NULL DEFAULT 1,
  `approved_by` BIGINT DEFAULT NULL,
  `dispatched_by` BIGINT DEFAULT NULL,
  `received_by` BIGINT DEFAULT NULL,
  `created_at` DATETIME NOT NULL,
  `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`requisition_id`),
  KEY `idx_req_status` (`status`),
  KEY `idx_req_item` (`item_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `hms_purchase_order` (
  `po_id` INT NOT NULL AUTO_INCREMENT,
  `po_number` VARCHAR(64) NOT NULL,
  `vendor_id` INT NOT NULL,
  `item_id` INT NOT NULL,
  `quantity_ordered` INT NOT NULL DEFAULT 1,
  `unit_cost` DECIMAL(10,2) NOT NULL DEFAULT 0.00,
  `status` ENUM('OPEN','RECEIVED','CANCELLED') NOT NULL DEFAULT 'OPEN',
  `created_by` BIGINT NOT NULL DEFAULT 1,
  `created_at` DATETIME NOT NULL,
  PRIMARY KEY (`po_id`),
  UNIQUE KEY `uq_po_num` (`po_number`),
  KEY `idx_po_status` (`status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `hms_goods_receipt` (
  `receipt_id` INT NOT NULL AUTO_INCREMENT,
  `receipt_uuid` CHAR(36) NOT NULL,
  `po_id` INT DEFAULT NULL,
  `vendor_id` INT NOT NULL,
  `item_id` INT NOT NULL,
  `quantity_received` INT NOT NULL DEFAULT 1,
  `batch_number` VARCHAR(64) NOT NULL,
  `expiry_date` DATE DEFAULT NULL,
  `received_at` DATETIME NOT NULL,
  `received_by` BIGINT NOT NULL DEFAULT 1,
  PRIMARY KEY (`receipt_id`),
  UNIQUE KEY `uq_gr_uuid` (`receipt_uuid`),
  KEY `idx_gr_po` (`po_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `hms_stock_movement` (
  `mv_id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `item_id` INT NOT NULL,
  `location_id` BIGINT UNSIGNED NOT NULL DEFAULT 0,
  `movement_type` ENUM('GOODS_RECEIPT','WARD_DISPATCH','WARD_RETURN','PATIENT_ISSUE','WASTAGE','ADJUSTMENT') NOT NULL,
  `quantity_delta` INT NOT NULL,
  `batch_number` VARCHAR(64) DEFAULT NULL,
  `pid` BIGINT DEFAULT NULL,
  `encounter_id` BIGINT DEFAULT NULL,
  `notes` VARCHAR(255) DEFAULT NULL,
  `recorded_by` BIGINT NOT NULL DEFAULT 1,
  `recorded_at` DATETIME NOT NULL,
  PRIMARY KEY (`mv_id`),
  KEY `idx_sm_item` (`item_id`),
  KEY `idx_sm_type` (`movement_type`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
