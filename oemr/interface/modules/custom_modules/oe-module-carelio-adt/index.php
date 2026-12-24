<?php

$sessionAllowWrite = true;
require_once(__DIR__ . "/../../../globals.php");

spl_autoload_register(function ($class) {
    $adtPrefix = 'OpenEMR\\Modules\\CarelioAdt\\';
    if (strncmp($adtPrefix, $class, strlen($adtPrefix)) === 0) {
        $rel = str_replace('\\', DIRECTORY_SEPARATOR, substr($class, strlen($adtPrefix))) . '.php';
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
use OpenEMR\Modules\CarelioAdt\Services\AdtService;
use OpenEMR\Modules\CarelioCore\Services\PatientContextService;

$isAdmin = AclMain::aclCheckCore('admin', 'super') || AclMain::aclCheckCore('admin', 'practice');
$canAccess = $isAdmin || AclMain::aclCheckCore('encounters', 'notes') || AclMain::aclCheckCore('patients', 'demo');

if (!$canAccess) {
    echo "<h3>Access Denied: Clinical / Bed Management permissions required.</h3>";
    exit;
}

$userId = (int)($_SESSION['authUserID'] ?? 1);
$selectedPid = PatientContextService::resolvePid();
$selectedEncounter = PatientContextService::resolveEncounter();
AdtService::ensureSchemaAndDefaults();

if (isset($_POST['action'])) {
    header('Content-Type: application/json');
    try {
        $action = $_POST['action'];
        if ($action === 'adt_admit') {
            echo json_encode(AdtService::admitPatient($_POST, $userId));
            exit;
        } elseif ($action === 'adt_transfer') {
            echo json_encode(AdtService::transferPatient((int)($_POST['movement_id'] ?? 0), (int)($_POST['target_bed_id'] ?? 0), $_POST['reason'] ?? '', $userId, $_POST['override_reason'] ?? ''));
            exit;
        } elseif ($action === 'adt_temp_absence') {
            echo json_encode(AdtService::recordTemporaryAbsence((int)($_POST['movement_id'] ?? 0), $_POST['destination'] ?? 'Operating Theatre', $userId));
            exit;
        } elseif ($action === 'adt_discharge') {
            echo json_encode(AdtService::dischargePatient((int)($_POST['movement_id'] ?? 0), $_POST['disposition'] ?? 'home', !empty($_POST['is_deceased']), $userId));
            exit;
        } elseif ($action === 'adt_reserve') {
            echo json_encode(AdtService::reserveBed((int)($_POST['bed_id'] ?? 0), (int)($_POST['pid'] ?? 0), (int)($_POST['hours'] ?? 2), $userId));
            exit;
        } elseif ($action === 'adt_cancel_res') {
            echo json_encode(AdtService::cancelReservation((int)($_POST['reservation_id'] ?? 0)));
            exit;
        } elseif ($action === 'adt_add_block') {
            echo json_encode(AdtService::addBedBlock((int)($_POST['bed_id'] ?? 0), $_POST['blocking_reason'] ?? 'MAINTENANCE', $_POST['notes'] ?? '', $userId));
            exit;
        } elseif ($action === 'adt_release_block') {
            echo json_encode(AdtService::releaseBedBlock((int)($_POST['state_id'] ?? 0)));
            exit;
        } elseif ($action === 'adt_advance_task') {
            echo json_encode(AdtService::advanceCleaningTask((int)($_POST['task_id'] ?? 0), $_POST['next_status'] ?? 'INSPECTED', $userId));
            exit;
        } elseif ($action === 'adt_add_request') {
            echo json_encode(AdtService::createAdmissionRequest($_POST, $userId));
            exit;
        } elseif ($action === 'adt_add_isolation') {
            echo json_encode(AdtService::addIsolationFlag((int)($_POST['pid'] ?? 0), $_POST['precaution_type'] ?? 'CONTACT', $_POST['organism_isolated'] ?? '', $userId));
            exit;
        } elseif ($action === 'adt_resolve_isolation') {
            echo json_encode(AdtService::resolveIsolationFlag((int)($_POST['isolation_id'] ?? 0)));
            exit;
        } elseif ($action === 'adt_save_staffed_cap') {
            echo json_encode(AdtService::saveStaffedBedCap((int)($_POST['ward_location_id'] ?? 0), $_POST['shift_type'] ?? 'DAY', (int)($_POST['rostered_nurses'] ?? 2), (int)($_POST['max_staffed_beds'] ?? 10), $_POST['override_reason'] ?? '', $userId));
            exit;
        }
    } catch (\Throwable $e) {
        echo json_encode(['success' => false, 'error' => $e->getMessage()]);
        exit;
    }
}

$beds = AdtService::getBedBoard();
$requests = AdtService::getAdmissionRequests();
$boarders = AdtService::getBoardingClocks();
$tasks = AdtService::getCleaningTasks();
$isolations = AdtService::getActiveIsolations();
$wards = AdtService::getWards();
$staffedCaps = AdtService::getStaffedCaps();
$movements = AdtService::getMovementHistory();
$patients = PatientContextService::getCompactPatientList($selectedPid, 25);

$counts = ['total' => count($beds), 'ready' => 0, 'occupied' => 0, 'cleaning' => 0, 'blocked' => 0];
foreach ($beds as $b) {
    if ($b['current_status'] === 'READY') {
        $counts['ready']++;
    } elseif ($b['current_status'] === 'OCCUPIED') {
        $counts['occupied']++;
    } elseif (in_array($b['current_status'], ['AWAITING_CLEANING', 'CLEANING_IN_PROGRESS', 'AWAITING_INSPECTION'], true)) {
        $counts['cleaning']++;
    } else {
        $counts['blocked']++;
    }
}
?>
<!DOCTYPE html>
<html>
<head>
    <title>Carelio Hospital EHR - Bed Management &amp; Movements (ADT)</title>
    <?php Header::setupHeader(['common']); ?>
    <style>
        body { background-color: #f8fafc; }
        .hms-card { background: #fff; border: 1px solid #e2e8f0; border-radius: 8px; box-shadow: 0 1px 3px rgba(0,0,0,0.05); }
        .hms-header { background: linear-gradient(135deg, #1e293b, #334155); color: #fff; padding: 18px 24px; border-radius: 8px 8px 0 0; }
        .bed-tile { border: 1px solid #cbd5e1; border-left-width: 5px; border-radius: 6px; padding: 10px 12px; background: #fff; height: 100%; }
        .bed-READY { border-left-color: #16a34a; background: #f0fdf4; }
        .bed-OCCUPIED { border-left-color: #2563eb; background: #eff6ff; }
        .bed-RESERVED { border-left-color: #9333ea; background: #faf5ff; }
        .bed-AWAITING_CLEANING, .bed-CLEANING_IN_PROGRESS, .bed-AWAITING_INSPECTION { border-left-color: #eab308; background: #fefce8; }
        .bed-MAINTENANCE_BLOCKED, .bed-INFECTION_BLOCKED { border-left-color: #dc2626; background: #fef2f2; }
        .bed-UNSTAFFED { border-left-color: #64748b; background: #f1f5f9; }
        @media print { .no-print { display: none !important; } }
    </style>
</head>
<body class="p-4">
<div class="container-fluid">
    <div class="hms-card">
        <div class="hms-header d-flex justify-content-between align-items-center flex-wrap no-print">
            <div>
                <h4 class="mb-1"><i class="fa fa-bed mr-2"></i>Carelio Hospital EHR — Bed Management &amp; Movements (Module 14: ADT)</h4>
                <p class="mb-0 text-white-50">Atomic Bed Occupancy, Ward Board, Inter-Ward Transfers, ED Boarding Clocks &amp; Housekeeping/Isolation Slices</p>
            </div>
            <div>
                <span class="badge badge-success px-2 py-1 mr-1">Ready: <?= $counts['ready'] ?></span>
                <span class="badge badge-primary px-2 py-1 mr-1">Occupied: <?= $counts['occupied'] ?></span>
                <span class="badge badge-warning px-2 py-1 mr-1">Cleaning: <?= $counts['cleaning'] ?></span>
                <span class="badge badge-danger px-2 py-1">Blocked/Other: <?= $counts['blocked'] ?></span>
            </div>
        </div>
        <div class="p-4">
            <?php echo PatientContextService::renderContextBanner($selectedPid, $selectedEncounter); ?>
            <?php require __DIR__ . '/templates/adt.php'; ?>
            <?php echo PatientContextService::renderGlobalClientEnhancer($selectedPid); ?>
        </div>
    </div>
</div>
</body>
</html>
