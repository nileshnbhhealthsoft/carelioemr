<?php

$sessionAllowWrite = true;
require_once(__DIR__ . "/../../../globals.php");

spl_autoload_register(function ($class) {
    $lisPrefix = 'OpenEMR\\Modules\\CarelioLis\\';
    if (strncmp($lisPrefix, $class, strlen($lisPrefix)) === 0) {
        $rel = str_replace('\\', DIRECTORY_SEPARATOR, substr($class, strlen($lisPrefix))) . '.php';
        $local = __DIR__ . '/src/' . $rel;
        if (file_exists($local)) {
            require_once $local;
            return;
        }
    }

    foreach (['oe-module-carelio-core' => 'OpenEMR\\Modules\\CarelioCore\\', 'oe-module-carelio-cpoe' => 'OpenEMR\\Modules\\CarelioCpoe\\'] as $dir => $prefix) {
        if (strncmp($prefix, $class, strlen($prefix)) === 0) {
            $rel = str_replace('\\', DIRECTORY_SEPARATOR, substr($class, strlen($prefix))) . '.php';
            $file = dirname(__DIR__) . '/' . $dir . '/src/' . $rel;
            if (file_exists($file)) {
                require_once $file;
                return;
            }
        }
    }
});

use OpenEMR\Common\Acl\AclMain;
use OpenEMR\Core\Header;
use OpenEMR\Modules\CarelioLis\Services\LisService;
use OpenEMR\Modules\CarelioCore\Services\PatientContextService;

$isAdmin = AclMain::aclCheckCore('admin', 'super') || AclMain::aclCheckCore('admin', 'practice');
$isLis = $isAdmin || AclMain::aclCheckCore('encounters', 'notes') || AclMain::aclCheckCore('patients', 'med');

if (!$isLis) {
    echo "<h3>Access Denied: Laboratory / Clinical permissions required.</h3>";
    exit;
}

$userId = (int)($_SESSION['authUserID'] ?? 1);
$selectedPid = PatientContextService::resolvePid();
$selectedEncounter = PatientContextService::resolveEncounter();
LisService::ensureSchemaAndDefaults();

if (isset($_POST['action'])) {
    header('Content-Type: application/json');
    try {
        $action = $_POST['action'];
        if ($action === 'lis_collect_specimen') {
            echo json_encode(LisService::collectSpecimen($_POST, $userId));
            exit;
        } elseif ($action === 'lis_update_status') {
            echo json_encode(LisService::updateAccessionStatus((int)($_POST['id'] ?? 0), $_POST['status'] ?? 'RECEIVED_IN_LAB', $_POST['reason'] ?? '', $userId));
            exit;
        } elseif ($action === 'lis_post_result') {
            echo json_encode(LisService::processAnalyzerResult($_POST, $userId));
            exit;
        } elseif ($action === 'lis_add_mapping') {
            echo json_encode(LisService::addTestMapping($_POST));
            exit;
        } elseif ($action === 'lis_save_url') {
            echo json_encode(LisService::saveOpenElISUrl($_POST['openelis_url'] ?? ''));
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
    <title>Carelio Hospital EHR - Laboratory &amp; OpenELIS (LIS)</title>
    <?php Header::setupHeader(['common']); ?>
    <style>
        body { background-color: #f8fafc; }
        .hms-card { background: #fff; border: 1px solid #e2e8f0; border-radius: 8px; box-shadow: 0 1px 3px rgba(0,0,0,0.05); }
        .hms-header { background: linear-gradient(135deg, #0f766e, #115e59); color: #fff; padding: 18px 24px; border-radius: 8px 8px 0 0; }
    </style>
</head>
<body class="p-4">
<div class="container-fluid">
    <div class="hms-card">
        <div class="hms-header d-flex justify-content-between align-items-center">
            <div>
                <h4 class="mb-1"><i class="fa fa-flask mr-2"></i>Carelio Hospital EHR — Laboratory Information System (Module 11: LIS)</h4>
                <p class="mb-0 text-white-50">OpenELIS Global HL7 v2 Integration, Specimen Barcoding, LOINC Crosswalk &amp; Analyzer Results</p>
            </div>
            <span class="badge badge-light px-3 py-2 text-dark font-weight-bold">OpenELIS Global</span>
        </div>
        <div class="p-4">
            <?php echo PatientContextService::renderContextBanner($selectedPid, $selectedEncounter); ?>
            <?php require __DIR__ . '/templates/lis.php'; ?>
            <?php echo PatientContextService::renderGlobalClientEnhancer($selectedPid); ?>
        </div>
    </div>
</div>
</body>
</html>
