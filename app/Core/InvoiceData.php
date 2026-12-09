<?php
namespace App\Core;

use App\Models\PharmacyProfile;

/**
 * One normalized description of a saved invoice, built ONLY from what was stored
 * on the sale at the time (sales + sale_items snapshots) plus the pharmacy's
 * own configured details. The A4 PDF, the A4 print page and the 58mm/80mm
 * thermal receipts all render from this array, so they can never disagree with
 * each other or with the tax report (which reads the same sale_items columns).
 *
 * Nothing is invented: every optional block (buyer GSTIN, ship-to, bank, UPI,
 * terms, signatory, MRP, free quantity…) is null/false unless it really exists.
 */
final class InvoiceData
{
    public static function build(array $sale, array $pharmacy, array $platform = []): array
    {
        $states = PharmacyProfile::STATES;
        $isDist = ($sale['billing_type'] ?? 'retail') === 'distributor';
        $sellerState = $pharmacy['state_code'] ?? null;

        $rows = [];
        $anyFree = $anyMrp = $anyBatch = false;
        $taxRates = [];
        foreach ($sale['items'] as $i => $it) {
            $upp = max(1, (int)($it['units_per_pack'] ?? 1));
            $qty = (int)$it['qty_units'];
            $free = (int)($it['free_qty_units'] ?? 0);
            // Show quantities in packs when they divide evenly (the way distributors read them);
            // otherwise in loose base units so nothing is ever rounded.
            $inPacks = $upp > 1 && $qty % $upp === 0 && $free % $upp === 0;
            $mrp = $it['mrp_pack'] !== null && $it['mrp_pack'] !== '' ? (float)$it['mrp_pack'] : null;
            $taxable = round((float)$it['line_subtotal'] - (float)$it['discount_amt'], 2);
            $rows[] = [
                'no' => $i + 1,
                'name' => (string)$it['medicine_name'],
                'sub' => trim(implode(' · ', array_filter([$it['generic_name'] ?? null, $it['manufacturer'] ?? null]))),
                'hsn' => (string)($it['hsn_code'] ?? ''),
                'pack' => $upp > 1 ? $upp . "'s" : '',
                'batch' => (string)($it['batch_no'] ?? ''),
                'expiry' => !empty($it['expiry_date']) ? date('m/y', strtotime($it['expiry_date'])) : '',
                'qty' => $inPacks ? $qty / $upp : $qty,
                'free' => $free > 0 ? ($inPacks ? $free / $upp : $free) : 0,
                'qty_unit' => $inPacks ? '' : ($upp > 1 ? 'loose' : ''),
                'mrp' => $mrp,
                'rate' => round((float)$it['unit_price'] * ($inPacks ? $upp : 1), 2),
                'disc_pct' => (float)$it['discount_pct'],
                'taxable' => $taxable,
                'gst_pct' => (float)$it['gst_pct'],
                'cgst' => (float)$it['cgst_amt'], 'sgst' => (float)$it['sgst_amt'], 'igst' => (float)$it['igst_amt'],
                'total' => (float)$it['line_total'],
            ];
            $anyFree = $anyFree || $free > 0;
            $anyMrp = $anyMrp || $mrp !== null;
            $anyBatch = $anyBatch || ($it['batch_no'] ?? '') !== '';
            $k = sprintf('%08.2f', (float)$it['gst_pct']);
            $taxRates[$k] ??= ['gst_pct' => (float)$it['gst_pct'], 'taxable' => 0.0, 'cgst' => 0.0, 'sgst' => 0.0, 'igst' => 0.0, 'tax' => 0.0];
            $taxRates[$k]['taxable'] += $taxable;
            $taxRates[$k]['cgst'] += (float)$it['cgst_amt']; $taxRates[$k]['sgst'] += (float)$it['sgst_amt'];
            $taxRates[$k]['igst'] += (float)$it['igst_amt']; $taxRates[$k]['tax'] += (float)$it['gst_amt'];
        }
        ksort($taxRates);
        $gstSummary = array_map(fn($r) => array_map(fn($v) => is_float($v) ? round($v, 2) : $v, $r), array_values($taxRates));

        $buyerGst = trim((string)($sale['customer_gst_number'] ?? ''));
        $buyerStateCode = trim((string)($sale['customer_state_code'] ?? '')) ?: ($buyerGst !== '' ? substr($buyerGst, 0, 2) : '');
        $buyer = [
            'name' => trim((string)($sale['customer_name'] ?? '')),
            'phone' => trim((string)($sale['customer_phone'] ?? '')),
            'address' => trim((string)($sale['customer_address'] ?? '')),
            'gstin' => $buyerGst,
            'reg_no' => trim((string)($sale['customer_registration_no'] ?? '')),
            'state' => $buyerStateCode !== '' ? ($states[$buyerStateCode] ?? '') : '',
            'state_code' => $buyerStateCode,
            'pin' => trim((string)($sale['customer_pin'] ?? '')),
        ];
        $ship = null;
        if (trim((string)($sale['ship_to_name'] ?? '')) !== '' || trim((string)($sale['ship_to_address'] ?? '')) !== '') {
            $sc = trim((string)($sale['ship_to_state_code'] ?? ''));
            $ship = [
                'name' => trim((string)($sale['ship_to_name'] ?? '')), 'address' => trim((string)($sale['ship_to_address'] ?? '')),
                'state' => $sc !== '' ? ($states[$sc] ?? '') : '', 'state_code' => $sc, 'pin' => trim((string)($sale['ship_to_pin'] ?? '')),
            ];
        }

        $hasBank = trim((string)($pharmacy['bank_name'] ?? '')) !== '' || trim((string)($pharmacy['bank_account_no'] ?? '')) !== '';
        $bank = $hasBank ? array_filter([
            'Bank' => $pharmacy['bank_name'] ?? '', 'Account name' => $pharmacy['bank_account_name'] ?? '',
            'Account no.' => $pharmacy['bank_account_no'] ?? '', 'IFSC' => $pharmacy['bank_ifsc'] ?? '', 'Branch' => $pharmacy['bank_branch'] ?? '',
        ], fn($v) => trim((string)$v) !== '') : null;
        $upi = trim((string)($pharmacy['upi_id'] ?? ''));

        $grand = (float)$sale['grand_total'];
        // Every printed figure must foot to the grand total. Lines are rounded one by one while the
        // printed components (gross, discount, GST) are rounded as sums, so they can differ by a few
        // paise; the single 'Round off' line absorbs exactly that plus any whole-rupee rounding.
        $taxableAmt = round((float)$sale['subtotal'] - (float)$sale['discount_total'], 2);
        $reconciledRoundOff = round($grand - ($taxableAmt + (float)$sale['gst_total'] - (float)($sale['overall_discount_amt'] ?? 0) + (float)($sale['other_charges'] ?? 0)), 2);
        $placeCode = $sale['place_of_supply_state_code'] ?? $sellerState;

        return [
            'is_distributor' => $isDist,
            'is_void' => ($sale['status'] ?? 'completed') === 'void',
            'title' => 'Tax Invoice',
            'seller' => [
                'name' => (string)($pharmacy['name'] ?? 'Pharmacy'),
                'address' => implode(', ', array_filter([trim((string)($pharmacy['address'] ?? '')), trim((string)($pharmacy['city'] ?? ''))], fn($v) => $v !== '')),
                'pin' => trim((string)($pharmacy['pin_code'] ?? '')),
                'reg_no' => trim((string)($pharmacy['registration_number'] ?? '')),
                'phone' => trim((string)($pharmacy['phone'] ?? '')), 'email' => trim((string)($pharmacy['email'] ?? '')),
                'gstin' => trim((string)($pharmacy['gst_number'] ?? '')), 'dl' => trim((string)($pharmacy['drug_licence_no'] ?? '')),
                'state' => $sellerState ? ($states[$sellerState] ?? '') : '', 'state_code' => (string)$sellerState,
            ],
            'buyer' => $buyer, 'ship' => $ship,
            'meta' => [
                'invoice_no' => (string)$sale['invoice_no'],
                'date' => date('d M Y', strtotime($sale['created_at'])), 'time' => date('H:i', strtotime($sale['created_at'])),
                'due_date' => !empty($sale['due_date']) ? date('d M Y', strtotime($sale['due_date'])) : '',
                'terms' => trim((string)($sale['payment_terms'] ?? '')),
                'place_of_supply' => $placeCode ? (($states[$placeCode] ?? '') . ' (' . $placeCode . ')') : '',
                'tax_type' => (string)($sale['tax_type'] ?? 'intrastate'),
                'payment_method' => (string)$sale['payment_method'], 'payment_status' => (string)($sale['payment_status'] ?? 'paid'),
                'payment_ref' => trim((string)($sale['payment_reference'] ?? '')),
            ],
            'cols' => ['free' => $anyFree, 'mrp' => $anyMrp, 'batch' => $anyBatch || $isDist],
            'rows' => $rows,
            'gst_summary' => $gstSummary,
            'totals' => [
                'gross' => (float)$sale['subtotal'], 'discount' => (float)$sale['discount_total'],
                'taxable' => round((float)$sale['subtotal'] - (float)$sale['discount_total'], 2),
                'cgst' => round(array_sum(array_column($rows, 'cgst')), 2), 'sgst' => round(array_sum(array_column($rows, 'sgst')), 2),
                'igst' => round(array_sum(array_column($rows, 'igst')), 2), 'gst' => (float)$sale['gst_total'],
                'overall_discount' => (float)($sale['overall_discount_amt'] ?? 0), 'other' => (float)($sale['other_charges'] ?? 0),
                'round_off' => $reconciledRoundOff, 'grand' => $grand,
                'paid' => (float)$sale['amount_paid'], 'change' => (float)$sale['change_due'], 'balance' => (float)($sale['balance_due'] ?? 0),
            ],
            'words' => AmountInWords::rupees($grand),
            'bank' => $bank, 'upi' => $upi !== '' ? $upi : null,
            'terms' => trim((string)($pharmacy['invoice_terms'] ?? '')) ?: null,
            'signatory' => ['name' => trim((string)($pharmacy['signatory_name'] ?? '')), 'designation' => trim((string)($pharmacy['signatory_designation'] ?? ''))],
            'platform' => $platform,
            'is_credit_note' => false, 'credit' => null, 'is_test' => false,
        ];
    }

