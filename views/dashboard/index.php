<?php use App\Core\Security; $title = 'Dashboard — JentricPharma';
require __DIR__ . '/../layouts/header.php'; ?>

<div class="page-head">
  <h1 class="h4 mb-1">Welcome back, <?= Security::e($user['name'] ?? '') ?></h1>
  <p class="text-secondary mb-0"><?= Security::e(date('l, j F Y')) ?> · <?= Security::e(ucwords(str_replace('_',' ', $auth->roleSlug()))) ?></p>
</div>

<?php if (empty($user['email_verified_at'])): ?>
<div class="alert alert-warning d-flex flex-wrap gap-2 justify-content-between align-items-center mt-2 py-2">
  <span class="small"><i class="bi bi-envelope-exclamation me-1"></i>Your email isn't verified yet.</span>
  <a href="/verify-email" class="btn btn-sm btn-warning">Verify now</a>
</div>
<?php endif; ?>

<?php if ($auth->hasRole('super_admin')): ?>
  <div class="row g-3 mt-1">
    <div class="col-12 col-md-4">
      <div class="stat-card">
        <div class="stat-icon bg-teal"><i class="bi bi-shop"></i></div>
        <div><div class="stat-num"><?= (int)$stats['pharmacies'] ?></div>
        <div class="stat-label">Pharmacies</div></div>
      </div>
    </div>
    <div class="col-12 col-md-4">
      <div class="stat-card">
        <div class="stat-icon bg-indigo"><i class="bi bi-people"></i></div>
        <div><div class="stat-num"><?= (int)$stats['users'] ?></div>
        <div class="stat-label">Total Users</div></div>
      </div>
    </div>
    <div class="col-12 col-md-4">
      <div class="stat-card">
        <div class="stat-icon bg-amber"><i class="bi bi-receipt"></i></div>
        <div><div class="stat-num"><?= (int)$stats['subscriptions'] ?></div>
        <div class="stat-label">Active Subscriptions</div></div>
      </div>
    </div>
  </div>
  <div class="row g-3 mt-1">
    <div class="col-12 col-md-6">
      <div class="stat-card">
        <div class="stat-icon bg-teal"><i class="bi bi-currency-rupee"></i></div>
        <div><div class="stat-num">₹<?= number_format((float)($stats['revenue_total'] ?? 0), 2) ?></div>
        <div class="stat-label">Total Revenue (all-time)</div></div>
      </div>
    </div>
    <div class="col-12 col-md-6">
      <div class="stat-card">
        <div class="stat-icon bg-indigo"><i class="bi bi-graph-up-arrow"></i></div>
        <div><div class="stat-num">₹<?= number_format((float)($stats['revenue_month'] ?? 0), 2) ?></div>
        <div class="stat-label">Revenue this month</div></div>
      </div>
    </div>
  </div>
  <div class="card-soft mt-4">
    <p class="mb-2 fw-semibold">Platform overview</p>
    <p class="text-secondary small mb-0">
      You can manage every pharmacy tenant from here. Open
      <a href="/admin/pharmacies">Pharmacies</a> to view each tenant and its team.
      Other modules (subscriptions, billing, reports) plug into this same backbone.
    </p>
  </div>

