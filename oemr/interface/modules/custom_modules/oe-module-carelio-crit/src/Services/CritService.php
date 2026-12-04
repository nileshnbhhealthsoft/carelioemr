<?php

namespace OpenEMR\Modules\CarelioCrit\Services;

class CritService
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

    private static function getUnitsForParam(string $param): string
    {
        $map = [
            'HEART_RATE' => 'bpm',
            'MAP' => 'mmHg',
            'SPO2' => '%',
            'RESP_RATE' => '/min',
            'TEMP_C' => 'C',
            'PEEP' => 'cmH2O',
            'FIO2' => '%',
            'TIDAL_VOL_ML' => 'mL',
            'NOREPINEPHRINE_RATE' => 'mcg/kg/min',
            'GCS' => 'points',
            'URINE_OUTPUT_ML' => 'mL/hr',
        ];
        return $map[$param] ?? '';
    }

    public static function recordFlowsheetEntry(array $data, int $userId): array
    {
        $pid = (int)($data['pid'] ?? 0);
        $param = strtoupper(trim((string)($data['parameter_name'] ?? '')));
        $val = trim((string)($data['parameter_value'] ?? ''));
        $recTime = trim((string)($data['recorded_time'] ?? '')) ?: date('Y-m-d H:i:s');
        $recTime = str_replace('T', ' ', $recTime);
        if (strlen($recTime) === 16) {
            $recTime .= ':00';
        }
        if ($pid <= 0 || $param === '' || $val === '') {
            return ['success' => false, 'error' => 'Patient, Parameter, and Value are required.'];
        }
        $encId = (int)($data['encounter_id'] ?? 0);
        if ($encId <= 0) {
            $encRow = sqlQuery("SELECT encounter FROM form_encounter WHERE pid = ? ORDER BY date DESC LIMIT 1", [$pid]);
            $encId = (int)($encRow['encounter'] ?? 0);
        }
        $units = trim((string)($data['units'] ?? '')) ?: self::getUnitsForParam($param);

        sqlStatement(
            "INSERT INTO hms_flowsheet_row
             (pid, encounter_id, recorded_time, entry_time, parameter_name, parameter_value, units, data_source, is_validated, entered_by)
             VALUES (?, ?, ?, NOW(), ?, ?, ?, 'MANUAL_ENTRY', 1, ?)",
            [$pid, $encId, $recTime, $param, $val, $units, $userId]
        );
        return ['success' => true, 'row_id' => (int)sqlGetLastInsertId()];
    }

    public static function assignDevice(int $bedId, string $deviceType, string $identifier, int $userId): array
    {
        $identifier = trim($identifier);
        if ($bedId <= 0 || $identifier === '') {
            return ['success' => false, 'error' => 'Bed and Device Identifier (IP/Serial) are required.'];
        }
        sqlStatement(
            "INSERT INTO hms_device_assignment (bed_id, device_type, device_identifier, assigned_from, assigned_by)
             VALUES (?, ?, ?, NOW(), ?)",
            [$bedId, $deviceType, $identifier, $userId]
        );
        return ['success' => true, 'assignment_id' => (int)sqlGetLastInsertId()];
    }

    public static function unassignDevice(int $assignmentId): array
    {
        sqlStatement("UPDATE hms_device_assignment SET assigned_to = NOW() WHERE assignment_id = ?", [$assignmentId]);
        return ['success' => true];
    }

    public static function ingestDeviceReading(int $assignmentId, int $pid, array $metrics): array
    {
        if ($assignmentId <= 0 || empty($metrics)) {
            return ['success' => false, 'error' => 'Device assignment and metrics are required.'];
        }
        $encId = 0;
        if ($pid > 0) {
            $encRow = sqlQuery("SELECT encounter FROM form_encounter WHERE pid = ? ORDER BY date DESC LIMIT 1", [$pid]);
            $encId = (int)($encRow['encounter'] ?? 0);
        }
        sqlStatement(
            "INSERT INTO hms_device_reading (assignment_id, pid, encounter_id, raw_data, is_validated, received_at)
             VALUES (?, ?, ?, ?, 0, NOW())",
            [$assignmentId, $pid, $encId, json_encode($metrics)]
        );
        return ['success' => true, 'reading_id' => (int)sqlGetLastInsertId()];
    }

    public static function validateDeviceReading(int $readingId, int $userId): array
    {
        $rd = sqlQuery("SELECT * FROM hms_device_reading WHERE reading_id = ? LIMIT 1", [$readingId]);
        if (!$rd) {
            return ['success' => false, 'error' => 'Device reading not found.'];
        }
        if ((int)$rd['is_validated'] === 1) {
            return ['success' => false, 'error' => 'Reading already validated.'];
        }
        $pid = (int)$rd['pid'];
        $encId = (int)$rd['encounter_id'];
        if ($pid <= 0) {
            return ['success' => false, 'error' => 'Reading has no patient linked.'];
        }
        $metrics = json_decode((string)$rd['raw_data'], true) ?: [];
        $recTime = $rd['received_at'];

        foreach ($metrics as $param => $val) {
            $paramUpper = strtoupper((string)$param);
            // Acceptance Test #1: Device reading NEVER overwrites an existing MANUAL_ENTRY at the same timestamp/parameter
            $manualExists = sqlQuery(
                "SELECT row_id FROM hms_flowsheet_row
                 WHERE pid = ? AND parameter_name = ? AND recorded_time = ? AND data_source = 'MANUAL_ENTRY' LIMIT 1",
                [$pid, $paramUpper, $recTime]
            );
            if ($manualExists) {
                continue;
            }
            sqlStatement(
                "INSERT INTO hms_flowsheet_row
                 (pid, encounter_id, recorded_time, entry_time, parameter_name, parameter_value, units, data_source, is_validated, entered_by)
                 VALUES (?, ?, ?, NOW(), ?, ?, ?, 'DEVICE_FEED', 1, ?)",
                [$pid, $encId, $recTime, $paramUpper, (string)$val, self::getUnitsForParam($paramUpper), $userId]
            );
        }

        sqlStatement(
            "UPDATE hms_device_reading SET is_validated = 1, validated_by = ?, validated_at = NOW() WHERE reading_id = ?",
            [$userId, $readingId]
        );
        return ['success' => true];
    }

    public static function saveFluidBalance(array $data, int $userId): array
    {
        $pid = (int)($data['pid'] ?? 0);
        if ($pid <= 0) {
            return ['success' => false, 'error' => 'Patient is required.'];
        }
        $encId = (int)($data['encounter_id'] ?? 0);
        if ($encId <= 0) {
            $encRow = sqlQuery("SELECT encounter FROM form_encounter WHERE pid = ? ORDER BY date DESC LIMIT 1", [$pid]);
            $encId = (int)($encRow['encounter'] ?? 0);
        }
        $iv = max(0, (int)($data['iv_intake_ml'] ?? 0));
        $blood = max(0, (int)($data['blood_intake_ml'] ?? 0));
        $enteral = max(0, (int)($data['enteral_intake_ml'] ?? 0));
        $totalIn = $iv + $blood + $enteral;

        $urine = max(0, (int)($data['urine_output_ml'] ?? 0));
        $drain = max(0, (int)($data['drain_output_ml'] ?? 0));
        $aspirate = max(0, (int)($data['aspirate_output_ml'] ?? 0));
        $totalOut = $urine + $drain + $aspirate;
        $net = $totalIn - $totalOut;

        $shiftStart = str_replace('T', ' ', trim((string)($data['shift_start'] ?? date('Y-m-d 06:00:00'))));
        $shiftEnd = str_replace('T', ' ', trim((string)($data['shift_end'] ?? date('Y-m-d 18:00:00'))));
        if (strlen($shiftStart) === 16) {
            $shiftStart .= ':00';
        }
        if (strlen($shiftEnd) === 16) {
            $shiftEnd .= ':00';
        }

        sqlStatement(
            "INSERT INTO hms_fluid_balance
             (pid, encounter_id, shift_start, shift_end, iv_intake_ml, blood_intake_ml, enteral_intake_ml, total_intake_ml, urine_output_ml, drain_output_ml, aspirate_output_ml, total_output_ml, net_balance_ml, recorded_by, recorded_at)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW())",
            [$pid, $encId, $shiftStart, $shiftEnd, $iv, $blood, $enteral, $totalIn, $urine, $drain, $aspirate, $totalOut, $net, $userId]
        );
        return ['success' => true, 'net_balance_ml' => $net];
    }

    public static function saveSeverityScore(array $data, int $userId): array
    {
        $pid = (int)($data['pid'] ?? 0);
        $type = $data['score_type'] ?? 'SOFA';
        $val = max(0, (int)($data['score_value'] ?? 0));
        if ($pid <= 0) {
            return ['success' => false, 'error' => 'Patient is required.'];
        }
        $encId = (int)($data['encounter_id'] ?? 0);
        if ($encId <= 0) {
            $encRow = sqlQuery("SELECT encounter FROM form_encounter WHERE pid = ? ORDER BY date DESC LIMIT 1", [$pid]);
            $encId = (int)($encRow['encounter'] ?? 0);
        }
        sqlStatement(
            "INSERT INTO hms_severity_score (pid, encounter_id, score_type, score_value, details_json, calculated_by, calculated_at)
             VALUES (?, ?, ?, ?, ?, ?, NOW())",
            [$pid, $encId, $type, $val, json_encode(['notes' => trim((string)($data['notes'] ?? ''))]), $userId]
        );
        return ['success' => true];
    }

    public static function getFlowsheetRows(int $pid = 0): array
    {
        $sql = "SELECT f.*, CONCAT(pd.fname, ' ', pd.lname) AS patient_name, u.username
                FROM hms_flowsheet_row f
                LEFT JOIN patient_data pd ON pd.pid = f.pid
                LEFT JOIN users u ON u.id = f.entered_by";
        $params = [];
        if ($pid > 0) {
            $sql .= " WHERE f.pid = ?";
            $params[] = $pid;
        }
        $sql .= " ORDER BY f.recorded_time DESC, f.row_id DESC LIMIT 120";
        $res = sqlStatement($sql, $params);
        $rows = [];
        while ($r = sqlFetchArray($res)) {
            $rows[] = $r;
        }
        return $rows;
    }

    public static function getDeviceAssignments(): array
    {
        $hasBeds = self::tableExists('hms_bed');
        $sql = $hasBeds
            ? "SELECT da.*, b.bed_label FROM hms_device_assignment da LEFT JOIN hms_bed b ON b.bed_id = da.bed_id ORDER BY da.assignment_id DESC LIMIT 50"
            : "SELECT da.*, CONCAT('Bed #', da.bed_id) AS bed_label FROM hms_device_assignment da ORDER BY da.assignment_id DESC LIMIT 50";
        $res = sqlStatement($sql);
        $rows = [];
        while ($r = sqlFetchArray($res)) {
            $rows[] = $r;
        }
        return $rows;
    }

    public static function getDeviceReadings(): array
    {
        $res = sqlStatement(
            "SELECT dr.*, da.device_type, da.device_identifier, CONCAT(pd.fname, ' ', pd.lname) AS patient_name
             FROM hms_device_reading dr
             JOIN hms_device_assignment da ON da.assignment_id = dr.assignment_id
             LEFT JOIN patient_data pd ON pd.pid = dr.pid
             ORDER BY dr.reading_id DESC LIMIT 50"
        );
        $rows = [];
        while ($r = sqlFetchArray($res)) {
            $rows[] = $r;
        }
        return $rows;
    }

    public static function getFluidBalances(int $pid = 0): array
    {
        $sql = "SELECT fb.*, CONCAT(pd.fname, ' ', pd.lname) AS patient_name
                FROM hms_fluid_balance fb
                LEFT JOIN patient_data pd ON pd.pid = fb.pid";
        $params = [];
        if ($pid > 0) {
            $sql .= " WHERE fb.pid = ?";
            $params[] = $pid;
        }
        $sql .= " ORDER BY fb.shift_start DESC, fb.balance_id DESC LIMIT 50";
        $res = sqlStatement($sql, $params);
        $rows = [];
        while ($r = sqlFetchArray($res)) {
            $rows[] = $r;
        }
        return $rows;
    }

    public static function getSeverityScores(int $pid = 0): array
    {
        $sql = "SELECT s.*, CONCAT(pd.fname, ' ', pd.lname) AS patient_name
                FROM hms_severity_score s
                LEFT JOIN patient_data pd ON pd.pid = s.pid";
        $params = [];
        if ($pid > 0) {
            $sql .= " WHERE s.pid = ?";
            $params[] = $pid;
        }
        $sql .= " ORDER BY s.calculated_at DESC LIMIT 50";
        $res = sqlStatement($sql, $params);
        $rows = [];
        while ($r = sqlFetchArray($res)) {
            $rows[] = $r;
        }
        return $rows;
    }

    public static function getBeds(): array
    {
        if (!self::tableExists('hms_bed')) {
            return [['bed_id' => 1, 'bed_label' => 'ICU-Bed-01'], ['bed_id' => 2, 'bed_label' => 'ICU-Bed-02']];
        }
        $res = sqlStatement("SELECT bed_id, bed_label FROM hms_bed ORDER BY bed_label ASC");
        $rows = [];
        while ($r = sqlFetchArray($res)) {
            $rows[] = $r;
        }
        return $rows ?: [['bed_id' => 1, 'bed_label' => 'ICU-Bed-01']];
    }

    public static function getCritReports(): array
    {
        $deviceDays = (int)(sqlQuery("SELECT COALESCE(SUM(GREATEST(DATEDIFF(COALESCE(assigned_to, NOW()), assigned_from), 1)), 0) AS d FROM hms_device_assignment")['d'] ?? 0);
        $pendingVal = (int)(sqlQuery("SELECT COUNT(*) AS c FROM hms_device_reading WHERE is_validated = 0")['c'] ?? 0);
        $totalFlow = (int)(sqlQuery("SELECT COUNT(*) AS c FROM hms_flowsheet_row")['c'] ?? 0);
        $scoresCount = (int)(sqlQuery("SELECT COUNT(*) AS c FROM hms_severity_score")['c'] ?? 0);
        return [
            'device_days' => $deviceDays,
            'pending_validations' => $pendingVal,
            'flowsheet_entries' => $totalFlow,
            'severity_scores' => $scoresCount,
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
}
