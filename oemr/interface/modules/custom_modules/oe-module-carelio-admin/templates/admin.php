<?php
/**
 * Carelio Hospital EHR - Module 9: ADMIN (Security, Audit & Integration Engine)
 */

use OpenEMR\Modules\CarelioAdmin\Services\AdminService;
use OpenEMR\Modules\CarelioCore\Services\PrivacySensitivityService;

$bgEvents = PrivacySensitivityService::getBreakGlassEvents(null);
$restricted = PrivacySensitivityService::getRestrictedRecords();
$queue = AdminService::getInterfaceQueue(40);
$patients = AdminService::getPatientsList();
$secStatus = AdminService::getSecurityStatus();
$reports = AdminService::getAdminReports();

$auditUser = trim($_GET['audit_user'] ?? '');
$auditPid = trim($_GET['audit_pid'] ?? '');
$auditEvent = trim($_GET['audit_event'] ?? '');
$auditLogs = AdminService::searchAuditLogs($auditUser, $auditPid, $auditEvent, 50);

$pendingBg = count(array_filter($bgEvents, fn($e) => ($e['review_status'] ?? '') === 'pending_review'));
$overdueBg = count(array_filter($bgEvents, fn($e) => !empty($e['is_overdue'])));
$failedIq = count(array_filter($queue, fn($q) => ($q['status'] ?? '') === 'FAILED'));
$freshMsgUuid = AdminService::generateUuidV4();
?>

<div class="row mb-3">
    <div class="col-md-3">
        <div class="card shadow-sm p-3 bg-white">
            <h6 class="text-muted text-uppercase mb-1" style="font-size: 11px;">Break-Glass Queue</h6>
            <h3 class="mb-0 font-weight-bold text-danger"><?php echo $pendingBg; ?> <small class="text-muted" style="font-size: 13px;">(<?php echo $overdueBg; ?> overdue)</small></h3>
            <small class="text-muted">24-hour Privacy Officer SLA</small>
        </div>
    </div>
    <div class="col-md-3">
        <div class="card shadow-sm p-3 bg-white">
            <h6 class="text-muted text-uppercase mb-1" style="font-size: 11px;">Restricted Records</h6>
            <h3 class="mb-0 font-weight-bold text-warning"><?php echo count($restricted); ?></h3>
            <small class="text-muted">5-Tier sensitivity flags</small>
        </div>
    </div>
    <div class="col-md-3">
        <div class="card shadow-sm p-3 bg-white">
            <h6 class="text-muted text-uppercase mb-1" style="font-size: 11px;">Interface Queue</h6>
            <h3 class="mb-0 font-weight-bold text-primary"><?php echo count($queue); ?> <small class="text-danger" style="font-size: 13px;">(<?php echo $failedIq; ?> failed)</small></h3>
            <small class="text-muted">HL7 v2 &amp; FHIR R4 buffer</small>
        </div>
    </div>
    <div class="col-md-3">
        <div class="card shadow-sm p-3 bg-white">
            <h6 class="text-muted text-uppercase mb-1" style="font-size: 11px;">MFA Registrations</h6>
            <h3 class="mb-0 font-weight-bold text-success"><?php echo count($secStatus['mfa']); ?></h3>
            <small class="text-muted">Active MFA enrollments</small>
        </div>
    </div>
</div>

<div id="adminAlertBox" class="alert d-none mb-3" role="alert"></div>

<ul class="nav nav-tabs mb-3" id="adminTabs" role="tablist">
    <li class="nav-item"><a class="nav-link active" data-toggle="tab" href="#admin-breakglass" role="tab"><i class="fa fa-exclamation-triangle mr-1"></i> Break-Glass &amp; Sensitivity (<?php echo $pendingBg; ?>)</a></li>
    <li class="nav-item"><a class="nav-link" data-toggle="tab" href="#admin-interface" role="tab"><i class="fa fa-exchange mr-1"></i> Interface Queue (<?php echo count($queue); ?>)</a></li>
    <li class="nav-item"><a class="nav-link" data-toggle="tab" href="#admin-audit" role="tab"><i class="fa fa-search mr-1"></i> Audit Log Search</a></li>
    <li class="nav-item"><a class="nav-link" data-toggle="tab" href="#admin-security" role="tab"><i class="fa fa-lock mr-1"></i> Security, MFA &amp; Roles</a></li>
    <li class="nav-item"><a class="nav-link" data-toggle="tab" href="#admin-reports" role="tab"><i class="fa fa-bar-chart mr-1"></i> ADMIN Reports</a></li>
