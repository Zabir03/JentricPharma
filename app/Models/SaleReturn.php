<?php
namespace App\Models;

use PDO;
use RuntimeException;

/**
 * Sales returns — retail AND distributor. A return is its own transaction and document (a credit
 * note, CN-000001…), never an edit or a delete of the original sale:
 *
 *  - Stock: returned units are put back into the SAME batch they were sold from (or a batch the
 *    operator picks, for a line that was sold across several batches) through the same locked,
 *    ledgered path stock uses everywhere; a line marked "discard" (damaged / expired / not fit to
 *    resell) is recorded but never re-enters sellable stock. An expired batch is always "discard".
 *  - Money: each returned line is a cumulative-rounded share of the ORIGINAL sale line (price, GST,
 *    discount as invoiced — never today's price list), so the returns of one line can never add up
 *    to more than the line, and returning everything refunds exactly what the invoice charged for
 *    the goods. Freight / other charges are not refunded by a return.
 *  - Settlement: a retail return is refunded (cash/UPI/card/bank). A distributor return first
 *    reduces the invoice's unpaid balance; the rest is refunded, or kept as an open credit note.
 *  - Safety: the sale row is locked for the whole return, so two returns of one invoice queue and
 *    the second sees the first (no over-return); the request's idempotency key makes a double
 *    submit return the SAME credit note; everything is tenant-scoped by pharmacy_id.
 *  - Interaction with edits: an invoice with a return can no longer be edited or voided (see
 *    Sale::editSale()); until then it is edited normally.
 */
class SaleReturn
{
    public const REASONS = [
        'wrong_medicine'  => 'Wrong medicine',
        'damaged'         => 'Damaged product',
        'expired'         => 'Expired product',
        'near_expiry'     => 'Near-expiry issue',
        'excess_quantity' => 'Excess quantity',
        'customer_return' => 'Customer return',
        'billing_mistake' => 'Billing mistake',
        'product_issue'   => 'Product issue',
        'other'           => 'Other',
    ];
    /** Reasons whose goods are, by default, not put back on the shelf (the operator can still change each line). */
    public const DISCARD_BY_DEFAULT = ['damaged', 'expired', 'product_issue'];

    public const METHODS = [
        'cash' => 'Cash', 'upi' => 'UPI', 'card' => 'Card', 'bank' => 'Bank transfer',
        'credit_note' => 'Credit note (settled later)',
    ];

    public function __construct(private PDO $db, private Inventory $inventory) {}

    // ------------------------------------------------------------------ what can still be returned

