<?php

namespace OpenEMR\Modules\PrescriptionLookup\Prescription;

use RuntimeException;

final class OcrService
{
    private string $python;

    public static function resolvePython(): string
    {
        $configured = getenv('OPENEMR_NLP_PYTHON');
        if ($configured !== false && $configured !== '') {
            return $configured;
        }
        $py314 = 'C:\\Users\\HP\\AppData\\Local\\Python\\pythoncore-3.14-64\\python.exe';
        if (DIRECTORY_SEPARATOR === '\\' && is_file($py314)) {
            return $py314;
        }
        return 'python';
    }

    public function __construct(?string $python = null)
    {
        $this->python = $python ?? self::resolvePython();
    }

    public function extract(string $imagePath): array
    {
        if (!function_exists('proc_open')) {
            throw new RuntimeException('Local OCR is unavailable because PHP proc_open is disabled.');
        }

        $script = dirname(__DIR__, 2) . DIRECTORY_SEPARATOR . 'nlp'
            . DIRECTORY_SEPARATOR . 'ocr_pipeline.py';
        $pipes = [];
        $process = @proc_open(
            [$this->python, $script, $imagePath],
            [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
            $pipes
        );
        if (!\is_resource($process)) {
            throw new RuntimeException('Could not start the local OCR engine.');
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
                'The local OCR engine could not read this image.'
                . ($detail !== '' ? ' ' . mb_substr($detail, 0, 500) : '')
            );
        }

        try {
            $result = json_decode($responseBody, true, 512, JSON_THROW_ON_ERROR);
        } catch (\Throwable $exception) {
            $diagnostic = sprintf(
                'JSON error: %s; output bytes: %d; starts with JSON object: %s; UTF-8 BOM: %s.',
                $exception->getMessage(),
                strlen($responseBody),
                str_starts_with(ltrim($responseBody), '{') ? 'yes' : 'no',
                str_starts_with($responseBody, "\xEF\xBB\xBF") ? 'yes' : 'no'
            );
            throw new RuntimeException('The local OCR engine returned invalid output. ' . $diagnostic, 0, $exception);
        }

        if (!is_array($result) || !is_string($result['text'] ?? null)
            || trim($result['text']) === ''
            || !is_numeric($result['confidence'] ?? null)
            || !is_string($result['method'] ?? null)
            || !is_int($result['variants_tested'] ?? null)
            || !is_int($result['variants_failed'] ?? null)) {
            throw new RuntimeException('The local OCR engine returned incomplete output.');
        }

        return [
            'text' => mb_substr($result['text'], 0, 50000),
            'confidence' => max(0, min(100, (float)$result['confidence'])),
            'method' => mb_substr($result['method'], 0, 100),
            'variants_tested' => max(1, $result['variants_tested']),
            'variants_failed' => max(0, $result['variants_failed']),
        ];
    }

