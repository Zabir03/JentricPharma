<?php
namespace App\Models;

use PDO;
use RuntimeException;
use App\Core\UnitEngine;
use App\Core\BillingEngine;
use App\Models\Inventory;

/**
 * Sales / POS checkout.
 *
 * checkout() is fully atomic: it prices every line, deducts stock via FEFO,
 * and writes the invoice + items in ONE transaction. If any line lacks
 * stock, the whole sale rolls back — you never get an invoice that sold
 * stock you didn't have.
 */
class Sale
{
    public function __construct(private PDO $db, private Inventory $inventory) {}

    /**
     * Price every line of a cart against this pharmacy's CURRENT medicine data
     * (never anything the browser sent) through the one shared BillingEngine —
     * the same computation for a brand-new checkout() and for editSale()
     * re-pricing an existing invoice, so the two can never disagree about
     * what a line costs.
     *
     * Cart line: medicine_id, qty_units, discount_pct, and optionally
     * batch_id, free_units, rate_pack (the last two are only honoured for
     * distributor bills — see $opts).
     *
     * @param array $opts overall_discount_pct, other_charges, distributor (bool:
     *        enables free_units + rate_pack overrides, other charges and round-off),
     *        edit (['rate_override_ok'=>bool] when re-pricing an existing invoice: a line's rate may
     *        then only be the ORIGINAL rate or today's list price — anything else needs
     *        rate_override_ok, i.e. an advanced distributor invoice),
     *        carry (list index => ['unit_price','gst_pct','hsn_code']: the ORIGINAL invoice's snapshot
     *        for a line that is being kept, so editing an old invoice never re-rates it)
     * @return array BillingEngine::price() result (lines carry the snapshot
     *         fields — hsn, manufacturer, batch, expiry, MRP, unit cost).
     */
    private function priceCart(int $pharmacyId, array $cart, ?string $customerGstNumber = null, array $opts = []): array
    {
        $isDist = !empty($opts['distributor']);

        // Seller's own state — one lightweight lookup per checkout/edit
        // (not per line). See UnitEngine::resolveTaxSplit() for why an unset
        // seller state safely falls back to intrastate rather than ever
        // producing an interstate invoice by accident.
        $stateStmt = $this->db->prepare('SELECT state_code FROM pharmacies WHERE id = :id LIMIT 1');
        $stateStmt->execute(['id' => $pharmacyId]);
        $sellerStateCode = $stateStmt->fetchColumn() ?: null;

        $ids = array_values(array_unique(array_map(fn($l) => (int)$l['medicine_id'], $cart)));
        $placeholders = implode(',', array_fill(0, count($ids), '?'));
        // (an EDIT may keep a line whose medicine has been archived since — it just can't be added anew)
        $stmt = $this->db->prepare(
            "SELECT id, name, generic_name, manufacturer, units_per_pack, sale_pack_price, purchase_pack_price,
                    mrp_pack_price, gst_pct, hsn_code
               FROM medicines
              WHERE id IN ($placeholders) AND pharmacy_id = ?" . (isset($opts['edit']) ? '' : ' AND status = "active"')
        );
        $stmt->execute([...$ids, $pharmacyId]);
        $medsById = [];
        foreach ($stmt->fetchAll() as $row) {
            $medsById[(int)$row['id']] = $row;
        }

        // Batches the cashier picked explicitly (tenant-scoped; the medicine
        // match is re-verified per line below). One query for the whole cart.
        $batchIds = array_values(array_unique(array_filter(array_map(fn($l) => (int)($l['batch_id'] ?? 0), $cart))));
        $batchesById = [];
        if ($batchIds) {
            $bph = implode(',', array_fill(0, count($batchIds), '?'));
            $bst = $this->db->prepare(
                "SELECT id, medicine_id, batch_no, expiry_date FROM medicine_batches
                  WHERE id IN ($bph) AND pharmacy_id = ?"
            );
            $bst->execute([...$batchIds, $pharmacyId]);
            foreach ($bst->fetchAll() as $b) $batchesById[(int)$b['id']] = $b;
        }

        $lines = [];
        foreach ($cart as $idx => $line) {
            $mid = (int)$line['medicine_id'];
            $qty = (int)$line['qty_units'];
            if ($qty <= 0) {
                throw new RuntimeException('Each line must have a positive quantity.');
            }
            $med = $medsById[$mid] ?? null;
            if (!$med) {
                throw new RuntimeException("Medicine #$mid not found in this pharmacy.");
            }

            $packPrice = (float)$med['sale_pack_price'];
            $free = 0;
            if ($isDist) {
                $free = max(0, (int)($line['free_units'] ?? 0));
            }
            $rate = $line['rate_pack'] ?? null;
            $hasRate = $rate !== null && $rate !== '';
            if ($hasRate && (!is_numeric($rate) || (float)$rate < 0)) {
                throw new RuntimeException('Rate must be a positive number for ' . $med['name'] . '.');
            }
            if (isset($opts['edit'])) {
                // Re-pricing an existing invoice: keep the original rate unless the line says otherwise,
                // and only accept "otherwise" when it is a rate this invoice/price list already knows.
                $origPack = isset($opts['carry'][$idx]['unit_price'])
                    ? round((float)$opts['carry'][$idx]['unit_price'] * (int)$med['units_per_pack'], 2) : null;
                if ($hasRate) {
                    $known = abs((float)$rate - $packPrice) < 0.005 || ($origPack !== null && abs((float)$rate - $origPack) < 0.005);
                    if (!$known && empty($opts['edit']['rate_override_ok'])) {
                        throw new RuntimeException('The price of ' . $med['name'] . " can't be changed on this invoice.");
                    }
                    $packPrice = (float)$rate;
                } elseif ($origPack !== null) {
                    $packPrice = $origPack;
                }
            } elseif ($isDist && $hasRate) {
                $packPrice = (float)$rate;
            }

            $batch = null;
            $bid = (int)($line['batch_id'] ?? 0);
            if ($bid > 0) {
                $batch = $batchesById[$bid] ?? null;
                if (!$batch || (int)$batch['medicine_id'] !== $mid) {
                    throw new RuntimeException('The selected batch was not found for ' . $med['name'] . '.');
                }
            }

            $lines[] = [
                'medicine_id'    => $mid,
                'medicine_name'  => $med['name'],
                'generic_name'   => $med['generic_name'] ?? null,
                'manufacturer'   => $med['manufacturer'] ?? null,
                'hsn_code'       => array_key_exists('hsn_code', $opts['carry'][$idx] ?? []) ? $opts['carry'][$idx]['hsn_code'] : ($med['hsn_code'] ?? null),
                'units_per_pack' => (int)$med['units_per_pack'],
                'mrp_pack'       => $med['mrp_pack_price'] !== null ? (float)$med['mrp_pack_price'] : null,
                'qty_units'      => $qty,
                'free_units'     => $free,
                'discount_pct'   => (float)($line['discount_pct'] ?? 0),
                'pack_price'     => $packPrice,
                'gst_pct'        => isset($opts['carry'][$idx]['gst_pct']) ? (float)$opts['carry'][$idx]['gst_pct'] : (float)$med['gst_pct'],
                // Cost per base unit AT SALE TIME (for profit tracking).
                'unit_cost'      => round(UnitEngine::unitPrice((float)$med['purchase_pack_price'], (int)$med['units_per_pack']), 4),
                'batch_id'       => $batch ? (int)$batch['id'] : null,
                'batch_no'       => $batch['batch_no'] ?? null,
                'expiry_date'    => $batch['expiry_date'] ?? null,
            ];
        }

        // HSN/CGST/SGST/IGST are snapshotted onto the priced lines AT SALE TIME,
        // same point-in-time convention as medicine_name — a later edit to the
        // medicine's HSN/GST or the pharmacy's state never changes a historical invoice.
        return BillingEngine::price($lines, [
            'seller_state'         => $sellerStateCode,
            'buyer_gstin'          => $customerGstNumber,
            'buyer_state'          => $isDist ? ($opts['buyer_state'] ?? null) : null,
            'overall_discount_pct' => $opts['overall_discount_pct'] ?? 0,
            'other_charges'        => $isDist ? ($opts['other_charges'] ?? 0) : 0,
            'round_off'            => $isDist,
        ]);
    }

