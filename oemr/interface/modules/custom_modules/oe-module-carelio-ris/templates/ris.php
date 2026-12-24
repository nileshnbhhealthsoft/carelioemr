<?php
/**
 * Carelio Hospital EHR - Module 10 (Spec 18.10): RIS (Radiology & PACS)
 */

use OpenEMR\Modules\CarelioRis\Services\RisService;

$worklist = RisService::getWorklist(40);
$templates = RisService::getReportTemplates();
$doseLogs = RisService::getDoseLogs(40);
$orders = RisService::getImagingOrders();
$patients = RisService::getPatientsList();
$pacsCfg = RisService::getPacsConfig();
$reports = RisService::getRisReports();

$completedCount = count(array_filter($worklist, fn($w) => $w['status'] === 'COMPLETED'));
$selectedPid = (int)($_GET['pid'] ?? ($patients[0]['pid'] ?? 0));
?>

<div class="row mb-3">
    <div class="col-md-3">
        <div class="card shadow-sm p-3 bg-white">
            <h6 class="text-muted text-uppercase mb-1" style="font-size: 11px;">Worklist Studies</h6>
            <h3 class="mb-0 font-weight-bold text-primary"><?php echo count($worklist); ?></h3>
            <small class="text-muted"><?php echo $completedCount; ?> completed on PACS</small>
        </div>
    </div>
    <div class="col-md-3">
        <div class="card shadow-sm p-3 bg-white">
            <h6 class="text-muted text-uppercase mb-1" style="font-size: 11px;">Unreported Studies</h6>
            <h3 class="mb-0 font-weight-bold text-warning"><?php echo count($reports['unreported']); ?></h3>
            <small class="text-muted">Awaiting radiologist sign-off</small>
        </div>
    </div>
    <div class="col-md-3">
        <div class="card shadow-sm p-3 bg-white">
            <h6 class="text-muted text-uppercase mb-1" style="font-size: 11px;">Radiation Dose Logs</h6>
            <h3 class="mb-0 font-weight-bold text-info"><?php echo count($doseLogs); ?></h3>
            <small class="text-muted">DAP / CTDIvol compliance</small>
        </div>
    </div>
    <div class="col-md-3">
        <div class="card shadow-sm p-3 bg-white">
            <h6 class="text-muted text-uppercase mb-1" style="font-size: 11px;">Report Templates</h6>
            <h3 class="mb-0 font-weight-bold text-success"><?php echo count($templates); ?></h3>
            <small class="text-muted">Structured modality formats</small>
        </div>
    </div>
</div>

<div id="risAlertBox" class="alert d-none mb-3" role="alert"></div>

<ul class="nav nav-tabs mb-3" id="risTabs" role="tablist">
    <li class="nav-item"><a class="nav-link active" data-toggle="tab" href="#ris-worklist" role="tab"><i class="fa fa-list-alt mr-1"></i> Imaging Worklist &amp; Viewer (<?php echo count($worklist); ?>)</a></li>
    <li class="nav-item"><a class="nav-link" data-toggle="tab" href="#ris-reporting" role="tab"><i class="fa fa-file-text-o mr-1"></i> Structured Reporting</a></li>
    <li class="nav-item"><a class="nav-link" data-toggle="tab" href="#ris-dose" role="tab"><i class="fa fa-tachometer mr-1"></i> Radiation Dose Log</a></li>
    <li class="nav-item"><a class="nav-link" data-toggle="tab" href="#ris-reports" role="tab"><i class="fa fa-bar-chart mr-1"></i> RIS Reports</a></li>
</ul>

