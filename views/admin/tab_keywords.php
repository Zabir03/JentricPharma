<?php
use App\Core\Security;
$title = 'Dashboard Tab Keywords — JentricPharma';
require __DIR__ . '/../layouts/header.php';
$csrfField = '<input type="hidden" name="_csrf" value="'.Security::e($csrf).'">';
$e = $editing ?? [];
function pv($e, $k) { return \App\Core\Security::e((string)($e[$k] ?? '')); }
?>

<div class="page-head">
  <h1 class="h4 mb-1">Dashboard Tab Keywords</h1>
  <p class="text-secondary mb-0">The short keyword badge shown next to each tab in the pharmacy dashboard sidebar, so customers immediately understand what it's for. Changes apply everywhere instantly — no code changes needed.</p>
</div>

<?php if (!empty($flash)): ?>
  <div class="alert alert-<?= $flash['type']==='error'?'danger':'success' ?> py-2 small mt-2"><?= Security::e($flash['msg']) ?></div>
<?php endif; ?>
<?php if (!empty($error)): ?>
  <div class="alert alert-danger py-2 small mt-2"><?= Security::e($error) ?></div>
<?php endif; ?>

<div class="card-soft mt-3">
  <p class="fw-semibold mb-3"><i class="bi bi-<?= !empty($e['id'])?'pencil':'plus-circle' ?> me-1"></i><?= !empty($e['id'])?'Edit keyword':'New keyword' ?></p>
  <form method="post" action="/admin/tab-keywords/save">
    <?= $csrfField ?>
    <?php if (!empty($e['id'])): ?><input type="hidden" name="id" value="<?= (int)$e['id'] ?>"><?php endif; ?>
    <div class="row g-3">
      <div class="col-12 col-md-4"><label class="form-label small">Tab key *</label>
        <input name="tab_key" class="form-control form-control-sm" required value="<?= pv($e,'tab_key') ?>" placeholder="e.g. medicines" <?= !empty($e['id'])?'readonly':'' ?>>
        <div class="form-text small">Stable identifier matching the sidebar tab — leave as-is for existing tabs.</div>
      </div>
      <div class="col-12 col-md-4"><label class="form-label small">Keyword / label *</label>
        <input name="label" class="form-control form-control-sm" required maxlength="60" value="<?= pv($e,'label') ?>" placeholder="e.g. Inventory"></div>
      <div class="col-6 col-md-2"><label class="form-label small">Sort order</label>
        <input name="sort_order" type="number" min="0" class="form-control form-control-sm" value="<?= pv($e,'sort_order') ?>"></div>
      <div class="col-6 col-md-2 d-flex align-items-end">
        <div class="form-check">
          <input class="form-check-input" type="checkbox" name="is_active" id="tkact" value="1" <?= ($e === [] || !empty($e['is_active']))?'checked':'' ?>>
          <label class="form-check-label small" for="tkact">Show badge</label>
        </div>
      </div>
    </div>
    <div class="mt-3 d-flex gap-2">
      <button class="btn btn-sm btn-primary">Save keyword</button>
      <?php if (!empty($e['id'])): ?><a href="/admin/tab-keywords" class="btn btn-sm btn-outline-secondary">Cancel edit</a><?php endif; ?>
    </div>
  </form>
</div>

<h2 class="h6 mt-4 mb-2">All tabs</h2>
<div class="card-soft p-0">
  <div class="table-responsive">
    <table class="table table-hover align-middle mb-0">
      <thead><tr><th>Tab key</th><th>Keyword</th><th>Preview</th><th>Status</th><th></th></tr></thead>
      <tbody>
      <?php foreach ($rows as $r): ?>
        <tr>
          <td><code class="small"><?= Security::e($r['tab_key']) ?></code></td>
          <td class="fw-semibold"><?= Security::e($r['label']) ?></td>
          <td><span class="badge bg-light text-secondary border fw-normal" style="font-size:.7rem"><?= Security::e($r['label']) ?></span></td>
          <td><span class="badge <?= $r['is_active']?'badge-active':'badge-suspended' ?>"><?= $r['is_active']?'Shown':'Hidden' ?></span></td>
          <td style="white-space:nowrap">
            <a href="/admin/tab-keywords?id=<?= (int)$r['id'] ?>" class="btn btn-sm btn-outline-secondary" title="Edit"><i class="bi bi-pencil"></i></a>
            <form method="post" action="/admin/tab-keywords/status" class="d-inline">
              <?= $csrfField ?>
              <input type="hidden" name="id" value="<?= (int)$r['id'] ?>">
              <input type="hidden" name="active" value="<?= $r['is_active']?'0':'1' ?>">
              <button class="btn btn-sm <?= $r['is_active']?'btn-outline-danger':'btn-outline-success' ?>"><?= $r['is_active']?'Hide':'Show' ?></button>
            </form>
          </td>
        </tr>
      <?php endforeach; ?>
      <?php if (empty($rows)): ?>
        <tr><td colspan="5" class="text-center text-secondary py-4">No keywords yet.</td></tr>
      <?php endif; ?>
      </tbody>
    </table>
  </div>
</div>

<?php require __DIR__ . '/../layouts/footer.php'; ?>
