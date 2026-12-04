<ul class="nav nav-tabs mb-4" id="orTabs" role="tablist">
    <li class="nav-item"><a class="nav-link active" data-toggle="tab" href="#or-tab-list" role="tab"><i class="fa fa-calendar-alt mr-1"></i>Theatre List &amp; Timestamps</a></li>
    <li class="nav-item"><a class="nav-link" data-toggle="tab" href="#or-tab-who" role="tab"><i class="fa fa-clipboard-check mr-1"></i>WHO Checklist &amp; Operative Note</a></li>
    <li class="nav-item"><a class="nav-link" data-toggle="tab" href="#or-tab-anes" role="tab"><i class="fa fa-heartbeat mr-1"></i>Anesthesia, Implants &amp; PACU</a></li>
    <li class="nav-item"><a class="nav-link" data-toggle="tab" href="#or-tab-rpt" role="tab"><i class="fa fa-chart-pie mr-1"></i>OR Reports &amp; M&amp;M</a></li>
</ul>

<div class="tab-content">
    <!-- TAB 1: Theatre List & Case Timestamps -->
    <div class="tab-pane fade show active" id="or-tab-list" role="tabpanel">
        <div class="row mb-4">
            <div class="col-md-4 mb-3">
                <div class="card h-100">
                    <div class="card-header bg-light font-weight-bold"><i class="fa fa-plus mr-1"></i>Create Daily Theatre List (<code>hms_theatre_list</code>)</div>
                    <div class="card-body">
                        <form id="orListForm">
                            <div class="mb-2">
                                <label class="small">Operating Theatre</label>
                                <select name="theatre_info" class="form-control form-control-sm">
                                    <?php foreach ($theatres as $th): ?>
                                        <option value="<?= (int)$th['id'] . '|' . htmlspecialchars($th['name']) ?>"><?= htmlspecialchars($th['name']) ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="mb-2"><label class="small">Date</label><input type="date" name="theatre_date" class="form-control form-control-sm" value="<?= date('Y-m-d') ?>"></div>
                            <button type="submit" class="btn btn-sm btn-outline-danger btn-block">Add Theatre List</button>
                        </form>
                    </div>
                </div>
            </div>

            <div class="col-md-8 mb-3">
                <div class="card h-100">
                    <div class="card-header bg-light font-weight-bold"><i class="fa fa-procedures mr-1 text-danger"></i>Schedule Surgical Case (<code>hms_theatre_case</code>)</div>
                    <div class="card-body">
                        <form id="orCaseForm">
                            <div class="form-row">
                                <div class="col-md-4 mb-2">
                                    <label class="small">Theatre List *</label>
                                    <select name="list_id" class="form-control form-control-sm" required>
                                        <?php foreach ($lists as $l): ?>
                                            <option value="<?= (int)$l['list_id'] ?>"><?= htmlspecialchars($l['theatre_name'] . ' (' . $l['theatre_date'] . ')') ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                                <div class="col-md-4 mb-2">
                                    <label class="small">Patient *</label>
                                    <select name="pid" class="form-control form-control-sm" required>
                                        <option value="">-- Select Patient --</option>
                                        <?php foreach ($patients as $pt): ?>
                                            <option value="<?= (int)$pt['pid'] ?>" <?= $selectedPid === (int)$pt['pid'] ? 'selected' : '' ?>><?= htmlspecialchars($pt['fname'] . ' ' . $pt['lname']) ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                                <div class="col-md-4 mb-2">
                                    <label class="small">Primary Surgeon</label>
                                    <select name="primary_surgeon_id" class="form-control form-control-sm">
                                        <?php foreach ($clinicians as $cl): ?>
                                            <option value="<?= (int)$cl['id'] ?>" <?= (int)$cl['id'] === $userId ? 'selected' : '' ?>><?= htmlspecialchars($cl['username']) ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                            </div>
                            <div class="form-row align-items-end">
                                <div class="col-md-5 mb-2"><label class="small">Planned Procedure (SNOMED CT) *</label><input type="text" name="planned_procedure" class="form-control form-control-sm" required placeholder="e.g., Laparoscopic Appendectomy"></div>
                                <div class="col-md-2 mb-2"><label class="small">SNOMED Code</label><input type="text" name="snomed_code" class="form-control form-control-sm" placeholder="6025007"></div>
                                <div class="col-md-2 mb-2"><label class="small">Priority</label><select name="priority" class="form-control form-control-sm"><option>ELECTIVE</option><option>URGENT</option><option>EMERGENCY</option></select></div>
                                <div class="col-md-3 mb-2">
                                    <div class="form-check mb-1"><input class="form-check-input" type="checkbox" name="is_return_to_theatre" value="1" id="chkRtt"><label class="form-check-label small" for="chkRtt">Unplanned Return</label></div>
                                    <button type="submit" class="btn btn-sm btn-danger btn-block">Book OR Case</button>
                                </div>
                            </div>
                        </form>
                    </div>
                </div>
            </div>
        </div>

        <h6>Live Surgical Slate &amp; Intra-Theatre Timestamps</h6>
        <div class="table-responsive">
            <table class="table table-sm table-bordered bg-white">
                <thead class="thead-light"><tr><th>Case</th><th>Theatre / Date</th><th>Patient</th><th>Procedure</th><th>WHO Phases</th><th>Status</th><th>Timestamp Actions</th></tr></thead>
                <tbody>
                <?php if (empty($cases)): ?>
                    <tr><td colspan="7" class="text-muted text-center">No surgical cases scheduled yet.</td></tr>
                <?php else: foreach ($cases as $c): ?>
                    <tr>
                        <td><strong>#<?= (int)$c['case_id'] ?></strong> <span class="badge badge-secondary"><?= htmlspecialchars($c['priority']) ?></span></td>
                        <td class="small"><?= htmlspecialchars($c['theatre_name'] . ' (' . $c['theatre_date'] . ')') ?></td>
                        <td><?= htmlspecialchars((string)$c['patient_name']) ?></td>
                        <td><?= htmlspecialchars($c['planned_procedure']) ?></td>
                        <td class="small">
                            1: <?= !empty($c['phase_1_signin_completed']) ? '<span class="text-success font-weight-bold">✓</span>' : '✗' ?> |
                            2: <?= !empty($c['phase_2_timeout_completed']) ? '<span class="text-success font-weight-bold">✓</span>' : '✗' ?> |
                            3: <?= !empty($c['phase_3_signout_completed']) ? '<span class="text-success font-weight-bold">✓</span>' : '✗' ?>
                        </td>
                        <td><span class="badge badge-info"><?= htmlspecialchars($c['status']) ?></span></td>
                        <td>
                            <button type="button" class="btn btn-xs btn-outline-primary btn-or-stamp" data-id="<?= (int)$c['case_id'] ?>" data-step="time_patient_in_room" <?= $c['time_patient_in_room'] ? 'disabled' : '' ?>>In Room</button>
                            <button type="button" class="btn btn-xs btn-outline-info btn-or-stamp" data-id="<?= (int)$c['case_id'] ?>" data-step="time_anesthesia_start" <?= $c['time_anesthesia_start'] ? 'disabled' : '' ?>>Anes Start</button>
                            <button type="button" class="btn btn-xs btn-outline-danger btn-or-stamp" data-id="<?= (int)$c['case_id'] ?>" data-step="time_incision" <?= $c['time_incision'] ? 'disabled' : '' ?>>Incision</button>
                            <button type="button" class="btn btn-xs btn-outline-secondary btn-or-stamp" data-id="<?= (int)$c['case_id'] ?>" data-step="time_closure" <?= $c['time_closure'] ? 'disabled' : '' ?>>Closure</button>
                            <button type="button" class="btn btn-xs btn-outline-success btn-or-stamp" data-id="<?= (int)$c['case_id'] ?>" data-step="time_patient_to_pacu" <?= $c['time_patient_to_pacu'] ? 'disabled' : '' ?>>To PACU</button>
                        </td>
                    </tr>
                <?php endforeach; endif; ?>
                </tbody>
            </table>
        </div>
    </div>

    <!-- TAB 2: WHO Checklist & Operative Note -->
    <div class="tab-pane fade" id="or-tab-who" role="tabpanel">
        <div class="row">
            <div class="col-md-6 mb-3">
                <h6>Digital WHO Surgical Safety Checklist (<code>hms_who_checklist</code>)</h6>
                <p class="small text-muted">Incision requires Phases 1 &amp; 2. Operative Note submission is blocked until all 3 phases are certified.</p>
                <table class="table table-sm table-bordered bg-white">
                    <thead class="thead-light"><tr><th>Case</th><th>Patient / Procedure</th><th>Phase 1: Sign-In</th><th>Phase 2: Time-Out</th><th>Phase 3: Sign-Out</th></tr></thead>
                    <tbody>
                    <?php foreach ($cases as $c): ?>
                        <tr>
                            <td>#<?= (int)$c['case_id'] ?></td>
                            <td class="small"><strong><?= htmlspecialchars((string)$c['patient_name']) ?></strong><br><?= htmlspecialchars($c['planned_procedure']) ?></td>
                            <td>
                                <?php if (!empty($c['phase_1_signin_completed'])): ?>
                                    <span class="badge badge-success">Certified</span>
                                <?php else: ?>
                                    <button type="button" class="btn btn-xs btn-primary btn-who-phase" data-id="<?= (int)$c['case_id'] ?>" data-phase="1">Certify Sign-In</button>
                                <?php endif; ?>
                            </td>
                            <td>
                                <?php if (!empty($c['phase_2_timeout_completed'])): ?>
                                    <span class="badge badge-success">Certified</span>
                                <?php else: ?>
                                    <button type="button" class="btn btn-xs btn-warning btn-who-phase" data-id="<?= (int)$c['case_id'] ?>" data-phase="2">Certify Time-Out</button>
                                <?php endif; ?>
                            </td>
                            <td>
                                <?php if (!empty($c['phase_3_signout_completed'])): ?>
                                    <span class="badge badge-success">Certified</span>
                                <?php else: ?>
                                    <button type="button" class="btn btn-xs btn-success btn-who-phase" data-id="<?= (int)$c['case_id'] ?>" data-phase="3">Certify Sign-Out</button>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>

            <div class="col-md-6 mb-3">
                <div class="card">
                    <div class="card-header bg-light font-weight-bold"><i class="fa fa-file-signature mr-1"></i>Operative Note (WHO 3-Phase Gate Enforced)</div>
                    <div class="card-body">
                        <form id="orOpNoteForm">
                            <div class="mb-2">
                                <label class="small">Surgical Case *</label>
                                <select name="case_id" class="form-control form-control-sm" required>
                                    <?php foreach ($cases as $c): ?>
                                        <option value="<?= (int)$c['case_id'] ?>">#<?= (int)$c['case_id'] ?> — <?= htmlspecialchars($c['patient_name'] . ' (' . $c['planned_procedure'] . ')') ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="mb-2">
                                <label class="small">Operative Findings &amp; Procedure Note *</label>
                                <textarea name="operative_note" rows="5" class="form-control form-control-sm" required placeholder="Pre-op diagnosis, findings, procedure performed, specimens, EBL, sponge/instrument count correct..."></textarea>
                            </div>
                            <button type="submit" class="btn btn-sm btn-danger btn-block">Sign &amp; Finalize Operative Note</button>
                        </form>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- TAB 3: Anesthesia, Implants & PACU -->
    <div class="tab-pane fade" id="or-tab-anes" role="tabpanel">
        <div class="row mb-4">
            <div class="col-md-4 mb-3">
                <div class="card h-100">
                    <div class="card-header bg-light font-weight-bold"><i class="fa fa-lungs mr-1"></i>Anesthesia Record (<code>hms_anesthesia_record</code>)</div>
                    <div class="card-body">
                        <form id="orAnesForm">
                            <div class="mb-2"><label class="small">Case *</label>
                                <select name="case_id" class="form-control form-control-sm" required>
                                    <?php foreach ($cases as $c): ?><option value="<?= (int)$c['case_id'] ?>">#<?= (int)$c['case_id'] ?> — <?= htmlspecialchars((string)$c['patient_name']) ?></option><?php endforeach; ?>
                                </select>
                            </div>
                            <div class="form-row">
                                <div class="col-md-4 mb-2"><label class="small">Type</label><select name="anesthesia_type" class="form-control form-control-sm"><option>GENERAL</option><option>SPINAL</option><option>EPIDURAL</option><option>MAC</option><option>LOCAL</option></select></div>
                                <div class="col-md-4 mb-2"><label class="small">Airway</label><select name="airway_type" class="form-control form-control-sm"><option>ETT</option><option>LMA</option><option>MASK</option><option>NONE</option></select></div>
                                <div class="col-md-4 mb-2"><label class="small">ASA</label><select name="asa_grade" class="form-control form-control-sm"><option>I</option><option selected>II</option><option>III</option><option>IV</option><option>V</option></select></div>
                            </div>
                            <div class="form-row">
                                <div class="col-md-6 mb-2"><label class="small">EBL (mL)</label><input type="number" name="estimated_blood_loss_ml" class="form-control form-control-sm" value="50"></div>
                                <div class="col-md-6 mb-2"><label class="small">IV Fluids (mL)</label><input type="number" name="iv_fluids_ml" class="form-control form-control-sm" value="1000"></div>
                            </div>
                            <button type="submit" class="btn btn-sm btn-primary btn-block">Save Anesthesia Record</button>
                        </form>
                    </div>
                </div>
            </div>

            <div class="col-md-4 mb-3">
                <div class="card h-100">
                    <div class="card-header bg-light font-weight-bold"><i class="fa fa-microchip mr-1"></i>Implant &amp; Lot Registry (<code>hms_implant</code>)</div>
                    <div class="card-body">
                        <form id="orImplantForm">
                            <div class="mb-2"><label class="small">Case *</label>
                                <select name="case_id" class="form-control form-control-sm" required>
                                    <?php foreach ($cases as $c): ?><option value="<?= (int)$c['case_id'] ?>">#<?= (int)$c['case_id'] ?> — <?= htmlspecialchars((string)$c['patient_name']) ?></option><?php endforeach; ?>
                                </select>
                            </div>
                            <div class="mb-2"><label class="small">Implant Type *</label><input type="text" name="implant_type" class="form-control form-control-sm" required placeholder="e.g., Orthopedic Hip Stem"></div>
                            <div class="form-row">
                                <div class="col-md-6 mb-2"><label class="small">Manufacturer *</label><input type="text" name="manufacturer" class="form-control form-control-sm" required placeholder="Stryker"></div>
                                <div class="col-md-6 mb-2"><label class="small">Lot / Serial # *</label><input type="text" name="lot_serial_number" class="form-control form-control-sm" required placeholder="LOT-2026-991"></div>
                            </div>
                            <button type="submit" class="btn btn-sm btn-warning btn-block">Link Implant to Patient</button>
                        </form>
                    </div>
                </div>
            </div>

            <div class="col-md-4 mb-3">
                <div class="card h-100">
                    <div class="card-header bg-light font-weight-bold"><i class="fa fa-bed mr-1"></i>PACU Aldrete Score (<code>hms_recovery_score</code>)</div>
                    <div class="card-body">
                        <form id="orPacuForm">
                            <div class="mb-2"><label class="small">Case *</label>
                                <select name="case_id" class="form-control form-control-sm" required>
                                    <?php foreach ($cases as $c): ?><option value="<?= (int)$c['case_id'] ?>">#<?= (int)$c['case_id'] ?> — <?= htmlspecialchars((string)$c['patient_name']) ?></option><?php endforeach; ?>
                                </select>
                            </div>
                            <div class="mb-2"><label class="small">Aldrete Score (0-10) *</label><input type="number" name="aldrete_score" min="0" max="10" class="form-control form-control-sm" value="9"></div>
                            <div class="form-check mb-2"><input class="form-check-input" type="checkbox" name="discharge_criteria_met" value="1" id="chkPacu" checked><label class="form-check-label small" for="chkPacu">Ward Transfer Criteria Met</label></div>
                            <div class="mb-2"><input type="text" name="pacu_notes" class="form-control form-control-sm" placeholder="PACU recovery notes..."></div>
                            <button type="submit" class="btn btn-sm btn-success btn-block">Save PACU Score</button>
                        </form>
                    </div>
                </div>
            </div>
        </div>

        <h6>Implant Recall Lookup &amp; Registry</h6>
        <form method="get" class="form-inline mb-2">
            <input type="text" name="lot" class="form-control form-control-sm mr-2" value="<?= htmlspecialchars($lotSearch) ?>" placeholder="Search Lot / Serial #...">
            <button type="submit" class="btn btn-sm btn-outline-secondary">Search Recall Lot</button>
        </form>
        <table class="table table-sm table-bordered bg-white">
            <thead class="thead-light"><tr><th>Patient</th><th>Case</th><th>Implant Type</th><th>Manufacturer</th><th>Lot / Serial #</th><th>Recorded</th></tr></thead>
            <tbody>
            <?php if (empty($implants)): ?>
                <tr><td colspan="6" class="text-muted text-center">No implants logged.</td></tr>
            <?php else: foreach ($implants as $im): ?>
                <tr>
                    <td><?= htmlspecialchars((string)$im['patient_name']) ?></td>
                    <td class="small">#<?= (int)$im['case_id'] ?> (<?= htmlspecialchars((string)$im['planned_procedure']) ?>)</td>
                    <td><?= htmlspecialchars($im['implant_type']) ?></td>
                    <td><?= htmlspecialchars($im['manufacturer']) ?></td>
                    <td><code><?= htmlspecialchars($im['lot_serial_number']) ?></code></td>
                    <td class="small"><?= htmlspecialchars($im['recorded_at']) ?></td>
                </tr>
            <?php endforeach; endif; ?>
            </tbody>
        </table>
    </div>

    <!-- TAB 4: OR Reports & M&M -->
    <div class="tab-pane fade" id="or-tab-rpt" role="tabpanel">
        <div class="row mb-4">
            <div class="col-md-3"><div class="p-3 bg-white border rounded"><div class="small text-muted">Total Scheduled Cases</div><div class="h4 mb-0"><?= (int)$reports['total_cases'] ?></div></div></div>
            <div class="col-md-3"><div class="p-3 bg-white border rounded"><div class="small text-muted">Completed Cases</div><div class="h4 mb-0 text-success"><?= (int)$reports['completed_cases'] ?></div></div></div>
            <div class="col-md-3"><div class="p-3 bg-white border rounded"><div class="small text-muted">Unplanned Returns to Theatre (M&amp;M)</div><div class="h4 mb-0 text-danger"><?= (int)$reports['returns_to_theatre'] ?></div></div></div>
            <div class="col-md-3"><div class="p-3 bg-white border rounded"><div class="small text-muted">Implants Tracked</div><div class="h4 mb-0 text-primary"><?= (int)$reports['implants_logged'] ?></div></div></div>
        </div>
        <h6>Recent PACU Recovery Scores</h6>
        <table class="table table-sm table-bordered bg-white">
            <thead class="thead-light"><tr><th>Patient</th><th>Procedure</th><th>Aldrete Score</th><th>Ward Ready</th><th>Scored At</th></tr></thead>
            <tbody>
            <?php foreach ($pacuScores as $ps): ?>
                <tr>
                    <td><?= htmlspecialchars((string)$ps['patient_name']) ?></td>
                    <td><?= htmlspecialchars((string)$ps['planned_procedure']) ?></td>
                    <td><strong><?= (int)$ps['aldrete_score'] ?> / 10</strong></td>
                    <td><?= (int)$ps['discharge_criteria_met'] === 1 ? '<span class="badge badge-success">Ready</span>' : '<span class="badge badge-warning">Hold in PACU</span>' ?></td>
                    <td class="small"><?= htmlspecialchars($ps['scored_at']) ?></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>

