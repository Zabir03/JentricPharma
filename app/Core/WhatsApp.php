<?php
namespace App\Core;

/**
 * WhatsApp click-to-chat link builder.
 *
 * Uses the free wa.me deep-link scheme — no paid WhatsApp Business API.
 * Clicking the resulting link opens WhatsApp (app or web) with the
 * recipient and a prefilled message. The pharmacy taps "send".
 *
 * Phone numbers must be in international format WITHOUT '+', spaces, or
 * symbols (e.g. 919876543210). We normalise common Indian formats and
 * fall back gracefully.
 */
class WhatsApp
{
    /**
     * Normalise a phone number to wa.me format (digits only, country code).
     * @param string $phone     raw phone as stored
     * @param string $defaultCc default country code if none present (India=91)
     * @return string|null digits-only number, or null if unusable
     */
    public static function normalizePhone(string $phone, string $defaultCc = '91'): ?string
    {
        // strip everything but digits and a leading +
        $hasPlus = str_starts_with(trim($phone), '+');
        $digits = preg_replace('/\D+/', '', $phone);
        if ($digits === '' || $digits === null) return null;

        if ($hasPlus) {
            // already international (the + is dropped for wa.me)
            return $digits;
        }
        // 10-digit local number -> prepend default country code
        if (strlen($digits) === 10) {
            return $defaultCc . $digits;
        }
        // 11 digits starting with 0 (e.g. 09876543210) -> drop 0, add cc
        if (strlen($digits) === 11 && str_starts_with($digits, '0')) {
            return $defaultCc . substr($digits, 1);
        }
        // 12 digits starting with country code (e.g. 919876543210) -> as-is
        if (strlen($digits) === 12 && str_starts_with($digits, $defaultCc)) {
            return $digits;
        }
        // anything else: return digits as-is (best effort)
        return $digits;
    }

    /**
     * Build a wa.me share URL.
     * @param string|null $phone   recipient (null => link lets user pick contact)
     * @param string      $message message text (will be URL-encoded)
     */
    public static function link(?string $phone, string $message, string $defaultCc = '91'): string
    {
        $text = rawurlencode($message);
        $num = $phone !== null ? self::normalizePhone($phone, $defaultCc) : null;
        if ($num) {
            return "https://wa.me/{$num}?text={$text}";
        }
        // no/invalid number: open WhatsApp with text, user chooses recipient
        return "https://wa.me/?text={$text}";
    }

    /**
     * Compose a friendly invoice message for a sale.
     * @param array  $sale       sale row (invoice_no, grand_total, etc.)
     * @param string $pharmacyName
     * @param string|null $invoiceUrl public link to the PDF (optional)
     */
    public static function invoiceMessage(array $sale, string $pharmacyName, ?string $invoiceUrl = null): string
    {
        $lines = [];
        $lines[] = "*{$pharmacyName}*";
        $lines[] = "Invoice: {$sale['invoice_no']}";
        if (!empty($sale['customer_name'])) {
            $lines[] = "Customer: {$sale['customer_name']}";
        }
        $lines[] = "Amount: Rs." . number_format((float)$sale['grand_total'], 2);
        $lines[] = "Date: " . date('d M Y', strtotime($sale['created_at'] ?? 'now'));
        $lines[] = "";
        $lines[] = "Thank you for your purchase. Get well soon!";
        if ($invoiceUrl) {
            $lines[] = "";
            $lines[] = "View/download your invoice:";
            $lines[] = $invoiceUrl;
        }
        return implode("\n", $lines);
    }
}
