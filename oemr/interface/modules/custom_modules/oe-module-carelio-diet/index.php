<?php

$sessionAllowWrite = true;
require_once(__DIR__ . "/../../../globals.php");

spl_autoload_register(function ($class) {
    $dietPrefix = 'OpenEMR\\Modules\\CarelioDiet\\';
    if (strncmp($dietPrefix, $class, strlen($dietPrefix)) === 0) {
        $rel = str_replace('\\', DIRECTORY_SEPARATOR, substr($class, strlen($dietPrefix))) . '.php';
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
use OpenEMR\Modules\CarelioDiet\Services\DietService;
use OpenEMR\Modules\CarelioCore\Services\PatientContextService;

$isAdmin = AclMain::aclCheckCore('admin', 'super') || AclMain::aclCheckCore('admin', 'practice');
$canAccess = $isAdmin || AclMain::aclCheckCore('encounters', 'notes') || AclMain::aclCheckCore('patients', 'demo');

if (!$canAccess) {
    echo "<h3>Access Denied: Dietary / Clinical permissions required.</h3>";
    exit;
}

$userId = (int)($_SESSION['authUserID'] ?? 1);
$selectedPid = PatientContextService::resolvePid();
$selectedEncounter = PatientContextService::resolveEncounter();
DietService::ensureSchemaAndDefaults();

if (isset($_POST['action'])) {
    header('Content-Type: application/json');
    try {
        $action = $_POST['action'];
        if ($action === 'diet_create_order') {
            echo json_encode(DietService::createDietOrder($_POST, $userId));
            exit;
        } elseif ($action === 'diet_sync_discharges') {
            echo json_encode(['success' => true, 'cancelled' => DietService::syncDischarges()]);
            exit;
        } elseif ($action === 'diet_gen_tickets') {
            echo json_encode(DietService::generateMealTickets($_POST['meal_period'] ?? 'LUNCH'));
            exit;
        } elseif ($action === 'diet_ticket_status') {
            echo json_encode(DietService::updateTicketStatus((int)($_POST['ticket_id'] ?? 0), $_POST['status'] ?? 'DELIVERED'));
            exit;
        } elseif ($action === 'diet_save_screen') {
            echo json_encode(DietService::saveNutritionScreen($_POST, $userId));
            exit;
        }
    } catch (\Throwable $e) {
        echo json_encode(['success' => false, 'error' => $e->getMessage()]);
        exit;
    }
}

$orders = DietService::getDietOrders($selectedPid);
$tickets = DietService::getMealTickets();
$screens = DietService::getNutritionScreens();
$census = DietService::getDietCensus();
$patients = PatientContextService::getCompactPatientList($selectedPid, 25);
?>
<!DOCTYPE html>
<html>
<head>
    <title>Carelio Hospital EHR - Dietary &amp; Food Services (DIET)</title>
    <?php Header::setupHeader(['common']); ?>
    <style>
        body { background-color: #f8fafc; }
        .hms-card { background: #fff; border: 1px solid #e2e8f0; border-radius: 8px; box-shadow: 0 1px 3px rgba(0,0,0,0.05); }
        .hms-header { background: linear-gradient(135deg, #15803d, #166534); color: #fff; padding: 18px 24px; border-radius: 8px 8px 0 0; }
        @media print { .no-print { display: none !important; } }
    </style>
</head>
<body class="p-4">
<div class="container-fluid">
    <div class="hms-card">
        <div class="hms-header d-flex justify-content-between align-items-center flex-wrap no-print">
            <div>
                <h4 class="mb-1"><i class="fa fa-utensils mr-2"></i>Carelio Hospital EHR — Dietary &amp; Food Services (Module 20: DIET)</h4>
                <p class="mb-0 text-white-50">Diet Orders, Allergy &amp; Texture Flags, Meal Cutoff Alerts, Kitchen Census &amp; Nutrition Screening</p>
            </div>
            <div>
                <span class="badge badge-light px-3 py-2 text-dark font-weight-bold">
                    Meal Tickets: <?= count($tickets) ?> | Nutrition Screens: <?= count($screens) ?>
                </span>
            </div>
        </div>
        <div class="p-4">
            <?php echo PatientContextService::renderContextBanner($selectedPid, $selectedEncounter); ?>
            <?php require __DIR__ . '/templates/diet.php'; ?>
            <?php echo PatientContextService::renderGlobalClientEnhancer($selectedPid); ?>
        </div>
    </div>
</div>
</body>
</html>
