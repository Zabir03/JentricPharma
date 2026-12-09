<?php
namespace App\Core;

/**
 * Security primitives used across the app.
 * Centralising these means one place to audit/harden.
 */
class Security
{
    /** Hash a plaintext password. */
    public static function hashPassword(string $plain, array $sec): string
    {
        return password_hash($plain, $sec['password_algo'], ['cost' => $sec['password_cost']]);
    }

    /** Verify a password against a stored hash. */
    public static function verifyPassword(string $plain, string $hash): bool
    {
        return password_verify($plain, $hash);
    }

    /** Generate (or reuse) a CSRF token for this session. */
    public static function csrfToken(): string
    {
        if (empty($_SESSION['_csrf'])) {
            $_SESSION['_csrf'] = bin2hex(random_bytes(32));
        }
        return $_SESSION['_csrf'];
    }

    /** Validate a submitted CSRF token (constant-time compare). */
    public static function checkCsrf(?string $token): bool
    {
        return is_string($token)
            && !empty($_SESSION['_csrf'])
            && hash_equals($_SESSION['_csrf'], $token);
    }

    /** Escape output for safe HTML rendering (XSS protection). */
    public static function e(?string $val): string
    {
        return htmlspecialchars($val ?? '', ENT_QUOTES | ENT_HTML5, 'UTF-8');
    }

    /**
     * Sign arbitrary data (e.g. "pharmacyId:saleId") into a short, opaque,
     * unguessable token — used for public links that must work without a
     * login session (the customer-facing invoice PDF link shared over
     * WhatsApp is the only current use).
     */
    public static function sign(string $data, string $key): string
    {
        return substr(hash_hmac('sha256', $data, $key), 0, 32);
    }

    /** Verify a token produced by sign() (constant-time compare). */
    public static function verifySignature(string $data, ?string $token, string $key): bool
    {
        return is_string($token) && $token !== '' && hash_equals(self::sign($data, $key), $token);
    }
}
