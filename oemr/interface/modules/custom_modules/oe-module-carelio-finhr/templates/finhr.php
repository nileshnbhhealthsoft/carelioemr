<ul class="nav nav-tabs mb-4" id="finhrTabs" role="tablist">
    <li class="nav-item"><a class="nav-link active" data-toggle="tab" href="#finhr-tab-cred" role="tab"><i class="fa fa-id-card mr-1"></i>Credentialing &amp; Licence Gate</a></li>
    <li class="nav-item"><a class="nav-link" data-toggle="tab" href="#finhr-tab-roster" role="tab"><i class="fa fa-calendar-check mr-1"></i>Nursing Roster &amp; ADT Staffed Beds</a></li>
    <li class="nav-item"><a class="nav-link" data-toggle="tab" href="#finhr-tab-pay" role="tab"><i class="fa fa-money-check-alt mr-1"></i>Payroll &amp; Time Attendance</a></li>
    <li class="nav-item"><a class="nav-link" data-toggle="tab" href="#finhr-tab-erp" role="tab"><i class="fa fa-exchange-alt mr-1"></i>Carelio ERP Bridge &amp; Reports</a></li>
</ul>

<div class="tab-content">
    <!-- TAB 1: Credentialing & Licence Gate -->
    <div class="tab-pane fade show active" id="finhr-tab-cred" role="tabpanel">
        <div class="row mb-4">
            <div class="col-md-5 mb-3">
                <div class="card h-100">
                    <div class="card-header bg-light font-weight-bold"><i class="fa fa-user-md mr-1"></i>Register / Renew Practitioner Licence (<code>hms_staff_credential</code>)</div>
                    <div class="card-body">
                        <form id="finhrCredForm">
                            <div class="form-row">
                                <div class="col-md-6 mb-2"><label class="small">Staff User *</label>
                                    <select name="user_id" class="form-control form-control-sm" required>
                                        <?php foreach ($users as $u): ?><option value="<?= (int)$u['id'] ?>"><?= htmlspecialchars($u['username'] . ' (' . $u['fname'] . ' ' . $u['lname'] . ')') ?></option><?php endforeach; ?>
                                    </select>
                                </div>
                                <div class="col-md-6 mb-2"><label class="small">Practitioner Type</label>
                                    <select name="practitioner_type" class="form-control form-control-sm"><option>PHYSICIAN</option><option>NURSE</option><option>PHARMACIST</option><option>ALLIED_HEALTH</option></select>
                                </div>
                            </div>
                            <div class="form-row">
                                <div class="col-md-6 mb-2"><label class="small">Registration # *</label><input type="text" name="registration_number" class="form-control form-control-sm" required placeholder="SLU-MD-2026-01"></div>
                                <div class="col-md-6 mb-2"><label class="small">Licence Expiry Date *</label><input type="date" name="licence_expiry_date" class="form-control form-control-sm" required value="<?= date('Y-m-d', strtotime('+180 days')) ?>"></div>
                            </div>
                            <div class="mb-2"><label class="small">Clinical Privileges</label><input type="text" name="clinical_privileges" class="form-control form-control-sm" value="Standard Inpatient &amp; Outpatient Orders"></div>
                            <button type="submit" class="btn btn-sm btn-primary btn-block">Save Credential</button>
                        </form>
                    </div>
                </div>
            </div>

            <div class="col-md-7 mb-3">
                <h6>Staff Licence Expiry &amp; Privilege Register (Health Practitioners Act)</h6>
                <p class="small text-muted">Lapsed or suspended registrations automatically display a blocking alert on Encounter Forms and block clinical ordering/signing.</p>
                <table class="table table-sm table-bordered bg-white">
                    <thead class="thead-light"><tr><th>User</th><th>Reg #</th><th>Type</th><th>Expiry Date</th><th>Status</th><th>Test Gate</th></tr></thead>
                    <tbody>
                    <?php if (empty($credentials)): ?>
                        <tr><td colspan="6" class="text-muted text-center">No staff credentials registered yet.</td></tr>
                    <?php else: foreach ($credentials as $c): ?>
                        <tr>
                            <td><?= htmlspecialchars($c['username']) ?></td>
                            <td><code><?= htmlspecialchars($c['registration_number']) ?></code></td>
                            <td><?= htmlspecialchars($c['practitioner_type']) ?></td>
                            <td class="small"><?= htmlspecialchars($c['licence_expiry_date']) ?></td>
                            <td><span class="badge badge-<?= $c['status'] === 'ACTIVE' ? 'success' : ($c['status'] === 'EXPIRING_SOON' ? 'warning' : 'danger') ?>"><?= htmlspecialchars($c['status']) ?></span></td>
                            <td><button type="button" class="btn btn-xs btn-outline-dark btn-check-lic" data-id="<?= (int)$c['user_id'] ?>">Test Gate</button></td>
                        </tr>
                    <?php endforeach; endif; ?>
                    </tbody>
                </table>
                <div id="licGateResult"></div>
            </div>
        </div>
    </div>

    <!-- TAB 2: Nursing Roster & ADT Staffed Beds -->
    <div class="tab-pane fade" id="finhr-tab-roster" role="tabpanel">
        <div class="row">
            <div class="col-md-5 mb-3">
                <div class="card">
                    <div class="card-header bg-light font-weight-bold"><i class="fa fa-user-nurse mr-1"></i>Assign Shift Roster → Auto-Update ADT Staffed Beds</div>
                    <div class="card-body">
                        <form id="finhrRosterForm">
                            <div class="form-row">
                                <div class="col-md-6 mb-2"><label class="small">Ward *</label>
                                    <select name="ward_location_id" class="form-control form-control-sm">
                                        <?php foreach ($wards as $w): ?><option value="<?= (int)$w['id'] ?>"><?= htmlspecialchars($w['name']) ?></option><?php endforeach; ?>
                                    </select>
                                </div>
                                <div class="col-md-6 mb-2"><label class="small">Shift Date</label><input type="date" name="shift_date" class="form-control form-control-sm" value="<?= date('Y-m-d') ?>"></div>
                            </div>
                            <div class="form-row">
                                <div class="col-md-6 mb-2"><label class="small">Staff Member *</label>
                                    <select name="assigned_staff_id" class="form-control form-control-sm">
                                        <?php foreach ($users as $u): ?><option value="<?= (int)$u['id'] ?>"><?= htmlspecialchars($u['username']) ?></option><?php endforeach; ?>
                                    </select>
                                </div>
                                <div class="col-md-6 mb-2"><label class="small">Shift Period</label><select name="shift_period" class="form-control form-control-sm"><option>MORNING</option><option>EVENING</option><option>NIGHT</option></select></div>
                            </div>
                            <div class="form-row">
                                <div class="col-md-6 mb-2"><label class="small">Role</label><select name="role_in_shift" class="form-control form-control-sm"><option>NURSE_IN_CHARGE</option><option selected>STAFF_NURSE</option><option>HEALTHCARE_ASSISTANT</option></select></div>
                                <div class="col-md-3 mb-2"><label class="small">Hours</label><input type="number" step="0.5" name="hours_worked" class="form-control form-control-sm" value="8.0"></div>
                                <div class="col-md-3 mb-2"><label class="small">Beds/Nurse</label><input type="number" name="beds_per_nurse" class="form-control form-control-sm" value="4"></div>
                            </div>
                            <div class="mb-2"><label class="small">Staffed-Bed Adjustment Reason *</label><input type="text" name="reason" class="form-control form-control-sm" value="Scheduled shift nursing coverage"></div>
                            <button type="submit" class="btn btn-sm btn-success btn-block">Assign Shift &amp; Sync ADT Cap</button>
                        </form>
                    </div>
                </div>
            </div>

            <div class="col-md-7 mb-3">
                <h6>Nursing Shift Roster (<code>hms_roster_shift</code>)</h6>
                <table class="table table-sm table-bordered bg-white">
                    <thead class="thead-light"><tr><th>Date</th><th>Shift</th><th>Ward</th><th>Staff</th><th>Role</th><th>Hours</th></tr></thead>
                    <tbody>
                    <?php if (empty($rosters)): ?>
                        <tr><td colspan="6" class="text-muted text-center">No shift assignments yet.</td></tr>
                    <?php else: foreach ($rosters as $r): ?>
                        <tr>
                            <td class="small"><?= htmlspecialchars($r['shift_date']) ?></td>
                            <td><span class="badge badge-info"><?= htmlspecialchars($r['shift_period']) ?></span></td>
                            <td><?= htmlspecialchars((string)$r['ward_name']) ?></td>
                            <td><?= htmlspecialchars((string)$r['username']) ?></td>
                            <td class="small"><?= htmlspecialchars($r['role_in_shift']) ?></td>
                            <td><?= htmlspecialchars((string)$r['hours_worked']) ?>h</td>
                        </tr>
                    <?php endforeach; endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <!-- TAB 3: Payroll & Time Attendance -->
    <div class="tab-pane fade" id="finhr-tab-pay" role="tabpanel">
        <div class="row">
            <div class="col-md-4 mb-3">
                <div class="card">
                    <div class="card-header bg-light font-weight-bold"><i class="fa fa-calculator mr-1"></i>Run Payroll from Shift Hours (<code>hms_payroll_run</code>)</div>
                    <div class="card-body">
                        <form id="finhrPayrollForm">
                            <div class="mb-2"><label class="small">Period Start</label><input type="date" name="period_start" class="form-control form-control-sm" value="<?= date('Y-m-01') ?>"></div>
                            <div class="mb-2"><label class="small">Period End</label><input type="date" name="period_end" class="form-control form-control-sm" value="<?= date('Y-m-d') ?>"></div>
                            <div class="mb-2"><label class="small">Base Hourly Rate (XCD)</label><input type="number" step="0.5" name="hourly_rate" class="form-control form-control-sm" value="45.00"></div>
                            <button type="submit" class="btn btn-sm btn-primary btn-block">Calculate &amp; Approve Payroll</button>
                        </form>
                    </div>
                </div>
            </div>
            <div class="col-md-8 mb-3">
                <h6>Approved Payroll Runs</h6>
                <table class="table table-sm table-bordered bg-white">
                    <thead class="thead-light"><tr><th>Period</th><th>Staff</th><th>Hours</th><th>Gross (XCD)</th><th>Deductions (12%)</th><th>Net (XCD)</th><th>Status</th></tr></thead>
                    <tbody>
                    <?php if (empty($payrolls)): ?>
                        <tr><td colspan="7" class="text-muted text-center">No payroll runs yet.</td></tr>
                    <?php else: foreach ($payrolls as $p): ?>
                        <tr>
                            <td class="small"><?= htmlspecialchars($p['period_start'] . ' → ' . $p['period_end']) ?></td>
                            <td><?= (int)$p['staff_count'] ?></td>
                            <td><?= htmlspecialchars((string)$p['total_hours']) ?>h</td>
                            <td>XCD <?= number_format((float)$p['gross_amount_xcd'], 2) ?></td>
                            <td>XCD <?= number_format((float)$p['statutory_deductions_xcd'], 2) ?></td>
                            <td><strong>XCD <?= number_format((float)$p['net_amount_xcd'], 2) ?></strong></td>
                            <td><span class="badge badge-success"><?= htmlspecialchars($p['status']) ?></span></td>
                        </tr>
                    <?php endforeach; endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <!-- TAB 4: Carelio ERP Bridge & Reports -->
    <div class="tab-pane fade" id="finhr-tab-erp" role="tabpanel">
        <div class="card mb-4">
            <div class="card-header bg-light font-weight-bold"><i class="fa fa-cloud-upload-alt mr-1 text-primary"></i>Sync HMS Financial &amp; HR Batches to Carelio ERP (<code>hms_erp_export</code>)</div>
            <div class="card-body">
                <button type="button" class="btn btn-sm btn-primary mr-2 btn-erp-sync" data-type="BILLING_CHARGES"><i class="fa fa-file-invoice-dollar mr-1"></i>Sync BILL Charges to ERP</button>
                <button type="button" class="btn btn-sm btn-warning mr-2 btn-erp-sync" data-type="INV_PAYABLES"><i class="fa fa-boxes mr-1"></i>Sync INV Payables to ERP</button>
                <button type="button" class="btn btn-sm btn-success btn-erp-sync" data-type="PAYROLL_LEDGER"><i class="fa fa-money-bill-wave mr-1"></i>Sync Payroll Ledger to ERP</button>
            </div>
        </div>

        <h6>Carelio ERP Export Ledger (Also Pushed to ADMIN <code>hms_interface_queue</code>)</h6>
        <table class="table table-sm table-bordered bg-white">
            <thead class="thead-light"><tr><th>Batch UUID</th><th>Export Type</th><th>Records</th><th>Total (XCD)</th><th>Status</th><th>Exported At</th><th>Payload</th></tr></thead>
            <tbody>
            <?php if (empty($erpExports)): ?>
                <tr><td colspan="7" class="text-muted text-center">No Carelio ERP exports run yet.</td></tr>
            <?php else: foreach ($erpExports as $ex): ?>
                <tr>
                    <td class="small"><code><?= htmlspecialchars($ex['batch_uuid']) ?></code></td>
                    <td><span class="badge badge-dark"><?= htmlspecialchars($ex['export_type']) ?></span></td>
                    <td><?= (int)$ex['record_count'] ?></td>
                    <td><strong>XCD <?= number_format((float)$ex['total_amount_xcd'], 2) ?></strong></td>
                    <td><span class="badge badge-success"><?= htmlspecialchars($ex['status']) ?></span></td>
                    <td class="small"><?= htmlspecialchars($ex['exported_at']) ?></td>
                    <td><a href="index.php?export_erp=<?= (int)$ex['export_id'] ?>" class="btn btn-xs btn-outline-primary">Download JSON</a></td>
                </tr>
            <?php endforeach; endif; ?>
            </tbody>
        </table>
    </div>
