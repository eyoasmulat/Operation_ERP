<?php

namespace App\Services\Finance;

use Illuminate\Http\UploadedFile;
use Illuminate\Validation\ValidationException;
use ZipArchive;

final class SpreadsheetReader
{
    /**
     * Parse a CSV or XLSX uploaded file into an array of associative rows keyed by normalized header names.
     *
     * @return list<array<string, string>>
     */
    public function readUploadedFile(UploadedFile $file): array
    {
        $ext = strtolower($file->getClientOriginalExtension() ?: $file->extension() ?: 'csv');
        $path = $file->getRealPath();

        if ($path === false || ! is_file($path)) {
            throw ValidationException::withMessages([
                'file' => 'Uploaded file could not be read.',
            ]);
        }

        return $this->readPath($path, $ext);
    }

    /**
     * Parse a CSV or XLSX file already on disk. Used by queued jobs that re-read a stored upload.
     *
     * @return list<array<string, string>>
     */
    public function readPath(string $path, string $ext): array
    {
        if (! is_file($path)) {
            throw ValidationException::withMessages([
                'file' => 'The stored import file could not be found.',
            ]);
        }

        $rawRows = strtolower($ext) === 'xlsx'
            ? $this->readXlsx($path)
            : $this->readCsv($path);

        if (count($rawRows) < 2) {
            throw ValidationException::withMessages([
                'file' => 'The uploaded file must contain a header row and at least one data row.',
            ]);
        }

        $headers = array_map(
            static fn ($h): string => strtolower(trim((string) preg_replace('/[^a-zA-Z0-9_]+/', '_', trim((string) $h)), '_')),
            $rawRows[0],
        );

        $rows = [];
        foreach (array_slice($rawRows, 1) as $raw) {
            $nonEmpty = false;
            $assoc = [];
            foreach ($headers as $i => $header) {
                if ($header === '') {
                    continue;
                }
                $val = trim((string) ($raw[$i] ?? ''));
                if ($val !== '') {
                    $nonEmpty = true;
                }
                $assoc[$header] = $val;
            }
            if ($nonEmpty) {
                $rows[] = $assoc;
            }
        }

        if ($rows === []) {
            throw ValidationException::withMessages([
                'file' => 'No non-empty data rows were found in the uploaded file.',
            ]);
        }

        return $rows;
    }

    /**
     * @return list<list<string>>
     */
    private function readCsv(string $path): array
    {
        $handle = fopen($path, 'rb');
        if ($handle === false) {
            return [];
        }

        // Strip UTF-8 BOM if present
        $bom = fread($handle, 3);
        if ($bom !== "\xEF\xBB\xBF") {
            rewind($handle);
        }

        $rows = [];
        while (($data = fgetcsv($handle, 0, ',', '"', '')) !== false) {
            $rows[] = array_map(static fn ($v): string => (string) ($v ?? ''), $data);
        }
        fclose($handle);

        return $rows;
    }

    /**
     * @return list<list<string>>
     */
    private function readXlsx(string $path): array
    {
        $zip = new ZipArchive;
        if ($zip->open($path) !== true) {
            throw ValidationException::withMessages([
                'file' => 'Unable to open XLSX archive. Please upload a valid .xlsx or .csv file.',
            ]);
        }

        $sharedStrings = [];
        $sharedXml = $zip->getFromName('xl/sharedStrings.xml');
        if ($sharedXml !== false) {
            $sx = @simplexml_load_string($sharedXml);
            if ($sx !== false) {
                foreach ($sx->si as $si) {
                    if (isset($si->t)) {
                        $sharedStrings[] = (string) $si->t;
                    } else {
                        $parts = [];
                        foreach ($si->r as $run) {
                            $parts[] = (string) $run->t;
                        }
                        $sharedStrings[] = implode('', $parts);
                    }
                }
            }
        }

        $sheetXml = $zip->getFromName('xl/worksheets/sheet1.xml');
        $zip->close();

        if ($sheetXml === false) {
            throw ValidationException::withMessages([
                'file' => 'Worksheet sheet1 was not found in the XLSX file.',
            ]);
        }

        $sheet = @simplexml_load_string($sheetXml);
        if ($sheet === false || ! isset($sheet->sheetData)) {
            return [];
        }

        $rows = [];
        foreach ($sheet->sheetData->row as $rowNode) {
            $rowCells = [];
            $maxCol = -1;
            foreach ($rowNode->c as $cell) {
                $ref = (string) ($cell['r'] ?? '');
                $colIdx = $this->columnIndexFromCellRef($ref, $maxCol + 1);
                $maxCol = max($maxCol, $colIdx);
                $type = (string) ($cell['t'] ?? '');

                $value = '';
                if ($type === 's') {
                    $ssIdx = (int) ($cell->v ?? 0);
                    $value = $sharedStrings[$ssIdx] ?? '';
                } elseif ($type === 'inlineStr') {
                    $value = (string) ($cell->is->t ?? '');
                } else {
                    $value = (string) ($cell->v ?? '');
                }

                $rowCells[$colIdx] = $value;
            }

            $dense = [];
            for ($i = 0; $i <= $maxCol; $i++) {
                $dense[] = $rowCells[$i] ?? '';
            }
            $rows[] = $dense;
        }

        return $rows;
    }

    private function columnIndexFromCellRef(string $ref, int $fallback): int
    {
        if (! preg_match('/^([A-Z]+)/i', $ref, $m)) {
            return $fallback;
        }

        $letters = strtoupper($m[1]);
        $index = 0;
        for ($i = 0, $len = strlen($letters); $i < $len; $i++) {
            $index = $index * 26 + (ord($letters[$i]) - ord('A') + 1);
        }

        return $index - 1;
    }
}
