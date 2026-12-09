<?php
namespace App\Core;

/**
 * Subscription-plan pricing: the ONE place that decides what a capacity tier
 * costs for a billing cycle, and how its discount (if any) is described.
 *
 * Used by resolveCheckoutAmount() in public/index.php (the server-side amount
 * every Razorpay checkout charges) AND by every page that shows a plan price
 * (pricing page, marketing FAQ/chat/SEO, signup, the owner's subscription page,
 * the admin plans screen) — so a price shown can never disagree with the price
 * charged. Pure functions, no database access: callers pass a
 * subscription_plans row (or the subset of its columns they selected).
 *
 * Columns read (see database/migration_046_plan_discounts.sql):
 *   price_monthly / price_yearly                    the ORIGINAL price per cycle (NULL = no price)
 *   discount_monthly_enabled / discount_yearly_enabled
 *   discount_price_monthly / discount_price_yearly   the discounted price per cycle
 * Monthly and yearly are fully independent of each other.
 *
 * A discount is ACTIVE only when it is switched on, the original price is
 * above 0, and MIN_CHARGE <= discounted price < original price. In every
 * other case the original price is the payable price — so a row with no
 * discount columns at all (pre-migration code paths, old fixtures) behaves
 * exactly as before.
 */
final class PlanPricing
{
    /** Razorpay's minimum order is 100 paise — nothing below this can be charged online. */
    public const MIN_CHARGE = 1.00;

    /** Largest value a DECIMAL(10,2) price column can hold. */
    public const MAX_PRICE = 99999999.99;

    public const CYCLES = ['monthly', 'yearly'];

    /**
     * Pricing for one plan + billing cycle.
     *
     * @return array{cycle:string, original:?float, payable:?float, discount_active:bool,
     *               discounted:?float, savings:float, percent:float}
     *   original/payable are null when the plan has no price for that cycle.
     *   savings/percent are 0 unless discount_active.
     */
    public static function forCycle(array $plan, string $cycle): array
    {
        $cycle = $cycle === 'yearly' ? 'yearly' : 'monthly';
        $original = self::num($plan['price_' . $cycle] ?? null);
        $out = [
            'cycle' => $cycle, 'original' => $original, 'payable' => $original,
            'discount_active' => false, 'discounted' => null, 'savings' => 0.0, 'percent' => 0.0,
        ];
        if ($original === null) {
            return $out;
        }
        $enabled = !empty($plan['discount_' . $cycle . '_enabled']);
        $discounted = self::num($plan['discount_price_' . $cycle] ?? null);
        if ($enabled && $discounted !== null && $original > 0
            && $discounted >= self::MIN_CHARGE && $discounted < $original) {
            $savings = round($original - $discounted, 2);
            $out['payable'] = $discounted;
            $out['discounted'] = $discounted;
            $out['discount_active'] = true;
            $out['savings'] = $savings;
            $out['percent'] = round($savings / $original * 100, 2);
        }
        return $out;
    }

    /**
     * The amount that can actually be charged online for a payable price, or
     * null when there is none (no price, or below Razorpay's minimum — e.g. a
     * free Demo tier saved with 0.00). Callers treat null as "no online price".
     */
    public static function chargeable(?float $payable): ?float
    {
        return ($payable !== null && $payable >= self::MIN_CHARGE) ? $payable : null;
    }

    /**
     * Validate the six admin price fields (raw form input). Returns a list of
     * human-readable error messages; empty = valid.
     */
    public static function validate(array $d): array
    {
        $errors = [];
        foreach (self::CYCLES as $cycle) {
            $label = ucfirst($cycle);
            $rawOriginal = trim((string)($d['price_' . $cycle] ?? ''));
            $rawDiscounted = trim((string)($d['discount_price_' . $cycle] ?? ''));
            $enabled = !empty($d['discount_' . $cycle . '_enabled']);

            $original = null;
            if ($rawOriginal !== '') {
                if (!is_numeric($rawOriginal)) {
                    $errors[] = "$label price must be a number.";
                } elseif ((float)$rawOriginal < 0) {
                    $errors[] = "$label price cannot be negative.";
                } elseif ((float)$rawOriginal > self::MAX_PRICE) {
                    $errors[] = "$label price is too large.";
                } else {
                    $original = round((float)$rawOriginal, 2);
                }
            }

            $discounted = null;
            if ($rawDiscounted !== '') {
                if (!is_numeric($rawDiscounted)) {
                    $errors[] = "$label discounted price must be a number.";
                    continue;
                }
                if ((float)$rawDiscounted < 0) {
                    $errors[] = "$label discounted price cannot be negative.";
                    continue;
                }
                if ((float)$rawDiscounted > self::MAX_PRICE) {
                    $errors[] = "$label discounted price is too large.";
                    continue;
                }
                $discounted = round((float)$rawDiscounted, 2);
            }

            if (!$enabled) {
                continue; // a stored-but-switched-off discount is kept as-is and re-checked when switched on
            }
            if ($original === null || $original <= 0) {
                $errors[] = "$label discount needs an original $cycle price above ₹0.";
            } elseif ($discounted === null) {
                $errors[] = "$label discount is switched on, so enter the discounted $cycle price.";
            } elseif ($discounted >= $original) {
                $errors[] = "$label discounted price must be lower than the original price (" . self::money($original) . ').';
            } elseif ($discounted < self::MIN_CHARGE) {
                $errors[] = "$label discounted price must be at least " . self::money(self::MIN_CHARGE) . ' (the smallest amount that can be charged online).';
            }
        }
        return $errors;
    }

    /**
     * The six price columns as they should be stored, from already-validated
     * raw form input. Blank price = NULL; the discount flag is 0/1.
     */
    public static function normalize(array $d): array
    {
        $out = [];
        foreach (self::CYCLES as $cycle) {
            $out['price_' . $cycle] = self::num($d['price_' . $cycle] ?? null);
            $out['discount_' . $cycle . '_enabled'] = !empty($d['discount_' . $cycle . '_enabled']) ? 1 : 0;
            $out['discount_price_' . $cycle] = self::num($d['discount_price_' . $cycle] ?? null);
        }
        return $out;
    }

    /** ₹ amount: whole rupees without decimals (₹4,800), otherwise with paise (₹149.50). */
    public static function money(float $amount): string
    {
        $amount = round($amount, 2);
        return '₹' . (fmod($amount, 1.0) == 0.0 ? number_format($amount) : number_format($amount, 2));
    }

    /** Percentage with at most 2 decimals and no trailing zeros: 62.5%, 68.75%, 25%. */
    public static function percentLabel(float $percent): string
    {
        return rtrim(rtrim(number_format($percent, 2, '.', ''), '0'), '.') . '%';
    }

    /** Monthly/yearly unit word for display ("month" / "year"). */
    public static function unit(string $cycle): string
    {
        return $cycle === 'yearly' ? 'year' : 'month';
    }

    private static function num($v): ?float
    {
        if ($v === null) return null;
        $v = is_string($v) ? trim($v) : $v;
        if ($v === '' || !is_numeric($v)) return null;
        return round((float)$v, 2);
    }
}
