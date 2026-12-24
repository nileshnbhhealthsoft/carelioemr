<?php

namespace OpenEMR\Modules\RadiologyRequisition;

/**
 * Starting values for a new requisition, read from the chart. It only reads.
 * Every value lands in an editable box, so a wrong guess costs a keystroke, not a wrong order.
 * Column names are the OpenEMR 8.0 ones; docs/VERIFY.md lists them for checking on each install.
 */
class Chart
{
    public static function defaults(int $pid, int $userId, ?int $encounter): array
    {
        $pt = Db::one("SELECT * FROM patient_data WHERE pid = ?", [$pid]) ?? [];
        $user = Db::one("SELECT fname, lname, npi, phonew1 FROM users WHERE id = ?", [$userId]) ?? [];
        $encounter = $encounter && self::encounterBelongs($pid, $encounter) ? $encounter : null;

        $dob = (string)($pt['DOB'] ?? '');
        $sex = (string)($pt['sex'] ?? '');

        return [
            'encounter' => $encounter,
            'patient_name' => trim(($pt['fname'] ?? '') . ' ' . ($pt['lname'] ?? '')),
            'mrn' => (string)($pt['pubpid'] ?? ''),
            'dob' => ($dob !== '' && !str_starts_with($dob, '0000')) ? substr($dob, 0, 10) : '',
            'sex' => $sex === '' ? '' : (in_array($sex, Catalog::SEX, true) ? $sex : 'Unknown'),
            'encounter_ref' => $encounter ? (string)$encounter : '',
            'order_datetime' => date('Y-m-d\TH:i'),
            'facility' => self::facility($userId, $encounter),
            'contact' => (string)(($pt['phone_cell'] ?? '') ?: ($pt['phone_home'] ?? '') ?: ($pt['phone_contact'] ?? '')),
            'allergies' => self::allergies($pid),
            'diagnosis' => self::workingDiagnosis($pid),
            'priority' => 'Routine',
            'setting' => 'Outpatient',
            'clinician' => trim(($user['fname'] ?? '') . ' ' . ($user['lname'] ?? '')),
            'provider_id' => (string)($user['npi'] ?? ''),
            'provider_contact' => (string)($user['phonew1'] ?? ''),
        ];
    }
    
    public static function encounterBelongs(int $pid, int $encounter): bool
    {
        return Db::one("SELECT 1 AS ok FROM form_encounter WHERE pid = ? AND encounter = ?", [$pid, $encounter]) !== null;
    }

    public static function userName(int $userId): string
    {
        $u = Db::one("SELECT fname, lname FROM users WHERE id = ?", [$userId]) ?? [];
        return trim(($u['fname'] ?? '') . ' ' . ($u['lname'] ?? ''));
    }

    /** The encounter's facility, else the user's default facility, else the first facility on file. */
    private static function facility(int $userId, ?int $encounter): string
    {
        if ($encounter) {
            $r = Db::one(
                "SELECT f.name FROM form_encounter fe JOIN facility f ON f.id = fe.facility_id WHERE fe.encounter = ? LIMIT 1",
                [$encounter]
            );
            if ($r && ($r['name'] ?? '') !== '') {
                return (string)$r['name'];
            }
        }
        $r = Db::one("SELECT f.name FROM users u JOIN facility f ON f.id = u.facility_id WHERE u.id = ?", [$userId])
            ?? Db::one("SELECT name FROM facility ORDER BY id LIMIT 1");
        return (string)($r['name'] ?? '');
    }

    /** Active allergies from the issue list, comma-separated; blank when none are recorded. */
    private static function allergies(int $pid): string
    {
        $rows = Db::all(
            "SELECT title FROM lists WHERE pid = ? AND type = 'allergy' AND (enddate IS NULL OR enddate = '' OR enddate > NOW()) ORDER BY title LIMIT 20",
            [$pid]
        );
        return mb_substr(implode(', ', array_filter(array_column($rows, 'title'))), 0, 255);
    }