    /**
     * @param array $cart  list of lines, each:
     *   ['medicine_id'=>int, 'qty_units'=>int, 'discount_pct'=>float]  (+ optional batch_id,
     *   and for distributor bills free_units / rate_pack — see priceCart())
     * @param array $meta  ['payment_method','amount_paid','customer_name','customer_phone','customer_address','customer_gst_number','user_id',
     *   'billing_type' ('retail'|'distributor'), 'other_charges', 'due_date', 'payment_terms', 'payment_reference',
     *   'customer_state_code','customer_pin','ship_to_*', 'allow_credit' (distributor only)]
     *   Entitlement checks (which of these a pharmacy may use) are the CALLER's job
     *   — this model has no plan/subscription state; see OfflineSync::syncOne().
     * @return array the created sale header (with id, invoice_no, totals)
     */
    public function checkout(int $pharmacyId, array $cart, array $meta): array
    {
        // A deadlock / lock-timeout (SQLSTATE 40001 / 1205) between simultaneous
        // checkouts is transient by nature: the loser is rolled back with nothing
        // written, so re-running the whole checkout is safe (and idempotent — see
        // the idempotency guard in checkoutOnce()). Bounded, with a little jitter.
        for ($attempt = 1; ; $attempt++) {
            try {
                return $this->checkoutOnce($pharmacyId, $cart, $meta);
            } catch (\PDOException $e) {
                $transient = $e->getCode() === '40001' || (int)($e->errorInfo[1] ?? 0) === 1205;
                if (!$transient || $attempt >= 4) throw $e;
                usleep(random_int(15000, 90000) * $attempt);
            }
        }
    }

