<?php
namespace App\Models;

use PDO;
use RuntimeException;

/**
 * Inventory operations. All quantities are in BASE UNITS (tablets).
 *
 * Two write paths:
 *   receiveStock()  — adds units to a (new or existing) batch  [+ ledger]
 *   deductStock()   — removes units using FEFO (First-Expiry-First-Out)
 *                     across batches, refusing to oversell      [- ledger]
 *
 * Every change is logged in stock_movements; batch.qty_units is the
 * maintained running total. All multi-row writes run in a transaction.
 */
class Inventory
{
    public function __construct(private PDO $db) {}

    /** Total base units in stock for a medicine (tenant-scoped). */
    public function stockUnits(int $pharmacyId, int $medicineId): int
    {
        $stmt = $this->db->prepare(
            'SELECT COALESCE(SUM(qty_units),0)
               FROM medicine_batches
              WHERE medicine_id = :mid AND pharmacy_id = :pid'
        );
        $stmt->execute(['mid' => $medicineId, 'pid' => $pharmacyId]);
        return (int)$stmt->fetchColumn();
    }

    /**
     * Receive stock into a batch. Creates the batch if batch_no is new.
     * Returns the batch id.
     */
    public function receiveStock(
        int $pharmacyId, int $medicineId, int $units,
        ?string $batchNo = null, ?string $expiry = null, ?string $mfg = null,
        ?int $userId = null, string $reason = 'purchase', ?string $reference = null
    ): int {
        $this->db->beginTransaction();
        try {
            $batchId = $this->receiveWithinTransaction(
                $pharmacyId, $medicineId, $units, $batchNo, $expiry, $mfg, $userId, $reason, $reference
            );
            $this->db->commit();
            return $batchId;
        } catch (\Throwable $e) {
            $this->db->rollBack();
            throw $e;
        }
    }

    /**
     * Receive-stock core. Assumes the caller has ALREADY opened a
     * transaction. Used by Purchase::record so the whole purchase
     * (header + items + every stock add) is one atomic unit.
     */
    public function receiveWithinTransaction(
        int $pharmacyId, int $medicineId, int $units,
        ?string $batchNo = null, ?string $expiry = null, ?string $mfg = null,
        ?int $userId = null, string $reason = 'purchase', ?string $reference = null
    ): int {
        if ($units <= 0) {
            throw new RuntimeException('Received quantity must be positive.');
        }

        // Find an existing batch with the same number or create one.
        // FOR UPDATE prevents two concurrent receipts with the same
        // batch_no from both missing each other and creating duplicate
        // batch rows for what should be one batch.
        $batchId = null;
        if ($batchNo !== null && $batchNo !== '') {
            $find = $this->db->prepare(
                'SELECT id FROM medicine_batches
                  WHERE medicine_id = :mid AND pharmacy_id = :pid
                    AND batch_no = :bn LIMIT 1
                  FOR UPDATE'
            );
            $find->execute(['mid' => $medicineId, 'pid' => $pharmacyId, 'bn' => $batchNo]);
            $batchId = $find->fetchColumn() ?: null;
        }

        if ($batchId) {
            $upd = $this->db->prepare(
                'UPDATE medicine_batches SET qty_units = qty_units + :u WHERE id = :id'
            );
            $upd->execute(['u' => $units, 'id' => $batchId]);
        } else {
            $ins = $this->db->prepare(
                'INSERT INTO medicine_batches
                   (medicine_id, pharmacy_id, batch_no, mfg_date, expiry_date, qty_units)
                 VALUES (:mid, :pid, :bn, :mfg, :exp, :u)'
            );
            $ins->execute([
                'mid' => $medicineId, 'pid' => $pharmacyId,
                'bn' => $batchNo, 'mfg' => $mfg, 'exp' => $expiry, 'u' => $units,
            ]);
            $batchId = (int)$this->db->lastInsertId();
        }

        $this->logMovement($pharmacyId, $medicineId, (int)$batchId, $units, $reason, $reference, $userId);
        return (int)$batchId;
    }

