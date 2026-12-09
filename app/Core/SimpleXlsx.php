<?php
namespace App\Core;

/**
 * SimpleXlsx — writes a real .xlsx (Office Open XML) with ONE sheet, using no
 * library and no PHP extension: the ZIP container is written by hand in
 * "stored" mode (ZipArchive is not installed on every host — it isn't on this
 * project's dev PHP — and pure PHP works everywhere).
 *
 * Rows are streamed into a temp file, so memory stays flat however many rows
 * there are; only the finished sheet is read back once, in chunks, when the
 * archive is assembled. Numbers are real numbers (right-aligned, #,##0.00,
 * summable in Excel); text is stored as inline strings, which Excel never
 * evaluates as formulas, so a customer name like "=HYPERLINK(...)" is inert.
 * The header row is bold and frozen.
 */
final class SimpleXlsx
{
    private $tmp;
    private int $row = 0;
    private array $colTypes = [];
    private array $widths = [];
    private int $cols = 0;

    /** @param array<int,array{label:string,type:string}> $columns type: text|num|pct */
    public function __construct(private array $columns, private string $sheetName = 'Report')
    {
        $this->cols = count($columns);
        foreach ($columns as $i => $c) { $this->colTypes[$i] = $c['type'] ?? 'text'; $this->widths[$i] = max(9, mb_strlen($c['label']) + 2); }
        // php://temp: kept in memory up to 8 MB, then spills to the system temp file on its own — no path to choose or fail on.
        $this->tmp = fopen('php://temp/maxmemory:8388608', 'w+b');
        $this->writeRow(array_column($columns, 'label'), true, true);
    }

    public function __destruct()
    {
        if (is_resource($this->tmp)) fclose($this->tmp);
    }

    public static function colName(int $i): string
    {
        $s = '';
        for ($i++; $i > 0; $i = intdiv($i - 1, 26)) $s = chr(65 + ($i - 1) % 26) . $s;
        return $s;
    }

