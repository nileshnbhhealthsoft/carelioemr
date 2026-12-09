<ul class="nav nav-tabs mb-4" id="invTabs" role="tablist">
    <li class="nav-item"><a class="nav-link active" data-toggle="tab" href="#inv-tab-stock" role="tab"><i class="fa fa-warehouse mr-1"></i>Stock Levels &amp; Reorder List</a></li>
    <li class="nav-item"><a class="nav-link" data-toggle="tab" href="#inv-tab-req" role="tab"><i class="fa fa-dolly mr-1"></i>Ward Requisitions</a></li>
    <li class="nav-item"><a class="nav-link" data-toggle="tab" href="#inv-tab-po" role="tab"><i class="fa fa-truck-loading mr-1"></i>Purchase Orders &amp; Goods Receipt</a></li>
    <li class="nav-item"><a class="nav-link" data-toggle="tab" href="#inv-tab-cat" role="tab"><i class="fa fa-list-alt mr-1"></i>Item Catalog &amp; Reports</a></li>
</ul>

<div class="tab-content">
    <!-- TAB 1: Stock Levels & Reorder List -->
    <div class="tab-pane fade show active" id="inv-tab-stock" role="tabpanel">
        <?php if (!empty($reorderAlerts)): ?>
            <div class="alert alert-warning py-2 mb-3">
                <strong><i class="fa fa-exclamation-triangle mr-1"></i>Reorder Point Alerts (<?= count($reorderAlerts) ?> item(s)):</strong>
                <?php foreach ($reorderAlerts as $ra): ?>
                    <span class="badge badge-danger mr-1"><?= htmlspecialchars($ra['item_name'] . ' (' . $ra['total_stock'] . '/' . $ra['reorder_threshold'] . ')') ?></span>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>

        <div class="card mb-4">
            <div class="card-header bg-light font-weight-bold"><i class="fa fa-exchange-alt mr-1"></i>Issue to Patient / Ward Return to Central Store / Log Wastage</div>
            <div class="card-body">
                <form id="invStockActionForm" class="form-row align-items-end">
                    <div class="col-md-4 mb-2">
                        <label class="small">Store / Ward Stock Batch *</label>
                        <select name="stock_id" class="form-control form-control-sm" required>
                            <?php foreach ($stockLevels as $s): ?>
                                <option value="<?= (int)$s['stock_id'] ?>">
                                    <?= htmlspecialchars($s['location_label'] . ' — ' . $s['item_name'] . ' (Qty: ' . $s['quantity_on_hand'] . ', Batch: ' . $s['batch_number'] . ')') ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-md-2 mb-2">
                        <label class="small">Action</label>
                        <select name="movement_type" class="form-control form-control-sm">
                            <option value="PATIENT_ISSUE">Patient Issue (-)</option>
                            <option value="WARD_RETURN">Ward Return to Store (+)</option>
                            <option value="WASTAGE">Expired / Wastage (-)</option>
                        </select>
                    </div>
                    <div class="col-md-2 mb-2"><label class="small">Qty *</label><input type="number" name="quantity" min="1" class="form-control form-control-sm" value="1"></div>
                    <div class="col-md-2 mb-2">
                        <label class="small">Patient (Optional)</label>
                        <select name="pid" class="form-control form-control-sm">
                            <option value="">-- N/A --</option>
                            <?php foreach ($patients as $pt): ?><option value="<?= (int)$pt['pid'] ?>" <?= $selectedPid === (int)$pt['pid'] ? 'selected' : '' ?>><?= htmlspecialchars($pt['fname'] . ' ' . $pt['lname']) ?></option><?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-md-2 mb-2"><button type="submit" class="btn btn-sm btn-primary btn-block">Post Movement</button></div>
                </form>
            </div>
        </div>

        <h6>Stock by Store &amp; Ward (<code>hms_stock_level</code>)</h6>
        <div class="table-responsive">
            <table class="table table-sm table-bordered bg-white">
                <thead class="thead-light"><tr><th>Store / Ward</th><th>Item</th><th>Category</th><th>Batch</th><th>Expiry</th><th>On Hand</th><th>Reorder Point</th></tr></thead>
                <tbody>
                <?php foreach ($stockLevels as $s): ?>
                    <tr>
                        <td><strong><?= htmlspecialchars($s['location_label']) ?></strong></td>
                        <td><?= htmlspecialchars($s['item_name']) ?> <code class="small"><?= htmlspecialchars($s['item_code']) ?></code></td>
                        <td><span class="badge badge-secondary"><?= htmlspecialchars($s['category']) ?></span></td>
                        <td class="small"><?= htmlspecialchars($s['batch_number']) ?></td>
                        <td class="small"><?= htmlspecialchars((string)$s['expiry_date']) ?></td>
                        <td><strong><?= (int)$s['quantity_on_hand'] ?></strong> <?= htmlspecialchars($s['unit_of_measure']) ?></td>
                        <td><?= (int)$s['reorder_threshold'] ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>

    <!-- TAB 2: Ward Requisitions -->
    <div class="tab-pane fade" id="inv-tab-req" role="tabpanel">
        <div class="row">
            <div class="col-md-4 mb-3">
                <div class="card">
                    <div class="card-header bg-light font-weight-bold"><i class="fa fa-plus-circle mr-1"></i>Raise Ward Requisition (<code>hms_requisition</code>)</div>
                    <div class="card-body">
                        <form id="invReqForm">
                            <div class="mb-2"><label class="small">Requesting Ward *</label>
                                <select name="requesting_ward_id" class="form-control form-control-sm">
                                    <?php foreach ($wards as $w): ?><option value="<?= (int)$w['id'] ?>"><?= htmlspecialchars($w['name']) ?></option><?php endforeach; ?>
                                </select>
                            </div>
                            <div class="mb-2"><label class="small">Consumable Item *</label>
                                <select name="item_id" class="form-control form-control-sm" required>
                                    <?php foreach ($items as $it): ?><option value="<?= (int)$it['item_id'] ?>"><?= htmlspecialchars($it['item_name'] . ' (' . $it['unit_of_measure'] . ')') ?></option><?php endforeach; ?>
                                </select>
                            </div>
                            <div class="mb-2"><label class="small">Quantity Requested *</label><input type="number" name="quantity_requested" min="1" class="form-control form-control-sm" value="5"></div>
                            <button type="submit" class="btn btn-sm btn-primary btn-block">Submit Requisition</button>
                        </form>
                    </div>
                </div>
            </div>
            <div class="col-md-8 mb-3">
                <h6>Ward Requisition Queue</h6>
                <table class="table table-sm table-bordered bg-white">
                    <thead class="thead-light"><tr><th>ID</th><th>Ward</th><th>Item</th><th>Qty</th><th>Status</th><th>Action</th></tr></thead>
                    <tbody>
                    <?php if (empty($requisitions)): ?>
                        <tr><td colspan="6" class="text-muted text-center">No ward requisitions yet.</td></tr>
                    <?php else: foreach ($requisitions as $rq): ?>
                        <tr>
                            <td>#<?= (int)$rq['requisition_id'] ?></td>
                            <td><?= htmlspecialchars($rq['ward_name']) ?></td>
                            <td><?= htmlspecialchars($rq['item_name']) ?></td>
                            <td><?= (int)$rq['quantity_requested'] ?> <?= htmlspecialchars($rq['unit_of_measure']) ?></td>
                            <td><span class="badge badge-info"><?= htmlspecialchars($rq['status']) ?></span></td>
                            <td>
                                <?php if ($rq['status'] === 'SUBMITTED'): ?>
                                    <button type="button" class="btn btn-xs btn-outline-primary btn-adv-req" data-id="<?= (int)$rq['requisition_id'] ?>" data-next="APPROVED">Approve</button>
                                <?php elseif ($rq['status'] === 'APPROVED'): ?>
                                    <button type="button" class="btn btn-xs btn-outline-warning btn-adv-req" data-id="<?= (int)$rq['requisition_id'] ?>" data-next="DISPATCHED">Dispatch from Store</button>
                                <?php elseif ($rq['status'] === 'DISPATCHED'): ?>
                                    <button type="button" class="btn btn-xs btn-success btn-adv-req" data-id="<?= (int)$rq['requisition_id'] ?>" data-next="RECEIVED">Confirm Ward Receipt</button>
                                <?php else: ?>
                                    <span class="text-success small">Completed</span>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <!-- TAB 3: Purchase Orders & Goods Receipt -->
    <div class="tab-pane fade" id="inv-tab-po" role="tabpanel">
        <div class="row mb-4">
            <div class="col-md-5 mb-3">
                <div class="card h-100">
                    <div class="card-header bg-light font-weight-bold"><i class="fa fa-file-invoice mr-1"></i>Create Purchase Order (<code>hms_purchase_order</code>)</div>
                    <div class="card-body">
                        <form id="invPoForm">
                            <div class="mb-2"><label class="small">Vendor *</label>
                                <select name="vendor_id" class="form-control form-control-sm" required>
                                    <?php foreach ($vendors as $v): ?><option value="<?= (int)$v['vendor_id'] ?>"><?= htmlspecialchars($v['vendor_name']) ?></option><?php endforeach; ?>
                                </select>
                            </div>
                            <div class="mb-2"><label class="small">Item *</label>
                                <select name="item_id" class="form-control form-control-sm" required>
                                    <?php foreach ($items as $it): ?><option value="<?= (int)$it['item_id'] ?>"><?= htmlspecialchars($it['item_name']) ?></option><?php endforeach; ?>
                                </select>
                            </div>
                            <div class="mb-2"><label class="small">Quantity Ordered</label><input type="number" name="quantity_ordered" min="1" class="form-control form-control-sm" value="25"></div>
                            <button type="submit" class="btn btn-sm btn-primary btn-block">Issue Purchase Order</button>
                        </form>
                    </div>
                </div>
            </div>

            <div class="col-md-7 mb-3">
                <div class="card h-100">
                    <div class="card-header bg-light font-weight-bold"><i class="fa fa-truck-loading mr-1 text-success"></i>Post Goods Receipt (Idempotent UUID — Updates Stock Once)</div>
                    <div class="card-body">
                        <form id="invGrForm">
                            <div class="form-row">
                                <div class="col-md-6 mb-2"><label class="small">Open Purchase Order (Optional)</label>
                                    <select name="po_id" class="form-control form-control-sm">
                                        <option value="">-- Direct Receipt (No PO) --</option>
                                        <?php foreach ($purchaseOrders as $po): if ($po['status'] === 'OPEN'): ?>
                                            <option value="<?= (int)$po['po_id'] ?>"><?= htmlspecialchars($po['po_number'] . ' — ' . $po['item_name'] . ' (Qty: ' . $po['quantity_ordered'] . ')') ?></option>
                                        <?php endif; endforeach; ?>
                                    </select>
                                </div>
                                <div class="col-md-6 mb-2"><label class="small">Vendor (if Direct)</label>
                                    <select name="vendor_id" class="form-control form-control-sm">
                                        <?php foreach ($vendors as $v): ?><option value="<?= (int)$v['vendor_id'] ?>"><?= htmlspecialchars($v['vendor_name']) ?></option><?php endforeach; ?>
                                    </select>
                                </div>
                            </div>
                            <div class="form-row">
                                <div class="col-md-4 mb-2"><label class="small">Item (if Direct)</label>
                                    <select name="item_id" class="form-control form-control-sm">
                                        <?php foreach ($items as $it): ?><option value="<?= (int)$it['item_id'] ?>"><?= htmlspecialchars($it['item_name']) ?></option><?php endforeach; ?>
                                    </select>
                                </div>
                                <div class="col-md-2 mb-2"><label class="small">Qty *</label><input type="number" name="quantity_received" min="1" class="form-control form-control-sm" value="25"></div>
                                <div class="col-md-3 mb-2"><label class="small">Batch #</label><input type="text" name="batch_number" class="form-control form-control-sm" value="LOT-<?= date('md') ?>"></div>
                                <div class="col-md-3 mb-2"><label class="small">Expiry</label><input type="date" name="expiry_date" class="form-control form-control-sm" value="<?= date('Y-m-d', strtotime('+365 days')) ?>"></div>
                            </div>
                            <div class="form-row align-items-end">
                                <div class="col-md-8 mb-2"><label class="small">Idempotency Receipt UUID</label><input type="text" name="receipt_uuid" class="form-control form-control-sm" value="<?= htmlspecialchars($newUuid) ?>" readonly></div>
                                <div class="col-md-4 mb-2"><button type="submit" class="btn btn-sm btn-success btn-block">Receive into Central Store</button></div>
                            </div>
                        </form>
                    </div>
                </div>
            </div>
        </div>

        <h6>Recent Goods Receipts (<code>hms_goods_receipt</code>)</h6>
        <table class="table table-sm table-bordered bg-white">
            <thead class="thead-light"><tr><th>Receipt UUID</th><th>Vendor</th><th>Item</th><th>Qty</th><th>Batch / Expiry</th><th>Received At</th></tr></thead>
            <tbody>
            <?php if (empty($goodsReceipts)): ?>
                <tr><td colspan="6" class="text-muted text-center">No goods receipts posted yet.</td></tr>
            <?php else: foreach ($goodsReceipts as $gr): ?>
                <tr>
                    <td class="small"><code><?= htmlspecialchars($gr['receipt_uuid']) ?></code></td>
                    <td><?= htmlspecialchars($gr['vendor_name']) ?></td>
                    <td><?= htmlspecialchars($gr['item_name']) ?></td>
                    <td><strong><?= (int)$gr['quantity_received'] ?></strong></td>
                    <td class="small"><?= htmlspecialchars($gr['batch_number'] . ' / ' . $gr['expiry_date']) ?></td>
                    <td class="small"><?= htmlspecialchars($gr['received_at']) ?></td>
                </tr>
            <?php endforeach; endif; ?>
            </tbody>
        </table>
    </div>

    <!-- TAB 4: Item Catalog & Reports -->
    <div class="tab-pane fade" id="inv-tab-cat" role="tabpanel">
        <div class="row mb-4">
            <div class="col-md-5 mb-3">
                <div class="card">
                    <div class="card-header bg-light font-weight-bold"><i class="fa fa-plus mr-1"></i>Add / Update Consumable Item (<code>hms_item</code>)</div>
                    <div class="card-body">
                        <form id="invItemForm">
                            <div class="form-row">
                                <div class="col-md-4 mb-2"><label class="small">Code *</label><input type="text" name="item_code" class="form-control form-control-sm" required placeholder="SUP-SUTURE-30"></div>
                                <div class="col-md-8 mb-2"><label class="small">Name *</label><input type="text" name="item_name" class="form-control form-control-sm" required></div>
                            </div>
                            <div class="form-row">
                                <div class="col-md-4 mb-2"><label class="small">Category</label><select name="category" class="form-control form-control-sm"><option>CONSUMABLE</option><option>SURGICAL</option><option>LINEN</option><option>IMPLANT</option></select></div>
                                <div class="col-md-4 mb-2"><label class="small">UOM</label><select name="unit_of_measure" class="form-control form-control-sm"><option>BOX</option><option>PACK</option><option>PIECE</option></select></div>
                                <div class="col-md-4 mb-2"><label class="small">Reorder Pt</label><input type="number" name="reorder_threshold" class="form-control form-control-sm" value="15"></div>
                            </div>
                            <button type="submit" class="btn btn-sm btn-primary btn-block">Save Catalog Item</button>
                        </form>
                    </div>
                </div>
            </div>
            <div class="col-md-7 mb-3">
                <h6>Stock Movement Audit Ledger (<code>hms_stock_movement</code>)</h6>
                <table class="table table-sm table-bordered bg-white">
                    <thead class="thead-light"><tr><th>Time</th><th>Type</th><th>Item</th><th>Delta</th><th>Notes</th></tr></thead>
                    <tbody>
                    <?php if (empty($movements)): ?>
                        <tr><td colspan="5" class="text-muted text-center">No stock movements recorded yet.</td></tr>
                    <?php else: foreach ($movements as $mv): ?>
                        <tr>
                            <td class="small"><?= htmlspecialchars($mv['recorded_at']) ?></td>
                            <td><span class="badge badge-dark"><?= htmlspecialchars($mv['movement_type']) ?></span></td>
                            <td><?= htmlspecialchars($mv['item_name']) ?></td>
                            <td><strong class="<?= (int)$mv['quantity_delta'] >= 0 ? 'text-success' : 'text-danger' ?>"><?= ((int)$mv['quantity_delta'] >= 0 ? '+' : '') . (int)$mv['quantity_delta'] ?></strong></td>
                            <td class="small"><?= htmlspecialchars((string)$mv['notes']) ?></td>
                        </tr>
                    <?php endforeach; endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>

