<?php
namespace App\Core;

/**
 * SimplePdf — a tiny, dependency-free PDF generator.
 *
 * Writes the PDF file format directly, so it needs NO external library
 * and NO PHP extensions (no GD, no composer packages). It supports just
 * what an invoice needs: text (with RGB color), lines, filled rects
 * (plain and rounded-corner), the 14 standard PDF fonts (Helvetica
 * family), and multi-page documents with automatic page objects.
 *
 * Coordinates: origin is top-left, measured in points (1/72 inch),
 * which is friendlier than PDF's native bottom-left origin. We flip
 * internally.
 *
 * This is intentionally minimal — it is not a general PDF toolkit, but
 * it is robust and predictable for receipts/invoices.
 */
class SimplePdf
{
    private float $w;              // page width (pt)
    private float $h;              // page height (pt)
    private array $content = [];   // content stream pieces for the CURRENT page
    private array $pages = [];     // finished pages' content streams (strings)
    private array $fonts = [       // standard PDF fonts we expose
        'F1' => 'Helvetica',
        'F2' => 'Helvetica-Bold',
    ];
    /** Embedded JPEG images (added by jpeg()); empty for every PDF that doesn't use them, so output is unchanged. */
    private array $images = [];

    public function __construct(string $size = 'A4')
    {
        // A4 = 595x842 pt; A5 = 420x595 pt; A4L = A4 landscape (842x595) for wide tables
        [$this->w, $this->h] = match ($size) { 'A5' => [420.0, 595.0], 'A4L' => [842.0, 595.0], default => [595.0, 842.0] };
    }

    public function width(): float { return $this->w; }
    public function height(): float { return $this->h; }

    /** Convert a '#rrggbb' hex string to a [r,g,b] triple in 0..1. */
    public static function hexColor(string $hex): array
    {
        $hex = ltrim($hex, '#');
        if (strlen($hex) !== 6) return [0.0, 0.0, 0.0];
        return [
            hexdec(substr($hex, 0, 2)) / 255,
            hexdec(substr($hex, 2, 2)) / 255,
            hexdec(substr($hex, 4, 2)) / 255,
        ];
    }

    /** Finish the current page and start a fresh blank one. */
    public function newPage(): void
    {
        $this->pages[] = implode("\n", $this->content);
        $this->content = [];
    }

    /** Escape text for the PDF string syntax. */
    private function esc(string $s): string
    {
        // PDF standard fonts are Latin-1; map the rupee sign to "Rs."
        $s = str_replace(['₹', '—', '’', '‘', '“', '”'], ['Rs.', '-', "'", "'", '"', '"'], $s);
        $s = @iconv('UTF-8', 'ISO-8859-1//TRANSLIT', $s);
        if ($s === false) $s = '';
        return str_replace(['\\', '(', ')', "\r", "\n"], ['\\\\', '\\(', '\\)', '', ''], $s);
    }

    /** Fill-color operator for a given color (array [r,g,b] 0..1, or null = black). */
    private function fillOp(?array $color): string
    {
        if ($color === null) return '0 g';
        return sprintf('%.3f %.3f %.3f rg', $color[0], $color[1], $color[2]);
    }

    /** Stroke-color operator for a given color (array [r,g,b] 0..1, or null = black). */
    private function strokeOp(?array $color): string
    {
        if ($color === null) return '0 G';
        return sprintf('%.3f %.3f %.3f RG', $color[0], $color[1], $color[2]);
    }

    /** Draw text at (x,y) from top-left. $color = [r,g,b] 0..1, or null for black. */
    public function text(float $x, float $y, string $s, float $size = 10, string $font = 'F1', ?array $color = null): void
    {
        $py = $this->h - $y; // flip to PDF bottom-left origin
        $this->content[] = sprintf(
            "%s BT /%s %.2f Tf %.2f %.2f Td (%s) Tj ET",
            $this->fillOp($color), $font, $size, $x, $py, $this->esc($s)
        );
    }