    /**
     * Deduct units using FEFO. Throws if insufficient stock (nothing is
     * written in that case — the transaction rolls back).
     *
     * @return array list of [batch_id, units] actually deducted
     */
    public function deductStock(
        int $pharmacyId, int $medicineId, int $units,
        string $reason = 'sale', ?string $reference = null, ?int $userId = null
    ): array {
        $this->db->beginTransaction();
        try {
            $deductions = $this->deductWithinTransaction(
                $pharmacyId, $medicineId, $units, $reason, $reference, $userId
            );
            $this->db->commit();
            return $deductions;
        } catch (\Throwable $e) {
            $this->db->rollBack();
            throw $e;
        }
    }

    /**
     * FEFO deduction core. Assumes the caller has ALREADY opened a
     * transaction and will commit/rollback. Used by Sale::checkout so the
     * entire sale (invoice + every line's stock move) is one atomic unit.
     *
     * @return array list of ['batch_id'=>int,'units'=>int,'batch_no'=>?string,'expiry_date'=>?string] deducted
     */
    public function deductWithinTransaction(
        int $pharmacyId, int $medicineId, int $units,
        string $reason = 'sale', ?string $reference = null, ?int $userId = null
    ): array {
        if ($units <= 0) {
            throw new RuntimeException('Deduction quantity must be positive.');
        }

        // Batches with stock, nearest expiry first. NULL expiry last.
        // Already-expired batches are excluded from the sellable pool
        // entirely (not just deprioritised) — FEFO ordering alone would
        // otherwise sell the SOONEST-to-expire stock first, which for an
        // already-expired batch means it gets sold before anything else,
        // the opposite of what's safe/legal for a pharmacy. Expired stock
        // still shows up via Inventory::expired() / the /alerts/writeoff
        // flow for the pharmacist to dispose of; it just can never be
        // deducted by a sale.
        // FOR UPDATE takes a row lock on every candidate batch for the rest
        // of this transaction, so a concurrent sale of the same medicine
        // (e.g. two POS terminals selling the last units at once) blocks
        // here until this transaction commits, then re-reads the current
        // qty_units — this is what prevents stock from going negative under
        // a race, rather than both transactions computing availability from
        // the same stale snapshot.
        // Date bound as a parameter (not SQL CURDATE()/date('now')) — same
        // portability convention as nearExpiry()/expired() below, since the
        // 'db.driver' config supports both MySQL (production) and SQLite
        // (local testing).
        $sel = $this->db->prepare(
            'SELECT id, batch_no, expiry_date, qty_units FROM medicine_batches
              WHERE medicine_id = :mid AND pharmacy_id = :pid AND qty_units > 0
                AND (expiry_date IS NULL OR expiry_date >= :today)
              ORDER BY (expiry_date IS NULL), expiry_date ASC, id ASC
              FOR UPDATE'
        );
        $sel->execute(['mid' => $medicineId, 'pid' => $pharmacyId, 'today' => date('Y-m-d')]);
        $batches = $sel->fetchAll();

        $available = array_sum(array_column($batches, 'qty_units'));
        if ($available < $units) {
            throw new RuntimeException(
                "Insufficient stock: need $units, have $available base units (excluding expired batches)."
            );
        }

        $remaining = $units;
        $deductions = [];
        foreach ($batches as $b) {
            if ($remaining <= 0) break;
            $take = min($remaining, (int)$b['qty_units']);

            $upd = $this->db->prepare(
                'UPDATE medicine_batches SET qty_units = qty_units - :t WHERE id = :id'
            );
            $upd->execute(['t' => $take, 'id' => $b['id']]);

            $this->logMovement(
                $pharmacyId, $medicineId, (int)$b['id'], -$take, $reason, $reference, $userId
            );

            $deductions[] = ['batch_id' => (int)$b['id'], 'units' => $take, 'batch_no' => $b['batch_no'], 'expiry_date' => $b['expiry_date']];
            $remaining -= $take;
        }

        return $deductions;
    }

