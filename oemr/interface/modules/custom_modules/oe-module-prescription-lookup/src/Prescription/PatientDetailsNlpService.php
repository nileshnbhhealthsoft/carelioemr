<?php

namespace OpenEMR\Modules\PrescriptionLookup\Prescription;

use RuntimeException;
use Throwable;

final class PatientDetailsNlpService
{
    public function extract(string $text): array
    {
        if (!function_exists('proc_open')) {
            throw new RuntimeException('Patient detail NLP is unavailable because PHP proc_open is disabled.');
        }

        $python = OcrService::resolvePython();
        $script = dirname(__DIR__, 2) . DIRECTORY_SEPARATOR . 'nlp'
            . DIRECTORY_SEPARATOR . 'extract_patient_details.py';
        $pipes = [];
        $process = @proc_open(
            [$python, $script],
            [
                0 => ['pipe', 'r'],
                1 => ['pipe', 'w'],
                2 => ['pipe', 'w'],
            ],
            $pipes
        );
        if (!is_resource($process)) {
            throw new RuntimeException('Could not start the local patient detail NLP service.');
        }

        try {
            $payload = json_encode(['text' => mb_substr($text, 0, 50000)], JSON_THROW_ON_ERROR);
            $offset = 0;
            while ($offset < strlen($payload)) {
                $written = fwrite($pipes[0], substr($payload, $offset));
                if ($written === false || $written === 0) {
                    throw new RuntimeException('Could not send OCR text to the local NLP process.');
                }
                $offset += $written;
            }
        } catch (Throwable $exception) {
            fclose($pipes[0]);
            fclose($pipes[1]);
            fclose($pipes[2]);
            proc_terminate($process);
            proc_close($process);
            throw new RuntimeException('Could not prepare the local NLP request.', 0, $exception);
        }

        fclose($pipes[0]);
        $responseBody = stream_get_contents($pipes[1]);
        $errorOutput = stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);
        $exitCode = proc_close($process);

        if ($exitCode !== 0 || !is_string($responseBody)) {
            $detail = is_string($errorOutput) ? trim($errorOutput) : '';
            throw new RuntimeException(
                'The local patient detail NLP process failed.'
                . ($detail !== '' ? ' ' . mb_substr($detail, 0, 500) : '')
            );
        }

        try {
            $result = json_decode($responseBody, true, 512, JSON_THROW_ON_ERROR);
        } catch (Throwable $exception) {
            throw new RuntimeException('The local patient detail NLP process returned invalid output.', 0, $exception);
        }

        $fields = $result['fields'] ?? null;
        $status = $result['status'] ?? null;
        if (!is_array($fields) || !is_array($status)) {
            throw new RuntimeException('The local patient detail NLP response is missing required fields.');
        }

        foreach (['ssn', 'first_name', 'last_name', 'dob'] as $field) {
            if (!isset($fields[$field]) || !is_string($fields[$field])) {
                throw new RuntimeException('The local patient detail NLP response contains an invalid field.');
            }
        }

        $demographicFields = [
            'title',
            'middle_name',
            'suffix',
            'preferred_name',
            'birth_sex',
            'gender_identity',
            'sex_identified',
            'sexual_orientation',
            'pronoun',
            'pubpid',
            'drivers_license',
            'status',
            'genericname1',
            'genericval1',
            'billing_note',
            'previous_names',
        ];
        foreach ($demographicFields as $field) {
            $value = $fields[$field] ?? '';
            if (!is_string($value)) {
                throw new RuntimeException('The local patient detail NLP response contains an invalid field.');
            }
            $fields[$field] = mb_substr(trim($value), 0, 255);
        }

        $fields['ssn'] = preg_replace('/\D/', '', $fields['ssn']) ?? '';
        if (!$this->isValidSsn($fields['ssn'])) {
            $fields['ssn'] = '';
        }
        $fields['first_name'] = mb_substr(trim($fields['first_name']), 0, 100);
        $fields['last_name'] = mb_substr(trim($fields['last_name']), 0, 100);
        if ($fields['dob'] !== '') {
            if (!preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $fields['dob'], $dateParts)
                || !checkdate((int)$dateParts[2], (int)$dateParts[3], (int)$dateParts[1])
                || $fields['dob'] > date('Y-m-d')) {
                $fields['dob'] = '';
            }
        }

        return [
            'fields' => $fields,
            'status' => $status,
            'warnings' => is_array($result['warnings'] ?? null) ? $result['warnings'] : [],
        ];
    }

    private function isValidSsn(string $ssn): bool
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
}