    private function checkoutOnce(int $pharmacyId, array $cart, array $meta): array
    {
        // Idempotency guard (connection-loss hardening). Checked BEFORE the
        // empty-cart check below: on a genuine retry-after-lost-response the
        // server may already have processed the first (actually successful)
        // attempt, so an empty $cart here does not mean the sale never
        // happened. If this exact checkout attempt already succeeded under
        // this token, return the SAME sale instead of creating a duplicate.
        // A blank/missing key (any other caller, e.g. tests) skips this.
        $idempotencyKey = trim((string)($meta['idempotency_key'] ?? ''));
        if ($idempotencyKey !== '') {
            $existing = $this->findByIdempotencyKey($pharmacyId, $idempotencyKey);
            if ($existing) return $existing;
        }

        if (empty($cart)) {
            throw new RuntimeException('Cart is empty.');
        }

        $isDist = ($meta['billing_type'] ?? 'retail') === 'distributor';

        $this->ensureInvoiceCounter($pharmacyId);
        $this->db->beginTransaction();
        try {
            $bill = $this->priceCart($pharmacyId, $cart, $meta['customer_gst_number'] ?? null, [
                'distributor'          => $isDist,
                'buyer_state'          => $meta['customer_state_code'] ?? null,
                'overall_discount_pct' => (float)($meta['overall_discount_pct'] ?? 0),
                'other_charges'        => (float)($meta['other_charges'] ?? 0),
            ]);
            $priced = $bill['lines'];
            $grand  = $bill['grand_total'];

            // Payment validation (against the FINAL amount — after overall
            // discount, other charges and round-off: what the customer owes).
            // Retail must be paid in full at the counter (historical rule).
            // A distributor bill may be part-paid or on credit.
            $paid = (float)($meta['amount_paid'] ?? $grand);
            $method = $meta['payment_method'] ?? 'cash';
            $allowCredit = $isDist && !empty($meta['allow_credit']);
            if (!$allowCredit && $paid < $grand - 0.001) {
                throw new RuntimeException(
                    'Amount paid (₹' . number_format($paid, 2) .
                    ') is less than total (₹' . number_format($grand, 2) . ').'
                );
            }
            $settle = BillingEngine::settle($grand, $paid);
            if ($allowCredit && $settle['status'] === 'unpaid') {
                $method = 'credit';
            }

            // Generate invoice number & insert sale header. Numbers come from an
            // atomic per-pharmacy counter (see nextInvoiceNo()), so concurrent
            // checkouts queue for a number instead of colliding; the bounded retry
            // below only exists for a counter that was left behind by a manual
            // import (each retry bumps the counter again, so it always converges).
            $ins = $this->db->prepare(
                'INSERT INTO sales
                   (pharmacy_id, invoice_no, customer_id, customer_name, customer_phone, customer_address, customer_gst_number,
                    customer_state_code, customer_pin, customer_registration_no,
                    subtotal, discount_total, gst_total, overall_discount_pct, overall_discount_amt, other_charges, round_off, grand_total,
                    payment_method, amount_paid, change_due, balance_due, payment_status, payment_reference, due_date, payment_terms,
                    ship_to_name, ship_to_address, ship_to_state_code, ship_to_pin,
                    user_id, status, billing_type, idempotency_key, tax_type, place_of_supply_state_code)
                 VALUES
                   (:pid, :inv, :cid, :cname, :cphone, :caddr, :cgst,
                    :cstate, :cpin, :cregno,
                    :sub, :disc, :gst, :odpct, :odamt, :other, :roundoff, :grand,
                    :method, :paid, :change, :balance, :pstatus, :pref, :due, :terms,
                    :sname, :saddr, :sstate, :spin,
                    :uid, "completed", :btype, :idem, :taxtype, :pos)'
            );
            $invoiceNo = null;
            $attempts = 5;
            for ($attempt = 1; $attempt <= $attempts; $attempt++) {
                $invoiceNo = $this->nextInvoiceNo($pharmacyId);
                try {
                    $ins->execute([
                        'pid' => $pharmacyId, 'inv' => $invoiceNo,
                        'cid' => $meta['customer_id'] ?? null,
                        'cname' => $meta['customer_name'] ?? null,
                        'cphone' => $meta['customer_phone'] ?? null,
                        'caddr' => $meta['customer_address'] ?? null,
                        'cgst' => $meta['customer_gst_number'] ?? null,
                        'cstate' => $isDist ? ($meta['customer_state_code'] ?? null) : null,
                        'cpin' => $isDist ? ($meta['customer_pin'] ?? null) : null,
                        'cregno' => $isDist ? ($meta['customer_registration_no'] ?? null) : null,
                        'sub' => $bill['subtotal'], 'disc' => $bill['discount_total'],
                        'gst' => $bill['gst_total'], 'odpct' => $bill['overall_discount_pct'], 'odamt' => $bill['overall_discount_amt'],
                        'other' => $bill['other_charges'], 'roundoff' => $bill['round_off'], 'grand' => $grand,
                        'method' => $method, 'paid' => $paid, 'change' => $settle['change'],
                        'balance' => $settle['balance'], 'pstatus' => $settle['status'],
                        'pref' => $meta['payment_reference'] ?? null,
                        'due' => $isDist ? ($meta['due_date'] ?? null) : null,
                        'terms' => $isDist ? ($meta['payment_terms'] ?? null) : null,
                        'sname' => $isDist ? ($meta['ship_to_name'] ?? null) : null,
                        'saddr' => $isDist ? ($meta['ship_to_address'] ?? null) : null,
                        'sstate' => $isDist ? ($meta['ship_to_state_code'] ?? null) : null,
                        'spin' => $isDist ? ($meta['ship_to_pin'] ?? null) : null,
                        'uid' => $meta['user_id'] ?? null,
                        'btype' => $isDist ? 'distributor' : 'retail',
                        'idem' => $idempotencyKey !== '' ? $idempotencyKey : null,
                        'taxtype' => $bill['tax_type'], 'pos' => $bill['place_of_supply'],
                    ]);
                    break;
                } catch (\PDOException $e) {
                    if ($e->getCode() !== '23000') {
                        throw $e;
                    }
                    // A duplicate idempotency_key means a concurrent retry of this
                    // EXACT checkout attempt already won the race a moment ago: a
                    // fresh invoice number can never fix that, so return the winning
                    // sale instead of retrying.
                    if ($idempotencyKey !== '' && str_contains($e->getMessage(), 'idempotency_key')) {
                        $this->db->rollBack();
                        $winner = $this->findByIdempotencyKey($pharmacyId, $idempotencyKey);
                        if ($winner) return $winner;
                        throw $e; // shouldn't happen — never silently swallow if the row truly isn't there
                    }
                    if ($attempt === $attempts) {
                        throw $e;
                    }
                }
            }
            $saleId = (int)$this->db->lastInsertId();

            $priced = $this->insertItemsAndDeduct($pharmacyId, $saleId, $invoiceNo, $priced, $meta['user_id'] ?? null);

            $this->db->commit();

            return [
                'id' => $saleId,
                'invoice_no' => $invoiceNo,
                'billing_type' => $isDist ? 'distributor' : 'retail',
                'subtotal' => $bill['subtotal'],
                'discount_total' => $bill['discount_total'],
                'gst_total' => $bill['gst_total'],
                'overall_discount_pct' => $bill['overall_discount_pct'],
                'overall_discount_amt' => $bill['overall_discount_amt'],
                'other_charges' => $bill['other_charges'],
                'round_off' => $bill['round_off'],
                'grand_total' => $grand,
                'amount_paid' => $paid,
                'change_due' => $settle['change'],
                'balance_due' => $settle['balance'],
                'payment_status' => $settle['status'],
                'payment_method' => $method,
                'items' => $priced,
            ];
        } catch (\Throwable $e) {
            if ($this->db->inTransaction()) $this->db->rollBack();
            throw $e;
        }
    }

