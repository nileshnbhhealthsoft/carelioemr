<?php
/**
 * Carelio Hospital EHR - Module 11 (Spec 18.11): LIS (OpenELIS Global)
 */

use OpenEMR\Modules\CarelioLis\Services\LisService;

$accessions = LisService::getAccessions(40);
$mappings = LisService::getTestMappings();
$orders = LisService::getLabOrders();
$patients = LisService::getPatientsList();
$elisUrl = LisService::getOpenElISUrl();
$reports = LisService::getLisReports();
$freshMsgUuid = LisService::generateUuidV4();
$selectedPid = (int)($_GET['pid'] ?? ($patients[0]['pid'] ?? 0));

$inLabCount = count(array_filter($accessions, fn($a) => $a['status'] === 'RECEIVED_IN_LAB'));
$analysedCount = count(array_filter($accessions, fn($a) => $a['status'] === 'ANALYSED'));
?>

<div class="row mb-3">
    <div class="col-md-3">
        <div class="card shadow-sm p-3 bg-white">
            <h6 class="text-muted text-uppercase mb-1" style="font-size: 11px;">Barcoded Specimens</h6>
            <h3 class="mb-0 font-weight-bold text-primary"><?php echo count($accessions); ?></h3>
            <small class="text-muted"><?php echo $inLabCount; ?> received in lab</small>
        </div>
    </div>
    <div class="col-md-3">
        <div class="card shadow-sm p-3 bg-white">
            <h6 class="text-muted text-uppercase mb-1" style="font-size: 11px;">Analysed Results</h6>
            <h3 class="mb-0 font-weight-bold text-success"><?php echo $analysedCount; ?></h3>
            <small class="text-muted">Posted to OpenEMR charts</small>
        </div>
    </div>
    <div class="col-md-3">
        <div class="card shadow-sm p-3 bg-white">
            <h6 class="text-muted text-uppercase mb-1" style="font-size: 11px;">Rejected Specimens</h6>
            <h3 class="mb-0 font-weight-bold text-danger"><?php echo count($reports['rejected']); ?></h3>
            <small class="text-muted">Hemolyzed / unlabeled</small>
        </div>
    </div>
    <div class="col-md-3">
        <div class="card shadow-sm p-3 bg-white">
            <h6 class="text-muted text-uppercase mb-1" style="font-size: 11px;">LOINC Test Mappings</h6>
            <h3 class="mb-0 font-weight-bold text-info"><?php echo count($mappings); ?></h3>
            <small class="text-muted">OpenEMR &harr; OpenELIS</small>
        </div>
    </div>
</div>

<div id="lisAlertBox" class="alert d-none mb-3" role="alert"></div>

<ul class="nav nav-tabs mb-3" id="lisTabs" role="tablist">
    <li class="nav-item"><a class="nav-link active" data-toggle="tab" href="#lis-specimens" role="tab"><i class="fa fa-barcode mr-1"></i> Specimen Collection &amp; Tracking (<?php echo count($accessions); ?>)</a></li>
    <li class="nav-item"><a class="nav-link" data-toggle="tab" href="#lis-results" role="tab"><i class="fa fa-upload mr-1"></i> Analyzer Result Feed</a></li>
    <li class="nav-item"><a class="nav-link" data-toggle="tab" href="#lis-crosswalk" role="tab"><i class="fa fa-exchange mr-1"></i> Test &amp; LOINC Crosswalk (<?php echo count($mappings); ?>)</a></li>
    <li class="nav-item"><a class="nav-link" data-toggle="tab" href="#lis-reports" role="tab"><i class="fa fa-bar-chart mr-1"></i> LIS Reports</a></li>
</ul>

