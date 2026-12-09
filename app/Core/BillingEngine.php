<?php
namespace App\Core;

/**
 * BillingEngine — the ONE pure (no DB, no session) calculation used by every
 * bill: retail POS, distributor invoices, offline-queued sales at sync time,
 * and (through the values it returns) invoice HTML/PDF/thermal output and
 * the tax report inputs. Sale::priceCart() feeds it medicine rows it just
 * read from the database; nothing in here trusts a client-supplied price.
 *
 * It deliberately composes the existing UnitEngine primitives (priceLine,
 * resolveTaxSplit, overallDiscount) instead of re-implementing them, so
 * there is still exactly one definition of "line price", "CGST/SGST vs
 * IGST" and "overall discount". public/js/billing-engine.js is a
 * line-for-line port used only for instant on-screen totals and offline
 * estimates; tests/test_billing_engine_parity.php proves the two agree.
 *
 * Money rule: every intermediate figure is rounded to 2 decimals at the same
 * points the pre-existing checkout always rounded (per line, then summed),
 * so a plain retail bill produces byte-identical totals to before.
 */
final class BillingEngine
{
    /**
     * @param array<int,array> $lines each line:
     *   qty_units (int, BILLED base units), free_units (int, default 0 — stock
     *   goes out but nothing is charged), discount_pct, pack_price (rate per
     *   pack actually being charged), units_per_pack, gst_pct.
     *   Any other keys are passed through untouched to the priced line.
     * @param array $ctx seller_state, buyer_gstin, buyer_state (fallback when there is no GSTIN), overall_discount_pct,
     *   other_charges, round_off (bool: round the payable total to a whole rupee)
     */
    public static function price(array $lines, array $ctx = []): array
    {
        $sellerState = $ctx['seller_state'] ?? null;
        // Buyer's state: the GSTIN prefix IS the state code by definition; a customer with no
        // GSTIN (unregistered dealer) can still carry a stored state, used only as a fallback.
        $buyerState  = UnitEngine::stateCodeFromGstin($ctx['buyer_gstin'] ?? null) ?? (($ctx['buyer_state'] ?? '') !== '' ? (string)$ctx['buyer_state'] : null);

        $priced = [];
        $subtotal = $discountTotal = $gstTotal = $itemGrand = 0.0;
        $cgstTotal = $sgstTotal = $igstTotal = 0.0;
        $summary = [];

        foreach ($lines as $line) {
            $p = UnitEngine::priceLine(
                (int)$line['qty_units'],
                (float)$line['pack_price'],
                (int)$line['units_per_pack'],
                (float)($line['discount_pct'] ?? 0),
                (float)$line['gst_pct']
            );
            $split = UnitEngine::resolveTaxSplit($p['gst'], $sellerState, $buyerState);

            $priced[] = array_merge($line, [
                'free_units'    => (int)($line['free_units'] ?? 0),
                'unit_price'    => $p['unit_price'],
                'line_subtotal' => $p['subtotal'],
                'discount_pct'  => (float)($line['discount_pct'] ?? 0),
                'discount_amt'  => $p['discount'],
                'taxable'       => $p['taxable'],
                'gst_pct'       => (float)$line['gst_pct'],
                'gst_amt'       => $p['gst'],
                'cgst_amt'      => $split['cgst'],
                'sgst_amt'      => $split['sgst'],
                'igst_amt'      => $split['igst'],
                'line_total'    => $p['total'],
            ]);

            $subtotal      += $p['subtotal'];
            $discountTotal += $p['discount'];
            $gstTotal      += $p['gst'];
            $itemGrand     += $p['total'];
            $cgstTotal     += $split['cgst'];
            $sgstTotal     += $split['sgst'];
            $igstTotal     += $split['igst'];

            $rateKey = self::rateKey((float)$line['gst_pct']);
            $summary[$rateKey] ??= ['gst_pct' => (float)$line['gst_pct'], 'taxable' => 0.0, 'cgst' => 0.0, 'sgst' => 0.0, 'igst' => 0.0, 'tax' => 0.0];
            $summary[$rateKey]['taxable'] += $p['taxable'];
            $summary[$rateKey]['cgst']    += $split['cgst'];
            $summary[$rateKey]['sgst']    += $split['sgst'];
            $summary[$rateKey]['igst']    += $split['igst'];
            $summary[$rateKey]['tax']     += $p['gst'];
        }

        $subtotal = round($subtotal, 2); $discountTotal = round($discountTotal, 2);
        $gstTotal = round($gstTotal, 2); $itemGrand = round($itemGrand, 2);

        // Whole-bill discount: existing rule, applied to the post-item-discount,
        // post-GST total (see UnitEngine::overallDiscount()).
        $od = UnitEngine::overallDiscount($itemGrand, (float)($ctx['overall_discount_pct'] ?? 0));

        // Flat extra charges (freight/packing): added as entered, NO GST is
        // applied to them — the owner enters the final amount.
        $other = round(max(0.0, (float)($ctx['other_charges'] ?? 0)), 2);
        $preRound = round($od['final'] + $other, 2);

        $roundOff = 0.0;
        $grand = $preRound;
        if (!empty($ctx['round_off'])) {
            $grand = (float)round($preRound, 0);
            $roundOff = round($grand - $preRound, 2);
        }

        ksort($summary);
        foreach ($summary as &$row) {
            foreach (['taxable', 'cgst', 'sgst', 'igst', 'tax'] as $k) $row[$k] = round($row[$k], 2);
        }
        unset($row);

        // Interstate iff both states are known and differ — same rule as
        // UnitEngine::resolveTaxSplit(), asked once for the whole bill.
        $type = UnitEngine::resolveTaxSplit(0.0, $sellerState, $buyerState)['type'];

        return [
            'lines'                => $priced,
            'subtotal'             => $subtotal,
            'discount_total'       => $discountTotal,
            'taxable_total'        => round($subtotal - $discountTotal, 2),
            'gst_total'            => $gstTotal,
            'cgst_total'           => round($cgstTotal, 2),
            'sgst_total'           => round($sgstTotal, 2),
            'igst_total'           => round($igstTotal, 2),
            'item_grand'           => $itemGrand,
            'overall_discount_pct' => $od['pct'],
            'overall_discount_amt' => $od['amount'],
            'other_charges'        => $other,
            'round_off'            => $roundOff,
            'grand_total'          => $grand,
            'tax_type'             => $type,
            'place_of_supply'      => $type === 'interstate' ? $buyerState : $sellerState,
            'tax_summary'          => array_values($summary),
        ];
    }

    /**
     * Payment status for a bill. Retail keeps its historical rule (must be
     * paid in full at the counter — enforced by the caller); a credit bill
     * (distributor) is 'unpaid'/'partial' with a positive balance.
     * @return array{status:string,balance:float,change:float}
     */
    public static function settle(float $grand, float $paid): array
    {
        $paid = max(0.0, $paid);
        if ($paid >= $grand - 0.001) {
            return ['status' => 'paid', 'balance' => 0.0, 'change' => round($paid - $grand, 2)];
        }
        return [
            'status' => $paid <= 0.0 ? 'unpaid' : 'partial',
            'balance' => round($grand - $paid, 2),
            'change' => 0.0,
        ];
    }

    private static function rateKey(float $pct): string
    {
        return sprintf('%08.2f', $pct); // sortable + stable for 5.00 vs 5
    }
}
