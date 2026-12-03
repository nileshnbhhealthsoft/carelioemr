<?php

namespace OpenEMR\Modules\CarelioAdt\Services;

class AdtService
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
        self::syncBedsFromLocations();
        self::refreshTimersAndExpirations();
    }

    public static function tableExists(string $table): bool
    {
        $row = sqlQuery(
            "SELECT COUNT(*) AS cnt FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = ?",
            [$table]
        );
        return (int)($row['cnt'] ?? 0) > 0;
    }

    public static function syncBedsFromLocations(): void
    {
        if (!self::tableExists('hms_location')) {
            return;
        }
        $locRes = sqlStatement("SELECT id, parent_id, code, name, location_type FROM hms_location");
        $locs = [];
        while ($r = sqlFetchArray($locRes)) {
            $locs[(int)$r['id']] = $r;
        }

        foreach ($locs as $id => $loc) {
            if (strtolower((string)$loc['location_type']) !== 'bed') {
                continue;
            }
            $wardId = null;
            $curr = $loc['parent_id'] ? (int)$loc['parent_id'] : 0;
            $guard = 0;
            while ($curr > 0 && isset($locs[$curr]) && $guard < 10) {
                if (strtolower((string)$locs[$curr]['location_type']) === 'ward') {
                    $wardId = $curr;
                    break;
                }
                $curr = $locs[$curr]['parent_id'] ? (int)$locs[$curr]['parent_id'] : 0;
                $guard++;
            }
            $label = trim((string)$loc['name']) ?: trim((string)$loc['code']);
            $exists = sqlQuery("SELECT bed_id FROM hms_bed WHERE location_id = ? LIMIT 1", [$id]);
            if (!$exists) {
                sqlStatement(
                    "INSERT INTO hms_bed (location_id, ward_location_id, bed_label, current_status, is_staffed)
                     VALUES (?, ?, ?, 'READY', 1)",
                    [$id, $wardId, $label]
                );
            } else {
                sqlStatement(
                    "UPDATE hms_bed SET ward_location_id = COALESCE(?, ward_location_id), bed_label = ? WHERE bed_id = ?",
                    [$wardId, $label, (int)$exists['bed_id']]
                );
            }
        }
    }

    public static function refreshTimersAndExpirations(): void
    {
        // Expire old reservations
        $expRes = sqlStatement("SELECT reservation_id, bed_id FROM hms_bed_reservation WHERE status = 'ACTIVE' AND expires_at < NOW()");
        while ($r = sqlFetchArray($expRes)) {
            sqlStatement("UPDATE hms_bed_reservation SET status = 'EXPIRED' WHERE reservation_id = ?", [(int)$r['reservation_id']]);
            sqlStatement("UPDATE hms_bed SET current_status = 'READY' WHERE bed_id = ? AND current_status = 'RESERVED'", [(int)$r['bed_id']]);
        }

        // Update ED boarding clock durations and escalations
        sqlStatement(
            "UPDATE hms_boarding_clock
             SET total_minutes_boarded = TIMESTAMPDIFF(MINUTE, ed_admission_decision_time, NOW()),
                 escalation_level = CASE
                     WHEN TIMESTAMPDIFF(MINUTE, ed_admission_decision_time, NOW()) >= 480 THEN 'OVER_8_HOURS'
                     WHEN TIMESTAMPDIFF(MINUTE, ed_admission_decision_time, NOW()) >= 240 THEN 'OVER_4_HOURS'
                     ELSE 'NORMAL'
                 END
             WHERE ward_arrival_time IS NULL"
        );
    }

    private static function publishEvent(string $type, int $pid, int $encounterId, array $payload, int $userId): void
    {
        if (!self::tableExists('hms_event')) {
            return;
        }
        sqlStatement(
            "INSERT INTO hms_event (event_type, pid, encounter, facility_id, actor_id, effective_time, recorded_time, payload, status)
             VALUES (?, ?, ?, 1, ?, NOW(), NOW(), ?, 'published')",
            [$type, $pid, $encounterId, $userId, json_encode($payload)]
        );
    }

    private static function recalcBedStatus(int $bedId): void
    {
        $occ = sqlQuery("SELECT movement_id FROM hms_movement_event WHERE active_bed_lock = ? LIMIT 1", [$bedId]);
        if ($occ) {
            sqlStatement("UPDATE hms_bed SET current_status = 'OCCUPIED' WHERE bed_id = ?", [$bedId]);
            return;
        }
        $blocks = [];
        $bRes = sqlStatement("SELECT blocking_reason FROM hms_bed_state WHERE bed_id = ? AND released_at IS NULL", [$bedId]);
        while ($b = sqlFetchArray($bRes)) {
            $blocks[] = $b['blocking_reason'];
        }
        if (in_array('INFECTION_CONTROL', $blocks, true)) {
            $status = 'INFECTION_BLOCKED';
        } elseif (in_array('MAINTENANCE', $blocks, true)) {
            $status = 'MAINTENANCE_BLOCKED';
        } elseif (in_array('STAFF_SHORTAGE', $blocks, true)) {
            $status = 'UNSTAFFED';
        } elseif (in_array('HOUSEKEEPING', $blocks, true)) {
            $task = sqlQuery("SELECT status FROM hms_task WHERE bed_id = ? AND status IN ('PENDING','IN_PROGRESS','COMPLETED') ORDER BY task_id DESC LIMIT 1", [$bedId]);
            if ($task && $task['status'] === 'IN_PROGRESS') {
                $status = 'CLEANING_IN_PROGRESS';
            } elseif ($task && $task['status'] === 'COMPLETED') {
                $status = 'AWAITING_INSPECTION';
            } else {
                $status = 'AWAITING_CLEANING';
            }
        } else {
            $res = sqlQuery("SELECT reservation_id FROM hms_bed_reservation WHERE bed_id = ? AND status = 'ACTIVE' AND expires_at >= NOW() LIMIT 1", [$bedId]);
            $bedRow = sqlQuery("SELECT is_staffed FROM hms_bed WHERE bed_id = ? LIMIT 1", [$bedId]);
            if ($res) {
                $status = 'RESERVED';
            } elseif ((int)($bedRow['is_staffed'] ?? 1) === 0) {
                $status = 'UNSTAFFED';
            } else {
                $status = 'READY';
            }
        }
        sqlStatement("UPDATE hms_bed SET current_status = ? WHERE bed_id = ?", [$status, $bedId]);
    }

    public static function getBedBoard(): array
    {
        $res = sqlStatement(
            "SELECT b.*,
                    l.code AS bed_code, l.care_level, l.accommodation_type,
                    w.name AS ward_name, w.specialty AS ward_specialty,
                    r.name AS room_name, r.accommodation_type AS room_accommodation,
                    mv.movement_id, mv.pid AS occ_pid, mv.encounter_id AS occ_encounter, mv.effective_time AS admitted_at,
                    CONCAT(pd.fname, ' ', pd.lname) AS occ_name, pd.pubpid AS occ_mrn, pd.sex AS occ_sex,
                    res.reservation_id, res.pid AS res_pid, res.expires_at AS res_expires,
                    CONCAT(rpd.fname, ' ', rpd.lname) AS res_name
             FROM hms_bed b
             JOIN hms_location l ON l.id = b.location_id
             LEFT JOIN hms_location r ON r.id = l.parent_id
             LEFT JOIN hms_location w ON w.id = b.ward_location_id
             LEFT JOIN hms_movement_event mv ON mv.active_bed_lock = b.bed_id
             LEFT JOIN patient_data pd ON pd.pid = mv.pid
             LEFT JOIN hms_bed_reservation res ON res.bed_id = b.bed_id AND res.status = 'ACTIVE' AND res.expires_at >= NOW()
             LEFT JOIN patient_data rpd ON rpd.pid = res.pid
             ORDER BY COALESCE(w.name, 'Unassigned Ward') ASC, b.bed_label ASC"
        );
        $beds = [];
        while ($row = sqlFetchArray($res)) {
            $bid = (int)$row['bed_id'];
            $blocks = [];
            $bsRes = sqlStatement("SELECT state_id, blocking_reason, notes FROM hms_bed_state WHERE bed_id = ? AND released_at IS NULL", [$bid]);
            while ($bs = sqlFetchArray($bsRes)) {
                $blocks[] = $bs;
            }
            $row['blocks'] = $blocks;
            $row['isolation'] = null;
            if (!empty($row['occ_pid'])) {
                $iso = sqlQuery("SELECT precaution_type, organism_isolated FROM hms_isolation_flag WHERE pid = ? AND resolved_at IS NULL ORDER BY isolation_id DESC LIMIT 1", [(int)$row['occ_pid']]);
                if ($iso) {
                    $row['isolation'] = $iso;
                }
            }
            $beds[] = $row;
        }
        return $beds;
    }

    public static function validatePlacement(int $pid, int $bedId, string $overrideReason = ''): array
    {
        $bed = sqlQuery(
            "SELECT b.*, l.accommodation_type, r.accommodation_type AS room_accommodation
             FROM hms_bed b
             JOIN hms_location l ON l.id = b.location_id
             LEFT JOIN hms_location r ON r.id = l.parent_id
             WHERE b.bed_id = ? LIMIT 1",
            [$bedId]
        );
        if (!$bed) {
            return ['ok' => false, 'error' => 'Selected bed not found.'];
        }
        if ($bed['current_status'] === 'OCCUPIED') {
            return ['ok' => false, 'error' => "Bed {$bed['bed_label']} is already OCCUPIED."];
        }
        if (in_array($bed['current_status'], ['AWAITING_CLEANING', 'CLEANING_IN_PROGRESS', 'AWAITING_INSPECTION', 'MAINTENANCE_BLOCKED', 'INFECTION_BLOCKED', 'UNSTAFFED'], true)) {
            return ['ok' => false, 'error' => "Bed {$bed['bed_label']} is unavailable ({$bed['current_status']})."];
        }
        if ($bed['current_status'] === 'RESERVED') {
            $res = sqlQuery("SELECT pid FROM hms_bed_reservation WHERE bed_id = ? AND status = 'ACTIVE' AND expires_at >= NOW() LIMIT 1", [$bedId]);
            if ($res && (int)$res['pid'] !== $pid) {
                return ['ok' => false, 'error' => "Bed {$bed['bed_label']} is RESERVED for another patient."];
            }
        }

        $patient = sqlQuery("SELECT pid, sex, DOB FROM patient_data WHERE pid = ? LIMIT 1", [$pid]);
        if (!$patient) {
            return ['ok' => false, 'error' => 'Patient not found.'];
        }

        // Isolation rule: cannot place isolated patient in PUBLIC_SHARED unless overridden
        $iso = sqlQuery("SELECT precaution_type FROM hms_isolation_flag WHERE pid = ? AND resolved_at IS NULL LIMIT 1", [$pid]);
        $accomm = strtoupper((string)($bed['room_accommodation'] ?: $bed['accommodation_type'] ?: ''));
        if ($iso && $accomm === 'PUBLIC_SHARED' && trim($overrideReason) === '') {
            return ['ok' => false, 'error' => "Placement blocked: Patient has {$iso['precaution_type']} isolation and cannot be placed in a PUBLIC_SHARED room without an override reason."];
        }

        // Ward staffed bed cap check
        if (!empty($bed['ward_location_id'])) {
            $cap = sqlQuery(
                "SELECT max_staffed_beds FROM hms_staffed_bed WHERE ward_location_id = ? AND shift_date = CURDATE() ORDER BY id DESC LIMIT 1",
                [(int)$bed['ward_location_id']]
            );
            if ($cap) {
                $occCnt = (int)(sqlQuery("SELECT COUNT(*) AS c FROM hms_bed WHERE ward_location_id = ? AND current_status = 'OCCUPIED'", [(int)$bed['ward_location_id']])['c'] ?? 0);
                if ($occCnt >= (int)$cap['max_staffed_beds'] && trim($overrideReason) === '') {
                    return ['ok' => false, 'error' => "Ward staffed bed cap ({$cap['max_staffed_beds']}) reached. Enter an override reason to proceed."];
                }
            }
        }

        // Placement rules
        $rulesRes = sqlStatement("SELECT rule_type, rule_value FROM hms_placement_rule WHERE location_id IN (?, ?) AND is_active = 1", [(int)$bed['location_id'], (int)($bed['ward_location_id'] ?? 0)]);
        while ($rl = sqlFetchArray($rulesRes)) {
            if ($rl['rule_type'] === 'GENDER_MATCH' && strcasecmp((string)$patient['sex'], (string)$rl['rule_value']) !== 0 && trim($overrideReason) === '') {
                return ['ok' => false, 'error' => "Placement blocked by GENDER_MATCH rule ({$rl['rule_value']}). Enter an override reason if authorized."];
            }
        }

        return ['ok' => true, 'bed' => $bed];
    }

    public static function admitPatient(array $data, int $userId): array
    {
        $pid = (int)($data['pid'] ?? 0);
        $bedId = (int)($data['bed_id'] ?? 0);
        $encounterId = (int)($data['encounter_id'] ?? 0);
        $reason = trim((string)($data['reason'] ?? 'Inpatient Admission'));
        $overrideReason = trim((string)($data['override_reason'] ?? ''));

        if ($pid <= 0 || $bedId <= 0) {
            return ['success' => false, 'error' => 'Patient and Target Bed are required.'];
        }

        $check = self::validatePlacement($pid, $bedId, $overrideReason);
        if (!$check['ok']) {
            return ['success' => false, 'error' => $check['error']];
        }

        $existingOcc = sqlQuery("SELECT movement_id FROM hms_movement_event WHERE active_pid_lock = ? LIMIT 1", [$pid]);
        if ($existingOcc) {
            return ['success' => false, 'error' => 'Patient is already occupying a bed. Use Transfer instead of Admission.'];
        }

        if ($encounterId <= 0) {
            $encRow = sqlQuery("SELECT encounter FROM form_encounter WHERE pid = ? AND date_end IS NULL ORDER BY date DESC LIMIT 1", [$pid]);
            if ($encRow) {
                $encounterId = (int)$encRow['encounter'];
            } else {
                $newEnc = sqlQuery("SELECT COALESCE(MAX(encounter), 0) + 1 AS next_enc FROM form_encounter");
                $encounterId = (int)$newEnc['next_enc'];
                sqlStatement(
                    "INSERT INTO form_encounter (date, reason, facility_id, pid, encounter, provider_id, class_code)
                     VALUES (NOW(), ?, 1, ?, ?, ?, 'IMP')",
                    [$reason, $pid, $encounterId, $userId]
                );
            }
        }

        sqlStatement("START TRANSACTION");
        try {
            sqlStatement(
                "INSERT INTO hms_movement_event
                 (pid, encounter_id, movement_type, source_bed_id, target_bed_id, effective_time, recorded_time, authorized_by, transfer_reason, is_active_occupancy, active_bed_lock, active_pid_lock)
                 VALUES (?, ?, 'ADMISSION', NULL, ?, NOW(), NOW(), ?, ?, 1, ?, ?)",
                [$pid, $encounterId, $bedId, $userId, $overrideReason ? "{$reason} [Override: {$overrideReason}]" : $reason, $bedId, $pid]
            );
            $mvId = (int)sqlGetLastInsertId();

            sqlStatement("UPDATE hms_bed SET current_status = 'OCCUPIED' WHERE bed_id = ?", [$bedId]);
            sqlStatement("UPDATE hms_bed_reservation SET status = 'CLAIMED' WHERE bed_id = ? AND pid = ? AND status = 'ACTIVE'", [$bedId, $pid]);
            sqlStatement("UPDATE hms_admission_request SET status = 'BED_ASSIGNED' WHERE pid = ? AND status = 'PENDING'", [$pid]);
            sqlStatement(
                "UPDATE hms_boarding_clock
                 SET ward_arrival_time = NOW(), total_minutes_boarded = TIMESTAMPDIFF(MINUTE, ed_admission_decision_time, NOW())
                 WHERE pid = ? AND ward_arrival_time IS NULL",
                [$pid]
            );
            sqlStatement("INSERT INTO hms_adt_outbox (movement_id, target_service, payload_json) VALUES (?, 'DIET', ?)", [$mvId, json_encode(['pid' => $pid, 'bed_id' => $bedId, 'event' => 'ADMISSION'])]);
            sqlStatement("INSERT INTO hms_adt_outbox (movement_id, target_service, payload_json) VALUES (?, 'BILLING', ?)", [$mvId, json_encode(['pid' => $pid, 'encounter_id' => $encounterId, 'event' => 'ADMISSION'])]);
            sqlStatement("COMMIT");

            self::publishEvent('ADMISSION', $pid, $encounterId, ['movement_id' => $mvId, 'bed_id' => $bedId], $userId);
            return ['success' => true, 'movement_id' => $mvId, 'encounter_id' => $encounterId];
        } catch (\Throwable $e) {
            sqlStatement("ROLLBACK");
            return ['success' => false, 'error' => 'Atomic bed lock failed (bed may have just been taken): ' . $e->getMessage()];
        }
    }

    public static function transferPatient(int $currentMovementId, int $targetBedId, string $reason, int $userId, string $overrideReason = ''): array
    {
        $curr = sqlQuery("SELECT * FROM hms_movement_event WHERE movement_id = ? AND is_active_occupancy = 1 LIMIT 1", [$currentMovementId]);
        if (!$curr) {
            return ['success' => false, 'error' => 'Active occupancy record not found.'];
        }
        $pid = (int)$curr['pid'];
        $encounterId = (int)$curr['encounter_id'];
        $sourceBedId = (int)$curr['target_bed_id'];

        $check = self::validatePlacement($pid, $targetBedId, $overrideReason);
        if (!$check['ok']) {
            return ['success' => false, 'error' => $check['error']];
        }

        $iso = sqlQuery("SELECT isolation_id FROM hms_isolation_flag WHERE pid = ? AND resolved_at IS NULL LIMIT 1", [$pid]);
        $cleanType = $iso ? 'TERMINAL_DISINFECTION_ISOLATION' : 'ROUTINE_BED_CLEAN';

        sqlStatement("START TRANSACTION");
        try {
            sqlStatement("UPDATE hms_movement_event SET is_active_occupancy = 0, active_bed_lock = NULL, active_pid_lock = NULL WHERE movement_id = ?", [$currentMovementId]);
            sqlStatement(
                "INSERT INTO hms_movement_event
                 (pid, encounter_id, movement_type, source_bed_id, target_bed_id, effective_time, recorded_time, authorized_by, transfer_reason, is_active_occupancy, active_bed_lock, active_pid_lock)
                 VALUES (?, ?, 'INTERNAL_TRANSFER', ?, ?, NOW(), NOW(), ?, ?, 1, ?, ?)",
                [$pid, $encounterId, $sourceBedId, $targetBedId, $userId, $reason ?: 'Internal Ward Transfer', $targetBedId, $pid]
            );
            $newMvId = (int)sqlGetLastInsertId();

            sqlStatement("UPDATE hms_bed SET current_status = 'OCCUPIED' WHERE bed_id = ?", [$targetBedId]);
            sqlStatement("INSERT INTO hms_bed_state (bed_id, blocking_reason, notes, blocked_by, blocked_at) VALUES (?, 'HOUSEKEEPING', 'Post-transfer cleaning required', ?, NOW())", [$sourceBedId, $userId]);
            sqlStatement("INSERT INTO hms_task (bed_id, task_type, triggered_by_movement_id, status, created_at) VALUES (?, ?, ?, 'PENDING', NOW())", [$sourceBedId, $cleanType, $newMvId]);
            sqlStatement("INSERT INTO hms_adt_outbox (movement_id, target_service, payload_json) VALUES (?, 'FAC_CLEANING', ?)", [$newMvId, json_encode(['bed_id' => $sourceBedId, 'task_type' => $cleanType])]);
            sqlStatement("COMMIT");

            self::recalcBedStatus($sourceBedId);
            self::publishEvent('TRANSFER', $pid, $encounterId, ['movement_id' => $newMvId, 'from_bed_id' => $sourceBedId, 'to_bed_id' => $targetBedId], $userId);
            return ['success' => true, 'movement_id' => $newMvId];
        } catch (\Throwable $e) {
            sqlStatement("ROLLBACK");
            return ['success' => false, 'error' => 'Transfer failed: ' . $e->getMessage()];
        }
    }

    public static function recordTemporaryAbsence(int $currentMovementId, string $destination, int $userId): array
    {
        $curr = sqlQuery("SELECT * FROM hms_movement_event WHERE movement_id = ? AND is_active_occupancy = 1 LIMIT 1", [$currentMovementId]);
        if (!$curr) {
            return ['success' => false, 'error' => 'Active occupancy record not found.'];
        }
        sqlStatement(
            "INSERT INTO hms_movement_event
             (pid, encounter_id, movement_type, source_bed_id, target_bed_id, effective_time, recorded_time, authorized_by, transfer_reason, is_active_occupancy)
             VALUES (?, ?, 'PROCEDURE_TEMPORARY_ABSENCE', ?, ?, NOW(), NOW(), ?, ?, 0)",
            [(int)$curr['pid'], (int)$curr['encounter_id'], (int)$curr['target_bed_id'], (int)$curr['target_bed_id'], $userId, 'Temporary Absence: ' . ($destination ?: 'Theatre / Dialysis')]
        );
        return ['success' => true];
    }

    public static function dischargePatient(int $currentMovementId, string $disposition, bool $isDeceased, int $userId): array
    {
        $curr = sqlQuery("SELECT * FROM hms_movement_event WHERE movement_id = ? AND is_active_occupancy = 1 LIMIT 1", [$currentMovementId]);
        if (!$curr) {
            return ['success' => false, 'error' => 'Active occupancy record not found.'];
        }
        $pid = (int)$curr['pid'];
        $encounterId = (int)$curr['encounter_id'];
        $bedId = (int)$curr['target_bed_id'];
        $mvType = $isDeceased ? 'DECEASED' : 'DISCHARGE';

        $iso = sqlQuery("SELECT isolation_id FROM hms_isolation_flag WHERE pid = ? AND resolved_at IS NULL LIMIT 1", [$pid]);
        $cleanType = $iso ? 'TERMINAL_DISINFECTION_ISOLATION' : 'ROUTINE_BED_CLEAN';

        sqlStatement("START TRANSACTION");
        try {
            sqlStatement("UPDATE hms_movement_event SET is_active_occupancy = 0, active_bed_lock = NULL, active_pid_lock = NULL WHERE movement_id = ?", [$currentMovementId]);
            sqlStatement(
                "INSERT INTO hms_movement_event
                 (pid, encounter_id, movement_type, source_bed_id, target_bed_id, effective_time, recorded_time, authorized_by, transfer_reason, is_active_occupancy)
                 VALUES (?, ?, ?, ?, NULL, NOW(), NOW(), ?, ?, 0)",
                [$pid, $encounterId, $mvType, $bedId, $userId, $disposition ?: 'Home Discharge']
            );
            $mvId = (int)sqlGetLastInsertId();

            sqlStatement(
                "UPDATE form_encounter SET date_end = NOW(), discharge_disposition = ? WHERE encounter = ?",
                [$disposition ?: ($isDeceased ? 'expired' : 'home'), $encounterId]
            );
            sqlStatement("INSERT INTO hms_bed_state (bed_id, blocking_reason, notes, blocked_by, blocked_at) VALUES (?, 'HOUSEKEEPING', 'Discharge cleaning required', ?, NOW())", [$bedId, $userId]);
            sqlStatement("INSERT INTO hms_task (bed_id, task_type, triggered_by_movement_id, status, created_at) VALUES (?, ?, ?, 'PENDING', NOW())", [$bedId, $cleanType, $mvId]);
            sqlStatement("INSERT INTO hms_adt_outbox (movement_id, target_service, payload_json) VALUES (?, 'DIET', ?)", [$mvId, json_encode(['pid' => $pid, 'event' => $mvType])]);
            sqlStatement("INSERT INTO hms_adt_outbox (movement_id, target_service, payload_json) VALUES (?, 'FAC_CLEANING', ?)", [$mvId, json_encode(['bed_id' => $bedId, 'task_type' => $cleanType])]);
            sqlStatement("INSERT INTO hms_adt_outbox (movement_id, target_service, payload_json) VALUES (?, 'BILLING', ?)", [$mvId, json_encode(['pid' => $pid, 'encounter_id' => $encounterId, 'event' => $mvType])]);
            sqlStatement("COMMIT");

            self::recalcBedStatus($bedId);
            self::publishEvent('DISCHARGE', $pid, $encounterId, ['movement_id' => $mvId, 'bed_id' => $bedId, 'disposition' => $disposition], $userId);
            return ['success' => true, 'movement_id' => $mvId];
        } catch (\Throwable $e) {
            sqlStatement("ROLLBACK");
            return ['success' => false, 'error' => $e->getMessage()];
        }
    }

    public static function reserveBed(int $bedId, int $pid, int $hours, int $userId): array
    {
        $check = self::validatePlacement($pid, $bedId, '');
        if (!$check['ok']) {
            return ['success' => false, 'error' => $check['error']];
        }
        $hrs = max(1, min(24, $hours));
        sqlStatement(
            "INSERT INTO hms_bed_reservation (bed_id, pid, reserved_by, reserved_at, expires_at, status)
             VALUES (?, ?, ?, NOW(), DATE_ADD(NOW(), INTERVAL ? HOUR), 'ACTIVE')",
            [$bedId, $pid, $userId, $hrs]
        );
        self::recalcBedStatus($bedId);
        return ['success' => true];
    }

    public static function cancelReservation(int $reservationId): array
    {
        $res = sqlQuery("SELECT bed_id FROM hms_bed_reservation WHERE reservation_id = ? LIMIT 1", [$reservationId]);
        if (!$res) {
            return ['success' => false, 'error' => 'Reservation not found.'];
        }
        sqlStatement("UPDATE hms_bed_reservation SET status = 'CANCELLED' WHERE reservation_id = ?", [$reservationId]);
        self::recalcBedStatus((int)$res['bed_id']);
        return ['success' => true];
    }

    public static function addBedBlock(int $bedId, string $reason, string $notes, int $userId): array
    {
        $allowed = ['HOUSEKEEPING', 'MAINTENANCE', 'INFECTION_CONTROL', 'STAFF_SHORTAGE'];
        if (!in_array($reason, $allowed, true)) {
            return ['success' => false, 'error' => 'Invalid blocking reason.'];
        }
        sqlStatement(
            "INSERT INTO hms_bed_state (bed_id, blocking_reason, notes, blocked_by, blocked_at)
             VALUES (?, ?, ?, ?, NOW())",
            [$bedId, $reason, $notes, $userId]
        );
        self::recalcBedStatus($bedId);
        return ['success' => true];
    }

    public static function releaseBedBlock(int $stateId): array
    {
        $row = sqlQuery("SELECT bed_id FROM hms_bed_state WHERE state_id = ? LIMIT 1", [$stateId]);
        if (!$row) {
            return ['success' => false, 'error' => 'Block record not found.'];
        }
        sqlStatement("UPDATE hms_bed_state SET released_at = NOW() WHERE state_id = ?", [$stateId]);
        self::recalcBedStatus((int)$row['bed_id']);
        return ['success' => true];
    }

    public static function advanceCleaningTask(int $taskId, string $nextStatus, int $userId): array
    {
        $task = sqlQuery("SELECT * FROM hms_task WHERE task_id = ? LIMIT 1", [$taskId]);
        if (!$task) {
            return ['success' => false, 'error' => 'Task not found.'];
        }
        $bedId = (int)$task['bed_id'];
        if ($nextStatus === 'INSPECTED') {
            sqlStatement("UPDATE hms_task SET status = 'INSPECTED', completed_at = COALESCE(completed_at, NOW()), assigned_housekeeper_id = ? WHERE task_id = ?", [$userId, $taskId]);
            sqlStatement("UPDATE hms_bed_state SET released_at = NOW() WHERE bed_id = ? AND blocking_reason = 'HOUSEKEEPING' AND released_at IS NULL", [$bedId]);
        } elseif ($nextStatus === 'COMPLETED') {
            sqlStatement("UPDATE hms_task SET status = 'COMPLETED', completed_at = NOW(), assigned_housekeeper_id = ? WHERE task_id = ?", [$userId, $taskId]);
        } else {
            sqlStatement("UPDATE hms_task SET status = 'IN_PROGRESS', assigned_housekeeper_id = ? WHERE task_id = ?", [$userId, $taskId]);
        }
        self::recalcBedStatus($bedId);
        return ['success' => true];
    }

    public static function createAdmissionRequest(array $data, int $userId): array
    {
        $pid = (int)($data['pid'] ?? 0);
        if ($pid <= 0) {
            return ['success' => false, 'error' => 'Patient is required.'];
        }
        $encId = (int)($data['encounter_id'] ?? 0);
        if ($encId <= 0) {
            $encRow = sqlQuery("SELECT encounter FROM form_encounter WHERE pid = ? AND date_end IS NULL ORDER BY date DESC LIMIT 1", [$pid]);
            $encId = (int)($encRow['encounter'] ?? 0);
        }
        sqlStatement(
            "INSERT INTO hms_admission_request (pid, encounter_id, requesting_doctor_id, requested_care_level, acuity_priority, target_specialty, notes, request_time, status)
             VALUES (?, ?, ?, ?, ?, ?, ?, NOW(), 'PENDING')",
            [
                $pid,
                $encId ?: null,
                $userId,
                $data['requested_care_level'] ?? 'ACUTE',
                $data['acuity_priority'] ?? 'URGENT',
                trim((string)($data['target_specialty'] ?? 'General Medicine')),
                trim((string)($data['notes'] ?? '')),
            ]
        );
        if (!empty($data['start_ed_boarding']) && $encId > 0) {
            sqlStatement(
                "INSERT INTO hms_boarding_clock (pid, encounter_id, ed_admission_decision_time, total_minutes_boarded, escalation_level)
                 VALUES (?, ?, NOW(), 0, 'NORMAL')",
                [$pid, $encId]
            );
        }
        return ['success' => true];
    }

    public static function addIsolationFlag(int $pid, string $precaution, string $organism, int $userId): array
    {
        if ($pid <= 0) {
            return ['success' => false, 'error' => 'Patient is required.'];
        }
        sqlStatement(
            "INSERT INTO hms_isolation_flag (pid, precaution_type, organism_isolated, flagged_by, effective_from)
             VALUES (?, ?, ?, ?, NOW())",
            [$pid, $precaution, trim($organism), $userId]
        );
        return ['success' => true];
    }

    public static function resolveIsolationFlag(int $isolationId): array
    {
        sqlStatement("UPDATE hms_isolation_flag SET resolved_at = NOW() WHERE isolation_id = ?", [$isolationId]);
        return ['success' => true];
    }

    public static function saveStaffedBedCap(int $wardId, string $shiftType, int $nurses, int $maxBeds, string $reason, int $userId): array
    {
        if ($wardId <= 0) {
            return ['success' => false, 'error' => 'Ward is required.'];
        }
        sqlStatement(
            "INSERT INTO hms_staffed_bed (ward_location_id, shift_date, shift_type, rostered_nurses, max_staffed_beds, override_reason, updated_by)
             VALUES (?, CURDATE(), ?, ?, ?, ?, ?)
             ON DUPLICATE KEY UPDATE rostered_nurses = VALUES(rostered_nurses), max_staffed_beds = VALUES(max_staffed_beds), override_reason = VALUES(override_reason), updated_by = VALUES(updated_by)",
            [$wardId, $shiftType, $nurses, $maxBeds, $reason, $userId]
        );
        return ['success' => true];
    }

    public static function getAdmissionRequests(): array
    {
        $res = sqlStatement(
            "SELECT ar.*, CONCAT(pd.fname, ' ', pd.lname) AS patient_name, pd.pubpid AS mrn
             FROM hms_admission_request ar
             LEFT JOIN patient_data pd ON pd.pid = ar.pid
             WHERE ar.status = 'PENDING'
             ORDER BY FIELD(ar.acuity_priority, 'EMERGENCY', 'URGENT', 'ROUTINE'), ar.request_time ASC"
        );
        $rows = [];
        while ($r = sqlFetchArray($res)) {
            $rows[] = $r;
        }
        return $rows;
    }

    public static function getBoardingClocks(): array
    {
        $res = sqlStatement(
            "SELECT bc.*, CONCAT(pd.fname, ' ', pd.lname) AS patient_name, pd.pubpid AS mrn
             FROM hms_boarding_clock bc
             LEFT JOIN patient_data pd ON pd.pid = bc.pid
             WHERE bc.ward_arrival_time IS NULL
             ORDER BY bc.ed_admission_decision_time ASC"
        );
        $rows = [];
        while ($r = sqlFetchArray($res)) {
            $rows[] = $r;
        }
        return $rows;
    }

    public static function getCleaningTasks(): array
    {
        $res = sqlStatement(
            "SELECT t.*, b.bed_label, w.name AS ward_name
             FROM hms_task t
             JOIN hms_bed b ON b.bed_id = t.bed_id
             LEFT JOIN hms_location w ON w.id = b.ward_location_id
             WHERE t.status <> 'INSPECTED'
             ORDER BY t.created_at DESC LIMIT 50"
        );
        $rows = [];
        while ($r = sqlFetchArray($res)) {
            $rows[] = $r;
        }
        return $rows;
    }

    public static function getActiveIsolations(): array
    {
        $res = sqlStatement(
            "SELECT i.*, CONCAT(pd.fname, ' ', pd.lname) AS patient_name, pd.pubpid AS mrn
             FROM hms_isolation_flag i
             LEFT JOIN patient_data pd ON pd.pid = i.pid
             WHERE i.resolved_at IS NULL
             ORDER BY i.effective_from DESC"
        );
        $rows = [];
        while ($r = sqlFetchArray($res)) {
            $rows[] = $r;
        }
        return $rows;
    }

    public static function getWards(): array
    {
        $res = sqlStatement("SELECT id, name, code, specialty FROM hms_location WHERE location_type = 'ward' AND status = 'active' ORDER BY name ASC");
        $rows = [];
        while ($r = sqlFetchArray($res)) {
            $rows[] = $r;
        }
        return $rows;
    }

    public static function getStaffedCaps(): array
    {
        $res = sqlStatement(
            "SELECT sb.*, w.name AS ward_name
             FROM hms_staffed_bed sb
             JOIN hms_location w ON w.id = sb.ward_location_id
             WHERE sb.shift_date = CURDATE()
             ORDER BY w.name ASC"
        );
        $rows = [];
        while ($r = sqlFetchArray($res)) {
            $rows[] = $r;
        }
        return $rows;
    }

    public static function getMovementHistory(): array
    {
        $res = sqlStatement(
            "SELECT mv.*, CONCAT(pd.fname, ' ', pd.lname) AS patient_name, pd.pubpid AS mrn,
                    sb.bed_label AS source_bed, tb.bed_label AS target_bed
             FROM hms_movement_event mv
             LEFT JOIN patient_data pd ON pd.pid = mv.pid
             LEFT JOIN hms_bed sb ON sb.bed_id = mv.source_bed_id
             LEFT JOIN hms_bed tb ON tb.bed_id = mv.target_bed_id
             ORDER BY mv.movement_id DESC LIMIT 50"
        );
        $rows = [];
        while ($r = sqlFetchArray($res)) {
            $rows[] = $r;
        }
        return $rows;
    }

    public static function getPatients(): array
    {
        $res = sqlStatement("SELECT pid, pubpid, fname, lname, sex FROM patient_data ORDER BY pid DESC LIMIT 100");
        $rows = [];
        while ($r = sqlFetchArray($res)) {
            $rows[] = $r;
        }
        return $rows;
    }
}
