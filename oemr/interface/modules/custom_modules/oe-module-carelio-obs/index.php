<?php

$sessionAllowWrite = true;
require_once(__DIR__ . "/../../../globals.php");

spl_autoload_register(function ($class) {
    $obsPrefix = 'OpenEMR\\Modules\\CarelioObs\\';
    if (strncmp($obsPrefix, $class, strlen($obsPrefix)) === 0) {
        $rel = str_replace('\\', DIRECTORY_SEPARATOR, substr($class, strlen($obsPrefix))) . '.php';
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
use OpenEMR\Modules\CarelioObs\Services\ObsService;
use OpenEMR\Modules\CarelioCore\Services\PatientContextService;

$isAdmin = AclMain::aclCheckCore('admin', 'super') || AclMain::aclCheckCore('admin', 'practice');
$canAccess = $isAdmin || AclMain::aclCheckCore('encounters', 'notes') || AclMain::aclCheckCore('patients', 'demo');

if (!$canAccess) {
    echo "<h3>Access Denied: Obstetric / Neonatal clinical permissions required.</h3>";
    exit;
}

$userId = (int)($_SESSION['authUserID'] ?? 1);
$selectedPid = PatientContextService::resolvePid();
$selectedEncounter = PatientContextService::resolveEncounter();
ObsService::ensureSchemaAndDefaults();

if (isset($_GET['export']) && $_GET['export'] === 'birth_json') {
    $nbPid = (int)($_GET['newborn_pid'] ?? 0);
    $row = sqlQuery("SELECT registration_number, payload_json FROM hms_birth_notification WHERE newborn_pid = ? LIMIT 1", [$nbPid]);
    if ($row) {
        if (ob_get_level()) {
            ob_end_clean();
        }
        ini_set('display_errors', '0');
        header('Content-Type: application/json; charset=utf-8');
        header('Content-Disposition: attachment; filename="' . $row['registration_number'] . '.json"');
        echo json_encode(json_decode($row['payload_json'], true), JSON_PRETTY_PRINT);
        exit;
    }
}

if (isset($_POST['action'])) {
    header('Content-Type: application/json');
    try {
        $action = $_POST['action'];
        if ($action === 'obs_create_pregnancy') {
            echo json_encode(ObsService::createPregnancy($_POST, $userId));
            exit;
        } elseif ($action === 'obs_add_visit') {
            echo json_encode(ObsService::addAntenatalVisit($_POST, $userId));
            exit;
        } elseif ($action === 'obs_add_partogram') {
            echo json_encode(ObsService::addPartogramEntry($_POST, $userId));
            exit;
        } elseif ($action === 'obs_record_delivery') {
            echo json_encode(ObsService::recordDelivery($_POST, $userId));
            exit;
        } elseif ($action === 'obs_register_newborn') {
            echo json_encode(ObsService::registerNewborn($_POST, $userId));
            exit;
        } elseif ($action === 'obs_save_apgar') {
            echo json_encode(ObsService::saveApgar($_POST, $userId));
            exit;
        } elseif ($action === 'obs_gen_birth_notif') {
            echo json_encode(ObsService::generateBirthNotification((int)($_POST['newborn_pid'] ?? 0), $_POST['country_code'] ?? 'LC', $userId));
            exit;
        }
    } catch (\Throwable $e) {
        echo json_encode(['success' => false, 'error' => $e->getMessage()]);
        exit;
    }
}

$pregnancies = ObsService::getPregnancies($selectedPid);
$visits = ObsService::getAntenatalVisits();
$partogram = ObsService::getPartogramEntries();
$deliveries = ObsService::getDeliveries();
$newborns = ObsService::getNewborns();
$apgars = ObsService::getApgarScores();
$reports = ObsService::getObsReports();
$patients = PatientContextService::getCompactPatientList($selectedPid, 25);
?>
<!DOCTYPE html>
<html>
<head>
    <title>Carelio Hospital EHR - Maternity, Labor &amp; Neonatal Care (OBS)</title>
    <?php Header::setupHeader(['common']); ?>
    <style>
        body { background-color: #f8fafc; }
        .hms-card { background: #fff; border: 1px solid #e2e8f0; border-radius: 8px; box-shadow: 0 1px 3px rgba(0,0,0,0.05); }
        .hms-header { background: linear-gradient(135deg, #be185d, #db2777); color: #fff; padding: 18px 24px; border-radius: 8px 8px 0 0; }
    </style>
</head>
<body class="p-4">
<div class="container-fluid">
    <div class="hms-card">
        <div class="hms-header d-flex justify-content-between align-items-center flex-wrap">
            <div>
                <h4 class="mb-1"><i class="fa fa-baby mr-2"></i>Carelio Hospital EHR — Maternity, Labor &amp; Neonatal Care (Module 18: OBS)</h4>
                <p class="mb-0 text-white-50">Antenatal History, Electronic Labor Partogram, Delivery, Mother-Baby Chart Linking, APGAR &amp; Civil Birth Notification</p>
            </div>
            <div>
                <span class="badge badge-light px-3 py-2 text-dark font-weight-bold">
                    Newborns Linked: <?= (int)$reports['newborns'] ?> | Birth Notifications: <?= (int)$reports['birth_notifications'] ?>
                </span>
            </div>
        </div>
        <div class="p-4">
            <?php echo PatientContextService::renderContextBanner($selectedPid, $selectedEncounter); ?>
            <?php require __DIR__ . '/templates/obs.php'; ?>
            <?php echo PatientContextService::renderGlobalClientEnhancer($selectedPid); ?>
        </div>
    </div>
</div>
</body>
</html>
