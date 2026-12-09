<?php
namespace App\Referral;

use PDO;

/**
 * Commission rules (versioned), the commission engine, and the append-only ledger + wallet.
 *
 * Money is integer paise throughout. A commission row is keyed `c:{razorpay_payment_id}:{tier}` (UNIQUE), so a
 * payment can never be credited twice no matter how many callbacks/webhooks/retries arrive. Reversals are keyed
 * `r:{entry_id}:{event}` and capped at what is left of the original. Balances are always computed from the ledger.
 */
final class Commissions
{
    public const TIERS = ['district', 'state', 'co'];
    public const TXN = ['initial' => 'First purchase', 'renewal' => 'Renewal / upgrade'];

    public function __construct(private PDO $db, private Settings $settings, private Flags $flags) {}

    // ================================================================ rules
    public function currentRules(): array
    {
        return $this->db->query('SELECT r.*, sp.name AS plan_name FROM commission_rules r LEFT JOIN subscription_plans sp ON sp.id = r.plan_id
                                  WHERE r.effective_to IS NULL OR r.effective_to > ' . $this->db->quote(date('Y-m-d H:i:s')) . '
                                  ORDER BY sp.sort_order IS NULL, sp.sort_order, r.plan_id, FIELD(r.tier, \'district\', \'state\', \'co\'), r.txn_type, r.effective_from')->fetchAll(PDO::FETCH_ASSOC);
    }

    public function ruleHistory(int $limit = 200): array
    {
        return $this->db->query('SELECT r.*, sp.name AS plan_name FROM commission_rules r LEFT JOIN subscription_plans sp ON sp.id = r.plan_id ORDER BY r.id DESC LIMIT ' . (int)$limit)->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * Create a new rule version for (plan|all, tier, txn_type). The current version for the same scope is closed at the new
     * version's effective_from — nothing is edited in place, and past ledger entries keep their own rule snapshot.
     */
    public function saveRule(array $in, int $userId): int
    {
        $tier = (string)($in['tier'] ?? '');
        $txn = (string)($in['txn_type'] ?? '');
        if (!in_array($tier, self::TIERS, true) || !isset(self::TXN[$txn])) throw new ReferralException('Choose the tier and purchase type.');
        $planId = ($in['plan_id'] ?? '') === '' ? null : (int)$in['plan_id'];
        if ($planId !== null) {
            $c = $this->db->prepare('SELECT COUNT(*) FROM subscription_plans WHERE id = ?');
            $c->execute([$planId]);
            if (!(int)$c->fetchColumn()) throw new ReferralException('Unknown plan.');
        }
        $active = !empty($in['is_active']);
        $calc = (string)($in['calc_type'] ?? 'fixed');
        $fixed = null; $bp = null; $cap = null;
        if ($active) {
            if ($calc === 'fixed') $fixed = Money::toPaise($in['fixed_amount'] ?? '', false);
            elseif ($calc === 'percent') {
                $bp = Money::toBp($in['percent'] ?? '');
                if (trim((string)($in['cap_amount'] ?? '')) !== '') $cap = Money::toPaise($in['cap_amount'], false);
            } else throw new ReferralException('Choose fixed amount or percentage.');
        } else { $calc = 'fixed'; $fixed = 0; }
        $from = trim((string)($in['effective_from'] ?? ''));
        $fromTs = $from === '' ? time() : strtotime($from);
        if (!$fromTs) throw new ReferralException('Invalid effective date.');
        if ($fromTs < time() - 60) throw new ReferralException('A rule cannot start in the past — past purchases keep the rule they were credited with.');
        $fromStr = date('Y-m-d H:i:s', max($fromTs, time()));
        $to = trim((string)($in['effective_to'] ?? ''));
        $toStr = null;
        if ($to !== '') {
            $toTs = strtotime($to);
            if (!$toTs || $toTs <= strtotime($fromStr)) throw new ReferralException('The end date must be after the start date.');
            $toStr = date('Y-m-d H:i:s', $toTs);
        }
        $this->db->beginTransaction();
        try {
            $scope = 'tier = ? AND txn_type = ? AND ' . ($planId === null ? 'plan_id IS NULL' : 'plan_id = ?');
            $args = $planId === null ? [$tier, $txn] : [$tier, $txn, $planId];
            $cur = $this->db->prepare("SELECT * FROM commission_rules WHERE $scope AND (effective_to IS NULL OR effective_to > ?) ORDER BY effective_from DESC FOR UPDATE");
            $cur->execute(array_merge($args, [$fromStr]));
            $prev = $cur->fetchAll(PDO::FETCH_ASSOC);
            $version = 1; $supersedes = null;
            $vq = $this->db->prepare("SELECT MAX(version) FROM commission_rules WHERE $scope");
            $vq->execute($args);
            $version = (int)$vq->fetchColumn() + 1;
            foreach ($prev as $p) {
                // a version not yet started is simply ended at its own start (it never applies); others end at the new start
                $end = strtotime($p['effective_from']) >= strtotime($fromStr) ? $p['effective_from'] : $fromStr;
                $this->db->prepare('UPDATE commission_rules SET effective_to = ? WHERE id = ?')->execute([$end, $p['id']]);
                $supersedes = (int)$p['id'];
            }
            $this->db->prepare('INSERT INTO commission_rules (plan_id, tier, txn_type, calc_type, fixed_paise, percent_bp, cap_paise, is_active, effective_from, effective_to, version, supersedes_id, note, created_by, created_at)
                                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)')
                ->execute([$planId, $tier, $txn, $calc, $fixed, $bp, $cap, $active ? 1 : 0, $fromStr, $toStr, $version, $supersedes,
                    mb_substr(trim((string)($in['note'] ?? '')), 0, 255) ?: null, $userId, date('Y-m-d H:i:s')]);
            $id = (int)$this->db->lastInsertId();
            $this->db->commit();
            return $id;
        } catch (\Throwable $e) {
            if ($this->db->inTransaction()) $this->db->rollBack();
            throw $e;
        }
    }

    /** The rule in force at $at for this scope; a plan-specific rule beats an all-plans rule. Null = no commission. */
    public function ruleFor(string $tier, string $txn, ?int $planId, string $at): ?array
    {
        $st = $this->db->prepare('SELECT * FROM commission_rules WHERE tier = ? AND txn_type = ? AND (plan_id = ? OR plan_id IS NULL)
                                    AND effective_from <= ? AND (effective_to IS NULL OR effective_to > ?)
                                  ORDER BY plan_id IS NULL ASC, effective_from DESC, id DESC LIMIT 1');
        $st->execute([$tier, $txn, $planId ?? 0, $at, $at]);
        $r = $st->fetch(PDO::FETCH_ASSOC);
        return ($r && (int)$r['is_active'] === 1) ? $r : null;
    }

    public static function describeRule(array $r): string
    {
        if (!(int)$r['is_active']) return 'No commission';
        if ($r['calc_type'] === 'fixed') return Money::fmt((int)$r['fixed_paise']) . ' fixed';
        return Money::bpLabel((int)$r['percent_bp']) . ($r['cap_paise'] !== null ? ' (max ' . Money::fmt((int)$r['cap_paise']) . ')' : '');
    }

    public static function amountFor(array $rule, int $basePaise): int
    {
        if ($rule['calc_type'] === 'fixed') return (int)$rule['fixed_paise'];
        $amt = Money::percentOf($basePaise, (int)$rule['percent_bp']);
        if ($rule['cap_paise'] !== null) $amt = min($amt, (int)$rule['cap_paise']);
        return $amt;
    }

    // ================================================================ engine
    /**
     * Credit commissions for ONE verified subscription payment. Safe to call any number of times for the same payment.
     * $pay: payment_ref (Razorpay pay_ id), payment_row_id (payments.id|null for a signup), pharmacy_id, amount_paise,
     *       plan_id (capacity tier), paid_at, gst_rate (percent|null when GST is off/not snapshotted), is_signup (bool)
     * Returns ['status' => direct|credited|already|nothing|blocked, 'entries' => [...], 'notes' => [...]].
     */
    public function creditForPayment(array $pay, Attribution $attr): array
    {
        $ref = (string)($pay['payment_ref'] ?? '');
        if (!preg_match('/^[A-Za-z0-9_\-]{6,100}$/', $ref)) return ['status' => 'nothing', 'entries' => [], 'notes' => ['no payment reference']];
        $pid = (int)$pay['pharmacy_id'];
        $a = $attr->forPharmacy($pid);
        if (!$a) return ['status' => 'direct', 'entries' => [], 'notes' => ['direct purchase — no referral attribution']];
        $amount = (int)$pay['amount_paise'];
        if ($amount <= 0) return ['status' => 'nothing', 'entries' => [], 'notes' => ['zero amount']];
        $paidAt = date('Y-m-d H:i:s', strtotime($pay['paid_at'] ?? 'now') ?: time());
        $txn = !empty($pay['is_signup']) ? 'initial' : ($this->isInitialPurchase($pid, $pay['payment_row_id'] ?? null) ? 'initial' : 'renewal');
        $basis = $this->settings->get('referral.commission_base');
        $base = $amount;
        $gst = $pay['gst_rate'] ?? null;
        if ($basis === 'net_of_gst' && $gst !== null && (float)$gst > 0) {
            $gstBp = (int)round((float)$gst * 100);
            $base = intdiv($amount * 10000 + intdiv(10000 + $gstBp, 2), 10000 + $gstBp); // amount / (1 + rate), half-up
        }
        // the recorded hierarchy at payment time: district -> its state parent -> that state's co parent
        $chain = [];
        $ids = $attr->chainIds((int)$a['partner_id']);
        foreach ($ids as $i => $id) {
            $st = $this->db->prepare('SELECT id, tier, status, admin_code, full_name, state_id, district_id FROM partners WHERE id = ?');
            $st->execute([$id]);
            $row = $st->fetch(PDO::FETCH_ASSOC);
            $expected = self::TIERS[$i];
            if (!$row || $row['tier'] !== $expected) break; // a broken chain never invents or re-routes a tier
            $chain[$expected] = $row;
        }
        $planned = []; $notes = [];
        foreach (self::TIERS as $tier) {
            $p = $chain[$tier] ?? null;
            if (!$p) { $notes[] = "$tier: no administrator in the chain"; continue; }
            if ($p['status'] !== 'approved') { $notes[] = "$tier: {$p['admin_code']} is {$p['status']} — no commission"; continue; }
            $rule = $this->ruleFor($tier, $txn, isset($pay['plan_id']) ? (int)$pay['plan_id'] : null, $paidAt);
            if (!$rule) { $notes[] = "$tier: no active " . self::TXN[$txn] . " rule for this plan on $paidAt"; continue; }
            $amt = self::amountFor($rule, $base);
            if ($amt <= 0) { $notes[] = "$tier: rule gives ₹0"; continue; }
            $planned[$tier] = ['partner' => $p, 'rule' => $rule, 'amount' => $amt];
        }
        if (!$planned) return ['status' => 'nothing', 'entries' => [], 'notes' => $notes];
        $total = array_sum(array_column($planned, 'amount'));
        $capPct = max(1, $this->settings->int('referral.max_total_percent'));
        if ($total * 100 > $base * $capPct) {
            $this->flags->raise('allocation_cap', "Commissions of " . Money::fmt($total) . " would exceed $capPct% of the " . Money::fmt($base)
                . " base for payment $ref — nothing credited; review the commission rules.", (int)$a['partner_id'], $pid, $ref, 'high', 'cap:' . $ref);
            return ['status' => 'blocked', 'entries' => [], 'notes' => array_merge($notes, ['allocation above cap'])];
        }
        $release = date('Y-m-d H:i:s', strtotime($paidAt) + max(0, $this->settings->int('referral.holding_days')) * 86400);
        $isTest = !empty($pay['is_test']); // paid through Razorpay TEST keys: shown everywhere, never withdrawable
        $entries = []; $already = 0;
        $this->db->beginTransaction();
        try {
            // serialise all commission work for this pharmacy: concurrent callbacks/webhooks for the same payment queue
            // here instead of racing on the unique key (which InnoDB can resolve with a deadlock)
            $this->db->prepare('SELECT id FROM referral_attributions WHERE pharmacy_id = ? FOR UPDATE')->execute([$pid]);
            foreach ($planned as $tier => $x) {
                $snap = json_encode([
                    'rule_id' => (int)$x['rule']['id'], 'version' => (int)$x['rule']['version'], 'calc' => $x['rule']['calc_type'],
                    'fixed_paise' => $x['rule']['fixed_paise'] !== null ? (int)$x['rule']['fixed_paise'] : null,
                    'percent_bp' => $x['rule']['percent_bp'] !== null ? (int)$x['rule']['percent_bp'] : null,
                    'cap_paise' => $x['rule']['cap_paise'] !== null ? (int)$x['rule']['cap_paise'] : null,
                    'base' => $basis, 'gst_rate' => $gst, 'amount_paise' => $amount, 'base_paise' => $base, 'rounding' => 'half-up to paisa',
                    'currency' => 'INR', 'chain' => array_map(fn($c) => $c['admin_code'], $chain), 'attribution' => $a['source'],
                    'mode' => $isTest ? 'test' : 'live',
                ]);
                $ins = $this->db->prepare('INSERT IGNORE INTO commission_ledger (partner_id, entry_type, is_test, amount_paise, release_at, tier, txn_type, pharmacy_id, payment_ref, payment_row_id,
                                              plan_id, base_paise, rule_id, rule_snapshot, dedupe_key, reason, created_at)
                                           VALUES (?, \'commission\', ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)');
                $ins->execute([(int)$x['partner']['id'], $isTest ? 1 : 0, $x['amount'], $release, $tier, $txn, $pid, $ref, $pay['payment_row_id'] ?? null,
                    $pay['plan_id'] ?? null, $base, (int)$x['rule']['id'], $snap, 'c:' . $ref . ':' . $tier,
                    self::TXN[$txn] . ' commission', date('Y-m-d H:i:s')]);
                if ($ins->rowCount() > 0) $entries[] = ['tier' => $tier, 'partner_id' => (int)$x['partner']['id'], 'amount' => $x['amount']];
                else $already++;
            }
            $this->db->commit();
        } catch (\Throwable $e) {
            if ($this->db->inTransaction()) $this->db->rollBack();
            throw $e;
        }
        return ['status' => $entries ? 'credited' : ($already ? 'already' : 'nothing'), 'entries' => $entries, 'notes' => $notes, 'txn' => $txn, 'base' => $base];
    }

    /** True when this is the pharmacy's first paid subscription (no paid signup, no earlier paid subscription payment). */
    public function isInitialPurchase(int $pharmacyId, ?int $paymentRowId): bool
    {
        $s = $this->db->prepare("SELECT COUNT(*) FROM pending_signups WHERE created_pharmacy_id = ? AND status = 'completed'");
        $s->execute([$pharmacyId]);
        if ((int)$s->fetchColumn() > 0) return false;
        $p = $this->db->prepare("SELECT COUNT(*) FROM payments WHERE pharmacy_id = ? AND status = 'paid' AND plan IN ('monthly','yearly') AND id < ?");
        $p->execute([$pharmacyId, $paymentRowId ?? PHP_INT_MAX]);
        return (int)$p->fetchColumn() === 0;
    }

    /**
     * Reverse commissions for a refund / dispute, proportionally ($refundedPaise of $paymentPaise). Each original entry
     * can be reversed at most down to zero; $event makes each refund/dispute event idempotent.
     */
    public function reverseForPayment(string $paymentRef, int $refundedPaise, int $paymentPaise, string $event, string $reason, ?int $userId = null): array
    {
        if ($paymentRef === '' || $refundedPaise <= 0 || $paymentPaise <= 0) return [];
        $refundedPaise = min($refundedPaise, $paymentPaise);
        $out = [];
        $this->db->beginTransaction();
        try {
            $st = $this->db->prepare("SELECT * FROM commission_ledger WHERE payment_ref = ? AND entry_type = 'commission' FOR UPDATE");
            $st->execute([$paymentRef]);
            foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $e) {
                $done = $this->db->prepare("SELECT COALESCE(SUM(amount_paise),0) FROM commission_ledger WHERE reverses_id = ?");
                $done->execute([$e['id']]);
                $remaining = (int)$e['amount_paise'] + (int)$done->fetchColumn();
                $amt = min($remaining, intdiv((int)$e['amount_paise'] * $refundedPaise + intdiv($paymentPaise, 2), $paymentPaise));
                if ($amt <= 0) continue;
                $release = date('Y-m-d H:i:s', max(time(), strtotime($e['release_at'])));
                $ins = $this->db->prepare("INSERT IGNORE INTO commission_ledger (partner_id, entry_type, is_test, amount_paise, release_at, tier, txn_type, pharmacy_id, payment_ref, payment_row_id, plan_id,
                                              base_paise, rule_id, reverses_id, dedupe_key, reason, created_by_user_id, created_at)
                                           VALUES (?, 'reversal', ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
                $ins->execute([$e['partner_id'], (int)($e['is_test'] ?? 0), -$amt, $release, $e['tier'], $e['txn_type'], $e['pharmacy_id'], $paymentRef, $e['payment_row_id'], $e['plan_id'],
                    $e['base_paise'], $e['rule_id'], $e['id'], 'r:' . $e['id'] . ':' . mb_substr($event, 0, 80), mb_substr($reason, 0, 500), $userId, date('Y-m-d H:i:s')]);
                if ($ins->rowCount() > 0) $out[] = ['partner_id' => (int)$e['partner_id'], 'amount' => -$amt, 'entry' => (int)$e['id']];
            }
            $this->db->commit();
        } catch (\Throwable $e) {
            if ($this->db->inTransaction()) $this->db->rollBack();
            throw $e;
        }
        return $out;
    }

    /** Super Admin manual reversal of a single commission entry (whatever remains of it). */
    public function reverseEntry(int $entryId, string $reason, int $userId): int
    {
        if (trim($reason) === '') throw new ReferralException('A reason is required.');
        $st = $this->db->prepare("SELECT payment_ref, amount_paise FROM commission_ledger WHERE id = ? AND entry_type = 'commission'");
        $st->execute([$entryId]);
        $e = $st->fetch(PDO::FETCH_ASSOC);
        if (!$e) throw new ReferralException('Commission entry not found.');
        // reuse the proportional path restricted to this one entry
        $this->db->beginTransaction();
        try {
            $l = $this->db->prepare('SELECT * FROM commission_ledger WHERE id = ? FOR UPDATE');
            $l->execute([$entryId]);
            $row = $l->fetch(PDO::FETCH_ASSOC);
            $done = $this->db->prepare('SELECT COALESCE(SUM(amount_paise),0) FROM commission_ledger WHERE reverses_id = ?');
            $done->execute([$entryId]);
            $remaining = (int)$row['amount_paise'] + (int)$done->fetchColumn();
            if ($remaining <= 0) throw new ReferralException('This commission has already been fully reversed.');
            $this->db->prepare("INSERT INTO commission_ledger (partner_id, entry_type, is_test, amount_paise, release_at, tier, txn_type, pharmacy_id, payment_ref, payment_row_id, plan_id,
                                    base_paise, rule_id, reverses_id, dedupe_key, reason, created_by_user_id, created_at)
                                VALUES (?, 'reversal', ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)")
                ->execute([$row['partner_id'], (int)($row['is_test'] ?? 0), -$remaining, date('Y-m-d H:i:s', max(time(), strtotime($row['release_at']))), $row['tier'], $row['txn_type'], $row['pharmacy_id'],
                    $row['payment_ref'], $row['payment_row_id'], $row['plan_id'], $row['base_paise'], $row['rule_id'], $entryId, 'r:' . $entryId . ':manual:' . bin2hex(random_bytes(4)),
                    'Manual reversal: ' . mb_substr(trim($reason), 0, 480), $userId, date('Y-m-d H:i:s')]);
            $this->db->commit();
            return $remaining;
        } catch (\Throwable $e) {
            if ($this->db->inTransaction()) $this->db->rollBack();
            throw $e;
        }
    }

    /** Super Admin ± adjustment (audited by the caller). Available immediately. */
    public function adjust(int $partnerId, int $amountPaise, string $reason, int $userId): int
    {
        if ($amountPaise === 0) throw new ReferralException('The adjustment amount cannot be zero.');
        if (abs($amountPaise) > 100000000) throw new ReferralException('That adjustment is too large.');
        if (mb_strlen(trim($reason)) < 5) throw new ReferralException('Explain the adjustment (at least 5 characters).');
        $this->db->prepare("INSERT INTO commission_ledger (partner_id, entry_type, amount_paise, release_at, reason, created_by_user_id, created_at)
                            VALUES (?, 'adjustment', ?, ?, ?, ?, ?)")
            ->execute([$partnerId, $amountPaise, date('Y-m-d H:i:s'), 'Adjustment: ' . mb_substr(trim($reason), 0, 480), $userId, date('Y-m-d H:i:s')]);
        return (int)$this->db->lastInsertId();
    }

    // ================================================================ wallet + reports
    /** All wallet figures from the ledger + payouts (two indexed aggregate queries). Test-mode rows only ever count in test_net. */
    public function wallet(int $partnerId, ?string $now = null): array
    {
        $now ??= date('Y-m-d H:i:s');
        $st = $this->db->prepare("SELECT
                COALESCE(SUM(CASE WHEN is_test = 0 AND entry_type = 'commission' THEN amount_paise END), 0) AS earned,
                COALESCE(SUM(CASE WHEN is_test = 0 AND entry_type = 'reversal' THEN -amount_paise END), 0) AS reversed,
                COALESCE(SUM(CASE WHEN is_test = 0 AND entry_type = 'adjustment' THEN amount_paise END), 0) AS adjustments,
                COALESCE(SUM(CASE WHEN is_test = 0 AND release_at > ? THEN amount_paise END), 0) AS held,
                COALESCE(SUM(CASE WHEN is_test = 0 AND release_at <= ? THEN amount_paise END), 0) AS released,
                COALESCE(SUM(CASE WHEN is_test = 1 THEN amount_paise END), 0) AS test_net
              FROM commission_ledger WHERE partner_id = ?");
        $st->execute([$now, $now, $partnerId]);
        $w = array_map('intval', $st->fetch(PDO::FETCH_ASSOC));
        $p = $this->db->prepare("SELECT
                COALESCE(SUM(CASE WHEN status IN ('requested','approved') THEN amount_paise END), 0) AS in_payout,
                COALESCE(SUM(CASE WHEN status = 'paid' THEN amount_paise END), 0) AS paid
              FROM partner_payouts WHERE partner_id = ?");
        $p->execute([$partnerId]);
        $w += array_map('intval', $p->fetch(PDO::FETCH_ASSOC));
        $w['withdrawable'] = $w['released'] - $w['in_payout'] - $w['paid'];
        return $w;
    }

    /** wallet() for many partners at once (two grouped queries instead of two per partner) — for list screens. */
    public function walletsFor(array $partnerIds, ?string $now = null): array
    {
        $ids = array_values(array_unique(array_map('intval', $partnerIds)));
        if (!$ids) return [];
        $now ??= date('Y-m-d H:i:s');
        $in = implode(',', array_fill(0, count($ids), '?'));
        $zero = ['earned' => 0, 'reversed' => 0, 'adjustments' => 0, 'held' => 0, 'released' => 0, 'test_net' => 0, 'in_payout' => 0, 'paid' => 0];
        $out = array_fill_keys($ids, $zero);
        $st = $this->db->prepare("SELECT partner_id,
                COALESCE(SUM(CASE WHEN is_test = 0 AND entry_type = 'commission' THEN amount_paise END), 0) AS earned,
                COALESCE(SUM(CASE WHEN is_test = 0 AND entry_type = 'reversal' THEN -amount_paise END), 0) AS reversed,
                COALESCE(SUM(CASE WHEN is_test = 0 AND entry_type = 'adjustment' THEN amount_paise END), 0) AS adjustments,
                COALESCE(SUM(CASE WHEN is_test = 0 AND release_at > ? THEN amount_paise END), 0) AS held,
                COALESCE(SUM(CASE WHEN is_test = 0 AND release_at <= ? THEN amount_paise END), 0) AS released,
                COALESCE(SUM(CASE WHEN is_test = 1 THEN amount_paise END), 0) AS test_net
              FROM commission_ledger WHERE partner_id IN ($in) GROUP BY partner_id");
        $st->execute(array_merge([$now, $now], $ids));
        foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $r) { $pid = (int)$r['partner_id']; unset($r['partner_id']); $out[$pid] = array_map('intval', $r) + $out[$pid]; }
        $p = $this->db->prepare("SELECT partner_id,
                COALESCE(SUM(CASE WHEN status IN ('requested','approved') THEN amount_paise END), 0) AS in_payout,
                COALESCE(SUM(CASE WHEN status = 'paid' THEN amount_paise END), 0) AS paid
              FROM partner_payouts WHERE partner_id IN ($in) GROUP BY partner_id");
        $p->execute($ids);
        foreach ($p->fetchAll(PDO::FETCH_ASSOC) as $r) { $pid = (int)$r['partner_id']; $out[$pid]['in_payout'] = (int)$r['in_payout']; $out[$pid]['paid'] = (int)$r['paid']; }
        foreach ($out as $pid => $w) $out[$pid]['withdrawable'] = $w['released'] - $w['in_payout'] - $w['paid'];
        return $out;
    }

    /** Ledger lines for one partner. $showCustomer: only a District Admin sees their own customers' names. */
    public function entries(int $partnerId, int $page = 1, int $per = 25, bool $showCustomer = false): array
    {
        $per = max(1, min(100, $per));
        $st = $this->db->prepare('SELECT l.id, l.entry_type, l.is_test, l.amount_paise, l.release_at, l.tier, l.txn_type, l.payment_ref, l.base_paise, l.reason, l.created_at, l.reverses_id,
                                         sp.name AS plan_name' . ($showCustomer ? ', ph.name AS pharmacy_name' : '') . '
                                    FROM commission_ledger l LEFT JOIN subscription_plans sp ON sp.id = l.plan_id'
                                    . ($showCustomer ? ' LEFT JOIN pharmacies ph ON ph.id = l.pharmacy_id' : '') . '
                                   WHERE l.partner_id = ? ORDER BY l.id DESC LIMIT ' . $per . ' OFFSET ' . ((max(1, $page) - 1) * $per));
        $st->execute([$partnerId]);
        $c = $this->db->prepare('SELECT COUNT(*) FROM commission_ledger WHERE partner_id = ?');
        $c->execute([$partnerId]);
        return ['rows' => $st->fetchAll(PDO::FETCH_ASSOC), 'total' => (int)$c->fetchColumn(), 'page' => max(1, $page), 'per' => $per];
    }

    /**
     * Referral purchase statistics for one administrator's dashboard, straight from the ledger (the same rows every
     * other screen reads): purchases credited, their total value, commission earned and reversed — live and test-mode
     * kept apart. One grouped query.
     */
    public function stats(int $partnerId): array
    {
        $st = $this->db->prepare("SELECT is_test,
                COUNT(CASE WHEN entry_type = 'commission' THEN 1 END) AS purchases,
                COALESCE(SUM(CASE WHEN entry_type = 'commission' THEN CAST(JSON_VALUE(rule_snapshot, '$.amount_paise') AS SIGNED) END), 0) AS purchase_value,
                COALESCE(SUM(CASE WHEN entry_type = 'commission' THEN amount_paise END), 0) AS earned,
                COALESCE(SUM(CASE WHEN entry_type = 'reversal' THEN -amount_paise END), 0) AS reversed,
                MAX(CASE WHEN entry_type = 'commission' THEN created_at END) AS last_purchase_at
              FROM commission_ledger WHERE partner_id = ? AND entry_type IN ('commission', 'reversal') GROUP BY is_test");
        $st->execute([$partnerId]);
        $zero = ['purchases' => 0, 'purchase_value' => 0, 'earned' => 0, 'reversed' => 0, 'last_purchase_at' => null];
        $out = ['live' => $zero, 'test' => $zero];
        foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $r) {
            $k = (int)$r['is_test'] === 1 ? 'test' : 'live';
            $out[$k] = ['purchases' => (int)$r['purchases'], 'purchase_value' => (int)$r['purchase_value'], 'earned' => (int)$r['earned'],
                'reversed' => (int)$r['reversed'], 'last_purchase_at' => $r['last_purchase_at']];
        }
        return $out;
    }

    /**
     * Every referral purchase (one row per payment) for the owner's transactions screen, with what each administrator in
     * the chain got. Filters: partner_id (any tier in the chain), state_id, district_id, plan_id, from/to (Y-m-d), mode
     * (live|test|all), q (payment id or pharmacy name). Paginated; the counts come from the same filter.
     */
    public function transactions(array $f, int $page = 1, int $per = 50): array
    {
        $per = max(1, min(500, $per));
        $w = ["c.entry_type = 'commission'"]; $a = [];
        if (!empty($f['from'])) { $w[] = 'c.created_at >= ?'; $a[] = $f['from'] . ' 00:00:00'; }
        if (!empty($f['to'])) { $w[] = 'c.created_at < ?'; $a[] = date('Y-m-d', strtotime($f['to'] . ' +1 day')) . ' 00:00:00'; }
        if (($f['mode'] ?? 'live') === 'live') $w[] = 'c.is_test = 0';
        elseif (($f['mode'] ?? '') === 'test') $w[] = 'c.is_test = 1';
        if (!empty($f['plan_id'])) { $w[] = 'c.plan_id = ?'; $a[] = (int)$f['plan_id']; }
        // An administrator filter reads that administrator's own rows (exactly one commission row per payment, found through
        // the partner_id index); a region filter reads the District Admins' rows of that region. Both stay one row per payment.
        if (!empty($f['partner_id'])) { $w[] = 'c.partner_id = ?'; $a[] = (int)$f['partner_id']; }
        elseif (!empty($f['state_id']) || !empty($f['district_id'])) {
            $sub = 'SELECT id FROM partners WHERE tier = \'district\'';
            if (!empty($f['state_id'])) { $sub .= ' AND state_id = ?'; $a[] = (int)$f['state_id']; }
            if (!empty($f['district_id'])) { $sub .= ' AND district_id = ?'; $a[] = (int)$f['district_id']; }
            $w[] = "c.tier = 'district' AND c.partner_id IN ($sub)";
        }
        if (($q = trim((string)($f['q'] ?? ''))) !== '') { $w[] = '(c.payment_ref = ? OR ph.name LIKE ?)'; $a[] = $q; $a[] = '%' . addcslashes($q, '%_\\') . '%'; }
        $where = implode(' AND ', $w);
        $base = "FROM commission_ledger c LEFT JOIN pharmacies ph ON ph.id = c.pharmacy_id WHERE $where";
        $st = $this->db->prepare("SELECT c.payment_ref, MIN(c.created_at) AS created_at, MAX(c.is_test) AS is_test, MAX(c.txn_type) AS txn_type, MAX(c.plan_id) AS plan_id,
                                         MAX(c.pharmacy_id) AS pharmacy_id, MAX(ph.name) AS pharmacy_name,
                                         MAX(CAST(JSON_VALUE(c.rule_snapshot, '$.amount_paise') AS SIGNED)) AS amount_paise, SUM(c.amount_paise) AS commission_paise,
                                         MIN(c.release_at) AS release_at
                                    $base GROUP BY c.payment_ref ORDER BY MIN(c.id) DESC LIMIT $per OFFSET " . ((max(1, $page) - 1) * $per));
        $st->execute($a);
        $rows = $st->fetchAll(PDO::FETCH_ASSOC);
        $c = $this->db->prepare("SELECT COUNT(DISTINCT c.payment_ref) AS n, COALESCE(SUM(c.amount_paise), 0) AS commission $base");
        $c->execute($a);
        $sum = $c->fetch(PDO::FETCH_ASSOC);
        $v = $this->db->prepare("SELECT COALESCE(SUM(x.amt), 0) FROM (SELECT MAX(CAST(JSON_VALUE(c.rule_snapshot, '$.amount_paise') AS SIGNED)) AS amt $base GROUP BY c.payment_ref) x");
        $v->execute($a);
        // per payment: who got what, plus anything reversed since
        $detail = [];
        if ($rows) {
            $refs = array_column($rows, 'payment_ref');
            $in = implode(',', array_fill(0, count($refs), '?'));
            $d = $this->db->prepare("SELECT l.payment_ref, l.tier, l.entry_type, l.amount_paise, p.id AS partner_id, p.admin_code, p.full_name
                                       FROM commission_ledger l JOIN partners p ON p.id = l.partner_id WHERE l.payment_ref IN ($in) AND l.entry_type IN ('commission','reversal') ORDER BY l.id");
            $d->execute($refs);
            foreach ($d->fetchAll(PDO::FETCH_ASSOC) as $r) {
                $k = $r['payment_ref'] . '|' . $r['tier'];
                $detail[$r['payment_ref']][$r['tier']] ??= ['partner_id' => (int)$r['partner_id'], 'admin_code' => $r['admin_code'], 'name' => $r['full_name'], 'amount' => 0, 'reversed' => 0];
                if ($r['entry_type'] === 'commission') $detail[$r['payment_ref']][$r['tier']]['amount'] += (int)$r['amount_paise'];
                else $detail[$r['payment_ref']][$r['tier']]['reversed'] += -(int)$r['amount_paise'];
            }
        }
        foreach ($rows as &$r) $r['tiers'] = $detail[$r['payment_ref']] ?? [];
        return ['rows' => $rows, 'count' => (int)$sum['n'], 'commission' => (int)$sum['commission'], 'value' => (int)$v->fetchColumn(), 'page' => max(1, $page), 'per' => $per,
            'commission_scope' => !empty($f['partner_id']) ? 'partner' : ((!empty($f['state_id']) || !empty($f['district_id'])) ? 'district' : 'all')];
    }

    /** Earnings by plan for one partner (server-side aggregation). */
    public function byPlan(int $partnerId): array
    {
        $st = $this->db->prepare("SELECT COALESCE(sp.name, '—') AS plan_name, l.is_test, COUNT(CASE WHEN l.entry_type = 'commission' THEN 1 END) AS purchases,
                                         SUM(l.amount_paise) AS net_paise
                                    FROM commission_ledger l LEFT JOIN subscription_plans sp ON sp.id = l.plan_id
                                   WHERE l.partner_id = ? AND l.entry_type <> 'adjustment' GROUP BY l.plan_id, sp.name, l.is_test ORDER BY l.is_test, net_paise DESC");
        $st->execute([$partnerId]);
        return $st->fetchAll(PDO::FETCH_ASSOC);
    }

    /** Owner report: totals per partner in a period, paginated. */
    public function report(string $from, string $toExclusive, int $page = 1, int $per = 50): array
    {
        $per = max(1, min(500, $per));
        $st = $this->db->prepare("SELECT p.id, p.admin_code, p.full_name, p.tier, s.name AS state_name, d.name AS district_name,
                                         SUM(CASE WHEN l.entry_type = 'commission' THEN l.amount_paise ELSE 0 END) AS earned,
                                         SUM(CASE WHEN l.entry_type = 'reversal' THEN -l.amount_paise ELSE 0 END) AS reversed,
                                         SUM(CASE WHEN l.entry_type = 'adjustment' THEN l.amount_paise ELSE 0 END) AS adjusted,
                                         COUNT(CASE WHEN l.entry_type = 'commission' THEN 1 END) AS purchases
                                    FROM commission_ledger l JOIN partners p ON p.id = l.partner_id
                                    LEFT JOIN geo_states s ON s.id = p.state_id LEFT JOIN geo_districts d ON d.id = p.district_id
                                   WHERE l.created_at >= ? AND l.created_at < ? AND l.is_test = 0
                                   GROUP BY p.id ORDER BY earned DESC LIMIT $per OFFSET " . ((max(1, $page) - 1) * $per));
        $st->execute([$from, $toExclusive]);
        return $st->fetchAll(PDO::FETCH_ASSOC);
    }

    /** Owner view of every ledger line for one payment (reconciliation). */
    public function forPayment(string $ref): array
    {
        $st = $this->db->prepare('SELECT l.*, p.admin_code, p.full_name FROM commission_ledger l JOIN partners p ON p.id = l.partner_id WHERE l.payment_ref = ? ORDER BY l.id');
        $st->execute([$ref]);
        return $st->fetchAll(PDO::FETCH_ASSOC);
    }

    /** Platform-wide totals for the owner overview — two index-only queries (no full-row scan of the ledger). */
    public function totals(?string $now = null): array
    {
        $now ??= date('Y-m-d H:i:s');
        $by = [];
        $test = 0;
        foreach ($this->db->query('SELECT entry_type, is_test, SUM(amount_paise) s FROM commission_ledger GROUP BY entry_type, is_test')->fetchAll(PDO::FETCH_ASSOC) as $r) {
            if ((int)$r['is_test'] === 1) { $test += (int)$r['s']; continue; }
            $by[$r['entry_type']] = (int)$r['s'];
        }
        $h = $this->db->prepare('SELECT COALESCE(SUM(amount_paise), 0) FROM commission_ledger WHERE release_at > ? AND is_test = 0');
        $h->execute([$now]);
        return ['earned' => $by['commission'] ?? 0, 'reversed' => -($by['reversal'] ?? 0), 'adjusted' => $by['adjustment'] ?? 0, 'held' => (int)$h->fetchColumn(), 'test_net' => $test];
    }
}
