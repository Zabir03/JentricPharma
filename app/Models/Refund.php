<?php

namespace App\Models;

use PDO;
use RuntimeException;

/**
 * Seven-day subscription refund request/approval workflow.
 *
 * Nothing here ever auto-approves or auto-processes a refund — every
 * request needs an explicit Super Admin action (approve/reject), and the
 * actual Razorpay refund call only ever happens from an admin-triggered
 * process() call, never from the pharmacy-owner-facing request() method.
 * Eligibility is always re-checked server-side against the real payments
 * row, never trusted from client input (date, amount, or payment id).
 */
class Refund
{
    public function __construct(private PDO $db) {}

    /**
     * Is this payment currently eligible for a NEW refund request?
     * Re-derives everything from the payments row itself — a client only
     * ever supplies the payment id, nothing else is trusted.
     *
     * @return array{eligible: bool, reason: ?string, days_left: ?int}
     */
    public function eligibility(array $payment, int $windowDays): array
    {
        if (($payment['status'] ?? null) !== 'paid') {
            return ['eligible' => false, 'reason' => 'This payment was not completed, so there is nothing to refund.', 'days_left' => null];
        }
        if (empty($payment['paid_at'])) {
            return ['eligible' => false, 'reason' => 'No payment date on record.', 'days_left' => null];
        }
        if (!in_array($payment['plan'] ?? '', ['monthly', 'yearly'], true)) {
            return ['eligible' => false, 'reason' => 'Only subscription payments are eligible for refund requests.', 'days_left' => null];
        }
        $deadline = strtotime($payment['paid_at']) + $windowDays * 86400;
        $daysLeft = (int)floor(($deadline - time()) / 86400);
        if (time() > $deadline) {
            return ['eligible' => false, 'reason' => "The $windowDays-day refund window has passed.", 'days_left' => 0];
        }

        $existing = $this->activeRequestFor((int)$payment['id']);
        if ($existing) {
            return ['eligible' => false, 'reason' => 'A refund request for this payment is already ' . $existing['status'] . '.', 'days_left' => max(0, $daysLeft)];
        }

        return ['eligible' => true, 'reason' => null, 'days_left' => max(0, $daysLeft)];
    }

    /** A pending/approved/processed refund row already exists for this payment (blocks a new request). Rejected/failed do not block a retry. */
    private function activeRequestFor(int $paymentId): ?array
    {
        $stmt = $this->db->prepare(
            "SELECT * FROM refunds WHERE payment_id = :pid AND status IN ('requested','approved','processed')
              ORDER BY id DESC LIMIT 1"
        );
        $stmt->execute(['pid' => $paymentId]);
        return $stmt->fetch() ?: null;
    }

    /**
     * Pharmacy owner: submit a refund request. Re-validates eligibility
     * inside the same call (never trusts a "the button was shown" client
     * assumption) — throws with a user-facing message if not eligible.
     */
    public function requestRefund(array $payment, int $requestedByUserId, string $reason, int $windowDays): int
    {
        $elig = $this->eligibility($payment, $windowDays);
        if (!$elig['eligible']) {
            throw new RuntimeException($elig['reason'] ?? 'This payment is not eligible for a refund request.');
        }
        $stmt = $this->db->prepare(
            'INSERT INTO refunds (payment_id, pharmacy_id, requested_by, reason, status)
             VALUES (:pid, :phid, :uid, :reason, "requested")'
        );
        $stmt->execute([
            'pid' => (int)$payment['id'],
            'phid' => (int)$payment['pharmacy_id'],
            'uid' => $requestedByUserId,
            'reason' => $reason !== '' ? $reason : null,
        ]);
        return (int)$this->db->lastInsertId();
    }

    /** All refund requests for one pharmacy (owner-facing), most recent first. */
    public function listForPharmacy(int $pharmacyId): array
    {
        $stmt = $this->db->prepare('SELECT * FROM refunds WHERE pharmacy_id = :pid ORDER BY id DESC');
        $stmt->execute(['pid' => $pharmacyId]);
        return $stmt->fetchAll();
    }

