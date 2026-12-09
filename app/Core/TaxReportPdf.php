<?php
namespace App\Core;

/**
 * Tax & GST report as an A4-LANDSCAPE PDF, drawn from the neutral dataset that
 * TaxReportService::exportDataset() returns — the same queries as the on-screen
 * tab, so the PDF can only equal the screen. Header + filter summary on page 1,
 * table header repeated on every page, "Page x of y", totals row at the end.
 *
 * The page count is computed up front from the row count (fixed row height), so
 * no second pass over a streamed result is needed. A hard row cap protects the
 * server: past it the caller is told to narrow the filters or use CSV / Excel.
 * Text is searchable (real PDF text, standard fonts).
 */
final class TaxReportPdf
{
    public const MAX_ROWS = 4000;
    private const W = 842.0, H = 595.0, M = 28.0, ROW = 13.0, HEAD = 15.0;

    /** relative column widths by key; anything else falls back on its type */
    private const WEIGHT = [
        'date' => 46, 'invoice_no' => 58, 'billing_type' => 42, 'customer_name' => 92, 'customer_gst_number' => 88, 'seller_gstin' => 88,
        'hsn_code' => 44, 'medicine_name' => 104, 'gst_pct' => 30, 'payment_status' => 42, 'qty' => 34,
    ];

