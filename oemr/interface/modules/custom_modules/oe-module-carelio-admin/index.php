<?php

$sessionAllowWrite = true;
require_once(__DIR__ . "/../../../globals.php");

spl_autoload_register(function ($class) {
    $adminPrefix = 'OpenEMR\\Modules\\CarelioAdmin\\';
    if (strncmp($adminPrefix, $class, strlen($adminPrefix)) === 0) {
        $rel = str_replace('\\', DIRECTORY_SEPARATOR, substr($class, strlen($adminPrefix))) . '.php';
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
use OpenEMR\Modules\CarelioAdmin\Services\AdminService;
use OpenEMR\Modules\CarelioCore\Services\PrivacySensitivityService;
use OpenEMR\Modules\CarelioCore\Services\PatientContextService;

$isAdmin = AclMain::aclCheckCore('admin', 'super') || AclMain::aclCheckCore('admin', 'practice');
$selectedPid = PatientContextService::resolvePid();
$selectedEncounter = PatientContextService::resolveEncounter();
if (!$isAdmin) {
    echo "<h3>Access Denied: Administrator / Privacy Officer permissions required.</h3>";
    exit;
}

$userId = (int)($_SESSION['authUserID'] ?? 1);
AdminService::ensureSchemaAndDefaults();

if (isset($_POST['action'])) {
    header('Content-Type: application/json');
    try {
        $action = $_POST['action'];
        if ($action === 'admin_enqueue_msg') {
            echo json_encode(AdminService::enqueueInterfaceMessage($_POST, $userId));
            exit;
        } elseif ($action === 'admin_process_msg') {
            echo json_encode(AdminService::processInterfaceMessage((int)($_POST['id'] ?? 0), $_POST['op'] ?? 'complete', $_POST['error_message'] ?? ''));
            exit;
        } elseif ($action === 'admin_trigger_breakglass') {
            echo json_encode(AdminService::triggerBreakGlass((int)($_POST['pid'] ?? 0), !empty($_POST['encounter']) ? (int)$_POST['encounter'] : null, $_POST['sensitivity_level'] ?? 'restricted', $_POST['reason'] ?? '', $userId));
            exit;
        } elseif ($action === 'admin_review_breakglass') {
            $ok = PrivacySensitivityService::reviewBreakGlass((int)($_POST['id'] ?? 0), $userId, $_POST['review_status'] ?? 'reviewed_approved', $_POST['review_notes'] ?? '');
            echo json_encode(['success' => $ok, 'message' => $ok ? 'Break-glass event reviewed.' : 'Failed to update review.']);
            exit;
        } elseif ($action === 'admin_flag_restricted') {
            $pid = (int)($_POST['record_id'] ?? 0);
            if ($pid <= 0) {
                echo json_encode(['success' => false, 'error' => 'Patient is required.']);
                exit;
            }
            $id = PrivacySensitivityService::flagRecord('patient', $pid, $_POST['sensitivity_level'] ?? 'restricted', $_POST['reason'] ?? '', $userId);
            echo json_encode(['success' => true, 'message' => "Patient #$pid flagged as " . ($_POST['sensitivity_level'] ?? 'restricted') . " (Record #$id)."]);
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
    <title>Carelio Hospital EHR - Security, Audit &amp; Integration (ADMIN)</title>
    <?php Header::setupHeader(['common']); ?>
    <style>
        body { background-color: #f8fafc; }
        .hms-card { background: #fff; border: 1px solid #e2e8f0; border-radius: 8px; box-shadow: 0 1px 3px rgba(0,0,0,0.05); }
        .hms-header { background: linear-gradient(135deg, #b91c1c, #991b1b); color: #fff; padding: 18px 24px; border-radius: 8px 8px 0 0; }
    </style>
</head>
<body class="p-4">
<div class="container-fluid">
    <div class="hms-card">
        <div class="hms-header d-flex justify-content-between align-items-center">
            <div>
                <h4 class="mb-1"><i class="fa fa-shield mr-2"></i>Carelio Hospital EHR — Security, Audit &amp; Integration Engine (Module 9: ADMIN)</h4>
                <p class="mb-0 text-white-50">5-Tier Sensitivity, 24-Hr Break-Glass Review Queue, HL7/FHIR Interface Buffer &amp; Audit Search</p>
            </div>
            <span class="badge badge-light px-3 py-2 text-dark font-weight-bold">Carelio Hospital EHR</span>
        </div>
        <div class="p-4">
            <?php echo PatientContextService::renderContextBanner($selectedPid, $selectedEncounter); ?>
            <?php require __DIR__ . '/templates/admin.php'; ?>
            <?php echo PatientContextService::renderGlobalClientEnhancer($selectedPid); ?>
        </div>
    </div>
</div>
</body>
</html>
