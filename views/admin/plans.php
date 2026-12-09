<?php
use App\Core\Security;
use App\Core\PlanPricing;
$title = 'Capacity Plans — JentricPharma';
require __DIR__ . '/../layouts/header.php';
$csrfField = '<input type="hidden" name="_csrf" value="'.Security::e($csrf).'">';
$e = $editing ?? [];
$featureNames = $featureNames ?? [];
function pv($e, $k) { return \App\Core\Security::e((string)($e[$k] ?? '')); }
?>

<div class="page-head d-flex flex-wrap gap-2 justify-content-between align-items-center">
  <div>
    <h1 class="h4 mb-1">Capacity Plans</h1>
    <p class="text-secondary mb-0">Demo / Small / Medium / Professional tiers — limits and features pharmacies get, fully editable here. No code changes needed to adjust a limit.</p>
  </div>
  <div class="d-flex gap-2">
    <a href="/admin/features" class="btn btn-sm btn-outline-secondary"><i class="bi bi-toggles me-1"></i>Feature Catalog</a>
    <a href="/admin/addons" class="btn btn-sm btn-outline-secondary"><i class="bi bi-plus-square me-1"></i>Extra Capacity Packages</a>
  </div>
</div>

<?php if (!empty($flash)): ?>
  <div class="alert alert-<?= $flash['type']==='error'?'danger':'success' ?> py-2 small mt-2"><?= Security::e($flash['msg']) ?></div>
<?php endif; ?>
<?php if (!empty($error)): ?>
  <div class="alert alert-danger py-2 small mt-2"><?= Security::e($error) ?></div>
<?php endif; ?>

