<?php
namespace App\Core;

/**
 * A believable sample invoice for "Test print": three lines across GST rates, with batch and expiry, priced by
 * the SAME BillingEngine as a real bill and rendered by the same templates — so a test print shows exactly how
 * the owner's real invoices will look on that printer / paper (with the pharmacy's own saved name, address, GSTIN…).
 * Nothing is written to the database.
 */
final class PrintSample
{
    /** @return array a sale in the shape InvoiceData::build() takes (sales row + 'items') */
    public static function sale(array $pharmacy, string $billingType = 'retail'): array
    {
        $isDist = $billingType === 'distributor';
        $spec = [
            ['Sample Paracetamol 500mg', 'Paracetamol', 'SampleCo', '30049099', 'TEST001', '2028-12-31', 10, 14.0,  12.0, 20],
            ['Sample Cough Syrup 100ml', 'Dextromethorphan', 'SampleCo', '30049011', 'TEST002', '2027-06-30', 1, 96.0, 12.0, 2],
            ['Sample ORS Sachet',        'ORS',             'SampleCo', '30049099', 'TEST003', '2027-03-31', 1, 22.5,  5.0, 3],
        ];
        $lines = [];
        foreach ($spec as [$name, $gen, $mfr, $hsn, $batch, $exp, $upp, $rate, $gst, $qty]) {
            $lines[] = [
                'medicine_name' => $name, 'generic_name' => $gen, 'manufacturer' => $mfr, 'hsn_code' => $hsn,
                'batch_no' => $batch, 'expiry_date' => $exp, 'units_per_pack' => $upp, 'mrp_pack' => round($rate * 1.1, 2),
                'qty_units' => $qty, 'free_units' => 0, 'discount_pct' => 0.0, 'pack_price' => $rate * $upp, 'gst_pct' => $gst,
            ];
        }
        $b = BillingEngine::price($lines, ['seller_state' => $pharmacy['state_code'] ?? null, 'round_off' => $isDist]);
        $items = [];
        foreach ($b['lines'] as $i => $l) {
            $items[] = [
                'id' => $i + 1, 'medicine_id' => 0, 'medicine_name' => $l['medicine_name'], 'generic_name' => $l['generic_name'],
                'manufacturer' => $l['manufacturer'], 'hsn_code' => $l['hsn_code'], 'batch_no' => $l['batch_no'], 'expiry_date' => $l['expiry_date'],
                'qty_units' => $l['qty_units'], 'free_qty_units' => 0, 'units_per_pack' => $l['units_per_pack'], 'mrp_pack' => $l['mrp_pack'],
                'unit_price' => $l['unit_price'], 'unit_cost' => 0, 'line_subtotal' => $l['line_subtotal'], 'discount_pct' => 0, 'discount_amt' => $l['discount_amt'],
                'gst_pct' => $l['gst_pct'], 'gst_amt' => $l['gst_amt'], 'cgst_amt' => $l['cgst_amt'], 'sgst_amt' => $l['sgst_amt'], 'igst_amt' => $l['igst_amt'],
                'line_total' => $l['line_total'],
            ];
        }
        return [
            'id' => 0, 'invoice_no' => 'TEST-000001', 'created_at' => date('Y-m-d H:i:s'), 'status' => 'completed',
            'billing_type' => $billingType, 'customer_name' => 'Sample Customer', 'customer_phone' => '9876543210',
            'customer_address' => 'Sample address', 'customer_gst_number' => '', 'customer_state_code' => null, 'customer_pin' => null,
            'subtotal' => $b['subtotal'], 'discount_total' => $b['discount_total'], 'gst_total' => $b['gst_total'],
            'overall_discount_pct' => 0, 'overall_discount_amt' => 0, 'other_charges' => 0, 'round_off' => $b['round_off'],
            'grand_total' => $b['grand_total'], 'payment_method' => 'cash', 'amount_paid' => $b['grand_total'], 'change_due' => 0,
            'balance_due' => 0, 'payment_status' => 'paid', 'payment_reference' => null, 'due_date' => null, 'payment_terms' => null,
            'tax_type' => $b['tax_type'], 'place_of_supply_state_code' => $b['place_of_supply'],
            'ship_to_name' => null, 'ship_to_address' => null, 'ship_to_state_code' => null, 'ship_to_pin' => null,
            'items' => $items,
        ];
    }
}
