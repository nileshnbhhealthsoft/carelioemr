<?php

require_once(__DIR__ . "/../../../globals.php");
require_once(__DIR__ . "/src/Services/PatientContextService.php");

use OpenEMR\Common\Acl\AclMain;
use OpenEMR\Modules\CarelioCore\Services\PatientContextService;

header('Content-Type: application/json; charset=utf-8');

$authorized = AclMain::aclCheckCore('admin', 'super')
    || AclMain::aclCheckCore('admin', 'practice')
    || AclMain::aclCheckCore('patients', 'demo')
    || AclMain::aclCheckCore('patients', 'appt')
    || AclMain::aclCheckCore('patients', 'med')
    || AclMain::aclCheckCore('encounters', 'notes');

if (!$authorized) {
    http_response_code(403);
    echo json_encode(['items' => [], 'error' => 'Unauthorized']);
    exit;
}

if (isset($_GET['encounters_for_pid'])) {
    echo json_encode([
        'items' => PatientContextService::getPatientEncounters((int)$_GET['encounters_for_pid'], 30),
    ]);
    exit;
}

$q = (string)($_GET['q'] ?? '');
echo json_encode([
    'items' => PatientContextService::searchPatients($q, 25),
]);
