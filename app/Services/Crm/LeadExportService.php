<?php

namespace App\Services\Crm;

use App\Models\Lead;
use Illuminate\Database\Eloquent\Builder;
use Symfony\Component\HttpFoundation\StreamedResponse;
use ZipArchive;

class LeadExportService
{
    /**
     * @var list<string>
     */
    public const HEADERS = [
        'Lead Number',
        'Name',
        'Company',
        'Email',
        'Phone',
        'Source',
        'Owner',
        'Assignee',
        'Status',
        'Score',
        'Score Badge',
        'Created At',
    ];

    /**
     * Plain text row representation (stripping HTML, badges, avatars, action columns).
     *
     * @return list<string|int>
     */
    public function row(Lead $lead): array
    {
        return [
            $lead->number,
            $lead->fullName(),
            $lead->company_name ?: '',
            $lead->email ?: '',
            $lead->phone ?: '',
            $lead->source?->name ?: '',
            $lead->owner?->name ?: '',
            $lead->assignedTo?->name ?: 'Unassigned',
            ucfirst($lead->status->value),
            $lead->numerical_score ?? 15,
            ucfirst($lead->score_badge ?? 'cold'),
            $lead->created_at?->format('Y-m-d H:i:s') ?: '',
        ];
    }

    /**
     * Stream CSV directly with memory-efficient chunking.
     *
     * @param  Builder<Lead>  $query
     */
    public function streamCsv(Builder $query, string $filename): StreamedResponse
    {
        return response()->streamDownload(function () use ($query): void {
            $handle = fopen('php://output', 'w');

            // UTF-8 BOM so Excel and spreadsheet applications display UTF-8 characters correctly.
            fwrite($handle, "\xEF\xBB\xBF");

            // Write Header
            fputcsv($handle, self::HEADERS);

            // Chunk query
            $clone = clone $query;
            $clone->chunk(500, function ($leads) use ($handle): void {
                foreach ($leads as $lead) {
                    $row = array_map(function ($value) {
                        $str = (string) $value;
                        // Prevent spreadsheet formula injection
                        if (isset($str[0]) && in_array($str[0], ['=', '+', '-', '@'], true)) {
                            return "'".$str;
                        }

                        return $str;
                    }, $this->row($lead));

                    fputcsv($handle, $row);
                }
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
     * @param  Builder<Lead>  $query
     */
    public function writeCsvToFile(Builder $query, string $destinationPath): void
    {
        $dir = dirname($destinationPath);
        if (! is_dir($dir)) {
            mkdir($dir, 0755, true);
        }

        $handle = fopen($destinationPath, 'w');
        fwrite($handle, "\xEF\xBB\xBF");
        fputcsv($handle, self::HEADERS);

        $clone = clone $query;
        $clone->chunk(500, function ($leads) use ($handle): void {
            foreach ($leads as $lead) {
                $row = array_map(function ($value) {
                    $str = (string) $value;
                    if (isset($str[0]) && in_array($str[0], ['=', '+', '-', '@'], true)) {
                        return "'".$str;
                    }

                    return $str;
                }, $this->row($lead));

                fputcsv($handle, $row);
            }
        });

        fclose($handle);
    }

    /**
     * Stream Excel (.xlsx) OpenXML format directly with zero third-party dependencies.
     *
     * @param  Builder<Lead>  $query
     */
    public function streamXlsx(Builder $query, string $filename): StreamedResponse
    {
        $tempFile = tempnam(sys_get_temp_dir(), 'xlsx_export_');
        $this->writeXlsxToFile($query, $tempFile);

        return response()->streamDownload(function () use ($tempFile): void {
            $handle = fopen($tempFile, 'rb');
            fpassthru($handle);
            fclose($handle);
            @unlink($tempFile);
        }, $filename, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'Content-Disposition' => 'attachment; filename="'.$filename.'"',
        ]);
    }

    /**
     * Write OpenXML .xlsx archive to a file.
     *
     * @param  Builder<Lead>  $query
     */
    public function writeXlsxToFile(Builder $query, string $destinationPath): void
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

        // Write Header row (row 1)
        fwrite($sheetHandle, "<row r=\"1\">\n");
        foreach (self::HEADERS as $colIndex => $header) {
            $colLetter = $this->columnLetter($colIndex + 1);
            $escaped = htmlspecialchars($header, ENT_XML1, 'UTF-8');
            fwrite($sheetHandle, "<c r=\"{$colLetter}1\" t=\"inlineStr\"><is><t>{$escaped}</t></is></c>\n");
        }
        fwrite($sheetHandle, "</row>\n");

        $rowIndex = 2;
        $clone = clone $query;
        $clone->chunk(500, function ($leads) use ($sheetHandle, &$rowIndex): void {
            foreach ($leads as $lead) {
                $cells = $this->row($lead);
                fwrite($sheetHandle, "<row r=\"{$rowIndex}\">\n");
                foreach ($cells as $colIndex => $value) {
                    $colLetter = $this->columnLetter($colIndex + 1);
                    if (is_numeric($value) && ! str_starts_with((string) $value, '0')) {
                        fwrite($sheetHandle, "<c r=\"{$colLetter}{$rowIndex}\"><v>{$value}</v></c>\n");
                    } else {
                        $escaped = htmlspecialchars((string) $value, ENT_XML1, 'UTF-8');
                        fwrite($sheetHandle, "<c r=\"{$colLetter}{$rowIndex}\" t=\"inlineStr\"><is><t>{$escaped}</t></is></c>\n");
                    }
                }
                fwrite($sheetHandle, "</row>\n");
                $rowIndex++;
            }
        });

        fwrite($sheetHandle, "</sheetData>\n");
        fwrite($sheetHandle, "</worksheet>\n");
        fclose($sheetHandle);

        // Package into ZIP (.xlsx)
        $zip = new ZipArchive;
        if ($zip->open($destinationPath, ZipArchive::CREATE | ZipArchive::OVERWRITE) === true) {
            $zip->addFromString('[Content_Types].xml', "<?xml version=\"1.0\" encoding=\"UTF-8\" standalone=\"yes\"?>\n<Types xmlns=\"http://schemas.openxmlformats.org/package/2006/content-types\"><Default Extension=\"rels\" ContentType=\"application/vnd.openxmlformats-package.relationships+xml\"/><Default Extension=\"xml\" ContentType=\"application/xml\"/><Override PartName=\"/xl/workbook.xml\" ContentType=\"application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml\"/><Override PartName=\"/xl/worksheets/sheet1.xml\" ContentType=\"application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml\"/><Override PartName=\"/xl/styles.xml\" ContentType=\"application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml\"/></Types>");
            $zip->addFromString('_rels/.rels', "<?xml version=\"1.0\" encoding=\"UTF-8\" standalone=\"yes\"?>\n<Relationships xmlns=\"http://schemas.openxmlformats.org/package/2006/relationships\"><Relationship Id=\"rId1\" Type=\"http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument\" Target=\"xl/workbook.xml\"/></Relationships>");
            $zip->addFromString('xl/_rels/workbook.xml.rels', "<?xml version=\"1.0\" encoding=\"UTF-8\" standalone=\"yes\"?>\n<Relationships xmlns=\"http://schemas.openxmlformats.org/package/2006/relationships\"><Relationship Id=\"rId1\" Type=\"http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet\" Target=\"worksheets/sheet1.xml\"/><Relationship Id=\"rId2\" Type=\"http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles\" Target=\"styles.xml\"/></Relationships>");
            $zip->addFromString('xl/workbook.xml', "<?xml version=\"1.0\" encoding=\"UTF-8\" standalone=\"yes\"?>\n<workbook xmlns=\"http://schemas.openxmlformats.org/spreadsheetml/2006/main\" xmlns:r=\"http://schemas.openxmlformats.org/officeDocument/2006/relationships\"><sheets><sheet name=\"Leads\" sheetId=\"1\" r:id=\"rId1\"/></sheets></workbook>");
            $zip->addFromString('xl/styles.xml', "<?xml version=\"1.0\" encoding=\"UTF-8\" standalone=\"yes\"?>\n<styleSheet xmlns=\"http://schemas.openxmlformats.org/spreadsheetml/2006/main\"><fonts count=\"2\"><font><name val=\"Calibri\"/><sz val=\"11\"/></font><font><b/><name val=\"Calibri\"/><sz val=\"11\"/></font></fonts><fills count=\"1\"><fill><patternFill patternType=\"none\"/></fill></fills><borders count=\"1\"><border><left/><right/><top/><bottom/></border></borders><cellStyleXfs count=\"1\"><xf/></cellStyleXfs><cellXfs count=\"2\"><xf/><xf fontId=\"1\" applyFont=\"1\"/></cellXfs></styleSheet>");
            $zip->addFile($sheetTemp, 'xl/worksheets/sheet1.xml');
            $zip->close();
        }

        @unlink($sheetTemp);
    }

    /**
     * Converts a 1-based column index to Excel column letters (1 -> A, 27 -> AA).
     */
    private function columnLetter(int $col): string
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