    /**
     * Validate and extract text from an uploaded image (JPEG/PNG) or spreadsheet (CSV/XLSX).
     */
    public function extractUploadedDocument(array $upload): array
    {
        $tmpName = $upload['tmp_name'] ?? '';
        if (!is_string($tmpName) || $tmpName === '' || !is_uploaded_file($tmpName)) {
            throw new RuntimeException('The uploaded file could not be validated.');
        }
        $size = (int)($upload['size'] ?? 0);
        if ($size < 1 || $size > 8 * 1024 * 1024) {
            throw new RuntimeException('The file must be smaller than 8 MB.');
        }

        $ext = strtolower(pathinfo((string)($upload['name'] ?? ''), PATHINFO_EXTENSION));
        $mimeType = (new \finfo(FILEINFO_MIME_TYPE))->file($tmpName) ?: '';

        if ($ext === 'csv' || in_array($mimeType, ['text/csv', 'application/csv'], true)) {
            return $this->extractSpreadsheet($tmpName, 'csv');
        }
        if ($ext === 'xlsx' || $mimeType === 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet') {
            return $this->extractSpreadsheet($tmpName, 'xlsx');
        }
        if ($ext === 'xls' || $mimeType === 'application/vnd.ms-excel') {
            // Some CSVs or XLSX files get labeled application/vnd.ms-excel by browsers
            $head = @file_get_contents($tmpName, false, null, 0, 4);
            if ($head !== false && str_starts_with($head, "PK\x03\x04")) {
                return $this->extractSpreadsheet($tmpName, 'xlsx');
            }
            if ($ext === 'csv') {
                return $this->extractSpreadsheet($tmpName, 'csv');
            }
            throw new RuntimeException('Legacy binary .xls files are not supported. Please save as .xlsx or .csv.');
        }

        $imageInfo = @getimagesize($tmpName);
        $allowedTypes = ['image/jpeg', 'image/png'];
        $width = is_array($imageInfo) ? (int)$imageInfo[0] : 0;
        $height = is_array($imageInfo) ? (int)$imageInfo[1] : 0;
        if (!in_array($mimeType, $allowedTypes, true) || !is_array($imageInfo)
            || !in_array($imageInfo['mime'] ?? '', $allowedTypes, true)
            || $width < 1 || $height < 1 || $width > 8000 || $height > 8000
            || $width * $height > 40000000) {
            throw new RuntimeException('Upload a valid JPEG/PNG image (under 8000x8000 px), CSV, or XLSX file.');
        }

        return $this->extract($tmpName);
    }

    public function extractSpreadsheet(string $filePath, string $type): array
    {
        $rows = $type === 'xlsx' ? $this->readXlsxRows($filePath) : $this->readCsvRows($filePath);
        $text = $this->rowsToLabeledText($rows);
        if (trim($text) === '') {
            throw new RuntimeException('The uploaded spreadsheet contains no readable text.');
        }

        return [
            'text' => mb_substr($text, 0, 50000),
            'confidence' => 100.0,
            'method' => $type . '_parser',
            'variants_tested' => 1,
            'variants_failed' => 0,
        ];
    }

    private function readCsvRows(string $filePath): array
    {
        $fh = @fopen($filePath, 'rb');
        if ($fh === false) {
            throw new RuntimeException('Could not open the uploaded CSV file.');
        }
        $rows = [];
        while (($row = fgetcsv($fh, 0, ',', '"', '\\')) !== false) {
            if (empty($rows) && isset($row[0])) {
                $row[0] = preg_replace('/^\xEF\xBB\xBF/', '', (string)$row[0]);
            }
            if (array_filter($row, static fn ($v): bool => trim((string)$v) !== '') !== []) {
                $rows[] = array_map(static fn ($v): string => trim((string)$v), $row);
            }
            if (count($rows) >= 200) {
                break;
            }
        }
        fclose($fh);
        return $rows;
    }

    private function readXlsxRows(string $filePath): array
    {
        if (!class_exists(\ZipArchive::class)) {
            return $this->readXlsxRowsViaPython($filePath);
        }
        $zip = new \ZipArchive();
        if ($zip->open($filePath) !== true) {
            throw new RuntimeException('Could not open the uploaded .xlsx file.');
        }

        $sharedStrings = [];
        $ssXml = $zip->getFromName('xl/sharedStrings.xml');
        if (is_string($ssXml)) {
            $ss = @simplexml_load_string($ssXml);
            if ($ss !== false) {
                foreach ($ss->si as $si) {
                    $txt = '';
                    if (isset($si->t)) {
                        $txt = (string)$si->t;
                    } elseif (isset($si->r)) {
                        foreach ($si->r as $run) {
                            $txt .= (string)$run->t;
                        }
                    }
                    $sharedStrings[] = trim($txt);
                }
            }
        }

        $sheetXml = $zip->getFromName('xl/worksheets/sheet1.xml');
        $zip->close();
        if (!is_string($sheetXml)) {
            throw new RuntimeException('Could not find Sheet1 in the uploaded .xlsx file.');
        }
        $xml = @simplexml_load_string($sheetXml);
        if ($xml === false || !isset($xml->sheetData->row)) {
            throw new RuntimeException('Could not parse worksheet data in the uploaded .xlsx file.');
        }

        $rows = [];
        foreach ($xml->sheetData->row as $rowNode) {
            $rowVals = [];
            foreach ($rowNode->c as $cell) {
                $ref = (string)($cell['r'] ?? '');
                $colLetters = preg_replace('/[^A-Z]/i', '', $ref);
                $colIdx = $this->colLettersToIndex($colLetters);
                $type = (string)($cell['t'] ?? '');
                $val = '';
                if ($type === 's') {
                    $idx = (int)$cell->v;
                    $val = $sharedStrings[$idx] ?? '';
                } elseif ($type === 'inlineStr') {
                    $val = (string)($cell->is->t ?? '');
                } else {
                    $val = (string)($cell->v ?? '');
                }
                $rowVals[$colIdx] = trim($val);
            }
            if (!empty($rowVals)) {
                $maxCol = max(array_keys($rowVals));
                $dense = [];
                for ($i = 0; $i <= $maxCol; $i++) {
                    $dense[] = $rowVals[$i] ?? '';
                }
                if (array_filter($dense, static fn ($v): bool => $v !== '') !== []) {
                    $rows[] = $dense;
                }
            }
            if (count($rows) >= 200) {
                break;
            }
        }
        return $rows;
    }