    /**
     * Write the invoice lines and take the stock out — the ONE implementation
     * used by checkout() and editSale(). FEFO across batches unless the cashier
     * chose a specific batch; free units leave stock but are never charged.
     * Must run inside the caller's open transaction.
     *
     * @param array|null $keepBatches when given (index => [batch_id, batch_no, expiry_date]) NO stock moves: the
     *        lines are written with those batch details. Used by an edit that changes nothing about which
     *        goods left which batch (see editSaleOnce()).
     * @return array the priced lines, with batch_id / batch_no / expiry_date
     *         updated to what actually left stock
     */
    private function insertItemsAndDeduct(int $pharmacyId, int $saleId, string $invoiceNo, array $priced, ?int $userId, ?array $keepBatches = null): array
    {
        $itemStmt = $this->db->prepare(
            'INSERT INTO sale_items
               (sale_id, medicine_id, batch_id, batch_no, expiry_date, medicine_name, manufacturer, generic_name, hsn_code,
                qty_units, free_qty_units, units_per_pack, mrp_pack, unit_price, unit_cost,
                line_subtotal, discount_pct, discount_amt, gst_pct, gst_amt, cgst_amt, sgst_amt, igst_amt, line_total)
             VALUES
               (:sid, :mid, :bid, :bno, :bexp, :mname, :mfr, :gen, :hsn,
                :qty, :free, :upp, :mrp, :uprice, :ucost,
                :lsub, :dpct, :damt, :gpct, :gamt, :cgst, :sgst, :igst, :ltot)'
        );

        foreach ($priced as $i => $it) {
            if ($keepBatches !== null) {
                [$bid, $bno, $bexp] = $keepBatches[$i];
                $priced[$i]['batch_id'] = $bid; $priced[$i]['batch_no'] = $bno; $priced[$i]['expiry_date'] = $bexp;
                $itemStmt->execute([
                    'sid' => $saleId, 'mid' => $it['medicine_id'], 'bid' => $bid, 'bno' => $bno, 'bexp' => $bexp,
                    'mname' => $it['medicine_name'], 'mfr' => $it['manufacturer'], 'gen' => $it['generic_name'], 'hsn' => $it['hsn_code'],
                    'qty' => $it['qty_units'], 'free' => $it['free_units'], 'upp' => $it['units_per_pack'], 'mrp' => $it['mrp_pack'],
                    'uprice' => $it['unit_price'], 'ucost' => $it['unit_cost'],
                    'lsub' => $it['line_subtotal'],
                    'dpct' => $it['discount_pct'], 'damt' => $it['discount_amt'],
                    'gpct' => $it['gst_pct'], 'gamt' => $it['gst_amt'],
                    'cgst' => $it['cgst_amt'], 'sgst' => $it['sgst_amt'], 'igst' => $it['igst_amt'],
                    'ltot' => $it['line_total'],
                ]);
                continue;
            }
            $units = $it['qty_units'] + $it['free_units'];
            if ($it['batch_id']) {
                $deds = [$this->inventory->deductFromBatchWithinTransaction(
                    $pharmacyId, $it['medicine_id'], $it['batch_id'], $units, 'sale', $invoiceNo, $userId
                )];
            } else {
                $deds = $this->inventory->deductWithinTransaction(
                    $pharmacyId, $it['medicine_id'], $units, 'sale', $invoiceNo, $userId
                );
            }
            // Record which batch(es) actually left stock. One batch -> its id/no/expiry;
            // FEFO spanning several -> a "A / B" label with the EARLIEST expiry and no single id.
            if (count($deds) === 1) {
                $bid = $deds[0]['batch_id']; $bno = $deds[0]['batch_no']; $bexp = $deds[0]['expiry_date'];
            } else {
                $bid = null;
                $bno = mb_substr(implode(' / ', array_filter(array_map(fn($d) => $d['batch_no'] ?? null, $deds))), 0, 100) ?: null;
                $exps = array_filter(array_map(fn($d) => $d['expiry_date'] ?? null, $deds));
                $bexp = $exps ? min($exps) : null;
            }
            $priced[$i]['batch_id'] = $bid; $priced[$i]['batch_no'] = $bno; $priced[$i]['expiry_date'] = $bexp;

            $itemStmt->execute([
                'sid' => $saleId, 'mid' => $it['medicine_id'], 'bid' => $bid, 'bno' => $bno, 'bexp' => $bexp,
                'mname' => $it['medicine_name'], 'mfr' => $it['manufacturer'], 'gen' => $it['generic_name'], 'hsn' => $it['hsn_code'],
                'qty' => $it['qty_units'], 'free' => $it['free_units'], 'upp' => $it['units_per_pack'], 'mrp' => $it['mrp_pack'],
                'uprice' => $it['unit_price'], 'ucost' => $it['unit_cost'],
                'lsub' => $it['line_subtotal'],
                'dpct' => $it['discount_pct'], 'damt' => $it['discount_amt'],
                'gpct' => $it['gst_pct'], 'gamt' => $it['gst_amt'],
                'cgst' => $it['cgst_amt'], 'sgst' => $it['sgst_amt'], 'igst' => $it['igst_amt'],
                'ltot' => $it['line_total'],
            ]);
        }
        return $priced;
    }

    /** The already-created sale for an idempotency key, in checkout()'s return shape (items omitted), or null. */
    private function findByIdempotencyKey(int $pharmacyId, string $key): ?array
    {
        $st = $this->db->prepare('SELECT * FROM sales WHERE pharmacy_id = :pid AND idempotency_key = :key LIMIT 1');
        $st->execute(['pid' => $pharmacyId, 'key' => $key]);
        $row = $st->fetch();
        return $row ? $this->resultFromRow($row) : null;
    }

    /** A saved sale header in checkout()'s return shape (items omitted). */
    private function resultFromRow(array $row): array
    {
        return [
            'id' => (int)$row['id'], 'invoice_no' => $row['invoice_no'], 'billing_type' => $row['billing_type'],
            'subtotal' => (float)$row['subtotal'], 'discount_total' => (float)$row['discount_total'],
            'gst_total' => (float)$row['gst_total'], 'overall_discount_pct' => (float)$row['overall_discount_pct'],
            'overall_discount_amt' => (float)$row['overall_discount_amt'], 'other_charges' => (float)$row['other_charges'],
            'round_off' => (float)$row['round_off'], 'grand_total' => (float)$row['grand_total'],
            'amount_paid' => (float)$row['amount_paid'], 'change_due' => (float)$row['change_due'],
            'balance_due' => (float)$row['balance_due'], 'payment_status' => $row['payment_status'],
            'payment_method' => $row['payment_method'], 'items' => [], 'already_processed' => true,
        ];
    }

    /**
     * Make sure this pharmacy has an invoice counter row, seeded from the highest
     * existing invoice number so an existing sequence continues unbroken. Runs
     * OUTSIDE any transaction (autocommit) on purpose: the seeding read of
     * sales would otherwise take shared range locks that deadlock against
     * concurrent checkouts inserting into sales. INSERT IGNORE makes a
     * simultaneous seed by another request harmless.
     */
    private function ensureInvoiceCounter(int $pharmacyId): void
    {
        $this->db->prepare(
            "INSERT IGNORE INTO invoice_counters (pharmacy_id, series, last_no)
             SELECT :pid, 'INV', COALESCE(MAX(CAST(SUBSTRING(invoice_no, 5) AS UNSIGNED)), 0)
               FROM sales WHERE pharmacy_id = :pid2 AND invoice_no LIKE 'INV-%'"
        )->execute(['pid' => $pharmacyId, 'pid2' => $pharmacyId]);
    }

