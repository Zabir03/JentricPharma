<?php
namespace App\Models;

use PDO;
use RuntimeException;
use App\Core\UnitEngine;
use App\Models\Inventory;

/**
 * Purchases (the buying side).
 *
 * record() is atomic: it writes the purchase header + line items AND adds
 * stock (creating batches + ledger entries) in ONE transaction. If any
 * line fails, nothing is written — no purchase, no phantom stock.
 *
 * Also updates each medicine's purchase_pack_price so margin maths and
 * profit reports stay current.
 */
class Purchase
{
    public function __construct(private PDO $db, private Inventory $inventory) {}

    /**
     * @param array $lines each:
     *   ['medicine_id'=>int, 'qty'=>int, 'unit'=>'unit|pack|case',
     *    'pack_cost'=>float, 'batch_no'=>?string, 'expiry_date'=>?string,
     *    'itc_status'=>?string]
     * @param array $meta ['supplier_id','supplier_invoice_no','supplier_gstin','payment_status',
     *                     'amount_paid','purchased_on','user_id']
     * @return array purchase header with id, purchase_no, totals
     */
    public function record(int $pharmacyId, array $lines, array $meta): array
    {
        if (empty($lines)) {
            throw new RuntimeException('Purchase has no line items.');
        }

        $this->db->beginTransaction();
        try {
            // Validate the supplier belongs to THIS pharmacy before trusting
            // it (same tenant-ownership check already done for medicines
            // below) — an unvalidated foreign id here previously let a
            // purchase reference another tenant's (or an archived) supplier.
            $supplierId = !empty($meta['supplier_id']) ? (int)$meta['supplier_id'] : null;
            $supplierGstin = null;
            if ($supplierId !== null) {
                $supChk = $this->db->prepare(
                    'SELECT gst_number FROM suppliers WHERE id = :id AND pharmacy_id = :pid AND status = "active"'
                );
                $supChk->execute(['id' => $supplierId, 'pid' => $pharmacyId]);
                $supRow = $supChk->fetch();
                if (!$supRow) {
                    throw new RuntimeException('Select a valid, active supplier for this pharmacy.');
                }
                $supplierGstin = $supRow['gst_number'] ?: null;
            }
            // An explicitly-entered invoice-time GSTIN (the supplier's own
            // invoice may show a different registered GSTIN than what's on
            // file, e.g. a different branch) always wins over the supplier
            // record's saved one — never silently overwrites the supplier
            // record itself, just what THIS purchase snapshots.
            $invoiceGstin = strtoupper(trim((string)($meta['supplier_gstin'] ?? '')));
            if ($invoiceGstin !== '') {
                if (!preg_match('/^[0-9A-Z]{15}$/', $invoiceGstin)) {
                    throw new RuntimeException('Supplier GSTIN should be 15 characters (letters and numbers), or left blank.');
                }
                $supplierGstin = $invoiceGstin;
            }

            // Buyer side of the tax split: THIS pharmacy's own registered
            // state — the mirror image of how Sale::priceCart() uses the
            // pharmacy as the seller. Same UnitEngine::resolveTaxSplit()
            // used for sales, so input and output tax can never disagree
            // about what "intrastate" means.
            $stateStmt = $this->db->prepare('SELECT state_code FROM pharmacies WHERE id = :id LIMIT 1');
            $stateStmt->execute(['id' => $pharmacyId]);
            $pharmacyStateCode = $stateStmt->fetchColumn() ?: null;
            $supplierStateCode = UnitEngine::stateCodeFromGstin($supplierGstin);

            $validItcStatuses = ['eligible', 'ineligible', 'partially_eligible', 'reversed', 'pending_review'];

            $priced = [];
            $subtotal = 0.0; $gstTotal = 0.0; $grand = 0.0; $taxType = 'intrastate';

            foreach ($lines as $ln) {
                $mid = (int)$ln['medicine_id'];
                $stmt = $this->db->prepare(
                    'SELECT id, name, units_per_pack, packs_per_case, gst_pct, hsn_code
                       FROM medicines WHERE id = :id AND pharmacy_id = :pid AND status = "active" LIMIT 1'
                );
                $stmt->execute(['id' => $mid, 'pid' => $pharmacyId]);
                $med = $stmt->fetch();
                if (!$med) {
                    throw new RuntimeException("Medicine #$mid not found in this pharmacy.");
                }

                $upp = (int)$med['units_per_pack'];
                $ppc = (int)$med['packs_per_case'];
                $qtyInput = (int)$ln['qty'];
                $unit = $ln['unit'] ?? 'pack';
                if ($qtyInput <= 0) {
                    throw new RuntimeException('Each line must have a positive quantity.');
                }
                $baseQty = UnitEngine::toBaseUnits($qtyInput, $unit, $upp, $ppc);

                $packCost = (float)($ln['pack_cost'] ?? 0);
                $gstPct   = (float)$med['gst_pct'];

                // Same formula sales use — no discount concept on a
                // purchase line today, so discountPct is simply 0; this
                // closes the previous hand-rolled duplicate of this exact
                // GST-percentage math.
                $p = UnitEngine::priceLine($baseQty, $packCost, $upp, 0.0, $gstPct);
                $split = UnitEngine::resolveTaxSplit($p['gst'], $supplierStateCode, $pharmacyStateCode);
                $taxType = $split['type'];

                $itcStatus = strtolower(trim((string)($ln['itc_status'] ?? '')));
                if (!in_array($itcStatus, $validItcStatuses, true)) {
                    // Never silently assume "eligible" — a missing/invalid
                    // value always falls back to the safest, most-honest
                    // default, matching the brief's explicit instruction.
                    $itcStatus = 'pending_review';
                }

                $priced[] = [
                    'medicine_id' => $mid, 'medicine_name' => $med['name'],
                    'hsn_code' => $med['hsn_code'] ?? null,
                    'batch_no' => $ln['batch_no'] ?? null,
                    'expiry_date' => $ln['expiry_date'] ?? null,
                    'mfg_date' => $ln['mfg_date'] ?? null,
                    'qty_units' => $baseQty,
                    'pack_cost' => round($packCost, 2),
                    'unit_cost' => $p['unit_price'],
                    'gst_pct' => $gstPct,
                    'cgst_amt' => $split['cgst'], 'sgst_amt' => $split['sgst'], 'igst_amt' => $split['igst'],
                    'itc_status' => $itcStatus,
                    'line_total' => $p['total'],
                ];

                $subtotal += $p['taxable'];
                $gstTotal += $p['gst'];
                $grand    += $p['total'];
            }

            $subtotal = round($subtotal, 2);
            $gstTotal = round($gstTotal, 2);
            $grand = round($grand, 2);

            $paid = (float)($meta['amount_paid'] ?? 0);
            // Always derived from amount_paid vs grand_total — never trusts a
            // caller-supplied payment_status directly, which could otherwise
            // be stored inconsistently with the actual amounts.
            $payStatus = $paid >= $grand - 0.001 ? 'paid' : ($paid > 0 ? 'partial' : 'unpaid');

            // header — retries a few times on a duplicate purchase_no from a
            // concurrent purchase entry (same reasoning as Sale::checkout()'s
            // invoice-number retry; the DB's unique constraint on
            // (pharmacy_id, purchase_no) is the real safety net).
            $ins = $this->db->prepare(
                'INSERT INTO purchases
                   (pharmacy_id, supplier_id, purchase_no, supplier_invoice_no, supplier_gstin_snapshot,
                    subtotal, gst_total, grand_total, tax_type, payment_status, amount_paid,
                    user_id, status, purchased_on)
                 VALUES
                   (:pid, :sup, :pno, :sinv, :sgstin, :sub, :gst, :grand, :taxtype, :pstat, :paid,
                    :uid, "completed", :pon)'
            );
            $purchaseNo = null;
            for ($attempt = 1; $attempt <= 3; $attempt++) {
                $purchaseNo = $this->nextPurchaseNo($pharmacyId);
                try {
                    $ins->execute([
                        'pid' => $pharmacyId, 'sup' => $supplierId,
                        'pno' => $purchaseNo, 'sinv' => $meta['supplier_invoice_no'] ?? null,
                        'sgstin' => $supplierGstin,
                        'sub' => $subtotal, 'gst' => $gstTotal, 'grand' => $grand, 'taxtype' => $taxType,
                        'pstat' => $payStatus, 'paid' => $paid,
                        'uid' => $meta['user_id'] ?? null,
                        'pon' => $meta['purchased_on'] ?? date('Y-m-d'),
                    ]);
                    break;
                } catch (\PDOException $e) {
                    if ($e->getCode() !== '23000' || $attempt === 3) {
                        throw $e;
                    }
                }
            }
            $purchaseId = (int)$this->db->lastInsertId();

            // items + add stock + update purchase price
            $itemStmt = $this->db->prepare(
                'INSERT INTO purchase_items
                   (purchase_id, medicine_id, medicine_name, hsn_code, batch_no, expiry_date,
                    qty_units, pack_cost, unit_cost, gst_pct, cgst_amt, sgst_amt, igst_amt, itc_status, line_total)
                 VALUES (:pid, :mid, :mname, :hsn, :bn, :exp, :qty, :pcost, :ucost, :gst, :cgst, :sgst, :igst, :itc, :ltot)'
            );
            $priceUpd = $this->db->prepare(
                'UPDATE medicines SET purchase_pack_price = :pc WHERE id = :id AND pharmacy_id = :pid'
            );

            foreach ($priced as $it) {
                $itemStmt->execute([
                    'pid' => $purchaseId, 'mid' => $it['medicine_id'],
                    'mname' => $it['medicine_name'], 'hsn' => $it['hsn_code'],
                    'bn' => $it['batch_no'],
                    'exp' => $it['expiry_date'], 'qty' => $it['qty_units'],
                    'pcost' => $it['pack_cost'], 'ucost' => $it['unit_cost'],
                    'gst' => $it['gst_pct'],
                    'cgst' => $it['cgst_amt'], 'sgst' => $it['sgst_amt'], 'igst' => $it['igst_amt'],
                    'itc' => $it['itc_status'], 'ltot' => $it['line_total'],
                ]);

                // add stock in the SAME transaction
                $this->inventory->receiveWithinTransaction(
                    $pharmacyId, $it['medicine_id'], $it['qty_units'],
                    $it['batch_no'], $it['expiry_date'], $it['mfg_date'],
                    $meta['user_id'] ?? null, 'purchase', $purchaseNo
                );

                // keep cost price current for margin maths
                $priceUpd->execute(['pc' => $it['pack_cost'], 'id' => $it['medicine_id'], 'pid' => $pharmacyId]);
            }

            $this->db->commit();
            return [
                'id' => $purchaseId, 'purchase_no' => $purchaseNo,
                'subtotal' => $subtotal, 'gst_total' => $gstTotal,
                'grand_total' => $grand, 'payment_status' => $payStatus,
                'items' => $priced,
            ];
        } catch (\Throwable $e) {
            $this->db->rollBack();
            throw $e;
        }
    }

