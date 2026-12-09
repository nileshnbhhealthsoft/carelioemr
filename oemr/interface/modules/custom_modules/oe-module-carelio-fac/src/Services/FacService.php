<?php

namespace OpenEMR\Modules\CarelioFac\Services;

class FacService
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
        $assets = [
            ['BIO-VENT-01', 'Hamilton C6 ICU Ventilator #1', 'VENTILATOR', 'Hamilton Medical', 'C6', 'SN-HC6-8801', 'ICU', 180, 15],
            ['BIO-DEFIB-01', 'Zoll R-Series Defibrillator #1', 'DEFIBRILLATOR', 'ZOLL', 'R-Series', 'SN-ZOL-2041', 'Emergency Dept', 90, -5],
            ['FAC-GEN-01', 'Caterpillar 500kVA Backup Generator', 'GENERATOR', 'Caterpillar', 'C15', 'SN-CAT-5009', 'Main Power Plant', 30, 7],
            ['FAC-O2-01', 'Medical Oxygen Manifold & Bulk Tank', 'GAS_SYSTEM', 'AirLiquide', 'O2-MX', 'SN-O2-101', 'Central Gas Room', 90, 45],
        ];
        foreach ($assets as [$tag, $name, $cat, $mfg, $model, $sn, $loc, $intDays, $offsetDays]) {
            $ex = sqlQuery("SELECT asset_id FROM hms_asset WHERE asset_tag = ? LIMIT 1", [$tag]);
            if (!$ex) {
                $due = date('Y-m-d', strtotime("{$offsetDays} days"));
                sqlStatement(
                    "INSERT INTO hms_asset (asset_tag, asset_name, category, manufacturer, model, serial_number, location_label, calibration_interval_days, next_due_date, status)
                     VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, 'ACTIVE')",
                    [$tag, $name, $cat, $mfg, $model, $sn, $loc, $intDays, $due]
                );
                $aid = (int)sqlGetLastInsertId();
                $mStatus = $offsetDays < 0 ? 'OVERDUE' : 'SCHEDULED';
                sqlStatement(
                    "INSERT INTO hms_maintenance_schedule (asset_id, task_type, due_date, status) VALUES (?, 'Preventive Calibration', ?, ?)",
                    [$aid, $due, $mStatus]
                );
            }
        }
    }

    public static function advanceCleaningTask(int $taskId, string $nextStatus, int $userId): array
    {
        $task = sqlQuery("SELECT * FROM hms_task WHERE task_id = ? LIMIT 1", [$taskId]);
        if (!$task) {
            return ['success' => false, 'error' => 'Cleaning task not found.'];
        }
        $bedId = (int)$task['bed_id'];
        if ($nextStatus === 'INSPECTED') {
            sqlStatement("UPDATE hms_task SET status = 'INSPECTED', completed_at = COALESCE(completed_at, NOW()), assigned_housekeeper_id = ? WHERE task_id = ?", [$userId, $taskId]);
            if (self::tableExists('hms_bed_state') && self::tableExists('hms_bed')) {
                sqlStatement("UPDATE hms_bed_state SET released_at = NOW() WHERE bed_id = ? AND blocking_reason = 'HOUSEKEEPING' AND released_at IS NULL", [$bedId]);
                // Acceptance Test #2: Cleaning completion does NOT clear a MAINTENANCE or INFECTION_CONTROL block
                $otherBlock = sqlQuery("SELECT blocking_reason FROM hms_bed_state WHERE bed_id = ? AND released_at IS NULL LIMIT 1", [$bedId]);
                if (!$otherBlock) {
                    sqlStatement("UPDATE hms_bed SET current_status = 'READY' WHERE bed_id = ? AND current_status <> 'OCCUPIED'", [$bedId]);
                } elseif ($otherBlock['blocking_reason'] === 'MAINTENANCE') {
                    sqlStatement("UPDATE hms_bed SET current_status = 'MAINTENANCE_BLOCKED' WHERE bed_id = ?", [$bedId]);
                } elseif ($otherBlock['blocking_reason'] === 'INFECTION_CONTROL') {
                    sqlStatement("UPDATE hms_bed SET current_status = 'INFECTION_BLOCKED' WHERE bed_id = ?", [$bedId]);
                }
            }
        } elseif ($nextStatus === 'COMPLETED') {
            sqlStatement("UPDATE hms_task SET status = 'COMPLETED', completed_at = NOW(), assigned_housekeeper_id = ? WHERE task_id = ?", [$userId, $taskId]);
            if (self::tableExists('hms_bed')) {
                sqlStatement("UPDATE hms_bed SET current_status = 'AWAITING_INSPECTION' WHERE bed_id = ? AND current_status IN ('AWAITING_CLEANING','CLEANING_IN_PROGRESS')", [$bedId]);
            }
        } else {
            sqlStatement("UPDATE hms_task SET status = 'IN_PROGRESS', assigned_housekeeper_id = ? WHERE task_id = ?", [$userId, $taskId]);
            if (self::tableExists('hms_bed')) {
                sqlStatement("UPDATE hms_bed SET current_status = 'CLEANING_IN_PROGRESS' WHERE bed_id = ? AND current_status = 'AWAITING_CLEANING'", [$bedId]);
            }
        }
        return ['success' => true];
    }

    public static function createWorkOrder(array $data, int $userId): array
    {
        $loc = trim((string)($data['location_label'] ?? ''));
        $desc = trim((string)($data['description'] ?? ''));
        if ($loc === '' || $desc === '') {
            return ['success' => false, 'error' => 'Location and Description are required.'];
        }
        $woNum = 'WO-' . date('Ymd') . '-' . random_int(100, 999);
        sqlStatement(
            "INSERT INTO hms_work_order (wo_number, location_label, asset_id, category, priority, description, requested_by, status, created_at)
             VALUES (?, ?, ?, ?, ?, ?, ?, 'OPEN', NOW())",
            [
                $woNum,
                $loc,
                !empty($data['asset_id']) ? (int)$data['asset_id'] : null,
                $data['category'] ?? 'GENERAL',
                $data['priority'] ?? 'URGENT',
                $desc,
                $userId,
            ]
        );
        return ['success' => true, 'wo_number' => $woNum];
    }

    public static function updateWorkOrderStatus(int $woId, string $status, int $userId): array
    {
        if ($status === 'COMPLETED' || $status === 'CLOSED') {
            sqlStatement("UPDATE hms_work_order SET status = ?, completed_at = NOW(), assigned_to = COALESCE(assigned_to, ?) WHERE wo_id = ?", [$status, $userId, $woId]);
        } else {
            sqlStatement("UPDATE hms_work_order SET status = ?, assigned_to = ? WHERE wo_id = ?", [$status, $userId, $woId]);
        }
        return ['success' => true];
    }

    public static function saveAsset(array $data): array
    {
        $tag = strtoupper(trim((string)($data['asset_tag'] ?? '')));
        $name = trim((string)($data['asset_name'] ?? ''));
        if ($tag === '' || $name === '') {
            return ['success' => false, 'error' => 'Asset Tag and Name are required.'];
        }
        $intDays = max(30, (int)($data['calibration_interval_days'] ?? 180));
        $nextDue = date('Y-m-d', strtotime("+{$intDays} days"));
        sqlStatement(
            "INSERT INTO hms_asset (asset_tag, asset_name, category, manufacturer, serial_number, location_label, calibration_interval_days, next_due_date, status)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, 'ACTIVE')
             ON DUPLICATE KEY UPDATE asset_name = VALUES(asset_name), location_label = VALUES(location_label), category = VALUES(category)",
            [$tag, $name, $data['category'] ?? 'GENERAL', trim((string)($data['manufacturer'] ?? '')), trim((string)($data['serial_number'] ?? '')), trim((string)($data['location_label'] ?? 'Main Hospital')), $intDays, $nextDue]
        );
        return ['success' => true];
    }

    public static function completeCalibration(int $assetId, int $userId, string $notes = ''): array
    {
        $asset = sqlQuery("SELECT * FROM hms_asset WHERE asset_id = ? LIMIT 1", [$assetId]);
        if (!$asset) {
            return ['success' => false, 'error' => 'Asset not found.'];
        }
        $intDays = max(30, (int)$asset['calibration_interval_days']);
        $nextDue = date('Y-m-d', strtotime("+{$intDays} days"));
        sqlStatement("UPDATE hms_maintenance_schedule SET status = 'COMPLETED', completed_at = NOW(), performed_by = ?, notes = ? WHERE asset_id = ? AND status <> 'COMPLETED'", [$userId, $notes ?: 'Calibration Passed', $assetId]);
        sqlStatement("UPDATE hms_asset SET next_due_date = ?, status = 'ACTIVE' WHERE asset_id = ?", [$nextDue, $assetId]);
        sqlStatement("INSERT INTO hms_maintenance_schedule (asset_id, task_type, due_date, status) VALUES (?, 'Preventive Calibration', ?, 'SCHEDULED')", [$assetId, $nextDue]);
        return ['success' => true, 'next_due_date' => $nextDue];
    }

    public static function logWaste(array $data, int $userId): array
    {
        sqlStatement(
            "INSERT INTO hms_waste_log (waste_category, weight_kg, manifest_number, source_ward, logged_by, logged_at)
             VALUES (?, ?, ?, ?, ?, NOW())",
            [$data['waste_category'] ?? 'BIOHAZARD', (float)($data['weight_kg'] ?? 0), trim((string)($data['manifest_number'] ?? '')), trim((string)($data['source_ward'] ?? 'Hospital Wide')), $userId]
        );
        return ['success' => true];
    }

    public static function checkInVisitor(array $data, int $userId): array
    {
        $name = trim((string)($data['visitor_name'] ?? ''));
        $target = trim((string)($data['visiting_ward_or_person'] ?? ''));
        if ($name === '' || $target === '') {
            return ['success' => false, 'error' => 'Visitor Name and Destination are required.'];
        }
        sqlStatement(
            "INSERT INTO hms_visitor_log (visitor_name, id_number, visiting_ward_or_person, badge_number, checked_in_at, logged_by)
             VALUES (?, ?, ?, ?, NOW(), ?)",
            [$name, trim((string)($data['id_number'] ?? '')), $target, trim((string)($data['badge_number'] ?? 'V-' . random_int(100, 999))), $userId]
        );
        return ['success' => true];
    }

    public static function checkOutVisitor(int $visitorId): array
    {
        sqlStatement("UPDATE hms_visitor_log SET checked_out_at = NOW() WHERE visitor_id = ?", [$visitorId]);
        return ['success' => true];
    }

    public static function bookVehicle(array $data, int $userId): array
    {
        $veh = trim((string)($data['vehicle_name'] ?? ''));
        $purpose = trim((string)($data['purpose'] ?? ''));
        if ($veh === '' || $purpose === '') {
            return ['success' => false, 'error' => 'Vehicle and Purpose are required.'];
        }
        $dep = str_replace('T', ' ', trim((string)($data['departure_time'] ?? date('Y-m-d H:i:s'))));
        if (strlen($dep) === 16) {
            $dep .= ':00';
        }
        sqlStatement(
            "INSERT INTO hms_vehicle_booking (vehicle_name, driver_name, purpose, departure_time, status, booked_by)
             VALUES (?, ?, ?, ?, 'BOOKED', ?)",
            [$veh, trim((string)($data['driver_name'] ?? '')), $purpose, $dep, $userId]
        );
        return ['success' => true];
    }

    public static function getCleaningTasks(): array
    {
        $hasBeds = self::tableExists('hms_bed');
        $sql = $hasBeds
            ? "SELECT t.*, b.bed_label, b.current_status AS bed_status FROM hms_task t LEFT JOIN hms_bed b ON b.bed_id = t.bed_id ORDER BY FIELD(t.status,'PENDING','IN_PROGRESS','COMPLETED','INSPECTED'), t.created_at DESC LIMIT 50"
            : "SELECT t.*, CONCAT('Bed #', t.bed_id) AS bed_label, '' AS bed_status FROM hms_task t ORDER BY t.created_at DESC LIMIT 50";
        $res = sqlStatement($sql);
        $rows = [];
        while ($r = sqlFetchArray($res)) {
            $rows[] = $r;
        }
        return $rows;
    }

    public static function getWorkOrders(): array
    {
        $res = sqlStatement(
            "SELECT w.*, a.asset_name, u.username AS req_user
             FROM hms_work_order w
             LEFT JOIN hms_asset a ON a.asset_id = w.asset_id
             LEFT JOIN users u ON u.id = w.requested_by
             ORDER BY FIELD(w.status,'OPEN','IN_PROGRESS','COMPLETED','CLOSED'), FIELD(w.priority,'EMERGENCY','URGENT','ROUTINE'), w.created_at DESC LIMIT 50"
        );
        $rows = [];
        while ($r = sqlFetchArray($res)) {
            $rows[] = $r;
        }
        return $rows;
    }

    public static function getAssets(): array
    {
        $res = sqlStatement("SELECT * FROM hms_asset ORDER BY next_due_date ASC");
        $rows = [];
        while ($r = sqlFetchArray($res)) {
            $rows[] = $r;
        }
        return $rows;
    }

    public static function getWasteLogs(): array
    {
        $res = sqlStatement("SELECT * FROM hms_waste_log ORDER BY logged_at DESC LIMIT 30");
        $rows = [];
        while ($r = sqlFetchArray($res)) {
            $rows[] = $r;
        }
        return $rows;
    }

    public static function getVisitors(): array
    {
        $res = sqlStatement("SELECT * FROM hms_visitor_log ORDER BY checked_in_at DESC LIMIT 30");
        $rows = [];
        while ($r = sqlFetchArray($res)) {
            $rows[] = $r;
        }
        return $rows;
    }

    public static function getVehicleBookings(): array
    {
        $res = sqlStatement("SELECT * FROM hms_vehicle_booking ORDER BY departure_time DESC LIMIT 30");
        $rows = [];
        while ($r = sqlFetchArray($res)) {
            $rows[] = $r;
        }
        return $rows;
    }

    public static function getFacReports(): array
    {
        $openWo = (int)(sqlQuery("SELECT COUNT(*) AS c FROM hms_work_order WHERE status IN ('OPEN','IN_PROGRESS')")['c'] ?? 0);
        $dueMaint = (int)(sqlQuery("SELECT COUNT(*) AS c FROM hms_asset WHERE next_due_date <= DATE_ADD(CURDATE(), INTERVAL 14 DAY)")['c'] ?? 0);
        $pendingClean = (int)(sqlQuery("SELECT COUNT(*) AS c FROM hms_task WHERE status <> 'INSPECTED'")['c'] ?? 0);
        $wasteKg = round((float)(sqlQuery("SELECT COALESCE(SUM(weight_kg), 0) AS w FROM hms_waste_log")['w'] ?? 0), 2);
        return ['open_wo' => $openWo, 'due_maint' => $dueMaint, 'pending_clean' => $pendingClean, 'waste_kg' => $wasteKg];
    }
}
