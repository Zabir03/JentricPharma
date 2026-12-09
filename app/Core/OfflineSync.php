<?php
namespace App\Core;

use App\Models\Sale;
use App\Models\Customer;
use App\Models\PharmacyProfile;
use PDO;
use RuntimeException;
use DomainException;
use Throwable;

/**
 * The ONE server entry point for a bill built in the billing screen's JSON
 * flow — used identically by
 *   POST /api/pos/checkout  (the browser is online: bill now), and
 *   POST /api/pos/sync      (a bill that was queued on the device while offline).
 * Both funnel into Sale::checkout(), so an offline bill is priced, GST-split,
 * stock-checked and numbered by exactly the same code as an online one.
 *
 * Everything here is a SERVER decision, never the browser's:
 *  - $pid / $userId come from the authenticated session, never the payload;
 *  - prices, GST and stock come from the database at this moment (the client's
 *    cached prices are only an estimate — 'expected_total' lets the server
 *    tell the cashier when the final total differs from what they saw);
 *  - entitlements (distributor billing, free qty / rate override / credit,
 *    offline queue) are re-derived from the pharmacy's plan by PlanLimits;
 *  - the client's own transaction id is the idempotency key, so a retried or
 *    duplicated submission returns the SAME invoice instead of a second one.
 */
class OfflineSync
{
    /** kinds of failure the client reacts to differently */
    public const KIND_ENTITLEMENT = 'entitlement'; // plan doesn't allow it — needs an upgrade / a change, don't auto-retry
    public const KIND_STOCK       = 'stock';       // stock/expiry/batch conflict — needs the cashier to fix the bill
    public const KIND_VALIDATION  = 'validation';  // bad data — needs the cashier to fix the bill
    public const KIND_SERVER      = 'server';      // transient (DB busy etc.) — safe to retry automatically

    public static function syncOne(PDO $db, Sale $saleModel, PlanLimits $planLimits, int $pid, int $userId, array $payload, bool $viaQueue = false): array
    {
        $clientId = trim((string)($payload['client_id'] ?? ''));
        // Also the idempotency key (sales.idempotency_key is VARCHAR(64), prefixed below).
        if (!preg_match('/^[A-Za-z0-9_-]{8,56}$/', $clientId)) {
            return self::fail($clientId, self::KIND_VALIDATION, 'This bill has no valid transaction id — please refresh the page and try again.');
        }

        try {
            $bill = self::prepareBill($db, $planLimits, $pid, $payload, $viaQueue, false);
            if ($bill === null) {
                return self::fail($clientId, self::KIND_VALIDATION, 'That bill had no items — nothing to save.');
            }
            $result = $saleModel->checkout($pid, $bill['cart'], array_merge($bill['meta'], [
                'user_id'         => $userId,
                // One namespace for online and offline bills: the client's transaction id.
                'idempotency_key' => 'offline_' . $clientId,
            ]));

            $expected = isset($payload['expected_total']) && is_numeric($payload['expected_total']) ? (float)$payload['expected_total'] : null;
            return [
                'ok' => true, 'client_id' => $clientId,
                'sale_id' => $result['id'], 'invoice_no' => $result['invoice_no'],
                'billing_type' => $result['billing_type'] ?? 'retail',
                'grand_total' => $result['grand_total'],
                'balance_due' => $result['balance_due'] ?? 0,
                'payment_status' => $result['payment_status'] ?? 'paid',
                'already_processed' => !empty($result['already_processed']),
                // The price the cashier saw on screen vs what the database says now — surfaced,
                // never silently absorbed (matters most for a bill that sat in the offline queue).
                'total_mismatch' => $expected !== null && abs($expected - (float)$result['grand_total']) > 0.009,
                'expected_total' => $expected,
            ];
        } catch (Throwable $e) {
            return self::failFrom($e, $clientId);
        }
    }

