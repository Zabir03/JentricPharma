<?php
use App\Core\Security;
/** @var \App\Core\Auth $auth */
$current = $auth ?? null;
// The Admin Panel (super_admin) and the Customer Panel (pharmacy owner/
// staff) must never share a dark/light preference — this attribute is the
// single source of truth both the inline theme script below and app.js
// key off of to keep the two fully independent, even for the same person
// switching between an admin session and a pharmacy session in one browser.
$panelScope = (!empty($current) && $current->check() && $current->hasRole('super_admin')) ? 'admin' : 'customer';
// POS-area access, computed once here (not just inside the sidebar block
// further down) so the topbar offline/pending-sync indicator can use it
// too — same rule the sidebar's own $can('pos') check applies.
$hasPosAccess = false;
if (!empty($current) && $current->check() && $panelScope === 'customer') {
    if ($current->hasRole('pharmacy_owner')) {
        $hasPosAccess = true;
    } else {
        $uPerms = [];
        $uRow = $current->user();
        if (!empty($uRow['permissions'])) {
            $dec = json_decode($uRow['permissions'], true);
            if (is_array($dec)) $uPerms = $dec;
        }
        $hasPosAccess = in_array('pos', $uPerms, true);
    }
}
?>
<!doctype html>
<html lang="en" data-bs-theme="light" data-panel="<?= $panelScope ?>">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
<meta name="theme-color" content="#0f766e">
<?php if ($panelScope === 'customer'): ?><link rel="manifest" href="/manifest.json"><?php endif; ?>
<script>
// Applies the saved theme BEFORE the stylesheets below paint anything, so
// there's no flash of the wrong theme. Scoped to this panel (see
// data-panel above) — reads/writes a different key than the other panel.
(function () {
  try {
    var scope = document.documentElement.getAttribute('data-panel') || 'customer';
    var saved = localStorage.getItem('pharma-theme-' + scope);
    var theme = saved || ((window.matchMedia && window.matchMedia('(prefers-color-scheme: dark)').matches) ? 'dark' : 'light');
    document.documentElement.setAttribute('data-bs-theme', theme);
  } catch (e) {}
})();
</script>
<title><?= Security::e($title ?? 'JentricPharma') ?></title>
<link rel="preconnect" href="https://cdn.jsdelivr.net" crossorigin>
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
<link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
<link href="<?= asset('/css/app.css') ?>" rel="stylesheet">
</head>
<body<?= $hasPosAccess ? ' data-pharmacy-id="' . (int)($current->pharmacyId() ?? 0) . '"' : '' ?>>
<?php if (!empty($current) && $current->check()): ?>
<nav class="navbar navbar-expand-lg app-topbar sticky-top">
  <div class="container-fluid">
    <button class="btn btn-link d-lg-none p-0 me-2 sidebar-toggle" type="button" aria-label="Menu">
      <i class="bi bi-list fs-3"></i>
    </button>
    <a class="navbar-brand d-flex align-items-center gap-2" href="/dashboard">
      <span class="brand-mark"><i class="bi bi-capsule-pill"></i></span>
      <span class="fw-semibold">JentricPharma</span>
    </a>
    <div class="ms-auto d-flex align-items-center gap-3">
      <?php if ($hasPosAccess): ?>
        <!-- Stage 8: offline/online status + offline-billing sync queue. The
             dot/label are pure display (see public/js/offline-pos.js); the
             badge shows real pending-sale counts from IndexedDB, never a
             guess, and only appears when there's actually something queued. -->
        <span class="d-none d-sm-flex align-items-center gap-1 small text-secondary" title="Connection status">
          <span id="connDot" class="conn-dot conn-online"></span>
          <span id="connLabel">Online</span>
        </span>
        <button id="syncNowBtn" type="button" class="btn btn-sm btn-outline-warning d-none" title="Sync queued offline sales now">
          <i class="bi bi-arrow-repeat me-1"></i><span id="pendingSyncCount">0 Pending Sync</span>
        </button>
      <?php endif; ?>
      <button class="btn btn-sm theme-toggle" type="button" aria-label="Toggle theme">
        <i class="bi bi-moon-stars"></i>
      </button>
      <?php
        // Build notifications for the current user (derived from existing
        // data — includes a full active-catalog low-stock scan, which is
        // too expensive to re-run on literally every page load). Cached in
        // session for a few minutes per pharmacy; a stock/expiry change
        // shows up within that window rather than instantly, which is fine
        // for a notification bell.
        $notif = ['count' => 0, 'items' => []];
        $notifCacheKey = 'notif_cache_' . ($current->pharmacyId() ?? 'admin');
        $notifCache = $_SESSION[$notifCacheKey] ?? null;
        if ($notifCache && $notifCache['expires'] > time()) {
            $notif = $notifCache['data'];
        } elseif (isset($GLOBALS['db'])) {
            try {
                $notif = (new \App\Core\Notifications($GLOBALS['db']))
                    ->for($current->roleSlug() ?? '', $current->pharmacyId());
                $_SESSION[$notifCacheKey] = ['data' => $notif, 'expires' => time() + 180];
            } catch (\Throwable $e) { /* never break the header over notifications */ }
        }
      ?>
      <div class="dropdown">
        <button class="btn btn-sm position-relative notif-btn" data-bs-toggle="dropdown" aria-label="Notifications">
          <i class="bi bi-bell fs-5"></i>
          <?php if ($notif['count'] > 0): ?>
            <span class="position-absolute top-0 start-100 translate-middle badge rounded-pill bg-danger notif-badge">
              <?= $notif['count'] > 99 ? '99+' : (int)$notif['count'] ?>
            </span>
          <?php endif; ?>
        </button>
        <ul class="dropdown-menu dropdown-menu-end notif-menu">
          <li><span class="dropdown-item-text small text-secondary fw-semibold">Notifications</span></li>
          <li><hr class="dropdown-divider my-1"></li>
          <?php if (empty($notif['items'])): ?>
            <li><span class="dropdown-item-text small text-secondary py-2">You're all caught up.</span></li>
          <?php else: foreach ($notif['items'] as $it): ?>
            <li>
              <a class="dropdown-item d-flex align-items-start gap-2 py-2" href="<?= Security::e($it['url']) ?>">
                <i class="bi <?= Security::e($it['icon']) ?> mt-1"></i>
                <span class="small"><?= Security::e($it['text']) ?></span>
              </a>
            </li>
          <?php endforeach; endif; ?>
        </ul>
      </div>
      <div class="dropdown">
        <button class="btn btn-sm dropdown-toggle user-chip" data-bs-toggle="dropdown">
          <i class="bi bi-person-circle me-1"></i>
          <?= Security::e($_SESSION['user_name'] ?? 'User') ?>
        </button>
        <ul class="dropdown-menu dropdown-menu-end">
          <li><span class="dropdown-item-text small text-secondary">
            <?= Security::e(ucwords(str_replace('_',' ', $current->roleSlug() ?? ''))) ?>
          </span></li>
          <li><hr class="dropdown-divider"></li>
          <?php if ($current->hasRole('pharmacy_owner')): ?>
            <li><a class="dropdown-item" href="/pharmacy/profile"><i class="bi bi-shop me-2"></i>Pharmacy Profile</a></li>
            <li><a class="dropdown-item" href="/pharmacy/certificate"><i class="bi bi-file-earmark-medical me-2"></i>Registration Certificate</a></li>
            <li><hr class="dropdown-divider"></li>
          <?php endif; ?>
          <li><a class="dropdown-item" href="/account"><i class="bi bi-person-gear me-2"></i>My account</a></li>
          <li>
            <form method="post" action="/logout">
              <input type="hidden" name="_csrf" value="<?= Security::e(Security::csrfToken()) ?>">
              <button type="submit" class="dropdown-item"><i class="bi bi-box-arrow-right me-2"></i>Sign out</button>
            </form>
          </li>
        </ul>
      </div>
    </div>
  </div>
