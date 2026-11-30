<?php
/**
 * Carelio Hospital EHR - Module 7: PHM (Inpatient Pharmacy & Controlled Substances)
 */

use OpenEMR\Modules\CarelioCore\Services\LocationHierarchyService;
use OpenEMR\Modules\CarelioPhm\Services\PharmacyService;

$controlledDrugs = PharmacyService::getControlledDrugs();
$register = PharmacyService::getControlledRegister(40);
$localDrugs = PharmacyService::getLocalDrugs();
$interactions = PharmacyService::getInteractionRules();
$activeRx = PharmacyService::getActivePrescriptions(40);
$users = PharmacyService::getUsersList();
$patients = PharmacyService::getPatientsList();
$locations = class_exists(LocationHierarchyService::class) ? LocationHierarchyService::getParentOptions(1) : [];
$reports = PharmacyService::getPharmacyReports();
$currentUserId = (int)($_SESSION['authUserID'] ?? 1);
$selectedPid = (int)($_GET['pid'] ?? ($patients[0]['pid'] ?? 0));
?>

<div class="row mb-3">
    <div class="col-md-3">
        <div class="card shadow-sm p-3 bg-white">
            <h6 class="text-muted text-uppercase mb-1" style="font-size: 11px;">Controlled Narcotics</h6>
            <h3 class="mb-0 font-weight-bold text-danger"><?php echo count($controlledDrugs); ?></h3>
            <small class="text-muted">Tracked in dual-sign safe</small>
        </div>
    </div>
    <div class="col-md-3">
        <div class="card shadow-sm p-3 bg-white">
            <h6 class="text-muted text-uppercase mb-1" style="font-size: 11px;">Caribbean Crosswalk</h6>
            <h3 class="mb-0 font-weight-bold text-primary"><?php echo count($localDrugs); ?></h3>
            <small class="text-muted">Mapped to RxNorm CUIs</small>
        </div>
    </div>
    <div class="col-md-3">
        <div class="card shadow-sm p-3 bg-white">
            <h6 class="text-muted text-uppercase mb-1" style="font-size: 11px;">Interaction Rules</h6>
            <h3 class="mb-0 font-weight-bold text-warning"><?php echo count($interactions); ?></h3>
            <small class="text-muted">Active clinical safety pairs</small>
        </div>
    </div>
    <div class="col-md-3">
        <div class="card shadow-sm p-3 bg-white">
            <h6 class="text-muted text-uppercase mb-1" style="font-size: 11px;">Active Prescriptions</h6>
            <h3 class="mb-0 font-weight-bold text-success"><?php echo count($activeRx); ?></h3>
            <small class="text-muted">Inpatient &amp; outpatient Rx</small>
        </div>
    </div>
</div>

<div id="phmAlertBox" class="alert d-none mb-3" role="alert"></div>

<ul class="nav nav-tabs mb-3" id="phmTabs" role="tablist">
    <li class="nav-item"><a class="nav-link active" data-toggle="tab" href="#phm-narcotics" role="tab"><i class="fa fa-lock mr-1"></i> Controlled Narcotics Safe</a></li>
    <li class="nav-item"><a class="nav-link" data-toggle="tab" href="#phm-interactions" role="tab"><i class="fa fa-exclamation-triangle mr-1"></i> Drug Interaction Checker</a></li>
    <li class="nav-item"><a class="nav-link" data-toggle="tab" href="#phm-crosswalk" role="tab"><i class="fa fa-exchange mr-1"></i> Caribbean Drug Crosswalk (<?php echo count($localDrugs); ?>)</a></li>
    <li class="nav-item"><a class="nav-link" data-toggle="tab" href="#phm-prescriptions" role="tab"><i class="fa fa-file-text-o mr-1"></i> Active Prescriptions (<?php echo count($activeRx); ?>)</a></li>
    <li class="nav-item"><a class="nav-link" data-toggle="tab" href="#phm-reports" role="tab"><i class="fa fa-bar-chart mr-1"></i> PHM Reports</a></li>
</ul>