    /**
     * Next sequential invoice number for a pharmacy, e.g. INV-000123.
     *
     * Race-free: a single-row UPDATE on the pharmacy's own counter. That UPDATE
     * holds the row lock until the surrounding checkout commits, so simultaneous
     * checkouts (two cashiers, two browser tabs, an offline queue flushing) take
     * strictly increasing numbers one after another instead of all reading the
     * same MAX() from a stale transaction snapshot — the previous approach made
     * 7 of 8 simultaneous bills fail with a duplicate-number error. A
     * rolled-back checkout rolls the counter back with it, so there are no gaps.
     * MUST be called inside checkout()'s open transaction, after
     * ensureInvoiceCounter().
     */
    private function nextInvoiceNo(int $pharmacyId): string
    {
        $this->db->prepare("UPDATE invoice_counters SET last_no = last_no + 1 WHERE pharmacy_id = :pid AND series = 'INV'")
            ->execute(['pid' => $pharmacyId]);
        $stmt = $this->db->prepare("SELECT last_no FROM invoice_counters WHERE pharmacy_id = :pid AND series = 'INV'");
        $stmt->execute(['pid' => $pharmacyId]);
        return 'INV-' . str_pad((string)(int)$stmt->fetchColumn(), 6, '0', STR_PAD_LEFT);
    }

    /**
     * Void a completed sale: marks it 'void' and reverses exactly the stock
     * it deducted, batch-for-batch, using the stock_movements ledger row(s)
     * that Inventory::deductWithinTransaction() wrote at checkout time
     * (reason='sale', reference=invoice_no) as the source of truth for what
     * to put back — not a generic "add units back to whatever batch is
     * cheapest/newest", which would silently change which batch holds the
     * stock. One atomic transaction: sale status flips, every affected
     * batch is credited back, and a compensating 'return' movement is
     * logged per batch (so the ledger shows the reversal, not just a
     * mutated total). Idempotent: the status-flip UPDATE only affects a row
     * still 'completed', so a double-submit reverses stock at most once.
     *
     * @throws RuntimeException if the sale doesn't exist for this pharmacy,
     *   or is already void.
     */
    public function voidSale(int $pharmacyId, int $id, ?int $userId = null, ?string $note = null): void
    {
        $this->db->beginTransaction();
        try {
            $flip = $this->db->prepare(
                "UPDATE sales SET status = 'void' WHERE id = :id AND pharmacy_id = :pid AND status = 'completed' AND return_status = 'none'"
            );
            $flip->execute(['id' => $id, 'pid' => $pharmacyId]);
            if ($flip->rowCount() === 0) {
                // Doesn't exist / not this pharmacy's, already void, or has returns
                // against it — tell those cases apart for a clear error.
                $chk = $this->db->prepare('SELECT status, return_status FROM sales WHERE id = :id AND pharmacy_id = :pid');
                $chk->execute(['id' => $id, 'pid' => $pharmacyId]);
                $row = $chk->fetch();
                throw new RuntimeException(
                    !$row ? 'Sale not found.'
                    : ($row['status'] === 'void' ? 'This sale is already void.'
                    : 'This invoice has returns against it, so it can no longer be voided. Its returns are already recorded as credit notes.')
                );
            }

            $sale = $this->db->prepare('SELECT invoice_no FROM sales WHERE id = :id AND pharmacy_id = :pid');
            $sale->execute(['id' => $id, 'pid' => $pharmacyId]);
            $invoiceNo = $sale->fetchColumn();

            $this->restoreStockForInvoice($pharmacyId, $invoiceNo, $userId, $note ?? 'Sale void');

            $this->db->commit();
        } catch (\Throwable $e) {
            $this->db->rollBack();
            throw $e;
        }
    }

    /**
     * Credit back whatever stock is CURRENTLY outstanding against an
     * invoice, batch by batch, and log a compensating 'return' movement
     * for each. Shared by voidSale() and editSale() — the one place stock
     * is ever reversed for an invoice.
     *
     * Computed from the NET of every 'sale'/'return' movement ever logged
     * for this invoice (not just the original checkout's rows). This is
     * what makes it safe to call more than once for the same invoice
     * (e.g. a second edit): it always reverses exactly what's currently
     * outstanding, so nothing already restored by an earlier edit can be
     * credited back a second time, and nothing is ever left half-reversed.
     */
    private function restoreStockForInvoice(int $pharmacyId, string $invoiceNo, ?int $userId, string $note): void
    {
        $net = $this->db->prepare(
            "SELECT medicine_id, batch_id, SUM(change_units) AS net_units
               FROM stock_movements
              WHERE pharmacy_id = :pid AND reference = :inv AND reason IN ('sale', 'return')
                AND batch_id IS NOT NULL
              GROUP BY medicine_id, batch_id
             HAVING SUM(change_units) < 0"
        );
        $net->execute(['pid' => $pharmacyId, 'inv' => $invoiceNo]);
        $rows = $net->fetchAll();

        $creditBatch = $this->db->prepare(
            'UPDATE medicine_batches SET qty_units = qty_units + :u WHERE id = :bid'
        );
        $logReturn = $this->db->prepare(
            'INSERT INTO stock_movements
               (pharmacy_id, medicine_id, batch_id, change_units, reason, reference, user_id, note)
             VALUES (:pid, :mid, :bid, :chg, "return", :ref, :uid, :note)'
        );
        foreach ($rows as $r) {
            $restore = -(int)$r['net_units']; // net_units is negative (still deducted); restore is the positive amount owed back
            if ($restore <= 0) continue;
            $creditBatch->execute(['u' => $restore, 'bid' => $r['batch_id']]);
            $logReturn->execute([
                'pid' => $pharmacyId, 'mid' => $r['medicine_id'], 'bid' => $r['batch_id'],
                'chg' => $restore, 'ref' => $invoiceNo, 'uid' => $userId, 'note' => $note,
            ]);
        }
    }

