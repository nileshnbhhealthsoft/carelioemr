<?php
/**
 * Carelio Hospital EHR - Module 6: BILL (Inpatient Billing, Packages & Pricing)
 */

use OpenEMR\Modules\CarelioBill\Services\BillingService;

$services = BillingService::getServices(false);
$activeServices = array_filter($services, fn($s) => (int)$s['is_active'] === 1);
$packages = BillingService::getPackages();
$encounters = BillingService::getEncountersList();
$ledger = BillingService::getChargeLedger(50);
$reports = BillingService::getBillingReports();
$selectedEnc = (int)($_GET['encounter'] ?? ($encounters[0]['encounter'] ?? 0));
$encSummary = BillingService::getEncounterBillingSummary($selectedEnc);
$freshUuid1 = BillingService::generateUuidV4();
$freshUuid2 = BillingService::generateUuidV4();
?>

<div class="row mb-3">
    <div class="col-md-3">
        <div class="card shadow-sm p-3 bg-white">
            <h6 class="text-muted text-uppercase mb-1" style="font-size: 11px;">Total Billed (HMS)</h6>
            <h3 class="mb-0 font-weight-bold text-success"><?php echo number_format((float)$reports['grand_total'], 2); ?> <small class="text-muted" style="font-size: 13px;">XCD</small></h3>
            <small class="text-muted"><?php echo (int)$reports['total_events']; ?> posted charge events</small>
        </div>
    </div>
    <div class="col-md-3">
        <div class="card shadow-sm p-3 bg-white">
            <h6 class="text-muted text-uppercase mb-1" style="font-size: 11px;">SNOMED CT Services</h6>
            <h3 class="mb-0 font-weight-bold text-primary"><?php echo count($activeServices); ?> <small class="text-muted" style="font-size: 13px;">/ <?php echo count($services); ?></small></h3>
            <small class="text-muted">Active fee schedule items</small>
        </div>
    </div>
    <div class="col-md-3">
        <div class="card shadow-sm p-3 bg-white">
            <h6 class="text-muted text-uppercase mb-1" style="font-size: 11px;">Bundled Packages</h6>
            <h3 class="mb-0 font-weight-bold text-info"><?php echo count($packages); ?></h3>
            <small class="text-muted">Flat-rate hospital packages</small>
        </div>
    </div>
    <div class="col-md-3">
        <div class="card shadow-sm p-3 bg-white">
            <h6 class="text-muted text-uppercase mb-1" style="font-size: 11px;">Duplicates Blocked</h6>
            <h3 class="mb-0 font-weight-bold text-danger"><?php echo (int)$reports['duplicates_blocked']; ?></h3>
            <small class="text-muted">UUID charge deduplications</small>
        </div>
    </div>
</div>

<div id="billAlertBox" class="alert d-none mb-3" role="alert"></div>

<ul class="nav nav-tabs mb-3" id="billTabs" role="tablist">
    <li class="nav-item"><a class="nav-link active" data-toggle="tab" href="#bill-encounter" role="tab"><i class="fa fa-hospital-o mr-1"></i> Encounter Billing &amp; Packages</a></li>
    <li class="nav-item"><a class="nav-link" data-toggle="tab" href="#bill-services" role="tab"><i class="fa fa-list-alt mr-1"></i> SNOMED CT Fee Schedule (<?php echo count($services); ?>)</a></li>
    <li class="nav-item"><a class="nav-link" data-toggle="tab" href="#bill-packages" role="tab"><i class="fa fa-cubes mr-1"></i> Bundled Packages (<?php echo count($packages); ?>)</a></li>
    <li class="nav-item"><a class="nav-link" data-toggle="tab" href="#bill-ledger" role="tab"><i class="fa fa-shield mr-1"></i> Deduplication Ledger (<?php echo count($ledger); ?>)</a></li>
    <li class="nav-item"><a class="nav-link" data-toggle="tab" href="#bill-reports" role="tab"><i class="fa fa-bar-chart mr-1"></i> BILL Reports</a></li>
</ul>