<div class="tab-content">
    <!-- TAB 1: IMAGING WORKLIST & VIEWER -->
    <div class="tab-pane fade show active" id="ris-worklist" role="tabpanel">
        <div class="row">
            <div class="col-md-4">
                <div class="card shadow-sm p-3 mb-3">
                    <h5 class="mb-2"><i class="fa fa-paper-plane text-primary mr-1"></i> Send to Imaging Worklist</h5>
                    <form id="formSendWorklist">
                        <input type="hidden" name="action" value="ris_send_worklist">
                        <div class="form-group"><label><strong>Link OpenEMR Order (Optional)</strong></label>
                            <select id="risOrderPicker" name="procedure_order_id" class="form-control form-control-sm">
                                <option value="">-- Standalone / Manual Imaging Order --</option>
                                <?php foreach ($orders as $o): ?>
                                    <option value="<?php echo (int)$o['procedure_order_id']; ?>" data-pid="<?php echo (int)$o['patient_id']; ?>" data-enc="<?php echo (int)$o['encounter_id']; ?>" data-desc="<?php echo htmlspecialchars($o['procedure_name'] ?? 'Diagnostic Imaging'); ?>">
                                        Order #<?php echo (int)$o['procedure_order_id']; ?> &mdash; <?php echo htmlspecialchars($o['procedure_name'] ?? 'Imaging'); ?> (<?php echo htmlspecialchars(trim($o['fname'] . ' ' . $o['lname'])); ?>)
                                    </option>
                                <?php endforeach; ?>
                            </select>
                            <input type="hidden" name="encounter_id" id="risEncId" value="">
                        </div>
                        <div class="form-group"><label><strong>Patient *</strong></label>
                            <select name="pid" id="risPid" class="form-control form-control-sm" required>
                                <?php foreach ($patients as $p): ?>
                                    <option value="<?php echo (int)$p['pid']; ?>" <?php echo (int)$p['pid'] === $selectedPid ? 'selected' : ''; ?>>
                                        <?php echo htmlspecialchars($p['lname'] . ', ' . $p['fname'] . ' (' . ($p['pubpid'] ?: 'PID-' . $p['pid']) . ')'); ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="form-row">
                            <div class="form-group col-md-5"><label><strong>Modality *</strong></label>
                                <select name="modality" class="form-control form-control-sm">
                                    <option value="DX">DX (X-Ray)</option><option value="CT">CT</option><option value="MR">MR (MRI)</option><option value="US">US (Ultrasound)</option><option value="CR">CR</option><option value="XA">XA</option>
                                </select>
                            </div>
                            <div class="form-group col-md-7"><label><strong>Station AET *</strong></label><input type="text" name="station_aet" class="form-control form-control-sm" value="PACS_MWL" required></div>
                        </div>
                        <div class="form-group">
                            <div class="d-flex justify-content-between align-items-center mb-1">
                                <label class="mb-0"><strong>Study Description *</strong></label>
                                <button type="button" id="btnAddRisStudy" class="btn btn-link btn-xs p-0 font-weight-bold"><i class="fa fa-plus-circle"></i> Add Study</button>
                            </div>
                            <select name="study_description" id="risStudyDesc" class="form-control form-control-sm" required>
                                <option value="">-- Select Study Description --</option>
                                <?php foreach (RisService::getStudyDescriptions() as $sd): ?>
                                    <option value="<?php echo htmlspecialchars($sd); ?>"><?php echo htmlspecialchars($sd); ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="form-group"><label><strong>Scheduled Time</strong></label><input type="datetime-local" name="scheduled_time" class="form-control form-control-sm" value="<?php echo date('Y-m-d\TH:i'); ?>"></div>
                        <button type="submit" class="btn btn-primary btn-sm btn-block"><i class="fa fa-send mr-1"></i> Dispatch DICOM Worklist</button>
                    </form>
                </div>

                <div class="card shadow-sm p-3">
                    <h6 class="mb-2"><i class="fa fa-server mr-1"></i> PACS &amp; Viewer Endpoints</h6>
                    <form id="formPacsConfig">
                        <input type="hidden" name="action" value="ris_save_config">
                        <div class="form-group mb-2"><label class="small mb-0">PACS Server URL</label><input type="text" name="orthanc_url" class="form-control form-control-sm" value="<?php echo htmlspecialchars($pacsCfg['orthanc_url']); ?>"></div>
                        <div class="form-group mb-2"><label class="small mb-0">DICOM Viewer URL</label><input type="text" name="ohif_url" class="form-control form-control-sm" value="<?php echo htmlspecialchars($pacsCfg['ohif_url']); ?>"></div>
                        <button type="submit" class="btn btn-outline-secondary btn-xs btn-block">Save Endpoints</button>
                    </form>
                </div>
            </div>

            <div class="col-md-8">
                <div class="card shadow-sm p-3">
                    <h5 class="mb-3"><i class="fa fa-film mr-1"></i> Modality Worklist &amp; PACS Studies</h5>
                    <table class="table table-sm table-hover">
                        <thead class="thead-light"><tr><th>Accession</th><th>Patient</th><th>Modality / Study</th><th>Status</th><th>Viewer / Actions</th></tr></thead>
                        <tbody>
                            <?php if (empty($worklist)): ?>
                                <tr><td colspan="5" class="text-center text-muted py-4">No imaging studies in worklist yet.</td></tr>
                            <?php else: ?>
                                <?php foreach ($worklist as $w):
                                    $wb = $w['status'] === 'COMPLETED' ? 'success' : 'warning text-dark';
                                ?>
                                    <tr>
                                        <td><code><?php echo htmlspecialchars($w['accession_number']); ?></code><br><small class="text-muted"><?php echo htmlspecialchars($w['station_aet']); ?></small></td>
                                        <td><?php echo htmlspecialchars(trim(($w['fname'] ?? '') . ' ' . ($w['lname'] ?? ''))); ?></td>
                                        <td><span class="badge badge-info"><?php echo htmlspecialchars($w['modality']); ?></span> <strong><?php echo htmlspecialchars($w['study_description']); ?></strong></td>
                                        <td><span class="badge badge-<?php echo $wb; ?>"><?php echo htmlspecialchars($w['status']); ?></span><?php if ((int)$w['report_count'] > 0): ?><br><span class="badge badge-primary">Reported</span><?php endif; ?></td>
                                        <td>
                                            <?php if ($w['viewer_url']): ?>
                                                <a href="<?php echo htmlspecialchars($w['viewer_url']); ?>" target="_blank" class="btn btn-xs btn-success"><i class="fa fa-eye mr-1"></i> Open Viewer</a>
                                            <?php else: ?>
                                                <button class="btn btn-xs btn-outline-primary btn-link-study" data-acc="<?php echo htmlspecialchars($w['accession_number']); ?>"><i class="fa fa-link mr-1"></i> Link PACS Study</button>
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

    <!-- TAB 2: STRUCTURED REPORTING -->
    <div class="tab-pane fade" id="ris-reporting" role="tabpanel">
        <div class="row">
            <div class="col-md-5">
                <div class="card shadow-sm p-3">
                    <h5 class="mb-2"><i class="fa fa-file-text-o text-success mr-1"></i> Sign Structured Radiology Report</h5>
                    <form id="formRisReport">
                        <input type="hidden" name="action" value="ris_submit_report">
                        <div class="form-group"><label><strong>Study Accession *</strong></label>
                            <select name="accession_number" class="form-control form-control-sm" required>
                                <?php foreach ($worklist as $w): ?>
                                    <option value="<?php echo htmlspecialchars($w['accession_number']); ?>"><?php echo htmlspecialchars($w['accession_number'] . ' — ' . $w['study_description'] . ' (' . trim(($w['fname'] ?? '') . ' ' . ($w['lname'] ?? '')) . ')'); ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="form-group"><label><strong>Structured Template</strong></label>
                            <select id="risTemplatePicker" class="form-control form-control-sm">
                                <option value="">-- Load Report Template --</option>
                                <?php foreach ($templates as $t): ?>
                                    <option value="<?php echo htmlspecialchars($t['template_text']); ?>">[<?php echo htmlspecialchars($t['modality']); ?>] <?php echo htmlspecialchars($t['title']); ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="form-group"><label><strong>Report Findings &amp; Impression *</strong></label><textarea name="report_text" id="risReportText" class="form-control form-control-sm" rows="7" required></textarea></div>
                        <button type="submit" class="btn btn-success btn-sm btn-block"><i class="fa fa-check mr-1"></i> Sign &amp; Deliver Report to Clinician</button>
                    </form>
                </div>
            </div>
            <div class="col-md-7">
                <div class="card shadow-sm p-3">
                    <h5 class="mb-3"><i class="fa fa-book mr-1"></i> Available Structured Templates</h5>
                    <?php foreach ($templates as $t): ?>
                        <div class="border rounded p-2 mb-2 bg-light">
                            <strong>[<?php echo htmlspecialchars($t['modality']); ?>] <?php echo htmlspecialchars($t['title']); ?></strong> (<code><?php echo htmlspecialchars($t['anatomy']); ?></code>)
                            <pre class="mb-0 mt-1 small text-muted" style="white-space: pre-wrap;"><?php echo htmlspecialchars($t['template_text']); ?></pre>
                        </div>
                    <?php endforeach; ?>
                </div>
            </div>
        </div>
    </div>

    <!-- TAB 3: RADIATION DOSE LOG -->
    <div class="tab-pane fade" id="ris-dose" role="tabpanel">
        <div class="row">
            <div class="col-md-4">
                <div class="card shadow-sm p-3">
                    <h5 class="mb-2"><i class="fa fa-tachometer text-info mr-1"></i> Record Radiation Dose</h5>
                    <form id="formLogDose">
                        <input type="hidden" name="action" value="ris_log_dose">
                        <div class="form-group"><label><strong>Study Accession *</strong></label>
                            <select name="accession_number" class="form-control form-control-sm" required>
                                <?php foreach ($worklist as $w): ?>
                                    <option value="<?php echo htmlspecialchars($w['accession_number']); ?>"><?php echo htmlspecialchars($w['accession_number'] . ' — ' . $w['study_description']); ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="form-group"><label><strong>Dose Area Product (Gy&middot;cm&sup2;)</strong></label><input type="number" step="0.001" name="dose_area_product" class="form-control form-control-sm" placeholder="1.250"></div>
                        <div class="form-group"><label><strong>CTDIvol (mGy)</strong></label><input type="number" step="0.001" name="ctdi_vol" class="form-control form-control-sm" placeholder="45.200"></div>
                        <div class="form-group"><label><strong>Fluoro Time (seconds)</strong></label><input type="number" name="fluoro_time_seconds" class="form-control form-control-sm" placeholder="0"></div>
                        <button type="submit" class="btn btn-info btn-sm btn-block"><i class="fa fa-save mr-1"></i> Save Dose Log</button>
                    </form>
                </div>
            </div>
            <div class="col-md-8">
                <div class="card shadow-sm p-3">
                    <h5 class="mb-3"><i class="fa fa-shield mr-1"></i> Radiation Exposure Compliance Log</h5>
                    <table class="table table-sm table-hover">
                        <thead class="thead-light"><tr><th>Accession</th><th>Patient</th><th>Modality</th><th>DAP (Gy&middot;cm&sup2;)</th><th>CTDIvol (mGy)</th><th>Fluoro (s)</th></tr></thead>
                        <tbody>
                            <?php if (empty($doseLogs)): ?>
                                <tr><td colspan="6" class="text-center text-muted py-4">No radiation dose entries recorded yet.</td></tr>
                            <?php else: ?>
                                <?php foreach ($doseLogs as $dl): ?>
                                    <tr>
                                        <td><code><?php echo htmlspecialchars($dl['accession_number']); ?></code></td>
                                        <td><?php echo htmlspecialchars(trim(($dl['fname'] ?? '') . ' ' . ($dl['lname'] ?? ''))); ?></td>
                                        <td><span class="badge badge-info"><?php echo htmlspecialchars($dl['modality'] ?? ''); ?></span></td>
                                        <td><?php echo $dl['dose_area_product'] !== null ? htmlspecialchars($dl['dose_area_product']) : '—'; ?></td>
                                        <td><?php echo $dl['ctdi_vol'] !== null ? htmlspecialchars($dl['ctdi_vol']) : '—'; ?></td>
                                        <td><?php echo $dl['fluoro_time_seconds'] !== null ? (int)$dl['fluoro_time_seconds'] : '—'; ?></td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>

    <!-- TAB 4: RIS REPORTS -->
    <div class="tab-pane fade" id="ris-reports" role="tabpanel">
        <div class="row">
            <div class="col-md-6">
                <div class="card shadow-sm p-3 mb-3">
                    <h5 class="mb-3">Studies by Modality</h5>
                    <table class="table table-sm table-bordered">
                        <thead class="thead-light"><tr><th>Modality</th><th>Total</th><th>Completed</th></tr></thead>
                        <tbody>
                            <?php foreach ($reports['by_modality'] as $r): ?>
                                <tr><td><strong><?php echo htmlspecialchars($r['modality']); ?></strong></td><td><?php echo (int)$r['total_studies']; ?></td><td><?php echo (int)$r['completed_studies']; ?></td></tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>
            <div class="col-md-6">
                <div class="card shadow-sm p-3 mb-3">
                    <h5 class="mb-3 text-warning">Completed Studies Awaiting Report</h5>
                    <table class="table table-sm table-bordered">
                        <thead class="thead-light"><tr><th>Accession</th><th>Patient</th><th>Study</th></tr></thead>
                        <tbody>
                            <?php if (empty($reports['unreported'])): ?>
                                <tr><td colspan="3" class="text-center text-muted">All completed studies have been reported.</td></tr>
                            <?php else: ?>
                                <?php foreach ($reports['unreported'] as $u): ?>
                                    <tr><td><code><?php echo htmlspecialchars($u['accession_number']); ?></code></td><td><?php echo htmlspecialchars(trim(($u['fname'] ?? '') . ' ' . ($u['lname'] ?? ''))); ?></td><td><?php echo htmlspecialchars($u['study_description']); ?></td></tr>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
