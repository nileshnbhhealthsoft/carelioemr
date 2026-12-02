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

use OpenEMR\Modules\CarelioAdmin\Services\AdminService;

$pid = (int)($_POST['pid'] ?? 0);
$encounter = !empty($_POST['encounter']) ? (int)$_POST['encounter'] : null;
$level = trim($_POST['sensitivity_level'] ?? 'restricted');
$reason = trim($_POST['reason'] ?? '');
$userId = (int)($_SESSION['authUserID'] ?? 1);
$returnUrl = trim($_POST['return_url'] ?? '');

$res = AdminService::triggerBreakGlass($pid, $encounter, $level, $reason, $userId);
if (!empty($res['success'])) {
    if (!isset($_SESSION['carelio_breakglass_unlocked'])) {
        $_SESSION['carelio_breakglass_unlocked'] = [];
    }
    $_SESSION['carelio_breakglass_unlocked'][$pid] = true;
    $fallback = ($GLOBALS['webroot'] ?? '/carelioemr/oemr') . '/interface/patient_file/summary/demographics.php?set_pid=' . $pid;
    header('Location: ' . ($returnUrl !== '' ? $returnUrl : $fallback));
    exit();
}

echo '<h3>Break-Glass Refused</h3><p>' . htmlspecialchars($res['error'] ?? 'Emergency reason is required.') . '</p>';