<script>
(function($) {
    function postOr(data) {
        $.post('index.php', data, function(res) {
            if (res.success) location.reload();
            else alert(res.error || 'Operation failed');
        }, 'json');
    }

    $('#orListForm').on('submit', function(e) {
        e.preventDefault();
        var d = $(this).serializeArray(); d.push({name: 'action', value: 'or_create_list'}); postOr(d);
    });
    $('#orCaseForm').on('submit', function(e) {
        e.preventDefault();
        var d = $(this).serializeArray(); d.push({name: 'action', value: 'or_schedule_case'}); postOr(d);
    });
    $('.btn-or-stamp').on('click', function() {
        postOr({action: 'or_stamp_time', case_id: $(this).data('id'), step: $(this).data('step')});
    });
    $('.btn-who-phase').on('click', function() {
        postOr({action: 'or_who_phase', case_id: $(this).data('id'), phase: $(this).data('phase')});
    });
    $('#orOpNoteForm').on('submit', function(e) {
        e.preventDefault();
        var d = $(this).serializeArray(); d.push({name: 'action', value: 'or_save_op_note'}); postOr(d);
    });
    $('#orAnesForm').on('submit', function(e) {
        e.preventDefault();
        var d = $(this).serializeArray(); d.push({name: 'action', value: 'or_save_anesthesia'}); postOr(d);
    });
    $('#orImplantForm').on('submit', function(e) {
        e.preventDefault();
        var d = $(this).serializeArray(); d.push({name: 'action', value: 'or_add_implant'}); postOr(d);
    });
    $('#orPacuForm').on('submit', function(e) {
        e.preventDefault();
        var d = $(this).serializeArray(); d.push({name: 'action', value: 'or_save_pacu'}); postOr(d);
    });
})(jQuery);
</script>
