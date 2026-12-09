<?php
use App\Core\Security;
$title = 'Feature Catalog — JentricPharma';
require __DIR__ . '/../layouts/header.php';
$csrfField = '<input type="hidden" name="_csrf" value="'.Security::e($csrf).'">';
$e = $editing ?? [];
function pv($e, $k) { return \App\Core\Security::e((string)($e[$k] ?? '')); }
$categories = ['essential' => 'Essential', 'standard' => 'Standard', 'advanced' => 'Advanced', 'professional' => 'Professional'];
?>

<div class="page-head">
  <a href="/admin/plans" class="small text-secondary text-decoration-none"><i class="bi bi-arrow-left me-1"></i>Capacity Plans</a>
  <h1 class="h4 mt-1 mb-0">Feature Catalog</h1>
  <p class="text-secondary mb-0">The permission keys the platform enforces (e.g. <code>inventory.create</code>, <code>reports.advanced</code>). Assign these to plans in <a href="/admin/plans">Capacity Plans</a> → Features.</p>
</div>

<?php if (!empty($flash)): ?>
  <div class="alert alert-<?= $flash['type']==='error'?'danger':'success' ?> py-2 small mt-2"><?= Security::e($flash['msg']) ?></div>
<?php endif; ?>
<?php if (!empty($error)): ?>
  <div class="alert alert-danger py-2 small mt-2"><?= Security::e($error) ?></div>
<?php endif; ?>

<div class="card-soft mt-3">
  <p class="fw-semibold mb-3"><i class="bi bi-<?= !empty($e['id'])?'pencil':'plus-circle' ?> me-1"></i><?= !empty($e['id'])?'Edit feature':'New feature' ?></p>
  <form method="post" action="/admin/features/save">
    <?= $csrfField ?>
    <?php if (!empty($e['id'])): ?><input type="hidden" name="id" value="<?= (int)$e['id'] ?>"><?php endif; ?>
    <div class="row g-3">
      <div class="col-6 col-md-3"><label class="form-label small">Key *</label>
        <input name="key" class="form-control form-control-sm" required value="<?= pv($e,'key') ?>" placeholder="e.g. inventory.create"></div>
      <div class="col-6 col-md-3"><label class="form-label small">Name *</label>
        <input name="name" class="form-control form-control-sm" required value="<?= pv($e,'name') ?>" placeholder="e.g. Add medicines"></div>
      <div class="col-12 col-md-4"><label class="form-label small">Description</label>
        <input name="description" class="form-control form-control-sm" value="<?= pv($e,'description') ?>"></div>
      <div class="col-6 col-md-2"><label class="form-label small">Category</label>
        <select name="category" class="form-select form-select-sm">
          <?php foreach ($categories as $val => $label): ?>
            <option value="<?= $val ?>" <?= ($e['category'] ?? 'standard')===$val?'selected':'' ?>><?= $label ?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <div class="col-12">
        <div class="form-check form-check-inline">
          <input class="form-check-input" type="checkbox" name="is_active" id="fact" value="1" <?= ($e === [] || !empty($e['is_active']))?'checked':'' ?>>
          <label class="form-check-label small" for="fact">Active</label>
        </div>
      </div>
    </div>
    <div class="mt-3 d-flex gap-2">
      <button class="btn btn-sm btn-primary">Save feature</button>
      <?php if (!empty($e['id'])): ?><a href="/admin/features" class="btn btn-sm btn-outline-secondary">Cancel edit</a><?php endif; ?>
    </div>
  </form>
</div>

<h2 class="h6 mt-4 mb-2">All features</h2>
<div class="card-soft p-0">
  <div class="table-responsive">
    <table class="table table-hover align-middle mb-0">
      <thead><tr><th>Key</th><th>Name</th><th>Category</th><th>Status</th><th></th></tr></thead>
      <tbody>
      <?php foreach ($features as $f): ?>
        <tr>
          <td><code><?= Security::e($f['key']) ?></code></td>
          <td><?= Security::e($f['name']) ?><?php if (!empty($f['description'])): ?><div class="small text-secondary"><?= Security::e($f['description']) ?></div><?php endif; ?></td>
          <td class="text-capitalize small"><?= Security::e($f['category']) ?></td>
          <td><span class="badge <?= $f['is_active']?'badge-active':'badge-suspended' ?>"><?= $f['is_active']?'Active':'Inactive' ?></span></td>
          <td style="white-space:nowrap">
            <a href="/admin/features?id=<?= (int)$f['id'] ?>" class="btn btn-sm btn-outline-secondary" title="Edit"><i class="bi bi-pencil"></i></a>
            <form method="post" action="/admin/features/status" class="d-inline">
              <?= $csrfField ?>
              <input type="hidden" name="id" value="<?= (int)$f['id'] ?>">
              <input type="hidden" name="active" value="<?= $f['is_active']?'0':'1' ?>">
              <button class="btn btn-sm <?= $f['is_active']?'btn-outline-danger':'btn-outline-success' ?>"><?= $f['is_active']?'Deactivate':'Activate' ?></button>
            </form>
          </td>
        </tr>
      <?php endforeach; ?>
      <?php if (empty($features)): ?>
        <tr><td colspan="5" class="text-center text-secondary py-4">No features yet.</td></tr>
      <?php endif; ?>
      </tbody>
    </table>
  </div>
</div>

<?php require __DIR__ . '/../layouts/footer.php'; ?>
