<?php
namespace App\Referral;

use PDO;
use App\Models\PlatformSettings;

/** One place that wires the referral services together for a request (created lazily, shared). */
final class Context
{
    public readonly Settings $settings;
    public readonly Flags $flags;
    /** True while the site takes payments with Razorpay TEST keys (rzp_test_…): commissions are then recorded as test-mode. */
    public bool $paymentsTestMode = false;
    private array $made = [];

    public function __construct(public readonly PDO $db)
    {
        $this->settings = new Settings($db);
        $this->flags = new Flags($db);
    }

    public function geo(): Geo { return $this->made['geo'] ??= new Geo($this->db); }
    public function partners(): Partners { return $this->made['partners'] ??= new Partners($this->db, $this->settings); }
    public function links(): Links { return $this->made['links'] ??= new Links($this->db); }
    public function attribution(): Attribution { return $this->made['attr'] ??= new Attribution($this->db, $this->settings, $this->flags); }
    public function commissions(): Commissions { return $this->made['comm'] ??= new Commissions($this->db, $this->settings, $this->flags); }
    public function payouts(): Payouts { return $this->made['payouts'] ??= new Payouts($this->db, $this->settings, $this->commissions()); }

    // =====================================================================================================
    // Payment hooks. Called by public/index.php AFTER a payment has been fully applied. Each one is wrapped
    // so that nothing here can throw into, roll back, or delay the customer's activation; a failure is
    // logged and raised as a review flag that the Platform Owner can retry from the referral screens.
    // =====================================================================================================

