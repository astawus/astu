<?php

namespace App\Services;

use DateTimeImmutable;
use DateTimeZone;
use DOMDocument;
use DOMElement;
use DOMXPath;
use InvalidArgumentException;
use ZipArchive;

/**
 * Dependency-free XLSX reader using PHP's ZipArchive and DOM extensions.
 *
 * Reads the first worksheet of an Office Open XML workbook, resolving shared
 * strings, inline/formula strings, sparse cell references and date-formatted
 * numeric cells without requiring a full spreadsheet package.
 */
class XlsxReaderService
{
    private const MAX_ROWS = 10000;

    private const MAX_COLUMNS = 256;

    private const OFFICE_RELATIONSHIP_NS = 'http://schemas.openxmlformats.org/officeDocument/2006/relationships';

    /**
     * Parse XLSX binary contents into rows of trimmed-ready string values.
     *
     * @return list<list<string>>
     */
    public function parse(string $contents): array
    {
        if ($contents === '') {
            throw new InvalidArgumentException('The Excel file is empty or has no header row.');
        }

        $path = tempnam(sys_get_temp_dir(), 'iems_xlsx_read_');

        if ($path === false) {
            throw new InvalidArgumentException('Unable to create a temporary file for reading the Excel workbook.');
        }

        try {
            if (file_put_contents($path, $contents) === false) {
                throw new InvalidArgumentException('Unable to read the uploaded Excel workbook.');
            }

            return $this->rows($path);
        } finally {
            if (is_file($path)) {
                @unlink($path);
            }
        }
    }

    /**
     * Read the first worksheet from an XLSX file path.
     *
     * @return list<list<string>>
     */
    public function rows(string $path): array
    {
        if (! class_exists(ZipArchive::class)) {
            throw new InvalidArgumentException('The PHP ZipArchive extension is required to read Excel files.');
        }

        $zip = new ZipArchive;

        if ($zip->open($path) !== true) {
            throw new InvalidArgumentException('The file is not a valid Excel workbook (.xlsx).');
        }

        try {
            $workbookXml = $zip->getFromName('xl/workbook.xml');

            if ($workbookXml === false) {
                throw new InvalidArgumentException('The Excel workbook is missing its workbook definition.');
            }

            $workbook = $this->loadXml($workbookXml, 'workbook');
            $date1904 = $this->uses1904DateSystem($workbook);
            $sheetPath = $this->worksheetPath($zip, $workbook);
            $sheetXml = $zip->getFromName($sheetPath);

            if ($sheetXml === false) {
                throw new InvalidArgumentException('The Excel workbook does not contain a readable worksheet.');
            }

            $sharedStrings = $this->sharedStrings($zip);
            $dateStyles = $this->dateStyles($zip);
            $worksheet = $this->loadXml($sheetXml, 'worksheet');

            return $this->worksheetRows($worksheet, $sharedStrings, $dateStyles, $date1904);
        } finally {
            $zip->close();
        }
    }

    private function loadXml(string $xml, string $part): DOMDocument
    {
        if (stripos($xml, '<!DOCTYPE') !== false) {
            throw new InvalidArgumentException("The Excel {$part} contains a DOCTYPE declaration and cannot be processed.");
        }

        $previous = libxml_use_internal_errors(true);

        try {
            $document = new DOMDocument;
            $loaded = $document->loadXML($xml, LIBXML_NONET | LIBXML_COMPACT | LIBXML_NOERROR | LIBXML_NOWARNING);
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($previous);
        }

        if (! $loaded) {
            throw new InvalidArgumentException("The Excel {$part} is not valid XML.");
        }

        return $document;
    }

    private function xpath(DOMDocument $document): DOMXPath
    {
        return new DOMXPath($document);
    }

    private function uses1904DateSystem(DOMDocument $workbook): bool
    {
        $nodes = $this->xpath($workbook)->query('/*[local-name()="workbook"]/*[local-name()="workbookPr"]');
        $properties = $nodes !== false && $nodes->length > 0 ? $nodes->item(0) : null;

        if (! $properties instanceof DOMElement) {
            return false;
        }

        return in_array(strtolower($properties->getAttribute('date1904')), ['1', 'true'], true);
    }

