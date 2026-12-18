<?php

namespace OpenEMR\Modules\CarelioFinHr\Services;

class FinHrService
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
        // Ensure hours_worked column exists if hms_roster_shift was created earlier by ADT slice
        $col = sqlQuery("SELECT COUNT(*) AS c FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = 'hms_roster_shift' AND column_name = 'hours_worked'");
        if ((int)($col['c'] ?? 0) === 0) {
            sqlStatement("ALTER TABLE hms_roster_shift ADD COLUMN hours_worked DECIMAL(4,1) NOT NULL DEFAULT 8.0");
        }
        self::refreshCredentialStatuses();
    }

    public static function tableExists(string $table): bool
    {
        $row = sqlQuery(
            "SELECT COUNT(*) AS cnt FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = ?",
            [$table]
        );
        return (int)($row['cnt'] ?? 0) > 0;
    }

    public static function generateUuid(): string
    {
        $data = random_bytes(16);
        $data[6] = chr((ord($data[6]) & 0x0f) | 0x40);
        $data[8] = chr((ord($data[8]) & 0x3f) | 0x80);
        return vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex($data), 4));
    }

    public static function refreshCredentialStatuses(): void
    {
        sqlStatement(
            "UPDATE hms_staff_credential
             SET status = CASE
                 WHEN status = 'SUSPENDED' THEN 'SUSPENDED'
                 WHEN licence_expiry_date < CURDATE() THEN 'LAPSED'
                 WHEN licence_expiry_date <= DATE_ADD(CURDATE(), INTERVAL 30 DAY) THEN 'EXPIRING_SOON'
                 ELSE 'ACTIVE'
             END"
        );
    }

    public static function saveCredential(array $data, int $adminId): array
    {
        $uid = (int)($data['user_id'] ?? 0);
        $regNo = trim((string)($data['registration_number'] ?? ''));
        $expiry = trim((string)($data['licence_expiry_date'] ?? ''));
        if ($uid <= 0 || $regNo === '' || $expiry === '') {
            return ['success' => false, 'error' => 'Staff Member, Registration #, and Licence Expiry Date are required.'];
        }
        $status = ($expiry < date('Y-m-d')) ? 'LAPSED' : (($expiry <= date('Y-m-d', strtotime('+30 days'))) ? 'EXPIRING_SOON' : 'ACTIVE');
        if (!empty($data['suspend'])) {
            $status = 'SUSPENDED';
        }

        sqlStatement(
            "INSERT INTO hms_staff_credential (user_id, registration_number, practitioner_type, licence_expiry_date, clinical_privileges, status, updated_by)
             VALUES (?, ?, ?, ?, ?, ?, ?)
             ON DUPLICATE KEY UPDATE
               registration_number = VALUES(registration_number),
               practitioner_type = VALUES(practitioner_type),
               licence_expiry_date = VALUES(licence_expiry_date),
               clinical_privileges = VALUES(clinical_privileges),
               status = VALUES(status),
               updated_by = VALUES(updated_by)",
            [
                $uid,
                $regNo,
                $data['practitioner_type'] ?? 'PHYSICIAN',
                $expiry,
                trim((string)($data['clinical_privileges'] ?? 'Standard Inpatient & Outpatient Orders')),
                $status,
                $adminId,
            ]
        );
        return ['success' => true, 'status' => $status];
    }

    public static function checkProviderLicence(int $userId): array
    {
        $row = sqlQuery("SELECT * FROM hms_staff_credential WHERE user_id = ? LIMIT 1", [$userId]);
        if (!$row) {
            return ['valid' => true, 'status' => 'UNREGISTERED_EXEMPT', 'registration_number' => 'N/A'];
        }
        $valid = ($row['status'] !== 'LAPSED' && $row['status'] !== 'SUSPENDED' && $row['licence_expiry_date'] >= date('Y-m-d'));
        return [
            'valid' => $valid,
            'status' => $row['status'],
            'registration_number' => $row['registration_number'],
            'expiry' => $row['licence_expiry_date'],
        ];
    }

    public static function assignRosterShift(array $data, int $adminId): array
    {
        $wardId = (int)($data['ward_location_id'] ?? 0);
        $staffId = (int)($data['assigned_staff_id'] ?? 0);
        $shiftDate = trim((string)($data['shift_date'] ?? date('Y-m-d')));
        $period = $data['shift_period'] ?? 'MORNING';
        $role = $data['role_in_shift'] ?? 'STAFF_NURSE';
        $hours = max(1.0, (float)($data['hours_worked'] ?? 8.0));
        $ratioBedsPerNurse = max(1, (int)($data['beds_per_nurse'] ?? 4));
        $reason = trim((string)($data['reason'] ?? 'Roster shift assignment'));

        if ($wardId <= 0 || $staffId <= 0) {
            return ['success' => false, 'error' => 'Ward and Staff Member are required.'];
        }

        sqlStatement(
            "INSERT INTO hms_roster_shift (ward_location_id, shift_date, shift_period, assigned_staff_id, role_in_shift, hours_worked)
             VALUES (?, ?, ?, ?, ?, ?)",
            [$wardId, $shiftDate, $period, $staffId, $role, $hours]
        );

        // Acceptance Test #2: Automatically update ADT hms_staffed_bed with recorded reason
        if (self::tableExists('hms_staffed_bed')) {
            $shiftType = ($period === 'NIGHT') ? 'NIGHT' : 'DAY';
            $periods = ($shiftType === 'NIGHT') ? "('NIGHT')" : "('MORNING','EVENING')";
            $cntRow = sqlQuery(
                "SELECT COUNT(DISTINCT assigned_staff_id) AS c FROM hms_roster_shift WHERE ward_location_id = ? AND shift_date = ? AND shift_period IN {$periods}",
                [$wardId, $shiftDate]
            );
            $nurseCount = (int)($cntRow['c'] ?? 1);
            $maxBeds = $nurseCount * $ratioBedsPerNurse;
            sqlStatement(
                "INSERT INTO hms_staffed_bed (ward_location_id, shift_date, shift_type, rostered_nurses, max_staffed_beds, override_reason, updated_by)
                 VALUES (?, ?, ?, ?, ?, ?, ?)
                 ON DUPLICATE KEY UPDATE rostered_nurses = VALUES(rostered_nurses), max_staffed_beds = VALUES(max_staffed_beds), override_reason = VALUES(override_reason), updated_by = VALUES(updated_by)",
                [$wardId, $shiftDate, $shiftType, $nurseCount, $maxBeds, $reason, $adminId]
            );
        }

        return ['success' => true];
    }

    public static function generatePayrollRun(string $start, string $end, float $hourlyRateXcd, int $userId): array
    {
        $row = sqlQuery(
            "SELECT COUNT(DISTINCT assigned_staff_id) AS staff_cnt, COALESCE(SUM(hours_worked), 0) AS hrs
             FROM hms_roster_shift WHERE shift_date BETWEEN ? AND ?",
            [$start, $end]
        );
        $staffCnt = (int)($row['staff_cnt'] ?? 0);
        $hrs = (float)($row['hrs'] ?? 0);
        $gross = round($hrs * $hourlyRateXcd, 2);
        $deductions = round($gross * 0.12, 2); // 12% statutory NIS/PAYE estimate
        $net = round($gross - $deductions, 2);

        sqlStatement(
            "INSERT INTO hms_payroll_run (period_start, period_end, staff_count, total_hours, gross_amount_xcd, statutory_deductions_xcd, net_amount_xcd, status, generated_by, generated_at)
             VALUES (?, ?, ?, ?, ?, ?, ?, 'APPROVED', ?, NOW())",
            [$start, $end, $staffCnt, $hrs, $gross, $deductions, $net, $userId]
        );
        return ['success' => true, 'net_xcd' => $net];
    }

    public static function exportToCarelioErp(string $type, int $userId): array
    {
        $uuid = self::generateUuid();
        $records = [];
        $total = 0.0;

        if ($type === 'BILLING_CHARGES' && self::tableExists('hms_charge_event')) {
            $res = sqlStatement("SELECT charge_uuid, pid, encounter_id, service_type, description, amount, currency FROM hms_charge_event ORDER BY created_at DESC LIMIT 200");
            while ($r = sqlFetchArray($res)) {
                $records[] = $r;
                $total += (float)$r['amount'];
            }
        } elseif ($type === 'INV_PAYABLES' && self::tableExists('hms_purchase_order')) {
            $res = sqlStatement("SELECT po_number, vendor_id, item_id, quantity_ordered, unit_cost, status FROM hms_purchase_order ORDER BY created_at DESC LIMIT 200");
            while ($r = sqlFetchArray($res)) {
                $records[] = $r;
                $total += ((int)$r['quantity_ordered'] * (float)$r['unit_cost']);
            }
        } elseif ($type === 'PAYROLL_LEDGER') {
            $res = sqlStatement("SELECT payroll_id, period_start, period_end, staff_count, total_hours, gross_amount_xcd, net_amount_xcd FROM hms_payroll_run ORDER BY generated_at DESC LIMIT 50");
            while ($r = sqlFetchArray($res)) {
                $records[] = $r;
                $total += (float)$r['net_amount_xcd'];
            }
        }

        $payload = json_encode(['batch_uuid' => $uuid, 'export_type' => $type, 'total_xcd' => round($total, 2), 'records' => $records]);
        sqlStatement(
            "INSERT INTO hms_erp_export (batch_uuid, export_type, record_count, total_amount_xcd, payload_json, status, exported_by, exported_at)
             VALUES (?, ?, ?, ?, ?, 'SENT_TO_ERP', ?, NOW())",
            [$uuid, $type, count($records), round($total, 2), $payload, $userId]
        );

        // Push to ADMIN Interface Queue (BILLING_ERP) if installed
        if (self::tableExists('hms_interface_queue')) {
            sqlStatement(
                "INSERT INTO hms_interface_queue (message_uuid, direction, system_name, message_type, raw_payload, status, processed_at, created_by)
                 VALUES (?, 'OUTBOUND', 'BILLING_ERP', 'FHIR_R4', ?, 'COMPLETED', NOW(), ?)",
                [$uuid, $payload, $userId]
            );
        }

        return ['success' => true, 'batch_uuid' => $uuid, 'count' => count($records), 'total' => round($total, 2)];
    }

    public static function getCredentials(): array
    {
        $res = sqlStatement(
            "SELECT sc.*, u.username, u.fname, u.lname
             FROM hms_staff_credential sc
             JOIN users u ON u.id = sc.user_id
             ORDER BY sc.licence_expiry_date ASC"
        );
        $rows = [];
        while ($r = sqlFetchArray($res)) {
            $rows[] = $r;
        }
        return $rows;
    }

    public static function getRosterShifts(): array
    {
        $hasLoc = self::tableExists('hms_location');
        $sql = $hasLoc
            ? "SELECT rs.*, w.name AS ward_name, u.username, u.fname, u.lname
               FROM hms_roster_shift rs
               LEFT JOIN hms_location w ON w.id = rs.ward_location_id
               LEFT JOIN users u ON u.id = rs.assigned_staff_id
               ORDER BY rs.shift_date DESC, rs.roster_id DESC LIMIT 50"
            : "SELECT rs.*, CONCAT('Ward #', rs.ward_location_id) AS ward_name, u.username, u.fname, u.lname
               FROM hms_roster_shift rs
               LEFT JOIN users u ON u.id = rs.assigned_staff_id
               ORDER BY rs.shift_date DESC LIMIT 50";
        $res = sqlStatement($sql);
        $rows = [];
        while ($r = sqlFetchArray($res)) {
            $rows[] = $r;
        }
        return $rows;
    }

    public static function getPayrollRuns(): array
    {
        $res = sqlStatement("SELECT * FROM hms_payroll_run ORDER BY generated_at DESC LIMIT 20");
        $rows = [];
        while ($r = sqlFetchArray($res)) {
            $rows[] = $r;
        }
        return $rows;
    }

    public static function getErpExports(): array
    {
        $res = sqlStatement("SELECT * FROM hms_erp_export ORDER BY exported_at DESC LIMIT 30");
        $rows = [];
        while ($r = sqlFetchArray($res)) {
            $rows[] = $r;
        }
        return $rows;
    }

    public static function getUsers(): array
    {
        $res = sqlStatement("SELECT id, username, fname, lname FROM users WHERE active = 1 AND username <> '' ORDER BY username ASC LIMIT 100");
        $rows = [];
        while ($r = sqlFetchArray($res)) {
            $rows[] = $r;
        }
        return $rows;
    }

    public static function getWards(): array
    {
        if (!self::tableExists('hms_location')) {
            return [['id' => 1, 'name' => 'General Ward']];
        }
        $res = sqlStatement("SELECT id, name FROM hms_location WHERE location_type = 'ward' AND status = 'active' ORDER BY name ASC");
        $rows = [];
        while ($r = sqlFetchArray($res)) {
            $rows[] = $r;
        }
        return $rows ?: [['id' => 1, 'name' => 'General Ward']];
    }

    public static function getFinHrReports(): array
    {
        $expiring = (int)(sqlQuery("SELECT COUNT(*) AS c FROM hms_staff_credential WHERE status IN ('EXPIRING_SOON','LAPSED','SUSPENDED')")['c'] ?? 0);
        $shiftsToday = (int)(sqlQuery("SELECT COUNT(*) AS c FROM hms_roster_shift WHERE shift_date = CURDATE()")['c'] ?? 0);
        $erpBatches = (int)(sqlQuery("SELECT COUNT(*) AS c FROM hms_erp_export")['c'] ?? 0);
        return ['expiring_licences' => $expiring, 'shifts_today' => $shiftsToday, 'erp_batches' => $erpBatches];
    }
}
