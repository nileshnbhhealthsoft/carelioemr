<?php

namespace OpenEMR\Modules\CarelioPortal\Services;

class PortalService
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
        self::seedDefaults();
    }

    public static function tableExists(string $table): bool
    {
        $row = sqlQuery(
            "SELECT COUNT(*) AS cnt FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = ?",
            [$table]
        );
        return (int)($row['cnt'] ?? 0) > 0;
    }

    public static function seedDefaults(): void
    {
        $rules = [
            ['RULE-LAB-ROUTINE', 'LAB_RESULT', 'ROUTINE', 0, 0, 'Immediate portal release for routine blood/urine tests.'],
            ['RULE-LAB-ONCOLOGY', 'LAB_RESULT', 'ONCOLOGY_BIOPSY', 48, 1, '48-hour hold + mandatory clinician review for biopsy, oncology, or sensitive labs.'],
            ['RULE-RAD-REPORT', 'RADIOLOGY_REPORT', 'IMAGING', 24, 1, '24-hour hold + clinician review for finalized radiology reports.'],
            ['RULE-CLN-NOTE', 'CLINICAL_NOTE', 'DISCHARGE_SUMMARY', 0, 1, 'Requires clinician sign-off before inpatient/discharge notes appear in portal.'],
        ];

        foreach ($rules as [$code, $cat, $tag, $delay, $rev, $desc]) {
            $exists = sqlQuery("SELECT rule_id FROM hms_portal_share_rule WHERE rule_code = ? LIMIT 1", [$code]);
            if (!$exists) {
                sqlStatement(
                    "INSERT INTO hms_portal_share_rule (rule_code, category, sensitivity_tag, delay_hours, requires_provider_review, description, is_active)
                     VALUES (?, ?, ?, ?, ?, ?, 1)",
                    [$code, $cat, $tag, $delay, $rev, $desc]
                );
            }
        }

        $srvExists = sqlQuery("SELECT survey_id FROM hms_survey WHERE survey_code = 'SRV-INP-DISCH' LIMIT 1");
        if (!$srvExists) {
            $questions = json_encode([
                ['key' => 'overall_care', 'label' => 'Overall Hospital Care Quality (1-5)'],
                ['key' => 'doctor_comm', 'label' => 'Doctor Communication & Explanations (1-5)'],
                ['key' => 'nursing_care', 'label' => 'Nursing Responsiveness & Bedside Care (1-5)'],
                ['key' => 'discharge_clarity', 'label' => 'Clarity of Discharge & Medication Instructions (1-5)'],
                ['key' => 'comments', 'label' => 'Additional Patient / Family Feedback'],
            ]);
            sqlStatement(
                "INSERT INTO hms_survey (survey_code, title, questions_json, is_active)
                 VALUES ('SRV-INP-DISCH', 'Hospital Post-Discharge Patient Satisfaction Survey', ?, 1)",
                [$questions]
            );
        }
    }

    public static function getShareRules(): array
    {
        $res = sqlStatement("SELECT * FROM hms_portal_share_rule ORDER BY category ASC, delay_hours ASC");
        $rows = [];
        while ($r = sqlFetchArray($res)) {
            $rows[] = $r;
        }
        return $rows;
    }

    public static function saveShareRule(array $data): array
    {
        $code = strtoupper(trim((string)($data['rule_code'] ?? '')));
        $cat = $data['category'] ?? 'LAB_RESULT';
        $tag = strtoupper(trim((string)($data['sensitivity_tag'] ?? 'ROUTINE'))) ?: 'ROUTINE';
        $delay = max(0, (int)($data['delay_hours'] ?? 0));
        $rev = !empty($data['requires_provider_review']) ? 1 : 0;
        $desc = trim((string)($data['description'] ?? ''));

        if ($code === '') {
            return ['success' => false, 'error' => 'Rule Code is required.'];
        }

        sqlStatement(
            "INSERT INTO hms_portal_share_rule (rule_code, category, sensitivity_tag, delay_hours, requires_provider_review, description, is_active)
             VALUES (?, ?, ?, ?, ?, ?, 1)
             ON DUPLICATE KEY UPDATE
               category = VALUES(category),
               sensitivity_tag = VALUES(sensitivity_tag),
               delay_hours = VALUES(delay_hours),
               requires_provider_review = VALUES(requires_provider_review),
               description = VALUES(description),
               is_active = 1",
            [$code, $cat, $tag, $delay, $rev, $desc]
        );
        return ['success' => true];
    }

    public static function getPatientRestriction(int $pid, ?int $encounterId = null): ?array
    {
        if (!self::tableExists('hms_restricted_record')) {
            return null;
        }
        $row = sqlQuery(
            "SELECT sensitivity_level, reason FROM hms_restricted_record
             WHERE (record_type = 'patient' AND record_id = ?)
                OR (record_type = 'encounter' AND record_id = ?)
             ORDER BY id DESC LIMIT 1",
            [$pid, (int)$encounterId]
        );
        return $row ?: null;
    }

    public static function queuePortalItem(array $data, int $userId): array
    {
        $pid = (int)($data['pid'] ?? 0);
        $encounterId = !empty($data['encounter_id']) ? (int)$data['encounter_id'] : null;
        $ruleId = (int)($data['rule_id'] ?? 0);
        $title = trim((string)($data['item_title'] ?? ''));
        $refId = trim((string)($data['source_ref_id'] ?? ''));

        if ($pid <= 0 || $title === '') {
            return ['success' => false, 'error' => 'Patient and Item Title are required.'];
        }

        $rule = sqlQuery("SELECT * FROM hms_portal_share_rule WHERE rule_id = ? LIMIT 1", [$ruleId]);
        $category = $rule['category'] ?? ($data['category'] ?? 'LAB_RESULT');
        $delayHours = (int)($rule['delay_hours'] ?? 0);
        $needsReview = (int)($rule['requires_provider_review'] ?? 0);

        $restriction = self::getPatientRestriction($pid, $encounterId);
        $blocked = $restriction ? 1 : 0;

        $availableAt = date('Y-m-d H:i:s', time() + ($delayHours * 3600));
        if ($blocked) {
            $status = 'BLOCKED_RESTRICTED';
        } elseif ($delayHours > 0) {
            $status = 'HELD_DELAY';
        } elseif ($needsReview) {
            $status = 'HELD_REVIEW';
        } else {
            $status = 'RELEASED';
        }

        sqlStatement(
            "INSERT INTO hms_portal_release_queue
             (pid, encounter_id, category, source_ref_id, item_title, rule_id, available_at, blocked_by_restriction, status)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)",
            [$pid, $encounterId, $category, $refId ?: null, $title, $ruleId ?: null, $availableAt, $blocked, $status]
        );

        return [
            'success' => true,
            'status' => $status,
            'blocked_reason' => $restriction ? $restriction['sensitivity_level'] : null,
            'available_at' => $availableAt,
        ];
    }

    public static function providerReleaseItem(int $releaseId, int $userId): array
    {
        $item = sqlQuery("SELECT * FROM hms_portal_release_queue WHERE release_id = ? LIMIT 1", [$releaseId]);
        if (!$item) {
            return ['success' => false, 'error' => 'Queue item not found.'];
        }
        $restriction = self::getPatientRestriction((int)$item['pid'], $item['encounter_id'] ? (int)$item['encounter_id'] : null);
        if ($restriction) {
            sqlStatement(
                "UPDATE hms_portal_release_queue SET blocked_by_restriction = 1, status = 'BLOCKED_RESTRICTED' WHERE release_id = ?",
                [$releaseId]
            );
            return [
                'success' => false,
                'error' => 'Blocked: Patient chart has sensitivity restriction (' . $restriction['sensitivity_level'] . '). Restricted records can never appear in the portal.',
            ];
        }
        sqlStatement(
            "UPDATE hms_portal_release_queue
             SET status = 'RELEASED', provider_reviewed_by = ?, provider_reviewed_at = NOW(), available_at = LEAST(available_at, NOW())
             WHERE release_id = ?",
            [$userId, $releaseId]
        );
        return ['success' => true];
    }

    public static function getReleaseQueue(): array
    {
        $res = sqlStatement(
            "SELECT q.*, CONCAT(pd.fname, ' ', pd.lname) AS patient_name, pd.pubpid AS mrn, r.rule_code, r.delay_hours
             FROM hms_portal_release_queue q
             LEFT JOIN patient_data pd ON pd.pid = q.pid
             LEFT JOIN hms_portal_share_rule r ON r.rule_id = q.rule_id
             ORDER BY q.release_id DESC LIMIT 100"
        );
        $rows = [];
        while ($r = sqlFetchArray($res)) {
            $rows[] = $r;
        }
        return $rows;
    }

    public static function getPatientPortalPreview(int $pid): array
    {
        $patient = sqlQuery(
            "SELECT pid, pubpid, fname, lname, allow_patient_portal, guardiansname, guardianrelationship
             FROM patient_data WHERE pid = ? LIMIT 1",
            [$pid]
        );
        if (!$patient) {
            return ['success' => false, 'error' => 'Patient not found.'];
        }
        $restriction = self::getPatientRestriction($pid, null);
        if ($restriction) {
            return [
                'success' => true,
                'patient' => $patient,
                'restricted' => true,
                'restriction' => $restriction,
                'visible_items' => [],
                'hidden_count' => (int)(sqlQuery("SELECT COUNT(*) AS c FROM hms_portal_release_queue WHERE pid = ?", [$pid])['c'] ?? 0),
            ];
        }
        $res = sqlStatement(
            "SELECT release_id, category, item_title, available_at, status
             FROM hms_portal_release_queue
             WHERE pid = ? AND status = 'RELEASED' AND available_at <= NOW() AND blocked_by_restriction = 0
             ORDER BY release_id DESC",
            [$pid]
        );
        $visible = [];
        while ($r = sqlFetchArray($res)) {
            $visible[] = $r;
        }
        $hiddenRow = sqlQuery(
            "SELECT COUNT(*) AS c FROM hms_portal_release_queue
             WHERE pid = ? AND (status <> 'RELEASED' OR available_at > NOW() OR blocked_by_restriction = 1)",
            [$pid]
        );
        return [
            'success' => true,
            'patient' => $patient,
            'restricted' => false,
            'visible_items' => $visible,
            'hidden_count' => (int)($hiddenRow['c'] ?? 0),
        ];
    }

    public static function getSurveys(): array
    {
        $res = sqlStatement("SELECT * FROM hms_survey WHERE is_active = 1 ORDER BY survey_id ASC");
        $rows = [];
        while ($r = sqlFetchArray($res)) {
            $rows[] = $r;
        }
        return $rows;
    }

    public static function getDischargedEncounters(): array
    {
        $res = sqlStatement(
            "SELECT fe.encounter, fe.pid, fe.date, fe.date_end, CONCAT(pd.fname, ' ', pd.lname) AS patient_name, pd.pubpid AS mrn
             FROM form_encounter fe
             JOIN patient_data pd ON pd.pid = fe.pid
             WHERE fe.date_end IS NOT NULL
             ORDER BY fe.date_end DESC LIMIT 50"
        );
        $rows = [];
        while ($r = sqlFetchArray($res)) {
            $rows[] = $r;
        }
        return $rows;
    }

    public static function submitSurveyResponse(array $data, int $userId): array
    {
        $surveyId = (int)($data['survey_id'] ?? 1);
        $encounterId = (int)($data['encounter_id'] ?? 0);
        if ($encounterId <= 0) {
            return ['success' => false, 'error' => 'Please select a discharged encounter.'];
        }
        $enc = sqlQuery("SELECT pid FROM form_encounter WHERE encounter = ? LIMIT 1", [$encounterId]);
        if (!$enc) {
            return ['success' => false, 'error' => 'Encounter not found.'];
        }
        $s1 = max(1, min(5, (int)($data['overall_care'] ?? 5)));
        $s2 = max(1, min(5, (int)($data['doctor_comm'] ?? 5)));
        $s3 = max(1, min(5, (int)($data['nursing_care'] ?? 5)));
        $s4 = max(1, min(5, (int)($data['discharge_clarity'] ?? 5)));
        $avg = round(($s1 + $s2 + $s3 + $s4) / 4.0, 2);

        $answers = json_encode([
            'overall_care' => $s1,
            'doctor_comm' => $s2,
            'nursing_care' => $s3,
            'discharge_clarity' => $s4,
            'comments' => trim((string)($data['comments'] ?? '')),
        ]);

        sqlStatement(
            "INSERT INTO hms_survey_response (survey_id, pid, encounter_id, answers_json, overall_score, submitted_by, submitted_at)
             VALUES (?, ?, ?, ?, ?, ?, NOW())",
            [$surveyId, (int)$enc['pid'], $encounterId, $answers, $avg, $userId]
        );
        return ['success' => true, 'overall_score' => $avg];
    }

    public static function getSurveyResponses(): array
    {
        $res = sqlStatement(
            "SELECT r.*, s.title AS survey_title, CONCAT(pd.fname, ' ', pd.lname) AS patient_name, pd.pubpid AS mrn
             FROM hms_survey_response r
             LEFT JOIN hms_survey s ON s.survey_id = r.survey_id
             LEFT JOIN patient_data pd ON pd.pid = r.pid
             ORDER BY r.submitted_at DESC LIMIT 50"
        );
        $rows = [];
        while ($r = sqlFetchArray($res)) {
            $rows[] = $r;
        }
        return $rows;
    }

    public static function createRemoteVisitNoteAndRx(array $data, int $userId): array
    {
        $pid = (int)($data['pid'] ?? 0);
        $encounterId = (int)($data['encounter_id'] ?? 0);
        $note = trim((string)($data['remote_note'] ?? ''));
        $drug = trim((string)($data['rx_drug'] ?? ''));
        $dosage = trim((string)($data['rx_dosage'] ?? '1 tab PO BID x 5 days'));

        if ($pid <= 0 || $note === '') {
            return ['success' => false, 'error' => 'Patient and Remote Visit Note are required.'];
        }

        if ($encounterId <= 0) {
            $encRow = sqlQuery("SELECT encounter FROM form_encounter WHERE pid = ? ORDER BY date DESC LIMIT 1", [$pid]);
            $encounterId = (int)($encRow['encounter'] ?? 0);
        }

        $userRow = sqlQuery("SELECT username FROM users WHERE id = ? LIMIT 1", [$userId]);
        $username = $userRow['username'] ?? 'admin';

        // Write remote visit note to OpenEMR pnotes
        sqlStatement(
            "INSERT INTO pnotes (date, body, pid, user, groupname, activity, authorized, title, assigned_to, message_status)
             VALUES (NOW(), ?, ?, ?, 'Default', 1, 1, 'Telehealth Remote Visit Note', ?, 'New')",
            ["[Telehealth Video Visit - Encounter #{$encounterId}] " . $note, $pid, $username, $username]
        );

        $rxId = null;
        if ($drug !== '') {
            sqlStatement(
                "INSERT INTO prescriptions
                 (patient_id, encounter, provider_id, user, date_added, date_modified, start_date, drug, dosage, note, active, txDate, usage_category_title, request_intent_title)
                 VALUES (?, ?, ?, ?, NOW(), NOW(), CURDATE(), ?, ?, 'Telehealth e-Prescription', 1, NOW(), 'Outpatient', 'Order')",
                [$pid, $encounterId, $userId, $username, $drug, $dosage]
            );
            $rxId = sqlGetLastInsertId();
        }

        return ['success' => true, 'encounter_id' => $encounterId, 'rx_id' => $rxId];
    }

    public static function getPortalSettingsStatus(): array
    {
        $keys = [
            'portal_onsite_two_enable' => '1',
            'portal_onsite_two_register' => '1',
            'allow_portal_appointments' => '1',
            'rest_api' => '1',
            'rest_fhir_api' => '1',
            'rest_portal_api' => '1',
            'portal_timeout' => '1800',
        ];
        $globals = [];
        foreach ($keys as $k => $rec) {
            $row = sqlQuery("SELECT gl_value FROM globals WHERE gl_name = ? LIMIT 1", [$k]);
            $globals[$k] = [
                'current' => $row['gl_value'] ?? ($GLOBALS[$k] ?? '0'),
                'recommended' => $rec,
            ];
        }
        $comlink = sqlQuery("SELECT mod_active, mod_directory FROM modules WHERE mod_directory = 'oe-module-comlink-telehealth' LIMIT 1");
        $portalUsers = sqlQuery("SELECT COUNT(*) AS c FROM patient_access_onsite");
        $onsiteMsgs = sqlQuery("SELECT COUNT(*) AS c FROM onsite_messages");
        $avgSurvey = sqlQuery("SELECT COUNT(*) AS cnt, COALESCE(AVG(overall_score), 0) AS avg_score FROM hms_survey_response");

        return [
            'globals' => $globals,
            'comlink_active' => (int)($comlink['mod_active'] ?? 0) === 1,
            'comlink_registered' => !empty($comlink),
            'portal_accounts' => (int)($portalUsers['c'] ?? 0),
            'onsite_messages' => (int)($onsiteMsgs['c'] ?? 0),
            'survey_count' => (int)($avgSurvey['cnt'] ?? 0),
            'survey_avg' => round((float)($avgSurvey['avg_score'] ?? 0), 2),
        ];
    }

    public static function applyRecommendedPortalGlobals(): array
    {
        $recommended = [
            'portal_onsite_two_enable' => '1',
            'portal_onsite_two_register' => '1',
            'allow_portal_appointments' => '1',
            'rest_api' => '1',
            'rest_fhir_api' => '1',
            'rest_portal_api' => '1',
            'portal_timeout' => '1800',
        ];
        foreach ($recommended as $k => $v) {
            $exists = sqlQuery("SELECT gl_name FROM globals WHERE gl_name = ? LIMIT 1", [$k]);
            if ($exists) {
                sqlStatement("UPDATE globals SET gl_value = ? WHERE gl_name = ?", [$v, $k]);
            } else {
                sqlStatement("INSERT INTO globals (gl_name, gl_index, gl_value) VALUES (?, 0, ?)", [$k, $v]);
            }
        }
        return ['success' => true];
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
