<?php

require_once __DIR__ . '/../../../../globals.php';

use OpenEMR\Common\Acl\AccessDeniedHelper;
use OpenEMR\Common\Acl\AclMain;
use OpenEMR\Common\Csrf\CsrfUtils;
use OpenEMR\Common\Logging\EventAuditLogger;
use OpenEMR\Common\Uuid\UuidRegistry;
use OpenEMR\Common\Session\SessionWrapperFactory;
use OpenEMR\Core\Header;
use OpenEMR\Core\OEGlobalsBag;
use OpenEMR\Modules\PrescriptionLookup\Prescription\OcrService;
use OpenEMR\Modules\PrescriptionLookup\Prescription\PatientDetailsCorrectionMemory;
use OpenEMR\Modules\PrescriptionLookup\Prescription\PatientDetailsNlpService;
use OpenEMR\Modules\PrescriptionLookup\Prescription\PatientMatcher;
use OpenEMR\Modules\PrescriptionLookup\Prescription\PrescriptionTextParser;
use OpenEMR\Services\EncounterService;
use OpenEMR\Services\FormService;
use OpenEMR\Services\PrescriptionService;
use OpenEMR\Services\AppointmentService;
use OpenEMR\Services\PatientNameHistoryService;

$srcdir = OEGlobalsBag::getInstance()->getSrcDir();
require_once $srcdir . '/options.inc.php';

if (!AclMain::aclCheckCore('patients', 'med')) {
    AccessDeniedHelper::denyWithTemplate(
        'ACL check failed for patients/med: Patient Detail Lookup',
        xl('Patient Detail Lookup')
    );
}

