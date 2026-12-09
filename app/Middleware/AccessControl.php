<?php
namespace App\Middleware;

use App\Core\Auth;

/**
 * Gatekeeper for routes. Enforces login + role + multi-pharmacy scoping.
 */
class AccessControl
{
    public function __construct(private Auth $auth) {}

    /**
     * Redirect to login if not authenticated. Also enforces the mandatory
     * email-verification gate here (the single choke point every protected
     * route passes through) — previously verification was only nudged at
     * login time, so a logged-in-but-unverified user could navigate
     * straight to /dashboard, /pos, etc. and use the app. The verify-email
     * flow itself and /logout are exempt, so this can never trap someone
     * on those pages in a redirect loop.
     */
    public function requireLogin(): void
    {
        if (!$this->auth->check()) {
            header('Location: /login');
            exit;
        }
        $path = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?? '/';
        $exempt = $path === '/verify-email' || str_starts_with($path, '/verify-email/') || $path === '/logout';
        if (!$exempt && !$this->auth->emailVerified()) {
            header('Location: /verify-email');
            exit;
        }
    }

    /** Allow only the given roles, else 403. */
    public function requireRole(string ...$roles): void
    {
        $this->requireLogin();
        if (!$this->auth->hasRole(...$roles)) {
            http_response_code(403);
            echo '403 — You do not have permission to access this page.';
            exit;
        }
    }

    /**
     * Multi-pharmacy guard. A pharmacy owner/staff may only touch rows
     * belonging to their own pharmacy. Super admin bypasses this.
     * Returns the pharmacy_id that queries must be scoped to,
     * or null for super admin (sees everything).
     */
    public function scopedPharmacyId(): ?int
    {
        if ($this->auth->hasRole('super_admin')) {
            return null; // unrestricted
        }
        return $this->auth->pharmacyId();
    }

    /**
     * Returns the subscription state for the current user's pharmacy:
     *   ['state' => 'active'|'expiring'|'expired'|'none', 'ends_on' => 'Y-m-d'|null, 'days' => int|null]
     *
     * - super_admin: always 'active' (the platform owner has no subscription).
     * - 'expiring' means it ends within the next 7 days.
     * - 'expired' means the end date has passed OR the subscription status is
     *   'expired'/'suspended'.
     * - 'none' means the pharmacy has no subscription record yet (treated as
     *   active so brand-new pharmacies are not locked out before setup).
     *
     * Defensive: any error returns 'active' so a glitch never locks people out.
     */
    public function subscriptionState(\PDO $db): array
    {
        try {
            if ($this->auth->hasRole('super_admin')) {
                return ['state' => 'active', 'ends_on' => null, 'days' => null];
            }
            $pid = $this->auth->pharmacyId();
            if (!$pid) {
                return ['state' => 'active', 'ends_on' => null, 'days' => null];
            }
            // Look at ALL of the pharmacy's subscriptions, not just the newest
            // record. A pharmacy is ACTIVE if ANY non-suspended subscription
            // still covers today. This is the fair rule: renewals and overlaps
            // never wrongly lock out someone who has paid for current cover.
            $stmt = $db->prepare('SELECT status, ends_on FROM subscriptions WHERE pharmacy_id = :pid');
            $stmt->execute(['pid' => $pid]);
            $rows = $stmt->fetchAll();
            if (!$rows) {
                return ['state' => 'none', 'ends_on' => null, 'days' => null];
            }

            $now = time();
            $bestEnd = null;          // furthest-future end date among valid subs
            $anyValidCover = false;   // is there a sub (not suspended) covering today?
            $sawSuspended = false;    // did we see a suspended sub (admin-paused)?

            foreach ($rows as $r) {
                $status = (string)($r['status'] ?? 'active');
                $endsOn = (string)($r['ends_on'] ?? '');
                // 'suspended' subs never count as cover (admin manually paused them).
                if ($status === 'suspended') {
                    $sawSuspended = true;
                    continue;
                }
                if ($endsOn === '') {
                    continue;
                }
                $end = strtotime($endsOn . ' 23:59:59');
                if ($end === false) {
                    continue;
                }
                // remember the latest end date we have seen (for banner messaging)
                if ($bestEnd === null || $end > $bestEnd) {
                    $bestEnd = $end;
                }
                // a sub whose status is not 'expired' and whose end is in the
                // future provides active cover today
                if ($status !== 'expired' && $end >= $now) {
                    $anyValidCover = true;
                }
            }

            // No usable end date among non-suspended subs:
            if ($bestEnd === null) {
                // If the pharmacy's only subscription(s) were suspended, that is
                // a deliberate block -> expired. Otherwise no real sub -> none.
                return $sawSuspended
                    ? ['state' => 'expired', 'ends_on' => null, 'days' => 0]
                    : ['state' => 'none', 'ends_on' => null, 'days' => null];
            }

            $bestEndStr = date('Y-m-d', $bestEnd);

            if (!$anyValidCover) {
                // Nothing covers today -> expired.
                return ['state' => 'expired', 'ends_on' => $bestEndStr, 'days' => 0];
            }

            // Active cover exists. Is the furthest end date within 7 days?
            $days = (int)ceil(($bestEnd - $now) / 86400);
            if ($days <= 7) {
                return ['state' => 'expiring', 'ends_on' => $bestEndStr, 'days' => $days];
            }
            return ['state' => 'active', 'ends_on' => $bestEndStr, 'days' => null];
        } catch (\Throwable $e) {
            return ['state' => 'active', 'ends_on' => null, 'days' => null];
        }
    }

