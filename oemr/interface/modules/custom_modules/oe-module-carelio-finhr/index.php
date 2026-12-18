<?php

$sessionAllowWrite = true;
require_once(__DIR__ . "/../../../globals.php");

spl_autoload_register(function ($class) {
    $finPrefix = 'OpenEMR\\Modules\\CarelioFinHr\\';
    if (strncmp($finPrefix, $class, strlen($finPrefix)) === 0) {
        $rel = str_replace('\\', DIRECTORY_SEPARATOR, substr($class, strlen($finPrefix))) . '.php';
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
use OpenEMR\Modules\CarelioFinHr\Services\FinHrService;

$isAdmin = AclMain::aclCheckCore('admin', 'super') || AclMain::aclCheckCore('admin', 'practice');
$canAccess = $isAdmin || AclMain::aclCheckCore('encounters', 'notes');

if (!$canAccess) {
    echo "<h3>Access Denied: Finance / HR / Admin permissions required.</h3>";
    exit;
}

$userId = (int)($_SESSION['authUserID'] ?? 1);
FinHrService::ensureSchemaAndDefaults();

if (isset($_GET['export_erp'])) {
    $id = (int)$_GET['export_erp'];
    $row = sqlQuery("SELECT batch_uuid, export_type, payload_json FROM hms_erp_export WHERE export_id = ? LIMIT 1", [$id]);
    if ($row) {
        if (ob_get_level()) {
            ob_end_clean();
        }
        ini_set('display_errors', '0');
        header('Content-Type: application/json; charset=utf-8');
        header('Content-Disposition: attachment; filename="carelio_erp_' . strtolower($row['export_type']) . '_' . $row['batch_uuid'] . '.json"');
        echo json_encode(json_decode($row['payload_json'], true), JSON_PRETTY_PRINT);
        exit;
    }
}

if (isset($_POST['action'])) {
    header('Content-Type: application/json');
    try {
        $action = $_POST['action'];
        if ($action === 'finhr_save_cred') {
            echo json_encode(FinHrService::saveCredential($_POST, $userId));
            exit;
        } elseif ($action === 'finhr_check_lic') {
            $check = FinHrService::checkProviderLicence((int)($_POST['user_id'] ?? 0));
            echo json_encode(['success' => true, 'check' => $check]);
            exit;
        } elseif ($action === 'finhr_assign_roster') {
            echo json_encode(FinHrService::assignRosterShift($_POST, $userId));
            exit;
        } elseif ($action === 'finhr_gen_payroll') {
            echo json_encode(FinHrService::generatePayrollRun($_POST['period_start'] ?? date('Y-m-01'), $_POST['period_end'] ?? date('Y-m-d'), (float)($_POST['hourly_rate'] ?? 45.0), $userId));
            exit;
        } elseif ($action === 'finhr_export_erp') {
            echo json_encode(FinHrService::exportToCarelioErp($_POST['export_type'] ?? 'BILLING_CHARGES', $userId));
            exit;
        }
    } catch (\Throwable $e) {
        echo json_encode(['success' => false, 'error' => $e->getMessage()]);
        exit;
    }
}

$credentials = FinHrService::getCredentials();
$rosters = FinHrService::getRosterShifts();
$payrolls = FinHrService::getPayrollRuns();
$erpExports = FinHrService::getErpExports();
$users = FinHrService::getUsers();
$wards = FinHrService::getWards();
$reports = FinHrService::getFinHrReports();
?>
<!DOCTYPE html>
<html>
<head>
    <title>Carelio Hospital EHR - Finance, Payroll &amp; Carelio ERP (FIN/HR)</title>
    <?php Header::setupHeader(['common']); ?>
    <style>
        body { background-color: #f8fafc; }
        .hms-card { background: #fff; border: 1px solid #e2e8f0; border-radius: 8px; box-shadow: 0 1px 3px rgba(0,0,0,0.05); }
        .hms-header { background: linear-gradient(135deg, #0f172a, #1e3a8a); color: #fff; padding: 18px 24px; border-radius: 8px 8px 0 0; }
    </style>
</head>
<body class="p-4">
<div class="container-fluid">
    <div class="hms-card">
        <div class="hms-header d-flex justify-content-between align-items-center flex-wrap">
            <div>
                <h4 class="mb-1"><i class="fa fa-coins mr-2"></i>Carelio Hospital EHR — Finance, Payroll &amp; Carelio ERP (Module 23: FIN/HR)</h4>
                <p class="mb-0 text-white-50">Practitioner Licence Expiry Gate, Nursing Rosters → ADT Staffed Beds, Payroll &amp; Carelio ERP Ledger Bridge</p>
            </div>
            <div>
                <span class="badge badge-light px-3 py-2 text-dark font-weight-bold">
                    Expiring/Lapsed Licences: <?= (int)$reports['expiring_licences'] ?> | Today's Shifts: <?= (int)$reports['shifts_today'] ?> | ERP Batches: <?= (int)$reports['erp_batches'] ?>
                </span>
            </div>
        </div>
        <div class="p-4">
            <?php require __DIR__ . '/templates/finhr.php'; ?>
        </div>
    </div>
</div>
</body>
</html>