<div class="tab-content">
    <!-- TAB 1: ENCOUNTER BILLING & PACKAGES -->
    <div class="tab-pane fade show active" id="bill-encounter" role="tabpanel">
        <div class="row">
            <div class="col-md-5">
                <div class="card shadow-sm p-3 mb-3">
                    <h5 class="mb-2"><i class="fa fa-plus-circle text-success mr-1"></i> Post SNOMED CT Charge (UUID Protected)</h5>
                    <form id="formBillCharge">
                        <input type="hidden" name="action" value="bill_post_charge">
                        <div class="form-group">
                            <label><strong>Encounter *</strong></label>
                            <select name="encounter_id" class="form-control form-control-sm bill-enc-select" required>
                                <option value="">-- Select Encounter --</option>
                                <?php foreach ($encounters as $e): ?>
                                    <option value="<?php echo (int)$e['encounter']; ?>" data-pid="<?php echo (int)$e['pid']; ?>" <?php echo (int)$e['encounter'] === $selectedEnc ? 'selected' : ''; ?>>
                                        #<?php echo (int)$e['encounter']; ?> &mdash; <?php echo htmlspecialchars(trim(($e['fname'] ?? '') . ' ' . ($e['lname'] ?? ''))); ?> (<?php echo htmlspecialchars($e['class_code'] ?? 'AMB'); ?>)
                                    </option>
                                <?php endforeach; ?>
                            </select>
                            <input type="hidden" name="pid" class="bill-enc-pid" value="<?php echo (int)($encSummary['pid'] ?? 0); ?>">
                        </div>
                        <div class="form-group">
                            <label><strong>SNOMED CT Service *</strong></label>
                            <select id="billServicePicker" class="form-control form-control-sm">
                                <option value="">-- Select SNOMED CT Service --</option>
                                <?php foreach ($activeServices as $s): ?>
                                    <option value="<?php echo htmlspecialchars($s['internal_service_code']); ?>"
                                            data-desc="<?php echo htmlspecialchars($s['description']); ?>"
                                            data-price="<?php echo htmlspecialchars($s['base_price']); ?>"
                                            data-cat="<?php echo htmlspecialchars($s['service_category']); ?>">
                                        [<?php echo htmlspecialchars($s['snomed_concept_id'] ?? $s['internal_service_code']); ?>] <?php echo htmlspecialchars($s['description']); ?> (<?php echo number_format((float)$s['base_price'], 2); ?> XCD)
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="form-row">
                            <div class="form-group col-md-4"><label><strong>Category</strong></label>
                                <select name="service_type" id="billServiceType" class="form-control form-control-sm">
                                    <option value="PROCEDURE">PROCEDURE</option><option value="BED_NIGHT">BED_NIGHT</option><option value="LAB">LAB</option><option value="MEDICATION">MEDICATION</option><option value="CONSUMABLE">CONSUMABLE</option>
                                </select>
                            </div>
                            <div class="form-group col-md-4"><label><strong>Code</strong></label><input type="text" name="service_code" id="billServiceCode" class="form-control form-control-sm" placeholder="SVC-BED-WARD"></div>
                            <div class="form-group col-md-4"><label><strong>Amount (XCD) *</strong></label><input type="number" step="0.01" name="amount" id="billServiceAmount" class="form-control form-control-sm" required></div>
                        </div>
                        <div class="form-group"><label><strong>Description *</strong></label><input type="text" name="description" id="billServiceDesc" class="form-control form-control-sm" required></div>
                        <div class="form-group">
                            <label><strong>Charge UUID (Deduplication Key)</strong></label>
                            <div class="input-group input-group-sm">
                                <input type="text" name="charge_uuid" id="billChargeUuid" class="form-control" value="<?php echo htmlspecialchars($freshUuid1); ?>">
                                <div class="input-group-append"><button type="button" class="btn btn-outline-secondary" id="btnNewUuid1" title="Generate Fresh UUID"><i class="fa fa-refresh"></i></button></div>
                            </div>
                            <small class="text-muted">Submitting twice with the same UUID is automatically blocked.</small>
                        </div>
                        <button type="submit" class="btn btn-success btn-sm btn-block"><i class="fa fa-check mr-1"></i> Post Charge to OpenEMR Billing</button>
                    </form>
                </div>

                <div class="card shadow-sm p-3">
                    <h5 class="mb-2"><i class="fa fa-cubes text-info mr-1"></i> Apply Bundled Hospital Package</h5>
                    <form id="formApplyPackage">
                        <input type="hidden" name="action" value="bill_apply_package">
                        <div class="form-group">
                            <label><strong>Encounter *</strong></label>
                            <select name="encounter_id" class="form-control form-control-sm bill-enc-select" required>
                                <option value="">-- Select Encounter --</option>
                                <?php foreach ($encounters as $e): ?>
                                    <option value="<?php echo (int)$e['encounter']; ?>" data-pid="<?php echo (int)$e['pid']; ?>" <?php echo (int)$e['encounter'] === $selectedEnc ? 'selected' : ''; ?>>
                                        #<?php echo (int)$e['encounter']; ?> &mdash; <?php echo htmlspecialchars(trim(($e['fname'] ?? '') . ' ' . ($e['lname'] ?? ''))); ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                            <input type="hidden" name="pid" class="bill-enc-pid" value="<?php echo (int)($encSummary['pid'] ?? 0); ?>">
                        </div>
                        <div class="form-group">
                            <label><strong>Package *</strong></label>
                            <select name="package_id" class="form-control form-control-sm" required>
                                <?php foreach ($packages as $p): ?>
                                    <option value="<?php echo (int)$p['id']; ?>"><?php echo htmlspecialchars($p['package_name']); ?> (<?php echo number_format((float)$p['total_package_price'], 2); ?> XCD)</option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="form-group">
                            <label><strong>Package Charge UUID</strong></label>
                            <input type="text" name="charge_uuid" id="billPkgUuid" class="form-control form-control-sm" value="<?php echo htmlspecialchars($freshUuid2); ?>">
                        </div>
                        <button type="submit" class="btn btn-info btn-sm btn-block"><i class="fa fa-bolt mr-1"></i> Apply Flat-Rate Package</button>
                    </form>
                </div>
            </div>

            <div class="col-md-7">
                <div class="card shadow-sm p-3">
                    <div class="d-flex justify-content-between align-items-center mb-3">
                        <h5 class="mb-0"><i class="fa fa-file-text-o mr-1"></i> Encounter Billing Summary <?php echo $selectedEnc > 0 ? "(#$selectedEnc)" : ''; ?></h5>
                        <div>
                            <span class="badge badge-primary px-2 py-1">Billed: <?php echo number_format($encSummary['total_billed'], 2); ?> XCD</span>
                            <span class="badge badge-success px-2 py-1">Deposits (REG): <?php echo number_format($encSummary['total_deposits'], 2); ?> XCD</span>
                            <span class="badge badge-warning text-dark px-2 py-1">Net Balance: <?php echo number_format($encSummary['net_balance'], 2); ?> XCD</span>
                        </div>
                    </div>
                    <table class="table table-sm table-hover">
                        <thead class="thead-light"><tr><th>UUID</th><th>Type</th><th>Description</th><th>Amount</th><th>OpenEMR Billing #</th></tr></thead>
                        <tbody>
                            <?php if (empty($encSummary['charges'])): ?>
                                <tr><td colspan="5" class="text-center text-muted py-4">No HMS charges posted for this encounter yet.</td></tr>
                            <?php else: ?>
                                <?php foreach ($encSummary['charges'] as $c): ?>
                                    <tr>
                                        <td><code style="font-size: 11px;"><?php echo htmlspecialchars(substr($c['charge_uuid'], 0, 13)); ?>&hellip;</code></td>
                                        <td><span class="badge badge-secondary"><?php echo htmlspecialchars($c['service_type']); ?></span></td>
                                        <td><?php echo htmlspecialchars($c['description']); ?></td>
                                        <td><strong><?php echo number_format((float)$c['amount'], 2); ?></strong> XCD</td>
                                        <td><?php echo $c['billing_id'] ? '<span class="badge badge-success">#' . (int)$c['billing_id'] . '</span>' : '—'; ?></td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>

    <!-- TAB 2: SNOMED CT FEE SCHEDULE -->
    <div class="tab-pane fade" id="bill-services" role="tabpanel">
        <div class="row">
            <div class="col-md-4">
                <div class="card shadow-sm p-3 mb-3">
                    <h5 class="mb-2"><i class="fa fa-plus text-success mr-1"></i> Add SNOMED CT Service</h5>
                    <form id="formCreateService">
                        <input type="hidden" name="action" value="bill_create_service">
                        <div class="form-row">
                            <div class="form-group col-md-6"><label><strong>Service Code *</strong></label><input type="text" name="internal_service_code" class="form-control form-control-sm" placeholder="SVC-ICU-DAY" required></div>
                            <div class="form-group col-md-6"><label><strong>SNOMED Concept ID</strong></label><input type="number" name="snomed_concept_id" class="form-control form-control-sm" placeholder="309904001"></div>
                        </div>
                        <div class="form-group"><label><strong>Description *</strong></label><input type="text" name="description" class="form-control form-control-sm" required></div>
                        <div class="form-row">
                            <div class="form-group col-md-6"><label><strong>Category *</strong></label>
                                <select name="service_category" class="form-control form-control-sm">
                                    <option value="PROCEDURE">PROCEDURE</option><option value="BED_NIGHT">BED_NIGHT</option><option value="LAB">LAB</option><option value="MEDICATION">MEDICATION</option><option value="CONSUMABLE">CONSUMABLE</option>
                                </select>
                            </div>
                            <div class="form-group col-md-6"><label><strong>Base Price (XCD) *</strong></label><input type="number" step="0.01" name="base_price" class="form-control form-control-sm" required></div>
                        </div>
                        <div class="form-group"><label><strong>Insurance Billing Code</strong></label><input type="text" name="insurance_billing_code" class="form-control form-control-sm" placeholder="INS-SLU-001"></div>
                        <button type="submit" class="btn btn-success btn-sm btn-block"><i class="fa fa-save mr-1"></i> Save Service</button>
                    </form>
                </div>
            </div>
            <div class="col-md-8">
                <div class="card shadow-sm p-3">
                    <h5 class="mb-3"><i class="fa fa-list-alt mr-1"></i> SNOMED CT Procedure &amp; Bed Fee Schedule</h5>
                    <table class="table table-sm table-hover">
                        <thead class="thead-light"><tr><th>Code</th><th>SNOMED CT</th><th>Description</th><th>Category</th><th>Price (XCD)</th><th>Status</th><th>Action</th></tr></thead>
                        <tbody>
                            <?php foreach ($services as $s): ?>
                                <tr>
                                    <td><code><?php echo htmlspecialchars($s['internal_service_code']); ?></code></td>
                                    <td><?php echo htmlspecialchars($s['snomed_concept_id'] ?? '—'); ?></td>
                                    <td><strong><?php echo htmlspecialchars($s['description']); ?></strong><br><small class="text-muted">Ins: <?php echo htmlspecialchars($s['insurance_billing_code'] ?? '—'); ?></small></td>
                                    <td><span class="badge badge-info"><?php echo htmlspecialchars($s['service_category']); ?></span></td>
                                    <td><strong><?php echo number_format((float)$s['base_price'], 2); ?></strong></td>
                                    <td><?php echo (int)$s['is_active'] === 1 ? '<span class="badge badge-success">Active</span>' : '<span class="badge badge-secondary">Inactive</span>'; ?></td>
                                    <td><button class="btn btn-xs btn-outline-secondary btn-toggle-svc" data-id="<?php echo (int)$s['id']; ?>" data-active="<?php echo (int)$s['is_active'] === 1 ? 0 : 1; ?>"><?php echo (int)$s['is_active'] === 1 ? 'Disable' : 'Enable'; ?></button></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>

    <!-- TAB 3: BUNDLED PACKAGES -->
    <div class="tab-pane fade" id="bill-packages" role="tabpanel">
        <div class="row">
            <div class="col-md-4">
                <div class="card shadow-sm p-3 mb-3">
                    <h5 class="mb-2"><i class="fa fa-plus text-info mr-1"></i> Create Bundled Package</h5>
                    <form id="formCreatePackage">
                        <input type="hidden" name="action" value="bill_create_package">
                        <div class="form-row">
                            <div class="form-group col-md-6"><label><strong>Package Code *</strong></label><input type="text" name="package_code" class="form-control form-control-sm" placeholder="PKG-CSECTION" required></div>
                            <div class="form-group col-md-6"><label><strong>Flat Price (XCD) *</strong></label><input type="number" step="0.01" name="total_package_price" class="form-control form-control-sm" required></div>
                        </div>
                        <div class="form-group"><label><strong>Package Name *</strong></label><input type="text" name="package_name" class="form-control form-control-sm" required></div>
                        <div class="form-row">
                            <div class="form-group col-md-7"><label><strong>Specialty</strong></label><input type="text" name="specialty" class="form-control form-control-sm" placeholder="Obstetrics"></div>
                            <div class="form-group col-md-5"><label><strong>Days</strong></label><input type="number" name="duration_days" class="form-control form-control-sm" value="2" min="1"></div>
                        </div>
                        <div class="form-group">
                            <label><strong>Included Services</strong></label>
                            <select name="service_ids[]" class="form-control form-control-sm" multiple size="4">
                                <?php foreach ($activeServices as $s): ?>
                                    <option value="<?php echo (int)$s['id']; ?>"><?php echo htmlspecialchars($s['description']); ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <button type="submit" class="btn btn-info btn-sm btn-block"><i class="fa fa-save mr-1"></i> Save Package</button>
                    </form>
                </div>
            </div>
            <div class="col-md-8">
                <div class="card shadow-sm p-3">
                    <h5 class="mb-3"><i class="fa fa-cubes mr-1"></i> All-Inclusive Hospital Packages</h5>
                    <?php foreach ($packages as $p): ?>
                        <div class="border rounded p-2 mb-2 bg-light">
                            <div class="d-flex justify-content-between align-items-center">
                                <div><strong><?php echo htmlspecialchars($p['package_name']); ?></strong> <code class="ml-1"><?php echo htmlspecialchars($p['package_code']); ?></code></div>
                                <span class="badge badge-success px-2 py-1"><?php echo number_format((float)$p['total_package_price'], 2); ?> XCD (<?php echo (int)$p['duration_days']; ?>d)</span>
                            </div>
                            <small class="text-muted d-block mb-1"><?php echo htmlspecialchars($p['description'] ?? ''); ?></small>
                            <ul class="mb-0 pl-3 small">
                                <?php foreach ($p['items'] as $it): ?>
                                    <li><?php echo (int)$it['quantity_included']; ?>x <?php echo htmlspecialchars($it['description']); ?> (<code><?php echo htmlspecialchars($it['internal_service_code']); ?></code>)</li>
                                <?php endforeach; ?>
                            </ul>
                        </div>
                    <?php endforeach; ?>
                </div>
            </div>
        </div>
    </div>

    <!-- TAB 4: DEDUPLICATION LEDGER -->
    <div class="tab-pane fade" id="bill-ledger" role="tabpanel">
        <div class="card shadow-sm p-3">
            <h5 class="mb-3"><i class="fa fa-shield text-success mr-1"></i> Charge Deduplication Ledger (<code>hms_charge_event</code>)</h5>
            <table class="table table-sm table-hover">
                <thead class="thead-light"><tr><th>Charge UUID</th><th>Patient</th><th>Encounter</th><th>Type</th><th>Description</th><th>Amount</th><th>Billing #</th><th>Time</th></tr></thead>
                <tbody>
                    <?php if (empty($ledger)): ?>
                        <tr><td colspan="8" class="text-center text-muted py-4">No charge events recorded yet.</td></tr>
                    <?php else: ?>
                        <?php foreach ($ledger as $l): ?>
                            <tr>
                                <td><code style="font-size: 11px;"><?php echo htmlspecialchars($l['charge_uuid']); ?></code></td>
                                <td><?php echo htmlspecialchars(trim(($l['fname'] ?? '') . ' ' . ($l['lname'] ?? ''))); ?></td>
                                <td>#<?php echo (int)$l['encounter_id']; ?></td>
                                <td><span class="badge badge-info"><?php echo htmlspecialchars($l['service_type']); ?></span></td>
                                <td><?php echo htmlspecialchars($l['description']); ?></td>
                                <td><strong><?php echo number_format((float)$l['amount'], 2); ?></strong> XCD</td>
                                <td><?php echo $l['billing_id'] ? '<span class="badge badge-success">#' . (int)$l['billing_id'] . '</span>' : '—'; ?></td>
                                <td><small><?php echo htmlspecialchars(substr($l['created_at'], 0, 16)); ?></small></td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>

    <!-- TAB 5: BILL REPORTS -->
    <div class="tab-pane fade" id="bill-reports" role="tabpanel">
        <div class="card shadow-sm p-3">
            <h5 class="mb-3"><i class="fa fa-bar-chart mr-1"></i> Revenue &amp; Deduplication Summary by Category</h5>
            <table class="table table-sm table-bordered">
                <thead class="thead-light"><tr><th>Service Category</th><th>Charge Events</th><th>Total Amount (XCD)</th></tr></thead>
                <tbody>
                    <?php if (empty($reports['by_category'])): ?>
                        <tr><td colspan="3" class="text-center text-muted py-3">No charges billed yet.</td></tr>
                    <?php else: ?>
                        <?php foreach ($reports['by_category'] as $row): ?>
                            <tr>
                                <td><strong><?php echo htmlspecialchars($row['service_type']); ?></strong></td>
                                <td><?php echo (int)$row['cnt']; ?></td>
                                <td><?php echo number_format((float)$row['total_amount'], 2); ?> XCD</td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<script>