    /** Right-align text so it ends at x = $right. */
    public function textRight(float $right, float $y, string $s, float $size = 10, string $font = 'F1', ?array $color = null): void
    {
        $width = $this->textWidth($s, $size, $font);
        $this->text($right - $width, $y, $s, $size, $font, $color);
    }

    /** Center text around x = $center. */
    public function textCenter(float $center, float $y, string $s, float $size = 10, string $font = 'F1', ?array $color = null): void
    {
        $width = $this->textWidth($s, $size, $font);
        $this->text($center - $width / 2, $y, $s, $size, $font, $color);
    }

    /** Approximate text width (Helvetica avg metrics) — good enough for layout. */
    public function textWidth(string $s, float $size, string $font = 'F1'): float
    {
        // average glyph width factor; bold a touch wider
        $factor = ($font === 'F2') ? 0.56 : 0.52;
        return strlen($this->esc($s)) * $size * $factor;
    }

    /** Horizontal/vertical line. $color = [r,g,b] 0..1, or null for black. */
    public function line(float $x1, float $y1, float $x2, float $y2, float $w = 0.5, ?array $color = null): void
    {
        $this->content[] = sprintf(
            "%s %.2f w %.2f %.2f m %.2f %.2f l S",
            $this->strokeOp($color), $w, $x1, $this->h - $y1, $x2, $this->h - $y2
        );
    }

    /**
     * Filled rectangle. $fill accepts a gray level (0..1 float, legacy) or an
     * [r,g,b] 0..1 array.
     */
    public function rect(float $x, float $y, float $w, float $h, $fill = 0.95): void
    {
        $color = is_array($fill) ? $fill : [$fill, $fill, $fill];
        $this->content[] = sprintf(
            "%s %.2f %.2f %.2f %.2f re f",
            $this->fillOp($color), $x, $this->h - $y - $h, $w, $h
        );
    }

    /**
     * Filled rectangle with rounded corners — used for the brand badge and
     * subtle tinted sections. $fill accepts a gray level or an [r,g,b] array.
     */
    public function roundedRect(float $x, float $y, float $w, float $h, float $r, $fill = 0.95): void
    {
        $color = is_array($fill) ? $fill : [$fill, $fill, $fill];
        $r = max(0.0, min($r, min($w, $h) / 2));
        $k = 0.5522847498; // Bezier magic number for a quarter-circle arc

        // All points given in top-left/y-down space, then flipped to PDF space.
        $p = fn(float $px, float $py) => sprintf('%.2f %.2f', $px, $this->h - $py);

        $ops = [];
        $ops[] = $this->fillOp($color);
        $ops[] = $p($x + $r, $y) . ' m';
        $ops[] = $p($x + $w - $r, $y) . ' l';
        $ops[] = $p($x + $w - $r + $k * $r, $y) . ' ' . $p($x + $w, $y + $r - $k * $r) . ' ' . $p($x + $w, $y + $r) . ' c';
        $ops[] = $p($x + $w, $y + $h - $r) . ' l';
        $ops[] = $p($x + $w, $y + $h - $r + $k * $r) . ' ' . $p($x + $w - $r + $k * $r, $y + $h) . ' ' . $p($x + $w - $r, $y + $h) . ' c';
        $ops[] = $p($x + $r, $y + $h) . ' l';
        $ops[] = $p($x + $r - $k * $r, $y + $h) . ' ' . $p($x, $y + $h - $r + $k * $r) . ' ' . $p($x, $y + $h - $r) . ' c';
        $ops[] = $p($x, $y + $r) . ' l';
        $ops[] = $p($x, $y + $r - $k * $r) . ' ' . $p($x + $r - $k * $r, $y) . ' ' . $p($x + $r, $y) . ' c';
        $ops[] = 'f';
        $this->content[] = implode(' ', $ops);
    }