<div class="tab-content">
    <!-- TAB 1: SPECIMEN COLLECTION & TRACKING -->
    <div class="tab-pane fade show active" id="lis-specimens" role="tabpanel">
        <div class="row">
            <div class="col-md-4">
                <div class="card shadow-sm p-3 mb-3">
                    <h5 class="mb-2"><i class="fa fa-barcode text-primary mr-1"></i> Collect &amp; Barcode Specimen</h5>
                    <form id="formCollectSpecimen">
                        <input type="hidden" name="action" value="lis_collect_specimen">
                        <div class="form-group"><label><strong>Link Lab Order (Optional)</strong></label>
                            <select id="lisOrderPicker" name="procedure_order_id" class="form-control form-control-sm">
                                <option value="">-- Standalone Specimen Draw --</option>
                                <?php foreach ($orders as $o): ?>
                                    <option value="<?php echo (int)$o['procedure_order_id']; ?>" data-pid="<?php echo (int)$o['patient_id']; ?>" data-enc="<?php echo (int)$o['encounter_id']; ?>" data-code="<?php echo htmlspecialchars($o['procedure_code'] ?? ''); ?>" data-name="<?php echo htmlspecialchars($o['procedure_name'] ?? ''); ?>">
                                        Order #<?php echo (int)$o['procedure_order_id']; ?> &mdash; <?php echo htmlspecialchars($o['procedure_name'] ?? 'Lab Test'); ?> (<?php echo htmlspecialchars(trim($o['fname'] . ' ' . $o['lname'])); ?>)
                                    </option>
                                <?php endforeach; ?>
                            </select>
                            <input type="hidden" name="encounter_id" id="lisEncId" value="">
                        </div>
                        <div class="form-group"><label><strong>Patient *</strong></label>
                            <select name="pid" id="lisPid" class="form-control form-control-sm" required>
                                <?php foreach ($patients as $p): ?>
                                    <option value="<?php echo (int)$p['pid']; ?>" <?php echo (int)$p['pid'] === $selectedPid ? 'selected' : ''; ?>>
                                        <?php echo htmlspecialchars($p['lname'] . ', ' . $p['fname'] . ' (' . ($p['pubpid'] ?: 'PID-' . $p['pid']) . ')'); ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="form-group"><label><strong>Mapped Lab Test *</strong></label>
                            <select id="lisTestPicker" name="test_code" class="form-control form-control-sm" required>
                                <?php foreach ($mappings as $m): ?>
                                    <option value="<?php echo htmlspecialchars($m['openemr_procedure_code']); ?>" data-name="<?php echo htmlspecialchars($m['test_name']); ?>" data-spec="<?php echo htmlspecialchars($m['specimen_type']); ?>" data-cont="<?php echo htmlspecialchars($m['sample_container']); ?>">
                                        [<?php echo htmlspecialchars($m['loinc_code']); ?>] <?php echo htmlspecialchars($m['test_name']); ?> (<?php echo htmlspecialchars($m['sample_container']); ?>)
                                    </option>
                                <?php endforeach; ?>
                            </select>
                            <input type="hidden" name="test_name" id="lisTestName" value="">
                        </div>
                        <div class="form-row">
                            <div class="form-group col-md-5"><label><strong>Specimen</strong></label>
                                <select name="specimen_type" id="lisSpecType" class="form-control form-control-sm"><option value="BLOOD">BLOOD</option><option value="URINE">URINE</option><option value="CSF">CSF</option><option value="SWAB">SWAB</option><option value="TISSUE">TISSUE</option></select>
                            </div>
                            <div class="form-group col-md-7"><label><strong>Container / Tube</strong></label><input type="text" name="sample_container" id="lisContainer" class="form-control form-control-sm" value="Gray NaF/Oxalate tube"></div>
                        </div>
                        <button type="submit" class="btn btn-primary btn-sm btn-block"><i class="fa fa-barcode mr-1"></i> Generate Barcode &amp; Dispatch ORM_O01</button>
                    </form>
                </div>

                <div class="card shadow-sm p-3">
                    <h6 class="mb-2"><i class="fa fa-server mr-1"></i> OpenELIS Global Endpoint</h6>
                    <form id="formOpenElISUrl" class="input-group input-group-sm">
                        <input type="hidden" name="action" value="lis_save_url">
                        <input type="text" name="openelis_url" class="form-control" value="<?php echo htmlspecialchars($elisUrl); ?>">
                        <div class="input-group-append"><button type="submit" class="btn btn-outline-secondary">Save</button></div>
                    </form>
                </div>
            </div>

            <div class="col-md-8">
                <div class="card shadow-sm p-3">
                    <h5 class="mb-3"><i class="fa fa-flask mr-1"></i> Specimen Chain-of-Custody (<code>hms_lis_accession</code>)</h5>
                    <table class="table table-sm table-hover">
                        <thead class="thead-light"><tr><th>Barcode</th><th>Patient</th><th>Test &amp; Tube</th><th>Status</th><th>Actions</th></tr></thead>
                        <tbody>
                            <?php if (empty($accessions)): ?>
                                <tr><td colspan="5" class="text-center text-muted py-4">No specimens barcoded yet.</td></tr>
                            <?php else: ?>
                                <?php foreach ($accessions as $a):
                                    $sb = $a['status'] === 'ANALYSED' ? 'success' : ($a['status'] === 'REJECTED' ? 'danger' : ($a['status'] === 'RECEIVED_IN_LAB' ? 'info' : 'warning text-dark'));
                                ?>
                                    <tr>
                                        <td><code><?php echo htmlspecialchars($a['specimen_barcode']); ?></code><br><small class="text-muted"><?php echo htmlspecialchars(substr($a['collected_at'], 0, 16)); ?></small></td>
                                        <td><?php echo htmlspecialchars(trim(($a['fname'] ?? '') . ' ' . ($a['lname'] ?? ''))); ?></td>
                                        <td><strong><?php echo htmlspecialchars($a['test_name']); ?></strong><br><small class="text-muted"><?php echo htmlspecialchars($a['specimen_type'] . ' — ' . $a['sample_container']); ?></small></td>
                                        <td><span class="badge badge-<?php echo $sb; ?>"><?php echo htmlspecialchars($a['status']); ?></span><?php if ($a['rejection_reason']): ?><br><small class="text-danger"><?php echo htmlspecialchars($a['rejection_reason']); ?></small><?php endif; ?></td>
                                        <td>
                                            <?php if ($a['status'] === 'COLLECTED'): ?>
                                                <button class="btn btn-xs btn-outline-info btn-lis-status" data-id="<?php echo (int)$a['id']; ?>" data-status="RECEIVED_IN_LAB">Receive in Lab</button>
                                                <button class="btn btn-xs btn-outline-danger btn-lis-reject" data-id="<?php echo (int)$a['id']; ?>">Reject</button>
                                            <?php elseif ($a['status'] === 'RECEIVED_IN_LAB'): ?>
                                                <button class="btn btn-xs btn-outline-danger btn-lis-reject" data-id="<?php echo (int)$a['id']; ?>">Reject</button>
                                            <?php else: ?>
                                                <small class="text-muted">—</small>
                                            <?php endif; ?>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>

    <!-- TAB 2: ANALYZER RESULT FEED -->
    <div class="tab-pane fade" id="lis-results" role="tabpanel">
        <div class="row">
            <div class="col-md-5">
                <div class="card shadow-sm p-3">
                    <h5 class="mb-2"><i class="fa fa-upload text-success mr-1"></i> Post OpenELIS / Analyzer Result (ORU_R01)</h5>
                    <p class="text-muted small">Duplicate HL7 <code>message_uuid</code>s are blocked; critical values automatically trigger CPOE panic alerts.</p>
                    <form id="formPostLisResult">
                        <input type="hidden" name="action" value="lis_post_result">
                        <div class="form-group"><label><strong>Specimen Barcode *</strong></label>
                            <select name="specimen_barcode" class="form-control form-control-sm" required>
                                <option value="">-- Select Specimen Barcode --</option>
                                <?php foreach ($accessions as $a): if ($a['status'] === 'REJECTED') continue; ?>
                                    <option value="<?php echo htmlspecialchars($a['specimen_barcode']); ?>"><?php echo htmlspecialchars($a['specimen_barcode'] . ' — ' . $a['test_name'] . ' (' . trim(($a['fname'] ?? '') . ' ' . ($a['lname'] ?? '')) . ')'); ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="form-row">
                            <div class="form-group col-md-6"><label><strong>Result Value *</strong></label><input type="text" name="result_value" class="form-control form-control-sm" placeholder="e.g. 7.1 (Panic K+)" required></div>
                            <div class="form-group col-md-6"><label><strong>Units (Optional)</strong></label><input type="text" name="units" class="form-control form-control-sm" placeholder="Auto from LOINC map"></div>
                        </div>
                        <div class="form-group"><label><strong>HL7 Message UUID (Deduplication Key)</strong></label>
                            <div class="input-group input-group-sm">
                                <input type="text" name="message_uuid" id="lisMsgUuid" class="form-control" value="<?php echo htmlspecialchars($freshMsgUuid); ?>">
                                <div class="input-group-append"><button type="button" class="btn btn-outline-secondary" id="btnNewLisUuid"><i class="fa fa-refresh"></i></button></div>
                            </div>
                        </div>
                        <button type="submit" class="btn btn-success btn-sm btn-block"><i class="fa fa-check mr-1"></i> Post Result to Chart &amp; Check Panic Rules</button>
                    </form>
                </div>
            </div>
            <div class="col-md-7">
                <div class="card shadow-sm p-3">
                    <h5 class="mb-2"><i class="fa fa-info-circle mr-1"></i> Reference &amp; Panic Thresholds</h5>
                    <p class="small text-muted">Results posted here are written to OpenEMR <code>procedure_report</code> &amp; <code>procedure_result</code> and evaluated by Module 5 (CPOE) panic rules (e.g., Potassium &lt; 2.8 or &gt; 6.5 mmol/L, Glucose &lt; 2.5 or &gt; 25.0 mmol/L, Hemoglobin &lt; 6.5 or &gt; 20.0 g/dL).</p>
                </div>
            </div>
        </div>
    </div>

    <!-- TAB 3: TEST & LOINC CROSSWALK -->
    <div class="tab-pane fade" id="lis-crosswalk" role="tabpanel">
        <div class="row">
            <div class="col-md-4">
                <div class="card shadow-sm p-3">
                    <h5 class="mb-2"><i class="fa fa-plus text-info mr-1"></i> Add LOINC &harr; OpenELIS Mapping</h5>
                    <form id="formAddMapping">
                        <input type="hidden" name="action" value="lis_add_mapping">
                        <div class="form-row">
                            <div class="form-group col-md-6"><label><strong>OpenEMR Code *</strong></label><input type="text" name="openemr_procedure_code" class="form-control form-control-sm" placeholder="2160-0" required></div>
                            <div class="form-group col-md-6"><label><strong>OpenELIS ID *</strong></label><input type="text" name="openelis_test_id" class="form-control form-control-sm" placeholder="ELIS-CREAT" required></div>
                        </div>
                        <div class="form-row">
                            <div class="form-group col-md-6"><label><strong>LOINC Code *</strong></label><input type="text" name="loinc_code" class="form-control form-control-sm" placeholder="2160-0" required></div>
                            <div class="form-group col-md-6"><label><strong>Specimen</strong></label><select name="specimen_type" class="form-control form-control-sm"><option value="BLOOD">BLOOD</option><option value="URINE">URINE</option><option value="CSF">CSF</option><option value="SWAB">SWAB</option><option value="TISSUE">TISSUE</option></select></div>
                        </div>
                        <div class="form-group"><label><strong>Test Name *</strong></label><input type="text" name="test_name" class="form-control form-control-sm" placeholder="Serum Creatinine" required></div>
                        <div class="form-row">
                            <div class="form-group col-md-6"><label><strong>Container</strong></label><input type="text" name="sample_container" class="form-control form-control-sm" value="Gold SST Serum tube"></div>
                            <div class="form-group col-md-3"><label><strong>Units</strong></label><input type="text" name="units" class="form-control form-control-sm" placeholder="umol/L"></div>
                            <div class="form-group col-md-3"><label><strong>Range</strong></label><input type="text" name="reference_range" class="form-control form-control-sm" placeholder="60-110"></div>
                        </div>
                        <button type="submit" class="btn btn-info btn-sm btn-block"><i class="fa fa-save mr-1"></i> Save Mapping</button>
                    </form>
                </div>
            </div>
            <div class="col-md-8">
                <div class="card shadow-sm p-3">
                    <h5 class="mb-3"><i class="fa fa-exchange mr-1"></i> OpenEMR &harr; OpenELIS Test Map (<code>hms_test_map</code>)</h5>
                    <table class="table table-sm table-hover">
                        <thead class="thead-light"><tr><th>LOINC</th><th>OpenELIS ID</th><th>Test Name</th><th>Specimen / Tube</th><th>Range</th></tr></thead>
                        <tbody>
                            <?php foreach ($mappings as $m): ?>
                                <tr>
                                    <td><code><?php echo htmlspecialchars($m['loinc_code']); ?></code></td>
                                    <td><code><?php echo htmlspecialchars($m['openelis_test_id']); ?></code></td>
                                    <td><strong><?php echo htmlspecialchars($m['test_name']); ?></strong></td>
                                    <td><small><?php echo htmlspecialchars($m['specimen_type'] . ' — ' . $m['sample_container']); ?></small></td>
                                    <td><small><?php echo htmlspecialchars(($m['reference_range'] ?? '') . ' ' . ($m['units'] ?? '')); ?></small></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>

    <!-- TAB 4: LIS REPORTS -->
    <div class="tab-pane fade" id="lis-reports" role="tabpanel">
        <div class="row">
            <div class="col-md-6">
                <div class="card shadow-sm p-3 mb-3">
                    <h5 class="mb-3">Specimens by Status</h5>
                    <table class="table table-sm table-bordered">
                        <thead class="thead-light"><tr><th>Status</th><th>Count</th></tr></thead>
                        <tbody>
                            <?php foreach ($reports['by_status'] as $r): ?>
                                <tr><td><strong><?php echo htmlspecialchars($r['status']); ?></strong></td><td><?php echo (int)$r['cnt']; ?></td></tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>
            <div class="col-md-6">
                <div class="card shadow-sm p-3 mb-3">
                    <h5 class="mb-3 text-danger">Rejected Specimens</h5>
                    <table class="table table-sm table-bordered">
                        <thead class="thead-light"><tr><th>Barcode</th><th>Patient</th><th>Reason</th></tr></thead>
                        <tbody>
                            <?php if (empty($reports['rejected'])): ?>
                                <tr><td colspan="3" class="text-center text-muted">No rejected specimens.</td></tr>
                            <?php else: ?>
                                <?php foreach ($reports['rejected'] as $rj): ?>
                                    <tr><td><code><?php echo htmlspecialchars($rj['specimen_barcode']); ?></code></td><td><?php echo htmlspecialchars(trim(($rj['fname'] ?? '') . ' ' . ($rj['lname'] ?? ''))); ?></td><td><?php echo htmlspecialchars($rj['rejection_reason'] ?? ''); ?></td></tr>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
