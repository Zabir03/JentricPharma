<?php use App\Core\Security; use App\Core\UnitEngine; $title='Alerts — JentricPharma';
require __DIR__ . '/../layouts/header.php';
$csrfField = '<input type="hidden" name="_csrf" value="'.Security::e($csrf).'">';
// value at risk = cost value of expired + expiring stock
$valExpired = 0.0;
foreach ($expired as $b) {
  $valExpired += UnitEngine::unitPrice((float)$b['purchase_pack_price'], (int)$b['units_per_pack']) * (int)$b['qty_units'];
}
$valExpiring = 0.0;
foreach ($expiring as $b) {
  $valExpiring += UnitEngine::unitPrice((float)$b['purchase_pack_price'], (int)$b['units_per_pack']) * (int)$b['qty_units'];
}
function days_until($d){ $t=strtotime($d); $n=strtotime(date('Y-m-d')); return (int)floor(($t-$n)/86400); }
?>

<div class="page-head">
  <h1 class="h4 mb-1">Alerts</h1>
  <p class="text-secondary mb-0">Expiry & stock that needs your attention</p>
</div>

<?php if (!empty($flash)): ?>
  <div class="alert alert-<?= $flash['type']==='error'?'danger':'success' ?> py-2 small mt-2"><?= Security::e($flash['msg']) ?></div>
<?php endif; ?>

<!-- summary -->
<div class="row g-3 mt-1">
  <div class="col-6 col-md-3"><div class="stat-card"><div class="stat-icon" style="background:#ef4444"><i class="bi bi-x-octagon"></i></div>
    <div><div class="stat-num"><?= count($expired) ?></div><div class="stat-label">Expired batches</div></div></div></div>
  <div class="col-6 col-md-3"><div class="stat-card"><div class="stat-icon bg-amber"><i class="bi bi-clock-history"></i></div>
    <div><div class="stat-num"><?= count($expiring) ?></div><div class="stat-label">Expiring soon</div></div></div></div>
  <div class="col-6 col-md-3"><div class="stat-card"><div class="stat-icon bg-indigo"><i class="bi bi-arrow-down-square"></i></div>
    <div><div class="stat-num"><?= count($lowStock) ?></div><div class="stat-label">Low stock</div></div></div></div>
  <div class="col-6 col-md-3"><div class="stat-card"><div class="stat-icon bg-teal"><i class="bi bi-cash"></i></div>
    <div><div class="stat-num">₹<?= number_format($valExpired,0) ?></div><div class="stat-label">Value expired (cost)</div></div></div></div>
</div>

<!-- EXPIRED -->
<h2 class="h6 mt-4 mb-2 text-danger"><i class="bi bi-x-octagon me-1"></i>Expired — remove from shelf</h2>
<div class="card-soft p-0">
  <div class="table-responsive">
    <table class="table table-hover align-middle mb-0">
      <thead><tr><th>Medicine</th><th>Batch</th><th>Expired</th><th>Qty</th><th class="text-end">Cost value</th><th></th></tr></thead>
      <tbody>
      <?php foreach ($expired as $b):
        $upp=(int)$b['units_per_pack']; $ppc=(int)$b['packs_per_case'];
        $cost=UnitEngine::unitPrice((float)$b['purchase_pack_price'],$upp)*(int)$b['qty_units'];
      ?>
        <tr>
          <td class="fw-semibold"><?= Security::e($b['name']) ?></td>
          <td class="small text-secondary"><?= Security::e($b['batch_no'] ?? '—') ?></td>
          <td class="small text-danger"><?= Security::e(date('d M Y', strtotime($b['expiry_date']))) ?></td>
          <td class="small"><?= UnitEngine::describe((int)$b['qty_units'],$upp,$ppc,$b['base_unit'],$b['pack_unit'],$b['case_unit']) ?></td>
          <td class="text-end">₹<?= number_format($cost,2) ?></td>
          <td class="text-end">
            <form method="post" action="/alerts/writeoff" onsubmit="return confirm('Write off this expired batch? Stock will be removed.')">
              <?= $csrfField ?>
              <input type="hidden" name="batch_id" value="<?= (int)$b['id'] ?>">
              <input type="hidden" name="reason" value="expiry">
              <button class="btn btn-sm btn-outline-danger">Write off</button>
            </form>
          </td>
        </tr>
      <?php endforeach; ?>
      <?php if (empty($expired)): ?>
        <tr><td colspan="6" class="text-center text-secondary py-3">No expired stock. </td></tr>
      <?php endif; ?>
      </tbody>
    </table>
  </div>
