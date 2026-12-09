<?php
declare(strict_types=1);

/**
 * Small Excel (.xlsx) writer and reader. No external library.
 *
 * Writer columns: ['label' => string, 'type' => text|money|number|int, 'width' => ?int]
 * Reader: returns the first sheet as rows of strings (also reads .csv).
 */
final class Xlsx
{
    private const MAX_XML_BYTES = 30 * 1024 * 1024;

    // -----------------------------------------------------------------
    // Writer
    // -----------------------------------------------------------------
    public static function build(string $sheetName, array $columns, array $rows, array $totals = []): string
    {
        if (!class_exists('ZipArchive')) {
            throw new RuntimeException('The zip extension is required for Excel files.');
        }
        $sheetName = trim(preg_replace('/[\[\]\:\*\?\/\\\\]+/', ' ', $sheetName) ?? 'Sheet1');
        $sheetName = mb_substr($sheetName !== '' ? $sheetName : 'Sheet1', 0, 31);

        $xmlRows = [];
        $widths = [];
        foreach ($columns as $i => $c) {
            $widths[$i] = max(8, min(50, mb_strlen((string) $c['label']) + 2));
        }
        // Header row: style 1 (bold, grey fill)
        $cells = '';
        foreach ($columns as $i => $c) {
            $cells .= self::stringCell(self::ref($i, 1), (string) $c['label'], 1);
        }
        $xmlRows[] = '<row r="1">' . $cells . '</row>';

        $r = 2;
        foreach ($rows as $row) {
            $xmlRows[] = self::rowXml($r, $columns, array_values($row), false, $widths);
            $r++;
        }
        if ($totals) {
            $xmlRows[] = self::rowXml($r, $columns, array_values($totals), true, $widths);
        }

        $cols = '';
        foreach ($columns as $i => $c) {
            $w = isset($c['width']) ? (int) $c['width'] : $widths[$i];
            $cols .= '<col min="' . ($i + 1) . '" max="' . ($i + 1) . '" width="' . $w . '" customWidth="1"/>';
        }
        $lastRef = self::ref(max(0, count($columns) - 1), max(1, $r - ($totals ? 0 : 1)));

        $sheet = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">'
            . '<dimension ref="A1:' . $lastRef . '"/>'
            . '<sheetViews><sheetView workbookViewId="0"><pane ySplit="1" topLeftCell="A2" activePane="bottomLeft" state="frozen"/></sheetView></sheetViews>'
            . '<sheetFormatPr defaultRowHeight="15"/>'
            . ($cols !== '' ? '<cols>' . $cols . '</cols>' : '')
            . '<sheetData>' . implode('', $xmlRows) . '</sheetData>'
            . '</worksheet>';

        $workbook = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">'
            . '<sheets><sheet name="' . self::esc($sheetName) . '" sheetId="1" r:id="rId1"/></sheets></workbook>';

        $styles = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
            . '<fonts count="2"><font><sz val="11"/><name val="Calibri"/></font><font><b/><sz val="11"/><name val="Calibri"/></font></fonts>'
            . '<fills count="3"><fill><patternFill patternType="none"/></fill><fill><patternFill patternType="gray125"/></fill>'
            . '<fill><patternFill patternType="solid"><fgColor rgb="FFE8F5EE"/><bgColor indexed="64"/></patternFill></fill></fills>'
            . '<borders count="1"><border><left/><right/><top/><bottom/><diagonal/></border></borders>'
            . '<cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs>'
            . '<cellXfs count="7">'
            . '<xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0"/>'                                   // 0 text
            . '<xf numFmtId="0" fontId="1" fillId="2" borderId="0" xfId="0" applyFont="1" applyFill="1"/>'       // 1 header
            . '<xf numFmtId="4" fontId="0" fillId="0" borderId="0" xfId="0" applyNumberFormat="1"/>'             // 2 money
            . '<xf numFmtId="3" fontId="0" fillId="0" borderId="0" xfId="0" applyNumberFormat="1"/>'             // 3 integer
            . '<xf numFmtId="4" fontId="1" fillId="0" borderId="0" xfId="0" applyNumberFormat="1" applyFont="1"/>' // 4 bold money
            . '<xf numFmtId="0" fontId="1" fillId="0" borderId="0" xfId="0" applyFont="1"/>'                     // 5 bold text
            . '<xf numFmtId="3" fontId="1" fillId="0" borderId="0" xfId="0" applyNumberFormat="1" applyFont="1"/>' // 6 bold integer
            . '</cellXfs><cellStyles count="1"><cellStyle name="Normal" xfId="0" builtinId="0"/></cellStyles></styleSheet>';

        $files = [
            '[Content_Types].xml' => '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
                . '<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
                . '<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>'
                . '<Default Extension="xml" ContentType="application/xml"/>'
                . '<Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>'
                . '<Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>'
                . '<Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/>'
                . '</Types>',
            '_rels/.rels' => '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
                . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
                . '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/>'
                . '</Relationships>',
            'xl/workbook.xml' => $workbook,
            'xl/_rels/workbook.xml.rels' => '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
                . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
                . '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/>'
                . '<Relationship Id="rId2" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/>'
                . '</Relationships>',
            'xl/styles.xml' => $styles,
            'xl/worksheets/sheet1.xml' => $sheet,
        ];

        $tmp = tempnam(sys_get_temp_dir(), 'xlsx');
        if ($tmp === false) {
            throw new RuntimeException('Cannot create a temporary file.');
        }
        try {
            $zip = new ZipArchive();
            if ($zip->open($tmp, ZipArchive::OVERWRITE) !== true) {
                throw new RuntimeException('Cannot write the Excel file.');
            }
            foreach ($files as $name => $content) {
                $zip->addFromString($name, $content);
            }
            $zip->close();
            return (string) file_get_contents($tmp);
        } finally {
            @unlink($tmp);
        }
    }