</div>

<script>
$(function () {
    function showLisAlert(ok, msg) {
        $('#lisAlertBox').removeClass('d-none alert-success alert-danger')
            .addClass(ok ? 'alert-success' : 'alert-danger')
            .html('<strong>' + (ok ? 'Success:' : 'Action Refused:') + '</strong> ' + $('<div>').text(msg).html());
    }

    $('#lisTestPicker').on('change', function () {
        var opt = $(this).find(':selected');
        $('#lisTestName').val(opt.data('name') || '');
        if (opt.data('spec')) $('#lisSpecType').val(opt.data('spec'));
        if (opt.data('cont')) $('#lisContainer').val(opt.data('cont'));
    }).trigger('change');

    $('#lisOrderPicker').on('change', function () {
        var opt = $(this).find(':selected');
        if (opt.val()) {
            $('#lisPid').val(opt.data('pid'));
            $('#lisEncId').val(opt.data('enc'));
            if (opt.data('code')) $('#lisTestPicker').val(opt.data('code')).trigger('change');
        }
    });

    $('#btnNewLisUuid').on('click', function () {
        $('#lisMsgUuid').val(crypto.randomUUID ? crypto.randomUUID() : 'lis-' + Date.now() + '-' + Math.floor(Math.random() * 10000));
    });

    $('#formCollectSpecimen, #formOpenElISUrl, #formPostLisResult, #formAddMapping').on('submit', function (e) {
        e.preventDefault();
        $.post('index.php', $(this).serialize(), function (res) {
            showLisAlert(res.success, res.message || res.error || 'Completed');
            if (res.success) setTimeout(function () { location.reload(); }, 900);
        }, 'json');
    });

    $('.btn-lis-status').on('click', function () {
        $.post('index.php', { action: 'lis_update_status', id: $(this).data('id'), status: $(this).data('status') }, function (res) {
            showLisAlert(res.success, res.message || res.error);
            if (res.success) setTimeout(function () { location.reload(); }, 700);
        }, 'json');
    });

    $('.btn-lis-reject').on('click', function () {
        var reason = prompt('Enter specimen rejection reason (e.g., Hemolyzed specimen):', 'Hemolyzed specimen');
        if (reason !== null) {
            $.post('index.php', { action: 'lis_update_status', id: $(this).data('id'), status: 'REJECTED', reason: reason }, function (res) {
                showLisAlert(res.success, res.message || res.error);
                if (res.success) setTimeout(function () { location.reload(); }, 700);
            }, 'json');
        }
    });
});
</script>
