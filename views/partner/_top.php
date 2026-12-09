<?php
use App\Core\Security;
use App\Referral\Partners;
/** @var ?array $me  the signed-in partner (null on public pages) */
$me = $me ?? null;
$P = isset($R) ? $R->partners() : null;
$active = $active ?? '';
$navItems = [];
if ($me && $P) {
    $navItems[] = ['/partner/dashboard', 'bi-grid-1x2', 'Dashboard', 'dashboard'];
    if ($me['tier'] === 'district') {
        $navItems[] = ['/partner/links', 'bi-link-45deg', 'My referral link', 'links'];
        $navItems[] = ['/partner/customers', 'bi-shop', 'My customers', 'customers'];
    } elseif ($me['tier'] === 'state' || $P->can($me, 'invite_state')) {
        $navItems[] = ['/partner/links', 'bi-envelope-plus', 'Invitation links', 'links'];
    }
    if ($me['tier'] !== 'district' && $P->can($me, 'view_network')) $navItems[] = ['/partner/network', 'bi-diagram-3', 'My network', 'network'];
    if ($P->can($me, 'earnings')) $navItems[] = ['/partner/earnings', 'bi-wallet2', 'Earnings', 'earnings'];
    if ($P->can($me, 'payouts')) {
        $navItems[] = ['/partner/payouts', 'bi-cash-coin', 'Payouts', 'payouts'];
        $navItems[] = ['/partner/bank', 'bi-bank', 'Bank details', 'bank'];
    }
    $navItems[] = ['/partner/kyc', 'bi-person-vcard', 'KYC documents', 'kyc'];
    $navItems[] = ['/partner/profile', 'bi-person-gear', 'Profile & password', 'profile'];
}
?>
<!doctype html>
<html lang="en" data-bs-theme="light" data-panel="partner">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
<meta name="robots" content="noindex, nofollow">
<meta name="theme-color" content="#0f766e">
<script>
(function () { try {
  var saved = localStorage.getItem('pharma-theme-partner');
  var t = saved || ((window.matchMedia && window.matchMedia('(prefers-color-scheme: dark)').matches) ? 'dark' : 'light');
  document.documentElement.setAttribute('data-bs-theme', t);
} catch (e) {} })();
</script>
<title><?= Security::e(($title ?? 'Partner portal') . ' — JentricPharma Partners') ?></title>
<link rel="icon" href="/favicon.ico" sizes="any">
<link rel="preconnect" href="https://cdn.jsdelivr.net" crossorigin>
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
<link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
<link href="<?= asset('/css/app.css') ?>" rel="stylesheet">
</head>
<?php if ($me): ?>
<body class="partner-portal">
<nav class="navbar app-topbar sticky-top">
  <div class="container-fluid">
    <button class="btn btn-link d-lg-none p-0 me-2 sidebar-toggle" type="button" aria-label="Menu"><i class="bi bi-list fs-3"></i></button>
    <a class="navbar-brand d-flex align-items-center gap-2" href="/partner/dashboard">
      <span class="brand-mark"><i class="bi bi-capsule-pill"></i></span>
      <span class="fw-semibold">JentricPharma <span class="text-secondary fw-normal d-none d-md-inline">Partners</span></span>
    </a>
    <div class="ms-auto d-flex align-items-center gap-2">
      <button class="btn btn-sm theme-toggle" type="button" aria-label="Toggle theme"><i class="bi bi-moon-stars"></i></button>
      <div class="dropdown">
        <button class="btn btn-sm dropdown-toggle user-chip" data-bs-toggle="dropdown"><i class="bi bi-person-circle"></i><span class="d-none d-sm-inline ms-1"><?= Security::e($me['full_name']) ?></span></button>
        <ul class="dropdown-menu dropdown-menu-end">
          <li><span class="dropdown-item-text small text-secondary"><?= Security::e(Partners::TIERS[$me['tier']]) ?><br><code><?= Security::e($me['admin_code']) ?></code></span></li>
          <li><hr class="dropdown-divider"></li>
          <li><a class="dropdown-item" href="/partner/profile"><i class="bi bi-person-gear me-2"></i>Profile &amp; password</a></li>
          <li><form method="post" action="/partner/logout"><input type="hidden" name="_csrf" value="<?= Security::e($csrf) ?>">
            <button type="submit" class="dropdown-item"><i class="bi bi-box-arrow-right me-2"></i>Sign out</button></form></li>
        </ul>
      </div>
    </div>
  </div>
</nav>
<div class="app-shell">
  <aside class="app-sidebar">
    <nav class="nav flex-column">
      <?php foreach ($navItems as [$href, $icon, $text, $key]): ?>
        <a class="nav-link<?= $active === $key ? ' active' : '' ?>" href="<?= $href ?>"<?= $active === $key ? ' aria-current="page"' : '' ?>><span class="nav-link-label"><i class="bi <?= $icon ?> me-2"></i><?= Security::e($text) ?></span></a>
      <?php endforeach; ?>
    </nav>
  </aside>
  <main class="app-main">
<?php else: ?>
<body class="auth-body partner-portal">
<?php endif; ?>
<?php if ($me && !empty($flash)): ?>
  <div class="alert alert-<?= $flash['type'] === 'error' ? 'danger' : 'success' ?> py-2 small" role="status"><?= Security::e($flash['msg']) ?></div>
<?php endif; ?>
