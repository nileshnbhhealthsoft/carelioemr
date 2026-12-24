<?php
use OpenEMR\Modules\ClinicSetup\Services\ClinicSetupService;

$logos = ClinicSetupService::getLogoStatuses();
$profile = ClinicSetupService::getClinicProfile();
$templates = ClinicSetupService::getTemplates();
?>

<div id="setupAlert" class="alert d-none mb-3" role="alert"></div>

<ul class="nav nav-tabs mb-4" role="tablist">
    <li class="nav-item">
        <a class="nav-link active font-weight-bold" data-toggle="tab" href="#tab-branding" role="tab">
            <i class="fa fa-image mr-1"></i> Branding &amp; Logos
        </a>
    </li>
    <li class="nav-item">
        <a class="nav-link font-weight-bold" data-toggle="tab" href="#tab-templates" role="tab">
            <i class="fa fa-file-pdf-o mr-1"></i> Prescription &amp; PDF Templates (<?php echo count($templates); ?>)
        </a>
    </li>
</ul>

<div class="tab-content">
    <!-- TAB 1: BRANDING & LOGOS -->
    <div class="tab-pane fade show active" id="tab-branding" role="tabpanel">
        <div class="row">
            <div class="col-md-5">
                <div class="card shadow-sm p-3 mb-4">
                    <h5 class="mb-2 text-primary"><i class="fa fa-upload mr-1"></i> Upload Clinic Logo</h5>
                    <p class="small text-muted">Allowed formats: PNG, SVG, JPG, ICO (max 2 MB). Selecting <strong>All Logo Slots</strong> updates Login, Left-Hand/Top Menu, and Portal at once.</p>
                    <form id="formUploadLogo" enctype="multipart/form-data">
                        <input type="hidden" name="action" value="upload_logo">
                        <div class="form-group">
                            <label><strong>Target Placement *</strong></label>
                            <select name="slot" class="form-control form-control-sm" required>
                                <option value="all">All Logo Slots (Login + Menu + Portal)</option>
                                <option value="login">Login Page Logo Only</option>
                                <option value="menu">Left-Hand / Top Menu Logo Only</option>
                                <option value="portal_login">Patient Portal Login Logo</option>
                                <option value="portal_menu">Patient Portal Header Logo</option>
                                <option value="favicon">Browser Favicon (.ico / .png)</option>
                            </select>
                        </div>
                        <div class="form-group">
                            <label><strong>Logo Image File *</strong></label>
                            <input type="file" name="logo_file" class="form-control-file" accept=".png,.svg,.jpg,.jpeg,.ico" required>
                        </div>
                        <button type="submit" class="btn btn-primary btn-sm btn-block font-weight-bold">
                            <i class="fa fa-check-circle mr-1"></i> Upload &amp; Apply Logo
                        </button>
                    </form>
                </div>

                <div class="card shadow-sm p-3">
                    <h5 class="mb-2 text-dark"><i class="fa fa-hospital-o mr-1"></i> Clinic Identity &amp; Rx Header</h5>
                    <form id="formClinicProfile">
                        <input type="hidden" name="action" value="save_profile">
                        <div class="form-group">
                            <label class="small font-weight-bold">Clinic Display Name</label>
                            <input type="text" name="clinic_name" class="form-control form-control-sm" value="<?php echo htmlspecialchars($profile['clinic_name'] ?? ''); ?>" placeholder="e.g. Sunrise Family Clinic">
                        </div>
                        <div class="form-row">
                            <div class="form-group col-md-6">
                                <label class="small font-weight-bold">Clinic Phone</label>
                                <input type="text" name="clinic_phone" class="form-control form-control-sm" value="<?php echo htmlspecialchars($profile['clinic_phone'] ?? ''); ?>">
                            </div>
                            <div class="form-group col-md-6">
                                <label class="small font-weight-bold">Tagline</label>
                                <input type="text" name="clinic_tagline" class="form-control form-control-sm" value="<?php echo htmlspecialchars($profile['clinic_tagline'] ?? ''); ?>">
                            </div>
                        </div>
                        <div class="form-group">
                            <label class="small font-weight-bold">Clinic Address</label>
                            <input type="text" name="clinic_address" class="form-control form-control-sm" value="<?php echo htmlspecialchars($profile['clinic_address'] ?? ''); ?>">
                        </div>
                        <div class="form-group">
                            <label class="small font-weight-bold">Prescription / PDF Header Text</label>
                            <textarea name="rx_header_text" class="form-control form-control-sm" rows="2" placeholder="Optional header line printed on prescriptions/PDFs"><?php echo htmlspecialchars($profile['rx_header_text'] ?? ''); ?></textarea>
                        </div>
                        <div class="form-group">
                            <label class="small font-weight-bold">Prescription / PDF Footer Text</label>
                            <textarea name="rx_footer_text" class="form-control form-control-sm" rows="2" placeholder="Optional footer / disclaimer on prescriptions/PDFs"><?php echo htmlspecialchars($profile['rx_footer_text'] ?? ''); ?></textarea>
                        </div>
                        <button type="submit" class="btn btn-success btn-sm btn-block font-weight-bold">
                            <i class="fa fa-save mr-1"></i> Save Clinic Branding Details
                        </button>
                    </form>
                </div>
            </div>

            <div class="col-md-7">
                <div class="card shadow-sm p-3">
                    <h5 class="mb-3"><i class="fa fa-eye mr-1"></i> Active Clinic Logos (Site: <code><?php echo htmlspecialchars(ClinicSetupService::getSiteId()); ?></code>)</h5>
                    <div class="row">
                        <?php foreach ($logos as $logo): ?>
                            <div class="col-md-6 mb-3">
                                <div class="border rounded p-2 h-100">
                                    <div class="font-weight-bold small mb-1"><?php echo htmlspecialchars($logo['label']); ?></div>
                                    <div class="logo-preview-box mb-2">
                                        <?php if ($logo['url']): ?>
                                            <img src="<?php echo htmlspecialchars($logo['url']); ?>" alt="<?php echo htmlspecialchars($logo['label']); ?>">
                                        <?php else: ?>
                                            <span class="text-muted small">No custom file</span>
                                        <?php endif; ?>
                                    </div>
                                    <small class="text-muted d-block"><?php echo htmlspecialchars($logo['desc']); ?></small>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- TAB 2: PRESCRIPTION & PDF TEMPLATES -->
    <div class="tab-pane fade" id="tab-templates" role="tabpanel">
        <div class="row">
            <div class="col-md-4">
                <div class="card shadow-sm p-3">
                    <h5 class="mb-2 text-primary"><i class="fa fa-file-text-o mr-1"></i> Upload Prescription / PDF Template</h5>
                    <p class="small text-muted">Upload clinic prescription templates, PDF letterheads, or clinician signature stamps. DOCX/ODT/HTML files are also placed in OpenEMR's <code>doctemplates</code> folder automatically.</p>
                    <form id="formUploadTemplate" enctype="multipart/form-data">
                        <input type="hidden" name="action" value="upload_template">
                        <div class="form-group">
                            <label class="small font-weight-bold">Template Type *</label>
                            <select name="template_type" class="form-control form-control-sm" required>
                                <option value="prescription">Prescription (Rx) Template</option>
                                <option value="pdf_header">PDF Header / Footer</option>
                                <option value="letterhead">Clinic Letterhead</option>
                                <option value="signature">Doctor Signature / Stamp</option>
                                <option value="other">Other Document Template</option>
                            </select>
                        </div>
                        <div class="form-group">
                            <label class="small font-weight-bold">Template Name *</label>
                            <input type="text" name="template_name" class="form-control form-control-sm" placeholder="e.g. Standard Clinic Rx Pad" required>
                        </div>
                        <div class="form-group">
                            <label class="small font-weight-bold">Template File (PDF, DOCX, ODT, HTML, PNG, JPG) *</label>
                            <input type="file" name="template_file" class="form-control-file" accept=".pdf,.docx,.odt,.html,.htm,.png,.jpg,.jpeg,.svg" required>
                        </div>
                        <button type="submit" class="btn btn-primary btn-sm btn-block font-weight-bold">
                            <i class="fa fa-upload mr-1"></i> Upload Template
                        </button>
                    </form>
                </div>
            </div>

            <div class="col-md-8">
                <div class="card shadow-sm p-3">
                    <h5 class="mb-3"><i class="fa fa-folder-open mr-1"></i> Uploaded Clinic Templates</h5>
                    <table class="table table-sm table-hover">
                        <thead class="thead-light">
                            <tr>
                                <th>Name</th>
                                <th>Type</th>
                                <th>File Path</th>
                                <th>Uploaded</th>
                                <th class="text-right">Action</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (empty($templates)): ?>
                                <tr><td colspan="5" class="text-center text-muted py-4">No custom prescription or PDF templates uploaded yet.</td></tr>
                            <?php else: ?>
                                <?php foreach ($templates as $t): ?>
                                    <tr>
                                        <td><strong><?php echo htmlspecialchars($t['template_name']); ?></strong></td>
                                        <td><span class="badge badge-info"><?php echo htmlspecialchars(strtoupper($t['template_type'])); ?></span></td>
                                        <td><code class="small"><?php echo htmlspecialchars($t['file_path']); ?></code></td>
                                        <td><small class="text-muted"><?php echo htmlspecialchars($t['created_at']); ?></small></td>
                                        <td class="text-right">
                                            <button type="button" class="btn btn-xs btn-outline-danger btn-del-tpl" data-id="<?php echo (int)$t['id']; ?>">
                                                <i class="fa fa-trash"></i> Delete
                                            </button>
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
</div>

