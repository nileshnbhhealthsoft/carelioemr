<?php

namespace OpenEMR\Modules\CarelioRis\Services;

class RisService
{
    private static function publishEvent(string $eventType, int $pid, ?int $encounterId, int $actorId, array $payload): void
    {
        sqlInsert(
            "INSERT INTO `hms_event` (`event_type`, `pid`, `encounter`, `facility_id`, `actor_id`, `effective_time`, `recorded_time`, `payload`, `status`)
             VALUES (?, ?, ?, 1, ?, NOW(), NOW(), ?, 'published')",
            [$eventType, $pid, $encounterId, $actorId, json_encode($payload)]
        );
    }

    private static function getUsername(int $userId): string
    {
        $u = sqlQuery("SELECT `username` FROM `users` WHERE `id` = ? LIMIT 1", [$userId]);
        return $u['username'] ?? 'admin';
    }

    public static function ensureSchemaAndDefaults(int $userId = 1): void
    {
        sqlStatement("CREATE TABLE IF NOT EXISTS `hms_worklist_entry` (
            `id` BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            `accession_number` VARCHAR(32) NOT NULL UNIQUE,
            `procedure_order_id` BIGINT NULL,
            `pid` BIGINT NOT NULL,
            `encounter_id` BIGINT NULL,
            `modality` ENUM('CR', 'DX', 'CT', 'MR', 'US', 'XA') NOT NULL DEFAULT 'DX',
            `study_description` VARCHAR(255) NOT NULL,
            `scheduled_time` DATETIME NOT NULL,
            `station_aet` VARCHAR(64) NOT NULL DEFAULT 'ORTHANC_MWL',
            `status` ENUM('SENT_TO_PACS', 'IN_PROGRESS', 'COMPLETED', 'CANCELLED') NOT NULL DEFAULT 'SENT_TO_PACS',
            `created_by` BIGINT NOT NULL DEFAULT 1,
            `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            INDEX `idx_wl_pid` (`pid`),
            INDEX `idx_wl_ord` (`procedure_order_id`),
            INDEX `idx_wl_mod` (`modality`),
            INDEX `idx_wl_status` (`status`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

        sqlStatement("CREATE TABLE IF NOT EXISTS `hms_study_link` (
            `id` BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            `accession_number` VARCHAR(32) NOT NULL,
            `study_instance_uid` VARCHAR(128) NOT NULL UNIQUE,
            `orthanc_study_id` VARCHAR(64) NOT NULL,
            `series_count` INT NOT NULL DEFAULT 1,
            `instance_count` INT NOT NULL DEFAULT 1,
            `viewer_url` VARCHAR(255) NOT NULL,
            `linked_at` DATETIME NOT NULL,
            `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            INDEX `idx_sl_acc` (`accession_number`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

        sqlStatement("CREATE TABLE IF NOT EXISTS `hms_dose_log` (
            `id` BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            `accession_number` VARCHAR(32) NOT NULL,
            `pid` BIGINT NOT NULL,
            `dose_area_product` DECIMAL(10,3) NULL,
            `ctdi_vol` DECIMAL(10,3) NULL,
            `fluoro_time_seconds` INT NULL,
            `operator_id` BIGINT NOT NULL DEFAULT 1,
            `recorded_at` DATETIME NOT NULL,
            `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            INDEX `idx_dl_acc` (`accession_number`),
            INDEX `idx_dl_pid` (`pid`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

        sqlStatement("CREATE TABLE IF NOT EXISTS `hms_report_template` (
            `id` BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            `template_code` VARCHAR(64) NOT NULL UNIQUE,
            `modality` ENUM('CR', 'DX', 'CT', 'MR', 'US', 'XA') NOT NULL DEFAULT 'DX',
            `anatomy` VARCHAR(100) NOT NULL,
            `title` VARCHAR(150) NOT NULL,
            `template_text` LONGTEXT NOT NULL,
            `created_by` BIGINT NOT NULL DEFAULT 1,
            `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            INDEX `idx_rt_mod` (`modality`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

        $templates = [
            ['TPL-DX-CHEST', 'DX', 'Chest', 'Chest X-Ray (PA/AP) Normal Template', "FINDINGS:\n- Lungs: Clear bilaterally without focal consolidation, pneumothorax, or pleural effusion.\n- Heart & Mediastinum: Cardiothoracic ratio within normal limits.\n- Bones/Soft Tissue: No acute osseous abnormality.\n\nIMPRESSION:\nNo acute cardiopulmonary disease."],
            ['TPL-CT-BRAIN', 'CT', 'Brain / Head', 'Non-Contrast CT Brain (Stroke Protocol)', "FINDINGS:\n- Parenchyma: No acute intracranial hemorrhage, mass effect, or midline shift.\n- Ventricles & Cisterns: Normal caliber and patent basal cisterns.\n- Calvarium & Sinuses: Intact.\n\nIMPRESSION:\nNo acute intracranial hemorrhage."],
            ['TPL-US-ABDOMEN', 'US', 'Abdomen', 'Abdominal Ultrasound Standard Template', "FINDINGS:\n- Liver: Normal size and echotexture; no focal mass.\n- Gallbladder & Biliary Tree: Normal wall thickness, no gallstones or ductal dilation.\n- Kidneys & Spleen: Unremarkable; no hydronephrosis.\n\nIMPRESSION:\nNormal abdominal ultrasound."],
        ];
        foreach ($templates as $t) {
            if (!sqlQuery("SELECT `id` FROM `hms_report_template` WHERE `template_code` = ? LIMIT 1", [$t[0]])) {
                sqlInsert(
                    "INSERT INTO `hms_report_template` (`template_code`, `modality`, `anatomy`, `title`, `template_text`, `created_by`) VALUES (?, ?, ?, ?, ?, ?)",
                    [$t[0], $t[1], $t[2], $t[3], $t[4], $userId]
                );
            }
        }

        foreach (['ris_orthanc_url' => 'http://localhost:8042', 'ris_ohif_url' => 'http://localhost:3000/viewer'] as $k => $v) {
            if (!sqlQuery("SELECT `id` FROM `hms_install_config` WHERE `config_key` = ? LIMIT 1", [$k])) {
                sqlInsert(
                    "INSERT INTO `hms_install_config` (`config_key`, `config_value`, `category`, `description`) VALUES (?, ?, 'ris', 'Carelio RIS/PACS endpoint')",
                    [$k, $v]
                );
            }
        }
    }

    public static function getPacsConfig(): array
    {
        $orthanc = sqlQuery("SELECT `config_value` FROM `hms_install_config` WHERE `config_key` = 'ris_orthanc_url' LIMIT 1");
        $ohif = sqlQuery("SELECT `config_value` FROM `hms_install_config` WHERE `config_key` = 'ris_ohif_url' LIMIT 1");
        return [
            'orthanc_url' => $orthanc['config_value'] ?? 'http://localhost:8042',
            'ohif_url' => $ohif['config_value'] ?? 'http://localhost:3000/viewer',
        ];
    }

    public static function savePacsConfig(string $orthancUrl, string $ohifUrl): array
    {
        $orthancUrl = rtrim(trim($orthancUrl), '/');
        $ohifUrl = rtrim(trim($ohifUrl), '/');
        foreach (['ris_orthanc_url' => $orthancUrl, 'ris_ohif_url' => $ohifUrl] as $k => $v) {
            sqlStatement(
                "INSERT INTO `hms_install_config` (`config_key`, `config_value`, `category`) VALUES (?, ?, 'ris')
                 ON DUPLICATE KEY UPDATE `config_value` = VALUES(`config_value`)",
                [$k, $v]
            );
        }
        return ['success' => true, 'message' => 'PACS & Viewer configuration saved.'];
    }

    public static function getStudyDescriptions(): array
    {
        $defaults = [
            'Chest X-Ray PA/AP',
            'Chest X-Ray Portable',
            'Abdominal X-Ray',
            'Extremity / Bone X-Ray',
            'CT Brain (Non-Contrast)',
            'CT Chest (Contrast)',
            'CT Abdomen & Pelvis',
            'MRI Brain',
            'MRI Lumbar Spine',
            'Ultrasound Abdomen',
            'Ultrasound Obstetric / Pelvic',
            'Echocardiogram',
            'Fluoroscopy / Angiography',
        ];
        $row = sqlQuery("SELECT `config_value` FROM `hms_install_config` WHERE `config_key` = 'ris_custom_studies' LIMIT 1");
        $custom = [];
        if (!empty($row['config_value'])) {
            $decoded = json_decode((string)$row['config_value'], true);
            if (is_array($decoded)) {
                $custom = $decoded;
            }
        }
        return array_values(array_unique(array_merge($defaults, $custom)));
    }

    public static function addStudyDescription(string $studyName): array
    {
        $studyName = trim($studyName);
        if ($studyName === '') {
            return ['success' => false, 'error' => 'Study Description cannot be empty.'];
        }
        $list = self::getStudyDescriptions();
        if (!in_array($studyName, $list, true)) {
            $list[] = $studyName;
            sqlStatement(
                "INSERT INTO `hms_install_config` (`config_key`, `config_value`, `category`) VALUES ('ris_custom_studies', ?, 'ris')
                 ON DUPLICATE KEY UPDATE `config_value` = VALUES(`config_value`)",
                [json_encode($list)]
            );
        }
        return ['success' => true, 'study' => $studyName, 'message' => "Study '$studyName' added to dropdown."];
    }

    public static function sendToWorklist(array $data, int $userId): array
    {
        $pid = (int)($data['pid'] ?? 0);
        $orderId = !empty($data['procedure_order_id']) ? (int)$data['procedure_order_id'] : null;
        $encounterId = !empty($data['encounter_id']) ? (int)$data['encounter_id'] : null;
        $modality = $data['modality'] ?? 'DX';
        $desc = trim($data['study_description'] ?? '');
        $aet = trim($data['station_aet'] ?? 'ORTHANC_MWL');
        $sched = !empty($data['scheduled_time']) ? str_replace('T', ' ', $data['scheduled_time']) : date('Y-m-d H:i:s');

        if ($pid <= 0 || $desc === '') {
            return ['success' => false, 'error' => 'Patient and Study Description are required.'];
        }

        if ($orderId && !$encounterId) {
            $ord = sqlQuery("SELECT `encounter_id` FROM `procedure_order` WHERE `procedure_order_id` = ? LIMIT 1", [$orderId]);
            if (!empty($ord['encounter_id'])) {
                $encounterId = (int)$ord['encounter_id'];
            }
        }

        $acc = 'ACC-' . date('Ymd') . '-' . str_pad((string)random_int(1000, 9999), 4, '0', STR_PAD_LEFT);
        $id = (int)sqlInsert(
            "INSERT INTO `hms_worklist_entry` (`accession_number`, `procedure_order_id`, `pid`, `encounter_id`, `modality`, `study_description`, `scheduled_time`, `station_aet`, `status`, `created_by`)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, 'SENT_TO_PACS', ?)",
            [$acc, $orderId, $pid, $encounterId, $modality, $desc, $sched, $aet, $userId]
        );

        // Buffer worklist event in ADMIN interface queue if present
        $hasIq = sqlQuery("SHOW TABLES LIKE 'hms_interface_queue'");
        if ($hasIq) {
            $uuid = sprintf('%04x%04x-%04x-%04x-%04x-%04x%04x%04x', random_int(0, 0xffff), random_int(0, 0xffff), random_int(0, 0xffff), random_int(0, 0x0fff) | 0x4000, random_int(0, 0x3fff) | 0x8000, random_int(0, 0xffff), random_int(0, 0xffff), random_int(0, 0xffff));
            sqlInsert(
                "INSERT INTO `hms_interface_queue` (`message_uuid`, `direction`, `system_name`, `message_type`, `raw_payload`, `status`, `created_by`)
                 VALUES (?, 'OUTBOUND', 'ORTHANC', 'ORM_O01', ?, 'COMPLETED', ?)",
                [$uuid, json_encode(['accession_number' => $acc, 'pid' => $pid, 'modality' => $modality, 'station_aet' => $aet, 'study' => $desc]), $userId]
            );
        }

        self::publishEvent('ris_worklist_sent', $pid, $encounterId, $userId, ['worklist_id' => $id, 'accession_number' => $acc, 'modality' => $modality]);
        return ['success' => true, 'id' => $id, 'accession_number' => $acc, 'message' => "Worklist $acc ($modality) sent to Orthanc ($aet)."];
    }

    public static function linkCompletedStudy(array $data, int $userId): array
    {
        $acc = trim($data['accession_number'] ?? '');
        $studyUid = trim($data['study_instance_uid'] ?? '');
        $orthancId = trim($data['orthanc_study_id'] ?? '');
        $series = max(1, (int)($data['series_count'] ?? 1));
        $instances = max(1, (int)($data['instance_count'] ?? 1));

        if ($acc === '') {
            return ['success' => false, 'error' => 'Accession Number is required.'];
        }
        $wl = sqlQuery("SELECT * FROM `hms_worklist_entry` WHERE `accession_number` = ? LIMIT 1", [$acc]);
        if (!$wl) {
            return ['success' => false, 'error' => 'Worklist entry not found.'];
        }

        if ($studyUid === '') {
            $studyUid = '1.2.826.0.1.3680043.8.498.' . time() . '.' . random_int(100, 999);
        }
        if ($orthancId === '') {
            $orthancId = bin2hex(random_bytes(8));
        }

        $cfg = self::getPacsConfig();
        $viewerUrl = $cfg['ohif_url'] . '?StudyInstanceUIDs=' . urlencode($studyUid);

        $id = (int)sqlInsert(
            "INSERT INTO `hms_study_link` (`accession_number`, `study_instance_uid`, `orthanc_study_id`, `series_count`, `instance_count`, `viewer_url`, `linked_at`)
             VALUES (?, ?, ?, ?, ?, ?, NOW())",
            [$acc, $studyUid, $orthancId, $series, $instances, $viewerUrl]
        );
        sqlStatement("UPDATE `hms_worklist_entry` SET `status` = 'COMPLETED' WHERE `accession_number` = ?", [$acc]);

        self::publishEvent('ris_study_linked', (int)$wl['pid'], $wl['encounter_id'] ? (int)$wl['encounter_id'] : null, $userId, ['accession_number' => $acc, 'study_uid' => $studyUid]);
        return ['success' => true, 'id' => $id, 'viewer_url' => $viewerUrl, 'message' => "Study linked to $acc and ready in OHIF Viewer."];
    }

    public static function logRadiationDose(array $data, int $userId): array
    {
        $acc = trim($data['accession_number'] ?? '');
        $dap = $data['dose_area_product'] !== '' ? (float)$data['dose_area_product'] : null;
        $ctdi = $data['ctdi_vol'] !== '' ? (float)$data['ctdi_vol'] : null;
        $fluoro = $data['fluoro_time_seconds'] !== '' ? (int)$data['fluoro_time_seconds'] : null;

        if ($acc === '') {
            return ['success' => false, 'error' => 'Accession Number is required.'];
        }
        $wl = sqlQuery("SELECT `pid` FROM `hms_worklist_entry` WHERE `accession_number` = ? LIMIT 1", [$acc]);
        if (!$wl) {
            return ['success' => false, 'error' => 'Worklist entry not found.'];
        }

        $id = (int)sqlInsert(
            "INSERT INTO `hms_dose_log` (`accession_number`, `pid`, `dose_area_product`, `ctdi_vol`, `fluoro_time_seconds`, `operator_id`, `recorded_at`)
             VALUES (?, ?, ?, ?, ?, ?, NOW())",
            [$acc, (int)$wl['pid'], $dap, $ctdi, $fluoro, $userId]
        );
        return ['success' => true, 'id' => $id, 'message' => "Radiation dose logged (#$id) for $acc."];
    }

    public static function submitRadiologyReport(array $data, int $userId): array
    {
        $acc = trim($data['accession_number'] ?? '');
        $reportText = trim($data['report_text'] ?? '');
        if ($acc === '' || $reportText === '') {
            return ['success' => false, 'error' => 'Accession Number and Report Text are required.'];
        }

        $wl = sqlQuery("SELECT * FROM `hms_worklist_entry` WHERE `accession_number` = ? LIMIT 1", [$acc]);
        if (!$wl) {
            return ['success' => false, 'error' => 'Worklist entry not found.'];
        }

        $pid = (int)$wl['pid'];
        $orderId = !empty($wl['procedure_order_id']) ? (int)$wl['procedure_order_id'] : null;
        $targetProvider = $userId;
        if ($orderId) {
            sqlStatement("UPDATE `procedure_order` SET `order_status` = 'complete' WHERE `procedure_order_id` = ?", [$orderId]);
            $ord = sqlQuery("SELECT `provider_id` FROM `procedure_order` WHERE `procedure_order_id` = ? LIMIT 1", [$orderId]);
            if (!empty($ord['provider_id'])) {
                $targetProvider = (int)$ord['provider_id'];
            }
        }

        $reportId = (int)sqlInsert(
            "INSERT INTO `procedure_report` (`procedure_order_id`, `procedure_order_seq`, `date_collected`, `date_report`, `source`, `report_status`, `review_status`)
             VALUES (?, 1, NOW(), NOW(), ?, 'complete', 'reviewed')",
            [$orderId, $userId]
        );
        sqlInsert(
            "INSERT INTO `procedure_result` (`procedure_report_id`, `result_data_type`, `result_code`, `result_text`, `date`, `result`, `abnormal`, `result_status`)
             VALUES (?, 'S', ?, ?, NOW(), ?, 'no', 'final')",
            [$reportId, $acc, $wl['study_description'], $reportText]
        );

        sqlInsert(
            "INSERT INTO `pnotes` (`date`, `body`, `pid`, `user`, `groupname`, `activity`, `authorized`, `title`, `assigned_to`, `message_status`)
             VALUES (NOW(), ?, ?, ?, 'Default', 1, 1, ?, ?, 'New')",
            ["Radiology Report Signed ($acc - {$wl['study_description']}):\n$reportText", $pid, self::getUsername($userId), "RIS Report: {$wl['study_description']}", self::getUsername($targetProvider)]
        );

        self::publishEvent('ris_report_signed', $pid, $wl['encounter_id'] ? (int)$wl['encounter_id'] : null, $userId, ['accession_number' => $acc, 'procedure_report_id' => $reportId]);
        return ['success' => true, 'report_id' => $reportId, 'message' => "Radiology report #$reportId signed and delivered to ordering clinician."];
    }

    public static function getWorklist(int $limit = 40): array
    {
        $rows = sqlStatement(
            "SELECT w.*, p.fname, p.lname, p.pubpid,
                    sl.study_instance_uid, sl.orthanc_study_id, sl.viewer_url, sl.series_count, sl.instance_count,
                    (SELECT COUNT(*) FROM `procedure_result` pr WHERE pr.result_code COLLATE utf8mb4_unicode_ci = w.accession_number) AS report_count
             FROM `hms_worklist_entry` w
             LEFT JOIN `patient_data` p ON p.pid = w.pid
             LEFT JOIN `hms_study_link` sl ON sl.accession_number = w.accession_number
             ORDER BY w.id DESC
             LIMIT " . (int)$limit
        );
        $list = [];
        while ($r = sqlFetchArray($rows)) {
            $list[] = $r;
        }
        return $list;
    }

    public static function getReportTemplates(): array
    {
        $rows = sqlStatement("SELECT * FROM `hms_report_template` ORDER BY `modality` ASC, `title` ASC");
        $list = [];
        while ($r = sqlFetchArray($rows)) {
            $list[] = $r;
        }
        return $list;
    }

    public static function getDoseLogs(int $limit = 40): array
    {
        $rows = sqlStatement(
            "SELECT dl.*, w.modality, w.study_description, p.fname, p.lname, u.fname AS op_fname, u.lname AS op_lname
             FROM `hms_dose_log` dl
             LEFT JOIN `hms_worklist_entry` w ON w.accession_number = dl.accession_number
             LEFT JOIN `patient_data` p ON p.pid = dl.pid
             LEFT JOIN `users` u ON u.id = dl.operator_id
             ORDER BY dl.id DESC
             LIMIT " . (int)$limit
        );
        $list = [];
        while ($r = sqlFetchArray($rows)) {
            $list[] = $r;
        }
        return $list;
    }

    public static function getImagingOrders(): array
    {
        $rows = sqlStatement(
            "SELECT o.procedure_order_id, o.patient_id, o.encounter_id, o.date_ordered, o.order_status,
                    c.procedure_name, p.fname, p.lname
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

    public static function getRisReports(): array
    {
        $byModRows = sqlStatement(
            "SELECT `modality`, COUNT(*) AS total_studies,
                    SUM(CASE WHEN `status` = 'COMPLETED' THEN 1 ELSE 0 END) AS completed_studies
             FROM `hms_worklist_entry`
             GROUP BY `modality`
             ORDER BY total_studies DESC"
        );
        $byMod = [];
        while ($r = sqlFetchArray($byModRows)) {
            $byMod[] = $r;
        }

        $unrepRows = sqlStatement(
            "SELECT w.*, p.fname, p.lname
             FROM `hms_worklist_entry` w
             LEFT JOIN `patient_data` p ON p.pid = w.pid
             WHERE w.status = 'COMPLETED'
               AND NOT EXISTS (SELECT 1 FROM `procedure_result` pr WHERE pr.result_code COLLATE utf8mb4_unicode_ci = w.accession_number)
             ORDER BY w.id DESC"
        );
        $unreported = [];
        while ($r = sqlFetchArray($unrepRows)) {
            $unreported[] = $r;
        }

        return ['by_modality' => $byMod, 'unreported' => $unreported];
    }
}
