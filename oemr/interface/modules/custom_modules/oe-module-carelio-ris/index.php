<?php

$sessionAllowWrite = true;
require_once(__DIR__ . "/../../../globals.php");

spl_autoload_register(function ($class) {
    $risPrefix = 'OpenEMR\\Modules\\CarelioRis\\';
    if (strncmp($risPrefix, $class, strlen($risPrefix)) === 0) {
        $rel = str_replace('\\', DIRECTORY_SEPARATOR, substr($class, strlen($risPrefix))) . '.php';
        $local = __DIR__ . '/src/' . $rel;
        if (file_exists($local)) {
            require_once $local;
            return;
        }
    }

    $corePrefix = 'OpenEMR\\Modules\\CarelioCore\\';
    if (strncmp($corePrefix, $class, strlen($corePrefix)) === 0) {
        $rel = str_replace('\\', DIRECTORY_SEPARATOR, substr($class, strlen($corePrefix))) . '.php';
        $coreFile = dirname(__DIR__) . '/oe-module-carelio-core/src/' . $rel;
        if (file_exists($coreFile)) {
            require_once $coreFile;
        }
    }
});

use OpenEMR\Common\Acl\AclMain;
use OpenEMR\Core\Header;
use OpenEMR\Modules\CarelioRis\Services\RisService;
use OpenEMR\Modules\CarelioCore\Services\PatientContextService;

$isAdmin = AclMain::aclCheckCore('admin', 'super') || AclMain::aclCheckCore('admin', 'practice');
$isRis = $isAdmin || AclMain::aclCheckCore('encounters', 'notes') || AclMain::aclCheckCore('patients', 'med');

if (!$isRis) {
    echo "<h3>Access Denied: Radiology / Clinical permissions required.</h3>";
    exit;
}

$userId = (int)($_SESSION['authUserID'] ?? 1);
$selectedPid = PatientContextService::resolvePid();
$selectedEncounter = PatientContextService::resolveEncounter();
RisService::ensureSchemaAndDefaults($userId);

if (isset($_POST['action'])) {
    header('Content-Type: application/json');
    try {
        $action = $_POST['action'];
        if ($action === 'ris_send_worklist') {
            echo json_encode(RisService::sendToWorklist($_POST, $userId));
            exit;
        } elseif ($action === 'ris_link_study') {
            echo json_encode(RisService::linkCompletedStudy($_POST, $userId));
            exit;
        } elseif ($action === 'ris_log_dose') {
            echo json_encode(RisService::logRadiationDose($_POST, $userId));
            exit;
        } elseif ($action === 'ris_submit_report') {
            echo json_encode(RisService::submitRadiologyReport($_POST, $userId));
            exit;
        } elseif ($action === 'ris_save_config') {
            echo json_encode(RisService::savePacsConfig($_POST['orthanc_url'] ?? '', $_POST['ohif_url'] ?? ''));
            exit;
        } elseif ($action === 'ris_add_study') {
            echo json_encode(RisService::addStudyDescription($_POST['study_description'] ?? ''));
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
    <title>Carelio Hospital EHR - Radiology &amp; PACS (RIS)</title>
    <?php Header::setupHeader(['common']); ?>
    <style>
        body { background-color: #f8fafc; }
        .hms-card { background: #fff; border: 1px solid #e2e8f0; border-radius: 8px; box-shadow: 0 1px 3px rgba(0,0,0,0.05); }
        .hms-header { background: linear-gradient(135deg, #0369a1, #075985); color: #fff; padding: 18px 24px; border-radius: 8px 8px 0 0; }
    </style>
</head>
<body class="p-4">
<div class="container-fluid">
    <div class="hms-card">
        <div class="hms-header d-flex justify-content-between align-items-center">
            <div>
                <h4 class="mb-1"><i class="fa fa-film mr-2"></i>Carelio Hospital EHR — Radiology &amp; PACS (Module 10: RIS)</h4>
                <p class="mb-0 text-white-50">DICOM Modality Worklist, Diagnostic Image Viewer, Structured Reporting &amp; Radiation Dose Log</p>
            </div>
            <span class="badge badge-light px-3 py-2 text-dark font-weight-bold">Carelio PACS</span>
        </div>
        <div class="p-4">
            <?php echo PatientContextService::renderContextBanner($selectedPid, $selectedEncounter); ?>
            <?php require __DIR__ . '/templates/ris.php'; ?>
            <?php echo PatientContextService::renderGlobalClientEnhancer($selectedPid); ?>
        </div>
    </div>
</div>
</body>
</html>
