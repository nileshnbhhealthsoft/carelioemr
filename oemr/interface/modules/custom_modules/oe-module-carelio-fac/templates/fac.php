<ul class="nav nav-tabs mb-4" id="facTabs" role="tablist">
    <li class="nav-item"><a class="nav-link active" data-toggle="tab" href="#fac-tab-clean" role="tab"><i class="fa fa-broom mr-1"></i>Housekeeping &amp; Cleaning Queue</a></li>
    <li class="nav-item"><a class="nav-link" data-toggle="tab" href="#fac-tab-wo" role="tab"><i class="fa fa-wrench mr-1"></i>Facilities Work Orders</a></li>
    <li class="nav-item"><a class="nav-link" data-toggle="tab" href="#fac-tab-bio" role="tab"><i class="fa fa-stethoscope mr-1"></i>Biomedical Assets &amp; Calibration</a></li>
    <li class="nav-item"><a class="nav-link" data-toggle="tab" href="#fac-tab-ops" role="tab"><i class="fa fa-shield-alt mr-1"></i>Waste, Visitors, Fleet &amp; Reports</a></li>
</ul>

<div class="tab-content">
    <!-- TAB 1: Housekeeping & Cleaning Queue -->
    <div class="tab-pane fade show active" id="fac-tab-clean" role="tabpanel">
        <h6>Discharge-Triggered Bed Cleaning Queue (<code>hms_task</code>)</h6>
        <p class="small text-muted">Completing &amp; inspecting cleaning clears the <code>HOUSEKEEPING</code> block, while preserving any separate <code>MAINTENANCE</code> or <code>INFECTION_CONTROL</code> block on the bed.</p>
        <table class="table table-sm table-bordered bg-white">
            <thead class="thead-light"><tr><th>Bed</th><th>Task Type</th><th>Task Status</th><th>ADT Bed Status</th><th>Created</th><th>Action</th></tr></thead>
            <tbody>
            <?php if (empty($tasks)): ?>
                <tr><td colspan="6" class="text-muted text-center">No housekeeping bed-cleaning tasks yet.</td></tr>
            <?php else: foreach ($tasks as $t): ?>
                <tr>
                    <td><strong><?= htmlspecialchars((string)$t['bed_label']) ?></strong></td>
                    <td><?= htmlspecialchars($t['task_type']) ?></td>
                    <td><span class="badge badge-<?= $t['status'] === 'INSPECTED' ? 'success' : 'warning' ?>"><?= htmlspecialchars($t['status']) ?></span></td>
                    <td class="small"><?= htmlspecialchars((string)$t['bed_status']) ?></td>
                    <td class="small"><?= htmlspecialchars($t['created_at']) ?></td>
                    <td>
                        <?php if ($t['status'] === 'PENDING'): ?>
                            <button type="button" class="btn btn-xs btn-outline-primary btn-fac-task" data-id="<?= (int)$t['task_id'] ?>" data-next="IN_PROGRESS">Start Clean</button>
                        <?php endif; ?>
                        <?php if ($t['status'] !== 'INSPECTED'): ?>
                            <button type="button" class="btn btn-xs btn-success btn-fac-task" data-id="<?= (int)$t['task_id'] ?>" data-next="INSPECTED">Mark Inspected</button>
                        <?php else: ?>
                            <span class="text-success small">Inspected</span>
                        <?php endif; ?>
                    </td>
                </tr>
            <?php endforeach; endif; ?>
            </tbody>
        </table>
    </div>

    <!-- TAB 2: Facilities Work Orders -->
    <div class="tab-pane fade" id="fac-tab-wo" role="tabpanel">
        <div class="row">
            <div class="col-md-4 mb-3">
                <div class="card">
                    <div class="card-header bg-light font-weight-bold"><i class="fa fa-plus-circle mr-1"></i>Submit Work Order (<code>hms_work_order</code>)</div>
                    <div class="card-body">
                        <form id="facWoForm">
                            <div class="mb-2"><label class="small">Ward / Location *</label><input type="text" name="location_label" class="form-control form-control-sm" required placeholder="e.g., Surgical Ward Room 2"></div>
                            <div class="form-row">
                                <div class="col-md-6 mb-2"><label class="small">Category</label><select name="category" class="form-control form-control-sm"><option>GENERAL</option><option>OXYGEN_GAS</option><option>PLUMBING</option><option>ELECTRICAL</option><option>HVAC</option><option>BIOMEDICAL</option></select></div>
                                <div class="col-md-6 mb-2"><label class="small">Priority</label><select name="priority" class="form-control form-control-sm"><option>EMERGENCY</option><option selected>URGENT</option><option>ROUTINE</option></select></div>
                            </div>
                            <div class="mb-2"><label class="small">Linked Asset (Optional)</label>
                                <select name="asset_id" class="form-control form-control-sm">
                                    <option value="">-- None --</option>
                                    <?php foreach ($assets as $a): ?><option value="<?= (int)$a['asset_id'] ?>"><?= htmlspecialchars($a['asset_tag'] . ' - ' . $a['asset_name']) ?></option><?php endforeach; ?>
                                </select>
                            </div>
                            <div class="mb-2"><label class="small">Fault Description *</label><textarea name="description" rows="2" class="form-control form-control-sm" required placeholder="e.g., Wall oxygen outlet pressure low"></textarea></div>
                            <button type="submit" class="btn btn-sm btn-primary btn-block">Create Work Order</button>
                        </form>
                    </div>
                </div>
            </div>
            <div class="col-md-8 mb-3">
                <h6>Hospital Work Orders</h6>
                <table class="table table-sm table-bordered bg-white">
                    <thead class="thead-light"><tr><th>WO #</th><th>Location</th><th>Category / Priority</th><th>Description</th><th>Status</th><th>Action</th></tr></thead>
                    <tbody>
                    <?php if (empty($workOrders)): ?>
                        <tr><td colspan="6" class="text-muted text-center">No work orders yet.</td></tr>
                    <?php else: foreach ($workOrders as $w): ?>
                        <tr>
                            <td><code><?= htmlspecialchars($w['wo_number']) ?></code></td>
                            <td><?= htmlspecialchars($w['location_label']) ?></td>
                            <td><span class="badge badge-secondary"><?= htmlspecialchars($w['category']) ?></span> <span class="badge badge-<?= $w['priority'] === 'EMERGENCY' ? 'danger' : 'warning' ?>"><?= htmlspecialchars($w['priority']) ?></span></td>
                            <td class="small"><?= htmlspecialchars($w['description']) ?></td>
                            <td><span class="badge badge-info"><?= htmlspecialchars($w['status']) ?></span></td>
                            <td>
                                <?php if ($w['status'] === 'OPEN'): ?>
                                    <button type="button" class="btn btn-xs btn-outline-primary btn-wo-st" data-id="<?= (int)$w['wo_id'] ?>" data-st="IN_PROGRESS">Start</button>
                                <?php endif; ?>
                                <?php if ($w['status'] !== 'COMPLETED' && $w['status'] !== 'CLOSED'): ?>
                                    <button type="button" class="btn btn-xs btn-success btn-wo-st" data-id="<?= (int)$w['wo_id'] ?>" data-st="COMPLETED">Complete</button>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <!-- TAB 3: Biomedical Assets & Calibration -->
    <div class="tab-pane fade" id="fac-tab-bio" role="tabpanel">
        <div class="row mb-4">
            <div class="col-md-4 mb-3">
                <div class="card">
                    <div class="card-header bg-light font-weight-bold"><i class="fa fa-plus mr-1"></i>Register Biomedical Asset (<code>hms_asset</code>)</div>
                    <div class="card-body">
                        <form id="facAssetForm">
                            <div class="form-row">
                                <div class="col-md-5 mb-2"><label class="small">Tag *</label><input type="text" name="asset_tag" class="form-control form-control-sm" required placeholder="BIO-PUMP-02"></div>
                                <div class="col-md-7 mb-2"><label class="small">Asset Name *</label><input type="text" name="asset_name" class="form-control form-control-sm" required></div>
                            </div>
                            <div class="form-row">
                                <div class="col-md-6 mb-2"><label class="small">Category</label><select name="category" class="form-control form-control-sm"><option>VENTILATOR</option><option>DIALYSIS</option><option>DEFIBRILLATOR</option><option>MONITOR</option><option>GENERATOR</option><option>GAS_SYSTEM</option><option>GENERAL</option></select></div>
                                <div class="col-md-6 mb-2"><label class="small">Cal Interval (days)</label><input type="number" name="calibration_interval_days" class="form-control form-control-sm" value="180"></div>
                            </div>
                            <div class="mb-2"><label class="small">Location</label><input type="text" name="location_label" class="form-control form-control-sm" value="ICU"></div>
                            <button type="submit" class="btn btn-sm btn-primary btn-block">Save Asset</button>
                        </form>
                    </div>
                </div>
            </div>
            <div class="col-md-8 mb-3">
                <h6>Biomedical &amp; Plant Asset Register</h6>
                <table class="table table-sm table-bordered bg-white">
                    <thead class="thead-light"><tr><th>Tag</th><th>Asset</th><th>Category</th><th>Location</th><th>Next Calibration</th><th>Action</th></tr></thead>
                    <tbody>
                    <?php foreach ($assets as $a): ?>
                        <tr>
                            <td><code><?= htmlspecialchars($a['asset_tag']) ?></code></td>
                            <td><?= htmlspecialchars($a['asset_name']) ?></td>
                            <td><span class="badge badge-secondary"><?= htmlspecialchars($a['category']) ?></span></td>
                            <td><?= htmlspecialchars($a['location_label']) ?></td>
                            <td>
                                <?php $overdue = strtotime((string)$a['next_due_date']) < strtotime(date('Y-m-d')); ?>
                                <span class="badge badge-<?= $overdue ? 'danger' : 'success' ?>"><?= htmlspecialchars((string)$a['next_due_date']) ?><?= $overdue ? ' (OVERDUE)' : '' ?></span>
                            </td>
                            <td><button type="button" class="btn btn-xs btn-outline-success btn-fac-cal" data-id="<?= (int)$a['asset_id'] ?>">Complete Calibration</button></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <!-- TAB 4: Waste, Visitors, Fleet & Reports -->
    <div class="tab-pane fade" id="fac-tab-ops" role="tabpanel">
        <div class="row mb-4">
            <div class="col-md-4 mb-3">
                <div class="card h-100">
                    <div class="card-header bg-light font-weight-bold">Biohazard Waste Log (<code>hms_waste_log</code>)</div>
                    <div class="card-body">
                        <form id="facWasteForm" class="mb-2">
                            <div class="form-row">
                                <div class="col-md-6 mb-2"><select name="waste_category" class="form-control form-control-sm"><option>BIOHAZARD</option><option>SHARPS</option><option>PHARMACEUTICAL</option><option>GENERAL</option></select></div>
                                <div class="col-md-6 mb-2"><input type="number" step="0.1" name="weight_kg" class="form-control form-control-sm" placeholder="Weight kg" value="12.5"></div>
                            </div>
                            <div class="mb-2"><input type="text" name="manifest_number" class="form-control form-control-sm" placeholder="Manifest #"></div>
                            <button type="submit" class="btn btn-sm btn-warning btn-block">Log Waste (Total: <?= $reports['waste_kg'] ?> kg)</button>
                        </form>
                        <?php foreach (array_slice($wasteLogs, 0, 5) as $wl): ?>
                            <div class="small border-top py-1"><?= htmlspecialchars($wl['waste_category']) ?>: <strong><?= $wl['weight_kg'] ?> kg</strong> (<?= htmlspecialchars($wl['logged_at']) ?>)</div>
                        <?php endforeach; ?>
                    </div>
                </div>
            </div>

            <div class="col-md-4 mb-3">
                <div class="card h-100">
                    <div class="card-header bg-light font-weight-bold">Security Visitor Log (<code>hms_visitor_log</code>)</div>
                    <div class="card-body">
                        <form id="facVisitorForm" class="mb-2">
                            <div class="mb-2"><input type="text" name="visitor_name" class="form-control form-control-sm" required placeholder="Visitor Name *"></div>
                            <div class="mb-2"><input type="text" name="visiting_ward_or_person" class="form-control form-control-sm" required placeholder="Visiting Ward / Patient *"></div>
                            <button type="submit" class="btn btn-sm btn-primary btn-block">Check In Visitor</button>
                        </form>
                        <?php foreach (array_slice($visitors, 0, 5) as $v): ?>
                            <div class="d-flex justify-content-between align-items-center small border-top py-1">
                                <span><strong><?= htmlspecialchars($v['visitor_name']) ?></strong> → <?= htmlspecialchars($v['visiting_ward_or_person']) ?></span>
                                <?php if (empty($v['checked_out_at'])): ?>
                                    <button type="button" class="btn btn-xs btn-outline-secondary btn-vis-out" data-id="<?= (int)$v['visitor_id'] ?>">Out</button>
                                <?php else: ?>
                                    <span class="text-muted">Out</span>
                                <?php endif; ?>
                            </div>
                        <?php endforeach; ?>
                    </div>
                </div>
            </div>

            <div class="col-md-4 mb-3">
                <div class="card h-100">
                    <div class="card-header bg-light font-weight-bold">Fleet &amp; Vehicle Booking (<code>hms_vehicle_booking</code>)</div>
                    <div class="card-body">
                        <form id="facVehForm" class="mb-2">
                            <div class="mb-2"><input type="text" name="vehicle_name" class="form-control form-control-sm" required placeholder="e.g., Ambulance #2"></div>
                            <div class="mb-2"><input type="text" name="purpose" class="form-control form-control-sm" required placeholder="Purpose / Transfer"></div>
                            <button type="submit" class="btn btn-sm btn-dark btn-block">Book Vehicle</button>
                        </form>
                        <?php foreach (array_slice($vehicles, 0, 5) as $vb): ?>
                            <div class="small border-top py-1"><strong><?= htmlspecialchars($vb['vehicle_name']) ?></strong>: <?= htmlspecialchars($vb['purpose']) ?></div>
                        <?php endforeach; ?>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<script>