    private static function x(string $s): string
    {
        // strip control characters that are illegal in XML 1.0, then escape
        $s = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F]/u', '', $s) ?? '';
        return htmlspecialchars($s, ENT_XML1 | ENT_QUOTES, 'UTF-8');
    }

    public function addRow(array $values, bool $bold = false): void { $this->writeRow($values, $bold, false); }

    public function rowCount(): int { return $this->row - 1; }

    private function writeRow(array $values, bool $bold, bool $header): void
    {
        $this->row++;
        $r = $this->row;
        $x = '<row r="' . $r . '">';
        for ($i = 0; $i < $this->cols; $i++) {
            $v = $values[$i] ?? null;
            $ref = self::colName($i) . $r;
            if ($v === null || $v === '') { continue; }
            $type = $this->colTypes[$i];
            if (!$header && ($type === 'num' || $type === 'pct') && is_numeric($v)) {
                $x .= '<c r="' . $ref . '" s="' . ($bold ? 3 : 2) . '"><v>' . (0 + $v) . '</v></c>';
                $this->widths[$i] = max($this->widths[$i], strlen((string)$v) + 2);
            } else {
                $s = (string)$v;
                $x .= '<c r="' . $ref . '" t="inlineStr"' . ($bold ? ' s="1"' : '') . '><is><t xml:space="preserve">' . self::x($s) . '</t></is></c>';
                $this->widths[$i] = min(48, max($this->widths[$i], mb_strlen($s) + 2));
            }
        }
        fwrite($this->tmp, $x . '</row>');
    }

    /** Write the finished workbook to a file path. */
    public function save(string $path): void
    {
        $out = fopen($path, 'wb');
        $this->write($out);
        fclose($out);
    }

    /** Write the finished workbook to any writable stream (a file, php://output, php://temp). */
    public function write($out): void
    {
        $cols = '';
        foreach ($this->widths as $i => $w) $cols .= '<col min="' . ($i + 1) . '" max="' . ($i + 1) . '" width="' . min(50, $w) . '" customWidth="1"/>';
        $head = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
            . '<sheetViews><sheetView workbookViewId="0"><pane ySplit="1" topLeftCell="A2" activePane="bottomLeft" state="frozen"/></sheetView></sheetViews>'
            . '<cols>' . $cols . '</cols><sheetData>';
        $tail = '</sheetData></worksheet>';

        $files = [
            '[Content_Types].xml' => '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"><Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/><Default Extension="xml" ContentType="application/xml"/><Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/><Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/><Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/></Types>',
            '_rels/.rels' => '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/></Relationships>',
            'xl/workbook.xml' => '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships"><sheets><sheet name="' . self::x(mb_substr(preg_replace('/[\\\\\/?*\[\]:]/u', ' ', $this->sheetName), 0, 31)) . '" sheetId="1" r:id="rId1"/></sheets></workbook>',
            'xl/_rels/workbook.xml.rels' => '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/><Relationship Id="rId2" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/></Relationships>',
            'xl/styles.xml' => '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><numFmts count="1"><numFmt numFmtId="164" formatCode="#,##0.00"/></numFmts><fonts count="2"><font><sz val="11"/><name val="Calibri"/></font><font><b/><sz val="11"/><name val="Calibri"/></font></fonts><fills count="2"><fill><patternFill patternType="none"/></fill><fill><patternFill patternType="gray125"/></fill></fills><borders count="1"><border><left/><right/><top/><bottom/><diagonal/></border></borders><cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs><cellXfs count="4"><xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0"/><xf numFmtId="0" fontId="1" fillId="0" borderId="0" xfId="0" applyFont="1"/><xf numFmtId="164" fontId="0" fillId="0" borderId="0" xfId="0" applyNumberFormat="1"/><xf numFmtId="164" fontId="1" fillId="0" borderId="0" xfId="0" applyNumberFormat="1" applyFont="1"/></cellXfs></styleSheet>',
        ];

        $central = ''; $offset = 0; $n = 0;
        $sheetStream = $this->tmp;
        $put = function (string $name, ?string $data = null, $src = null, string $prefix = '', string $suffix = '') use ($out, &$central, &$offset, &$n) {
            // stored (no compression). CRC/size are computed first so no data descriptor is needed.
            $crcCtx = hash_init('crc32b');
            hash_update($crcCtx, $prefix);
            $size = strlen($prefix) + strlen($suffix);
            if ($data !== null) { hash_update($crcCtx, $data); $size += strlen($data); }
            if ($src !== null) { rewind($src); while (!feof($src)) { $chunk = fread($src, 1 << 20); if ($chunk === false || $chunk === '') break; hash_update($crcCtx, $chunk); $size += strlen($chunk); } }
            hash_update($crcCtx, $suffix);
            $crc = hexdec(hash_final($crcCtx));
            $nameLen = strlen($name);
            $hdr = pack('VvvvvvVVVvv', 0x04034b50, 20, 0x0800, 0, 0, 0x21, $crc, $size, $size, $nameLen, 0);
            fwrite($out, $hdr . $name);
            fwrite($out, $prefix);
            if ($data !== null) fwrite($out, $data);
            if ($src !== null) { rewind($src); while (!feof($src)) { $chunk = fread($src, 1 << 20); if ($chunk === false || $chunk === '') break; fwrite($out, $chunk); } }
            fwrite($out, $suffix);
            $central .= pack('VvvvvvvVVVvvvvvVV', 0x02014b50, 20, 20, 0x0800, 0, 0, 0x21, $crc, $size, $size, $nameLen, 0, 0, 0, 0, 0, $offset) . $name;
            $offset += strlen($hdr) + $nameLen + $size;
            $n++;
        };
        foreach ($files as $name => $data) $put($name, $data);
        $put('xl/worksheets/sheet1.xml', null, $sheetStream, $head, $tail);
        fwrite($out, $central);
        fwrite($out, pack('VvvvvVVv', 0x06054b50, 0, 0, $n, $n, strlen($central), $offset, 0));
    }
}
