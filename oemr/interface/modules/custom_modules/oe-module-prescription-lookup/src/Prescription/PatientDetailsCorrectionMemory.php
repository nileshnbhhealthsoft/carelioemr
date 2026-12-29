<?php

namespace OpenEMR\Modules\PrescriptionLookup\Prescription;

use OpenEMR\Common\Crypto\CryptoGen;
use RuntimeException;
use Throwable;

final class PatientDetailsCorrectionMemory
{
    private const TABLE = 'patient_detail_lookup_corrections';
    private const FIELDS = ['first_name', 'last_name'];

    public function protectScanSources(array $fields): array
    {
        $crypto = new CryptoGen();
        $protected = [];
        foreach (self::FIELDS as $field) {
            $value = (string)($fields[$field] ?? '');
            $protected[$field] = $value === '' ? '' : $crypto->encryptStandard($value);
        }

        return $protected;
    }

    public function restoreScanSources(array $protectedFields): array
    {
        $crypto = new CryptoGen();
        $fields = [];
        foreach (self::FIELDS as $field) {
            $value = (string)($protectedFields[$field] ?? '');
            $fields[$field] = $value === '' ? '' : $this->decrypt($crypto, $value);
        }

        return $fields;
    }

    public function apply(array $fields): array
    {
        $applied = [];
        $conflicts = [];
        $crypto = new CryptoGen();

        foreach (self::FIELDS as $field) {
            $source = (string)($fields[$field] ?? '');
            if ($this->normalize($field, $source) === '') {
                continue;
            }

            $corrections = [];
            foreach ($this->getRows($field) as $row) {
                $storedSource = $this->decrypt($crypto, (string)$row['source_value']);
                if ($this->normalize($field, $storedSource) !== $this->normalize($field, $source)) {
                    continue;
                }

                $correction = $this->decrypt($crypto, (string)$row['corrected_value']);
                if ($this->isValidValue($field, $correction)) {
                    $corrections[$this->normalize($field, $correction)] = $correction;
                }
            }

            if (count($corrections) === 1) {
                $fields[$field] = array_values($corrections)[0];
                $applied[] = $field;
            } elseif (count($corrections) > 1) {
                $conflicts[] = $field;
            }
        }

        return ['fields' => $fields, 'applied' => $applied, 'conflicts' => $conflicts];
    }

    public function remember(array $sources, array $corrected): array
    {
        $crypto = new CryptoGen();
        $savedFields = [];

        foreach (self::FIELDS as $field) {
            $source = trim((string)($sources[$field] ?? ''));
            $value = trim((string)($corrected[$field] ?? ''));
            $normalizedSource = $this->normalize($field, $source);
            $normalizedValue = $this->normalize($field, $value);

            if ($normalizedSource === '' || $normalizedValue === ''
                || $normalizedSource === $normalizedValue
                || !$this->isValidValue($field, $source)
                || !$this->isValidValue($field, $value)) {
                continue;
            }

            $matches = [];
            foreach ($this->getRows($field) as $row) {
                $storedSource = $this->decrypt($crypto, (string)$row['source_value']);
                if ($this->normalize($field, $storedSource) === $normalizedSource) {
                    $matches[] = (int)$row['correction_id'];
                }
            }

            $encryptedCorrection = $crypto->encryptStandard($value);
            if ($matches === []) {
                \sqlStatementThrowException(
                    'INSERT INTO ' . self::TABLE . ' (field_name, source_value, corrected_value)
                     VALUES (?, ?, ?)',
                    [$field, $crypto->encryptStandard($source), $encryptedCorrection]
                );
            } else {
                foreach ($matches as $correctionId) {
                    \sqlStatementThrowException(
                        'UPDATE ' . self::TABLE . '
                            SET corrected_value = ?, updated_at = CURRENT_TIMESTAMP
                          WHERE correction_id = ?',
                        [$encryptedCorrection, $correctionId]
                    );
                }
            }
            $savedFields[] = $field;
        }

        return $savedFields;
    }

    private function getRows(string $field): array
    {
        $result = \sqlStatementThrowException(
            'SELECT correction_id, source_value, corrected_value
               FROM ' . self::TABLE . '
              WHERE field_name = ?
              ORDER BY correction_id DESC',
            [$field]
        );
        $rows = [];
        while ($row = \sqlFetchArray($result)) {
            $rows[] = $row;
        }

        return $rows;
    }

    private function decrypt(CryptoGen $crypto, string $value): string
    {
        try {
            $decrypted = $crypto->decryptStandard($value);
        } catch (Throwable $exception) {
            throw new RuntimeException('Could not decrypt saved patient detail correction feedback.', 0, $exception);
        }

        if ($decrypted === false) {
            throw new RuntimeException('Could not decrypt saved patient detail correction feedback.');
        }

        return $decrypted;
    }

    private function normalize(string $field, string $value): string
    {
        $value = trim($value);
        if ($field === 'first_name' || $field === 'last_name') {
            $value = preg_replace('/\s+/u', ' ', $value) ?? $value;
            return mb_strtolower($value);
        }

        return $value;
    }

    private function isValidValue(string $field, string $value): bool
    {
        $normalized = $this->normalize($field, $value);
        if ($field === 'first_name' || $field === 'last_name') {
            return $normalized !== '' && mb_strlen($value) <= 100;
        }

        return false;
    }
}