    /**
     * The invoice and, per line, per batch: how many units were sold, already returned and are still
     * returnable. Tenant-scoped. Safe to call inside a transaction (create() does, after locking the sale).
     *
     * @return array{sale:array,lines:array}|null null when the sale isn't this pharmacy's
     */
    public function eligibility(int $pharmacyId, int $saleId): ?array
    {
        $st = $this->db->prepare('SELECT * FROM sales WHERE id = :id AND pharmacy_id = :pid LIMIT 1');
        $st->execute(['id' => $saleId, 'pid' => $pharmacyId]);
        $sale = $st->fetch();
        if (!$sale) return null;

        $it = $this->db->prepare('SELECT * FROM sale_items WHERE sale_id = :sid ORDER BY id');
        $it->execute(['sid' => $saleId]);
        $items = $it->fetchAll();

        // What the invoice currently holds out of each batch, from the stock ledger (net of an edit's
        // restore). This is the physical truth for lines that were FEFO-split across batches.
        $led = $this->db->prepare(
            "SELECT medicine_id, batch_id, -SUM(change_units) AS units
               FROM stock_movements
              WHERE pharmacy_id = :pid AND reference = :inv AND reason IN ('sale','return') AND batch_id IS NOT NULL
              GROUP BY medicine_id, batch_id HAVING SUM(change_units) < 0"
        );
        $led->execute(['pid' => $pharmacyId, 'inv' => $sale['invoice_no']]);
        $pool = [];
        foreach ($led->fetchAll() as $r) $pool[(int)$r['medicine_id']][(int)$r['batch_id']] = (int)$r['units'];
        // lines with an explicit batch account for their own units first
        foreach ($items as $i) {
            if ($i['batch_id'] !== null) {
                $m = (int)$i['medicine_id']; $b = (int)$i['batch_id'];
                if (isset($pool[$m][$b])) $pool[$m][$b] = max(0, $pool[$m][$b] - self::units($i));
            }
        }

        $ret = $this->db->prepare(
            'SELECT ri.sale_item_id, ri.batch_id, SUM(ri.qty_units) AS units
               FROM sale_return_items ri JOIN sale_returns r ON r.id = ri.return_id
              WHERE r.pharmacy_id = :pid AND r.sale_id = :sid GROUP BY ri.sale_item_id, ri.batch_id'
        );
        $ret->execute(['pid' => $pharmacyId, 'sid' => $saleId]);
        $returned = [];
        foreach ($ret->fetchAll() as $r) $returned[(int)$r['sale_item_id']][(int)($r['batch_id'] ?? 0)] = (int)$r['units'];

        // Allocate each line to batches.
        $allocs = [];
        $needBatches = [];
        foreach ($items as $i) {
            $id = (int)$i['id']; $need = self::units($i); $m = (int)$i['medicine_id'];
            if ($i['batch_id'] !== null) {
                $allocs[$id] = [['batch_id' => (int)$i['batch_id'], 'sold' => $need]];
                $needBatches[(int)$i['batch_id']] = true;
                continue;
            }
            $allocs[$id] = [];
            foreach ($pool[$m] ?? [] as $b => $avail) {
                if ($need <= 0) break;
                $take = min($avail, $need);
                if ($take <= 0) continue;
                $allocs[$id][] = ['batch_id' => $b, 'sold' => $take];
                $pool[$m][$b] -= $take; $need -= $take; $needBatches[$b] = true;
            }
            if ($need > 0) $allocs[$id][] = ['batch_id' => null, 'sold' => $need]; // no batch record (very old invoice)
        }

        $batchInfo = [];
        if ($needBatches) {
            $ph = implode(',', array_fill(0, count($needBatches), '?'));
            $bq = $this->db->prepare("SELECT id, batch_no, expiry_date FROM medicine_batches WHERE pharmacy_id = ? AND id IN ($ph)");
            $bq->execute([$pharmacyId, ...array_keys($needBatches)]);
            foreach ($bq->fetchAll() as $b) $batchInfo[(int)$b['id']] = $b;
        }

        $today = date('Y-m-d');
        $lines = [];
        foreach ($items as $i) {
            $id = (int)$i['id'];
            $rows = []; $eligibleTotal = 0; $soldTotal = 0; $retTotal = 0;
            foreach ($allocs[$id] as $a) {
                $b = $a['batch_id'];
                $done = (int)($returned[$id][(int)($b ?? 0)] ?? 0);
                $elig = max(0, $a['sold'] - $done);
                $info = $b !== null ? ($batchInfo[$b] ?? null) : null;
                $exp = $info['expiry_date'] ?? ($i['expiry_date'] ?? null);
                $rows[] = [
                    'batch_id' => $b,
                    'batch_no' => $info['batch_no'] ?? ($i['batch_no'] ?? null),
                    'expiry_date' => $exp,
                    'sold' => $a['sold'], 'returned' => $done, 'eligible' => $elig,
                    'expired' => $exp !== null && $exp < $today,
                    'can_restock' => $b !== null && !($exp !== null && $exp < $today),
                ];
                $eligibleTotal += $elig; $soldTotal += $a['sold']; $retTotal += $done;
            }
            $lines[] = [
                'sale_item_id' => $id, 'medicine_id' => (int)$i['medicine_id'], 'medicine_name' => $i['medicine_name'],
                'hsn_code' => $i['hsn_code'], 'units_per_pack' => max(1, (int)($i['units_per_pack'] ?? 1)),
                'qty_units' => (int)$i['qty_units'], 'free_units' => (int)($i['free_qty_units'] ?? 0),
                'unit_price' => (float)$i['unit_price'], 'discount_pct' => (float)$i['discount_pct'], 'gst_pct' => (float)$i['gst_pct'],
                'line_total' => (float)$i['line_total'],
                'sold_units' => $soldTotal, 'returned_units' => $retTotal, 'eligible_units' => $eligibleTotal,
                'allocations' => $rows, 'item' => $i,
            ];
        }
        return ['sale' => $sale, 'lines' => $lines];
    }