    /**
     * Edit an existing COMPLETED invoice IN PLACE — same id, same invoice_no, never a new sale
     * row — for retail AND distributor invoices. Fully atomic, and built from the very same
     * blocks checkout() uses, so an edited invoice is priced and stocked exactly like a fresh one:
     *   0. lock the row; refuse anything that is not a plain completed invoice, and refuse an
     *      invoice that has returns (credit notes) against it — see below.
     *   1. write the invoice as it is NOW to sale_edit_history (the audit trail).
     *   2. give back the stock the invoice currently holds (restoreStockForInvoice()) — unless the edit
     *      leaves every line's medicine, batch and quantity as they were, in which case stock is not touched.
     *   3. re-price. A line that already existed keeps its ORIGINAL unit price and GST/HSN
     *      snapshot — correcting a quantity must not silently re-rate an old invoice at today's
     *      price list; a new line uses today's data. A changed rate is only accepted when it is
     *      the original rate, today's list price, or (advanced distributor) an explicit override.
     *   4. replace sale_items and re-deduct stock through the same FEFO / chosen-batch code.
     *   5. update the SAME header row (payment, balance, distributor terms included).
     * If ANY step fails — typically "not enough stock" for a raised quantity — everything rolls
     * back and the invoice is untouched. The same $meta['edit_key'] twice is a no-op (double
     * click / retry after a lost response), so it can never double-apply or double-log.
     *
     * Edit vs returns: once a return exists the invoice is frozen (edit and void are refused) —
     * the credit note already reversed part of it, and re-writing the lines underneath it could
     * leave an impossible state (e.g. 3 units returned from a line edited down to 2). To change
     * such an invoice, return the goods (or the rest of them) and bill again.
     *
     * @param array $cart same shape as checkout(): lines with medicine_id, qty_units, discount_pct,
     *        optional batch_id, and free_units / rate_pack
     * @param array $meta same shape as checkout()'s $meta ('user_id' is the editor) plus 'edit_key'
     *        and 'allow_rate_override' (advanced distributor entitlement, decided by the caller)
     * @throws RuntimeException if the invoice doesn't exist for this pharmacy, isn't editable, or a
     *         line is invalid / underpaid / out of stock.
     */
    public function editSale(int $pharmacyId, int $saleId, array $cart, array $meta): array
    {
        if (empty($cart)) {
            throw new RuntimeException('An invoice must have at least one item.');
        }
        for ($attempt = 1; ; $attempt++) {
            try {
                return $this->editSaleOnce($pharmacyId, $saleId, $cart, $meta);
            } catch (\PDOException $e) {
                $transient = $e->getCode() === '40001' || (int)($e->errorInfo[1] ?? 0) === 1205;
                if (!$transient || $attempt >= 4) throw $e;
                usleep(random_int(15000, 90000) * $attempt);
            }
        }
    }

