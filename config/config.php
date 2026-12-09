<?php
/**
 * Central configuration.
 * Secrets (DB password, Razorpay keys, mail credentials) live in a
 * gitignored .env file — see .env.example for the full list of keys.
 * This project has no Composer/dotenv dependency (shared hosting, no
 * package manager), so a tiny loader is inlined below.
 *
 * It parses .env into a local array rather than calling putenv() —
 * several free/shared hosts (InfinityFree included) disable putenv() in
 * php.ini for security, which would otherwise make every value silently
 * fall back to '' with no error. A real server-set environment variable
 * (checked via getenv()) still wins over .env, same precedence as any
 * standard dotenv loader.
 */

$envValues = [];
$envFile = __DIR__ . '/../.env';
if (is_file($envFile)) {
    foreach (file($envFile, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) as $line) {
        $line = trim($line);
        if ($line === '' || $line[0] === '#' || !str_contains($line, '=')) continue;
        [$key, $value] = explode('=', $line, 2);
        $key = trim($key);
        $value = trim($value);
        $len = strlen($value);
        if ($len >= 2 && (($value[0] === '"' && $value[$len - 1] === '"') || ($value[0] === "'" && $value[$len - 1] === "'"))) {
            $value = substr($value, 1, -1);
        }
        $envValues[$key] = $value;
    }
}
$env = function (string $key, string $default = '') use ($envValues): string {
    $fromServer = getenv($key);
    if ($fromServer !== false) return $fromServer;
    return $envValues[$key] ?? $default;
};

