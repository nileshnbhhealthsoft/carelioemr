<?php

$sessionAllowWrite = true;
require_once(__DIR__ . "/../../../globals.php");

spl_autoload_register(function ($class) {
    $qaPrefix = 'OpenEMR\\Modules\\CarelioQa\\';
    if (strncmp($qaPrefix, $class, strlen($qaPrefix)) === 0) {
        $rel = str_replace('\\', DIRECTORY_SEPARATOR, substr($class, strlen($qaPrefix))) . '.php';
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
use OpenEMR\Modules\CarelioQa\Services\QaService;
use OpenEMR\Modules\CarelioCore\Services\PatientContextService;

$isAdmin = AclMain::aclCheckCore('admin', 'super') || AclMain::aclCheckCore('admin', 'practice');
$canAccess = $isAdmin || AclMain::aclCheckCore('encounters', 'notes') || AclMain::aclCheckCore('patients', 'demo');

if (!$canAccess) {
    echo "<h3>Access Denied: Quality / Clinical permissions required.</h3>";
    exit;
}

$userId = (int)($_SESSION['authUserID'] ?? 1);
$selectedPid = PatientContextService::resolvePid();
$selectedEncounter = PatientContextService::resolveEncounter();
QaService::ensureSchemaAndDefaults();

if (isset($_POST['action'])) {
    header('Content-Type: application/json');
    try {
        $action = $_POST['action'];
        if ($action === 'qa_report_incident') {
            echo json_encode(QaService::reportIncident($_POST, $userId));
            exit;
        } elseif ($action === 'qa_advance_capa') {
            echo json_encode(QaService::advanceCapa((int)($_POST['action_id'] ?? 0), $_POST['status'] ?? 'COMPLETED'));
            exit;
        } elseif ($action === 'qa_add_isolation') {
            echo json_encode(QaService::addIsolationFlag((int)($_POST['pid'] ?? 0), $_POST['precaution_type'] ?? 'CONTACT', $_POST['organism_isolated'] ?? '', $userId));
            exit;
        } elseif ($action === 'qa_resolve_isolation') {
            echo json_encode(QaService::resolveIsolationFlag((int)($_POST['isolation_id'] ?? 0)));
            exit;
        } elseif ($action === 'qa_log_infection') {
            echo json_encode(QaService::logInfectionCase($_POST, $userId));
            exit;
        } elseif ($action === 'qa_record_audit') {
            echo json_encode(QaService::recordAuditCheck($_POST, $userId));
            exit;
        } elseif ($action === 'qa_log_complaint') {
            echo json_encode(QaService::logComplaint($_POST, $userId));
            exit;
        } elseif ($action === 'qa_resolve_complaint') {
            echo json_encode(QaService::resolveComplaint((int)($_POST['complaint_id'] ?? 0), $_POST['notes'] ?? ''));
            exit;
        } elseif ($action === 'qa_save_policy') {
            echo json_encode(QaService::savePolicy($_POST));
            exit;
        }
    } catch (\Throwable $e) {
        echo json_encode(['success' => false, 'error' => $e->getMessage()]);
        exit;
    }
}

$incidents = QaService::getIncidents();
$capas = QaService::getCorrectiveActions();
$isolations = QaService::getIsolations();
$infectionCases = QaService::getInfectionCases();
$lisCultures = QaService::getLisCultureFeed();
$audits = QaService::getAuditChecks();
$complaints = QaService::getComplaints();
$policies = QaService::getPolicies();
$reports = QaService::getQaReports();
$patients = PatientContextService::getCompactPatientList($selectedPid, 25);
?>
<!DOCTYPE html>
<html>
<head>
    <title>Carelio Hospital EHR - Quality, Incidents &amp; Infection Control (QA)</title>
    <?php Header::setupHeader(['common']); ?>
    <style>
        body { background-color: #f8fafc; }
        .hms-card { background: #fff; border: 1px solid #e2e8f0; border-radius: 8px; box-shadow: 0 1px 3px rgba(0,0,0,0.05); }
        .hms-header { background: linear-gradient(135deg, #6d28d9, #5b21b6); color: #fff; padding: 18px 24px; border-radius: 8px 8px 0 0; }
    </style>
</head>
<body class="p-4">
<div class="container-fluid">
    <div class="hms-card">
        <div class="hms-header d-flex justify-content-between align-items-center flex-wrap">
            <div>
                <h4 class="mb-1"><i class="fa fa-shield-virus mr-2"></i>Carelio Hospital EHR — Quality, Incidents &amp; Infection Control (Module 22: QA)</h4>
                <p class="mb-0 text-white-50">Confidential Incident Reporting &amp; CAPA, Isolation Precautions, HAI Surveillance, Hand-Hygiene Audits &amp; Accreditation</p>
            </div>
            <div>
                <span class="badge badge-light px-3 py-2 text-dark font-weight-bold">
                    Open Incidents: <?= (int)$reports['open_incidents'] ?> | Active Isolations: <?= (int)$reports['active_isolations'] ?> | Hand Hygiene: <?= htmlspecialchars((string)$reports['avg_hand_hygiene']) ?>%
                </span>
            </div>
        </div>
        <div class="p-4">
            <?php echo PatientContextService::renderContextBanner($selectedPid, $selectedEncounter); ?>
            <?php require __DIR__ . '/templates/qa.php'; ?>
            <?php echo PatientContextService::renderGlobalClientEnhancer($selectedPid); ?>
        </div>
    </div>
</div>
</body>
</html>
