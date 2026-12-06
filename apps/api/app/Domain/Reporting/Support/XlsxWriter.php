<?php

declare(strict_types=1);

namespace App\Domain\Reporting\Support;

use ZipArchive;

/**
 * Minimal OOXML writer — one worksheet of scalar cells, shared strings.
 * Reports need a real .xlsx without pulling a heavy spreadsheet package;
 * this emits exactly the parts Excel/LibreOffice/Sheets require.
 */
final class XlsxWriter
{
    /**
     * @param  array{columns: list<string>, rows: list<array<string, mixed>>, totals: array<string, mixed>}  $report
     */
    public function write(array $report, string $sheetName = 'Report'): string
    {
        $rows = [$report['columns']];
        foreach ($report['rows'] as $row) {
            $rows[] = array_map(
                fn ($c) => is_scalar($c) || $c === null ? $c : json_encode($c),
                array_values($row),
            );
        }
        if ($report['totals'] !== []) {
            $rows[] = array_fill(0, count($report['columns']), null);
            $rows[] = array_map('strtoupper', array_keys($report['totals']));
            $rows[] = array_values($report['totals']);
        }

        // shared string table — dedupe across cells
        $strings = [];
        $index = [];
        $sheetRows = '';
        foreach ($rows as $i => $row) {
            $sheetRows .= '<row r="'.($i + 1).'">';
            $col = 'A';
            foreach ($row as $cell) {
                $ref = $col.($i + 1);
                if ($cell === null) {
                    $col++;

                    continue;
                }
                if (is_int($cell) || is_float($cell)) {
                    $sheetRows .= "<c r=\"{$ref}\"><v>{$cell}</v></c>";
                } else {
                    $s = (string) $cell;
                    if (! array_key_exists($s, $index)) {
                        $index[$s] = count($strings);
                        $strings[] = $s;
                    }
                    $sheetRows .= "<c r=\"{$ref}\" t=\"s\"><v>{$index[$s]}</v></c>";
                }
                $col++;
            }
            $sheetRows .= '</row>';
        }

        $shared = '';
        foreach ($strings as $s) {
            $shared .= '<si><t xml:space="preserve">'.htmlspecialchars($s, ENT_XML1 | ENT_QUOTES, 'UTF-8').'</t></si>';
        }

        $sheet = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
            ."<sheetData>{$sheetRows}</sheetData></worksheet>";

        $tmp = tempnam(sys_get_temp_dir(), 'xlsx');
        $zip = new ZipArchive;
        $zip->open($tmp, ZipArchive::OVERWRITE);
        $zip->addFromString('[Content_Types].xml',
            '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
            .'<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>'
            .'<Default Extension="xml" ContentType="application/xml"/>'
            .'<Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>'
            .'<Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>'
            .'<Override PartName="/xl/sharedStrings.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sharedStrings+xml"/>'
            .'</Types>');
        $zip->addFromString('_rels/.rels',
            '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            .'<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/>'
            .'</Relationships>');
        $zip->addFromString('xl/workbook.xml',
            '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" '
            .'xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">'
            .'<sheets><sheet name="'.htmlspecialchars($sheetName, ENT_XML1 | ENT_QUOTES, 'UTF-8')
            .'" sheetId="1" r:id="rId1"/></sheets></workbook>');
        $zip->addFromString('xl/_rels/workbook.xml.rels',
            '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            .'<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/>'
            .'<Relationship Id="rId2" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/sharedStrings" Target="sharedStrings.xml"/>'
            .'</Relationships>');
        $zip->addFromString('xl/worksheets/sheet1.xml', $sheet);
        $zip->addFromString('xl/sharedStrings.xml',
            '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<sst xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" '
            .'count="'.count($strings).'" uniqueCount="'.count($strings).'">'.$shared.'</sst>');
        $zip->close();

        $bytes = (string) file_get_contents($tmp);
        unlink($tmp);

        return $bytes;
    }
}
