<?php
namespace App\Core;

use PDO;
use App\Models\Inventory;
use App\Models\Medicine;

/**
 * Turns a saved invoice into the state the ONE billing screen opens with when an invoice is being
 * edited (public/js/billing-core.js `bill` shape), so editing is the same screen, the same keyboard
 * flow and the same calculations as a new sale — there is no second, "old" editor.
 *
 * Two details matter for correctness:
 *  - Stock the invoice already holds counts as available to it. The batch list offered on each line is
 *    today's sellable stock PLUS the units this invoice currently has out of that batch (from the
 *    stock ledger), so raising a quantity is checked against what it could really take, and a batch
 *    the invoice took its goods from is still listed even if it has since sold out or expired.
 *  - Each line remembers what it held (`orig`), so the screen doesn't report an expired / short batch
 *    as an error on a line the edit leaves untouched.
 */
final class PosEditState
{
    public static function build(PDO $db, int $pid, array $sale, Inventory $inv, Medicine $meds): array
    {
        $ids = array_values(array_unique(array_map('intval', array_column($sale['items'], 'medicine_id'))));
        $medRows = [];
        foreach ($meds->byIdsForBilling($pid, $ids, true) as $r) $medRows[(int)$r['id']] = $r;

        // sellable batches now + what THIS invoice currently holds out of each batch
        $batchMap = $inv->sellableBatchesFor($pid, $ids);
        $held = $db->prepare(
            "SELECT medicine_id, batch_id, -SUM(change_units) AS units FROM stock_movements
              WHERE pharmacy_id = :pid AND reference = :inv AND reason IN ('sale','return') AND batch_id IS NOT NULL
              GROUP BY medicine_id, batch_id HAVING SUM(change_units) < 0"
        );
        $held->execute(['pid' => $pid, 'inv' => $sale['invoice_no']]);
        foreach ($held->fetchAll() as $h) {
            $m = (int)$h['medicine_id']; $b = (int)$h['batch_id']; $found = false;
            foreach ($batchMap[$m] ?? [] as &$row) {
                if ((int)$row['id'] === $b) { $row['qty_units'] = (int)$row['qty_units'] + (int)$h['units']; $found = true; break; }
            }
            unset($row);
            if (!$found) {
                $bq = $db->prepare('SELECT id, medicine_id, batch_no, expiry_date FROM medicine_batches WHERE id = :id AND pharmacy_id = :pid');
                $bq->execute(['id' => $b, 'pid' => $pid]);
                if ($br = $bq->fetch()) { $br['qty_units'] = (int)$h['units']; $batchMap[$m][] = $br; }
            }
        }
        foreach ($batchMap as &$list) {
            usort($list, fn($a, $b) => [$a['expiry_date'] === null, (string)$a['expiry_date'], (int)$a['id']] <=> [$b['expiry_date'] === null, (string)$b['expiry_date'], (int)$b['id']]);
        }
        unset($list);

        $lines = [];
        foreach ($sale['items'] as $it) {
            $mid = (int)$it['medicine_id'];
            $r = $medRows[$mid] ?? null;
            if (!$r) continue; // medicine row gone entirely — nothing to edit against (cannot happen: medicines are archived, not deleted)
            $med = self::medicinePayload($r, $batchMap[$mid] ?? []);
            $upp = max(1, (int)$med['units_per_pack']);
            $qty = (int)$it['qty_units']; $free = (int)($it['free_qty_units'] ?? 0);
            $packOk = $upp > 1 && strtolower(trim((string)$med['base_unit'])) !== strtolower(trim((string)$med['pack_unit']));
            $inPacks = $packOk && $qty % $upp === 0 && $free % $upp === 0;
            $lines[] = [
                'key' => 'E' . (int)$it['id'], 'med' => $med,
                'unit' => $inPacks ? 'pack' : 'unit', 'qty' => $inPacks ? intdiv($qty, $upp) : $qty, 'free' => $inPacks ? intdiv($free, $upp) : $free,
                'discount' => (float)$it['discount_pct'],
                'batchId' => $it['batch_id'] !== null ? (int)$it['batch_id'] : null,
                // the rate this invoice was billed at, per pack (an edit keeps it unless the operator changes it)
                'rate' => round((float)$it['unit_price'] * $upp, 2),
                'orig' => ['batchId' => $it['batch_id'] !== null ? (int)$it['batch_id'] : null, 'units' => $qty + $free],
            ];
        }

        $hasCust = trim((string)($sale['customer_name'] ?? '')) !== '' || trim((string)($sale['customer_phone'] ?? '')) !== '';
        $method = (string)$sale['payment_method'];
        return [
            'saleId' => (int)$sale['id'], 'invoiceNo' => (string)$sale['invoice_no'], 'editCount' => (int)($sale['edit_count'] ?? 0),
            'bill' => [
                'txnId' => bin2hex(random_bytes(16)),
                'billingType' => ($sale['billing_type'] ?? 'retail') === 'distributor' ? 'distributor' : 'retail',
                'customer' => $hasCust ? [
                    'id' => $sale['customer_id'] !== null ? (int)$sale['customer_id'] : null,
                    'name' => (string)($sale['customer_name'] ?? ''), 'phone' => (string)($sale['customer_phone'] ?? ''),
                    'address' => (string)($sale['customer_address'] ?? ''), 'gst' => (string)($sale['customer_gst_number'] ?? ''),
                    'state' => (string)($sale['customer_state_code'] ?? ''), 'pin' => (string)($sale['customer_pin'] ?? ''),
                ] : null,
                'lines' => $lines,
                'buyerReg' => (string)($sale['customer_registration_no'] ?? ''),
                'overallPct' => (float)$sale['overall_discount_pct'], 'otherCharges' => (float)($sale['other_charges'] ?? 0),
                'payMethod' => in_array($method, ['cash', 'upi', 'card', 'split'], true) ? $method : 'cash',
                'received' => (float)$sale['amount_paid'],
                'payRef' => (string)($sale['payment_reference'] ?? ''),
                'dueDate' => (string)($sale['due_date'] ?? ''), 'terms' => (string)($sale['payment_terms'] ?? ''),
                'shipTo' => [
                    'name' => (string)($sale['ship_to_name'] ?? ''), 'address' => (string)($sale['ship_to_address'] ?? ''),
                    'state' => (string)($sale['ship_to_state_code'] ?? ''), 'pin' => (string)($sale['ship_to_pin'] ?? ''),
                ],
                'createdAt' => time() * 1000,
            ],
        ];
    }

