<?php
namespace App\Core;

/**
 * Renders a subscription payment receipt into a PDF using SimplePdf.
 * Minimal and dependency-free (SimplePdf only), in the platform's teal
 * branding/visual language (rounded tint cards, filled totals band).
 */
class SubscriptionReceiptPdf
{
    /**
     * @param array $data {
     *   app_name: string, pharmacy_name: string, plan_name: string,
     *   purchase_date: string ('Y-m-d H:i:s'), starts_on: string ('Y-m-d'),
     *   ends_on: string ('Y-m-d'), amount: float, status: string,
     *   transaction_id: string,
     *   receipt_no?: ?string, gst_rate_applied?: ?float,
     *   gst_taxable_value?: ?float, gst_amount?: ?float,
     *   platform_gstin?: ?string, platform_business_name?: ?string,
     *   platform_address?: ?string
     * }
     * @return string PDF bytes
     */
    public static function render(array $data): string
    {
        $pdf = new SimplePdf('A5');
        $W = $pdf->width();
        $margin = 30;
        $right = $W - $margin;

        $teal      = SimplePdf::hexColor('#0f766e');
        $tealDark  = SimplePdf::hexColor('#0a4f49');
        $tealTint  = SimplePdf::hexColor('#eaf5f3');
        $rowTint   = SimplePdf::hexColor('#f5faf9');
        $ink       = SimplePdf::hexColor('#13221f');
        $muted     = SimplePdf::hexColor('#5c6b68');
        $border    = SimplePdf::hexColor('#dbe8e5');
        $white     = [1.0, 1.0, 1.0];

        $y = 38;

        // ---- Header: platform identity + document title ----
        $pdf->text($margin, $y, $data['app_name'] ?? 'JentricPharma', 14.5, 'F2', $ink);
        $pdf->textRight($right, $y - 8, 'SUBSCRIPTION RECEIPT', 10, 'F2', $tealDark);
        if (!empty($data['receipt_no'])) {
            $pdf->textRight($right, $y + 6, 'Receipt #' . $data['receipt_no'], 8.5, 'F1', $muted);
            $y += 10;
        }
        if (!empty($data['pharmacy_name'])) {
            $pdf->textRight($right, $y + 6, $data['pharmacy_name'], 8.5, 'F1', $muted);
        }
        $y += 14;
        $pdf->line($margin, $y, $right, $y, 1.1, $teal);
        $y += 16;

        // ---- Platform business-details block (Stage 3 — only shown when a
        // business name/GSTIN/address is actually configured; older
        // receipts and installs that never set platform.gst.* render
        // exactly as before, with no empty block) ----
        $hasPlatformBlock = !empty($data['platform_business_name']) || !empty($data['platform_gstin']) || !empty($data['platform_address']);
        if ($hasPlatformBlock) {
            if (!empty($data['platform_business_name'])) {
                $pdf->text($margin, $y, $data['platform_business_name'], 8.5, 'F2', $ink);
                $y += 11;
            }
            if (!empty($data['platform_gstin'])) {
                $pdf->text($margin, $y, 'GSTIN: ' . $data['platform_gstin'], 7.5, 'F1', $muted);
                $y += 10;
            }
            if (!empty($data['platform_address'])) {
                $pdf->text($margin, $y, $data['platform_address'], 7.5, 'F1', $muted);
                $y += 10;
            }
            $y += 6;
        }

        // ---- Meta card: purchase date + transaction ref ----
        $cardH = 34;
        $pdf->roundedRect($margin, $y, $right - $margin, $cardH, 8, $tealTint);
        $pdf->text($margin + 10, $y + 15, 'Purchase date', 7, 'F1', $teal);
        $pdf->text($margin + 10, $y + 27, date('d M Y, H:i', strtotime($data['purchase_date'] ?? 'now')), 9, 'F2', $ink);
        $pdf->textRight($right - 10, $y + 15, 'Transaction ref', 7, 'F1', $teal);
        $pdf->textRight($right - 10, $y + 27, (string)($data['transaction_id'] ?? '—'), 9, 'F2', $ink);
        $y += $cardH + 16;

        // ---- Details table ----
        $status = ucfirst($data['status'] ?? 'paid');
        $rows = [
            ['Plan', $data['plan_name'] ?? '—'],
            ['Subscription start', $data['starts_on'] ?? '—'],
            ['Subscription expiry', $data['ends_on'] ?? '—'],
        ];
        $rowH = 20;
        foreach ($rows as $i => [$label, $val]) {
            if ($i % 2 === 0) {
                $pdf->rect($margin, $y, $right - $margin, $rowH, $rowTint);
            }
            $pdf->text($margin + 10, $y + 14, $label, 8.5, 'F1', $muted);
            $pdf->textRight($right - 10, $y + 14, (string)$val, 9, 'F2', $ink);
            $y += $rowH;
        }

        // Payment status chip, right-aligned on its own row
        $pdf->text($margin + 10, $y + 14, 'Payment status', 8.5, 'F1', $muted);
        $chipW = $pdf->textWidth($status, 8, 'F2') + 16;
        $pdf->roundedRect($right - $chipW, $y + 2, $chipW, 15, 6, $tealTint);
        $pdf->textCenter($right - $chipW / 2, $y + 13, $status, 8, 'F2', $tealDark);
        $y += $rowH + 10;

        // ---- GST breakdown (Stage 3) — only when this payment actually has
        // a snapshotted taxable/GST amount (GST was enabled at the time it
        // was issued). Older/legacy receipts have neither field set and
        // fall straight through to the single "AMOUNT PAID" band below,
        // exactly as this document always rendered before. ----
        $hasGst = isset($data['gst_taxable_value'], $data['gst_amount'])
            && $data['gst_taxable_value'] !== null && $data['gst_amount'] !== null;
        if ($hasGst) {
            $gstRows = [
                ['Taxable value', 'Rs.' . number_format((float)$data['gst_taxable_value'], 2)],
                ['GST (' . rtrim(rtrim(number_format((float)($data['gst_rate_applied'] ?? 0), 2), '0'), '.') . '%)', 'Rs.' . number_format((float)$data['gst_amount'], 2)],
            ];
            foreach ($gstRows as $i => [$label, $val]) {
                if ($i % 2 === 0) {
                    $pdf->rect($margin, $y, $right - $margin, $rowH, $rowTint);
                }
                $pdf->text($margin + 10, $y + 14, $label, 8.5, 'F1', $muted);
                $pdf->textRight($right - 10, $y + 14, (string)$val, 9, 'F2', $ink);
                $y += $rowH;
            }
            $y += 10;
        }

        // ---- Amount paid — filled "grand total" band ----
        $pdf->roundedRect($margin, $y, $right - $margin, 34, 8, $teal);
        $pdf->text($margin + 12, $y + 21, $hasGst ? 'TOTAL PAID' : 'AMOUNT PAID', 10.5, 'F2', $white);
        $pdf->textRight($right - 12, $y + 22, 'Rs.' . number_format((float)($data['amount'] ?? 0), 2), 14, 'F2', $white);
        $y += 34 + 22;

        // ---- Footer ----
        $pdf->line($margin, $y, $right, $y, 0.75, $border);
        $y += 16;
        $pdf->textCenter(($margin + $right) / 2, $y, 'Thank you for your subscription.', 9, 'F2', $tealDark);
        $y += 12;
        $pdf->textCenter(($margin + $right) / 2, $y, 'This is a computer-generated receipt and needs no signature.', 7, 'F1', $muted);

        return $pdf->output();
    }
}
