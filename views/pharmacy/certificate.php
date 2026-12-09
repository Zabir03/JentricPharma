<?php use App\Core\Security; $title='Registration Certificate — PharmaCloud';
require __DIR__ . '/../layouts/header.php';
?>

<div class="page-head">
  <h1 class="h4 mb-1">Pharmacy Registration Certificate</h1>
  <p class="text-secondary mb-0">Required for every pharmacy on the platform. Only you (the owner) can view or manage this.</p>
</div>

<?php if (!empty($flash)): ?>
  <div class="alert alert-<?= $flash['type']==='error'?'danger':'success' ?> py-2 small mt-2" style="max-width:640px"><?= Security::e($flash['msg']) ?></div>
<?php endif; ?>

<div class="card-soft mt-3" style="max-width:640px">
  <h2 class="h6 mb-3">Current status</h2>
  <?php if (!empty($cert['uploaded'])): ?>
    <div class="d-flex align-items-center gap-3">
      <span class="badge badge-active"><i class="bi bi-check-circle me-1"></i>Uploaded</span>
      <div>
        <div class="fw-semibold small"><?= Security::e($cert['reg_cert_original_name'] ?? 'Certificate') ?></div>
        <div class="text-secondary small">Uploaded <?= Security::e($cert['reg_cert_uploaded_at'] ?? '') ?></div>
      </div>
    </div>
    <div class="mt-3 d-flex gap-2">
      <a href="/pharmacy/certificate/file" target="_blank" class="btn btn-sm btn-outline-primary">
        <i class="bi bi-eye me-1"></i>View
      </a>
      <a href="/pharmacy/certificate/file" download class="btn btn-sm btn-outline-secondary">
        <i class="bi bi-download me-1"></i>Download
      </a>
    </div>
  <?php else: ?>
    <div class="alert alert-warning py-2 small mb-0">
      <i class="bi bi-exclamation-triangle me-1"></i>No registration certificate has been uploaded yet. This is required for your pharmacy — please upload it below.
    </div>
  <?php endif; ?>
</div>

<div class="card-soft mt-3" style="max-width:640px">
  <h2 class="h6 mb-1"><?= !empty($cert['uploaded']) ? 'Replace certificate' : 'Upload certificate' ?></h2>
  <p class="text-secondary small mb-3">Accepted formats: PDF, JPG, or PNG. Maximum file size: 8 MB.</p>
  <form method="post" action="/pharmacy/certificate/upload" enctype="multipart/form-data">
    <input type="hidden" name="_csrf" value="<?= Security::e(Security::csrfToken()) ?>">
    <div class="mb-3">
      <input type="file" name="certificate" accept=".pdf,.jpg,.jpeg,.png" class="form-control form-control-sm" required>
    </div>
    <button class="btn btn-primary btn-sm">
      <i class="bi bi-upload me-1"></i><?= !empty($cert['uploaded']) ? 'Upload new certificate' : 'Upload certificate' ?>
    </button>
    <?php if (!empty($cert['uploaded'])): ?>
      <p class="text-secondary small mt-2 mb-0">Uploading a new file replaces the current certificate. The previous file will no longer be available.</p>
    <?php endif; ?>
  </form>
</div>

<?php require __DIR__ . '/../layouts/footer.php'; ?>