    private function worksheetPath(ZipArchive $zip, DOMDocument $workbook): string
    {
        $sheets = $this->xpath($workbook)->query(
            '/*[local-name()="workbook"]/*[local-name()="sheets"]/*[local-name()="sheet"]'
        );

        if ($sheets === false || $sheets->length === 0) {
            throw new InvalidArgumentException('The Excel workbook does not contain a worksheet.');
        }

        $firstSheet = $sheets->item(0);
        $relationshipId = '';

        if ($firstSheet instanceof DOMElement) {
            foreach ($firstSheet->attributes as $attribute) {
                if ($attribute->localName === 'id') {
                    $relationshipId = trim((string) $attribute->value);
                    break;
                }
            }
        }

        $target = $this->relationshipTarget($zip, $relationshipId);
        $resolved = $this->normalizeWorksheetTarget($target);

        if ($resolved !== null && $zip->locateName($resolved) !== false) {
            return $resolved;
        }

        $fallback = $this->relationshipTargetByType($zip, 'worksheet');

        if ($fallback !== null) {
            $resolvedFallback = $this->normalizeWorksheetTarget($fallback);

            if ($resolvedFallback !== null && $zip->locateName($resolvedFallback) !== false) {
                return $resolvedFallback;
            }
        }

        if ($zip->locateName('xl/worksheets/sheet1.xml') !== false) {
            return 'xl/worksheets/sheet1.xml';
        }

        throw new InvalidArgumentException('The Excel workbook does not contain a readable worksheet.');
    }

    private function relationshipTarget(ZipArchive $zip, string $relationshipId): ?string
    {
        if ($relationshipId === '') {
            return null;
        }

        foreach ($this->workbookRelationships($zip) as $relationship) {
            if ($relationship['id'] === $relationshipId && $relationship['target'] !== '') {
                return $relationship['target'];
            }
        }

        return null;
    }

    private function relationshipTargetByType(ZipArchive $zip, string $typeSuffix): ?string
    {
        foreach ($this->workbookRelationships($zip) as $relationship) {
            if (str_ends_with($relationship['type'], '/'.$typeSuffix) && $relationship['target'] !== '') {
                return $relationship['target'];
            }
        }

        return null;
    }

    /**
     * @return list<array{id: string, type: string, target: string}>
     */
    private function workbookRelationships(ZipArchive $zip): array
    {
        $xml = $zip->getFromName('xl/_rels/workbook.xml.rels');

        if ($xml === false) {
            return [];
        }

        $relationships = [];
        $nodes = $this->xpath($this->loadXml($xml, 'relationships'))->query(
            '/*[local-name()="Relationships"]/*[local-name()="Relationship"]'
        );

        if ($nodes === false) {
            return [];
        }

        foreach ($nodes as $node) {
            if (! $node instanceof DOMElement) {
                continue;
            }

            $relationships[] = [
                'id' => $node->getAttribute('Id'),
                'type' => $node->getAttribute('Type'),
                'target' => $node->getAttribute('Target'),
            ];
        }

        return $relationships;
    }

    private function normalizeWorksheetTarget(?string $target): ?string
    {
        if ($target === null) {
            return null;
        }

        $target = str_replace('\\', '/', trim($target));

        if ($target === '') {
            return null;
        }

        $path = str_starts_with($target, '/') ? ltrim($target, '/') : 'xl/'.$target;
        $segments = [];

        foreach (explode('/', $path) as $segment) {
            if ($segment === '' || $segment === '.') {
                continue;
            }

            if ($segment === '..') {
                return null;
            }

            $segments[] = $segment;
        }

        return $segments === [] ? null : implode('/', $segments);
    }