</div>

<script>
$(function () {
    function showRisAlert(ok, msg) {
        $('#risAlertBox').removeClass('d-none alert-success alert-danger')
            .addClass(ok ? 'alert-success' : 'alert-danger')
            .html('<strong>' + (ok ? 'Success:' : 'Action Refused:') + '</strong> ' + $('<div>').text(msg).html());
    }

    $('#btnAddRisStudy').on('click', function () {
        var name = prompt('Enter new Study Description to add to the dropdown:');
        if (!name || !name.trim()) return;
        name = name.trim();
        $.post('index.php', { action: 'ris_add_study', study_description: name }, function (res) {
            if (res && res.success) {
                if ($('#risStudyDesc option[value="' + name.replace(/"/g, '\\"') + '"]').length === 0) {
                    $('#risStudyDesc').append($('<option>', { value: name, text: name }));
                }
                $('#risStudyDesc').val(name);
                showRisAlert(true, res.message);
            } else {
                showRisAlert(false, (res && res.error) ? res.error : 'Could not add study.');
            }
        }, 'json');
    });

    $('#risOrderPicker').on('change', function () {
        var opt = $(this).find(':selected');
        if (opt.val()) {
            $('#risPid').val(opt.data('pid'));
            $('#risEncId').val(opt.data('enc'));
            var desc = String(opt.data('desc') || '');
            if (desc) {
                if ($('#risStudyDesc option[value="' + desc.replace(/"/g, '\\"') + '"]').length === 0) {
                    $('#risStudyDesc').append($('<option>', { value: desc, text: desc }));
                }
                $('#risStudyDesc').val(desc);
            }
        }
    });

    $('#risTemplatePicker').on('change', function () {
        if ($(this).val()) {
            $('#risReportText').val($(this).val());
        }
    });

    $('#formSendWorklist, #formPacsConfig, #formRisReport, #formLogDose').on('submit', function (e) {
        e.preventDefault();
        $.post('index.php', $(this).serialize(), function (res) {
            showRisAlert(res.success, res.message || res.error || 'Completed');
            if (res.success) setTimeout(function () { location.reload(); }, 900);
        }, 'json');
    });

    $('.btn-link-study').on('click', function () {
        $.post('index.php', {
            action: 'ris_link_study',
            accession_number: $(this).data('acc')
        }, function (res) {
            showRisAlert(res.success, res.message || res.error);
            if (res.success) setTimeout(function () { location.reload(); }, 900);
        }, 'json');
    });
});
</script>
