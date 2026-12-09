<?php
namespace App\Core;

/**
 * Thin APCu-backed cache for cross-request reuse of rarely-changing
 * reference data (subscription plans, feature catalog, capacity add-on
 * grants) — the app previously only memoised these per-request (see
 * PlanLimits' own comment: "no cross-request cache exists in this app"),
 * so every one of many thousands of concurrent requests re-ran the same
 * lookups against rows that change only when a super admin edits them.
 *
 * Falls back to always calling the producer when APCu isn't loaded/enabled
 * (the common case on shared hosting) — every remember() call then behaves
 * exactly like "no cache", so this can never change a result, only how
 * often it's recomputed. Nothing here is required for correctness.
 */
class Cache
{
    private static ?bool $available = null;

    private static function available(): bool
    {
        if (self::$available === null) {
            self::$available = function_exists('apcu_fetch')
                && function_exists('apcu_store')
                && (string)ini_get('apc.enabled') === '1';
        }
        return self::$available;
    }

    /** Return the cached value for $key, or compute it via $producer and cache it for $ttlSeconds. */
    public static function remember(string $key, int $ttlSeconds, callable $producer)
    {
        if (!self::available()) {
            return $producer();
        }
        $hit = apcu_fetch($key, $ok);
        if ($ok) {
            return $hit;
        }
        $value = $producer();
        apcu_store($key, $value, $ttlSeconds);
        return $value;
    }

    /**
     * Current epoch for a cache namespace (starts at 1). Every remember()
     * key in that namespace should embed this epoch — bumping it (see
     * bump() below) instantly "forgets" every previously cached key
     * tagged with the old epoch without having to enumerate or delete
     * them individually.
     */
    public static function epoch(string $namespace): int
    {
        if (!self::available()) {
            return 0;
        }
        $v = apcu_fetch("epoch:$namespace", $ok);
        return $ok ? (int)$v : 1;
    }

    /** Invalidate every cached key tagged with this namespace's current epoch. */
    public static function bump(string $namespace): void
    {
        if (!self::available()) {
            return;
        }
        apcu_inc("epoch:$namespace", 1, $ok);
        if (!$ok) {
            apcu_store("epoch:$namespace", 2);
        }
    }
}