    /**
     * @param array $ds   exportDataset() result
     * @param array $meta ['business','gstin','period','filters','generated']
     * @throws \LengthException when the dataset is larger than MAX_ROWS
     */
    public static function render(array $ds, array $meta): string
    {
        if ($ds['count'] > self::MAX_ROWS) {
            throw new \LengthException('This report has ' . number_format($ds['count']) . ' rows — too many for a PDF (limit ' . number_format(self::MAX_ROWS) . '). Narrow the filters, or download CSV / Excel instead.');
        }
        $p = new SimplePdf('A4L');
        $W = self::W; $M = self::M; $R = $W - $M; $ink = [0.1, 0.1, 0.1]; $muted = [0.42, 0.42, 0.42];
        $cols = $ds['columns'];

        $weights = array_map(fn($c) => self::WEIGHT[$c['key']] ?? ($c['type'] === 'text' ? 60 : 50), $cols);
        $scale = ($R - $M) / array_sum($weights);
        $x = $M; $cx = [];
        foreach ($cols as $i => $c) { $w = $weights[$i] * $scale; $cx[$i] = ['x' => $x, 'w' => $w, 'right' => $c['type'] !== 'text']; $x += $w; }

        $headerH1 = 62.0; $headerHn = 26.0; $footerH = 26.0;
        $startFirst = $M + $headerH1 - 24 + self::HEAD;   // y where data rows begin on page 1
        $startNext = $M + $headerHn - 10 + self::HEAD;    // ... and on continuation pages
        $limit = self::H - $footerH;

        // The row count is capped, so buffer the rows and count pages by running the very same
        // layout arithmetic (no estimate), which lets every page say "Page x of y" correctly.
        $rows = is_array($ds['rows']) ? $ds['rows'] : iterator_to_array($ds['rows'], false);
        $total = 1; $yy = $startFirst;
        foreach ($rows as $_) { if ($yy + self::ROW > $limit) { $total++; $yy = $startNext; } $yy += self::ROW; }
        if (!$rows) $yy += 30;
        if ($ds['totals'] && $yy + self::ROW > $limit) $total++;

        $fit = function (string $s, float $w, float $size, string $font = 'F1') use ($p) {
            $s = trim($s);
            if ($p->textWidth($s, $size, $font) <= $w) return $s;
            while ($s !== '' && $p->textWidth($s . '..', $size, $font) > $w) $s = mb_substr($s, 0, -1);
            return $s . '..';
        };
        $fmt = function ($v, string $type) {
            if ($v === null || $v === '') return '';
            if ($type === 'num') return is_numeric($v) ? number_format((float)$v, 2) : (string)$v;
            return (string)$v;
        };
        $pageNo = 1;
        $y = 0.0;
        $rowsOnPage = 0;

        $drawHead = function (bool $first) use ($p, $ds, $meta, $ink, $muted, $M, $R, $headerH1, $headerHn, &$y, $cx, $cols) {
            if ($first) {
                $p->text($M, $M + 10, $ds['title'], 14, 'F2', $ink);
                $p->textRight($R, $M + 10, $meta['business'] ?? '', 9, 'F2', $ink);
                $p->text($M, $M + 23, 'Period: ' . ($meta['period'] ?? ''), 8, 'F1', $ink);
                $p->textRight($R, $M + 23, isset($meta['gstin']) && $meta['gstin'] !== '' ? 'GSTIN: ' . $meta['gstin'] : '', 8, 'F1', $ink);
                $p->text($M, $M + 34, 'Filters: ' . ($meta['filters'] ?? ''), 7.5, 'F1', $muted);
                $p->textRight($R, $M + 34, 'Generated ' . ($meta['generated'] ?? ''), 7, 'F1', $muted);
                $y = $M + $headerH1 - 24;
            } else {
                $p->text($M, $M + 10, $ds['title'] . ' (continued)', 9, 'F2', $ink);
                $y = $M + $headerHn - 10;
            }
            $p->rect($M, $y, $R - $M, self::HEAD, 0.9);
            foreach ($cols as $i => $c) {
                $t = $c['label']; $w = $cx[$i]['w'] - 3;
                if ($cx[$i]['right']) $p->textRight($cx[$i]['x'] + $cx[$i]['w'] - 2, $y + 10.5, $t, 6.6, 'F2', $ink);
                else $p->text($cx[$i]['x'] + 2, $y + 10.5, $t, 6.6, 'F2', $ink);
            }
            $p->line($M, $y + self::HEAD, $R, $y + self::HEAD, 0.6, $ink);
            $y += self::HEAD;
        };
        $footer = function () use ($p, $R, $M, &$pageNo, $total, $muted, $meta) {
            $p->line($M, self::H - 24, $R, self::H - 24, 0.4, $muted);
            $p->text($M, self::H - 13, ($meta['business'] ?? '') . ' · Tax & GST report · computed from this platform\'s invoice records; not a filed return', 6.3, 'F1', $muted);
            $p->textRight($R, self::H - 13, 'Page ' . $pageNo . ' of ' . $total, 7, 'F1', $muted);
        };
        $drawRow = function (array $r, bool $bold) use ($p, $cx, $cols, $fit, $fmt, $ink, &$y) {
            foreach ($cols as $i => $c) {
                $s = $fit($fmt($r[$c['key']] ?? '', $c['type']), $cx[$i]['w'] - 4, 6.8, $bold ? 'F2' : 'F1');
                if ($s === '') continue;
                if ($cx[$i]['right']) $p->textRight($cx[$i]['x'] + $cx[$i]['w'] - 2, $y + 9.2, $s, 6.8, $bold ? 'F2' : 'F1', $ink);
                else $p->text($cx[$i]['x'] + 2, $y + 9.2, $s, 6.8, $bold ? 'F2' : 'F1', $ink);
            }
            $y += self::ROW;
        };

        $drawHead(true);
        $newPageIfFull = function () use (&$y, $limit, $footer, $p, &$pageNo, $drawHead) {
            if ($y + self::ROW > $limit) { $footer(); $p->newPage(); $pageNo++; $drawHead(false); }
        };
        $n = 0;
        foreach ($rows as $r) {
            $newPageIfFull();
            $drawRow($r, false);
            $p->line($M, $y, $R, $y, 0.2, [0.8, 0.8, 0.8]);
            $n++;
        }
        if ($n === 0) {
            $p->textCenter(($M + $R) / 2, $y + 22, 'No rows match these filters.', 9, 'F1', $muted);
            $y += 30;
        }
        if ($ds['totals']) {
            $newPageIfFull();
            $p->line($M, $y, $R, $y, 0.8, $ink);
            $drawRow($ds['totals'], true);
        }
        $footer();
        return $p->output();
    }
}