    public static function download(string $filename, string $sheetName, array $columns, array $rows, array $totals = []): void
    {
        $data = self::build($sheetName, $columns, $rows, $totals);
        $safe = preg_replace('/[^A-Za-z0-9._-]+/', '-', $filename) ?: 'export.xlsx';
        if (!str_ends_with(strtolower($safe), '.xlsx')) {
            $safe .= '.xlsx';
        }
        if (!headers_sent()) {
            header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
            header('Content-Disposition: attachment; filename="' . $safe . '"');
            header('Content-Length: ' . strlen($data));
            header('Cache-Control: private, no-store');
        }
        echo $data;
        exit;
    }

    private static function rowXml(int $r, array $columns, array $values, bool $bold, array &$widths): string
    {
        $cells = '';
        foreach ($columns as $i => $c) {
            $value = $values[$i] ?? null;
            if ($value === null || $value === '') {
                continue;
            }
            $type = (string) ($c['type'] ?? 'text');
            $ref = self::ref($i, $r);
            if (in_array($type, ['money', 'number', 'int'], true) && is_numeric($value)) {
                $style = $type === 'int' ? ($bold ? 6 : 3) : ($bold ? 4 : 2);
                $num = $type === 'int' ? (string) (int) round((float) $value) : self::number((float) $value);
                $cells .= '<c r="' . $ref . '" s="' . $style . '"><v>' . $num . '</v></c>';
                $len = strlen(number_format((float) $value, $type === 'int' ? 0 : 2)) + 2;
            } else {
                $text = (string) $value;
                $cells .= self::stringCell($ref, $text, $bold ? 5 : 0);
                $len = mb_strlen($text) + 2;
            }
            $widths[$i] = max($widths[$i] ?? 8, min(50, $len));
        }
        return '<row r="' . $r . '">' . $cells . '</row>';
    }