    private static function units(array $saleItem): int
    {
        return (int)$saleItem['qty_units'] + (int)($saleItem['free_qty_units'] ?? 0);
    }

    // ------------------------------------------------------------------ creating a return

    /**
     * @param array $lines list of ['sale_item_id'=>int, 'batch_id'=>?int, 'qty_units'=>int (base units),
     *        'stock_action'=>'restock'|'discard'|null (null = the reason's default)]
     * @param array $meta reason_code, reason_note, refund_method, refund_reference, user_id, idempotency_key
     * @return array the credit note header (id, return_no, refund_total, balance_adjusted, refund_paid,
     *         credit_open, return_status) — plus 'already_processed' => true for a repeated idempotency key
     * @throws RuntimeException with a plain-language message for anything the operator can fix
     */
    public function create(int $pharmacyId, int $saleId, array $lines, array $meta): array
    {
        $key = trim((string)($meta['idempotency_key'] ?? ''));
        if ($key !== '' && ($dup = $this->findByKey($pharmacyId, $key))) return $dup + ['already_processed' => true];

        $reason = (string)($meta['reason_code'] ?? 'other');
        if (!isset(self::REASONS[$reason])) throw new RuntimeException('Please choose a valid return reason.');
        $note = mb_substr(trim(strip_tags((string)($meta['reason_note'] ?? ''))), 0, 255);
        $method = (string)($meta['refund_method'] ?? 'cash');
        if (!isset(self::METHODS[$method])) throw new RuntimeException('Please choose how the refund is settled.');
        $ref = mb_substr(trim(strip_tags((string)($meta['refund_reference'] ?? ''))), 0, 80);
        $userId = $meta['user_id'] ?? null;

        // merge duplicate (line, batch) rows in the request so one line can't be over-returned by repetition
        $want = [];
        foreach ($lines as $l) {
            $q = $l['qty_units'] ?? 0;
            if ($q === '' || $q === null || (is_numeric($q) && (int)$q === 0)) continue;
            if (!is_numeric($q) || (float)$q != (int)$q || (int)$q < 0) throw new RuntimeException('Return quantities must be whole numbers.');
            $k = (int)($l['sale_item_id'] ?? 0) . ':' . (int)($l['batch_id'] ?? 0);
            $want[$k] ??= ['sale_item_id' => (int)$l['sale_item_id'], 'batch_id' => ($l['batch_id'] ?? null) ? (int)$l['batch_id'] : null, 'qty' => 0, 'action' => $l['stock_action'] ?? null];
            $want[$k]['qty'] += (int)$q;
            if (!empty($l['stock_action'])) $want[$k]['action'] = $l['stock_action'];
        }
        if (!$want) throw new RuntimeException('Enter the quantity to return for at least one medicine.');

        $this->ensureCounter($pharmacyId);
        for ($attempt = 1; ; $attempt++) {
            try {
                return $this->createOnce($pharmacyId, $saleId, $want, $reason, $note, $method, $ref, $userId, $key);
            } catch (\PDOException $e) {
                $transient = $e->getCode() === '40001' || (int)($e->errorInfo[1] ?? 0) === 1205;
                if (!$transient || $attempt >= 4) throw $e;
                usleep(random_int(15000, 90000) * $attempt);
            }
        }
    }