<div class="tab-content">
    <!-- TAB 1: CONTROLLED NARCOTICS SAFE -->
    <div class="tab-pane fade show active" id="phm-narcotics" role="tabpanel">
        <div class="row">
            <div class="col-md-4">
                <div class="card shadow-sm p-3 mb-3">
                    <h5 class="mb-2"><i class="fa fa-shield text-danger mr-1"></i> Dual-Signature Safe Entry</h5>
                    <p class="text-muted small">Requires a second witness (different user) for every dispense, waste, return, or receipt.</p>
                    <form id="formControlledTx">
                        <input type="hidden" name="action" value="phm_controlled_tx">
                        <div class="form-group">
                            <label><strong>Controlled Medication *</strong></label>
                            <select name="drug_id" class="form-control form-control-sm" required>
                                <?php foreach ($controlledDrugs as $cd): ?>
                                    <option value="<?php echo (int)$cd['drug_id']; ?>">
                                        <?php echo htmlspecialchars($cd['name']); ?> (Bal: <?php echo number_format((float)$cd['current_balance'], 2); ?>)
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="form-row">
                            <div class="form-group col-md-6"><label><strong>Transaction *</strong></label>
                                <select name="transaction_type" class="form-control form-control-sm" required>
                                    <option value="DISPENSE_TO_PATIENT">DISPENSE_TO_PATIENT</option>
                                    <option value="WASTE">WASTE</option>
                                    <option value="RECEIPT">RECEIPT</option>
                                    <option value="RETURN">RETURN</option>
                                    <option value="AUDIT_COUNT">AUDIT_COUNT</option>
                                </select>
                            </div>
                            <div class="form-group col-md-6"><label><strong>Ward / Safe</strong></label>
                                <select name="location_id" class="form-control form-control-sm">
                                    <option value="">Main Pharmacy Safe</option>
                                    <?php foreach ($locations as $loc): ?>
                                        <option value="<?php echo (int)$loc['id']; ?>"><?php echo htmlspecialchars($loc['name']); ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                        </div>
                        <div class="form-group">
                            <label><strong>Patient (Required for Dispense)</strong></label>
                            <select name="pid" class="form-control form-control-sm">
                                <option value="">-- N/A (Stock / Audit) --</option>
                                <?php foreach ($patients as $p): ?>
                                    <option value="<?php echo (int)$p['pid']; ?>"><?php echo htmlspecialchars($p['lname'] . ', ' . $p['fname'] . ' (' . ($p['pubpid'] ?: 'PID-' . $p['pid']) . ')'); ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="form-row">
                            <div class="form-group col-md-6"><label><strong>Dose Given / Qty *</strong></label><input type="number" step="0.01" name="dose_given" class="form-control form-control-sm" value="1" min="0" required></div>
                            <div class="form-group col-md-6"><label><strong>Dose Wasted</strong></label><input type="number" step="0.01" name="dose_wasted" class="form-control form-control-sm" value="0" min="0"></div>
                        </div>
                        <div class="form-group">
                            <label><strong>Second Witness (Mandatory) *</strong></label>
                            <select name="witness_user_id" class="form-control form-control-sm" required>
                                <option value="">-- Select Witnessing Clinician/Pharmacist --</option>
                                <?php foreach ($users as $u): if ((int)$u['id'] === $currentUserId) continue; ?>
                                    <option value="<?php echo (int)$u['id']; ?>"><?php echo htmlspecialchars(trim($u['fname'] . ' ' . $u['lname']) ?: $u['username']); ?> (@<?php echo htmlspecialchars($u['username']); ?>)</option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="form-group"><label><strong>Notes</strong></label><input type="text" name="notes" class="form-control form-control-sm" placeholder="Ampoule lot / wastage verification note"></div>
                        <button type="submit" class="btn btn-danger btn-sm btn-block"><i class="fa fa-check-circle mr-1"></i> Sign &amp; Record Narcotic Entry</button>
                    </form>
                </div>
            </div>

            <div class="col-md-8">
                <div class="card shadow-sm p-3 mb-3">
                    <h5 class="mb-2"><i class="fa fa-balance-scale mr-1"></i> Current Safe Balances</h5>
                    <div class="row">
                        <?php foreach ($controlledDrugs as $cd): ?>
                            <div class="col-md-6 mb-2">
                                <div class="border rounded p-2 bg-light d-flex justify-content-between align-items-center">
                                    <div><strong><?php echo htmlspecialchars($cd['name']); ?></strong><br><small class="text-muted">RxNorm: <?php echo (int)$cd['rxnorm_concept_id']; ?></small></div>
                                    <span class="badge badge-primary px-2 py-1" style="font-size: 13px;"><?php echo number_format((float)$cd['current_balance'], 2); ?></span>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                </div>

                <div class="card shadow-sm p-3">
                    <h5 class="mb-3"><i class="fa fa-book mr-1"></i> Controlled Substance Double-Entry Ledger</h5>
                    <table class="table table-sm table-hover">
                        <thead class="thead-light"><tr><th>Time</th><th>Medication</th><th>Type</th><th>Given / Wasted</th><th>Balance</th><th>Primary &amp; Witness</th></tr></thead>
                        <tbody>
                            <?php if (empty($register)): ?>
                                <tr><td colspan="6" class="text-center text-muted py-4">No controlled entries yet.</td></tr>
                            <?php else: ?>
                                <?php foreach ($register as $r): ?>
                                    <tr>
                                        <td><small><?php echo htmlspecialchars(substr($r['transaction_time'], 0, 16)); ?></small></td>
                                        <td><strong><?php echo htmlspecialchars($r['drug_name'] ?? 'Drug #' . $r['drug_id']); ?></strong><?php if ($r['pat_lname']): ?><br><small class="text-muted">Pt: <?php echo htmlspecialchars($r['pat_fname'] . ' ' . $r['pat_lname']); ?></small><?php endif; ?></td>
                                        <td><span class="badge badge-secondary"><?php echo htmlspecialchars($r['transaction_type']); ?></span></td>
                                        <td><?php echo number_format((float)$r['dose_given'], 2); ?> / <span class="text-danger"><?php echo number_format((float)$r['dose_wasted'], 2); ?></span></td>
                                        <td><strong><?php echo number_format((float)$r['balance_on_hand'], 2); ?></strong></td>
                                        <td><small>1: <?php echo htmlspecialchars(trim(($r['pri_fname'] ?? '') . ' ' . ($r['pri_lname'] ?? '')) ?: '#' . $r['primary_user_id']); ?><br>2: <?php echo htmlspecialchars(trim(($r['wit_fname'] ?? '') . ' ' . ($r['wit_lname'] ?? '')) ?: '#' . $r['witness_user_id']); ?></small></td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>

    <!-- TAB 2: DRUG INTERACTION CHECKER -->
    <div class="tab-pane fade" id="phm-interactions" role="tabpanel">
        <div class="row">
            <div class="col-md-5">
                <div class="card shadow-sm p-3 mb-3">
                    <h5 class="mb-2"><i class="fa fa-user-md text-primary mr-1"></i> Check Patient Active Prescriptions</h5>
                    <form id="formCheckPatient">
                        <input type="hidden" name="action" value="phm_check_patient">
                        <div class="form-group">
                            <label><strong>Patient *</strong></label>
                            <select name="pid" class="form-control form-control-sm" required>
                                <?php foreach ($patients as $p): ?>
                                    <option value="<?php echo (int)$p['pid']; ?>" <?php echo (int)$p['pid'] === $selectedPid ? 'selected' : ''; ?>>
                                        <?php echo htmlspecialchars($p['lname'] . ', ' . $p['fname'] . ' (' . ($p['pubpid'] ?: 'PID-' . $p['pid']) . ')'); ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <button type="submit" class="btn btn-primary btn-sm btn-block"><i class="fa fa-search mr-1"></i> Scan Active Prescriptions</button>
                    </form>
                </div>

                <div class="card shadow-sm p-3 mb-3">
                    <h5 class="mb-2"><i class="fa fa-exchange text-warning mr-1"></i> Check Two Drugs (RxNorm Pair)</h5>
                    <form id="formCheckPair">
                        <input type="hidden" name="action" value="phm_check_pair">
                        <div class="form-group"><label><strong>Drug A</strong></label>
                            <select name="cui1" class="form-control form-control-sm">
                                <?php foreach ($localDrugs as $ld): ?>
                                    <option value="<?php echo (int)$ld['rxnorm_concept_id']; ?>"><?php echo htmlspecialchars($ld['local_brand_name']); ?> (CUI: <?php echo (int)$ld['rxnorm_concept_id']; ?>)</option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="form-group"><label><strong>Drug B</strong></label>
                            <select name="cui2" class="form-control form-control-sm">
                                <?php foreach ($localDrugs as $ld): ?>
                                    <option value="<?php echo (int)$ld['rxnorm_concept_id']; ?>"><?php echo htmlspecialchars($ld['local_brand_name']); ?> (CUI: <?php echo (int)$ld['rxnorm_concept_id']; ?>)</option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <button type="submit" class="btn btn-warning btn-sm btn-block"><i class="fa fa-bolt mr-1"></i> Check Pair Interaction</button>
                    </form>
                </div>

                <div id="interactionResultsBox" class="d-none"></div>
            </div>

            <div class="col-md-7">
                <div class="card shadow-sm p-3 mb-3">
                    <h5 class="mb-2"><i class="fa fa-plus text-success mr-1"></i> Add Interaction Rule</h5>
                    <form id="formAddInteraction" class="form-row">
                        <input type="hidden" name="action" value="phm_add_interaction">
                        <div class="form-group col-md-2"><input type="number" name="rxnorm_cui_1" class="form-control form-control-sm" placeholder="CUI 1" required></div>
                        <div class="form-group col-md-3"><input type="text" name="drug_name_1" class="form-control form-control-sm" placeholder="Drug 1" required></div>
                        <div class="form-group col-md-2"><input type="number" name="rxnorm_cui_2" class="form-control form-control-sm" placeholder="CUI 2" required></div>
                        <div class="form-group col-md-3"><input type="text" name="drug_name_2" class="form-control form-control-sm" placeholder="Drug 2" required></div>
                        <div class="form-group col-md-2">
                            <select name="severity" class="form-control form-control-sm"><option value="CONTRAINDICATED">CONTRAINDICATED</option><option value="MAJOR">MAJOR</option><option value="MODERATE">MODERATE</option><option value="MINOR">MINOR</option></select>
                        </div>
                        <div class="form-group col-md-5"><input type="text" name="clinical_effect" class="form-control form-control-sm" placeholder="Clinical Effect *" required></div>
                        <div class="form-group col-md-5"><input type="text" name="recommended_action" class="form-control form-control-sm" placeholder="Recommended Action"></div>
                        <div class="form-group col-md-2"><button type="submit" class="btn btn-success btn-sm btn-block">Add</button></div>
                    </form>
                </div>

                <div class="card shadow-sm p-3">
                    <h5 class="mb-3"><i class="fa fa-list mr-1"></i> Configured Drug-Drug Interaction Rules</h5>
                    <table class="table table-sm table-hover">
                        <thead class="thead-light"><tr><th>Pair</th><th>Severity</th><th>Clinical Effect &amp; Action</th></tr></thead>
                        <tbody>
                            <?php foreach ($interactions as $ix):
                                $sevBadge = $ix['severity'] === 'CONTRAINDICATED' ? 'danger' : ($ix['severity'] === 'MAJOR' ? 'warning text-dark' : 'info');
                            ?>
                                <tr>
                                    <td><strong><?php echo htmlspecialchars($ix['drug_name_1']); ?></strong> (<code><?php echo (int)$ix['rxnorm_cui_1']; ?></code>)<br>+ <strong><?php echo htmlspecialchars($ix['drug_name_2']); ?></strong> (<code><?php echo (int)$ix['rxnorm_cui_2']; ?></code>)</td>
                                    <td><span class="badge badge-<?php echo $sevBadge; ?>"><?php echo htmlspecialchars($ix['severity']); ?></span></td>
                                    <td><small><strong><?php echo htmlspecialchars($ix['clinical_effect']); ?></strong><br><span class="text-muted"><?php echo htmlspecialchars($ix['recommended_action']); ?></span></small></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>

    <!-- TAB 3: CARIBBEAN DRUG CROSSWALK -->
    <div class="tab-pane fade" id="phm-crosswalk" role="tabpanel">
        <div class="row">
            <div class="col-md-4">
                <div class="card shadow-sm p-3 mb-3">
                    <h5 class="mb-2"><i class="fa fa-plus text-primary mr-1"></i> Map Caribbean Brand Drug</h5>
                    <form id="formAddLocalDrug">
                        <input type="hidden" name="action" value="phm_add_local_drug">
                        <div class="form-group"><label><strong>Local Brand Name *</strong></label><input type="text" name="local_brand_name" class="form-control form-control-sm" placeholder="Cetamol Extra" required></div>
                        <div class="form-group"><label><strong>Active Ingredient *</strong></label><input type="text" name="active_ingredient" class="form-control form-control-sm" placeholder="Acetaminophen" required></div>
                        <div class="form-row">
                            <div class="form-group col-md-4"><label><strong>Strength *</strong></label><input type="text" name="strength" class="form-control form-control-sm" placeholder="500" required></div>
                            <div class="form-group col-md-4"><label><strong>Unit</strong></label><input type="text" name="unit" class="form-control form-control-sm" value="mg"></div>
                            <div class="form-group col-md-4"><label><strong>RxNorm CUI *</strong></label><input type="number" name="rxnorm_concept_id" class="form-control form-control-sm" placeholder="161" required></div>
                        </div>
                        <div class="form-group form-check">
                            <input type="checkbox" class="form-check-input" id="chkControlled" name="is_controlled" value="1">
                            <label class="form-check-label small" for="chkControlled">Controlled Substance (Narcotic Safe Tracking)</label>
                        </div>
                        <button type="submit" class="btn btn-primary btn-sm btn-block"><i class="fa fa-save mr-1"></i> Save Crosswalk &amp; Sync OpenEMR</button>
                    </form>
                </div>
            </div>
            <div class="col-md-8">
                <div class="card shadow-sm p-3">
                    <h5 class="mb-3"><i class="fa fa-exchange mr-1"></i> Local Drug &harr; RxNorm Crosswalk</h5>
                    <table class="table table-sm table-hover">
                        <thead class="thead-light"><tr><th>Local Brand</th><th>Active Ingredient</th><th>Strength</th><th>RxNorm CUI</th><th>OpenEMR Drug #</th><th>Type</th></tr></thead>
                        <tbody>
                            <?php foreach ($localDrugs as $ld): ?>
                                <tr>
                                    <td><strong><?php echo htmlspecialchars($ld['local_brand_name']); ?></strong></td>
                                    <td><?php echo htmlspecialchars($ld['active_ingredient']); ?></td>
                                    <td><?php echo htmlspecialchars($ld['strength'] . ' ' . $ld['unit']); ?></td>
                                    <td><code><?php echo (int)$ld['rxnorm_concept_id']; ?></code></td>
                                    <td><?php echo $ld['drug_id'] ? '#' . (int)$ld['drug_id'] : '—'; ?></td>
                                    <td><?php echo (int)$ld['is_controlled'] === 1 ? '<span class="badge badge-danger">Controlled</span>' : '<span class="badge badge-info">Standard</span>'; ?></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>

    <!-- TAB 4: ACTIVE PRESCRIPTIONS -->
    <div class="tab-pane fade" id="phm-prescriptions" role="tabpanel">
        <div class="card shadow-sm p-3">
            <h5 class="mb-3"><i class="fa fa-file-text-o mr-1"></i> Active OpenEMR Prescriptions Queue</h5>
            <table class="table table-sm table-hover">
                <thead class="thead-light"><tr><th>Rx #</th><th>Patient</th><th>Medication</th><th>Dosage / Instructions</th><th>Prescriber</th><th>Start Date</th></tr></thead>
                <tbody>
                    <?php if (empty($activeRx)): ?>
                        <tr><td colspan="6" class="text-center text-muted py-4">No active prescriptions found.</td></tr>
                    <?php else: ?>
                        <?php foreach ($activeRx as $rx): ?>
                            <tr>
                                <td>#<?php echo (int)$rx['id']; ?></td>
                                <td><?php echo htmlspecialchars(trim(($rx['fname'] ?? '') . ' ' . ($rx['lname'] ?? ''))); ?></td>
                                <td><strong><?php echo htmlspecialchars($rx['drug'] ?? ''); ?></strong></td>
                                <td><small><?php echo htmlspecialchars($rx['dosage'] ?: ($rx['note'] ?? '—')); ?></small></td>
                                <td><?php echo htmlspecialchars(trim(($rx['doc_fname'] ?? '') . ' ' . ($rx['doc_lname'] ?? ''))); ?></td>
                                <td><?php echo htmlspecialchars($rx['start_date'] ?? ''); ?></td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>

    <!-- TAB 5: PHM REPORTS -->
    <div class="tab-pane fade" id="phm-reports" role="tabpanel">
        <div class="row">
            <div class="col-md-6">
                <div class="card shadow-sm p-3">
                    <h5 class="mb-3"><i class="fa fa-lock mr-1"></i> Controlled Safe Transactions</h5>
                    <table class="table table-sm table-bordered">
                        <thead class="thead-light"><tr><th>Type</th><th>Entries</th><th>Total Qty Given</th><th>Total Wasted</th></tr></thead>
                        <tbody>
                            <?php foreach ($reports['by_transaction'] as $row): ?>
                                <tr>
                                    <td><strong><?php echo htmlspecialchars($row['transaction_type']); ?></strong></td>
                                    <td><?php echo (int)$row['cnt']; ?></td>
                                    <td><?php echo number_format((float)$row['total_given'], 2); ?></td>
                                    <td><?php echo number_format((float)$row['total_wasted'], 2); ?></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>
            <div class="col-md-6">
                <div class="card shadow-sm p-3">
                    <h5 class="mb-3"><i class="fa fa-exclamation-triangle mr-1"></i> Interaction Rules by Severity</h5>
                    <table class="table table-sm table-bordered">
                        <thead class="thead-light"><tr><th>Severity</th><th>Active Rules</th></tr></thead>
                        <tbody>
                            <?php foreach ($reports['interactions_by_severity'] as $row): ?>
                                <tr><td><strong><?php echo htmlspecialchars($row['severity']); ?></strong></td><td><?php echo (int)$row['cnt']; ?></td></tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
