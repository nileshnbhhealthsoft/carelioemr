<?php

namespace OpenEMR\Modules\CarelioBill\Services;

class BillingService
{
    private static function publishEvent(string $eventType, int $pid, ?int $encounterId, int $actorId, array $payload): void
    {
        sqlInsert(
            "INSERT INTO `hms_event` (`event_type`, `pid`, `encounter`, `facility_id`, `actor_id`, `effective_time`, `recorded_time`, `payload`, `status`)
             VALUES (?, ?, ?, 1, ?, NOW(), NOW(), ?, 'published')",
            [$eventType, $pid, $encounterId, $actorId, json_encode($payload)]
        );
    }

    public static function generateUuidV4(): string
    {
        $data = random_bytes(16);
        $data[6] = chr((ord($data[6]) & 0x0f) | 0x40);
        $data[8] = chr((ord($data[8]) & 0x3f) | 0x80);
        return vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex($data), 4));
    }

    public static function ensureSchemaAndDefaults(int $userId = 1): void
    {
        sqlStatement("CREATE TABLE IF NOT EXISTS `hms_procedure_service` (
            `id` BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            `snomed_concept_id` BIGINT NULL,
            `internal_service_code` VARCHAR(64) NOT NULL UNIQUE,
            `description` VARCHAR(255) NOT NULL,
            `service_category` ENUM('BED_NIGHT', 'MEDICATION', 'PROCEDURE', 'LAB', 'CONSUMABLE', 'PACKAGE') NOT NULL DEFAULT 'PROCEDURE',
            `base_price` DECIMAL(10,2) NOT NULL DEFAULT 0.00,
            `currency` VARCHAR(10) NOT NULL DEFAULT 'XCD',
            `insurance_billing_code` VARCHAR(64) NULL,
            `is_active` TINYINT(1) NOT NULL DEFAULT 1,
            `created_by` BIGINT NOT NULL DEFAULT 1,
            `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            INDEX `idx_ps_snomed` (`snomed_concept_id`),
            INDEX `idx_ps_cat` (`service_category`),
            INDEX `idx_ps_active` (`is_active`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

        sqlStatement("CREATE TABLE IF NOT EXISTS `hms_package` (
            `id` BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            `package_code` VARCHAR(64) NOT NULL UNIQUE,
            `package_name` VARCHAR(255) NOT NULL,
            `specialty` VARCHAR(100) NULL,
            `total_package_price` DECIMAL(10,2) NOT NULL DEFAULT 0.00,
            `currency` VARCHAR(10) NOT NULL DEFAULT 'XCD',
            `duration_days` INT NOT NULL DEFAULT 1,
            `description` TEXT NULL,
            `is_active` TINYINT(1) NOT NULL DEFAULT 1,
            `created_by` BIGINT NOT NULL DEFAULT 1,
            `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            INDEX `idx_pkg_active` (`is_active`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

        sqlStatement("CREATE TABLE IF NOT EXISTS `hms_package_item` (
            `id` BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            `package_id` BIGINT UNSIGNED NOT NULL,
            `service_id` BIGINT UNSIGNED NOT NULL,
            `quantity_included` INT NOT NULL DEFAULT 1,
            INDEX `idx_pi_pkg` (`package_id`),
            INDEX `idx_pi_svc` (`service_id`),
            CONSTRAINT `fk_pi_package` FOREIGN KEY (`package_id`) REFERENCES `hms_package`(`id`) ON DELETE CASCADE,
            CONSTRAINT `fk_pi_service` FOREIGN KEY (`service_id`) REFERENCES `hms_procedure_service`(`id`) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

        sqlStatement("CREATE TABLE IF NOT EXISTS `hms_charge_event` (
            `id` BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            `charge_uuid` CHAR(36) NOT NULL UNIQUE,
            `pid` BIGINT NOT NULL,
            `encounter_id` BIGINT NOT NULL,
            `service_type` ENUM('BED_NIGHT', 'MEDICATION', 'PROCEDURE', 'LAB', 'CONSUMABLE', 'PACKAGE') NOT NULL DEFAULT 'PROCEDURE',
            `service_code` VARCHAR(64) NULL,
            `description` VARCHAR(255) NOT NULL,
            `source_event_id` VARCHAR(100) NULL,
            `package_id` BIGINT UNSIGNED NULL,
            `quantity` INT NOT NULL DEFAULT 1,
            `amount` DECIMAL(10,2) NOT NULL DEFAULT 0.00,
            `currency` VARCHAR(10) NOT NULL DEFAULT 'XCD',
            `posted_to_ar` TINYINT(1) NOT NULL DEFAULT 0,
            `billing_id` BIGINT NULL,
            `billed_by` BIGINT NOT NULL DEFAULT 1,
            `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            INDEX `idx_ce_pid` (`pid`),
            INDEX `idx_ce_enc` (`encounter_id`),
            INDEX `idx_ce_type` (`service_type`),
            INDEX `idx_ce_src` (`source_event_id`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

        $services = [
            [305351004, 'SVC-BED-WARD', 'General Inpatient Ward Bed (Per Night)', 'BED_NIGHT', 350.00, 'INS-WARD-01'],
            [309904001, 'SVC-BED-ICU', 'Intensive Care Unit (ICU) Bed (Per Night)', 'BED_NIGHT', 1200.00, 'INS-ICU-01'],
            [236973005, 'SVC-OB-DELIVERY', 'Normal Spontaneous Delivery & Labor Suite', 'PROCEDURE', 1450.00, 'INS-OB-SVD'],
            [170254003, 'SVC-NB-CARE', 'Routine Newborn Assessment & Nursery Care', 'PROCEDURE', 350.00, 'INS-NB-01'],
            [80146002, 'SVC-SURG-APP', 'Appendectomy Surgical Procedure', 'PROCEDURE', 3600.00, 'INS-SURG-APP'],
            [399208008, 'SVC-RAD-CXR', 'Chest X-Ray (2 Views)', 'LAB', 180.00, 'INS-RAD-CXR'],
            [104856006, 'SVC-LAB-LACTATE', 'Serum Lactate STAT', 'LAB', 95.00, 'INS-LAB-LAC'],
            [346552002, 'SVC-MED-NS1L', '0.9% Sodium Chloride 1000 mL IV Infusion', 'MEDICATION', 45.00, 'INS-MED-IV'],
        ];

        $serviceIds = [];
        foreach ($services as $s) {
            $ex = sqlQuery("SELECT `id` FROM `hms_procedure_service` WHERE `internal_service_code` = ? LIMIT 1", [$s[1]]);
            if ($ex) {
                $serviceIds[$s[1]] = (int)$ex['id'];
            } else {
                $serviceIds[$s[1]] = (int)sqlInsert(
                    "INSERT INTO `hms_procedure_service` (`snomed_concept_id`, `internal_service_code`, `description`, `service_category`, `base_price`, `currency`, `insurance_billing_code`, `created_by`)
                     VALUES (?, ?, ?, ?, ?, 'XCD', ?, ?)",
                    [$s[0], $s[1], $s[2], $s[3], $s[4], $s[5], $userId]
                );
            }
        }

        $packages = [
            [
                'code' => 'PKG-DELIVERY-SVD',
                'name' => 'Normal Spontaneous Delivery Package (Flat Rate)',
                'specialty' => 'Obstetrics & Maternity',
                'price' => 2400.00,
                'days' => 2,
                'desc' => 'All-inclusive maternity package: 2 ward nights + labor room delivery + routine newborn care.',
                'items' => [['SVC-BED-WARD', 2], ['SVC-OB-DELIVERY', 1], ['SVC-NB-CARE', 1]],
            ],
            [
                'code' => 'PKG-APPENDECTOMY',
                'name' => 'Inpatient Appendectomy Package (Flat Rate)',
                'specialty' => 'General Surgery',
                'price' => 4100.00,
                'days' => 2,
                'desc' => 'All-inclusive surgical package: appendectomy procedure + 2 inpatient ward nights.',
                'items' => [['SVC-SURG-APP', 1], ['SVC-BED-WARD', 2]],
            ],
        ];

        foreach ($packages as $p) {
            $ex = sqlQuery("SELECT `id` FROM `hms_package` WHERE `package_code` = ? LIMIT 1", [$p['code']]);
            if (!$ex) {
                $pkgId = (int)sqlInsert(
                    "INSERT INTO `hms_package` (`package_code`, `package_name`, `specialty`, `total_package_price`, `currency`, `duration_days`, `description`, `created_by`)
                     VALUES (?, ?, ?, ?, 'XCD', ?, ?, ?)",
                    [$p['code'], $p['name'], $p['specialty'], $p['price'], $p['days'], $p['desc'], $userId]
                );
                foreach ($p['items'] as $it) {
                    if (!empty($serviceIds[$it[0]])) {
                        sqlInsert(
                            "INSERT INTO `hms_package_item` (`package_id`, `service_id`, `quantity_included`) VALUES (?, ?, ?)",
                            [$pkgId, $serviceIds[$it[0]], $it[1]]
                        );
                    }
                }
            }
        }
    }

    public static function getServices(bool $onlyActive = false): array
    {
        $where = $onlyActive ? "WHERE `is_active` = 1" : "";
        $rows = sqlStatement("SELECT * FROM `hms_procedure_service` $where ORDER BY `service_category` ASC, `description` ASC");
        $list = [];
        while ($r = sqlFetchArray($rows)) {
            $list[] = $r;
        }
        return $list;
    }

    public static function createService(array $data, int $userId): array
    {
        $code = strtoupper(trim($data['internal_service_code'] ?? ''));
        $desc = trim($data['description'] ?? '');
        $snomed = !empty($data['snomed_concept_id']) ? (int)$data['snomed_concept_id'] : null;
        $cat = $data['service_category'] ?? 'PROCEDURE';
        $price = (float)($data['base_price'] ?? 0);
        $insCode = trim($data['insurance_billing_code'] ?? '');

        if ($code === '' || $desc === '' || $price < 0) {
            return ['success' => false, 'error' => 'Service Code, Description, and valid Base Price are required.'];
        }

        $exists = sqlQuery("SELECT `id` FROM `hms_procedure_service` WHERE `internal_service_code` = ? LIMIT 1", [$code]);
        if ($exists) {
            return ['success' => false, 'error' => "Service code '$code' already exists."];
        }

        $id = (int)sqlInsert(
            "INSERT INTO `hms_procedure_service` (`snomed_concept_id`, `internal_service_code`, `description`, `service_category`, `base_price`, `currency`, `insurance_billing_code`, `created_by`)
             VALUES (?, ?, ?, ?, ?, 'XCD', ?, ?)",
            [$snomed, $code, $desc, $cat, $price, $insCode ?: null, $userId]
        );
        return ['success' => true, 'id' => $id, 'message' => "SNOMED CT Service '$desc' ($code) added."];
    }

    public static function toggleServiceStatus(int $serviceId, int $isActive): array
    {
        sqlStatement("UPDATE `hms_procedure_service` SET `is_active` = ? WHERE `id` = ?", [$isActive ? 1 : 0, $serviceId]);
        return ['success' => true, 'message' => 'Service status updated.'];
    }

    public static function getPackages(): array
    {
        $rows = sqlStatement("SELECT * FROM `hms_package` ORDER BY `id` ASC");
        $list = [];
        while ($p = sqlFetchArray($rows)) {
            $itemRows = sqlStatement(
                "SELECT pi.*, ps.internal_service_code, ps.description, ps.snomed_concept_id, ps.base_price
                 FROM `hms_package_item` pi
                 INNER JOIN `hms_procedure_service` ps ON ps.id = pi.service_id
                 WHERE pi.package_id = ?
                 ORDER BY pi.id ASC",
                [$p['id']]
            );
            $items = [];
            while ($it = sqlFetchArray($itemRows)) {
                $items[] = $it;
            }
            $p['items'] = $items;
            $list[] = $p;
        }
        return $list;
    }

    public static function createPackage(array $data, int $userId): array
    {
        $code = strtoupper(trim($data['package_code'] ?? ''));
        $name = trim($data['package_name'] ?? '');
        $specialty = trim($data['specialty'] ?? '');
        $price = (float)($data['total_package_price'] ?? 0);
        $days = max(1, (int)($data['duration_days'] ?? 1));
        $desc = trim($data['description'] ?? '');
        $serviceIds = $data['service_ids'] ?? [];

        if ($code === '' || $name === '' || $price <= 0) {
            return ['success' => false, 'error' => 'Package Code, Name, and Total Price (> 0) are required.'];
        }
        if (sqlQuery("SELECT `id` FROM `hms_package` WHERE `package_code` = ? LIMIT 1", [$code])) {
            return ['success' => false, 'error' => "Package code '$code' already exists."];
        }

        $pkgId = (int)sqlInsert(
            "INSERT INTO `hms_package` (`package_code`, `package_name`, `specialty`, `total_package_price`, `currency`, `duration_days`, `description`, `created_by`)
             VALUES (?, ?, ?, ?, 'XCD', ?, ?, ?)",
            [$code, $name, $specialty ?: null, $price, $days, $desc ?: null, $userId]
        );

        if (is_array($serviceIds)) {
            foreach ($serviceIds as $sid) {
                $sid = (int)$sid;
                if ($sid > 0) {
                    sqlInsert("INSERT INTO `hms_package_item` (`package_id`, `service_id`, `quantity_included`) VALUES (?, ?, 1)", [$pkgId, $sid]);
                }
            }
        }

        return ['success' => true, 'id' => $pkgId, 'message' => "Bundled Package '$name' created."];
    }

    public static function postChargeEvent(array $data, int $userId): array
    {
        $pid = (int)($data['pid'] ?? 0);
        $encounterId = (int)($data['encounter_id'] ?? 0);
        $chargeUuid = trim($data['charge_uuid'] ?? '');
        if ($chargeUuid === '') {
            $chargeUuid = self::generateUuidV4();
        }
        $sourceEventId = trim($data['source_event_id'] ?? '');
        $serviceType = $data['service_type'] ?? 'PROCEDURE';
        $serviceCode = trim($data['service_code'] ?? '');
        $description = trim($data['description'] ?? '');
        $quantity = max(1, (int)($data['quantity'] ?? 1));
        $amount = (float)($data['amount'] ?? 0);
        $packageId = !empty($data['package_id']) ? (int)$data['package_id'] : null;

        if ($pid <= 0 || $encounterId <= 0 || $description === '' || $amount <= 0) {
            return ['success' => false, 'error' => 'Patient, Encounter, Description, and Amount (> 0) are required.'];
        }

        $dup = sqlQuery("SELECT `id`, `charge_uuid` FROM `hms_charge_event` WHERE `charge_uuid` = ? LIMIT 1", [$chargeUuid]);
        if (!$dup && $sourceEventId !== '') {
            $dup = sqlQuery("SELECT `id`, `charge_uuid` FROM `hms_charge_event` WHERE `source_event_id` = ? LIMIT 1", [$sourceEventId]);
        }
        if ($dup) {
            self::publishEvent('charge_duplicate_rejected', $pid, $encounterId, $userId, [
                'charge_uuid' => $chargeUuid,
                'source_event_id' => $sourceEventId,
                'existing_id' => (int)$dup['id'],
            ]);
            return [
                'success' => false,
                'duplicate' => true,
                'error' => "Duplicate Charge Blocked: UUID/Event '{$chargeUuid}' already billed (#{$dup['id']})."
            ];
        }

        $codeType = $serviceType === 'PACKAGE' ? 'PKG' : 'SNOMED-CT';
        $billingId = (int)sqlInsert(
            "INSERT INTO `billing` (`date`, `code_type`, `code`, `pid`, `provider_id`, `user`, `groupname`, `authorized`, `encounter`, `code_text`, `billed`, `activity`, `units`, `fee`, `notecodes`, `revenue_code`, `chargecat`)
             VALUES (NOW(), ?, ?, ?, ?, ?, 'Default', 1, ?, ?, 0, 1, ?, ?, '', '', ?)",
            [$codeType, $serviceCode ?: 'HMS-SVC', $pid, $userId, $userId, $encounterId, $description, $quantity, $amount, $serviceType]
        );

        $eventId = (int)sqlInsert(
            "INSERT INTO `hms_charge_event` (`charge_uuid`, `pid`, `encounter_id`, `service_type`, `service_code`, `description`, `source_event_id`, `package_id`, `quantity`, `amount`, `currency`, `posted_to_ar`, `billing_id`, `billed_by`)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'XCD', 1, ?, ?)",
            [$chargeUuid, $pid, $encounterId, $serviceType, $serviceCode ?: null, $description, $sourceEventId ?: null, $packageId, $quantity, $amount, $billingId, $userId]
        );

        self::publishEvent('charge_posted', $pid, $encounterId, $userId, [
            'charge_event_id' => $eventId,
            'charge_uuid' => $chargeUuid,
            'billing_id' => $billingId,
            'amount' => $amount,
        ]);

        return ['success' => true, 'id' => $eventId, 'billing_id' => $billingId, 'charge_uuid' => $chargeUuid, 'message' => "Charge posted ($amount XCD, UUID: $chargeUuid) to OpenEMR billing (#$billingId)."];
    }

    public static function applyPackageToEncounter(int $packageId, int $pid, int $encounterId, int $userId, string $chargeUuid = ''): array
    {
        $pkg = sqlQuery("SELECT * FROM `hms_package` WHERE `id` = ? AND `is_active` = 1 LIMIT 1", [$packageId]);
        if (!$pkg) {
            return ['success' => false, 'error' => 'Active package not found.'];
        }
        return self::postChargeEvent([
            'pid' => $pid,
            'encounter_id' => $encounterId,
            'charge_uuid' => $chargeUuid,
            'source_event_id' => $chargeUuid !== '' ? '' : '',
            'service_type' => 'PACKAGE',
            'service_code' => $pkg['package_code'],
            'description' => $pkg['package_name'],
            'package_id' => $packageId,
            'quantity' => 1,
            'amount' => (float)$pkg['total_package_price'],
        ], $userId);
    }

    public static function getChargeLedger(int $limit = 50): array
    {
        $rows = sqlStatement(
            "SELECT ce.*, p.fname, p.lname, p.pubpid
             FROM `hms_charge_event` ce
             LEFT JOIN `patient_data` p ON p.pid = ce.pid
             ORDER BY ce.id DESC
             LIMIT " . (int)$limit
        );
        $list = [];
        while ($r = sqlFetchArray($rows)) {
            $list[] = $r;
        }
        return $list;
    }

    public static function getEncounterBillingSummary(int $encounterId): array
    {
        if ($encounterId <= 0) {
            return ['charges' => [], 'total_billed' => 0.0, 'total_deposits' => 0.0, 'net_balance' => 0.0];
        }
        $enc = sqlQuery("SELECT `pid` FROM `form_encounter` WHERE `encounter` = ? LIMIT 1", [$encounterId]);
        $pid = (int)($enc['pid'] ?? 0);

        $rows = sqlStatement("SELECT * FROM `hms_charge_event` WHERE `encounter_id` = ? ORDER BY `id` DESC", [$encounterId]);
        $charges = [];
        $totalBilled = 0.0;
        while ($r = sqlFetchArray($rows)) {
            $charges[] = $r;
            $totalBilled += (float)$r['amount'];
        }

        $depRow = $pid > 0
            ? sqlQuery("SELECT COALESCE(SUM(`deposit_amount`), 0) AS total_dep FROM `hms_deposit` WHERE `pid` = ?", [$pid])
            : ['total_dep' => 0];
        $totalDep = (float)($depRow['total_dep'] ?? 0);

        return [
            'pid' => $pid,
            'charges' => $charges,
            'total_billed' => $totalBilled,
            'total_deposits' => $totalDep,
            'net_balance' => max(0.0, $totalBilled - $totalDep),
        ];
    }

    public static function getEncountersList(): array
    {
        $rows = sqlStatement(
            "SELECT e.encounter, e.pid, e.date, e.class_code, p.fname, p.lname, p.pubpid
             FROM `form_encounter` e
             INNER JOIN `patient_data` p ON p.pid = e.pid
             ORDER BY e.date DESC, e.encounter DESC
             LIMIT 100"
        );
        $list = [];
        while ($r = sqlFetchArray($rows)) {
            $list[] = $r;
        }
        return $list;
    }

    public static function getBillingReports(): array
    {
        $byCatRows = sqlStatement(
            "SELECT `service_type`, COUNT(*) AS cnt, COALESCE(SUM(`amount`), 0) AS total_amount
             FROM `hms_charge_event`
             GROUP BY `service_type`
             ORDER BY total_amount DESC"
        );
        $byCategory = [];
        $grandTotal = 0.0;
        $totalEvents = 0;
        while ($r = sqlFetchArray($byCatRows)) {
            $byCategory[] = $r;
            $grandTotal += (float)$r['total_amount'];
            $totalEvents += (int)$r['cnt'];
        }

        $dupRow = sqlQuery("SELECT COUNT(*) AS cnt FROM `hms_event` WHERE `event_type` = 'charge_duplicate_rejected'");
        return [
            'by_category' => $byCategory,
            'grand_total' => $grandTotal,
            'total_events' => $totalEvents,
            'duplicates_blocked' => (int)($dupRow['cnt'] ?? 0),
        ];
    }
}
