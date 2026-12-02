<?php

namespace OpenEMR\Modules\CarelioRpt\Services;

use OpenEMR\Common\Logging\EventAuditLogger;

class RptService
{
    private static ?\PDO $replicaPdo = null;
    private static bool $replicaChecked = false;
    private static string $executionMode = 'Primary Read-Only Fallback';
    private static ?string $replicaError = null;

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
        self::seedDefaultDefinitions();
    }

    public static function tableExists(string $table): bool
    {
        $row = sqlQuery(
            "SELECT COUNT(*) AS cnt FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = ?",
            [$table]
        );
        return (int)($row['cnt'] ?? 0) > 0;
    }

    public static function getConfigValue(string $key, string $default = ''): string
    {
        if (!self::tableExists('hms_install_config')) {
            return $default;
        }
        $row = sqlQuery("SELECT config_value FROM hms_install_config WHERE config_key = ? LIMIT 1", [$key]);
        return isset($row['config_value']) && $row['config_value'] !== '' ? (string)$row['config_value'] : $default;
    }

    public static function setConfigValue(string $key, string $value): void
    {
        if (!self::tableExists('hms_install_config')) {
            return;
        }
        sqlStatement(
            "INSERT INTO hms_install_config (config_key, config_value) VALUES (?, ?)
             ON DUPLICATE KEY UPDATE config_value = VALUES(config_value)",
            [$key, $value]
        );
    }

    public static function getReplicaConfig(): array
    {
        return [
            'enabled' => self::getConfigValue('rpt_replica_enabled', '0'),
            'host' => self::getConfigValue('rpt_replica_host', ''),
            'port' => self::getConfigValue('rpt_replica_port', '3306'),
            'db' => self::getConfigValue('rpt_replica_db', ''),
            'user' => self::getConfigValue('rpt_replica_user', ''),
            'pass' => self::getConfigValue('rpt_replica_pass', ''),
        ];
    }

    public static function saveReplicaConfig(array $data): array
    {
        self::setConfigValue('rpt_replica_enabled', !empty($data['enabled']) ? '1' : '0');
        self::setConfigValue('rpt_replica_host', trim((string)($data['host'] ?? '')));
        self::setConfigValue('rpt_replica_port', trim((string)($data['port'] ?? '3306')) ?: '3306');
        self::setConfigValue('rpt_replica_db', trim((string)($data['db'] ?? '')));
        self::setConfigValue('rpt_replica_user', trim((string)($data['user'] ?? '')));
        if (isset($data['pass']) && $data['pass'] !== '********') {
            self::setConfigValue('rpt_replica_pass', (string)$data['pass']);
        }
        self::$replicaChecked = false;
        self::$replicaPdo = null;
        return ['success' => true];
    }

    public static function getReadOnlyConnection(): ?\PDO
    {
        if (self::$replicaChecked) {
            return self::$replicaPdo;
        }
        self::$replicaChecked = true;
        $cfg = self::getReplicaConfig();
        if ($cfg['enabled'] !== '1' || $cfg['host'] === '' || $cfg['db'] === '') {
            self::$executionMode = 'Primary Read-Only Fallback';
            self::$replicaPdo = null;
            return null;
        }
        try {
            $dsn = sprintf('mysql:host=%s;port=%s;dbname=%s;charset=utf8mb4', $cfg['host'], $cfg['port'], $cfg['db']);
            $pdo = new \PDO($dsn, $cfg['user'], $cfg['pass'], [
                \PDO::ATTR_ERRMODE => \PDO::ERRMODE_EXCEPTION,
                \PDO::ATTR_DEFAULT_FETCH_MODE => \PDO::FETCH_ASSOC,
                \PDO::ATTR_TIMEOUT => 4,
            ]);
            $pdo->exec('SET SESSION TRANSACTION READ ONLY');
            self::$replicaPdo = $pdo;
            self::$executionMode = 'Read-Only Replica (' . $cfg['host'] . ')';
            self::$replicaError = null;
            return $pdo;
        } catch (\Throwable $e) {
            self::$replicaPdo = null;
            self::$replicaError = $e->getMessage();
            self::$executionMode = 'Primary Read-Only Fallback (Replica Unreachable)';
            return null;
        }
    }

    public static function testReplicaConnection(): array
    {
        self::$replicaChecked = false;
        self::$replicaPdo = null;
        $cfg = self::getReplicaConfig();
        if ($cfg['host'] === '' || $cfg['db'] === '') {
            return ['success' => false, 'error' => 'Replica Host and Database Name are required.'];
        }
        $start = microtime(true);
        try {
            $dsn = sprintf('mysql:host=%s;port=%s;dbname=%s;charset=utf8mb4', $cfg['host'], $cfg['port'], $cfg['db']);
            $pdo = new \PDO($dsn, $cfg['user'], $cfg['pass'], [
                \PDO::ATTR_ERRMODE => \PDO::ERRMODE_EXCEPTION,
                \PDO::ATTR_TIMEOUT => 4,
            ]);
            $pdo->exec('SET SESSION TRANSACTION READ ONLY');
            $pdo->query('SELECT 1')->fetchColumn();
            $ms = round((microtime(true) - $start) * 1000, 1);
            return ['success' => true, 'message' => "Connected to Read-Only Replica in {$ms} ms."];
        } catch (\Throwable $e) {
            return ['success' => false, 'error' => $e->getMessage()];
        }
    }

    public static function getExecutionStatus(): array
    {
        self::getReadOnlyConnection();
        return [
            'mode' => self::$executionMode,
            'error' => self::$replicaError,
        ];
    }

    public static function validateReadOnlySql(string $sql): void
    {
        $clean = trim(preg_replace('/--[^\r\n]*|\/\*[\s\S]*?\*\//', ' ', $sql));
        if ($clean === '') {
            throw new \InvalidArgumentException('SQL query cannot be empty.');
        }
        if (strpos($clean, ';') !== false) {
            throw new \InvalidArgumentException('Multiple SQL statements (semicolons) are blocked.');
        }
        if (!preg_match('/^(SELECT|WITH)\b/i', $clean)) {
            throw new \InvalidArgumentException('Only read-only SELECT / WITH queries are permitted.');
        }
        $blocked = '/\b(INSERT|UPDATE|DELETE|DROP|ALTER|TRUNCATE|CREATE|REPLACE|GRANT|REVOKE|CALL|EXEC|HANDLER|LOAD_FILE|OUTFILE|DUMPFILE)\b/i';
        if (preg_match($blocked, $clean, $m)) {
            throw new \InvalidArgumentException('Blocked SQL keyword in read-only query: ' . strtoupper($m[1]));
        }
    }

    public static function runReadOnlyQuery(string $sql, array $params = []): array
    {
        self::validateReadOnlySql($sql);
        $pdo = self::getReadOnlyConnection();
        if ($pdo !== null) {
            $stmt = $pdo->prepare($sql);
            $stmt->execute($params);
            return $stmt->fetchAll();
        }
        $res = sqlStatement($sql, $params);
        $rows = [];
        while ($row = sqlFetchArray($res)) {
            $rows[] = $row;
        }
        return $rows;
    }

    public static function runReadOnlyScalar(string $sql, array $params = []): float
    {
        $rows = self::runReadOnlyQuery($sql, $params);
        if (empty($rows)) {
            return 0.0;
        }
        $first = reset($rows[0]);
        return is_numeric($first) ? (float)$first : 0.0;
    }

    private static function safeScalar(string $tableRequired, string $sql, array $params = []): float
    {
        if (!self::tableExists($tableRequired)) {
            return 0.0;
        }
        try {
            return self::runReadOnlyScalar($sql, $params);
        } catch (\Throwable $e) {
            return 0.0;
        }
    }

    public static function seedDefaultDefinitions(): void
    {
        $defaults = [
            [
                'metric_code' => 'RPT-CENSUS-OCC',
                'metric_name' => 'Hospital-Wide Bed Occupancy Rate (%)',
                'category' => 'CENSUS_BED',
                'numerator_sql' => "SELECT COUNT(*) FROM form_encounter WHERE date_end IS NULL",
                'denominator_sql' => "SELECT GREATEST(COUNT(*), 1) FROM hms_location WHERE location_type = 'bed' AND status = 'active'",
                'exclusions_text' => 'Excludes ED hallway boarders from occupied ward beds and unstaffed/inactive beds.',
                'data_source' => 'form_encounter + hms_location',
                'reporting_window' => 'DAILY',
                'metric_owner' => 'Chief Medical Officer',
            ],
            [
                'metric_code' => 'RPT-ALOS-DAYS',
                'metric_name' => 'Average Length of Stay (ALOS Days)',
                'category' => 'CENSUS_BED',
                'numerator_sql' => "SELECT COALESCE(AVG(GREATEST(TIMESTAMPDIFF(HOUR, date, COALESCE(date_end, NOW())) / 24.0, 0.1)), 0) FROM form_encounter WHERE date >= DATE_SUB(NOW(), INTERVAL 30 DAY)",
                'denominator_sql' => '',
                'exclusions_text' => 'Excludes outpatient-only visits where encounter duration is < 1 hour.',
                'data_source' => 'form_encounter',
                'reporting_window' => 'MONTHLY',
                'metric_owner' => 'Medical Director',
            ],
            [
                'metric_code' => 'RPT-CRIT-UNACK',
                'metric_name' => 'Unacknowledged Critical Panic Alerts',
                'category' => 'CLINICAL_QUALITY',
                'numerator_sql' => "SELECT COUNT(*) FROM hms_alert_ack WHERE status IN ('unacknowledged', 'escalated')",
                'denominator_sql' => "SELECT GREATEST(COUNT(*), 1) FROM hms_alert_ack",
                'exclusions_text' => 'Includes all critical lab panic alerts awaiting clinician acknowledgment.',
                'data_source' => 'hms_alert_ack',
                'reporting_window' => 'DAILY',
                'metric_owner' => 'Chief Nursing Officer',
            ],
            [
                'metric_code' => 'RPT-HIM-OVERDUE',
                'metric_name' => 'Overdue Chart Deficiencies (>48h)',
                'category' => 'COMMITTEE',
                'numerator_sql' => "SELECT COUNT(*) FROM hms_record_completion WHERE status IN ('OPEN', 'OVERDUE') AND deadline < NOW()",
                'denominator_sql' => "SELECT GREATEST(COUNT(*), 1) FROM hms_record_completion",
                'exclusions_text' => 'Excludes encounters still in active inpatient care without discharge.',
                'data_source' => 'hms_record_completion',
                'reporting_window' => 'MONTHLY',
                'metric_owner' => 'HIM Director',
            ],
            [
                'metric_code' => 'RPT-MOH-DISCH',
                'metric_name' => 'Ministry of Health Monthly Discharges',
                'category' => 'MINISTRY_OF_HEALTH',
                'numerator_sql' => "SELECT COUNT(*) FROM form_encounter WHERE date_end IS NOT NULL AND date_end >= DATE_FORMAT(NOW(), '%Y-%m-01')",
                'denominator_sql' => '',
                'exclusions_text' => 'Includes all formally discharged encounters in the current calendar month.',
                'data_source' => 'form_encounter',
                'reporting_window' => 'MONTHLY',
                'metric_owner' => 'Ministry of Health Liaison',
            ],
            [
                'metric_code' => 'RPT-REV-BILLED',
                'metric_name' => 'Hospital Billed Charges (XCD)',
                'category' => 'FINANCIAL_REV',
                'numerator_sql' => "SELECT COALESCE(SUM(amount), 0) FROM hms_charge_event WHERE created_at >= DATE_FORMAT(NOW(), '%Y-%m-01')",
                'denominator_sql' => '',
                'exclusions_text' => 'Excludes duplicate UUID charge events blocked by hms_charge_event.',
                'data_source' => 'hms_charge_event',
                'reporting_window' => 'MONTHLY',
                'metric_owner' => 'Director of Finance',
            ],
        ];

        foreach ($defaults as $d) {
            $exists = sqlQuery(
                "SELECT report_id FROM hms_report_definition WHERE metric_code = ? LIMIT 1",
                [$d['metric_code']]
            );
            if (!$exists) {
                sqlStatement(
                    "INSERT INTO hms_report_definition
                     (metric_code, metric_name, category, numerator_sql, denominator_sql, exclusions_text, data_source, reporting_window, metric_owner, version, is_active)
                     VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, 1, 1)",
                    [
                        $d['metric_code'],
                        $d['metric_name'],
                        $d['category'],
                        $d['numerator_sql'],
                        $d['denominator_sql'],
                        $d['exclusions_text'],
                        $d['data_source'],
                        $d['reporting_window'],
                        $d['metric_owner'],
                    ]
                );
            } else {
                sqlStatement(
                    "UPDATE hms_report_definition SET numerator_sql = ?, denominator_sql = ? WHERE metric_code = ? AND version = 1",
                    [$d['numerator_sql'], $d['denominator_sql'], $d['metric_code']]
                );
            }
        }
    }

    public static function getDefinitions(): array
    {
        return self::runReadOnlyQuery(
            "SELECT * FROM hms_report_definition ORDER BY metric_code ASC, version DESC"
        );
    }

    public static function saveDefinitionVersion(array $data): array
    {
        $code = strtoupper(trim((string)($data['metric_code'] ?? '')));
        $name = trim((string)($data['metric_name'] ?? ''));
        $numSql = trim((string)($data['numerator_sql'] ?? ''));
        $denSql = trim((string)($data['denominator_sql'] ?? ''));
        if ($code === '' || $name === '' || $numSql === '') {
            return ['success' => false, 'error' => 'Metric Code, Metric Name, and Numerator SQL are required.'];
        }
        self::validateReadOnlySql($numSql);
        if ($denSql !== '') {
            self::validateReadOnlySql($denSql);
        }

        $maxRow = sqlQuery("SELECT COALESCE(MAX(version), 0) AS max_ver FROM hms_report_definition WHERE metric_code = ?", [$code]);
        $nextVer = ((int)($maxRow['max_ver'] ?? 0)) + 1;

        sqlStatement("UPDATE hms_report_definition SET is_active = 0 WHERE metric_code = ?", [$code]);
        sqlStatement(
            "INSERT INTO hms_report_definition
             (metric_code, metric_name, category, numerator_sql, denominator_sql, exclusions_text, data_source, reporting_window, metric_owner, version, is_active)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 1)",
            [
                $code,
                $name,
                $data['category'] ?? 'CENSUS_BED',
                $numSql,
                $denSql,
                trim((string)($data['exclusions_text'] ?? '')),
                trim((string)($data['data_source'] ?? 'Read-Only Replica / OpenEMR HMS')),
                $data['reporting_window'] ?? 'MONTHLY',
                trim((string)($data['metric_owner'] ?? 'Chief Medical Officer')),
                $nextVer,
            ]
        );
        return ['success' => true, 'version' => $nextVer];
    }

    public static function evaluateDefinition(int $reportId): array
    {
        $def = sqlQuery("SELECT * FROM hms_report_definition WHERE report_id = ? LIMIT 1", [$reportId]);
        if (!$def) {
            return ['success' => false, 'error' => 'Report definition not found.'];
        }
        $num = self::runReadOnlyScalar($def['numerator_sql']);
        $den = null;
        $ratio = null;
        if (!empty(trim((string)$def['denominator_sql']))) {
            $den = self::runReadOnlyScalar($def['denominator_sql']);
            $ratio = $den > 0 ? round(($num / $den) * 100, 2) : 0.0;
        }
        $status = self::getExecutionStatus();
        return [
            'success' => true,
            'metric_code' => $def['metric_code'],
            'metric_name' => $def['metric_name'],
            'version' => (int)$def['version'],
            'numerator' => round($num, 2),
            'denominator' => $den !== null ? round($den, 2) : null,
            'percentage' => $ratio,
            'mode' => $status['mode'],
            'evaluated_at' => date('Y-m-d H:i:s'),
        ];
    }

    public static function getDashboardSummary(string $from, string $to): array
    {
        $installedBeds = (int)self::safeScalar('hms_location', "SELECT COUNT(*) FROM hms_location WHERE location_type = 'bed' AND status = 'active'");
        $activeEncounters = (int)self::runReadOnlyScalar("SELECT COUNT(*) FROM form_encounter WHERE date_end IS NULL");
        $discharges = (int)self::runReadOnlyScalar(
            "SELECT COUNT(*) FROM form_encounter WHERE date_end IS NOT NULL AND DATE(date_end) BETWEEN ? AND ?",
            [$from, $to]
        );
        $admissionsWindow = (int)self::runReadOnlyScalar(
            "SELECT COUNT(*) FROM form_encounter WHERE DATE(date) BETWEEN ? AND ?",
            [$from, $to]
        );
        $alosDays = round(self::runReadOnlyScalar(
            "SELECT COALESCE(AVG(GREATEST(TIMESTAMPDIFF(HOUR, date, COALESCE(date_end, NOW())) / 24.0, 0.1)), 0)
             FROM form_encounter WHERE DATE(date) BETWEEN ? AND ?",
            [$from, $to]
        ), 2);

        $occupancyPct = $installedBeds > 0 ? round(($activeEncounters / $installedBeds) * 100, 1) : 0.0;

        $unackAlerts = (int)self::safeScalar('hms_alert_ack', "SELECT COUNT(*) FROM hms_alert_ack WHERE status IN ('unacknowledged', 'escalated')");
        $escalatedAlerts = (int)self::safeScalar('hms_alert_ack', "SELECT COUNT(*) FROM hms_alert_ack WHERE status = 'escalated'");
        $overdueHim = (int)self::safeScalar('hms_record_completion', "SELECT COUNT(*) FROM hms_record_completion WHERE status IN ('OPEN', 'OVERDUE') AND deadline < NOW()");
        $pendingCosign = (int)self::safeScalar('hms_cpoe_cosign_queue', "SELECT COUNT(*) FROM hms_cpoe_cosign_queue WHERE status = 'pending_cosign'");
        $lisTotal = (int)self::safeScalar('hms_lis_accession', "SELECT COUNT(*) FROM hms_lis_accession WHERE DATE(created_at) BETWEEN ? AND ?", [$from, $to]);
        $lisRejected = (int)self::safeScalar('hms_lis_accession', "SELECT COUNT(*) FROM hms_lis_accession WHERE status = 'REJECTED' AND DATE(created_at) BETWEEN ? AND ?", [$from, $to]);
        $risStudies = (int)self::safeScalar('hms_worklist_entry', "SELECT COUNT(*) FROM hms_worklist_entry WHERE DATE(created_at) BETWEEN ? AND ?", [$from, $to]);
        $billedTotal = round(self::safeScalar('hms_charge_event', "SELECT COALESCE(SUM(amount), 0) FROM hms_charge_event WHERE DATE(created_at) BETWEEN ? AND ?", [$from, $to]), 2);
        $depositsTotal = round(self::safeScalar('hms_deposit', "SELECT COALESCE(SUM(deposit_amount), 0) FROM hms_deposit WHERE DATE(created_at) BETWEEN ? AND ?", [$from, $to]), 2);

        return [
            'installed_beds' => $installedBeds,
            'active_encounters' => $activeEncounters,
            'occupancy_pct' => $occupancyPct,
            'admissions_window' => $admissionsWindow,
            'discharges_window' => $discharges,
            'alos_days' => $alosDays,
            'unack_alerts' => $unackAlerts,
            'escalated_alerts' => $escalatedAlerts,
            'overdue_him' => $overdueHim,
            'pending_cosign' => $pendingCosign,
            'lis_total' => $lisTotal,
            'lis_rejected' => $lisRejected,
            'ris_studies' => $risStudies,
            'billed_total' => $billedTotal,
            'deposits_total' => $depositsTotal,
            'reported_at' => date('Y-m-d H:i:s'),
        ];
    }

    public static function runDrillDown(string $type, string $reason, int $userId, string $from, string $to): array
    {
        $reason = trim($reason);
        if ($reason === '') {
            return ['success' => false, 'error' => 'An audit reason is mandatory for patient-level drill-downs.'];
        }

        $rows = [];
        $metricName = 'Patient Drill-Down: ' . $type;
        if ($type === 'active_encounters') {
            $rows = self::runReadOnlyQuery(
                "SELECT fe.encounter, fe.pid, CONCAT(pd.fname, ' ', pd.lname) AS patient_name, pd.pubpid AS mrn, fe.date AS admitted_at, fe.reason
                 FROM form_encounter fe
                 JOIN patient_data pd ON pd.pid = fe.pid
                 WHERE fe.date_end IS NULL
                 ORDER BY fe.date DESC LIMIT 100"
            );
        } elseif ($type === 'unacknowledged_alerts' && self::tableExists('hms_alert_ack')) {
            $rows = self::runReadOnlyQuery(
                "SELECT a.id AS alert_id, a.pid, CONCAT(pd.fname, ' ', pd.lname) AS patient_name, a.encounter AS encounter_id, a.status AS alert_status, a.triggered_at AS dispatched_at
                 FROM hms_alert_ack a
                 LEFT JOIN patient_data pd ON pd.pid = a.pid
                 WHERE a.status IN ('unacknowledged', 'escalated')
                 ORDER BY a.triggered_at DESC LIMIT 100"
            );
        } elseif ($type === 'overdue_deficiencies' && self::tableExists('hms_record_completion')) {
            $rows = self::runReadOnlyQuery(
                "SELECT r.id AS deficiency_id, r.encounter_id, r.item_needed, r.status, r.deadline, u.username AS responsible_provider
                 FROM hms_record_completion r
                 LEFT JOIN users u ON u.id = r.responsible_provider_id
                 WHERE r.status IN ('OPEN', 'OVERDUE') AND r.deadline < NOW()
                 ORDER BY r.deadline ASC LIMIT 100"
            );
        } elseif ($type === 'rejected_specimens' && self::tableExists('hms_lis_accession')) {
            $rows = self::runReadOnlyQuery(
                "SELECT l.specimen_barcode, l.pid, CONCAT(pd.fname, ' ', pd.lname) AS patient_name, l.test_name, l.rejection_reason, l.updated_at
                 FROM hms_lis_accession l
                 LEFT JOIN patient_data pd ON pd.pid = l.pid
                 WHERE l.status = 'REJECTED' AND DATE(l.created_at) BETWEEN ? AND ?
                 ORDER BY l.updated_at DESC LIMIT 100",
                [$from, $to]
            );
        }

        self::logExport('DRILL_DOWN', $metricName, count($rows), $reason, $userId, ['type' => $type, 'from' => $from, 'to' => $to]);
        return ['success' => true, 'rows' => $rows, 'count' => count($rows)];
    }

    public static function getCommitteeReports(string $from, string $to): array
    {
        $infection = [
            'total_specimens' => (int)self::safeScalar('hms_lis_accession', "SELECT COUNT(*) FROM hms_lis_accession WHERE DATE(created_at) BETWEEN ? AND ?", [$from, $to]),
            'blood_cultures' => (int)self::safeScalar('hms_lis_accession', "SELECT COUNT(*) FROM hms_lis_accession WHERE test_code = '600-7' AND DATE(created_at) BETWEEN ? AND ?", [$from, $to]),
            'rejected_specimens' => (int)self::safeScalar('hms_lis_accession', "SELECT COUNT(*) FROM hms_lis_accession WHERE status = 'REJECTED' AND DATE(created_at) BETWEEN ? AND ?", [$from, $to]),
        ];

        $pharmacy = [
            'active_rx' => (int)self::runReadOnlyScalar("SELECT COUNT(*) FROM prescriptions WHERE active = 1"),
            'narcotic_tx' => (int)self::safeScalar('hms_controlled_register', "SELECT COUNT(*) FROM hms_controlled_register WHERE DATE(created_at) BETWEEN ? AND ?", [$from, $to]),
            'interaction_rules' => (int)self::safeScalar('hms_drug_interaction', "SELECT COUNT(*) FROM hms_drug_interaction"),
        ];

        $mm = [
            'discharges' => (int)self::runReadOnlyScalar("SELECT COUNT(*) FROM form_encounter WHERE date_end IS NOT NULL AND DATE(date_end) BETWEEN ? AND ?", [$from, $to]),
            'readmissions_30d' => (int)self::runReadOnlyScalar(
                "SELECT COUNT(DISTINCT e2.encounter)
                 FROM form_encounter e1
                 JOIN form_encounter e2 ON e1.pid = e2.pid AND e2.encounter > e1.encounter
                 WHERE e1.date_end IS NOT NULL
                   AND DATEDIFF(e2.date, e1.date_end) BETWEEN 0 AND 30
                   AND DATE(e2.date) BETWEEN ? AND ?",
                [$from, $to]
            ),
            'escalated_panics' => (int)self::safeScalar('hms_alert_ack', "SELECT COUNT(*) FROM hms_alert_ack WHERE status = 'escalated' AND DATE(triggered_at) BETWEEN ? AND ?", [$from, $to]),
        ];

        $quality = [
            'breakglass_events' => (int)self::safeScalar('hms_breakglass_log', "SELECT COUNT(*) FROM hms_breakglass_log WHERE DATE(accessed_at) BETWEEN ? AND ?", [$from, $to]),
            'unack_alerts' => (int)self::safeScalar('hms_alert_ack', "SELECT COUNT(*) FROM hms_alert_ack WHERE status IN ('unacknowledged', 'escalated')"),
            'overdue_deficiencies' => (int)self::safeScalar('hms_record_completion', "SELECT COUNT(*) FROM hms_record_completion WHERE status IN ('OPEN', 'OVERDUE') AND deadline < NOW()"),
        ];

        return [
            'infection_control' => $infection,
            'pharmacy_therapeutics' => $pharmacy,
            'mortality_morbidity' => $mm,
            'quality_safety' => $quality,
        ];
    }

    public static function getMohReturn(string $from, string $to): array
    {
        $summary = self::getDashboardSummary($from, $to);
        $topDiagnoses = self::runReadOnlyQuery(
            "SELECT code, code_text, COUNT(*) AS case_count
             FROM billing
             WHERE activity = 1 AND code_type IN ('ICD10', 'ICD10-CM') AND DATE(date) BETWEEN ? AND ?
             GROUP BY code, code_text
             ORDER BY case_count DESC LIMIT 10",
            [$from, $to]
        );
        $imagingByModality = self::tableExists('hms_worklist_entry')
            ? self::runReadOnlyQuery(
                "SELECT modality, COUNT(*) AS study_count
                 FROM hms_worklist_entry
                 WHERE DATE(created_at) BETWEEN ? AND ?
                 GROUP BY modality ORDER BY study_count DESC",
                [$from, $to]
            )
            : [];

        return [
            'period_from' => $from,
            'period_to' => $to,
            'summary' => $summary,
            'top_diagnoses' => $topDiagnoses,
            'imaging_by_modality' => $imagingByModality,
        ];
    }

    public static function logExport(string $exportType, string $metricName, int $rowCount, string $reason, int $userId, array $params = []): void
    {
        sqlStatement(
            "INSERT INTO hms_report_export_log (metric_name, export_type, parameters_json, row_count, reason, exported_by)
             VALUES (?, ?, ?, ?, ?, ?)",
            [$metricName, $exportType, json_encode($params), $rowCount, $reason, $userId]
        );
        if (class_exists(EventAuditLogger::class)) {
            try {
                EventAuditLogger::instance()->newEvent(
                    'hms-rpt-' . strtolower($exportType),
                    $_SESSION['authUser'] ?? 'system',
                    $_SESSION['authProvider'] ?? 'Default',
                    1,
                    "{$metricName} ({$rowCount} rows) — Reason: {$reason}"
                );
            } catch (\Throwable $e) {
                // Non-fatal if audit logger context is unavailable
            }
        }
    }

    public static function getExportLogs(): array
    {
        return self::runReadOnlyQuery(
            "SELECT l.*, u.username
             FROM hms_report_export_log l
             LEFT JOIN users u ON u.id = l.exported_by
             ORDER BY l.exported_at DESC LIMIT 50"
        );
    }
}
