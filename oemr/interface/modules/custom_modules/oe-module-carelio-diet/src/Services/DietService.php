<?php

namespace OpenEMR\Modules\CarelioDiet\Services;

class DietService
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
        self::syncDischarges();
    }

    public static function tableExists(string $table): bool
    {
        $row = sqlQuery(
            "SELECT COUNT(*) AS cnt FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = ?",
            [$table]
        );
        return (int)($row['cnt'] ?? 0) > 0;
    }

    public static function getPatientAllergies(int $pid): string
    {
        $res = sqlStatement(
            "SELECT title FROM lists WHERE pid = ? AND type = 'allergy' AND (enddate IS NULL OR enddate > CURDATE())",
            [$pid]
        );
        $list = [];
        while ($r = sqlFetchArray($res)) {
            if (!empty($r['title'])) {
                $list[] = trim((string)$r['title']);
            }
        }
        return implode(', ', array_unique($list));
    }

    private static function isAfterMealCutoff(): bool
    {
        $hm = (int)date('Hi');
        // Cutoffs: Breakfast 06:30 (0600-0730), Lunch 11:00 (1030-1230), Dinner 16:30 (1600-1800)
        return ($hm >= 630 && $hm <= 730) || ($hm >= 1100 && $hm <= 1230) || ($hm >= 1630 && $hm <= 1800);
    }

    public static function createDietOrder(array $data, int $userId): array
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

        $dietType = $data['diet_type'] ?? 'REGULAR';
        $texture = $data['texture_modification'] ?? 'REGULAR';
        $autoAllergies = self::getPatientAllergies($pid);
        $manualAllergies = trim((string)($data['allergy_flags'] ?? ''));
        $allergies = trim($autoAllergies . ($autoAllergies && $manualAllergies ? ', ' : '') . $manualAllergies);
        $supplements = trim((string)($data['supplements'] ?? ''));
        $notes = trim((string)($data['notes'] ?? ''));
        $cutoffFlag = (!empty($data['force_cutoff_flag']) || self::isAfterMealCutoff()) ? 1 : 0;

        // Supersede previous ACTIVE diet order for this patient
        sqlStatement("UPDATE hms_diet_order SET status = 'SUPERSEDED' WHERE pid = ? AND status = 'ACTIVE'", [$pid]);

        $status = ($dietType === 'NPO_FASTING') ? 'CANCELLED_NPO' : 'ACTIVE';
        sqlStatement(
            "INSERT INTO hms_diet_order
             (pid, encounter_id, diet_type, texture_modification, allergy_flags, supplements, notes, meal_cutoff_flagged, status, ordered_by, effective_time, recorded_time)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW(), NOW())",
            [$pid, $encId, $dietType, $texture, $allergies ?: null, $supplements ?: null, $notes ?: null, $cutoffFlag, $status, $userId]
        );
        $orderId = (int)sqlGetLastInsertId();

        if ($dietType === 'NPO_FASTING') {
            sqlStatement(
                "UPDATE hms_meal_ticket SET status = 'CANCELLED_NPO'
                 WHERE pid = ? AND meal_date >= CURDATE() AND status IN ('QUEUED', 'PRINTED')",
                [$pid]
            );
        }

        if (self::tableExists('hms_event')) {
            sqlStatement(
                "INSERT INTO hms_event (event_type, pid, encounter, facility_id, actor_id, effective_time, recorded_time, payload, status)
                 VALUES ('DIET_ORDER_CHANGED', ?, ?, 1, ?, NOW(), NOW(), ?, 'published')",
                [$pid, $encId, $userId, json_encode(['order_id' => $orderId, 'diet_type' => $dietType, 'cutoff_flagged' => $cutoffFlag])]
            );
        }

        return ['success' => true, 'order_id' => $orderId, 'cutoff_flagged' => $cutoffFlag];
    }

    public static function syncDischarges(): int
    {
        $cancelled = 0;
        $res = sqlStatement(
            "SELECT DISTINCT d.order_id, d.pid
             FROM hms_diet_order d
             JOIN form_encounter fe ON fe.encounter = d.encounter_id
             WHERE d.status = 'ACTIVE' AND fe.date_end IS NOT NULL"
        );
        while ($r = sqlFetchArray($res)) {
            sqlStatement("UPDATE hms_diet_order SET status = 'CANCELLED_DISCHARGE' WHERE order_id = ?", [(int)$r['order_id']]);
            sqlStatement(
                "UPDATE hms_meal_ticket SET status = 'CANCELLED_DISCHARGE'
                 WHERE pid = ? AND meal_date >= CURDATE() AND status IN ('QUEUED', 'PRINTED')",
                [(int)$r['pid']]
            );
            $cancelled++;
        }

        if (self::tableExists('hms_adt_outbox')) {
            sqlStatement("UPDATE hms_adt_outbox SET delivered = 1 WHERE target_service = 'DIET' AND delivered = 0");
        }
        return $cancelled;
    }

    public static function generateMealTickets(string $mealPeriod = 'LUNCH'): array
    {
        $today = date('Y-m-d');
        $hasBeds = self::tableExists('hms_movement_event') && self::tableExists('hms_bed');
        $sql = $hasBeds
            ? "SELECT d.*, b.bed_label
               FROM hms_diet_order d
               LEFT JOIN hms_movement_event mv ON mv.pid = d.pid AND mv.is_active_occupancy = 1
               LEFT JOIN hms_bed b ON b.bed_id = mv.target_bed_id
               WHERE d.status = 'ACTIVE' AND d.diet_type <> 'NPO_FASTING'"
            : "SELECT d.*, 'Inpatient Ward' AS bed_label
               FROM hms_diet_order d
               WHERE d.status = 'ACTIVE' AND d.diet_type <> 'NPO_FASTING'";

        $res = sqlStatement($sql);
        $created = 0;
        while ($d = sqlFetchArray($res)) {
            $exists = sqlQuery(
                "SELECT ticket_id FROM hms_meal_ticket WHERE order_id = ? AND meal_date = ? AND meal_period = ? LIMIT 1",
                [(int)$d['order_id'], $today, $mealPeriod]
            );
            if ($exists) {
                continue;
            }
            sqlStatement(
                "INSERT INTO hms_meal_ticket
                 (order_id, pid, encounter_id, ward_bed_label, meal_date, meal_period, diet_type, texture_modification, allergy_flags, supplements, status, created_at)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'QUEUED', NOW())",
                [
                    (int)$d['order_id'],
                    (int)$d['pid'],
                    (int)$d['encounter_id'],
                    $d['bed_label'] ?: 'Inpatient Ward',
                    $today,
                    $mealPeriod,
                    $d['diet_type'],
                    $d['texture_modification'],
                    $d['allergy_flags'],
                    $d['supplements'],
                ]
            );
            $created++;
        }
        return ['success' => true, 'tickets_created' => $created];
    }

    public static function updateTicketStatus(int $ticketId, string $status): array
    {
        sqlStatement("UPDATE hms_meal_ticket SET status = ? WHERE ticket_id = ?", [$status, $ticketId]);
        return ['success' => true];
    }

    public static function saveNutritionScreen(array $data, int $userId): array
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
        $s1 = max(0, min(2, (int)($data['bmi_weight_score'] ?? 0)));
        $s2 = max(0, min(2, (int)($data['appetite_intake_score'] ?? 0)));
        $s3 = max(0, min(2, (int)($data['acute_disease_score'] ?? 0)));
        $total = $s1 + $s2 + $s3;
        $risk = $total >= 2 ? 'HIGH_REFERRAL' : ($total === 1 ? 'MEDIUM' : 'LOW');

        sqlStatement(
            "INSERT INTO hms_nutrition_screen (pid, encounter_id, screening_tool, bmi_weight_score, appetite_intake_score, acute_disease_score, total_score, risk_level, notes, screened_by, screened_at)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW())",
            [$pid, $encId, $data['screening_tool'] ?? 'MUST', $s1, $s2, $s3, $total, $risk, trim((string)($data['notes'] ?? '')), $userId]
        );
        return ['success' => true, 'total_score' => $total, 'risk_level' => $risk];
    }

    public static function getDietOrders(int $pid = 0): array
    {
        $sql = "SELECT d.*, CONCAT(pd.fname, ' ', pd.lname) AS patient_name, pd.pubpid AS mrn
                FROM hms_diet_order d
                LEFT JOIN patient_data pd ON pd.pid = d.pid";
        $params = [];
        if ($pid > 0) {
            $sql .= " WHERE d.pid = ?";
            $params[] = $pid;
        }
        $sql .= " ORDER BY d.order_id DESC LIMIT 50";
        $res = sqlStatement($sql, $params);
        $rows = [];
        while ($r = sqlFetchArray($res)) {
            $rows[] = $r;
        }
        return $rows;
    }

    public static function getMealTickets(): array
    {
        $res = sqlStatement(
            "SELECT t.*, CONCAT(pd.fname, ' ', pd.lname) AS patient_name, pd.pubpid AS mrn, d.meal_cutoff_flagged
             FROM hms_meal_ticket t
             LEFT JOIN patient_data pd ON pd.pid = t.pid
             LEFT JOIN hms_diet_order d ON d.order_id = t.order_id
             ORDER BY t.meal_date DESC, t.ticket_id DESC LIMIT 100"
        );
        $rows = [];
        while ($r = sqlFetchArray($res)) {
            $rows[] = $r;
        }
        return $rows;
    }

    public static function getNutritionScreens(): array
    {
        $res = sqlStatement(
            "SELECT s.*, CONCAT(pd.fname, ' ', pd.lname) AS patient_name
             FROM hms_nutrition_screen s
             LEFT JOIN patient_data pd ON pd.pid = s.pid
             ORDER BY s.screened_at DESC LIMIT 50"
        );
        $rows = [];
        while ($r = sqlFetchArray($res)) {
            $rows[] = $r;
        }
        return $rows;
    }

    public static function getDietCensus(): array
    {
        $res = sqlStatement("SELECT * FROM hms_diet_census_view");
        $rows = [];
        while ($r = sqlFetchArray($res)) {
            $rows[] = $r;
        }
        return $rows;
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