    /** One medicine as the billing screen sees it (purchase cost is deliberately absent). */
    public static function medicinePayload(array $r, array $batches): array
    {
        return [
            'id' => (int)$r['id'], 'name' => $r['name'], 'generic_name' => $r['generic_name'], 'brand_name' => $r['brand_name'],
            'manufacturer' => $r['manufacturer'], 'hsn_code' => $r['hsn_code'], 'barcode' => $r['barcode'], 'custom_barcode' => $r['custom_barcode'],
            'base_unit' => $r['base_unit'], 'pack_unit' => $r['pack_unit'], 'case_unit' => $r['case_unit'],
            'units_per_pack' => (int)$r['units_per_pack'], 'packs_per_case' => (int)$r['packs_per_case'],
            'pack_price' => (float)$r['sale_pack_price'], 'mrp_pack' => $r['mrp_pack_price'] !== null ? (float)$r['mrp_pack_price'] : null,
            'gst_pct' => (float)$r['gst_pct'], 'default_discount_pct' => (float)$r['default_discount_pct'],
            'stock' => (int)$r['stock_units'], 'min_stock' => (int)$r['min_stock_units'],
            'batches' => array_map(fn($b) => [
                'id' => (int)$b['id'], 'batch_no' => $b['batch_no'], 'expiry' => $b['expiry_date'], 'qty' => (int)$b['qty_units'],
            ], $batches),
        ];
    }
}