    /**
     * @return list<string>
     */
    private function sharedStrings(ZipArchive $zip): array
    {
        $xml = $zip->getFromName('xl/sharedStrings.xml');

        if ($xml === false) {
            return [];
        }

        $strings = [];
        $nodes = $this->xpath($this->loadXml($xml, 'shared strings'))->query(
            '/*[local-name()="sst"]/*[local-name()="si"]'
        );

        if ($nodes === false) {
            return [];
        }

        foreach ($nodes as $node) {
            $strings[] = $node instanceof DOMElement ? $this->textOfContainer($node) : '';
        }

        return $strings;
    }

    private function textOfContainer(DOMElement $container): string
    {
        $text = '';

        foreach ($container->childNodes as $child) {
            if (! $child instanceof DOMElement) {
                continue;
            }

            if ($child->localName === 't') {
                $text .= $child->textContent;

                continue;
            }

            if ($child->localName === 'r') {
                foreach ($child->childNodes as $runChild) {
                    if ($runChild instanceof DOMElement && $runChild->localName === 't') {
                        $text .= $runChild->textContent;
                    }
                }
            }
        }

        return $text;
    }

    /**
     * @return array<int, bool>
     */
    private function dateStyles(ZipArchive $zip): array
    {
        $xml = $zip->getFromName('xl/styles.xml');

        if ($xml === false) {
            return [];
        }

        $styles = $this->loadXml($xml, 'styles');
        $customFormats = [];
        $formatNodes = $this->xpath($styles)->query(
            '/*[local-name()="styleSheet"]/*[local-name()="numFmts"]/*[local-name()="numFmt"]'
        );

        if ($formatNodes !== false) {
            foreach ($formatNodes as $node) {
                if ($node instanceof DOMElement) {
                    $customFormats[(int) $node->getAttribute('numFmtId')] = $node->getAttribute('formatCode');
                }
            }
        }

        $dateStyles = [];
        $cellFormats = $this->xpath($styles)->query(
            '/*[local-name()="styleSheet"]/*[local-name()="cellXfs"]/*[local-name()="xf"]'
        );

        if ($cellFormats === false) {
            return [];
        }

        foreach ($cellFormats as $index => $format) {
            if (! $format instanceof DOMElement) {
                continue;
            }

            $numFmtId = (int) $format->getAttribute('numFmtId');
            $isDate = ($numFmtId >= 14 && $numFmtId <= 22) || in_array($numFmtId, [45, 46, 47], true);

            if (! $isDate && isset($customFormats[$numFmtId])) {
                $isDate = $this->looksLikeDateFormat($customFormats[$numFmtId]);
            }

            $dateStyles[(int) $index] = $isDate;
        }

        return $dateStyles;
    }

    private function looksLikeDateFormat(string $formatCode): bool
    {
        $stripped = preg_replace('/"[^"]*"|\\\\.|\[[^\]]*\]/', '', $formatCode) ?? $formatCode;

        return preg_match('/[ymdhis]/i', $stripped) === 1;
    }

    /**
     * @param  list<string>  $sharedStrings
     * @param  array<int, bool>  $dateStyles
     * @return list<list<string>>
     */
    private function worksheetRows(
        DOMDocument $worksheet,
        array $sharedStrings,
        array $dateStyles,
        bool $date1904
    ): array {
        $rowNodes = $this->xpath($worksheet)->query(
            '/*[local-name()="worksheet"]/*[local-name()="sheetData"]/*[local-name()="row"]'
        );

        if ($rowNodes === false || $rowNodes->length === 0) {
            return [];
        }

        $rowsByNumber = [];
        $lastRowNumber = 0;
        $maxColumn = 0;

        foreach ($rowNodes as $rowNode) {
            if (! $rowNode instanceof DOMElement) {
                continue;
            }

            $declaredRow = (int) $rowNode->getAttribute('r');
            $rowNumber = $declaredRow > 0 ? $declaredRow : $lastRowNumber + 1;
            $lastRowNumber = $rowNumber;
            $currentColumn = 0;
            $cells = [];

            foreach ($rowNode->childNodes as $cell) {
                if (! $cell instanceof DOMElement || $cell->localName !== 'c') {
                    continue;
                }

                $column = $this->cellColumn($cell, $currentColumn + 1);

                if ($column > self::MAX_COLUMNS) {
                    throw new InvalidArgumentException('The Excel file has more than '.self::MAX_COLUMNS.' columns.');
                }

                $currentColumn = $column;
                $value = $this->cellValue($cell, $sharedStrings, $dateStyles, $date1904);

                if ($value === '') {
                    continue;
                }

                $cells[$column] = $value;
                $maxColumn = max($maxColumn, $column);
            }

            if ($cells !== []) {
                $rowsByNumber[$rowNumber] = $cells;

                if (count($rowsByNumber) > self::MAX_ROWS) {
                    throw new InvalidArgumentException('The Excel file has more than '.self::MAX_ROWS.' rows.');
                }
            }
        }

        if ($rowsByNumber === []) {
            return [];
        }

        ksort($rowsByNumber, SORT_NUMERIC);
        $rows = [];

        foreach ($rowsByNumber as $cells) {
            $row = [];

            for ($column = 1; $column <= $maxColumn; $column++) {
                $row[] = $cells[$column] ?? '';
            }

            $rows[] = $row;
        }

        return $rows;
    }