    /** First active medical problem / ICD-10 diagnosis from the chart, if any. */
    private static function workingDiagnosis(int $pid): string
    {
        $row = Db::one(
            "SELECT title, diagnosis FROM lists WHERE pid = ? AND type = 'medical_problem' AND (enddate IS NULL OR enddate = '' OR enddate > NOW()) ORDER BY begdate DESC, id DESC LIMIT 1",
            [$pid]
        );
        if (!$row) {
            return '';
        }
        $title = trim((string)($row['title'] ?? ''));
        $dx = trim((string)($row['diagnosis'] ?? ''));
        if ($dx !== '' && $title !== '' && stripos($title, $dx) === false) {
            return mb_substr("{$dx} - {$title}", 0, 255);
        }
        return mb_substr($title ?: $dx, 0, 255);
    }

    /** Search ICD-10 codes from OpenEMR's icd10_dx_order_code, codes, and patient's active problems. */
    public static function searchIcd10(string $query, int $pid = 0): array
    {
        $q = trim($query);
        $like = '%' . $q . '%';
        $results = [];

        if ($pid > 0) {
            try {
                $probs = Db::all(
                    "SELECT title, diagnosis FROM lists WHERE pid = ? AND type = 'medical_problem' AND (enddate IS NULL OR enddate = '' OR enddate > NOW()) AND (? = '' OR title LIKE ? OR diagnosis LIKE ?) ORDER BY id DESC LIMIT 10",
                    [$pid, $q, $like, $like]
                );
                foreach ($probs as $p) {
                    $label = trim(($p['diagnosis'] ? $p['diagnosis'] . ' - ' : '') . ($p['title'] ?? ''));
                    if ($label !== '') {
                        $results[$label] = $label;
                    }
                }
            } catch (\Throwable $e) {
            }
        }

        if ($q !== '') {
            try {
                $icdRows = Db::all(
                    "SELECT formatted_dx_code, dx_code, short_desc FROM icd10_dx_order_code WHERE active = 1 AND (dx_code LIKE ? OR formatted_dx_code LIKE ? OR short_desc LIKE ?) ORDER BY dx_code LIMIT 20",
                    [$like, $like, $like]
                );
                foreach ($icdRows as $r) {
                    $code = trim((string)($r['formatted_dx_code'] ?: $r['dx_code']));
                    $label = $code . ' - ' . trim((string)($r['short_desc'] ?? ''));
                    $results[$label] = $label;
                }
            } catch (\Throwable $e) {
            }

            try {
                $codeRows = Db::all(
                    "SELECT c.code, c.code_text FROM codes c JOIN code_types ct ON c.code_type = ct.ct_id WHERE c.active = 1 AND ct.ct_key = 'ICD10' AND (c.code LIKE ? OR c.code_text LIKE ?) ORDER BY c.code LIMIT 20",
                    [$like, $like]
                );
                foreach ($codeRows as $r) {
                    $label = trim((string)$r['code']) . ' - ' . trim((string)($r['code_text'] ?? ''));
                    $results[$label] = $label;
                }
            } catch (\Throwable $e) {
            }
        }

        if (empty($results)) {
            $common = [
                'J18.9 - Pneumonia, unspecified organism',
                'R07.9 - Chest pain, unspecified',
                'R10.9 - Unspecified abdominal pain',
                'R51.9 - Headache, unspecified',
                'M54.5 - Low back pain',
                'N20.0 - Calculus of kidney',
                'K80.20 - Calculus of gallbladder without cholecystitis',
                'I63.9 - Cerebral infarction, unspecified',
                'S72.009A - Fracture of unspecified part of neck of femur',
                'R06.02 - Shortness of breath',
            ];
            foreach ($common as $c) {
                if ($q === '' || stripos($c, $q) !== false) {
                    $results[$c] = $c;
                }
            }
        }

        return array_values(array_slice($results, 0, 20));
    }
}