</div>

<!-- EXPIRING SOON -->
<div class="d-flex justify-content-between align-items-center mt-4 mb-2">
  <h2 class="h6 mb-0 text-warning"><i class="bi bi-clock-history me-1"></i>Expiring within <?= (int)$days ?> days</h2>
  <form method="get" action="/alerts" class="d-flex gap-1 align-items-center">
    <input type="number" name="days" value="<?= (int)$days ?>" min="1" max="365" class="form-control form-control-sm" style="width:80px">
    <button class="btn btn-sm btn-outline-secondary">Set</button>
  </form>
</div>
<div class="card-soft p-0">
  <div class="table-responsive">
    <table class="table table-hover align-middle mb-0">
      <thead><tr><th>Medicine</th><th>Batch</th><th>Expires</th><th>In</th><th>Qty</th><th class="text-end">Cost value</th></tr></thead>
      <tbody>
      <?php foreach ($expiring as $b):
        $upp=(int)$b['units_per_pack']; $ppc=(int)$b['packs_per_case'];
        $cost=UnitEngine::unitPrice((float)$b['purchase_pack_price'],$upp)*(int)$b['qty_units'];
        $du=days_until($b['expiry_date']);
      ?>
        <tr>
          <td class="fw-semibold"><?= Security::e($b['name']) ?></td>
          <td class="small text-secondary"><?= Security::e($b['batch_no'] ?? '—') ?></td>
          <td class="small"><?= Security::e(date('d M Y', strtotime($b['expiry_date']))) ?></td>
          <td><span class="badge <?= $du<=30?'badge-suspended':'badge-active' ?>"><?= $du ?> days</span></td>
          <td class="small"><?= UnitEngine::describe((int)$b['qty_units'],$upp,$ppc,$b['base_unit'],$b['pack_unit'],$b['case_unit']) ?></td>
          <td class="text-end">₹<?= number_format($cost,2) ?></td>
        </tr>
      <?php endforeach; ?>
      <?php if (empty($expiring)): ?>
        <tr><td colspan="6" class="text-center text-secondary py-3">Nothing expiring in this window.</td></tr>
      <?php endif; ?>
      </tbody>
    </table>
  </div>
</div>

<!-- LOW STOCK -->
<h2 class="h6 mt-4 mb-2 text-primary"><i class="bi bi-arrow-down-square me-1"></i>Low stock — consider reordering</h2>
<div class="card-soft p-0">
  <div class="table-responsive">
    <table class="table table-hover align-middle mb-0">
      <thead><tr><th>Medicine</th><th>In stock</th><th>Min level</th><th></th></tr></thead>
      <tbody>
      <?php foreach ($lowStock as $m):
        $upp=(int)$m['units_per_pack']; $ppc=(int)$m['packs_per_case'];
        $stock=(int)$m['stock_units'];
      ?>
        <tr>
          <td class="fw-semibold"><?= Security::e($m['name']) ?></td>
          <td><span class="badge badge-suspended"><?= UnitEngine::describe($stock,$upp,$ppc,$m['base_unit'],$m['pack_unit'],$m['case_unit']) ?></span></td>
          <td class="small text-secondary"><?= (int)$m['min_stock_units'] ?> <?= Security::e($m['base_unit']) ?>s</td>
          <td class="text-end"><a href="/purchases/new" class="btn btn-sm btn-outline-secondary">Reorder</a></td>
        </tr>
      <?php endforeach; ?>
      <?php if (empty($lowStock)): ?>
        <tr><td colspan="4" class="text-center text-secondary py-3">All medicines above their minimum level. </td></tr>
      <?php endif; ?>
      </tbody>
    </table>
  </div>
</div>

<?php require __DIR__ . '/../layouts/footer.php'; ?>
