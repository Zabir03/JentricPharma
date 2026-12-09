<?php

namespace App\Models;

use PDO;

/**
 * Holds a NEW pharmacy's signup details temporarily, from the moment they
 * start paying until the payment is confirmed. The real pharmacy + owner
 * user + subscription are only created once payment succeeds — so an
 * abandoned or failed signup never leaves a free, unpaid account behind.
 *
 * The password is stored ALREADY HASHED (never plain text), even though
 * this is a short-lived, temporary record.
 */
class PendingSignup
{
    public function __construct(private PDO $db) {}

    public function create(array $d, string $orderId): int
    {
        $stmt = $this->db->prepare(
            'INSERT INTO pending_signups
               (razorpay_order_id, pharmacy_name, owner_name, email, phone,
                password_hash, plan, amount, status, desired_tier, gst_number, registration_number,
                email_verified_at, created_at)
             VALUES
               (:oid, :pname, :oname, :email, :phone, :hash, :plan, :amount, :status, :tier, :gst, :regnum,
                :verified, :now)'
        );
        $stmt->execute([
            'oid' => $orderId, 'pname' => $d['pharmacy_name'], 'oname' => $d['owner_name'],
            'email' => $d['email'], 'phone' => $d['phone'] ?? null, 'hash' => $d['password_hash'],
            'plan' => $d['plan'], 'amount' => $d['amount'], 'status' => 'pending',
            'tier' => $d['desired_tier'] ?? null, 'gst' => $d['gst_number'] ?? null,
            'regnum' => $d['registration_number'],
            // set only when the signup form proved the address with a one-time code (EmailOtp); the account created
            // after payment copies it, so a verified signup never has to verify again
            'verified' => $d['email_verified_at'] ?? null,
            'now' => date('Y-m-d H:i:s'),
        ]);
        return (int)$this->db->lastInsertId();
    }

    public function findByOrderId(string $orderId): ?array
    {
        $stmt = $this->db->prepare('SELECT * FROM pending_signups WHERE razorpay_order_id = :oid LIMIT 1');
        $stmt->execute(['oid' => $orderId]);
        return $stmt->fetch() ?: null;
    }

    /** True if this email is already mid-signup with an unpaid pending order (blocks duplicate signups). */
    public function hasPendingForEmail(string $email): bool
    {
        $stmt = $this->db->prepare("SELECT COUNT(*) FROM pending_signups WHERE email = :e AND status = 'pending'");
        $stmt->execute(['e' => $email]);
        return (int)$stmt->fetchColumn() > 0;
    }

    /**
     * Marks completed and returns TRUE only the first time (idempotent) —
     * so a repeated callback (browser + webhook both firing) never creates
     * a second pharmacy for the same payment.
     */
    public function markCompleted(int $id, int $createdPharmacyId): bool
    {
        $stmt = $this->db->prepare("SELECT status FROM pending_signups WHERE id = :id");
        $stmt->execute(['id' => $id]);
        $status = $stmt->fetchColumn();
        if ($status !== 'pending') {
            return false; // already completed (or failed) — do not create another account
        }
        $upd = $this->db->prepare(
            "UPDATE pending_signups SET status = 'completed', created_pharmacy_id = :pid WHERE id = :id AND status = 'pending'"
        );
        $upd->execute(['pid' => $createdPharmacyId, 'id' => $id]);
        return $upd->rowCount() === 1;
    }

    public function markFailed(int $id): bool
    {
        $stmt = $this->db->prepare("UPDATE pending_signups SET status = 'failed' WHERE id = :id AND status = 'pending'");
        return $stmt->execute(['id' => $id]);
    }
}
