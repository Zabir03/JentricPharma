<?php
namespace App\Core;

use PDO;
use RuntimeException;

/**
 * Capacity-tier enforcement (Demo/Small/Medium/Professional, or any future
 * tier an admin creates in subscription_plans). This is layered ON TOP of
 * the existing billing system (subscriptions table / AccessControl) — it
 * answers "how much can this pharmacy use", not "is this pharmacy paid up".
 *
 * A pharmacy with no plan assigned (pharmacies.plan_id IS NULL — true for
 * every pharmacy that existed before this feature shipped) is always
 * unlimited and has every feature: nothing changes for an existing
 * pharmacy until a super admin explicitly assigns it a tier.
 *
 * Every limit is read from the subscription_plans row, never hardcoded —
 * an admin edit to a plan's limits takes effect immediately with no code
 * change. Each check is a single indexed COUNT(*) query, run only at the
 * point of the gated action (never on every page load, never by loading
 * full row lists just to count them).
 *
 * planFor()/featureKeysFor()/addonMedicineCapacity() additionally go
 * through Cache::remember() (APCu, when available) so the plan/feature
 * catalog — read on nearly every request — is fetched from the DB at
 * most once per TTL across ALL requests, not once per request. Every
 * PlatformAdmin write that can change these rows calls
 * Cache::bump('planlimits') (see PlatformAdmin.php), which changes the
 * cache key's epoch and makes every previously cached entry unreachable
 * — so an admin's edit is visible on the very next request, exactly as
 * before; the TTL below is only a safety net for the (APCu-only, single
 * server) cache never being explicitly busted for some reason.
 */
class PlanLimits
{
    private const CACHE_TTL_SECONDS = 60;

    /** Per-request memoisation of plan/add-on/feature lookups (avoids even the cache lookup cost on repeat calls within one request). */
    private static array $planCache = [];
    private static array $addonCache = [];
    private static array $featureSetCache = [];

    public function __construct(private PDO $db) {}

    /** Drop the per-request memo of plan/add-on/feature lookups (long-running workers and tests that change a plan mid-process). */
    public static function resetRequestCache(): void
    {
        self::$planCache = []; self::$addonCache = []; self::$featureSetCache = [];
    }

    /**
     * The pharmacy's capacity-tier row, or null if none assigned (unrestricted/legacy).
     * Deliberately does NOT filter by is_active: that flag only controls whether a
     * plan can be newly assigned/offered (see PlatformAdmin::assignPlan() and the
     * signup/pricing-page listings, which do filter on it) — it must never affect
     * enforcement for a pharmacy already on that plan. Filtering here would mean
     * "deactivating" a plan silently grants every pharmacy still on it unlimited
     * capacity and every feature (planFor() returning null is treated as
     * unrestricted everywhere it's used), the opposite of what "deactivate" means.
     */
    public function planFor(int $pharmacyId): ?array
    {
        if (array_key_exists($pharmacyId, self::$planCache)) {
            return self::$planCache[$pharmacyId];
        }
        $epoch = Cache::epoch('planlimits');
        $plan = Cache::remember("planlimits:v{$epoch}:planFor:{$pharmacyId}", self::CACHE_TTL_SECONDS, function () use ($pharmacyId) {
            try {
                $stmt = $this->db->prepare(
                    'SELECT sp.* FROM pharmacies p
                       JOIN subscription_plans sp ON sp.id = p.plan_id
                      WHERE p.id = :pid LIMIT 1'
                );
                $stmt->execute(['pid' => $pharmacyId]);
                return $stmt->fetch() ?: null;
            } catch (\Throwable $e) {
                return null;
            }
        });
        return self::$planCache[$pharmacyId] = $plan;
    }

    /**
     * Demo/trial expiry state, independent of billing.
     * ['expired' => bool, 'days_left' => int|null] — days_left is null when
     * the pharmacy has no plan or its plan has no duration (not time-boxed).
     */
    public function demoState(int $pharmacyId): array
    {
        try {
            $stmt = $this->db->prepare('SELECT plan_expires_at FROM pharmacies WHERE id = :pid LIMIT 1');
            $stmt->execute(['pid' => $pharmacyId]);
            $expiresAt = $stmt->fetchColumn();
            if (!$expiresAt) {
                return ['expired' => false, 'days_left' => null];
            }
            $end = strtotime($expiresAt);
            $days = (int)ceil(($end - time()) / 86400);
            return ['expired' => $end < time(), 'days_left' => max(0, $days)];
        } catch (\Throwable $e) {
            return ['expired' => false, 'days_left' => null];
        }
    }

