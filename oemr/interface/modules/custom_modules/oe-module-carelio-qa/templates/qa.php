<ul class="nav nav-tabs mb-4" id="qaTabs" role="tablist">
    <li class="nav-item"><a class="nav-link active" data-toggle="tab" href="#qa-tab-inc" role="tab"><i class="fa fa-exclamation-triangle mr-1"></i>Incidents &amp; Corrective Actions</a></li>
    <li class="nav-item"><a class="nav-link" data-toggle="tab" href="#qa-tab-ipc" role="tab"><i class="fa fa-biohazard mr-1"></i>Infection Control &amp; Isolation</a></li>
    <li class="nav-item"><a class="nav-link" data-toggle="tab" href="#qa-tab-aud" role="tab"><i class="fa fa-hands-wash mr-1"></i>Hand-Hygiene Audits &amp; Complaints</a></li>
    <li class="nav-item"><a class="nav-link" data-toggle="tab" href="#qa-tab-pol" role="tab"><i class="fa fa-book-medical mr-1"></i>Policy Library &amp; QA Reports</a></li>
</ul>

<div class="tab-content">
    <!-- TAB 1: Incidents & Corrective Actions -->
    <div class="tab-pane fade show active" id="qa-tab-inc" role="tabpanel">
        <div class="row mb-4">
            <div class="col-md-5 mb-3">
                <div class="card h-100">
                    <div class="card-header bg-light font-weight-bold"><i class="fa fa-user-secret mr-1 text-danger"></i>File Confidential Incident (Auto-Creates CAPA Task)</div>
                    <div class="card-body">
                        <form id="qaIncidentForm">
                            <div class="form-row">
                                <div class="col-md-6 mb-2"><label class="small">Incident Type</label>
                                    <select name="incident_type" class="form-control form-control-sm">
                                        <option>PATIENT_FALL</option><option>MEDICATION_ERROR</option><option>NEEDLE_STICK</option><option>PRESSURE_INJURY</option><option>TRANSFUSION_REACTION</option><option>NEAR_MISS</option><option>SECURITY</option><option>OTHER</option>
                                    </select>
                                </div>
                                <div class="col-md-6 mb-2"><label class="small">Severity</label>
                                    <select name="severity" class="form-control form-control-sm"><option>LOW</option><option selected>MODERATE</option><option>HIGH</option><option>SENTINEL</option></select>
                                </div>
                            </div>
                            <div class="form-row">
                                <div class="col-md-6 mb-2"><label class="small">Patient (Optional)</label>
                                    <select name="pid" class="form-control form-control-sm">
                                        <option value="">-- Staff / Non-Patient --</option>
                                        <?php foreach ($patients as $pt): ?><option value="<?= (int)$pt['pid'] ?>" <?= $selectedPid === (int)$pt['pid'] ? 'selected' : '' ?>><?= htmlspecialchars($pt['fname'] . ' ' . $pt['lname']) ?></option><?php endforeach; ?>
                                    </select>
                                </div>
                                <div class="col-md-6 mb-2"><label class="small">Location / Ward</label><input type="text" name="location_label" class="form-control form-control-sm" value="Medical Ward"></div>
                            </div>
                            <div class="mb-2"><label class="small">Incident Description (Never Alters Clinical Chart) *</label><textarea name="description" rows="2" class="form-control form-control-sm" required placeholder="Describe what occurred..."></textarea></div>
                            <div class="mb-2"><label class="small">Initial Follow-Up CAPA Action</label><input type="text" name="initial_capa" class="form-control form-control-sm" placeholder="Optional custom CAPA title"></div>
                            <button type="submit" class="btn btn-sm btn-danger btn-block">Submit Incident &amp; Create Follow-Up Task</button>
                        </form>
                    </div>
                </div>
            </div>

            <div class="col-md-7 mb-3">
                <h6>Corrective Action Queue (<code>hms_corrective_action</code>)</h6>
                <table class="table table-sm table-bordered bg-white mb-3">
                    <thead class="thead-light"><tr><th>Incident</th><th>Follow-Up Task</th><th>Due</th><th>Status</th><th>Action</th></tr></thead>
                    <tbody>
                    <?php if (empty($capas)): ?>
                        <tr><td colspan="5" class="text-muted text-center">No corrective actions yet.</td></tr>
                    <?php else: foreach ($capas as $ca): ?>
                        <tr>
                            <td><code><?= htmlspecialchars($ca['incident_code']) ?></code></td>
                            <td class="small"><?= htmlspecialchars($ca['action_title']) ?></td>
                            <td class="small"><?= htmlspecialchars($ca['due_date']) ?></td>
                            <td><span class="badge badge-<?= $ca['status'] === 'VERIFIED' ? 'success' : 'warning' ?>"><?= htmlspecialchars($ca['status']) ?></span></td>
                            <td>
                                <?php if ($ca['status'] !== 'VERIFIED'): ?>
                                    <button type="button" class="btn btn-xs btn-success btn-qa-capa" data-id="<?= (int)$ca['action_id'] ?>" data-st="VERIFIED">Verify Closed</button>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; endif; ?>
                    </tbody>
                </table>

                <h6>Confidential Incident Register (<code>hms_incident</code>)</h6>
                <table class="table table-sm table-bordered bg-white">
                    <thead class="thead-light"><tr><th>Code</th><th>Type / Severity</th><th>Ward</th><th>Description</th><th>Status</th></tr></thead>
                    <tbody>
                    <?php foreach ($incidents as $inc): ?>
                        <tr>
                            <td><code><?= htmlspecialchars($inc['incident_code']) ?></code></td>
                            <td><span class="badge badge-secondary"><?= htmlspecialchars($inc['incident_type']) ?></span> <span class="badge badge-<?= $inc['severity'] === 'SENTINEL' || $inc['severity'] === 'HIGH' ? 'danger' : 'warning' ?>"><?= htmlspecialchars($inc['severity']) ?></span></td>
                            <td class="small"><?= htmlspecialchars($inc['location_label']) ?></td>
                            <td class="small"><?= htmlspecialchars($inc['description']) ?></td>
                            <td><span class="badge badge-info"><?= htmlspecialchars($inc['status']) ?></span></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <!-- TAB 2: Infection Control & Isolation -->
    <div class="tab-pane fade" id="qa-tab-ipc" role="tabpanel">
        <div class="row mb-4">
            <div class="col-md-5 mb-3">
                <div class="card h-100">
                    <div class="card-header bg-light font-weight-bold"><i class="fa fa-biohazard mr-1 text-danger"></i>Log HAI Surveillance Case &amp; Isolation</div>
                    <div class="card-body">
                        <form id="qaInfectionForm">
                            <div class="form-row">
                                <div class="col-md-6 mb-2"><label class="small">Patient *</label>
                                    <select name="pid" class="form-control form-control-sm" required>
                                        <?php foreach ($patients as $pt): ?><option value="<?= (int)$pt['pid'] ?>" <?= $selectedPid === (int)$pt['pid'] ? 'selected' : '' ?>><?= htmlspecialchars($pt['fname'] . ' ' . $pt['lname']) ?></option><?php endforeach; ?>
                                    </select>
                                </div>
                                <div class="col-md-6 mb-2"><label class="small">HAI Class</label>
                                    <select name="hai_classification" class="form-control form-control-sm"><option>OUTBREAK_WATCH</option><option>HA_CLABSI</option><option>HA_CAUTI</option><option>HA_SSI</option><option>HA_VAP</option><option>CA_COMMUNITY</option></select>
                                </div>
                            </div>
                            <div class="form-row">
                                <div class="col-md-6 mb-2"><label class="small">Organism *</label><input type="text" name="organism" class="form-control form-control-sm" required placeholder="e.g., MRSA / COVID-19"></div>
                                <div class="col-md-6 mb-2"><label class="small">Precaution</label><select name="precaution_type" class="form-control form-control-sm"><option>CONTACT</option><option>DROPLET</option><option>AIRBORNE</option><option>PROTECTIVE_REVERSE</option></select></div>
                            </div>
                            <div class="form-check mb-2"><input class="form-check-input" type="checkbox" name="auto_isolate" value="1" id="chkAutoIso" checked><label class="form-check-label small font-weight-bold" for="chkAutoIso">Apply Isolation Flag on ADT Bed Board</label></div>
                            <button type="submit" class="btn btn-sm btn-warning btn-block">Log Surveillance Case</button>
                        </form>
                    </div>
                </div>
            </div>

            <div class="col-md-7 mb-3">
                <h6>Active Isolation Precautions (<code>hms_isolation_flag</code>)</h6>
                <table class="table table-sm table-bordered bg-white mb-3">
                    <thead class="thead-light"><tr><th>Patient</th><th>Precaution</th><th>Organism</th><th>Effective From</th><th>Action</th></tr></thead>
                    <tbody>
                    <?php if (empty($isolations)): ?>
                        <tr><td colspan="5" class="text-muted text-center">No active isolations.</td></tr>
                    <?php else: foreach ($isolations as $iso): ?>
                        <tr>
                            <td><?= htmlspecialchars((string)$iso['patient_name']) ?></td>
                            <td><span class="badge badge-danger"><?= htmlspecialchars($iso['precaution_type']) ?></span></td>
                            <td><?= htmlspecialchars((string)$iso['organism_isolated']) ?></td>
                            <td class="small"><?= htmlspecialchars($iso['effective_from']) ?></td>
                            <td><button type="button" class="btn btn-xs btn-outline-secondary btn-qa-res-iso" data-id="<?= (int)$iso['isolation_id'] ?>">Resolve</button></td>
                        </tr>
                    <?php endforeach; endif; ?>
                    </tbody>
                </table>

                <h6>LIS Blood Culture Surveillance Feed (<code>hms_lis_accession</code>)</h6>
                <table class="table table-sm table-bordered bg-white">
                    <thead class="thead-light"><tr><th>Barcode</th><th>Patient</th><th>Test</th><th>Status</th></tr></thead>
                    <tbody>
                    <?php if (empty($lisCultures)): ?>
                        <tr><td colspan="4" class="text-muted text-center">No LIS culture orders found.</td></tr>
                    <?php else: foreach ($lisCultures as $lc): ?>
                        <tr><td><code><?= htmlspecialchars($lc['specimen_barcode']) ?></code></td><td><?= htmlspecialchars((string)$lc['patient_name']) ?></td><td><?= htmlspecialchars($lc['test_name']) ?></td><td><span class="badge badge-info"><?= htmlspecialchars($lc['status']) ?></span></td></tr>
                    <?php endforeach; endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <!-- TAB 3: Hand-Hygiene Audits & Complaints -->
    <div class="tab-pane fade" id="qa-tab-aud" role="tabpanel">
        <div class="row">
            <div class="col-md-6 mb-3">
                <div class="card mb-3">
                    <div class="card-header bg-light font-weight-bold"><i class="fa fa-hands-wash mr-1"></i>Record Hand-Hygiene / Safety Audit (<code>hms_audit_check</code>)</div>
                    <div class="card-body">
                        <form id="qaAuditForm">
                            <div class="form-row">
                                <div class="col-md-4 mb-2"><label class="small">Audit Type</label><select name="audit_type" class="form-control form-control-sm"><option>HAND_HYGIENE</option><option>BUNDLE_COMPLIANCE</option><option>MED_SAFETY</option><option>FIRE_SAFETY</option></select></div>
                                <div class="col-md-4 mb-2"><label class="small">Ward *</label><input type="text" name="ward_label" class="form-control form-control-sm" required value="ICU"></div>
                                <div class="col-md-2 mb-2"><label class="small">Obs</label><input type="number" name="opportunities_observed" class="form-control form-control-sm" value="20"></div>
                                <div class="col-md-2 mb-2"><label class="small">Pass</label><input type="number" name="compliant_count" class="form-control form-control-sm" value="18"></div>
                            </div>
                            <button type="submit" class="btn btn-sm btn-primary btn-block">Save Audit</button>
                        </form>
                        <hr>
                        <?php foreach ($audits as $au): ?>
                            <div class="small border-bottom py-1"><strong><?= htmlspecialchars($au['ward_label']) ?></strong> (<?= htmlspecialchars($au['audit_type']) ?>): <strong><?= $au['compliance_pct'] ?>%</strong> (<?= $au['compliant_count'] ?>/<?= $au['opportunities_observed'] ?>)</div>
                        <?php endforeach; ?>
                    </div>
                </div>
            </div>

            <div class="col-md-6 mb-3">
                <div class="card">
                    <div class="card-header bg-light font-weight-bold"><i class="fa fa-comment-medical mr-1"></i>Patient Advocacy &amp; Complaint Log (<code>hms_complaint</code>)</div>
                    <div class="card-body">
                        <form id="qaComplaintForm" class="mb-3">
                            <div class="form-row">
                                <div class="col-md-6 mb-2"><input type="text" name="complainant_name" class="form-control form-control-sm" required placeholder="Complainant Name *"></div>
                                <div class="col-md-6 mb-2"><select name="category" class="form-control form-control-sm"><option>CLINICAL_CARE</option><option>COMMUNICATION</option><option>WAIT_TIME</option><option>BILLING</option><option>FACILITY</option></select></div>
                            </div>
                            <div class="mb-2"><textarea name="summary" rows="2" class="form-control form-control-sm" required placeholder="Complaint summary..."></textarea></div>
                            <button type="submit" class="btn btn-sm btn-warning btn-block">Log Complaint</button>
                        </form>
                        <?php foreach ($complaints as $cp): ?>
                            <div class="d-flex justify-content-between align-items-center small border-top py-1">
                                <span><strong><?= htmlspecialchars($cp['complainant_name']) ?></strong> (<?= htmlspecialchars($cp['category']) ?>): <?= htmlspecialchars($cp['summary']) ?></span>
                                <?php if ($cp['status'] !== 'RESOLVED'): ?>
                                    <button type="button" class="btn btn-xs btn-outline-success btn-qa-res-comp" data-id="<?= (int)$cp['complaint_id'] ?>">Resolve</button>
                                <?php else: ?>
                                    <span class="badge badge-success">Resolved</span>
                                <?php endif; ?>
                            </div>
                        <?php endforeach; ?>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- TAB 4: Policy Library & QA Reports -->
    <div class="tab-pane fade" id="qa-tab-pol" role="tabpanel">
        <div class="row mb-4">
            <div class="col-md-3"><div class="p-3 bg-white border rounded"><div class="small text-muted">Open Incidents</div><div class="h4 mb-0 text-danger"><?= (int)$reports['open_incidents'] ?></div></div></div>
            <div class="col-md-3"><div class="p-3 bg-white border rounded"><div class="small text-muted">Open CAPA Tasks</div><div class="h4 mb-0 text-warning"><?= (int)$reports['open_capa'] ?></div></div></div>
            <div class="col-md-3"><div class="p-3 bg-white border rounded"><div class="small text-muted">Active Isolations</div><div class="h4 mb-0 text-primary"><?= (int)$reports['active_isolations'] ?></div></div></div>
            <div class="col-md-3"><div class="p-3 bg-white border rounded"><div class="small text-muted">Avg Hand Hygiene</div><div class="h4 mb-0 text-success"><?= htmlspecialchars((string)$reports['avg_hand_hygiene']) ?>%</div></div></div>
        </div>
        <h6>Accreditation Policy &amp; Evidence Library (<code>hms_policy_document</code>)</h6>
        <table class="table table-sm table-bordered bg-white">
            <thead class="thead-light"><tr><th>Code</th><th>Title</th><th>Category</th><th>Version</th><th>Owner</th><th>Next Review</th></tr></thead>
            <tbody>
            <?php foreach ($policies as $pol): ?>
                <tr>
                    <td><code><?= htmlspecialchars($pol['policy_code']) ?></code></td>
                    <td><?= htmlspecialchars($pol['title']) ?></td>
                    <td><span class="badge badge-secondary"><?= htmlspecialchars($pol['category']) ?></span></td>
                    <td>v<?= htmlspecialchars($pol['version']) ?></td>
                    <td><?= htmlspecialchars($pol['owner_role']) ?></td>
                    <td class="small"><?= htmlspecialchars($pol['next_review_date']) ?></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>