<?php else:
  $st = $stats['sub_state'] ?? ['state' => 'active', 'ends_on' => null, 'days' => null];
  $can = $stats['can'] ?? [];
  $isOwnerUser = !empty($stats['is_owner']);
  $m2 = fn($v) => number_format((float)$v, 2);
  $plural = fn(int $n, string $one, ?string $many = null) => $n . ' ' . ($n === 1 ? $one : ($many ?? $one . 's'));

  // "Needs attention" — a summary of numbers the route already fetched (never a new query, never a made-up count),
  // most urgent first. [severity, text, link]
  $attention = [];
  if (!empty($stats['stock'])) {
      if (!empty($stats['expired']))                    $attention[] = ['danger',  $plural((int)$stats['expired'], 'expired batch', 'expired batches') . ' still in stock — write off', '/alerts'];
      if ($stats['stock']['out_of_stock'] > 0)          $attention[] = ['danger',  $plural((int)$stats['stock']['out_of_stock'], 'medicine') . ' out of stock', '/alerts'];
      if ($stats['stock']['low_stock'] > 0)             $attention[] = ['warning', $plural((int)$stats['stock']['low_stock'], 'medicine') . ' running low', '/alerts'];
      if (!empty($stats['expiring_soon']))              $attention[] = ['warning', $plural((int)$stats['expiring_soon'], 'batch', 'batches') . ' expiring within 30 days', '/alerts'];
  }
  if (!empty($stats['receivables']['count'])) {
      $rc = $stats['receivables'];
      $attention[] = [$rc['overdue_count'] > 0 ? 'danger' : 'warning',
          '₹' . $m2($rc['amount']) . ' unpaid on ' . $plural($rc['count'], 'invoice') . ($rc['overdue_count'] > 0 ? ' — ₹' . $m2($rc['overdue_amount']) . ' overdue' : ''), '/sales?flag=due'];
  }
  if ($st['state'] === 'expired')      $attention[] = ['danger',  'Your subscription has expired — renew to resume adding data', '/subscription'];
  elseif ($st['state'] === 'expiring') $attention[] = ['warning', 'Your subscription ends in ' . $plural((int)$st['days'], 'day'), '/subscription'];