    /**
     * Deduct from ONE specific batch the cashier explicitly chose (batch-level
     * billing). Same guarantees as deductWithinTransaction(): assumes the
     * caller already opened a transaction, locks the row (FOR UPDATE), never
     * goes negative, and logs a ledger movement so void/restore works
     * batch-for-batch exactly as it does for FEFO deductions.
     *
     * Refuses a batch that belongs to another pharmacy or another medicine
     * (tenant + integrity check — the id comes from the client) and an
     * already-expired batch (an expired batch can never be sold).
     *
     * @return array{batch_id:int,units:int,batch_no:?string,expiry_date:?string}
     */
    public function deductFromBatchWithinTransaction(
        int $pharmacyId, int $medicineId, int $batchId, int $units,
        string $reason = 'sale', ?string $reference = null, ?int $userId = null
    ): array {
        if ($units <= 0) {
            throw new RuntimeException('Deduction quantity must be positive.');
        }
        $sel = $this->db->prepare(
            'SELECT id, batch_no, qty_units, expiry_date FROM medicine_batches
              WHERE id = :id AND pharmacy_id = :pid AND medicine_id = :mid
              FOR UPDATE'
        );
        $sel->execute(['id' => $batchId, 'pid' => $pharmacyId, 'mid' => $medicineId]);
        $b = $sel->fetch();
        if (!$b) {
            throw new RuntimeException('The selected batch was not found for this medicine.');
        }
        $label = $b['batch_no'] !== null && $b['batch_no'] !== '' ? $b['batch_no'] : ('#' . $b['id']);
        if ($b['expiry_date'] !== null && $b['expiry_date'] < date('Y-m-d')) {
            throw new RuntimeException("Batch $label is expired and cannot be billed.");
        }
        if ((int)$b['qty_units'] < $units) {
            throw new RuntimeException(
                "Insufficient stock in batch $label: need $units, have " . (int)$b['qty_units'] . ' base units.'
            );
        }
        $this->db->prepare('UPDATE medicine_batches SET qty_units = qty_units - :t WHERE id = :id')
            ->execute(['t' => $units, 'id' => $batchId]);
        $this->logMovement($pharmacyId, $medicineId, $batchId, -$units, $reason, $reference, $userId);
        return ['batch_id' => $batchId, 'units' => $units, 'batch_no' => $b['batch_no'], 'expiry_date' => $b['expiry_date']];
    }

    /**
     * Put returned units back into ONE specific batch (a sales return). Same guarantees as the
     * deduction twin: caller owns the open transaction, the row is locked (FOR UPDATE), the batch
     * must belong to this pharmacy AND this medicine (the ids come from a form), and a ledger
     * movement (reason 'return', reference = the credit note number) records it — so stock can
     * always be reconciled from stock_movements.
     *
     * An already-expired batch is refused: expired stock is never put back on the sellable shelf.
     * (The return flow turns such lines into "discard" before it gets here.)
     */
    public function restockToBatchWithinTransaction(
        int $pharmacyId, int $medicineId, int $batchId, int $units,
        ?string $reference = null, ?int $userId = null, ?string $note = null
    ): void {
        if ($units <= 0) {
            throw new RuntimeException('Returned quantity must be positive.');
        }
        $sel = $this->db->prepare(
            'SELECT id, batch_no, expiry_date FROM medicine_batches
              WHERE id = :id AND pharmacy_id = :pid AND medicine_id = :mid FOR UPDATE'
        );
        $sel->execute(['id' => $batchId, 'pid' => $pharmacyId, 'mid' => $medicineId]);
        $b = $sel->fetch();
        if (!$b) {
            throw new RuntimeException('The batch to return this medicine to was not found.');
        }
        if ($b['expiry_date'] !== null && $b['expiry_date'] < date('Y-m-d')) {
            $label = $b['batch_no'] !== null && $b['batch_no'] !== '' ? $b['batch_no'] : ('#' . $b['id']);
            throw new RuntimeException("Batch $label is expired and cannot go back into sellable stock.");
        }
        $this->db->prepare('UPDATE medicine_batches SET qty_units = qty_units + :u WHERE id = :id')
            ->execute(['u' => $units, 'id' => $batchId]);
        $this->logMovement($pharmacyId, $medicineId, $batchId, $units, 'return', $reference, $userId, $note);
    }

