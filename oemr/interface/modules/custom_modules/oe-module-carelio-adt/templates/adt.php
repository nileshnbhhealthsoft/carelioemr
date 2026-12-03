<ul class="nav nav-tabs mb-4 no-print" id="adtTabs" role="tablist">
    <li class="nav-item"><a class="nav-link active" data-toggle="tab" href="#adt-tab-board" role="tab"><i class="fa fa-th-large mr-1"></i>Visual Ward Bed Board</a></li>
    <li class="nav-item"><a class="nav-link" data-toggle="tab" href="#adt-tab-ed" role="tab"><i class="fa fa-ambulance mr-1"></i>ED Boarding &amp; Admission Queue</a></li>
    <li class="nav-item"><a class="nav-link" data-toggle="tab" href="#adt-tab-ops" role="tab"><i class="fa fa-broom mr-1"></i>Housekeeping, Isolation &amp; Staffing</a></li>
    <li class="nav-item"><a class="nav-link" data-toggle="tab" href="#adt-tab-huddle" role="tab"><i class="fa fa-clipboard-list mr-1"></i>Daily Huddle &amp; Movement Ledger</a></li>
</ul>

<div class="tab-content">
    <!-- TAB 1: Visual Ward Bed Board -->
    <div class="tab-pane fade show active" id="adt-tab-board" role="tabpanel">
        <div class="row mb-4 no-print">
            <div class="col-md-7 mb-2">
                <div class="card">
                    <div class="card-header bg-light font-weight-bold"><i class="fa fa-user-plus mr-1 text-primary"></i>Admit Patient to Bed (Atomic Occupancy Lock)</div>
                    <div class="card-body">
                        <form id="adtAdmitForm" class="form-row align-items-end">
                            <div class="col-md-4 mb-2">
                                <label class="small">Patient *</label>
                                <select name="pid" class="form-control form-control-sm" required>
                                    <option value="">-- Select Patient --</option>
                                    <?php foreach ($patients as $pt): ?>
                                        <option value="<?= (int)$pt['pid'] ?>" <?= $selectedPid === (int)$pt['pid'] ? 'selected' : '' ?>>
                                            <?= htmlspecialchars($pt['fname'] . ' ' . $pt['lname'] . ' (' . ($pt['pubpid'] ?: $pt['pid']) . ')') ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="col-md-4 mb-2">
                                <label class="small">Target Bed *</label>
                                <select name="bed_id" class="form-control form-control-sm" required>
                                    <option value="">-- Select Bed --</option>
                                    <?php foreach ($beds as $b): ?>
                                        <option value="<?= (int)$b['bed_id'] ?>">
                                            <?= htmlspecialchars(($b['ward_name'] ?? 'Ward') . ' - ' . $b['bed_label'] . ' [' . $b['current_status'] . ']') ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="col-md-4 mb-2">
                                <label class="small">Admitting Reason</label>
                                <input type="text" name="reason" class="form-control form-control-sm" value="Inpatient Admission">
                            </div>
                            <div class="col-md-8 mb-2">
                                <input type="text" name="override_reason" class="form-control form-control-sm" placeholder="Optional Placement Override Reason (if Isolation/Cap/Gender rule triggered)">
                            </div>
                            <div class="col-md-4 mb-2">
                                <button type="submit" class="btn btn-sm btn-primary btn-block">Admit &amp; Lock Bed</button>
                            </div>
                        </form>
                    </div>
                </div>
            </div>
            <div class="col-md-5 mb-2">
                <div class="card">
                    <div class="card-header bg-light font-weight-bold"><i class="fa fa-bookmark mr-1 text-purple"></i>Reserve Bed (2-Hour Hold)</div>
                    <div class="card-body">
                        <form id="adtReserveForm" class="form-row align-items-end">
                            <div class="col-md-5 mb-2">
                                <label class="small">Patient *</label>
                                <select name="pid" class="form-control form-control-sm" required>
                                    <option value="">-- Patient --</option>
                                    <?php foreach ($patients as $pt): ?>
                                        <option value="<?= (int)$pt['pid'] ?>"><?= htmlspecialchars($pt['fname'] . ' ' . $pt['lname']) ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="col-md-4 mb-2">
                                <label class="small">Ready Bed *</label>
                                <select name="bed_id" class="form-control form-control-sm" required>
                                    <?php foreach ($beds as $b): if ($b['current_status'] === 'READY'): ?>
                                        <option value="<?= (int)$b['bed_id'] ?>"><?= htmlspecialchars(($b['ward_name'] ?? '') . ' - ' . $b['bed_label']) ?></option>
                                    <?php endif; endforeach; ?>
                                </select>
                            </div>
                            <div class="col-md-3 mb-2">
                                <button type="submit" class="btn btn-sm btn-outline-primary btn-block">Reserve</button>
                            </div>
                        </form>
                    </div>
                </div>
            </div>
        </div>

        <?php
        $grouped = [];
        foreach ($beds as $b) {
            $w = $b['ward_name'] ?: 'Unassigned Ward';
            $grouped[$w][] = $b;
        }
        if (empty($grouped)): ?>
            <div class="alert alert-info">No beds found in <code>hms_location</code>. Add beds in <strong>CORE → Location Hierarchy</strong> to populate the Ward Bed Board.</div>
        <?php else: foreach ($grouped as $wardName => $wardBeds): ?>
            <h6 class="font-weight-bold text-dark border-bottom pb-1 mb-2"><i class="fa fa-hospital mr-1"></i><?= htmlspecialchars($wardName) ?> (<?= count($wardBeds) ?> beds)</h6>
            <div class="row mb-4">
                <?php foreach ($wardBeds as $b): ?>
                    <div class="col-md-3 mb-3">
                        <div class="bed-tile bed-<?= htmlspecialchars($b['current_status']) ?>">
                            <div class="d-flex justify-content-between align-items-center mb-1">
                                <strong>#<?= (int)$b['bed_id'] ?> — <?= htmlspecialchars($b['bed_label']) ?></strong>
                                <span class="badge badge-dark"><?= htmlspecialchars($b['current_status']) ?></span>
                            </div>
                            <div class="small text-muted mb-1"><?= htmlspecialchars(($b['room_name'] ?? 'Room') . ' | ' . ($b['room_accommodation'] ?: $b['accommodation_type'] ?: 'STANDARD')) ?></div>
                            <?php if ($b['current_status'] === 'OCCUPIED'): ?>
                                <div class="font-weight-bold text-primary"><?= htmlspecialchars((string)$b['occ_name']) ?></div>
                                <div class="small text-muted">MRN: <?= htmlspecialchars((string)($b['occ_mrn'] ?: $b['occ_pid'])) ?> | Enc #<?= (int)$b['occ_encounter'] ?></div>
                                <?php if (!empty($b['isolation'])): ?>
                                    <span class="badge badge-danger mt-1"><i class="fa fa-biohazard mr-1"></i><?= htmlspecialchars($b['isolation']['precaution_type']) ?> ISOLATION</span>
                                <?php endif; ?>
                                <div class="mt-2 no-print">
                                    <button type="button" class="btn btn-xs btn-outline-primary btn-adt-transfer" data-mv="<?= (int)$b['movement_id'] ?>" data-patient="<?= htmlspecialchars((string)$b['occ_name']) ?>">Transfer</button>
                                    <button type="button" class="btn btn-xs btn-outline-secondary btn-adt-temp" data-mv="<?= (int)$b['movement_id'] ?>">OR/Dialysis</button>
                                    <button type="button" class="btn btn-xs btn-outline-danger btn-adt-discharge" data-mv="<?= (int)$b['movement_id'] ?>" data-patient="<?= htmlspecialchars((string)$b['occ_name']) ?>">Discharge</button>
                                </div>
                            <?php elseif ($b['current_status'] === 'RESERVED'): ?>
                                <div class="small">Reserved for: <strong><?= htmlspecialchars((string)$b['res_name']) ?></strong></div>
                                <div class="small text-muted">Expires: <?= htmlspecialchars((string)$b['res_expires']) ?></div>
                                <button type="button" class="btn btn-xs btn-outline-danger mt-1 btn-cancel-res no-print" data-id="<?= (int)$b['reservation_id'] ?>">Cancel Hold</button>
                            <?php elseif (!empty($b['blocks'])): ?>
                                <?php foreach ($b['blocks'] as $blk): ?>
                                    <div class="small text-danger font-weight-bold">Block: <?= htmlspecialchars($blk['blocking_reason']) ?></div>
                                <?php endforeach; ?>
                            <?php else: ?>
                                <div class="small text-success">Available for placement</div>
                            <?php endif; ?>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php endforeach; endif; ?>
    </div>

    <!-- TAB 2: ED Boarding & Admission Queue -->
    <div class="tab-pane fade" id="adt-tab-ed" role="tabpanel">
        <div class="row mb-4">
            <div class="col-md-4 mb-3">
                <div class="card">
                    <div class="card-header bg-light font-weight-bold"><i class="fa fa-plus-circle mr-1"></i>New Admission Request / ED Boarding</div>
                    <div class="card-body">
                        <form id="adtRequestForm">
                            <div class="mb-2">
                                <label class="small">Patient *</label>
                                <select name="pid" class="form-control form-control-sm" required>
                                    <option value="">-- Select Patient --</option>
                                    <?php foreach ($patients as $pt): ?>
                                        <option value="<?= (int)$pt['pid'] ?>"><?= htmlspecialchars($pt['fname'] . ' ' . $pt['lname']) ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="form-row">
                                <div class="col-md-6 mb-2"><label class="small">Care Level</label>
                                    <select name="requested_care_level" class="form-control form-control-sm"><option>ACUTE</option><option>STEPDOWN</option><option>ICU</option><option>ISOLATION</option></select>
                                </div>
                                <div class="col-md-6 mb-2"><label class="small">Priority</label>
                                    <select name="acuity_priority" class="form-control form-control-sm"><option>EMERGENCY</option><option selected>URGENT</option><option>ROUTINE</option></select>
                                </div>
                            </div>
                            <div class="mb-2"><label class="small">Target Specialty</label><input type="text" name="target_specialty" class="form-control form-control-sm" value="General Medicine"></div>
                            <div class="form-check mb-2">
                                <input class="form-check-input" type="checkbox" name="start_ed_boarding" value="1" id="chkEdBoard" checked>
                                <label class="form-check-label small font-weight-bold" for="chkEdBoard">Start ED Hallway Boarding Clock</label>
                            </div>
                            <button type="submit" class="btn btn-sm btn-primary btn-block">Submit Admission Request</button>
                        </form>
                    </div>
                </div>
            </div>
            <div class="col-md-8 mb-3">
                <h6>Pending Admission Requests (<code>hms_admission_request</code>)</h6>
                <table class="table table-sm table-bordered bg-white mb-4">
                    <thead class="thead-light"><tr><th>Patient</th><th>Care Level</th><th>Priority</th><th>Specialty</th><th>Requested At</th></tr></thead>
                    <tbody>
                    <?php if (empty($requests)): ?>
                        <tr><td colspan="5" class="text-muted text-center">No pending admission requests.</td></tr>
                    <?php else: foreach ($requests as $rq): ?>
                        <tr>
                            <td><?= htmlspecialchars((string)$rq['patient_name']) ?></td>
                            <td><span class="badge badge-info"><?= htmlspecialchars($rq['requested_care_level']) ?></span></td>
                            <td><span class="badge badge-danger"><?= htmlspecialchars($rq['acuity_priority']) ?></span></td>
                            <td><?= htmlspecialchars((string)$rq['target_specialty']) ?></td>
                            <td class="small"><?= htmlspecialchars($rq['request_time']) ?></td>
                        </tr>
                    <?php endforeach; endif; ?>
                    </tbody>
                </table>

                <h6>Active ED Boarding Clocks (<code>hms_boarding_clock</code>)</h6>
                <table class="table table-sm table-bordered bg-white">
                    <thead class="thead-light"><tr><th>Patient</th><th>Encounter</th><th>Decision Time</th><th>Minutes Boarded</th><th>Escalation</th></tr></thead>
                    <tbody>
                    <?php if (empty($boarders)): ?>
                        <tr><td colspan="5" class="text-muted text-center">No patients currently boarding in ED.</td></tr>
                    <?php else: foreach ($boarders as $bc): ?>
                        <tr>
                            <td><?= htmlspecialchars((string)$bc['patient_name']) ?></td>
                            <td>#<?= (int)$bc['encounter_id'] ?></td>
                            <td class="small"><?= htmlspecialchars($bc['ed_admission_decision_time']) ?></td>
                            <td><strong><?= (int)$bc['total_minutes_boarded'] ?> min</strong></td>
                            <td><span class="badge badge-<?= $bc['escalation_level'] === 'NORMAL' ? 'success' : 'danger' ?>"><?= htmlspecialchars($bc['escalation_level']) ?></span></td>
                        </tr>
                    <?php endforeach; endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <!-- TAB 3: Housekeeping, Isolation & Staffing -->
    <div class="tab-pane fade" id="adt-tab-ops" role="tabpanel">
        <div class="row mb-4">
            <div class="col-md-6 mb-3">
                <div class="card">
                    <div class="card-header bg-light font-weight-bold"><i class="fa fa-broom mr-1"></i>Housekeeping Cleaning Queue (<code>hms_task</code>)</div>
                    <div class="card-body p-2">
                        <table class="table table-sm table-bordered mb-0">
                            <thead class="thead-light"><tr><th>Bed</th><th>Task</th><th>Status</th><th>Action</th></tr></thead>
                            <tbody>
                            <?php if (empty($tasks)): ?>
                                <tr><td colspan="4" class="text-muted text-center">No pending cleaning tasks.</td></tr>
                            <?php else: foreach ($tasks as $t): ?>
                                <tr>
                                    <td><?= htmlspecialchars(($t['ward_name'] ?? '') . ' ' . $t['bed_label']) ?></td>
                                    <td class="small"><?= htmlspecialchars($t['task_type']) ?></td>
                                    <td><span class="badge badge-warning"><?= htmlspecialchars($t['status']) ?></span></td>
                                    <td>
                                        <button type="button" class="btn btn-xs btn-success btn-advance-task" data-id="<?= (int)$t['task_id'] ?>" data-next="INSPECTED">Mark Inspected</button>
                                    </td>
                                </tr>
                            <?php endforeach; endif; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>

            <div class="col-md-6 mb-3">
                <div class="card">
                    <div class="card-header bg-light font-weight-bold"><i class="fa fa-ban mr-1 text-danger"></i>Independent Bed Block (Maintenance / Infection / Staffing)</div>
                    <div class="card-body">
                        <form id="adtBlockForm" class="form-row align-items-end">
                            <div class="col-md-4 mb-2"><label class="small">Bed</label>
                                <select name="bed_id" class="form-control form-control-sm">
                                    <?php foreach ($beds as $b): ?>
                                        <option value="<?= (int)$b['bed_id'] ?>"><?= htmlspecialchars(($b['ward_name'] ?? '') . ' - ' . $b['bed_label']) ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="col-md-4 mb-2"><label class="small">Reason</label>
                                <select name="blocking_reason" class="form-control form-control-sm">
                                    <option value="MAINTENANCE">MAINTENANCE</option>
                                    <option value="INFECTION_CONTROL">INFECTION_CONTROL</option>
                                    <option value="STAFF_SHORTAGE">STAFF_SHORTAGE</option>
                                </select>
                            </div>
                            <div class="col-md-4 mb-2"><button type="submit" class="btn btn-sm btn-danger btn-block">Add Block</button></div>
                        </form>
                        <div class="small text-muted">Active blocks remain even after Housekeeping finishes cleaning.</div>
                        <?php foreach ($beds as $b): foreach ($b['blocks'] as $blk): ?>
                            <div class="d-flex justify-content-between align-items-center border-top pt-1 mt-1 small">
                                <span><strong><?= htmlspecialchars($b['bed_label']) ?></strong>: <?= htmlspecialchars($blk['blocking_reason']) ?></span>
                                <button type="button" class="btn btn-xs btn-outline-success btn-release-block" data-id="<?= (int)$blk['state_id'] ?>">Release</button>
                            </div>
                        <?php endforeach; endforeach; ?>
                    </div>
                </div>
            </div>
        </div>

        <div class="row">
            <div class="col-md-6 mb-3">
                <div class="card">
                    <div class="card-header bg-light font-weight-bold"><i class="fa fa-biohazard mr-1 text-danger"></i>Infection Isolation Flags (<code>hms_isolation_flag</code>)</div>
                    <div class="card-body">
                        <form id="adtIsoForm" class="form-row align-items-end mb-2">
                            <div class="col-md-4 mb-2"><label class="small">Patient</label>
                                <select name="pid" class="form-control form-control-sm">
                                    <?php foreach ($patients as $pt): ?>
                                        <option value="<?= (int)$pt['pid'] ?>"><?= htmlspecialchars($pt['fname'] . ' ' . $pt['lname']) ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="col-md-4 mb-2"><label class="small">Precaution</label>
                                <select name="precaution_type" class="form-control form-control-sm"><option>CONTACT</option><option>DROPLET</option><option>AIRBORNE</option><option>PROTECTIVE_REVERSE</option></select>
                            </div>
                            <div class="col-md-4 mb-2"><button type="submit" class="btn btn-sm btn-warning btn-block">Flag Isolation</button></div>
                        </form>
                        <?php foreach ($isolations as $iso): ?>
                            <div class="d-flex justify-content-between align-items-center border-top pt-1 mt-1 small">
                                <span><strong><?= htmlspecialchars((string)$iso['patient_name']) ?></strong> — <span class="badge badge-danger"><?= htmlspecialchars($iso['precaution_type']) ?></span></span>
                                <button type="button" class="btn btn-xs btn-outline-secondary btn-resolve-iso" data-id="<?= (int)$iso['isolation_id'] ?>">Resolve</button>
                            </div>
                        <?php endforeach; ?>
                    </div>
                </div>
            </div>

            <div class="col-md-6 mb-3">
                <div class="card">
                    <div class="card-header bg-light font-weight-bold"><i class="fa fa-user-nurse mr-1"></i>Staffed Bed Capacity Cap (<code>hms_staffed_bed</code>)</div>
                    <div class="card-body">
                        <form id="adtStaffForm" class="form-row align-items-end mb-2">
                            <div class="col-md-4 mb-2"><label class="small">Ward</label>
                                <select name="ward_location_id" class="form-control form-control-sm">
                                    <?php foreach ($wards as $w): ?>
                                        <option value="<?= (int)$w['id'] ?>"><?= htmlspecialchars($w['name']) ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="col-md-2 mb-2"><label class="small">Shift</label><select name="shift_type" class="form-control form-control-sm"><option>DAY</option><option>NIGHT</option></select></div>
                            <div class="col-md-2 mb-2"><label class="small">Nurses</label><input type="number" name="rostered_nurses" class="form-control form-control-sm" value="2"></div>
                            <div class="col-md-2 mb-2"><label class="small">Max Beds</label><input type="number" name="max_staffed_beds" class="form-control form-control-sm" value="10"></div>
                            <div class="col-md-2 mb-2"><button type="submit" class="btn btn-sm btn-primary btn-block">Save</button></div>
                        </form>
                        <?php foreach ($staffedCaps as $sc): ?>
                            <div class="small border-top pt-1"><strong><?= htmlspecialchars($sc['ward_name']) ?></strong> (<?= htmlspecialchars($sc['shift_type']) ?>): <?= (int)$sc['rostered_nurses'] ?> nurses → Max <strong><?= (int)$sc['max_staffed_beds'] ?></strong> staffed beds</div>
                        <?php endforeach; ?>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- TAB 4: Daily Huddle & Movement Ledger -->
    <div class="tab-pane fade" id="adt-tab-huddle" role="tabpanel">
        <div class="d-flex justify-content-between align-items-center mb-3 no-print">
            <h5 class="mb-0">Daily Bed Huddle &amp; Downtime Bed Board</h5>
            <button type="button" class="btn btn-sm btn-outline-dark" onclick="window.print()"><i class="fa fa-print mr-1"></i>Print Downtime Bed Board</button>
        </div>
        <div class="table-responsive mb-4">
            <table class="table table-sm table-bordered bg-white">
                <thead class="thead-light"><tr><th>Ward</th><th>Bed</th><th>Status</th><th>Occupant</th><th>MRN / Enc</th><th>Isolation</th><th>Downtime Notes (Paper Reconciliation)</th></tr></thead>
                <tbody>
                <?php foreach ($beds as $b): ?>
                    <tr>
                        <td><?= htmlspecialchars((string)($b['ward_name'] ?? 'Ward')) ?></td>
                        <td><strong><?= htmlspecialchars($b['bed_label']) ?></strong></td>
                        <td><?= htmlspecialchars($b['current_status']) ?></td>
                        <td><?= htmlspecialchars((string)($b['occ_name'] ?? '—')) ?></td>
                        <td><?= $b['occ_encounter'] ? htmlspecialchars(($b['occ_mrn'] ?: $b['occ_pid']) . ' / #' . $b['occ_encounter']) : '—' ?></td>
                        <td><?= !empty($b['isolation']) ? htmlspecialchars($b['isolation']['precaution_type']) : 'None' ?></td>
                        <td style="min-width:160px;"></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>

        <h6 class="no-print">Legal Movement Ledger (<code>hms_movement_event</code>)</h6>
        <div class="table-responsive no-print">
            <table class="table table-sm table-bordered bg-white">
                <thead class="thead-light"><tr><th>Time</th><th>Type</th><th>Patient</th><th>From Bed</th><th>To Bed</th><th>Reason</th><th>Active</th></tr></thead>
                <tbody>
                <?php if (empty($movements)): ?>
                    <tr><td colspan="7" class="text-muted text-center">No movements recorded yet.</td></tr>
                <?php else: foreach ($movements as $mv): ?>
                    <tr>
                        <td class="small"><?= htmlspecialchars($mv['effective_time']) ?></td>
                        <td><span class="badge badge-info"><?= htmlspecialchars($mv['movement_type']) ?></span></td>
                        <td><?= htmlspecialchars((string)$mv['patient_name']) ?></td>
                        <td><?= htmlspecialchars((string)($mv['source_bed'] ?? '—')) ?></td>
                        <td><?= htmlspecialchars((string)($mv['target_bed'] ?? '—')) ?></td>
                        <td class="small"><?= htmlspecialchars((string)$mv['transfer_reason']) ?></td>
                        <td><?= (int)$mv['is_active_occupancy'] === 1 ? '<span class="badge badge-success">Yes</span>' : 'No' ?></td>
                    </tr>
                <?php endforeach; endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<script>
