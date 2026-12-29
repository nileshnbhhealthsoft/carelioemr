<?php

namespace OpenEMR\Modules\PrescriptionLookup\Prescription;

final class PatientMatcher
{
    public function findCandidates(string $ssn, string $firstName, string $lastName, string $dob): array
    {
        if ($ssn !== '') {
            $result = sqlStatement(
                "SELECT pid, ss, fname, mname, lname, DOB
                   FROM patient_data
                  WHERE REPLACE(REPLACE(REPLACE(ss, '-', ''), ' ', ''), '.', '') = ?
                  ORDER BY pid
                  LIMIT 11",
                [$ssn]
            );
        } else {
            $sql = 'SELECT pid, ss, fname, mname, lname, DOB
                      FROM patient_data
                     WHERE LOWER(TRIM(fname)) = LOWER(?)
                       AND LOWER(TRIM(lname)) = LOWER(?)';
            $parameters = [$firstName, $lastName];
            if ($dob !== '') {
                $sql .= ' AND DOB = ?';
                $parameters[] = $dob;
            }
            $sql .= ' ORDER BY lname, fname, pid LIMIT 11';
            $result = sqlStatement($sql, $parameters);
        }

        $patients = [];
        while ($patient = sqlFetchArray($result)) {
            $patients[] = $patient;
        }

        return $patients;
    }
}