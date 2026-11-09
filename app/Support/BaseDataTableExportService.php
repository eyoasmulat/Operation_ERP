<?php

namespace App\Support;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Symfony\Component\HttpFoundation\StreamedResponse;
use ZipArchive;

abstract class BaseDataTableExportService
{
    /**
     * Plain text headers for CSV and Excel.
     *
     * @return list<string>
     */
    abstract public function headers(): array;

    /**
     * Plain text row representation (stripping HTML, badges, avatars, action columns).
     *
     * @return list<string|int|float|null>
     */
    abstract public function row(Model $model): array;

    /**
     * Worksheet name for Excel exports.
     */
    public function sheetTitle(): string
    {
        return 'Data';
    }

    /**
     * Chunk size when querying models for export.
     */
    public function chunkSize(): int
    {
        return 500;
    }

    /**
     * Stream CSV directly with memory-efficient chunking or collection iteration.
     *
     * @param  Builder<Model>|Collection<int, mixed>  $query
     */
    public function streamCsv(Builder|Collection $query, string $filename): StreamedResponse
    {
        return response()->streamDownload(function () use ($query): void {
            $handle = fopen('php://output', 'w');

            // UTF-8 BOM so Excel and spreadsheet applications display UTF-8 characters correctly.
            fwrite($handle, "\xEF\xBB\xBF");

            // Write Header
            fputcsv($handle, $this->headers());

            $this->iterateRows($query, function ($model) use ($handle): void {
                $row = array_map(function ($value) {
                    $str = (string) ($value ?? '');
                    // Prevent spreadsheet formula injection
                    if (isset($str[0]) && in_array($str[0], ['=', '+', '-', '@'], true)) {
                        return "'".$str;
                    }

                    return $str;
                }, $this->row($model));

                fputcsv($handle, $row);
            });

            fclose($handle);
        }, $filename, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="'.$filename.'"',
        ]);
    }

    /**
     * Write CSV to disk file.
     *
     * @param  Builder<Model>|Collection<int, mixed>  $query
     */
    public function writeCsvToFile(Builder|Collection $query, string $destinationPath): void
    {
        $dir = dirname($destinationPath);
        if (! is_dir($dir)) {
            mkdir($dir, 0755, true);
        }

        $handle = fopen($destinationPath, 'w');
        fwrite($handle, "\xEF\xBB\xBF");
        fputcsv($handle, $this->headers());

        $this->iterateRows($query, function ($model) use ($handle): void {
            $row = array_map(function ($value) {
                $str = (string) ($value ?? '');
                if (isset($str[0]) && in_array($str[0], ['=', '+', '-', '@'], true)) {
                    return "'".$str;
                }

                return $str;
            }, $this->row($model));

            fputcsv($handle, $row);
        });

        fclose($handle);
    }

    /**
     * Stream OpenXML Excel (.xlsx) file directly to user without external package dependencies.
     *
     * @param  Builder<Model>|Collection<int, mixed>  $query
     */
    public function streamXlsx(Builder|Collection $query, string $filename): StreamedResponse
    {
        return response()->streamDownload(function () use ($query): void {
            $tempFile = tempnam(sys_get_temp_dir(), 'xlsx_export_');
            $this->writeXlsxToFile($query, $tempFile);

            $stream = fopen($tempFile, 'rb');
            fpassthru($stream);
            fclose($stream);

            @unlink($tempFile);
        }, $filename, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'Content-Disposition' => 'attachment; filename="'.$filename.'"',
        ]);
    }

    /**
     * Generate standard OpenXML (.xlsx) file without third-party libraries.
     *
     * @param  Builder<Model>|Collection<int, mixed>  $query
     */
    public function writeXlsxToFile(Builder|Collection $query, string $destinationPath): void
    {
        $dir = dirname($destinationPath);
        if (! is_dir($dir)) {
            mkdir($dir, 0755, true);
        }

        // Temporary sheet data XML file
        $sheetTemp = tempnam(sys_get_temp_dir(), 'sheet_data_');
        $sheetHandle = fopen($sheetTemp, 'w');

        fwrite($sheetHandle, "<?xml version=\"1.0\" encoding=\"UTF-8\" standalone=\"yes\"?>\n");
        fwrite($sheetHandle, "<worksheet xmlns=\"http://schemas.openxmlformats.org/spreadsheetml/2006/main\">\n");
        fwrite($sheetHandle, "<sheetData>\n");

        $headers = $this->headers();

        // Write Header row (row 1)
        fwrite($sheetHandle, "<row r=\"1\">\n");
        foreach ($headers as $colIndex => $header) {
            $colLetter = $this->columnLetter($colIndex + 1);
            $escaped = htmlspecialchars($header, ENT_XML1, 'UTF-8');
            fwrite($sheetHandle, "<c r=\"{$colLetter}1\" t=\"inlineStr\"><is><t>{$escaped}</t></is></c>\n");
        }
        fwrite($sheetHandle, "</row>\n");

        $rowIndex = 2;
        $this->iterateRows($query, function ($model) use ($sheetHandle, &$rowIndex): void {
            $cells = $this->row($model);
            fwrite($sheetHandle, "<row r=\"{$rowIndex}\">\n");
            foreach ($cells as $colIndex => $value) {
                $colLetter = $this->columnLetter($colIndex + 1);
                if (is_numeric($value) && ! str_starts_with((string) $value, '0')) {
                    fwrite($sheetHandle, "<c r=\"{$colLetter}{$rowIndex}\"><v>{$value}</v></c>\n");
                } else {
                    $escaped = htmlspecialchars((string) ($value ?? ''), ENT_XML1, 'UTF-8');
                    fwrite($sheetHandle, "<c r=\"{$colLetter}{$rowIndex}\" t=\"inlineStr\"><is><t>{$escaped}</t></is></c>\n");
                }
            }
            fwrite($sheetHandle, "</row>\n");
            $rowIndex++;
        });

        fwrite($sheetHandle, "</sheetData>\n");
        fwrite($sheetHandle, "</worksheet>\n");
        fclose($sheetHandle);

        $sheetTitleEscaped = htmlspecialchars($this->sheetTitle(), ENT_XML1, 'UTF-8');

        // Package into ZIP (.xlsx)
        $zip = new ZipArchive;
        if ($zip->open($destinationPath, ZipArchive::CREATE | ZipArchive::OVERWRITE) === true) {
            $zip->addFromString('[Content_Types].xml', "<?xml version=\"1.0\" encoding=\"UTF-8\" standalone=\"yes\"?>\n<Types xmlns=\"http://schemas.openxmlformats.org/package/2006/content-types\"><Default Extension=\"rels\" ContentType=\"application/vnd.openxmlformats-package.relationships+xml\"/><Default Extension=\"xml\" ContentType=\"application/xml\"/><Override PartName=\"/xl/workbook.xml\" ContentType=\"application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml\"/><Override PartName=\"/xl/worksheets/sheet1.xml\" ContentType=\"application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml\"/><Override PartName=\"/xl/styles.xml\" ContentType=\"application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml\"/></Types>");
            $zip->addFromString('_rels/.rels', "<?xml version=\"1.0\" encoding=\"UTF-8\" standalone=\"yes\"?>\n<Relationships xmlns=\"http://schemas.openxmlformats.org/package/2006/relationships\"><Relationship Id=\"rId1\" Type=\"http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument\" Target=\"xl/workbook.xml\"/></Relationships>");
            $zip->addFromString('xl/_rels/workbook.xml.rels', "<?xml version=\"1.0\" encoding=\"UTF-8\" standalone=\"yes\"?>\n<Relationships xmlns=\"http://schemas.openxmlformats.org/package/2006/relationships\"><Relationship Id=\"rId1\" Type=\"http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet\" Target=\"worksheets/sheet1.xml\"/><Relationship Id=\"rId2\" Type=\"http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles\" Target=\"styles.xml\"/></Relationships>");
            $zip->addFromString('xl/workbook.xml', "<?xml version=\"1.0\" encoding=\"UTF-8\" standalone=\"yes\"?>\n<workbook xmlns=\"http://schemas.openxmlformats.org/spreadsheetml/2006/main\" xmlns:r=\"http://schemas.openxmlformats.org/officeDocument/2006/relationships\"><sheets><sheet name=\"{$sheetTitleEscaped}\" sheetId=\"1\" r:id=\"rId1\"/></sheets></workbook>");
            $zip->addFromString('xl/styles.xml', "<?xml version=\"1.0\" encoding=\"UTF-8\" standalone=\"yes\"?>\n<styleSheet xmlns=\"http://schemas.openxmlformats.org/spreadsheetml/2006/main\"><fonts count=\"2\"><font><name val=\"Calibri\"/><sz val=\"11\"/></font><font><b/><name val=\"Calibri\"/><sz val=\"11\"/></font></fonts><fills count=\"1\"><fill><patternFill patternType=\"none\"/></fill></fills><borders count=\"1\"><border><left/><right/><top/><bottom/></border></borders><cellStyleXfs count=\"1\"><xf/></cellStyleXfs><cellXfs count=\"2\"><xf/><xf fontId=\"1\" applyFont=\"1\"/></cellXfs></styleSheet>");
            $zip->addFile($sheetTemp, 'xl/worksheets/sheet1.xml');
            $zip->close();
        }

        @unlink($sheetTemp);
    }

    /**
     * Helper to iterate Builder or Collection uniformly.
     *
     * @param  Builder<Model>|Collection<int, mixed>  $source
     * @param  callable(mixed): void  $callback
     */
    protected function iterateRows(Builder|Collection $source, callable $callback): void
    {
        if ($source instanceof Collection) {
            foreach ($source as $item) {
                $callback($item);
            }
        } else {
            $clone = clone $source;
            $clone->chunk($this->chunkSize(), function ($models) use ($callback): void {
                foreach ($models as $model) {
                    $callback($model);
                }
            });
        }
    }

    /**
     * Converts a 1-based column index to Excel column letters (1 -> A, 27 -> AA).
     */
    protected function columnLetter(int $col): string
    {
        $letter = '';
        while ($col > 0) {
            $mod = ($col - 1) % 26;
            $letter = chr(65 + $mod).$letter;
            $col = (int) (($col - $mod) / 26);
        }

        return $letter;
    }
}
