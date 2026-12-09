<?php

namespace App\Core;

/**
 * Minimal Razorpay integration using raw cURL — no Composer/SDK needed,
 * so it works unchanged on shared hosting (matches the rest of this app,
 * which has no dependency manager).
 *
 * Only two things happen here:
 *   1. createOrder()      — ask Razorpay to open a payment of a given amount
 *   2. verifySignature()  — cryptographically confirm a payment is genuine
 *
 * The plan PRICE is never trusted from the browser — callers must pass an
 * amount that was looked up server-side from config (see routes in
 * public/index.php), never a client-submitted value.
 */
class Razorpay
{
    private string $keyId;
    private string $keySecret;

    public function __construct(string $keyId, string $keySecret)
    {
        $this->keyId = $keyId;
        $this->keySecret = $keySecret;
    }

    /** True once real keys have been pasted into config.php (not the placeholders). */
    public function isConfigured(): bool
    {
        return $this->keyId !== '' && $this->keySecret !== ''
            && !str_contains($this->keyId, 'PASTE_')
            && !str_contains($this->keySecret, 'PASTE_');
    }

    /**
     * Create a Razorpay Order (a "request to be paid" of a fixed amount).
     * $amountRupees is in normal rupees (e.g. 999.00); Razorpay wants paise.
     * $receipt is our own reference string (kept short, Razorpay limits it).
     * Returns the decoded API response (has 'id' = the order id) or throws.
     */
    public function createOrder(float $amountRupees, string $receipt, array $notes = []): array
    {
        $amountPaise = (int)round($amountRupees * 100);
        $payload = [
            'amount'   => $amountPaise,
            'currency' => 'INR',
            'receipt'  => substr($receipt, 0, 40),
            'notes'    => $notes,
        ];
        return $this->request('POST', '/orders', $payload);
    }

    /**
     * Refund a captured payment via Razorpay's /payments/{id}/refund API.
     * Omit $amountRupees for a full refund; pass it for a partial one.
     * $notes are shown in the Razorpay dashboard only (e.g. the refunds.id
     * row this came from) — never used for anything security-relevant.
     * Returns the decoded API response (has 'id' = the refund id) or throws,
     * same contract as createOrder().
     */
    public function refund(string $paymentId, ?float $amountRupees = null, array $notes = []): array
    {
        $payload = ['notes' => $notes];
        if ($amountRupees !== null) {
            $payload['amount'] = (int)round($amountRupees * 100);
        }
        return $this->request('POST', "/payments/$paymentId/refund", $payload);
    }

    /**
     * The payments made against one of OUR orders, straight from Razorpay (the source of truth). Used to complete
     * payments whose browser callback never arrived and whose webhook could not reach the site.
     * Returns a list of payment entities (id, order_id, amount in paise, currency, status: created|authorized|captured|refunded|failed).
     */
    public function orderPayments(string $orderId): array
    {
        if (!preg_match('/^order_[A-Za-z0-9]{6,40}$/', $orderId)) {
            throw new \RuntimeException('Invalid order id.');
        }
        $res = $this->request('GET', '/orders/' . $orderId . '/payments');
        return is_array($res['items'] ?? null) ? $res['items'] : [];
    }

    /**
     * Verify that a checkout success callback is genuine and not forged.
     * Razorpay's rule: HMAC-SHA256 of "order_id|payment_id" using the
     * account's key secret must equal the signature Razorpay sent back.
     */
    public function verifySignature(string $orderId, string $paymentId, string $signature): bool
    {
        if ($orderId === '' || $paymentId === '' || $signature === '') {
            return false;
        }
        $expected = hash_hmac('sha256', $orderId . '|' . $paymentId, $this->keySecret);
        return hash_equals($expected, $signature);
    }

    /**
     * Verify a Razorpay WEBHOOK request (server-to-server confirmation).
     * $rawBody is the exact, unparsed POST body; $signature is the value of
     * the X-Razorpay-Signature header; $webhookSecret is set separately in
     * the Razorpay dashboard (Settings -> Webhooks), NOT the API key secret.
     */
    public static function verifyWebhookSignature(string $rawBody, string $signature, string $webhookSecret): bool
    {
        if ($webhookSecret === '' || $signature === '') {
            return false;
        }
        $expected = hash_hmac('sha256', $rawBody, $webhookSecret);
        return hash_equals($expected, $signature);
    }

    /**
     * The real API, always — except on a local/testing machine (APP_ENV set as a real environment variable, which
     * production never does: it reads .env), where RAZORPAY_API_BASE can point at the automated tests' local mock.
     */
    private static function apiBase(): string
    {
        $mock = (string)getenv('RAZORPAY_API_BASE');
        if ($mock !== '' && in_array((string)getenv('APP_ENV'), ['local', 'testing'], true) && preg_match('#^http://127\.0\.0\.1:\d+(/|$)#', $mock)) {
            return rtrim($mock, '/');
        }
        return 'https://api.razorpay.com/v1';
    }

    /** Internal: call the Razorpay REST API with HTTP Basic Auth (key_id:key_secret). */
    private function request(string $method, string $path, array $body = []): array
    {
        $ch = curl_init(self::apiBase() . $path);
        $opts = [
            CURLOPT_CUSTOMREQUEST  => $method,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT        => 20,
            CURLOPT_HTTPHEADER     => ['Content-Type: application/json'],
            CURLOPT_USERPWD        => $this->keyId . ':' . $this->keySecret,
        ];
        if ($method !== 'GET') $opts[CURLOPT_POSTFIELDS] = json_encode($body);
        curl_setopt_array($ch, $opts);
        $raw = curl_exec($ch);
        $err = curl_error($ch);
        $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        if ($raw === false) {
            throw new \RuntimeException('Could not reach Razorpay: ' . $err);
        }
        $data = json_decode($raw, true) ?: [];
        if ($code >= 400) {
            $msg = $data['error']['description'] ?? ('Razorpay error (HTTP ' . $code . ')');
            throw new \RuntimeException($msg);
        }
        return $data;
    }
}