    private function editSaleOnce(int $pharmacyId, int $saleId, array $cart, array $meta): array
    {
        $this->db->beginTransaction();
        try {
            // Lock the row for the whole edit so a concurrent void / edit / return of the same invoice waits.
            $chk = $this->db->prepare('SELECT * FROM sales WHERE id = :id AND pharmacy_id = :pid FOR UPDATE');
            $chk->execute(['id' => $saleId, 'pid' => $pharmacyId]);
            $existing = $chk->fetch();
            if (!$existing) {
                throw new RuntimeException('Invoice not found.');
            }
            $editKey = trim((string)($meta['edit_key'] ?? ''));
            if ($editKey !== '' && ($existing['last_edit_key'] ?? null) === $editKey) {
                $this->db->rollBack();
                return $this->resultFromRow($existing) + ['already_processed' => true];
            }
            if ($existing['status'] !== 'completed') {
                throw new RuntimeException('Only a completed invoice can be edited (this one is ' . $existing['status'] . ').');
            }
            if (($existing['return_status'] ?? 'none') !== 'none') {
                throw new RuntimeException('This invoice has returns against it, so it can no longer be edited. Record a further return, or bill the customer again.');
            }
            $isDist = ($existing['billing_type'] ?? 'retail') === 'distributor';
            $invoiceNo = $existing['invoice_no'];

            // 1. Audit trail: the invoice exactly as it stood before this edit.
            $itemsNow = $this->db->prepare('SELECT * FROM sale_items WHERE sale_id = :sid ORDER BY id');
            $itemsNow->execute(['sid' => $saleId]);
            $before = $itemsNow->fetchAll();

            // 3. Re-price. Match each new line to an original line of the same medicine (same batch first)
            //    so the kept lines carry their original price / GST / HSN.
            $byMed = [];
            foreach ($before as $it) $byMed[(int)$it['medicine_id']][] = $it;
            $used = []; $carry = [];
            foreach ($cart as $i => $line) {
                $cand = null; $wantBatch = (int)($line['batch_id'] ?? 0);
                foreach ($byMed[(int)$line['medicine_id']] ?? [] as $it) {
                    if (isset($used[$it['id']])) continue;
                    if ($wantBatch > 0 && (int)$it['batch_id'] === $wantBatch) { $cand = $it; break; }
                    $cand ??= $it;
                }
                if ($cand) {
                    $used[$cand['id']] = true;
                    $carry[$i] = ['unit_price' => (float)$cand['unit_price'], 'gst_pct' => (float)$cand['gst_pct'], 'hsn_code' => $cand['hsn_code'], 'item' => $cand];
                }
            }
            // Same goods out of the same batches? (every new line pairs with an original line of the same
            // medicine, the same batch and the same units, and no original line is left over.) Then the edit is
            // about money / customer / terms only: stock is NOT touched — no restore, no re-deduct, no ledger
            // churn, and a batch that has expired since the sale can't block a correction to the invoice.
            $sameStock = count($carry) === count($cart) && count($used) === count($before);
            if ($sameStock) {
                foreach ($cart as $i => $line) {
                    $o = $carry[$i]['item'];
                    if ((int)($line['batch_id'] ?? 0) !== (int)($o['batch_id'] ?? 0)
                        || (int)$line['qty_units'] + max(0, (int)($line['free_units'] ?? 0)) !== (int)$o['qty_units'] + (int)($o['free_qty_units'] ?? 0)) {
                        $sameStock = false; break;
                    }
                }
            }
            // 2. Otherwise undo whatever stock this invoice currently has outstanding, then re-take it below.
            if (!$sameStock) {
                $this->restoreStockForInvoice($pharmacyId, $invoiceNo, $meta['user_id'] ?? null, 'Invoice edit — reconciling before re-pricing');
            }
            // An explicit null in $meta means the operator CLEARED that field — `??` would wrongly fall back to the old value
            // for pricing (tax split) while the header stores the cleared one. Only a key that is absent keeps the old value.
            $buyerGst = array_key_exists('customer_gst_number', $meta) ? $meta['customer_gst_number'] : ($existing['customer_gst_number'] ?? null);
            $buyerState = array_key_exists('customer_state_code', $meta) ? $meta['customer_state_code'] : ($existing['customer_state_code'] ?? null);
            $bill = $this->priceCart($pharmacyId, $cart, $buyerGst, [
                'distributor'          => $isDist,
                'buyer_state'          => $buyerState,
                'overall_discount_pct' => (float)($meta['overall_discount_pct'] ?? 0),
                'other_charges'        => (float)($meta['other_charges'] ?? 0),
                'edit'                 => ['rate_override_ok' => $isDist && !empty($meta['allow_rate_override'])],
                'carry'                => $carry,
            ]);
            $priced = $bill['lines'];
            $grand = $bill['grand_total'];

            // Payment: same rule as a new bill — retail is paid in full; only an advanced
            // distributor invoice may stay (part) unpaid.
            $paid = (float)($meta['amount_paid'] ?? $grand);
            $method = $meta['payment_method'] ?? 'cash';
            $allowCredit = $isDist && !empty($meta['allow_credit']);
            if (!$allowCredit && $paid < $grand - 0.001) {
                throw new RuntimeException(
                    'Amount paid (₹' . number_format($paid, 2) .
                    ') is less than the corrected total (₹' . number_format($grand, 2) . ').'
                );
            }
            $settle = BillingEngine::settle($grand, $paid);
            if ($allowCredit && $settle['status'] === 'unpaid') $method = 'credit';

            // 4. Replace the lines under the SAME sale_id; take the stock out again the way checkout() does.
            $this->db->prepare('DELETE FROM sale_items WHERE sale_id = :sid')->execute(['sid' => $saleId]);
            $keep = null;
            if ($sameStock) {
                $keep = [];
                foreach ($cart as $i => $_) $keep[$i] = [$carry[$i]['item']['batch_id'], $carry[$i]['item']['batch_no'], $carry[$i]['item']['expiry_date']];
            }
            $priced = $this->insertItemsAndDeduct($pharmacyId, $saleId, $invoiceNo, $priced, $meta['user_id'] ?? null, $keep);

            // 5. Update the SAME header row — never a new invoice number.
            $editNo = (int)($existing['edit_count'] ?? 0) + 1;
            $set = 'customer_id = :cid, customer_name = :cname, customer_phone = :cphone,
                    customer_address = :caddr, customer_gst_number = :cgst,
                    subtotal = :sub, discount_total = :disc, gst_total = :gst,
                    overall_discount_pct = :odpct, overall_discount_amt = :odamt,
                    other_charges = :other, round_off = :roundoff, grand_total = :grand,
                    payment_method = :method, amount_paid = :paid, change_due = :change,
                    balance_due = :balance, payment_status = :pstatus, payment_reference = :pref,
                    tax_type = :taxtype, place_of_supply_state_code = :pos,
                    edited_at = NOW(), edited_by = :editor, edit_count = :editno, last_edit_key = :ekey';
            $args = [
                'cid' => $meta['customer_id'] ?? null, 'cname' => $meta['customer_name'] ?? null,
                'cphone' => $meta['customer_phone'] ?? null, 'caddr' => $meta['customer_address'] ?? null,
                'cgst' => $meta['customer_gst_number'] ?? null,
                'sub' => $bill['subtotal'], 'disc' => $bill['discount_total'], 'gst' => $bill['gst_total'],
                'odpct' => $bill['overall_discount_pct'], 'odamt' => $bill['overall_discount_amt'],
                'other' => $bill['other_charges'], 'roundoff' => $bill['round_off'], 'grand' => $grand,
                'method' => $method, 'paid' => $paid, 'change' => $settle['change'],
                'balance' => $settle['balance'], 'pstatus' => $settle['status'],
                'pref' => $meta['payment_reference'] ?? ($existing['payment_reference'] ?? null),
                'taxtype' => $bill['tax_type'], 'pos' => $bill['place_of_supply'],
                'editor' => $meta['user_id'] ?? null, 'editno' => $editNo, 'ekey' => $editKey !== '' ? $editKey : null,
                'id' => $saleId, 'pid' => $pharmacyId,
            ];
            if ($isDist) {
                $set .= ', customer_state_code = :cstate, customer_pin = :cpin, customer_registration_no = :cregno, due_date = :due, payment_terms = :terms,
                    ship_to_name = :sname, ship_to_address = :saddr, ship_to_state_code = :sstate, ship_to_pin = :spin';
                $args += [
                    'cstate' => $meta['customer_state_code'] ?? null, 'cpin' => $meta['customer_pin'] ?? null,
                    'cregno' => $meta['customer_registration_no'] ?? null,
                    'due' => $meta['due_date'] ?? null, 'terms' => $meta['payment_terms'] ?? null,
                    'sname' => $meta['ship_to_name'] ?? null, 'saddr' => $meta['ship_to_address'] ?? null,
                    'sstate' => $meta['ship_to_state_code'] ?? null, 'spin' => $meta['ship_to_pin'] ?? null,
                ];
            }
            $this->db->prepare("UPDATE sales SET $set WHERE id = :id AND pharmacy_id = :pid")->execute($args);

            $this->db->prepare(
                'INSERT INTO sale_edit_history (pharmacy_id, sale_id, edit_no, edited_by, grand_before, grand_after, before_json)
                 VALUES (:pid, :sid, :no, :uid, :gb, :ga, :js)'
            )->execute([
                'pid' => $pharmacyId, 'sid' => $saleId, 'no' => $editNo, 'uid' => $meta['user_id'] ?? null,
                'gb' => (float)$existing['grand_total'], 'ga' => $grand,
                'js' => json_encode(['sale' => $existing, 'items' => $before], JSON_UNESCAPED_UNICODE | JSON_PARTIAL_OUTPUT_ON_ERROR),
            ]);

            $this->db->commit();

            return [
                'id' => $saleId, 'invoice_no' => $invoiceNo, 'billing_type' => $isDist ? 'distributor' : 'retail',
                'subtotal' => $bill['subtotal'], 'discount_total' => $bill['discount_total'], 'gst_total' => $bill['gst_total'],
                'overall_discount_pct' => $bill['overall_discount_pct'], 'overall_discount_amt' => $bill['overall_discount_amt'],
                'other_charges' => $bill['other_charges'], 'round_off' => $bill['round_off'],
                'grand_total' => $grand, 'amount_paid' => $paid, 'change_due' => $settle['change'],
                'balance_due' => $settle['balance'], 'payment_status' => $settle['status'], 'payment_method' => $method,
                'edit_no' => $editNo, 'previous_total' => (float)$existing['grand_total'],
                'items' => $priced,
            ];
        } catch (\Throwable $e) {
            if ($this->db->inTransaction()) $this->db->rollBack();
            throw $e;
        }
    }