    /**
     * Next sequential purchase number, e.g. PO-000123. Uses the HIGHEST
     * existing number + 1 as a single SQL aggregate (not COUNT(*), which
     * reissues an already-used number once a purchase is ever deleted, and
     * not a full row load).
     */
    private function nextPurchaseNo(int $pharmacyId): string
    {
        $stmt = $this->db->prepare(
            "SELECT MAX(CAST(SUBSTRING(purchase_no, 4) AS UNSIGNED)) FROM purchases
              WHERE pharmacy_id = :pid AND purchase_no LIKE 'PO-%'"
        );
        $stmt->execute(['pid' => $pharmacyId]);
        $max = (int)($stmt->fetchColumn() ?: 0);
        return 'PO-' . str_pad((string)($max + 1), 6, '0', STR_PAD_LEFT);
    }

    public function find(int $pharmacyId, int $id): ?array
    {
        $stmt = $this->db->prepare(
            'SELECT p.*, s.name AS supplier_name
               FROM purchases p
               LEFT JOIN suppliers s ON s.id = p.supplier_id AND s.pharmacy_id = p.pharmacy_id
              WHERE p.id = :id AND p.pharmacy_id = :pid LIMIT 1'
        );
        $stmt->execute(['id' => $id, 'pid' => $pharmacyId]);
        $purchase = $stmt->fetch();
        if (!$purchase) return null;
        $items = $this->db->prepare('SELECT * FROM purchase_items WHERE purchase_id = :pid');
        $items->execute(['pid' => $id]);
        $purchase['items'] = $items->fetchAll();
        return $purchase;
    }

