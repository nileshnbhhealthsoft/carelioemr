<?php

$sessionAllowWrite = true;
require_once(__DIR__ . "/../../../globals.php");

spl_autoload_register(function ($class) {
    $rptPrefix = 'OpenEMR\\Modules\\CarelioRpt\\';
    if (strncmp($rptPrefix, $class, strlen($rptPrefix)) === 0) {
        $rel = str_replace('\\', DIRECTORY_SEPARATOR, substr($class, strlen($rptPrefix))) . '.php';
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
use OpenEMR\Modules\CarelioRpt\Services\RptService;

$isAdmin = AclMain::aclCheckCore('admin', 'super') || AclMain::aclCheckCore('admin', 'practice');
$canViewRpt = $isAdmin || AclMain::aclCheckCore('encounters', 'auth_a') || AclMain::aclCheckCore('encounters', 'notes');
$canDrillDown = $isAdmin || AclMain::aclCheckCore('encounters', 'auth_a');

if (!$canViewRpt) {
    echo "<h3>Access Denied: Executive / Reporting permissions required.</h3>";
    exit;
}

$userId = (int)($_SESSION['authUserID'] ?? 1);
RptService::ensureSchemaAndDefaults();

$from = preg_match('/^\d{4}-\d{2}-\d{2}$/', $_REQUEST['from'] ?? '') ? $_REQUEST['from'] : date('Y-m-01');
$to = preg_match('/^\d{4}-\d{2}-\d{2}$/', $_REQUEST['to'] ?? '') ? $_REQUEST['to'] : date('Y-m-d');

if (isset($_GET['export'])) {
    $exp = $_GET['export'];
    $reason = trim((string)($_GET['reason'] ?? 'Scheduled Executive / Ministry Export'));
    if ($exp === 'board_pack_csv') {
        $committees = RptService::getCommitteeReports($from, $to);
        RptService::logExport('BOARD_PACK', "Committee Board Pack ({$from} to {$to})", 4, $reason, $userId, ['from' => $from, 'to' => $to]);
        if (ob_get_level()) {
            ob_end_clean();
        }
        ini_set('display_errors', '0');
        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename="carelio_board_pack_' . $from . '_to_' . $to . '.csv"');
        $out = fopen('php://output', 'w');
        fputcsv($out, ['Committee', 'Metric', 'Value', 'Period'], ',', '"', '\\');
        foreach ($committees as $committee => $metrics) {
            foreach ($metrics as $k => $v) {
                fputcsv($out, [$committee, $k, $v, "{$from}..{$to}"], ',', '"', '\\');
            }
        }
        fclose($out);
        exit;
    } elseif ($exp === 'moh_csv') {
        $moh = RptService::getMohReturn($from, $to);
        RptService::logExport('MOH_RETURN', "Ministry of Health Return CSV ({$from} to {$to})", count($moh['summary']), $reason, $userId, ['from' => $from, 'to' => $to]);
        if (ob_get_level()) {
            ob_end_clean();
        }
        ini_set('display_errors', '0');
        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename="carelio_moh_return_' . $from . '_to_' . $to . '.csv"');
        $out = fopen('php://output', 'w');
        fputcsv($out, ['Section', 'Indicator', 'Value', 'Period'], ',', '"', '\\');
        foreach ($moh['summary'] as $k => $v) {
            fputcsv($out, ['Hospital Summary', $k, $v, "{$from}..{$to}"], ',', '"', '\\');
        }
        foreach ($moh['top_diagnoses'] as $dx) {
            fputcsv($out, ['Top ICD-10 Diagnosis', $dx['code'] . ' - ' . $dx['code_text'], $dx['case_count'], "{$from}..{$to}"], ',', '"', '\\');
        }
        foreach ($moh['imaging_by_modality'] as $im) {
            fputcsv($out, ['Imaging Modality', $im['modality'], $im['study_count'], "{$from}..{$to}"], ',', '"', '\\');
        }
        fclose($out);
        exit;
    } elseif ($exp === 'moh_json') {
        $moh = RptService::getMohReturn($from, $to);
        RptService::logExport('MOH_RETURN', "Ministry of Health Return JSON ({$from} to {$to})", count($moh['summary']), $reason, $userId, ['from' => $from, 'to' => $to]);
        header('Content-Type: application/json; charset=utf-8');
        header('Content-Disposition: attachment; filename="carelio_moh_return_' . $from . '_to_' . $to . '.json"');
        echo json_encode($moh, JSON_PRETTY_PRINT);
        exit;
    }
}

if (isset($_POST['action'])) {
    header('Content-Type: application/json');
    try {
        $action = $_POST['action'];
        if ($action === 'rpt_drill_down') {
            if (!$canDrillDown) {
                echo json_encode(['success' => false, 'error' => 'Patient-level drill-down is restricted to Attending/Admin roles.']);
                exit;
            }
            echo json_encode(RptService::runDrillDown($_POST['type'] ?? '', $_POST['reason'] ?? '', $userId, $from, $to));
            exit;
        } elseif ($action === 'rpt_evaluate_def') {
            echo json_encode(RptService::evaluateDefinition((int)($_POST['report_id'] ?? 0)));
            exit;
        } elseif ($action === 'rpt_save_def') {
            if (!$isAdmin) {
                echo json_encode(['success' => false, 'error' => 'Admin permission required to version measure definitions.']);
                exit;
            }
            echo json_encode(RptService::saveDefinitionVersion($_POST));
            exit;
        } elseif ($action === 'rpt_save_replica') {
            if (!$isAdmin) {
                echo json_encode(['success' => false, 'error' => 'Admin permission required to configure replica settings.']);
                exit;
            }
            echo json_encode(RptService::saveReplicaConfig($_POST));
            exit;
        } elseif ($action === 'rpt_test_replica') {
            echo json_encode(RptService::testReplicaConnection());
            exit;
        }
    } catch (\Throwable $e) {
        echo json_encode(['success' => false, 'error' => $e->getMessage()]);
        exit;
    }
}

$execStatus = RptService::getExecutionStatus();
$dashboard = RptService::getDashboardSummary($from, $to);
$committees = RptService::getCommitteeReports($from, $to);
$moh = RptService::getMohReturn($from, $to);
$definitions = RptService::getDefinitions();
$replicaCfg = RptService::getReplicaConfig();
$exportLogs = RptService::getExportLogs();
?>
<!DOCTYPE html>
<html>
<head>
    <title>Carelio Hospital EHR - Reporting &amp; Analytics (RPT)</title>
    <?php Header::setupHeader(['common']); ?>
    <style>
        body { background-color: #f8fafc; }
        .hms-card { background: #fff; border: 1px solid #e2e8f0; border-radius: 8px; box-shadow: 0 1px 3px rgba(0,0,0,0.05); }
        .hms-header { background: linear-gradient(135deg, #1e3a8a, #1d4ed8); color: #fff; padding: 18px 24px; border-radius: 8px 8px 0 0; }
        .kpi-card { border-left: 4px solid #1d4ed8; background: #fff; border-radius: 6px; padding: 14px 16px; border: 1px solid #e2e8f0; border-left-width: 4px; }
    </style>
</head>
<body class="p-4">
<div class="container-fluid">
    <div class="hms-card">
        <div class="hms-header d-flex justify-content-between align-items-center flex-wrap">
            <div>
                <h4 class="mb-1"><i class="fa fa-chart-bar mr-2"></i>Carelio Hospital EHR — Reporting &amp; Analytics (Module 12: RPT)</h4>
                <p class="mb-0 text-white-50">Executive Dashboards, Committee Packs, Ministry of Health Returns &amp; Versioned Measure Definitions</p>
            </div>
            <div class="text-right">
                <span class="badge badge-light px-3 py-2 text-dark font-weight-bold">
                    <i class="fa fa-database mr-1"></i><?= htmlspecialchars($execStatus['mode']) ?>
                </span>
                <div class="small text-white-50 mt-1">Reported: <?= htmlspecialchars($dashboard['reported_at']) ?></div>
            </div>
        </div>
        <div class="p-4">
            <form method="get" class="form-inline mb-3 p-2 bg-light border rounded">
                <label class="mr-2 font-weight-bold">Reporting Window:</label>
                <input type="date" name="from" class="form-control form-control-sm mr-2" value="<?= htmlspecialchars($from) ?>">
                <span class="mr-2">to</span>
                <input type="date" name="to" class="form-control form-control-sm mr-2" value="<?= htmlspecialchars($to) ?>">
                <button type="submit" class="btn btn-sm btn-primary"><i class="fa fa-sync mr-1"></i>Refresh Analytics</button>
            </form>
            <?php require __DIR__ . '/templates/rpt.php'; ?>
        </div>
    </div>
</div>
</body>
</html>