    private function createOnce(int $pid, int $saleId, array $want, string $reason, string $note, string $method, string $ref, ?int $userId, string $key): array
    {
        $this->db->beginTransaction();
        try {
            // Lock the invoice: concurrent returns / edits / voids of it queue here, and each one then sees the previous.
            $lock = $this->db->prepare('SELECT id FROM sales WHERE id = :id AND pharmacy_id = :pid FOR UPDATE');
            $lock->execute(['id' => $saleId, 'pid' => $pid]);
            if (!$lock->fetch()) throw new RuntimeException('Invoice not found.');
            if ($key !== '' && ($dup = $this->findByKey($pid, $key))) { $this->db->rollBack(); return $dup + ['already_processed' => true]; }

            $el = $this->eligibility($pid, $saleId);
            $sale = $el['sale'];
            if ($sale['status'] !== 'completed') throw new RuntimeException('Only a completed invoice can have a return (this one is ' . $sale['status'] . ').');
            $isDist = ($sale['billing_type'] ?? 'retail') === 'distributor';
            if ($method === 'credit_note' && !$isDist) throw new RuntimeException('A retail return is refunded — choose cash, UPI, card or bank transfer.');

            $byItem = [];
            foreach ($el['lines'] as $ln) $byItem[$ln['sale_item_id']] = $ln;

            $odPct = (float)$sale['overall_discount_pct'];
            $retBefore = [];     // units of each line already returned (this return adds to it as we go)
            foreach ($byItem as $id => $ln) $retBefore[$id] = $ln['returned_units'];

            $rows = []; $sum = ['subtotal' => 0.0, 'discount' => 0.0, 'gst' => 0.0, 'cgst' => 0.0, 'sgst' => 0.0, 'igst' => 0.0, 'refund' => 0.0, 'overall' => 0.0];
            foreach ($want as $w) {
                $ln = $byItem[$w['sale_item_id']] ?? null;
                if (!$ln) throw new RuntimeException('This invoice was changed after the return form was opened (or a line does not belong to it). Please reopen the invoice and start the return again.');
                $alloc = null;
                foreach ($ln['allocations'] as $a) if (($a['batch_id'] ?? 0) === ($w['batch_id'] ?? 0)) { $alloc = $a; break; }
                if (!$alloc) throw new RuntimeException('That batch was not sold on this invoice for ' . $ln['medicine_name'] . '.');
                if ($w['qty'] > $alloc['eligible']) {
                    throw new RuntimeException(
                        'Only ' . $alloc['eligible'] . ' unit' . ($alloc['eligible'] == 1 ? '' : 's') . ' of ' . $ln['medicine_name']
                        . ($alloc['batch_no'] ? ' (batch ' . $alloc['batch_no'] . ')' : '') . ' can still be returned (sold ' . $alloc['sold']
                        . ', already returned ' . $alloc['returned'] . ').'
                    );
                }
                $action = $w['action'] ?? null;
                if ($action !== 'restock' && $action !== 'discard') $action = in_array($reason, self::DISCARD_BY_DEFAULT, true) ? 'discard' : 'restock';
                if ($action === 'restock' && !$alloc['can_restock']) {
                    // expired batch (or no batch record): never back onto the sellable shelf
                    $action = 'discard';
                }

                $it = $ln['item']; $U = $ln['sold_units']; $R = $retBefore[$ln['sale_item_id']]; $r = $w['qty'];
                $share = fn(string $col) => round((float)$it[$col] * ($R + $r) / $U, 2) - round((float)$it[$col] * $R / $U, 2);
                $lineTotal = $share('line_total');
                $overall = $odPct > 0 ? round($lineTotal * $odPct / 100, 2) : 0.0;
                $row = [
                    'sale_item_id' => $ln['sale_item_id'], 'medicine_id' => $ln['medicine_id'], 'batch_id' => $alloc['batch_id'],
                    'batch_no' => $alloc['batch_no'], 'expiry_date' => $alloc['expiry_date'],
                    'medicine_name' => $ln['medicine_name'], 'hsn_code' => $ln['hsn_code'], 'qty_units' => $r,
                    'unit_price' => (float)$it['unit_price'], 'unit_cost' => (float)($it['unit_cost'] ?? 0),
                    'discount_pct' => (float)$it['discount_pct'], 'gst_pct' => (float)$it['gst_pct'],
                    'line_subtotal' => $share('line_subtotal'), 'discount_amt' => $share('discount_amt'),
                    'gst_amt' => $share('gst_amt'), 'cgst_amt' => $share('cgst_amt'), 'sgst_amt' => $share('sgst_amt'), 'igst_amt' => $share('igst_amt'),
                    'line_total' => $lineTotal, 'overall_share' => $overall, 'refund_amt' => round($lineTotal - $overall, 2),
                    'stock_action' => $action,
                ];
                $retBefore[$ln['sale_item_id']] += $r;
                $rows[] = $row;
            }

            // Does this return finish the invoice? Then true it up so returns add up to exactly what the goods cost.
            $remaining = 0;
            foreach ($el['lines'] as $ln) {
                $thisNow = 0;
                foreach ($rows as $row) if ($row['sale_item_id'] === $ln['sale_item_id']) $thisNow += $row['qty_units'];
                $remaining += $ln['eligible_units'] - $thisNow;
            }
            $sumRefund = round(array_sum(array_column($rows, 'refund_amt')), 2);
            $goodsValue = round((float)$sale['grand_total'] - (float)$sale['other_charges'], 2);
            if ($remaining === 0) {
                $adj = round($goodsValue - (float)$sale['returned_total'] - $sumRefund, 2);
                if (abs($adj) <= 1.00 && abs($adj) > 0.0) {
                    $last = count($rows) - 1;
                    $rows[$last]['refund_amt'] = round($rows[$last]['refund_amt'] + $adj, 2);
                    $rows[$last]['overall_share'] = round($rows[$last]['overall_share'] - $adj, 2);
                }
            }
            foreach ($rows as $row) {
                $sum['subtotal'] += $row['line_subtotal']; $sum['discount'] += $row['discount_amt']; $sum['gst'] += $row['gst_amt'];
                $sum['cgst'] += $row['cgst_amt']; $sum['sgst'] += $row['sgst_amt']; $sum['igst'] += $row['igst_amt'];
                $sum['refund'] += $row['refund_amt']; $sum['overall'] += $row['overall_share'];
            }
            foreach ($sum as $k => $v) $sum[$k] = round($v, 2);

            $newReturned = round((float)$sale['returned_total'] + $sum['refund'], 2);
            if ($newReturned > (float)$sale['grand_total'] + 0.005) {
                throw new RuntimeException('This return would refund more than the invoice total.');
            }

            // Settlement. Distributor: unpaid balance first; then refund or an open credit note.
            $applied = $isDist ? min(round((float)$sale['balance_due'], 2), $sum['refund']) : 0.0;
            $rest = round($sum['refund'] - $applied, 2);
            $paidOut = $method === 'credit_note' ? 0.0 : $rest;
            $creditOpen = $method === 'credit_note' ? $rest : 0.0;

            $returnNo = $this->nextNo($pid);
            $this->db->prepare(
                'INSERT INTO sale_returns
                   (pharmacy_id, sale_id, return_no, billing_type, reason_code, reason_note,
                    subtotal, discount_total, gst_total, cgst_total, sgst_total, igst_total, overall_discount_amt,
                    refund_total, balance_adjusted, refund_paid, credit_open, refund_method, refund_reference, idempotency_key, created_by)
                 VALUES (:pid, :sid, :no, :bt, :rc, :rn, :sub, :disc, :gst, :cgst, :sgst, :igst, :od,
                         :ref, :adj, :paid, :open, :method, :rref, :idem, :uid)'
            )->execute([
                'pid' => $pid, 'sid' => $saleId, 'no' => $returnNo, 'bt' => $isDist ? 'distributor' : 'retail',
                'rc' => $reason, 'rn' => $note !== '' ? $note : null,
                'sub' => $sum['subtotal'], 'disc' => $sum['discount'], 'gst' => $sum['gst'],
                'cgst' => $sum['cgst'], 'sgst' => $sum['sgst'], 'igst' => $sum['igst'], 'od' => $sum['overall'],
                'ref' => $sum['refund'], 'adj' => $applied, 'paid' => $paidOut, 'open' => $creditOpen,
                'method' => $method, 'rref' => $ref !== '' ? $ref : null, 'idem' => $key !== '' ? $key : null, 'uid' => $userId,
            ]);
            $returnId = (int)$this->db->lastInsertId();

            $ins = $this->db->prepare(
                'INSERT INTO sale_return_items
                   (return_id, sale_item_id, medicine_id, batch_id, batch_no, expiry_date, medicine_name, hsn_code, qty_units,
                    unit_price, unit_cost, discount_pct, gst_pct, line_subtotal, discount_amt, gst_amt, cgst_amt, sgst_amt, igst_amt,
                    line_total, overall_share, refund_amt, stock_action)
                 VALUES (:rid, :sii, :mid, :bid, :bno, :bexp, :mname, :hsn, :qty,
                         :up, :uc, :dp, :gp, :ls, :da, :ga, :ca, :sa, :ia, :lt, :os, :ra, :act)'
            );
            foreach ($rows as $row) {
                if ($row['stock_action'] === 'restock') {
                    $this->inventory->restockToBatchWithinTransaction(
                        $pid, $row['medicine_id'], (int)$row['batch_id'], $row['qty_units'], $returnNo, $userId, 'Sales return of ' . $sale['invoice_no']
                    );
                }
                $ins->execute([
                    'rid' => $returnId, 'sii' => $row['sale_item_id'], 'mid' => $row['medicine_id'], 'bid' => $row['batch_id'],
                    'bno' => $row['batch_no'], 'bexp' => $row['expiry_date'], 'mname' => $row['medicine_name'], 'hsn' => $row['hsn_code'],
                    'qty' => $row['qty_units'], 'up' => $row['unit_price'], 'uc' => $row['unit_cost'], 'dp' => $row['discount_pct'], 'gp' => $row['gst_pct'],
                    'ls' => $row['line_subtotal'], 'da' => $row['discount_amt'], 'ga' => $row['gst_amt'], 'ca' => $row['cgst_amt'],
                    'sa' => $row['sgst_amt'], 'ia' => $row['igst_amt'], 'lt' => $row['line_total'], 'os' => $row['overall_share'],
                    'ra' => $row['refund_amt'], 'act' => $row['stock_action'],
                ]);
            }

            $status = $remaining === 0 ? 'full' : 'partial';
            $newBalance = round(max(0.0, (float)$sale['balance_due'] - $applied), 2);
            $pstatus = $newBalance <= 0.001 ? 'paid' : ((float)$sale['amount_paid'] > 0 ? 'partial' : 'unpaid');
            $this->db->prepare(
                'UPDATE sales SET return_status = :rs, returned_total = :rt, balance_due = :bd, payment_status = :ps
                  WHERE id = :id AND pharmacy_id = :pid'
            )->execute(['rs' => $status, 'rt' => $newReturned, 'bd' => $newBalance, 'ps' => $pstatus, 'id' => $saleId, 'pid' => $pid]);

            $this->db->commit();
            return [
                'id' => $returnId, 'return_no' => $returnNo, 'sale_id' => $saleId, 'invoice_no' => $sale['invoice_no'],
                'refund_total' => $sum['refund'], 'balance_adjusted' => $applied, 'refund_paid' => $paidOut, 'credit_open' => $creditOpen,
                'return_status' => $status, 'gst_total' => $sum['gst'],
            ];
        } catch (\Throwable $e) {
            if ($this->db->inTransaction()) $this->db->rollBack();
            throw $e;
        }
    }

