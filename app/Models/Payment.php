<?php

namespace App\Models;

use PDO;
use RuntimeException;

/**
 * Tracks Razorpay payment attempts, one row per order created.
 *
 * Purpose:
 *  - Idempotency: if the same payment gets "verified" twice (e.g. the owner
 *    refreshes the success page, or both the redirect AND the webhook fire),
 *    we must NOT create two subscriptions for one payment.
 *  - Audit trail: a record of every attempt, successful or not, scoped to
 *    the pharmacy that made it (tenant-isolated like every other table here).
 */
class Payment
{
    public function __construct(private PDO $db) {}

    /**
     * Record a newly created Razorpay order (status starts as 'created').
     *
     * @param int|null $targetPlanId For a subscription payment (plan =
     *   'monthly'/'yearly'): which subscription_plans tier this payment is
     *   for — the pharmacy's current tier for a plain renewal, or a higher
     *   tier for a self-service upgrade. Read back at verify-time so the
     *   tier change can be applied automatically. Null for historical-style
     *   calls and for add-on purchases.
     * @param int|null $addonId For an extra-medicine-capacity payment
     *   (plan = 'addon'): which capacity_addons package this payment is
     *   for. Null for subscription payments.
     */
    public function create(int $pharmacyId, string $plan, float $amount, string $orderId, ?int $targetPlanId = null, ?int $addonId = null): int
    {
        $stmt = $this->db->prepare(
            'INSERT INTO payments (pharmacy_id, plan, target_plan_id, addon_id, amount, razorpay_order_id, status, created_at)
             VALUES (:pid, :plan, :target_plan_id, :addon_id, :amount, :order_id, :status, :now)'
        );
        $stmt->execute([
            'pid' => $pharmacyId, 'plan' => $plan,
            'target_plan_id' => $targetPlanId, 'addon_id' => $addonId,
            'amount' => $amount, 'order_id' => $orderId, 'status' => 'created', 'now' => date('Y-m-d H:i:s'),
        ]);
        return (int)$this->db->lastInsertId();
    }

    /** Plain lookup by primary key — no pharmacy scoping (callers that need tenant isolation check pharmacy_id themselves). */
    public function find(int $id): ?array
    {
        $stmt = $this->db->prepare('SELECT * FROM payments WHERE id = :id LIMIT 1');
        $stmt->execute(['id' => $id]);
        return $stmt->fetch() ?: null;
    }

    /** Find a payment row by the Razorpay order id, scoped to one pharmacy. */
    public function findByOrderId(int $pharmacyId, string $orderId): ?array
    {
        $stmt = $this->db->prepare(
            'SELECT * FROM payments WHERE pharmacy_id = :pid AND razorpay_order_id = :oid LIMIT 1'
        );
        $stmt->execute(['pid' => $pharmacyId, 'oid' => $orderId]);
        return $stmt->fetch() ?: null;
    }

    /** Find a payment row by the Razorpay payment id (used by the webhook, which has no session/pharmacy). */
    public function findByPaymentId(string $paymentId): ?array
    {
        $stmt = $this->db->prepare('SELECT * FROM payments WHERE razorpay_payment_id = :pid LIMIT 1');
        $stmt->execute(['pid' => $paymentId]);
        return $stmt->fetch() ?: null;
    }

    /**
     * Cross-tenant lookup used ONLY by the webhook route, which has no user
     * session to scope by pharmacy — but is only reachable after the caller
     * has already verified the Razorpay webhook signature, so this is safe.
     * Tries the payment id first (set once verify/webhook has run before),
     * falling back to the order id (the first time this order is seen).
     */
    public function findByPaymentIdOrOrderIdAny(string $orderId, string $paymentId): ?array
    {
        if ($paymentId !== '') {
            $stmt = $this->db->prepare('SELECT * FROM payments WHERE razorpay_payment_id = :pid LIMIT 1');
            $stmt->execute(['pid' => $paymentId]);
            $row = $stmt->fetch();
            if ($row) return $row;
        }
        $stmt = $this->db->prepare('SELECT * FROM payments WHERE razorpay_order_id = :oid LIMIT 1');
        $stmt->execute(['oid' => $orderId]);
        return $stmt->fetch() ?: null;
    }

    /**
     * Mark a payment row as paid. Returns FALSE if it was already paid
     * (so the caller knows not to create a duplicate subscription) or if
     * the row does not exist / belongs to a different pharmacy.
     *
     * The "already paid?" check and the write happen as ONE guarded UPDATE
     * (status != 'paid' in the WHERE, success judged by rows-affected) —
     * not a separate SELECT-then-UPDATE — because both the webhook and the
     * browser callback (/subscription/verify) call this for the same
     * payment, and Razorpay itself fires more than one webhook event
     * (payment.captured AND order.paid) for a single successful payment.
     * A plain SELECT-then-UPDATE would let two concurrent callers both see
     * "not yet paid" and both proceed to create a subscription. Only the
     * caller whose UPDATE actually flips the row gets a duplicate
     * subscription created; every later/concurrent caller sees 0 rows
     * affected and correctly treats it as already-processed.
     */
    public function markPaid(int $id, int $pharmacyId, string $paymentId, string $signature): bool
    {
        $chk = $this->db->prepare('SELECT id FROM payments WHERE id = :id AND pharmacy_id = :pid LIMIT 1');
        $chk->execute(['id' => $id, 'pid' => $pharmacyId]);
        if (!$chk->fetchColumn()) {
            return false;
        }
        $upd = $this->db->prepare(
            "UPDATE payments SET status = 'paid', razorpay_payment_id = :payid,
                razorpay_signature = :sig, paid_at = :now
             WHERE id = :id AND pharmacy_id = :pid AND status != 'paid'"
        );
        $upd->execute([
            'payid' => $paymentId, 'sig' => $signature,
            'now' => date('Y-m-d H:i:s'), 'id' => $id, 'pid' => $pharmacyId,
        ]);
        return $upd->rowCount() > 0; // false = someone else already marked it paid — don't create a 2nd subscription
    }

    /** Mark a payment as failed (payment was attempted but did not succeed). */
    public function markFailed(int $id, int $pharmacyId): bool
    {
        $stmt = $this->db->prepare(
            "UPDATE payments SET status = 'failed' WHERE id = :id AND pharmacy_id = :pid AND status = 'created'"
        );
        return $stmt->execute(['id' => $id, 'pid' => $pharmacyId]);
    }

    /** All payments for a pharmacy, most recent first (for a simple history list). */
    public function forPharmacy(int $pharmacyId, int $limit = 20): array
    {
        $stmt = $this->db->prepare(
            'SELECT * FROM payments WHERE pharmacy_id = :pid ORDER BY id DESC LIMIT :lim'
        );
        $stmt->bindValue('pid', $pharmacyId, PDO::PARAM_INT);
        $stmt->bindValue('lim', $limit, PDO::PARAM_INT);
        $stmt->execute();
        return $stmt->fetchAll();
    }
}
