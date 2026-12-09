<?php use App\Core\Security; $title='Reports — JentricPharma';
require __DIR__ . '/../layouts/header.php';
// max revenue for chart scaling
$maxDaily = max(1, ...array_map(fn($d)=>(float)$d['revenue'], $dailySeries ?: [['revenue'=>0]]));
$maxMonthly = max(1, ...array_map(fn($m)=>(float)$m['revenue'], $monthlySeries ?: [['revenue'=>0]]));
?>

<div class="page-head">
  <h1 class="h4 mb-1">Sales Reports</h1>
  <p class="text-secondary mb-0">Profit, daily & monthly performance</p>
</div>

<!-- PROFIT & LOSS (reports.advanced) -->
<?php if (!empty($canAdvancedReports)): ?>
<div class="card-soft mt-3">
  <div class="d-flex justify-content-between align-items-center mb-3 flex-wrap gap-2">
    <span class="fw-semibold"><i class="bi bi-cash-stack me-1"></i>Profit &amp; Loss</span>
    <form method="get" action="/reports" class="d-flex flex-wrap gap-2 align-items-end">
      <input type="hidden" name="day" value="<?= Security::e($day) ?>">
      <input type="hidden" name="month" value="<?= Security::e($month) ?>">
      <div><label class="form-label small mb-1">From</label>
        <input type="date" name="pl_from" value="<?= Security::e($plFrom) ?>" class="form-control form-control-sm"></div>
      <div><label class="form-label small mb-1">To</label>
        <input type="date" name="pl_to" value="<?= Security::e($plTo) ?>" class="form-control form-control-sm"></div>
      <button class="btn btn-sm btn-primary">Apply</button>
    </form>
  </div>

  <div class="row g-3">
    <div class="col-6 col-md-3"><div class="mini-stat"><div class="mini-num">₹<?= number_format((float)$pl['net_sales'],2) ?></div><div class="mini-label">Net sales (ex-GST)</div></div></div>
    <div class="col-6 col-md-3"><div class="mini-stat"><div class="mini-num">₹<?= number_format((float)$pl['cost_of_goods'],2) ?></div><div class="mini-label">Cost of goods</div></div></div>
    <div class="col-6 col-md-3"><div class="mini-stat">
      <div class="mini-num <?= $pl['gross_profit']>=0?'text-success':'text-danger' ?>">₹<?= number_format((float)$pl['gross_profit'],2) ?></div>
      <div class="mini-label">Gross profit</div></div></div>
    <div class="col-6 col-md-3"><div class="mini-stat">
      <div class="mini-num <?= $pl['gross_profit']>=0?'text-success':'text-danger' ?>"><?= number_format((float)$pl['margin_pct'],1) ?>%</div>
      <div class="mini-label">Margin</div></div></div>
  </div>
  <p class="small text-secondary mt-2 mb-0">
    Profit excludes GST (collected for the government). Cost is captured at the time of each sale.
  </p>

  <?php if (!empty($canAdvancedAnalytics) && !empty($topProfit)): ?>
    <p class="small fw-semibold mt-3 mb-2">Top performers by profit</p>
    <div class="table-responsive">
      <table class="table table-sm align-middle mb-0">
        <thead><tr><th>Medicine</th><th class="text-end">Units</th><th class="text-end">Net sales</th><th class="text-end">Cost</th><th class="text-end">Profit</th></tr></thead>
        <tbody>
        <?php foreach ($topProfit as $t): ?>
          <tr>
            <td><?= Security::e($t['medicine_name']) ?></td>
            <td class="text-end"><?= (int)$t['units_sold'] ?></td>
            <td class="text-end">₹<?= number_format((float)$t['net_sales'],2) ?></td>
            <td class="text-end">₹<?= number_format((float)$t['cost'],2) ?></td>
            <td class="text-end <?= (float)$t['profit']>=0?'text-success':'text-danger' ?>">₹<?= number_format((float)$t['profit'],2) ?></td>
          </tr>
        <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  <?php elseif (!empty($canAdvancedAnalytics)): ?>
    <p class="small text-secondary mt-3 mb-0">No sales in this range yet to rank by profit.</p>
  <?php else: ?>
    <p class="small text-secondary mt-3 mb-0">
      <i class="bi bi-lock me-1"></i>Top medicines by profit is available on a higher plan.
      <a href="/subscription">Upgrade your subscription</a> to access it.
    </p>
  <?php endif; ?>
</div>
<?php else: ?>
<div class="card-soft mt-3">
  <p class="small text-secondary mb-0">
    <i class="bi bi-lock me-1"></i>Profit &amp; Loss reporting is available on a higher plan.
    <a href="/subscription">Upgrade your subscription</a> to access it.
  </p>
