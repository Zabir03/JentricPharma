<?php
use App\Core\Security;
$title = 'Keyboard Shortcuts — JentricPharma';
require __DIR__ . '/../layouts/header.php';
$csrfField = '<input type="hidden" name="_csrf" value="'.Security::e($csrf).'">';
$e = $editing ?? [];
function pv($e, $k) { return \App\Core\Security::e((string)($e[$k] ?? '')); }
function scopeLabel($s) { return ['customer'=>'Customer dashboard','admin'=>'Admin dashboard','both'=>'Both dashboards'][$s] ?? $s; }
?>

<div class="page-head">
  <h1 class="h4 mb-1">Keyboard Shortcuts</h1>
  <p class="text-secondary mb-0">Press <kbd>g</kbd> then a letter to jump to any tab. Shortcuts never use Ctrl/Alt/Cmd, so they can't clash with browser or system shortcuts. Changes apply the next time a page loads — no code changes needed.</p>
</div>

<?php if (!empty($flash)): ?>
  <div class="alert alert-<?= $flash['type']==='error'?'danger':'success' ?> py-2 small mt-2"><?= Security::e($flash['msg']) ?></div>
<?php endif; ?>
<?php if (!empty($error)): ?>
  <div class="alert alert-danger py-2 small mt-2"><?= Security::e($error) ?></div>
<?php endif; ?>

<div class="card-soft mt-3">
  <p class="fw-semibold mb-3"><i class="bi bi-<?= !empty($e['id'])?'pencil':'plus-circle' ?> me-1"></i><?= !empty($e['id'])?'Edit shortcut':'New shortcut' ?></p>
  <form method="post" action="/admin/shortcuts/save">
    <?= $csrfField ?>
    <?php if (!empty($e['id'])): ?><input type="hidden" name="id" value="<?= (int)$e['id'] ?>"><?php endif; ?>
    <div class="row g-3">
      <div class="col-12 col-md-3"><label class="form-label small">Tab key *</label>
        <input name="tab_key" class="form-control form-control-sm" required value="<?= pv($e,'tab_key') ?>" placeholder="e.g. medicines" <?= !empty($e['id'])?'readonly':'' ?>>
        <div class="form-text small">Stable identifier — leave as-is for existing tabs.</div>
      </div>
      <div class="col-6 col-md-3"><label class="form-label small">Label *</label>
        <input name="label" class="form-control form-control-sm" required maxlength="60" value="<?= pv($e,'label') ?>" placeholder="e.g. Medicines"></div>
      <div class="col-6 col-md-2"><label class="form-label small">Shortcut *</label>
        <input name="shortcut_key" class="form-control form-control-sm" required pattern="g [a-z0-9]" maxlength="3"
               value="<?= pv($e,'shortcut_key') ?>" placeholder="g m" style="text-transform:lowercase">
        <div class="form-text small">'g' + one letter/digit only.</div>
      </div>
      <div class="col-12 col-md-4"><label class="form-label small">Destination path *</label>
        <input name="href" class="form-control form-control-sm" required value="<?= pv($e,'href') ?>" placeholder="/medicines"></div>

      <div class="col-12"><label class="form-label small">Description *</label>
        <input name="description" class="form-control form-control-sm" required maxlength="255" value="<?= pv($e,'description') ?>" placeholder="e.g. Open Medicines to manage your inventory and stock.">
        <div class="form-text small">Shown to customers on the dashboard instead of the raw key combo — explain what the shortcut does in plain language.</div>
      </div>

      <div class="col-6 col-md-3"><label class="form-label small">Dashboard *</label>
        <select name="scope" class="form-select form-select-sm">
          <?php foreach (['customer','admin','both'] as $s): ?>
            <option value="<?= $s ?>" <?= (($e['scope'] ?? 'customer')===$s)?'selected':'' ?>><?= scopeLabel($s) ?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <div class="col-6 col-md-2"><label class="form-label small">Sort order</label>
        <input name="sort_order" type="number" min="0" class="form-control form-control-sm" value="<?= pv($e,'sort_order') ?>"></div>
      <div class="col-12 col-md-3 d-flex align-items-end">
        <div class="form-check">
          <input class="form-check-input" type="checkbox" name="is_active" id="scact" value="1" <?= ($e === [] || !empty($e['is_active']))?'checked':'' ?>>
          <label class="form-check-label small" for="scact">Enabled</label>
        </div>
      </div>
    </div>
    <div class="mt-3 d-flex gap-2">
      <button class="btn btn-sm btn-primary">Save shortcut</button>
      <?php if (!empty($e['id'])): ?><a href="/admin/shortcuts" class="btn btn-sm btn-outline-secondary">Cancel edit</a><?php endif; ?>
    </div>
  </form>
</div>

<h2 class="h6 mt-4 mb-2">All shortcuts</h2>
<div class="card-soft p-0">
  <div class="table-responsive">
    <table class="table table-hover align-middle mb-0">
      <thead><tr><th>Tab key</th><th>Label</th><th>Shortcut</th><th>Description</th><th>Destination</th><th>Dashboard</th><th>Status</th><th></th></tr></thead>
      <tbody>
      <?php foreach ($rows as $r): ?>
        <tr>
          <td><code class="small"><?= Security::e($r['tab_key']) ?></code></td>
          <td class="fw-semibold"><?= Security::e($r['label']) ?></td>
          <td><kbd><?= Security::e(explode(' ', $r['shortcut_key'])[0]) ?></kbd> <kbd><?= Security::e(explode(' ', $r['shortcut_key'])[1] ?? '') ?></kbd></td>
          <td class="small text-secondary" style="max-width:240px"><?= Security::e($r['description'] ?? '') ?></td>
          <td class="small text-secondary"><?= Security::e($r['href']) ?></td>
          <td class="small"><?= scopeLabel($r['scope']) ?></td>
          <td><span class="badge <?= $r['is_active']?'badge-active':'badge-suspended' ?>"><?= $r['is_active']?'Enabled':'Disabled' ?></span></td>
          <td style="white-space:nowrap">
            <a href="/admin/shortcuts?id=<?= (int)$r['id'] ?>" class="btn btn-sm btn-outline-secondary" title="Edit"><i class="bi bi-pencil"></i></a>
            <form method="post" action="/admin/shortcuts/status" class="d-inline">
              <?= $csrfField ?>
              <input type="hidden" name="id" value="<?= (int)$r['id'] ?>">
              <input type="hidden" name="active" value="<?= $r['is_active']?'0':'1' ?>">
              <button class="btn btn-sm <?= $r['is_active']?'btn-outline-danger':'btn-outline-success' ?>"><?= $r['is_active']?'Disable':'Enable' ?></button>
            </form>
          </td>
        </tr>
      <?php endforeach; ?>
      <?php if (empty($rows)): ?>
        <tr><td colspan="8" class="text-center text-secondary py-4">No shortcuts yet.</td></tr>
      <?php endif; ?>
      </tbody>
    </table>
  </div>
</div>

<?php require __DIR__ . '/../layouts/footer.php'; ?>
