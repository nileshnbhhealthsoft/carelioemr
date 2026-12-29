<?php

namespace OpenEMR\Modules\PrescriptionLookup\Prescription;

use DateTimeImmutable;

final class PrescriptionTextParser
{
    public function parse(string $text, bool $useMdySlashDates = false): array
    {
        $normalizedText = str_replace("\r", "\n", $text);
        $normalizedText = preg_replace('/[\x{2010}-\x{2015}\x{2212}]/u', '-', $normalizedText) ?? $normalizedText;
        $fields = [
            'ssn' => '',
            'first_name' => '',
            'last_name' => '',
            'dob' => '',
        ];

        if (preg_match('/\b(?:SSN|Social\s+Security(?:\s+(?:Number|No\\.?))?)\s*[:#-]?\s*((?:\d[\s.-]*){9})\b/i', $normalizedText, $match)) {
            $fields['ssn'] = preg_replace('/\D/', '', $match[1]) ?? '';
        }

        if (preg_match('/\b(?:DOB|Date\s+of\s+Birth|Birth\s+Date|Pate\s+of\s+Binn)\s*[:#-]?\s*([0-9OoIiLlSsBb]{4}[-\/][0-9OoIiLlSsBb]{1,2}[-\/][0-9OoIiLlSsBb]{1,2}|[0-9OoIiLlSsBb]{1,2}[\/-][0-9OoIiLlSsBb]{1,2}[\/-][0-9OoIiLlSsBb]{4})\b/i', $normalizedText, $match)) {
            $fields['dob'] = $this->normalizeDate($match[1], $useMdySlashDates) ?? '';
        }

        $nameLines = preg_split('/\n/', $normalizedText);
        foreach ($nameLines as $lineIndex => $line) {
            if (!preg_match(
                '/^[ \t]*(?:Name[ \t]+of[ \t]+Patient|Patient(?![ \t]+Details\b)(?:[ \t]*Name)?|Pt\.?[ \t]*Name|Name)[ \t]*[:#-]?[ \t]*(.*)$/i',
                $line,
                $match
            )) {
                continue;
            }

            $name = trim($match[1]);
            if ($name === '') {
                for ($nextIndex = $lineIndex + 1; $nextIndex < count($nameLines); $nextIndex++) {
                    $candidate = trim($nameLines[$nextIndex]);
                    if ($candidate === '' || in_array(strtolower($candidate), ['field', 'fields', 'details'], true)) {
                        continue;
                    }
                    if (preg_match('/^(?:DOB|Date\s+of\s+Birth|Birth\s+Date|SSN|Date\s+of\s+Visit|Age|Sex|Gender)\b/i', $candidate)) {
                        break;
                    }
                    $name = $candidate;
                    break;
                }
            }

            $name = preg_replace('/\s+(?:DOB|Date(?:\s+of\s+Birth)?|Birth\s+Date|Pate(?:\s+of\s+Binn)?|SSN|Social\s+Security|Age|Sex|Gender)\b.*$/i', '', $name);
            $name = preg_replace('/\s+Date\s*[:#-].*$/i', '', (string)$name);
            $name = preg_replace('/\s+\d{1,2}[\/-]\d{1,2}[\/-]\d{4}\b.*$/', '', (string)$name);
            $name = preg_replace('/^(?:is\s+)+/i', '', (string)$name);
            $parts = preg_split('/\s+/u', trim((string)$name), -1, PREG_SPLIT_NO_EMPTY);
            if (\is_array($parts) && \count($parts) >= 2) {
                $firstName = trim(array_shift($parts), " \t\n\r\0\x0B,;:.");
                if (preg_match('/^(?:Dr|Mr|Mrs|Ms|Miss)\.?$/i', $firstName)) {
                    $firstName = trim(array_shift($parts) ?? '', " \t\n\r\0\x0B,;:.");
                }
                $fields['first_name'] = $firstName;
                $fields['last_name'] = trim(array_pop($parts), " \t\n\r\0\x0B,;:.");
            }
            break;
        }

        return $fields;
    }

