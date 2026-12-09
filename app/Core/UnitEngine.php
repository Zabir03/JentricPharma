<?php
namespace App\Core;

/**
 * UnitEngine — the heart of partial-strip billing.
 *
 * Design decision: ALL stock is stored in BASE UNITS (e.g. tablets).
 * A medicine defines how many base units make a "pack" (strip) and how
 * many packs make a "case" (box). Everything else is derived by division,
 * so stock can never drift out of sync.
 *
 *   1 box  = packs_per_case  strips
 *   1 strip= units_per_pack  tablets   (the base unit)
 *
 * Pricing: the owner sets a price per strip (pack). Per-tablet price is
 * derived. We round money to 2 decimals at the LINE level, not per tablet,
 * to avoid losing fractions of a paisa on large quantities.
 */
class UnitEngine
{
    /**
     * Convert a quantity expressed in some unit into base units.
     *
     * @param string $unit  'unit'|'pack'|'case'  (tablet|strip|box)
     */
    public static function toBaseUnits(int $qty, string $unit, int $unitsPerPack, int $packsPerCase): int
    {
        // Defence in depth: Medicine::create()/update() already clamp both
        // to a minimum of 1 before they ever reach the DB, but this method
        // has callers beyond those two — never silently produce 0 (or a
        // negative quantity) from a bad pack size, since that would look
        // like "add nothing" instead of a real error.
        $unitsPerPack = max(1, $unitsPerPack);
        $packsPerCase = max(1, $packsPerCase);
        return match ($unit) {
            'unit' => $qty,
            'pack' => $qty * $unitsPerPack,
            'case' => $qty * $unitsPerPack * $packsPerCase,
            default => throw new \InvalidArgumentException("Unknown unit: $unit"),
        };
    }

    /**
     * Human-friendly breakdown of a base-unit quantity.
     * e.g. 23 tablets with 10/strip, 2 strips/box -> "1 strip, 13 tablets"
     * (boxes only shown when packs_per_case > 1)
     */
    public static function describe(int $baseQty, int $unitsPerPack, int $packsPerCase,
                                    string $unitName = 'tablet', string $packName = 'strip',
                                    string $caseName = 'box'): string
    {
        if ($unitsPerPack < 1) $unitsPerPack = 1;
        $parts = [];
        $remaining = $baseQty;

        if ($packsPerCase > 1) {
            $unitsPerCase = $unitsPerPack * $packsPerCase;
            $cases = intdiv($remaining, $unitsPerCase);
            $remaining %= $unitsPerCase;
            if ($cases > 0) $parts[] = self::plural($cases, $caseName);
        }

        $packs = intdiv($remaining, $unitsPerPack);
        $remaining %= $unitsPerPack;
        if ($packs > 0) $parts[] = self::plural($packs, $packName);
        if ($remaining > 0 || empty($parts)) $parts[] = self::plural($remaining, $unitName);

        return implode(', ', $parts);
    }

    /** Derived price for a single base unit (tablet) from the pack price. */
    public static function unitPrice(float $packPrice, int $unitsPerPack): float
    {
        if ($unitsPerPack < 1) $unitsPerPack = 1;
        return $packPrice / $unitsPerPack;
    }

    /**
     * Price a sale line.
     *
     * @param int    $baseQty       quantity in base units (tablets)
     * @param float  $packPrice     price of one full pack (strip)
     * @param int    $unitsPerPack  base units per pack
     * @param float  $discountPct   0-100
     * @param float  $gstPct        e.g. 12 for 12%
     * @return array{subtotal:float,discount:float,taxable:float,gst:float,total:float,unit_price:float}
     */
    public static function priceLine(int $baseQty, float $packPrice, int $unitsPerPack,
                                     float $discountPct = 0.0, float $gstPct = 0.0): array
    {
        $unitPrice = self::unitPrice($packPrice, $unitsPerPack);
        $subtotal  = $unitPrice * $baseQty;
        $discount  = $subtotal * ($discountPct / 100);
        $taxable   = $subtotal - $discount;
        $gst       = $taxable * ($gstPct / 100);
        $total     = $taxable + $gst;

        return [
            'unit_price' => round($unitPrice, 4),
            'subtotal'   => round($subtotal, 2),
            'discount'   => round($discount, 2),
            'taxable'    => round($taxable, 2),
            'gst'        => round($gst, 2),
            'total'      => round($total, 2),
        ];
    }