    private function readXlsxRowsViaPython(string $filePath): array
    {
        if (!function_exists('proc_open')) {
            throw new RuntimeException('Cannot read .xlsx because both PHP ZipArchive and proc_open are disabled.');
        }
        $pyCode = <<<'PY'
import json, re, sys, xml.etree.ElementTree as ET, zipfile
path = sys.argv[1]
with zipfile.ZipFile(path, 'r') as z:
    shared = []
    if 'xl/sharedStrings.xml' in z.namelist():
        root = ET.fromstring(z.read('xl/sharedStrings.xml'))
        for si in root:
            shared.append(''.join(t.text or '' for t in si.iter() if t.tag.endswith('}t') or t.tag == 't').strip())
    sheet_name = 'xl/worksheets/sheet1.xml' if 'xl/worksheets/sheet1.xml' in z.namelist() else next((n for n in sorted(z.namelist()) if n.startswith('xl/worksheets/sheet') and n.endswith('.xml')), None)
    if not sheet_name:
        raise RuntimeError('No worksheet found in .xlsx file')
    sroot = ET.fromstring(z.read(sheet_name))
    rows = []
    for r in sroot.iter():
        if not (r.tag.endswith('}row') or r.tag == 'row'):
            continue
        vals = {}
        for c in r:
            if not (c.tag.endswith('}c') or c.tag == 'c'):
                continue
            ref = re.sub(r'[^A-Z]', '', (c.attrib.get('r') or '').upper())
            idx = 0
            for ch in ref:
                idx = idx * 26 + (ord(ch) - 64)
            idx = max(0, idx - 1)
            ctype = c.attrib.get('t', '')
            v = ''
            if ctype == 's':
                vnode = next((x for x in c if x.tag.endswith('}v') or x.tag == 'v'), None)
                if vnode is not None and vnode.text is not None:
                    si = int(vnode.text)
                    v = shared[si] if 0 <= si < len(shared) else ''
            elif ctype == 'inlineStr':
                v = ''.join(x.text or '' for x in c.iter() if x.tag.endswith('}t') or x.tag == 't')
            else:
                vnode = next((x for x in c if x.tag.endswith('}v') or x.tag == 'v'), None)
                v = (vnode.text or '') if vnode is not None else ''
            vals[idx] = v.strip()
        if vals:
            mx = max(vals.keys())
            dense = [vals.get(i, '') for i in range(mx + 1)]
            if any(x != '' for x in dense):
                rows.append(dense)
        if len(rows) >= 200:
            break
    print(json.dumps(rows))
PY;
        $pipes = [];
        $process = @proc_open(
            [self::resolvePython(), '-c', $pyCode, $filePath],
            [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
            $pipes
        );
        if (!\is_resource($process)) {
            throw new RuntimeException('Could not start Python to read the .xlsx file.');
        }
        fclose($pipes[0]);
        $out = stream_get_contents($pipes[1]);
        $err = stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);
        $code = proc_close($process);
        if ($code !== 0 || !is_string($out) || trim($out) === '') {
            throw new RuntimeException('Could not read .xlsx file: ' . trim((string)$err));
        }
        $rows = json_decode($out, true);
        if (!is_array($rows)) {
            throw new RuntimeException('Invalid .xlsx parser output.');
        }
        return $rows;
    }