    /**
     * Extracts only explicitly labeled prescription values. OCR output must be
     * reviewed before any prescription is added to a patient chart.
     *
     * @return array<string, string>
     */
    public function extractPrescriptionFields(string $text): array
    {
        $fields = [
            'medication_name' => '',
            'strength' => '',
            'dosage' => '',
            'route' => '',
            'frequency' => '',
            'duration' => '',
            'quantity' => '',
            'refills' => '',
            'prescription_date' => '',
            'prescriber' => '',
            'pharmacy' => '',
            'instructions' => '',
        ];
        $labels = [
            'medication_name' => '(?:medication(?:\s+name)?|drug(?:\s+name)?|Rx(?:\s+name)?)',
            'strength' => '(?:strength|concentration)',
            'dosage' => '(?:dose|dosage|amount)',
            'route' => 'route',
            'frequency' => '(?:frequency|freq)',
            'duration' => 'duration',
            'quantity' => '(?:quantity|qty|dispense(?!\s+at))',
            'refills' => '(?:refills?|repeats?)',
            'prescription_date' => '(?:prescription\s+date|date\s+prescribed|written\s+date)',
            'prescriber' => '(?:prescriber|prescribed\s+by|provider|doctor)',
            'pharmacy' => '(?:pharmacy|dispense\s+at)',
            'instructions' => '(?:dosage\s+instructions?|instructions?|sig|directions)',
        ];

        foreach (preg_split('/\r\n|\r|\n/', $text) ?: [] as $line) {
            foreach ($labels as $field => $labelPattern) {
                if (preg_match('/^\s*' . $labelPattern . '\s*[:#-]\s*(.*?)\s*$/i', $line, $match)) {
                    $value = trim($match[1], " \t\n\r\0\x0B,;");
                    if ($value !== '') {
                        $fields[$field] = mb_substr($value, 0, 255);
                    }
                    break;
                }
            }
        }

        if ($fields['prescription_date'] !== '') {
            $fields['prescription_date'] = $this->normalizeAppointmentDate(
                $fields['prescription_date'],
                true
            ) ?? '';
        }

        return $fields;
    }

    /**
     * Extracts explicitly labeled procedure-order candidates for staff review.
     *
     * @return array<string, string>
     */
    public function extractProcedureOrderFields(string $text): array
    {
        $fields = [
            'procedure_name' => '',
            'procedure_code' => '',
            'diagnosis' => '',
            'ordering_provider' => '',
            'lab_name' => '',
            'order_date' => '',
            'requested_date' => '',
            'collection_date' => '',
            'priority' => '',
            'specimen_type' => '',
            'specimen_site' => '',
            'collection_method' => '',
            'fasting' => '',
            'clinical_history' => '',
            'patient_instructions' => '',
        ];
        $labels = [
            'procedure_name' => '(?:procedure(?:\s+name)?|test(?:\s+name)?|service\s+requested)',
            'procedure_code' => '(?:(?:procedure|test|order)\s+code|CPT(?:\s+code)?|LOINC(?:\s+code)?)',
            'diagnosis' => '(?:diagnosis|indication|reason\s+for\s+order)',
            'ordering_provider' => '(?:ordering\s+provider|ordered\s+by|referring\s+provider)',
            'lab_name' => '(?:lab(?:oratory)?|performing\s+facility|send\s+to)',
            'order_date' => '(?:order\s+date|date\s+ordered|ordered\s+on)',
            'requested_date' => '(?:requested\s+date|scheduled\s+date|service\s+date)',
            'collection_date' => '(?:collection\s+date|date\s+collected)',
            'priority' => '(?:priority|urgency)',
            'specimen_type' => '(?:specimen(?:\s+type)?|sample\s+type)',
            'specimen_site' => '(?:specimen\s+site|collection\s+site|body\s+site)',
            'collection_method' => '(?:collection\s+method|method\s+of\s+collection)',
            'fasting' => '(?:fasting|fasting\s+status)',
            'clinical_history' => '(?:clinical\s+history|clinical\s+indication|relevant\s+history)',
            'patient_instructions' => '(?:patient\s+instructions|instructions\s+for\s+patient)',
        ];

        foreach (preg_split('/\r\n|\r|\n/', $text) ?: [] as $line) {
            foreach ($labels as $field => $labelPattern) {
                if (!preg_match('/^\s*' . $labelPattern . '\s*[:#-]\s*(.*?)\s*$/i', $line, $match)) {
                    continue;
                }

                $value = trim($match[1], " \t\n\r\0\x0B,;");
                if ($value !== '' && $fields[$field] === '') {
                    $fields[$field] = mb_substr($value, 0, 255);
                }
                break;
            }
        }

        foreach (['order_date', 'requested_date', 'collection_date'] as $dateField) {
            if ($fields[$dateField] !== '') {
                $fields[$dateField] = $this->normalizeAppointmentDate($fields[$dateField], true) ?? '';
            }
        }

        return $fields;
    }