?>

  <?php if (!empty($can['pos'])): ?>
  <div class="quick-actions mt-3" aria-label="Quick actions">
    <a href="/pos" class="btn btn-primary qa-main"><i class="bi bi-plus-circle-fill me-2"></i>New Bill</a>
    <a href="/sales" class="btn btn-outline-secondary"><i class="bi bi-receipt-cutoff me-1"></i>Sales</a>
    <a href="/returns" class="btn btn-outline-secondary"><i class="bi bi-arrow-return-left me-1"></i>Returns</a>
    <?php if (!empty($can['inventory'])): ?><a href="/inventory/receive" class="btn btn-outline-secondary"><i class="bi bi-box-arrow-in-down me-1"></i>Receive stock</a><?php endif; ?>
    <a href="/customers" class="btn btn-outline-secondary d-none d-sm-inline-flex"><i class="bi bi-people me-1"></i>Customers</a>
    <?php if ($isOwnerUser): ?><a href="/reports" class="btn btn-outline-secondary d-none d-md-inline-flex"><i class="bi bi-graph-up me-1"></i>Reports</a><?php endif; ?>
  </div>
  <?php endif; ?>

  <?php if (!empty($stats['sales_today'])): $sd = $stats['sales_today']; $sm = $stats['sales_month']; ?>
  <section class="mt-3" aria-label="Today">
    <h2 class="dash-h">Today</h2>
    <div class="row g-3">
      <div class="col-6 col-lg-3"><div class="mini-stat dash-primary"><div class="mini-num">₹<?= $m2($sd['revenue']) ?></div><div class="mini-label">Sales today (after returns)</div></div></div>
      <div class="col-6 col-lg-3"><div class="mini-stat"><div class="mini-num"><?= (int)$sd['invoices'] ?></div><div class="mini-label">Bills today</div></div></div>
      <div class="col-6 col-lg-3"><div class="mini-stat"><div class="mini-num <?= (int)($sd['returns'] ?? 0) > 0 ? 'text-warning' : '' ?>">₹<?= $m2($sd['returned'] ?? 0) ?></div><div class="mini-label">Returned today<?= (int)($sd['returns'] ?? 0) > 0 ? ' (' . (int)$sd['returns'] . ')' : '' ?></div></div></div>
      <div class="col-6 col-lg-3">
        <?php if (!empty($stats['profit_today'])): ?>
          <div class="mini-stat"><div class="mini-num <?= $stats['profit_today']['gross_profit'] >= 0 ? 'text-success' : 'text-danger' ?>">₹<?= $m2($stats['profit_today']['gross_profit']) ?></div><div class="mini-label">Profit today</div></div>
        <?php else: ?>
          <div class="mini-stat"><div class="mini-num">₹<?= $m2($sm['revenue']) ?></div><div class="mini-label">This month's sales</div></div>
        <?php endif; ?>
      </div>
    </div>
  </section>
  <?php endif; ?>

  <div class="row g-3 mt-1">
    <div class="col-12 col-xl-5">
      <section class="card-soft h-100" aria-label="Needs attention">
        <h2 class="dash-h mb-2"><i class="bi bi-exclamation-triangle me-1 text-warning"></i>Needs attention</h2>
        <?php if (empty($attention)): ?>
          <p class="text-secondary small mb-0"><i class="bi bi-check-circle text-success me-1"></i>Nothing needs attention right now.</p>
        <?php else: ?>
          <ul class="attn-list">
            <?php foreach ($attention as [$sev, $msg, $href]): ?>
              <li><a href="<?= Security::e($href) ?>" class="attn attn-<?= $sev ?>"><i class="bi <?= $sev === 'danger' ? 'bi-x-octagon-fill' : 'bi-exclamation-circle-fill' ?>"></i><span><?= Security::e($msg) ?></span><i class="bi bi-chevron-right ms-auto"></i></a></li>
            <?php endforeach; ?>
          </ul>
        <?php endif; ?>
      </section>
    </div>

    <div class="col-12 col-xl-7">
      <?php if (!empty($stats['recent'])): ?>
      <section class="card-soft h-100" aria-label="Recent bills">
        <div class="d-flex justify-content-between align-items-center mb-2">
          <h2 class="dash-h mb-0"><i class="bi bi-clock-history me-1"></i>Recent bills</h2>
          <a href="/sales" class="small text-decoration-none">All sales</a>
        </div>
        <div class="table-responsive">
          <table class="table table-sm align-middle mb-0 dash-table">
            <tbody>
            <?php foreach ($stats['recent'] as $rs): $void = ($rs['status'] ?? '') === 'void'; $ret = ($rs['return_status'] ?? 'none'); ?>
              <tr class="<?= $void ? 'text-decoration-line-through text-secondary' : '' ?>">
                <td class="text-nowrap fw-semibold"><a class="text-decoration-none" href="/pos/receipt?id=<?= (int)$rs['id'] ?>"><?= Security::e($rs['invoice_no']) ?></a>
                  <?php if ($ret !== 'none'): ?><span class="badge bg-warning-subtle text-warning-emphasis ms-1"><?= $ret === 'full' ? 'Returned' : 'Part returned' ?></span><?php endif; ?></td>
                <td class="small text-secondary text-truncate" style="max-width:9rem"><?= !empty($rs['customer_name']) ? Security::e($rs['customer_name']) : 'Walk-in' ?></td>
                <td class="text-end text-nowrap">₹<?= $m2($rs['grand_total']) ?></td>
                <td class="small text-secondary text-nowrap d-none d-sm-table-cell"><?= Security::e(date('d M, g:i A', strtotime($rs['created_at']))) ?></td>
                <td class="text-end text-nowrap">
                  <a href="/pos/receipt?id=<?= (int)$rs['id'] ?>" class="btn btn-sm btn-outline-secondary py-0" title="View"><i class="bi bi-eye"></i></a>
                  <?php if (!$void && !empty($can['sale_return']) && $ret !== 'full'): ?><a href="/sales/return?id=<?= (int)$rs['id'] ?>" class="btn btn-sm btn-outline-secondary py-0" title="Return"><i class="bi bi-arrow-return-left"></i></a><?php endif; ?>
                </td>
              </tr>
            <?php endforeach; ?>
            </tbody>
          </table>
        </div>
      </section>
      <?php elseif (!empty($can['pos'])): ?>
      <section class="card-soft h-100 d-flex flex-column justify-content-center text-center py-4">
        <div class="mb-2"><i class="bi bi-bag-plus fs-2 text-secondary"></i></div>
        <p class="mb-2 fw-semibold">No bills yet</p>
        <div><a href="/pos" class="btn btn-primary btn-sm">Make your first bill</a></div>
      </section>
      <?php endif; ?>
    </div>
  </div>

  <?php if (!empty($stats['stock'])): $stk = $stats['stock']; ?>
  <section class="card-soft mt-3" aria-label="Inventory">
    <h2 class="dash-h mb-3"><i class="bi bi-capsule me-1"></i>Inventory</h2>
    <div class="row g-3">
      <div class="col-6 col-md-<?= $isOwnerUser ? '3' : '4' ?>"><div class="mini-stat"><div class="mini-num"><?= (int)$stk['total_medicines'] ?></div><div class="mini-label">Total medicines</div></div></div>
      <div class="col-6 col-md-<?= $isOwnerUser ? '3' : '4' ?>"><div class="mini-stat"><div class="mini-num <?= $stk['low_stock']>0?'text-warning':'' ?>"><?= (int)$stk['low_stock'] ?></div><div class="mini-label">Low stock</div></div></div>
      <div class="col-6 col-md-<?= $isOwnerUser ? '3' : '4' ?>"><div class="mini-stat"><div class="mini-num <?= $stk['out_of_stock']>0?'text-danger':'' ?>"><?= (int)$stk['out_of_stock'] ?></div><div class="mini-label">Out of stock</div></div></div>
      <?php if ($isOwnerUser): ?>
      <div class="col-6 col-md-3"><div class="mini-stat"><div class="mini-num">₹<?= $m2($stk['stock_value']) ?></div><div class="mini-label">Stock value (at cost)</div></div></div>
      <?php endif; ?>
    </div>
  </section>
  <?php endif; ?>

  <?php if (!empty($stats['sales_month'])): $sm = $stats['sales_month']; ?>
  <section class="card-soft mt-3" aria-label="This month and all time">
    <h2 class="dash-h mb-3"><i class="bi bi-cash-stack me-1"></i>This month</h2>
    <div class="row g-3">
      <div class="col-6 col-md-3"><div class="mini-stat"><div class="mini-num">₹<?= $m2($sm['revenue']) ?></div><div class="mini-label">Sales</div></div></div>
      <div class="col-6 col-md-3"><div class="mini-stat"><div class="mini-num"><?= (int)$sm['invoices'] ?></div><div class="mini-label">Bills</div></div></div>
      <?php if (!empty($stats['profit_month'])): ?>
      <div class="col-6 col-md-3"><div class="mini-stat"><div class="mini-num <?= $stats['profit_month']['gross_profit']>=0?'text-success':'text-danger' ?>">₹<?= $m2($stats['profit_month']['gross_profit']) ?></div><div class="mini-label">Profit</div></div></div>
      <?php elseif ($isOwnerUser): ?>
      <div class="col-12 col-md-6"><p class="small text-secondary mb-0 mt-2"><i class="bi bi-lock me-1"></i>Profit insights are available on a higher plan. <a href="/subscription">Upgrade</a></p></div>
      <?php endif; ?>
    </div>
    <?php if (!empty($stats['alltime_url'])): ?>
      <div id="allTime" class="row g-3 mt-1" data-src="<?= Security::e($stats['alltime_url']) ?>" hidden>
        <div class="col-12"><p class="dash-h mb-0 mt-2">All time</p></div>
        <div class="col-6 col-md-3"><div class="mini-stat"><div class="mini-num" id="atSales">…</div><div class="mini-label">Total sales</div></div></div>
        <div class="col-6 col-md-3"><div class="mini-stat"><div class="mini-num" id="atBills">…</div><div class="mini-label">Total bills</div></div></div>
        <div class="col-6 col-md-3" id="atProfitWrap" hidden><div class="mini-stat"><div class="mini-num" id="atProfit">…</div><div class="mini-label">Total profit</div></div></div>
      </div>
      <script>
      // The whole-history totals load after the page has painted, so the dashboard opens instantly however long the shop has traded.
      (function () {
        var box = document.getElementById('allTime'); if (!box) return;
        var money = function (n) { return '₹' + (Math.round((+n || 0) * 100) / 100).toLocaleString('en-IN', { minimumFractionDigits: 2, maximumFractionDigits: 2 }); };
        function go() {
          fetch(box.getAttribute('data-src'), { credentials: 'same-origin', headers: { 'X-Requested-With': 'fetch' } })
            .then(function (r) { return r.ok ? r.json() : null; })
            .then(function (d) {
              if (!d || !d.sales) return;
              document.getElementById('atSales').textContent = money(d.sales.revenue);
              document.getElementById('atBills').textContent = (+d.sales.invoices || 0).toLocaleString('en-IN');
              if (d.profit) { var pf = document.getElementById('atProfit'); pf.textContent = money(d.profit.gross_profit); pf.className = 'mini-num ' + (d.profit.gross_profit >= 0 ? 'text-success' : 'text-danger'); document.getElementById('atProfitWrap').hidden = false; }
              box.hidden = false;
            }).catch(function () { /* the all-time row simply stays hidden */ });
        }
        if ('requestIdleCallback' in window) requestIdleCallback(go, { timeout: 1500 }); else setTimeout(go, 200);
      })();
      </script>
    <?php endif; ?>
  </section>
  <?php endif; ?>

  <div class="row g-3 mt-1">
    <div class="col-12 col-md-6">
      <div class="stat-card">
        <div class="stat-icon bg-teal"><i class="bi bi-people"></i></div>
        <div><div class="stat-num"><?= (int)$stats['team'] ?></div><div class="stat-label">Team members</div></div>
      </div>
    </div>
    <div class="col-12 col-md-6">
      <div class="stat-card">
        <div class="stat-icon bg-indigo"><i class="bi bi-receipt"></i></div>
        <div>
          <?php if (!empty($stats['subscription'])): ?>
            <div class="stat-num text-capitalize"><?= Security::e($stats['subscription']['plan']) ?></div>
            <div class="stat-label">
              <?= Security::e(ucfirst($stats['subscription']['status'])) ?>
              <?php if ($st['ends_on']): ?>
                · <span data-countdown-end="<?= (int)strtotime($st['ends_on'] . ' 23:59:59') ?>" class="<?= $st['state']==='expired'?'countdown-expired':'' ?>"><?= $st['state']==='expired' ? 'Expired' : ((int)$st['days'] . ' day' . ($st['days']===1?'':'s') . ' remaining') ?></span>
              <?php endif; ?>
            </div>
          <?php else: ?>
            <div class="stat-num">—</div><div class="stat-label">No subscription</div>
          <?php endif; ?>
        </div>
      </div>
    </div>
  </div>

  <?php if ($auth->hasRole('pharmacy_owner')): ?>
  <div class="card-soft mt-3">
    <div class="d-flex justify-content-between align-items-start flex-wrap gap-2">
      <div>
        <p class="mb-1 fw-semibold"><i class="bi bi-display me-1"></i>Desktop Application <span class="badge bg-secondary-subtle text-secondary">Coming Soon</span></p>
        <p class="text-secondary small mb-2">
          A dedicated Windows/Mac app for faster counter billing, works alongside this web app —
          same account, same data, offline-ready by design.
        </p>
        <ul class="small text-secondary mb-0 ps-3">
          <li>Faster barcode scanning with a connected USB scanner</li>
          <li>Print directly to a receipt printer without a browser dialog</li>
          <li>Keeps working through longer connectivity gaps</li>
        </ul>
      </div>
      <div class="text-end">
        <form method="post" action="/desktop-app/notify-me" id="desktopNotifyForm">
          <input type="hidden" name="_csrf" value="<?= Security::e(Security::csrfToken()) ?>">
          <button type="submit" id="desktopNotifyBtn" class="btn btn-sm <?= $desktopAppNotified ? 'btn-success' : 'btn-outline-primary' ?>" <?= $desktopAppNotified ? 'disabled' : '' ?>>
            <?php if ($desktopAppNotified): ?><i class="bi bi-check-lg me-1"></i>You're on the list
            <?php else: ?><i class="bi bi-bell me-1"></i>Notify Me
            <?php endif; ?>
          </button>
        </form>
      </div>
    </div>
  </div>
  <script>
  (function(){
    var form = document.getElementById('desktopNotifyForm');
    var btn = document.getElementById('desktopNotifyBtn');
    if (!form || !btn || btn.disabled) return;
    form.addEventListener('submit', function(e){
      e.preventDefault();
      btn.disabled = true;
      var fd = new FormData(form);
      fetch('/desktop-app/notify-me', { method:'POST', body: fd, headers:{'X-Requested-With':'fetch'} })
        .then(function(r){ return r.json(); })
        .then(function(data){
          if (data && data.ok) {
            btn.innerHTML = '<i class="bi bi-check-lg me-1"></i>You’re on the list';
            btn.classList.remove('btn-outline-primary');
            btn.classList.add('btn-success');
          } else {
            btn.disabled = false; // genuine failure — let them try again, never fake success
          }
        })
        .catch(function(){ btn.disabled = false; });
    });
  })();
  </script>
  <?php endif; ?>
<?php endif; ?>

<?php require __DIR__ . '/../layouts/footer.php'; ?>