    /** Current usage counts for the four capacity dimensions. */
    public function usage(int $pharmacyId): array
    {
        return [
            'medicines' => $this->currentCount($pharmacyId, 'medicines'),
            'users'     => $this->currentCount($pharmacyId, 'users'),
            'invoices'  => $this->currentCount($pharmacyId, 'invoices'),
            'exports'   => $this->currentCount($pharmacyId, 'exports'),
        ];
    }

    /**
     * Check one dimension only (the dimension actually being written to) —
     * avoids paying for counts nobody asked for.
     * Returns ['allowed' => bool, 'current' => int, 'limit' => int|null].
     * For 'medicines', the limit includes any active extra-capacity add-ons
     * on top of the plan's base medicine_limit (see addonMedicineCapacity()).
     */
    public function checkLimit(int $pharmacyId, string $dimension): array
    {
        $plan = $this->planFor($pharmacyId);
        $limit = $plan ? ($plan[$this->limitColumn($dimension)] ?? null) : null;
        if ($limit !== null && $dimension === 'medicines') {
            $limit = (int)$limit + $this->addonMedicineCapacity($pharmacyId);
        }
        if ($limit === null) {
            return ['allowed' => true, 'current' => 0, 'limit' => null];
        }
        $current = $this->currentCount($pharmacyId, $dimension);
        return ['allowed' => $current < (int)$limit, 'current' => $current, 'limit' => (int)$limit];
    }

    /** Throws if the pharmacy has hit its limit for this dimension. Call before the write. */
    public function assertLimit(int $pharmacyId, string $dimension): void
    {
        $check = $this->checkLimit($pharmacyId, $dimension);
        if (!$check['allowed']) {
            $label = ['medicines' => 'medicine', 'users' => 'user', 'invoices' => 'monthly invoice', 'exports' => 'monthly export']
                [$dimension] ?? $dimension;
            $suffix = $dimension === 'medicines'
                ? "Add extra capacity or upgrade your plan to continue."
                : "Upgrade your plan to continue.";
            throw new RuntimeException(
                "You've reached your plan's {$label} limit ({$check['current']}/{$check['limit']}). " . $suffix
            );
        }
    }

    /** Total extra medicine capacity from active, admin-granted add-ons. One indexed SUM query, memoised per request. */
    public function addonMedicineCapacity(int $pharmacyId): int
    {
        if (array_key_exists($pharmacyId, self::$addonCache)) {
            return self::$addonCache[$pharmacyId];
        }
        $epoch = Cache::epoch('planlimits');
        $total = Cache::remember("planlimits:v{$epoch}:addon:{$pharmacyId}", self::CACHE_TTL_SECONDS, function () use ($pharmacyId) {
            try {
                $stmt = $this->db->prepare(
                    "SELECT COALESCE(SUM(extra_medicines),0) FROM pharmacy_capacity_addons
                      WHERE pharmacy_id = :pid AND status = 'active'"
                );
                $stmt->execute(['pid' => $pharmacyId]);
                return (int)$stmt->fetchColumn();
            } catch (\Throwable $e) {
                return 0;
            }
        });
        return self::$addonCache[$pharmacyId] = $total;
    }

    /**
     * Full medicine-capacity picture for display: base plan limit, active
     * add-on total, combined total, current usage, remaining, and percent
     * used. Reuses the same counts/queries checkLimit() already does for
     * 'medicines' — no duplicate work when both are called in one request
     * (planFor()/addonMedicineCapacity() are memoised).
     */
    public function medicineCapacityBreakdown(int $pharmacyId): array
    {
        $plan = $this->planFor($pharmacyId);
        $base = $plan ? $plan['medicine_limit'] : null;
        $addon = $this->addonMedicineCapacity($pharmacyId);
        $total = $base !== null ? (int)$base + $addon : null;
        $used = $this->currentCount($pharmacyId, 'medicines');
        $remaining = $total !== null ? max(0, $total - $used) : null;
        $pct = ($total !== null && $total > 0) ? (int)min(100, round($used / $total * 100)) : null;
        return [
            'base' => $base !== null ? (int)$base : null,
            'addon' => $addon,
            'total' => $total,
            'used' => $used,
            'remaining' => $remaining,
            'pct' => $pct,
        ];
    }

