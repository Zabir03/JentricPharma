<?php
namespace App\Core;

use RuntimeException;

/**
 * Shared field-format validators. Each method trims the input and returns
 * either a cleaned value (or null, for fields that stay optional when
 * blank) or throws a RuntimeException with a user-facing message — the
 * same throw-and-let-the-route-catch-it pattern Customer::normalizeGst()
 * already used before this class existed, so callers don't change how
 * they handle errors.
 *
 * Backend-authoritative: these are the checks that actually decide whether
 * data is stored. Frontend `type=`/`pattern`/`maxlength` hints exist only
 * for immediate feedback and must never be trusted on their own.
 */
class Validation
{
    /** Optional field: blank -> null. Otherwise must be a real email address. */
    public static function email(?string $v): ?string
    {
        $v = trim((string)$v);
        if ($v === '') return null;
        if (!filter_var($v, FILTER_VALIDATE_EMAIL)) {
            throw new RuntimeException('Please enter a valid email address.');
        }
        return $v;
    }

    /**
     * Optional field: blank -> null. Otherwise must resolve to a 10-digit
     * Indian mobile number (bare 10-digit, 0-prefixed 11-digit, or
     * 91-prefixed 12-digit / +91-prefixed — the same shapes
     * Customer::normalizePhone() and WhatsApp::normalizePhone() already
     * recognise) starting with 6-9. Returns the normalized 10-digit form.
     */
    public static function phone(?string $v): ?string
    {
        $v = trim((string)$v);
        if ($v === '') return null;
        $digits = preg_replace('/\D+/', '', $v);
        $digits = $digits ?? '';

        if (strlen($digits) === 11 && str_starts_with($digits, '0')) {
            $digits = substr($digits, 1);
        } elseif (strlen($digits) === 12 && str_starts_with($digits, '91')) {
            $digits = substr($digits, 2);
        }

        if (!preg_match('/^[6-9]\d{9}$/', $digits)) {
            throw new RuntimeException('Please enter a valid phone number.');
        }
        return $digits;
    }

    /**
     * Optional pharmacy registration number (a buyer's, on a distributor invoice): blank -> null, else 3-60 characters of
     * letters, digits, spaces and - / . ( ). Registration formats differ by state, so the shape is not policed — only
     * what could be markup or nonsense is refused.
     */
    public static function registrationNo(?string $v): ?string
    {
        $v = trim(preg_replace('/\s+/', ' ', (string)$v));
        if ($v === '') return null;
        if (!preg_match('/^[A-Za-z0-9][A-Za-z0-9 \-\/\.\(\)]{2,59}$/', $v)) {
            throw new RuntimeException('Registration number may only contain letters, digits, spaces and - / . ( ) — 3 to 60 characters.');
        }
        return $v;
    }

    /** Optional field: blank -> null. Otherwise must be a 15-char GSTIN. */
    public static function gstin(?string $v): ?string
    {
        $v = strtoupper(trim((string)$v));
        if ($v === '') return null;
        if (!preg_match('/^[0-9A-Z]{15}$/', $v)) {
            throw new RuntimeException('Please enter a valid GSTIN.');
        }
        return $v;
    }

    /**
     * Mandatory field (pharmacy signup / admin pharmacy management). There
     * is no single standardized format for an Indian pharmacy drug/business
     * registration number — it varies by state licensing authority — so
     * this is a sanity check (length + safe charset), not a fabricated
     * business-format pattern.
     */
    public static function registrationNumber(?string $v): string
    {
        $v = trim((string)$v);
        if ($v === '') {
            throw new RuntimeException('Registration Number is required.');
        }
        if (strlen($v) < 3 || strlen($v) > 100 || !preg_match('/^[A-Za-z0-9 .\/,-]+$/', $v)) {
            throw new RuntimeException('Please enter a valid registration number.');
        }
        return $v;
    }
}
