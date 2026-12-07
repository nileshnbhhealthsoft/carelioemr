<ul class="nav nav-tabs mb-4" id="critTabs" role="tablist">
    <li class="nav-item"><a class="nav-link active" data-toggle="tab" href="#crit-tab-flow" role="tab"><i class="fa fa-table mr-1"></i>Hourly ICU Flowsheet</a></li>
    <li class="nav-item"><a class="nav-link" data-toggle="tab" href="#crit-tab-dev" role="tab"><i class="fa fa-plug mr-1"></i>Device Assignment &amp; Feeds</a></li>
    <li class="nav-item"><a class="nav-link" data-toggle="tab" href="#crit-tab-fluid" role="tab"><i class="fa fa-tint mr-1"></i>Shift Fluid Balance</a></li>
    <li class="nav-item"><a class="nav-link" data-toggle="tab" href="#crit-tab-score" role="tab"><i class="fa fa-chart-line mr-1"></i>Severity Scores &amp; Reports</a></li>
</ul>

<div class="tab-content">
    <!-- TAB 1: Hourly ICU Flowsheet -->
    <div class="tab-pane fade show active" id="crit-tab-flow" role="tabpanel">
        <form method="get" class="form-inline mb-3">
            <label class="small font-weight-bold mr-2">Filter Patient:</label>
            <select name="pid" class="form-control form-control-sm mr-2" onchange="this.form.submit()">
                <option value="0">-- All ICU Patients --</option>
                <?php foreach ($patients as $pt): ?>
                    <option value="<?= (int)$pt['pid'] ?>" <?= $selectedPid === (int)$pt['pid'] ? 'selected' : '' ?>><?= htmlspecialchars($pt['fname'] . ' ' . $pt['lname']) ?></option>
                <?php endforeach; ?>
            </select>
        </form>

        <div class="card mb-4">
            <div class="card-header bg-light font-weight-bold"><i class="fa fa-plus-circle mr-1 text-warning"></i>Record Manual Flowsheet Observation (<code>hms_flowsheet_row</code>)</div>
            <div class="card-body">
                <form id="critFlowForm" class="form-row align-items-end">
                    <div class="col-md-3 mb-2">
                        <label class="small">Patient *</label>
                        <select name="pid" class="form-control form-control-sm" required>
                            <option value="">-- Select Patient --</option>
                            <?php foreach ($patients as $pt): ?>
                                <option value="<?= (int)$pt['pid'] ?>" <?= $selectedPid === (int)$pt['pid'] ? 'selected' : '' ?>><?= htmlspecialchars($pt['fname'] . ' ' . $pt['lname']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-md-3 mb-2">
                        <label class="small">Parameter *</label>
                        <select name="parameter_name" class="form-control form-control-sm">
                            <option value="HEART_RATE">HEART_RATE (bpm)</option>
                            <option value="MAP">MAP (mmHg)</option>
                            <option value="SPO2">SPO2 (%)</option>
                            <option value="RESP_RATE">RESP_RATE (/min)</option>
                            <option value="TEMP_C">TEMP_C (C)</option>
                            <option value="PEEP">PEEP (cmH2O)</option>
                            <option value="FIO2">FIO2 (%)</option>
                            <option value="TIDAL_VOL_ML">TIDAL_VOL_ML (mL)</option>
                            <option value="NOREPINEPHRINE_RATE">NOREPINEPHRINE_RATE (mcg/kg/min)</option>
                            <option value="GCS">GCS (points)</option>
                        </select>
                    </div>
                    <div class="col-md-2 mb-2"><label class="small">Value *</label><input type="text" name="parameter_value" class="form-control form-control-sm" required placeholder="e.g. 88"></div>
                    <div class="col-md-2 mb-2"><label class="small">Obs Time</label><input type="datetime-local" name="recorded_time" class="form-control form-control-sm" value="<?= date('Y-m-d\TH:i') ?>"></div>
                    <div class="col-md-2 mb-2"><button type="submit" class="btn btn-sm btn-warning btn-block font-weight-bold">Add Row</button></div>
                </form>
            </div>
        </div>

        <h6>Time-Series Flowsheet Matrix (Manual &amp; Validated Device Feeds)</h6>
        <div class="table-responsive">
            <table class="table table-sm table-bordered bg-white">
                <thead class="thead-light"><tr><th>Obs Time</th><th>Patient</th><th>Parameter</th><th>Value</th><th>Source</th><th>Entered By</th></tr></thead>
                <tbody>
                <?php if (empty($flowsheet)): ?>
                    <tr><td colspan="6" class="text-muted text-center">No flowsheet entries yet.</td></tr>
                <?php else: foreach ($flowsheet as $f): ?>
                    <tr>
                        <td class="small"><?= htmlspecialchars($f['recorded_time']) ?></td>
                        <td><?= htmlspecialchars((string)$f['patient_name']) ?></td>
                        <td><code><?= htmlspecialchars($f['parameter_name']) ?></code></td>
                        <td><strong><?= htmlspecialchars($f['parameter_value'] . ' ' . $f['units']) ?></strong></td>
                        <td>
                            <span class="badge badge-<?= $f['data_source'] === 'MANUAL_ENTRY' ? 'primary' : 'info' ?>"><?= htmlspecialchars($f['data_source']) ?></span>
                        </td>
                        <td class="small"><?= htmlspecialchars((string)$f['username']) ?></td>
                    </tr>
                <?php endforeach; endif; ?>
                </tbody>
            </table>
        </div>
    </div>

    <!-- TAB 2: Device Assignment & Feeds -->
    <div class="tab-pane fade" id="crit-tab-dev" role="tabpanel">
        <div class="row mb-4">
            <div class="col-md-5 mb-3">
                <div class="card h-100">
                    <div class="card-header bg-light font-weight-bold"><i class="fa fa-link mr-1"></i>Bind ICU Device to Bed (<code>hms_device_assignment</code>)</div>
                    <div class="card-body">
                        <form id="critAssignForm">
                            <div class="mb-2"><label class="small">Bed</label>
                                <select name="bed_id" class="form-control form-control-sm">
                                    <?php foreach ($beds as $b): ?><option value="<?= (int)$b['bed_id'] ?>"><?= htmlspecialchars($b['bed_label']) ?></option><?php endforeach; ?>
                                </select>
                            </div>
                            <div class="form-row">
                                <div class="col-md-6 mb-2"><label class="small">Device Type</label>
                                    <select name="device_type" class="form-control form-control-sm"><option>BEDSIDE_MONITOR</option><option>VENTILATOR</option><option>INFUSION_PUMP</option><option>DIALYSIS</option></select>
                                </div>
                                <div class="col-md-6 mb-2"><label class="small">IP / Serial *</label><input type="text" name="device_identifier" class="form-control form-control-sm" required placeholder="MON-ICU-01"></div>
                            </div>
                            <button type="submit" class="btn btn-sm btn-primary btn-block">Bind Device</button>
                        </form>
                        <hr>
                        <?php foreach ($assignments as $a): ?>
                            <div class="d-flex justify-content-between align-items-center small border-bottom py-1">
                                <span><strong><?= htmlspecialchars((string)$a['bed_label']) ?></strong> — <?= htmlspecialchars($a['device_type'] . ' (' . $a['device_identifier'] . ')') ?></span>
                                <?php if (empty($a['assigned_to'])): ?>
                                    <button type="button" class="btn btn-xs btn-outline-danger btn-unassign-dev" data-id="<?= (int)$a['assignment_id'] ?>">Unbind</button>
                                <?php else: ?>
                                    <span class="text-muted">Ended</span>
                                <?php endif; ?>
                            </div>
                        <?php endforeach; ?>
                    </div>
                </div>
            </div>

            <div class="col-md-7 mb-3">
                <div class="card h-100">
                    <div class="card-header bg-light font-weight-bold"><i class="fa fa-satellite-dish mr-1"></i>Ingest Device Telemetry &amp; Nurse Validation (<code>hms_device_reading</code>)</div>
                    <div class="card-body">
                        <form id="critIngestForm" class="mb-3">
                            <div class="form-row">
                                <div class="col-md-6 mb-2"><label class="small">Bound Device</label>
                                    <select name="assignment_id" class="form-control form-control-sm" required>
                                        <?php foreach ($assignments as $a): if (empty($a['assigned_to'])): ?>
                                            <option value="<?= (int)$a['assignment_id'] ?>"><?= htmlspecialchars($a['bed_label'] . ' - ' . $a['device_identifier']) ?></option>
                                        <?php endif; endforeach; ?>
                                    </select>
                                </div>
                                <div class="col-md-6 mb-2"><label class="small">Patient *</label>
                                    <select name="pid" class="form-control form-control-sm" required>
                                        <?php foreach ($patients as $pt): ?><option value="<?= (int)$pt['pid'] ?>" <?= $selectedPid === (int)$pt['pid'] ? 'selected' : '' ?>><?= htmlspecialchars($pt['fname'] . ' ' . $pt['lname']) ?></option><?php endforeach; ?>
                                    </select>
                                </div>
                            </div>
                            <div class="form-row">
                                <div class="col-md-2 mb-2"><label class="small">HR</label><input type="text" name="hr" class="form-control form-control-sm" value="92"></div>
                                <div class="col-md-2 mb-2"><label class="small">MAP</label><input type="text" name="map" class="form-control form-control-sm" value="74"></div>
                                <div class="col-md-2 mb-2"><label class="small">SpO2</label><input type="text" name="spo2" class="form-control form-control-sm" value="98"></div>
                                <div class="col-md-3 mb-2"><label class="small">PEEP</label><input type="text" name="peep" class="form-control form-control-sm" value="8"></div>
                                <div class="col-md-3 mb-2"><label class="small">FiO2 %</label><input type="text" name="fio2" class="form-control form-control-sm" value="40"></div>
                            </div>
                            <button type="submit" class="btn btn-sm btn-info">Send Device Reading to Staging Queue</button>
                        </form>
                        <table class="table table-sm table-bordered mb-0">
                            <thead class="thead-light"><tr><th>Device</th><th>Patient</th><th>Raw JSON</th><th>Status</th><th>Action</th></tr></thead>
                            <tbody>
                            <?php foreach ($readings as $rd): ?>
                                <tr>
                                    <td class="small"><?= htmlspecialchars($rd['device_identifier']) ?></td>
                                    <td class="small"><?= htmlspecialchars((string)$rd['patient_name']) ?></td>
                                    <td class="small"><code><?= htmlspecialchars($rd['raw_data']) ?></code></td>
                                    <td><?= (int)$rd['is_validated'] === 1 ? '<span class="badge badge-success">Validated</span>' : '<span class="badge badge-warning">Pending</span>' ?></td>
                                    <td>
                                        <?php if ((int)$rd['is_validated'] === 0): ?>
                                            <button type="button" class="btn btn-xs btn-success btn-val-reading" data-id="<?= (int)$rd['reading_id'] ?>">Validate &amp; Commit</button>
                                        <?php endif; ?>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- TAB 3: Shift Fluid Balance -->
    <div class="tab-pane fade" id="crit-tab-fluid" role="tabpanel">
        <div class="row">
            <div class="col-md-5 mb-3">
                <div class="card">
                    <div class="card-header bg-light font-weight-bold"><i class="fa fa-tint mr-1 text-primary"></i>Record Shift Fluid Balance (<code>hms_fluid_balance</code>)</div>
                    <div class="card-body">
                        <form id="critFluidForm">
                            <div class="mb-2"><label class="small">Patient *</label>
                                <select name="pid" class="form-control form-control-sm" required>
                                    <?php foreach ($patients as $pt): ?><option value="<?= (int)$pt['pid'] ?>" <?= $selectedPid === (int)$pt['pid'] ? 'selected' : '' ?>><?= htmlspecialchars($pt['fname'] . ' ' . $pt['lname']) ?></option><?php endforeach; ?>
                                </select>
                            </div>
                            <div class="form-row">
                                <div class="col-md-4 mb-2"><label class="small">IV In (mL)</label><input type="number" name="iv_intake_ml" class="form-control form-control-sm" value="1000"></div>
                                <div class="col-md-4 mb-2"><label class="small">Blood (mL)</label><input type="number" name="blood_intake_ml" class="form-control form-control-sm" value="0"></div>
                                <div class="col-md-4 mb-2"><label class="small">Enteral (mL)</label><input type="number" name="enteral_intake_ml" class="form-control form-control-sm" value="250"></div>
                            </div>
                            <div class="form-row">
                                <div class="col-md-4 mb-2"><label class="small">Urine Out (mL)</label><input type="number" name="urine_output_ml" class="form-control form-control-sm" value="800"></div>
                                <div class="col-md-4 mb-2"><label class="small">Drains (mL)</label><input type="number" name="drain_output_ml" class="form-control form-control-sm" value="100"></div>
                                <div class="col-md-4 mb-2"><label class="small">Aspirate (mL)</label><input type="number" name="aspirate_output_ml" class="form-control form-control-sm" value="0"></div>
                            </div>
                            <button type="submit" class="btn btn-sm btn-primary btn-block">Calculate &amp; Save Shift Balance</button>
                        </form>
                    </div>
                </div>
            </div>
            <div class="col-md-7 mb-3">
                <h6>Shift-by-Shift Fluid Balance Ledger</h6>
                <table class="table table-sm table-bordered bg-white">
                    <thead class="thead-light"><tr><th>Patient</th><th>Shift Window</th><th>Total In</th><th>Total Out</th><th>Net Balance</th></tr></thead>
                    <tbody>
                    <?php if (empty($fluids)): ?>
                        <tr><td colspan="5" class="text-muted text-center">No fluid balances recorded.</td></tr>
                    <?php else: foreach ($fluids as $fb): ?>
                        <tr>
                            <td><?= htmlspecialchars((string)$fb['patient_name']) ?></td>
                            <td class="small"><?= htmlspecialchars($fb['shift_start'] . ' → ' . $fb['shift_end']) ?></td>
                            <td><?= (int)$fb['total_intake_ml'] ?> mL</td>
                            <td><?= (int)$fb['total_output_ml'] ?> mL</td>
                            <td><strong class="<?= (int)$fb['net_balance_ml'] >= 0 ? 'text-primary' : 'text-danger' ?>"><?= ((int)$fb['net_balance_ml'] >= 0 ? '+' : '') . (int)$fb['net_balance_ml'] ?> mL</strong></td>
                        </tr>
                    <?php endforeach; endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <!-- TAB 4: Severity Scores & Reports -->
    <div class="tab-pane fade" id="crit-tab-score" role="tabpanel">
        <div class="row mb-4">
            <div class="col-md-4 mb-3">
                <div class="card">
                    <div class="card-header bg-light font-weight-bold"><i class="fa fa-calculator mr-1"></i>Record Severity Score (<code>hms_severity_score</code>)</div>
                    <div class="card-body">
                        <form id="critScoreForm">
                            <div class="mb-2"><label class="small">Patient *</label>
                                <select name="pid" class="form-control form-control-sm" required>
                                    <?php foreach ($patients as $pt): ?><option value="<?= (int)$pt['pid'] ?>" <?= $selectedPid === (int)$pt['pid'] ? 'selected' : '' ?>><?= htmlspecialchars($pt['fname'] . ' ' . $pt['lname']) ?></option><?php endforeach; ?>
                                </select>
                            </div>
                            <div class="form-row">
                                <div class="col-md-6 mb-2"><label class="small">Score Type</label><select name="score_type" class="form-control form-control-sm"><option>SOFA</option><option>APACHE_II</option><option>PEWS</option></select></div>
                                <div class="col-md-6 mb-2"><label class="small">Score Value</label><input type="number" name="score_value" class="form-control form-control-sm" value="6"></div>
                            </div>
                            <div class="mb-2"><input type="text" name="notes" class="form-control form-control-sm" placeholder="Clinical notes..."></div>
                            <button type="submit" class="btn btn-sm btn-danger btn-block">Save Severity Score</button>
                        </form>
                    </div>
                </div>
            </div>
            <div class="col-md-8 mb-3">
                <div class="row mb-3">
                    <div class="col-md-4"><div class="p-3 bg-white border rounded"><div class="small text-muted">Total Device Days</div><div class="h4 mb-0"><?= (int)$reports['device_days'] ?></div></div></div>
                    <div class="col-md-4"><div class="p-3 bg-white border rounded"><div class="small text-muted">Flowsheet Rows</div><div class="h4 mb-0 text-primary"><?= (int)$reports['flowsheet_entries'] ?></div></div></div>
                    <div class="col-md-4"><div class="p-3 bg-white border rounded"><div class="small text-muted">Severity Assessments</div><div class="h4 mb-0 text-danger"><?= (int)$reports['severity_scores'] ?></div></div></div>
                </div>
                <table class="table table-sm table-bordered bg-white">
                    <thead class="thead-light"><tr><th>Patient</th><th>Score Type</th><th>Score</th><th>Calculated At</th></tr></thead>
                    <tbody>
                    <?php foreach ($scores as $sc): ?>
                        <tr>
                            <td><?= htmlspecialchars((string)$sc['patient_name']) ?></td>
                            <td><span class="badge badge-dark"><?= htmlspecialchars($sc['score_type']) ?></span></td>
                            <td><strong><?= (int)$sc['score_value'] ?></strong></td>
                            <td class="small"><?= htmlspecialchars($sc['calculated_at']) ?></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>

<script>
(function($) {
    function postCrit(data) {
        $.post('index.php', data, function(res) {
            if (res.success) location.reload();
            else alert(res.error || 'Operation failed');
        }, 'json');
    }

    $('#critFlowForm').on('submit', function(e) {
        e.preventDefault();
        var d = $(this).serializeArray(); d.push({name: 'action', value: 'crit_add_flowsheet'}); postCrit(d);
    });
    $('#critAssignForm').on('submit', function(e) {
        e.preventDefault();
        var d = $(this).serializeArray(); d.push({name: 'action', value: 'crit_assign_device'}); postCrit(d);
    });
    $('.btn-unassign-dev').on('click', function() {
        postCrit({action: 'crit_unassign_device', assignment_id: $(this).data('id')});
    });
    $('#critIngestForm').on('submit', function(e) {
        e.preventDefault();
        var d = $(this).serializeArray(); d.push({name: 'action', value: 'crit_ingest_reading'}); postCrit(d);
    });
    $('.btn-val-reading').on('click', function() {
        postCrit({action: 'crit_validate_reading', reading_id: $(this).data('id')});
    });
    $('#critFluidForm').on('submit', function(e) {
        e.preventDefault();
        var d = $(this).serializeArray(); d.push({name: 'action', value: 'crit_save_fluid'}); postCrit(d);
    });
    $('#critScoreForm').on('submit', function(e) {
        e.preventDefault();
        var d = $(this).serializeArray(); d.push({name: 'action', value: 'crit_save_score'}); postCrit(d);
    });
})(jQuery);
</script>
