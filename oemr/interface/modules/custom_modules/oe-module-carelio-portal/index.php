<?php

$sessionAllowWrite = true;
require_once(__DIR__ . "/../../../globals.php");

spl_autoload_register(function ($class) {
    $portalPrefix = 'OpenEMR\\Modules\\CarelioPortal\\';
    if (strncmp($portalPrefix, $class, strlen($portalPrefix)) === 0) {
        $rel = str_replace('\\', DIRECTORY_SEPARATOR, substr($class, strlen($portalPrefix))) . '.php';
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
use OpenEMR\Modules\CarelioPortal\Services\PortalService;
use OpenEMR\Modules\CarelioCore\Services\PatientContextService;

$isAdmin = AclMain::aclCheckCore('admin', 'super') || AclMain::aclCheckCore('admin', 'practice');
$canAccess = $isAdmin || AclMain::aclCheckCore('encounters', 'notes') || AclMain::aclCheckCore('patients', 'demo');

if (!$canAccess) {
    echo "<h3>Access Denied: Clinical / Portal Administration permissions required.</h3>";
    exit;
}

$userId = (int)($_SESSION['authUserID'] ?? 1);
$selectedPid = PatientContextService::resolvePid();
$selectedEncounter = PatientContextService::resolveEncounter();
PortalService::ensureSchemaAndDefaults();

if (isset($_POST['action'])) {
    header('Content-Type: application/json');
    try {
        $action = $_POST['action'];
        if ($action === 'portal_save_rule') {
            echo json_encode(PortalService::saveShareRule($_POST));
            exit;
        } elseif ($action === 'portal_queue_item') {
            echo json_encode(PortalService::queuePortalItem($_POST, $userId));
            exit;
        } elseif ($action === 'portal_provider_release') {
            echo json_encode(PortalService::providerReleaseItem((int)($_POST['release_id'] ?? 0), $userId));
            exit;
        } elseif ($action === 'portal_preview_patient') {
            echo json_encode(PortalService::getPatientPortalPreview((int)($_POST['pid'] ?? 0)));
            exit;
        } elseif ($action === 'portal_submit_survey') {
            echo json_encode(PortalService::submitSurveyResponse($_POST, $userId));
            exit;
        } elseif ($action === 'portal_remote_visit') {
            echo json_encode(PortalService::createRemoteVisitNoteAndRx($_POST, $userId));
            exit;
        } elseif ($action === 'portal_apply_globals') {
            if (!$isAdmin) {
                echo json_encode(['success' => false, 'error' => 'Admin permission required to update OpenEMR Portal globals.']);
                exit;
            }
            echo json_encode(PortalService::applyRecommendedPortalGlobals());
            exit;
        }
    } catch (\Throwable $e) {
        echo json_encode(['success' => false, 'error' => $e->getMessage()]);
        exit;
    }
}

$rules = PortalService::getShareRules();
$queue = PortalService::getReleaseQueue();
$surveys = PortalService::getSurveys();
$dischargedEncounters = PortalService::getDischargedEncounters();
$surveyResponses = PortalService::getSurveyResponses();
$settingsStatus = PortalService::getPortalSettingsStatus();
$patients = PatientContextService::getCompactPatientList($selectedPid, 25);
?>
<!DOCTYPE html>
<html>
<head>
    <title>Carelio Hospital EHR - Patient Portal &amp; Telehealth (PORTAL)</title>
    <?php Header::setupHeader(['common']); ?>
    <style>
        body { background-color: #f8fafc; }
        .hms-card { background: #fff; border: 1px solid #e2e8f0; border-radius: 8px; box-shadow: 0 1px 3px rgba(0,0,0,0.05); }
        .hms-header { background: linear-gradient(135deg, #0284c7, #0369a1); color: #fff; padding: 18px 24px; border-radius: 8px 8px 0 0; }
    </style>
</head>
<body class="p-4">
<div class="container-fluid">
    <div class="hms-card">
        <div class="hms-header d-flex justify-content-between align-items-center flex-wrap">
            <div>
                <h4 class="mb-1"><i class="fa fa-laptop-medical mr-2"></i>Carelio Hospital EHR — Patient Portal &amp; Telehealth (Module 13: PORTAL)</h4>
                <p class="mb-0 text-white-50">Results Delay Rules, Sensitivity Enforcement, Comlink Telehealth &amp; Post-Discharge Satisfaction Surveys</p>
            </div>
            <div class="text-right">
                <span class="badge badge-light px-3 py-2 text-dark font-weight-bold">
                    Portal Accounts: <?= (int)$settingsStatus['portal_accounts'] ?> | Avg Survey: <?= htmlspecialchars((string)$settingsStatus['survey_avg']) ?>/5
                </span>
            </div>
        </div>
        <div class="p-4">
            <?php echo PatientContextService::renderContextBanner($selectedPid, $selectedEncounter); ?>
            <?php require __DIR__ . '/templates/portal.php'; ?>
            <?php echo PatientContextService::renderGlobalClientEnhancer($selectedPid); ?>
        </div>
    </div>
</div>
</body>
</html>