    /**
     * A credit note (sales return) in the same normalised shape, so it prints through the very same A4 / 80 mm / 58 mm
     * templates as an invoice — built ONLY from what the return stored (its own per-line amounts) and the original
     * invoice's parties. The totals are the return's: the grand total IS the value of the goods handed back.
     *
     * @param array $ret  SaleReturn::find() result (header + items)
     * @param array $sale Sale::find() of the ORIGINAL invoice (items included)
     */
    public static function buildCreditNote(array $ret, array $sale, array $pharmacy, array $platform = []): array
    {
        $orig = [];
        foreach ($sale['items'] as $it) $orig[(int)$it['id']] = $it;
        $items = [];
        foreach ($ret['items'] as $ri) {
            $o = $orig[(int)$ri['sale_item_id']] ?? [];
            $items[] = [
                'id' => (int)$ri['id'], 'medicine_name' => $ri['medicine_name'], 'generic_name' => $o['generic_name'] ?? null, 'manufacturer' => $o['manufacturer'] ?? null,
                'hsn_code' => $ri['hsn_code'], 'batch_no' => $ri['batch_no'], 'expiry_date' => $ri['expiry_date'],
                'qty_units' => (int)$ri['qty_units'], 'free_qty_units' => 0, 'units_per_pack' => $o['units_per_pack'] ?? 1, 'mrp_pack' => null,
                'unit_price' => $ri['unit_price'], 'discount_pct' => $ri['discount_pct'], 'line_subtotal' => $ri['line_subtotal'], 'discount_amt' => $ri['discount_amt'],
                'gst_pct' => $ri['gst_pct'], 'gst_amt' => $ri['gst_amt'], 'cgst_amt' => $ri['cgst_amt'], 'sgst_amt' => $ri['sgst_amt'], 'igst_amt' => $ri['igst_amt'],
                'line_total' => $ri['line_total'],
            ];
        }
        $like = array_merge($sale, [
            'invoice_no' => $ret['return_no'], 'created_at' => $ret['created_at'], 'status' => 'completed',
            'subtotal' => $ret['subtotal'], 'discount_total' => $ret['discount_total'], 'gst_total' => $ret['gst_total'],
            'overall_discount_amt' => $ret['overall_discount_amt'], 'other_charges' => 0, 'round_off' => 0,
            'grand_total' => $ret['refund_total'], 'amount_paid' => $ret['refund_paid'], 'change_due' => 0, 'balance_due' => 0,
            'payment_method' => $ret['refund_method'], 'payment_status' => 'paid', 'payment_reference' => $ret['refund_reference'],
            'due_date' => null, 'payment_terms' => null, 'ship_to_name' => null, 'ship_to_address' => null, 'ship_to_state_code' => null, 'ship_to_pin' => null,
            'items' => $items,
        ]);
        $d = self::build($like, $pharmacy, $platform);
        $reasons = \App\Models\SaleReturn::REASONS;
        $d['title'] = 'Credit Note';
        $d['is_credit_note'] = true;
        $d['credit'] = [
            'against' => (string)$sale['invoice_no'], 'against_date' => date('d M Y', strtotime($sale['created_at'])),
            'reason' => $reasons[$ret['reason_code']] ?? (string)$ret['reason_code'], 'note' => trim((string)($ret['reason_note'] ?? '')),
            'method' => (string)$ret['refund_method'], 'refund_total' => (float)$ret['refund_total'], 'balance_adjusted' => (float)$ret['balance_adjusted'],
            'refund_paid' => (float)$ret['refund_paid'], 'credit_open' => (float)$ret['credit_open'],
        ];
        return $d;
    }
}
