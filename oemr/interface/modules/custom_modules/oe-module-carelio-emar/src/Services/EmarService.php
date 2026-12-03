<?php

namespace OpenEMR\Modules\CarelioEmar\Services;

class EmarService
{
    public static function ensureSchemaAndDefaults(): void
    {
        $sqlFile = dirname(__DIR__, 2) . '/table.sql';
        if (file_exists($sqlFile)) {
            $raw = file_get_contents($sqlFile);
            foreach (array_filter(array_map('trim', explode(';', $raw))) as $stmt) {
                if ($stmt !== '') {
                    sqlStatement($stmt);
                }
            }
        }
    }

    public static function tableExists(string $table): bool
    {
        $row = sqlQuery(
            "SELECT COUNT(*) AS cnt FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = ?",
            [$table]
        );
        return (int)($row['cnt'] ?? 0) > 0;
    }

    private static function generateUuid(): string
    {
        $data = random_bytes(16);
        $data[6] = chr((ord($data[6]) & 0x0f) | 0x40);
        $data[8] = chr((ord($data[8]) & 0x3f) | 0x80);
        return vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex($data), 4));
    }

    private static function isHighRiskDrug(string $drug): bool
    {
        $lower = strtolower($drug);
        foreach (['insulin', 'heparin', 'warfarin', 'morphine', 'fentanyl', 'chemo', 'cisplatin', 'doxorubicin', 'methotrexate', 'potassium', 'norepinephrine', 'epinephrine', 'vancomycin'] as $kw) {
            if (strpos($lower, $kw) !== false) {
                return true;
            }
        }
        return false;
    }

    public static function generateScheduleFromPrescriptions(int $pid = 0): array
    {
        $sql = "SELECT id, patient_id, encounter, drug, dosage, route, `interval`, note
                FROM prescriptions WHERE active = 1";
        $params = [];
        if ($pid > 0) {
            $sql .= " AND patient_id = ?";
            $params[] = $pid;
        }
        $sql .= " ORDER BY id DESC LIMIT 50";
        $res = sqlStatement($sql, $params);
        $created = 0;
        $today = date('Y-m-d');

        while ($rx = sqlFetchArray($res)) {
            $rxId = (int)$rx['id'];
            $ptId = (int)$rx['patient_id'];
            $exists = sqlQuery(
                "SELECT schedule_id FROM hms_med_order_schedule WHERE prescription_id = ? AND pid = ? AND DATE(scheduled_time) = ? LIMIT 1",
                [$rxId, $ptId, $today]
            );
            if ($exists) {
                continue;
            }

            $text = strtoupper(trim((string)($rx['drug'] . ' ' . $rx['dosage'] . ' ' . $rx['note'])));
            $intId = (int)($rx['interval'] ?? 0);
            $times = ['09:00:00'];
            $isPrn = strpos($text, 'PRN') !== false ? 1 : 0;
            if ($intId === 2 || $intId === 8 || strpos($text, 'Q8H') !== false || strpos($text, 'Q.8H') !== false || strpos($text, 'TID') !== false) {
                $times = ['06:00:00', '14:00:00', '22:00:00'];
            } elseif ($intId === 1 || strpos($text, 'Q12H') !== false || strpos($text, 'BID') !== false) {
                $times = ['08:00:00', '20:00:00'];
            } elseif ($intId === 3 || $intId === 7 || strpos($text, 'Q6H') !== false || strpos($text, 'Q.6H') !== false || strpos($text, 'QID') !== false) {
                $times = ['06:00:00', '12:00:00', '18:00:00', '23:59:00'];
            }

            $route = strtoupper(trim((string)($rx['route'] ?? '')));
            if ($route === '' || is_numeric($route)) {
                $route = preg_match('/\bIV\b/', $text) ? 'IV' : (preg_match('/\b(SC|SUBQ|SUBCUT)\b/', $text) ? 'SC' : (preg_match('/\bIM\b/', $text) ? 'IM' : 'PO'));
            }
            $highRisk = self::isHighRiskDrug((string)$rx['drug']) ? 1 : 0;
            $dose = trim((string)$rx['dosage']) ?: '1 dose';

            foreach ($times as $t) {
                sqlStatement(
                    "INSERT INTO hms_med_order_schedule
                     (prescription_id, pid, encounter_id, drug_name, scheduled_time, dose_amount, route, is_high_risk, is_prn, status)
                     VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, 'SCHEDULED')",
                    [$rxId, $ptId, (int)($rx['encounter'] ?? 0), $rx['drug'], "{$today} {$t}", $dose, $route, $highRisk, $isPrn]
                );
                $created++;
            }
        }
        return ['success' => true, 'slots_created' => $created];
    }

    public static function administerMedication(array $data, int $userId): array
    {
        $scheduleId = !empty($data['schedule_id']) ? (int)$data['schedule_id'] : null;
        $pid = (int)($data['pid'] ?? 0);
        $encounterId = (int)($data['encounter_id'] ?? 0);
        $drugName = trim((string)($data['drug_name'] ?? ''));
        $doseGiven = trim((string)($data['dose_given'] ?? '1 dose'));
        $route = strtoupper(trim((string)($data['route'] ?? 'PO')));
        $action = $data['admin_action'] ?? 'GIVEN';
        $barcodeVerified = !empty($data['barcode_verified']) ? 1 : 0;
        $site = trim((string)($data['administration_site'] ?? ''));
        $holdReason = trim((string)($data['hold_or_omission_reason'] ?? ''));
        $lateReason = trim((string)($data['late_entry_reason'] ?? ''));
        $preObs = trim((string)($data['pre_dose_observation'] ?? ''));
        $isHighRisk = !empty($data['is_high_risk']) ? 1 : 0;
        $secondaryNurseId = (int)($data['secondary_nurse_id'] ?? 0);

        if ($scheduleId) {
            $slot = sqlQuery("SELECT * FROM hms_med_order_schedule WHERE schedule_id = ? LIMIT 1", [$scheduleId]);
            if (!$slot) {
                return ['success' => false, 'error' => 'Scheduled slot not found.'];
            }
            if ($slot['status'] === 'GIVEN') {
                return ['success' => false, 'error' => 'Duplicate administration blocked: this scheduled dose has already been GIVEN.'];
            }
            $pid = (int)$slot['pid'];
            $encounterId = $encounterId ?: (int)$slot['encounter_id'];
            $drugName = $drugName ?: (string)$slot['drug_name'];
            $doseGiven = $doseGiven ?: (string)$slot['dose_amount'];
            $route = $route ?: (string)$slot['route'];
            $isHighRisk = max($isHighRisk, (int)$slot['is_high_risk']);
        }

        if ($pid <= 0 || $drugName === '') {
            return ['success' => false, 'error' => 'Patient and Medication Name are required.'];
        }
        if ($encounterId <= 0) {
            $encRow = sqlQuery("SELECT encounter FROM form_encounter WHERE pid = ? ORDER BY date DESC LIMIT 1", [$pid]);
            $encounterId = (int)($encRow['encounter'] ?? 0);
        }
        if (in_array($action, ['REFUSED', 'HELD', 'OMITTED'], true) && $holdReason === '') {
            return ['success' => false, 'error' => "A reason is mandatory when marking a dose as {$action}."];
        }
        if ($isHighRisk && $action === 'GIVEN') {
            if ($secondaryNurseId <= 0 || $secondaryNurseId === $userId) {
                return ['success' => false, 'error' => 'High-risk / Chemotherapy dose requires an independent SECOND nurse/clinician sign-off (different from administering nurse).'];
            }
        }

        $adminId = self::generateUuid();
        sqlStatement("START TRANSACTION");
        try {
            sqlStatement(
                "INSERT INTO hms_administration
                 (admin_id, schedule_id, pid, encounter_id, drug_name, dose_given, route, admin_action, actual_time, administered_by, barcode_verified, administration_site, hold_or_omission_reason, late_entry_reason, pre_dose_observation)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, NOW(), ?, ?, ?, ?, ?, ?)",
                [$adminId, $scheduleId, $pid, $encounterId, $drugName, $doseGiven, $route, $action, $userId, $barcodeVerified, $site ?: null, $holdReason ?: null, $lateReason ?: null, $preObs ?: null]
            );

            if ($scheduleId) {
                $schedStatus = $action === 'SELF_ADMINISTERED' ? 'GIVEN' : $action;
                sqlStatement("UPDATE hms_med_order_schedule SET status = ? WHERE schedule_id = ?", [$schedStatus, $scheduleId]);
            }

            if ($isHighRisk && $action === 'GIVEN') {
                sqlStatement(
                    "INSERT INTO hms_double_check (admin_id, primary_nurse_id, secondary_nurse_id, pump_rate_verified, dosage_calculation_verified, signed_at)
                     VALUES (?, ?, ?, 1, 1, NOW())",
                    [$adminId, $userId, $secondaryNurseId]
                );
            }

            sqlStatement("COMMIT");
        } catch (\Throwable $e) {
            sqlStatement("ROLLBACK");
            return ['success' => false, 'error' => $e->getMessage()];
        }

        if (self::tableExists('hms_event')) {
            sqlStatement(
                "INSERT INTO hms_event (event_type, pid, encounter, facility_id, actor_id, effective_time, recorded_time, payload, status)
                 VALUES ('MED_ADMINISTERED', ?, ?, 1, ?, NOW(), NOW(), ?, 'published')",
                [$pid, $encounterId, $userId, json_encode(['admin_id' => $adminId, 'drug' => $drugName, 'action' => $action])]
            );
        }

        return ['success' => true, 'admin_id' => $adminId];
    }

    public static function calculateAndSaveBsa(int $pid, float $weightKg, float $heightCm, int $userId): array
    {
        if ($pid <= 0 || $weightKg <= 0 || $heightCm <= 0) {
            return ['success' => false, 'error' => 'Patient, Weight (kg), and Height (cm) must be positive values.'];
        }
        $bsa = round(sqrt(($heightCm * $weightKg) / 3600.0), 2);
        sqlStatement(
            "INSERT INTO hms_bsa_calc (pid, weight_kg, height_cm, calculated_bsa, calculated_by, calculated_at)
             VALUES (?, ?, ?, ?, ?, NOW())",
            [$pid, $weightKg, $heightCm, $bsa, $userId]
        );
        return ['success' => true, 'bsa' => $bsa];
    }

    public static function saveReconciliation(array $data, int $userId): array
    {
        $pid = (int)($data['pid'] ?? 0);
        $summary = trim((string)($data['decision_summary'] ?? ''));
        if ($pid <= 0 || $summary === '') {
            return ['success' => false, 'error' => 'Patient and Decision Summary are required.'];
        }
        $encId = (int)($data['encounter_id'] ?? 0);
        if ($encId <= 0) {
            $encRow = sqlQuery("SELECT encounter FROM form_encounter WHERE pid = ? ORDER BY date DESC LIMIT 1", [$pid]);
            $encId = (int)($encRow['encounter'] ?? 0);
        }
        sqlStatement(
            "INSERT INTO hms_med_reconciliation (pid, encounter_id, stage, med_source, discrepancies_found, decision_summary, reviewed_by, reviewed_at)
             VALUES (?, ?, ?, ?, ?, ?, ?, NOW())",
            [
                $pid,
                $encId ?: null,
                $data['stage'] ?? 'ADMISSION',
                trim((string)($data['med_source'] ?? 'Patient / Pharmacy')),
                trim((string)($data['discrepancies_found'] ?? 'None')),
                $summary,
                $userId,
            ]
        );
        return ['success' => true];
    }

    public static function getScheduleGrid(int $pid = 0): array
    {
        $sql = "SELECT s.*, CONCAT(pd.fname, ' ', pd.lname) AS patient_name, pd.pubpid AS mrn
                FROM hms_med_order_schedule s
                LEFT JOIN patient_data pd ON pd.pid = s.pid";
        $params = [];
        if ($pid > 0) {
            $sql .= " WHERE s.pid = ?";
            $params[] = $pid;
        }
        $sql .= " ORDER BY FIELD(s.status, 'SCHEDULED', 'DELAYED', 'HELD', 'OMITTED', 'REFUSED', 'GIVEN'), s.scheduled_time ASC LIMIT 100";
        $res = sqlStatement($sql, $params);
        $rows = [];
        while ($r = sqlFetchArray($res)) {
            $rows[] = $r;
        }
        return $rows;
    }

    public static function getAdministrations(int $pid = 0): array
    {
        $sql = "SELECT a.*, CONCAT(pd.fname, ' ', pd.lname) AS patient_name, pd.pubpid AS mrn,
                       u.username AS nurse_username, dc.secondary_nurse_id, su.username AS witness_username
                FROM hms_administration a
                LEFT JOIN patient_data pd ON pd.pid = a.pid
                LEFT JOIN users u ON u.id = a.administered_by
                LEFT JOIN hms_double_check dc ON dc.admin_id = a.admin_id
                LEFT JOIN users su ON su.id = dc.secondary_nurse_id";
        $params = [];
        if ($pid > 0) {
            $sql .= " WHERE a.pid = ?";
            $params[] = $pid;
        }
        $sql .= " ORDER BY a.actual_time DESC LIMIT 100";
        $res = sqlStatement($sql, $params);
        $rows = [];
        while ($r = sqlFetchArray($res)) {
            $rows[] = $r;
        }
        return $rows;
    }

    public static function getBsaHistory(int $pid = 0): array
    {
        $sql = "SELECT b.*, CONCAT(pd.fname, ' ', pd.lname) AS patient_name
                FROM hms_bsa_calc b
                LEFT JOIN patient_data pd ON pd.pid = b.pid";
        $params = [];
        if ($pid > 0) {
            $sql .= " WHERE b.pid = ?";
            $params[] = $pid;
        }
        $sql .= " ORDER BY b.calculated_at DESC LIMIT 30";
        $res = sqlStatement($sql, $params);
        $rows = [];
        while ($r = sqlFetchArray($res)) {
            $rows[] = $r;
        }
        return $rows;
    }

    public static function getReconciliations(int $pid = 0): array
    {
        $sql = "SELECT r.*, CONCAT(pd.fname, ' ', pd.lname) AS patient_name, u.username AS reviewer_username
                FROM hms_med_reconciliation r
                LEFT JOIN patient_data pd ON pd.pid = r.pid
                LEFT JOIN users u ON u.id = r.reviewed_by";
        $params = [];
        if ($pid > 0) {
            $sql .= " WHERE r.pid = ?";
            $params[] = $pid;
        }
        $sql .= " ORDER BY r.reviewed_at DESC LIMIT 30";
        $res = sqlStatement($sql, $params);
        $rows = [];
        while ($r = sqlFetchArray($res)) {
            $rows[] = $r;
        }
        return $rows;
    }

    public static function getEmarReports(): array
    {
        $byAction = [];
        $res = sqlStatement("SELECT admin_action, COUNT(*) AS cnt FROM hms_administration GROUP BY admin_action");
        while ($r = sqlFetchArray($res)) {
            $byAction[$r['admin_action']] = (int)$r['cnt'];
        }
        $dcCount = (int)(sqlQuery("SELECT COUNT(*) AS c FROM hms_double_check")['c'] ?? 0);
        $reconCount = (int)(sqlQuery("SELECT COUNT(*) AS c FROM hms_med_reconciliation")['c'] ?? 0);
        $barcodeCount = (int)(sqlQuery("SELECT COUNT(*) AS c FROM hms_administration WHERE barcode_verified = 1")['c'] ?? 0);
        return [
            'by_action' => $byAction,
            'double_checks' => $dcCount,
            'reconciliations' => $reconCount,
            'barcode_verified' => $barcodeCount,
        ];
    }

    public static function getPatients(): array
    {
        $res = sqlStatement("SELECT pid, pubpid, fname, lname FROM patient_data ORDER BY pid DESC LIMIT 100");
        $rows = [];
        while ($r = sqlFetchArray($res)) {
            $rows[] = $r;
        }
        return $rows;
    }

    public static function getClinicians(): array
    {
        $res = sqlStatement("SELECT id, username, fname, lname FROM users WHERE active = 1 AND username <> '' ORDER BY username ASC LIMIT 100");
        $rows = [];
        while ($r = sqlFetchArray($res)) {
            $rows[] = $r;
        }
        return $rows;
    }
}
