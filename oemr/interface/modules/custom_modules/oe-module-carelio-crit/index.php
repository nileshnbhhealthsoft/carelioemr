<?php

$sessionAllowWrite = true;
require_once(__DIR__ . "/../../../globals.php");

spl_autoload_register(function ($class) {
    $critPrefix = 'OpenEMR\\Modules\\CarelioCrit\\';
    if (strncmp($critPrefix, $class, strlen($critPrefix)) === 0) {
        $rel = str_replace('\\', DIRECTORY_SEPARATOR, substr($class, strlen($critPrefix))) . '.php';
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
use OpenEMR\Modules\CarelioCrit\Services\CritService;
use OpenEMR\Modules\CarelioCore\Services\PatientContextService;

$isAdmin = AclMain::aclCheckCore('admin', 'super') || AclMain::aclCheckCore('admin', 'practice');
$canAccess = $isAdmin || AclMain::aclCheckCore('encounters', 'notes') || AclMain::aclCheckCore('patients', 'demo');

if (!$canAccess) {
    echo "<h3>Access Denied: ICU / Clinical permissions required.</h3>";
    exit;
}

$userId = (int)($_SESSION['authUserID'] ?? 1);
$selectedPid = PatientContextService::resolvePid();
$selectedEncounter = PatientContextService::resolveEncounter();
CritService::ensureSchemaAndDefaults();

if (isset($_POST['action'])) {
    header('Content-Type: application/json');
    try {
        $action = $_POST['action'];
        if ($action === 'crit_add_flowsheet') {
            echo json_encode(CritService::recordFlowsheetEntry($_POST, $userId));
            exit;
        } elseif ($action === 'crit_assign_device') {
            echo json_encode(CritService::assignDevice((int)($_POST['bed_id'] ?? 0), $_POST['device_type'] ?? 'BEDSIDE_MONITOR', $_POST['device_identifier'] ?? '', $userId));
            exit;
        } elseif ($action === 'crit_unassign_device') {
            echo json_encode(CritService::unassignDevice((int)($_POST['assignment_id'] ?? 0)));
            exit;
        } elseif ($action === 'crit_ingest_reading') {
            $metrics = array_filter([
                'HEART_RATE' => trim((string)($_POST['hr'] ?? '')),
                'MAP' => trim((string)($_POST['map'] ?? '')),
                'SPO2' => trim((string)($_POST['spo2'] ?? '')),
                'PEEP' => trim((string)($_POST['peep'] ?? '')),
                'FIO2' => trim((string)($_POST['fio2'] ?? '')),
            ], fn($v) => $v !== '');
            echo json_encode(CritService::ingestDeviceReading((int)($_POST['assignment_id'] ?? 0), (int)($_POST['pid'] ?? 0), $metrics));
            exit;
        } elseif ($action === 'crit_validate_reading') {
            echo json_encode(CritService::validateDeviceReading((int)($_POST['reading_id'] ?? 0), $userId));
            exit;
        } elseif ($action === 'crit_save_fluid') {
            echo json_encode(CritService::saveFluidBalance($_POST, $userId));
            exit;
        } elseif ($action === 'crit_save_score') {
            echo json_encode(CritService::saveSeverityScore($_POST, $userId));
            exit;
        }
    } catch (\Throwable $e) {
        echo json_encode(['success' => false, 'error' => $e->getMessage()]);
        exit;
    }
}

$flowsheet = CritService::getFlowsheetRows($selectedPid);
$assignments = CritService::getDeviceAssignments();
$readings = CritService::getDeviceReadings();
$fluids = CritService::getFluidBalances($selectedPid);
$scores = CritService::getSeverityScores($selectedPid);
$reports = CritService::getCritReports();
$beds = CritService::getBeds();
$patients = PatientContextService::getCompactPatientList($selectedPid, 25);
?>
<!DOCTYPE html>
<html>
<head>
    <title>Carelio Hospital EHR - Critical Care &amp; ICU Flowsheets (CRIT)</title>
    <?php Header::setupHeader(['common']); ?>
    <style>
        body { background-color: #f8fafc; }
        .hms-card { background: #fff; border: 1px solid #e2e8f0; border-radius: 8px; box-shadow: 0 1px 3px rgba(0,0,0,0.05); }
        .hms-header { background: linear-gradient(135deg, #b45309, #d97706); color: #fff; padding: 18px 24px; border-radius: 8px 8px 0 0; }
    </style>
</head>
<body class="p-4">
<div class="container-fluid">
    <div class="hms-card">
        <div class="hms-header d-flex justify-content-between align-items-center flex-wrap">
            <div>
                <h4 class="mb-1"><i class="fa fa-heartbeat mr-2"></i>Carelio Hospital EHR — Critical Care &amp; ICU Flowsheets (Module 17: CRIT)</h4>
                <p class="mb-0 text-white-50">Hourly/15-Min ICU Flowsheet, Bedside Device Telemetry Validation, Shift Fluid Balance &amp; APACHE II / SOFA / PEWS Scoring</p>
            </div>
            <div>
                <span class="badge badge-light px-3 py-2 text-dark font-weight-bold">
                    Device Days: <?= (int)$reports['device_days'] ?> | Pending Feeds: <?= (int)$reports['pending_validations'] ?>
                </span>
            </div>
        </div>
        <div class="p-4">
            <?php echo PatientContextService::renderContextBanner($selectedPid, $selectedEncounter); ?>
            <?php require __DIR__ . '/templates/crit.php'; ?>
            <?php echo PatientContextService::renderGlobalClientEnhancer($selectedPid); ?>
        </div>
    </div>
</div>
</body>
</html>
