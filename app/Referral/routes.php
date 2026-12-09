<?php
/**
 * Referral programme request dispatch — included by public/index.php BEFORE its main router, in its scope
 * ($db, $config, $auth, $ac, $path, $method). Returns true when this file handled the request.
 *
 *   /partner/*            partner portal (separate login: App\Referral\PartnerAuth)
 *   /r/{token}            a District Admin's customer referral link
 *   /verify-partner/{id}  public ID-card verification
 *   /admin/referrals/*    Platform Owner (super_admin) screens
 *
 * PARTNER_HOST (optional): on that host only the portal routes exist ("/" is the portal) and everything else goes
 * back to the main site; on the main host, /partner/* is sent to PARTNER_HOST so the two sessions never mix.
 */

$__ph = (string)($config['app']['partner_host'] ?? '');
$__host = strtolower(preg_replace('/:\d+$/', '', (string)($_SERVER['HTTP_HOST'] ?? '')));
$__portalPath = (bool)preg_match('#^/(partner(/|$)|verify-partner/)#', $path);
if ($__ph !== '') {
    $__main = rtrim((string)($config['app']['base_url'] ?? ''), '/');
    if ($__host === $__ph) {
        if ($path === '/') $path = '/partner';
        elseif (!$__portalPath) redirect($__main . ($_SERVER['REQUEST_URI'] ?? '/'));
        $__portalPath = true;
    } elseif (preg_match('#^/partner(/|$)#', $path)) {
        redirect((parse_url($__main, PHP_URL_SCHEME) ?: 'https') . '://' . $__ph . ($_SERVER['REQUEST_URI'] ?? '/partner'));
    }
}

if (!$__portalPath && !preg_match('#^/(r/|admin/referrals(/|$))#', $path)) return false;

$R = referral();
if (str_starts_with($path, '/admin/referrals')) {
    require __DIR__ . '/http_admin.php';
} else {
    require __DIR__ . '/http_partner.php';
}
return true;