    public function extractAppointmentDate(string $text, bool $useMdySlashDates = true): string
    {
        $datePattern = '(?:\d{4}[-\/]\d{1,2}[-\/]\d{1,2}|\d{1,2}[-\/]\d{1,2}[-\/]\d{4}|[A-Za-z]{3,9}\s+\d{1,2},?\s+\d{4})';
        if (!preg_match(
            '/\b(?:(?:appointment|appt|visit)\s*(?:date)?|date\s+of\s+(?:appointment|visit)|scheduled\s+date|date(?!\s+of\s+birth))\s*[:#-]?\s*('
                . $datePattern . ')\b/i',
            $text,
            $match
        )) {
            return '';
        }

        return $this->normalizeAppointmentDate($match[1], $useMdySlashDates) ?? '';
    }

    public function extractAppointmentTime(string $text): string
    {
        if (!preg_match(
            '/\b(?:(?:appointment|appt|visit)\s*time|time\s+of\s+(?:appointment|visit)|time)\s*[:#-]?\s*(\d{1,2}(?::\d{2})?\s*(?:a\.?m\.?|p\.?m\.?)?)\b/i',
            $text,
            $match
        )) {
            return '';
        }

        $value = strtoupper(str_replace('.', '', trim($match[1])));
        if (preg_match('/^(\d{1,2})(?::(\d{2}))?\s*(AM|PM)$/', $value, $timeParts)) {
            $hour = (int)$timeParts[1];
            $minute = (int)($timeParts[2] ?? '0');
            if ($hour < 1 || $hour > 12 || $minute > 59) {
                return '';
            }
            if ($timeParts[3] === 'PM' && $hour < 12) {
                $hour += 12;
            } elseif ($timeParts[3] === 'AM' && $hour === 12) {
                $hour = 0;
            }

            return sprintf('%02d:%02d', $hour, $minute);
        }
        if (preg_match('/^(\d{1,2}):(\d{2})$/', $value, $timeParts)) {
            $hour = (int)$timeParts[1];
            $minute = (int)$timeParts[2];
            if ($hour <= 23 && $minute <= 59) {
                return sprintf('%02d:%02d', $hour, $minute);
            }
        }

        return '';
    }

    private function normalizeAppointmentDate(string $value, bool $useMdySlashDates): ?string
    {
        $value = trim($value);
        $formats = [];
        if (preg_match('/^\d{4}[-\/]\d{1,2}[-\/]\d{1,2}$/', $value)) {
            $formats = ['!Y-n-j', '!Y/n/j'];
        } elseif (preg_match('/^\d{1,2}[-\/]\d{1,2}[-\/]\d{4}$/', $value)) {
            $separator = str_contains($value, '-') ? '-' : '/';
            $formats = $useMdySlashDates
                ? ['!n' . $separator . 'j' . $separator . 'Y', '!j' . $separator . 'n' . $separator . 'Y']
                : ['!j' . $separator . 'n' . $separator . 'Y', '!n' . $separator . 'j' . $separator . 'Y'];
        } else {
            $formats = ['!M j, Y', '!M j Y', '!F j, Y', '!F j Y'];
        }

        foreach ($formats as $format) {
            $date = DateTimeImmutable::createFromFormat($format, $value);
            $errors = DateTimeImmutable::getLastErrors();
            if ($date !== false
                && ($errors === false || ($errors['warning_count'] === 0 && $errors['error_count'] === 0))) {
                return $date->format('Y-m-d');
            }
        }

        return null;
    }

    private function normalizeDate(string $value, bool $useMdySlashDates): ?string
    {
        $value = strtr($value, [
            'O' => '0', 'o' => '0',
            'I' => '1', 'i' => '1', 'L' => '1', 'l' => '1',
            'S' => '5', 's' => '5',
            'B' => '8', 'b' => '8',
        ]);
        if (preg_match('/^\d{4}-\d{1,2}-\d{1,2}$/', $value)) {
            $format = '!Y-n-j';
        } else {
            $value = str_replace('-', '/', $value);
            $format = $useMdySlashDates ? '!n/j/Y' : '!j/n/Y';
        }

        $date = DateTimeImmutable::createFromFormat($format, $value);
        $errors = DateTimeImmutable::getLastErrors();
        if ($date === false) {
            return null;
        }
        if ($errors !== false && ($errors['warning_count'] > 0 || $errors['error_count'] > 0)) {
            return null;
        }

        $today = new DateTimeImmutable('today');
        if ($date > $today) {
            return null;
        }

        return $date->format('Y-m-d');
    }
}