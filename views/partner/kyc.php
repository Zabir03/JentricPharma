<?php
use App\Core\Security;
use App\Referral\{Partners, Web};
$title = 'KYC documents'; $active = 'kyc'; require __DIR__ . '/_top.php';
?>
<div class="page-head">
  <h1 class="h4 mb-1">KYC documents</h1>
  <p class="text-secondary mb-0">Status: <?= Web::statusBadge($me['kyc_status']) ?><?= $me['kyc_note'] ? ' — ' . Security::e($me['kyc_note']) : '' ?></p>
</div>
<div class="card-soft p-3 mt-3" style="max-width:640px">
  <dl class="row small mb-0 text-break">
    <dt class="col-5 text-secondary fw-normal">PAN</dt><dd class="col-7"><?= $me['pan_last4'] ? '******' . Security::e($me['pan_last4']) : '—' ?></dd>
    <dt class="col-5 text-secondary fw-normal">Photo</dt><dd class="col-7"><?= $me['photo_file'] ? '<a href="/partner/kyc/file?k=photo" target="_blank" rel="noopener">View</a>' : 'Not uploaded' ?></dd>
    <dt class="col-5 text-secondary fw-normal">Document</dt><dd class="col-7"><?= $me['id_doc_file'] ? Security::e(Partners::ID_DOC_TYPES[$me['id_doc_type']] ?? $me['id_doc_type']) . ' · <a href="/partner/kyc/file?k=id_doc" target="_blank" rel="noopener">View</a>' : 'Not uploaded' ?></dd>
  </dl>
</div>
<?php if ($me['kyc_status'] !== 'approved'): ?>
<div class="card-soft p-3 mt-3" style="max-width:640px">
  <h2 class="h6">Upload or replace</h2>
  <?php if (!empty($error)): ?><div class="alert alert-danger py-2 small" role="alert"><?= Security::e($error) ?></div><?php endif; ?>
  <form method="post" action="/partner/kyc" enctype="multipart/form-data" class="row g-2">
    <input type="hidden" name="_csrf" value="<?= Security::e($csrf) ?>">
    <div class="col-sm-6"><label class="form-label small" for="k_photo">Photo (JPG/PNG, max 2 MB)</label><input type="file" name="photo" id="k_photo" class="form-control" accept="image/jpeg,image/png"></div>
    <div class="col-sm-6"><label class="form-label small" for="k_doc">Document (JPG/PNG/PDF, max 5 MB)</label><input type="file" name="id_doc" id="k_doc" class="form-control" accept="image/jpeg,image/png,application/pdf"></div>
    <div class="col-sm-6"><label class="form-label small" for="k_type">Document type</label>
      <select name="id_doc_type" id="k_type" class="form-select"><?php foreach (Partners::ID_DOC_TYPES as $k => $l): ?><option value="<?= $k ?>" <?= $me['id_doc_type'] === $k ? 'selected' : '' ?>><?= Security::e($l) ?></option><?php endforeach; ?></select></div>
    <div class="col-sm-6"><label class="form-label small" for="k_pan">Correct PAN <span class="text-secondary">(only if wrong)</span></label><input name="pan" id="k_pan" class="form-control" maxlength="10" style="text-transform:uppercase" autocomplete="off"></div>
    <div class="col-12"><button class="btn btn-primary btn-sm">Submit for review</button></div>
  </form>
</div>
<?php else: ?>
  <p class="small text-secondary mt-3">Your KYC is approved. To change anything, contact the platform team.</p>
<?php endif; ?>
<?php require __DIR__ . '/_bottom.php'; ?>
