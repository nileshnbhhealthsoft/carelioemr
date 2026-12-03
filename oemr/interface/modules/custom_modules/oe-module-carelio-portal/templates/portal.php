<ul class="nav nav-tabs mb-4" id="portalTabs" role="tablist">
    <li class="nav-item"><a class="nav-link active" data-toggle="tab" href="#portal-tab-rules" role="tab"><i class="fa fa-shield-alt mr-1"></i>Results Delay &amp; Sensitivity Gate</a></li>
    <li class="nav-item"><a class="nav-link" data-toggle="tab" href="#portal-tab-surveys" role="tab"><i class="fa fa-poll mr-1"></i>Post-Discharge Surveys</a></li>
    <li class="nav-item"><a class="nav-link" data-toggle="tab" href="#portal-tab-tele" role="tab"><i class="fa fa-video mr-1"></i>Telehealth &amp; Video Visits</a></li>
    <li class="nav-item"><a class="nav-link" data-toggle="tab" href="#portal-tab-settings" role="tab"><i class="fa fa-cogs mr-1"></i>Portal Settings &amp; Reports</a></li>
</ul>

<div class="tab-content">
    <!-- TAB 1: Results Delay & Sensitivity Gate -->
    <div class="tab-pane fade show active" id="portal-tab-rules" role="tabpanel">
        <div class="row mb-4">
            <div class="col-md-5 mb-3">
                <div class="card h-100">
                    <div class="card-header bg-light font-weight-bold"><i class="fa fa-clock mr-1"></i>Add / Update Share Delay Rule (<code>hms_portal_share_rule</code>)</div>
                    <div class="card-body">
                        <form id="portalRuleForm">
                            <div class="form-row">
                                <div class="col-md-6 mb-2"><label class="small">Rule Code *</label><input type="text" name="rule_code" class="form-control form-control-sm" required placeholder="RULE-LAB-BIOPSY"></div>
                                <div class="col-md-6 mb-2"><label class="small">Category</label>
                                    <select name="category" class="form-control form-control-sm">
                                        <option value="LAB_RESULT">LAB_RESULT</option>
                                        <option value="RADIOLOGY_REPORT">RADIOLOGY_REPORT</option>
                                        <option value="CLINICAL_NOTE">CLINICAL_NOTE</option>
                                    </select>
                                </div>
                            </div>
                            <div class="form-row">
                                <div class="col-md-6 mb-2"><label class="small">Sensitivity Tag</label><input type="text" name="sensitivity_tag" class="form-control form-control-sm" value="ROUTINE"></div>
                                <div class="col-md-6 mb-2"><label class="small">Delay Hours</label><input type="number" name="delay_hours" class="form-control form-control-sm" value="48" min="0"></div>
                            </div>
                            <div class="form-check mb-2">
                                <input class="form-check-input" type="checkbox" name="requires_provider_review" value="1" id="chkProvRev" checked>
                                <label class="form-check-label small font-weight-bold" for="chkProvRev">Requires Clinician Review Before Portal Release</label>
                            </div>
                            <div class="mb-2"><label class="small">Description</label><input type="text" name="description" class="form-control form-control-sm" placeholder="Hold sensitive pathology/oncology results 48h"></div>
                            <button type="submit" class="btn btn-sm btn-primary btn-block">Save Share Rule</button>
                        </form>
                    </div>
                </div>
            </div>

            <div class="col-md-7 mb-3">
                <div class="card h-100">
                    <div class="card-header bg-light font-weight-bold"><i class="fa fa-paper-plane mr-1"></i>Queue Item &amp; Test Sensitivity / Delay Enforcement</div>
                    <div class="card-body">
                        <form id="portalQueueForm">
                            <div class="form-row">
                                <div class="col-md-6 mb-2">
                                    <label class="small">Patient *</label>
                                    <select name="pid" class="form-control form-control-sm" required>
                                        <option value="">-- Select Patient --</option>
                                        <?php foreach ($patients as $pt): ?>
                                            <option value="<?= (int)$pt['pid'] ?>" <?= $selectedPid === (int)$pt['pid'] ? 'selected' : '' ?>>
                                                <?= htmlspecialchars($pt['fname'] . ' ' . $pt['lname'] . ' (MRN: ' . ($pt['pubpid'] ?: $pt['pid']) . ')') ?>
                                            </option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                                <div class="col-md-6 mb-2">
                                    <label class="small">Share Rule *</label>
                                    <select name="rule_id" class="form-control form-control-sm" required>
                                        <?php foreach ($rules as $r): ?>
                                            <option value="<?= (int)$r['rule_id'] ?>">
                                                <?= htmlspecialchars($r['rule_code'] . ' (' . $r['category'] . ', ' . $r['delay_hours'] . 'h)') ?>
                                            </option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                            </div>
                            <div class="form-row">
                                <div class="col-md-8 mb-2"><label class="small">Result / Report Title *</label><input type="text" name="item_title" class="form-control form-control-sm" required placeholder="e.g., Serum Potassium 4.2 mmol/L or Breast Biopsy Pathology"></div>
                                <div class="col-md-4 mb-2"><label class="small">Source Ref ID</label><input type="text" name="source_ref_id" class="form-control form-control-sm" placeholder="LAB-1001"></div>
                            </div>
                            <button type="submit" class="btn btn-sm btn-success">Evaluate &amp; Queue for Portal</button>
                            <span id="portalQueueMsg" class="ml-2 small"></span>
                        </form>
                        <hr>
                        <form id="portalPreviewForm" class="form-inline">
                            <label class="small font-weight-bold mr-2">Portal Visibility Simulator:</label>
                            <select name="pid" class="form-control form-control-sm mr-2">
                                <?php foreach ($patients as $pt): ?>
                                    <option value="<?= (int)$pt['pid'] ?>" <?= $selectedPid === (int)$pt['pid'] ? 'selected' : '' ?>>
                                        <?= htmlspecialchars($pt['fname'] . ' ' . $pt['lname']) ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                            <button type="submit" class="btn btn-sm btn-outline-info">Preview What Patient Sees</button>
                        </form>
                        <div id="portalPreviewBox" class="mt-2"></div>
                    </div>
                </div>
            </div>
        </div>

        <h6>Configured Share Delay Rules (<code>hms_portal_share_rule</code>)</h6>
        <div class="table-responsive mb-4">
            <table class="table table-sm table-bordered bg-white">
                <thead class="thead-light"><tr><th>Code</th><th>Category</th><th>Tag</th><th>Delay (Hours)</th><th>Provider Review</th><th>Description</th></tr></thead>
                <tbody>
                <?php foreach ($rules as $r): ?>
                    <tr>
                        <td><code><?= htmlspecialchars($r['rule_code']) ?></code></td>
                        <td><span class="badge badge-secondary"><?= htmlspecialchars($r['category']) ?></span></td>
                        <td><?= htmlspecialchars($r['sensitivity_tag']) ?></td>
                        <td><strong><?= (int)$r['delay_hours'] ?>h</strong></td>
                        <td><?= (int)$r['requires_provider_review'] === 1 ? '<span class="badge badge-warning">Required</span>' : '<span class="badge badge-success">Auto-Release</span>' ?></td>
                        <td class="small"><?= htmlspecialchars((string)$r['description']) ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>

        <h6>Portal Release Queue (<code>hms_portal_release_queue</code>)</h6>
        <div class="table-responsive">
            <table class="table table-sm table-bordered bg-white">
                <thead class="thead-light"><tr><th>Patient</th><th>Category</th><th>Item</th><th>Rule</th><th>Available At</th><th>Status</th><th>Action</th></tr></thead>
                <tbody>
                <?php if (empty($queue)): ?>
                    <tr><td colspan="7" class="text-muted text-center">No items queued yet.</td></tr>
                <?php else: foreach ($queue as $q): ?>
                    <tr>
                        <td><?= htmlspecialchars((string)($q['patient_name'] ?? 'PID ' . $q['pid'])) ?></td>
                        <td><span class="badge badge-info"><?= htmlspecialchars($q['category']) ?></span></td>
                        <td><?= htmlspecialchars($q['item_title']) ?></td>
                        <td><code><?= htmlspecialchars((string)$q['rule_code']) ?></code></td>
                        <td class="small"><?= htmlspecialchars($q['available_at']) ?></td>
                        <td>
                            <?php if ($q['status'] === 'RELEASED'): ?>
                                <span class="badge badge-success">RELEASED</span>
                            <?php elseif ($q['status'] === 'BLOCKED_RESTRICTED'): ?>
                                <span class="badge badge-danger">BLOCKED (RESTRICTED CHART)</span>
                            <?php else: ?>
                                <span class="badge badge-warning"><?= htmlspecialchars($q['status']) ?></span>
                            <?php endif; ?>
                        </td>
                        <td>
                            <?php if ($q['status'] !== 'RELEASED'): ?>
                                <button type="button" class="btn btn-xs btn-outline-success btn-release-item" data-id="<?= (int)$q['release_id'] ?>">Provider Release</button>
                            <?php else: ?>
                                <span class="text-muted small">Visible</span>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; endif; ?>
                </tbody>
            </table>
        </div>
    </div>

    <!-- TAB 2: Post-Discharge Surveys -->
    <div class="tab-pane fade" id="portal-tab-surveys" role="tabpanel">
        <div class="row mb-4">
            <div class="col-md-5 mb-3">
                <div class="card">
                    <div class="card-header bg-light font-weight-bold"><i class="fa fa-clipboard-check mr-1"></i>Submit Post-Discharge Survey Response</div>
                    <div class="card-body">
                        <form id="portalSurveyForm">
                            <div class="mb-2">
                                <label class="small font-weight-bold">Survey Template</label>
                                <select name="survey_id" class="form-control form-control-sm">
                                    <?php foreach ($surveys as $s): ?>
                                        <option value="<?= (int)$s['survey_id'] ?>"><?= htmlspecialchars($s['title']) ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="mb-2">
                                <label class="small font-weight-bold">Discharged Encounter *</label>
                                <select name="encounter_id" class="form-control form-control-sm" required>
                                    <option value="">-- Select Discharged Encounter --</option>
                                    <?php foreach ($dischargedEncounters as $de): ?>
                                        <option value="<?= (int)$de['encounter'] ?>">
                                            #<?= (int)$de['encounter'] ?> — <?= htmlspecialchars($de['patient_name']) ?> (Discharged: <?= htmlspecialchars($de['date_end']) ?>)
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="form-row">
                                <div class="col-md-6 mb-2"><label class="small">Overall Care (1-5)</label><input type="number" name="overall_care" class="form-control form-control-sm" min="1" max="5" value="5"></div>
                                <div class="col-md-6 mb-2"><label class="small">Doctor Communication (1-5)</label><input type="number" name="doctor_comm" class="form-control form-control-sm" min="1" max="5" value="5"></div>
                            </div>
                            <div class="form-row">
                                <div class="col-md-6 mb-2"><label class="small">Nursing Care (1-5)</label><input type="number" name="nursing_care" class="form-control form-control-sm" min="1" max="5" value="5"></div>
                                <div class="col-md-6 mb-2"><label class="small">Discharge Clarity (1-5)</label><input type="number" name="discharge_clarity" class="form-control form-control-sm" min="1" max="5" value="4"></div>
                            </div>
                            <div class="mb-2"><label class="small">Comments</label><textarea name="comments" rows="2" class="form-control form-control-sm" placeholder="Patient feedback..."></textarea></div>
                            <button type="submit" class="btn btn-sm btn-primary btn-block">Save Survey Response</button>
                        </form>
                    </div>
                </div>
            </div>

            <div class="col-md-7 mb-3">
                <h6>Recorded Post-Discharge Survey Responses (<code>hms_survey_response</code>)</h6>
                <div class="table-responsive">
                    <table class="table table-sm table-bordered bg-white">
                        <thead class="thead-light"><tr><th>Patient</th><th>Encounter</th><th>Survey</th><th>Score</th><th>Submitted</th></tr></thead>
                        <tbody>
                        <?php if (empty($surveyResponses)): ?>
                            <tr><td colspan="5" class="text-muted text-center">No post-discharge survey responses yet.</td></tr>
                        <?php else: foreach ($surveyResponses as $sr): ?>
                            <tr>
                                <td><?= htmlspecialchars((string)($sr['patient_name'] ?? 'PID ' . $sr['pid'])) ?></td>
                                <td>#<?= (int)$sr['encounter_id'] ?></td>
                                <td class="small"><?= htmlspecialchars((string)$sr['survey_title']) ?></td>
                                <td><span class="badge badge-success"><?= htmlspecialchars((string)$sr['overall_score']) ?> / 5.0</span></td>
                                <td class="small"><?= htmlspecialchars($sr['submitted_at']) ?></td>
                            </tr>
                        <?php endforeach; endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>

    <!-- TAB 3: Telehealth & Video Visits -->
    <div class="tab-pane fade" id="portal-tab-tele" role="tabpanel">
        <div class="row">
            <div class="col-md-5 mb-3">
                <div class="card">
                    <div class="card-header bg-light font-weight-bold"><i class="fa fa-video mr-1"></i>Comlink Telehealth Status &amp; Capabilities</div>
                    <div class="card-body">
                        <p class="mb-2">
                            <strong>Bundled OpenEMR Comlink Module:</strong>
                            <?php if ($settingsStatus['comlink_active']): ?>
                                <span class="badge badge-success">Enabled &amp; Active</span>
                            <?php elseif ($settingsStatus['comlink_registered']): ?>
                                <span class="badge badge-warning">Registered (Disabled in Modules)</span>
                            <?php else: ?>
                                <span class="badge badge-secondary">Available in custom_modules/oe-module-comlink-telehealth</span>
                            <?php endif; ?>
                        </p>
                        <p class="small text-muted mb-2">OpenEMR Portal Messages (<code>onsite_messages</code>): <strong><?= (int)$settingsStatus['onsite_messages'] ?></strong></p>
                        <p class="small text-muted mb-0">FHIR R4 API Endpoint: <code><?= htmlspecialchars(($GLOBALS['webroot'] ?? '/carelioemr/oemr') . '/apis/default/fhir/metadata') ?></code></p>
                    </div>
                </div>
            </div>
            <div class="col-md-7 mb-3">
                <div class="card">
                    <div class="card-header bg-light font-weight-bold"><i class="fa fa-file-medical mr-1"></i>Document Telehealth Video Visit Note &amp; e-Prescription</div>
                    <div class="card-body">
                        <form id="portalTeleForm">
                            <div class="form-row">
                                <div class="col-md-6 mb-2">
                                    <label class="small">Patient *</label>
                                    <select name="pid" class="form-control form-control-sm" required>
                                        <option value="">-- Select Patient --</option>
                                        <?php foreach ($patients as $pt): ?>
                                            <option value="<?= (int)$pt['pid'] ?>" <?= $selectedPid === (int)$pt['pid'] ? 'selected' : '' ?>>
                                                <?= htmlspecialchars($pt['fname'] . ' ' . $pt['lname']) ?>
                                            </option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                                <div class="col-md-6 mb-2"><label class="small">Encounter ID (Optional)</label><input type="number" name="encounter_id" class="form-control form-control-sm" placeholder="Auto-select latest"></div>
                            </div>
                            <div class="mb-2"><label class="small">Remote Video Visit Clinical Note *</label><textarea name="remote_note" rows="2" class="form-control form-control-sm" required placeholder="Patient evaluated via Comlink video visit; stable post-discharge..."></textarea></div>
                            <div class="form-row">
                                <div class="col-md-6 mb-2"><label class="small">e-Prescription Drug (Optional)</label><input type="text" name="rx_drug" class="form-control form-control-sm" placeholder="e.g., Amoxicillin 500mg"></div>
                                <div class="col-md-6 mb-2"><label class="small">Dosage / Sig</label><input type="text" name="rx_dosage" class="form-control form-control-sm" value="1 tab PO TID x 7 days"></div>
                            </div>
                            <button type="submit" class="btn btn-sm btn-primary">Save Remote Visit Note &amp; e-Rx</button>
                            <span id="portalTeleMsg" class="ml-2 small"></span>
                        </form>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- TAB 4: Portal Settings & Reports -->
    <div class="tab-pane fade" id="portal-tab-settings" role="tabpanel">
        <div class="d-flex justify-content-between align-items-center mb-3">
            <h5 class="mb-0">OpenEMR Patient Portal &amp; FHIR API Globals (Spec Section 3 &amp; 18.13)</h5>
            <button type="button" id="btnApplyPortalGlobals" class="btn btn-sm btn-success"><i class="fa fa-magic mr-1"></i>Apply Recommended Carelio Portal Settings</button>
        </div>
        <div class="table-responsive mb-4">
            <table class="table table-sm table-bordered bg-white">
                <thead class="thead-light"><tr><th>Global Setting</th><th>Current Value</th><th>Carelio Recommended</th><th>Status</th></tr></thead>
                <tbody>
                <?php foreach ($settingsStatus['globals'] as $gk => $gv): ?>
                    <tr>
                        <td><code><?= htmlspecialchars($gk) ?></code></td>
                        <td><?= htmlspecialchars((string)$gv['current']) ?></td>
                        <td><code><?= htmlspecialchars((string)$gv['recommended']) ?></code></td>
                        <td><?= (string)$gv['current'] === (string)$gv['recommended'] ? '<span class="badge badge-success">Aligned</span>' : '<span class="badge badge-warning">Needs Sync</span>' ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>

        <h6>Portal Usage &amp; Survey Summary</h6>
        <div class="row">
            <div class="col-md-4"><div class="p-3 bg-white border rounded"><div class="small text-muted">Registered Portal Accounts</div><div class="h4 mb-0"><?= (int)$settingsStatus['portal_accounts'] ?></div></div></div>
            <div class="col-md-4"><div class="p-3 bg-white border rounded"><div class="small text-muted">Completed Post-Discharge Surveys</div><div class="h4 mb-0"><?= (int)$settingsStatus['survey_count'] ?></div></div></div>
            <div class="col-md-4"><div class="p-3 bg-white border rounded"><div class="small text-muted">Average Satisfaction Score</div><div class="h4 mb-0"><?= htmlspecialchars((string)$settingsStatus['survey_avg']) ?> / 5.0</div></div></div>
        </div>
    </div>