<script>
(function($) {
    function postInv(data) {
        $.post('index.php', data, function(res) {
            if (res.success) location.reload();
            else alert(res.error || 'Operation failed');
        }, 'json');
    }

    $('#invStockActionForm').on('submit', function(e) { e.preventDefault(); var d = $(this).serializeArray(); d.push({name:'action', value:'inv_stock_action'}); postInv(d); });
    $('#invReqForm').on('submit', function(e) { e.preventDefault(); var d = $(this).serializeArray(); d.push({name:'action', value:'inv_create_req'}); postInv(d); });
    $('.btn-adv-req').on('click', function() { postInv({action: 'inv_advance_req', requisition_id: $(this).data('id'), next_status: $(this).data('next')}); });
    $('#invPoForm').on('submit', function(e) { e.preventDefault(); var d = $(this).serializeArray(); d.push({name:'action', value:'inv_create_po'}); postInv(d); });
    $('#invGrForm').on('submit', function(e) { e.preventDefault(); var d = $(this).serializeArray(); d.push({name:'action', value:'inv_receive_goods'}); postInv(d); });
    $('#invItemForm').on('submit', function(e) { e.preventDefault(); var d = $(this).serializeArray(); d.push({name:'action', value:'inv_save_item'}); postInv(d); });
})(jQuery);
</script>