    /**
     * Save an EDIT of an existing invoice from the billing screen (POST /api/pos/edit). The payload is
     * the same shape as a new bill and goes through the same validation (prepareBill), but:
     *  - the invoice's own billing type wins over whatever the payload says (a retail invoice can't be
     *    turned into a distributor one by editing);
     *  - it does not count against the monthly invoice limit (an edit creates no invoice);
     *  - it is never queued offline — an edit needs the live stock to reconcile;
     *  - the client's transaction id is the edit key, so a double-click / retry is applied once.
     */
    public static function editOne(PDO $db, Sale $saleModel, PlanLimits $planLimits, int $pid, int $userId, int $saleId, array $payload): array
    {
        $clientId = trim((string)($payload['client_id'] ?? ''));
        if (!preg_match('/^[A-Za-z0-9_-]{8,56}$/', $clientId)) {
            return self::fail($clientId, self::KIND_VALIDATION, 'This edit has no valid transaction id — please reload the page and try again.');
        }
        try {
            $st = $db->prepare('SELECT billing_type, grand_total FROM sales WHERE id = :id AND pharmacy_id = :pid LIMIT 1');
            $st->execute(['id' => $saleId, 'pid' => $pid]);
            $existing = $st->fetch();
            if (!$existing) {
                return self::fail($clientId, self::KIND_VALIDATION, 'Invoice not found.');
            }
            $payload['billing_type'] = $existing['billing_type'];
            $bill = self::prepareBill($db, $planLimits, $pid, $payload, false, true);
            if ($bill === null) {
                return self::fail($clientId, self::KIND_VALIDATION, 'An invoice must have at least one item.');
            }
            $caps = $planLimits->billingCapabilities($pid);
            $result = $saleModel->editSale($pid, $saleId, $bill['cart'], array_merge($bill['meta'], [
                'user_id' => $userId, 'edit_key' => 'edit_' . $clientId,
                'allow_rate_override' => $bill['isDist'] && $caps['distributor_advanced'],
            ]));
            $expected = isset($payload['expected_total']) && is_numeric($payload['expected_total']) ? (float)$payload['expected_total'] : null;
            return [
                'ok' => true, 'client_id' => $clientId, 'edited' => true,
                'sale_id' => $result['id'], 'invoice_no' => $result['invoice_no'],
                'billing_type' => $result['billing_type'] ?? 'retail',
                'grand_total' => $result['grand_total'], 'previous_total' => $result['previous_total'] ?? (float)$existing['grand_total'],
                'balance_due' => $result['balance_due'] ?? 0, 'payment_status' => $result['payment_status'] ?? 'paid',
                'edit_no' => $result['edit_no'] ?? null,
                'already_processed' => !empty($result['already_processed']),
                'total_mismatch' => $expected !== null && abs($expected - (float)$result['grand_total']) > 0.009,
                'expected_total' => $expected,
            ];
        } catch (Throwable $e) {
            return self::failFrom($e, $clientId);
        }
    }

