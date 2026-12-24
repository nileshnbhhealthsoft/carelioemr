<?php

$sessionAllowWrite = true;
require_once(__DIR__ . "/../../../globals.php");

spl_autoload_register(function ($class) {
    $prefix = 'OpenEMR\\Modules\\ClinicSetup\\';
    if (strncmp($prefix, $class, strlen($prefix)) === 0) {
        $file = __DIR__ . '/src/' . str_replace('\\', DIRECTORY_SEPARATOR, substr($class, strlen($prefix))) . '.php';
        if (file_exists($file)) {
            require_once $file;
        }
    }
});

use OpenEMR\Common\Acl\AclMain;
use OpenEMR\Core\Header;
use OpenEMR\Modules\ClinicSetup\Services\ClinicSetupService;

$isAuthorized = AclMain::aclCheckCore('admin', 'super') || AclMain::aclCheckCore('admin', 'practice') || AclMain::aclCheckCore('admin', 'users');
if (!$isAuthorized) {
    echo "<h3>Access Denied: Clinic Administrator permissions required.</h3>";
    exit;
}

if (isset($_POST['action'])) {
    header('Content-Type: application/json');
    try {
        $action = $_POST['action'];
        $userId = (int)($_SESSION['authUserID'] ?? 1);
        if ($action === 'upload_logo') {
            echo json_encode(ClinicSetupService::uploadLogo((string)($_POST['slot'] ?? 'all'), $_FILES['logo_file'] ?? null));
            exit;
        } elseif ($action === 'save_profile') {
            echo json_encode(ClinicSetupService::saveClinicProfile($_POST, $userId));
            exit;
        } elseif ($action === 'upload_template') {
            echo json_encode(ClinicSetupService::uploadTemplate($_POST, $_FILES['template_file'] ?? null, $userId));
            exit;
        } elseif ($action === 'delete_template') {
            echo json_encode(ClinicSetupService::deleteTemplate((int)($_POST['id'] ?? 0)));
            exit;
        }
    } catch (\Throwable $e) {
        echo json_encode(['success' => false, 'error' => $e->getMessage()]);
        exit;
    }
}
?>
<!DOCTYPE html>
<html>
<head>
    <title>CarelioEMR - Clinic Setup (Logos &amp; PDF Templates)</title>
    <?php Header::setupHeader(['common']); ?>
    <style>
        body { background-color: #f8fafc; }
        .setup-card { background: #fff; border: 1px solid #e2e8f0; border-radius: 8px; box-shadow: 0 1px 3px rgba(0,0,0,0.05); }
        .setup-header { background: linear-gradient(135deg, #2563eb, #1d4ed8); color: #fff; padding: 18px 24px; border-radius: 8px 8px 0 0; }
        .logo-preview-box { height: 70px; display: flex; align-items: center; justify-content: center; background: #f1f5f9; border: 1px dashed #cbd5e1; border-radius: 6px; padding: 8px; }
        .logo-preview-box img { max-height: 54px; max-width: 100%; object-fit: contain; }
    </style>
</head>
<body class="p-4">
<div class="container-fluid">
    <div class="setup-card">
        <div class="setup-header d-flex justify-content-between align-items-center">
            <div>
                <h4 class="mb-1"><i class="fa fa-paint-brush mr-2"></i>Clinic Self-Service Setup — Branding, Logos &amp; PDF Templates</h4>
                <p class="mb-0 text-white-50">Upload your clinic logo (login screen &amp; menu bar) and prescription/PDF templates without server access.</p>
            </div>
            <span class="badge badge-light px-3 py-2 text-dark font-weight-bold">Site: <?php echo htmlspecialchars(ClinicSetupService::getSiteId()); ?></span>
        </div>
        <div class="p-4">
            <?php require __DIR__ . '/templates/clinic_setup.php'; ?>
        </div>
    </div>
</div>
</body>
</html>