</nav>
<?php
  // Keyboard shortcuts: ONE query for the whole page, scoped to this
  // session's dashboard (customer/admin + anything scoped 'both'). Feeds
  // BOTH the visible on-screen hint next to each customer sidebar item
  // AND the client-side chord listener in app.js (window.__dashboardShortcuts)
  // — same rows, same request, no second query for the badges. Centralized
  // by construction: there is nowhere else a shortcut key or its description
  // is defined, so what's displayed and what actually works can never drift
  // apart, and an admin edit at /admin/shortcuts is reflected everywhere
  // the very next page load with no code change.
  $shortcutMap = [];        // shortcut_key => href, for app.js
  $shortcutByTabKey = [];   // tab_key => description, for the visible hint (never the raw key)
  if (isset($GLOBALS['db'])) {
      try {
          $scDashScope = $current->hasRole('super_admin') ? 'admin' : 'customer';
          $scStmt = $GLOBALS['db']->prepare(
              "SELECT tab_key, shortcut_key, href, description FROM dashboard_shortcuts
                WHERE is_active = 1 AND scope IN (:scope, 'both')"
          );
          $scStmt->execute(['scope' => $scDashScope]);
          foreach ($scStmt->fetchAll() as $sc) {
              $shortcutMap[$sc['shortcut_key']] = $sc['href'];
              $shortcutByTabKey[$sc['tab_key']] = $sc['description'] ?? '';
          }
      } catch (\Throwable $e) { /* never break the page over shortcuts */ }
  }
  echo '<script>window.__dashboardShortcuts = ' . json_encode($shortcutMap, JSON_HEX_TAG | JSON_HEX_APOS) . ';</script>';