    /**
     * Validate and normalise a bill payload into what Sale::checkout() / Sale::editSale() take.
     * Everything here is a SERVER decision (see the class docblock): entitlements come from the plan,
     * stored customer details win over what the browser sent, every number is range-checked.
     * Returns null when the bill has no usable lines.
     *
     * @return array{cart:array,meta:array,isDist:bool}|null
     * @throws DomainException when the PLAN doesn't allow something (KIND_ENTITLEMENT)
     * @throws RuntimeException for invalid data (KIND_VALIDATION / KIND_STOCK by message)
     */
    private static function prepareBill(PDO $db, PlanLimits $planLimits, int $pid, array $payload, bool $viaQueue, bool $forEdit): ?array
    {
        $caps = $planLimits->billingCapabilities($pid);
        if (!$caps['retail']) {
            throw new DomainException('Your plan no longer includes billing. Upgrade to continue.');
        }
        if ($viaQueue && !$caps['offline']) {
            throw new DomainException('Offline billing is not included in your current plan.');
        }
        if (!$forEdit) {
            $planLimits->assertLimit($pid, 'invoices');
        }

        $isDist = ($payload['billing_type'] ?? 'retail') === 'distributor';
        if ($isDist && !$caps['distributor']) {
            throw new DomainException('Distributor billing is not included in your current plan.');
        }

        // ---- lines
        $cart = [];
        $usesAdvanced = false;
        foreach ((array)($payload['cart'] ?? []) as $line) {
            if (!is_array($line)) continue;
            $mid = (int)($line['medicine_id'] ?? 0);
            $qty = self::intIn($line['qty_units'] ?? 0, 0, 10000000, 'Quantity');
            if ($mid <= 0 || $qty <= 0) continue;
            $free = self::intIn($line['free_units'] ?? 0, 0, 10000000, 'Free quantity');
            $rate = $line['rate_pack'] ?? null;
            if ($rate !== null && $rate !== '') {
                $rate = self::numIn($rate, 0, 10000000, 'Rate');
            } else {
                $rate = null;
            }
            // A new bill may only carry a custom rate / free units on a distributor invoice. An EDIT's rate is
            // policed by Sale::editSale() against the invoice's own original rate (retail lines carry it back).
            if (!$isDist && ($free > 0 || ($rate !== null && !$forEdit))) {
                throw new DomainException('Free quantity and rate changes are only available on distributor bills.');
            }
            if ($free > 0 || ($rate !== null && !$forEdit)) $usesAdvanced = true;
            $cart[] = [
                'medicine_id'  => $mid,
                'qty_units'    => $qty,
                'free_units'   => $free,
                'discount_pct' => self::numIn($line['discount_pct'] ?? 0, 0, 100, 'Discount'),
                'batch_id'     => ((int)($line['batch_id'] ?? 0)) ?: null,
                'rate_pack'    => $rate,
            ];
        }
        if (empty($cart)) {
            return null;
        }

        // ---- customer (stored details win over what the browser sent)
        $custModel = new Customer($db);
        $customerId = null;
        $regStored = '';
        $cust = [
            'name' => self::text($payload['customer_name'] ?? '', 150),
            'phone' => self::text($payload['customer_phone'] ?? '', 30),
            'address' => self::text($payload['customer_address'] ?? '', 500),
            'gst' => strtoupper(self::text($payload['customer_gst_number'] ?? '', 15)),
            'state' => trim((string)($payload['customer_state_code'] ?? '')),
            'pin' => trim((string)($payload['customer_pin'] ?? '')),
            'reg' => '',
        ];
        // The buyer pharmacy's registration number (distributor invoices). What is typed on THIS invoice is what the
        // invoice shows; the customer profile is only filled if it had none (see below) — never overwritten.
        $regTyped = $isDist ? (string)(Validation::registrationNo(self::text($payload['customer_registration_no'] ?? '', 60)) ?? '') : '';
        $cid = (int)($payload['customer_id'] ?? 0);
        if ($cid > 0) {
            $row = $custModel->find($pid, $cid); // tenant-scoped: another pharmacy's id simply isn't found
            if (!$row) {
                throw new RuntimeException('That customer no longer exists — please pick the customer again.');
            }
            $customerId = (int)$row['id'];
            $cust = [
                'name' => (string)$row['name'], 'phone' => (string)($row['phone'] ?? ''),
                'address' => (string)($row['address'] ?? ''), 'gst' => (string)($row['gst_number'] ?? ''),
                'state' => (string)($row['state_code'] ?? ''), 'pin' => (string)($row['pin_code'] ?? ''),
                'reg' => '',
            ];
            if ($isDist) $custModel->fillRegistrationIfEmpty($pid, $customerId, $regTyped !== '' ? $regTyped : null);
            $regStored = (string)($row['registration_number'] ?? '');
        }
        $cust['reg'] = $regTyped !== '' ? $regTyped : ($regStored ?? '');
        if ($cust['gst'] !== '') {
            if (!preg_match('/^[0-9A-Z]{15}$/', $cust['gst'])) {
                throw new RuntimeException('Customer GSTIN must be 15 letters/digits, or left blank.');
            }
            if (!isset(PharmacyProfile::STATES[substr($cust['gst'], 0, 2)])) {
                throw new RuntimeException('Customer GSTIN starts with an unknown state code (' . substr($cust['gst'], 0, 2) . ').');
            }
        }
        if ($cust['state'] !== '' && !isset(PharmacyProfile::STATES[$cust['state']])) {
            throw new RuntimeException('Unknown customer state code.');
        }
        if ($cust['pin'] !== '' && !preg_match('/^\d{6}$/', $cust['pin'])) {
            throw new RuntimeException('Customer PIN code must be 6 digits.');
        }
        if ($customerId === null && $cust['phone'] !== '') {
            $existing = $custModel->findByPhone($pid, $cust['phone']);
            if ($existing) {
                $customerId = (int)$existing['id'];
            } else {
                // A phone alone is enough to save a customer — every other detail is optional. Saving the
                // profile is a convenience: if the number isn't a valid mobile number the bill is still
                // saved with what was typed (a customer detail must never block a sale).
                try {
                    $customerId = $custModel->create($pid, [
                        'name' => $cust['name'] !== '' ? $cust['name'] : $cust['phone'], 'phone' => $cust['phone'],
                        'address' => $cust['address'] ?: null, 'gst_number' => $cust['gst'] ?: null,
                        'registration_number' => $isDist && $cust['reg'] !== '' ? $cust['reg'] : null,
                    ]);
                } catch (RuntimeException $e) {
                    $customerId = null;
                }
            }
        }
        if ($isDist && $cust['name'] === '') {
            throw new RuntimeException("A distributor invoice needs the buyer's name — please select or add the customer.");
        }

        // ---- distributor extras
        $meta = [];
        $method = in_array($payload['payment_method'] ?? '', ['cash', 'upi', 'card', 'split', 'credit'], true) ? $payload['payment_method'] : 'cash';
        $paid = self::numIn($payload['amount_paid'] ?? 0, 0, 1000000000, 'Amount paid');
        if ($isDist) {
            $ship = [
                'ship_to_name' => self::text($payload['ship_to_name'] ?? '', 150) ?: null,
                'ship_to_address' => self::text($payload['ship_to_address'] ?? '', 500) ?: null,
                'ship_to_state_code' => trim((string)($payload['ship_to_state_code'] ?? '')) ?: null,
                'ship_to_pin' => trim((string)($payload['ship_to_pin'] ?? '')) ?: null,
            ];
            if ($ship['ship_to_state_code'] !== null && !isset(PharmacyProfile::STATES[$ship['ship_to_state_code']])) {
                throw new RuntimeException('Unknown ship-to state code.');
            }
            if ($ship['ship_to_pin'] !== null && !preg_match('/^\d{6}$/', $ship['ship_to_pin'])) {
                throw new RuntimeException('Ship-to PIN code must be 6 digits.');
            }
            $due = trim((string)($payload['due_date'] ?? ''));
            if ($due !== '' && !self::validDate($due)) {
                throw new RuntimeException('Due date is not a valid date.');
            }
            $terms = self::text($payload['payment_terms'] ?? '', 160);
            $usesAdvanced = $usesAdvanced || array_filter($ship) || $due !== '' || $terms !== '';
            $meta = array_merge($ship, [
                'due_date' => $due ?: null, 'payment_terms' => $terms ?: null,
                'customer_state_code' => $cust['state'] ?: null, 'customer_pin' => $cust['pin'] ?: null,
                'customer_registration_no' => $cust['reg'] !== '' ? $cust['reg'] : null,
                'other_charges' => self::numIn($payload['other_charges'] ?? 0, 0, 10000000, 'Other charges'),
            ]);
        }
        $meta['payment_reference'] = self::text($payload['payment_reference'] ?? '', 80) ?: null;

        // Selling on credit (paying less than the bill) is part of Advanced Distributor Billing.
        $allowCredit = $isDist && $caps['distributor_advanced'];
        if ($usesAdvanced && !$caps['distributor_advanced']) {
            throw new DomainException('Free quantity, custom rates, ship-to and credit terms need Advanced Distributor Billing, which is not included in your plan.');
        }

        return [
            'cart' => $cart, 'isDist' => $isDist,
            'meta' => array_merge($meta, [
                'billing_type'         => $isDist ? 'distributor' : 'retail',
                'allow_credit'         => $allowCredit,
                'payment_method'       => $method,
                'amount_paid'          => $paid,
                'customer_id'          => $customerId,
                'customer_name'        => $cust['name'] ?: null,
                'customer_phone'       => $cust['phone'] ?: null,
                'customer_address'     => $cust['address'] ?: null,
                'customer_gst_number'  => $cust['gst'] ?: null,
                'overall_discount_pct' => self::numIn($payload['overall_discount_pct'] ?? 0, 0, 100, 'Overall discount'),
            ]),
        ];
    }

