<?php

namespace OpenEMR\Modules\CarelioObs\Services;

class ObsService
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

    public static function createPregnancy(array $data, int $userId): array
    {
        $motherPid = (int)($data['mother_pid'] ?? 0);
        if ($motherPid <= 0) {
            return ['success' => false, 'error' => 'Mother patient is required.'];
        }
        $lmp = trim((string)($data['lmp_date'] ?? ''));
        $edd = trim((string)($data['edd_date'] ?? ''));
        if ($lmp !== '' && $edd === '') {
            $edd = date('Y-m-d', strtotime($lmp . ' +280 days'));
        }
        sqlStatement(
            "INSERT INTO hms_pregnancy (mother_pid, gravida, para, lmp_date, edd_date, risk_status, status, created_by)
             VALUES (?, ?, ?, ?, ?, ?, 'ACTIVE', ?)",
            [
                $motherPid,
                max(1, (int)($data['gravida'] ?? 1)),
                max(0, (int)($data['para'] ?? 0)),
                $lmp ?: null,
                $edd ?: null,
                $data['risk_status'] ?? 'LOW',
                $userId,
            ]
        );
        return ['success' => true, 'pregnancy_id' => (int)sqlGetLastInsertId()];
    }

    public static function addAntenatalVisit(array $data, int $userId): array
    {
        $pregId = (int)($data['pregnancy_id'] ?? 0);
        if ($pregId <= 0) {
            return ['success' => false, 'error' => 'Pregnancy episode is required.'];
        }
        sqlStatement(
            "INSERT INTO hms_antenatal_visit (pregnancy_id, gestational_weeks, fundal_height_cm, fetal_presentation, maternal_bp, notes, recorded_by, visit_date)
             VALUES (?, ?, ?, ?, ?, ?, ?, NOW())",
            [
                $pregId,
                (float)($data['gestational_weeks'] ?? 28.0),
                !empty($data['fundal_height_cm']) ? (int)$data['fundal_height_cm'] : null,
                trim((string)($data['fetal_presentation'] ?? 'Cephalic')),
                trim((string)($data['maternal_bp'] ?? '120/80')),
                trim((string)($data['notes'] ?? '')),
                $userId,
            ]
        );
        return ['success' => true];
    }

    public static function addPartogramEntry(array $data, int $userId): array
    {
        $pregId = (int)($data['pregnancy_id'] ?? 0);
        if ($pregId <= 0) {
            return ['success' => false, 'error' => 'Pregnancy episode is required.'];
        }
        sqlStatement(
            "INSERT INTO hms_partogram_entry
             (pregnancy_id, recorded_at, cervical_dilation_cm, fetal_descent_station, fetal_heart_rate_bpm, contraction_count_10min, contraction_intensity, liquor_status, oxytocin_drops_per_min, entered_by)
             VALUES (?, NOW(), ?, ?, ?, ?, ?, ?, ?, ?)",
            [
                $pregId,
                max(0, min(10, (int)($data['cervical_dilation_cm'] ?? 4))),
                trim((string)($data['fetal_descent_station'] ?? '-1')),
                (int)($data['fetal_heart_rate_bpm'] ?? 140),
                max(0, (int)($data['contraction_count_10min'] ?? 3)),
                $data['contraction_intensity'] ?? 'MODERATE',
                $data['liquor_status'] ?? 'INTACT',
                max(0, (int)($data['oxytocin_drops_per_min'] ?? 0)),
                $userId,
            ]
        );
        return ['success' => true];
    }

    public static function recordDelivery(array $data, int $userId): array
    {
        $pregId = (int)($data['pregnancy_id'] ?? 0);
        if ($pregId <= 0) {
            return ['success' => false, 'error' => 'Pregnancy episode is required.'];
        }
        sqlStatement(
            "INSERT INTO hms_delivery (pregnancy_id, delivery_time, delivery_mode, placenta_complete, postpartum_blood_loss_ml, notes, delivered_by)
             VALUES (?, NOW(), ?, ?, ?, ?, ?)",
            [
                $pregId,
                $data['delivery_mode'] ?? 'SVD',
                !empty($data['placenta_complete']) ? 1 : 0,
                max(0, (int)($data['postpartum_blood_loss_ml'] ?? 250)),
                trim((string)($data['notes'] ?? '')),
                $userId,
            ]
        );
        $deliveryId = (int)sqlGetLastInsertId();
        sqlStatement("UPDATE hms_pregnancy SET status = 'DELIVERED' WHERE pregnancy_id = ?", [$pregId]);
        return ['success' => true, 'delivery_id' => $deliveryId];
    }

    public static function registerNewborn(array $data, int $userId): array
    {
        $deliveryId = (int)($data['delivery_id'] ?? 0);
        $del = sqlQuery(
            "SELECT d.*, p.mother_pid FROM hms_delivery d JOIN hms_pregnancy p ON p.pregnancy_id = d.pregnancy_id WHERE d.delivery_id = ? LIMIT 1",
            [$deliveryId]
        );
        if (!$del) {
            return ['success' => false, 'error' => 'Delivery record not found. Record delivery first.'];
        }
        $motherPid = (int)$del['mother_pid'];
        $mother = sqlQuery("SELECT fname, lname FROM patient_data WHERE pid = ? LIMIT 1", [$motherPid]);
        $motherName = trim(($mother['fname'] ?? '') . ' ' . ($mother['lname'] ?? 'Mother'));
        $nbFname = trim((string)($data['newborn_fname'] ?? 'Baby of ' . ($mother['fname'] ?? 'Mother')));
        $nbLname = trim((string)($data['newborn_lname'] ?? ($mother['lname'] ?? 'Newborn')));
        $sex = $data['sex'] ?? 'Female';
        $dob = date('Y-m-d', strtotime((string)$del['delivery_time']));
        $birthOrder = max(1, (int)($data['birth_order'] ?? 1));
        $weightGrams = max(300, (int)($data['birth_weight_grams'] ?? 3200));
        $headCirc = (float)($data['head_circumference_cm'] ?? 34.5);

        $motherEncRow = sqlQuery("SELECT encounter FROM form_encounter WHERE pid = ? ORDER BY date DESC LIMIT 1", [$motherPid]);
        $motherEncId = (int)($motherEncRow['encounter'] ?? 0);

        sqlStatement("START TRANSACTION");
        try {
            $maxPidRow = sqlQuery("SELECT COALESCE(MAX(pid), 0) + 1 AS next_pid FROM patient_data");
            $newPid = (int)$maxPidRow['next_pid'];
            $mrn = 'NB-' . date('Ymd') . '-' . str_pad((string)$newPid, 4, '0', STR_PAD_LEFT);

            sqlStatement(
                "INSERT INTO patient_data (pid, pubpid, fname, lname, DOB, sex, mothersname, guardiansname, date, regdate)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, NOW(), CURDATE())",
                [$newPid, $mrn, $nbFname, $nbLname, $dob, $sex, $motherName, $motherName]
            );

            $maxEncRow = sqlQuery("SELECT COALESCE(MAX(encounter), 0) + 1 AS next_enc FROM form_encounter");
            $newEncId = (int)$maxEncRow['next_enc'];
            sqlStatement(
                "INSERT INTO form_encounter (date, reason, facility_id, pid, encounter, provider_id, class_code, parent_encounter_id)
                 VALUES (NOW(), 'Newborn Birth Admission', 1, ?, ?, ?, 'IMP', ?)",
                [$newPid, $newEncId, $userId, $motherEncId ?: null]
            );

            sqlStatement(
                "INSERT INTO hms_newborn_link (delivery_id, mother_pid, newborn_pid, newborn_encounter_id, birth_order, birth_weight_grams, head_circumference_cm, sex)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?)",
                [$deliveryId, $motherPid, $newPid, $newEncId, $birthOrder, $weightGrams, $headCirc, $sex]
            );
            sqlStatement("COMMIT");
        } catch (\Throwable $e) {
            sqlStatement("ROLLBACK");
            return ['success' => false, 'error' => $e->getMessage()];
        }

        if (self::tableExists('hms_event')) {
            sqlStatement(
                "INSERT INTO hms_event (event_type, pid, encounter, facility_id, actor_id, effective_time, recorded_time, payload, status)
                 VALUES ('NEWBORN_REGISTERED', ?, ?, 1, ?, NOW(), NOW(), ?, 'published')",
                [$newPid, $newEncId, $userId, json_encode(['mother_pid' => $motherPid, 'delivery_id' => $deliveryId])]
            );
        }

        return ['success' => true, 'newborn_pid' => $newPid, 'newborn_encounter_id' => $newEncId];
    }

    public static function saveApgar(array $data, int $userId): array
    {
        $nbPid = (int)($data['newborn_pid'] ?? 0);
        if ($nbPid <= 0) {
            return ['success' => false, 'error' => 'Newborn patient is required.'];
        }
        $hr = max(0, min(2, (int)($data['heart_rate_score'] ?? 2)));
        $resp = max(0, min(2, (int)($data['respiratory_effort_score'] ?? 2)));
        $tone = max(0, min(2, (int)($data['muscle_tone_score'] ?? 2)));
        $refl = max(0, min(2, (int)($data['reflex_irritability_score'] ?? 2)));
        $col = max(0, min(2, (int)($data['color_score'] ?? 2)));
        $total = $hr + $resp + $tone + $refl + $col;

        sqlStatement(
            "INSERT INTO hms_apgar (newborn_pid, minute_interval, heart_rate_score, respiratory_effort_score, muscle_tone_score, reflex_irritability_score, color_score, total_score, scored_by, scored_at)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, NOW())",
            [$nbPid, $data['minute_interval'] ?? '1_MIN', $hr, $resp, $tone, $refl, $col, $total, $userId]
        );
        return ['success' => true, 'total_score' => $total];
    }

    public static function generateBirthNotification(int $newbornPid, string $countryCode, int $userId): array
    {
        $link = sqlQuery(
            "SELECT l.*, m.fname AS m_fname, m.lname AS m_lname, m.pubpid AS m_mrn,
                    b.fname AS b_fname, b.lname AS b_lname, b.pubpid AS b_mrn, b.DOB, b.sex,
                    d.delivery_time, d.delivery_mode
             FROM hms_newborn_link l
             JOIN patient_data m ON m.pid = l.mother_pid
             JOIN patient_data b ON b.pid = l.newborn_pid
             LEFT JOIN hms_delivery d ON d.delivery_id = l.delivery_id
             WHERE l.newborn_pid = ? LIMIT 1",
            [$newbornPid]
        );
        if (!$link) {
            return ['success' => false, 'error' => 'Newborn link record not found.'];
        }
        $apgarRes = sqlStatement("SELECT minute_interval, total_score FROM hms_apgar WHERE newborn_pid = ?", [$newbornPid]);
        $apgars = [];
        while ($a = sqlFetchArray($apgarRes)) {
            $apgars[$a['minute_interval']] = (int)$a['total_score'];
        }

        $regNo = strtoupper(trim($countryCode ?: 'LC')) . '-BN-' . date('Y') . '-' . str_pad((string)$newbornPid, 5, '0', STR_PAD_LEFT);
        $payload = [
            'registration_number' => $regNo,
            'country_code' => strtoupper(trim($countryCode ?: 'LC')),
            'mother' => ['pid' => (int)$link['mother_pid'], 'mrn' => $link['m_mrn'], 'name' => trim($link['m_fname'] . ' ' . $link['m_lname'])],
            'newborn' => ['pid' => $newbornPid, 'mrn' => $link['b_mrn'], 'name' => trim($link['b_fname'] . ' ' . $link['b_lname']), 'dob' => $link['DOB'], 'sex' => $link['sex']],
            'delivery_time' => $link['delivery_time'],
            'delivery_mode' => $link['delivery_mode'],
            'birth_weight_grams' => (int)$link['birth_weight_grams'],
            'head_circumference_cm' => (float)$link['head_circumference_cm'],
            'apgar_scores' => $apgars,
            'generated_at' => date('Y-m-d H:i:s'),
        ];

        $exists = sqlQuery("SELECT notification_id FROM hms_birth_notification WHERE newborn_pid = ? LIMIT 1", [$newbornPid]);
        if ($exists) {
            sqlStatement("UPDATE hms_birth_notification SET payload_json = ?, generated_at = NOW() WHERE notification_id = ?", [json_encode($payload), (int)$exists['notification_id']]);
        } else {
            sqlStatement(
                "INSERT INTO hms_birth_notification (newborn_pid, registration_number, country_code, payload_json, generated_by, generated_at)
                 VALUES (?, ?, ?, ?, ?, NOW())",
                [$newbornPid, $regNo, $payload['country_code'], json_encode($payload), $userId]
            );
        }
        return ['success' => true, 'registration_number' => $regNo];
    }

    public static function getPregnancies(int $pid = 0): array
    {
        $sql = "SELECT p.*, CONCAT(pd.fname, ' ', pd.lname) AS mother_name, pd.pubpid AS mother_mrn
                FROM hms_pregnancy p
                LEFT JOIN patient_data pd ON pd.pid = p.mother_pid";
        $params = [];
        if ($pid > 0) {
            $sql .= " WHERE p.mother_pid = ?";
            $params[] = $pid;
        }
        $sql .= " ORDER BY p.pregnancy_id DESC LIMIT 50";
        $res = sqlStatement($sql, $params);
        $rows = [];
        while ($r = sqlFetchArray($res)) {
            $rows[] = $r;
        }
        return $rows;
    }

    public static function getAntenatalVisits(): array
    {
        $res = sqlStatement(
            "SELECT v.*, CONCAT(pd.fname, ' ', pd.lname) AS mother_name
             FROM hms_antenatal_visit v
             JOIN hms_pregnancy p ON p.pregnancy_id = v.pregnancy_id
             LEFT JOIN patient_data pd ON pd.pid = p.mother_pid
             ORDER BY v.visit_date DESC LIMIT 50"
        );
        $rows = [];
        while ($r = sqlFetchArray($res)) {
            $rows[] = $r;
        }
        return $rows;
    }

    public static function getPartogramEntries(): array
    {
        $res = sqlStatement(
            "SELECT pg.*, CONCAT(pd.fname, ' ', pd.lname) AS mother_name
             FROM hms_partogram_entry pg
             JOIN hms_pregnancy p ON p.pregnancy_id = pg.pregnancy_id
             LEFT JOIN patient_data pd ON pd.pid = p.mother_pid
             ORDER BY pg.recorded_at DESC LIMIT 50"
        );
        $rows = [];
        while ($r = sqlFetchArray($res)) {
            $rows[] = $r;
        }
        return $rows;
    }

    public static function getDeliveries(): array
    {
        $res = sqlStatement(
            "SELECT d.*, p.mother_pid, CONCAT(pd.fname, ' ', pd.lname) AS mother_name
             FROM hms_delivery d
             JOIN hms_pregnancy p ON p.pregnancy_id = d.pregnancy_id
             LEFT JOIN patient_data pd ON pd.pid = p.mother_pid
             ORDER BY d.delivery_time DESC LIMIT 50"
        );
        $rows = [];
        while ($r = sqlFetchArray($res)) {
            $rows[] = $r;
        }
        return $rows;
    }

    public static function getNewborns(): array
    {
        $res = sqlStatement(
            "SELECT l.*, CONCAT(m.fname, ' ', m.lname) AS mother_name,
                    CONCAT(b.fname, ' ', b.lname) AS newborn_name, b.pubpid AS newborn_mrn,
                    bn.registration_number
             FROM hms_newborn_link l
             LEFT JOIN patient_data m ON m.pid = l.mother_pid
             LEFT JOIN patient_data b ON b.pid = l.newborn_pid
             LEFT JOIN hms_birth_notification bn ON bn.newborn_pid = l.newborn_pid
             ORDER BY l.link_id DESC LIMIT 50"
        );
        $rows = [];
        while ($r = sqlFetchArray($res)) {
            $rows[] = $r;
        }
        return $rows;
    }

    public static function getApgarScores(): array
    {
        $res = sqlStatement(
            "SELECT a.*, CONCAT(b.fname, ' ', b.lname) AS newborn_name
             FROM hms_apgar a
             LEFT JOIN patient_data b ON b.pid = a.newborn_pid
             ORDER BY a.scored_at DESC LIMIT 50"
        );
        $rows = [];
        while ($r = sqlFetchArray($res)) {
            $rows[] = $r;
        }
        return $rows;
    }

    public static function getObsReports(): array
    {
        $byMode = [];
        $res = sqlStatement("SELECT delivery_mode, COUNT(*) AS cnt FROM hms_delivery GROUP BY delivery_mode");
        while ($r = sqlFetchArray($res)) {
            $byMode[$r['delivery_mode']] = (int)$r['cnt'];
        }
        $nbCount = (int)(sqlQuery("SELECT COUNT(*) AS c FROM hms_newborn_link")['c'] ?? 0);
        $bnCount = (int)(sqlQuery("SELECT COUNT(*) AS c FROM hms_birth_notification")['c'] ?? 0);
        return ['by_mode' => $byMode, 'newborns' => $nbCount, 'birth_notifications' => $bnCount];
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
