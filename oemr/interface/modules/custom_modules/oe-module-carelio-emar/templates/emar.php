<ul class="nav nav-tabs mb-4 no-print" id="emarTabs" role="tablist">
    <li class="nav-item"><a class="nav-link active" data-toggle="tab" href="#emar-tab-round" role="tab"><i class="fa fa-clock mr-1"></i>Ward Medication Round</a></li>
    <li class="nav-item"><a class="nav-link" data-toggle="tab" href="#emar-tab-prn" role="tab"><i class="fa fa-syringe mr-1"></i>PRN, Infusions &amp; Ledger</a></li>
    <li class="nav-item"><a class="nav-link" data-toggle="tab" href="#emar-tab-bsa" role="tab"><i class="fa fa-calculator mr-1"></i>BSA Calculator &amp; Med Reconciliation</a></li>
    <li class="nav-item"><a class="nav-link" data-toggle="tab" href="#emar-tab-rpt" role="tab"><i class="fa fa-print mr-1"></i>eMAR Reports &amp; Downtime MAR</a></li>
</ul>

<div class="tab-content">
    <!-- TAB 1: Ward Medication Round -->
    <div class="tab-pane fade show active" id="emar-tab-round" role="tabpanel">
        <div class="d-flex justify-content-between align-items-center mb-3 flex-wrap no-print">
            <form method="get" class="form-inline">
                <label class="small font-weight-bold mr-2">Filter Patient:</label>
                <select name="pid" class="form-control form-control-sm mr-2" onchange="this.form.submit()">
                    <option value="0">-- All Patients --</option>
                    <?php foreach ($patients as $pt): ?>
                        <option value="<?= (int)$pt['pid'] ?>" <?= $selectedPid === (int)$pt['pid'] ? 'selected' : '' ?>>
                            <?= htmlspecialchars($pt['fname'] . ' ' . $pt['lname']) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </form>
            <button type="button" id="btnSyncRx" class="btn btn-sm btn-success"><i class="fa fa-sync mr-1"></i>Generate Today's Shift Slots from Active Prescriptions</button>
        </div>

        <div class="card mb-4 no-print" id="bedsideAdminCard">
            <div class="card-header bg-light font-weight-bold"><i class="fa fa-barcode mr-1 text-success"></i>Bedside Medication Administration ("5 Rights" &amp; Dual Sign-Off)</div>
            <div class="card-body">
                <form id="emarAdminForm">
                    <input type="hidden" name="schedule_id" id="admScheduleId" value="">
                    <input type="hidden" name="is_high_risk" id="admHighRisk" value="0">
                    <div class="form-row">
                        <div class="col-md-3 mb-2">
                            <label class="small font-weight-bold">Patient *</label>
                            <select name="pid" id="admPid" class="form-control form-control-sm" required>
                                <option value="">-- Select Patient --</option>
                                <?php foreach ($patients as $pt): ?>
                                    <option value="<?= (int)$pt['pid'] ?>" <?= $selectedPid === (int)$pt['pid'] ? 'selected' : '' ?>>
                                        <?= htmlspecialchars($pt['fname'] . ' ' . $pt['lname']) ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-md-3 mb-2"><label class="small font-weight-bold">Medication *</label><input type="text" name="drug_name" id="admDrug" class="form-control form-control-sm" required placeholder="Select a slot below or type drug"></div>
                        <div class="col-md-2 mb-2"><label class="small">Dose</label><input type="text" name="dose_given" id="admDose" class="form-control form-control-sm" value="1 dose"></div>
                        <div class="col-md-2 mb-2"><label class="small">Route</label>
                            <select name="route" id="admRoute" class="form-control form-control-sm"><option>PO</option><option>IV</option><option>SC</option><option>IM</option></select>
                        </div>
                        <div class="col-md-2 mb-2"><label class="small font-weight-bold">Action</label>
                            <select name="admin_action" class="form-control form-control-sm">
                                <option value="GIVEN">GIVEN</option>
                                <option value="HELD">HELD</option>
                                <option value="REFUSED">REFUSED</option>
                                <option value="OMITTED">OMITTED</option>
                                <option value="SELF_ADMINISTERED">SELF_ADMINISTERED</option>
                            </select>
                        </div>
                    </div>
                    <div class="form-row">
                        <div class="col-md-3 mb-2"><label class="small">Pre-Dose Observation (BP/HR/Pain)</label><input type="text" name="pre_dose_observation" class="form-control form-control-sm" placeholder="e.g., BP 122/78, HR 74"></div>
                        <div class="col-md-2 mb-2"><label class="small">Site (if IV/IM/SC)</label><input type="text" name="administration_site" class="form-control form-control-sm" placeholder="e.g., Left Deltoid"></div>
                        <div class="col-md-3 mb-2"><label class="small">Hold / Refusal / Omission / Late Reason</label><input type="text" name="hold_or_omission_reason" class="form-control form-control-sm" placeholder="Required if HELD/REFUSED/OMITTED"></div>
                        <div class="col-md-4 mb-2">
                            <label class="small font-weight-bold text-danger">2nd Nurse / Independent Checker (High-Risk / Chemo)</label>
                            <select name="secondary_nurse_id" class="form-control form-control-sm">
                                <option value="0">-- Not Required (unless High-Risk) --</option>
                                <?php foreach ($clinicians as $cl): if ((int)$cl['id'] !== $userId): ?>
                                    <option value="<?= (int)$cl['id'] ?>"><?= htmlspecialchars($cl['username'] . ' (' . $cl['fname'] . ' ' . $cl['lname'] . ')') ?></option>
                                <?php endif; endforeach; ?>
                            </select>
                        </div>
                    </div>
                    <div class="d-flex justify-content-between align-items-center">
                        <div class="form-check">
                            <input class="form-check-input" type="checkbox" name="barcode_verified" value="1" id="chkBarcode" checked>
                            <label class="form-check-label small font-weight-bold" for="chkBarcode">Bedside Wristband + Drug Barcode Verified ("5 Rights")</label>
                        </div>
                        <button type="submit" class="btn btn-sm btn-primary"><i class="fa fa-check mr-1"></i>Record Administration</button>
                    </div>
                </form>
            </div>
        </div>

        <h6>Scheduled Medication Slots (<code>hms_med_order_schedule</code>)</h6>
        <div class="table-responsive">
            <table class="table table-sm table-bordered bg-white">
                <thead class="thead-light"><tr><th>Time</th><th>Patient</th><th>Medication</th><th>Dose / Route</th><th>Flags</th><th>Status</th><th class="no-print">Action</th></tr></thead>
                <tbody>
                <?php if (empty($schedule)): ?>
                    <tr><td colspan="7" class="text-muted text-center">No scheduled medication slots yet. Click <strong>Generate Today's Shift Slots from Active Prescriptions</strong> above.</td></tr>
                <?php else: foreach ($schedule as $s): ?>
                    <tr>
                        <td class="small"><?= htmlspecialchars($s['scheduled_time']) ?></td>
                        <td><?= htmlspecialchars((string)$s['patient_name']) ?></td>
                        <td><strong><?= htmlspecialchars($s['drug_name']) ?></strong></td>
                        <td><?= htmlspecialchars($s['dose_amount'] . ' (' . $s['route'] . ')') ?></td>
                        <td>
                            <?php if ((int)$s['is_high_risk'] === 1): ?><span class="badge badge-danger">HIGH RISK (DUAL CHECK)</span><?php endif; ?>
                            <?php if ((int)$s['is_prn'] === 1): ?><span class="badge badge-info">PRN</span><?php endif; ?>
                        </td>
                        <td><span class="badge badge-<?= $s['status'] === 'GIVEN' ? 'success' : ($s['status'] === 'SCHEDULED' ? 'primary' : 'warning') ?>"><?= htmlspecialchars($s['status']) ?></span></td>
                        <td class="no-print">
                            <?php if ($s['status'] !== 'GIVEN'): ?>
                                <button type="button" class="btn btn-xs btn-outline-success btn-fill-admin"
                                    data-sched="<?= (int)$s['schedule_id'] ?>"
                                    data-pid="<?= (int)$s['pid'] ?>"
                                    data-drug="<?= htmlspecialchars($s['drug_name']) ?>"
                                    data-dose="<?= htmlspecialchars($s['dose_amount']) ?>"
                                    data-route="<?= htmlspecialchars($s['route']) ?>"
                                    data-hr="<?= (int)$s['is_high_risk'] ?>">Select for Bedside Admin</button>
                            <?php else: ?>
                                <span class="text-muted small">Completed</span>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; endif; ?>
                </tbody>
            </table>
        </div>
    </div>

    <!-- TAB 2: PRN, Infusions & Ledger -->
    <div class="tab-pane fade" id="emar-tab-prn" role="tabpanel">
        <h6>Legal Medication Administration Ledger (<code>hms_administration</code> &amp; <code>hms_double_check</code>)</h6>
        <div class="table-responsive">
            <table class="table table-sm table-bordered bg-white">
                <thead class="thead-light"><tr><th>Time</th><th>Patient</th><th>Medication</th><th>Dose / Route</th><th>Action</th><th>Barcode</th><th>Nurse</th><th>2nd Checker</th><th>Notes / Pre-Dose</th></tr></thead>
                <tbody>
                <?php if (empty($admins)): ?>
                    <tr><td colspan="9" class="text-muted text-center">No medication administrations recorded yet.</td></tr>
                <?php else: foreach ($admins as $a): ?>
                    <tr>
                        <td class="small"><?= htmlspecialchars($a['actual_time']) ?></td>
                        <td><?= htmlspecialchars((string)$a['patient_name']) ?></td>
                        <td><strong><?= htmlspecialchars($a['drug_name']) ?></strong></td>
                        <td><?= htmlspecialchars($a['dose_given'] . ' (' . $a['route'] . ')') ?></td>
                        <td><span class="badge badge-<?= $a['admin_action'] === 'GIVEN' ? 'success' : 'warning' ?>"><?= htmlspecialchars($a['admin_action']) ?></span></td>
                        <td><?= (int)$a['barcode_verified'] === 1 ? '<span class="badge badge-success">Verified</span>' : '<span class="badge badge-secondary">Manual</span>' ?></td>
                        <td><?= htmlspecialchars((string)$a['nurse_username']) ?></td>
                        <td><?= !empty($a['witness_username']) ? '<span class="badge badge-danger">' . htmlspecialchars($a['witness_username']) . '</span>' : '—' ?></td>
                        <td class="small"><?= htmlspecialchars(trim(($a['pre_dose_observation'] ?? '') . ' ' . ($a['hold_or_omission_reason'] ?? '') . ' ' . ($a['administration_site'] ?? ''))) ?></td>
                    </tr>
                <?php endforeach; endif; ?>
                </tbody>
            </table>
        </div>
    </div>

    <!-- TAB 3: BSA Calculator & Med Reconciliation -->
    <div class="tab-pane fade" id="emar-tab-bsa" role="tabpanel">
        <div class="row">
            <div class="col-md-5 mb-3">
                <div class="card mb-3">
                    <div class="card-header bg-light font-weight-bold"><i class="fa fa-calculator mr-1"></i>Mosteller BSA Dosing Calculator (<code>hms_bsa_calc</code>)</div>
                    <div class="card-body">
                        <form id="emarBsaForm">
                            <div class="mb-2">
                                <label class="small">Patient *</label>
                                <select name="pid" class="form-control form-control-sm" required>
                                    <?php foreach ($patients as $pt): ?>
                                        <option value="<?= (int)$pt['pid'] ?>" <?= $selectedPid === (int)$pt['pid'] ? 'selected' : '' ?>><?= htmlspecialchars($pt['fname'] . ' ' . $pt['lname']) ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="form-row">
                                <div class="col-md-6 mb-2"><label class="small">Weight (kg) *</label><input type="number" step="0.1" name="weight_kg" class="form-control form-control-sm" required value="70"></div>
                                <div class="col-md-6 mb-2"><label class="small">Height (cm) *</label><input type="number" step="0.1" name="height_cm" class="form-control form-control-sm" required value="170"></div>
                            </div>
                            <button type="submit" class="btn btn-sm btn-primary btn-block">Calculate &amp; Save BSA (m²)</button>
                        </form>
                        <hr>
                        <?php foreach ($bsaList as $bsa): ?>
                            <div class="small border-bottom py-1"><strong><?= htmlspecialchars((string)$bsa['patient_name']) ?>:</strong> <?= $bsa['weight_kg'] ?> kg, <?= $bsa['height_cm'] ?> cm → <strong><?= $bsa['calculated_bsa'] ?> m²</strong></div>
                        <?php endforeach; ?>
                    </div>
                </div>
            </div>

            <div class="col-md-7 mb-3">
                <div class="card">
                    <div class="card-header bg-light font-weight-bold"><i class="fa fa-exchange-alt mr-1"></i>Medication Reconciliation (<code>hms_med_reconciliation</code>)</div>
                    <div class="card-body">
                        <form id="emarReconForm" class="mb-3">
                            <div class="form-row">
                                <div class="col-md-6 mb-2">
                                    <label class="small">Patient *</label>
                                    <select name="pid" class="form-control form-control-sm" required>
                                        <?php foreach ($patients as $pt): ?>
                                            <option value="<?= (int)$pt['pid'] ?>" <?= $selectedPid === (int)$pt['pid'] ? 'selected' : '' ?>><?= htmlspecialchars($pt['fname'] . ' ' . $pt['lname']) ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                                <div class="col-md-6 mb-2">
                                    <label class="small">Stage</label>
                                    <select name="stage" class="form-control form-control-sm"><option>ADMISSION</option><option>TRANSFER</option><option>DISCHARGE</option></select>
                                </div>
                            </div>
                            <div class="mb-2"><label class="small">Discrepancies Found</label><input type="text" name="discrepancies_found" class="form-control form-control-sm" placeholder="e.g., Home Metformin 500mg held during inpatient stay"></div>
                            <div class="mb-2"><label class="small">Reconciliation Decision Summary *</label><input type="text" name="decision_summary" class="form-control form-control-sm" required placeholder="e.g., Continue Amlodipine 5mg; Hold Metformin; Start Insulin Sliding Scale"></div>
                            <button type="submit" class="btn btn-sm btn-success">Sign Off Reconciliation</button>
                        </form>
                        <?php foreach ($recons as $rc): ?>
                            <div class="small border-top pt-1 mt-1">
                                <span class="badge badge-info"><?= htmlspecialchars($rc['stage']) ?></span>
                                <strong><?= htmlspecialchars((string)$rc['patient_name']) ?></strong>: <?= htmlspecialchars($rc['decision_summary']) ?>
                                <span class="text-muted">(by <?= htmlspecialchars((string)$rc['reviewer_username']) ?> at <?= htmlspecialchars($rc['reviewed_at']) ?>)</span>
                            </div>
                        <?php endforeach; ?>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- TAB 4: eMAR Reports & Downtime MAR -->
    <div class="tab-pane fade" id="emar-tab-rpt" role="tabpanel">
        <div class="d-flex justify-content-between align-items-center mb-3 no-print">
            <h5 class="mb-0">eMAR Quality Metrics &amp; Printable Downtime MAR</h5>
            <button type="button" class="btn btn-sm btn-outline-dark" onclick="window.print()"><i class="fa fa-print mr-1"></i>Print Downtime MAR</button>
        </div>
        <div class="row mb-4">
            <div class="col-md-3"><div class="p-3 bg-white border rounded"><div class="small text-muted">Doses Given</div><div class="h4 mb-0 text-success"><?= (int)($reports['by_action']['GIVEN'] ?? 0) ?></div></div></div>
            <div class="col-md-3"><div class="p-3 bg-white border rounded"><div class="small text-muted">Held / Omitted / Refused</div><div class="h4 mb-0 text-warning"><?= (int)(($reports['by_action']['HELD'] ?? 0) + ($reports['by_action']['OMITTED'] ?? 0) + ($reports['by_action']['REFUSED'] ?? 0)) ?></div></div></div>
            <div class="col-md-3"><div class="p-3 bg-white border rounded"><div class="small text-muted">Barcode Verified ("5 Rights")</div><div class="h4 mb-0 text-primary"><?= (int)$reports['barcode_verified'] ?></div></div></div>
            <div class="col-md-3"><div class="p-3 bg-white border rounded"><div class="small text-muted">High-Risk Dual Checks</div><div class="h4 mb-0 text-danger"><?= (int)$reports['double_checks'] ?></div></div></div>
        </div>
    </div>
