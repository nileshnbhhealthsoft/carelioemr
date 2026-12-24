<?php

$sessionAllowWrite = true;
require_once(__DIR__ . "/../../../globals.php");

spl_autoload_register(function ($class) {
    $billPrefix = 'OpenEMR\\Modules\\CarelioBill\\';
    if (strncmp($billPrefix, $class, strlen($billPrefix)) === 0) {
        $rel = str_replace('\\', DIRECTORY_SEPARATOR, substr($class, strlen($billPrefix))) . '.php';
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
use OpenEMR\Modules\CarelioBill\Services\BillingService;
use OpenEMR\Modules\CarelioCore\Services\PatientContextService;

$isAdmin = AclMain::aclCheckCore('admin', 'super') || AclMain::aclCheckCore('admin', 'practice');
$isBiller = $isAdmin || AclMain::aclCheckCore('acct', 'bill') || AclMain::aclCheckCore('acct', 'eob') || AclMain::aclCheckCore('patients', 'demo');
$selectedPid = PatientContextService::resolvePid();
$selectedEncounter = PatientContextService::resolveEncounter();

if (!$isBiller) {
    echo "<h3>Access Denied: Billing / Accounting permissions required.</h3>";
    exit;
}

$userId = (int)($_SESSION['authUserID'] ?? 1);
BillingService::ensureSchemaAndDefaults($userId);

if (isset($_POST['action'])) {
    header('Content-Type: application/json');
    try {
        $action = $_POST['action'];
        if ($action === 'bill_post_charge') {
            echo json_encode(BillingService::postChargeEvent($_POST, $userId));
            exit;
        } elseif ($action === 'bill_apply_package') {
            echo json_encode(BillingService::applyPackageToEncounter(
                (int)($_POST['package_id'] ?? 0),
                (int)($_POST['pid'] ?? 0),
                (int)($_POST['encounter_id'] ?? 0),
                $userId,
                trim($_POST['charge_uuid'] ?? '')
            ));
            exit;
        } elseif ($action === 'bill_create_service') {
            echo json_encode(BillingService::createService($_POST, $userId));
            exit;
        } elseif ($action === 'bill_toggle_service') {
            echo json_encode(BillingService::toggleServiceStatus((int)$_POST['service_id'], (int)$_POST['is_active']));
            exit;
        } elseif ($action === 'bill_create_package') {
            echo json_encode(BillingService::createPackage($_POST, $userId));
            exit;
        } elseif ($action === 'bill_encounter_summary') {
            echo json_encode(['success' => true, 'summary' => BillingService::getEncounterBillingSummary((int)($_POST['encounter_id'] ?? 0))]);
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
    <title>Carelio Hospital EHR - Hospital Billing (BILL)</title>
    <?php Header::setupHeader(['common']); ?>
    <style>
        body { background-color: #f8fafc; }
        .hms-card { background: #fff; border: 1px solid #e2e8f0; border-radius: 8px; box-shadow: 0 1px 3px rgba(0,0,0,0.05); }
        .hms-header { background: linear-gradient(135deg, #059669, #047857); color: #fff; padding: 18px 24px; border-radius: 8px 8px 0 0; }
    </style>
</head>
<body class="p-4">
<div class="container-fluid">
    <div class="hms-card">
        <div class="hms-header d-flex justify-content-between align-items-center">
            <div>
                <h4 class="mb-1"><i class="fa fa-money mr-2"></i>Carelio Hospital EHR — Inpatient Billing, Packages &amp; Pricing (Module 6: BILL)</h4>
                <p class="mb-0 text-white-50">SNOMED CT Fee Schedule, Bundled Hospital Packages &amp; UUID Charge Deduplication Ledger</p>
            </div>
            <span class="badge badge-light px-3 py-2 text-dark font-weight-bold">Carelio Hospital EHR</span>
        </div>
        <div class="p-4">
            <?php echo PatientContextService::renderContextBanner($selectedPid, $selectedEncounter); ?>
            <?php require __DIR__ . '/templates/billing.php'; ?>
            <?php echo PatientContextService::renderGlobalClientEnhancer($selectedPid); ?>
        </div>
    </div>
</div>
</body>
</html>