    // ------------------------------------------------------------------ reading

    private function findByKey(int $pid, string $key): ?array
    {
        $st = $this->db->prepare('SELECT r.*, s.invoice_no, s.return_status FROM sale_returns r JOIN sales s ON s.id = r.sale_id WHERE r.pharmacy_id = :p AND r.idempotency_key = :k LIMIT 1');
        $st->execute(['p' => $pid, 'k' => $key]);
        $r = $st->fetch();
        if (!$r) return null;
        return [
            'id' => (int)$r['id'], 'return_no' => $r['return_no'], 'sale_id' => (int)$r['sale_id'], 'invoice_no' => $r['invoice_no'],
            'refund_total' => (float)$r['refund_total'], 'balance_adjusted' => (float)$r['balance_adjusted'], 'refund_paid' => (float)$r['refund_paid'],
            'credit_open' => (float)$r['credit_open'], 'return_status' => $r['return_status'], 'gst_total' => (float)$r['gst_total'],
        ];
    }

    /** One credit note with its lines and the original invoice's number/customer. Tenant-scoped. */
    public function find(int $pharmacyId, int $id): ?array
    {
        $st = $this->db->prepare(
            'SELECT r.*, s.invoice_no, s.created_at AS invoice_date, s.customer_name, s.customer_phone, s.customer_address, s.customer_gst_number,
                    s.customer_state_code, s.customer_pin, s.place_of_supply_state_code, s.tax_type, s.status AS sale_status, u.name AS created_by_name
               FROM sale_returns r JOIN sales s ON s.id = r.sale_id AND s.pharmacy_id = r.pharmacy_id
               LEFT JOIN users u ON u.id = r.created_by
              WHERE r.id = :id AND r.pharmacy_id = :pid LIMIT 1'
        );
        $st->execute(['id' => $id, 'pid' => $pharmacyId]);
        $r = $st->fetch();
        if (!$r) return null;
        $it = $this->db->prepare('SELECT * FROM sale_return_items WHERE return_id = :rid ORDER BY id');
        $it->execute(['rid' => $id]);
        $r['items'] = $it->fetchAll();
        return $r;
    }