</ul>

<div class="tab-content">
    <!-- TAB 1: BREAK-GLASS & 5-TIER SENSITIVITY -->
    <div class="tab-pane fade show active" id="admin-breakglass" role="tabpanel">
        <div class="row">
            <div class="col-md-4">
                <div class="card shadow-sm p-3 mb-3">
                    <h5 class="mb-2"><i class="fa fa-bolt text-danger mr-1"></i> Emergency Break-Glass Prompt</h5>
                    <p class="text-muted small">Requires a clinical emergency reason and starts a 24-hour Privacy Officer review clock.</p>
                    <form id="formBreakGlass">
                        <input type="hidden" name="action" value="admin_trigger_breakglass">
                        <div class="form-group"><label><strong>Patient *</strong></label>
                            <select name="pid" class="form-control form-control-sm" required>
                                <?php foreach ($patients as $p): ?>
                                    <option value="<?php echo (int)$p['pid']; ?>"><?php echo htmlspecialchars($p['lname'] . ', ' . $p['fname'] . ' (' . ($p['pubpid'] ?: 'PID-' . $p['pid']) . ')'); ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="form-group"><label><strong>Sensitivity Tier *</strong></label>
                            <select name="sensitivity_level" class="form-control form-control-sm">
                                <option value="restricted">Restricted (Psychiatry / Mental Health)</option>
                                <option value="highly_restricted">Highly Restricted (HIV / STIs)</option>
                                <option value="staff_as_patient">Staff-as-Patient</option>
                                <option value="protected_identity">Protected Identity (VIP / Safeguarding)</option>
                            </select>
                        </div>
                        <div class="form-group"><label><strong>Emergency Clinical Reason *</strong></label><input type="text" name="reason" class="form-control form-control-sm" placeholder="Unconscious trauma patient in ED; allergy check needed" required></div>
                        <button type="submit" class="btn btn-danger btn-sm btn-block"><i class="fa fa-unlock mr-1"></i> Log Break-Glass Access</button>
                    </form>
                </div>

                <div class="card shadow-sm p-3">
                    <h5 class="mb-2"><i class="fa fa-tag text-warning mr-1"></i> Flag 5-Tier Restricted Chart</h5>
                    <form id="formFlagRestricted">
                        <input type="hidden" name="action" value="admin_flag_restricted">
                        <div class="form-group"><label><strong>Patient *</strong></label>
                            <select name="record_id" class="form-control form-control-sm" required>
                                <?php foreach ($patients as $p): ?>
                                    <option value="<?php echo (int)$p['pid']; ?>"><?php echo htmlspecialchars($p['lname'] . ', ' . $p['fname']); ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="form-group"><label><strong>Sensitivity Tier *</strong></label>
                            <select name="sensitivity_level" class="form-control form-control-sm">
                                <option value="restricted">Restricted (Psychiatry)</option>
                                <option value="highly_restricted">Highly Restricted (HIV / STIs)</option>
                                <option value="staff_as_patient">Staff-as-Patient</option>
                                <option value="protected_identity">Protected Identity (VIP)</option>
                                <option value="normal">Normal</option>
                            </select>
                        </div>
                        <div class="form-group"><label><strong>Reason</strong></label><input type="text" name="reason" class="form-control form-control-sm" placeholder="Psychiatry unit admission"></div>
                        <button type="submit" class="btn btn-warning btn-sm btn-block"><i class="fa fa-save mr-1"></i> Apply Sensitivity Flag</button>
                    </form>
                </div>
            </div>

            <div class="col-md-8">
                <div class="card shadow-sm p-3 mb-3">
                    <h5 class="mb-3"><i class="fa fa-eye mr-1"></i> Break-Glass 24-Hour Review Queue (<code>hms_breakglass_log</code>)</h5>
                    <table class="table table-sm table-hover">
                        <thead class="thead-light"><tr><th>Patient</th><th>User / Tier</th><th>Reason</th><th>Due By</th><th>Status</th><th>Action</th></tr></thead>
                        <tbody>
                            <?php if (empty($bgEvents)): ?>
                                <tr><td colspan="6" class="text-center text-muted py-3">No break-glass events logged.</td></tr>
                            <?php else: ?>
                                <?php foreach ($bgEvents as $bg):
                                    $isOverdue = !empty($bg['is_overdue']);
                                    $badge = $isOverdue ? 'danger' : ($bg['review_status'] === 'pending_review' ? 'warning text-dark' : 'success');
                                ?>
                                    <tr>
                                        <td><?php echo htmlspecialchars(trim(($bg['pat_fname'] ?? '') . ' ' . ($bg['pat_lname'] ?? '')) ?: 'PID-' . $bg['pid']); ?></td>
                                        <td><small><strong><?php echo htmlspecialchars(trim(($bg['user_fname'] ?? '') . ' ' . ($bg['user_lname'] ?? ''))); ?></strong><br><code><?php echo htmlspecialchars($bg['sensitivity_level']); ?></code></small></td>
                                        <td><small><?php echo htmlspecialchars($bg['reason']); ?></small></td>
                                        <td><small class="<?php echo $isOverdue ? 'text-danger font-weight-bold' : ''; ?>"><?php echo htmlspecialchars(substr($bg['due_by'], 0, 16)); ?><?php echo $isOverdue ? ' (OVERDUE)' : ''; ?></small></td>
                                        <td><span class="badge badge-<?php echo $badge; ?>"><?php echo htmlspecialchars($bg['review_status']); ?></span></td>
                                        <td>
                                            <?php if ($bg['review_status'] === 'pending_review'): ?>
                                                <button class="btn btn-xs btn-success btn-bg-review" data-id="<?php echo (int)$bg['id']; ?>" data-status="reviewed_approved">Justified</button>
                                                <button class="btn btn-xs btn-danger btn-bg-review" data-id="<?php echo (int)$bg['id']; ?>" data-status="reviewed_flagged">Flag Breach</button>
                                            <?php else: ?>
                                                <small class="text-muted">Reviewed</small>
                                            <?php endif; ?>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>

                <div class="card shadow-sm p-3">
                    <h5 class="mb-2"><i class="fa fa-lock mr-1"></i> Active Restricted Records</h5>
                    <table class="table table-sm table-hover">
                        <thead class="thead-light"><tr><th>Patient</th><th>Sensitivity Level</th><th>Reason</th><th>Flagged</th></tr></thead>
                        <tbody>
                            <?php if (empty($restricted)): ?>
                                <tr><td colspan="4" class="text-center text-muted py-3">No restricted records flagged.</td></tr>
                            <?php else: ?>
                                <?php foreach ($restricted as $rr): ?>
                                    <tr>
                                        <td><?php echo htmlspecialchars(trim(($rr['pat_fname'] ?? '') . ' ' . ($rr['pat_lname'] ?? '')) ?: 'Record #' . $rr['record_id']); ?></td>
                                        <td><span class="badge badge-warning text-dark"><?php echo htmlspecialchars($rr['sensitivity_level']); ?></span></td>
                                        <td><small><?php echo htmlspecialchars($rr['reason'] ?? ''); ?></small></td>
                                        <td><small><?php echo htmlspecialchars(substr($rr['created_at'], 0, 16)); ?></small></td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>

    <!-- TAB 2: HL7 / FHIR INTERFACE QUEUE -->
    <div class="tab-pane fade" id="admin-interface" role="tabpanel">
        <div class="row">
            <div class="col-md-4">
                <div class="card shadow-sm p-3 mb-3">
                    <h5 class="mb-2"><i class="fa fa-paper-plane text-primary mr-1"></i> Queue HL7 / FHIR Message</h5>
                    <p class="text-muted small">Duplicate <code>message_uuid</code>s are automatically blocked.</p>
                    <form id="formEnqueueMsg">
                        <input type="hidden" name="action" value="admin_enqueue_msg">
                        <div class="form-row">
                            <div class="form-group col-md-6"><label><strong>Direction</strong></label>
                                <select name="direction" class="form-control form-control-sm"><option value="OUTBOUND">OUTBOUND</option><option value="INBOUND">INBOUND</option></select>
                            </div>
                            <div class="form-group col-md-6"><label><strong>System</strong></label>
                                <select name="system_name" class="form-control form-control-sm"><option value="OPENELIS">OPENELIS</option><option value="ORTHANC">ORTHANC</option><option value="BILLING_ERP">BILLING_ERP</option><option value="ANALYZER">ANALYZER</option></select>
                            </div>
                        </div>
                        <div class="form-group"><label><strong>Message Type</strong></label>
                            <select name="message_type" class="form-control form-control-sm"><option value="ORM_O01">ORM_O01 (Order)</option><option value="ORU_R01">ORU_R01 (Result)</option><option value="ADT_A01">ADT_A01 (Admit)</option><option value="ADT_A08">ADT_A08 (Update)</option><option value="FHIR_R4">FHIR_R4</option></select>
                        </div>
                        <div class="form-group">
                            <label><strong>Message UUID (Deduplication Key)</strong></label>
                            <div class="input-group input-group-sm">
                                <input type="text" name="message_uuid" id="adminMsgUuid" class="form-control" value="<?php echo htmlspecialchars($freshMsgUuid); ?>">
                                <div class="input-group-append"><button type="button" class="btn btn-outline-secondary" id="btnNewMsgUuid"><i class="fa fa-refresh"></i></button></div>
                            </div>
                        </div>
                        <div class="form-group"><label><strong>Raw Payload (HL7 / JSON) *</strong></label><textarea name="raw_payload" class="form-control form-control-sm" rows="3" required>MSH|^~\&amp;|CARELIO|OKEU|OPENELIS|LAB|20261201||ORM^O01|MSG001|P|2.5</textarea></div>
                        <button type="submit" class="btn btn-primary btn-sm btn-block"><i class="fa fa-plus mr-1"></i> Buffer Message in Queue</button>
                    </form>
                </div>
            </div>
            <div class="col-md-8">
                <div class="card shadow-sm p-3">
                    <h5 class="mb-3"><i class="fa fa-exchange mr-1"></i> Persistent Interface Message Buffer (<code>hms_interface_queue</code>)</h5>
                    <table class="table table-sm table-hover">
                        <thead class="thead-light"><tr><th>UUID</th><th>Dir / System</th><th>Type</th><th>Retries</th><th>Status</th><th>Actions</th></tr></thead>
                        <tbody>
                            <?php if (empty($queue)): ?>
                                <tr><td colspan="6" class="text-center text-muted py-4">No interface messages buffered yet.</td></tr>
                            <?php else: ?>
                                <?php foreach ($queue as $q):
                                    $qb = $q['status'] === 'COMPLETED' ? 'success' : ($q['status'] === 'FAILED' ? 'danger' : 'warning text-dark');
                                ?>
                                    <tr>
                                        <td><code style="font-size: 11px;"><?php echo htmlspecialchars(substr($q['message_uuid'], 0, 13)); ?>&hellip;</code></td>
                                        <td><strong><?php echo htmlspecialchars($q['direction']); ?></strong><br><small><?php echo htmlspecialchars($q['system_name']); ?></small></td>
                                        <td><code><?php echo htmlspecialchars($q['message_type']); ?></code></td>
                                        <td><?php echo (int)$q['retry_count']; ?></td>
                                        <td><span class="badge badge-<?php echo $qb; ?>"><?php echo htmlspecialchars($q['status']); ?></span><?php if ($q['error_message']): ?><br><small class="text-danger"><?php echo htmlspecialchars($q['error_message']); ?></small><?php endif; ?></td>
                                        <td>
                                            <?php if ($q['status'] === 'PENDING'): ?>
                                                <button class="btn btn-xs btn-success btn-iq-op" data-id="<?php echo (int)$q['id']; ?>" data-op="complete">Deliver</button>
                                                <button class="btn btn-xs btn-outline-danger btn-iq-op" data-id="<?php echo (int)$q['id']; ?>" data-op="fail">Fail</button>
                                            <?php elseif ($q['status'] === 'FAILED'): ?>
                                                <button class="btn btn-xs btn-warning btn-iq-op" data-id="<?php echo (int)$q['id']; ?>" data-op="retry">Retry</button>
                                            <?php else: ?>
                                                <small class="text-muted">Done</small>
                                            <?php endif; ?>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>

    <!-- TAB 3: AUDIT LOG SEARCH -->
    <div class="tab-pane fade" id="admin-audit" role="tabpanel">
        <div class="card shadow-sm p-3">
            <h5 class="mb-3"><i class="fa fa-search mr-1"></i> OpenEMR Audit Log Search (<code>log</code>)</h5>
            <form method="GET" action="index.php" class="form-row mb-3">
                <div class="col-md-3"><input type="text" name="audit_user" class="form-control form-control-sm" placeholder="Filter by Username" value="<?php echo htmlspecialchars($auditUser); ?>"></div>
                <div class="col-md-2"><input type="text" name="audit_pid" class="form-control form-control-sm" placeholder="Patient PID" value="<?php echo htmlspecialchars($auditPid); ?>"></div>
                <div class="col-md-4"><input type="text" name="audit_event" class="form-control form-control-sm" placeholder="Filter by Event (e.g. login, patient)" value="<?php echo htmlspecialchars($auditEvent); ?>"></div>
                <div class="col-md-3"><button type="submit" class="btn btn-primary btn-sm"><i class="fa fa-search mr-1"></i> Search</button> <a href="index.php" class="btn btn-outline-secondary btn-sm">Reset</a></div>
            </form>
            <table class="table table-sm table-hover">
                <thead class="thead-light"><tr><th>Time</th><th>User</th><th>Event</th><th>Category</th><th>PID</th><th>Success</th></tr></thead>
                <tbody>
                    <?php foreach ($auditLogs as $al): ?>
                        <tr>
                            <td><small><?php echo htmlspecialchars((string)$al['date']); ?></small></td>
                            <td><strong><?php echo htmlspecialchars((string)$al['user']); ?></strong></td>
                            <td><code><?php echo htmlspecialchars((string)$al['event']); ?></code></td>
                            <td><small><?php echo htmlspecialchars((string)$al['category']); ?></small></td>
                            <td><?php echo $al['patient_id'] ? (int)$al['patient_id'] : '—'; ?></td>
                            <td><?php echo (int)$al['success'] === 1 ? '<span class="badge badge-success">Yes</span>' : '<span class="badge badge-danger">No</span>'; ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>

    <!-- TAB 4: SECURITY, MFA & ROLES -->
    <div class="tab-pane fade" id="admin-security" role="tabpanel">
        <div class="row">
            <div class="col-md-6">
                <div class="card shadow-sm p-3 mb-3">
                    <h5 class="mb-3"><i class="fa fa-cog mr-1"></i> Security &amp; Interoperability Settings</h5>
                    <table class="table table-sm table-bordered">
                        <tbody>
                            <?php foreach ($secStatus['settings'] as $k => $v): ?>
                                <tr><td><code><?php echo htmlspecialchars($k); ?></code></td><td><span class="badge badge-<?php echo (string)$v !== '0' && $v !== '' ? 'success' : 'secondary'; ?>"><?php echo htmlspecialchars((string)$v); ?></span></td></tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>
            <div class="col-md-6">
                <div class="card shadow-sm p-3 mb-3">
                    <h5 class="mb-3"><i class="fa fa-users mr-1"></i> OpenEMR ACL Roles (<code>gacl_aro_groups</code>)</h5>
                    <div class="d-flex flex-wrap">
                        <?php foreach ($secStatus['roles'] as $rl): ?>
                            <span class="badge badge-info m-1 px-2 py-1"><?php echo htmlspecialchars($rl['name']); ?></span>
                        <?php endforeach; ?>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- TAB 5: ADMIN REPORTS -->
    <div class="tab-pane fade" id="admin-reports" role="tabpanel">
        <div class="row">
            <div class="col-md-4">
                <div class="card shadow-sm p-3 mb-3">
                    <h5 class="mb-3">Break-Glass Summary</h5>
                    <table class="table table-sm table-bordered">
                        <thead class="thead-light"><tr><th>Status</th><th>Count</th><th>Overdue</th></tr></thead>
                        <tbody>
                            <?php foreach ($reports['breakglass'] as $r): ?>
                                <tr><td><?php echo htmlspecialchars($r['review_status']); ?></td><td><?php echo (int)$r['cnt']; ?></td><td><?php echo (int)$r['overdue_cnt']; ?></td></tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>
            <div class="col-md-4">
                <div class="card shadow-sm p-3 mb-3">
                    <h5 class="mb-3">Interface Queue Summary</h5>
                    <table class="table table-sm table-bordered">
                        <thead class="thead-light"><tr><th>Status</th><th>Messages</th></tr></thead>
                        <tbody>
                            <?php foreach ($reports['interface_queue'] as $r): ?>
                                <tr><td><?php echo htmlspecialchars($r['status']); ?></td><td><?php echo (int)$r['cnt']; ?></td></tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>
            <div class="col-md-4">
                <div class="card shadow-sm p-3 mb-3">
                    <h5 class="mb-3">Audit Access by User</h5>
                    <table class="table table-sm table-bordered">
                        <thead class="thead-light"><tr><th>User</th><th>Events</th></tr></thead>
                        <tbody>
                            <?php foreach ($reports['access_by_user'] as $r): ?>
                                <tr><td><?php echo htmlspecialchars($r['username']); ?></td><td><?php echo (int)$r['event_count']; ?></td></tr>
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
    function showAdminAlert(ok, msg) {
        $('#adminAlertBox').removeClass('d-none alert-success alert-danger')
            .addClass(ok ? 'alert-success' : 'alert-danger')
            .html('<strong>' + (ok ? 'Success:' : 'Action Refused:') + '</strong> ' + $('<div>').text(msg).html());
    }

    if (window.location.search.indexOf('audit_') !== -1) {
        $('#adminTabs a[href="#admin-audit"]').tab('show');
    }

    $('#btnNewMsgUuid').on('click', function () {
        $('#adminMsgUuid').val(crypto.randomUUID ? crypto.randomUUID() : 'msg-' + Date.now() + '-' + Math.floor(Math.random() * 10000));
    });

    $('#formBreakGlass, #formFlagRestricted, #formEnqueueMsg').on('submit', function (e) {
        e.preventDefault();
        $.post('index.php', $(this).serialize(), function (res) {
            showAdminAlert(res.success, res.message || res.error || 'Completed');
            if (res.success) setTimeout(function () { location.reload(); }, 900);
        }, 'json');
    });

    $('.btn-bg-review').on('click', function () {
        $.post('index.php', {
            action: 'admin_review_breakglass',
            id: $(this).data('id'),
            review_status: $(this).data('status')
        }, function (res) {
            showAdminAlert(res.success, res.message || res.error);
            if (res.success) setTimeout(function () { location.reload(); }, 700);
        }, 'json');
    });

    $('.btn-iq-op').on('click', function () {
        $.post('index.php', {
            action: 'admin_process_msg',
            id: $(this).data('id'),
            op: $(this).data('op')
        }, function (res) {
            showAdminAlert(res.success, res.message || res.error);
            if (res.success) setTimeout(function () { location.reload(); }, 700);
        }, 'json');
    });
});
</script>