    private function cellColumn(DOMElement $cell, int $fallback): int
    {
        $reference = trim($cell->getAttribute('r'));

        if ($reference === '' || preg_match('/^([A-Z]+)\d+$/i', $reference, $matches) !== 1) {
            return $fallback;
        }

        $column = 0;

        foreach (str_split(strtoupper($matches[1])) as $letter) {
            $column = ($column * 26) + (ord($letter) - 64);
        }

        return max(1, $column);
    }

    /**
     * @param  list<string>  $sharedStrings
     * @param  array<int, bool>  $dateStyles
     */
    private function cellValue(
        DOMElement $cell,
        array $sharedStrings,
        array $dateStyles,
        bool $date1904
    ): string {
        $type = strtolower(trim($cell->getAttribute('t')));
        $valueNode = $this->firstChildElement($cell, 'v');
        $raw = $valueNode?->textContent ?? '';

        if ($type === 's') {
            $index = (int) trim($raw);

            if (! array_key_exists($index, $sharedStrings)) {
                throw new InvalidArgumentException('The Excel file contains an invalid shared string reference.');
            }

            return $sharedStrings[$index];
        }

        if ($type === 'inlinestr') {
            $inline = $this->firstChildElement($cell, 'is');

            return $inline !== null ? $this->textOfContainer($inline) : '';
        }

        if ($type === 'b') {
            return trim($raw) === '1' ? 'true' : 'false';
        }

        if ($type === 'str' || $type === 'e' || $type === 'd') {
            return $raw;
        }

        $isNumeric = ($type === '' || $type === 'n') && trim($raw) !== '';

        if ($isNumeric && is_numeric(trim($raw))) {
            $styleIndex = (int) $cell->getAttribute('s');

            if ($dateStyles[$styleIndex] ?? false) {
                return $this->excelDate(trim($raw), $date1904);
            }
        }

        return $raw;
    }

    private function firstChildElement(DOMElement $parent, string $localName): ?DOMElement
    {
        foreach ($parent->childNodes as $child) {
            if ($child instanceof DOMElement && $child->localName === $localName) {
                return $child;
            }
        }

        return null;
    }

    private function excelDate(string $raw, bool $date1904): string
    {
        $serial = (float) $raw;

        if (! is_finite($serial) || $serial < 0 || $serial > 2958465) {
            return $raw;
        }

        $days = (int) floor($serial);
        $seconds = (int) round(($serial - $days) * 86400);

        if ($seconds >= 86400) {
            $days++;
            $seconds -= 86400;
        }

        if ($date1904) {
            $base = new DateTimeImmutable('1904-01-01', new DateTimeZone('UTC'));
        } else {
            $base = new DateTimeImmutable($serial < 60 ? '1899-12-31' : '1899-12-30', new DateTimeZone('UTC'));
        }

        $date = $base->modify("+{$days} days")->modify("+{$seconds} seconds");

        return $seconds === 0 ? $date->format('Y-m-d') : $date->format('Y-m-d H:i:s');
    }
}
