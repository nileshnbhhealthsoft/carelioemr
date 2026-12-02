-- Carelio Hospital EHR - Module 9: ADMIN (Security, Audit & Integration Engine)
-- Conforming to Client Specification Section 18.9 (Pages 42-43)

CREATE TABLE IF NOT EXISTS `hms_interface_queue` (
    `id` BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `message_uuid` CHAR(36) NOT NULL UNIQUE,
    `direction` ENUM('INBOUND', 'OUTBOUND') NOT NULL DEFAULT 'OUTBOUND',
    `system_name` ENUM('OPENELIS', 'ORTHANC', 'BILLING_ERP', 'ANALYZER') NOT NULL DEFAULT 'OPENELIS',
    `message_type` ENUM('ORM_O01', 'ORU_R01', 'ADT_A01', 'ADT_A08', 'FHIR_R4') NOT NULL DEFAULT 'ORM_O01',
    `raw_payload` LONGTEXT NOT NULL,
    `retry_count` INT NOT NULL DEFAULT 0,
    `status` ENUM('PENDING', 'PROCESSING', 'COMPLETED', 'FAILED') NOT NULL DEFAULT 'PENDING',
    `error_message` TEXT NULL,
    `processed_at` DATETIME NULL,
    `created_by` BIGINT NOT NULL DEFAULT 1,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX `idx_iq_status` (`status`),
    INDEX `idx_iq_sys` (`system_name`),
    INDEX `idx_iq_dir` (`direction`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
