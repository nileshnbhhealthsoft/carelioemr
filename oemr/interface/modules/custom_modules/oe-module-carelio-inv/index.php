<?php

$sessionAllowWrite = true;
require_once(__DIR__ . "/../../../globals.php");

spl_autoload_register(function ($class) {
    $invPrefix = 'OpenEMR\\Modules\\CarelioInv\\';
    if (strncmp($invPrefix, $class, strlen($invPrefix)) === 0) {
        $rel = str_replace('\\', DIRECTORY_SEPARATOR, substr($class, strlen($invPrefix))) . '.php';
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
use OpenEMR\Modules\CarelioInv\Services\InvService;

$isAdmin = AclMain::aclCheckCore('admin', 'super') || AclMain::aclCheckCore('admin', 'practice');
$canAccess = $isAdmin || AclMain::aclCheckCore('encounters', 'notes') || AclMain::aclCheckCore('patients', 'demo');

if (!$canAccess) {
    echo "<h3>Access Denied: Inventory / Clinical permissions required.</h3>";
    exit;
}

$userId = (int)($_SESSION['authUserID'] ?? 1);
$selectedPid = (int)($_GET['pid'] ?? 0);
InvService::ensureSchemaAndDefaults();

if (isset($_POST['action'])) {
    header('Content-Type: application/json');
    try {
        $action = $_POST['action'];
        if ($action === 'inv_save_item') {
            echo json_encode(InvService::saveItem($_POST));
            exit;
        } elseif ($action === 'inv_save_vendor') {
            echo json_encode(InvService::saveVendor($_POST));
            exit;
        } elseif ($action === 'inv_create_po') {
            echo json_encode(InvService::createPurchaseOrder($_POST, $userId));
            exit;
        } elseif ($action === 'inv_receive_goods') {
            echo json_encode(InvService::receiveGoods($_POST, $userId));
            exit;
        } elseif ($action === 'inv_create_req') {
            echo json_encode(InvService::createRequisition($_POST, $userId));
            exit;
        } elseif ($action === 'inv_advance_req') {
            echo json_encode(InvService::advanceRequisition((int)($_POST['requisition_id'] ?? 0), $_POST['next_status'] ?? 'APPROVED', $userId));
            exit;
        } elseif ($action === 'inv_stock_action') {
            echo json_encode(InvService::recordStockAction($_POST, $userId));
            exit;
        }
    } catch (\Throwable $e) {
        echo json_encode(['success' => false, 'error' => $e->getMessage()]);
        exit;
    }
}

$stockLevels = InvService::getStockLevels();
$reorderAlerts = InvService::getReorderAlerts();
$requisitions = InvService::getRequisitions();
$purchaseOrders = InvService::getPurchaseOrders();
$goodsReceipts = InvService::getGoodsReceipts();
$movements = InvService::getMovements();
$items = InvService::getItems();
$vendors = InvService::getVendors();
$wards = InvService::getWards();
$patients = InvService::getPatients();
$newUuid = InvService::generateUuid();
?>
<!DOCTYPE html>
<html>
<head>
    <title>Carelio Hospital EHR - Ward Consumables &amp; Hospital Stores (INV)</title>
    <?php Header::setupHeader(['common']); ?>
    <style>
        body { background-color: #f8fafc; }
        .hms-card { background: #fff; border: 1px solid #e2e8f0; border-radius: 8px; box-shadow: 0 1px 3px rgba(0,0,0,0.05); }
        .hms-header { background: linear-gradient(135deg, #475569, #334155); color: #fff; padding: 18px 24px; border-radius: 8px 8px 0 0; }
    </style>
</head>
<body class="p-4">
<div class="container-fluid">
    <div class="hms-card">
        <div class="hms-header d-flex justify-content-between align-items-center flex-wrap">
            <div>
                <h4 class="mb-1"><i class="fa fa-boxes mr-2"></i>Carelio Hospital EHR — Ward Consumables &amp; Hospital Stores (Module 19: INV)</h4>
                <p class="mb-0 text-white-50">Consumable Stock by Store/Ward, Reorder Alerts, Ward Requisitions, Purchase Orders &amp; Idempotent Goods Receipts</p>
            </div>
            <div>
                <span class="badge badge-light px-3 py-2 text-dark font-weight-bold">
                    Items: <?= count($items) ?> | Reorder Alerts: <?= count($reorderAlerts) ?>
                </span>
            </div>
        </div>
        <div class="p-4">
            <?php require __DIR__ . '/templates/inv.php'; ?>
        </div>
    </div>
</div>
</body>
</html>
