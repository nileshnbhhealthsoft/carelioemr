<?php

namespace OpenEMR\Modules\CarelioInv\Services;

class InvService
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

    public static function generateUuid(): string
    {
        $data = random_bytes(16);
        $data[6] = chr((ord($data[6]) & 0x0f) | 0x40);
        $data[8] = chr((ord($data[8]) & 0x3f) | 0x80);
        return vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex($data), 4));
    }

    public static function seedDefaults(): void
    {
        $vendors = [
            ['VND-CAR-MED', 'Caribbean Medical Supplies Ltd.', 'Marcus Reid', '758-452-1100', 'orders@carmed.lc'],
            ['VND-SURG-PRO', 'SurgPro Diagnostics & Implants', 'Elena Vance', '758-452-2200', 'supply@surgpro.com'],
        ];
        foreach ($vendors as [$code, $name, $contact, $phone, $email]) {
            $ex = sqlQuery("SELECT vendor_id FROM hms_vendor WHERE vendor_code = ? LIMIT 1", [$code]);
            if (!$ex) {
                sqlStatement(
                    "INSERT INTO hms_vendor (vendor_code, vendor_name, contact_person, phone, email) VALUES (?, ?, ?, ?, ?)",
                    [$code, $name, $contact, $phone, $email]
                );
            }
        }

        $items = [
            ['SUP-SYR-5ML', '5mL Sterile Luer-Lock Syringes (100/box)', 'CONSUMABLE', 'BOX', 20, 45.00],
            ['SUP-GAUZE-4X4', 'Sterile Gauze Swabs 4x4 (50/pack)', 'CONSUMABLE', 'PACK', 30, 18.50],
            ['SUP-IV-CATH-18G', '18G IV Cannula Safety Catheter (50/box)', 'CONSUMABLE', 'BOX', 15, 110.00],
            ['SUP-SURG-PACK', 'Standard Laparotomy Surgical Pack', 'SURGICAL', 'PACK', 10, 240.00],
            ['SUP-PPE-GLOVE-M', 'Nitrile Exam Gloves Medium (100/box)', 'CONSUMABLE', 'BOX', 25, 32.00],
        ];
        foreach ($items as [$code, $name, $cat, $uom, $reorder, $cost]) {
            $ex = sqlQuery("SELECT item_id FROM hms_item WHERE item_code = ? LIMIT 1", [$code]);
            if (!$ex) {
                sqlStatement(
                    "INSERT INTO hms_item (item_code, item_name, category, unit_of_measure, reorder_threshold, unit_cost) VALUES (?, ?, ?, ?, ?, ?)",
                    [$code, $name, $cat, $uom, $reorder, $cost]
                );
                $itemId = (int)sqlGetLastInsertId();
                sqlStatement(
                    "INSERT INTO hms_stock_level (item_id, location_id, location_label, quantity_on_hand, batch_number, expiry_date)
                     VALUES (?, 0, 'Central Store', 50, 'INIT-2026', DATE_ADD(CURDATE(), INTERVAL 365 DAY))",
                    [$itemId]
                );
            }
        }
    }

    public static function saveItem(array $data): array
    {
        $code = strtoupper(trim((string)($data['item_code'] ?? '')));
        $name = trim((string)($data['item_name'] ?? ''));
        if ($code === '' || $name === '') {
            return ['success' => false, 'error' => 'Item Code and Item Name are required.'];
        }
        sqlStatement(
            "INSERT INTO hms_item (item_code, item_name, category, unit_of_measure, reorder_threshold, unit_cost)
             VALUES (?, ?, ?, ?, ?, ?)
             ON DUPLICATE KEY UPDATE item_name = VALUES(item_name), category = VALUES(category), unit_of_measure = VALUES(unit_of_measure), reorder_threshold = VALUES(reorder_threshold), unit_cost = VALUES(unit_cost)",
            [$code, $name, $data['category'] ?? 'CONSUMABLE', $data['unit_of_measure'] ?? 'BOX', max(1, (int)($data['reorder_threshold'] ?? 10)), (float)($data['unit_cost'] ?? 0)]
        );
        return ['success' => true];
    }

    public static function saveVendor(array $data): array
    {
        $code = strtoupper(trim((string)($data['vendor_code'] ?? '')));
        $name = trim((string)($data['vendor_name'] ?? ''));
        if ($code === '' || $name === '') {
            return ['success' => false, 'error' => 'Vendor Code and Name are required.'];
        }
        sqlStatement(
            "INSERT INTO hms_vendor (vendor_code, vendor_name, contact_person, phone, email)
             VALUES (?, ?, ?, ?, ?)
             ON DUPLICATE KEY UPDATE vendor_name = VALUES(vendor_name), contact_person = VALUES(contact_person), phone = VALUES(phone), email = VALUES(email)",
            [$code, $name, trim((string)($data['contact_person'] ?? '')), trim((string)($data['phone'] ?? '')), trim((string)($data['email'] ?? ''))]
        );
        return ['success' => true];
    }

    public static function createPurchaseOrder(array $data, int $userId): array
    {
        $vendorId = (int)($data['vendor_id'] ?? 0);
        $itemId = (int)($data['item_id'] ?? 0);
        $qty = max(1, (int)($data['quantity_ordered'] ?? 1));
        if ($vendorId <= 0 || $itemId <= 0) {
            return ['success' => false, 'error' => 'Vendor and Item are required.'];
        }
        $item = sqlQuery("SELECT unit_cost FROM hms_item WHERE item_id = ? LIMIT 1", [$itemId]);
        $cost = (float)($item['unit_cost'] ?? 0);
        $poNum = 'PO-' . date('Ymd') . '-' . random_int(100, 999);
        sqlStatement(
            "INSERT INTO hms_purchase_order (po_number, vendor_id, item_id, quantity_ordered, unit_cost, status, created_by, created_at)
             VALUES (?, ?, ?, ?, ?, 'OPEN', ?, NOW())",
            [$poNum, $vendorId, $itemId, $qty, $cost, $userId]
        );
        return ['success' => true, 'po_number' => $poNum];
    }

    public static function receiveGoods(array $data, int $userId): array
    {
        $uuid = trim((string)($data['receipt_uuid'] ?? '')) ?: self::generateUuid();
        $vendorId = (int)($data['vendor_id'] ?? 0);
        $itemId = (int)($data['item_id'] ?? 0);
        $qty = max(1, (int)($data['quantity_received'] ?? 1));
        $batch = trim((string)($data['batch_number'] ?? '')) ?: 'BATCH-' . date('Ymd');
        $expiry = trim((string)($data['expiry_date'] ?? '')) ?: date('Y-m-d', strtotime('+365 days'));
        $poId = !empty($data['po_id']) ? (int)$data['po_id'] : null;

        if ($poId) {
            $po = sqlQuery("SELECT * FROM hms_purchase_order WHERE po_id = ? LIMIT 1", [$poId]);
            if (!$po) {
                return ['success' => false, 'error' => 'Purchase order not found.'];
            }
            if ($po['status'] === 'RECEIVED') {
                return ['success' => false, 'error' => 'Duplicate Goods Receipt blocked: PO #' . $po['po_number'] . ' was already received.'];
            }
            $vendorId = (int)$po['vendor_id'];
            $itemId = (int)$po['item_id'];
            $qty = (int)($data['quantity_received'] ?: $po['quantity_ordered']);
        }

        if ($vendorId <= 0 || $itemId <= 0) {
            return ['success' => false, 'error' => 'Vendor and Item are required.'];
        }

        $dup = sqlQuery("SELECT receipt_id FROM hms_goods_receipt WHERE receipt_uuid = ? LIMIT 1", [$uuid]);
        if ($dup) {
            return ['success' => false, 'error' => 'Duplicate Goods Receipt UUID blocked: stock already updated once.'];
        }

        sqlStatement("START TRANSACTION");
        try {
            sqlStatement(
                "INSERT INTO hms_goods_receipt (receipt_uuid, po_id, vendor_id, item_id, quantity_received, batch_number, expiry_date, received_at, received_by)
                 VALUES (?, ?, ?, ?, ?, ?, ?, NOW(), ?)",
                [$uuid, $poId, $vendorId, $itemId, $qty, $batch, $expiry, $userId]
            );
            sqlStatement(
                "INSERT INTO hms_stock_level (item_id, location_id, location_label, quantity_on_hand, batch_number, expiry_date)
                 VALUES (?, 0, 'Central Store', ?, ?, ?)
                 ON DUPLICATE KEY UPDATE quantity_on_hand = quantity_on_hand + VALUES(quantity_on_hand), expiry_date = VALUES(expiry_date)",
                [$itemId, $qty, $batch, $expiry]
            );
            if ($poId) {
                sqlStatement("UPDATE hms_purchase_order SET status = 'RECEIVED' WHERE po_id = ?", [$poId]);
            }
            sqlStatement(
                "INSERT INTO hms_stock_movement (item_id, location_id, movement_type, quantity_delta, batch_number, notes, recorded_by, recorded_at)
                 VALUES (?, 0, 'GOODS_RECEIPT', ?, ?, ?, ?, NOW())",
                [$itemId, $qty, $batch, 'Goods Receipt ' . $uuid, $userId]
            );
            sqlStatement("COMMIT");
            return ['success' => true, 'receipt_uuid' => $uuid];
        } catch (\Throwable $e) {
            sqlStatement("ROLLBACK");
            return ['success' => false, 'error' => $e->getMessage()];
        }
    }

    public static function createRequisition(array $data, int $userId): array
    {
        $itemId = (int)($data['item_id'] ?? 0);
        $wardId = (int)($data['requesting_ward_id'] ?? 0);
        $wardName = trim((string)($data['ward_name'] ?? 'General Ward'));
        $qty = max(1, (int)($data['quantity_requested'] ?? 1));
        if ($itemId <= 0) {
            return ['success' => false, 'error' => 'Item is required.'];
        }
        if ($wardId > 0 && self::tableExists('hms_location')) {
            $w = sqlQuery("SELECT name FROM hms_location WHERE id = ? LIMIT 1", [$wardId]);
            if ($w) {
                $wardName = $w['name'];
            }
        }
        sqlStatement(
            "INSERT INTO hms_requisition (source_store_id, requesting_ward_id, ward_name, item_id, quantity_requested, status, requested_by, created_at)
             VALUES (0, ?, ?, ?, ?, 'SUBMITTED', ?, NOW())",
            [$wardId, $wardName, $itemId, $qty, $userId]
        );
        return ['success' => true, 'requisition_id' => (int)sqlGetLastInsertId()];
    }

    public static function advanceRequisition(int $reqId, string $nextStatus, int $userId): array
    {
        $req = sqlQuery("SELECT * FROM hms_requisition WHERE requisition_id = ? LIMIT 1", [$reqId]);
        if (!$req) {
            return ['success' => false, 'error' => 'Requisition not found.'];
        }
        $itemId = (int)$req['item_id'];
        $qty = (int)$req['quantity_requested'];
        $wardId = (int)$req['requesting_ward_id'] ?: 999;

        if ($nextStatus === 'APPROVED') {
            sqlStatement("UPDATE hms_requisition SET status = 'APPROVED', approved_by = ? WHERE requisition_id = ?", [$userId, $reqId]);
        } elseif ($nextStatus === 'DISPATCHED') {
            $central = sqlQuery("SELECT stock_id, quantity_on_hand, batch_number FROM hms_stock_level WHERE item_id = ? AND location_id = 0 AND quantity_on_hand >= ? ORDER BY expiry_date ASC LIMIT 1", [$itemId, $qty]);
            if (!$central) {
                return ['success' => false, 'error' => 'Insufficient stock in Central Store to dispatch ' . $qty . ' units.'];
            }
            sqlStatement("UPDATE hms_stock_level SET quantity_on_hand = quantity_on_hand - ? WHERE stock_id = ?", [$qty, (int)$central['stock_id']]);
            sqlStatement("UPDATE hms_requisition SET status = 'DISPATCHED', quantity_dispatched = ?, dispatched_by = ? WHERE requisition_id = ?", [$qty, $userId, $reqId]);
            sqlStatement(
                "INSERT INTO hms_stock_movement (item_id, location_id, movement_type, quantity_delta, batch_number, notes, recorded_by, recorded_at)
                 VALUES (?, 0, 'WARD_DISPATCH', ?, ?, ?, ?, NOW())",
                [$itemId, -$qty, $central['batch_number'], 'Dispatched to ' . $req['ward_name'], $userId]
            );
        } elseif ($nextStatus === 'RECEIVED') {
            $dispQty = (int)$req['quantity_dispatched'] ?: $qty;
            sqlStatement(
                "INSERT INTO hms_stock_level (item_id, location_id, location_label, quantity_on_hand, batch_number, expiry_date)
                 VALUES (?, ?, ?, ?, 'WARD-STOCK', DATE_ADD(CURDATE(), INTERVAL 365 DAY))
                 ON DUPLICATE KEY UPDATE quantity_on_hand = quantity_on_hand + VALUES(quantity_on_hand)",
                [$itemId, $wardId, $req['ward_name'], $dispQty]
            );
            sqlStatement("UPDATE hms_requisition SET status = 'RECEIVED', received_by = ? WHERE requisition_id = ?", [$userId, $reqId]);
        }
        return ['success' => true];
    }

    public static function recordStockAction(array $data, int $userId): array
    {
        $stockId = (int)($data['stock_id'] ?? 0);
        $type = $data['movement_type'] ?? 'PATIENT_ISSUE';
        $qty = max(1, (int)($data['quantity'] ?? 1));
        $pid = !empty($data['pid']) ? (int)$data['pid'] : null;
        $notes = trim((string)($data['notes'] ?? ''));

        $st = sqlQuery("SELECT * FROM hms_stock_level WHERE stock_id = ? LIMIT 1", [$stockId]);
        if (!$st) {
            return ['success' => false, 'error' => 'Stock record not found.'];
        }
        $itemId = (int)$st['item_id'];

        if ($type === 'WARD_RETURN') {
            if ((int)$st['location_id'] !== 0 && (int)$st['quantity_on_hand'] < $qty) {
                return ['success' => false, 'error' => 'Cannot return more than ward stock on hand.'];
            }
            if ((int)$st['location_id'] !== 0) {
                sqlStatement("UPDATE hms_stock_level SET quantity_on_hand = quantity_on_hand - ? WHERE stock_id = ?", [$qty, $stockId]);
            }
            sqlStatement(
                "INSERT INTO hms_stock_level (item_id, location_id, location_label, quantity_on_hand, batch_number, expiry_date)
                 VALUES (?, 0, 'Central Store', ?, ?, ?)
                 ON DUPLICATE KEY UPDATE quantity_on_hand = quantity_on_hand + VALUES(quantity_on_hand)",
                [$itemId, $qty, $st['batch_number'], $st['expiry_date']]
            );
            $delta = $qty;
        } else {
            if ((int)$st['quantity_on_hand'] < $qty) {
                return ['success' => false, 'error' => 'Insufficient stock on hand.'];
            }
            sqlStatement("UPDATE hms_stock_level SET quantity_on_hand = quantity_on_hand - ? WHERE stock_id = ?", [$qty, $stockId]);
            $delta = -$qty;
        }

        sqlStatement(
            "INSERT INTO hms_stock_movement (item_id, location_id, movement_type, quantity_delta, batch_number, pid, notes, recorded_by, recorded_at)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, NOW())",
            [$itemId, (int)$st['location_id'], $type, $delta, $st['batch_number'], $pid, $notes ?: $type, $userId]
        );
        return ['success' => true];
    }

    public static function getStockLevels(): array
    {
        $res = sqlStatement(
            "SELECT s.*, i.item_code, i.item_name, i.category, i.unit_of_measure, i.reorder_threshold
             FROM hms_stock_level s
             JOIN hms_item i ON i.item_id = s.item_id
             ORDER BY s.location_id ASC, i.item_name ASC"
        );
        $rows = [];
        while ($r = sqlFetchArray($res)) {
            $rows[] = $r;
        }
        return $rows;
    }

    public static function getReorderAlerts(): array
    {
        $res = sqlStatement(
            "SELECT i.*, COALESCE(SUM(s.quantity_on_hand), 0) AS total_stock
             FROM hms_item i
             LEFT JOIN hms_stock_level s ON s.item_id = i.item_id
             GROUP BY i.item_id
             HAVING total_stock <= i.reorder_threshold
             ORDER BY total_stock ASC"
        );
        $rows = [];
        while ($r = sqlFetchArray($res)) {
            $rows[] = $r;
        }
        return $rows;
    }

    public static function getRequisitions(): array
    {
        $res = sqlStatement(
            "SELECT r.*, i.item_code, i.item_name, i.unit_of_measure
             FROM hms_requisition r
             JOIN hms_item i ON i.item_id = r.item_id
             ORDER BY r.requisition_id DESC LIMIT 50"
        );
        $rows = [];
        while ($r = sqlFetchArray($res)) {
            $rows[] = $r;
        }
        return $rows;
    }

    public static function getPurchaseOrders(): array
    {
        $res = sqlStatement(
            "SELECT po.*, v.vendor_name, i.item_name
             FROM hms_purchase_order po
             JOIN hms_vendor v ON v.vendor_id = po.vendor_id
             JOIN hms_item i ON i.item_id = po.item_id
             ORDER BY po.po_id DESC LIMIT 50"
        );
        $rows = [];
        while ($r = sqlFetchArray($res)) {
            $rows[] = $r;
        }
        return $rows;
    }

    public static function getGoodsReceipts(): array
    {
        $res = sqlStatement(
            "SELECT gr.*, v.vendor_name, i.item_name
             FROM hms_goods_receipt gr
             JOIN hms_vendor v ON v.vendor_id = gr.vendor_id
             JOIN hms_item i ON i.item_id = gr.item_id
             ORDER BY gr.receipt_id DESC LIMIT 30"
        );
        $rows = [];
        while ($r = sqlFetchArray($res)) {
            $rows[] = $r;
        }
        return $rows;
    }

    public static function getMovements(): array
    {
        $res = sqlStatement(
            "SELECT m.*, i.item_name, CONCAT(pd.fname, ' ', pd.lname) AS patient_name
             FROM hms_stock_movement m
             JOIN hms_item i ON i.item_id = m.item_id
             LEFT JOIN patient_data pd ON pd.pid = m.pid
             ORDER BY m.mv_id DESC LIMIT 50"
        );
        $rows = [];
        while ($r = sqlFetchArray($res)) {
            $rows[] = $r;
        }
        return $rows;
    }

    public static function getItems(): array
    {
        $res = sqlStatement("SELECT * FROM hms_item ORDER BY item_name ASC");
        $rows = [];
        while ($r = sqlFetchArray($res)) {
            $rows[] = $r;
        }
        return $rows;
    }

    public static function getVendors(): array
    {
        $res = sqlStatement("SELECT * FROM hms_vendor ORDER BY vendor_name ASC");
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
