<?php
/**
 * Carelio Hospital EHR - Module 8: HIM (Records & Document Management)
 */

use OpenEMR\Modules\CarelioHim\Services\HimService;

$deficiencies = HimService::getDeficiencies(50);
$releases = HimService::getReleaseLog(40);
$documents = HimService::getDocumentsInbox(40);
$categories = HimService::getDocumentCategories();
$codingQueue = HimService::getCodingQueue(30);
$users = HimService::getUsersList();
$patients = HimService::getPatientsList();
$encounters = HimService::getEncountersList();
$reports = HimService::getHimReports();

$overdueCount = count(array_filter($deficiencies, fn($d) => $d['status'] === 'OVERDUE'));
$openCount = count(array_filter($deficiencies, fn($d) => $d['status'] === 'OPEN'));
$selectedEnc = (int)($_GET['encounter'] ?? ($encounters[0]['encounter'] ?? 0));
?>

<div class="row mb-3">
    <div class="col-md-3">
        <div class="card shadow-sm p-3 bg-white">
            <h6 class="text-muted text-uppercase mb-1" style="font-size: 11px;">Overdue Deficiencies</h6>
            <h3 class="mb-0 font-weight-bold text-danger"><?php echo $overdueCount; ?></h3>
            <small class="text-muted"><?php echo $openCount; ?> open within 48h</small>
        </div>
    </div>
    <div class="col-md-3">
        <div class="card shadow-sm p-3 bg-white">
            <h6 class="text-muted text-uppercase mb-1" style="font-size: 11px;">Authorized Releases</h6>
            <h3 class="mb-0 font-weight-bold text-primary"><?php echo count($releases); ?></h3>
            <small class="text-muted">Legal disclosure audit log</small>
        </div>
    </div>
    <div class="col-md-3">
        <div class="card shadow-sm p-3 bg-white">
            <h6 class="text-muted text-uppercase mb-1" style="font-size: 11px;">Document Inbox</h6>
            <h3 class="mb-0 font-weight-bold text-info"><?php echo count($documents); ?></h3>
            <small class="text-muted">Scanned &amp; indexed files</small>
        </div>
    </div>
    <div class="col-md-3">
        <div class="card shadow-sm p-3 bg-white">
            <h6 class="text-muted text-uppercase mb-1" style="font-size: 11px;">Retention Due</h6>
            <h3 class="mb-0 font-weight-bold text-warning"><?php echo count($reports['retention_due']); ?></h3>
            <small class="text-muted">Expiring or &gt; 7 yrs old</small>
        </div>
    </div>
</div>

<div id="himAlertBox" class="alert d-none mb-3" role="alert"></div>

<ul class="nav nav-tabs mb-3" id="himTabs" role="tablist">
    <li class="nav-item"><a class="nav-link active" data-toggle="tab" href="#him-completion" role="tab"><i class="fa fa-check-square-o mr-1"></i> Completion Tracker (<?php echo $overdueCount + $openCount; ?>)</a></li>
    <li class="nav-item"><a class="nav-link" data-toggle="tab" href="#him-release" role="tab"><i class="fa fa-gavel mr-1"></i> Release &amp; Disclosure Log (<?php echo count($releases); ?>)</a></li>
    <li class="nav-item"><a class="nav-link" data-toggle="tab" href="#him-documents" role="tab"><i class="fa fa-inbox mr-1"></i> Document Inbox &amp; Indexing</a></li>
    <li class="nav-item"><a class="nav-link" data-toggle="tab" href="#him-coding" role="tab"><i class="fa fa-code mr-1"></i> ICD-10 Coding Queue</a></li>
    <li class="nav-item"><a class="nav-link" data-toggle="tab" href="#him-reports" role="tab"><i class="fa fa-bar-chart mr-1"></i> HIM Reports</a></li>
</ul>

