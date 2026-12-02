<?php

namespace OpenEMR\Modules\CarelioLis\Services;

use OpenEMR\Modules\CarelioCpoe\Services\CpoeService;

class LisService
{
    private static function publishEvent(string $eventType, int $pid, ?int $encounterId, int $actorId, array $payload): void
    {
        sqlInsert(
            "INSERT INTO `hms_event` (`event_type`, `pid`, `encounter`, `facility_id`, `actor_id`, `effective_time`, `recorded_time`, `payload`, `status`)
             VALUES (?, ?, ?, 1, ?, NOW(), NOW(), ?, 'published')",
            [$eventType, $pid, $encounterId, $actorId, json_encode($payload)]
        );
    }

    public static function generateUuidV4(): string
    {
        $data = random_bytes(16);
        $data[6] = chr((ord($data[6]) & 0x0f) | 0x40);
        $data[8] = chr((ord($data[8]) & 0x3f) | 0x80);
        return vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex($data), 4));
    }

    public static function ensureSchemaAndDefaults(): void
    {
        sqlStatement("CREATE TABLE IF NOT EXISTS `hms_test_map` (
            `id` BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            `openemr_procedure_code` VARCHAR(64) NOT NULL UNIQUE,
            `openelis_test_id` VARCHAR(64) NOT NULL,
            `loinc_code` VARCHAR(64) NOT NULL,
            `test_name` VARCHAR(150) NOT NULL,
            `specimen_type` ENUM('BLOOD', 'URINE', 'CSF', 'SWAB', 'TISSUE') NOT NULL DEFAULT 'BLOOD',
            `sample_container` VARCHAR(100) NOT NULL DEFAULT 'Lavender EDTA tube',
            `units` VARCHAR(31) NULL,
            `reference_range` VARCHAR(64) NULL,
            `is_active` TINYINT(1) NOT NULL DEFAULT 1,
            `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            INDEX `idx_tm_loinc` (`loinc_code`),
            INDEX `idx_tm_elis` (`openelis_test_id`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

        sqlStatement("CREATE TABLE IF NOT EXISTS `hms_lis_accession` (
            `id` BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            `accession_uuid` CHAR(36) NOT NULL UNIQUE,
            `procedure_order_id` BIGINT NULL,
            `pid` BIGINT NOT NULL,
            `encounter_id` BIGINT NULL,
            `test_code` VARCHAR(64) NOT NULL,
            `test_name` VARCHAR(150) NOT NULL,
            `specimen_barcode` VARCHAR(64) NOT NULL UNIQUE,
            `specimen_type` ENUM('BLOOD', 'URINE', 'CSF', 'SWAB', 'TISSUE') NOT NULL DEFAULT 'BLOOD',
            `sample_container` VARCHAR(100) NOT NULL DEFAULT 'Lavender EDTA tube',
            `collected_by` BIGINT NOT NULL DEFAULT 1,
            `collected_at` DATETIME NOT NULL,
            `received_in_lab_at` DATETIME NULL,
            `status` ENUM('COLLECTED', 'IN_TRANSIT', 'RECEIVED_IN_LAB', 'REJECTED', 'ANALYSED') NOT NULL DEFAULT 'COLLECTED',
            `rejection_reason` VARCHAR(255) NULL,
            `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            INDEX `idx_la_pid` (`pid`),
            INDEX `idx_la_ord` (`procedure_order_id`),
            INDEX `idx_la_status` (`status`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

        $maps = [
            ['2524-7', 'ELIS-LAC-01', '2524-7', 'Serum Lactate STAT', 'BLOOD', 'Gray NaF/Oxalate tube', 'mmol/L', '0.5 - 2.2'],
            ['600-7', 'ELIS-BCX-01', '600-7', 'Blood Cultures x 2 Sites', 'BLOOD', 'Aerobic + Anaerobic Culture Bottles', 'CFU/mL', 'No growth'],
            ['2823-3', 'ELIS-K-01', '2823-3', 'Serum Potassium (K+)', 'BLOOD', 'Gold SST Serum tube', 'mmol/L', '3.5 - 5.1'],
            ['2345-7', 'ELIS-GLU-01', '2345-7', 'Serum Glucose', 'BLOOD', 'Gray NaF/Oxalate tube', 'mmol/L', '3.9 - 7.8'],
            ['718-7', 'ELIS-HB-01', '718-7', 'Hemoglobin (Hb)', 'BLOOD', 'Lavender EDTA tube', 'g/dL', '12.0 - 17.5'],
        ];
        foreach ($maps as $m) {
            if (!sqlQuery("SELECT `id` FROM `hms_test_map` WHERE `openemr_procedure_code` = ? LIMIT 1", [$m[0]])) {
                sqlInsert(
                    "INSERT INTO `hms_test_map` (`openemr_procedure_code`, `openelis_test_id`, `loinc_code`, `test_name`, `specimen_type`, `sample_container`, `units`, `reference_range`)
                     VALUES (?, ?, ?, ?, ?, ?, ?, ?)",
                    $m
                );
            }
        }

        if (!sqlQuery("SELECT `id` FROM `hms_install_config` WHERE `config_key` = 'lis_openelis_url' LIMIT 1")) {
            sqlInsert(
                "INSERT INTO `hms_install_config` (`config_key`, `config_value`, `category`, `description`)
                 VALUES ('lis_openelis_url', 'http://localhost:8080/openelis', 'lis', 'OpenELIS Global endpoint')"
            );
        }
    }

    public static function getOpenElISUrl(): string
    {
        $row = sqlQuery("SELECT `config_value` FROM `hms_install_config` WHERE `config_key` = 'lis_openelis_url' LIMIT 1");
        return $row['config_value'] ?? 'http://localhost:8080/openelis';
    }

    public static function saveOpenElISUrl(string $url): array
    {
        $url = rtrim(trim($url), '/');
        sqlStatement(
            "INSERT INTO `hms_install_config` (`config_key`, `config_value`, `category`) VALUES ('lis_openelis_url', ?, 'lis')
             ON DUPLICATE KEY UPDATE `config_value` = VALUES(`config_value`)",
            [$url]
        );
        return ['success' => true, 'message' => 'OpenELIS Global endpoint saved.'];
    }

    public static function collectSpecimen(array $data, int $userId): array
    {
        $pid = (int)($data['pid'] ?? 0);
        $orderId = !empty($data['procedure_order_id']) ? (int)$data['procedure_order_id'] : null;
        $encounterId = !empty($data['encounter_id']) ? (int)$data['encounter_id'] : null;
        $testCode = trim($data['test_code'] ?? '');
        $testName = trim($data['test_name'] ?? '');
        $specType = $data['specimen_type'] ?? 'BLOOD';
        $container = trim($data['sample_container'] ?? 'Lavender EDTA tube');

        if ($pid <= 0 || $testCode === '') {
            return ['success' => false, 'error' => 'Patient and Lab Test Code are required.'];
        }

        $map = sqlQuery("SELECT * FROM `hms_test_map` WHERE `openemr_procedure_code` = ? LIMIT 1", [$testCode]);
        if ($map) {
            if ($testName === '') $testName = $map['test_name'];
            if (empty($data['specimen_type'])) $specType = $map['specimen_type'];
            if (empty($data['sample_container'])) $container = $map['sample_container'];
        }
        if ($testName === '') {
            $testName = $testCode;
        }

        $uuid = self::generateUuidV4();
        $barcode = 'LIS-' . date('Ymd') . '-' . str_pad((string)random_int(1000, 9999), 4, '0', STR_PAD_LEFT);

        $id = (int)sqlInsert(
            "INSERT INTO `hms_lis_accession` (`accession_uuid`, `procedure_order_id`, `pid`, `encounter_id`, `test_code`, `test_name`, `specimen_barcode`, `specimen_type`, `sample_container`, `collected_by`, `collected_at`, `status`)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW(), 'COLLECTED')",
            [$uuid, $orderId, $pid, $encounterId, $testCode, $testName, $barcode, $specType, $container, $userId]
        );

        if (sqlQuery("SHOW TABLES LIKE 'hms_interface_queue'")) {
            sqlInsert(
                "INSERT INTO `hms_interface_queue` (`message_uuid`, `direction`, `system_name`, `message_type`, `raw_payload`, `status`, `created_by`)
                 VALUES (?, 'OUTBOUND', 'OPENELIS', 'ORM_O01', ?, 'COMPLETED', ?)",
                [$uuid, json_encode(['barcode' => $barcode, 'pid' => $pid, 'test_code' => $testCode, 'openelis_test_id' => $map['openelis_test_id'] ?? $testCode]), $userId]
            );
        }

        self::publishEvent('lis_specimen_collected', $pid, $encounterId, $userId, ['accession_id' => $id, 'barcode' => $barcode, 'test_code' => $testCode]);
        return ['success' => true, 'id' => $id, 'barcode' => $barcode, 'message' => "Specimen barcoded ($barcode - $container) and queued for OpenELIS."];
    }

    public static function updateAccessionStatus(int $id, string $status, string $reason, int $userId): array
    {
        $row = sqlQuery("SELECT * FROM `hms_lis_accession` WHERE `id` = ? LIMIT 1", [$id]);
        if (!$row) {
            return ['success' => false, 'error' => 'Accession not found.'];
        }
        if ($status === 'REJECTED' && trim($reason) === '') {
            return ['success' => false, 'error' => 'Rejection reason is required (e.g., Hemolyzed specimen).'];
        }
        if ($status === 'RECEIVED_IN_LAB') {
            sqlStatement("UPDATE `hms_lis_accession` SET `status` = ?, `received_in_lab_at` = NOW() WHERE `id` = ?", [$status, $id]);
        } elseif ($status === 'REJECTED') {
            sqlStatement("UPDATE `hms_lis_accession` SET `status` = 'REJECTED', `rejection_reason` = ? WHERE `id` = ?", [trim($reason), $id]);
        } else {
            sqlStatement("UPDATE `hms_lis_accession` SET `status` = ? WHERE `id` = ?", [$status, $id]);
        }
        self::publishEvent('lis_specimen_' . strtolower($status), (int)$row['pid'], $row['encounter_id'] ? (int)$row['encounter_id'] : null, $userId, ['barcode' => $row['specimen_barcode'], 'reason' => $reason]);
        return ['success' => true, 'message' => "Specimen {$row['specimen_barcode']} updated to $status."];
    }

    public static function processAnalyzerResult(array $data, int $userId): array
    {
        $barcode = trim($data['specimen_barcode'] ?? '');
        $resultVal = trim($data['result_value'] ?? '');
        $msgUuid = trim($data['message_uuid'] ?? '');
        if ($msgUuid === '') {
            $msgUuid = self::generateUuidV4();
        }
        if ($barcode === '' || $resultVal === '') {
            return ['success' => false, 'error' => 'Specimen Barcode and Result Value are required.'];
        }

        $acc = sqlQuery("SELECT * FROM `hms_lis_accession` WHERE `specimen_barcode` = ? LIMIT 1", [$barcode]);
        if (!$acc) {
            return ['success' => false, 'error' => "Specimen barcode '$barcode' not found."];
        }
        if ($acc['status'] === 'REJECTED') {
            return ['success' => false, 'error' => "Cannot post result: Specimen $barcode was REJECTED ({$acc['rejection_reason']})."];
        }

        // Duplicate analyzer result protection via hms_interface_queue
        if (sqlQuery("SHOW TABLES LIKE 'hms_interface_queue'")) {
            $dup = sqlQuery("SELECT `id` FROM `hms_interface_queue` WHERE `message_uuid` = ? LIMIT 1", [$msgUuid]);
            if ($dup) {
                return ['success' => false, 'duplicate' => true, 'error' => "Duplicate Result Blocked: HL7 ORU_R01 UUID '$msgUuid' was already processed (#{$dup['id']})."];
            }
            sqlInsert(
                "INSERT INTO `hms_interface_queue` (`message_uuid`, `direction`, `system_name`, `message_type`, `raw_payload`, `status`, `created_by`)
                 VALUES (?, 'INBOUND', 'ANALYZER', 'ORU_R01', ?, 'COMPLETED', ?)",
                [$msgUuid, json_encode(['barcode' => $barcode, 'test_code' => $acc['test_code'], 'result' => $resultVal]), $userId]
            );
        }

        $map = sqlQuery("SELECT `units` FROM `hms_test_map` WHERE `openemr_procedure_code` = ? LIMIT 1", [$acc['test_code']]);
        $units = trim($data['units'] ?? ($map['units'] ?? ''));

        if (class_exists(CpoeService::class)) {
            $res = CpoeService::recordAndEvaluateResult([
                'pid' => (int)$acc['pid'],
                'encounter' => (int)($acc['encounter_id'] ?? 0),
                'procedure_order_id' => $acc['procedure_order_id'],
                'test_code' => $acc['test_code'],
                'test_name' => $acc['test_name'],
                'result_value' => $resultVal,
                'units' => $units,
            ], $userId);
        } else {
            $reportId = (int)sqlInsert(
                "INSERT INTO `procedure_report` (`procedure_order_id`, `procedure_order_seq`, `date_collected`, `date_report`, `source`, `report_status`, `review_status`)
                 VALUES (?, 1, NOW(), NOW(), ?, 'complete', 'received')",
                [$acc['procedure_order_id'], $userId]
            );
            sqlInsert(
                "INSERT INTO `procedure_result` (`procedure_report_id`, `result_data_type`, `result_code`, `result_text`, `date`, `units`, `result`, `abnormal`, `result_status`)
                 VALUES (?, ?, ?, ?, NOW(), ?, ?, 'no', 'final')",
                [$reportId, is_numeric($resultVal) ? 'N' : 'S', $acc['test_code'], $acc['test_name'], $units, $resultVal]
            );
            $res = ['success' => true, 'message' => "Analyzer result posted for $barcode."];
        }

        if (!empty($res['success'])) {
            sqlStatement("UPDATE `hms_lis_accession` SET `status` = 'ANALYSED', `received_in_lab_at` = COALESCE(`received_in_lab_at`, NOW()) WHERE `id` = ?", [(int)$acc['id']]);
        }
        return $res;
    }

    public static function addTestMapping(array $data): array
    {
        $code = trim($data['openemr_procedure_code'] ?? '');
        $elisId = trim($data['openelis_test_id'] ?? '');
        $loinc = trim($data['loinc_code'] ?? '');
        $name = trim($data['test_name'] ?? '');
        $spec = $data['specimen_type'] ?? 'BLOOD';
        $cont = trim($data['sample_container'] ?? 'Lavender EDTA tube');
        $units = trim($data['units'] ?? '');
        $range = trim($data['reference_range'] ?? '');

        if ($code === '' || $elisId === '' || $loinc === '' || $name === '') {
            return ['success' => false, 'error' => 'Procedure Code, OpenELIS ID, LOINC, and Test Name are required.'];
        }
        if (sqlQuery("SELECT `id` FROM `hms_test_map` WHERE `openemr_procedure_code` = ? LIMIT 1", [$code])) {
            return ['success' => false, 'error' => "Mapping for '$code' already exists."];
        }
        $id = (int)sqlInsert(
            "INSERT INTO `hms_test_map` (`openemr_procedure_code`, `openelis_test_id`, `loinc_code`, `test_name`, `specimen_type`, `sample_container`, `units`, `reference_range`)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?)",
            [$code, $elisId, $loinc, $name, $spec, $cont, $units ?: null, $range ?: null]
        );
        return ['success' => true, 'id' => $id, 'message' => "Test mapping '$name' ($loinc -> $elisId) saved."];
    }

    public static function getAccessions(int $limit = 40): array
    {
        $rows = sqlStatement(
            "SELECT a.*, p.fname, p.lname, p.pubpid
             FROM `hms_lis_accession` a
             LEFT JOIN `patient_data` p ON p.pid = a.pid
             ORDER BY a.id DESC
             LIMIT " . (int)$limit
        );
        $list = [];
        while ($r = sqlFetchArray($rows)) {
            $list[] = $r;
        }
        return $list;
    }

    public static function getTestMappings(): array
    {
        $rows = sqlStatement("SELECT * FROM `hms_test_map` ORDER BY `test_name` ASC");
        $list = [];
        while ($r = sqlFetchArray($rows)) {
            $list[] = $r;
        }
        return $list;
    }

    public static function getLabOrders(): array
    {
        $rows = sqlStatement(
            "SELECT o.procedure_order_id, o.patient_id, o.encounter_id, o.order_status,
                    c.procedure_code, c.procedure_name, p.fname, p.lname
             FROM `procedure_order` o
             INNER JOIN `patient_data` p ON p.pid = o.patient_id
             LEFT JOIN `procedure_order_code` c ON c.procedure_order_id = o.procedure_order_id AND c.procedure_order_seq = 1
             ORDER BY o.procedure_order_id DESC
             LIMIT 50"
        );
        $list = [];
        while ($r = sqlFetchArray($rows)) {
            $list[] = $r;
        }
        return $list;
    }

    public static function getPatientsList(): array
    {
        $rows = sqlStatement("SELECT `pid`, `fname`, `lname`, `pubpid` FROM `patient_data` ORDER BY `pid` DESC LIMIT 100");
        $list = [];
        while ($r = sqlFetchArray($rows)) {
            $list[] = $r;
        }
        return $list;
    }

    public static function getLisReports(): array
    {
        $stRows = sqlStatement("SELECT `status`, COUNT(*) AS cnt FROM `hms_lis_accession` GROUP BY `status`");
        $byStatus = [];
        while ($r = sqlFetchArray($stRows)) {
            $byStatus[] = $r;
        }

        $rejRows = sqlStatement(
            "SELECT a.*, p.fname, p.lname FROM `hms_lis_accession` a LEFT JOIN `patient_data` p ON p.pid = a.pid WHERE a.status = 'REJECTED' ORDER BY a.id DESC LIMIT 20"
        );
        $rejected = [];
        while ($r = sqlFetchArray($rejRows)) {
            $rejected[] = $r;
        }
        return ['by_status' => $byStatus, 'rejected' => $rejected];
    }
}