<script>
(function($) {
    function postQa(data) {
        $.post('index.php', data, function(res) {
            if (res.success) location.reload();
            else alert(res.error || 'Operation failed');
        }, 'json');
    }

    $('#qaIncidentForm').on('submit', function(e) { e.preventDefault(); var d = $(this).serializeArray(); d.push({name:'action', value:'qa_report_incident'}); postQa(d); });
    $('.btn-qa-capa').on('click', function() { postQa({action: 'qa_advance_capa', action_id: $(this).data('id'), status: $(this).data('st')}); });
    $('#qaInfectionForm').on('submit', function(e) { e.preventDefault(); var d = $(this).serializeArray(); d.push({name:'action', value:'qa_log_infection'}); postQa(d); });
    $('.btn-qa-res-iso').on('click', function() { postQa({action: 'qa_resolve_isolation', isolation_id: $(this).data('id')}); });
    $('#qaAuditForm').on('submit', function(e) { e.preventDefault(); var d = $(this).serializeArray(); d.push({name:'action', value:'qa_record_audit'}); postQa(d); });
    $('#qaComplaintForm').on('submit', function(e) { e.preventDefault(); var d = $(this).serializeArray(); d.push({name:'action', value:'qa_log_complaint'}); postQa(d); });
    $('.btn-qa-res-comp').on('click', function() { var n = prompt('Resolution notes:', 'Addressed with ward lead'); if(n !== null) postQa({action: 'qa_resolve_complaint', complaint_id: $(this).data('id'), notes: n}); });
})(jQuery);
</script>
