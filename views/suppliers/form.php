<?php use App\Core\Security; $e=$editing ?? [];
$title=($e?'Edit':'Add').' supplier — JentricPharma';
function sv($e,$k){ return Security::e((string)($e[$k] ?? '')); }
require __DIR__ . '/../layouts/header.php'; ?>

<div class="page-head">
  <a href="/suppliers" class="small text-secondary text-decoration-none"><i class="bi bi-arrow-left me-1"></i>Suppliers</a>
  <h1 class="h4 mt-1 mb-0"><?= $e ? 'Edit supplier' : 'Add supplier' ?></h1>
</div>

<?php if (!empty($error)): ?><div class="alert alert-danger py-2 small mt-3"><?= Security::e($error) ?></div><?php endif; ?>

<form method="post" action="/suppliers/save" class="card-soft mt-3" style="max-width:620px">
  <input type="hidden" name="_csrf" value="<?= Security::e($csrf) ?>">
  <?php if (!empty($e['id'])): ?><input type="hidden" name="id" value="<?= (int)$e['id'] ?>"><?php endif; ?>
  <div class="row g-3">
    <div class="col-12 col-md-6"><label class="form-label small">Supplier name *</label>
      <input name="name" class="form-control" required value="<?= sv($e,'name') ?>"></div>
    <div class="col-12 col-md-6"><label class="form-label small">Contact person</label>
      <input name="contact_person" class="form-control" value="<?= sv($e,'contact_person') ?>"></div>
    <div class="col-6 col-md-4"><label class="form-label small">Phone</label>
      <input name="phone" class="form-control" value="<?= sv($e,'phone') ?>"></div>
    <div class="col-6 col-md-4"><label class="form-label small">Email</label>
      <input name="email" type="email" class="form-control" value="<?= sv($e,'email') ?>"></div>
    <div class="col-12 col-md-4"><label class="form-label small">GST number</label>
      <input name="gst_number" class="form-control" value="<?= sv($e,'gst_number') ?>"></div>
    <div class="col-12"><label class="form-label small">Address</label>
      <input name="address" class="form-control" value="<?= sv($e,'address') ?>"></div>
    <div class="col-12"><label class="form-label small">Notes</label>
      <textarea name="notes" class="form-control" rows="2"><?= sv($e,'notes') ?></textarea></div>
  </div>
  <div class="mt-4 d-flex gap-2">
    <button class="btn btn-primary">Save supplier</button>
    <a href="/suppliers" class="btn btn-outline-secondary">Cancel</a>
  </div>
</form>

<?php require __DIR__ . '/../layouts/footer.php'; ?>
