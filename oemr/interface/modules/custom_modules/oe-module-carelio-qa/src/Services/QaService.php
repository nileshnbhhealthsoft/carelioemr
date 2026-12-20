<?php

namespace OpenEMR\Modules\CarelioQa\Services;

class QaService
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
        $policies = [
            ['POL-IPC-001', 'WHO 5 Moments Hand Hygiene & Isolation Precautions Policy', 'INFECTION_CONTROL', '2.1', 'Infection Preventionist'],
            ['POL-MED-002', 'High-Alert Medication Dual-Signoff & Incident Reporting Standard', 'MEDICATION_SAFETY', '1.4', 'Chief Nursing Officer'],
            ['POL-FALL-003', 'Inpatient Fall Prevention & Root Cause Analysis Protocol', 'FALL_PREVENTION', '1.2', 'Quality & Risk Officer'],
        ];
        foreach ($policies as [$code, $title, $cat, $ver, $owner]) {
            $ex = sqlQuery("SELECT policy_id FROM hms_policy_document WHERE policy_code = ? LIMIT 1", [$code]);
            if (!$ex) {
                sqlStatement(
                    "INSERT INTO hms_policy_document (policy_code, title, category, version, effective_date, next_review_date, owner_role, status)
                     VALUES (?, ?, ?, ?, CURDATE(), DATE_ADD(CURDATE(), INTERVAL 365 DAY), ?, 'ACTIVE')",
                    [$code, $title, $cat, $ver, $owner]
                );
            }
        }
    }

    public static function reportIncident(array $data, int $userId): array
    {
        $desc = trim((string)($data['description'] ?? ''));
        if ($desc === '') {
            return ['success' => false, 'error' => 'Incident description is required.'];
        }
        $pid = !empty($data['pid']) ? (int)$data['pid'] : null;
        $encId = null;
        if ($pid) {
            $encRow = sqlQuery("SELECT encounter FROM form_encounter WHERE pid = ? ORDER BY date DESC LIMIT 1", [$pid]);
            $encId = $encRow ? (int)$encRow['encounter'] : null;
        }
        $code = 'INC-' . date('Ymd') . '-' . random_int(100, 999);
        $type = $data['incident_type'] ?? 'OTHER';
        $sev = $data['severity'] ?? 'MODERATE';

        // Confidential incident record: NEVER alters clinical patient chart (form_encounter / pnotes / lists)
        sqlStatement(
            "INSERT INTO hms_incident (incident_code, pid, encounter_id, incident_type, severity, location_label, description, status, reported_by, occurred_at)
             VALUES (?, ?, ?, ?, ?, ?, ?, 'CAPA_OPEN', ?, NOW())",
            [$code, $pid, $encId, $type, $sev, trim((string)($data['location_label'] ?? 'Inpatient Ward')), $desc, $userId]
        );
        $incId = (int)sqlGetLastInsertId();

        // Acceptance Test #2: Automatically creates a follow-up CAPA task without altering the clinical record
        $capaTitle = trim((string)($data['initial_capa'] ?? '')) ?: "Root Cause Review & Follow-Up for {$code} ({$type})";
        sqlStatement(
            "INSERT INTO hms_corrective_action (incident_id, action_title, owner_user_id, due_date, status)
             VALUES (?, ?, ?, DATE_ADD(CURDATE(), INTERVAL 7 DAY), 'OPEN')",
            [$incId, $capaTitle, $userId]
        );

        return ['success' => true, 'incident_id' => $incId, 'incident_code' => $code];
    }

    public static function updateIncidentRca(int $incidentId, string $rca, string $status): array
    {
        sqlStatement("UPDATE hms_incident SET root_cause_summary = ?, status = ? WHERE incident_id = ?", [trim($rca), $status, $incidentId]);
        return ['success' => true];
    }

    public static function advanceCapa(int $actionId, string $status): array
    {
        if (in_array($status, ['COMPLETED', 'VERIFIED'], true)) {
            sqlStatement("UPDATE hms_corrective_action SET status = ?, completed_at = COALESCE(completed_at, NOW()) WHERE action_id = ?", [$status, $actionId]);
        } else {
            sqlStatement("UPDATE hms_corrective_action SET status = ? WHERE action_id = ?", [$status, $actionId]);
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

    public static function logInfectionCase(array $data, int $userId): array
    {
        $pid = (int)($data['pid'] ?? 0);
        $org = trim((string)($data['organism'] ?? ''));
        if ($pid <= 0 || $org === '') {
            return ['success' => false, 'error' => 'Patient and Organism are required.'];
        }
        $encRow = sqlQuery("SELECT encounter FROM form_encounter WHERE pid = ? ORDER BY date DESC LIMIT 1", [$pid]);
        $encId = (int)($encRow['encounter'] ?? 0);
        $applyIso = !empty($data['auto_isolate']);

        sqlStatement(
            "INSERT INTO hms_infection_case (pid, encounter_id, organism, specimen_source, hai_classification, ward_label, status, flagged_by, detected_at)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, NOW())",
            [
                $pid,
                $encId,
                $org,
                trim((string)($data['specimen_source'] ?? 'Blood Culture')),
                $data['hai_classification'] ?? 'OUTBREAK_WATCH',
                trim((string)($data['ward_label'] ?? 'Inpatient Ward')),
                $applyIso ? 'ISOLATED' : 'ACTIVE_SURVEILLANCE',
                $userId,
            ]
        );
        if ($applyIso) {
            self::addIsolationFlag($pid, $data['precaution_type'] ?? 'CONTACT', $org, $userId);
        }
        return ['success' => true];
    }

    public static function recordAuditCheck(array $data, int $userId): array
    {
        $ward = trim((string)($data['ward_label'] ?? ''));
        $opp = max(1, (int)($data['opportunities_observed'] ?? 10));
        $comp = max(0, min($opp, (int)($data['compliant_count'] ?? 9)));
        $pct = round(($comp / $opp) * 100, 2);
        if ($ward === '') {
            return ['success' => false, 'error' => 'Ward is required.'];
        }
        sqlStatement(
            "INSERT INTO hms_audit_check (audit_type, ward_label, opportunities_observed, compliant_count, compliance_pct, notes, auditor_id, audited_at)
             VALUES (?, ?, ?, ?, ?, ?, ?, NOW())",
            [$data['audit_type'] ?? 'HAND_HYGIENE', $ward, $opp, $comp, $pct, trim((string)($data['notes'] ?? '')), $userId]
        );
        return ['success' => true, 'compliance_pct' => $pct];
    }

    public static function logComplaint(array $data, int $userId): array
    {
        $name = trim((string)($data['complainant_name'] ?? ''));
        $sum = trim((string)($data['summary'] ?? ''));
        if ($name === '' || $sum === '') {
            return ['success' => false, 'error' => 'Complainant Name and Summary are required.'];
        }
        sqlStatement(
            "INSERT INTO hms_complaint (pid, complainant_name, category, summary, status, logged_by, logged_at)
             VALUES (?, ?, ?, ?, 'OPEN', ?, NOW())",
            [!empty($data['pid']) ? (int)$data['pid'] : null, $name, $data['category'] ?? 'CLINICAL_CARE', $sum, $userId]
        );
        return ['success' => true];
    }

    public static function resolveComplaint(int $complaintId, string $notes): array
    {
        sqlStatement("UPDATE hms_complaint SET status = 'RESOLVED', resolution_notes = ? WHERE complaint_id = ?", [trim($notes) ?: 'Resolved', $complaintId]);
        return ['success' => true];
    }

    public static function savePolicy(array $data): array
    {
        $code = strtoupper(trim((string)($data['policy_code'] ?? '')));
        $title = trim((string)($data['title'] ?? ''));
        if ($code === '' || $title === '') {
            return ['success' => false, 'error' => 'Policy Code and Title are required.'];
        }
        sqlStatement(
            "INSERT INTO hms_policy_document (policy_code, title, category, version, effective_date, next_review_date, owner_role, status)
             VALUES (?, ?, ?, ?, CURDATE(), DATE_ADD(CURDATE(), INTERVAL 365 DAY), ?, 'ACTIVE')
             ON DUPLICATE KEY UPDATE title = VALUES(title), version = VALUES(version), category = VALUES(category)",
            [$code, $title, $data['category'] ?? 'ACCREDITATION', trim((string)($data['version'] ?? '1.0')), trim((string)($data['owner_role'] ?? 'Quality Officer'))]
        );
        return ['success' => true];
    }

    public static function getIncidents(): array
    {
        $res = sqlStatement(
            "SELECT i.*, CONCAT(pd.fname, ' ', pd.lname) AS patient_name
             FROM hms_incident i
             LEFT JOIN patient_data pd ON pd.pid = i.pid
             ORDER BY i.occurred_at DESC LIMIT 50"
        );
        $rows = [];
        while ($r = sqlFetchArray($res)) {
            $rows[] = $r;
        }
        return $rows;
    }

    public static function getCorrectiveActions(): array
    {
        $res = sqlStatement(
            "SELECT ca.*, inc.incident_code, inc.incident_type
             FROM hms_corrective_action ca
             JOIN hms_incident inc ON inc.incident_id = ca.incident_id
             ORDER BY FIELD(ca.status,'OPEN','IN_PROGRESS','COMPLETED','VERIFIED'), ca.due_date ASC LIMIT 50"
        );
        $rows = [];
        while ($r = sqlFetchArray($res)) {
            $rows[] = $r;
        }
        return $rows;
    }

    public static function getIsolations(): array
    {
        $res = sqlStatement(
            "SELECT i.*, CONCAT(pd.fname, ' ', pd.lname) AS patient_name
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

    public static function getInfectionCases(): array
    {
        $res = sqlStatement(
            "SELECT ic.*, CONCAT(pd.fname, ' ', pd.lname) AS patient_name
             FROM hms_infection_case ic
             LEFT JOIN patient_data pd ON pd.pid = ic.pid
             ORDER BY ic.detected_at DESC LIMIT 50"
        );
        $rows = [];
        while ($r = sqlFetchArray($res)) {
            $rows[] = $r;
        }
        return $rows;
    }

    public static function getLisCultureFeed(): array
    {
        if (!self::tableExists('hms_lis_accession')) {
            return [];
        }
        $res = sqlStatement(
            "SELECT l.specimen_barcode, l.pid, CONCAT(pd.fname, ' ', pd.lname) AS patient_name, l.test_name, l.status, l.created_at
             FROM hms_lis_accession l
             LEFT JOIN patient_data pd ON pd.pid = l.pid
             WHERE l.test_code = '600-7' OR l.test_name LIKE '%Culture%'
             ORDER BY l.created_at DESC LIMIT 20"
        );
        $rows = [];
        while ($r = sqlFetchArray($res)) {
            $rows[] = $r;
        }
        return $rows;
    }

    public static function getAuditChecks(): array
    {
        $res = sqlStatement("SELECT * FROM hms_audit_check ORDER BY audited_at DESC LIMIT 30");
        $rows = [];
        while ($r = sqlFetchArray($res)) {
            $rows[] = $r;
        }
        return $rows;
    }

    public static function getComplaints(): array
    {
        $res = sqlStatement("SELECT * FROM hms_complaint ORDER BY logged_at DESC LIMIT 30");
        $rows = [];
        while ($r = sqlFetchArray($res)) {
            $rows[] = $r;
        }
        return $rows;
    }

    public static function getPolicies(): array
    {
        $res = sqlStatement("SELECT * FROM hms_policy_document ORDER BY policy_code ASC");
        $rows = [];
        while ($r = sqlFetchArray($res)) {
            $rows[] = $r;
        }
        return $rows;
    }

    public static function getQaReports(): array
    {
        $openInc = (int)(sqlQuery("SELECT COUNT(*) AS c FROM hms_incident WHERE status <> 'CLOSED'")['c'] ?? 0);
        $openCapa = (int)(sqlQuery("SELECT COUNT(*) AS c FROM hms_corrective_action WHERE status IN ('OPEN','IN_PROGRESS')")['c'] ?? 0);
        $activeIso = (int)(sqlQuery("SELECT COUNT(*) AS c FROM hms_isolation_flag WHERE resolved_at IS NULL")['c'] ?? 0);
        $avgHh = round((float)(sqlQuery("SELECT COALESCE(AVG(compliance_pct), 0) AS a FROM hms_audit_check WHERE audit_type = 'HAND_HYGIENE'")['a'] ?? 0), 1);
        return ['open_incidents' => $openInc, 'open_capa' => $openCapa, 'active_isolations' => $activeIso, 'avg_hand_hygiene' => $avgHh];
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
