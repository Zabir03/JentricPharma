<?php
namespace App\Referral;

use App\Core\Security;

/** Small request helpers shared by the referral route files (no state beyond the PHP session). */
final class Web
{
    public static function flash(string $type, string $msg): void { $_SESSION['ref_flash'] = ['type' => $type, 'msg' => $msg]; }

    public static function takeFlash(): ?array
    {
        $f = $_SESSION['ref_flash'] ?? null;
        unset($_SESSION['ref_flash']);
        return $f;
    }

    public static function csrfOk(): bool { return Security::checkCsrf($_POST['_csrf'] ?? null); }

    /** A single-use form token: a double-click or a resubmitted page can't apply the same money action twice. */
    public static function onceToken(): string
    {
        $t = bin2hex(random_bytes(12));
        $_SESSION['ref_once'][$t] = time();
        if (count($_SESSION['ref_once']) > 50) $_SESSION['ref_once'] = array_slice($_SESSION['ref_once'], -50, null, true);
        return $t;
    }

    public static function consumeOnce(?string $t): bool
    {
        if (!is_string($t) || !isset($_SESSION['ref_once'][$t])) return false;
        unset($_SESSION['ref_once'][$t]);
        return true;
    }

    public static function https(array $config): bool
    {
        return (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
            || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https')
            || str_starts_with((string)($config['app']['base_url'] ?? ''), 'https://');
    }

    /** Main-site base URL (customer links /r/… live here). */
    public static function baseUrl(array $config): string { return rtrim((string)($config['app']['base_url'] ?? ''), '/'); }

    /** Where the partner portal lives: the dedicated host when PARTNER_HOST is set, else the main site. */
    public static function portalBase(array $config): string
    {
        $host = (string)($config['app']['partner_host'] ?? '');
        if ($host === '') return self::baseUrl($config);
        $scheme = parse_url(self::baseUrl($config), PHP_URL_SCHEME) ?: 'https';
        return $scheme . '://' . $host;
    }

    public static function partnerActor(array $p): array
    {
        return ['type' => 'partner', 'id' => (int)$p['id'], 'label' => $p['full_name'] . ' (' . ($p['admin_code'] ?: $p['application_ref']) . ')'];
    }

    public static function userActor(): array
    {
        return ['type' => 'user', 'id' => (int)($_SESSION['user_id'] ?? 0), 'label' => (string)($_SESSION['user_name'] ?? 'Super Admin'), 'role' => 'super_admin'];
    }

    public static function ip(): string { return (string)($_SERVER['REMOTE_ADDR'] ?? ''); }

    public static function intParam(array $src, string $k): int { return isset($src[$k]) && ctype_digit((string)$src[$k]) ? (int)$src[$k] : 0; }

    /** Stream a stored KYC file inline with safe headers (caller has already authorised and audited). */
    public static function sendKycFile(?string $stored, ?string $mime): bool
    {
        if (!$stored) return false;
        $path = Partners::KYC_DIR . '/' . basename($stored);
        if (!is_file($path)) return false;
        $mime = in_array($mime, ['image/jpeg', 'image/png', 'application/pdf'], true) ? $mime : 'application/octet-stream';
        header('Content-Type: ' . $mime);
        header('Content-Disposition: inline; filename="document.' . pathinfo($path, PATHINFO_EXTENSION) . '"');
        header('Content-Length: ' . filesize($path));
        header('X-Content-Type-Options: nosniff');
        header('Cache-Control: private, no-store');
        header("Content-Security-Policy: default-src 'none'; img-src 'self'; style-src 'unsafe-inline'; sandbox");
        readfile($path);
        return true;
    }

    public static function pdf(string $bytes, string $filename): void
    {
        header('Content-Type: application/pdf');
        header('Content-Disposition: inline; filename="' . preg_replace('/[^A-Za-z0-9_.-]/', '_', $filename) . '"');
        header('Content-Length: ' . strlen($bytes));
        header('Cache-Control: private, no-store');
        header('X-Content-Type-Options: nosniff');
        echo $bytes;
    }

    public static function statusBadge(string $s): string
    {
        $map = ['approved' => 'success', 'active' => 'success', 'verified' => 'success', 'paid' => 'success', 'pending' => 'warning text-dark',
            'requested' => 'warning text-dark', 'submitted' => 'warning text-dark', 'under_review' => 'info text-dark', 'reverify' => 'warning text-dark',
            'suspended' => 'danger', 'rejected' => 'danger', 'failed' => 'danger', 'deactivated' => 'secondary', 'cancelled' => 'secondary',
            'replaced' => 'secondary', 'expired' => 'secondary', 'open' => 'danger', 'resolved' => 'success', 'dismissed' => 'secondary', 'void' => 'secondary'];
        return '<span class="badge bg-' . ($map[$s] ?? 'secondary') . '">' . Security::e(ucfirst(str_replace('_', ' ', $s))) . '</span>';
    }
}
