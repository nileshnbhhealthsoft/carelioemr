<?php

$sessionAllowWrite = true;
require_once(__DIR__ . "/../../../globals.php");

spl_autoload_register(function ($class) {
    $emarPrefix = 'OpenEMR\\Modules\\CarelioEmar\\';
    if (strncmp($emarPrefix, $class, strlen($emarPrefix)) === 0) {
        $rel = str_replace('\\', DIRECTORY_SEPARATOR, substr($class, strlen($emarPrefix))) . '.php';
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
use OpenEMR\Modules\CarelioEmar\Services\EmarService;
use OpenEMR\Modules\CarelioCore\Services\PatientContextService;

$isAdmin = AclMain::aclCheckCore('admin', 'super') || AclMain::aclCheckCore('admin', 'practice');
$canAccess = $isAdmin || AclMain::aclCheckCore('encounters', 'notes') || AclMain::aclCheckCore('patients', 'med');

if (!$canAccess) {
    echo "<h3>Access Denied: Nursing / Medication Administration permissions required.</h3>";
    exit;
}

$userId = (int)($_SESSION['authUserID'] ?? 1);
$selectedPid = PatientContextService::resolvePid();
$selectedEncounter = PatientContextService::resolveEncounter();
EmarService::ensureSchemaAndDefaults();

if (isset($_POST['action'])) {
    header('Content-Type: application/json');
    try {
        $action = $_POST['action'];
        if ($action === 'emar_sync_rx') {
            echo json_encode(EmarService::generateScheduleFromPrescriptions((int)($_POST['pid'] ?? 0)));
            exit;
        } elseif ($action === 'emar_administer') {
            echo json_encode(EmarService::administerMedication($_POST, $userId));
            exit;
        } elseif ($action === 'emar_calc_bsa') {
            echo json_encode(EmarService::calculateAndSaveBsa((int)($_POST['pid'] ?? 0), (float)($_POST['weight_kg'] ?? 0), (float)($_POST['height_cm'] ?? 0), $userId));
            exit;
        } elseif ($action === 'emar_save_recon') {
            echo json_encode(EmarService::saveReconciliation($_POST, $userId));
            exit;
        }
    } catch (\Throwable $e) {
        echo json_encode(['success' => false, 'error' => $e->getMessage()]);
        exit;
    }
}

$schedule = EmarService::getScheduleGrid($selectedPid);
$admins = EmarService::getAdministrations($selectedPid);
$bsaList = EmarService::getBsaHistory($selectedPid);
$recons = EmarService::getReconciliations($selectedPid);
$reports = EmarService::getEmarReports();
$patients = PatientContextService::getCompactPatientList($selectedPid, 25);
$clinicians = EmarService::getClinicians();
?>
<!DOCTYPE html>
<html>
<head>
    <title>Carelio Hospital EHR - Electronic Medication Administration Record (eMAR)</title>
    <?php Header::setupHeader(['common']); ?>
    <style>
        body { background-color: #f8fafc; }
        .hms-card { background: #fff; border: 1px solid #e2e8f0; border-radius: 8px; box-shadow: 0 1px 3px rgba(0,0,0,0.05); }
        .hms-header { background: linear-gradient(135deg, #047857, #065f46); color: #fff; padding: 18px 24px; border-radius: 8px 8px 0 0; }
        @media print { .no-print { display: none !important; } }
    </style>
</head>
<body class="p-4">
<div class="container-fluid">
    <div class="hms-card">
        <div class="hms-header d-flex justify-content-between align-items-center flex-wrap no-print">
            <div>
                <h4 class="mb-1"><i class="fa fa-pills mr-2"></i>Carelio Hospital EHR — Electronic Medication Administration Record (Module 15: eMAR)</h4>
                <p class="mb-0 text-white-50">Shift MAR Grid, Bedside Barcode Verification, High-Risk Dual Sign-Off, Mosteller BSA &amp; Med Reconciliation</p>
            </div>
            <div>
                <span class="badge badge-light px-3 py-2 text-dark font-weight-bold">
                    Given: <?= (int)($reports['by_action']['GIVEN'] ?? 0) ?> | Dual Checks: <?= (int)$reports['double_checks'] ?>
                </span>
            </div>
        </div>
        <div class="p-4">
            <?php echo PatientContextService::renderContextBanner($selectedPid, $selectedEncounter); ?>
            <?php require __DIR__ . '/templates/emar.php'; ?>
            <?php echo PatientContextService::renderGlobalClientEnhancer($selectedPid); ?>
        </div>
    </div>
</div>
</body>
</html>
