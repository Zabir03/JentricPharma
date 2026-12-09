<?php use App\Core\Security; $e=$editing ?? [];
$title=($e?'Edit':'Add').' pharmacy — JentricPharma';
function pv($e,$k){ return Security::e((string)($e[$k] ?? '')); }
require __DIR__ . '/../layouts/header.php'; ?>

<div class="page-head">
  <a href="/admin/pharmacies" class="small text-secondary text-decoration-none"><i class="bi bi-arrow-left me-1"></i>Pharmacies</a>
  <h1 class="h4 mt-1 mb-0"><?= $e ? 'Edit pharmacy' : 'Add pharmacy' ?></h1>
</div>

<?php if (!empty($error)): ?><div class="alert alert-danger py-2 small mt-3"><?= Security::e($error) ?></div><?php endif; ?>

<form method="post" action="/admin/pharmacies/save" class="card-soft mt-3" style="max-width:620px">
  <input type="hidden" name="_csrf" value="<?= Security::e($csrf) ?>">
  <?php if (!empty($e['id'])): ?><input type="hidden" name="id" value="<?= (int)$e['id'] ?>"><?php endif; ?>
  <div class="row g-3">
    <div class="col-12 col-md-6"><label class="form-label small">Pharmacy name *</label>
      <input name="name" class="form-control" required value="<?= pv($e,'name') ?>"></div>
    <div class="col-12 col-md-6"><label class="form-label small">Pharmacy code <?= $e?'':'<span class="text-secondary">(auto if blank)</span>' ?></label>
      <input name="pharmacy_code" class="form-control" value="<?= pv($e,'pharmacy_code') ?>" <?= $e?'readonly':'' ?>></div>
    <div class="col-12 col-md-6"><label class="form-label small">Owner name</label>
      <input name="owner_name" class="form-control" value="<?= pv($e,'owner_name') ?>"></div>
    <div class="col-6 col-md-6"><label class="form-label small">Email</label>
      <input name="email" type="email" class="form-control" value="<?= pv($e,'email') ?>"></div>
    <div class="col-6 col-md-4"><label class="form-label small">Phone</label>
      <input name="phone" class="form-control" value="<?= pv($e,'phone') ?>"></div>
    <div class="col-6 col-md-4"><label class="form-label small">GST number</label>
      <input name="gst_number" class="form-control" value="<?= pv($e,'gst_number') ?>"></div>
    <div class="col-6 col-md-4"><label class="form-label small">Registration Number *</label>
      <input name="registration_number" class="form-control" required value="<?= pv($e,'registration_number') ?>"></div>
    <div class="col-12"><label class="form-label small">Address</label>
      <input name="address" class="form-control" value="<?= pv($e,'address') ?>"></div>
  </div>
  <div class="mt-4 d-flex gap-2">
    <button class="btn btn-primary">Save pharmacy</button>
    <a href="/admin/pharmacies" class="btn btn-outline-secondary">Cancel</a>
  </div>
</form>

<?php require __DIR__ . '/../layouts/footer.php'; ?>