    /** The most recent refund row for a specific payment (any status), or null. Used to show status inline on the payment-history row. */
    public function latestForPayment(int $paymentId): ?array
    {
        $stmt = $this->db->prepare('SELECT * FROM refunds WHERE payment_id = :pid ORDER BY id DESC LIMIT 1');
        $stmt->execute(['pid' => $paymentId]);
        return $stmt->fetch() ?: null;
    }

    /** Super Admin: paginated, filterable cross-pharmacy list. */
    public function listAll(string $status = '', int $page = 1, int $perPage = 25): array
    {
        $where = [];
        $params = [];
        if ($status !== '') {
            $where[] = 'r.status = :status';
            $params['status'] = $status;
        }
        $whereSql = $where ? ' WHERE ' . implode(' AND ', $where) : '';

        $cnt = $this->db->prepare("SELECT COUNT(*) FROM refunds r$whereSql");
        $cnt->execute($params);
        $total = (int)$cnt->fetchColumn();

        $perPage = max(1, min(200, $perPage));
        $pages = max(1, (int)ceil($total / $perPage));
        $page = max(1, min($pages, $page));
        $offset = ($page - 1) * $perPage;

        $stmt = $this->db->prepare(
            "SELECT r.*, p.name AS pharmacy_name, pay.amount AS payment_amount, pay.plan AS payment_plan,
                    pay.razorpay_payment_id, pay.paid_at
               FROM refunds r
               JOIN pharmacies p ON p.id = r.pharmacy_id
               JOIN payments pay ON pay.id = r.payment_id
               $whereSql
               ORDER BY r.id DESC LIMIT $perPage OFFSET $offset"
        );
        $stmt->execute($params);
        return ['rows' => $stmt->fetchAll(), 'total' => $total, 'pages' => $pages, 'page' => $page];
    }

    public function find(int $id): ?array
    {
        $stmt = $this->db->prepare('SELECT * FROM refunds WHERE id = :id LIMIT 1');
        $stmt->execute(['id' => $id]);
        return $stmt->fetch() ?: null;
    }

    /** Super Admin: approve a pending request (does NOT call Razorpay yet — see process()). */
    public function approve(int $id, int $adminUserId, string $note = ''): bool
    {
        $stmt = $this->db->prepare(
            "UPDATE refunds SET status='approved', reviewed_at=NOW(), reviewed_by=:uid, admin_note=:note
              WHERE id=:id AND status='requested'"
        );
        $stmt->execute(['uid' => $adminUserId, 'note' => $note !== '' ? $note : null, 'id' => $id]);
        return $stmt->rowCount() > 0;
    }

    /** Super Admin: reject a pending request. */
    public function reject(int $id, int $adminUserId, string $note): bool
    {
        if (trim($note) === '') {
            throw new RuntimeException('An admin note explaining the rejection is required.');
        }
        $stmt = $this->db->prepare(
            "UPDATE refunds SET status='rejected', reviewed_at=NOW(), reviewed_by=:uid, admin_note=:note
              WHERE id=:id AND status IN ('requested','approved')"
        );
        $stmt->execute(['uid' => $adminUserId, 'note' => $note, 'id' => $id]);
        return $stmt->rowCount() > 0;
    }

    /** Mark an approved refund as processed — called only after a successful Razorpay refund() call. Idempotent: only flips a row that's still 'approved'. */
    public function markProcessed(int $id, string $razorpayRefundId, float $amount): bool
    {
        $stmt = $this->db->prepare(
            "UPDATE refunds SET status='processed', razorpay_refund_id=:rid, refund_amount=:amt, processed_at=NOW()
              WHERE id=:id AND status='approved'"
        );
        $stmt->execute(['rid' => $razorpayRefundId, 'amt' => $amount, 'id' => $id]);
        return $stmt->rowCount() > 0;
    }

    /** Mark an approved refund's processing attempt as failed (e.g. Razorpay API error) — stays reviewable, never silently lost. */
    public function markFailed(int $id, string $note): void
    {
        $stmt = $this->db->prepare(
            "UPDATE refunds SET status='failed', admin_note = CONCAT(COALESCE(admin_note,''), :note) WHERE id=:id AND status='approved'"
        );
        $stmt->execute(['note' => "\n[Processing failed] " . $note, 'id' => $id]);
    }
}