</div>

<script>
(function($) {
    function postFinHr(data) {
        $.post('index.php', data, function(res) {
            if (res.success) location.reload();
            else alert(res.error || 'Operation failed');
        }, 'json');
    }

    $('#finhrCredForm').on('submit', function(e) { e.preventDefault(); var d = $(this).serializeArray(); d.push({name:'action', value:'finhr_save_cred'}); postFinHr(d); });
    $('.btn-check-lic').on('click', function() {
        $.post('index.php', {action: 'finhr_check_lic', user_id: $(this).data('id')}, function(res) {
            if (res.success && res.check) {
                var c = res.check;
                var cls = c.valid ? 'alert-success' : 'alert-danger';
                var msg = c.valid ? 'VALID (' + c.status + ') — Orders & Signing Allowed.' : 'BLOCKED (' + c.status + ') — Orders & Signing Blocked!';
                $('#licGateResult').html('<div class="alert ' + cls + ' py-2 mt-2">' + msg + '</div>');
            }
        }, 'json');
    });
    $('#finhrRosterForm').on('submit', function(e) { e.preventDefault(); var d = $(this).serializeArray(); d.push({name:'action', value:'finhr_assign_roster'}); postFinHr(d); });
    $('#finhrPayrollForm').on('submit', function(e) { e.preventDefault(); var d = $(this).serializeArray(); d.push({name:'action', value:'finhr_gen_payroll'}); postFinHr(d); });
    $('.btn-erp-sync').on('click', function() { postFinHr({action: 'finhr_export_erp', export_type: $(this).data('type')}); });
})(jQuery);
</script>