    /**
     * Rebuild a verified subscription payment from the platform's OWN records — never from request data.
     *  1) a paid row in `payments` (renewal/upgrade; add-ons are excluded and earn nothing), or
     *  2) the subscription created by a paid self-signup (its notes carry the Razorpay payment id).
     */
    public function resolvePayment(string $paymentRef): ?array
    {
        if (!preg_match('/^[A-Za-z0-9_\-]{6,100}$/', $paymentRef)) return null;
        $gstFallback = null;
        $ps = new PlatformSettings($this->db);
        if ($ps->getBool('platform.gst.enabled', false)) $gstFallback = (float)($ps->get('platform.gst.rate') ?: '18');

        $st = $this->db->prepare("SELECT p.id, p.pharmacy_id, p.plan, p.amount, p.target_plan_id, p.addon_id, p.paid_at, p.gst_rate_applied, ph.plan_id AS current_plan_id
                                    FROM payments p JOIN pharmacies ph ON ph.id = p.pharmacy_id
                                   WHERE p.razorpay_payment_id = ? AND p.status = 'paid' ORDER BY p.id DESC LIMIT 1");
        $st->execute([$paymentRef]);
        if ($r = $st->fetch(PDO::FETCH_ASSOC)) {
            if (!in_array($r['plan'], ['monthly', 'yearly'], true) || !empty($r['addon_id'])) return ['kind' => 'addon'];
            return ['kind' => 'subscription', 'payment_ref' => $paymentRef, 'payment_row_id' => (int)$r['id'], 'pharmacy_id' => (int)$r['pharmacy_id'],
                'amount_paise' => (int)round((float)$r['amount'] * 100), 'plan_id' => $r['target_plan_id'] ? (int)$r['target_plan_id'] : ($r['current_plan_id'] ? (int)$r['current_plan_id'] : null),
                'paid_at' => $r['paid_at'] ?: date('Y-m-d H:i:s'),
                'gst_rate' => $r['gst_rate_applied'] !== null ? (float)$r['gst_rate_applied'] : $gstFallback, 'is_signup' => false];
        }
        $st = $this->db->prepare("SELECT s.pharmacy_id, s.amount, s.created_at FROM subscriptions s WHERE s.notes = ? ORDER BY s.id ASC LIMIT 1");
        $st->execute(['Self-signup via Razorpay payment ' . $paymentRef]);
        if ($s = $st->fetch(PDO::FETCH_ASSOC)) {
            $p = $this->db->prepare("SELECT sp.id, ps.created_at FROM pending_signups ps LEFT JOIN subscription_plans sp ON sp.code = ps.desired_tier
                                      WHERE ps.created_pharmacy_id = ? AND ps.status = 'completed' ORDER BY ps.id DESC LIMIT 1");
            $p->execute([(int)$s['pharmacy_id']]);
            $ps = $p->fetch(PDO::FETCH_ASSOC) ?: [];
            $planId = $ps['id'] ?? null;
            // When was it paid? The subscription row's created_at came from the database server's clock (hours behind the
            // app's clock on the production host, before the connection time zone was aligned), so a signup could look as
            // if it was paid before its own checkout started. A payment can't precede its checkout, whose start time the
            // app itself recorded, so the later of the two is used.
            $paidAt = $s['created_at'] ?: date('Y-m-d H:i:s');
            if (!empty($ps['created_at']) && strtotime($ps['created_at']) > strtotime($paidAt)) $paidAt = $ps['created_at'];
            return ['kind' => 'signup', 'payment_ref' => $paymentRef, 'payment_row_id' => null, 'pharmacy_id' => (int)$s['pharmacy_id'],
                'amount_paise' => (int)round((float)$s['amount'] * 100), 'plan_id' => $planId ? (int)$planId : null,
                'paid_at' => $paidAt, 'gst_rate' => $gstFallback, 'is_signup' => true];
        }
        return null;
    }

    /**
     * Owner's "where did this referral stop?" trace for one payment (pay_…) or one customer email. Read-only. Returns
     * ['ref' => payment id|null, 'steps' => [[label, ok true|false|null, detail], …]] in the order a purchase flows:
     * checkout -> payment verified -> referral captured -> attributed -> rule in force -> commission rows -> flags.
     */
    public function trace(string $q): array
    {
        $q = trim($q);
        $steps = [];
        $ref = null; $pharmacyId = null; $pending = null;
        if (filter_var($q, FILTER_VALIDATE_EMAIL)) {
            $st = $this->db->prepare('SELECT * FROM pending_signups WHERE email = ? ORDER BY id DESC LIMIT 1');
            $st->execute([$q]);
            $pending = $st->fetch(PDO::FETCH_ASSOC) ?: null;
            $u = $this->db->prepare('SELECT pharmacy_id FROM users WHERE email = ? AND pharmacy_id IS NOT NULL LIMIT 1');
            $u->execute([$q]);
            $pharmacyId = (int)$u->fetchColumn() ?: ($pending['created_pharmacy_id'] ?? null);
            if ($pharmacyId) {
                $r = $this->db->prepare("SELECT ref FROM (SELECT razorpay_payment_id AS ref, paid_at AS at FROM payments WHERE pharmacy_id = ? AND status = 'paid' AND razorpay_payment_id IS NOT NULL
                                           UNION ALL SELECT SUBSTRING(notes, 34) AS ref, created_at AS at FROM subscriptions WHERE pharmacy_id = ? AND notes LIKE 'Self-signup via Razorpay payment %') x ORDER BY at DESC LIMIT 1");
                $r->execute([$pharmacyId, $pharmacyId]);
                $ref = $r->fetchColumn() ?: null;
            }
            if (!$pending && !$pharmacyId) return ['ref' => null, 'steps' => [['Customer', false, 'No signup or account uses this email.']]];
        } elseif (preg_match('/^pay_[A-Za-z0-9]{6,40}$/', $q)) {
            $ref = $q;
        } else {
            return ['ref' => null, 'steps' => [['Search', false, 'Enter a Razorpay payment id (pay_…) or the customer\'s email.']]];
        }
        if ($pending) {
            $steps[] = ['Checkout started', true, 'Sign-up checkout on ' . $pending['created_at'] . ' for ' . $pending['plan'] . ' — status: ' . $pending['status']
                . ($pending['status'] === 'pending' ? ' (payment not confirmed on this site yet — use "Check with Razorpay" on the overview if the customer says they paid)' : '')];
        }
        $pay = $ref ? $this->resolvePayment($ref) : null;
        if (!$pay) {
            $steps[] = ['Payment verified', false, $ref ? 'No verified subscription payment ' . $ref . ' in the platform\'s records.' : 'No verified payment for this customer yet.'];
            return ['ref' => $ref, 'steps' => $steps];
        }
        if ($pay['kind'] === 'addon') { $steps[] = ['Payment verified', true, 'Add-on purchase — add-ons never earn commission.']; return ['ref' => $ref, 'steps' => $steps]; }
        $pharmacyId = $pay['pharmacy_id'];
        $steps[] = ['Payment verified', true, ($pay['is_signup'] ? 'Paid sign-up' : 'Subscription payment') . ' ' . $ref . ' · ' . Money::fmt($pay['amount_paise']) . ' · ' . $pay['paid_at'] . ' · pharmacy #' . $pharmacyId];
        if ($pay['is_signup'] || $pending) {
            if (!$pending) {
                $st = $this->db->prepare("SELECT * FROM pending_signups WHERE created_pharmacy_id = ? ORDER BY id DESC LIMIT 1");
                $st->execute([$pharmacyId]);
                $pending = $st->fetch(PDO::FETCH_ASSOC) ?: null;
            }
            $steps[] = ['Referral captured at checkout', !empty($pending['ref_partner_id']), !empty($pending['ref_partner_id'])
                ? 'Administrator #' . (int)$pending['ref_partner_id'] . ' via ' . ($pending['ref_source'] === 'code' ? 'referral code' : 'referral link')
                : 'None. The customer\'s browser had no valid referral when the checkout started and no referral code was typed — e.g. the link was opened in a browser where an administrator or an existing account was signed in, the link was revoked/expired, more than ' . $this->settings->int('referral.attribution_days') . ' days had passed, or it was a self-referral (see the flags below).'];
        }
        $a = $this->attribution()->forPharmacy($pharmacyId);
        $st = $this->db->prepare('SELECT a.*, p.admin_code, p.full_name, p.status AS partner_status FROM referral_attributions a JOIN partners p ON p.id = a.partner_id WHERE a.pharmacy_id = ?');
        $st->execute([$pharmacyId]);
        $any = $st->fetch(PDO::FETCH_ASSOC) ?: null;
        $steps[] = ['Customer attributed', (bool)$a, $any ? 'To ' . $any['full_name'] . ' (' . $any['admin_code'] . ', ' . $any['partner_status'] . ') via ' . $any['source'] . ' on ' . $any['created_at']
            . ($any['status'] !== 'active' ? ' — VOIDED: ' . $any['void_reason'] : '') : 'Not attributed — a direct customer (no commission is due).'];
        if ($a) {
            $txn = $pay['is_signup'] ? 'initial' : ($this->commissions()->isInitialPurchase($pharmacyId, $pay['payment_row_id']) ? 'initial' : 'renewal');
            $parts = [];
            foreach ($this->attribution()->chainIds((int)$a['partner_id']) as $i => $id) {
                $tier = Commissions::TIERS[$i] ?? null;
                if (!$tier) break;
                $rule = $this->commissions()->ruleFor($tier, $txn, $pay['plan_id'], date('Y-m-d H:i:s', strtotime($pay['paid_at'])));
                $parts[] = $tier . ': ' . ($rule ? Commissions::describeRule($rule) . ' (rule #' . $rule['id'] . ')' : 'NO RULE in force');
            }
            $missing = substr_count(implode(' ', $parts), 'NO RULE');
            $steps[] = ['Commission rules on ' . $pay['paid_at'], $missing === 0 ? true : ($missing < count($parts) ? null : false), Commissions::TXN[$txn] . ' — ' . implode('; ', $parts)];
        }
        $rows = $this->commissions()->forPayment($ref);
        $steps[] = ['Commission recorded', $rows ? true : ($a ? false : null), $rows ? implode('; ', array_map(fn($e) => $e['entry_type'] . ' ' . $e['admin_code'] . ' ' . Money::fmt((int)$e['amount_paise']) . (!empty($e['is_test']) ? ' [test]' : ''), $rows))
            : ($a ? 'No ledger rows. Fix the cause above, then use "Retry commission".' : 'None (direct customer).')];
        $f = $this->db->prepare("SELECT kind, details, status, created_at FROM referral_flags WHERE payment_ref = ? OR pharmacy_id = ? OR (? <> '' AND details LIKE ?) ORDER BY id DESC LIMIT 10");
        $email = $pending['email'] ?? '';
        $f->execute([$ref, $pharmacyId, $email, '%' . addcslashes($email, '%_\\') . '%']);
        foreach ($f->fetchAll(PDO::FETCH_ASSOC) as $fl) $steps[] = ['Flag: ' . $fl['kind'] . ' (' . $fl['status'] . ')', null, $fl['created_at'] . ' — ' . $fl['details']];
        return ['ref' => $ref, 'steps' => $steps];
    }

    /** Credit commissions for a payment reference (live hook and the owner's "retry"). Never throws. */
    public function afterPayment(string $paymentRef): array
    {
        try {
            if (!$this->settings->bool('referral.enabled')) return ['status' => 'disabled'];
            $pay = $this->resolvePayment($paymentRef);
            if (!$pay) return ['status' => 'unknown_payment'];
            if ($pay['kind'] === 'addon') return ['status' => 'nothing', 'notes' => ['add-on purchases earn no commission']];
            $pay['is_test'] = $this->paymentsTestMode;
            $res = $this->commissions()->creditForPayment($pay, $this->attribution());
            if ($res['status'] === 'nothing' && ($a = $this->attribution()->forPharmacy((int)$pay['pharmacy_id']))) {
                // A referred customer paid but nobody was credited (no rule in force, every administrator inactive, …).
                // Never silent: the owner sees why on the review list and can fix the rule and use "Retry commission".
                $this->flags->raise('no_commission', 'Referred pharmacy #' . (int)$pay['pharmacy_id'] . ' paid ' . Money::fmt((int)$pay['amount_paise'])
                    . ' (payment ' . $paymentRef . ') but no commission was credited: ' . implode('; ', $res['notes'] ?? []) . '. A rule only applies to purchases paid while it is in force, so a rule added now will not change this one — if it should earn something, record a manual adjustment; if an administrator was suspended or the cause is fixed otherwise, use "Retry commission".',
                    (int)$a['partner_id'], (int)$pay['pharmacy_id'], $paymentRef, 'warn', 'nocomm:' . $paymentRef);
            }
            if ($res['status'] === 'credited') {
                Audit::log($this->db, null, 'referral_commission', 'Commission credited for payment ' . $paymentRef . ': '
                    . implode(', ', array_map(fn($e) => $e['tier'] . ' ' . Money::fmt($e['amount']), $res['entries'])), 'payment', $pay['payment_row_id']);
            }
            return $res;
        } catch (\Throwable $e) {
            error_log('referral commission failed for ' . $paymentRef . ': ' . $e->getMessage());
            $this->flags->raise('commission_error', 'Commission processing failed for payment ' . $paymentRef . ': ' . mb_substr($e->getMessage(), 0, 300)
                . ' — use "Retry commission" on the referral payments screen.', null, null, $paymentRef, 'high', 'err:' . $paymentRef);
            return ['status' => 'error'];
        }
    }

    /** Store the referral captured at checkout on the pending signup (paid plans) — it can't change while paying. */
    public function snapshotOnPending(string $orderId, ?array $cand): void
    {
        if (!$cand) return;
        try {
            $this->db->prepare('UPDATE pending_signups SET ref_partner_id = ?, ref_link_id = ?, ref_source = ? WHERE razorpay_order_id = ?')
                ->execute([(int)$cand['partner_id'], $cand['link_id'] ?: null, $cand['source'], $orderId]);
        } catch (\Throwable $e) {
            error_log('referral snapshot failed: ' . $e->getMessage());
        }
    }

    /** Bind a newly created pharmacy to its referrer (demo signup: $cand from the session; paid signup: from the pending row). */
    public function bindNewPharmacy(int $pharmacyId, ?array $cand, string $email, ?string $phone): bool
    {
        if (!$cand) return false;
        try {
            $attr = $this->attribution();
            if ($attr->isSelfReferral((int)$cand['partner_id'], $email, $phone)) {
                $this->flags->raise('self_referral', 'Pharmacy #' . $pharmacyId . ' (' . $email . ') matches an administrator in its referral chain; not attributed.', (int)$cand['partner_id'], $pharmacyId, null, 'high', 'self:' . $pharmacyId);
                return false;
            }
            $ok = $attr->bind($pharmacyId, $cand);
            if ($ok) Audit::log($this->db, null, 'referral_attributed', 'Pharmacy #' . $pharmacyId . ' attributed to partner #' . (int)$cand['partner_id'] . ' via ' . $cand['source'], 'pharmacy', $pharmacyId);
            return $ok;
        } catch (\Throwable $e) {
            error_log('referral bind failed: ' . $e->getMessage());
            $this->flags->raise('attribution_error', 'Could not record the referral for pharmacy #' . $pharmacyId . ': ' . mb_substr($e->getMessage(), 0, 300), (int)$cand['partner_id'], $pharmacyId, null, 'high', 'binderr:' . $pharmacyId);
            return false;
        }
    }

    /** Paid self-signup completed: bind from the pending row's snapshot, then credit. */
    public function afterPaidSignup(array $pending, int $pharmacyId, string $paymentId): void
    {
        if (!empty($pending['ref_partner_id'])) {
            $this->bindNewPharmacy($pharmacyId, ['partner_id' => (int)$pending['ref_partner_id'], 'link_id' => $pending['ref_link_id'] ? (int)$pending['ref_link_id'] : null,
                'source' => $pending['ref_source'] === 'code' ? 'code' : 'link', 'first_touch_at' => $pending['created_at'] ?? null], (string)$pending['email'], $pending['phone'] ?? null);
        }
        $this->afterPayment($paymentId);
    }

    /** A refund (app or Razorpay webhook) or a lost dispute: proportional, idempotent reversal. Never throws. */
    public function afterRefund(string $paymentRef, int $refundedPaise, string $event, string $reason, ?int $userId = null): array
    {
        try {
            $pay = $this->resolvePayment($paymentRef);
            $total = $pay['amount_paise'] ?? 0;
            if ($total <= 0) {
                // the ledger's own snapshot of the payment amount (covers a payment we can no longer resolve)
                $st = $this->db->prepare("SELECT rule_snapshot FROM commission_ledger WHERE payment_ref = ? AND entry_type = 'commission' LIMIT 1");
                $st->execute([$paymentRef]);
                $snap = json_decode((string)$st->fetchColumn(), true);
                $total = (int)($snap['amount_paise'] ?? 0);
            }
            if ($total <= 0) return [];
            if ($refundedPaise <= 0) $refundedPaise = $total; // e.g. a lost dispute without an amount: the whole payment
            $out = $this->commissions()->reverseForPayment($paymentRef, $refundedPaise, $total, $event, $reason, $userId);
            if ($out) Audit::log($this->db, $userId ? ['type' => 'user', 'id' => $userId] : null, 'referral_reversal',
                'Reversed commissions for ' . $paymentRef . ' (' . $event . '): ' . implode(', ', array_map(fn($o) => '#' . $o['entry'] . ' ' . Money::fmt($o['amount']), $out)), 'payment', null);
            return $out;
        } catch (\Throwable $e) {
            error_log('referral reversal failed for ' . $paymentRef . ': ' . $e->getMessage());
            $this->flags->raise('reversal_error', 'Commission reversal failed for ' . $paymentRef . ' (' . $event . '): ' . mb_substr($e->getMessage(), 0, 300), null, null, $paymentRef, 'high', 'reverr:' . $paymentRef . ':' . $event);
            return [];
        }
    }
}
