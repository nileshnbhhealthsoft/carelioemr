<ul class="nav nav-tabs mb-4 no-print" id="dietTabs" role="tablist">
    <li class="nav-item"><a class="nav-link active" data-toggle="tab" href="#diet-tab-orders" role="tab"><i class="fa fa-clipboard-list mr-1"></i>Diet Orders &amp; NPO Control</a></li>
    <li class="nav-item"><a class="nav-link" data-toggle="tab" href="#diet-tab-kitchen" role="tab"><i class="fa fa-ticket-alt mr-1"></i>Kitchen Master Census &amp; Meal Tickets</a></li>
    <li class="nav-item"><a class="nav-link" data-toggle="tab" href="#diet-tab-screen" role="tab"><i class="fa fa-notes-medical mr-1"></i>Nutrition Screening</a></li>
    <li class="nav-item"><a class="nav-link" data-toggle="tab" href="#diet-tab-rpt" role="tab"><i class="fa fa-chart-bar mr-1"></i>DIET Reports</a></li>
</ul>

<div class="tab-content">
    <!-- TAB 1: Diet Orders & NPO Control -->
    <div class="tab-pane fade show active" id="diet-tab-orders" role="tabpanel">
        <div class="d-flex justify-content-between align-items-center mb-3 no-print">
            <h6 class="mb-0">Place Diet Order (Auto-Pulls OpenEMR Allergies &amp; Checks Meal Cutoffs)</h6>
            <button type="button" id="btnSyncDisch" class="btn btn-sm btn-outline-danger"><i class="fa fa-sync mr-1"></i>Sync ADT Discharges (Cancel Meals)</button>
        </div>

        <div class="card mb-4 no-print">
            <div class="card-body">
                <form id="dietOrderForm">
                    <div class="form-row">
                        <div class="col-md-4 mb-2"><label class="small">Patient *</label>
                            <select name="pid" class="form-control form-control-sm" required>
                                <option value="">-- Select Patient --</option>
                                <?php foreach ($patients as $pt): ?><option value="<?= (int)$pt['pid'] ?>" <?= $selectedPid === (int)$pt['pid'] ? 'selected' : '' ?>><?= htmlspecialchars($pt['fname'] . ' ' . $pt['lname']) ?></option><?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-md-3 mb-2"><label class="small">Diet Type *</label>
                            <select name="diet_type" class="form-control form-control-sm">
                                <option>REGULAR</option><option>DIABETIC</option><option>LOW_SODIUM</option><option>RENAL</option><option>CARDIAC</option><option>SOFT</option><option>CLEAR_LIQUID</option><option>FULL_LIQUID</option><option>NPO_FASTING</option>
                            </select>
                        </div>
                        <div class="col-md-3 mb-2"><label class="small">Texture Modification</label>
                            <select name="texture_modification" class="form-control form-control-sm">
                                <option>REGULAR</option><option>MINCED</option><option>PUREED</option><option>THICKENED_LIQUIDS</option>
                            </select>
                        </div>
                        <div class="col-md-2 mb-2"><label class="small">Supplements</label><input type="text" name="supplements" class="form-control form-control-sm" placeholder="Ensure BID"></div>
                    </div>
                    <div class="form-row align-items-end">
                        <div class="col-md-5 mb-2"><label class="small">Additional Food Allergy / Intolerance Flag (OpenEMR allergies auto-added)</label><input type="text" name="allergy_flags" class="form-control form-control-sm" placeholder="e.g., Shellfish, Lactose"></div>
                        <div class="col-md-4 mb-2">
                            <div class="form-check"><input class="form-check-input" type="checkbox" name="force_cutoff_flag" value="1" id="chkCutoff"><label class="form-check-label small" for="chkCutoff">Flag as After Meal Cutoff (Late Tray)</label></div>
                        </div>
                        <div class="col-md-3 mb-2"><button type="submit" class="btn btn-sm btn-success btn-block">Save Diet Order</button></div>
                    </div>
                </form>
            </div>
        </div>

        <h6>Active &amp; Historical Diet Orders (<code>hms_diet_order</code>)</h6>
        <table class="table table-sm table-bordered bg-white">
            <thead class="thead-light"><tr><th>Patient</th><th>Diet</th><th>Texture</th><th>Allergies</th><th>Supplements</th><th>Flags</th><th>Status</th></tr></thead>
            <tbody>
            <?php if (empty($orders)): ?>
                <tr><td colspan="7" class="text-muted text-center">No diet orders yet.</td></tr>
            <?php else: foreach ($orders as $o): ?>
                <tr>
                    <td><?= htmlspecialchars((string)$o['patient_name']) ?></td>
                    <td><strong><?= htmlspecialchars($o['diet_type']) ?></strong></td>
                    <td><?= htmlspecialchars($o['texture_modification']) ?></td>
                    <td class="small text-danger"><?= htmlspecialchars((string)($o['allergy_flags'] ?? 'None')) ?></td>
                    <td class="small"><?= htmlspecialchars((string)($o['supplements'] ?? '—')) ?></td>
                    <td><?= (int)$o['meal_cutoff_flagged'] === 1 ? '<span class="badge badge-warning">AFTER CUTOFF</span>' : '<span class="badge badge-light">On Time</span>' ?></td>
                    <td><span class="badge badge-<?= $o['status'] === 'ACTIVE' ? 'success' : 'secondary' ?>"><?= htmlspecialchars($o['status']) ?></span></td>
                </tr>
            <?php endforeach; endif; ?>
            </tbody>
        </table>
    </div>

    <!-- TAB 2: Kitchen Master Census & Meal Tickets -->
    <div class="tab-pane fade" id="diet-tab-kitchen" role="tabpanel">
        <div class="d-flex justify-content-between align-items-center mb-3 flex-wrap no-print">
            <form id="dietGenTicketsForm" class="form-inline">
                <label class="small font-weight-bold mr-2">Generate Meal Tickets for Today:</label>
                <select name="meal_period" class="form-control form-control-sm mr-2"><option>BREAKFAST</option><option selected>LUNCH</option><option>DINNER</option></select>
                <button type="submit" class="btn btn-sm btn-primary"><i class="fa fa-magic mr-1"></i>Generate Kitchen Tickets</button>
            </form>
            <button type="button" class="btn btn-sm btn-outline-dark" onclick="window.print()"><i class="fa fa-print mr-1"></i>Print Meal Tray Tickets</button>
        </div>

        <table class="table table-sm table-bordered bg-white">
            <thead class="thead-light"><tr><th>Date / Meal</th><th>Bed / Ward</th><th>Patient</th><th>Diet &amp; Texture</th><th>Allergies &amp; Supplements</th><th>Status</th><th class="no-print">Action</th></tr></thead>
            <tbody>
            <?php if (empty($tickets)): ?>
                <tr><td colspan="7" class="text-muted text-center">No meal tickets generated yet.</td></tr>
            <?php else: foreach ($tickets as $t): ?>
                <tr>
                    <td class="small"><?= htmlspecialchars($t['meal_date'] . ' ' . $t['meal_period']) ?></td>
                    <td><strong><?= htmlspecialchars($t['ward_bed_label']) ?></strong></td>
                    <td><?= htmlspecialchars((string)$t['patient_name']) ?></td>
                    <td>
                        <strong><?= htmlspecialchars($t['diet_type']) ?></strong> (<?= htmlspecialchars($t['texture_modification']) ?>)
                        <?php if ((int)($t['meal_cutoff_flagged'] ?? 0) === 1): ?><span class="badge badge-warning">LATE CUTOFF</span><?php endif; ?>
                    </td>
                    <td class="small">
                        <?php if (!empty($t['allergy_flags'])): ?><span class="badge badge-danger">ALLERGY: <?= htmlspecialchars($t['allergy_flags']) ?></span><?php endif; ?>
                        <?= htmlspecialchars((string)($t['supplements'] ?? '')) ?>
                    </td>
                    <td><span class="badge badge-<?= $t['status'] === 'DELIVERED' ? 'success' : (strpos($t['status'], 'CANCELLED') !== false ? 'danger' : 'info') ?>"><?= htmlspecialchars($t['status']) ?></span></td>
                    <td class="no-print">
                        <?php if ($t['status'] === 'QUEUED' || $t['status'] === 'PRINTED'): ?>
                            <button type="button" class="btn btn-xs btn-success btn-ticket-st" data-id="<?= (int)$t['ticket_id'] ?>" data-st="DELIVERED">Deliver Tray</button>
                        <?php endif; ?>
                    </td>
                </tr>
            <?php endforeach; endif; ?>
            </tbody>
        </table>
    </div>

    <!-- TAB 3: Nutrition Screening -->
    <div class="tab-pane fade" id="diet-tab-screen" role="tabpanel">
        <div class="row">
            <div class="col-md-5 mb-3">
                <div class="card">
                    <div class="card-header bg-light font-weight-bold"><i class="fa fa-notes-medical mr-1"></i>Nutrition Risk Screening (<code>hms_nutrition_screen</code>)</div>
                    <div class="card-body">
                        <form id="dietScreenForm">
                            <div class="form-row">
                                <div class="col-md-7 mb-2"><label class="small">Patient *</label>
                                    <select name="pid" class="form-control form-control-sm" required>
                                        <?php foreach ($patients as $pt): ?><option value="<?= (int)$pt['pid'] ?>" <?= $selectedPid === (int)$pt['pid'] ? 'selected' : '' ?>><?= htmlspecialchars($pt['fname'] . ' ' . $pt['lname']) ?></option><?php endforeach; ?>
                                    </select>
                                </div>
                                <div class="col-md-5 mb-2"><label class="small">Tool</label><select name="screening_tool" class="form-control form-control-sm"><option>MUST</option><option>MST</option><option>NRS_2002</option></select></div>
                            </div>
                            <div class="form-row">
                                <div class="col-md-4 mb-2"><label class="small">BMI/Wt (0-2)</label><input type="number" min="0" max="2" name="bmi_weight_score" class="form-control form-control-sm" value="1"></div>
                                <div class="col-md-4 mb-2"><label class="small">Appetite (0-2)</label><input type="number" min="0" max="2" name="appetite_intake_score" class="form-control form-control-sm" value="1"></div>
                                <div class="col-md-4 mb-2"><label class="small">Acute Dis (0-2)</label><input type="number" min="0" max="2" name="acute_disease_score" class="form-control form-control-sm" value="0"></div>
                            </div>
                            <div class="mb-2"><input type="text" name="notes" class="form-control form-control-sm" placeholder="Dietitian notes..."></div>
                            <button type="submit" class="btn btn-sm btn-primary btn-block">Save Screening Score</button>
                        </form>
                    </div>
                </div>
            </div>
            <div class="col-md-7 mb-3">
                <h6>Nutrition Screening Results</h6>
                <table class="table table-sm table-bordered bg-white">
                    <thead class="thead-light"><tr><th>Patient</th><th>Tool</th><th>Score</th><th>Risk Level</th><th>Screened At</th></tr></thead>
                    <tbody>
                    <?php foreach ($screens as $sc): ?>
                        <tr>
                            <td><?= htmlspecialchars((string)$sc['patient_name']) ?></td>
                            <td><?= htmlspecialchars($sc['screening_tool']) ?></td>
                            <td><strong><?= (int)$sc['total_score'] ?></strong></td>
                            <td><span class="badge badge-<?= $sc['risk_level'] === 'HIGH_REFERRAL' ? 'danger' : ($sc['risk_level'] === 'MEDIUM' ? 'warning' : 'success') ?>"><?= htmlspecialchars($sc['risk_level']) ?></span></td>
                            <td class="small"><?= htmlspecialchars($sc['screened_at']) ?></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <!-- TAB 4: DIET Reports -->
    <div class="tab-pane fade" id="diet-tab-rpt" role="tabpanel">
        <h6>Kitchen Diet Census Summary (<code>hms_diet_census_view</code>)</h6>
        <table class="table table-sm table-bordered bg-white">
            <thead class="thead-light"><tr><th>Diet Type</th><th>Texture</th><th>Active Patients</th><th>With Allergies</th><th>With Supplements</th></tr></thead>
            <tbody>
            <?php if (empty($census)): ?>
                <tr><td colspan="5" class="text-muted text-center">No active diet orders.</td></tr>
            <?php else: foreach ($census as $c): ?>
                <tr>
                    <td><strong><?= htmlspecialchars($c['diet_type']) ?></strong></td>
                    <td><?= htmlspecialchars($c['texture_modification']) ?></td>
                    <td><?= (int)$c['active_patients'] ?></td>
                    <td><?= (int)$c['with_allergies'] ?></td>
                    <td><?= (int)$c['with_supplements'] ?></td>
                </tr>
            <?php endforeach; endif; ?>
            </tbody>
        </table>
    </div>
</div>

<script>
(function($) {
    function postDiet(data) {
        $.post('index.php', data, function(res) {
            if (res.success) location.reload();
            else alert(res.error || 'Operation failed');
        }, 'json');
    }

    $('#dietOrderForm').on('submit', function(e) { e.preventDefault(); var d = $(this).serializeArray(); d.push({name:'action', value:'diet_create_order'}); postDiet(d); });
    $('#btnSyncDisch').on('click', function() { postDiet({action: 'diet_sync_discharges'}); });
    $('#dietGenTicketsForm').on('submit', function(e) { e.preventDefault(); var d = $(this).serializeArray(); d.push({name:'action', value:'diet_gen_tickets'}); postDiet(d); });
    $('.btn-ticket-st').on('click', function() { postDiet({action: 'diet_ticket_status', ticket_id: $(this).data('id'), status: $(this).data('st')}); });
    $('#dietScreenForm').on('submit', function(e) { e.preventDefault(); var d = $(this).serializeArray(); d.push({name:'action', value:'diet_save_screen'}); postDiet(d); });
})(jQuery);
</script>
