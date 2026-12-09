<?php use App\Core\Security; $title='Upload prescription — JentricPharma';
require __DIR__ . '/../layouts/header.php'; ?>

<div class="page-head">
  <a href="<?= $saleId ? '/pos/receipt?id='.(int)$saleId : '/prescriptions' ?>" class="small text-secondary text-decoration-none"><i class="bi bi-arrow-left me-1"></i>Back</a>
  <h1 class="h4 mt-1 mb-0">Upload prescription</h1>
  <?php if ($saleId): ?><p class="text-secondary mb-0 small">Will be linked to this sale.</p><?php endif; ?>
</div>

<?php if (!empty($error)): ?><div class="alert alert-danger py-2 small mt-3"><?= Security::e($error) ?></div><?php endif; ?>

<form method="post" action="/prescriptions/save" enctype="multipart/form-data" class="card-soft mt-3" style="max-width:540px">
  <input type="hidden" name="_csrf" value="<?= Security::e($csrf) ?>">
  <?php if ($saleId): ?><input type="hidden" name="sale_id" value="<?= (int)$saleId ?>"><?php endif; ?>

  <div class="mb-3">
    <label class="form-label small">Prescription file (JPG, PNG or PDF — max 8 MB)</label>
    <input type="file" name="file" accept=".jpg,.jpeg,.png,.pdf,image/jpeg,image/png,application/pdf" class="form-control" required>
  </div>
  <div class="row g-3">
    <div class="col-6"><label class="form-label small">Patient name</label>
      <input name="patient_name" class="form-control"></div>
    <div class="col-6"><label class="form-label small">Doctor name</label>
      <input name="doctor_name" class="form-control"></div>
    <div class="col-12"><label class="form-label small">Notes</label>
      <textarea name="notes" class="form-control" rows="2"></textarea></div>
  </div>
  <div class="mt-4 d-flex gap-2">
    <button class="btn btn-primary"><i class="bi bi-upload me-1"></i>Upload</button>
    <a href="/prescriptions" class="btn btn-outline-secondary">Cancel</a>
  </div>
  <p class="small text-secondary mt-3 mb-0">
    Files are stored securely and only accessible to your pharmacy.
  </p>
</form>

<?php require __DIR__ . '/../layouts/footer.php'; ?>