    /**
     * Write-guard: blocks an action when the subscription has expired.
     * Read pages (GET) stay open so owners can still view their data; only
     * write actions (add/edit/sell/delete) are stopped, with a renew message.
     * Call this at the top of POST routes that change data.
     *
     * Checks TWO independent things that both gate writes, so this stays
     * the single choke point rather than each caller having to remember to
     * check both itself:
     *  - billing subscription cover (subscriptions table, via
     *    subscriptionState() above) — governs paid tiers (Small/Medium/
     *    Professional), whose plans are not duration-bound.
     *  - capacity-tier trial expiry (PlanLimits::demoState(), reading
     *    pharmacies.plan_expires_at) — governs the Demo tier, which IS
     *    duration-bound (subscription_plans.duration_days) but has no
     *    billing subscription row at all, so subscriptionState() alone
     *    would never block it (a pharmacy with zero subscriptions rows is
     *    'none', never 'expired'). Before this, the header banner claimed
     *    "adding data is paused" after Demo's 14 days, but nothing actually
     *    enforced it — this closes that gap. Paid tiers have
     *    duration_days = NULL, so demoState() never fires for them; this
     *    doesn't change billing-expiry behavior at all.
     */
    public function requireActiveSubscription(\PDO $db): void
    {
        $st = $this->subscriptionState($db);
        $blocked = $st['state'] === 'expired';
        $message = 'Your subscription has expired. Your data is safe and viewable, but adding or changing data is paused. Please renew to continue. Contact support to renew.';

        if (!$blocked) {
            try {
                $pid = $this->auth->pharmacyId();
                if ($pid) {
                    $demo = (new \App\Core\PlanLimits($db))->demoState($pid);
                    if ($demo['expired']) {
                        $blocked = true;
                        $message = 'Your demo has expired. Your data is safe and viewable, but adding or changing data is paused. Please upgrade your plan to continue.';
                    }
                }
            } catch (\Throwable $e) { /* never block over a glitch in this check */ }
        }

        if ($blocked) {
            $_SESSION['flash'] = ['type' => 'error', 'msg' => $message];
            // send them back to where they came from (or dashboard)
            $back = $_SERVER['HTTP_REFERER'] ?? '/dashboard';
            header('Location: ' . $back);
            exit;
        }
    }

    /**
     * Non-exiting version of the same check requireArea() enforces — for
     * deciding whether to SHOW something (e.g. an Edit button) rather than
     * gating a route. The route itself must still call requireArea(); this
     * is only for UI visibility and must never be treated as the real
     * security boundary on its own.
     */
    public function canAccessArea(string $area): bool
    {
        if (!$this->auth->check()) return false;
        if ($this->auth->hasRole('pharmacy_owner', 'super_admin')) return true;
        $user = $this->auth->user();
        $perms = [];
        if (!empty($user['permissions'])) {
            $decoded = json_decode($user['permissions'], true);
            if (is_array($decoded)) $perms = $decoded;
        }
        return in_array($area, $perms, true);
    }

    /** Permission-area guard for staff. Owners and super admins always pass. */
    public function requireArea(string $area): void
    {
        $this->requireLogin();
        if (!$this->canAccessArea($area)) {
            http_response_code(403);
            echo '403 — You do not have permission for this area. Ask your pharmacy owner for access.';
            exit;
        }
    }
}
