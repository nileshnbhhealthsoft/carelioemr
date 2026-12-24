<?php

$sessionAllowWrite = true;
require_once(__DIR__ . "/../../../globals.php");

spl_autoload_register(function ($class) {
    $orPrefix = 'OpenEMR\\Modules\\CarelioOr\\';
    if (strncmp($orPrefix, $class, strlen($orPrefix)) === 0) {
        $rel = str_replace('\\', DIRECTORY_SEPARATOR, substr($class, strlen($orPrefix))) . '.php';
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
use OpenEMR\Modules\CarelioOr\Services\OrService;
use OpenEMR\Modules\CarelioCore\Services\PatientContextService;

$isAdmin = AclMain::aclCheckCore('admin', 'super') || AclMain::aclCheckCore('admin', 'practice');
$canAccess = $isAdmin || AclMain::aclCheckCore('encounters', 'notes') || AclMain::aclCheckCore('patients', 'demo');

if (!$canAccess) {
    echo "<h3>Access Denied: Surgical / Theatre clinical permissions required.</h3>";
    exit;
}

$userId = (int)($_SESSION['authUserID'] ?? 1);
$selectedPid = PatientContextService::resolvePid();
$selectedEncounter = PatientContextService::resolveEncounter();
$lotSearch = trim((string)($_GET['lot'] ?? ''));
OrService::ensureSchemaAndDefaults();

if (isset($_POST['action'])) {
    header('Content-Type: application/json');
    try {
        $action = $_POST['action'];
        if ($action === 'or_create_list') {
            $parts = explode('|', (string)($_POST['theatre_info'] ?? '0|Main OR-1'));
            echo json_encode(OrService::createTheatreList((int)($parts[0] ?? 0), $parts[1] ?? 'Main OR-1', $_POST['theatre_date'] ?? date('Y-m-d'), $userId));
            exit;
        } elseif ($action === 'or_schedule_case') {
            echo json_encode(OrService::scheduleCase($_POST, $userId));
            exit;
        } elseif ($action === 'or_stamp_time') {
            echo json_encode(OrService::stampTimestamp((int)($_POST['case_id'] ?? 0), $_POST['step'] ?? '', $userId));
            exit;
        } elseif ($action === 'or_who_phase') {
            echo json_encode(OrService::updateWhoPhase((int)($_POST['case_id'] ?? 0), (int)($_POST['phase'] ?? 1), $userId));
            exit;
        } elseif ($action === 'or_save_op_note') {
            echo json_encode(OrService::saveOperativeNote((int)($_POST['case_id'] ?? 0), $_POST['operative_note'] ?? '', $userId));
            exit;
        } elseif ($action === 'or_save_anesthesia') {
            echo json_encode(OrService::saveAnesthesiaRecord($_POST, $userId));
            exit;
        } elseif ($action === 'or_add_implant') {
            echo json_encode(OrService::addImplant($_POST, $userId));
            exit;
        } elseif ($action === 'or_save_pacu') {
            echo json_encode(OrService::saveRecoveryScore($_POST, $userId));
            exit;
        }
    } catch (\Throwable $e) {
        echo json_encode(['success' => false, 'error' => $e->getMessage()]);
        exit;
    }
}

$theatres = OrService::getTheatres();
$lists = OrService::getTheatreLists();
$cases = OrService::getCases($selectedPid);
$implants = OrService::getImplants($lotSearch);
$pacuScores = OrService::getRecoveryScores();
$reports = OrService::getOrReports();
$patients = PatientContextService::getCompactPatientList($selectedPid, 25);
$clinicians = OrService::getClinicians();
?>
<!DOCTYPE html>
<html>
<head>
    <title>Carelio Hospital EHR - Operating Theatre &amp; Anesthesia (OR)</title>
    <?php Header::setupHeader(['common']); ?>
    <style>
        body { background-color: #f8fafc; }
        .hms-card { background: #fff; border: 1px solid #e2e8f0; border-radius: 8px; box-shadow: 0 1px 3px rgba(0,0,0,0.05); }
        .hms-header { background: linear-gradient(135deg, #991b1b, #b91c1c); color: #fff; padding: 18px 24px; border-radius: 8px 8px 0 0; }
    </style>
</head>
<body class="p-4">
<div class="container-fluid">
    <div class="hms-card">
        <div class="hms-header d-flex justify-content-between align-items-center flex-wrap">
            <div>
                <h4 class="mb-1"><i class="fa fa-procedures mr-2"></i>Carelio Hospital EHR — Operating Theatre &amp; Anesthesia (Module 16: OR)</h4>
                <p class="mb-0 text-white-50">Surgical Slate, Mandatory WHO Safety Checklist, Anesthesia Record, Implant Lot Tracking &amp; PACU Aldrete Scoring</p>
            </div>
            <div>
                <span class="badge badge-light px-3 py-2 text-dark font-weight-bold">
                    Cases: <?= (int)$reports['total_cases'] ?> | Completed: <?= (int)$reports['completed_cases'] ?> | Implants: <?= (int)$reports['implants_logged'] ?>
                </span>
            </div>
        </div>
        <div class="p-4">
            <?php echo PatientContextService::renderContextBanner($selectedPid, $selectedEncounter); ?>
            <?php require __DIR__ . '/templates/or.php'; ?>
            <?php echo PatientContextService::renderGlobalClientEnhancer($selectedPid); ?>
        </div>
    </div>
</div>
</body>
</html>