    /** The credit notes recorded against one invoice, oldest first. */
    public function forSale(int $pharmacyId, int $saleId): array
    {
        $st = $this->db->prepare(
            'SELECT r.id, r.return_no, r.created_at, r.reason_code, r.refund_total, r.refund_paid, r.balance_adjusted, r.credit_open, r.refund_method, u.name AS created_by_name
               FROM sale_returns r LEFT JOIN users u ON u.id = r.created_by
              WHERE r.pharmacy_id = :pid AND r.sale_id = :sid ORDER BY r.id'
        );
        $st->execute(['pid' => $pharmacyId, 'sid' => $saleId]);
        return $st->fetchAll();
    }

    /** Return history, newest first: filters q (credit-note / invoice no / customer), from, to (dates). */
    public function history(int $pharmacyId, array $filters = [], int $page = 1, int $perPage = 25): array
    {
        $where = ['r.pharmacy_id = :pid']; $p = ['pid' => $pharmacyId];
        $q = trim((string)($filters['q'] ?? ''));
        if ($q !== '') {
            $where[] = '(r.return_no LIKE :q1 OR s.invoice_no LIKE :q2 OR s.customer_name LIKE :q3 OR s.customer_phone LIKE :q4)';
            $like = '%' . addcslashes($q, '%_\\') . '%';
            $p['q1'] = $p['q2'] = $p['q3'] = $p['q4'] = $like;
        }
        if (!empty($filters['from'])) { $where[] = 'r.created_at >= :f'; $p['f'] = $filters['from']; }
        if (!empty($filters['to'])) { $where[] = 'r.created_at < :t'; $p['t'] = date('Y-m-d', strtotime($filters['to'] . ' +1 day')); }
        $w = implode(' AND ', $where);
        $cnt = $this->db->prepare("SELECT COUNT(*), COALESCE(SUM(r.refund_total),0) FROM sale_returns r JOIN sales s ON s.id = r.sale_id WHERE $w");
        $cnt->execute($p);
        [$total, $sumRefund] = array_map('floatval', $cnt->fetch(PDO::FETCH_NUM));
        $perPage = max(1, min(100, $perPage));
        $pages = max(1, (int)ceil($total / $perPage));
        $page = max(1, min($pages, $page));
        $off = ($page - 1) * $perPage;
        $st = $this->db->prepare(
            "SELECT r.*, s.invoice_no, s.customer_name, s.customer_phone
               FROM sale_returns r JOIN sales s ON s.id = r.sale_id
              WHERE $w ORDER BY r.id DESC LIMIT $perPage OFFSET $off"
        );
        $st->execute($p);
        return ['rows' => $st->fetchAll(), 'total' => (int)$total, 'sum_refund' => round($sumRefund, 2), 'pages' => $pages, 'page' => $page];
    }

