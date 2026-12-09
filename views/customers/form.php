<?php use App\Core\Security; $e=$editing ?? [];
$title=($e?'Edit':'Add').' customer — JentricPharma';
function cv($e,$k){ return Security::e((string)($e[$k] ?? '')); }
require __DIR__ . '/../layouts/header.php'; ?>

<div class="page-head">
  <a href="/customers" class="small text-secondary text-decoration-none"><i class="bi bi-arrow-left me-1"></i>Customers</a>
  <h1 class="h4 mt-1 mb-0"><?= $e ? 'Edit customer' : 'Add customer' ?></h1>
</div>

<?php if (!empty($error)): ?><div class="alert alert-danger py-2 small mt-3"><?= Security::e($error) ?></div><?php endif; ?>

<form method="post" action="/customers/save" class="card-soft mt-3" style="max-width:560px">
  <input type="hidden" name="_csrf" value="<?= Security::e($csrf) ?>">
  <?php if (!empty($e['id'])): ?><input type="hidden" name="id" value="<?= (int)$e['id'] ?>"><?php endif; ?>
  <div class="row g-3">
    <div class="col-12 col-md-6">
      <label class="form-label small">Name <span class="text-secondary">(name or phone is enough)</span></label>
      <input name="name" class="form-control" value="<?= cv($e,'name') ?>">
    </div>
    <div class="col-12 col-md-6">
      <label class="form-label small">Phone</label>
      <input name="phone" type="tel" inputmode="numeric" class="form-control" value="<?= cv($e,'phone') ?>"
             pattern="[0-9+\-\s()]{10,15}" placeholder="10-digit mobile number" title="Enter a valid 10-digit mobile number">
    </div>
    <div class="col-12 col-md-6">
      <label class="form-label small">Email</label>
      <input name="email" type="email" class="form-control" value="<?= cv($e,'email') ?>">
    </div>
    <div class="col-12 col-md-6">
      <label class="form-label small">GST number <span class="text-secondary">(optional, for B2B invoices)</span></label>
      <input name="gst_number" class="form-control" value="<?= cv($e,'gst_number') ?>" placeholder="e.g. 22AAAAA0000A1Z5" maxlength="15" style="text-transform:uppercase">
    </div>
    <div class="col-12">
      <label class="form-label small">Address</label>
      <input name="address" class="form-control" value="<?= cv($e,'address') ?>">
    </div>
    <div class="col-6 col-md-4">
      <label class="form-label small">State <span class="text-secondary">(GST code)</span></label>
      <select name="state_code" class="form-select">
        <option value="">— from GSTIN / not set —</option>
        <?php foreach (\App\Models\PharmacyProfile::STATES as $code => $stName): ?>
          <option value="<?= $code ?>" <?= ($e['state_code'] ?? '') === (string)$code ? 'selected' : '' ?>><?= $code ?> — <?= Security::e($stName) ?></option>
        <?php endforeach; ?>
      </select>
    </div>
    <div class="col-6 col-md-4">
      <label class="form-label small">PIN code</label>
      <input name="pin_code" class="form-control" inputmode="numeric" maxlength="6" pattern="[0-9]{6}" value="<?= cv($e,'pin_code') ?>">
    </div>
    <div class="col-12 col-md-4">
      <label class="form-label small">Drug licence no. <span class="text-secondary">(optional)</span></label>
      <input name="drug_licence_no" class="form-control" maxlength="40" value="<?= cv($e,'drug_licence_no') ?>">
    </div>
    <div class="col-12 col-md-6">
      <label class="form-label small">Pharmacy registration no. <span class="text-secondary">(optional, printed on distributor invoices)</span></label>
      <input name="registration_number" class="form-control" maxlength="60" value="<?= cv($e,'registration_number') ?>">
    </div>
    <div class="col-12">
      <div class="form-check">
        <input type="hidden" name="customer_type" value="retail">
        <input class="form-check-input" type="checkbox" name="customer_type" value="business" id="custBiz"
               <?= (($e['customer_type'] ?? '') === 'business') ? 'checked' : '' ?>>
        <label class="form-check-label small" for="custBiz">Business customer (distributor / retailer / hospital) — a GST number also marks a customer as business</label>
      </div>
    </div>
    <div class="col-12">
      <label class="form-label small">Notes</label>
      <textarea name="notes" class="form-control" rows="2"><?= cv($e,'notes') ?></textarea>
    </div>
  </div>
  <div class="mt-4 d-flex gap-2">
    <button class="btn btn-primary">Save customer</button>
    <a href="/customers" class="btn btn-outline-secondary">Cancel</a>
  </div>
</form>

<?php require __DIR__ . '/../layouts/footer.php'; ?>
