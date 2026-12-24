<?php

$sessionAllowWrite = true;
require_once(__DIR__ . "/../../../globals.php");

spl_autoload_register(function ($class) {
    $phmPrefix = 'OpenEMR\\Modules\\CarelioPhm\\';
    if (strncmp($phmPrefix, $class, strlen($phmPrefix)) === 0) {
        $rel = str_replace('\\', DIRECTORY_SEPARATOR, substr($class, strlen($phmPrefix))) . '.php';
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
use OpenEMR\Modules\CarelioPhm\Services\PharmacyService;
use OpenEMR\Modules\CarelioCore\Services\PatientContextService;

$isAdmin = AclMain::aclCheckCore('admin', 'super') || AclMain::aclCheckCore('admin', 'practice');
$isPharmacy = $isAdmin || AclMain::aclCheckCore('patients', 'med') || AclMain::aclCheckCore('patients', 'rx') || AclMain::aclCheckCore('encounters', 'notes');
$selectedPid = PatientContextService::resolvePid();
$selectedEncounter = PatientContextService::resolveEncounter();

if (!$isPharmacy) {
    echo "<h3>Access Denied: Pharmacy / Medication permissions required.</h3>";
    exit;
}

$userId = (int)($_SESSION['authUserID'] ?? 1);
PharmacyService::ensureSchemaAndDefaults($userId);

if (isset($_POST['action'])) {
    header('Content-Type: application/json');
    try {
        $action = $_POST['action'];
        if ($action === 'phm_controlled_tx') {
            echo json_encode(PharmacyService::recordControlledTransaction($_POST, $userId));
            exit;
        } elseif ($action === 'phm_add_local_drug') {
            echo json_encode(PharmacyService::addLocalDrug($_POST, $userId));
            exit;
        } elseif ($action === 'phm_add_interaction') {
            echo json_encode(PharmacyService::addInteractionRule($_POST));
            exit;
        } elseif ($action === 'phm_check_pair') {
            echo json_encode(PharmacyService::checkPairInteraction((int)($_POST['cui1'] ?? 0), (int)($_POST['cui2'] ?? 0)));
            exit;
        } elseif ($action === 'phm_check_patient') {
            echo json_encode(PharmacyService::checkPatientInteractions((int)($_POST['pid'] ?? 0)));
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
    <title>Carelio Hospital EHR - Pharmacy &amp; Controlled Substances (PHM)</title>
    <?php Header::setupHeader(['common']); ?>
    <style>
        body { background-color: #f8fafc; }
        .hms-card { background: #fff; border: 1px solid #e2e8f0; border-radius: 8px; box-shadow: 0 1px 3px rgba(0,0,0,0.05); }
        .hms-header { background: linear-gradient(135deg, #4f46e5, #4338ca); color: #fff; padding: 18px 24px; border-radius: 8px 8px 0 0; }
    </style>
</head>
<body class="p-4">
<div class="container-fluid">
    <div class="hms-card">
        <div class="hms-header d-flex justify-content-between align-items-center">
            <div>
                <h4 class="mb-1"><i class="fa fa-medkit mr-2"></i>Carelio Hospital EHR — Inpatient Pharmacy &amp; Controlled Substances (Module 7: PHM)</h4>
                <p class="mb-0 text-white-50">Dual-Signature Narcotics Safe Ledger, Local Caribbean Drug Crosswalk &amp; Drug-Drug Interaction Checker</p>
            </div>
            <span class="badge badge-light px-3 py-2 text-dark font-weight-bold">Carelio Hospital EHR</span>
        </div>
        <div class="p-4">
            <?php echo PatientContextService::renderContextBanner($selectedPid, $selectedEncounter); ?>
            <?php require __DIR__ . '/templates/pharmacy.php'; ?>
            <?php echo PatientContextService::renderGlobalClientEnhancer($selectedPid); ?>
        </div>
    </div>
</div>
</body>
</html>