    private static function stringCell(string $ref, string $text, int $style): string
    {
        $text = mb_substr(self::clean($text), 0, 32000);
        return '<c r="' . $ref . '" t="inlineStr"' . ($style ? ' s="' . $style . '"' : '') . '><is><t xml:space="preserve">' . self::esc($text) . '</t></is></c>';
    }

    private static function number(float $v): string
    {
        $s = rtrim(rtrim(sprintf('%.6F', $v), '0'), '.');
        return $s === '' || $s === '-0' ? '0' : $s;
    }

    private static function clean(string $s): string
    {
        $s = mb_convert_encoding($s, 'UTF-8', 'UTF-8');
        return preg_replace('/[^\x{9}\x{A}\x{D}\x{20}-\x{D7FF}\x{E000}-\x{FFFD}]/u', '', $s) ?? '';
    }

    private static function esc(string $s): string
    {
        return htmlspecialchars($s, ENT_QUOTES | ENT_XML1, 'UTF-8');
    }

    /** Cell reference (0-based column, 1-based row), e.g. ref(0, 1) = A1. */
    public static function ref(int $col, int $row): string
    {
        $name = '';
        $n = $col + 1;
        while ($n > 0) {
            $m = ($n - 1) % 26;
            $name = chr(65 + $m) . $name;
            $n = intdiv($n - 1, 26);
        }
        return $name . $row;
    }

    // -----------------------------------------------------------------
    // Reader
    // -----------------------------------------------------------------
    /**
     * Reads the first sheet of an .xlsx file or a .csv file.
     * Returns a list of rows; each row is a list of trimmed strings.
     * Throws RuntimeException('bad_file' | 'too_many_rows').
     */
    public static function read(string $path, string $extension, int $maxRows = 2000): array
    {
        $extension = strtolower($extension);
        $rows = $extension === 'csv' ? self::readCsv($path, $maxRows) : self::readXlsx($path, $maxRows);
        // Drop fully empty rows at the end
        while ($rows && implode('', end($rows)) === '') {
            array_pop($rows);
        }
        return $rows;
    }

    private static function readCsv(string $path, int $maxRows): array
    {
        $fh = @fopen($path, 'rb');
        if ($fh === false) {
            throw new RuntimeException('bad_file');
        }
        $rows = [];
        $first = true;
        try {
            while (($line = fgetcsv($fh, 0, ',')) !== false) {
                if ($line === [null]) {
                    $rows[] = [];
                    continue;
                }
                $out = [];
                foreach ($line as $cell) {
                    $cell = (string) $cell;
                    if ($first) {
                        $cell = preg_replace('/^\xEF\xBB\xBF/', '', $cell) ?? $cell; // UTF-8 BOM
                        $first = false;
                    }
                    if (!mb_check_encoding($cell, 'UTF-8')) {
                        $cell = mb_convert_encoding($cell, 'UTF-8', 'Windows-1252');
                    }
                    $out[] = trim($cell);
                }
                $rows[] = $out;
                if (count($rows) > $maxRows + 1) {
                    throw new RuntimeException('too_many_rows');
                }
            }
        } finally {
            fclose($fh);
        }
        return $rows;
    }

    private static function readXlsx(string $path, int $maxRows): array
    {
        if (!class_exists('ZipArchive')) {
            throw new RuntimeException('bad_file');
        }
        $zip = new ZipArchive();
        if ($zip->open($path, ZipArchive::RDONLY) !== true) {
            throw new RuntimeException('bad_file');
        }
        try {
            $sheetPath = self::firstSheetPath($zip);
            $shared = self::sharedStrings($zip);
            $xml = self::zipText($zip, $sheetPath);
            if ($xml === null) {
                throw new RuntimeException('bad_file');
            }
            return self::parseSheet($xml, $shared, $maxRows);
        } finally {
            $zip->close();
        }
    }

