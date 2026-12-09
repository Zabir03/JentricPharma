<?php
namespace App\Core;

use RuntimeException;

/**
 * Authenticated encryption for personal data at rest (partner PAN, bank
 * account numbers) and HMAC signing for public tokens (ID-card QR links,
 * the referral cookie).
 *
 * Key: PII_KEY from .env (recommended: 64 random hex characters), falling
 * back to the app key. Set PII_KEY before go-live and keep it in a password
 * manager: if it is lost or changed, encrypted values cannot be read back
 * (the masked last-4 digits stay readable). Never log the key.
 *
 * Format "s1:" + base64(nonce|ciphertext) using libsodium secretbox
 * (XSalsa20-Poly1305), or "g1:" + base64(iv|tag|ciphertext) using AES-256-GCM
 * via OpenSSL where sodium is unavailable. Both are verified on decrypt;
 * tampered values return null rather than garbage.
 */
final class Crypto
{
    private static ?string $key = null;

    public static function setKey(string $raw): void
    {
        if ($raw === '') throw new RuntimeException('Encryption key is empty.');
        self::$key = hash('sha256', 'jentric-pii-v1|' . $raw, true);
    }

    private static function key(): string
    {
        if (self::$key === null) throw new RuntimeException('Encryption key not configured.');
        return self::$key;
    }

    public static function encrypt(string $plain): string
    {
        $k = self::key();
        if (function_exists('sodium_crypto_secretbox')) {
            $nonce = random_bytes(SODIUM_CRYPTO_SECRETBOX_NONCEBYTES);
            return 's1:' . base64_encode($nonce . sodium_crypto_secretbox($plain, $nonce, $k));
        }
        $iv = random_bytes(12); $tag = '';
        $ct = openssl_encrypt($plain, 'aes-256-gcm', $k, OPENSSL_RAW_DATA, $iv, $tag);
        if ($ct === false) throw new RuntimeException('Encryption failed.');
        return 'g1:' . base64_encode($iv . $tag . $ct);
    }

    public static function decrypt(?string $enc): ?string
    {
        if ($enc === null || strlen($enc) < 4) return null;
        $k = self::key();
        $raw = base64_decode(substr($enc, 3), true);
        if ($raw === false) return null;
        if (str_starts_with($enc, 's1:') && function_exists('sodium_crypto_secretbox_open')) {
            $nl = SODIUM_CRYPTO_SECRETBOX_NONCEBYTES;
            if (strlen($raw) <= $nl) return null;
            $pt = sodium_crypto_secretbox_open(substr($raw, $nl), substr($raw, 0, $nl), $k);
            return $pt === false ? null : $pt;
        }
        if (str_starts_with($enc, 'g1:')) {
            if (strlen($raw) <= 28) return null;
            $pt = openssl_decrypt(substr($raw, 28), 'aes-256-gcm', $k, OPENSSL_RAW_DATA, substr($raw, 0, 12), substr($raw, 12, 16));
            return $pt === false ? null : $pt;
        }
        return null;
    }

    /** Short URL-safe HMAC of $data (truncated to $len hex chars) for public signatures. */
    public static function sign(string $data, int $len = 24): string
    {
        return substr(hash_hmac('sha256', $data, self::key()), 0, $len);
    }

    public static function verify(string $data, ?string $sig, int $len = 24): bool
    {
        return is_string($sig) && strlen($sig) === $len && hash_equals(self::sign($data, $len), $sig);
    }

    /** Mask all but the last $keep characters. */
    public static function mask(?string $s, int $keep = 4): string
    {
        $s = (string)$s;
        if ($s === '') return '';
        return str_repeat('•', max(0, min(8, strlen($s) - $keep))) . substr($s, -$keep);
    }
}