$(function () {
    function showBillAlert(ok, msg) {
        $('#billAlertBox').removeClass('d-none alert-success alert-danger')
            .addClass(ok ? 'alert-success' : 'alert-danger')
            .html('<strong>' + (ok ? 'Success:' : 'Action Refused:') + '</strong> ' + $('<div>').text(msg).html());
    }

    $('.bill-enc-select').on('change', function () {
        var pid = $(this).find(':selected').data('pid') || '';
        $(this).closest('form').find('.bill-enc-pid').val(pid);
    }).trigger('change');

    $('#billServicePicker').on('change', function () {
        var opt = $(this).find(':selected');
        if (opt.val()) {
            $('#billServiceCode').val(opt.val());
            $('#billServiceDesc').val(opt.data('desc') || '');
            $('#billServiceAmount').val(opt.data('price') || '');
            $('#billServiceType').val(opt.data('cat') || 'PROCEDURE');
        }
    });

    $('#btnNewUuid1').on('click', function () {
        $('#billChargeUuid').val(crypto.randomUUID ? crypto.randomUUID() : 'hms-' + Date.now() + '-' + Math.floor(Math.random() * 10000));
    });

    $('#formBillCharge, #formApplyPackage, #formCreateService, #formCreatePackage').on('submit', function (e) {
        e.preventDefault();
        $.post('index.php', $(this).serialize(), function (res) {
            showBillAlert(res.success, res.message || res.error || 'Completed');
            if (res.success) {
                setTimeout(function () { location.reload(); }, 900);
            }
        }, 'json');
    });

    $('.btn-toggle-svc').on('click', function () {
        $.post('index.php', {
            action: 'bill_toggle_service',
            service_id: $(this).data('id'),
            is_active: $(this).data('active')
        }, function (res) {
            showBillAlert(res.success, res.message || res.error);
            if (res.success) setTimeout(function () { location.reload(); }, 700);
        }, 'json');
    });
});
</script>