<!-- Create / edit a plan -->
<div class="card-soft mt-3">
  <p class="fw-semibold mb-3"><i class="bi bi-<?= !empty($e['id'])?'pencil':'plus-circle' ?> me-1"></i><?= !empty($e['id'])?'Edit plan':'New plan' ?></p>
  <form method="post" action="/admin/plans/save">
    <?= $csrfField ?>
    <?php if (!empty($e['id'])): ?><input type="hidden" name="id" value="<?= (int)$e['id'] ?>"><?php endif; ?>
    <div class="row g-3">
      <div class="col-6 col-md-3"><label class="form-label small">Code *</label>
        <input name="code" class="form-control form-control-sm" required value="<?= pv($e,'code') ?>" placeholder="e.g. small"></div>
      <div class="col-6 col-md-3"><label class="form-label small">Display name *</label>
        <input name="name" class="form-control form-control-sm" required value="<?= pv($e,'name') ?>" placeholder="e.g. Small Pharmacy"></div>
      <div class="col-12 col-md-6"><label class="form-label small">Description</label>
        <input name="description" class="form-control form-control-sm" value="<?= pv($e,'description') ?>"></div>

      <div class="col-6 col-md-3"><label class="form-label small">Medicine limit <span class="text-secondary">(blank = unlimited)</span></label>
        <input name="medicine_limit" type="number" min="0" class="form-control form-control-sm" value="<?= pv($e,'medicine_limit') ?>"></div>
      <div class="col-6 col-md-3"><label class="form-label small">User limit</label>
        <input name="user_limit" type="number" min="0" class="form-control form-control-sm" value="<?= pv($e,'user_limit') ?>"></div>
      <div class="col-6 col-md-3"><label class="form-label small">Invoices / month</label>
        <input name="invoice_monthly_limit" type="number" min="0" class="form-control form-control-sm" value="<?= pv($e,'invoice_monthly_limit') ?>"></div>
      <div class="col-6 col-md-3"><label class="form-label small">Exports / month</label>
        <input name="export_monthly_limit" type="number" min="0" class="form-control form-control-sm" value="<?= pv($e,'export_monthly_limit') ?>"></div>

      <div class="col-6 col-md-3"><label class="form-label small">Duration (days) <span class="text-secondary">(trial only)</span></label>
        <input name="duration_days" type="number" min="0" class="form-control form-control-sm" value="<?= pv($e,'duration_days') ?>"></div>
      <div class="col-6 col-md-3"><label class="form-label small">Sort order</label>
        <input name="sort_order" type="number" min="0" class="form-control form-control-sm" value="<?= pv($e,'sort_order') ?>"></div>
      <div class="col-6 col-md-3"><label class="form-label small">Support level <span class="text-secondary">(display text)</span></label>
        <input name="support_level" class="form-control form-control-sm" value="<?= pv($e,'support_level') ?>" placeholder="e.g. Priority support"></div>

      <!-- Pricing & discounts — monthly and yearly are fully independent.
           The original price is what's charged unless that cycle's discount is
           switched on. The server re-validates and re-calculates everything on save. -->
      <div class="col-12"><p class="fw-semibold small mb-0 mt-1">Pricing &amp; discounts <span class="text-secondary fw-normal">(prices include GST; leave a price blank if this plan isn't sold for that cycle)</span></p></div>
      <?php foreach (['monthly' => 'month', 'yearly' => 'year'] as $cyc => $unit): $Cyc = ucfirst($cyc); ?>
      <div class="col-12 col-md-6">
        <div class="border rounded-3 p-3 h-100 price-cycle" data-cycle="<?= $cyc ?>" data-unit="<?= $unit ?>">
          <div class="fw-semibold small mb-2"><?= $Cyc ?></div>
          <div class="row g-2">
            <div class="col-6"><label class="form-label small">Original price / <?= $unit ?> ₹</label>
              <input name="price_<?= $cyc ?>" type="number" step="0.01" min="0" class="form-control form-control-sm js-orig" value="<?= pv($e,'price_' . $cyc) ?>"></div>
            <div class="col-6"><label class="form-label small">Discounted price / <?= $unit ?> ₹</label>
              <input name="discount_price_<?= $cyc ?>" type="number" step="0.01" min="0" class="form-control form-control-sm js-disc" value="<?= pv($e,'discount_price_' . $cyc) ?>"></div>
            <div class="col-12">
              <div class="form-check form-switch">
                <input class="form-check-input js-on" type="checkbox" role="switch" name="discount_<?= $cyc ?>_enabled" id="disc_<?= $cyc ?>" value="1" <?= !empty($e['discount_' . $cyc . '_enabled']) ? 'checked' : '' ?>>
                <label class="form-check-label small" for="disc_<?= $cyc ?>">Enable <?= $cyc ?> discount</label>
              </div>
            </div>
          </div>
          <div class="small mt-2 js-preview text-secondary" aria-live="polite"></div>
        </div>
      </div>
      <?php endforeach; ?>

      <div class="col-12">
        <div class="form-check form-check-inline">
          <input class="form-check-input" type="checkbox" name="is_active" id="fact" value="1" <?= ($e === [] || !empty($e['is_active']))?'checked':'' ?>>
          <label class="form-check-label small" for="fact">Active (assignable to pharmacies)</label>
        </div>
        <div class="form-check form-check-inline">
          <input class="form-check-input" type="checkbox" name="is_featured" id="ffeat" value="1" <?= !empty($e['is_featured'])?'checked':'' ?>>
          <label class="form-check-label small" for="ffeat">Featured ("Most Popular" badge on pricing page)</label>
        </div>
      </div>
    </div>
    <div class="mt-3 d-flex gap-2">
      <button class="btn btn-sm btn-primary">Save plan</button>
      <?php if (!empty($e['id'])): ?><a href="/admin/plans" class="btn btn-sm btn-outline-secondary">Cancel edit</a><?php endif; ?>
    </div>
    <p class="text-secondary small mt-3 mb-0">Feature access (which modules/exports/reports this plan includes) is managed separately on <a href="/admin/plan-features">Plan Features</a> — capacity limits and pricing live here.</p>
  </form>
</div>

<!-- Existing plans -->
<h2 class="h6 mt-4 mb-2">All plans</h2>
<div class="card-soft p-0">
  <div class="table-responsive">
    <table class="table table-hover align-middle mb-0">
      <thead><tr><th>Plan</th><th>Monthly</th><th>Yearly</th><th>Medicines</th><th>Users</th><th>Invoices/mo</th><th>Exports/mo</th><th>Duration</th><th>Features</th><th>Status</th><th></th></tr></thead>
      <tbody>
      <?php foreach ($plans as $p): $names = $featureNames[(int)$p['id']] ?? []; ?>
        <tr>
          <td><div class="fw-semibold"><?= Security::e($p['name']) ?></div><code class="small text-secondary"><?= Security::e($p['code']) ?></code></td>
          <?php foreach (PlanPricing::CYCLES as $cyc): $pp = PlanPricing::forCycle($p, $cyc); ?>
            <td class="small text-nowrap">
              <?php if ($pp['original'] === null): ?>
                <span class="text-secondary">—</span>
              <?php elseif ($pp['discount_active']): ?>
                <s class="text-secondary"><?= Security::e(PlanPricing::money($pp['original'])) ?></s>
                <span class="fw-semibold"><?= Security::e(PlanPricing::money($pp['payable'])) ?></span>
                <div><span class="badge bg-success-subtle text-success-emphasis"><?= Security::e(PlanPricing::percentLabel($pp['percent'])) ?> off</span>
                  <span class="text-secondary">save <?= Security::e(PlanPricing::money($pp['savings'])) ?></span></div>
              <?php else: ?>
                <?= Security::e(PlanPricing::money($pp['original'])) ?>
                <?php if (!empty($p['discount_' . $cyc . '_enabled'])): ?><div class="text-warning-emphasis">discount on but not applied</div><?php endif; ?>
              <?php endif; ?>
            </td>
          <?php endforeach; ?>
          <td><?= $p['medicine_limit'] !== null ? (int)$p['medicine_limit'] : '∞' ?></td>
          <td><?= $p['user_limit'] !== null ? (int)$p['user_limit'] : '∞' ?></td>
          <td><?= $p['invoice_monthly_limit'] !== null ? (int)$p['invoice_monthly_limit'] : '∞' ?></td>
          <td><?= $p['export_monthly_limit'] !== null ? (int)$p['export_monthly_limit'] : '∞' ?></td>
          <td><?= $p['duration_days'] !== null ? (int)$p['duration_days'] . 'd' : '—' ?></td>
          <td class="small text-secondary">
            <?= $names ? Security::e(implode(', ', $names)) : '—' ?>
          </td>
          <td><span class="badge <?= $p['is_active']?'badge-active':'badge-suspended' ?>"><?= $p['is_active']?'Active':'Inactive' ?></span></td>
          <td style="white-space:nowrap">
            <a href="/admin/plans?id=<?= (int)$p['id'] ?>" class="btn btn-sm btn-outline-secondary" title="Edit"><i class="bi bi-pencil"></i></a>
            <a href="/admin/plan-features?plan_id=<?= (int)$p['id'] ?>" class="btn btn-sm btn-outline-secondary" title="Features"><i class="bi bi-toggles"></i></a>
            <form method="post" action="/admin/plans/status" class="d-inline">
              <?= $csrfField ?>
              <input type="hidden" name="id" value="<?= (int)$p['id'] ?>">
              <input type="hidden" name="active" value="<?= $p['is_active']?'0':'1' ?>">
              <button class="btn btn-sm <?= $p['is_active']?'btn-outline-danger':'btn-outline-success' ?>"><?= $p['is_active']?'Deactivate':'Activate' ?></button>
            </form>
          </td>
        </tr>
      <?php endforeach; ?>
      <?php if (empty($plans)): ?>
        <tr><td colspan="11" class="text-center text-secondary py-4">No plans yet.</td></tr>
      <?php endif; ?>
      </tbody>
    </table>
  </div>
</div>

<script>
// Live preview of each cycle's discount — mirrors App\Core\PlanPricing
// (the server recalculates and re-validates everything on save).
(function () {
  var MIN = <?= json_encode(PlanPricing::MIN_CHARGE) ?>;
  function money(n) {
    n = Math.round(n * 100) / 100;
    return '₹' + n.toLocaleString('en-IN', { minimumFractionDigits: n % 1 === 0 ? 0 : 2, maximumFractionDigits: 2 });
  }
  function pct(n) { return String(Math.round(n * 100) / 100) + '%'; }
  function num(el) { var v = el.value.trim(); return v === '' || isNaN(v) ? null : Math.round(parseFloat(v) * 100) / 100; }
  document.querySelectorAll('.price-cycle').forEach(function (box) {
    var orig = box.querySelector('.js-orig'), disc = box.querySelector('.js-disc'),
        on = box.querySelector('.js-on'), out = box.querySelector('.js-preview'), unit = box.getAttribute('data-unit');
    function render() {
      var o = num(orig), d = num(disc), msg = '', cls = 'text-secondary';
      if (o === null) {
        msg = 'Not sold ' + (unit === 'year' ? 'yearly' : 'monthly') + ' (no price set).';
      } else if (!on.checked) {
        msg = 'Customer pays ' + money(o) + '/' + unit + ' (no discount).';
      } else if (o <= 0) {
        msg = 'A discount needs an original price above ₹0.'; cls = 'text-danger';
      } else if (d === null) {
        msg = 'Enter the discounted price.'; cls = 'text-danger';
      } else if (d >= o) {
        msg = 'Discounted price must be lower than ' + money(o) + '.'; cls = 'text-danger';
      } else if (d < MIN) {
        msg = 'Discounted price must be at least ' + money(MIN) + '.'; cls = 'text-danger';
      } else {
        var save = Math.round((o - d) * 100) / 100;
        msg = 'Customer pays <b>' + money(d) + '/' + unit + '</b> instead of <s>' + money(o) + '</s> — save '
            + pct(save / o * 100) + ', ' + money(save) + ' per ' + unit + '.';
        cls = 'text-success-emphasis';
      }
      out.className = 'small mt-2 js-preview ' + cls;
      out.innerHTML = msg;
    }
    [orig, disc].forEach(function (el) { el.addEventListener('input', render); });
    on.addEventListener('change', render);
    render();
  });
})();
</script>

<?php require __DIR__ . '/../layouts/footer.php'; ?>