    /** Map an exception to the failure the browser reacts to (see the KIND_* constants). */
    private static function failFrom(Throwable $e, string $clientId): array
    {
        if ($e instanceof DomainException) {
            return self::fail($clientId, self::KIND_ENTITLEMENT, $e->getMessage());
        }
        if ($e instanceof \PDOException) {
            error_log('POS submit DB error: ' . $e->getMessage());
            return self::fail($clientId, self::KIND_SERVER, 'The server was busy and could not save this bill yet. It will be retried automatically — nothing was lost.');
        }
        $m = $e->getMessage();
        $kind = (stripos($m, 'stock') !== false || stripos($m, 'expired') !== false || stripos($m, 'batch') !== false)
            ? self::KIND_STOCK : self::KIND_VALIDATION;
        return self::fail($clientId, $kind, $m);
    }

    private static function fail(string $clientId, string $kind, string $message): array
    {
        return ['ok' => false, 'client_id' => $clientId, 'kind' => $kind, 'message' => $message];
    }

    private static function text(mixed $v, int $max): string
    {
        return mb_substr(trim(is_scalar($v) ? (string)$v : ''), 0, $max);
    }

    private static function numIn(mixed $v, float $min, float $max, string $label): float
    {
        if ($v === '' || $v === null) return 0.0;
        if (!is_numeric($v) || !is_finite((float)$v) || (float)$v < $min || (float)$v > $max) {
            throw new RuntimeException("$label is not a valid number.");
        }
        return (float)$v;
    }

    private static function intIn(mixed $v, int $min, int $max, string $label): int
    {
        if ($v === '' || $v === null) return 0;
        if (!is_numeric($v) || (float)$v != (int)$v || (int)$v < $min || (int)$v > $max) {
            throw new RuntimeException("$label must be a whole number.");
        }
        return (int)$v;
    }

    private static function validDate(string $d): bool
    {
        return (bool)preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $d, $m) && checkdate((int)$m[2], (int)$m[3], (int)$m[1]);
    }
}