<div class="tab-content">
    <!-- TAB 1: COMPLETION TRACKER -->
    <div class="tab-pane fade show active" id="him-completion" role="tabpanel">
        <div class="row">
            <div class="col-md-4">
                <div class="card shadow-sm p-3 mb-3">
                    <div class="d-flex justify-content-between align-items-center mb-2">
                        <h5 class="mb-0"><i class="fa fa-plus-circle text-primary mr-1"></i> Flag Incomplete Chart</h5>
                        <button type="button" class="btn btn-outline-info btn-xs" id="btnSyncDischarges"><i class="fa fa-refresh mr-1"></i> Sync Discharges</button>
                    </div>
                    <form id="formCreateDeficiency">
                        <input type="hidden" name="action" value="him_create_deficiency">
                        <div class="form-group">
                            <label><strong>Encounter *</strong></label>
                            <select name="encounter_id" class="form-control form-control-sm him-enc-select" required>
                                <option value="">-- Select Encounter --</option>
                                <?php foreach ($encounters as $e): ?>
                                    <option value="<?php echo (int)$e['encounter']; ?>" data-pid="<?php echo (int)$e['pid']; ?>" <?php echo (int)$e['encounter'] === $selectedEnc ? 'selected' : ''; ?>>
                                        #<?php echo (int)$e['encounter']; ?> &mdash; <?php echo htmlspecialchars(trim($e['fname'] . ' ' . $e['lname'])); ?> (<?php echo htmlspecialchars($e['class_code'] ?? 'AMB'); ?>)
                                    </option>
                                <?php endforeach; ?>
                            </select>
                            <input type="hidden" name="pid" class="him-enc-pid" value="">
                        </div>
                        <div class="form-row">
                            <div class="form-group col-md-7"><label><strong>Missing Item *</strong></label>
                                <select name="item_needed" class="form-control form-control-sm">
                                    <option value="DISCHARGE_SUMMARY">DISCHARGE_SUMMARY</option>
                                    <option value="OPERATIVE_NOTE">OPERATIVE_NOTE</option>
                                    <option value="CONSENT_FORM">CONSENT_FORM</option>
                                    <option value="CO_SIGNATURE">CO_SIGNATURE</option>
                                </select>
                            </div>
                            <div class="form-group col-md-5"><label><strong>Deadline (Hrs)</strong></label><input type="number" name="deadline_hours" class="form-control form-control-sm" value="48" min="1"></div>
                        </div>
                        <div class="form-group"><label><strong>Responsible Provider *</strong></label>
                            <select name="responsible_provider_id" class="form-control form-control-sm" required>
                                <?php foreach ($users as $u): ?>
                                    <option value="<?php echo (int)$u['id']; ?>"><?php echo htmlspecialchars(trim($u['fname'] . ' ' . $u['lname']) ?: $u['username']); ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="form-group"><label><strong>Notes</strong></label><input type="text" name="notes" class="form-control form-control-sm" placeholder="Unsigned op note or missing summary"></div>
                        <button type="submit" class="btn btn-primary btn-sm btn-block"><i class="fa fa-flag mr-1"></i> Create Deficiency Item</button>
                    </form>
                </div>
            </div>
            <div class="col-md-8">
                <div class="card shadow-sm p-3">
                    <h5 class="mb-3"><i class="fa fa-list mr-1"></i> Incomplete Chart Deficiency Tracker</h5>
                    <table class="table table-sm table-hover">
                        <thead class="thead-light"><tr><th>Patient / Enc</th><th>Missing Item</th><th>Responsible</th><th>Deadline</th><th>Status</th><th>Actions</th></tr></thead>
                        <tbody>
                            <?php if (empty($deficiencies)): ?>
                                <tr><td colspan="6" class="text-center text-muted py-4">No chart deficiencies tracked yet.</td></tr>
                            <?php else: ?>
                                <?php foreach ($deficiencies as $d):
                                    $badge = $d['status'] === 'OVERDUE' ? 'danger' : ($d['status'] === 'OPEN' ? 'warning text-dark' : 'success');
                                ?>
                                    <tr>
                                        <td><strong><?php echo htmlspecialchars(trim(($d['fname'] ?? '') . ' ' . ($d['lname'] ?? ''))); ?></strong><br><small class="text-muted">Enc #<?php echo (int)$d['encounter_id']; ?></small></td>
                                        <td><code><?php echo htmlspecialchars($d['item_needed']); ?></code></td>
                                        <td><?php echo htmlspecialchars(trim(($d['doc_fname'] ?? '') . ' ' . ($d['doc_lname'] ?? ''))); ?></td>
                                        <td><small><?php echo htmlspecialchars(substr($d['deadline'], 0, 16)); ?></small></td>
                                        <td><span class="badge badge-<?php echo $badge; ?>"><?php echo htmlspecialchars($d['status']); ?></span></td>
                                        <td>
                                            <?php if ($d['status'] !== 'COMPLETED'): ?>
                                                <button class="btn btn-xs btn-outline-warning btn-him-remind" data-id="<?php echo (int)$d['id']; ?>" title="Send pnotes Reminder"><i class="fa fa-bell"></i> Remind</button>
                                                <button class="btn btn-xs btn-success btn-him-complete" data-id="<?php echo (int)$d['id']; ?>"><i class="fa fa-check"></i> Complete</button>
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

    <!-- TAB 2: RELEASE & DISCLOSURE LOG -->
    <div class="tab-pane fade" id="him-release" role="tabpanel">
        <div class="row">
            <div class="col-md-4">
                <div class="card shadow-sm p-3 mb-3">
                    <h5 class="mb-2"><i class="fa fa-gavel text-danger mr-1"></i> Release of Information (ROI)</h5>
                    <p class="text-muted small">Releases are blocked unless a signed authorization document exists in OpenEMR <code>documents</code> for the patient.</p>
                    <form id="formReleaseRecords">
                        <input type="hidden" name="action" value="him_release_records">
                        <div class="form-group"><label><strong>Patient *</strong></label>
                            <select name="pid" class="form-control form-control-sm" required>
                                <?php foreach ($patients as $p): ?>
                                    <option value="<?php echo (int)$p['pid']; ?>"><?php echo htmlspecialchars($p['lname'] . ', ' . $p['fname'] . ' (' . ($p['pubpid'] ?: 'PID-' . $p['pid']) . ')'); ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="form-row">
                            <div class="form-group col-md-7"><label><strong>Requestor Name *</strong></label><input type="text" name="requestor_name" class="form-control form-control-sm" placeholder="Royal Saint Lucia Police / Insurer" required></div>
                            <div class="form-group col-md-5"><label><strong>Entity *</strong></label>
                                <select name="requestor_entity" class="form-control form-control-sm">
                                    <option value="PATIENT">PATIENT</option><option value="COURT">COURT</option><option value="INSURER">INSURER</option><option value="POLICE">POLICE</option><option value="OTHER_HOSPITAL">OTHER_HOSPITAL</option>
                                </select>
                            </div>
                        </div>
                        <div class="form-group">
                            <label><strong>Authorization Document (Required)</strong></label>
                            <select name="authorization_document_id" class="form-control form-control-sm">
                                <option value="0">-- None (Tests Authorization Block) --</option>
                                <?php foreach ($documents as $doc): ?>
                                    <option value="<?php echo (int)$doc['id']; ?>">#<?php echo (int)$doc['id']; ?> &mdash; <?php echo htmlspecialchars($doc['name'] ?? 'Document'); ?> (PID <?php echo (int)$doc['pid']; ?>)</option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="form-group"><label><strong>Disclosed Records Summary *</strong></label><textarea name="disclosed_summary" class="form-control form-control-sm" rows="2" placeholder="Discharge summary &amp; lab results (dates...)" required></textarea></div>
                        <button type="submit" class="btn btn-danger btn-sm btn-block"><i class="fa fa-share-square-o mr-1"></i> Authorize &amp; Log Release</button>
                    </form>
                </div>
            </div>
            <div class="col-md-8">
                <div class="card shadow-sm p-3">
                    <h5 class="mb-3"><i class="fa fa-shield mr-1"></i> Legal Medical Records Disclosure Log (<code>hms_release_log</code>)</h5>
                    <table class="table table-sm table-hover">
                        <thead class="thead-light"><tr><th>Date</th><th>Patient</th><th>Requestor</th><th>Auth Doc</th><th>Summary</th><th>Released By</th></tr></thead>
                        <tbody>
                            <?php if (empty($releases)): ?>
                                <tr><td colspan="6" class="text-center text-muted py-4">No record disclosures logged yet.</td></tr>
                            <?php else: ?>
                                <?php foreach ($releases as $r): ?>
                                    <tr>
                                        <td><small><?php echo htmlspecialchars(substr($r['released_at'], 0, 16)); ?></small></td>
                                        <td><?php echo htmlspecialchars(trim(($r['fname'] ?? '') . ' ' . ($r['lname'] ?? ''))); ?></td>
                                        <td><strong><?php echo htmlspecialchars($r['requestor_name']); ?></strong><br><span class="badge badge-info"><?php echo htmlspecialchars($r['requestor_entity']); ?></span></td>
                                        <td><code>#<?php echo (int)$r['authorization_document_id']; ?></code><br><small><?php echo htmlspecialchars($r['doc_name'] ?? ''); ?></small></td>
                                        <td><small><?php echo htmlspecialchars($r['disclosed_summary']); ?></small></td>
                                        <td><small><?php echo htmlspecialchars(trim(($r['rel_fname'] ?? '') . ' ' . ($r['rel_lname'] ?? ''))); ?></small></td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>

    <!-- TAB 3: DOCUMENT INBOX & INDEXING -->
    <div class="tab-pane fade" id="him-documents" role="tabpanel">
        <div class="card shadow-sm p-3">
            <h5 class="mb-3"><i class="fa fa-inbox mr-1"></i> OpenEMR Document Inbox &amp; Category Indexing</h5>
            <table class="table table-sm table-hover">
                <thead class="thead-light"><tr><th>Doc #</th><th>Patient</th><th>Document Name</th><th>Type</th><th>Current Category</th><th>Reclassify / File To</th></tr></thead>
                <tbody>
                    <?php if (empty($documents)): ?>
                        <tr><td colspan="6" class="text-center text-muted py-4">No documents found in OpenEMR <code>documents</code>.</td></tr>
                    <?php else: ?>
                        <?php foreach ($documents as $doc): ?>
                            <tr>
                                <td>#<?php echo (int)$doc['id']; ?></td>
                                <td><?php echo htmlspecialchars(trim(($doc['fname'] ?? '') . ' ' . ($doc['lname'] ?? '')) ?: 'PID-' . (int)$doc['pid']); ?></td>
                                <td><strong><?php echo htmlspecialchars($doc['name'] ?? 'Untitled'); ?></strong><br><small class="text-muted"><?php echo htmlspecialchars($doc['docdate'] ?? substr((string)$doc['date'], 0, 10)); ?></small></td>
                                <td><small><?php echo htmlspecialchars($doc['mimetype'] ?? ''); ?></small></td>
                                <td><span class="badge badge-secondary"><?php echo htmlspecialchars($doc['category_name'] ?? 'Uncategorized'); ?></span></td>
                                <td>
                                    <form class="form-inline formClassifyDoc">
                                        <input type="hidden" name="action" value="him_classify_doc">
                                        <input type="hidden" name="document_id" value="<?php echo (int)$doc['id']; ?>">
                                        <select name="category_id" class="form-control form-control-sm mr-1">
                                            <?php foreach ($categories as $cat): ?>
                                                <option value="<?php echo (int)$cat['id']; ?>" <?php echo (int)$cat['id'] === (int)($doc['category_id'] ?? 0) ? 'selected' : ''; ?>>
                                                    <?php echo htmlspecialchars($cat['name']); ?>
                                                </option>
                                            <?php endforeach; ?>
                                        </select>
                                        <button type="submit" class="btn btn-xs btn-primary">File</button>
                                    </form>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>

    <!-- TAB 4: ICD-10 CODING QUEUE -->
    <div class="tab-pane fade" id="him-coding" role="tabpanel">
        <div class="row">
            <div class="col-md-4">
                <div class="card shadow-sm p-3 mb-3">
                    <h5 class="mb-2"><i class="fa fa-code text-success mr-1"></i> Assign ICD-10 Diagnosis Code</h5>
                    <form id="formAddIcd10">
                        <input type="hidden" name="action" value="him_add_icd10">
                        <div class="form-group"><label><strong>Encounter *</strong></label>
                            <select name="encounter_id" class="form-control form-control-sm" required>
                                <?php foreach ($encounters as $e): ?>
                                    <option value="<?php echo (int)$e['encounter']; ?>">#<?php echo (int)$e['encounter']; ?> &mdash; <?php echo htmlspecialchars(trim($e['fname'] . ' ' . $e['lname'])); ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="form-group"><label><strong>ICD-10 Code *</strong></label><input type="text" name="icd_code" class="form-control form-control-sm" placeholder="J18.9" required></div>
                        <div class="form-group"><label><strong>Diagnosis Description *</strong></label><input type="text" name="description" class="form-control form-control-sm" placeholder="Pneumonia, unspecified organism" required></div>
                        <button type="submit" class="btn btn-success btn-sm btn-block"><i class="fa fa-save mr-1"></i> Save ICD-10 Code</button>
                    </form>
                </div>
            </div>
            <div class="col-md-8">
                <div class="card shadow-sm p-3">
                    <h5 class="mb-3"><i class="fa fa-list-alt mr-1"></i> Encounter Coding Queue</h5>
                    <table class="table table-sm table-hover">
                        <thead class="thead-light"><tr><th>Encounter</th><th>Patient</th><th>Date / Class</th><th>Coded ICD-10 Diagnoses</th></tr></thead>
                        <tbody>
                            <?php foreach ($codingQueue as $cq): ?>
                                <tr>
                                    <td>#<?php echo (int)$cq['encounter']; ?></td>
                                    <td><?php echo htmlspecialchars(trim($cq['fname'] . ' ' . $cq['lname'])); ?></td>
                                    <td><small><?php echo htmlspecialchars(substr((string)$cq['date'], 0, 10)); ?> (<?php echo htmlspecialchars($cq['class_code'] ?? 'AMB'); ?>)</small></td>
                                    <td><?php echo $cq['coded_dx'] ? '<code>' . htmlspecialchars($cq['coded_dx']) . '</code>' : '<span class="badge badge-warning text-dark">Uncoded</span>'; ?></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>

    <!-- TAB 5: HIM REPORTS -->
    <div class="tab-pane fade" id="him-reports" role="tabpanel">
        <div class="row">
            <div class="col-md-6">
                <div class="card shadow-sm p-3 mb-3">
                    <h5 class="mb-3"><i class="fa fa-check-square-o mr-1"></i> Incomplete Records by Status</h5>
                    <table class="table table-sm table-bordered">
                        <thead class="thead-light"><tr><th>Status</th><th>Count</th></tr></thead>
                        <tbody>
                            <?php foreach ($reports['deficiencies_by_status'] as $row): ?>
                                <tr><td><strong><?php echo htmlspecialchars($row['status']); ?></strong></td><td><?php echo (int)$row['cnt']; ?></td></tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>
            <div class="col-md-6">
                <div class="card shadow-sm p-3 mb-3">
                    <h5 class="mb-3"><i class="fa fa-gavel mr-1"></i> Releases by Requestor Entity</h5>
                    <table class="table table-sm table-bordered">
                        <thead class="thead-light"><tr><th>Entity</th><th>Total Releases</th></tr></thead>
                        <tbody>
                            <?php foreach ($reports['releases_by_entity'] as $row): ?>
                                <tr><td><strong><?php echo htmlspecialchars($row['requestor_entity']); ?></strong></td><td><?php echo (int)$row['cnt']; ?></td></tr>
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
    function showHimAlert(ok, msg) {
        $('#himAlertBox').removeClass('d-none alert-success alert-danger')
            .addClass(ok ? 'alert-success' : 'alert-danger')
            .html('<strong>' + (ok ? 'Success:' : 'Action Refused:') + '</strong> ' + $('<div>').text(msg).html());
    }

    $('.him-enc-select').on('change', function () {
        var pid = $(this).find(':selected').data('pid') || '';
        $(this).closest('form').find('.him-enc-pid').val(pid);
    }).trigger('change');

    $('#formCreateDeficiency, #formReleaseRecords, #formAddIcd10, .formClassifyDoc').on('submit', function (e) {
        e.preventDefault();
        $.post('index.php', $(this).serialize(), function (res) {
            showHimAlert(res.success, res.message || res.error || 'Completed');
            if (res.success) setTimeout(function () { location.reload(); }, 900);
        }, 'json');
    });

    $('#btnSyncDischarges').on('click', function () {
        $.post('index.php', { action: 'him_sync_discharges' }, function (res) {
            showHimAlert(res.success, res.message || res.error);
            if (res.success) setTimeout(function () { location.reload(); }, 900);
        }, 'json');
    });

    $('.btn-him-complete').on('click', function () {
        $.post('index.php', { action: 'him_complete_deficiency', id: $(this).data('id') }, function (res) {
            showHimAlert(res.success, res.message || res.error);
            if (res.success) setTimeout(function () { location.reload(); }, 700);
        }, 'json');
    });

    $('.btn-him-remind').on('click', function () {
        $.post('index.php', { action: 'him_remind_deficiency', id: $(this).data('id') }, function (res) {
            showHimAlert(res.success, res.message || res.error);
        }, 'json');
    });
});
</script>