    /**
     * Place a baseline/progressive JPEG (RGB or greyscale) at (x,y) top-left, scaled to w x h points.
     * JPEG data is embedded as-is (DCTDecode) — no GD or other extension needed. Returns false (and draws
     * nothing) for anything that isn't a usable JPEG, so a bad photo never breaks a document.
     */
    public function jpeg(string $bytes, float $x, float $y, float $w, float $h): bool
    {
        $info = @getimagesizefromstring($bytes);
        if (!$info || ($info[2] ?? 0) !== IMAGETYPE_JPEG) return false;
        $channels = (int)($info['channels'] ?? 3);
        if ($channels !== 3 && $channels !== 1) return false; // CMYK not supported
        $name = 'Im' . (count($this->images) + 1);
        $this->images[$name] = ['data' => $bytes, 'w' => (int)$info[0], 'h' => (int)$info[1], 'cs' => $channels === 1 ? 'DeviceGray' : 'DeviceRGB'];
        $this->content[] = sprintf('q %.2f 0 0 %.2f %.2f %.2f cm /%s Do Q', $w, $h, $x, $this->h - $y - $h, $name);
        return true;
    }

    /** Assemble the final PDF bytes (single- or multi-page). */
    public function output(): string
    {
        $this->pages[] = implode("\n", $this->content);
        $pageCount = count($this->pages);

        $objs = [];
        // 1: Catalog, 2: Pages, then 2 objs per page (Page, Contents), then fonts.
        $objs[1] = "<< /Type /Catalog /Pages 2 0 R >>";

        $kids = [];
        $pageObjNum = 3;
        foreach ($this->pages as $stream) {
            $kids[] = "$pageObjNum 0 R";
            $pageObjNum += 2; // each page reserves 2 object numbers (Page, Contents)
        }

        $fontObjNum = $pageObjNum;
        $fontRefs = '';
        $fontObjs = [];
        foreach ($this->fonts as $alias => $base) {
            $fontRefs .= "/$alias $fontObjNum 0 R ";
            $fontObjs[$fontObjNum] = "<< /Type /Font /Subtype /Type1 /BaseFont /$base /Encoding /WinAnsiEncoding >>";
            $fontObjNum++;
        }

        $objs[2] = "<< /Type /Pages /Kids [" . implode(' ', $kids) . "] /Count $pageCount >>";

        // Image XObjects (only when jpeg() was used — otherwise nothing below changes the output)
        $xobjRefs = '';
        $imgNum = $fontObjNum;
        foreach ($this->images as $name => $img) {
            $xobjRefs .= "/$name $imgNum 0 R ";
            $fontObjs[$imgNum] = sprintf("<< /Type /XObject /Subtype /Image /Width %d /Height %d /ColorSpace /%s /BitsPerComponent 8 /Filter /DCTDecode /Length %d >>\nstream\n",
                $img['w'], $img['h'], $img['cs'], strlen($img['data'])) . $img['data'] . "\nendstream";
            $imgNum++;
        }
        $xobjDict = $xobjRefs !== '' ? ' /XObject << ' . $xobjRefs . '>>' : '';

        $num = 3;
        foreach ($this->pages as $stream) {
            $contentObjNum = $num + 1;
            $objs[$num] = sprintf(
                "<< /Type /Page /Parent 2 0 R /MediaBox [0 0 %.2f %.2f] /Resources << /Font << %s>>%s >> /Contents %d 0 R >>",
                $this->w, $this->h, $fontRefs, $xobjDict, $contentObjNum
            );
            $objs[$contentObjNum] = "<< /Length " . strlen($stream) . " >>\nstream\n" . $stream . "\nendstream";
            $num += 2;
        }
        foreach ($fontObjs as $n => $o) $objs[$n] = $o;

        // serialise with xref
        ksort($objs);
        $pdf = "%PDF-1.4\n";
        $offsets = [];
        foreach ($objs as $onum => $body) {
            $offsets[$onum] = strlen($pdf);
            $pdf .= "$onum 0 obj\n$body\nendobj\n";
        }
        $xrefPos = strlen($pdf);
        $count = count($objs) + 1;
        $pdf .= "xref\n0 $count\n0000000000 65535 f \n";
        for ($i = 1; $i < $count; $i++) {
            $pdf .= sprintf("%010d 00000 n \n", $offsets[$i]);
        }
        $pdf .= "trailer\n<< /Size $count /Root 1 0 R >>\nstartxref\n$xrefPos\n%%EOF";
        return $pdf;
    }
}