    /**
     * Overall (whole-bill) discount — a SEPARATE, additional discount on top
     * of whatever per-line discounts (priceLine() above) already produced.
     *
     * Business rule (deliberate, documented — not guessed): it is applied
     * to the bill's total AFTER every line's own discount and GST have
     * already been computed, i.e. on the existing post-item-discount,
     * post-GST grand total. It does NOT reopen or rescale any line's own
     * discount/GST math. Two reasons:
     *  1. No double-discounting: each line is discounted once (its own
     *     per-item %), the bill is discounted once more (this %) — the two
     *     never compound or overlap the same rupee.
     *  2. No regression risk: every existing consumer of a line's
     *     discount_pct/discount_amt/gst_pct/gst_amt (the invoice PDF's
     *     line table, tax reporting, etc.) keeps meaning exactly what it
     *     always has. Only the final payable figure changes.
     *
     * This is the ONE place this math is done — callers (POS cart totals,
     * Sale::checkout(), Sale::editSale()) all call this instead of
     * recomputing it themselves, so the bill and the database can never
     * disagree about what "10% overall discount" means.
     *
     * @param float $baseAmount  the existing grand total (after per-item
     *                           discount + GST) to discount further
     * @param float $pct         0-100, decimals allowed
     * @return array{pct:float,amount:float,final:float}
     */
    public static function overallDiscount(float $baseAmount, float $pct): array
    {
        // Clamp defensively even though every caller already validates —
        // this function is the single source of truth, so it must never
        // itself be able to produce a negative or >100% result.
        if (!is_finite($pct)) { $pct = 0.0; }
        $pct = max(0.0, min(100.0, $pct));
        $baseAmount = max(0.0, $baseAmount);

        $amount = round($baseAmount * $pct / 100, 2);
        $final  = round($baseAmount - $amount, 2);

        return [
            'pct'   => round($pct, 2),
            'amount' => $amount,
            'final' => $final,
        ];
    }

    /**
     * A GSTIN's first two digits ARE the government-assigned state code by
     * definition — this is the one place that fact is decoded, so nothing
     * else in the codebase re-derives or guesses a party's state from
     * their GSTIN independently.
     */
    public static function stateCodeFromGstin(?string $gstin): ?string
    {
        return ($gstin !== null && strlen(trim($gstin)) >= 2) ? substr(trim($gstin), 0, 2) : null;
    }

    /**
     * Split a single combined GST amount into CGST+SGST (intrastate) or
     * IGST (interstate) — additive to priceLine() above, not baked into
     * it, so every existing caller of priceLine() is completely unaffected
     * until it explicitly opts in by also calling this.
     *
     * Takes both parties' state codes directly (already resolved by the
     * caller — see stateCodeFromGstin() for the common "derive it from a
     * GSTIN" case) rather than a raw GSTIN itself, since a sale's buyer
     * state comes from the CUSTOMER's GSTIN while a purchase's buyer state
     * is simply the PHARMACY's own configured state — one generic function
     * serves both directions.
     *
     * No buyer state (the overwhelming majority of retail/walk-in POS
     * sales carry no customer GSTIN) is treated as intrastate — standard
     * practice for a physical local pharmacy's walk-in trade. An unset
     * seller state is also treated as intrastate (the safer, more common
     * default) rather than silently producing an interstate invoice for a
     * pharmacy that hasn't configured its state yet.
     *
     * @param float $gstAmount total GST for the line/bill (already computed by priceLine())
     * @param ?string $sellerStateCode the supplying party's 2-digit GST state code
     * @param ?string $buyerStateCode the receiving party's 2-digit GST state code
     * @return array{type:string,cgst:float,sgst:float,igst:float}
     */
    public static function resolveTaxSplit(float $gstAmount, ?string $sellerStateCode, ?string $buyerStateCode): array
    {
        $gstAmount = round(max(0.0, $gstAmount), 2);

        $isInterstate = $sellerStateCode !== null && $buyerStateCode !== null && $sellerStateCode !== $buyerStateCode;

        if ($isInterstate) {
            return ['type' => 'interstate', 'cgst' => 0.0, 'sgst' => 0.0, 'igst' => $gstAmount];
        }

        // Intrastate: split down the middle. Round half up, then give any
        // last-paisa remainder (from an odd total) to CGST, so cgst+sgst
        // always sums EXACTLY to $gstAmount — never a paisa short or over.
        $half = round($gstAmount / 2, 2);
        $sgst = $half;
        $cgst = round($gstAmount - $sgst, 2);
        return ['type' => 'intrastate', 'cgst' => $cgst, 'sgst' => $sgst, 'igst' => 0.0];
    }

    private static function plural(int $n, string $word): string
    {
        if ($n === 1) return $n . ' ' . $word;
        // English plural rules for the words we actually use (box, strip, tablet, vial, etc.)
        if (preg_match('/(s|x|z|ch|sh)$/i', $word)) {
            $plural = $word . 'es';
        } elseif (preg_match('/[^aeiou]y$/i', $word)) {
            $plural = substr($word, 0, -1) . 'ies';
        } else {
            $plural = $word . 's';
        }
        return $n . ' ' . $plural;
    }
}