?>
<div class="app-shell">
  <aside class="app-sidebar">
    <nav class="nav flex-column">
      <a class="nav-link" href="/dashboard"><span class="nav-link-label"><i class="bi bi-grid-1x2 me-2"></i>Dashboard</span></a>
      <?php if ($current->hasRole('super_admin')): ?>
        <a class="nav-link" href="/admin/pharmacies"><span class="nav-link-label"><i class="bi bi-shop me-2"></i>Pharmacies</span></a>
        <a class="nav-link" href="/admin/pharmacies"><span class="nav-link-label"><i class="bi bi-receipt me-2"></i>Subscriptions</span></a>
        <a class="nav-link" href="/admin/payments"><span class="nav-link-label"><i class="bi bi-credit-card me-2"></i>Payments</span></a>
        <a class="nav-link" href="/admin/refunds"><span class="nav-link-label"><i class="bi bi-arrow-counterclockwise me-2"></i>Refund Requests</span></a>
        <a class="nav-link" href="/admin/referrals"><span class="nav-link-label"><i class="bi bi-diagram-3 me-2"></i>Referrals</span></a>
        <a class="nav-link" href="/admin/audit-logs"><span class="nav-link-label"><i class="bi bi-journal-text me-2"></i>Audit Log</span></a>
        <a class="nav-link" href="/admin/plans"><span class="nav-link-label"><i class="bi bi-layers me-2"></i>Plans &amp; Features</span></a>
        <a class="nav-link" href="/admin/tab-keywords"><span class="nav-link-label"><i class="bi bi-tags me-2"></i>Tab Keywords</span></a>
        <a class="nav-link" href="/admin/shortcuts"><span class="nav-link-label"><i class="bi bi-keyboard me-2"></i>Keyboard Shortcuts</span></a>
        <a class="nav-link" href="/admin/medicine-master"><span class="nav-link-label"><i class="bi bi-capsule me-2"></i>Medicine Database</span></a>
        <a class="nav-link" href="/admin/settings/notifications"><span class="nav-link-label"><i class="bi bi-bell-fill me-2"></i>Notification Settings</span></a>
        <a class="nav-link" href="/admin/settings/gst"><span class="nav-link-label"><i class="bi bi-receipt-cutoff me-2"></i>Platform GST Settings</span></a>
        <a class="nav-link" href="/admin/settings/razorpay"><span class="nav-link-label"><i class="bi bi-key me-2"></i>Razorpay Configuration</span></a>
        <a class="nav-link" href="/support"><span class="nav-link-label"><i class="bi bi-headset me-2"></i>Support</span></a>
      <?php else:
        $isOwner = $current->hasRole('pharmacy_owner');
        $u = $current->user();
        $myPerms = [];
        if (!$isOwner && !empty($u['permissions'])) {
            $dec = json_decode($u['permissions'], true);
            if (is_array($dec)) $myPerms = $dec;
        }
        $can = fn($area) => $isOwner || in_array($area, $myPerms, true);

        // Custom Barcode Generator is subscription-gated (Medium/Professional
        // only) via the same features/plan_features catalog PlanLimits::hasFeature()
        // already enforces on the route itself — this only controls whether the
        // link is shown; a hidden pharmacy still cannot reach the route directly.
        // Defaults to visible on any lookup failure, same fail-open posture as
        // hasFeature() itself, and never breaks the sidebar over this check.
        $hasBarcodeGenerator = true;
        if (isset($GLOBALS['db'])) {
            try {
                $navPid = $current->pharmacyId();
                if ($navPid) {
                    $hasBarcodeGenerator = (new \App\Core\PlanLimits($GLOBALS['db']))->hasFeature($navPid, 'barcode.custom_generator');
                }
            } catch (\Throwable $e) { /* never break the sidebar over feature gating */ }
        }

        // Admin-managed short keyword badge per tab (e.g. "Medicines — Inventory").
        // One small query for the whole sidebar; a missing/inactive row just
        // means that tab renders with no badge — never breaks the sidebar.
        $tabKeywords = [];
        if (isset($GLOBALS['db'])) {
            try {
                $kwStmt = $GLOBALS['db']->query(
                    'SELECT tab_key, label FROM dashboard_tab_keywords WHERE is_active = 1'
                );
                foreach ($kwStmt->fetchAll() as $kw) { $tabKeywords[$kw['tab_key']] = $kw['label']; }
            } catch (\Throwable $e) { /* never break the sidebar over keywords */ }
        }
        $navLink = function (string $href, string $icon, string $text, string $tabKey, string $cls = '') use ($tabKeywords, $shortcutByTabKey) {
            $badge = !empty($tabKeywords[$tabKey])
                ? ' <span class="badge bg-light text-secondary border fw-normal ms-1" style="font-size:.65rem">'
                  . \App\Core\Security::e($tabKeywords[$tabKey]) . '</span>'
                : '';
            // Desktop/tablet only (hidden below the same breakpoint the
            // sidebar itself switches to an off-canvas touch menu at) —
            // a physical-keyboard hint is meaningless once the sidebar is
            // a tap-to-open overlay, and hiding it never touches whether
            // the shortcut itself still works. Shows what the shortcut DOES
            // (admin-authored description, via native title tooltip), never
            // the raw key combo itself.
            $hint = !empty($shortcutByTabKey[$tabKey])
                ? ' <i class="bi bi-info-circle shortcut-hint" tabindex="0" title="'
                  . \App\Core\Security::e($shortcutByTabKey[$tabKey]) . '"></i>'
                : '';
            echo '<a class="nav-link' . ($cls !== '' ? ' ' . $cls : '') . '" href="' . \App\Core\Security::e($href) . '"><span class="nav-link-label"><i class="bi ' . $icon . ' me-2"></i>'
               . \App\Core\Security::e($text) . $badge . '</span>' . $hint . '</a>';
        };
      ?>
        <?php /* The three things done all day come first: New Bill, Sales, Returns. */ ?>
        <?php if ($can('pos')): ?>
          <?php $navLink('/pos', 'bi-plus-circle-fill', 'New Bill', 'pos', 'nav-link-cta'); ?>
          <?php $navLink('/sales', 'bi-receipt-cutoff', 'Sales', 'sales'); ?>
          <?php $navLink('/returns', 'bi-arrow-return-left', 'Returns', 'returns'); ?>
        <?php endif; ?>
        <?php if ($can('inventory')): ?>
          <?php $navLink('/medicines', 'bi-capsule', 'Medicines', 'medicines'); ?>
          <?php $navLink('/inventory/receive', 'bi-box-arrow-in-down', 'Receive stock', 'inventory_receive'); ?>
          <?php if ($hasBarcodeGenerator): ?>
            <?php $navLink('/medicines/barcode-generator', 'bi-upc-scan', 'Barcode Generator', 'barcode_generator'); ?>
          <?php endif; ?>
          <?php $navLink('/alerts', 'bi-bell', 'Alerts', 'alerts'); ?>
        <?php endif; ?>
        <?php if ($can('pos')): ?>
          <?php $navLink('/customers', 'bi-people', 'Customers', 'customers'); ?>
          <?php $navLink('/prescriptions', 'bi-file-medical', 'Prescriptions', 'prescriptions'); ?>
          <?php $navLink('/settings/printing', 'bi-printer', 'Printer Settings', 'printing'); ?>
        <?php endif; ?>
        <?php if ($can('purchases')): ?>
          <?php $navLink('/suppliers', 'bi-truck', 'Suppliers', 'suppliers'); ?>
          <?php $navLink('/purchases', 'bi-bag-plus', 'Purchases', 'purchases'); ?>
        <?php endif; ?>
        <?php if ($isOwner): ?>
          <?php $navLink('/reports', 'bi-graph-up', 'Reports', 'reports'); ?>
          <?php $navLink('/reports/tax', 'bi-receipt-cutoff', 'Tax & GST', 'reports_tax'); ?>
          <?php $navLink('/staff', 'bi-people-fill', 'Staff', 'staff'); ?>
          <?php $navLink('/subscription', 'bi-card-checklist', 'Subscription', 'subscription'); ?>
          <!-- Pharmacy Profile / Registration Certificate moved to the "My Account"
               dropdown in the topbar above — same routes/permissions, just relocated
               out of the primary sidebar to keep it focused on daily modules. -->
        <?php endif; ?>
        <?php $navLink('/support', 'bi-headset', 'Support', 'support'); ?>
      <?php endif; ?>
      <span class="nav-link disabled small mt-2 text-uppercase opacity-50">More modules soon</span>
    </nav>
  </aside>
  <main class="app-main"><?php endif; ?>
