<ul class="nav nav-tabs mb-4" id="rptTabs" role="tablist">
    <li class="nav-item"><a class="nav-link active" data-toggle="tab" href="#rpt-tab-dash" role="tab"><i class="fa fa-tachometer-alt mr-1"></i>Executive &amp; Inpatient Dashboards</a></li>
    <li class="nav-item"><a class="nav-link" data-toggle="tab" href="#rpt-tab-comm" role="tab"><i class="fa fa-users-cog mr-1"></i>Committee Reports &amp; Board Pack</a></li>
    <li class="nav-item"><a class="nav-link" data-toggle="tab" href="#rpt-tab-moh" role="tab"><i class="fa fa-landmark mr-1"></i>Ministry of Health Returns</a></li>
    <li class="nav-item"><a class="nav-link" data-toggle="tab" href="#rpt-tab-defs" role="tab"><i class="fa fa-sliders-h mr-1"></i>Measure Definitions &amp; Replica</a></li>
</ul>

<div class="tab-content">
    <!-- TAB 1: Executive & Inpatient Dashboards -->
    <div class="tab-pane fade show active" id="rpt-tab-dash" role="tabpanel">
        <div class="row mb-3">
            <div class="col-md-3 mb-2">
                <div class="kpi-card" style="border-left-color:#2563eb;">
                    <div class="text-muted small font-weight-bold">OCCUPANCY RATE (ACTIVE / INSTALLED BEDS)</div>
                    <div class="h3 mb-0 font-weight-bold"><?= htmlspecialchars((string)$dashboard['occupancy_pct']) ?>%</div>
                    <div class="small text-muted">Numerator: <?= (int)$dashboard['active_encounters'] ?> active / Denominator: <?= (int)$dashboard['installed_beds'] ?> beds</div>
                </div>
            </div>
            <div class="col-md-3 mb-2">
                <div class="kpi-card" style="border-left-color:#0d9488;">
                    <div class="text-muted small font-weight-bold">AVERAGE LENGTH OF STAY (ALOS)</div>
                    <div class="h3 mb-0 font-weight-bold"><?= htmlspecialchars((string)$dashboard['alos_days']) ?> days</div>
                    <div class="small text-muted">Admissions: <?= (int)$dashboard['admissions_window'] ?> | Discharges: <?= (int)$dashboard['discharges_window'] ?></div>
                </div>
            </div>
            <div class="col-md-3 mb-2">
                <div class="kpi-card" style="border-left-color:#dc2626;">
                    <div class="text-muted small font-weight-bold">UNACKNOWLEDGED CRITICAL ALERTS</div>
                    <div class="h3 mb-0 font-weight-bold text-danger"><?= (int)$dashboard['unack_alerts'] ?></div>
                    <div class="small text-muted">Escalated (&gt;30m): <?= (int)$dashboard['escalated_alerts'] ?> | Pending Co-Sign: <?= (int)$dashboard['pending_cosign'] ?></div>
                </div>
            </div>
            <div class="col-md-3 mb-2">
                <div class="kpi-card" style="border-left-color:#d97706;">
                    <div class="text-muted small font-weight-bold">OVERDUE HIM DEFICIENCIES</div>
                    <div class="h3 mb-0 font-weight-bold text-warning"><?= (int)$dashboard['overdue_him'] ?></div>
                    <div class="small text-muted">LIS Specimens: <?= (int)$dashboard['lis_total'] ?> (<?= (int)$dashboard['lis_rejected'] ?> rejected) | RIS: <?= (int)$dashboard['ris_studies'] ?></div>
                </div>
            </div>
        </div>

        <div class="row mb-4">
            <div class="col-md-6 mb-2">
                <div class="kpi-card" style="border-left-color:#16a34a;">
                    <div class="text-muted small font-weight-bold">HOSPITAL BILLED CHARGES (WINDOW)</div>
                    <div class="h4 mb-0 font-weight-bold">XCD <?= number_format((float)$dashboard['billed_total'], 2) ?></div>
                    <div class="small text-muted">Source: deduplicated `hms_charge_event` ledger</div>
                </div>
            </div>
            <div class="col-md-6 mb-2">
                <div class="kpi-card" style="border-left-color:#4f46e5;">
                    <div class="text-muted small font-weight-bold">PRE-ADMISSION DEPOSITS (WINDOW)</div>
                    <div class="h4 mb-0 font-weight-bold">XCD <?= number_format((float)$dashboard['deposits_total'], 2) ?></div>
                    <div class="small text-muted">Source: REG `hms_deposit` receipts</div>
                </div>
            </div>
        </div>

        <div class="card border">
            <div class="card-header bg-light font-weight-bold">
                <i class="fa fa-user-shield mr-1 text-primary"></i>Restricted Patient-Level Drill-Down (Audited)
            </div>
            <div class="card-body">
                <?php if (!$canDrillDown): ?>
                    <div class="alert alert-warning mb-0">Patient-level drill-down is restricted to Attending Physician and Admin roles.</div>
                <?php else: ?>
                    <form id="rptDrillForm" class="form-row align-items-end mb-3">
                        <div class="col-md-3">
                            <label class="small font-weight-bold">Drill-Down Dataset</label>
                            <select name="type" class="form-control form-control-sm">
                                <option value="active_encounters">Active / Open Encounters</option>
                                <option value="unacknowledged_alerts">Unacknowledged Critical Alerts</option>
                                <option value="overdue_deficiencies">Overdue HIM Chart Deficiencies</option>
                                <option value="rejected_specimens">Rejected LIS Specimens</option>
                            </select>
                        </div>
                        <div class="col-md-6">
                            <label class="small font-weight-bold">Mandatory Audit Reason *</label>
                            <input type="text" name="reason" class="form-control form-control-sm" required placeholder="e.g., Daily Bed Census Review / Quality & Safety Audit">
                        </div>
                        <div class="col-md-3">
                            <button type="submit" class="btn btn-sm btn-primary btn-block"><i class="fa fa-search mr-1"></i>Run Audited Drill-Down</button>
                        </div>
                    </form>
                    <div id="rptDrillResult"></div>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <!-- TAB 2: Committee Reports & Board Pack -->
    <div class="tab-pane fade" id="rpt-tab-comm" role="tabpanel">
        <div class="d-flex justify-content-between align-items-center mb-3">
            <h5 class="mb-0">Oversight Committee Dashboards (Spec Section 16)</h5>
            <a class="btn btn-sm btn-success" href="index.php?export=board_pack_csv&from=<?= urlencode($from) ?>&to=<?= urlencode($to) ?>&reason=<?= urlencode('Monthly Board Pack Export') ?>">
                <i class="fa fa-file-csv mr-1"></i>Export Committee Board Pack (CSV)
            </a>
        </div>
        <div class="row">
            <div class="col-md-6 mb-3">
                <div class="card h-100">
                    <div class="card-header bg-light font-weight-bold">1. Infection Control Committee (QA, LIS, RPT)</div>
                    <div class="card-body">
                        <ul class="list-group list-group-flush">
                            <li class="list-group-item d-flex justify-content-between"><span>Total Lab Specimens</span><strong><?= (int)$committees['infection_control']['total_specimens'] ?></strong></li>
                            <li class="list-group-item d-flex justify-content-between"><span>Blood Cultures Ordered (LOINC 600-7)</span><strong><?= (int)$committees['infection_control']['blood_cultures'] ?></strong></li>
                            <li class="list-group-item d-flex justify-content-between"><span>Rejected Specimens</span><strong><?= (int)$committees['infection_control']['rejected_specimens'] ?></strong></li>
                        </ul>
                    </div>
                </div>
            </div>
            <div class="col-md-6 mb-3">
                <div class="card h-100">
                    <div class="card-header bg-light font-weight-bold">2. Pharmacy &amp; Therapeutics Committee (PHM, RPT)</div>
                    <div class="card-body">
                        <ul class="list-group list-group-flush">
                            <li class="list-group-item d-flex justify-content-between"><span>Active Prescriptions</span><strong><?= (int)$committees['pharmacy_therapeutics']['active_rx'] ?></strong></li>
                            <li class="list-group-item d-flex justify-content-between"><span>Controlled Narcotic Safe Transactions</span><strong><?= (int)$committees['pharmacy_therapeutics']['narcotic_tx'] ?></strong></li>
                            <li class="list-group-item d-flex justify-content-between"><span>Configured Drug Interaction Rules</span><strong><?= (int)$committees['pharmacy_therapeutics']['interaction_rules'] ?></strong></li>
                        </ul>
                    </div>
                </div>
            </div>
            <div class="col-md-6 mb-3">
                <div class="card h-100">
                    <div class="card-header bg-light font-weight-bold">3. Mortality &amp; Morbidity (M&amp;M) Committee (ADT, OR, RPT)</div>
                    <div class="card-body">
                        <ul class="list-group list-group-flush">
                            <li class="list-group-item d-flex justify-content-between"><span>Discharges in Window</span><strong><?= (int)$committees['mortality_morbidity']['discharges'] ?></strong></li>
                            <li class="list-group-item d-flex justify-content-between"><span>30-Day Readmissions</span><strong><?= (int)$committees['mortality_morbidity']['readmissions_30d'] ?></strong></li>
                            <li class="list-group-item d-flex justify-content-between"><span>Escalated Critical Panic Events</span><strong><?= (int)$committees['mortality_morbidity']['escalated_panics'] ?></strong></li>
                        </ul>
                    </div>
                </div>
            </div>
            <div class="col-md-6 mb-3">
                <div class="card h-100">
                    <div class="card-header bg-light font-weight-bold">4. Quality &amp; Safety Committee (QA, RPT)</div>
                    <div class="card-body">
                        <ul class="list-group list-group-flush">
                            <li class="list-group-item d-flex justify-content-between"><span>Break-Glass Emergency Chart Accesses</span><strong><?= (int)$committees['quality_safety']['breakglass_events'] ?></strong></li>
                            <li class="list-group-item d-flex justify-content-between"><span>Unacknowledged Critical Alerts</span><strong><?= (int)$committees['quality_safety']['unack_alerts'] ?></strong></li>
                            <li class="list-group-item d-flex justify-content-between"><span>Overdue HIM Chart Deficiencies</span><strong><?= (int)$committees['quality_safety']['overdue_deficiencies'] ?></strong></li>
                        </ul>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- TAB 3: Ministry of Health Returns -->
    <div class="tab-pane fade" id="rpt-tab-moh" role="tabpanel">
        <div class="d-flex justify-content-between align-items-center mb-3">
            <h5 class="mb-0">Ministry of Health Statistical Return (<?= htmlspecialchars($from) ?> to <?= htmlspecialchars($to) ?>)</h5>
            <div>
                <a class="btn btn-sm btn-success mr-2" href="index.php?export=moh_csv&from=<?= urlencode($from) ?>&to=<?= urlencode($to) ?>&reason=<?= urlencode('Ministry of Health Monthly Submission') ?>">
                    <i class="fa fa-file-csv mr-1"></i>Export MoH CSV
                </a>
                <a class="btn btn-sm btn-outline-primary" href="index.php?export=moh_json&from=<?= urlencode($from) ?>&to=<?= urlencode($to) ?>&reason=<?= urlencode('Ministry of Health API Payload') ?>">
                    <i class="fa fa-code mr-1"></i>Export MoH JSON
                </a>
            </div>
        </div>
        <div class="row">
            <div class="col-md-6 mb-3">
                <h6>Top 10 ICD-10 Diagnoses</h6>
                <table class="table table-sm table-bordered bg-white">
                    <thead class="thead-light"><tr><th>Code</th><th>Diagnosis</th><th>Cases</th></tr></thead>
                    <tbody>
                    <?php if (empty($moh['top_diagnoses'])): ?>
                        <tr><td colspan="3" class="text-muted text-center">No ICD-10 billing diagnoses in selected window.</td></tr>
                    <?php else: foreach ($moh['top_diagnoses'] as $dx): ?>
                        <tr><td><code><?= htmlspecialchars($dx['code']) ?></code></td><td><?= htmlspecialchars($dx['code_text']) ?></td><td><?= (int)$dx['case_count'] ?></td></tr>
                    <?php endforeach; endif; ?>
                    </tbody>
                </table>
            </div>
            <div class="col-md-6 mb-3">
                <h6>Imaging Studies by Modality (RIS)</h6>
                <table class="table table-sm table-bordered bg-white">
                    <thead class="thead-light"><tr><th>Modality</th><th>Studies</th></tr></thead>
                    <tbody>
                    <?php if (empty($moh['imaging_by_modality'])): ?>
                        <tr><td colspan="2" class="text-muted text-center">No imaging studies recorded in selected window.</td></tr>
                    <?php else: foreach ($moh['imaging_by_modality'] as $im): ?>
                        <tr><td><span class="badge badge-info"><?= htmlspecialchars($im['modality']) ?></span></td><td><?= (int)$im['study_count'] ?></td></tr>
                    <?php endforeach; endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <!-- TAB 4: Measure Definitions & Replica Config -->
    <div class="tab-pane fade" id="rpt-tab-defs" role="tabpanel">
        <div class="row mb-4">
            <div class="col-md-5 mb-3">
                <div class="card">
                    <div class="card-header bg-light font-weight-bold"><i class="fa fa-server mr-1"></i>Read-Only Replica Database Config</div>
                    <div class="card-body">
                        <form id="rptReplicaForm">
                            <div class="form-check mb-2">
                                <input class="form-check-input" type="checkbox" name="enabled" value="1" id="repEnabled" <?= $replicaCfg['enabled'] === '1' ? 'checked' : '' ?>>
                                <label class="form-check-label font-weight-bold" for="repEnabled">Enable Read-Only Replica Routing</label>
                            </div>
                            <div class="form-row">
                                <div class="col-md-8 mb-2"><label class="small">Host</label><input type="text" name="host" class="form-control form-control-sm" value="<?= htmlspecialchars($replicaCfg['host']) ?>" placeholder="127.0.0.1"></div>
                                <div class="col-md-4 mb-2"><label class="small">Port</label><input type="text" name="port" class="form-control form-control-sm" value="<?= htmlspecialchars($replicaCfg['port']) ?>"></div>
                            </div>
                            <div class="form-row">
                                <div class="col-md-4 mb-2"><label class="small">Database</label><input type="text" name="db" class="form-control form-control-sm" autocomplete="off" value="<?= htmlspecialchars($replicaCfg['db']) ?>" placeholder="openemr_replica"></div>
                                <div class="col-md-4 mb-2"><label class="small">MySQL User</label><input type="text" name="user" class="form-control form-control-sm" autocomplete="off" value="<?= htmlspecialchars($replicaCfg['user']) ?>" placeholder="e.g. root or rpt_readonly"></div>
                                <div class="col-md-4 mb-2"><label class="small">MySQL Password</label><input type="password" name="pass" class="form-control form-control-sm" autocomplete="new-password" value="<?= $replicaCfg['pass'] !== '' ? '********' : '' ?>"></div>
                            </div>
                            <button type="submit" class="btn btn-sm btn-primary mr-2">Save Config</button>
                            <button type="button" id="btnTestReplica" class="btn btn-sm btn-outline-secondary">Test Connection</button>
                            <div id="replicaMsg" class="mt-2 small"></div>
                        </form>
                    </div>
                </div>
            </div>

            <div class="col-md-7 mb-3">
                <div class="card">
                    <div class="card-header bg-light font-weight-bold"><i class="fa fa-plus-circle mr-1"></i>Create / Bump Version of Measure Definition</div>
                    <div class="card-body">
                        <form id="rptDefForm">
                            <div class="form-row">
                                <div class="col-md-3 mb-2"><label class="small">Metric Code *</label><input type="text" name="metric_code" class="form-control form-control-sm" required placeholder="RPT-CENSUS-OCC"></div>
                                <div class="col-md-5 mb-2"><label class="small">Metric Name *</label><input type="text" name="metric_name" class="form-control form-control-sm" required></div>
                                <div class="col-md-2 mb-2"><label class="small">Window</label>
                                    <select name="reporting_window" class="form-control form-control-sm"><option>DAILY</option><option selected>MONTHLY</option><option>QUARTERLY</option></select>
                                </div>
                                <div class="col-md-2 mb-2"><label class="small">Category</label>
                                    <select name="category" class="form-control form-control-sm"><option>CENSUS_BED</option><option>CLINICAL_QUALITY</option><option>COMMITTEE</option><option>MINISTRY_OF_HEALTH</option><option>FINANCIAL_REV</option></select>
                                </div>
                            </div>
                            <div class="form-row">
                                <div class="col-md-6 mb-2"><label class="small">Numerator SQL (Read-Only SELECT) *</label><textarea name="numerator_sql" rows="2" class="form-control form-control-sm" required></textarea></div>
                                <div class="col-md-6 mb-2"><label class="small">Denominator SQL (Optional SELECT)</label><textarea name="denominator_sql" rows="2" class="form-control form-control-sm"></textarea></div>
                            </div>
                            <div class="form-row align-items-end">
                                <div class="col-md-5 mb-2"><label class="small">Exclusions</label><input type="text" name="exclusions_text" class="form-control form-control-sm"></div>
                                <div class="col-md-4 mb-2"><label class="small">Metric Owner</label><input type="text" name="metric_owner" class="form-control form-control-sm" value="Chief Medical Officer"></div>
                                <div class="col-md-3 mb-2"><button type="submit" class="btn btn-sm btn-success btn-block">Save New Version</button></div>
                            </div>
                        </form>
                    </div>
                </div>
            </div>
        </div>

        <h6>Versioned Measure Registry (<code>hms_report_definition</code>)</h6>
        <div id="defEvalBox" class="mb-2"></div>
        <div class="table-responsive mb-4">
            <table class="table table-sm table-bordered bg-white">
                <thead class="thead-light"><tr><th>Code</th><th>Version</th><th>Metric Name</th><th>Window</th><th>Owner</th><th>Exclusions</th><th>Status</th><th>Action</th></tr></thead>
                <tbody>
                <?php foreach ($definitions as $d): ?>
                    <tr>
                        <td><code><?= htmlspecialchars($d['metric_code']) ?></code></td>
                        <td>v<?= (int)$d['version'] ?></td>
                        <td><?= htmlspecialchars($d['metric_name']) ?></td>
                        <td><span class="badge badge-secondary"><?= htmlspecialchars($d['reporting_window']) ?></span></td>
                        <td><?= htmlspecialchars($d['metric_owner']) ?></td>
                        <td class="small text-muted"><?= htmlspecialchars((string)$d['exclusions_text']) ?></td>
                        <td><?= (int)$d['is_active'] === 1 ? '<span class="badge badge-success">Active</span>' : '<span class="badge badge-light">Archived</span>' ?></td>
                        <td><button type="button" class="btn btn-xs btn-outline-primary btn-eval-def" data-id="<?= (int)$d['report_id'] ?>">Run Live</button></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>

        <h6>Export &amp; Drill-Down Audit Log (<code>hms_report_export_log</code>)</h6>
        <div class="table-responsive">
            <table class="table table-sm table-bordered bg-white">
                <thead class="thead-light"><tr><th>Timestamp</th><th>Type</th><th>Metric / Report</th><th>Rows</th><th>Reason</th><th>User</th></tr></thead>
                <tbody>
                <?php if (empty($exportLogs)): ?>
                    <tr><td colspan="6" class="text-muted text-center">No exports or drill-downs logged yet.</td></tr>
                <?php else: foreach ($exportLogs as $log): ?>
                    <tr>
                        <td class="small"><?= htmlspecialchars($log['exported_at']) ?></td>
                        <td><span class="badge badge-dark"><?= htmlspecialchars($log['export_type']) ?></span></td>
                        <td><?= htmlspecialchars($log['metric_name']) ?></td>
                        <td><?= (int)$log['row_count'] ?></td>
                        <td><?= htmlspecialchars($log['reason']) ?></td>
                        <td><?= htmlspecialchars((string)($log['username'] ?? $log['exported_by'])) ?></td>
                    </tr>
                <?php endforeach; endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<script>
