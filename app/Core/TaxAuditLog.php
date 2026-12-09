<?php

namespace App\Core;

use PDO;

/**
 * Structured audit trail for tax-relevant events — same spirit as the
 * existing logActivity() helper used throughout public/index.php, but with
 * machine-readable before/after JSON rather than a free-text sentence,
 * since tax changes need that for a future "what changed and when" review
 * screen. Never throws — an audit-log write failing must never block the
 * actual business operation it's recording.
 */
final class TaxAuditLog
{
    public static function record(
        PDO $db,
        string $eventType,
        ?int $pharmacyId,
        ?int $userId,
        ?string $referenceTable = null,
        ?int $referenceId = null,
        mixed $previousValue = null,
        mixed $newValue = null,
        string $reason = ''
    ): void {
        try {
            $stmt = $db->prepare(
                'INSERT INTO tax_audit_log
                   (pharmacy_id, user_id, event_type, reference_table, reference_id, previous_value, new_value, reason)
                 VALUES (:pid, :uid, :evt, :rt, :rid, :prev, :new, :reason)'
            );
            $stmt->execute([
                'pid' => $pharmacyId, 'uid' => $userId, 'evt' => $eventType,
                'rt' => $referenceTable, 'rid' => $referenceId,
                'prev' => $previousValue !== null ? json_encode($previousValue, JSON_UNESCAPED_UNICODE) : null,
                'new' => $newValue !== null ? json_encode($newValue, JSON_UNESCAPED_UNICODE) : null,
                'reason' => $reason !== '' ? $reason : null,
            ]);
        } catch (\Throwable $e) {
            error_log('TaxAuditLog::record failed for event ' . $eventType . ': ' . $e->getMessage());
        }
    }
}
