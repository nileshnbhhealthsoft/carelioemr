<?php

$sessionAllowWrite = true;
require_once(__DIR__ . "/../../../globals.php");

spl_autoload_register(function ($class) {
    $facPrefix = 'OpenEMR\\Modules\\CarelioFac\\';
    if (strncmp($facPrefix, $class, strlen($facPrefix)) === 0) {
        $rel = str_replace('\\', DIRECTORY_SEPARATOR, substr($class, strlen($facPrefix))) . '.php';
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
use OpenEMR\Modules\CarelioFac\Services\FacService;

$isAdmin = AclMain::aclCheckCore('admin', 'super') || AclMain::aclCheckCore('admin', 'practice');
$canAccess = $isAdmin || AclMain::aclCheckCore('encounters', 'notes');

if (!$canAccess) {
    echo "<h3>Access Denied: Facilities / Clinical permissions required.</h3>";
    exit;
}

$userId = (int)($_SESSION['authUserID'] ?? 1);
FacService::ensureSchemaAndDefaults();

if (isset($_POST['action'])) {
    header('Content-Type: application/json');
    try {
        $action = $_POST['action'];
        if ($action === 'fac_advance_task') {
            echo json_encode(FacService::advanceCleaningTask((int)($_POST['task_id'] ?? 0), $_POST['next_status'] ?? 'INSPECTED', $userId));
            exit;
        } elseif ($action === 'fac_create_wo') {
            echo json_encode(FacService::createWorkOrder($_POST, $userId));
            exit;
        } elseif ($action === 'fac_wo_status') {
            echo json_encode(FacService::updateWorkOrderStatus((int)($_POST['wo_id'] ?? 0), $_POST['status'] ?? 'COMPLETED', $userId));
            exit;
        } elseif ($action === 'fac_save_asset') {
            echo json_encode(FacService::saveAsset($_POST));
            exit;
        } elseif ($action === 'fac_complete_cal') {
            echo json_encode(FacService::completeCalibration((int)($_POST['asset_id'] ?? 0), $userId, $_POST['notes'] ?? ''));
            exit;
        } elseif ($action === 'fac_log_waste') {
            echo json_encode(FacService::logWaste($_POST, $userId));
            exit;
        } elseif ($action === 'fac_checkin_visitor') {
            echo json_encode(FacService::checkInVisitor($_POST, $userId));
            exit;
        } elseif ($action === 'fac_checkout_visitor') {
            echo json_encode(FacService::checkOutVisitor((int)($_POST['visitor_id'] ?? 0)));
            exit;
        } elseif ($action === 'fac_book_vehicle') {
            echo json_encode(FacService::bookVehicle($_POST, $userId));
            exit;
        }
    } catch (\Throwable $e) {
        echo json_encode(['success' => false, 'error' => $e->getMessage()]);
        exit;
    }
}

$tasks = FacService::getCleaningTasks();
$workOrders = FacService::getWorkOrders();
$assets = FacService::getAssets();
$wasteLogs = FacService::getWasteLogs();
$visitors = FacService::getVisitors();
$vehicles = FacService::getVehicleBookings();
$reports = FacService::getFacReports();
?>
<!DOCTYPE html>
<html>
<head>
    <title>Carelio Hospital EHR - Facilities, Biomedical &amp; Work Orders (FAC)</title>
    <?php Header::setupHeader(['common']); ?>
    <style>
        body { background-color: #f8fafc; }
        .hms-card { background: #fff; border: 1px solid #e2e8f0; border-radius: 8px; box-shadow: 0 1px 3px rgba(0,0,0,0.05); }
        .hms-header { background: linear-gradient(135deg, #334155, #1e293b); color: #fff; padding: 18px 24px; border-radius: 8px 8px 0 0; }
    </style>
</head>
<body class="p-4">
<div class="container-fluid">
    <div class="hms-card">
        <div class="hms-header d-flex justify-content-between align-items-center flex-wrap">
            <div>
                <h4 class="mb-1"><i class="fa fa-tools mr-2"></i>Carelio Hospital EHR — Facilities, Biomedical &amp; Work Orders (Module 21: FAC)</h4>
                <p class="mb-0 text-white-50">Housekeeping Cleaning Queue, Hospital Work Orders, Biomedical Calibration, Waste, Security &amp; Fleet</p>
            </div>
            <div>
                <span class="badge badge-light px-3 py-2 text-dark font-weight-bold">
                    Open WOs: <?= (int)$reports['open_wo'] ?> | Due Calibration: <?= (int)$reports['due_maint'] ?> | Pending Cleaning: <?= (int)$reports['pending_clean'] ?>
                </span>
            </div>
        </div>
        <div class="p-4">
            <?php require __DIR__ . '/templates/fac.php'; ?>
        </div>
    </div>
</div>
</body>
</html>