(function($) {
    function postAdt(data) {
        $.post('index.php', data, function(res) {
            if (res.success) location.reload();
            else alert(res.error || 'Operation failed');
        }, 'json');
    }

    $('#adtAdmitForm').on('submit', function(e) {
        e.preventDefault();
        var d = $(this).serializeArray();
        d.push({name: 'action', value: 'adt_admit'});
        postAdt(d);
    });

    $('#adtReserveForm').on('submit', function(e) {
        e.preventDefault();
        var d = $(this).serializeArray();
        d.push({name: 'action', value: 'adt_reserve'});
        postAdt(d);
    });

    $('.btn-cancel-res').on('click', function() {
        postAdt({action: 'adt_cancel_res', reservation_id: $(this).data('id')});
    });

    $('.btn-adt-transfer').on('click', function() {
        var mvId = $(this).data('mv');
        var targetBed = prompt('Enter Target Bed ID to transfer ' + $(this).data('patient') + ' to:');
        if (!targetBed) return;
        var reason = prompt('Transfer reason:', 'Level of care / Ward transfer') || 'Ward Transfer';
        postAdt({action: 'adt_transfer', movement_id: mvId, target_bed_id: targetBed, reason: reason});
    });

    $('.btn-adt-temp').on('click', function() {
        var mvId = $(this).data('mv');
        var dest = prompt('Temporary Absence Destination (bed stays reserved):', 'Operating Theatre');
        if (!dest) return;
        postAdt({action: 'adt_temp_absence', movement_id: mvId, destination: dest});
    });

    $('.btn-adt-discharge').on('click', function() {
        var mvId = $(this).data('mv');
        var disp = prompt('Discharge disposition for ' + $(this).data('patient') + ' (e.g. home, transfer, expired):', 'home');
        if (!disp) return;
        postAdt({action: 'adt_discharge', movement_id: mvId, disposition: disp, is_deceased: disp.toLowerCase() === 'expired' ? 1 : 0});
    });

    $('#adtRequestForm').on('submit', function(e) {
        e.preventDefault();
        var d = $(this).serializeArray();
        d.push({name: 'action', value: 'adt_add_request'});
        postAdt(d);
    });

    $('#adtBlockForm').on('submit', function(e) {
        e.preventDefault();
        var d = $(this).serializeArray();
        d.push({name: 'action', value: 'adt_add_block'});
        postAdt(d);
    });

    $('.btn-release-block').on('click', function() {
        postAdt({action: 'adt_release_block', state_id: $(this).data('id')});
    });

    $('.btn-advance-task').on('click', function() {
        postAdt({action: 'adt_advance_task', task_id: $(this).data('id'), next_status: $(this).data('next')});
    });

    $('#adtIsoForm').on('submit', function(e) {
        e.preventDefault();
        var d = $(this).serializeArray();
        d.push({name: 'action', value: 'adt_add_isolation'});
        postAdt(d);
    });

    $('.btn-resolve-iso').on('click', function() {
        postAdt({action: 'adt_resolve_isolation', isolation_id: $(this).data('id')});
    });

    $('#adtStaffForm').on('submit', function(e) {
        e.preventDefault();
        var d = $(this).serializeArray();
        d.push({name: 'action', value: 'adt_save_staffed_cap'});
        postAdt(d);
    });
})(jQuery);
</script>