$session = SessionWrapperFactory::getInstance()->getActiveSession();
$csrfToken = CsrfUtils::collectCsrfToken(session: $session);
$errorMessage = '';
$ocrText = '';
$scanComplete = false;
$matchAttempted = false;
$manualSearchAttempted = false;
$manualSearchCompleted = false;
$matches = [];
$nlpStatus = [];
$nlpWarnings = [];
$ocrConfidence = null;
$ocrMethod = '';
$ocrVariantsTested = 0;
$ocrVariantsFailed = 0;
$ocrConfidenceAllowsAutomaticLookup = false;
$feedbackMessage = '';
$feedbackSuggestionFields = [];
$feedbackConflictFields = [];
$scanToken = '';
$lookupToken = '';
$createdPatientId = null;
$updatedPatientId = null;
$appointmentDate = '';
$appointmentDateFromScan = false;
$appointmentTime = '';
$appointmentCreatedId = null;
$appointmentCreatedPatientId = null;
$prescriptionFields = array_fill_keys([
    'medication_name',
    'strength',
    'dosage',
    'route',
    'frequency',
    'duration',
    'quantity',
    'refills',
    'prescription_date',
    'prescriber',
    'pharmacy',
    'instructions',
], '');
$prescriptionDetected = false;
$prescriptionReviewVisible = false;
$prescriptionPatientId = null;
$prescriptionEncounterId = null;
$createdPrescriptionId = null;
$prescriptionSavedAppointmentPending = false;
$procedureFields = array_fill_keys([
    'procedure_name',
    'procedure_code',
    'diagnosis',
    'ordering_provider',
    'lab_name',
    'order_date',
    'requested_date',
    'collection_date',
    'priority',
    'specimen_type',
    'specimen_site',
    'collection_method',
    'fasting',
    'clinical_history',
    'patient_instructions',
], '');
$procedureDetected = false;
$procedureFlowVisible = false;
$procedureFlowStage = '';
$procedurePatientId = null;
$procedureProviderId = 0;
$procedureFacilityId = 0;
$procedureAppointmentDate = '';
$procedureAppointmentTime = '';
$procedureEncounterDate = date('Y-m-d');
$procedureEncounterReason = '';
$procedureEncounterCategoryId = 0;
$procedureWorkflowError = '';
$orderWorkflowVisible = false;
$orderWorkflowEncounterId = null;
$orderWorkflowPatientId = null;
$orderWorkflowError = '';
$updatePatientId = null;
$updateFormVisible = false;
$updateFieldIds = [];
$action = '';
$fields = ['ssn' => '', 'first_name' => '', 'last_name' => '', 'dob' => ''];
$whoLayoutFields = [];
$whoRawValues = [];
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
    $lookupToken = is_string($_GET['lookup_token'] ?? null) ? $_GET['lookup_token'] : '';
}
$whoFieldResult = sqlStatement(
    "SELECT lo.*
       FROM layout_options AS lo
       JOIN layout_group_properties AS gp
         ON gp.grp_form_id = lo.form_id
        AND gp.grp_group_id = lo.group_id
      WHERE lo.form_id = 'DEM'
        AND LOWER(gp.grp_title) = 'who'
        AND lo.uor > 0
        AND lo.field_id != ''
        AND lo.field_id NOT IN ('birth_fname', 'birth_mname', 'birth_lname')
      ORDER BY lo.seq"
);
while ($whoField = sqlFetchArray($whoFieldResult)) {
    $whoLayoutFields[] = $whoField;
}
$whoConditionStr = '';
foreach ($whoLayoutFields as $whoField) {
    accumActionConditions($whoField, $whoConditionStr);
}
$whoValues = [];
foreach ($whoLayoutFields as $whoField) {
    $whoValues[$whoField['field_id']] = '';
}

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    CsrfUtils::checkCsrfInput(INPUT_POST, session: $session, dieOnFail: true);
    $action = is_string($_POST['action'] ?? null) ? $_POST['action'] : '';

    if ($action === 'scan') {
        $upload = $_FILES['prescription_image'] ?? null;
        if (!is_array($upload) || ($upload['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
            $errorMessage = xlt('Choose a patient detail image, CSV, or Excel file to scan.');
        } else {
            try {
                $ocrResult = (new OcrService())->extractUploadedDocument($upload);
                    $ocrText = $ocrResult['text'];
                    $ocrConfidence = $ocrResult['confidence'];
                    $ocrMethod = $ocrResult['method'];
                    $ocrVariantsTested = $ocrResult['variants_tested'];
                    $ocrVariantsFailed = $ocrResult['variants_failed'];
                    $ocrConfidenceAllowsAutomaticLookup = $ocrConfidence >= 65;
                    $textParser = new PrescriptionTextParser();
                    $appointmentDate = $textParser->extractAppointmentDate($ocrText);
                    $appointmentDateFromScan = $appointmentDate !== '';
                    $appointmentTime = $textParser->extractAppointmentTime($ocrText);
                    $prescriptionFields = $textParser->extractPrescriptionFields($ocrText);
                    $prescriptionDetected = $prescriptionFields['medication_name'] !== '';
                    $procedureFields = $textParser->extractProcedureOrderFields($ocrText);
                    $procedureDetected = hasProcedureOrderDetails($procedureFields);
                    $extraction = (new PatientDetailsNlpService())->extract($ocrText);
                    $fields = $extraction['fields'];
                    $nlpStatus = $extraction['status'];
                    $nlpWarnings = $extraction['warnings'];
                    if (($nlpStatus['name'] ?? '') === 'not_found') {
                        $ruleFields = $textParser->parse($ocrText, false);
                        if ($ruleFields['first_name'] !== '' && $ruleFields['last_name'] !== '') {
                            $fields['first_name'] = $ruleFields['first_name'];
                            $fields['last_name'] = $ruleFields['last_name'];
                            $nlpStatus['name'] = 'rule_candidate';
                        }
                    }
                    try {
                        $correctionMemory = new PatientDetailsCorrectionMemory();
                        $scanToken = bin2hex(random_bytes(16));
                        $scanSources = $session->get('patient_detail_lookup_scan_sources') ?? [];
                        if (!is_array($scanSources)) {
                            $scanSources = [];
                        }
                        $scanSources[$scanToken] = $correctionMemory->protectScanSources($fields);
                        while (count($scanSources) > 5) {
                            array_shift($scanSources);
                        }
                        $session->set('patient_detail_lookup_scan_sources', $scanSources);

                        $correctionResult = $ocrConfidenceAllowsAutomaticLookup
                            ? $correctionMemory->apply($fields)
                            : ['fields' => $fields, 'applied' => [], 'conflicts' => []];
                        $fields = $correctionResult['fields'];
                        $feedbackSuggestionFields = $correctionResult['applied'];
                        $feedbackConflictFields = $correctionResult['conflicts'];
                    } catch (Throwable $exception) {
                        error_log('Patient detail correction feedback is unavailable: ' . $exception->getMessage());
                        $scanToken = '';
                        $feedbackMessage = xlt('Correction suggestions and feedback are unavailable. Check the module database update and encryption setup.');
                    }
                    $whoValues = mapScannedWhoValues($fields, $whoLayoutFields, $whoRawValues);
                    $scanComplete = true;
                    EventAuditLogger::getInstance()->newEvent(
                        'prescription_ocr_scan',
                        $session->get('authUser'),
                        $session->get('authProvider'),
                        1,
                        'Processed patient detail image with local OCR and local NLP',
                        null
                    );
                } catch (Throwable $exception) {
                    error_log('Patient detail OCR/NLP extraction failed: ' . $exception->getMessage());
                    $detail = preg_replace('/[\r\n\t]+/', ' ', $exception->getMessage()) ?? '';
                    $errorMessage = xlt('Local OCR or NLP could not process the image. Check the local OCR and NLP setup, or enter patient details below.')
                        . ($detail !== '' ? ' ' . xlt('Diagnostic:') . ' ' . mb_substr($detail, 0, 500) : '');
                }

                if ($scanComplete) {
                    $hasName = $fields['first_name'] !== '' && $fields['last_name'] !== '';
                    $hasLookupIdentifiers = $fields['ssn'] !== '' || $hasName;
                    $matchAttempted = true;
                    if ($hasLookupIdentifiers) {
                        try {
                            $matches = (new PatientMatcher())->findCandidates(
                                $fields['ssn'],
                                $fields['first_name'],
                                $fields['last_name'],
                                $fields['dob']
                            );
                            $matchAttempted = true;
                            EventAuditLogger::getInstance()->newEvent(
                                'prescription_patient_lookup',
                                $session->get('authUser'),
                                $session->get('authProvider'),
                                1,
                                'Automatically checked patient details against existing patients',
                                null
                            );
                        } catch (Throwable $exception) {
                            error_log('Patient detail lookup failed: ' . $exception->getMessage());
                            $errorMessage = xlt('The patient lookup could not be completed.');
                            $matchAttempted = false;
                        }
                    }

                    $lookupToken = bin2hex(random_bytes(16));
                    $lookupScans = $session->get('patient_detail_lookup_scans') ?? [];
                    if (!is_array($lookupScans)) {
                        $lookupScans = [];
                    }
                    $lookupScans[$lookupToken] = [
                        'fields' => $fields,
                        'who_values' => $whoValues,
                        'who_raw_values' => $whoRawValues,
                        'scan_token' => $scanToken,
                        'appointment_date' => $appointmentDate,
                        'appointment_time' => $appointmentTime,
                        'prescription' => $prescriptionFields,
                        'procedure' => $procedureFields,
                    ];
                    while (count($lookupScans) > 5) {
                        array_shift($lookupScans);
                    }
                    $session->set('patient_detail_lookup_scans', $lookupScans);
                }
        }
    } elseif ($action === 'manual_patient_search') {
        $lookupToken = is_string($_POST['lookup_token'] ?? null) ? $_POST['lookup_token'] : '';
        $lookupState = loadPatientDetailScan($session, $lookupToken);
        $manualSearchAttempted = true;
        $matchAttempted = true;
        if ($lookupState === null) {
            $errorMessage = xlt('The scanned patient details expired. Scan the document again before searching.');
        } else {
            $scanToken = is_string($lookupState['scan_token'] ?? null)
                ? $lookupState['scan_token']
                : '';
            $fields = $lookupState['fields'];
            $whoRawValues = $lookupState['who_raw_values'];
            $fields['first_name'] = trim(is_string($_POST['manual_first_name'] ?? null)
                ? $_POST['manual_first_name']
                : '');
            $fields['last_name'] = trim(is_string($_POST['manual_last_name'] ?? null)
                ? $_POST['manual_last_name']
                : '');
            $fields['dob'] = trim(is_string($_POST['manual_dob'] ?? null)
                ? $_POST['manual_dob']
                : '');
            try {
                $lookupState['manual_match_ids'] = [];
                $lookupState['manual_search_completed'] = false;
                savePatientDetailScan($session, $lookupToken, $lookupState);
                if ($fields['first_name'] === '' || $fields['last_name'] === '') {
                    throw new RuntimeException('Enter both first and last name to search patients.');
                }
                if (mb_strlen($fields['first_name']) > 100 || mb_strlen($fields['last_name']) > 100) {
                    throw new RuntimeException('First and last names must be 100 characters or fewer.');
                }
                if ($fields['dob'] !== '' && !validPrescriptionDate($fields['dob'])) {
                    throw new RuntimeException('Enter a valid date of birth or clear the field.');
                }

                $matches = (new PatientMatcher())->findCandidates(
                    '',
                    $fields['first_name'],
                    $fields['last_name'],
                    $fields['dob']
                );
                $whoValues = mapScannedWhoValues($fields, $whoLayoutFields, $whoRawValues);
                $lookupState['fields'] = $fields;
                $lookupState['who_values'] = $whoValues;
                $lookupState['manual_match_ids'] = array_values(array_unique(array_map(
                    static fn(array $candidate): int => (int)$candidate['pid'],
                    $matches
                )));
                $lookupState['manual_search_completed'] = true;
                savePatientDetailScan($session, $lookupToken, $lookupState);
                $manualSearchCompleted = true;
                if (($_POST['remember_corrections'] ?? '') === '1') {
                    if ($matches === []) {
                        $feedbackMessage = xlt('No correction was saved because the manual search found no matching patient.');
                    } elseif ($scanToken === '') {
                        $feedbackMessage = xlt('Correction memory is unavailable for this scan.');
                    } else {
                        try {
                            $savedFields = rememberPatientDetailCorrections($session, $scanToken, $fields);
                            if ($savedFields !== []) {
                                $feedbackMessage = xlt('The corrected values were saved securely for future scans of the same extracted values.');
                            }
                        } catch (Throwable $exception) {
                            error_log('Manual patient lookup correction save failed: ' . $exception->getMessage());
                            $feedbackMessage = xlt('The search completed, but the correction could not be saved.');
                        }
                    }
                }
                try {
                    EventAuditLogger::getInstance()->newEvent(
                        'prescription_patient_lookup',
                        $session->get('authUser'),
                        $session->get('authProvider'),
                        1,
                        'Searched patients using manually reviewed name and date of birth',
                        null
                    );
                } catch (Throwable $exception) {
                    error_log('Manual patient lookup audit event failed: ' . $exception->getMessage());
                }
            } catch (RuntimeException $exception) {
                $errorMessage = xlt($exception->getMessage());
            } catch (Throwable $exception) {
                error_log('Manual patient detail lookup failed: ' . $exception->getMessage());
                $errorMessage = xlt('The patient lookup could not be completed.');
            }
        }
    } elseif (in_array($action, ['prepare_update', 'update_patient', 'cancel_update'], true)) {
        $lookupToken = is_string($_POST['lookup_token'] ?? null) ? $_POST['lookup_token'] : '';
        $lookupState = loadPatientDetailScan($session, $lookupToken);
        $patientId = filter_var($_POST['pid'] ?? null, FILTER_VALIDATE_INT);
        if ($lookupState === null || $patientId === false || $patientId < 1) {
            $errorMessage = xlt('The scanned patient details expired. Scan the document again before updating a patient.');
        } else {
            $fields = $lookupState['fields'];
            $whoValues = $lookupState['who_values'];
            $whoRawValues = $lookupState['who_raw_values'];
            $scanToken = is_string($_POST['scan_token'] ?? null) ? $_POST['scan_token'] : '';
            $updatePatientId = (int)$patientId;
            $updateFormVisible = true;
            $updateFieldIds = getExtractedWhoFieldIds($whoLayoutFields, $whoValues);
            $matchAttempted = true;
            try {
                $matches = (new PatientMatcher())->findCandidates(
                    $fields['ssn'],
                    $fields['first_name'],
                    $fields['last_name'],
                    $fields['dob']
                );
                $isCandidate = false;
                foreach ($matches as $candidate) {
                    if ((int)$candidate['pid'] === $updatePatientId) {
                        $isCandidate = true;
                        break;
                    }
                }
                if (!$isCandidate) {
                    $errorMessage = xlt('The selected patient is no longer a match for this scan. Review the lookup results before continuing.');
                    $updatePatientId = null;
                    $updateFormVisible = false;
                } else {
                    if (!AclMain::aclCheckCore('patients', 'demo', '', 'write')) {
                        AccessDeniedHelper::deny('Updating demographics is not authorized');
                    }
                    $patientAccess = getPatientData($updatePatientId, 'squad');
                    if (!empty($patientAccess['squad']) && !AclMain::aclCheckCore('squads', $patientAccess['squad'])) {
                        AccessDeniedHelper::deny('Unauthorized access to patient squad');
                    }
                    if ($action === 'cancel_update') {
                        $updatePatientId = null;
                        $updateFormVisible = false;
                    } elseif ($action === 'update_patient') {
                        foreach ($whoLayoutFields as $whoField) {
                            $fieldId = (string)$whoField['field_id'];
                            if (!in_array($fieldId, $updateFieldIds, true)) {
                                continue;
                            }
                            if ((int)$whoField['data_type'] === 52) {
                                $whoValues[$fieldId] = is_string($_POST['previous_name'] ?? null)
                                    ? trim($_POST['previous_name'])
                                    : '';
                            } elseif (isset($_POST['form_' . $fieldId])) {
                                $value = get_layout_form_value($whoField);
                                $whoValues[$fieldId] = is_scalar($value) ? trim((string)$value) : '';
                            } else {
                                $whoValues[$fieldId] = '';
                            }
                        }

                        $patientData = [];
                        foreach ($whoLayoutFields as $whoField) {
                            $fieldId = (string)$whoField['field_id'];
                            if (!in_array($fieldId, $updateFieldIds, true)
                                || (int)$whoField['data_type'] === 52
                                || !isset($_POST['form_' . $fieldId])) {
                                continue;
                            }
                            $value = get_layout_form_value($whoField);
                            if (is_scalar($value) && trim((string)$value) !== '') {
                                $value = trim((string)$value);
                                if (in_array((int)$whoField['data_type'], [1, 46], true)
                                    && !isValidWhoListSelection($whoField, $value)) {
                                    throw new RuntimeException('Choose a valid active option for ' . (string)$whoField['title'] . '.');
                                }
                                $patientData[$fieldId] = $value;
                            }
                        }
                        if (isset($patientData['ss'])) {
                            $normalizedSsn = preg_replace('/\D/', '', (string)$patientData['ss']) ?? '';
                            if (!isValidPatientDetailSsn($normalizedSsn)) {
                                throw new RuntimeException('Enter a valid SSN or clear the SSN field.');
                            }
                            $patientData['ss'] = $normalizedSsn;
                        }
                        if (isset($patientData['DOB']) && !validPrescriptionDate((string)$patientData['DOB'])) {
                            throw new RuntimeException('Enter a valid date of birth or clear the field.');
                        }
                        if (isset($patientData['pubpid']) && $patientData['pubpid'] !== '') {
                            $existingPublicId = sqlQuery(
                                'SELECT pid FROM patient_data WHERE pubpid = ? AND pid != ?',
                                [$patientData['pubpid'], $updatePatientId]
                            );
                            if (!empty($existingPublicId['pid'])) {
                                throw new RuntimeException('The external patient identifier is already in use.');
                            }
                        }

                        $previousName = $whoValues['name_history'] ?? '';
                        $previousNameParts = [];
                        if ($previousName !== '' && in_array('name_history', $updateFieldIds, true)) {
                            $previousNameParts = preg_split('/\s+/u', $previousName, -1, PREG_SPLIT_NO_EMPTY);
                            if (!is_array($previousNameParts) || count($previousNameParts) < 2) {
                                throw new RuntimeException('Enter at least a first and last name for the previous name, or clear the field.');
                            }
                        }

                        if ($patientData === [] && $previousName === '') {
                            throw new RuntimeException('No extracted values were provided for update.');
                        }

                        if ($patientData !== []) {
                            $updatedRecordId = updatePatientData($updatePatientId, $patientData);
                            if ((int)$updatedRecordId !== $updatePatientId) {
                                throw new RuntimeException('OpenEMR did not confirm the patient demographics update.');
                            }
                        }
                        if ($previousName !== '' && in_array('name_history', $updateFieldIds, true)) {
                            $previousNameLast = array_pop($previousNameParts);
                            $previousNameFirst = array_shift($previousNameParts);
                            try {
                                $nameHistoryId = (new PatientNameHistoryService())->createPatientNameHistory(
                                    $updatePatientId,
                                    [
                                        'previous_name_prefix' => '',
                                        'previous_name_first' => $previousNameFirst,
                                        'previous_name_middle' => implode(' ', $previousNameParts),
                                        'previous_name_last' => $previousNameLast,
                                        'previous_name_suffix' => '',
                                        'previous_name_enddate' => null,
                                    ]
                                );
                                if ($nameHistoryId === false) {
                                    $feedbackMessage = xlt('Patient details were updated, but the previous name was not added because it already exists.');
                                }
                            } catch (Throwable $exception) {
                                error_log('Previous patient name update failed: ' . $exception->getMessage());
                                $feedbackMessage = xlt('Patient details were updated, but the previous name could not be saved.');
                            }
                        }
                        $updatedPatientId = $updatePatientId;
                        $updatePatientId = null;
                        $updateFormVisible = false;
                        if (($_POST['remember_corrections'] ?? '') === '1') {
                            try {
                                $reviewedFields = $fields;
                                $reviewedFields['ssn'] = (string)($whoValues['ss'] ?? '');
                                $reviewedFields['first_name'] = (string)($whoValues['fname'] ?? '');
                                $reviewedFields['last_name'] = (string)($whoValues['lname'] ?? '');
                                $savedFields = rememberPatientDetailCorrections($session, $scanToken, $reviewedFields);
                                if ($savedFields !== []) {
                                    $feedbackMessage = xlt('Reviewed corrections were saved securely for future scans of the same extracted values.');
                                }
                            } catch (Throwable $exception) {
                                error_log('Patient detail correction feedback save failed: ' . $exception->getMessage());
                                $feedbackMessage = xlt('Patient details were updated, but correction feedback could not be saved.');
                            }
                        }
                        try {
                            EventAuditLogger::getInstance()->newEvent(
                                'prescription_patient_updated',
                                $session->get('authUser'),
                                $session->get('authProvider'),
                                1,
                                'Updated existing patient demographics from reviewed patient detail scan',
                                null
                            );
                        } catch (Throwable $exception) {
                            error_log('Patient detail update audit event failed: ' . $exception->getMessage());
                        }
                    }
                }
            } catch (RuntimeException $exception) {
                $errorMessage = xlt($exception->getMessage());
                $updatePatientId = (int)$patientId;
                $updateFormVisible = true;
            } catch (Throwable $exception) {
                error_log('Patient detail update failed: ' . $exception->getMessage());
                $errorMessage = xlt('The patient details could not be updated.');
                $updatePatientId = (int)$patientId;
                $updateFormVisible = true;
            }
        }
    } elseif (in_array($action, ['start_procedure_flow', 'create_procedure_encounter'], true)) {
        $lookupToken = is_string($_POST['lookup_token'] ?? null) ? $_POST['lookup_token'] : '';
        $lookupState = loadPatientDetailScan($session, $lookupToken);
        $patientId = filter_var($_POST['pid'] ?? null, FILTER_VALIDATE_INT);
        if ($lookupState === null || $patientId === false || $patientId < 1) {
            $errorMessage = xlt('The scanned patient details expired. Scan the document again.');
        } elseif (!AclMain::aclCheckForm('newpatient', '', ['write', 'addonly'])) {
            AccessDeniedHelper::denyWithTemplate(
                'ACL check failed for newpatient form in patient order workflow',
                xl('Create Encounter')
            );
        } else {
            $procedurePatientId = (int)$patientId;
            $procedureFields = array_merge($procedureFields, $lookupState['procedure'] ?? []);
            $prescriptionFields = array_merge($prescriptionFields, $lookupState['prescription'] ?? []);
            $procedureDetected = hasProcedureOrderDetails($procedureFields);
            $prescriptionDetected = trim($prescriptionFields['medication_name']) !== '';
            $procedureFlowVisible = true;
            $procedureProviderId = (int)($lookupState['procedure_workflow']['provider_id'] ?? $session->get('authUserID'));
            $procedureFacilityId = (int)($lookupState['procedure_workflow']['facility_id'] ?? $session->get('pc_facility'));
            $procedureAppointmentDate = is_string($lookupState['procedure_workflow']['appointment_date'] ?? null)
                ? $lookupState['procedure_workflow']['appointment_date']
                : (is_string($lookupState['appointment_date'] ?? null) ? $lookupState['appointment_date'] : '');
            $procedureAppointmentTime = is_string($lookupState['procedure_workflow']['appointment_time'] ?? null)
                ? $lookupState['procedure_workflow']['appointment_time']
                : (is_string($lookupState['appointment_time'] ?? null) ? $lookupState['appointment_time'] : '');
            $procedureEncounterDate = date('Y-m-d');
            $procedureEncounterReason = $procedureFields['diagnosis'] !== ''
                ? $procedureFields['diagnosis']
                : (trim($procedureFields['procedure_name']) !== ''
                    ? trim('Scanned procedure order: ' . $procedureFields['procedure_name'])
                    : (trim($prescriptionFields['medication_name']) !== ''
                        ? 'Scanned prescription order'
                        : 'Scanned clinical order'));
            $storedWorkflow = is_array($lookupState['procedure_workflow'] ?? null)
                ? $lookupState['procedure_workflow']
                : [];
            $procedureFlowStage = (string)($storedWorkflow['stage'] ?? 'appointment');
            $matchAttempted = true;

            try {
                if (!isPatientSelectedForScan($lookupState, $procedurePatientId)) {
                    throw new RuntimeException('The selected patient is no longer a match for this scan. Review the lookup results before continuing.');
                }
                $patientAccess = getPatientData($procedurePatientId, 'squad');
                if (!empty($patientAccess['squad']) && !AclMain::aclCheckCore('squads', $patientAccess['squad'])) {
                    AccessDeniedHelper::deny('Unauthorized access to patient squad');
                }

                $lookupScans = $session->get('patient_detail_lookup_scans') ?? [];
                $scanState = is_array($lookupScans) ? ($lookupScans[$lookupToken] ?? null) : null;
                if (!is_array($scanState)) {
                    throw new RuntimeException('The scan session expired. Scan the document again.');
                }

                if ($action === 'start_procedure_flow') {
                    $workflow = is_array($scanState['procedure_workflow'] ?? null)
                        ? $scanState['procedure_workflow']
                        : [];
                    if (empty($workflow['stage'])) {
                        $workflow = ['stage' => 'appointment'];
                    }
                    if ($workflow['stage'] === 'appointment') {
                        $appointmentChoice = is_string($_POST['appointment_choice'] ?? null)
                            ? $_POST['appointment_choice']
                            : 'yes';
                        if (!in_array($appointmentChoice, ['yes', 'no'], true)) {
                            throw new RuntimeException('Choose whether to create an appointment.');
                        }
                        $workflow['appointment_choice'] = $appointmentChoice;
                        if ($appointmentChoice === 'yes') {
                            if (!AclMain::aclCheckCore('patients', 'appt', '', ['write', 'wsome'])) {
                                AccessDeniedHelper::denyWithTemplate(
                                    'ACL check failed for patients/appt: Create Appointment from Patient Order Workflow',
                                    xl('Create Appointment')
                                );
                            }
                            $procedureAppointmentDate = is_string($_POST['appointment_date'] ?? null)
                                ? trim($_POST['appointment_date'])
                                : (string)($scanState['appointment_date'] ?? '');
                            $procedureAppointmentTime = is_string($scanState['appointment_time'] ?? null)
                                ? $scanState['appointment_time']
                                : '';
                            if (!validAppointmentDate($procedureAppointmentDate)) {
                                throw new RuntimeException('Enter a valid appointment date.');
                            }
                            $appointmentIds = is_array($scanState['appointment_ids'] ?? null)
                                ? $scanState['appointment_ids']
                                : [];
                            $appointmentId = filter_var(
                                $appointmentIds[(string)$procedurePatientId] ?? null,
                                FILTER_VALIDATE_INT
                            );
                            $appointmentWasCreated = false;
                            if ($appointmentId === false || $appointmentId === null || $appointmentId < 1) {
                                $appointmentId = createPatientDetailAppointment(
                                    $procedurePatientId,
                                    $procedureAppointmentDate,
                                    $procedureAppointmentTime,
                                    $session,
                                    null,
                                    null,
                                    $procedureEncounterReason
                                );
                                $appointmentIds[(string)$procedurePatientId] = $appointmentId;
                                $appointmentWasCreated = true;
                            }
                            $appointmentRecord = sqlQuery(
                                'SELECT pc_eid, pc_eventDate, pc_startTime, pc_aid, pc_facility
                                   FROM openemr_postcalendar_events
                                  WHERE pc_eid = ? AND pc_pid = ?',
                                [$appointmentId, $procedurePatientId]
                            );
                            if (empty($appointmentRecord['pc_eid']) || empty($appointmentRecord['pc_eventDate'])) {
                                throw new RuntimeException('OpenEMR could not verify the appointment that was created.');
                            }
                            if ($appointmentWasCreated) {
                                try {
                                    EventAuditLogger::getInstance()->newEvent(
                                        'prescription_appointment_created',
                                        $session->get('authUser'),
                                        $session->get('authProvider'),
                                        1,
                                        'Created appointment from reviewed patient detail scan',
                                        $procedurePatientId
                                    );
                                } catch (Throwable $exception) {
                                    error_log('Appointment audit event for patient order workflow failed: ' . $exception->getMessage());
                                }
                            }
                            $scanState['appointment_ids'] = $appointmentIds;
                            $workflow['appointment_date'] = (string)$appointmentRecord['pc_eventDate'];
                            $workflow['appointment_time'] = substr((string)$appointmentRecord['pc_startTime'], 0, 5);
                            $workflow['provider_id'] = (int)$appointmentRecord['pc_aid'];
                            $workflow['facility_id'] = (int)$appointmentRecord['pc_facility'];
                            $appointmentDate = $workflow['appointment_date'];
                            $appointmentCreatedId = $appointmentId;
                            $appointmentCreatedPatientId = $procedurePatientId;
                        }
                        $workflow['stage'] = 'encounter';
                        $workflow['encounter_reason'] = $procedureEncounterReason;
                        $scanState['procedure_workflow'] = $workflow;
                        savePatientDetailScan($session, $lookupToken, $scanState);
                        header('Location: prescription_scan.php?' . http_build_query([
                            'lookup_token' => $lookupToken,
                            'pid' => $procedurePatientId,
                        ], '', '&', PHP_QUERY_RFC3986));
                        exit;
                    }
                    $scanState['procedure_workflow'] = $workflow;
                    savePatientDetailScan($session, $lookupToken, $scanState);
                    $procedureFlowStage = (string)$workflow['stage'];
                } else {
                    $phase = is_string($_POST['workflow_phase'] ?? null) ? $_POST['workflow_phase'] : '';
                    $workflow = is_array($scanState['procedure_workflow'] ?? null)
                        ? $scanState['procedure_workflow']
                        : [];
                    if ($phase === 'appointment' && ($workflow['stage'] ?? '') === 'appointment') {
                        $procedureFlowStage = 'appointment';
                        $appointmentChoice = is_string($_POST['appointment_choice'] ?? null)
                            ? $_POST['appointment_choice']
                            : '';
                        if (!in_array($appointmentChoice, ['yes', 'no'], true)) {
                            throw new RuntimeException('Choose whether to create an appointment.');
                        }
                        $workflow['appointment_choice'] = $appointmentChoice;
                        if ($appointmentChoice === 'yes') {
                            if (!AclMain::aclCheckCore('patients', 'appt', '', ['write', 'wsome'])) {
                                AccessDeniedHelper::denyWithTemplate(
                                    'ACL check failed for patients/appt: Create Appointment from Patient Order Workflow',
                                    xl('Create Appointment')
                                );
                            }
                            $procedureAppointmentDate = is_string($_POST['appointment_date'] ?? null)
                                ? trim($_POST['appointment_date'])
                                : '';
                            $procedureAppointmentTime = is_string($_POST['appointment_time'] ?? null)
                                ? trim($_POST['appointment_time'])
                                : '';
                            $procedureProviderId = filter_var($_POST['provider_id'] ?? null, FILTER_VALIDATE_INT) ?: 0;
                            $procedureFacilityId = filter_var($_POST['facility_id'] ?? null, FILTER_VALIDATE_INT) ?: 0;
                            if (!validAppointmentDate($procedureAppointmentDate)) {
                                throw new RuntimeException('Enter a valid appointment date.');
                            }
                            if (!preg_match('/^(?:[01]\d|2[0-3]):[0-5]\d$/', $procedureAppointmentTime)) {
                                throw new RuntimeException('Enter an appointment time.');
                            }
                            $provider = sqlQuery(
                                'SELECT id FROM users WHERE id = ? AND authorized != 0 AND active = 1',
                                [$procedureProviderId]
                            );
                            $facility = sqlQuery(
                                'SELECT id FROM facility WHERE id = ? AND service_location = 1',
                                [$procedureFacilityId]
                            );
                            if (empty($provider['id']) || empty($facility['id'])) {
                                throw new RuntimeException('Choose an active provider and service location for the appointment.');
                            }
                            $appointmentIds = is_array($scanState['appointment_ids'] ?? null)
                                ? $scanState['appointment_ids']
                                : [];
                            $appointmentId = filter_var($appointmentIds[(string)$procedurePatientId] ?? null, FILTER_VALIDATE_INT);
                            if ($appointmentId === false || $appointmentId === null || $appointmentId < 1) {
                                $appointmentId = createPatientDetailAppointment(
                                    $procedurePatientId,
                                    $procedureAppointmentDate,
                                    $procedureAppointmentTime,
                                    $session,
                                    $procedureProviderId,
                                    $procedureFacilityId,
                                    $procedureEncounterReason
                                );
                                $scanState['appointment_ids'] = $appointmentIds;
                                $scanState['appointment_ids'][(string)$procedurePatientId] = $appointmentId;
                            }
                            $workflow['appointment_date'] = $procedureAppointmentDate;
                            $workflow['appointment_time'] = $procedureAppointmentTime;
                            $workflow['provider_id'] = $procedureProviderId;
                            $workflow['facility_id'] = $procedureFacilityId;
                            $appointmentDate = $procedureAppointmentDate;
                            $appointmentCreatedId = $appointmentId;
                            $appointmentCreatedPatientId = $procedurePatientId;
                        }
                        $workflow['stage'] = 'encounter';
                        $workflow['encounter_reason'] = $procedureEncounterReason;
                        $scanState['procedure_workflow'] = $workflow;
                        savePatientDetailScan($session, $lookupToken, $scanState);
                        $procedureFlowStage = 'encounter';
                        header('Location: prescription_scan.php?' . http_build_query([
                            'lookup_token' => $lookupToken,
                            'pid' => $procedurePatientId,
                        ], '', '&', PHP_QUERY_RFC3986));
                        exit;
                    } elseif ($phase === 'encounter'
                        && in_array($workflow['stage'] ?? '', ['encounter', 'encounter_deferred'], true)) {
                        $procedureFlowStage = 'encounter';
                        $encounterChoice = is_string($_POST['encounter_choice'] ?? null)
                            ? $_POST['encounter_choice']
                            : '';
                        if (!in_array($encounterChoice, ['yes', 'no'], true)) {
                            throw new RuntimeException('Choose whether to create an encounter now.');
                        }
                        if ($encounterChoice === 'no') {
                            $workflow['stage'] = 'encounter_deferred';
                            $scanState['procedure_workflow'] = $workflow;
                            savePatientDetailScan($session, $lookupToken, $scanState);
                            $procedureFlowStage = 'encounter_deferred';
                            $feedbackMessage = xlt('No encounter was created. Continue this workflow when the patient is seen or when an order-only encounter is authorized.');
                        } else {
                            $appointmentChoice = $workflow['appointment_choice'] ?? 'no';
                            $procedureProviderId = $appointmentChoice === 'yes'
                                ? (int)($workflow['provider_id'] ?? 0)
                                : (filter_var($_POST['provider_id'] ?? null, FILTER_VALIDATE_INT) ?: 0);
                            $procedureFacilityId = $appointmentChoice === 'yes'
                                ? (int)($workflow['facility_id'] ?? 0)
                                : (filter_var($_POST['facility_id'] ?? null, FILTER_VALIDATE_INT) ?: 0);
                            $procedureEncounterDate = $appointmentChoice === 'yes'
                                ? (string)($workflow['appointment_date'] ?? '')
                                : (is_string($_POST['encounter_date'] ?? null) ? trim($_POST['encounter_date']) : '');
                            $procedureEncounterReason = is_string($_POST['encounter_reason'] ?? null)
                                ? mb_substr(trim($_POST['encounter_reason']), 0, 255)
                                : $procedureEncounterReason;
                            $procedureEncounterCategoryId = filter_var($_POST['encounter_category'] ?? null, FILTER_VALIDATE_INT) ?: 0;
                            if (!validAppointmentDate($procedureEncounterDate)) {
                                throw new RuntimeException('Enter a valid encounter date.');
                            }
                            if ($procedureEncounterReason === '') {
                                throw new RuntimeException('Enter the reason for this encounter.');
                            }
                            $provider = sqlQuery(
                                'SELECT id, username, facility_id FROM users WHERE id = ? AND authorized != 0 AND active = 1',
                                [$procedureProviderId]
                            );
                            $facility = sqlQuery(
                                'SELECT id, billing_location, pos_code FROM facility WHERE id = ? AND service_location = 1',
                                [$procedureFacilityId]
                            );
                            $category = sqlQuery(
                                'SELECT pc_catid FROM openemr_postcalendar_categories WHERE pc_catid = ? AND pc_active = 1 AND pc_cattype = 0',
                                [$procedureEncounterCategoryId]
                            );
                            if (empty($provider['id']) || empty($facility['id']) || empty($category['pc_catid'])) {
                                throw new RuntimeException('Choose an active provider, service location, and encounter category.');
                            }
                            $encounterId = getScanEncounterId($scanState, $procedurePatientId);
                            if ($encounterId < 1 && $appointmentChoice === 'yes') {
                                $appointmentId = filter_var(
                                    $scanState['appointment_ids'][(string)$procedurePatientId] ?? null,
                                    FILTER_VALIDATE_INT
                                );
                                if ($appointmentId !== false && $appointmentId !== null && $appointmentId > 0) {
                                    $appointmentService = new AppointmentService();
                                    $encounterId = (int)$appointmentService->createEncounterForAppointment($appointmentId);
                                }
                            } elseif ($encounterId < 1) {
                                $patientUuidRow = sqlQuery(
                                    'SELECT uuid FROM patient_data WHERE pid = ?',
                                    [$procedurePatientId]
                                );
                                $patientUuid = is_string($patientUuidRow['uuid'] ?? null)
                                    ? UuidRegistry::uuidToString($patientUuidRow['uuid'])
                                    : '';
                                if ($patientUuid === '') {
                                    throw new RuntimeException('OpenEMR could not resolve the selected patient record.');
                                }
                                $billingFacility = (int)$facility['billing_location'] === 1
                                    ? $procedureFacilityId
                                    : (int)(sqlQuery(
                                        'SELECT id FROM facility WHERE billing_location = 1 ORDER BY id LIMIT 1'
                                    )['id'] ?? $procedureFacilityId);
                                $encounterData = [
                                    'pc_catid' => $procedureEncounterCategoryId,
                                    'class_code' => EncounterService::DEFAULT_CLASS_CODE,
                                    'puuid' => $patientUuid,
                                    'pid' => $procedurePatientId,
                                    'provider_id' => $procedureProviderId,
                                    'reason' => $procedureEncounterReason,
                                    'date' => $procedureEncounterDate,
                                    'facility_id' => $procedureFacilityId,
                                    'billing_facility' => $billingFacility > 0 ? $billingFacility : $procedureFacilityId,
                                    'pos_code' => $facility['pos_code'],
                                    'user' => (string)$session->get('authUser'),
                                    'group' => (string)$session->get('authProvider'),
                                ];
                                $encounterResult = (new EncounterService())->insertEncounter($patientUuid, $encounterData);
                                if (!$encounterResult->isValid() || !$encounterResult->hasData()) {
                                    error_log('Patient order workflow encounter validation failed: ' . json_encode($encounterResult->getValidationMessages()));
                                    throw new RuntimeException('OpenEMR could not create the encounter. Review the encounter details and try again.');
                                }
                                $createdEncounter = $encounterResult->getFirstDataResult();
                                $encounterId = is_array($createdEncounter)
                                    ? (int)($createdEncounter['encounter'] ?? 0)
                                    : 0;
                            }
                            if ($encounterId < 1) {
                                throw new RuntimeException('OpenEMR did not confirm the encounter was created.');
                            }
                            if (!patientDetailEncounterBelongsToPatient($encounterId, $procedurePatientId)) {
                                throw new RuntimeException('The encounter does not belong to the selected patient.');
                            }
                            $scanState['procedure_encounter_ids'][(string)$procedurePatientId] = $encounterId;
                            $workflow['stage'] = 'orders';
                            $workflow['encounter_date'] = $procedureEncounterDate;
                            $workflow['encounter_reason'] = $procedureEncounterReason;
                            $workflow['provider_id'] = $procedureProviderId;
                            $workflow['facility_id'] = $procedureFacilityId;
                            $workflow['encounter_category'] = $procedureEncounterCategoryId;
                            $scanState['procedure_workflow'] = $workflow;
                            savePatientDetailScan($session, $lookupToken, $scanState);
                            $orderWorkflowEncounterId = $encounterId;
                            $orderWorkflowVisible = true;
                            $procedureFlowVisible = false;
                        }
                    } else {
                        throw new RuntimeException('The workflow step expired. Start the patient order workflow again.');
                    }
                }
            } catch (RuntimeException $exception) {
                $procedureWorkflowError = $exception->getMessage();
            } catch (Throwable $exception) {
                error_log('Patient order workflow failed: ' . $exception->getMessage());
                $procedureWorkflowError = 'OpenEMR could not continue the patient order workflow.';
            }
        }
    } elseif (in_array($action, ['scan_order_document', 'open_workflow_procedure_order'], true)) {
        $lookupToken = is_string($_POST['lookup_token'] ?? null) ? $_POST['lookup_token'] : '';
        $lookupState = loadPatientDetailScan($session, $lookupToken);
        $patientId = filter_var($_POST['pid'] ?? null, FILTER_VALIDATE_INT);
        if ($lookupState === null || $patientId === false || $patientId < 1
            || !patientDetailEncounterBelongsToPatient(
                getScanEncounterId($lookupState, (int)$patientId),
                (int)$patientId
            )) {
            $errorMessage = xlt('The selected patient encounter is no longer available. Return to the patient workflow and try again.');
        } else {
            $procedurePatientId = (int)$patientId;
            $orderWorkflowEncounterId = getScanEncounterId($lookupState, $procedurePatientId);
            $orderWorkflowVisible = true;
            $procedureFields = array_merge($procedureFields, $lookupState['procedure'] ?? []);
            $prescriptionFields = array_merge($prescriptionFields, $lookupState['prescription'] ?? []);
            $procedureDetected = hasProcedureOrderDetails($procedureFields);
            $prescriptionDetected = trim($prescriptionFields['medication_name']) !== '';
            try {
                if (!isPatientSelectedForScan($lookupState, $procedurePatientId)) {
                    throw new RuntimeException('The selected patient is no longer a match for this scan.');
                }
                $patientAccess = getPatientData($procedurePatientId, 'squad');
                if (!empty($patientAccess['squad']) && !AclMain::aclCheckCore('squads', $patientAccess['squad'])) {
                    AccessDeniedHelper::deny('Unauthorized access to patient squad');
                }
                if ($action === 'scan_order_document') {
                    $requestedOrderType = is_string($_POST['order_type'] ?? null)
                        ? $_POST['order_type']
                        : '';
                    if ($requestedOrderType === 'prescription'
                        && !AclMain::aclCheckCore('patients', 'rx', '', ['write', 'addonly'])) {
                        AccessDeniedHelper::denyWithTemplate(
                            'ACL check failed for patients/rx: Upload Prescription from Patient Order Workflow',
                            xl('Prescription')
                        );
                    }
                    if ($requestedOrderType === 'procedure'
                        && (!AclMain::aclCheckCore('patients', 'lab', '', 'write')
                            || !AclMain::aclCheckForm('procedure_order', '', 'write'))) {
                        AccessDeniedHelper::denyWithTemplate(
                            'ACL check failed for procedure_order: Upload Procedure Order from Patient Order Workflow',
                            xl('Procedure Order')
                        );
                    }
                    if (!in_array($requestedOrderType, ['prescription', 'procedure'], true)) {
                        throw new RuntimeException('Choose whether the document contains a prescription or procedure order.');
                    }
                    $upload = $_FILES['order_document'] ?? null;
                    if (!is_array($upload) || ($upload['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
                        throw new RuntimeException('Choose a valid order document (JPEG, PNG, CSV, or XLSX) to scan.');
                    }
                    if (($_POST['confirm_order_patient'] ?? '') !== '1') {
                        throw new RuntimeException('Confirm that the uploaded order belongs to the selected patient.');
                    }
                    $ocrResult = (new OcrService())->extractUploadedDocument($upload);
                    $ocrText = $ocrResult['text'];
                    $textParser = new PrescriptionTextParser();
                    $documentIdentity = $textParser->parse($ocrResult['text'], false);
                    $hasDocumentIdentity = $documentIdentity['ssn'] !== ''
                        || $documentIdentity['first_name'] !== ''
                        || $documentIdentity['last_name'] !== ''
                        || $documentIdentity['dob'] !== '';
                    if ($hasDocumentIdentity) {
                        $selectedIdentity = sqlQuery(
                            'SELECT ss, fname, lname, DOB FROM patient_data WHERE pid = ?',
                            [$procedurePatientId]
                        );
                        if (!is_array($selectedIdentity)) {
                            throw new RuntimeException('The selected patient record could not be verified.');
                        }
                        $documentSsn = preg_replace('/\D/', '', $documentIdentity['ssn']) ?? '';
                        $selectedSsn = preg_replace('/\D/', '', (string)($selectedIdentity['ss'] ?? '')) ?? '';
                        $identityMismatch = ($documentSsn !== '' && $documentSsn !== $selectedSsn)
                            || ($documentIdentity['first_name'] !== ''
                                && strcasecmp(trim($documentIdentity['first_name']), trim((string)($selectedIdentity['fname'] ?? ''))) !== 0)
                            || ($documentIdentity['last_name'] !== ''
                                && strcasecmp(trim($documentIdentity['last_name']), trim((string)($selectedIdentity['lname'] ?? ''))) !== 0)
                            || ($documentIdentity['dob'] !== ''
                                && $documentIdentity['dob'] !== substr((string)($selectedIdentity['DOB'] ?? ''), 0, 10));
                        if ($identityMismatch) {
                            throw new RuntimeException('The uploaded document identifiers do not match the selected patient. Verify the chart and document before continuing.');
                        }
                    }
                    $newPrescriptionFields = $textParser->extractPrescriptionFields($ocrResult['text']);
                    $newProcedureFields = $textParser->extractProcedureOrderFields($ocrResult['text']);
                    $hasNewPrescription = trim($newPrescriptionFields['medication_name']) !== '';
                    $hasNewProcedure = hasProcedureOrderDetails($newProcedureFields);
                    $requestedOrderFound = $requestedOrderType === 'prescription'
                        ? $hasNewPrescription
                        : $hasNewProcedure;
                    if ($hasNewPrescription && AclMain::aclCheckCore('patients', 'rx', '', ['write', 'addonly'])) {
                        $lookupState['prescription'] = $newPrescriptionFields;
                    }
                    if ($hasNewProcedure
                        && AclMain::aclCheckCore('patients', 'lab', '', 'write')
                        && AclMain::aclCheckForm('procedure_order', '', 'write')) {
                        $lookupState['procedure'] = $newProcedureFields;
                    }
                    if (!$requestedOrderFound) {
                        throw new RuntimeException(
                            $requestedOrderType === 'prescription'
                                ? 'No labeled medication name was found. Upload a clearer prescription document.'
                                : 'No labeled procedure/test name or code was found. Upload a clearer procedure-order document.'
                        );
                    }
                    $lookupState['procedure_workflow']['last_order_scan_confidence'] = $ocrResult['confidence'];
                    savePatientDetailScan($session, $lookupToken, $lookupState);
                    try {
                        EventAuditLogger::getInstance()->newEvent(
                            'patient_order_document_scan',
                            $session->get('authUser'),
                            $session->get('authProvider'),
                            1,
                            'Processed additional ' . $requestedOrderType . ' document with local OCR',
                            $procedurePatientId
                        );
                    } catch (Throwable $exception) {
                        error_log('Additional order document scan audit event failed: ' . $exception->getMessage());
                    }
                    $procedureFields = array_merge($procedureFields, $lookupState['procedure'] ?? []);
                    $prescriptionFields = array_merge($prescriptionFields, $lookupState['prescription'] ?? []);
                    $procedureDetected = hasProcedureOrderDetails($procedureFields);
                    $prescriptionDetected = trim($prescriptionFields['medication_name']) !== '';
                    $feedbackMessage = xlt('The additional order document was scanned and its detected details are ready for review.');
                } else {
                    if (!AclMain::aclCheckCore('patients', 'lab', '', 'write')
                        || !AclMain::aclCheckForm('procedure_order', '', 'write')) {
                        AccessDeniedHelper::denyWithTemplate(
                            'ACL check failed for procedure_order write in patient order workflow',
                            xl('Procedure Order')
                        );
                    }
                    $prefill = [
                        'patient_id' => $procedurePatientId,
                        'encounter_id' => $orderWorkflowEncounterId,
                        'procedure' => $procedureFields,
                    ];
                    $session->set('patient_detail_procedure_order_prefill', $prefill);
                    $formUrl = '../../../../patient_file/encounter/encounter_top.php?'
                        . http_build_query([
                            'set_pid' => $procedurePatientId,
                            'set_encounter' => $orderWorkflowEncounterId,
                            'formname' => 'procedure_order',
                            'formdesc' => xl('Procedure Order'),
                        ]);
                    header('Location: ' . $formUrl);
                    exit;
                }
            } catch (RuntimeException $exception) {
                $orderWorkflowError = xlt($exception->getMessage());
            } catch (Throwable $exception) {
                error_log('Additional order document scan failed: ' . $exception->getMessage());
                $orderWorkflowError = xlt('The additional order document could not be processed.');
            }
        }
    } elseif (in_array($action, ['prepare_prescription', 'create_prescription'], true)) {
        $lookupToken = is_string($_POST['lookup_token'] ?? null) ? $_POST['lookup_token'] : '';
        $lookupState = loadPatientDetailScan($session, $lookupToken);
        $patientId = filter_var($_POST['pid'] ?? null, FILTER_VALIDATE_INT);
        if ($lookupState === null || $patientId === false || $patientId < 1
            || !is_array($lookupState['prescription'] ?? null)
            || trim((string)($lookupState['prescription']['medication_name'] ?? '')) === ''
            || !patientDetailEncounterBelongsToPatient(
                getScanEncounterId($lookupState, (int)$patientId),
                (int)$patientId
            )) {
            $errorMessage = xlt('The prescription details or encounter are unavailable. Return to the patient order workflow and continue there.');
        } elseif (!AclMain::aclCheckCore('patients', 'rx', '', ['write', 'addonly'])) {
            AccessDeniedHelper::denyWithTemplate(
                'ACL check failed for patients/rx: Add Prescription from Document Scan',
                xl('Add Prescription')
            );
        } else {
            $prescriptionPatientId = (int)$patientId;
            $prescriptionEncounterId = getScanEncounterId($lookupState, $prescriptionPatientId);
            $prescriptionFields = array_merge($prescriptionFields, $lookupState['prescription']);
            foreach ($prescriptionFields as $field => $value) {
                if (!is_string($value)) {
                    $prescriptionFields[$field] = '';
                }
            }
            $prescriptionDetected = true;
            $matchAttempted = true;
            $scannedAppointmentDate = is_string($lookupState['appointment_date'] ?? null)
                ? $lookupState['appointment_date']
                : '';
            $appointmentDate = $scannedAppointmentDate;
            $appointmentDateFromScan = $scannedAppointmentDate !== '';
            $appointmentTime = is_string($lookupState['appointment_time'] ?? null)
                ? $lookupState['appointment_time']
                : '';

            try {
                $matches = (new PatientMatcher())->findCandidates(
                    (string)$lookupState['fields']['ssn'],
                    (string)$lookupState['fields']['first_name'],
                    (string)$lookupState['fields']['last_name'],
                    (string)$lookupState['fields']['dob']
                );
                $createdPatientFromScan = filter_var(
                    $lookupState['created_patient_id'] ?? null,
                    FILTER_VALIDATE_INT
                );
                $isSelectedPatient = $createdPatientFromScan !== false
                    && $createdPatientFromScan !== null
                    && $createdPatientFromScan === $prescriptionPatientId;
                foreach ($matches as $candidate) {
                    if ((int)($candidate['pid'] ?? 0) === $prescriptionPatientId) {
                        $isSelectedPatient = true;
                        break;
                    }
                }
                $patientAccess = $isSelectedPatient
                    ? getPatientData($prescriptionPatientId, 'squad')
                    : [];
                if (!$isSelectedPatient) {
                    $errorMessage = xlt('The selected patient is no longer a match for this scan. Review the lookup results before continuing.');
                    $prescriptionPatientId = null;
                } elseif (!empty($patientAccess['squad'])
                    && !AclMain::aclCheckCore('squads', $patientAccess['squad'])) {
                    AccessDeniedHelper::deny('Unauthorized access to patient squad');
                } elseif ($action === 'prepare_prescription') {
                    $prescriptionReviewVisible = true;
                } else {
                    $createAppointmentAfterPrescription = $prescriptionEncounterId < 1
                        && ($_POST['create_appointment_after_save'] ?? '') === '1';
                    $postedPrescription = $_POST['prescription'] ?? [];
                    if (!is_array($postedPrescription)) {
                        $postedPrescription = [];
                    }
                    foreach ($prescriptionFields as $field => $value) {
                        $postedValue = $postedPrescription[$field] ?? '';
                        $prescriptionFields[$field] = is_string($postedValue)
                            ? mb_substr(trim($postedValue), 0, 255)
                            : '';
                    }
                    if (($_POST['confirm_prescription'] ?? '') !== '1') {
                        throw new RuntimeException('Confirm that you reviewed the prescription before saving it.');
                    }
                    if ($createAppointmentAfterPrescription) {
                        if (!AclMain::aclCheckCore('patients', 'appt', '', ['write', 'wsome'])) {
                            AccessDeniedHelper::denyWithTemplate(
                                'ACL check failed for patients/appt: Create Appointment with Prescription',
                                xl('Create Appointment')
                            );
                        }
                        $postedAppointmentDate = is_string($_POST['appointment_date'] ?? null)
                            ? trim($_POST['appointment_date'])
                            : '';
                        $appointmentDate = $postedAppointmentDate;
                        if (!validAppointmentDate($appointmentDate)) {
                            throw new RuntimeException('Enter a valid appointment date before saving the prescription and creating the appointment.');
                        }
                        $patientAccess = getPatientData($prescriptionPatientId, 'squad');
                        if (!empty($patientAccess['squad']) && !AclMain::aclCheckCore('squads', $patientAccess['squad'])) {
                            AccessDeniedHelper::deny('Unauthorized access to patient squad');
                        }
                    }
                    $medicationName = mb_substr($prescriptionFields['medication_name'], 0, 150);
                    $hasDirections = $prescriptionFields['instructions'] !== ''
                        || ($prescriptionFields['dosage'] !== '' && $prescriptionFields['frequency'] !== '');
                    if ($medicationName === '') {
                        throw new RuntimeException('Enter the medication name before saving.');
                    }
                    if (!$hasDirections) {
                        throw new RuntimeException('Enter the dose and frequency, or complete the instructions, before saving.');
                    }
                    if ($prescriptionFields['prescription_date'] !== ''
                        && !validPrescriptionDate($prescriptionFields['prescription_date'])) {
                        throw new RuntimeException('Enter a valid prescription date, or clear the field.');
                    }
                    if ($prescriptionFields['refills'] !== ''
                        && (!ctype_digit($prescriptionFields['refills']) || (int)$prescriptionFields['refills'] > 99)) {
                        throw new RuntimeException('Enter a refill count from 0 to 99, or clear the field.');
                    }

                    $providerId = filter_var($session->get('authUserID'), FILTER_VALIDATE_INT);
                    $provider = false;
                    if ($providerId !== false && $providerId !== null && $providerId > 0) {
                        $provider = sqlQuery(
                            'SELECT id FROM users WHERE id = ? AND authorized != 0 AND active = 1',
                            [(int)$providerId]
                        );
                    }
                    if (empty($provider['id'])) {
                        throw new RuntimeException('The signed-in user is not an active provider. Sign in with an active provider account; no prescription was added.');
                    }
                    $providerId = (int)$provider['id'];

                    $sigParts = [];
                    foreach ([
                        'dosage' => 'Dose',
                        'route' => 'Route',
                        'frequency' => 'Frequency',
                        'duration' => 'Duration',
                        'instructions' => 'Instructions',
                    ] as $field => $label) {
                        if ($prescriptionFields[$field] !== '') {
                            $sigParts[] = $label . ': ' . $prescriptionFields[$field];
                        }
                    }
                    $noteParts = ['Imported from a scanned prescription document.'];
                    foreach ([
                        'prescriber' => 'Document prescriber',
                        'pharmacy' => 'Document pharmacy',
                        'prescription_date' => 'Document prescription date',
                    ] as $field => $label) {
                        if ($prescriptionFields[$field] !== '') {
                            $noteParts[] = $label . ': ' . $prescriptionFields[$field];
                        }
                    }
                    $lookupScans = $session->get('patient_detail_lookup_scans') ?? [];
                    $existingPrescriptionId = filter_var(
                        is_array($lookupScans)
                            ? ($lookupScans[$lookupToken]['prescription_ids'][(string)$prescriptionPatientId] ?? null)
                            : null,
                        FILTER_VALIDATE_INT
                    );
                    if ($existingPrescriptionId !== false && $existingPrescriptionId !== null && $existingPrescriptionId > 0) {
                        $createdPrescriptionId = $existingPrescriptionId;
                    } else {
                        $insertResult = (new PrescriptionService())->insert([
                            'patient_id' => $prescriptionPatientId,
                            'encounter' => $prescriptionEncounterId,
                            'provider_id' => $providerId,
                            'drug' => $medicationName,
                            'size' => mb_substr($prescriptionFields['strength'], 0, 25),
                            'dosage' => mb_substr($prescriptionFields['dosage'], 0, 100),
                            'route' => mb_substr($prescriptionFields['route'], 0, 100),
                            'quantity' => mb_substr($prescriptionFields['quantity'], 0, 31),
                            'refills' => $prescriptionFields['refills'] === '' ? 0 : (int)$prescriptionFields['refills'],
                            'drug_dosage_instructions' => implode('; ', $sigParts),
                            'note' => implode("\n", $noteParts),
                            'txDate' => date('Y-m-d'),
                            'usage_category' => 'community',
                            'usage_category_title' => 'Home/Community',
                            'request_intent' => 'order',
                            'request_intent_title' => 'Order',
                        ]);
                        if ($insertResult->hasErrors()) {
                            error_log('Prescription scan insert validation failed: ' . json_encode($insertResult->getValidationMessages()));
                            throw new RuntimeException('OpenEMR could not save the prescription.');
                        }
                        $savedPrescription = $insertResult->getFirstDataResult();
                        $createdPrescriptionId = is_array($savedPrescription) && isset($savedPrescription['id'])
                            ? (int)$savedPrescription['id']
                            : null;
                        if ($createdPrescriptionId === null || $createdPrescriptionId < 1) {
                            throw new RuntimeException('OpenEMR did not confirm the prescription was saved.');
                        }
                        if (is_array($lookupScans) && isset($lookupScans[$lookupToken])) {
                            $lookupScans[$lookupToken]['prescription_ids'][(string)$prescriptionPatientId] = $createdPrescriptionId;
                            $session->set('patient_detail_lookup_scans', $lookupScans);
                        }
                        try {
                            EventAuditLogger::getInstance()->newEvent(
                                'prescription_created_from_scan',
                                $session->get('authUser'),
                                $session->get('authProvider'),
                                1,
                                'Created prescription from a reviewed document scan',
                                $prescriptionPatientId
                            );
                        } catch (Throwable $exception) {
                            error_log('Prescription scan audit event failed: ' . $exception->getMessage());
                        }
                    }
                    if ($createAppointmentAfterPrescription) {
                        $appointmentIds = is_array($lookupState['appointment_ids'] ?? null)
                            ? $lookupState['appointment_ids']
                            : [];
                        $existingAppointmentId = filter_var(
                            $appointmentIds[(string)$prescriptionPatientId] ?? null,
                            FILTER_VALIDATE_INT
                        );
                        if ($existingAppointmentId !== false && $existingAppointmentId !== null && $existingAppointmentId > 0) {
                            $appointmentCreatedId = (int)$existingAppointmentId;
                            $feedbackMessage = xlt('An appointment was already created for this patient from this scan.');
                        } else {
                            try {
                                $appointmentCreatedId = createPatientDetailAppointment(
                                    $prescriptionPatientId,
                                    $appointmentDate,
                                    $appointmentTime,
                                    $session
                                );
                            } catch (RuntimeException $exception) {
                                error_log('Appointment creation with prescription failed: ' . $exception->getMessage());
                                $prescriptionSavedAppointmentPending = true;
                                throw new RuntimeException(
                                    'The prescription was saved, but the appointment was not created. '
                                    . $exception->getMessage(),
                                    0,
                                    $exception
                                );
                            } catch (Throwable $exception) {
                                error_log('Appointment creation with prescription failed: ' . $exception->getMessage());
                                $prescriptionSavedAppointmentPending = true;
                                throw new RuntimeException(
                                    'The prescription was saved, but the appointment could not be created.',
                                    0,
                                    $exception
                                );
                            }
                            $lookupScans = $session->get('patient_detail_lookup_scans') ?? [];
                            if (is_array($lookupScans) && isset($lookupScans[$lookupToken])) {
                                $lookupScans[$lookupToken]['appointment_ids'] = $appointmentIds;
                                $lookupScans[$lookupToken]['appointment_ids'][(string)$prescriptionPatientId] = $appointmentCreatedId;
                                $session->set('patient_detail_lookup_scans', $lookupScans);
                            }
                            try {
                                EventAuditLogger::getInstance()->newEvent(
                                    'prescription_appointment_created',
                                    $session->get('authUser'),
                                    $session->get('authProvider'),
                                    1,
                                    'Created appointment with reviewed prescription from document scan',
                                    $prescriptionPatientId
                                );
                            } catch (Throwable $exception) {
                                error_log('Appointment audit event for combined prescription creation failed: ' . $exception->getMessage());
                            }
                        }
                        $appointmentCreatedPatientId = $prescriptionPatientId;
                        $matchAttempted = false;
                    }
                    $prescriptionReviewVisible = false;
                    $prescriptionDetected = false;
                }
            } catch (RuntimeException $exception) {
                $errorMessage = xlt($exception->getMessage());
                $prescriptionReviewVisible = true;
            } catch (Throwable $exception) {
                error_log('Prescription save from document scan failed: ' . $exception->getMessage());
                $errorMessage = xlt('The prescription could not be saved.');
                $prescriptionReviewVisible = true;
            }
        }
    } elseif ($action === 'create_appointment') {
        $lookupToken = is_string($_POST['lookup_token'] ?? null) ? $_POST['lookup_token'] : '';
        $lookupState = loadPatientDetailScan($session, $lookupToken);
        $patientId = filter_var($_POST['pid'] ?? null, FILTER_VALIDATE_INT);
        if ($lookupState === null || $patientId === false || $patientId < 1) {
            $errorMessage = xlt('The scanned patient details expired. Scan the document again before creating an appointment.');
        } elseif (!AclMain::aclCheckCore('patients', 'appt', '', ['write', 'wsome'])) {
            AccessDeniedHelper::denyWithTemplate(
                'ACL check failed for patients/appt: Create Appointment from Patient Detail Lookup',
                xl('Create Appointment')
            );
        } else {
            $patientId = (int)$patientId;
            $createdPatientIdFromScan = filter_var(
                $lookupState['created_patient_id'] ?? null,
                FILTER_VALIDATE_INT
            );
            $isNewPatientFromScan = $createdPatientIdFromScan !== false
                && $createdPatientIdFromScan !== null
                && (int)$createdPatientIdFromScan === $patientId;
            $isPatientMatch = $isNewPatientFromScan;
            $createdPatientId = $isNewPatientFromScan ? $patientId : null;
            if (!$isNewPatientFromScan) {
                $matchAttempted = true;
                try {
                    $matches = (new PatientMatcher())->findCandidates(
                        (string)($lookupState['fields']['ssn'] ?? ''),
                        (string)($lookupState['fields']['first_name'] ?? ''),
                        (string)($lookupState['fields']['last_name'] ?? ''),
                        (string)($lookupState['fields']['dob'] ?? '')
                    );
                    foreach ($matches as $candidate) {
                        if ((int)$candidate['pid'] === $patientId) {
                            $isPatientMatch = true;
                            break;
                        }
                    }
                } catch (Throwable $exception) {
                    error_log('Patient match recheck before appointment creation failed: ' . $exception->getMessage());
                    $errorMessage = xlt('The patient match could not be verified. No appointment was created.');
                }
            }

            if (!$isPatientMatch && $errorMessage === '') {
                $errorMessage = xlt('The selected patient is no longer a match for this scan. No appointment was created.');
            }

            if ($isPatientMatch && $errorMessage === '') {
                $patientAccess = getPatientData($patientId, 'squad');
                if (!empty($patientAccess['squad']) && !AclMain::aclCheckCore('squads', $patientAccess['squad'])) {
                    AccessDeniedHelper::deny('Unauthorized access to patient squad');
                }
                $scannedAppointmentDate = is_string($lookupState['appointment_date'] ?? null)
                    ? $lookupState['appointment_date']
                    : '';
                $appointmentDateFromScan = $scannedAppointmentDate !== '';
                $appointmentDate = is_string($_POST['appointment_date'] ?? null)
                    ? trim($_POST['appointment_date'])
                    : $scannedAppointmentDate;
                $appointmentTime = is_string($lookupState['appointment_time'] ?? null)
                    ? $lookupState['appointment_time']
                    : '';
                $appointmentIds = is_array($lookupState['appointment_ids'] ?? null)
                    ? $lookupState['appointment_ids']
                    : [];
                $existingAppointmentId = filter_var(
                    $appointmentIds[(string)$patientId] ?? null,
                    FILTER_VALIDATE_INT
                );

                if ($existingAppointmentId !== false && $existingAppointmentId !== null && $existingAppointmentId > 0) {
                    $appointmentCreatedId = (int)$existingAppointmentId;
                    $feedbackMessage = xlt('An appointment was already created for this patient from this scan.');
                } else {
                    try {
                        $appointmentCreatedId = createPatientDetailAppointment(
                            $patientId,
                            $appointmentDate,
                            $appointmentTime,
                            $session
                        );
                        $lookupScans = $session->get('patient_detail_lookup_scans') ?? [];
                        if (is_array($lookupScans) && isset($lookupScans[$lookupToken])) {
                            $lookupScans[$lookupToken]['appointment_ids'] = $appointmentIds;
                            $lookupScans[$lookupToken]['appointment_ids'][(string)$patientId] = $appointmentCreatedId;
                            $session->set('patient_detail_lookup_scans', $lookupScans);
                        }
                        try {
                            EventAuditLogger::getInstance()->newEvent(
                                'prescription_appointment_created',
                                $session->get('authUser'),
                                $session->get('authProvider'),
                                1,
                                'Created appointment from reviewed patient detail scan',
                                $patientId
                            );
                        } catch (Throwable $exception) {
                            error_log('Patient detail appointment audit event failed: ' . $exception->getMessage());
                        }
                    } catch (RuntimeException $exception) {
                        error_log('Appointment creation from patient detail scan failed: ' . $exception->getMessage());
                        $appointmentCreatedId = null;
                        $errorMessage = xlt($exception->getMessage());
                    } catch (Throwable $exception) {
                        error_log('Appointment creation from patient detail scan failed: ' . $exception->getMessage());
                        $appointmentCreatedId = null;
                        $errorMessage = xlt('The appointment could not be created.');
                    }
                }

                if ($appointmentCreatedId !== null) {
                    $appointmentCreatedPatientId = $patientId;
                    $matchAttempted = false;
                }
            }
        }
    } elseif ($action === 'create_patient') {
        $confirmCreate = is_string($_POST['confirm_create'] ?? null) ? $_POST['confirm_create'] : '';
        $scanToken = is_string($_POST['scan_token'] ?? null) ? $_POST['scan_token'] : '';
        $lookupToken = is_string($_POST['lookup_token'] ?? null) ? $_POST['lookup_token'] : '';
        $lookupState = loadPatientDetailScan($session, $lookupToken);
        if ($lookupState !== null) {
            $manualSearchAttempted = !empty($lookupState['manual_search_completed']);
            $manualSearchCompleted = $manualSearchAttempted;
            $appointmentDate = is_string($lookupState['appointment_date'] ?? null)
                ? $lookupState['appointment_date']
                : '';
            $appointmentDateFromScan = $appointmentDate !== '';
            $appointmentTime = is_string($lookupState['appointment_time'] ?? null)
                ? $lookupState['appointment_time']
                : '';
            $prescriptionFields = is_array($lookupState['prescription'] ?? null)
                ? $lookupState['prescription']
                : $prescriptionFields;
            $prescriptionDetected = trim((string)($prescriptionFields['medication_name'] ?? '')) !== '';
            $procedureFields = is_array($lookupState['procedure'] ?? null)
                ? array_merge($procedureFields, $lookupState['procedure'])
                : $procedureFields;
            $procedureDetected = hasProcedureOrderDetails($procedureFields);
        }
        $postedWhoRawValues = $_POST['who_unmapped_values'] ?? [];
        if (is_array($postedWhoRawValues)) {
            foreach ($whoLayoutFields as $whoField) {
                $fieldId = (string)$whoField['field_id'];
                if (is_string($postedWhoRawValues[$fieldId] ?? null)) {
                    $whoRawValues[$fieldId] = trim($postedWhoRawValues[$fieldId]);
                }
            }
        }
        $specialWhoFieldTypes = [24, 40, 41, 42, 51, 52, 53, 54, 55, 56];
        foreach ($whoLayoutFields as $whoField) {
            $fieldId = $whoField['field_id'];
            if (in_array((int)$whoField['data_type'], $specialWhoFieldTypes, true)) {
                continue;
            }
            $postKey = 'form_' . $fieldId;
            if (array_key_exists($postKey, $_POST)) {
                $value = get_layout_form_value($whoField);
                $whoValues[$fieldId] = is_scalar($value) ? trim((string)$value) : '';
            } else {
                $whoValues[$fieldId] = '';
            }
        }
        if (is_string($_POST['previous_name'] ?? null) && isset($whoValues['name_history'])) {
            $whoValues['name_history'] = trim($_POST['previous_name']);
        }
        $fields['ssn'] = (string)($whoValues['ss'] ?? '');
        $fields['first_name'] = (string)($whoValues['fname'] ?? '');
        $fields['last_name'] = (string)($whoValues['lname'] ?? '');
        $fields['dob'] = (string)($whoValues['DOB'] ?? '');
        $ssnIsValid = $fields['ssn'] === ''
            || preg_match('/^\d{3}(?:[- .]?\d{2})[- .]?\d{4}$/', $fields['ssn']) === 1;
        if ($ssnIsValid && $fields['ssn'] !== '') {
            $fields['ssn'] = preg_replace('/\D/', '', $fields['ssn']) ?? '';
            $whoValues['ss'] = $fields['ssn'];
        }
        $fields['first_name'] = mb_substr($fields['first_name'], 0, 100);
        $fields['last_name'] = mb_substr($fields['last_name'], 0, 100);
        $whoValues['fname'] = $fields['first_name'];
        $whoValues['lname'] = $fields['last_name'];
        if ($confirmCreate === 'no') {
            $feedbackMessage = xlt('No patient was created.');
            $manualSearchCompleted = false;
        } elseif ($confirmCreate !== 'yes') {
            $errorMessage = xlt('Confirm whether you want to create a new patient.');
        } elseif ($whoLayoutFields === []) {
            $errorMessage = xlt('The demographics Who section is not configured. No patient was created.');
        } elseif (!$ssnIsValid) {
            $errorMessage = xlt('Enter a valid 9-digit SSN, or clear the SSN field.');
        } elseif ($fields['first_name'] === '' || $fields['last_name'] === '') {
            $errorMessage = xlt('Enter both first and last name before creating a patient.');
        } elseif ($fields['dob'] !== '' && !validPrescriptionDate($fields['dob'])) {
            $errorMessage = xlt('Enter a valid date of birth, or leave it blank.');
        } elseif (trim((string)($whoValues['name_history'] ?? '')) !== ''
            && count(preg_split('/\s+/u', trim((string)$whoValues['name_history']), -1, PREG_SPLIT_NO_EMPTY) ?: []) < 2) {
            $errorMessage = xlt('Enter at least a first and last name for the previous name, or clear the field.');
        } else {
            foreach ($whoLayoutFields as $whoField) {
                if ((int)$whoField['uor'] < 2) {
                    continue;
                }
                if (in_array((int)$whoField['data_type'], $specialWhoFieldTypes, true)) {
                    if ((int)$whoField['data_type'] === 52
                        && trim((string)($whoValues[$whoField['field_id']] ?? '')) !== '') {
                        continue;
                    }
                    $errorMessage = xlt('A required demographics field must be completed from the patient chart. Use the standard patient creation workflow.');
                    break;
                }
                if (trim((string)($whoValues[$whoField['field_id']] ?? '')) === '') {
                    $errorMessage = xlt('Complete all required fields in the demographics Who section.');
                    break;
                }
            }
        }

        if ($confirmCreate === 'yes' && $errorMessage === '') {
            $matchAttempted = true;
            try {
                $matcher = new PatientMatcher();
                $matches = $matcher->findCandidates(
                    $fields['ssn'],
                    $fields['first_name'],
                    $fields['last_name'],
                    $fields['dob']
                );
                if ($lookupState !== null && !empty($lookupState['manual_search_completed'])) {
                    $nameMatches = $matcher->findCandidates(
                        '',
                        $fields['first_name'],
                        $fields['last_name'],
                        $fields['dob']
                    );
                    $matches = array_values(array_reduce(
                        array_merge($matches, $nameMatches),
                        static function (array $unique, array $candidate): array {
                            $unique[(int)$candidate['pid']] = $candidate;
                            return $unique;
                        },
                        []
                    ));
                    $manualSearchAttempted = true;
                    $manualSearchCompleted = true;
                }
            } catch (Throwable $exception) {
                error_log('Patient duplicate check before creation failed: ' . $exception->getMessage());
                $errorMessage = xlt('The patient lookup could not be completed. No patient was created.');
                $matchAttempted = false;
            }

            if ($errorMessage === '' && $matches !== []) {
                $errorMessage = xlt('A possible matching patient was found. Review the lookup results; no patient was created.');
                if (preg_match('/^[a-f0-9]{32}$/', $lookupToken) === 1) {
                    $lookupScans = $session->get('patient_detail_lookup_scans') ?? [];
                    if (is_array($lookupScans) && isset($lookupScans[$lookupToken])) {
                        $lookupScans[$lookupToken] = array_merge($lookupScans[$lookupToken], [
                            'fields' => $fields,
                            'who_values' => $whoValues,
                            'who_raw_values' => $whoRawValues,
                            'appointment_date' => $appointmentDate,
                            'appointment_time' => $appointmentTime,
                            'prescription' => $lookupState['prescription'] ?? $prescriptionFields,
                            'procedure' => $lookupState['procedure'] ?? $procedureFields,
                            'appointment_ids' => $lookupState['appointment_ids'] ?? [],
                            'procedure_encounter_ids' => $lookupState['procedure_encounter_ids'] ?? [],
                        ]);
                        $session->set('patient_detail_lookup_scans', $lookupScans);
                    }
                }
            } elseif ($errorMessage === '' && !AclMain::aclCheckCore('patients', 'demo', '', ['write', 'addonly'])) {
                AccessDeniedHelper::denyWithTemplate(
                    'ACL check failed for patients/demo: Create Patient from Patient Detail Lookup',
                    xl('Create Patient')
                );
            } elseif ($errorMessage === '') {
                try {
                    $patientData = [];
                    foreach ($whoLayoutFields as $whoField) {
                        $fieldId = $whoField['field_id'];
                        if (in_array((int)$whoField['data_type'], $specialWhoFieldTypes, true)
                            || str_starts_with((string)$fieldId, 'em_')) {
                            continue;
                        }
                        $patientData[$fieldId] = $whoValues[$fieldId] ?? '';
                    }
                    if ((string)($patientData['pubpid'] ?? '') !== '') {
                        $existingPublicId = sqlQuery(
                            'SELECT COUNT(*) AS count FROM patient_data WHERE pubpid = ?',
                            [$patientData['pubpid']]
                        );
                        if ((int)($existingPublicId['count'] ?? 0) > 0) {
                            throw new RuntimeException('The external patient identifier is already in use.');
                        }
                    }
                    $createdPatientId = updatePatientData(null, $patientData, true);
                    if (!is_numeric($createdPatientId) || (int)$createdPatientId < 1) {
                        throw new RuntimeException('OpenEMR did not return a valid patient ID.');
                    }
                    $createdPatientId = (int)$createdPatientId;
                } catch (Throwable $exception) {
                    error_log('Patient creation from patient detail lookup failed: ' . $exception->getMessage());
                    $createdPatientId = null;
                    $errorMessage = xlt('The new patient record could not be created.');
                }

                if ($createdPatientId !== null) {
                    if (preg_match('/^[a-f0-9]{32}$/', $lookupToken) === 1) {
                        $lookupScans = $session->get('patient_detail_lookup_scans') ?? [];
                        if (is_array($lookupScans) && isset($lookupScans[$lookupToken])) {
                            $lookupScans[$lookupToken]['created_patient_id'] = $createdPatientId;
                            $session->set('patient_detail_lookup_scans', $lookupScans);
                        }
                    }
                    if (($_POST['remember_corrections'] ?? '') === '1') {
                        try {
                            $savedFields = rememberPatientDetailCorrections($session, $scanToken, $fields);
                            if ($savedFields !== []) {
                                $feedbackMessage = xlt('Reviewed corrections were saved securely for future scans of the same extracted values.');
                            }
                        } catch (Throwable $exception) {
                            error_log('Patient detail correction feedback save failed: ' . $exception->getMessage());
                            $feedbackMessage = xlt('The patient was created, but correction feedback could not be saved.');
                        }
                    }
                    $previousName = trim((string)($whoValues['name_history'] ?? ''));
                    if ($previousName !== '') {
                        $nameParts = preg_split('/\s+/u', $previousName, -1, PREG_SPLIT_NO_EMPTY);
                        if (is_array($nameParts) && count($nameParts) >= 2) {
                            try {
                                $previousNameLast = array_pop($nameParts);
                                $previousNameFirst = array_shift($nameParts);
                                $nameHistoryId = (new PatientNameHistoryService())->createPatientNameHistory(
                                    $createdPatientId,
                                    [
                                        'previous_name_prefix' => '',
                                        'previous_name_first' => $previousNameFirst,
                                        'previous_name_middle' => implode(' ', $nameParts),
                                        'previous_name_last' => $previousNameLast,
                                        'previous_name_suffix' => '',
                                        'previous_name_enddate' => null,
                                    ]
                                );
                                if ($nameHistoryId === false) {
                                    $feedbackMessage = xlt('The patient was created, but the previous name could not be saved. Add it from the patient chart.');
                                }
                            } catch (Throwable $exception) {
                                error_log('Previous patient name save failed: ' . $exception->getMessage());
                                $feedbackMessage = xlt('The patient was created, but the previous name could not be saved. Add it from the patient chart.');
                            }
                        } else {
                            $feedbackMessage = xlt('The patient was created, but the previous name could not be saved. Add it from the patient chart.');
                        }
                    }
                    try {
                        EventAuditLogger::getInstance()->newEvent(
                            'prescription_patient_created',
                            $session->get('authUser'),
                            $session->get('authProvider'),
                            1,
                            'Created patient record from reviewed patient detail scan',
                            null
                        );
                    } catch (Throwable $exception) {
                        error_log('Patient creation audit event failed: ' . $exception->getMessage());
                    }
                }
            }
        }
    }
}

function validPrescriptionDate(string $date): bool
{
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
        return false;
    }

    [$year, $month, $day] = array_map('intval', explode('-', $date));
    return checkdate($month, $day, $year) && $date <= date('Y-m-d');
}

function validAppointmentDate(string $date): bool
{
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
        return false;
    }

    [$year, $month, $day] = array_map('intval', explode('-', $date));
    return checkdate($month, $day, $year);
}

function isPatientDetailAppointmentSlotAvailable(
    int $patientId,
    int $providerId,
    string $date,
    string $startTime,
    int $durationSeconds
): bool {
    $startDateTime = DateTimeImmutable::createFromFormat('!Y-m-d H:i', $date . ' ' . $startTime);
    if ($startDateTime === false) {
        return false;
    }
    $endDateTime = $startDateTime->modify('+' . $durationSeconds . ' seconds');
    if ($endDateTime->format('Y-m-d') !== $date) {
        return false;
    }

    $conflictingAppointment = sqlQuery(
        'SELECT pc_eid
           FROM openemr_postcalendar_events
          WHERE pc_eventDate = ?
            AND pc_eventstatus = 1
            AND (pc_aid = ? OR pc_pid = ?)
            AND pc_startTime < ?
            AND COALESCE(pc_endTime, ADDTIME(pc_startTime, SEC_TO_TIME(pc_duration))) > ?
          LIMIT 1',
        [
            $date,
            $providerId,
            $patientId,
            $endDateTime->format('H:i:s'),
            $startDateTime->format('H:i:s'),
        ]
    );

    return empty($conflictingAppointment['pc_eid']);
}

function createPatientDetailAppointment(
    int $patientId,
    string $date,
    string $time,
    $session,
    ?int $selectedProviderId = null,
    ?int $selectedFacilityId = null,
    string $reason = ''
): int
{
    if (!validAppointmentDate($date)) {
        throw new RuntimeException('The appointment date is missing or invalid.');
    }

    $sessionProviderId = $selectedProviderId ?? filter_var($session->get('authUserID'), FILTER_VALIDATE_INT);
    $provider = false;
    if ($sessionProviderId !== false && $sessionProviderId !== null && $sessionProviderId > 0) {
        $provider = sqlQuery(
            'SELECT id, facility_id FROM users WHERE id = ? AND authorized != 0 AND active = 1',
            [(int)$sessionProviderId]
        );
    }
    if (empty($provider['id'])) {
        $provider = sqlQuery(
            'SELECT id, facility_id FROM users WHERE authorized != 0 AND active = 1 ORDER BY lname, fname LIMIT 1'
        );
    }
    $providerId = (int)($provider['id'] ?? 0);
    if ($providerId < 1) {
        throw new RuntimeException('No active appointment provider is configured.');
    }

    $category = false;
    $configuredCategoryId = OEGlobalsBag::getInstance()->getString('default_visit_category');
    if (is_string($configuredCategoryId) && ctype_digit($configuredCategoryId)) {
        $category = sqlQuery(
            'SELECT pc_catid, pc_catname, pc_duration
               FROM openemr_postcalendar_categories
              WHERE pc_catid = ? AND pc_active = 1 AND pc_cattype = 0',
            [(int)$configuredCategoryId]
        );
    }
    if (empty($category['pc_catid'])) {
        $category = sqlQuery(
            "SELECT pc_catid, pc_catname, pc_duration
               FROM openemr_postcalendar_categories
              WHERE pc_constant_id = 'office_visit' AND pc_active = 1 AND pc_cattype = 0
              LIMIT 1"
        );
    }
    if (empty($category['pc_catid'])) {
        $category = sqlQuery(
            'SELECT pc_catid, pc_catname, pc_duration
               FROM openemr_postcalendar_categories
              WHERE pc_active = 1 AND pc_cattype = 0
                AND (pc_constant_id IS NULL OR pc_constant_id != \'no_show\')
              ORDER BY pc_seq, pc_catid
              LIMIT 1'
        );
    }
    if (empty($category['pc_catid'])) {
        throw new RuntimeException('No active appointment category is configured.');
    }
    $durationSeconds = (int)($category['pc_duration'] ?? 0);
    if ($durationSeconds < 1 || $durationSeconds >= 86400) {
        $durationSeconds = 900;
    }

    $facilityCandidates = $selectedFacilityId !== null
        ? [$selectedFacilityId]
        : [
            filter_var($session->get('pc_facility'), FILTER_VALIDATE_INT),
            filter_var($provider['facility_id'] ?? null, FILTER_VALIDATE_INT),
        ];
    $facility = false;
    foreach ($facilityCandidates as $facilityId) {
        if ($facilityId === false || $facilityId === null || $facilityId < 1) {
            continue;
        }
        $facility = sqlQuery(
            'SELECT id FROM facility WHERE id = ? AND service_location = 1',
            [(int)$facilityId]
        );
        if (!empty($facility['id'])) {
            break;
        }
    }
    if (empty($facility['id'])) {
        $facility = sqlQuery(
            'SELECT id FROM facility WHERE service_location = 1 ORDER BY id LIMIT 1'
        );
    }
    $facilityId = (int)($facility['id'] ?? 0);
    if ($facilityId < 1) {
        throw new RuntimeException('No service location is configured for appointments.');
    }

    $billingLocation = sqlQuery(
        'SELECT id FROM facility WHERE id = ? AND billing_location = 1',
        [$facilityId]
    );
    if (empty($billingLocation['id'])) {
        $billingLocation = sqlQuery(
            'SELECT id FROM facility WHERE billing_location = 1 ORDER BY id LIMIT 1'
        );
    }
    $billingLocationId = (int)($billingLocation['id'] ?? $facilityId);

    $appointmentStatus = sqlQuery(
        "SELECT option_id FROM list_options
          WHERE list_id = 'apptstat' AND activity = 1
          ORDER BY is_default DESC, seq
          LIMIT 1"
    );
    $status = is_string($appointmentStatus['option_id'] ?? null)
        ? $appointmentStatus['option_id']
        : '-';

    if ($time !== '' && !preg_match('/^(?:[01]\d|2[0-3]):[0-5]\d$/', $time)) {
        throw new RuntimeException('The appointment time extracted from the document is invalid.');
    }
    if ($time === '') {
        for ($minutes = 9 * 60; $minutes + (int)ceil($durationSeconds / 60) <= 17 * 60; $minutes += 15) {
            $candidateTime = sprintf('%02d:%02d', intdiv($minutes, 60), $minutes % 60);
            if (isPatientDetailAppointmentSlotAvailable(
                $patientId,
                $providerId,
                $date,
                $candidateTime,
                $durationSeconds
            )) {
                $time = $candidateTime;
                break;
            }
        }
        if ($time === '') {
            throw new RuntimeException('No available appointment time was found on the document date.');
        }
    } elseif (!isPatientDetailAppointmentSlotAvailable(
        $patientId,
        $providerId,
        $date,
        $time,
        $durationSeconds
    )) {
        throw new RuntimeException('The appointment time from the document is already booked.');
    }

    $appointmentTitle = trim((string)($category['pc_catname'] ?? ''));
    if (mb_strlen($appointmentTitle) < 2) {
        $appointmentTitle = 'Appointment';
    }
    $appointmentData = [
        'pc_catid' => (int)$category['pc_catid'],
        'pc_title' => $appointmentTitle,
        'pc_duration' => $durationSeconds,
        'pc_hometext' => $reason !== ''
            ? mb_substr($reason, 0, 255)
            : 'Created from scanned patient details.',
        'pc_apptstatus' => $status,
        'pc_eventDate' => $date,
        'pc_startTime' => $time,
        'pc_facility' => $facilityId,
        'pc_billing_location' => $billingLocationId,
        'pc_aid' => $providerId,
    ];
    $service = new AppointmentService();
    $validationResult = $service->validate($appointmentData);
    if (!$validationResult->isValid()) {
        throw new RuntimeException('Generated appointment details failed validation.');
    }

    $appointmentId = $service->insert($patientId, $appointmentData);
    if (!is_numeric($appointmentId) || (int)$appointmentId < 1) {
        throw new RuntimeException('OpenEMR did not return a valid appointment ID.');
    }

    return (int)$appointmentId;
}

function isValidPatientDetailSsn(string $ssn): bool
{
    if (!preg_match('/^\d{9}$/', $ssn)) {
        return false;
    }

    $area = (int)substr($ssn, 0, 3);
    return $area !== 0
        && $area !== 666
        && $area < 900
        && substr($ssn, 3, 2) !== '00'
        && substr($ssn, 5, 4) !== '0000';
}

function isValidWhoListSelection(array $whoField, string $value): bool
{
    $optionId = explode('|', $value, 2)[0];
    $listIds = array_filter([
        (string)($whoField['list_id'] ?? ''),
        (string)($whoField['list_backup_id'] ?? ''),
    ]);
    foreach ($listIds as $listId) {
        $option = sqlQuery(
            'SELECT option_id FROM list_options WHERE list_id = ? AND option_id = ? AND activity = 1',
            [$listId, $optionId]
        );
        if (is_array($option) && array_key_exists('option_id', $option)) {
            return true;
        }
    }

    return false;
}

function loadPatientDetailScan($session, string $token): ?array
{
    if (preg_match('/^[a-f0-9]{32}$/', $token) !== 1) {
        return null;
    }

    $lookupScans = $session->get('patient_detail_lookup_scans') ?? [];
    $scan = is_array($lookupScans) ? ($lookupScans[$token] ?? null) : null;
    if (!is_array($scan)
        || !is_array($scan['fields'] ?? null)
        || !is_array($scan['who_values'] ?? null)
        || !is_array($scan['who_raw_values'] ?? null)) {
        return null;
    }

    return $scan;
}

function isPatientSelectedForScan(array $scan, int $patientId): bool
{
    $createdPatientId = filter_var($scan['created_patient_id'] ?? null, FILTER_VALIDATE_INT);
    if ($createdPatientId !== false && $createdPatientId !== null && $createdPatientId === $patientId) {
        return true;
    }
    $manualMatchIds = $scan['manual_match_ids'] ?? [];
    if (is_array($manualMatchIds) && in_array($patientId, array_map('intval', $manualMatchIds), true)) {
        return true;
    }

    $fields = $scan['fields'] ?? [];
    if (!is_array($fields)) {
        return false;
    }

    $matches = (new PatientMatcher())->findCandidates(
        is_string($fields['ssn'] ?? null) ? $fields['ssn'] : '',
        is_string($fields['first_name'] ?? null) ? $fields['first_name'] : '',
        is_string($fields['last_name'] ?? null) ? $fields['last_name'] : '',
        is_string($fields['dob'] ?? null) ? $fields['dob'] : ''
    );
    foreach ($matches as $candidate) {
        if ((int)($candidate['pid'] ?? 0) === $patientId) {
            return true;
        }
    }

    return false;
}

function hasProcedureOrderDetails(array $fields): bool
{
    return trim((string)($fields['procedure_name'] ?? '')) !== ''
        || trim((string)($fields['procedure_code'] ?? '')) !== '';
}

function getScanEncounterId(array $scan, int $patientId): int
{
    $encounterIds = $scan['procedure_encounter_ids'] ?? [];
    if (!is_array($encounterIds)) {
        return 0;
    }

    $encounterId = filter_var($encounterIds[(string)$patientId] ?? null, FILTER_VALIDATE_INT);
    return $encounterId !== false && $encounterId !== null && $encounterId > 0
        ? $encounterId
        : 0;
}

function patientDetailEncounterBelongsToPatient(int $encounterId, int $patientId): bool
{
    if ($encounterId < 1 || $patientId < 1) {
        return false;
    }

    $encounter = sqlQuery(
        'SELECT encounter FROM form_encounter WHERE encounter = ? AND pid = ?',
        [$encounterId, $patientId]
    );
    return (int)($encounter['encounter'] ?? 0) === $encounterId;
}

function savePatientDetailScan($session, string $token, array $scan): void
{
    if (preg_match('/^[a-f0-9]{32}$/', $token) !== 1) {
        throw new RuntimeException('The scan session expired. Scan the document again.');
    }
    $scans = $session->get('patient_detail_lookup_scans') ?? [];
    if (!is_array($scans) || !isset($scans[$token])) {
        throw new RuntimeException('The scan session expired. Scan the document again.');
    }
    $scans[$token] = $scan;
    $session->set('patient_detail_lookup_scans', $scans);
}

function getExtractedWhoFieldIds(array $whoLayoutFields, array $whoValues): array
{
    $fieldIds = [];
    foreach ($whoLayoutFields as $whoField) {
        $fieldId = (string)$whoField['field_id'];
        $dataType = (int)$whoField['data_type'];
        if (str_starts_with($fieldId, 'em_')
            || trim((string)($whoValues[$fieldId] ?? '')) === '') {
            continue;
        }
        if (in_array($dataType, [1, 2, 4, 46], true)
            || ($dataType === 52 && $fieldId === 'name_history')) {
            $fieldIds[] = $fieldId;
        }
    }

    return $fieldIds;
}

function rememberPatientDetailCorrections($session, string $scanToken, array $fields): array
{
    if (preg_match('/^[a-f0-9]{32}$/', $scanToken) !== 1) {
        throw new RuntimeException('The scan correction source expired.');
    }
    $scanSources = $session->get('patient_detail_lookup_scan_sources') ?? [];
    if (!is_array($scanSources) || !is_array($scanSources[$scanToken] ?? null)) {
        throw new RuntimeException('The scan correction source expired.');
    }

    $memory = new PatientDetailsCorrectionMemory();
    return $memory->remember($memory->restoreScanSources($scanSources[$scanToken]), $fields);
}

function maskPatientSsn(string $ssn): string
{
    $digits = preg_replace('/\D/', '', $ssn) ?? '';
    if (strlen($digits) < 4) {
        return '***';
    }

    return '***-**-' . substr($digits, -4);
}

function displayNlpStatus(string $status): string
{
    return match ($status) {
        'candidate' => xlt('Candidate found; verify'),
        'rule_candidate' => xlt('Label-based candidate; verify'),
        'label_candidate' => xlt('Patient-label candidate; verify'),
        'ambiguous' => xlt('Ambiguous; enter manually'),
        'invalid', 'invalid_configuration' => xlt('Invalid; enter manually'),
        default => xlt('Not found'),
    };
}

function displayCorrectionField(string $field): string
{
    return match ($field) {
        'ssn' => xlt('SSN'),
        'first_name' => xlt('First name'),
        'last_name' => xlt('Last name'),
        'dob' => xlt('Date of birth'),
        default => xlt('Patient detail'),
    };
}

function normalizeWhoListValue(string $value): string
{
    return mb_strtolower(preg_replace('/[^a-z0-9]/i', '', $value) ?? '');
}

function mapWhoListOption(string $listId, string $value): string
{
    $normalizedValue = normalizeWhoListValue($value);
    if ($normalizedValue === '') {
        return '';
    }

    $result = sqlStatement(
        'SELECT option_id, title FROM list_options WHERE list_id = ? AND activity = 1',
        [$listId]
    );
    $exactMatches = [];
    $partialMatches = [];
    while ($option = sqlFetchArray($result)) {
        $normalizedOptionId = normalizeWhoListValue((string)$option['option_id']);
        $normalizedTitle = normalizeWhoListValue((string)$option['title']);
        if ($normalizedValue === $normalizedOptionId || $normalizedValue === $normalizedTitle) {
            $exactMatches[] = (string)$option['option_id'];
        } elseif (str_starts_with($normalizedTitle, $normalizedValue)
            || str_starts_with($normalizedValue, $normalizedTitle)) {
            $partialMatches[] = (string)$option['option_id'];
        }
    }

    $matches = array_values(array_unique($exactMatches !== [] ? $exactMatches : $partialMatches));
    return count($matches) === 1 ? $matches[0] : '';
}

function mapScannedWhoValues(array $fields, array $whoLayoutFields, array &$unmappedValues): array
{
    $values = [];
    $fieldMap = [
        'title' => 'title',
        'fname' => 'first_name',
        'mname' => 'middle_name',
        'lname' => 'last_name',
        'suffix' => 'suffix',
        'preferred_name' => 'preferred_name',
        'DOB' => 'dob',
        'sex' => 'birth_sex',
        'gender_identity' => 'gender_identity',
        'sex_identified' => 'sex_identified',
        'sexual_orientation' => 'sexual_orientation',
        'pronoun' => 'pronoun',
        'pubpid' => 'pubpid',
        'ss' => 'ssn',
        'drivers_license' => 'drivers_license',
        'status' => 'status',
        'genericname1' => 'genericname1',
        'genericval1' => 'genericval1',
        'billing_note' => 'billing_note',
        'name_history' => 'previous_names',
    ];

    foreach ($whoLayoutFields as $whoField) {
        $fieldId = (string)$whoField['field_id'];
        $sourceField = $fieldMap[$fieldId] ?? '';
        $value = $sourceField !== '' ? ($fields[$sourceField] ?? '') : '';
        $values[$fieldId] = is_string($value) ? trim($value) : '';
    }

    foreach ($whoLayoutFields as $whoField) {
        $fieldId = (string)$whoField['field_id'];
        if (!in_array((int)$whoField['data_type'], [1, 46], true) || $values[$fieldId] === '') {
            continue;
        }
        $extractedValue = $values[$fieldId];
        $values[$fieldId] = mapWhoListOption((string)$whoField['list_id'], $extractedValue);
        if ($values[$fieldId] === '') {
            $unmappedValues[$fieldId] = $extractedValue;
        }
    }

    return $values;
}

$renderWorkflow = [];
if ($lookupToken !== '') {
    $renderScanState = loadPatientDetailScan($session, $lookupToken);
    if (is_array($renderScanState) && is_array($renderScanState['procedure_workflow'] ?? null)) {
        $renderWorkflow = $renderScanState['procedure_workflow'];
        $renderPatientId = filter_var(
            $_POST['pid'] ?? $_GET['pid'] ?? $renderScanState['created_patient_id'] ?? null,
            FILTER_VALIDATE_INT
        );
        if ($renderPatientId !== false && $renderPatientId !== null && $renderPatientId > 0) {
            $procedurePatientId = (int)$renderPatientId;
            $orderWorkflowPatientId = (int)$renderPatientId;
            $procedureFields = array_merge($procedureFields, $renderScanState['procedure'] ?? []);
            $prescriptionFields = array_merge($prescriptionFields, $renderScanState['prescription'] ?? []);
            $procedureDetected = hasProcedureOrderDetails($procedureFields);
            $prescriptionDetected = trim($prescriptionFields['medication_name']) !== '';
            $procedureProviderId = (int)($renderWorkflow['provider_id'] ?? $procedureProviderId);
            $procedureFacilityId = (int)($renderWorkflow['facility_id'] ?? $procedureFacilityId);
            $procedureAppointmentDate = is_string($renderWorkflow['appointment_date'] ?? null)
                ? $renderWorkflow['appointment_date']
                : $procedureAppointmentDate;
            $procedureAppointmentTime = is_string($renderWorkflow['appointment_time'] ?? null)
                ? $renderWorkflow['appointment_time']
                : $procedureAppointmentTime;
            $procedureEncounterDate = is_string($renderWorkflow['encounter_date'] ?? null)
                ? $renderWorkflow['encounter_date']
                : $procedureEncounterDate;
            $procedureEncounterReason = is_string($renderWorkflow['encounter_reason'] ?? null)
                ? $renderWorkflow['encounter_reason']
                : $procedureEncounterReason;
            $procedureEncounterCategoryId = (int)($renderWorkflow['encounter_category'] ?? $procedureEncounterCategoryId);
            if (in_array($renderWorkflow['stage'] ?? '', ['appointment', 'encounter', 'encounter_deferred'], true)) {
                $procedureFlowVisible = true;
                $procedureFlowStage = (string)$renderWorkflow['stage'];
            } elseif (($renderWorkflow['stage'] ?? '') === 'orders') {
                $procedureFlowVisible = false;
                $orderWorkflowEncounterId = getScanEncounterId($renderScanState, $procedurePatientId);
                $orderWorkflowVisible = patientDetailEncounterBelongsToPatient(
                    $orderWorkflowEncounterId,
                    $procedurePatientId
                );
            }
        }
    }
}

$procedureProviders = [];
$procedureFacilities = [];
$procedureEncounterCategories = [];
if ($procedureFlowVisible) {
    $providerResult = sqlStatement(
        'SELECT id, fname, lname FROM users WHERE authorized != 0 AND active = 1 ORDER BY lname, fname'
    );
    while ($provider = sqlFetchArray($providerResult)) {
        $procedureProviders[] = $provider;
    }
    $facilityResult = sqlStatement(
        'SELECT id, name FROM facility WHERE service_location = 1 ORDER BY name'
    );
    while ($facility = sqlFetchArray($facilityResult)) {
        $procedureFacilities[] = $facility;
    }
    $categoryResult = sqlStatement(
        'SELECT pc_catid, pc_catname, pc_constant_id
           FROM openemr_postcalendar_categories
          WHERE pc_active = 1 AND pc_cattype = 0
          ORDER BY pc_seq, pc_catid'
    );
    while ($category = sqlFetchArray($categoryResult)) {
        $procedureEncounterCategories[] = $category;
    }
    $validCategoryIds = array_map(
        static fn(array $category): int => (int)$category['pc_catid'],
        $procedureEncounterCategories
    );
    if (!in_array($procedureEncounterCategoryId, $validCategoryIds, true)) {
        $procedureEncounterCategoryId = 0;
        $configuredCategoryId = OEGlobalsBag::getInstance()->getString('default_visit_category');
        if (is_string($configuredCategoryId) && ctype_digit($configuredCategoryId)
            && in_array((int)$configuredCategoryId, $validCategoryIds, true)) {
            $procedureEncounterCategoryId = (int)$configuredCategoryId;
        }
        foreach ($procedureEncounterCategories as $category) {
            if ($procedureEncounterCategoryId < 1 && ($category['pc_constant_id'] ?? '') === 'office_visit') {
                $procedureEncounterCategoryId = (int)$category['pc_catid'];
                break;
            }
        }
        if ($procedureEncounterCategoryId < 1 && $procedureEncounterCategories !== []) {
            $procedureEncounterCategoryId = (int)$procedureEncounterCategories[0]['pc_catid'];
        }
    }
}
?>
<!DOCTYPE html>
<html>
<head>
    <title><?php echo xlt('Patient Detail Lookup'); ?></title>
    <?php Header::setupHeader(['common', 'datetime-picker', 'datetime-picker-translated', 'select2']); ?>
    <?php include_once($srcdir . '/options.js.php'); ?>
    <style>
        .prescription-panel { max-width: 900px; margin: 20px auto; }
        .prescription-panel section { margin: 20px 0; padding: 18px; border: 1px solid #d9e0e6; border-radius: 6px; background: #fff; }
        .prescription-fields { display: grid; grid-template-columns: repeat(auto-fit, minmax(190px, 1fr)); gap: 14px; }
        .prescription-fields label { display: block; font-weight: 600; }
        .prescription-fields input { width: 100%; }
        .prescription-fields .wide-field { grid-column: 1 / -1; }
        .prescription-fields textarea { width: 100%; }
        .who-fields { display: grid; grid-template-columns: repeat(auto-fit, minmax(220px, 1fr)); gap: 14px; }
        .who-field label { display: block; font-weight: 600; }
        .prescription-results { table-layout: fixed; width: 100%; }
        .prescription-results td { vertical-align: middle; }
        .prescription-results th:nth-child(1),
        .prescription-results td:nth-child(1) { width: 50%; }
        .prescription-results th:nth-child(2),
        .prescription-results td:nth-child(2) { width: 20%; white-space: nowrap; }
        .prescription-results th:nth-child(3),
        .prescription-results td:nth-child(3) { width: 30%; white-space: nowrap; }
        .patient-result-action-row td { background: #f8f9fa; }
        .prescription-results td.patient-result-action-cell { width: auto; white-space: normal; }
        .patient-result-actions { display: flex; flex-wrap: wrap; align-items: flex-start; gap: 12px; }
        .patient-appointment-form {
            display: grid;
            grid-template-columns: minmax(190px, 250px) minmax(220px, 1fr);
            align-items: end;
            gap: 6px 12px;
            flex: 1 1 100%;
        }
        .patient-appointment-label { grid-column: 1; margin: 0; font-weight: 600; }
        .patient-appointment-date { grid-column: 1; }
        .patient-appointment-help { grid-column: 2; grid-row: 2; margin: 0; }
        .patient-appointment-buttons { grid-column: 1 / -1; display: flex; flex-wrap: wrap; gap: 8px; }
        @media (max-width: 575.98px) {
            .prescription-results th:nth-child(1),
            .prescription-results td:nth-child(1) { width: 45%; }
            .prescription-results th:nth-child(2),
            .prescription-results td:nth-child(2) { width: 20%; }
            .prescription-results th:nth-child(3),
            .prescription-results td:nth-child(3) { width: 35%; }
            .patient-appointment-form { grid-template-columns: 1fr; }
            .patient-appointment-label,
            .patient-appointment-date,
            .patient-appointment-help,
            .patient-appointment-buttons { grid-column: 1; grid-row: auto; }
        }
        .ocr-output { max-height: 320px; overflow: auto; white-space: pre-wrap; overflow-wrap: anywhere; }
    </style>
</head>
<body>
<div class="container-fluid prescription-panel">
    <h1><?php echo xlt('Patient Detail Lookup'); ?></h1>
    <p><?php echo xlt('Scan a patient document to find or create the patient record. Verify the patient in the chart, then continue to appointment scheduling.'); ?></p>

    <?php if ($errorMessage !== '') { ?>
        <div class="alert alert-danger" role="alert"><?php echo text($errorMessage); ?></div>
    <?php } ?>
    <?php if ($createdPatientId !== null) { ?>
        <div class="alert alert-success" role="status">
            <?php echo xlt('The new patient record was created.'); ?>
            <a href="<?php echo attr('../../../../patient_file/summary/demographics.php?set_pid=' . $createdPatientId . '&is_new=1'); ?>">
                <?php echo xlt('Open patient chart'); ?>
            </a>
            <?php
            $canStartOrderWorkflow = $lookupToken !== ''
                && AclMain::aclCheckForm('newpatient', '', ['write', 'addonly'])
                && (
                    AclMain::aclCheckCore('patients', 'rx', '', ['write', 'addonly'])
                    || AclMain::aclCheckCore('patients', 'appt', '', ['write', 'wsome'])
                    || (
                        AclMain::aclCheckCore('patients', 'lab', '', 'write')
                        && AclMain::aclCheckForm('procedure_order', '', 'write')
                    )
                );
            $canSchedulePatientAppointment = AclMain::aclCheckCore('patients', 'appt', '', ['write', 'wsome']);
            ?>
            <?php if ($canStartOrderWorkflow) { ?>
                <form method="post" class="mt-2">
                    <input type="hidden" name="csrf_token_form" value="<?php echo attr($csrfToken); ?>">
                    <input type="hidden" name="action" value="start_procedure_flow">
                    <input type="hidden" name="lookup_token" value="<?php echo attr($lookupToken); ?>">
                    <input type="hidden" name="pid" value="<?php echo attr((string)$createdPatientId); ?>">
                    <?php if ($canSchedulePatientAppointment) { ?>
                        <label for="created_patient_appointment_date"><?php echo xlt('Appointment date'); ?></label>
                        <input class="form-control mb-2" id="created_patient_appointment_date"
                            name="appointment_date" type="date" value="<?php echo attr($appointmentDate); ?>" required>
                        <small class="form-text text-muted mb-2">
                            <?php echo xlt('The default provider and service location are used. If no appointment time was scanned, the earliest available time is selected.'); ?>
                        </small>
                        <button type="submit" class="btn btn-info btn-sm" name="appointment_choice" value="yes">
                            <?php echo xlt('Create appointment'); ?>
                        </button>
                        <button type="submit" class="btn btn-secondary btn-sm" name="appointment_choice"
                            value="no" formnovalidate>
                            <?php echo xlt('Continue without appointment'); ?>
                        </button>
                    <?php } else { ?>
                        <input type="hidden" name="appointment_choice" value="no">
                        <button type="submit" class="btn btn-info btn-sm"><?php echo xlt('Continue'); ?></button>
                    <?php } ?>
                </form>
            <?php } ?>
        </div>
    <?php } ?>
    <?php if ($appointmentCreatedId !== null && $appointmentCreatedPatientId !== null) { ?>
        <div class="alert alert-success" role="status">
            <?php echo xlt('The appointment was created.'); ?>
            <?php echo xlt('Appointment date:'); ?>
            <?php echo text($appointmentDate); ?>
            <a href="<?php echo attr('../../../../main/calendar/add_edit_event.php?eid=' . $appointmentCreatedId); ?>">
                <?php echo xlt('Open appointment'); ?>
            </a>
        </div>
    <?php } ?>
    <?php if ($updatedPatientId !== null) { ?>
        <div class="alert alert-success" role="status">
            <?php echo xlt('The reviewed patient details were updated.'); ?>
            <a href="<?php echo attr('../../../../patient_file/summary/demographics.php?set_pid=' . $updatedPatientId); ?>">
                <?php echo xlt('Open patient chart'); ?>
            </a>
        </div>
    <?php } ?>
    <?php if ($createdPrescriptionId !== null && $prescriptionPatientId !== null) { ?>
        <div class="alert alert-success" role="status">
            <?php echo xlt('The reviewed prescription was added to the patient chart. It was not sent to a pharmacy.'); ?>
            <a href="<?php echo attr('../../../../patient_file/summary/demographics.php?set_pid=' . $prescriptionPatientId); ?>">
                <?php echo xlt('Open patient chart'); ?>
            </a>
        </div>
    <?php } ?>
    <?php if ($feedbackMessage !== '') { ?>
        <div class="alert alert-info" role="status"><?php echo text($feedbackMessage); ?></div>
    <?php } ?>
    <?php if ($ocrText !== '') { ?>
        <details>
            <summary><?php echo xlt('Raw scanner OCR text'); ?></summary>
            <pre class="ocr-output"><?php echo text($ocrText); ?></pre>
        </details>
    <?php } ?>
    <?php if ($scanComplete) { ?>
        <div class="alert alert-warning" role="status"><?php echo xlt('NLP provides unverified candidate values. Review and correct every field before relying on the lookup results. Ambiguous values are left blank.'); ?></div>
        <p class="text-muted">
            <?php echo xlt('OCR average word confidence:'); ?>
            <?php echo text(number_format((float)$ocrConfidence, 1)); ?>%;
            <?php echo xlt('Best result from'); ?>
            <?php echo text($ocrMethod); ?>
            (<?php echo text((string)$ocrVariantsTested); ?> <?php echo xlt('variants compared'); ?>).
            <?php echo xlt('OCR confidence measures text recognition, not patient identity.'); ?>
        </p>
        <?php if ($ocrVariantsFailed > 0) { ?>
            <div class="alert alert-warning" role="status">
                <?php echo text((string)$ocrVariantsFailed); ?>
                <?php echo xlt('OCR variant(s) could not be processed. Review every field carefully.'); ?>
            </div>
        <?php } ?>
        <?php if ($ocrConfidence !== null && $ocrConfidence < 65) { ?>
            <div class="alert alert-warning" role="status">
                <?php echo xlt('OCR confidence is low. Carefully review every extracted field and do not rely on the lookup until the values are verified.'); ?>
            </div>
        <?php } ?>
        <p class="text-muted">
            <?php echo xlt('Extraction status:'); ?>
            <?php echo xlt('Name'); ?> — <?php echo displayNlpStatus((string)($nlpStatus['name'] ?? 'not_found')); ?>;
            <?php echo xlt('Date of birth'); ?> — <?php echo displayNlpStatus((string)($nlpStatus['dob'] ?? 'not_found')); ?>;
            <?php echo xlt('SSN'); ?> — <?php echo displayNlpStatus((string)($nlpStatus['ssn'] ?? 'not_found')); ?>
        </p>
        <?php if (!empty($nlpWarnings)) { ?>
            <div class="alert alert-info" role="status"><?php echo xlt('Some extracted values were ambiguous or invalid and need manual review.'); ?></div>
        <?php } ?>
        <?php if ($feedbackSuggestionFields !== []) { ?>
            <div class="alert alert-warning" role="status">
                <?php echo xlt('A prior staff correction was suggested for:'); ?>
                <?php echo text(implode(', ', array_map('displayCorrectionField', $feedbackSuggestionFields))); ?>
                <?php echo xlt('Review these values before relying on the lookup.'); ?>
            </div>
        <?php } ?>
        <?php if ($feedbackConflictFields !== []) { ?>
            <div class="alert alert-warning" role="status">
                <?php echo xlt('Conflicting saved corrections need manual review for:'); ?>
                <?php echo text(implode(', ', array_map('displayCorrectionField', $feedbackConflictFields))); ?>
            </div>
        <?php } ?>
        <div class="alert alert-info" role="status">
            <?php
            $hasLookupIdentifiers = $fields['ssn'] !== ''
                || ($fields['first_name'] !== '' && $fields['last_name'] !== '');
            if (!empty($matches)) {
                echo xlt('Potential matches were found automatically. Review the patient name and date of birth, then choose Update to review extracted fields before saving.');
            } elseif (!$hasLookupIdentifiers) {
                echo xlt('The scan did not find enough identifiers to search existing patients. Enter or correct the first and last name below and search manually before deciding whether to create a patient.');
            } elseif (!$ocrConfidenceAllowsAutomaticLookup) {
                echo xlt('OCR confidence is low, so the automatic lookup may miss a match. Correct the name or date of birth below and search manually before deciding whether to create a patient.');
            } else {
                echo xlt('The automatic lookup found no exact match. Correct any spelling errors in the name or date of birth below and search manually before deciding whether to create a patient.');
            }
            ?>
        </div>
    <?php } ?>

    <?php if (!$procedureFlowVisible && !$orderWorkflowVisible) { ?>
    <section>
        <h2><?php echo xlt('Scan patient document'); ?></h2>
        <form method="post" enctype="multipart/form-data">
            <input type="hidden" name="csrf_token_form" value="<?php echo attr($csrfToken); ?>">
            <input type="hidden" name="action" value="scan">
            <label for="prescription_image"><?php echo xlt('Patient document (JPEG, PNG, CSV, or XLSX, up to 8 MB)'); ?></label>
            <input id="prescription_image" name="prescription_image" type="file" accept="image/jpeg,image/png,.csv,.xlsx,text/csv,application/vnd.openxmlformats-officedocument.spreadsheetml.sheet" capture="environment" required>
            <small class="form-text text-muted"><?php echo xlt('For clearer results, use a flat, well-lit image with the patient name and identifiers in focus. This step is only for patient lookup.'); ?></small>
            <button type="submit" class="btn btn-primary mt-2"><?php echo xlt('Scan image'); ?></button>
        </form>
    </section>
    <?php } ?>

    <?php if ($matchAttempted && $createdPatientId === null) { ?>
        <section>
            <h2><?php echo xlt('Lookup results'); ?></h2>
            <?php if (empty($matches)) { ?>
                <?php if ($manualSearchCompleted) { ?>
                    <div class="alert alert-warning" role="status">
                        <?php echo xlt('No patient was found using the manually reviewed details. Would you like to create a new patient?'); ?>
                    </div>
                <?php } elseif (!$manualSearchAttempted && $errorMessage === '') { ?>
                    <div class="alert alert-warning" role="status">
                        <?php echo xlt('No exact patient match was found automatically. Review the extracted name and date of birth, correct any spelling errors, and search again.'); ?>
                    </div>
                <?php } else { ?>
                    <div class="alert alert-info" role="status">
                        <?php echo xlt('Review the name and date of birth below, correct any spelling errors, and search again.'); ?>
                    </div>
                <?php } ?>
            <?php } elseif (count($matches) === 1) { ?>
                <div class="alert alert-success" role="status"><?php echo xlt('One matching record was found. Verify the patient identity in the chart before proceeding.'); ?></div>
            <?php } else { ?>
                <div class="alert alert-warning" role="status"><?php echo xlt('Multiple matching records were found. Review them in the patient chart; this lookup does not choose a patient.'); ?></div>
            <?php } ?>
            <?php if ($manualSearchAttempted || empty($matches)) { ?>
                <form method="post" class="mb-3">
                    <input type="hidden" name="csrf_token_form" value="<?php echo attr($csrfToken); ?>">
                    <input type="hidden" name="action" value="manual_patient_search">
                    <input type="hidden" name="lookup_token" value="<?php echo attr($lookupToken); ?>">
                    <div class="prescription-fields">
                        <div>
                            <label for="manual_first_name"><?php echo xlt('First name'); ?></label>
                            <input class="form-control" id="manual_first_name" name="manual_first_name"
                                type="text" maxlength="100" value="<?php echo attr($fields['first_name']); ?>" required>
                        </div>
                        <div>
                            <label for="manual_last_name"><?php echo xlt('Last name'); ?></label>
                            <input class="form-control" id="manual_last_name" name="manual_last_name"
                                type="text" maxlength="100" value="<?php echo attr($fields['last_name']); ?>" required>
                        </div>
                        <div>
                            <label for="manual_dob"><?php echo xlt('Date of birth'); ?></label>
                            <input class="form-control" id="manual_dob" name="manual_dob"
                                type="date" value="<?php echo attr($fields['dob']); ?>">
                        </div>
                    </div>
                    <?php if ($scanToken !== '') { ?>
                        <label class="form-text text-muted mt-2">
                            <input type="checkbox" name="remember_corrections" value="1">
                            <?php echo xlt('Remember corrected name spelling for future scans of the same extracted name.'); ?>
                        </label>
                    <?php } ?>
                    <button type="submit" class="btn btn-primary mt-2"><?php echo xlt('Search patients'); ?></button>
                </form>
            <?php } ?>
            <?php if (!empty($matches)) { ?>
                <?php
                $canUpdateMatches = AclMain::aclCheckCore('patients', 'demo', '', 'write');
                $canStartOrderWorkflow = $lookupToken !== ''
                    && AclMain::aclCheckForm('newpatient', '', ['write', 'addonly'])
                    && (
                        AclMain::aclCheckCore('patients', 'rx', '', ['write', 'addonly'])
                        || AclMain::aclCheckCore('patients', 'appt', '', ['write', 'wsome'])
                        || (
                            AclMain::aclCheckCore('patients', 'lab', '', 'write')
                            && AclMain::aclCheckForm('procedure_order', '', 'write')
                        )
                    );
                $canSchedulePatientAppointment = AclMain::aclCheckCore('patients', 'appt', '', ['write', 'wsome']);
                $availableUpdateFieldIds = getExtractedWhoFieldIds($whoLayoutFields, $whoValues);
                $showUpdateAction = !$manualSearchAttempted
                    && $canUpdateMatches
                    && $availableUpdateFieldIds !== []
                    && $lookupToken !== '';
                ?>
                <div class="table-responsive">
                    <table class="table table-sm table-striped prescription-results">
                        <thead><tr>
                            <th scope="col"><?php echo xlt('Patient'); ?></th>
                            <th scope="col"><?php echo xlt('SSN'); ?></th>
                            <th scope="col"><?php echo xlt('Date of birth'); ?></th>
                        </tr></thead>
                        <tbody>
                        <?php foreach (array_slice($matches, 0, 10) as $patient) {
                            $patientName = trim((string)$patient['fname'] . ' ' . (string)$patient['mname'] . ' ' . (string)$patient['lname']);
                            ?>
                            <tr>
                                <td><?php echo text($patientName); ?></td>
                                <td><?php echo text(maskPatientSsn((string)($patient['ss'] ?? ''))); ?></td>
                                <td><?php echo text((string)$patient['DOB']); ?></td>
                            </tr>
                            <?php if ($showUpdateAction || $canStartOrderWorkflow) { ?>
                                <tr class="patient-result-action-row">
                                    <td class="patient-result-action-cell" colspan="3">
                                        <div class="patient-result-actions">
                                        <?php if ($showUpdateAction) { ?>
                                            <form method="post">
                                                <input type="hidden" name="csrf_token_form" value="<?php echo attr($csrfToken); ?>">
                                                <input type="hidden" name="action" value="prepare_update">
                                                <input type="hidden" name="lookup_token" value="<?php echo attr($lookupToken); ?>">
                                                <input type="hidden" name="scan_token" value="<?php echo attr($scanToken); ?>">
                                                <input type="hidden" name="pid" value="<?php echo attr((string)$patient['pid']); ?>">
                                                <button type="submit" class="btn btn-primary btn-sm">
                                                    <?php echo xlt('Update'); ?>
                                                </button>
                                            </form>
                                        <?php } ?>
                                        <?php if ($canStartOrderWorkflow) { ?>
                                            <form method="post" class="patient-appointment-form">
                                                <input type="hidden" name="csrf_token_form" value="<?php echo attr($csrfToken); ?>">
                                                <input type="hidden" name="action" value="start_procedure_flow">
                                                <input type="hidden" name="lookup_token" value="<?php echo attr($lookupToken); ?>">
                                                <input type="hidden" name="pid" value="<?php echo attr((string)$patient['pid']); ?>">
                                                <?php if ($canSchedulePatientAppointment) { ?>
                                                    <label class="patient-appointment-label" for="<?php echo attr('appointment_date_' . $patient['pid']); ?>">
                                                        <?php echo xlt('Appointment date'); ?>
                                                    </label>
                                                    <input class="form-control patient-appointment-date"
                                                        id="<?php echo attr('appointment_date_' . $patient['pid']); ?>"
                                                        name="appointment_date" type="date"
                                                        value="<?php echo attr($appointmentDate); ?>" required>
                                                    <small class="form-text text-muted patient-appointment-help">
                                                        <?php echo xlt('Uses the default provider and service location; an earliest available time is selected if none was scanned.'); ?>
                                                    </small>
                                                    <div class="patient-appointment-buttons">
                                                        <button type="submit" class="btn btn-info btn-sm"
                                                            name="appointment_choice" value="yes">
                                                            <?php echo xlt('Create appointment'); ?>
                                                        </button>
                                                        <button type="submit" class="btn btn-secondary btn-sm"
                                                            name="appointment_choice" value="no" formnovalidate>
                                                            <?php echo xlt('Continue without appointment'); ?>
                                                        </button>
                                                    </div>
                                                <?php } else { ?>
                                                    <input type="hidden" name="appointment_choice" value="no">
                                                    <button type="submit" class="btn btn-info btn-sm"><?php echo xlt('Continue'); ?></button>
                                                <?php } ?>
                                            </form>
                                        <?php } ?>
                                        </div>
                                    </td>
                                </tr>
                            <?php } ?>
                        <?php } ?>
                        </tbody>
                    </table>
                </div>
                <?php if (count($matches) > 10) { ?>
                    <p><?php echo xlt('More than 10 records matched. Refine the search in the patient chart.'); ?></p>
                <?php } ?>
            <?php } ?>
        </section>
    <?php } ?>

    <?php if ($procedureFlowVisible && $procedurePatientId !== null) { ?>
        <section aria-labelledby="procedure-flow-heading">
            <h2 id="procedure-flow-heading"><?php echo xlt('Patient appointment and encounter workflow'); ?></h2>
            <p><?php echo xlt('The appointment and encounter are separate. An encounter is created only after you confirm that the patient is being seen now or an order-only encounter is authorized.'); ?></p>
            <?php if ($procedureWorkflowError !== '') { ?>
                <div class="alert alert-danger" role="alert"><?php echo text(xlt($procedureWorkflowError)); ?></div>
            <?php } ?>

            <?php if ($procedureFlowStage === 'appointment') { ?>
                <h3><?php echo xlt('Step 1: Appointment'); ?></h3>
                <?php $canScheduleWorkflowAppointment = AclMain::aclCheckCore('patients', 'appt', '', ['write', 'wsome']); ?>
                <form method="post" id="procedure_appointment_form">
                    <input type="hidden" name="csrf_token_form" value="<?php echo attr($csrfToken); ?>">
                    <input type="hidden" name="action" value="create_procedure_encounter">
                    <input type="hidden" name="workflow_phase" value="appointment">
                    <input type="hidden" name="lookup_token" value="<?php echo attr($lookupToken); ?>">
                    <input type="hidden" name="pid" value="<?php echo attr((string)$procedurePatientId); ?>">
                    <?php if ($canScheduleWorkflowAppointment) { ?>
                        <fieldset class="mb-3">
                            <legend><?php echo xlt('Create an appointment for this patient?'); ?></legend>
                            <?php foreach (['yes' => 'Yes, schedule an appointment', 'no' => 'No appointment now'] as $choice => $label) { ?>
                                <div class="form-check form-check-inline">
                                    <input class="form-check-input" type="radio" name="appointment_choice"
                                        id="<?php echo attr('procedure_appointment_' . $choice); ?>"
                                        value="<?php echo attr($choice); ?>"
                                        <?php echo ($_POST['appointment_choice'] ?? $renderWorkflow['appointment_choice'] ?? 'yes') === $choice ? 'checked' : ''; ?>
                                        required>
                                    <label class="form-check-label" for="<?php echo attr('procedure_appointment_' . $choice); ?>">
                                        <?php echo xlt($label); ?>
                                    </label>
                                </div>
                            <?php } ?>
                        </fieldset>
                    <?php } else { ?>
                        <input type="hidden" name="appointment_choice" value="no">
                        <div class="alert alert-info"><?php echo xlt('Your account cannot create appointments. Continue without scheduling one.'); ?></div>
                    <?php } ?>
                    <div class="prescription-fields">
                        <div data-appointment-detail>
                            <label for="procedure_appointment_date"><?php echo xlt('Appointment date'); ?></label>
                            <input class="form-control" id="procedure_appointment_date" name="appointment_date" type="date"
                                value="<?php echo attr(is_string($_POST['appointment_date'] ?? null)
                                    ? $_POST['appointment_date']
                                    : $procedureAppointmentDate); ?>">
                        </div>
                        <div data-appointment-detail>
                            <label for="procedure_appointment_time"><?php echo xlt('Appointment time'); ?></label>
                            <input class="form-control" id="procedure_appointment_time" name="appointment_time" type="time"
                                value="<?php echo attr(is_string($_POST['appointment_time'] ?? null)
                                    ? $_POST['appointment_time']
                                    : $procedureAppointmentTime); ?>">
                        </div>
                        <div data-appointment-detail>
                            <label for="procedure_provider_id"><?php echo xlt('Provider'); ?></label>
                            <select class="form-control" id="procedure_provider_id" name="provider_id">
                                <option value=""><?php echo xlt('Select provider'); ?></option>
                                <?php foreach ($procedureProviders as $provider) {
                                    $providerId = (int)$provider['id'];
                                    $selectedProviderId = filter_var($_POST['provider_id'] ?? null, FILTER_VALIDATE_INT);
                                    if ($selectedProviderId === false || $selectedProviderId === null) {
                                        $selectedProviderId = $procedureProviderId;
                                    }
                                    ?>
                                    <option value="<?php echo attr((string)$providerId); ?>"
                                        <?php echo $selectedProviderId === $providerId ? 'selected' : ''; ?>>
                                        <?php echo text(trim((string)$provider['lname'] . ', ' . (string)$provider['fname'])); ?>
                                    </option>
                                <?php } ?>
                            </select>
                        </div>
                        <div data-appointment-detail>
                            <label for="procedure_facility_id"><?php echo xlt('Service location'); ?></label>
                            <select class="form-control" id="procedure_facility_id" name="facility_id">
                                <option value=""><?php echo xlt('Select service location'); ?></option>
                                <?php foreach ($procedureFacilities as $facility) {
                                    $facilityId = (int)$facility['id'];
                                    $selectedFacilityId = filter_var($_POST['facility_id'] ?? null, FILTER_VALIDATE_INT);
                                    if ($selectedFacilityId === false || $selectedFacilityId === null) {
                                        $selectedFacilityId = $procedureFacilityId;
                                    }
                                    ?>
                                    <option value="<?php echo attr((string)$facilityId); ?>"
                                        <?php echo $selectedFacilityId === $facilityId ? 'selected' : ''; ?>>
                                        <?php echo text((string)$facility['name']); ?>
                                    </option>
                                <?php } ?>
                            </select>
                        </div>
                    </div>
                    <button type="submit" class="btn btn-primary mt-3" id="procedure_appointment_submit"
                        data-create-label="<?php echo xla('Create appointment and continue'); ?>"
                        data-skip-label="<?php echo xla('Continue without appointment'); ?>">
                        <?php echo $canScheduleWorkflowAppointment
                            ? xlt('Create appointment and continue')
                            : xlt('Continue to encounter step'); ?>
                    </button>
                </form>
                <script>
                    (function () {
                        var details = document.querySelectorAll('[data-appointment-detail]');
                        var choiceInputs = document.querySelectorAll('input[name="appointment_choice"]');
                        var dateInput = document.getElementById('procedure_appointment_date');
                        var timeInput = document.getElementById('procedure_appointment_time');
                        var submitButton = document.getElementById('procedure_appointment_submit');
                        function updateFields() {
                            var yes = document.getElementById('procedure_appointment_yes');
                            var createAppointment = yes && yes.checked;
                            details.forEach(function (field) {
                                field.hidden = !createAppointment;
                            });
                            dateInput.required = Boolean(createAppointment);
                            timeInput.required = Boolean(createAppointment);
                            var providerInput = document.getElementById('procedure_provider_id');
                            var facilityInput = document.getElementById('procedure_facility_id');
                            if (providerInput) {
                                providerInput.required = Boolean(createAppointment);
                            }
                            if (facilityInput) {
                                facilityInput.required = Boolean(createAppointment);
                            }
                            if (yes) {
                                submitButton.textContent = createAppointment
                                    ? submitButton.dataset.createLabel
                                    : submitButton.dataset.skipLabel;
                            }
                        }
                        choiceInputs.forEach(function (input) {
                            input.addEventListener('change', updateFields);
                        });
                        updateFields();
                    }());
                </script>
            <?php } elseif (in_array($procedureFlowStage, ['encounter', 'encounter_deferred'], true)) { ?>
                <h3><?php echo xlt('Step 2: Encounter'); ?></h3>
                <?php if ($procedureFlowStage === 'encounter_deferred') { ?>
                    <div class="alert alert-warning" role="status"><?php echo xlt('No encounter has been created. Continue only when the patient is being seen or an order-only encounter is authorized.'); ?></div>
                <?php } ?>
                <?php if (($renderWorkflow['appointment_choice'] ?? 'no') === 'yes') { ?>
                    <div class="alert alert-info" role="status">
                        <?php echo xlt('Appointment created for:'); ?>
                        <?php echo text((string)($renderWorkflow['appointment_date'] ?? '')); ?>
                        <?php if (is_string($renderWorkflow['appointment_time'] ?? null)
                            && $renderWorkflow['appointment_time'] !== '') { ?>
                            <?php echo xlt('at'); ?>
                            <?php echo text($renderWorkflow['appointment_time']); ?>
                        <?php } ?>
                        <?php echo xlt('The encounter will use this appointment provider and location.'); ?>
                    </div>
                <?php } ?>
                <form method="post" id="procedure_encounter_form">
                    <input type="hidden" name="csrf_token_form" value="<?php echo attr($csrfToken); ?>">
                    <input type="hidden" name="action" value="create_procedure_encounter">
                    <input type="hidden" name="workflow_phase" value="encounter">
                    <input type="hidden" name="lookup_token" value="<?php echo attr($lookupToken); ?>">
                    <input type="hidden" name="pid" value="<?php echo attr((string)$procedurePatientId); ?>">
                    <fieldset class="mb-3">
                        <legend><?php echo xlt('Create an encounter now?'); ?></legend>
                        <?php foreach (['yes' => 'Yes, create encounter', 'no' => 'No, defer until the visit'] as $choice => $label) { ?>
                            <div class="form-check form-check-inline">
                                <input class="form-check-input" type="radio" name="encounter_choice"
                                    id="<?php echo attr('procedure_encounter_' . $choice); ?>"
                                    value="<?php echo attr($choice); ?>"
                                    <?php echo (($_POST['encounter_choice'] ?? '') === $choice)
                                        || ($choice === 'yes' && $procedureFlowStage === 'encounter_deferred') ? 'checked' : ''; ?>
                                    required>
                                <label class="form-check-label" for="<?php echo attr('procedure_encounter_' . $choice); ?>">
                                    <?php echo xlt($label); ?>
                                </label>
                            </div>
                        <?php } ?>
                    </fieldset>
                    <div class="prescription-fields" data-encounter-detail>
                        <?php if (($renderWorkflow['appointment_choice'] ?? 'no') !== 'yes') { ?>
                            <div>
                                <label for="procedure_encounter_date"><?php echo xlt('Encounter date'); ?></label>
                                <input class="form-control" id="procedure_encounter_date" name="encounter_date" type="date"
                                    value="<?php echo attr(is_string($_POST['encounter_date'] ?? null)
                                        ? $_POST['encounter_date']
                                        : $procedureEncounterDate); ?>" required>
                            </div>
                            <div>
                                <label for="procedure_provider_id_encounter"><?php echo xlt('Provider'); ?></label>
                                <select class="form-control" id="procedure_provider_id_encounter" name="provider_id" required>
                                    <option value=""><?php echo xlt('Select provider'); ?></option>
                                    <?php foreach ($procedureProviders as $provider) {
                                        $providerId = (int)$provider['id'];
                                        $selectedProviderId = filter_var($_POST['provider_id'] ?? null, FILTER_VALIDATE_INT);
                                        if ($selectedProviderId === false || $selectedProviderId === null) {
                                            $selectedProviderId = $procedureProviderId;
                                        }
                                        ?>
                                        <option value="<?php echo attr((string)$providerId); ?>"
                                            <?php echo $selectedProviderId === $providerId ? 'selected' : ''; ?>>
                                            <?php echo text(trim((string)$provider['lname'] . ', ' . (string)$provider['fname'])); ?>
                                        </option>
                                    <?php } ?>
                                </select>
                            </div>
                            <div>
                                <label for="procedure_facility_id_encounter"><?php echo xlt('Service location'); ?></label>
                                <select class="form-control" id="procedure_facility_id_encounter" name="facility_id" required>
                                    <option value=""><?php echo xlt('Select service location'); ?></option>
                                    <?php foreach ($procedureFacilities as $facility) {
                                        $facilityId = (int)$facility['id'];
                                        $selectedFacilityId = filter_var($_POST['facility_id'] ?? null, FILTER_VALIDATE_INT);
                                        if ($selectedFacilityId === false || $selectedFacilityId === null) {
                                            $selectedFacilityId = $procedureFacilityId;
                                        }
                                        ?>
                                        <option value="<?php echo attr((string)$facilityId); ?>"
                                            <?php echo $selectedFacilityId === $facilityId ? 'selected' : ''; ?>>
                                            <?php echo text((string)$facility['name']); ?>
                                        </option>
                                    <?php } ?>
                                </select>
                            </div>
                        <?php } else { ?>
                            <input type="hidden" name="encounter_date" value="<?php echo attr((string)($renderWorkflow['appointment_date'] ?? '')); ?>">
                            <input type="hidden" name="provider_id" value="<?php echo attr((string)($renderWorkflow['provider_id'] ?? '')); ?>">
                            <input type="hidden" name="facility_id" value="<?php echo attr((string)($renderWorkflow['facility_id'] ?? '')); ?>">
                        <?php } ?>
                        <div>
                            <label for="procedure_encounter_reason"><?php echo xlt('Encounter reason'); ?></label>
                            <input class="form-control" id="procedure_encounter_reason" name="encounter_reason" type="text" maxlength="255"
                                value="<?php echo attr(is_string($_POST['encounter_reason'] ?? null)
                                    ? $_POST['encounter_reason']
                                    : $procedureEncounterReason); ?>" required>
                        </div>
                        <div>
                            <label for="procedure_encounter_category"><?php echo xlt('Encounter category'); ?></label>
                            <select class="form-control" id="procedure_encounter_category" name="encounter_category" required>
                                <option value=""><?php echo xlt('Select encounter category'); ?></option>
                                <?php foreach ($procedureEncounterCategories as $category) {
                                    $categoryId = (int)$category['pc_catid'];
                                    $selectedCategoryId = filter_var($_POST['encounter_category'] ?? null, FILTER_VALIDATE_INT);
                                    if ($selectedCategoryId === false || $selectedCategoryId === null) {
                                        $selectedCategoryId = $procedureEncounterCategoryId;
                                    }
                                    ?>
                                    <option value="<?php echo attr((string)$categoryId); ?>"
                                        <?php echo $selectedCategoryId === $categoryId ? 'selected' : ''; ?>>
                                        <?php echo text((string)$category['pc_catname']); ?>
                                    </option>
                                <?php } ?>
                            </select>
                        </div>
                    </div>
                    <button type="submit" class="btn btn-primary mt-3"><?php echo xlt('Continue'); ?></button>
                </form>
                <script>
                    (function () {
                        var details = document.querySelector('[data-encounter-detail]');
                        var inputs = document.querySelectorAll('input[name="encounter_choice"]');
                        function updateFields() {
                            var createEncounter = document.getElementById('procedure_encounter_yes').checked;
                            details.hidden = !createEncounter;
                            details.querySelectorAll('input,select').forEach(function (field) {
                                field.required = createEncounter && field.type !== 'hidden';
                            });
                        }
                        inputs.forEach(function (input) {
                            input.addEventListener('change', updateFields);
                        });
                        updateFields();
                    }());
                </script>
            <?php } ?>
        </section>
    <?php } ?>

    <?php if ($orderWorkflowVisible && $orderWorkflowPatientId !== null && $orderWorkflowEncounterId !== null) { ?>
        <?php
        $orderWorkflowScan = loadPatientDetailScan($session, $lookupToken) ?? [];
        $savedPrescriptionId = filter_var(
            $orderWorkflowScan['prescription_ids'][(string)$orderWorkflowPatientId] ?? null,
            FILTER_VALIDATE_INT
        );
        $canReviewPrescription = AclMain::aclCheckCore('patients', 'rx', '', ['write', 'addonly']);
        $canReviewProcedure = AclMain::aclCheckCore('patients', 'lab', '', 'write')
            && AclMain::aclCheckForm('procedure_order', '', 'write');
        ?>
        <section aria-labelledby="order-workflow-heading">
            <h2 id="order-workflow-heading"><?php echo xlt('Step 3: Prescription and procedure orders'); ?></h2>
            <p><?php echo xlt('Use the scanned details when they are present. If an order is missing, scan its document below. Each order will be reviewed separately and linked to this encounter.'); ?></p>
            <?php if ($orderWorkflowError !== '') { ?>
                <div class="alert alert-danger" role="alert"><?php echo text($orderWorkflowError); ?></div>
            <?php } ?>
            <div class="row">
                <div class="col-md-6">
                    <h3><?php echo xlt('Prescription'); ?></h3>
                    <?php if ($savedPrescriptionId !== false && $savedPrescriptionId !== null && $savedPrescriptionId > 0) { ?>
                        <div class="alert alert-success" role="status"><?php echo xlt('A reviewed prescription has been saved to this encounter. It was not sent to a pharmacy.'); ?></div>
                    <?php } elseif ($prescriptionDetected && $canReviewPrescription) { ?>
                        <p><?php echo xlt('Prescription details were found in the scan. Review them before saving.'); ?></p>
                        <form method="post">
                            <input type="hidden" name="csrf_token_form" value="<?php echo attr($csrfToken); ?>">
                            <input type="hidden" name="action" value="prepare_prescription">
                            <input type="hidden" name="lookup_token" value="<?php echo attr($lookupToken); ?>">
                            <input type="hidden" name="pid" value="<?php echo attr((string)$orderWorkflowPatientId); ?>">
                            <button type="submit" class="btn btn-warning"><?php echo xlt('Review scanned prescription'); ?></button>
                        </form>
                    <?php } elseif (!$canReviewPrescription) { ?>
                        <div class="alert alert-warning"><?php echo xlt('Your account does not have prescription-entry permission.'); ?></div>
                    <?php } else { ?>
                        <p><?php echo xlt('No usable medication details were found. Upload the prescription document.'); ?></p>
                        <form method="post" enctype="multipart/form-data">
                            <input type="hidden" name="csrf_token_form" value="<?php echo attr($csrfToken); ?>">
                            <input type="hidden" name="action" value="scan_order_document">
                            <input type="hidden" name="order_type" value="prescription">
                            <input type="hidden" name="lookup_token" value="<?php echo attr($lookupToken); ?>">
                            <input type="hidden" name="pid" value="<?php echo attr((string)$orderWorkflowPatientId); ?>">
                            <label for="prescription_order_document"><?php echo xlt('Prescription document image'); ?></label>
                            <input class="form-control" id="prescription_order_document" name="order_document"
                                type="file" accept="image/jpeg,image/png,.csv,.xlsx,text/csv,application/vnd.openxmlformats-officedocument.spreadsheetml.sheet" required>
                            <label class="form-text mt-2">
                                <input type="checkbox" name="confirm_order_patient" value="1" required>
                                <?php echo xlt('I verified that this document belongs to the selected patient.'); ?>
                            </label>
                            <button type="submit" class="btn btn-secondary"><?php echo xlt('Scan prescription document'); ?></button>
                        </form>
                    <?php } ?>
                </div>
                <div class="col-md-6">
                    <h3><?php echo xlt('Procedure order'); ?></h3>
                    <?php if ($procedureDetected && $canReviewProcedure) { ?>
                        <p><?php echo xlt('Procedure details were found in the scan. Review the catalog selection before saving.'); ?></p>
                        <form method="post">
                            <input type="hidden" name="csrf_token_form" value="<?php echo attr($csrfToken); ?>">
                            <input type="hidden" name="action" value="open_workflow_procedure_order">
                            <input type="hidden" name="lookup_token" value="<?php echo attr($lookupToken); ?>">
                            <input type="hidden" name="pid" value="<?php echo attr((string)$orderWorkflowPatientId); ?>">
                            <button type="submit" class="btn btn-info"><?php echo xlt('Review scanned procedure order'); ?></button>
                        </form>
                    <?php } elseif (!$canReviewProcedure) { ?>
                        <div class="alert alert-warning"><?php echo xlt('Your account does not have procedure-order permission.'); ?></div>
                    <?php } else { ?>
                        <p><?php echo xlt('No usable test name or code was found. Upload the procedure or laboratory order document.'); ?></p>
                        <form method="post" enctype="multipart/form-data">
                            <input type="hidden" name="csrf_token_form" value="<?php echo attr($csrfToken); ?>">
                            <input type="hidden" name="action" value="scan_order_document">
                            <input type="hidden" name="order_type" value="procedure">
                            <input type="hidden" name="lookup_token" value="<?php echo attr($lookupToken); ?>">
                            <input type="hidden" name="pid" value="<?php echo attr((string)$orderWorkflowPatientId); ?>">
                            <label for="procedure_order_document"><?php echo xlt('Procedure order document image'); ?></label>
                            <input class="form-control" id="procedure_order_document" name="order_document"
                                type="file" accept="image/jpeg,image/png,.csv,.xlsx,text/csv,application/vnd.openxmlformats-officedocument.spreadsheetml.sheet" required>
                            <label class="form-text mt-2">
                                <input type="checkbox" name="confirm_order_patient" value="1" required>
                                <?php echo xlt('I verified that this document belongs to the selected patient.'); ?>
                            </label>
                            <button type="submit" class="btn btn-secondary"><?php echo xlt('Scan procedure document'); ?></button>
                        </form>
                    <?php } ?>
                </div>
            </div>
            <a class="btn btn-link mt-3" href="<?php echo attr('../../../../patient_file/summary/demographics.php?set_pid=' . $orderWorkflowPatientId); ?>">
                <?php echo xlt('Open patient chart'); ?>
            </a>
        </section>
    <?php } ?>

    <?php if ($prescriptionReviewVisible && $prescriptionPatientId !== null) { ?>
        <section>
            <h2><?php echo xlt('Review prescription before adding'); ?></h2>
            <p><?php echo $prescriptionEncounterId > 0
                ? xlt('Verify every medication detail against the source document. The prescription will be linked to the active encounter and attributed to your provider account; it will not be transmitted to a pharmacy.')
                : xlt('Verify every medication detail against the source document. Saving creates an active internal prescription attributed to your provider account; it does not transmit an order to a pharmacy. The combined action also creates an appointment using the date you enter.'); ?></p>
            <?php if ($prescriptionSavedAppointmentPending) { ?>
                <div class="alert alert-warning" role="status">
                    <?php echo xlt('The prescription was saved, but the appointment was not created. The prescription fields below are read-only; retry the combined action to create the appointment without adding a duplicate prescription.'); ?>
                </div>
            <?php } ?>
            <?php $canCreateAppointmentWithPrescription = $prescriptionEncounterId < 1
                && AclMain::aclCheckCore('patients', 'appt', '', ['write', 'wsome']); ?>
            <form method="post">
                <input type="hidden" name="csrf_token_form" value="<?php echo attr($csrfToken); ?>">
                <input type="hidden" name="action" value="create_prescription">
                <input type="hidden" name="lookup_token" value="<?php echo attr($lookupToken); ?>">
                <input type="hidden" name="pid" value="<?php echo attr((string)$prescriptionPatientId); ?>">
                <div class="prescription-fields">
                    <?php foreach ([
                        'medication_name' => ['Medication name', 'text', 150],
                        'strength' => ['Strength', 'text', 25],
                        'dosage' => ['Dose', 'text', 100],
                        'route' => ['Route', 'text', 100],
                        'frequency' => ['Frequency', 'text', 255],
                        'duration' => ['Duration', 'text', 255],
                        'quantity' => ['Quantity', 'text', 31],
                        'refills' => ['Refills', 'number', 2],
                        'prescription_date' => ['Prescription date', 'date', 10],
                        'prescriber' => ['Document prescriber', 'text', 255],
                        'pharmacy' => ['Pharmacy', 'text', 255],
                    ] as $field => [$label, $type, $maxLength]) { ?>
                        <div>
                            <label for="<?php echo attr('prescription_' . $field); ?>"><?php echo xlt($label); ?></label>
                            <input class="form-control" id="<?php echo attr('prescription_' . $field); ?>"
                                name="<?php echo attr('prescription[' . $field . ']'); ?>"
                                type="<?php echo attr($type); ?>" maxlength="<?php echo attr((string)$maxLength); ?>"
                                value="<?php echo attr($prescriptionFields[$field] ?? ''); ?>"
                                <?php echo $field === 'medication_name' ? 'required' : ''; ?>
                                <?php echo $prescriptionSavedAppointmentPending ? 'readonly' : ''; ?>
                                <?php echo $field === 'refills' ? 'min="0" max="99"' : ''; ?>>
                        </div>
                    <?php } ?>
                    <div class="wide-field">
                        <label for="prescription_instructions"><?php echo xlt('Instructions'); ?></label>
                        <textarea class="form-control" id="prescription_instructions"
                            name="prescription[instructions]" rows="3"
                            <?php echo $prescriptionSavedAppointmentPending ? 'readonly' : ''; ?>><?php echo text($prescriptionFields['instructions'] ?? ''); ?></textarea>
                    </div>
                </div>
                <?php if ($canCreateAppointmentWithPrescription) { ?>
                    <div class="mt-3">
                        <label for="combined_appointment_date"><?php echo xlt('Appointment date'); ?></label>
                        <input class="form-control" id="combined_appointment_date" name="appointment_date"
                            type="date" value="<?php echo attr($appointmentDate); ?>" required>
                        <small class="form-text text-muted">
                            <?php echo xlt('Review the date before selecting the combined save action.'); ?>
                        </small>
                    </div>
                <?php } ?>
                <label class="form-text text-muted mt-2">
                    <input type="checkbox" name="confirm_prescription" value="1" required>
                    <?php echo xlt('I verified the selected patient and prescription details; if using the combined action, I also reviewed the appointment date.'); ?>
                </label>
                <div class="mt-2">
                    <?php if ($canCreateAppointmentWithPrescription) { ?>
                        <button type="submit" class="btn btn-danger" name="create_appointment_after_save" value="1">
                            <?php echo $prescriptionSavedAppointmentPending
                                ? xlt('Retry appointment (prescription already saved)')
                                : xlt('Save prescription and create appointment'); ?>
                        </button>
                    <?php } ?>
                    <?php if (!$canCreateAppointmentWithPrescription && !$prescriptionSavedAppointmentPending) { ?>
                        <button type="submit" class="btn btn-secondary" formnovalidate>
                            <?php echo xlt('Save reviewed prescription only'); ?>
                        </button>
                    <?php } ?>
                </div>
            </form>
        </section>
    <?php } ?>

    <?php if ($updateFormVisible && $updatePatientId !== null) { ?>
        <section>
            <h2><?php echo xlt('Review extracted fields to update'); ?></h2>
            <p><?php echo xlt('Only the displayed, non-empty scanned fields will be updated. Clear a field to leave its current chart value unchanged.'); ?></p>
            <form method="post">
                <input type="hidden" name="csrf_token_form" value="<?php echo attr($csrfToken); ?>">
                <input type="hidden" name="action" value="update_patient">
                <input type="hidden" name="lookup_token" value="<?php echo attr($lookupToken); ?>">
                <input type="hidden" name="scan_token" value="<?php echo attr($scanToken); ?>">
                <input type="hidden" name="pid" value="<?php echo attr((string)$updatePatientId); ?>">
                <div class="who-fields">
                    <?php foreach ($whoLayoutFields as $whoField) {
                        $fieldId = (string)$whoField['field_id'];
                        if (!in_array($fieldId, $updateFieldIds, true)) {
                            continue;
                        }
                        $fieldType = (int)$whoField['data_type'];
                        $fieldLabel = (string)($whoField['title'] ?: $whoField['description']);
                        ?>
                        <div class="who-field">
                            <label for="<?php echo attr('form_' . $fieldId); ?>">
                                <?php echo text(xl_layout_label($fieldLabel)); ?>
                            </label>
                            <?php if ($fieldType === 52 && $fieldId === 'name_history') { ?>
                                <input type="text" id="previous_name_value" name="previous_name" class="form-control"
                                    maxlength="255" value="<?php echo attr($whoValues[$fieldId] ?? ''); ?>">
                            <?php } elseif ($fieldId === 'DOB') { ?>
                                <input type="date" id="<?php echo attr('form_' . $fieldId); ?>"
                                    name="<?php echo attr('form_' . $fieldId); ?>" class="form-control"
                                    value="<?php echo attr($whoValues[$fieldId] ?? ''); ?>">
                            <?php } else { ?>
                                <?php generate_form_field($whoField, $whoValues[$fieldId] ?? ''); ?>
                            <?php } ?>
                            <?php if (isset($whoRawValues[$fieldId])) { ?>
                                <small class="form-text text-muted">
                                    <?php echo xlt('Extracted text (not mapped to an active option):'); ?>
                                    <?php echo text($whoRawValues[$fieldId]); ?>
                                </small>
                            <?php } ?>
                        </div>
                    <?php } ?>
                </div>
                <?php if ($scanToken !== '') { ?>
                    <label class="form-text text-muted mt-2">
                        <input type="checkbox" name="remember_corrections" value="1">
                        <?php echo xlt('Remember corrected first and last names for future scans.'); ?>
                    </label>
                <?php } ?>
                <button type="submit" class="btn btn-danger mt-3">
                    <?php echo xlt('Save updates to this patient'); ?>
                </button>
            </form>
            <form method="post" class="mt-2">
                <input type="hidden" name="csrf_token_form" value="<?php echo attr($csrfToken); ?>">
                <input type="hidden" name="action" value="cancel_update">
                <input type="hidden" name="lookup_token" value="<?php echo attr($lookupToken); ?>">
                <input type="hidden" name="scan_token" value="<?php echo attr($scanToken); ?>">
                <input type="hidden" name="pid" value="<?php echo attr((string)$updatePatientId); ?>">
                <button type="submit" class="btn btn-secondary"><?php echo xlt('Cancel'); ?></button>
            </form>
        </section>
    <?php } ?>

    <?php if ($action !== 'create_appointment' && !$procedureFlowVisible && !$orderWorkflowVisible
        && $createdPatientId === null && (($manualSearchCompleted && empty($matches))
        || ($action === 'create_patient' && !$matchAttempted && $errorMessage !== ''))) { ?>
        <section>
            <details<?php echo $action === 'create_patient' && $errorMessage !== '' ? ' open' : ''; ?>>
                <summary><?php echo xlt('No patient found. Would you like to create a new patient?'); ?></summary>
                <h2><?php echo xlt('New patient details — Who'); ?></h2>
                <p><?php echo xlt('Review the extracted values and complete the fields from the demographics Who section before creating a patient.'); ?></p>
            <?php if ($whoLayoutFields === []) { ?>
                <div class="alert alert-danger" role="alert">
                    <?php echo xlt('The demographics Who section is not configured.'); ?>
                </div>
            <?php } else { ?>
                <script>
                    var skipArray = [<?php echo $whoConditionStr; ?>];
                </script>
                <form method="post">
                    <input type="hidden" name="csrf_token_form" value="<?php echo attr($csrfToken); ?>">
                    <input type="hidden" name="action" value="create_patient">
                    <input type="hidden" name="lookup_token" value="<?php echo attr($lookupToken); ?>">
                    <input type="hidden" name="scan_token" value="<?php echo attr($scanToken); ?>">
                    <?php foreach ($whoRawValues as $whoFieldId => $whoValue) { ?>
                        <input type="hidden" name="who_unmapped_values[<?php echo attr($whoFieldId); ?>]" value="<?php echo attr($whoValue); ?>">
                    <?php } ?>
                    <div class="who-fields">
                        <?php foreach ($whoLayoutFields as $whoField) {
                            $fieldId = (string)$whoField['field_id'];
                            $fieldType = (int)$whoField['data_type'];
                            $fieldLabel = (string)($whoField['title'] ?: $whoField['description']);
                            ?>
                            <div class="who-field">
                                <label for="<?php echo attr('form_' . $fieldId); ?>">
                                    <?php echo text(xl_layout_label($fieldLabel)); ?>
                                    <?php if ((int)$whoField['uor'] > 1) { ?><span class="text-danger">*</span><?php } ?>
                                </label>
                                <?php if ($fieldType === 52) { ?>
                                    <input type="text" id="previous_name_value" name="previous_name" class="form-control"
                                        maxlength="255" value="<?php echo attr($whoValues[$fieldId] ?? ''); ?>">
                                <?php } elseif ($fieldId === 'DOB') { ?>
                                    <input type="date" id="<?php echo attr('form_' . $fieldId); ?>"
                                        name="<?php echo attr('form_' . $fieldId); ?>" class="form-control"
                                        value="<?php echo attr($whoValues[$fieldId] ?? ''); ?>">
                                <?php } elseif (in_array($fieldType, [24, 40, 41, 42, 51, 53, 54, 55, 56], true)) { ?>
                                    <p class="form-control-plaintext">
                                        <?php echo xlt('Complete this field from the patient chart after creation.'); ?>
                                    </p>
                                <?php } else { ?>
                                    <?php generate_form_field($whoField, $whoValues[$fieldId] ?? ''); ?>
                                <?php } ?>
                                <?php if (isset($whoRawValues[$fieldId])) { ?>
                                    <small class="form-text text-muted">
                                        <?php echo xlt('Extracted text (not mapped to an active option):'); ?>
                                        <?php echo text($whoRawValues[$fieldId]); ?>
                                    </small>
                                <?php } ?>
                            </div>
                        <?php } ?>
                    </div>
                    <?php if ($scanToken !== '') { ?>
                        <label class="form-text text-muted mt-2">
                            <input type="checkbox" name="remember_corrections" value="1">
                            <?php echo xlt('Remember corrected first and last names for future scans.'); ?>
                        </label>
                    <?php } ?>
                    <?php if (AclMain::aclCheckCore('patients', 'demo', '', ['write', 'addonly'])) { ?>
                        <div class="alert alert-warning mt-3" role="status">
                            <?php echo xlt('The patient record will be created using the values shown above. Confirm only after reviewing them.'); ?>
                        </div>
                        <button type="submit" name="confirm_create" value="yes" class="btn btn-danger">
                            <?php echo xlt('Yes, create new patient'); ?>
                        </button>
                        <button type="submit" name="confirm_create" value="no" class="btn btn-secondary">
                            <?php echo xlt('No, do not create'); ?>
                        </button>
                    <?php } else { ?>
                        <div class="alert alert-warning mt-3" role="status">
                            <?php echo xlt('Your account does not have permission to create a new patient record.'); ?>
                        </div>
                    <?php } ?>
                </form>
            <?php } ?>
            </details>
        </section>
    <?php } ?>

    <script>
        $('.datepicker').datetimepicker({
            <?php $datetimepicker_timepicker = false; ?>
            <?php $datetimepicker_showseconds = false; ?>
            <?php $datetimepicker_formatInput = true; ?>
            <?php $datetimepicker_minDate = false; ?>
            <?php $datetimepicker_maxDate = false; ?>
            <?php require($srcdir . '/js/xl/jquery-datetimepicker-2-5-4.js.php'); ?>
        });
    </script>
</div>
</body>
</html>