<?php
use App\Core\Security;
$title = 'Extra Capacity Packages — JentricPharma';
require __DIR__ . '/../layouts/header.php';
$csrfField = '<input type="hidden" name="_csrf" value="'.Security::e($csrf).'">';
$e = $editing ?? [];
function pv($e, $k) { return \App\Core\Security::e((string)($e[$k] ?? '')); }
$planNameById = [];
foreach (($plans ?? []) as $p) { $planNameById[(int)$p['id']] = $p['name']; }
?>

<div class="page-head">
  <a href="/admin/plans" class="small text-secondary text-decoration-none"><i class="bi bi-arrow-left me-1"></i>Capacity Plans</a>
  <h1 class="h4 mt-1 mb-0">Extra Medicine Capacity Packages</h1>
  <p class="text-secondary mb-0">Optional add-ons a pharmacy can be granted on top of its plan's base medicine limit, without a full tier upgrade.</p>
</div>

<?php if (!empty($flash)): ?>
  <div class="alert alert-<?= $flash['type']==='error'?'danger':'success' ?> py-2 small mt-2"><?= Security::e($flash['msg']) ?></div>
<?php endif; ?>
<?php if (!empty($error)): ?>
  <div class="alert alert-danger py-2 small mt-2"><?= Security::e($error) ?></div>
<?php endif; ?>

<div class="card-soft mt-3">
  <p class="fw-semibold mb-3"><i class="bi bi-<?= !empty($e['id'])?'pencil':'plus-circle' ?> me-1"></i><?= !empty($e['id'])?'Edit package':'New package' ?></p>
  <form method="post" action="/admin/addons/save">
    <?= $csrfField ?>
    <?php if (!empty($e['id'])): ?><input type="hidden" name="id" value="<?= (int)$e['id'] ?>"><?php endif; ?>
    <div class="row g-3">
      <div class="col-12 col-md-4"><label class="form-label small">Name *</label>
        <input name="name" class="form-control form-control-sm" required value="<?= pv($e,'name') ?>" placeholder="e.g. +500 medicines"></div>
      <div class="col-6 col-md-3"><label class="form-label small">Extra medicines *</label>
        <input name="extra_medicines" type="number" min="1" class="form-control form-control-sm" required value="<?= pv($e,'extra_medicines') ?>"></div>
      <div class="col-6 col-md-3"><label class="form-label small">Price ₹ *</label>
        <input name="price" type="number" step="0.01" min="0" class="form-control form-control-sm" required value="<?= pv($e,'price') ?>"></div>
      <div class="col-6 col-md-2"><label class="form-label small">Sort order</label>
        <input name="sort_order" type="number" min="0" class="form-control form-control-sm" value="<?= pv($e,'sort_order') ?>"></div>
      <div class="col-12 col-md-6">
        <label class="form-label small">Plan</label>
        <select name="plan_id" class="form-select form-select-sm">
          <option value="">— not assigned yet —</option>
          <?php foreach (($plans ?? []) as $p): ?>
            <option value="<?= (int)$p['id'] ?>" <?= (string)($e['plan_id'] ?? '') === (string)$p['id'] ? 'selected' : '' ?>><?= Security::e($p['name']) ?></option>
          <?php endforeach; ?>
        </select>
        <div class="form-text">A package must be assigned to exactly one plan before its customers can buy it — e.g. only Small Pharmacy customers ever see a package assigned to Small Pharmacy. Left as "not assigned yet", it's hidden from every customer (you can still grant it to a specific pharmacy manually from /admin/subscriptions).</div>
      </div>
      <div class="col-12">
        <div class="form-check form-check-inline">
          <input class="form-check-input" type="checkbox" name="is_active" id="aact" value="1" <?= ($e === [] || !empty($e['is_active']))?'checked':'' ?>>
          <label class="form-check-label small" for="aact">Active (selectable when granting)</label>
        </div>
      </div>
    </div>
    <div class="mt-3 d-flex gap-2">
      <button class="btn btn-sm btn-primary">Save package</button>
      <?php if (!empty($e['id'])): ?><a href="/admin/addons" class="btn btn-sm btn-outline-secondary">Cancel edit</a><?php endif; ?>
    </div>
  </form>
</div>

<h2 class="h6 mt-4 mb-2">All packages</h2>
<div class="card-soft p-0">
  <div class="table-responsive">
    <table class="table table-hover align-middle mb-0">
      <thead><tr><th>Name</th><th>Extra medicines</th><th>Price</th><th>Plan</th><th>Status</th><th></th></tr></thead>
      <tbody>
      <?php foreach ($packages as $p): ?>
        <tr>
          <td class="fw-semibold"><?= Security::e($p['name']) ?></td>
          <td>+<?= (int)$p['extra_medicines'] ?></td>
          <td>₹<?= number_format((float)$p['price'], 2) ?></td>
          <td class="small"><?= !empty($p['plan_id']) ? Security::e($planNameById[(int)$p['plan_id']] ?? '#'.(int)$p['plan_id']) : '<span class="text-danger">Not assigned — hidden from customers</span>' ?></td>
          <td><span class="badge <?= $p['is_active']?'badge-active':'badge-suspended' ?>"><?= $p['is_active']?'Active':'Inactive' ?></span></td>
          <td style="white-space:nowrap">
            <a href="/admin/addons?id=<?= (int)$p['id'] ?>" class="btn btn-sm btn-outline-secondary" title="Edit"><i class="bi bi-pencil"></i></a>
            <form method="post" action="/admin/addons/status" class="d-inline">
              <?= $csrfField ?>
              <input type="hidden" name="id" value="<?= (int)$p['id'] ?>">
              <input type="hidden" name="active" value="<?= $p['is_active']?'0':'1' ?>">
              <button class="btn btn-sm <?= $p['is_active']?'btn-outline-danger':'btn-outline-success' ?>"><?= $p['is_active']?'Deactivate':'Activate' ?></button>
            </form>
          </td>
        </tr>
      <?php endforeach; ?>
      <?php if (empty($packages)): ?>
        <tr><td colspan="6" class="text-center text-secondary py-4">No packages yet.</td></tr>
      <?php endif; ?>
      </tbody>
    </table>
  </div>
</div>

<?php require __DIR__ . '/../layouts/footer.php'; ?>
