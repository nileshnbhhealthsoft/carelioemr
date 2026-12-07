<?php

namespace OpenEMR\Modules\CarelioOr\Services;

class OrService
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
        // Ensure at least today's default theatre list exists
        $today = date('Y-m-d');
        $exists = sqlQuery("SELECT list_id FROM hms_theatre_list WHERE theatre_date = ? LIMIT 1", [$today]);
        if (!$exists) {
            sqlStatement(
                "INSERT INTO hms_theatre_list (theatre_id, theatre_name, theatre_date, created_by) VALUES (0, 'Main OR-1', ?, 1)",
                [$today]
            );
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

    public static function getTheatres(): array
    {
        $theatres = [];
        if (self::tableExists('hms_resource')) {
            $res = sqlStatement("SELECT id, resource_name FROM hms_resource WHERE resource_type = 'THEATRE' ORDER BY resource_name ASC");
            while ($r = sqlFetchArray($res)) {
                $theatres[] = ['id' => (int)$r['id'], 'name' => $r['resource_name']];
            }
        }
        if (empty($theatres)) {
            $theatres = [
                ['id' => 1, 'name' => 'Main OR-1'],
                ['id' => 2, 'name' => 'Main OR-2'],
                ['id' => 3, 'name' => 'Day Surgery Theatre'],
            ];
        }
        return $theatres;
    }

    public static function createTheatreList(int $theatreId, string $theatreName, string $date, int $userId): array
    {
        if ($date === '') {
            $date = date('Y-m-d');
        }
        sqlStatement(
            "INSERT INTO hms_theatre_list (theatre_id, theatre_name, theatre_date, created_by) VALUES (?, ?, ?, ?)",
            [$theatreId, trim($theatreName) ?: 'Main OR-1', $date, $userId]
        );
        return ['success' => true, 'list_id' => (int)sqlGetLastInsertId()];
    }

    public static function scheduleCase(array $data, int $userId): array
    {
        $listId = (int)($data['list_id'] ?? 0);
        $pid = (int)($data['pid'] ?? 0);
        $procedure = trim((string)($data['planned_procedure'] ?? ''));
        if ($listId <= 0 || $pid <= 0 || $procedure === '') {
            return ['success' => false, 'error' => 'Theatre List, Patient, and Planned Procedure are required.'];
        }
        $encId = (int)($data['encounter_id'] ?? 0);
        if ($encId <= 0) {
            $encRow = sqlQuery("SELECT encounter FROM form_encounter WHERE pid = ? ORDER BY date DESC LIMIT 1", [$pid]);
            $encId = (int)($encRow['encounter'] ?? 0);
        }

        sqlStatement(
            "INSERT INTO hms_theatre_case
             (list_id, pid, encounter_id, primary_surgeon_id, anesthetist_id, planned_procedure, snomed_code, priority, status, is_return_to_theatre)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, 'SCHEDULED', ?)",
            [
                $listId,
                $pid,
                $encId,
                (int)($data['primary_surgeon_id'] ?? $userId),
                !empty($data['anesthetist_id']) ? (int)$data['anesthetist_id'] : null,
                $procedure,
                trim((string)($data['snomed_code'] ?? '')),
                $data['priority'] ?? 'ELECTIVE',
                !empty($data['is_return_to_theatre']) ? 1 : 0,
            ]
        );
        $caseId = (int)sqlGetLastInsertId();
        sqlStatement("INSERT INTO hms_who_checklist (case_id, verified_by) VALUES (?, ?)", [$caseId, $userId]);
        return ['success' => true, 'case_id' => $caseId];
    }

    public static function stampTimestamp(int $caseId, string $step, int $userId): array
    {
        $case = sqlQuery("SELECT * FROM hms_theatre_case WHERE case_id = ? LIMIT 1", [$caseId]);
        if (!$case) {
            return ['success' => false, 'error' => 'Theatre case not found.'];
        }
        $who = sqlQuery("SELECT * FROM hms_who_checklist WHERE case_id = ? LIMIT 1", [$caseId]);

        if ($step === 'time_patient_in_room') {
            sqlStatement("UPDATE hms_theatre_case SET time_patient_in_room = NOW(), status = 'IN_ROOM' WHERE case_id = ?", [$caseId]);
            // Log ADT temporary absence if patient occupies a ward bed (without releasing the bed)
            if (self::tableExists('hms_movement_event')) {
                $mv = sqlQuery("SELECT movement_id, target_bed_id, encounter_id FROM hms_movement_event WHERE pid = ? AND is_active_occupancy = 1 LIMIT 1", [(int)$case['pid']]);
                if ($mv) {
                    sqlStatement(
                        "INSERT INTO hms_movement_event (pid, encounter_id, movement_type, source_bed_id, target_bed_id, effective_time, recorded_time, authorized_by, transfer_reason, is_active_occupancy)
                         VALUES (?, ?, 'PROCEDURE_TEMPORARY_ABSENCE', ?, ?, NOW(), NOW(), ?, 'In Operating Theatre', 0)",
                        [(int)$case['pid'], (int)$mv['encounter_id'], (int)$mv['target_bed_id'], (int)$mv['target_bed_id'], $userId]
                    );
                }
            }
        } elseif ($step === 'time_anesthesia_start') {
            sqlStatement("UPDATE hms_theatre_case SET time_anesthesia_start = NOW(), status = 'IN_ROOM' WHERE case_id = ?", [$caseId]);
        } elseif ($step === 'time_incision') {
            if (empty($who['phase_1_signin_completed']) || empty($who['phase_2_timeout_completed'])) {
                return ['success' => false, 'error' => 'WHO Surgical Safety Checklist Gate: Phase 1 (Sign-In) and Phase 2 (Time-Out) must be completed before Incision.'];
            }
            sqlStatement("UPDATE hms_theatre_case SET time_incision = NOW(), status = 'IN_SURGERY' WHERE case_id = ?", [$caseId]);
        } elseif ($step === 'time_closure') {
            sqlStatement("UPDATE hms_theatre_case SET time_closure = NOW() WHERE case_id = ?", [$caseId]);
        } elseif ($step === 'time_patient_to_pacu') {
            sqlStatement("UPDATE hms_theatre_case SET time_patient_to_pacu = NOW(), status = 'IN_PACU' WHERE case_id = ?", [$caseId]);
        } else {
            return ['success' => false, 'error' => 'Unknown timestamp step.'];
        }
        return ['success' => true];
    }

    public static function updateWhoPhase(int $caseId, int $phase, int $userId): array
    {
        $exists = sqlQuery("SELECT checklist_id FROM hms_who_checklist WHERE case_id = ? LIMIT 1", [$caseId]);
        if (!$exists) {
            sqlStatement("INSERT INTO hms_who_checklist (case_id, verified_by) VALUES (?, ?)", [$caseId, $userId]);
        }
        if ($phase === 1) {
            sqlStatement("UPDATE hms_who_checklist SET phase_1_signin_completed = 1, signin_timestamp = NOW(), verified_by = ? WHERE case_id = ?", [$userId, $caseId]);
        } elseif ($phase === 2) {
            sqlStatement("UPDATE hms_who_checklist SET phase_2_timeout_completed = 1, timeout_timestamp = NOW(), verified_by = ? WHERE case_id = ?", [$userId, $caseId]);
        } elseif ($phase === 3) {
            sqlStatement("UPDATE hms_who_checklist SET phase_3_signout_completed = 1, signout_timestamp = NOW(), verified_by = ? WHERE case_id = ?", [$userId, $caseId]);
        }
        return ['success' => true];
    }

    public static function saveOperativeNote(int $caseId, string $note, int $userId): array
    {
        $note = trim($note);
        if ($note === '') {
            return ['success' => false, 'error' => 'Operative note cannot be empty.'];
        }
        $who = sqlQuery("SELECT * FROM hms_who_checklist WHERE case_id = ? LIMIT 1", [$caseId]);
        if (!$who || !$who['phase_1_signin_completed'] || !$who['phase_2_timeout_completed'] || !$who['phase_3_signout_completed']) {
            return ['success' => false, 'error' => 'Blocked by WHO Surgical Safety Checklist: All 3 phases (Sign-In, Time-Out, Sign-Out) must be certified before saving the Operative Note.'];
        }
        sqlStatement("UPDATE hms_theatre_case SET operative_note = ?, status = 'COMPLETED' WHERE case_id = ?", [$note, $caseId]);
        $case = sqlQuery("SELECT pid, encounter_id FROM hms_theatre_case WHERE case_id = ? LIMIT 1", [$caseId]);
        if ($case && self::tableExists('hms_event')) {
            sqlStatement(
                "INSERT INTO hms_event (event_type, pid, encounter, facility_id, actor_id, effective_time, recorded_time, payload, status)
                 VALUES ('OR_CASE_COMPLETED', ?, ?, 1, ?, NOW(), NOW(), ?, 'published')",
                [(int)$case['pid'], (int)$case['encounter_id'], $userId, json_encode(['case_id' => $caseId])]
            );
        }
        return ['success' => true];
    }

    public static function saveAnesthesiaRecord(array $data, int $userId): array
    {
        $caseId = (int)($data['case_id'] ?? 0);
        if ($caseId <= 0) {
            return ['success' => false, 'error' => 'Case is required.'];
        }
        sqlStatement(
            "INSERT INTO hms_anesthesia_record (case_id, anesthesia_type, airway_type, asa_grade, estimated_blood_loss_ml, iv_fluids_ml, notes, recorded_by, recorded_at)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, NOW())
             ON DUPLICATE KEY UPDATE
               anesthesia_type = VALUES(anesthesia_type),
               airway_type = VALUES(airway_type),
               asa_grade = VALUES(asa_grade),
               estimated_blood_loss_ml = VALUES(estimated_blood_loss_ml),
               iv_fluids_ml = VALUES(iv_fluids_ml),
               notes = VALUES(notes),
               recorded_by = VALUES(recorded_by),
               recorded_at = NOW()",
            [
                $caseId,
                $data['anesthesia_type'] ?? 'GENERAL',
                $data['airway_type'] ?? 'ETT',
                $data['asa_grade'] ?? 'II',
                (int)($data['estimated_blood_loss_ml'] ?? 0),
                (int)($data['iv_fluids_ml'] ?? 0),
                trim((string)($data['notes'] ?? '')),
                $userId,
            ]
        );
        return ['success' => true];
    }

    public static function addImplant(array $data, int $userId): array
    {
        $caseId = (int)($data['case_id'] ?? 0);
        $type = trim((string)($data['implant_type'] ?? ''));
        $mfg = trim((string)($data['manufacturer'] ?? ''));
        $lot = trim((string)($data['lot_serial_number'] ?? ''));
        if ($caseId <= 0 || $type === '' || $mfg === '' || $lot === '') {
            return ['success' => false, 'error' => 'Case, Implant Type, Manufacturer, and Lot/Serial Number are required.'];
        }
        $case = sqlQuery("SELECT pid FROM hms_theatre_case WHERE case_id = ? LIMIT 1", [$caseId]);
        if (!$case) {
            return ['success' => false, 'error' => 'Case not found.'];
        }
        sqlStatement(
            "INSERT INTO hms_implant (case_id, pid, implant_type, manufacturer, model_number, lot_serial_number, recorded_by, recorded_at)
             VALUES (?, ?, ?, ?, ?, ?, ?, NOW())",
            [$caseId, (int)$case['pid'], $type, $mfg, trim((string)($data['model_number'] ?? '')), $lot, $userId]
        );
        return ['success' => true];
    }

    public static function saveRecoveryScore(array $data, int $userId): array
    {
        $caseId = (int)($data['case_id'] ?? 0);
        $score = max(0, min(10, (int)($data['aldrete_score'] ?? 8)));
        $met = !empty($data['discharge_criteria_met']) ? 1 : ($score >= 9 ? 1 : 0);
        if ($caseId <= 0) {
            return ['success' => false, 'error' => 'Case is required.'];
        }
        sqlStatement(
            "INSERT INTO hms_recovery_score (case_id, aldrete_score, discharge_criteria_met, pacu_notes, scored_by, scored_at)
             VALUES (?, ?, ?, ?, ?, NOW())",
            [$caseId, $score, $met, trim((string)($data['pacu_notes'] ?? '')), $userId]
        );
        if ($met) {
            sqlStatement("UPDATE hms_theatre_case SET status = 'COMPLETED' WHERE case_id = ? AND status = 'IN_PACU'", [$caseId]);
        }
        return ['success' => true];
    }

    public static function getTheatreLists(): array
    {
        $res = sqlStatement("SELECT * FROM hms_theatre_list ORDER BY theatre_date DESC, list_id DESC LIMIT 30");
        $rows = [];
        while ($r = sqlFetchArray($res)) {
            $rows[] = $r;
        }
        return $rows;
    }

    public static function getCases(int $pid = 0): array
    {
        $sql = "SELECT c.*, tl.theatre_name, tl.theatre_date,
                       CONCAT(pd.fname, ' ', pd.lname) AS patient_name, pd.pubpid AS mrn,
                       u.username AS surgeon_username,
                       w.phase_1_signin_completed, w.phase_2_timeout_completed, w.phase_3_signout_completed,
                       a.anesthesia_type, a.airway_type, a.estimated_blood_loss_ml
                FROM hms_theatre_case c
                JOIN hms_theatre_list tl ON tl.list_id = c.list_id
                LEFT JOIN patient_data pd ON pd.pid = c.pid
                LEFT JOIN users u ON u.id = c.primary_surgeon_id
                LEFT JOIN hms_who_checklist w ON w.case_id = c.case_id
                LEFT JOIN hms_anesthesia_record a ON a.case_id = c.case_id";
        $params = [];
        if ($pid > 0) {
            $sql .= " WHERE c.pid = ?";
            $params[] = $pid;
        }
        $sql .= " ORDER BY c.case_id DESC LIMIT 50";
        $res = sqlStatement($sql, $params);
        $rows = [];
        while ($r = sqlFetchArray($res)) {
            $rows[] = $r;
        }
        return $rows;
    }

    public static function getImplants(string $lotFilter = ''): array
    {
        $sql = "SELECT i.*, CONCAT(pd.fname, ' ', pd.lname) AS patient_name, pd.pubpid AS mrn, c.planned_procedure
                FROM hms_implant i
                LEFT JOIN patient_data pd ON pd.pid = i.pid
                LEFT JOIN hms_theatre_case c ON c.case_id = i.case_id";
        $params = [];
        if (trim($lotFilter) !== '') {
            $sql .= " WHERE i.lot_serial_number LIKE ?";
            $params[] = '%' . trim($lotFilter) . '%';
        }
        $sql .= " ORDER BY i.recorded_at DESC LIMIT 50";
        $res = sqlStatement($sql, $params);
        $rows = [];
        while ($r = sqlFetchArray($res)) {
            $rows[] = $r;
        }
        return $rows;
    }

    public static function getRecoveryScores(): array
    {
        $res = sqlStatement(
            "SELECT r.*, c.planned_procedure, CONCAT(pd.fname, ' ', pd.lname) AS patient_name
             FROM hms_recovery_score r
             JOIN hms_theatre_case c ON c.case_id = r.case_id
             LEFT JOIN patient_data pd ON pd.pid = c.pid
             ORDER BY r.scored_at DESC LIMIT 30"
        );
        $rows = [];
        while ($r = sqlFetchArray($res)) {
            $rows[] = $r;
        }
        return $rows;
    }

    public static function getOrReports(): array
    {
        $total = (int)(sqlQuery("SELECT COUNT(*) AS c FROM hms_theatre_case")['c'] ?? 0);
        $completed = (int)(sqlQuery("SELECT COUNT(*) AS c FROM hms_theatre_case WHERE status = 'COMPLETED'")['c'] ?? 0);
        $returns = (int)(sqlQuery("SELECT COUNT(*) AS c FROM hms_theatre_case WHERE is_return_to_theatre = 1")['c'] ?? 0);
        $implants = (int)(sqlQuery("SELECT COUNT(*) AS c FROM hms_implant")['c'] ?? 0);
        return [
            'total_cases' => $total,
            'completed_cases' => $completed,
            'returns_to_theatre' => $returns,
            'implants_logged' => $implants,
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
