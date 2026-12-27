<?php

namespace App\Services;

use RuntimeException;
use ZipArchive;

/**
 * Dependency-free XLSX writer using PHP's ZipArchive extension.
 *
 * Writes a single worksheet using inline strings so no shared string table is
 * required. The generated package opens in Excel, LibreOffice and Google
 * Sheets without additional Composer packages.
 */
class XlsxWriterService
{
    /**
     * Build an XLSX workbook binary with a bold header row and frozen header.
     *
     * @param  array<int, string>  $headers
     * @param  iterable<int, array<int, mixed>>  $rows
     */
    public function build(array $headers, iterable $rows, string $sheetName = 'Sheet1'): string
    {
        if (! class_exists(ZipArchive::class)) {
            throw new RuntimeException('The PHP ZipArchive extension is required to generate XLSX exports.');
        }

        $sheetXml = $this->worksheetXml($headers, $rows);
        $path = tempnam(sys_get_temp_dir(), 'iems_xlsx_');

        if ($path === false) {
            throw new RuntimeException('Unable to create a temporary file for the XLSX export.');
        }

        try {
            $zip = new ZipArchive;

            if ($zip->open($path, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
                throw new RuntimeException('Unable to open the temporary XLSX archive for writing.');
            }

            $zip->addFromString('[Content_Types].xml', $this->contentTypesXml());
            $zip->addFromString('_rels/.rels', $this->rootRelationshipsXml());
            $zip->addFromString('xl/workbook.xml', $this->workbookXml($sheetName));
            $zip->addFromString('xl/_rels/workbook.xml.rels', $this->workbookRelationshipsXml());
            $zip->addFromString('xl/styles.xml', $this->stylesXml());
            $zip->addFromString('xl/worksheets/sheet1.xml', $sheetXml);

            if (! $zip->close()) {
                throw new RuntimeException('Unable to finalise the XLSX archive.');
            }

            $contents = file_get_contents($path);

            if ($contents === false) {
                throw new RuntimeException('Unable to read the generated XLSX archive.');
            }

            return $contents;
        } finally {
            if (is_file($path)) {
                @unlink($path);
            }
        }
    }

    /**
     * @param  array<int, string>  $headers
     * @param  iterable<int, array<int, mixed>>  $rows
     */
    protected function worksheetXml(array $headers, iterable $rows): string
    {
        $rowIndex = 1;
        $rowXml = [$this->rowXml($rowIndex, array_values($headers), true)];
        $maxColumns = count($headers);

        foreach ($rows as $row) {
            $rowIndex++;
            $cells = array_values($row);
            $maxColumns = max($maxColumns, count($cells));
            $rowXml[] = $this->rowXml($rowIndex, $cells, false);
        }

        $dimension = 'A1:'.$this->columnLetter(max(1, $maxColumns)).$rowIndex;

        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
            .'<dimension ref="'.$dimension.'"/>'
            .'<sheetViews><sheetView workbookViewId="0"><pane ySplit="1" topLeftCell="A2" activePane="bottomLeft" state="frozen"/></sheetView></sheetViews>'
            .'<sheetData>'.implode('', $rowXml).'</sheetData>'
            .'</worksheet>';
    }

    /**
     * @param  array<int, mixed>  $cells
     */
    protected function rowXml(int $rowIndex, array $cells, bool $header): string
    {
        $cellXml = [];

        foreach ($cells as $index => $value) {
            $reference = $this->columnLetter($index + 1).$rowIndex;
            $style = $header ? ' s="1"' : '';

            if ($value === null || $value === '') {
                $cellXml[] = '<c r="'.$reference.'"'.$style.'/>';

                continue;
            }

            if (is_int($value) || is_float($value)) {
                $cellXml[] = '<c r="'.$reference.'"'.$style.'><v>'.$value.'</v></c>';

                continue;
            }

            $text = $this->escape((string) $value);
            $cellXml[] = '<c r="'.$reference.'"'.$style.' t="inlineStr"><is><t xml:space="preserve">'.$text.'</t></is></c>';
        }

        $attributes = $header ? ' s="1" customFormat="1"' : '';

        return '<row r="'.$rowIndex.'"'.$attributes.'>'.implode('', $cellXml).'</row>';
    }

    protected function columnLetter(int $index): string
    {
        $letters = '';

        while ($index > 0) {
            $remainder = ($index - 1) % 26;
            $letters = chr(65 + $remainder).$letters;
            $index = intdiv($index - 1, 26);
        }

        return $letters;
    }

    protected function escape(string $value): string
    {
        $value = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F]/', '', $value) ?? '';

        return htmlspecialchars($value, ENT_XML1 | ENT_QUOTES, 'UTF-8');
    }

    protected function contentTypesXml(): string
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
            .'<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>'
            .'<Default Extension="xml" ContentType="application/xml"/>'
            .'<Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>'
            .'<Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/>'
            .'<Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>'
            .'</Types>';
    }

    protected function rootRelationshipsXml(): string
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            .'<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/>'
            .'</Relationships>';
    }

    protected function workbookXml(string $sheetName): string
    {
        $name = preg_replace('/[\\\\\/?*\[\]:]/', '', $sheetName) ?? 'Sheet1';
        $name = mb_substr(trim($name), 0, 31);

        if ($name === '') {
            $name = 'Sheet1';
        }

        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">'
            .'<sheets><sheet name="'.$this->escape($name).'" sheetId="1" r:id="rId1"/></sheets>'
            .'</workbook>';
    }

    protected function workbookRelationshipsXml(): string
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            .'<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/>'
            .'<Relationship Id="rId2" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/>'
            .'</Relationships>';
    }

    protected function stylesXml(): string
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
            .'<fonts count="2"><font><sz val="11"/><name val="Calibri"/></font><font><b/><sz val="11"/><name val="Calibri"/></font></fonts>'
            .'<fills count="2"><fill><patternFill patternType="none"/></fill><fill><patternFill patternType="gray125"/></fill></fills>'
            .'<borders count="1"><border><left/><right/><top/><bottom/><diagonal/></border></borders>'
            .'<cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs>'
            .'<cellXfs count="2"><xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0"/><xf numFmtId="0" fontId="1" fillId="0" borderId="0" xfId="0" applyFont="1"/></cellXfs>'
            .'<cellStyles count="1"><cellStyle name="Normal" xfId="0" builtinId="0"/></cellStyles>'
            .'</styleSheet>';
    }
}