</div>

<script>
$(function () {
    function showPhmAlert(ok, msg) {
        $('#phmAlertBox').removeClass('d-none alert-success alert-danger')
            .addClass(ok ? 'alert-success' : 'alert-danger')
            .html('<strong>' + (ok ? 'Success:' : 'Action Refused:') + '</strong> ' + $('<div>').text(msg).html());
    }

    $('#formControlledTx, #formAddLocalDrug, #formAddInteraction').on('submit', function (e) {
        e.preventDefault();
        $.post('index.php', $(this).serialize(), function (res) {
            showPhmAlert(res.success, res.message || res.error || 'Completed');
            if (res.success) setTimeout(function () { location.reload(); }, 900);
        }, 'json');
    });

    $('#formCheckPatient, #formCheckPair').on('submit', function (e) {
        e.preventDefault();
        $.post('index.php', $(this).serialize(), function (res) {
            var box = $('#interactionResultsBox').removeClass('d-none').empty();
            if (!res.alerts || res.alerts.length === 0) {
                box.html('<div class="alert alert-success"><strong>Clear:</strong> ' + $('<div>').text(res.message).html() + '</div>');
                return;
            }
            var html = '<div class="alert alert-danger"><strong>' + $('<div>').text(res.message).html() + '</strong><ul class="mb-0 mt-2">';
            res.alerts.forEach(function (a) {
                html += '<li><strong>[' + a.severity + '] ' + a.drug_name_1 + ' + ' + a.drug_name_2 + ':</strong> ' + a.clinical_effect + ' <em>(' + a.recommended_action + ')</em></li>';
            });
            html += '</ul></div>';
            box.html(html);
        }, 'json');
    });
});
</script>