    /**
     * Is this feature enabled for the pharmacy's plan? No plan assigned =
     * full access (legacy behavior). Backed by the features/plan_features
     * catalog (admin-managed in /admin/features and /admin/plan-features);
     * any number of calls against the same plan in one request cost a
     * single extra query total (featureKeysFor() is memoised per plan_id).
     */
    public function hasFeature(int $pharmacyId, string $key): bool
    {
        $plan = $this->planFor($pharmacyId);
        if (!$plan) {
            return true;
        }
        return in_array($key, $this->featureKeysFor((int)$plan['id']), true);
    }

    /**
     * Billing/tax/print entitlements as one named map — the ONLY thing views and
     * the billing JS ever see. Computed here from the plan's feature rows (the
     * server is the sole source of truth: nothing the browser sends, such as a
     * "plan=professional" flag, is ever consulted), then re-checked on the
     * server by every route/endpoint that acts on them. Costs at most one
     * cached plan lookup per request however many flags are read.
     */
    public function billingCapabilities(int $pharmacyId): array
    {
        $has = fn(string $k) => $this->hasFeature($pharmacyId, $k);
        return [
            'retail'               => $has('sales.create'),
            'distributor'          => $has('business.distributor_mode'),
            'distributor_advanced' => $has('business.distributor_mode') && $has('billing.distributor_advanced'),
            'offline'              => $has('billing.offline'),
            'a4'                   => $has('invoice.a4'),
            'thermal'              => $has('invoice.thermal'),
            'tax_report'           => $has('tax.report'),
            'tax_pdf'              => $has('tax.report') && $has('tax.report_pdf'),
            'tax_export'           => $has('tax.report') && $has('tax.report_export'),
        ];
    }

    /** All active feature keys included in a plan. One query per plan per request. */
    private function featureKeysFor(int $planId): array
    {
        if (array_key_exists($planId, self::$featureSetCache)) {
            return self::$featureSetCache[$planId];
        }
        $epoch = Cache::epoch('planlimits');
        $keys = Cache::remember("planlimits:v{$epoch}:features:{$planId}", self::CACHE_TTL_SECONDS, function () use ($planId) {
            try {
                $stmt = $this->db->prepare(
                    "SELECT f.`key` FROM plan_features pf
                       JOIN features f ON f.id = pf.feature_id
                      WHERE pf.plan_id = :pid AND f.is_active = 1"
                );
                $stmt->execute(['pid' => $planId]);
                return $stmt->fetchAll(PDO::FETCH_COLUMN);
            } catch (\Throwable $e) {
                return [];
            }
        });
        return self::$featureSetCache[$planId] = $keys;
    }

    private function limitColumn(string $dimension): string
    {
        return match ($dimension) {
            'medicines' => 'medicine_limit',
            'users'     => 'user_limit',
            'invoices'  => 'invoice_monthly_limit',
            'exports'   => 'export_monthly_limit',
            default     => throw new RuntimeException("Unknown plan dimension: $dimension"),
        };
    }

    private function currentCount(int $pharmacyId, string $dimension): int
    {
        switch ($dimension) {
            case 'medicines':
                $stmt = $this->db->prepare("SELECT COUNT(*) FROM medicines WHERE pharmacy_id = :pid AND status = 'active'");
                $stmt->execute(['pid' => $pharmacyId]);
                return (int)$stmt->fetchColumn();
            case 'users':
                $stmt = $this->db->prepare('SELECT COUNT(*) FROM users WHERE pharmacy_id = :pid');
                $stmt->execute(['pid' => $pharmacyId]);
                return (int)$stmt->fetchColumn();
            case 'invoices':
                $stmt = $this->db->prepare('SELECT COUNT(*) FROM sales WHERE pharmacy_id = :pid AND created_at >= :start');
                $stmt->execute(['pid' => $pharmacyId, 'start' => date('Y-m-01 00:00:00')]);
                return (int)$stmt->fetchColumn();
            case 'exports':
                $stmt = $this->db->prepare('SELECT COUNT(*) FROM export_logs WHERE pharmacy_id = :pid AND created_at >= :start');
                $stmt->execute(['pid' => $pharmacyId, 'start' => date('Y-m-01 00:00:00')]);
                return (int)$stmt->fetchColumn();
            default:
                throw new RuntimeException("Unknown plan dimension: $dimension");
        }
    }
}