    // ------------------------------------------------------------------ numbering (CN-000001, race-free, like invoices)

    /** Seed this pharmacy's CN counter once (outside any transaction, like Sale::ensureInvoiceCounter). */
    private function ensureCounter(int $pid): void
    {
        $this->db->prepare(
            "INSERT IGNORE INTO invoice_counters (pharmacy_id, series, last_no)
             SELECT :pid, 'CN', COALESCE(MAX(CAST(SUBSTRING(return_no, 4) AS UNSIGNED)), 0)
               FROM sale_returns WHERE pharmacy_id = :pid2 AND return_no LIKE 'CN-%'"
        )->execute(['pid' => $pid, 'pid2' => $pid]);
    }

    /** Inside the return's transaction: the counter row stays locked until commit, so numbers never collide or skip. */
    private function nextNo(int $pid): string
    {
        $this->db->prepare("UPDATE invoice_counters SET last_no = last_no + 1 WHERE pharmacy_id = :pid AND series = 'CN'")->execute(['pid' => $pid]);
        $st = $this->db->prepare("SELECT last_no FROM invoice_counters WHERE pharmacy_id = :pid AND series = 'CN'");
        $st->execute(['pid' => $pid]);
        return 'CN-' . str_pad((string)(int)$st->fetchColumn(), 6, '0', STR_PAD_LEFT);
    }
}