    /**
     * Sellable (in stock, not expired) batches for a set of medicines, nearest
     * expiry first — ONE query for the whole set, so a search result list of
     * 15 medicines costs one round trip, not 15. Tenant-scoped.
     *
     * @param int[] $medicineIds
     * @return array<int,array> medicine_id => [ [id, batch_no, expiry_date, qty_units], ... ]
     */
    public function sellableBatchesFor(int $pharmacyId, array $medicineIds, ?string $today = null): array
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $medicineIds))));
        if (!$ids) return [];
        $ph = implode(',', array_fill(0, count($ids), '?'));
        $stmt = $this->db->prepare(
            "SELECT id, medicine_id, batch_no, expiry_date, qty_units
               FROM medicine_batches
              WHERE pharmacy_id = ? AND medicine_id IN ($ph) AND qty_units > 0
                AND (expiry_date IS NULL OR expiry_date >= ?)
              ORDER BY medicine_id, (expiry_date IS NULL), expiry_date ASC, id ASC"
        );
        $stmt->execute([$pharmacyId, ...$ids, $today ?? date('Y-m-d')]);
        $out = [];
        foreach ($stmt->fetchAll() as $r) {
            $out[(int)$r['medicine_id']][] = $r;
        }
        return $out;
    }

    /** Manual stock adjustment (damage, correction). Signed units. */
    public function adjust(
        int $pharmacyId, int $medicineId, int $batchId, int $signedUnits,
        string $reason = 'adjustment', ?int $userId = null, ?string $note = null
    ): void {
        $this->db->beginTransaction();
        try {
            // Ensure the batch belongs to this pharmacy. FOR UPDATE locks the
            // row so a concurrent adjustment/sale/receive on the same batch
            // can't race with this read-then-write.
            $chk = $this->db->prepare(
                'SELECT qty_units FROM medicine_batches
                  WHERE id = :id AND pharmacy_id = :pid AND medicine_id = :mid
                  FOR UPDATE'
            );
            $chk->execute(['id' => $batchId, 'pid' => $pharmacyId, 'mid' => $medicineId]);
            $current = $chk->fetchColumn();
            if ($current === false) {
                throw new RuntimeException('Batch not found for this pharmacy.');
            }
            if ((int)$current + $signedUnits < 0) {
                throw new RuntimeException('Adjustment would make stock negative.');
            }

            $upd = $this->db->prepare(
                'UPDATE medicine_batches SET qty_units = qty_units + :u WHERE id = :id'
            );
            $upd->execute(['u' => $signedUnits, 'id' => $batchId]);

            $this->logMovement($pharmacyId, $medicineId, $batchId, $signedUnits, $reason, null, $userId, $note);
            $this->db->commit();
        } catch (\Throwable $e) {
            $this->db->rollBack();
            throw $e;
        }
    }

    /** Batches expiring on/before a date (near-expiry alerts). */
    public function nearExpiry(int $pharmacyId, string $beforeDate): array
    {
        $stmt = $this->db->prepare(
            'SELECT b.*, m.name FROM medicine_batches b
               JOIN medicines m ON m.id = b.medicine_id
              WHERE b.pharmacy_id = :pid AND b.qty_units > 0
                AND b.expiry_date IS NOT NULL AND b.expiry_date <= :d
              ORDER BY b.expiry_date ASC'
        );
        $stmt->execute(['pid' => $pharmacyId, 'd' => $beforeDate]);
        return $stmt->fetchAll();
    }

    /**
     * Batches already expired as of $today (still holding stock).
     * These are dead stock that should be written off.
     */
    public function expired(int $pharmacyId, string $today): array
    {
        $stmt = $this->db->prepare(
            'SELECT b.*, m.name,
                    m.units_per_pack, m.packs_per_case, m.base_unit, m.pack_unit, m.case_unit,
                    m.purchase_pack_price
               FROM medicine_batches b
               JOIN medicines m ON m.id = b.medicine_id
              WHERE b.pharmacy_id = :pid AND b.qty_units > 0
                AND b.expiry_date IS NOT NULL AND b.expiry_date < :d
              ORDER BY b.expiry_date ASC'
        );
        $stmt->execute(['pid' => $pharmacyId, 'd' => $today]);
        return $stmt->fetchAll();
    }

    /**
     * Batches expiring within a window: on/after $today and on/before $until.
     * (i.e. not yet expired, but expiring soon.)
     */
    public function expiringBetween(int $pharmacyId, string $today, string $until): array
    {
        $stmt = $this->db->prepare(
            'SELECT b.*, m.name,
                    m.units_per_pack, m.packs_per_case, m.base_unit, m.pack_unit, m.case_unit,
                    m.purchase_pack_price
               FROM medicine_batches b
               JOIN medicines m ON m.id = b.medicine_id
              WHERE b.pharmacy_id = :pid AND b.qty_units > 0
                AND b.expiry_date IS NOT NULL
                AND b.expiry_date >= :today AND b.expiry_date <= :until
              ORDER BY b.expiry_date ASC'
        );
        $stmt->execute(['pid' => $pharmacyId, 'today' => $today, 'until' => $until]);
        return $stmt->fetchAll();
    }

    /**
     * Same window as expiringBetween(), but a count only — no batch/medicine
     * columns fetched, no join. Used where only the number is needed (e.g.
     * a dashboard tile), so a growing catalog never spends time hydrating
     * rows that are immediately discarded.
     */
    public function countExpiringBetween(int $pharmacyId, string $today, string $until): int
    {
        $stmt = $this->db->prepare(
            'SELECT COUNT(*)
               FROM medicine_batches b
              WHERE b.pharmacy_id = :pid AND b.qty_units > 0
                AND b.expiry_date IS NOT NULL
                AND b.expiry_date >= :today AND b.expiry_date <= :until'
        );
        $stmt->execute(['pid' => $pharmacyId, 'today' => $today, 'until' => $until]);
        return (int)$stmt->fetchColumn();
    }

    /** Batches that already expired and still hold stock — a count only (dashboard). */
    public function countExpired(int $pharmacyId, string $today): int
    {
        $stmt = $this->db->prepare(
            'SELECT COUNT(*) FROM medicine_batches
              WHERE pharmacy_id = :pid AND qty_units > 0 AND expiry_date IS NOT NULL AND expiry_date < :d'
        );
        $stmt->execute(['pid' => $pharmacyId, 'd' => $today]);
        return (int)$stmt->fetchColumn();
    }

    /** Find one batch (tenant-scoped) — used before a write-off. */
    public function findBatch(int $pharmacyId, int $batchId): ?array
    {
        $stmt = $this->db->prepare(
            'SELECT b.*, m.units_per_pack FROM medicine_batches b
               JOIN medicines m ON m.id = b.medicine_id
              WHERE b.id = :id AND b.pharmacy_id = :pid LIMIT 1'
        );
        $stmt->execute(['id' => $batchId, 'pid' => $pharmacyId]);
        return $stmt->fetch() ?: null;
    }

    /**
     * Write off an entire batch (expiry or damage). Sets qty to 0 and
     * records the negative movement with the given reason.
     */
    public function writeOffBatch(int $pharmacyId, int $batchId, string $reason = 'expiry', ?int $userId = null, ?string $note = null): void
    {
        $batch = $this->findBatch($pharmacyId, $batchId);
        if (!$batch) {
            throw new RuntimeException('Batch not found for this pharmacy.');
        }
        $qty = (int)$batch['qty_units'];
        if ($qty <= 0) return; // nothing to write off
        $this->adjust($pharmacyId, (int)$batch['medicine_id'], $batchId, -$qty, $reason, $userId, $note);
    }

    private function logMovement(
        int $pharmacyId, int $medicineId, ?int $batchId, int $change,
        string $reason, ?string $reference, ?int $userId, ?string $note = null
    ): void {
        $stmt = $this->db->prepare(
            'INSERT INTO stock_movements
               (pharmacy_id, medicine_id, batch_id, change_units, reason, reference, user_id, note)
             VALUES (:pid, :mid, :bid, :chg, :reason, :ref, :uid, :note)'
        );
        $stmt->execute([
            'pid' => $pharmacyId, 'mid' => $medicineId, 'bid' => $batchId,
            'chg' => $change, 'reason' => $reason, 'ref' => $reference,
            'uid' => $userId, 'note' => $note,
        ]);
    }
}