    /** Edit history of an invoice, newest first (the before-snapshots, decoded). Tenant-scoped. */
    public function editHistory(int $pharmacyId, int $saleId): array
    {
        $st = $this->db->prepare(
            'SELECT h.id, h.edit_no, h.edited_at, h.grand_before, h.grand_after, h.before_json, u.name AS editor_name
               FROM sale_edit_history h LEFT JOIN users u ON u.id = h.edited_by
              WHERE h.pharmacy_id = :pid AND h.sale_id = :sid ORDER BY h.edit_no DESC'
        );
        $st->execute(['pid' => $pharmacyId, 'sid' => $saleId]);
        $rows = $st->fetchAll();
        foreach ($rows as &$r) $r['before'] = json_decode((string)$r['before_json'], true) ?: [];
        unset($r);
        return $rows;
    }

    public function find(int $pharmacyId, int $id): ?array
    {
        $stmt = $this->db->prepare(
            'SELECT * FROM sales WHERE id = :id AND pharmacy_id = :pid LIMIT 1'
        );
        $stmt->execute(['id' => $id, 'pid' => $pharmacyId]);
        $sale = $stmt->fetch();
        if (!$sale) return null;

        $items = $this->db->prepare('SELECT * FROM sale_items WHERE sale_id = :sid');
        $items->execute(['sid' => $id]);
        $sale['items'] = $items->fetchAll();
        return $sale;
    }

    /** WHERE fragments for the Sales screen's status filter (whitelisted — never user text in SQL). */
    private static function flagSql(string $flag): array
    {
        return match ($flag) {
            'due'      => ["status = 'completed'", 'balance_due > 0'],
            'returned' => ["return_status <> 'none'"],
            'void'     => ["status = 'void'"],
            default    => [],
        };
    }

    public function recent(int $pharmacyId, int $limit = 20): array
    {
        $stmt = $this->db->prepare(
            'SELECT * FROM sales WHERE pharmacy_id = :pid
             ORDER BY id DESC LIMIT ' . (int)$limit
        );
        $stmt->execute(['pid' => $pharmacyId]);
        return $stmt->fetchAll();
    }

    /**
     * Searchable, paginated sales history.
     * Filters: q (invoice no / customer name / phone), from/to (dates).
     * Returns ['rows'=>[], 'total'=>int, 'pages'=>int, 'page'=>int].
     */
    public function history(int $pharmacyId, array $filters = [], int $page = 1, int $perPage = 25): array
    {
        $where = ['pharmacy_id = :pid'];
        $params = ['pid' => $pharmacyId];

        $q = trim($filters['q'] ?? '');
        if ($q !== '') {
            $where[] = '(invoice_no LIKE :q1 OR customer_name LIKE :q2 OR customer_phone LIKE :q3)';
            $like = '%' . $q . '%';
            $params['q1'] = $like; $params['q2'] = $like; $params['q3'] = $like;
        }
        // Plain range on created_at (no DATE()/substr() wrapper) so the
        // (pharmacy_id, created_at) index can be used — wrapping the
        // column in a function makes it non-sargable and forces a full
        // per-pharmacy scan. ':to' is exclusive of the next day, which is
        // equivalent to the inclusive DATE(created_at) <= :to check this
        // replaces (same rows, same order).
        $where = array_merge($where, self::flagSql($filters['flag'] ?? ''));
        $from = trim($filters['from'] ?? '');
        if ($from !== '') { $where[] = 'created_at >= :from'; $params['from'] = $from; }
        $to = trim($filters['to'] ?? '');
        if ($to !== '') {
            $where[] = 'created_at < :to';
            $params['to'] = date('Y-m-d', strtotime($to . ' +1 day'));
        }

        $whereSql = implode(' AND ', $where);

        // total count
        $cnt = $this->db->prepare("SELECT COUNT(*) FROM sales WHERE $whereSql");
        $cnt->execute($params);
        $total = (int)$cnt->fetchColumn();

        $perPage = max(1, min(100, $perPage));
        $pages = max(1, (int)ceil($total / $perPage));
        $page = max(1, min($pages, $page));
        $offset = ($page - 1) * $perPage;

        $stmt = $this->db->prepare(
            "SELECT * FROM sales WHERE $whereSql
             ORDER BY id DESC LIMIT $perPage OFFSET $offset"
        );
        $stmt->execute($params);

        return [
            'rows' => $stmt->fetchAll(),
            'total' => $total,
            'pages' => $pages,
            'page' => $page,
        ];
    }

    /**
     * Sum of grand_total for a filtered set (for the history summary).
     * Net of returns (grand_total - returned_total), and excludes voided sales — matches Report.php's revenue convention
     * (status='completed' only), so a void doesn't leave a phantom amount
     * in the displayed total. history() itself still returns voided rows
     * (marked in the UI) so the invoice never just disappears from the list.
     */
    public function historyTotal(int $pharmacyId, array $filters = []): float
    {
        $where = ['pharmacy_id = :pid', "status = 'completed'"];
        $params = ['pid' => $pharmacyId];
        $q = trim($filters['q'] ?? '');
        if ($q !== '') {
            $where[] = '(invoice_no LIKE :q1 OR customer_name LIKE :q2 OR customer_phone LIKE :q3)';
            $like = '%' . $q . '%';
            $params['q1'] = $like; $params['q2'] = $like; $params['q3'] = $like;
        }
        $where = array_merge($where, self::flagSql($filters['flag'] ?? ''));
        $from = trim($filters['from'] ?? '');
        if ($from !== '') { $where[] = 'created_at >= :from'; $params['from'] = $from; }
        $to = trim($filters['to'] ?? '');
        if ($to !== '') { $where[] = 'created_at < :to'; $params['to'] = date('Y-m-d', strtotime($to . ' +1 day')); }
        $stmt = $this->db->prepare('SELECT COALESCE(SUM(grand_total - returned_total),0) FROM sales WHERE ' . implode(' AND ', $where));
        $stmt->execute($params);
        return (float)$stmt->fetchColumn();
    }
}