    private static function zipText(ZipArchive $zip, string $name): ?string
    {
        $stat = $zip->statName($name);
        if ($stat === false) {
            return null;
        }
        if ((int) $stat['size'] > self::MAX_XML_BYTES) {
            throw new RuntimeException('bad_file');
        }
        $data = $zip->getFromName($name);
        return $data === false ? null : $data;
    }

    private static function dom(string $xml): DOMDocument
    {
        $dom = new DOMDocument();
        $previous = libxml_use_internal_errors(true);
        $ok = $dom->loadXML($xml, LIBXML_NONET | LIBXML_COMPACT);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);
        if (!$ok) {
            throw new RuntimeException('bad_file');
        }
        return $dom;
    }

    private static function firstSheetPath(ZipArchive $zip): string
    {
        $workbook = self::zipText($zip, 'xl/workbook.xml');
        $rels = self::zipText($zip, 'xl/_rels/workbook.xml.rels');
        if ($workbook === null) {
            throw new RuntimeException('bad_file');
        }
        $wb = self::dom($workbook);
        $sheets = $wb->getElementsByTagName('sheet');
        if ($sheets->length === 0) {
            throw new RuntimeException('bad_file');
        }
        /** @var DOMElement $first */
        $first = $sheets->item(0);
        $rid = $first->getAttributeNS('http://schemas.openxmlformats.org/officeDocument/2006/relationships', 'id');
        if ($rid !== '' && $rels !== null) {
            foreach (self::dom($rels)->getElementsByTagName('Relationship') as $rel) {
                /** @var DOMElement $rel */
                if ($rel->getAttribute('Id') === $rid) {
                    $target = str_replace('\\', '/', $rel->getAttribute('Target'));
                    $target = str_starts_with($target, '/') ? ltrim($target, '/') : 'xl/' . $target;
                    if (str_contains($target, '..')) {
                        throw new RuntimeException('bad_file');
                    }
                    return $target;
                }
            }
        }
        return 'xl/worksheets/sheet1.xml';
    }

    private static function sharedStrings(ZipArchive $zip): array
    {
        $xml = self::zipText($zip, 'xl/sharedStrings.xml');
        if ($xml === null) {
            return [];
        }
        $out = [];
        $reader = new XMLReader();
        if (!$reader->XML($xml, null, LIBXML_NONET | LIBXML_COMPACT)) {
            throw new RuntimeException('bad_file');
        }
        $current = null;
        $inPhonetic = false;
        while (@$reader->read()) {
            if ($reader->nodeType === XMLReader::ELEMENT) {
                if ($reader->localName === 'si') {
                    $current = '';
                    if ($reader->isEmptyElement) {
                        $out[] = '';
                        $current = null;
                    }
                } elseif ($reader->localName === 'rPh') {
                    $inPhonetic = !$reader->isEmptyElement;
                } elseif ($reader->localName === 't' && $current !== null && !$inPhonetic) {
                    $current .= $reader->readString();
                }
            } elseif ($reader->nodeType === XMLReader::END_ELEMENT) {
                if ($reader->localName === 'rPh') {
                    $inPhonetic = false;
                } elseif ($reader->localName === 'si' && $current !== null) {
                    $out[] = $current;
                    $current = null;
                }
            }
        }
        $reader->close();
        return $out;
    }

    private static function parseSheet(string $xml, array $shared, int $maxRows): array
    {
        $reader = new XMLReader();
        if (!$reader->XML($xml, null, LIBXML_NONET | LIBXML_COMPACT)) {
            throw new RuntimeException('bad_file');
        }
        $rows = [];
        $row = null;
        $rowIndex = 0;
        $cellCol = 0;
        $cellType = '';
        $cellValue = null;
        $nextCol = 0;
        while (@$reader->read()) {
            if ($reader->nodeType === XMLReader::ELEMENT) {
                switch ($reader->localName) {
                    case 'row':
                        $r = (int) $reader->getAttribute('r');
                        $rowIndex = $r > 0 ? $r : $rowIndex + 1;
                        if ($rowIndex > $maxRows + 1) {
                            $reader->close();
                            throw new RuntimeException('too_many_rows');
                        }
                        $row = [];
                        $nextCol = 0;
                        if ($reader->isEmptyElement) {
                            $rows[$rowIndex] = [];
                            $row = null;
                        }
                        break;
                    case 'c':
                        $ref = (string) $reader->getAttribute('r');
                        $cellCol = $ref !== '' ? self::colIndex($ref) : $nextCol;
                        $nextCol = $cellCol + 1;
                        $cellType = (string) $reader->getAttribute('t');
                        $cellValue = '';
                        if ($reader->isEmptyElement && $row !== null) {
                            $row[$cellCol] = '';
                            $cellValue = null;
                        }
                        break;
                    case 'v':
                        if ($cellValue !== null) {
                            $cellValue .= $reader->readString();
                        }
                        break;
                    case 't':
                        if ($cellValue !== null && $cellType === 'inlineStr') {
                            $cellValue .= $reader->readString();
                        }
                        break;
                }
            } elseif ($reader->nodeType === XMLReader::END_ELEMENT) {
                if ($reader->localName === 'c' && $row !== null && $cellValue !== null) {
                    $value = $cellValue;
                    if ($cellType === 's') {
                        $value = $shared[(int) $value] ?? '';
                    } elseif ($cellType === 'b') {
                        $value = $value === '1' ? 'TRUE' : 'FALSE';
                    }
                    $row[$cellCol] = trim((string) $value);
                    $cellValue = null;
                } elseif ($reader->localName === 'row' && $row !== null) {
                    $rows[$rowIndex] = $row;
                    $row = null;
                }
            }
        }
        $reader->close();
        if (!$rows) {
            return [];
        }
        // Fill gaps so every row is a dense list
        $out = [];
        $last = max(array_keys($rows));
        for ($i = 1; $i <= $last; $i++) {
            $cells = $rows[$i] ?? [];
            $dense = [];
            if ($cells) {
                $max = max(array_keys($cells));
                for ($c = 0; $c <= $max; $c++) {
                    $dense[] = (string) ($cells[$c] ?? '');
                }
            }
            $out[] = $dense;
        }
        return $out;
    }

    private static function colIndex(string $ref): int
    {
        $letters = preg_replace('/[^A-Z]/', '', strtoupper($ref)) ?? 'A';
        $n = 0;
        for ($i = 0, $len = strlen($letters); $i < $len; $i++) {
            $n = $n * 26 + (ord($letters[$i]) - 64);
        }
        return max(0, $n - 1);
    }

    /** Converts an Excel date (serial number) or a typed date to Y-m-d. */
    public static function dateValue(string $value): ?string
    {
        $value = trim($value);
        if ($value === '') {
            return null;
        }
        if (preg_match('/^\d{4,5}(\.\d+)?$/', $value)) {
            $days = (int) floor((float) $value);
            if ($days < 20000 || $days > 80000) {
                return null;
            }
            // Excel day 25569 = 1970-01-01
            return gmdate('Y-m-d', ($days - 25569) * 86400);
        }
        if (preg_match('/^(\d{4})-(\d{1,2})-(\d{1,2})/', $value, $m)) {
            $date = sprintf('%04d-%02d-%02d', (int) $m[1], (int) $m[2], (int) $m[3]);
            return valid_date($date) ? $date : null;
        }
        if (preg_match('#^(\d{1,2})/(\d{1,2})/(\d{4})$#', $value, $m)) {
            // Philippine/US style month/day/year
            $date = sprintf('%04d-%02d-%02d', (int) $m[3], (int) $m[1], (int) $m[2]);
            return valid_date($date) ? $date : null;
        }
        return null;
    }
}