    private function colLettersToIndex(string $letters): int
    {
        $letters = strtoupper($letters);
        $index = 0;
        $len = strlen($letters);
        for ($i = 0; $i < $len; $i++) {
            $index = $index * 26 + (ord($letters[$i]) - ord('A') + 1);
        }
        return max(0, $index - 1);
    }

    private function rowsToLabeledText(array $rows): string
    {
        if (empty($rows)) {
            return '';
        }
        $lines = [];
        $first = $rows[0];

        // 3-column Section, Field, Value layout (e.g. "Patient Details, First Name, Anjali")
        if (count($rows) > 1 && count($first) === 3) {
            $h0 = strtolower(trim((string)$first[0]));
            $h1 = strtolower(trim((string)$first[1]));
            $h2 = strtolower(trim((string)$first[2]));
            $isSectionFieldVal = in_array($h0, ['section', 'category', 'group', 'type'], true)
                && in_array($h1, ['field', 'label', 'key', 'name', 'attribute'], true)
                && in_array($h2, ['value', 'data', 'val'], true);

            if ($isSectionFieldVal) {
                $lastSection = null;
                for ($rIdx = 1; $rIdx < count($rows); $rIdx++) {
                    $sec = trim((string)($rows[$rIdx][0] ?? ''));
                    $k = trim((string)($rows[$rIdx][1] ?? ''));
                    $v = trim((string)($rows[$rIdx][2] ?? ''));
                    if ($sec !== '' && $sec !== $lastSection) {
                        if (!empty($lines)) {
                            $lines[] = '';
                        }
                        $lines[] = $sec;
                        $lastSection = $sec;
                    }
                    if ($k !== '' && $v !== '') {
                        $lines[] = $k . ': ' . $v;
                    }
                }
                return implode("\n", $lines);
            }
        }

        // 2-column Field, Value header or key-value layout (e.g. "Field, Value" or "Patient Name, John Doe")
        if (count($rows) > 1 && count($first) === 2) {
            $h0 = strtolower(trim((string)$first[0]));
            $h1 = strtolower(trim((string)$first[1]));
            $hasKeyValHeader = in_array($h0, ['field', 'label', 'key', 'name', 'attribute'], true)
                && in_array($h1, ['value', 'data', 'val'], true);
            $isTwoColKeyValue = $hasKeyValHeader
                || !preg_match('/^(patient|name|first|last|dob|ssn|medication|drug|rx|procedure)/i', (string)$first[1]);

            if ($isTwoColKeyValue) {
                $start = $hasKeyValHeader ? 1 : 0;
                for ($rIdx = $start; $rIdx < count($rows); $rIdx++) {
                    $k = trim((string)($rows[$rIdx][0] ?? ''));
                    $v = trim((string)($rows[$rIdx][1] ?? ''));
                    if ($k !== '' && $v !== '') {
                        $lines[] = $k . ': ' . $v;
                    }
                }
                return implode("\n", $lines);
            }
        }

        // Standard tabular layout: row 0 = headers, row 1..N = patient/order rows
        if (count($rows) >= 2) {
            $headers = $first;
            for ($rIdx = 1; $rIdx < count($rows); $rIdx++) {
                $row = $rows[$rIdx];
                foreach ($headers as $cIdx => $header) {
                    $h = trim((string)$header);
                    $v = trim((string)($row[$cIdx] ?? ''));
                    if ($h !== '' && $v !== '') {
                        $lines[] = $h . ': ' . $v;
                    }
                }
                if ($rIdx < count($rows) - 1) {
                    $lines[] = '';
                }
            }
            return implode("\n", $lines);
        }

        // Single row fallback
        return implode("\n", array_filter($first, static fn ($v): bool => trim((string)$v) !== ''));
    }
}