</div>

<script>
(function($) {
    $('#portalRuleForm').on('submit', function(e) {
        e.preventDefault();
        var data = $(this).serializeArray();
        data.push({name: 'action', value: 'portal_save_rule'});
        $.post('index.php', data, function(res) {
            if (res.success) location.reload();
            else alert(res.error || 'Failed');
        }, 'json');
    });

    $('#portalQueueForm').on('submit', function(e) {
        e.preventDefault();
        var data = $(this).serializeArray();
        data.push({name: 'action', value: 'portal_queue_item'});
        $.post('index.php', data, function(res) {
            if (res.success) {
                location.reload();
            } else {
                $('#portalQueueMsg').html('<span class="text-danger">' + (res.error || 'Failed') + '</span>');
            }
        }, 'json');
    });

    $('.btn-release-item').on('click', function() {
        var id = $(this).data('id');
        $.post('index.php', {action: 'portal_provider_release', release_id: id}, function(res) {
            if (res.success) location.reload();
            else alert(res.error || 'Blocked');
        }, 'json');
    });

    $('#portalPreviewForm').on('submit', function(e) {
        e.preventDefault();
        var data = $(this).serializeArray();
        data.push({name: 'action', value: 'portal_preview_patient'});
        $.post('index.php', data, function(res) {
            if (!res.success) {
                $('#portalPreviewBox').html('<div class="alert alert-danger py-1">' + res.error + '</div>');
                return;
            }
            if (res.restricted) {
                $('#portalPreviewBox').html('<div class="alert alert-danger py-2"><strong>RESTRICTED CHART (' + $('<div>').text(res.restriction.sensitivity_level).html() + '):</strong> 0 items visible in Patient Portal. (' + res.hidden_count + ' item(s) blocked.)</div>');
                return;
            }
            var html = '<div class="alert alert-info py-2"><strong>Portal Visible Items:</strong> ' + res.visible_items.length + ' | <strong>Held/Delayed Items Hidden:</strong> ' + res.hidden_count;
            if (res.visible_items.length > 0) {
                html += '<ul class="mb-0 mt-1">';
                res.visible_items.forEach(function(i) {
                    html += '<li>' + $('<div>').text('[' + i.category + '] ' + i.item_title).html() + '</li>';
                });
                html += '</ul>';
            }
            html += '</div>';
            $('#portalPreviewBox').html(html);
        }, 'json');
    });

    $('#portalSurveyForm').on('submit', function(e) {
        e.preventDefault();
        var data = $(this).serializeArray();
        data.push({name: 'action', value: 'portal_submit_survey'});
        $.post('index.php', data, function(res) {
            if (res.success) location.reload();
            else alert(res.error || 'Failed');
        }, 'json');
    });

    $('#portalTeleForm').on('submit', function(e) {
        e.preventDefault();
        var data = $(this).serializeArray();
        data.push({name: 'action', value: 'portal_remote_visit'});
        $.post('index.php', data, function(res) {
            if (res.success) {
                $('#portalTeleMsg').html('<span class="text-success font-weight-bold">Saved Telehealth Note' + (res.rx_id ? ' &amp; e-Rx #' + res.rx_id : '') + ' for Encounter #' + res.encounter_id + '.</span>');
            } else {
                $('#portalTeleMsg').html('<span class="text-danger">' + (res.error || 'Failed') + '</span>');
            }
        }, 'json');
    });

    $('#btnApplyPortalGlobals').on('click', function() {
        $.post('index.php', {action: 'portal_apply_globals'}, function(res) {
            if (res.success) location.reload();
            else alert(res.error || 'Failed');
        }, 'json');
    });
})(jQuery);
</script>