<script>
$(function () {
    function showSetupAlert(ok, msg) {
        $('#setupAlert').removeClass('d-none alert-success alert-danger')
            .addClass(ok ? 'alert-success' : 'alert-danger')
            .html('<strong>' + (ok ? 'Success:' : 'Error:') + '</strong> ' + $('<div>').text(msg).html());
    }

    $('#formUploadLogo, #formUploadTemplate').on('submit', function (e) {
        e.preventDefault();
        var fd = new FormData(this);
        var $btn = $(this).find('button[type="submit"]');
        $btn.prop('disabled', true);
        $.ajax({
            url: 'index.php',
            type: 'POST',
            data: fd,
            processData: false,
            contentType: false,
            dataType: 'json',
            success: function (res) {
                $btn.prop('disabled', false);
                showSetupAlert(res.success, res.message || res.error || 'Done');
                if (res.success) setTimeout(function () { location.reload(); }, 900);
            },
            error: function (xhr) {
                $btn.prop('disabled', false);
                showSetupAlert(false, 'Upload failed (HTTP ' + xhr.status + ').');
            }
        });
    });

    $('#formClinicProfile').on('submit', function (e) {
        e.preventDefault();
        $.post('index.php', $(this).serialize(), function (res) {
            showSetupAlert(res.success, res.message || res.error || 'Saved');
        }, 'json').fail(function (xhr) {
            showSetupAlert(false, 'Save failed (HTTP ' + xhr.status + ').');
        });
    });

    $('.btn-del-tpl').on('click', function () {
        if (!confirm('Delete this uploaded template?')) return;
        $.post('index.php', { action: 'delete_template', id: $(this).data('id') }, function (res) {
            showSetupAlert(res.success, res.message || res.error);
            if (res.success) setTimeout(function () { location.reload(); }, 700);
        }, 'json');
    });
});
</script>
