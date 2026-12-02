<?php

namespace OpenEMR\Modules\CarelioHim\Services;

class HimService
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

    public static function ensureSchemaAndDefaults(): void
    {
        sqlStatement("CREATE TABLE IF NOT EXISTS `hms_release_log` (
            `id` BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            `pid` BIGINT NOT NULL,
            `requestor_name` VARCHAR(150) NOT NULL,
            `requestor_entity` ENUM('COURT', 'INSURER', 'POLICE', 'PATIENT', 'OTHER_HOSPITAL') NOT NULL DEFAULT 'PATIENT',
            `authorization_document_id` INT NOT NULL,
            `disclosed_summary` TEXT NOT NULL,
            `release_status` ENUM('RELEASED', 'BLOCKED_NO_AUTH') NOT NULL DEFAULT 'RELEASED',
            `released_by` BIGINT NOT NULL,
            `released_at` DATETIME NOT NULL,
            `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            INDEX `idx_rl_pid` (`pid`),
            INDEX `idx_rl_entity` (`requestor_entity`),
            INDEX `idx_rl_auth_doc` (`authorization_document_id`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

        sqlStatement("CREATE TABLE IF NOT EXISTS `hms_record_completion` (
            `id` BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            `encounter_id` BIGINT NOT NULL,
            `pid` BIGINT NOT NULL,
            `responsible_provider_id` BIGINT NOT NULL,
            `item_needed` ENUM('DISCHARGE_SUMMARY', 'OPERATIVE_NOTE', 'CONSENT_FORM', 'CO_SIGNATURE') NOT NULL DEFAULT 'DISCHARGE_SUMMARY',
            `status` ENUM('OPEN', 'OVERDUE', 'COMPLETED') NOT NULL DEFAULT 'OPEN',
            `deadline` DATETIME NOT NULL,
            `completed_at` DATETIME NULL,
            `completed_by` BIGINT NULL,
            `reminder_sent_at` DATETIME NULL,
            `notes` TEXT NULL,
            `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            INDEX `idx_rc_enc` (`encounter_id`),
            INDEX `idx_rc_pid` (`pid`),
            INDEX `idx_rc_prov` (`responsible_provider_id`),
            INDEX `idx_rc_status` (`status`),
            INDEX `idx_rc_deadline` (`deadline`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

        // Escalate any OPEN deficiencies past their 48-hour deadline to OVERDUE
        sqlStatement("UPDATE `hms_record_completion` SET `status` = 'OVERDUE' WHERE `status` = 'OPEN' AND `deadline` < NOW()");
    }

    public static function syncDischargeDeficiencies(): int
    {
        $rows = sqlStatement(
            "SELECT e.encounter, e.pid, COALESCE(NULLIF(e.provider_id, 0), 1) AS prov_id
             FROM `form_encounter` e
             WHERE e.date_end IS NOT NULL
                OR (e.discharge_disposition IS NOT NULL AND e.discharge_disposition != '')
                OR EXISTS (SELECT 1 FROM `hms_event` ev WHERE ev.encounter = e.encounter AND ev.event_type = 'discharge')
             ORDER BY e.encounter DESC
             LIMIT 50"
        );
        $added = 0;
        while ($r = sqlFetchArray($rows)) {
            $exists = sqlQuery(
                "SELECT `id` FROM `hms_record_completion` WHERE `encounter_id` = ? AND `item_needed` = 'DISCHARGE_SUMMARY' LIMIT 1",
                [$r['encounter']]
            );
            if (!$exists) {
                sqlInsert(
                    "INSERT INTO `hms_record_completion` (`encounter_id`, `pid`, `responsible_provider_id`, `item_needed`, `status`, `deadline`, `notes`)
                     VALUES (?, ?, ?, 'DISCHARGE_SUMMARY', 'OPEN', DATE_ADD(NOW(), INTERVAL 48 HOUR), 'Auto-created on discharge')",
                    [(int)$r['encounter'], (int)$r['pid'], (int)$r['prov_id']]
                );
                $added++;
            }
        }
        return $added;
    }

    public static function createDeficiency(array $data, int $userId): array
    {
        $encounterId = (int)($data['encounter_id'] ?? 0);
        $pid = (int)($data['pid'] ?? 0);
        $providerId = (int)($data['responsible_provider_id'] ?? $userId);
        $item = $data['item_needed'] ?? 'DISCHARGE_SUMMARY';
        $hours = max(1, (int)($data['deadline_hours'] ?? 48));
        $notes = trim($data['notes'] ?? '');

        if ($encounterId <= 0 || $pid <= 0) {
            return ['success' => false, 'error' => 'Encounter and Patient are required.'];
        }

        $id = (int)sqlInsert(
            "INSERT INTO `hms_record_completion` (`encounter_id`, `pid`, `responsible_provider_id`, `item_needed`, `status`, `deadline`, `notes`)
             VALUES (?, ?, ?, ?, 'OPEN', DATE_ADD(NOW(), INTERVAL ? HOUR), ?)",
            [$encounterId, $pid, $providerId, $item, $hours, $notes ?: null]
        );

        self::publishEvent('record_deficiency_opened', $pid, $encounterId, $userId, [
            'deficiency_id' => $id,
            'item_needed' => $item,
            'responsible_provider_id' => $providerId,
        ]);

        return ['success' => true, 'id' => $id, 'message' => "Deficiency #$id ($item) added to completion tracker ({$hours}h deadline)."];
    }

    public static function completeDeficiency(int $id, int $userId): array
    {
        $row = sqlQuery("SELECT * FROM `hms_record_completion` WHERE `id` = ? LIMIT 1", [$id]);
        if (!$row) {
            return ['success' => false, 'error' => 'Deficiency record not found.'];
        }
        sqlStatement(
            "UPDATE `hms_record_completion` SET `status` = 'COMPLETED', `completed_at` = NOW(), `completed_by` = ? WHERE `id` = ?",
            [$userId, $id]
        );
        self::publishEvent('record_deficiency_completed', (int)$row['pid'], (int)$row['encounter_id'], $userId, ['deficiency_id' => $id]);
        return ['success' => true, 'message' => "Deficiency #$id marked COMPLETED."];
    }

    public static function sendDeficiencyReminder(int $id, int $actorId): array
    {
        $row = sqlQuery("SELECT * FROM `hms_record_completion` WHERE `id` = ? LIMIT 1", [$id]);
        if (!$row) {
            return ['success' => false, 'error' => 'Deficiency record not found.'];
        }
        $targetUser = self::getUsername((int)$row['responsible_provider_id']);
        sqlInsert(
            "INSERT INTO `pnotes` (`date`, `body`, `pid`, `user`, `groupname`, `activity`, `authorized`, `title`, `assigned_to`, `message_status`)
             VALUES (NOW(), ?, ?, ?, 'Default', 1, 1, ?, ?, 'New')",
            [
                "HIM Reminder: {$row['item_needed']} is {$row['status']} for Encounter #{$row['encounter_id']} (Deadline: {$row['deadline']}).",
                (int)$row['pid'],
                self::getUsername($actorId),
                "HIM Incomplete Chart: {$row['item_needed']}",
                $targetUser
            ]
        );
        sqlStatement("UPDATE `hms_record_completion` SET `reminder_sent_at` = NOW() WHERE `id` = ?", [$id]);
        return ['success' => true, 'message' => "Reminder sent to @$targetUser via OpenEMR pnotes."];
    }

    public static function releaseRecords(array $data, int $userId): array
    {
        $pid = (int)($data['pid'] ?? 0);
        $requestorName = trim($data['requestor_name'] ?? '');
        $entity = $data['requestor_entity'] ?? 'PATIENT';
        $authDocId = (int)($data['authorization_document_id'] ?? 0);
        $summary = trim($data['disclosed_summary'] ?? '');

        if ($pid <= 0 || $requestorName === '' || $summary === '') {
            return ['success' => false, 'error' => 'Patient, Requestor Name, and Disclosed Summary are required.'];
        }

        // Acceptance Test: Release is blocked without valid authorization document
        $docValid = false;
        if ($authDocId > 0) {
            $doc = sqlQuery(
                "SELECT `id` FROM `documents` WHERE `id` = ? AND `foreign_id` = ? AND `deleted` = 0 LIMIT 1",
                [$authDocId, $pid]
            );
            $docValid = (bool)$doc;
        }

        if (!$docValid) {
            self::publishEvent('record_release_blocked', $pid, null, $userId, [
                'requestor_name' => $requestorName,
                'requestor_entity' => $entity,
                'reason' => 'Missing or invalid signed authorization document',
            ]);
            return [
                'success' => false,
                'blocked' => true,
                'error' => 'Release Blocked: A valid signed authorization document in OpenEMR documents for this patient is required before releasing medical records.'
            ];
        }

        $id = (int)sqlInsert(
            "INSERT INTO `hms_release_log` (`pid`, `requestor_name`, `requestor_entity`, `authorization_document_id`, `disclosed_summary`, `release_status`, `released_by`, `released_at`)
             VALUES (?, ?, ?, ?, ?, 'RELEASED', ?, NOW())",
            [$pid, $requestorName, $entity, $authDocId, $summary, $userId]
        );

        self::publishEvent('record_released', $pid, null, $userId, [
            'release_id' => $id,
            'requestor_entity' => $entity,
            'authorization_document_id' => $authDocId,
        ]);

        return ['success' => true, 'id' => $id, 'message' => "Release #$id logged for $requestorName ($entity) with Authorization Doc #$authDocId."];
    }

    public static function classifyDocument(int $docId, int $categoryId, int $userId): array
    {
        if ($docId <= 0 || $categoryId <= 0) {
            return ['success' => false, 'error' => 'Document and Category are required.'];
        }
        $doc = sqlQuery("SELECT `id`, `foreign_id` FROM `documents` WHERE `id` = ? LIMIT 1", [$docId]);
        if (!$doc) {
            return ['success' => false, 'error' => 'Document not found.'];
        }
        sqlStatement("DELETE FROM `categories_to_documents` WHERE `document_id` = ?", [$docId]);
        sqlInsert("INSERT INTO `categories_to_documents` (`category_id`, `document_id`) VALUES (?, ?)", [$categoryId, $docId]);

        self::publishEvent('document_classified', (int)$doc['foreign_id'], null, $userId, [
            'document_id' => $docId,
            'category_id' => $categoryId,
        ]);
        return ['success' => true, 'message' => "Document #$docId filed to Category #$categoryId."];
    }

    public static function addDiagnosisCode(int $encounterId, string $icdCode, string $description, int $userId): array
    {
        $icdCode = strtoupper(trim($icdCode));
        $description = trim($description);
        if ($encounterId <= 0 || $icdCode === '' || $description === '') {
            return ['success' => false, 'error' => 'Encounter, ICD-10 Code, and Description are required.'];
        }
        $enc = sqlQuery("SELECT `pid` FROM `form_encounter` WHERE `encounter` = ? LIMIT 1", [$encounterId]);
        if (!$enc) {
            return ['success' => false, 'error' => 'Encounter not found.'];
        }
        $pid = (int)$enc['pid'];
        $id = (int)sqlInsert(
            "INSERT INTO `billing` (`date`, `code_type`, `code`, `pid`, `provider_id`, `user`, `groupname`, `authorized`, `encounter`, `code_text`, `billed`, `activity`, `units`, `fee`, `notecodes`, `revenue_code`, `chargecat`)
             VALUES (NOW(), 'ICD10', ?, ?, ?, ?, 'Default', 1, ?, ?, 0, 1, 1, 0.00, '', '', 'HIM_CODING')",
            [$icdCode, $pid, $userId, $userId, $encounterId, $description]
        );
        self::publishEvent('encounter_coded', $pid, $encounterId, $userId, ['billing_id' => $id, 'icd10' => $icdCode]);
        return ['success' => true, 'id' => $id, 'message' => "ICD-10 code $icdCode saved to Encounter #$encounterId."];
    }

    public static function getDeficiencies(int $limit = 50): array
    {
        $rows = sqlStatement(
            "SELECT rc.*, p.fname, p.lname, p.pubpid, u.fname AS doc_fname, u.lname AS doc_lname
             FROM `hms_record_completion` rc
             LEFT JOIN `patient_data` p ON p.pid = rc.pid
             LEFT JOIN `users` u ON u.id = rc.responsible_provider_id
             ORDER BY FIELD(rc.status, 'OVERDUE', 'OPEN', 'COMPLETED'), rc.deadline ASC
             LIMIT " . (int)$limit
        );
        $list = [];
        while ($r = sqlFetchArray($rows)) {
            $list[] = $r;
        }
        return $list;
    }

    public static function getReleaseLog(int $limit = 40): array
    {
        $rows = sqlStatement(
            "SELECT rl.*, p.fname, p.lname, p.pubpid, d.name AS doc_name, u.fname AS rel_fname, u.lname AS rel_lname
             FROM `hms_release_log` rl
             LEFT JOIN `patient_data` p ON p.pid = rl.pid
             LEFT JOIN `documents` d ON d.id = rl.authorization_document_id
             LEFT JOIN `users` u ON u.id = rl.released_by
             ORDER BY rl.id DESC
             LIMIT " . (int)$limit
        );
        $list = [];
        while ($r = sqlFetchArray($rows)) {
            $list[] = $r;
        }
        return $list;
    }

    public static function getDocumentsInbox(int $limit = 40): array
    {
        $rows = sqlStatement(
            "SELECT d.id, d.name, d.mimetype, d.docdate, d.date, d.date_expires, d.foreign_id AS pid, d.encounter_id,
                    p.fname, p.lname, p.pubpid, c.id AS category_id, c.name AS category_name
             FROM `documents` d
             LEFT JOIN `patient_data` p ON p.pid = d.foreign_id
             LEFT JOIN `categories_to_documents` ctd ON ctd.document_id = d.id
             LEFT JOIN `categories` c ON c.id = ctd.category_id
             WHERE d.deleted = 0
             ORDER BY d.id DESC
             LIMIT " . (int)$limit
        );
        $list = [];
        while ($r = sqlFetchArray($rows)) {
            $list[] = $r;
        }
        return $list;
    }

    public static function getDocumentCategories(): array
    {
        $rows = sqlStatement("SELECT `id`, `name` FROM `categories` WHERE `id` > 0 ORDER BY `name` ASC");
        $list = [];
        while ($r = sqlFetchArray($rows)) {
            $list[] = $r;
        }
        return $list;
    }

    public static function getCodingQueue(int $limit = 30): array
    {
        $rows = sqlStatement(
            "SELECT e.encounter, e.pid, e.date, e.class_code, p.fname, p.lname, p.pubpid,
                    GROUP_CONCAT(CONCAT(b.code, ' - ', b.code_text) SEPARATOR '; ') AS coded_dx
             FROM `form_encounter` e
             INNER JOIN `patient_data` p ON p.pid = e.pid
             LEFT JOIN `billing` b ON b.encounter = e.encounter AND b.code_type = 'ICD10' AND b.activity = 1
             GROUP BY e.encounter, e.pid, e.date, e.class_code, p.fname, p.lname, p.pubpid
             ORDER BY e.date DESC, e.encounter DESC
             LIMIT " . (int)$limit
        );
        $list = [];
        while ($r = sqlFetchArray($rows)) {
            $list[] = $r;
        }
        return $list;
    }

    public static function getUsersList(): array
    {
        $rows = sqlStatement("SELECT `id`, `username`, `fname`, `lname` FROM `users` WHERE `active` = 1 AND `username` != '' ORDER BY `fname` ASC");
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

    public static function getEncountersList(): array
    {
        $rows = sqlStatement(
            "SELECT e.encounter, e.pid, e.date, e.class_code, p.fname, p.lname
             FROM `form_encounter` e
             INNER JOIN `patient_data` p ON p.pid = e.pid
             ORDER BY e.date DESC, e.encounter DESC
             LIMIT 100"
        );
        $list = [];
        while ($r = sqlFetchArray($rows)) {
            $list[] = $r;
        }
        return $list;
    }

    public static function getHimReports(): array
    {
        $defRows = sqlStatement("SELECT `status`, COUNT(*) AS cnt FROM `hms_record_completion` GROUP BY `status`");
        $defByStatus = [];
        while ($r = sqlFetchArray($defRows)) {
            $defByStatus[] = $r;
        }

        $relRows = sqlStatement("SELECT `requestor_entity`, COUNT(*) AS cnt FROM `hms_release_log` GROUP BY `requestor_entity`");
        $relByEntity = [];
        while ($r = sqlFetchArray($relRows)) {
            $relByEntity[] = $r;
        }

        $retRows = sqlStatement(
            "SELECT d.id, d.name, d.docdate, d.date_expires, p.fname, p.lname
             FROM `documents` d
             LEFT JOIN `patient_data` p ON p.pid = d.foreign_id
             WHERE d.deleted = 0 AND (
                 (d.date_expires IS NOT NULL AND d.date_expires <= DATE_ADD(CURDATE(), INTERVAL 90 DAY))
                 OR (d.docdate IS NOT NULL AND d.docdate <= DATE_SUB(CURDATE(), INTERVAL 7 YEAR))
             )
             ORDER BY d.docdate ASC
             LIMIT 30"
        );
        $retentionDue = [];
        while ($r = sqlFetchArray($retRows)) {
            $retentionDue[] = $r;
        }

        return [
            'deficiencies_by_status' => $defByStatus,
            'releases_by_entity' => $relByEntity,
            'retention_due' => $retentionDue,
        ];
    }
}
