<?php
use App\Core\Security;
$title = 'Features — ' . Security::e($plan['name']);
require __DIR__ . '/../layouts/header.php';
$csrfField = '<input type="hidden" name="_csrf" value="'.Security::e($csrf).'">';
$byCategory = [];
foreach ($features as $f) {
    $byCategory[$f['category']][] = $f;
}
$categoryLabels = ['essential' => 'Essential', 'standard' => 'Standard', 'advanced' => 'Advanced', 'professional' => 'Professional'];
?>

<div class="page-head">
  <a href="/admin/plans" class="small text-secondary text-decoration-none"><i class="bi bi-arrow-left me-1"></i>Capacity Plans</a>
  <h1 class="h4 mt-1 mb-0">Features — <?= Security::e($plan['name']) ?></h1>
  <p class="text-secondary mb-0">Check what this plan includes. Unchecking a feature blocks it immediately for every pharmacy on this plan — the upgrade message points them to <code>/subscription</code>.</p>
</div>

<?php if (!empty($flash)): ?>
  <div class="alert alert-<?= $flash['type']==='error'?'danger':'success' ?> py-2 small mt-2"><?= Security::e($flash['msg']) ?></div>
<?php endif; ?>

<form method="post" action="/admin/plan-features/save" class="card-soft mt-3">
  <?= $csrfField ?>
  <input type="hidden" name="plan_id" value="<?= (int)$plan['id'] ?>">
  <?php foreach ($categoryLabels as $catKey => $catLabel): if (empty($byCategory[$catKey])) continue; ?>
    <p class="fw-semibold small text-uppercase text-secondary mt-3 mb-2"><?= $catLabel ?></p>
    <div class="row g-2 mb-2">
      <?php foreach ($byCategory[$catKey] as $f): ?>
        <div class="col-12 col-md-6">
          <div class="form-check">
            <input class="form-check-input" type="checkbox" name="feature_ids[]" value="<?= (int)$f['id'] ?>"
                   id="feat<?= (int)$f['id'] ?>" <?= in_array($f['key'], $assigned, true) ? 'checked' : '' ?>>
            <label class="form-check-label small" for="feat<?= (int)$f['id'] ?>">
              <?= Security::e($f['name']) ?> <code class="text-secondary"><?= Security::e($f['key']) ?></code>
              <?php if (!empty($f['description'])): ?><span class="d-block text-secondary"><?= Security::e($f['description']) ?></span><?php endif; ?>
            </label>
          </div>
        </div>
      <?php endforeach; ?>
    </div>
  <?php endforeach; ?>
  <?php if (empty($features)): ?>
    <p class="text-secondary small mb-0">No active features in the catalog yet. Add some in <a href="/admin/features">Feature Catalog</a>.</p>
  <?php endif; ?>
  <div class="mt-3">
    <button class="btn btn-sm btn-primary">Save features for this plan</button>
  </div>
</form>

<?php require __DIR__ . '/../layouts/footer.php'; ?>
