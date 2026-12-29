#IfNotTable patient_detail_lookup_corrections
CREATE TABLE IF NOT EXISTS `patient_detail_lookup_corrections` (
    `correction_id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `field_name` VARCHAR(20) NOT NULL,
    `source_value` TEXT NOT NULL,
    `corrected_value` TEXT NOT NULL,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`correction_id`),
    KEY `idx_patient_detail_correction_field` (`field_name`)
) ENGINE=InnoDB;
#EndIf
