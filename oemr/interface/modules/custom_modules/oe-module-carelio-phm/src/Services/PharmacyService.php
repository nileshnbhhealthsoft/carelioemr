<?php

namespace OpenEMR\Modules\CarelioPhm\Services;

class PharmacyService
{
    private static function publishEvent(string $eventType, ?int $pid, ?int $encounterId, int $actorId, array $payload): void
    {
        sqlInsert(
            "INSERT INTO `hms_event` (`event_type`, `pid`, `encounter`, `facility_id`, `actor_id`, `effective_time`, `recorded_time`, `payload`, `status`)
             VALUES (?, ?, ?, 1, ?, NOW(), NOW(), ?, 'published')",
            [$eventType, $pid ?? 0, $encounterId, $actorId, json_encode($payload)]
        );
    }

    public static function ensureSchemaAndDefaults(int $userId = 1): void
    {
        sqlStatement("CREATE TABLE IF NOT EXISTS `hms_controlled_register` (
            `id` BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            `drug_id` INT NOT NULL,
            `location_id` BIGINT UNSIGNED NULL,
            `transaction_type` ENUM('RECEIPT', 'DISPENSE_TO_PATIENT', 'RETURN', 'WASTE', 'AUDIT_COUNT') NOT NULL,
            `pid` BIGINT NULL,
            `dose_given` DECIMAL(10,2) NOT NULL DEFAULT 0.00,
            `dose_wasted` DECIMAL(10,2) NOT NULL DEFAULT 0.00,
            `balance_on_hand` DECIMAL(10,2) NOT NULL DEFAULT 0.00,
            `primary_user_id` BIGINT NOT NULL,
            `witness_user_id` BIGINT NOT NULL,
            `notes` TEXT NULL,
            `transaction_time` DATETIME NOT NULL,
            `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            INDEX `idx_cr_drug` (`drug_id`),
            INDEX `idx_cr_loc` (`location_id`),
            INDEX `idx_cr_pid` (`pid`),
            INDEX `idx_cr_type` (`transaction_type`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

        sqlStatement("CREATE TABLE IF NOT EXISTS `hms_local_drug` (
            `id` BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            `local_brand_name` VARCHAR(150) NOT NULL,
            `active_ingredient` VARCHAR(150) NOT NULL,
            `strength` VARCHAR(50) NOT NULL,
            `unit` VARCHAR(30) NOT NULL DEFAULT 'mg',
            `rxnorm_concept_id` INT NOT NULL,
            `drug_id` INT NULL,
            `is_controlled` TINYINT(1) NOT NULL DEFAULT 0,
            `is_active` TINYINT(1) NOT NULL DEFAULT 1,
            `created_by` BIGINT NOT NULL DEFAULT 1,
            `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            UNIQUE KEY `uq_local_brand` (`local_brand_name`, `strength`),
            INDEX `idx_ld_rxcui` (`rxnorm_concept_id`),
            INDEX `idx_ld_ctrl` (`is_controlled`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

        sqlStatement("CREATE TABLE IF NOT EXISTS `hms_drug_interaction` (
            `id` BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            `rxnorm_cui_1` INT NOT NULL,
            `drug_name_1` VARCHAR(150) NOT NULL,
            `rxnorm_cui_2` INT NOT NULL,
            `drug_name_2` VARCHAR(150) NOT NULL,
            `severity` ENUM('CONTRAINDICATED', 'MAJOR', 'MODERATE', 'MINOR') NOT NULL DEFAULT 'MAJOR',
            `clinical_effect` TEXT NOT NULL,
            `recommended_action` TEXT NOT NULL,
            `is_active` TINYINT(1) NOT NULL DEFAULT 1,
            `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            INDEX `idx_di_cui1` (`rxnorm_cui_1`),
            INDEX `idx_di_cui2` (`rxnorm_cui_2`),
            INDEX `idx_di_sev` (`severity`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

        $drugs = [
            ['Morphine Sulfate 10mg/mL Ampoule', 'Morphine Sulfate', '10', 'mg/mL', 7052, 1],
            ['Fentanyl Citrate 50mcg/mL Vial', 'Fentanyl Citrate', '50', 'mcg/mL', 4337, 1],
            ['Pethidine 50mg/mL Ampoule', 'Meperidine', '50', 'mg/mL', 6754, 1],
            ['Lorazepam 2mg Injection', 'Lorazepam', '2', 'mg', 6470, 1],
            ['Panadol Extra (Caribbean)', 'Acetaminophen / Caffeine', '500', 'mg', 161, 0],
            ['Warfarin Sodium 5mg Tablet', 'Warfarin', '5', 'mg', 11289, 0],
            ['Aspirin 81mg Enteric Coated', 'Aspirin', '81', 'mg', 1191, 0],
            ['Amiodarone 200mg Tablet', 'Amiodarone', '200', 'mg', 703, 0],
        ];

        $seededDrugIds = [];
        foreach ($drugs as $d) {
            $exLocal = sqlQuery(
                "SELECT `id`, `drug_id` FROM `hms_local_drug` WHERE `local_brand_name` = ? AND `strength` = ? LIMIT 1",
                [$d[0], $d[2]]
            );
            if ($exLocal) {
                $seededDrugIds[$d[0]] = (int)$exLocal['drug_id'];
                continue;
            }
            $exDrug = sqlQuery("SELECT `drug_id` FROM `drugs` WHERE `name` = ? LIMIT 1", [$d[0]]);
            $drugId = $exDrug
                ? (int)$exDrug['drug_id']
                : (int)sqlInsert(
                    "INSERT INTO `drugs` (`name`, `ndc_number`, `size`, `drug_code`, `active`, `dispensable`) VALUES (?, ?, ?, ?, 1, 1)",
                    [$d[0], 'RXN-' . $d[4], $d[2] . ' ' . $d[3], (string)$d[4]]
                );

            sqlInsert(
                "INSERT INTO `hms_local_drug` (`local_brand_name`, `active_ingredient`, `strength`, `unit`, `rxnorm_concept_id`, `drug_id`, `is_controlled`, `created_by`)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?)",
                [$d[0], $d[1], $d[2], $d[3], $d[4], $drugId, $d[5], $userId]
            );
            $seededDrugIds[$d[0]] = $drugId;
        }

        $interactions = [
            [11289, 'Warfarin', 1191, 'Aspirin', 'MAJOR', 'Additive antiplatelet & anticoagulant effect; high risk of GI/intracranial bleeding.', 'Monitor INR closely or avoid concurrent use unless specifically indicated.'],
            [11289, 'Warfarin', 703, 'Amiodarone', 'MAJOR', 'Amiodarone inhibits CYP2C9 metabolism of warfarin, causing dangerous INR elevation.', 'Reduce warfarin dose by 30-50% and check INR every 3-4 days.'],
            [7052, 'Morphine Sulfate', 6470, 'Lorazepam', 'CONTRAINDICATED', 'Concurrent opioid + benzodiazepine causes profound sedation and respiratory depression.', 'Avoid combination; use non-opioid analgesia or monitor continuous pulse oximetry.'],
            [4337, 'Fentanyl Citrate', 6470, 'Lorazepam', 'CONTRAINDICATED', 'Synergistic CNS depression with high risk of fatal respiratory arrest.', 'Avoid co-administration unless intubated/ventilated in ICU or OR.'],
        ];
        foreach ($interactions as $ix) {
            $ex = sqlQuery(
                "SELECT `id` FROM `hms_drug_interaction` WHERE ((`rxnorm_cui_1` = ? AND `rxnorm_cui_2` = ?) OR (`rxnorm_cui_1` = ? AND `rxnorm_cui_2` = ?)) LIMIT 1",
                [$ix[0], $ix[2], $ix[2], $ix[0]]
            );
            if (!$ex) {
                sqlInsert(
                    "INSERT INTO `hms_drug_interaction` (`rxnorm_cui_1`, `drug_name_1`, `rxnorm_cui_2`, `drug_name_2`, `severity`, `clinical_effect`, `recommended_action`)
                     VALUES (?, ?, ?, ?, ?, ?, ?)",
                    $ix
                );
            }
        }

        // Seed opening balance in Controlled Substance Safe if empty
        $cntRow = sqlQuery("SELECT COUNT(*) AS cnt FROM `hms_controlled_register`");
        if ((int)($cntRow['cnt'] ?? 0) === 0) {
            $witness = sqlQuery("SELECT `id` FROM `users` WHERE `id` != ? AND `active` = 1 ORDER BY `id` ASC LIMIT 1", [$userId]);
            $witnessId = (int)($witness['id'] ?? ($userId + 1));
            foreach (['Morphine Sulfate 10mg/mL Ampoule' => 50.00, 'Fentanyl Citrate 50mcg/mL Vial' => 30.00] as $name => $qty) {
                if (!empty($seededDrugIds[$name])) {
                    sqlInsert(
                        "INSERT INTO `hms_controlled_register` (`drug_id`, `location_id`, `transaction_type`, `dose_given`, `dose_wasted`, `balance_on_hand`, `primary_user_id`, `witness_user_id`, `notes`, `transaction_time`)
                         VALUES (?, NULL, 'RECEIPT', ?, 0.00, ?, ?, ?, 'Initial Pharmacy Controlled Safe Opening Stock', NOW())",
                        [$seededDrugIds[$name], $qty, $qty, $userId, $witnessId]
                    );
                }
            }
        }
    }

    public static function recordControlledTransaction(array $data, int $primaryUserId): array
    {
        $drugId = (int)($data['drug_id'] ?? 0);
        $locationId = !empty($data['location_id']) ? (int)$data['location_id'] : null;
        $txType = $data['transaction_type'] ?? 'DISPENSE_TO_PATIENT';
        $pid = !empty($data['pid']) ? (int)$data['pid'] : null;
        $doseGiven = max(0.0, (float)($data['dose_given'] ?? 0));
        $doseWasted = max(0.0, (float)($data['dose_wasted'] ?? 0));
        $witnessUserId = (int)($data['witness_user_id'] ?? 0);
        $notes = trim($data['notes'] ?? '');

        if ($drugId <= 0) {
            return ['success' => false, 'error' => 'Controlled medication is required.'];
        }
        if ($witnessUserId <= 0 || $witnessUserId === $primaryUserId) {
            return ['success' => false, 'error' => 'Dual-Signature Required: A second witness (different user) must verify this controlled substance entry.'];
        }
        if ($txType === 'DISPENSE_TO_PATIENT' && ($pid === null || $pid <= 0)) {
            return ['success' => false, 'error' => 'Patient is required when dispensing a controlled substance.'];
        }
        if ($doseGiven <= 0 && $doseWasted <= 0 && $txType !== 'AUDIT_COUNT') {
            return ['success' => false, 'error' => 'Quantity / dose must be greater than 0.'];
        }

        $lastRow = sqlQuery(
            "SELECT `balance_on_hand` FROM `hms_controlled_register` WHERE `drug_id` = ? ORDER BY `id` DESC LIMIT 1",
            [$drugId]
        );
        $prevBalance = (float)($lastRow['balance_on_hand'] ?? 0.0);

        if ($txType === 'RECEIPT' || $txType === 'RETURN') {
            $newBalance = $prevBalance + $doseGiven;
        } elseif ($txType === 'AUDIT_COUNT') {
            $newBalance = $doseGiven;
        } else {
            $deduct = $doseGiven + $doseWasted;
            if ($deduct > $prevBalance) {
                return ['success' => false, 'error' => "Insufficient safe balance ($prevBalance available, requested $deduct)."];
            }
            $newBalance = $prevBalance - $deduct;
        }

        $id = (int)sqlInsert(
            "INSERT INTO `hms_controlled_register` (`drug_id`, `location_id`, `transaction_type`, `pid`, `dose_given`, `dose_wasted`, `balance_on_hand`, `primary_user_id`, `witness_user_id`, `notes`, `transaction_time`)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW())",
            [$drugId, $locationId, $txType, $pid, $doseGiven, $doseWasted, $newBalance, $primaryUserId, $witnessUserId, $notes ?: null]
        );

        self::publishEvent('controlled_substance_' . strtolower($txType), $pid, null, $primaryUserId, [
            'register_id' => $id,
            'drug_id' => $drugId,
            'witness_user_id' => $witnessUserId,
            'balance_on_hand' => $newBalance,
        ]);

        return ['success' => true, 'id' => $id, 'balance' => $newBalance, 'message' => "Controlled register entry #$id signed by User #$primaryUserId & Witness #$witnessUserId. New safe balance: $newBalance."];
    }

    public static function addLocalDrug(array $data, int $userId): array
    {
        $brand = trim($data['local_brand_name'] ?? '');
        $ingredient = trim($data['active_ingredient'] ?? '');
        $strength = trim($data['strength'] ?? '');
        $unit = trim($data['unit'] ?? 'mg');
        $rxcui = (int)($data['rxnorm_concept_id'] ?? 0);
        $isControlled = !empty($data['is_controlled']) ? 1 : 0;

        if ($brand === '' || $ingredient === '' || $strength === '' || $rxcui <= 0) {
            return ['success' => false, 'error' => 'Brand Name, Active Ingredient, Strength, and RxNorm CUI are required.'];
        }

        $exists = sqlQuery("SELECT `id` FROM `hms_local_drug` WHERE `local_brand_name` = ? AND `strength` = ? LIMIT 1", [$brand, $strength]);
        if ($exists) {
            return ['success' => false, 'error' => "Local drug '$brand ($strength)' already exists."];
        }

        $drugId = (int)sqlInsert(
            "INSERT INTO `drugs` (`name`, `ndc_number`, `size`, `drug_code`, `active`, `dispensable`) VALUES (?, ?, ?, ?, 1, 1)",
            [$brand . ' ' . $strength . $unit, 'RXN-' . $rxcui, $strength . ' ' . $unit, (string)$rxcui]
        );

        $id = (int)sqlInsert(
            "INSERT INTO `hms_local_drug` (`local_brand_name`, `active_ingredient`, `strength`, `unit`, `rxnorm_concept_id`, `drug_id`, `is_controlled`, `created_by`)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?)",
            [$brand, $ingredient, $strength, $unit, $rxcui, $drugId, $isControlled, $userId]
        );

        return ['success' => true, 'id' => $id, 'message' => "Local drug '$brand' mapped to RxNorm CUI $rxcui and added to OpenEMR drugs (#$drugId)."];
    }

    public static function addInteractionRule(array $data): array
    {
        $cui1 = (int)($data['rxnorm_cui_1'] ?? 0);
        $name1 = trim($data['drug_name_1'] ?? '');
        $cui2 = (int)($data['rxnorm_cui_2'] ?? 0);
        $name2 = trim($data['drug_name_2'] ?? '');
        $sev = $data['severity'] ?? 'MAJOR';
        $effect = trim($data['clinical_effect'] ?? '');
        $action = trim($data['recommended_action'] ?? '');

        if ($cui1 <= 0 || $cui2 <= 0 || $cui1 === $cui2 || $name1 === '' || $name2 === '' || $effect === '') {
            return ['success' => false, 'error' => 'Two distinct RxNorm CUIs, drug names, and clinical effect are required.'];
        }

        $id = (int)sqlInsert(
            "INSERT INTO `hms_drug_interaction` (`rxnorm_cui_1`, `drug_name_1`, `rxnorm_cui_2`, `drug_name_2`, `severity`, `clinical_effect`, `recommended_action`)
             VALUES (?, ?, ?, ?, ?, ?, ?)",
            [$cui1, $name1, $cui2, $name2, $sev, $effect, $action ?: 'Review therapy with prescriber']
        );
        return ['success' => true, 'id' => $id, 'message' => "Interaction rule #$id ($name1 + $name2: $sev) saved."];
    }

    public static function checkPairInteraction(int $cui1, int $cui2): array
    {
        if ($cui1 <= 0 || $cui2 <= 0 || $cui1 === $cui2) {
            return ['success' => true, 'alerts' => [], 'message' => 'Select two distinct drugs to check.'];
        }
        $rows = sqlStatement(
            "SELECT * FROM `hms_drug_interaction`
             WHERE `is_active` = 1 AND ((`rxnorm_cui_1` = ? AND `rxnorm_cui_2` = ?) OR (`rxnorm_cui_1` = ? AND `rxnorm_cui_2` = ?))",
            [$cui1, $cui2, $cui2, $cui1]
        );
        $alerts = [];
        while ($r = sqlFetchArray($rows)) {
            $alerts[] = $r;
        }
        return [
            'success' => true,
            'alerts' => $alerts,
            'message' => empty($alerts) ? 'No known drug-drug interaction found between selected RxNorm concepts.' : count($alerts) . ' interaction alert(s) detected!'
        ];
    }

    public static function checkPatientInteractions(int $pid): array
    {
        if ($pid <= 0) {
            return ['success' => false, 'error' => 'Patient is required.', 'alerts' => []];
        }
        $rxRows = sqlStatement("SELECT `id`, `drug`, `dosage` FROM `prescriptions` WHERE `patient_id` = ? AND `active` = 1", [$pid]);
        $localDrugs = self::getLocalDrugs();

        $matched = [];
        while ($rx = sqlFetchArray($rxRows)) {
            $drugLower = strtolower((string)$rx['drug']);
            foreach ($localDrugs as $ld) {
                $brandWord = strtolower(explode(' ', (string)$ld['local_brand_name'])[0]);
                $ingWord = strtolower(explode(' ', (string)$ld['active_ingredient'])[0]);
                if (($brandWord !== '' && str_contains($drugLower, $brandWord)) || ($ingWord !== '' && str_contains($drugLower, $ingWord))) {
                    $matched[] = ['rx_drug' => $rx['drug'], 'rxcui' => (int)$ld['rxnorm_concept_id']];
                    break;
                }
            }
        }

        $alerts = [];
        $n = count($matched);
        for ($i = 0; $i < $n; $i++) {
            for ($j = $i + 1; $j < $n; $j++) {
                $res = self::checkPairInteraction($matched[$i]['rxcui'], $matched[$j]['rxcui']);
                foreach ($res['alerts'] as $al) {
                    $al['matched_rx_1'] = $matched[$i]['rx_drug'];
                    $al['matched_rx_2'] = $matched[$j]['rx_drug'];
                    $alerts[] = $al;
                }
            }
        }

        return [
            'success' => true,
            'matched_count' => $n,
            'alerts' => $alerts,
            'message' => empty($alerts)
                ? "Checked $n mapped active prescription(s): No interactions detected."
                : count($alerts) . " drug-drug interaction(s) detected across patient's active prescriptions!"
        ];
    }

    public static function getControlledDrugs(): array
    {
        $rows = sqlStatement(
            "SELECT d.drug_id, d.name, ld.rxnorm_concept_id, ld.strength, ld.unit,
                    COALESCE((SELECT cr.balance_on_hand FROM `hms_controlled_register` cr WHERE cr.drug_id = d.drug_id ORDER BY cr.id DESC LIMIT 1), 0) AS current_balance
             FROM `hms_local_drug` ld
             INNER JOIN `drugs` d ON d.drug_id = ld.drug_id
             WHERE ld.is_controlled = 1 AND ld.is_active = 1
             ORDER BY d.name ASC"
        );
        $list = [];
        while ($r = sqlFetchArray($rows)) {
            $list[] = $r;
        }
        return $list;
    }

    public static function getControlledRegister(int $limit = 40): array
    {
        $rows = sqlStatement(
            "SELECT cr.*, d.name AS drug_name, l.name AS location_name,
                    p.fname AS pat_fname, p.lname AS pat_lname,
                    u1.fname AS pri_fname, u1.lname AS pri_lname,
                    u2.fname AS wit_fname, u2.lname AS wit_lname
             FROM `hms_controlled_register` cr
             LEFT JOIN `drugs` d ON d.drug_id = cr.drug_id
             LEFT JOIN `hms_location` l ON l.id = cr.location_id
             LEFT JOIN `patient_data` p ON p.pid = cr.pid
             LEFT JOIN `users` u1 ON u1.id = cr.primary_user_id
             LEFT JOIN `users` u2 ON u2.id = cr.witness_user_id
             ORDER BY cr.id DESC
             LIMIT " . (int)$limit
        );
        $list = [];
        while ($r = sqlFetchArray($rows)) {
            $list[] = $r;
        }
        return $list;
    }

    public static function getLocalDrugs(): array
    {
        $rows = sqlStatement("SELECT * FROM `hms_local_drug` ORDER BY `is_controlled` DESC, `local_brand_name` ASC");
        $list = [];
        while ($r = sqlFetchArray($rows)) {
            $list[] = $r;
        }
        return $list;
    }

    public static function getInteractionRules(): array
    {
        $rows = sqlStatement("SELECT * FROM `hms_drug_interaction` ORDER BY FIELD(`severity`, 'CONTRAINDICATED', 'MAJOR', 'MODERATE', 'MINOR'), `id` DESC");
        $list = [];
        while ($r = sqlFetchArray($rows)) {
            $list[] = $r;
        }
        return $list;
    }

    public static function getActivePrescriptions(int $limit = 40): array
    {
        $rows = sqlStatement(
            "SELECT rx.*, p.fname, p.lname, p.pubpid, u.fname AS doc_fname, u.lname AS doc_lname
             FROM `prescriptions` rx
             LEFT JOIN `patient_data` p ON p.pid = rx.patient_id
             LEFT JOIN `users` u ON u.id = rx.provider_id
             WHERE rx.active = 1
             ORDER BY rx.id DESC
             LIMIT " . (int)$limit
        );
        $list = [];
        while ($r = sqlFetchArray($rows)) {
            $list[] = $r;
        }
        return $list;
    }

    public static function getUsersList(): array
    {
        $rows = sqlStatement("SELECT `id`, `username`, `fname`, `lname` FROM `users` WHERE `active` = 1 AND `username` != '' ORDER BY `fname` ASC, `lname` ASC");
        $list = [];
        while ($r = sqlFetchArray($rows)) {
            $list[] = $r;
        }
        return $list;
    }

    public static function getPatientsList(): array
    {
        $rows = sqlStatement("SELECT `pid`, `fname`, `lname`, `pubpid` FROM `patient_data` ORDER BY `pid` DESC LIMIT 100");
        $list = [];
        while ($r = sqlFetchArray($rows)) {
            $list[] = $r;
        }
        return $list;
    }

    public static function getPharmacyReports(): array
    {
        $txRows = sqlStatement(
            "SELECT `transaction_type`, COUNT(*) AS cnt, COALESCE(SUM(`dose_given`), 0) AS total_given, COALESCE(SUM(`dose_wasted`), 0) AS total_wasted
             FROM `hms_controlled_register`
             GROUP BY `transaction_type`
             ORDER BY cnt DESC"
        );
        $byTx = [];
        while ($r = sqlFetchArray($txRows)) {
            $byTx[] = $r;
        }

        $sevRows = sqlStatement(
            "SELECT `severity`, COUNT(*) AS cnt FROM `hms_drug_interaction` WHERE `is_active` = 1 GROUP BY `severity`"
        );
        $bySev = [];
        while ($r = sqlFetchArray($sevRows)) {
            $bySev[] = $r;
        }

        return ['by_transaction' => $byTx, 'interactions_by_severity' => $bySev];
    }
}
