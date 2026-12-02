<?php

namespace OpenEMR\Modules\CarelioAdmin\Services;

use OpenEMR\Modules\CarelioCore\Services\PrivacySensitivityService;

class AdminService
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
        sqlStatement("CREATE TABLE IF NOT EXISTS `hms_interface_queue` (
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
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    }

    public static function enqueueInterfaceMessage(array $data, int $userId): array
    {
        $uuid = trim($data['message_uuid'] ?? '');
        if ($uuid === '') {
            $uuid = self::generateUuidV4();
        }
        $direction = $data['direction'] ?? 'OUTBOUND';
        $system = $data['system_name'] ?? 'OPENELIS';
        $msgType = $data['message_type'] ?? 'ORM_O01';
        $payload = trim($data['raw_payload'] ?? '');

        if ($payload === '') {
            return ['success' => false, 'error' => 'Message Payload is required.'];
        }

        $dup = sqlQuery("SELECT `id` FROM `hms_interface_queue` WHERE `message_uuid` = ? LIMIT 1", [$uuid]);
        if ($dup) {
            self::publishEvent('interface_duplicate_rejected', 0, null, $userId, [
                'message_uuid' => $uuid,
                'existing_id' => (int)$dup['id'],
            ]);
            return [
                'success' => false,
                'duplicate' => true,
                'error' => "Duplicate Message Blocked: UUID '$uuid' already exists in interface queue (#{$dup['id']})."
            ];
        }

        $id = (int)sqlInsert(
            "INSERT INTO `hms_interface_queue` (`message_uuid`, `direction`, `system_name`, `message_type`, `raw_payload`, `status`, `created_by`)
             VALUES (?, ?, ?, ?, ?, 'PENDING', ?)",
            [$uuid, $direction, $system, $msgType, $payload, $userId]
        );
        return ['success' => true, 'id' => $id, 'message' => "Queued $direction $msgType message #$id ($system, UUID: $uuid)."];
    }

    public static function processInterfaceMessage(int $id, string $action, string $errorMsg = ''): array
    {
        $row = sqlQuery("SELECT * FROM `hms_interface_queue` WHERE `id` = ? LIMIT 1", [$id]);
        if (!$row) {
            return ['success' => false, 'error' => 'Interface message not found.'];
        }

        if ($action === 'complete') {
            sqlStatement("UPDATE `hms_interface_queue` SET `status` = 'COMPLETED', `processed_at` = NOW(), `error_message` = NULL WHERE `id` = ?", [$id]);
            return ['success' => true, 'message' => "Message #$id marked COMPLETED."];
        } elseif ($action === 'fail') {
            sqlStatement("UPDATE `hms_interface_queue` SET `status` = 'FAILED', `error_message` = ? WHERE `id` = ?", [$errorMsg ?: 'Simulated downstream timeout', $id]);
            return ['success' => true, 'message' => "Message #$id marked FAILED."];
        } elseif ($action === 'retry') {
            sqlStatement("UPDATE `hms_interface_queue` SET `status` = 'COMPLETED', `retry_count` = `retry_count` + 1, `processed_at` = NOW(), `error_message` = NULL WHERE `id` = ?", [$id]);
            return ['success' => true, 'message' => "Message #$id retried and delivered (COMPLETED)."];
        }

        return ['success' => false, 'error' => 'Unknown action.'];
    }

    public static function getInterfaceQueue(int $limit = 40): array
    {
        $rows = sqlStatement("SELECT * FROM `hms_interface_queue` ORDER BY `id` DESC LIMIT " . (int)$limit);
        $list = [];
        while ($r = sqlFetchArray($rows)) {
            $list[] = $r;
        }
        return $list;
    }

    public static function triggerBreakGlass(int $pid, ?int $encounter, string $level, string $reason, int $userId): array
    {
        $reason = trim($reason);
        if ($pid <= 0 || $reason === '') {
            return ['success' => false, 'error' => 'Break-Glass Blocked: Patient and mandatory clinical emergency reason are required.'];
        }
        $id = PrivacySensitivityService::logBreakGlass($pid, $encounter ?: null, $userId, $level, $reason);
        self::publishEvent('breakglass_triggered', $pid, $encounter ?: null, $userId, ['breakglass_id' => $id, 'level' => $level]);
        return ['success' => true, 'id' => $id, 'message' => "Break-Glass access #$id logged. Privacy Officer 24-hour review clock started."];
    }

    public static function searchAuditLogs(string $user = '', string $pid = '', string $event = '', int $limit = 50): array
    {
        $where = [];
        $params = [];
        if ($user !== '') {
            $where[] = "l.`user` LIKE ?";
            $params[] = "%$user%";
        }
        if ($pid !== '' && is_numeric($pid)) {
            $where[] = "l.`patient_id` = ?";
            $params[] = (int)$pid;
        }
        if ($event !== '') {
            $where[] = "l.`event` LIKE ?";
            $params[] = "%$event%";
        }
        $wSql = empty($where) ? "" : ("WHERE " . implode(" AND ", $where));

        $rows = sqlStatement(
            "SELECT l.id, l.date, l.event, l.category, l.user, l.patient_id, l.success, l.comments
             FROM `log` l
             $wSql
             ORDER BY l.id DESC
             LIMIT " . (int)$limit,
            $params
        );
        $list = [];
        while ($r = sqlFetchArray($rows)) {
            $list[] = $r;
        }
        return $list;
    }

    public static function getSecurityStatus(): array
    {
        $keys = ['enable_auditlog', 'gbl_force_log_breakglass', 'api_log_option', 'rest_api', 'rest_fhir_api'];
        $settings = [];
        foreach ($keys as $k) {
            $row = sqlQuery("SELECT `gl_value` FROM `globals` WHERE `gl_name` = ? LIMIT 1", [$k]);
            $settings[$k] = $row['gl_value'] ?? ($GLOBALS[$k] ?? '0');
        }

        $mfaRows = sqlStatement(
            "SELECT m.*, u.username, u.fname, u.lname
             FROM `login_mfa_registrations` m
             LEFT JOIN `users` u ON u.id = m.user_id
             ORDER BY m.user_id DESC, m.name ASC LIMIT 30"
        );
        $mfaList = [];
        while ($r = sqlFetchArray($mfaRows)) {
            $mfaList[] = $r;
        }

        $roleRows = sqlStatement("SELECT `id`, `name`, `value` FROM `gacl_aro_groups` WHERE `parent_id` > 0 ORDER BY `name` ASC");
        $roles = [];
        while ($r = sqlFetchArray($roleRows)) {
            $roles[] = $r;
        }

        return ['settings' => $settings, 'mfa' => $mfaList, 'roles' => $roles];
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

    public static function getAdminReports(): array
    {
        $bgRows = sqlStatement(
            "SELECT `review_status`,
                    COUNT(*) AS cnt,
                    SUM(CASE WHEN `review_status` = 'pending_review' AND `due_by` < NOW() THEN 1 ELSE 0 END) AS overdue_cnt
             FROM `hms_breakglass_log`
             GROUP BY `review_status`"
        );
        $bgSummary = [];
        while ($r = sqlFetchArray($bgRows)) {
            $bgSummary[] = $r;
        }

        $iqRows = sqlStatement("SELECT `status`, COUNT(*) AS cnt FROM `hms_interface_queue` GROUP BY `status`");
        $iqSummary = [];
        while ($r = sqlFetchArray($iqRows)) {
            $iqSummary[] = $r;
        }

        $userRows = sqlStatement(
            "SELECT COALESCE(NULLIF(`user`, ''), 'system') AS username, COUNT(*) AS event_count
             FROM `log`
             GROUP BY username
             ORDER BY event_count DESC
             LIMIT 15"
        );
        $byUser = [];
        while ($r = sqlFetchArray($userRows)) {
            $byUser[] = $r;
        }

        return ['breakglass' => $bgSummary, 'interface_queue' => $iqSummary, 'access_by_user' => $byUser];
    }
}