(function($) {
    function postFac(data) {
        $.post('index.php', data, function(res) {
            if (res.success) location.reload();
            else alert(res.error || 'Operation failed');
        }, 'json');
    }

    $('.btn-fac-task').on('click', function() { postFac({action: 'fac_advance_task', task_id: $(this).data('id'), next_status: $(this).data('next')}); });
    $('#facWoForm').on('submit', function(e) { e.preventDefault(); var d = $(this).serializeArray(); d.push({name:'action', value:'fac_create_wo'}); postFac(d); });
    $('.btn-wo-st').on('click', function() { postFac({action: 'fac_wo_status', wo_id: $(this).data('id'), status: $(this).data('st')}); });
    $('#facAssetForm').on('submit', function(e) { e.preventDefault(); var d = $(this).serializeArray(); d.push({name:'action', value:'fac_save_asset'}); postFac(d); });
    $('.btn-fac-cal').on('click', function() { postFac({action: 'fac_complete_cal', asset_id: $(this).data('id')}); });
    $('#facWasteForm').on('submit', function(e) { e.preventDefault(); var d = $(this).serializeArray(); d.push({name:'action', value:'fac_log_waste'}); postFac(d); });
    $('#facVisitorForm').on('submit', function(e) { e.preventDefault(); var d = $(this).serializeArray(); d.push({name:'action', value:'fac_checkin_visitor'}); postFac(d); });
    $('.btn-vis-out').on('click', function() { postFac({action: 'fac_checkout_visitor', visitor_id: $(this).data('id')}); });
    $('#facVehForm').on('submit', function(e) { e.preventDefault(); var d = $(this).serializeArray(); d.push({name:'action', value:'fac_book_vehicle'}); postFac(d); });
})(jQuery);
</script>