    /**
     * Update ONE purchase line's ITC status after the fact — e.g. an
     * accountant reviewing "Pending Review" lines monthly. Tenant-scoped
     * via a join back to purchases (a purchase_items row has no
     * pharmacy_id of its own). Returns the previous status so the caller
     * can write a before/after audit entry — never silently overwrites
     * without that trail.
     */
    public function updateItcStatus(int $pharmacyId, int $purchaseItemId, string $status): ?string
    {
        $valid = ['eligible', 'ineligible', 'partially_eligible', 'reversed', 'pending_review'];
        if (!in_array($status, $valid, true)) {
            throw new RuntimeException('Invalid ITC status.');
        }
        $chk = $this->db->prepare(
            'SELECT pi.itc_status FROM purchase_items pi
               JOIN purchases p ON p.id = pi.purchase_id
              WHERE pi.id = :id AND p.pharmacy_id = :pid LIMIT 1'
        );
        $chk->execute(['id' => $purchaseItemId, 'pid' => $pharmacyId]);
        $previous = $chk->fetchColumn();
        if ($previous === false) {
            throw new RuntimeException('Purchase line not found.');
        }
        $this->db->prepare('UPDATE purchase_items SET itc_status = :s WHERE id = :id')
            ->execute(['s' => $status, 'id' => $purchaseItemId]);
        return (string)$previous;
    }

    public function recent(int $pharmacyId, int $limit = 30): array
    {
        $stmt = $this->db->prepare(
            'SELECT p.*, s.name AS supplier_name
               FROM purchases p LEFT JOIN suppliers s ON s.id = p.supplier_id AND s.pharmacy_id = p.pharmacy_id
              WHERE p.pharmacy_id = :pid
              ORDER BY p.id DESC LIMIT ' . (int)$limit
        );
        $stmt->execute(['pid' => $pharmacyId]);
        return $stmt->fetchAll();
    }
}
