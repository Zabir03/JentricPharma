<?php use App\Core\Security; $e=$editing ?? [];
$title=($e?'Edit':'Add').' staff — JentricPharma';
function sv($e,$k){ return Security::e((string)($e[$k] ?? '')); }
$cur = $currentPerms ?? [];
require __DIR__ . '/../layouts/header.php'; ?>

<div class="page-head">
  <a href="/staff" class="small text-secondary text-decoration-none"><i class="bi bi-arrow-left me-1"></i>Staff</a>
  <h1 class="h4 mt-1 mb-0"><?= $e ? 'Edit staff member' : 'Add staff member' ?></h1>
</div>

<?php if (!empty($error)): ?><div class="alert alert-danger py-2 small mt-3"><?= Security::e($error) ?></div><?php endif; ?>

<form method="post" action="/staff/save" class="card-soft mt-3" style="max-width:620px">
  <input type="hidden" name="_csrf" value="<?= Security::e($csrf) ?>">
  <?php if (!empty($e['id'])): ?><input type="hidden" name="id" value="<?= (int)$e['id'] ?>"><?php endif; ?>

  <div class="row g-3">
    <div class="col-12 col-md-6"><label class="form-label small">Full name *</label>
      <input name="name" class="form-control" required value="<?= sv($e,'name') ?>"></div>
    <div class="col-12 col-md-6"><label class="form-label small">Phone</label>
      <input name="phone" class="form-control" value="<?= sv($e,'phone') ?>"></div>
    <div class="col-12 col-md-6"><label class="form-label small">Login email *</label>
      <?php if (!empty($e['email_verified_at'])): ?>
        <input type="email" class="form-control bg-body-tertiary" value="<?= sv($e,'email') ?>" readonly aria-describedby="emailLockNote">
        <div class="form-text" id="emailLockNote"><i class="bi bi-lock-fill me-1"></i>Verified — this email address is permanent and cannot be changed.</div>
      <?php else: ?>
        <input name="email" type="email" class="form-control" required value="<?= sv($e,'email') ?>">
        <div class="form-text"><?= $e ? 'Not verified yet — you can still correct it. It locks once the staff member verifies it.' : 'The staff member must verify this address with a code at first sign-in. After that it cannot be changed.' ?></div>
      <?php endif; ?>
    </div>
    <div class="col-12 col-md-6">
      <label class="form-label small"><?= $e ? 'Password' : 'Password *' ?></label>
      <?php if ($e): ?>
        <input class="form-control" value="••••••••" disabled>
        <div class="form-text">Use the key icon on the staff list to reset.</div>
      <?php else: ?>
        <input name="password" type="text" minlength="8" class="form-control" required placeholder="min 8 characters">
      <?php endif; ?>
    </div>
  </div>

  <hr class="my-4">

  <label class="form-label fw-semibold">Access permissions</label>
  <p class="small text-secondary">Pick a preset to start, then fine-tune. Reports &amp; profit stay owner-only.</p>

  <div class="d-flex gap-2 mb-3 flex-wrap">
    <button type="button" class="btn btn-sm btn-outline-primary" onclick="applyPreset(['pos','inventory'])">Pharmacist (POS + Inventory)</button>
    <button type="button" class="btn btn-sm btn-outline-secondary" onclick="applyPreset(['pos'])">Cashier (POS only)</button>
    <button type="button" class="btn btn-sm btn-outline-secondary" onclick="applyPreset(['pos','inventory','purchases'])">Full access</button>
    <button type="button" class="btn btn-sm btn-outline-secondary" onclick="applyPreset([])">Clear</button>
  </div>

  <div class="row g-2">
    <?php foreach ($areas as $key => $label): ?>
      <div class="col-12 col-md-6">
        <label class="d-flex align-items-center gap-2 p-2 border rounded">
          <input class="form-check-input m-0 perm-box" type="checkbox" name="permissions[]" value="<?= Security::e($key) ?>"
                 <?= in_array($key, $cur, true) ? 'checked' : '' ?>>
          <span><?= Security::e($label) ?></span>
        </label>
      </div>
    <?php endforeach; ?>
  </div>

  <?php if ($e): ?>
  <div class="mt-3">
    <label class="form-label small">Status</label>
    <select name="status" class="form-select" style="max-width:200px">
      <option value="active" <?= ($e['status']??'active')==='active'?'selected':'' ?>>Active</option>
      <option value="disabled" <?= ($e['status']??'')==='disabled'?'selected':'' ?>>Inactive</option>
    </select>
  </div>
  <?php endif; ?>

  <div class="mt-4 d-flex gap-2">
    <button class="btn btn-primary">Save staff member</button>
    <a href="/staff" class="btn btn-outline-secondary">Cancel</a>
  </div>
</form>

<script>
function applyPreset(keys){
  document.querySelectorAll('.perm-box').forEach(b => { b.checked = keys.includes(b.value); });
}
</script>

<?php require __DIR__ . '/../layouts/footer.php'; ?>