return [
    // ---- Database ----
    'db' => [
        // 'mysql' for production, 'sqlite' only for local testing
        'driver'   => $env('DB_DRIVER', 'mysql'),
        'host'     => $env('DB_HOST'),
        'port'     => $env('DB_PORT', '3306'),
        'database' => $env('DB_NAME'),
        'username' => $env('DB_USER'),
        'password' => $env('DB_PASS'),
        'charset'  => 'utf8mb4',
        // sqlite file path (only used when driver = sqlite)
        'sqlite_path' => __DIR__ . '/../database/pharmacy.sqlite',
        // Reuse a PDO connection across requests handled by the same PHP-FPM
        // worker (PDO::ATTR_PERSISTENT) instead of opening a fresh TCP/auth
        // handshake every request — meaningfully cuts per-request latency
        // and MySQL connection-churn under high concurrency. Defaults OFF:
        // some shared hosts (e.g. InfinityFree) cap max_connections low
        // enough that persistent connections can exhaust the pool instead
        // of helping. Safe to turn on (DB_PERSISTENT=true) once you control
        // the DB server's max_connections, or better, sit a pooler such as
        // ProxySQL/RDS Proxy in front (see database/PERFORMANCE.md).
        'persistent' => filter_var($env('DB_PERSISTENT', 'false'), FILTER_VALIDATE_BOOLEAN),
        // Connection-establishment timeout in seconds — fails fast instead
        // of letting a stalled DB host hang a request indefinitely.
        'timeout' => (int)$env('DB_TIMEOUT', '5'),
    ],

    // ---- App ----
    'app' => [
        'name'     => 'JentricPharma',
        'base_url' => $env('APP_URL', 'http://localhost'),
        'env'      => $env('APP_ENV', 'production'),
        // Governs whether PHP errors are shown in the response (never wanted
        // in production — stack traces can leak file paths/queries). Set
        // APP_DEBUG=true in .env for local development only; unset/false is
        // the safe default and is enforced explicitly in public/index.php
        // rather than relying on the host's php.ini display_errors default.
        'debug'    => filter_var($env('APP_DEBUG', 'false'), FILTER_VALIDATE_BOOLEAN),
        // Signing key for unguessable public links (e.g. the customer-facing
        // invoice PDF link shared over WhatsApp — see /invoice/public).
        // Set APP_KEY in .env for a stable, dedicated secret; falls back to
        // a value derived from the DB credentials so this works out of the
        // box on existing deployments without requiring an immediate .env
        // change (still unguessable to anyone without DB_PASS).
        'key'      => $env('APP_KEY') !== '' ? $env('APP_KEY')
                        : hash('sha256', $env('DB_PASS') . '|' . $env('DB_NAME') . '|' . $env('DB_HOST')),
        // Encryption key for partner PAN / bank details (App\Core\Crypto). Set PII_KEY in .env before the
        // referral programme goes live and never change or lose it — encrypted values can't be read without it.
        'pii_key'  => $env('PII_KEY'),
        // Optional dedicated host for the referral partner portal, e.g. partner.jentricpharma.com (no scheme).
        // Empty = the portal lives at /partner on the main domain.
        'partner_host' => strtolower(trim($env('PARTNER_HOST'))),
        // Governs day-boundary calculations for trial/subscription reminder
        // emails (cron/reminders.php) and any date shown to users. Defaults
        // to the platform's actual market (India) rather than the server's
        // own default, which on shared hosting is often UTC.
        'timezone' => $env('APP_TIMEZONE', 'Asia/Kolkata'),
        // Days a soft-deleted pharmacy is kept (restorable) before a Super Admin
        // may permanently delete it (/admin/pharmacies?deleted=1). Minimum 1 —
        // there is deliberately no way to purge a pharmacy the moment it is deleted.
        'pharmacy_retention_days' => max(1, (int)$env('PHARMACY_RETENTION_DAYS', '30')),
    ],
    // ---- Platform support contact (shown to pharmacy owners) ----
    'support' => [
        // Your WhatsApp number in international format, digits only (e.g. 919876543210)
        'whatsapp' => $env('SUPPORT_WHATSAPP'),
        'email'    => $env('SUPPORT_EMAIL'),
        // Public social profile URLs shown in the marketing site footer
        // (views/marketing/_footer.php) — kept in this one place so no page
        // hardcodes a social URL directly. 'linkedin' stays null until a
        // real URL is available; the footer renders it disabled rather
        // than linking to a guessed address.
        'social' => [
            'instagram' => 'https://www.instagram.com/jentricpharma2026/',
            'facebook'  => 'https://www.facebook.com/profile.php?id=61594063391544',
            'youtube'   => 'https://www.youtube.com/channel/UCSEysL-y8uJooFxew3FBckQ',
            'linkedin'  => null,
        ],
    ],
    // ---- Razorpay (automatic subscription payments) ----
    // Pricing itself is NOT configured here — it lives entirely in the
    // subscription_plans table (Demo/Small/Medium/Professional, managed at
    // /admin/plans), one price_monthly/price_yearly per tier. There used to
    // be a flat monthly/yearly rate here from before the capacity-tier
    // system existed; it's retired — checkout now requires a real tier with
    // a price set for the chosen billing cycle, and is blocked with a clear
    // message otherwise rather than silently falling back to a stale rate.
    'razorpay' => [
        'key_id'         => $env('RAZORPAY_KEY_ID'),
        'key_secret'     => $env('RAZORPAY_KEY_SECRET'),
        'webhook_secret' => $env('RAZORPAY_WEBHOOK_SECRET'),
    ],
    'mail' => [
        // 'smtp' in every real deployment. MAIL_DRIVER=log is for local development and tests only (in production the
        // factory refuses it, so codes are never written to a log file there).
        'driver'     => $env('MAIL_DRIVER', 'smtp'),
        'host'       => $env('MAIL_HOST', 'smtp.gmail.com'),
        'port'       => $env('MAIL_PORT', '587'),
        'username'   => $env('MAIL_USERNAME'),
        'password'   => $env('MAIL_PASSWORD'),
        'encryption' => $env('MAIL_ENCRYPTION', 'tls'),
        'from_email' => $env('MAIL_FROM_EMAIL'),
        'from_name'  => $env('MAIL_FROM_NAME', 'JentricPharma'),
    ],
    // ---- Security ----
    'security' => [
        'session_name'    => 'PHARMA_SESS',
        'session_lifetime'=> 60 * 60 * 2,   // 2 hours
        'password_algo'   => PASSWORD_BCRYPT,
        'password_cost'   => 12,
    ],
];