(function($) {
    $('#rptDrillForm').on('submit', function(e) {
        e.preventDefault();
        var data = $(this).serializeArray();
        data.push({name: 'action', value: 'rpt_drill_down'});
        $.post('index.php?from=<?= urlencode($from) ?>&to=<?= urlencode($to) ?>', data, function(res) {
            if (!res.success) {
                $('#rptDrillResult').html('<div class="alert alert-danger">' + (res.error || 'Error') + '</div>');
                return;
            }
            if (!res.rows || res.rows.length === 0) {
                $('#rptDrillResult').html('<div class="alert alert-info">0 records found (audit entry logged).</div>');
                return;
            }
            var cols = Object.keys(res.rows[0]);
            var html = '<div class="alert alert-success py-1 small">Logged ' + res.count + ' rows to hms_report_export_log.</div>';
            html += '<div class="table-responsive"><table class="table table-sm table-bordered"><thead><tr>';
            cols.forEach(function(c) { html += '<th>' + $('<div>').text(c).html() + '</th>'; });
            html += '</tr></thead><tbody>';
            res.rows.forEach(function(r) {
                html += '<tr>';
                cols.forEach(function(c) { html += '<td>' + $('<div>').text(r[c] ?? '').html() + '</td>'; });
                html += '</tr>';
            });
            html += '</tbody></table></div>';
            $('#rptDrillResult').html(html);
        }, 'json');
    });

    $('.btn-eval-def').on('click', function() {
        var id = $(this).data('id');
        $.post('index.php', {action: 'rpt_evaluate_def', report_id: id}, function(res) {
            if (!res.success) {
                $('#defEvalBox').html('<div class="alert alert-danger">' + (res.error || 'Failed') + '</div>');
                return;
            }
            var txt = '<strong>' + $('<div>').text(res.metric_name + ' (v' + res.version + ')').html() + '</strong>: Numerator = <b>' + res.numerator + '</b>';
            if (res.denominator !== null) {
                txt += ', Denominator = <b>' + res.denominator + '</b>, Rate = <b>' + res.percentage + '%</b>';
            }
            txt += ' <span class="badge badge-info ml-2">' + $('<div>').text(res.mode).html() + '</span>';
            $('#defEvalBox').html('<div class="alert alert-success py-2">' + txt + '</div>');
        }, 'json');
    });

    $('#rptDefForm').on('submit', function(e) {
        e.preventDefault();
        var data = $(this).serializeArray();
        data.push({name: 'action', value: 'rpt_save_def'});
        $.post('index.php', data, function(res) {
            if (res.success) {
                location.reload();
            } else {
                alert(res.error || 'Failed to save measure definition');
            }
        }, 'json');
    });

    $('#rptReplicaForm').on('submit', function(e) {
        e.preventDefault();
        var data = $(this).serializeArray();
        data.push({name: 'action', value: 'rpt_save_replica'});
        $.post('index.php', data, function(res) {
            $('#replicaMsg').html(res.success ? '<span class="text-success font-weight-bold">Saved replica config.</span>' : '<span class="text-danger">' + res.error + '</span>');
        }, 'json');
    });

    $('#btnTestReplica').on('click', function() {
        $('#replicaMsg').html('<span class="text-muted">Testing connection...</span>');
        $.post('index.php', {action: 'rpt_test_replica'}, function(res) {
            $('#replicaMsg').html(res.success ? '<span class="text-success font-weight-bold">' + res.message + '</span>' : '<span class="text-danger">' + res.error + '</span>');
        }, 'json');
    });
})(jQuery);
</script>
