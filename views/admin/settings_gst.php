<?php
use App\Core\Security;
$title = 'Platform GST Settings — JentricPharma';
require __DIR__ . '/../layouts/header.php';
$csrfField = '<input type="hidden" name="_csrf" value="'.Security::e($csrf).'">';
$s = $settings;
$previewRate = is_numeric($s['rate'] ?? null) ? (float)$s['rate'] : 18.0;
$previewAmount = 999.00;
$previewTaxable = round($previewAmount / (1 + $previewRate / 100), 2);
$previewGst = round($previewAmount - $previewTaxable, 2);
?>

<div class="page-head">
  <h1 class="h4 mb-1">Platform GST Settings</h1>
  <p class="text-secondary mb-0">
    This is <strong>JentricPharma's own GST</strong> on subscription-plan billing — not a pharmacy's retail-sale GST
    (which stays entirely on medicines/POS invoices and is untouched here). Current subscription prices are treated as
    tax-inclusive: enabling this does <strong>not</strong> change what a pharmacy pays at checkout — it only adds a
    taxable-value / GST breakdown to the receipt PDF and email.
  </p>
</div>

<?php if (!empty($flash)): ?>
  <div class="alert alert-<?= $flash['type']==='error'?'danger':'success' ?> py-2 small mt-2"><?= Security::e($flash['msg']) ?></div>
<?php endif; ?>

<div class="card-soft mt-3">
  <form method="post" action="/admin/settings/gst/save">
    <?= $csrfField ?>
    <div class="row g-3">
      <div class="col-12">
        <div class="form-check">
          <input class="form-check-input" type="checkbox" name="enabled" id="gstEnabled" value="1" <?= !empty($s['enabled']) ? 'checked' : '' ?>>
          <label class="form-check-label" for="gstEnabled">Show GST breakdown on subscription receipts</label>
        </div>
      </div>

      <div class="col-12 col-md-6">
        <label class="form-label small">Platform GSTIN *</label>
        <input name="gstin" class="form-control form-control-sm" maxlength="15" style="text-transform:uppercase"
               value="<?= Security::e($s['gstin'] ?? '') ?>" placeholder="e.g. 18ABCDE1234F1Z5">
        <div class="form-text small">Required before GST can be enabled above.</div>
      </div>
      <div class="col-12 col-md-6">
        <label class="form-label small">GST rate (%) *</label>
        <input name="rate" type="number" step="0.01" min="0" max="100" class="form-control form-control-sm"
               value="<?= Security::e($s['rate'] ?? '18') ?>">
      </div>

      <div class="col-12 col-md-6">
        <label class="form-label small">Registered business name</label>
        <input name="business_name" class="form-control form-control-sm" maxlength="150"
               value="<?= Security::e($s['business_name'] ?? '') ?>" placeholder="JentricPharma">
      </div>
      <div class="col-12 col-md-6">
        <label class="form-label small">Registered business address</label>
        <input name="address" class="form-control form-control-sm" maxlength="255"
               value="<?= Security::e($s['address'] ?? '') ?>" placeholder="Street, City, State, PIN">
      </div>
    </div>
    <div class="mt-3 d-flex gap-2">
      <button class="btn btn-sm btn-primary">Save settings</button>
    </div>
  </form>
</div>

<div class="card-soft mt-3">
  <p class="fw-semibold mb-2"><i class="bi bi-eye me-1"></i>Preview (example ₹<?= number_format($previewAmount, 2) ?> plan)</p>
  <table class="table table-sm mb-0">
    <tr><td class="text-secondary">Taxable value</td><td class="text-end">Rs. <?= number_format($previewTaxable, 2) ?></td></tr>
    <tr><td class="text-secondary">GST (<?= rtrim(rtrim(number_format($previewRate, 2), '0'), '.') ?>%)</td><td class="text-end">Rs. <?= number_format($previewGst, 2) ?></td></tr>
    <tr class="fw-semibold"><td>Total paid</td><td class="text-end">Rs. <?= number_format($previewAmount, 2) ?></td></tr>
  </table>
  <p class="text-secondary small mt-2 mb-0">This preview always uses the rate above as if GST were enabled — it does not read whether it's actually toggled on.</p>
</div>

<?php require __DIR__ . '/../layouts/footer.php'; ?>
