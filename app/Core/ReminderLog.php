<?php
namespace App\Core;

use PDO;

/**
 * De-duplication for reminder emails (trial Day 7/10, subscription expiry).
 * Pure DB logic only — no mail sending — so cron/reminders.php and the test
 * suite can both exercise it directly without either one needing to run
 * the other (the cron script's own bootstrap reads the real config/.env,
 * which the test harness deliberately never touches).
 */
class ReminderLog
{
    public function __construct(private PDO $db) {}

    /**
     * Records this reminder as sent, atomically, via reminder_log's unique
     * (pharmacy_id, reminder_type, reference_id) key. Returns true only if
     * THIS call is the one that recorded it — false means it was already
     * sent, by an earlier run or a concurrently overlapping one.
     */
    public function claim(int $pharmacyId, string $type, int $referenceId): bool
    {
        $stmt = $this->db->prepare(
            'INSERT IGNORE INTO reminder_log (pharmacy_id, reminder_type, reference_id) VALUES (:pid, :type, :ref)'
        );
        $stmt->execute(['pid' => $pharmacyId, 'type' => $type, 'ref' => $referenceId]);
        return $stmt->rowCount() > 0;
    }

    /**
     * Does this pharmacy already have paid cover today? Mirrors
     * AccessControl::subscriptionState()'s "any non-suspended, non-expired
     * row covering today" rule, re-implemented here since that class is
     * session/Auth-bound and unusable from a CLI process.
     */
    public function hasActivePaidSubscription(int $pharmacyId): bool
    {
        $stmt = $this->db->prepare('SELECT status, ends_on FROM subscriptions WHERE pharmacy_id = :pid');
        $stmt->execute(['pid' => $pharmacyId]);
        $today = date('Y-m-d');
        foreach ($stmt->fetchAll() as $r) {
            if ($r['status'] === 'suspended' || $r['status'] === 'expired') continue;
            if (!empty($r['ends_on']) && $r['ends_on'] >= $today) return true;
        }
        return false;
    }
}