</div>

<script>
(function($) {
    $('#btnSyncRx').on('click', function() {
        $.post('index.php', {action: 'emar_sync_rx', pid: <?= (int)$selectedPid ?>}, function(res) {
            if (res.success) {
                alert('Generated ' + res.slots_created + ' scheduled shift slot(s) from active prescriptions.');
                location.reload();
            } else {
                alert(res.error || 'Failed');
            }
        }, 'json');
    });

    $('.btn-fill-admin').on('click', function() {
        $('#admScheduleId').val($(this).data('sched'));
        $('#admPid').val($(this).data('pid'));
        $('#admDrug').val($(this).data('drug'));
        $('#admDose').val($(this).data('dose'));
        $('#admRoute').val($(this).data('route'));
        $('#admHighRisk').val($(this).data('hr'));
        $('html, body').animate({scrollTop: $('#bedsideAdminCard').offset().top - 20}, 200);
    });

    $('#emarAdminForm').on('submit', function(e) {
        e.preventDefault();
        var d = $(this).serializeArray();
        d.push({name: 'action', value: 'emar_administer'});
        $.post('index.php', d, function(res) {
            if (res.success) location.reload();
            else alert(res.error || 'Failed');
        }, 'json');
    });

    $('#emarBsaForm').on('submit', function(e) {
        e.preventDefault();
        var d = $(this).serializeArray();
        d.push({name: 'action', value: 'emar_calc_bsa'});
        $.post('index.php', d, function(res) {
            if (res.success) location.reload();
            else alert(res.error || 'Failed');
        }, 'json');
    });

    $('#emarReconForm').on('submit', function(e) {
        e.preventDefault();
        var d = $(this).serializeArray();
        d.push({name: 'action', value: 'emar_save_recon'});
        $.post('index.php', d, function(res) {
            if (res.success) location.reload();
            else alert(res.error || 'Failed');
        }, 'json');
    });
})(jQuery);
</script>
