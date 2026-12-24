<?php

$sessionAllowWrite = true;
require_once(__DIR__ . "/../../../globals.php");

spl_autoload_register(function ($class) {
    $himPrefix = 'OpenEMR\\Modules\\CarelioHim\\';
    if (strncmp($himPrefix, $class, strlen($himPrefix)) === 0) {
        $rel = str_replace('\\', DIRECTORY_SEPARATOR, substr($class, strlen($himPrefix))) . '.php';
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
use OpenEMR\Modules\CarelioHim\Services\HimService;
use OpenEMR\Modules\CarelioCore\Services\PatientContextService;

$isAdmin = AclMain::aclCheckCore('admin', 'super') || AclMain::aclCheckCore('admin', 'practice');
$isHim = $isAdmin || AclMain::aclCheckCore('patients', 'docs') || AclMain::aclCheckCore('patients', 'disclosure') || AclMain::aclCheckCore('encounters', 'notes');
$selectedPid = PatientContextService::resolvePid();
$selectedEncounter = PatientContextService::resolveEncounter();

if (!$isHim) {
    echo "<h3>Access Denied: Medical Records (HIM) permissions required.</h3>";
    exit;
}

$userId = (int)($_SESSION['authUserID'] ?? 1);
HimService::ensureSchemaAndDefaults();

if (isset($_POST['action'])) {
    header('Content-Type: application/json');
    try {
        $action = $_POST['action'];
        if ($action === 'him_sync_discharges') {
            $cnt = HimService::syncDischargeDeficiencies();
            echo json_encode(['success' => true, 'message' => "Synced discharged encounters: $cnt new deficiency item(s) added."]);
            exit;
        } elseif ($action === 'him_create_deficiency') {
            echo json_encode(HimService::createDeficiency($_POST, $userId));
            exit;
        } elseif ($action === 'him_complete_deficiency') {
            echo json_encode(HimService::completeDeficiency((int)($_POST['id'] ?? 0), $userId));
            exit;
        } elseif ($action === 'him_remind_deficiency') {
            echo json_encode(HimService::sendDeficiencyReminder((int)($_POST['id'] ?? 0), $userId));
            exit;
        } elseif ($action === 'him_release_records') {
            echo json_encode(HimService::releaseRecords($_POST, $userId));
            exit;
        } elseif ($action === 'him_classify_doc') {
            echo json_encode(HimService::classifyDocument((int)($_POST['document_id'] ?? 0), (int)($_POST['category_id'] ?? 0), $userId));
            exit;
        } elseif ($action === 'him_add_icd10') {
            echo json_encode(HimService::addDiagnosisCode((int)($_POST['encounter_id'] ?? 0), $_POST['icd_code'] ?? '', $_POST['description'] ?? '', $userId));
            exit;
        }
    } catch (\Throwable $e) {
        echo json_encode(['success' => false, 'error' => $e->getMessage()]);
        exit;
    }
}
?>
<!DOCTYPE html>
<html>
<head>
    <title>Carelio Hospital EHR - Medical Records &amp; HIM</title>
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
        <div class="hms-header d-flex justify-content-between align-items-center">
            <div>
                <h4 class="mb-1"><i class="fa fa-folder-open mr-2"></i>Carelio Hospital EHR — Medical Records &amp; Document Management (Module 8: HIM)</h4>
                <p class="mb-0 text-white-50">Chart Completion &amp; 48-Hr Deficiency Tracker, Legal Release Log, Document Indexing &amp; ICD-10 Coding</p>
            </div>
            <span class="badge badge-light px-3 py-2 text-dark font-weight-bold">Carelio Hospital EHR</span>
        </div>
        <div class="p-4">
            <?php echo PatientContextService::renderContextBanner($selectedPid, $selectedEncounter); ?>
            <?php require __DIR__ . '/templates/him.php'; ?>
            <?php echo PatientContextService::renderGlobalClientEnhancer($selectedPid); ?>
        </div>
    </div>
</div>
</body>
</html>