</div>
<?php endif; ?>

<!-- DAY -->
<div class="card-soft mt-3">
  <form method="get" action="/reports" class="d-flex flex-wrap gap-2 align-items-end mb-3">
    <div>
      <label class="form-label small mb-1">Day</label>
      <input type="date" name="day" value="<?= Security::e($day) ?>" class="form-control form-control-sm">
    </div>
    <input type="hidden" name="month" value="<?= Security::e($month) ?>">
    <button class="btn btn-sm btn-primary">View day</button>
  </form>
  <div class="row g-3">
    <div class="col-6 col-md-3"><div class="mini-stat"><div class="mini-num"><?= (int)$dayTotals['invoices'] ?></div><div class="mini-label">Invoices</div></div></div>
    <div class="col-6 col-md-3"><div class="mini-stat"><div class="mini-num">₹<?= number_format((float)$dayTotals['revenue'],2) ?></div><div class="mini-label">Revenue</div></div></div>
    <div class="col-6 col-md-3"><div class="mini-stat"><div class="mini-num">₹<?= number_format((float)$dayTotals['gst'],2) ?></div><div class="mini-label">GST collected</div></div></div>
    <div class="col-6 col-md-3"><div class="mini-stat"><div class="mini-num">₹<?= number_format((float)$dayTotals['discount'],2) ?></div><div class="mini-label">Discounts given</div></div></div>
  </div>
</div>

<!-- MONTH -->
<div class="card-soft mt-3">
  <form method="get" action="/reports" class="d-flex flex-wrap gap-2 align-items-end mb-3">
    <div>
      <label class="form-label small mb-1">Month</label>
      <input type="month" name="month" value="<?= Security::e($month) ?>" class="form-control form-control-sm">
    </div>
    <input type="hidden" name="day" value="<?= Security::e($day) ?>">
    <button class="btn btn-sm btn-primary">View month</button>
  </form>
  <div class="row g-3 mb-3">
    <div class="col-6 col-md-3"><div class="mini-stat"><div class="mini-num"><?= (int)$monthTotals['invoices'] ?></div><div class="mini-label">Invoices</div></div></div>
    <div class="col-6 col-md-3"><div class="mini-stat"><div class="mini-num">₹<?= number_format((float)$monthTotals['revenue'],2) ?></div><div class="mini-label">Revenue</div></div></div>
    <div class="col-6 col-md-3"><div class="mini-stat"><div class="mini-num">₹<?= number_format((float)$monthTotals['gst'],2) ?></div><div class="mini-label">GST collected</div></div></div>
    <div class="col-6 col-md-3"><div class="mini-stat"><div class="mini-num">₹<?= number_format((float)$monthTotals['discount'],2) ?></div><div class="mini-label">Discounts given</div></div></div>
  </div>

  <p class="small fw-semibold mb-2">Daily revenue — <?= Security::e(date('F Y', strtotime($month.'-01'))) ?></p>
  <?php if (empty($dailySeries)): ?>
    <p class="text-secondary small">No sales this month yet.</p>
  <?php else: ?>
    <div class="bar-chart">
      <?php foreach ($dailySeries as $d):
        $h = round(((float)$d['revenue'] / $maxDaily) * 100);
        $dd = (int)substr($d['day'],8,2);
      ?>
        <div class="bar-col" title="<?= Security::e($d['day']) ?>: ₹<?= number_format((float)$d['revenue'],2) ?>">
          <div class="bar" style="height:<?= max(2,$h) ?>%"></div>
          <div class="bar-x"><?= $dd ?></div>
        </div>
      <?php endforeach; ?>
    </div>
  <?php endif; ?>
</div>

<!-- YEAR (monthly series) -->
<div class="card-soft mt-3">
  <p class="small fw-semibold mb-2">Monthly revenue — <?= Security::e($year) ?></p>
  <?php if (empty($monthlySeries)): ?>
    <p class="text-secondary small">No sales this year yet.</p>
  <?php else: ?>
    <div class="bar-chart">
      <?php foreach ($monthlySeries as $m):
        $h = round(((float)$m['revenue'] / $maxMonthly) * 100);
        $mm = date('M', strtotime($m['month'].'-01'));
      ?>
        <div class="bar-col" title="<?= Security::e($m['month']) ?>: ₹<?= number_format((float)$m['revenue'],2) ?>">
          <div class="bar bar-indigo" style="height:<?= max(2,$h) ?>%"></div>
          <div class="bar-x"><?= Security::e($mm) ?></div>
        </div>
      <?php endforeach; ?>
    </div>
  <?php endif; ?>
</div>

<?php require __DIR__ . '/../layouts/footer.php'; ?>