<?php
// Subscription banner: warn before expiry, and show a clear renew notice after.
if (!empty($current) && $current->check() && !$current->hasRole('super_admin') && isset($GLOBALS['db'])) {
    try {
        $acBanner = new \App\Middleware\AccessControl($current);
        $subSt = $acBanner->subscriptionState($GLOBALS['db']);
        if ($subSt['state'] === 'expired') {
            echo '<div class="alert alert-danger d-flex align-items-center gap-2 mb-3" role="alert">'
               . '<i class="bi bi-exclamation-octagon-fill"></i>'
               . '<div><strong>Your subscription has expired.</strong> You can still view your data, but adding or changing data is paused. '
               . 'Please <a href="/subscription" class="alert-link">renew your subscription</a> to continue.</div></div>';
        } elseif ($subSt['state'] === 'expiring') {
            $d = (int)$subSt['days'];
            echo '<div class="alert alert-warning d-flex align-items-center gap-2 mb-3" role="alert">'
               . '<i class="bi bi-clock-history"></i>'
               . '<div>Your subscription ends in <strong>' . $d . ' day' . ($d === 1 ? '' : 's') . '</strong> ('
               . \App\Core\Security::e((string)$subSt['ends_on']) . '). '
               . '<a href="/subscription" class="alert-link">Renew now</a> to avoid interruption.</div></div>';
        }
    } catch (\Throwable $e) { /* never break the page over the banner */ }

    // Capacity-plan (trial) banner — independent of billing. Only shows for
    // pharmacies actually on a duration-bound plan (e.g. Demo).
    try {
        $pid = $current->pharmacyId();
        if ($pid) {
            $planSt = (new \App\Core\PlanLimits($GLOBALS['db']))->demoState($pid);
            if ($planSt['days_left'] !== null) {
                if ($planSt['expired']) {
                    echo '<div class="alert alert-danger d-flex align-items-center gap-2 mb-3" role="alert">'
                       . '<i class="bi bi-hourglass-bottom"></i>'
                       . '<div><strong>Your demo has expired.</strong> Adding or changing data is paused. '
                       . '<a href="/subscription" class="alert-link">Upgrade your plan</a> to continue using the full platform.</div></div>';
                } elseif ($planSt['days_left'] <= 7) {
                    echo '<div class="alert alert-warning d-flex align-items-center gap-2 mb-3" role="alert">'
                       . '<i class="bi bi-hourglass-split"></i>'
                       . '<div>Demo expires in <strong>' . (int)$planSt['days_left'] . ' day' . ($planSt['days_left'] === 1 ? '' : 's') . '</strong>. '
                       . '<a href="/subscription" class="alert-link">Upgrade your plan</a> to continue.</div></div>';
                }
            }
        }
    } catch (\Throwable $e) { /* never break the page over the banner */ }
}
?>
