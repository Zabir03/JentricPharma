<?php use App\Core\Security; $title='Pharmacy Profile — JentricPharma';
require __DIR__ . '/../layouts/header.php';
$used = (int)($pharmacy['profile_edits_used'] ?? 0);
$limit = (int)($pharmacy['profile_edit_limit'] ?? 2);
$remaining = max(0, $limit - $used);
$locked = $remaining <= 0;
$waLink = \App\Core\WhatsApp::link($waNum ?? '', "Hi, I need to update my pharmacy profile details for " . ($pharmacy['name'] ?? '') . " (" . ($pharmacy['pharmacy_code'] ?? '') . ") — I've used up my self-service edits.");
?>

<div class="page-head">
  <h1 class="h4 mb-1">Pharmacy Profile</h1>
  <p class="text-secondary mb-0">Only you (the owner) can view or change this.</p>
</div>

<?php if (!empty($flash)): ?>
  <div class="alert alert-<?= $flash['type']==='error'?'danger':'success' ?> py-2 small mt-2" style="max-width:640px"><?= Security::e($flash['msg']) ?></div>
<?php endif; ?>

<div class="card-soft mt-3" style="max-width:640px">
  <div class="d-flex justify-content-between align-items-center mb-3">
    <h2 class="h6 mb-0">Pharmacy details</h2>
    <span class="badge <?= $locked ? 'bg-danger-subtle text-danger' : 'bg-secondary-subtle text-secondary' ?>">
      <?= $remaining ?> of <?= $limit ?> edit<?= $limit===1?'':'s' ?> remaining
    </span>
  </div>

  <div class="row g-3 mb-3">
    <div class="col-6">
      <div class="small text-secondary">Pharmacy code</div>
      <div class="fw-semibold"><code><?= Security::e($pharmacy['pharmacy_code'] ?? '') ?></code></div>
    </div>
    <div class="col-6">
      <div class="small text-secondary">Registration number</div>
      <div class="fw-semibold"><?= !empty($pharmacy['registration_number']) ? Security::e($pharmacy['registration_number']) : '<span class="text-secondary">Not on file</span>' ?></div>
    </div>
  </div>
  <p class="text-secondary small mb-3" style="margin-top:-.5rem">Pharmacy code and registration number aren't self-editable — contact support to change either.</p>

  <?php if ($locked): ?>
    <div class="alert alert-warning py-2 small">
      You've used all your self-service edits for this pharmacy's profile. To change these details further,
      please contact support.
    </div>
    <div class="d-flex gap-2 mb-3">
      <?php if (!empty($waNum)): ?><a href="<?= Security::e($waLink) ?>" target="_blank" class="btn btn-sm btn-success"><i class="bi bi-whatsapp me-1"></i>WhatsApp support</a><?php endif; ?>
      <?php if (!empty($supEmail)): ?><a href="mailto:<?= Security::e($supEmail) ?>" class="btn btn-sm btn-outline-secondary"><i class="bi bi-envelope me-1"></i>Email support</a><?php endif; ?>
    </div>
  <?php endif; ?>

  <form method="post" action="/pharmacy/profile/save">
    <input type="hidden" name="_csrf" value="<?= Security::e(Security::csrfToken()) ?>">
    <fieldset <?= $locked ? 'disabled' : '' ?>>
      <div class="mb-2">
        <label class="form-label small">Pharmacy name *</label>
        <input type="text" name="name" class="form-control form-control-sm" required maxlength="150"
               value="<?= Security::e($pharmacy['name'] ?? '') ?>">
      </div>
      <div class="mb-2">
        <label class="form-label small">Address <span class="text-secondary">(optional)</span></label>
        <textarea name="address" class="form-control form-control-sm" rows="2"><?= Security::e($pharmacy['address'] ?? '') ?></textarea>
      </div>
      <div class="row g-2 mb-2">
        <div class="col-6">
          <label class="form-label small">Phone <span class="text-secondary">(optional)</span></label>
          <input type="text" name="phone" class="form-control form-control-sm" maxlength="30"
                 value="<?= Security::e($pharmacy['phone'] ?? '') ?>">
        </div>
        <div class="col-6">
          <label class="form-label small">Email <span class="text-secondary">(optional)</span></label>
          <input type="email" name="email" class="form-control form-control-sm" maxlength="150"
                 value="<?= Security::e($pharmacy['email'] ?? '') ?>">
        </div>
      </div>
      <div class="mb-2">
        <label class="form-label small">GST number <span class="text-secondary">(optional)</span></label>
        <input type="text" name="gst_number" class="form-control form-control-sm" maxlength="20"
               value="<?= Security::e($pharmacy['gst_number'] ?? '') ?>"
               placeholder="e.g. 22AAAAA0000A1Z5" style="text-transform:uppercase">
        <div class="form-text small">Shown as "GSTIN" on your printed invoices whenever it's set. Leave blank to remove it.</div>
      </div>
      <button class="btn btn-primary btn-sm mt-2"><i class="bi bi-check-lg me-1"></i>Save</button>
    </fieldset>
  </form>
  <?php if (!$locked): ?>
    <p class="text-secondary small mt-2 mb-0">Saving counts as one edit against your limit, no matter how many fields you change at once — so it's best to make all your changes here before clicking Save.</p>
  <?php endif; ?>
</div>

<div class="card-soft mt-3" style="max-width:640px">
  <h2 class="h6 mb-1">Invoice settings</h2>
  <p class="text-secondary small mb-3">
    Printed on your A4 and distributor invoices <strong>only where filled in</strong> — leave anything blank and it simply isn't shown.
    Nothing here counts against your profile edit limit.
  </p>
  <form method="post" action="/pharmacy/profile/invoice-settings/save">
    <input type="hidden" name="_csrf" value="<?= Security::e(Security::csrfToken()) ?>">
    <div class="row g-2 mb-2">
      <div class="col-8"><label class="form-label small">City / town <span class="text-secondary">(printed with your address)</span></label><input name="city" class="form-control form-control-sm" maxlength="80" value="<?= Security::e($pharmacy['city'] ?? '') ?>"></div>
      <div class="col-4"><label class="form-label small">PIN code</label><input name="pin_code" class="form-control form-control-sm" inputmode="numeric" maxlength="6" value="<?= Security::e($pharmacy['pin_code'] ?? '') ?>"></div>
      <div class="col-8"><label class="form-label small">Bank name</label><input name="bank_name" class="form-control form-control-sm" maxlength="120" value="<?= Security::e($pharmacy['bank_name'] ?? '') ?>"></div>
      <div class="col-6"><label class="form-label small">Account name</label><input name="bank_account_name" class="form-control form-control-sm" maxlength="150" value="<?= Security::e($pharmacy['bank_account_name'] ?? '') ?>"></div>
      <div class="col-6"><label class="form-label small">Account number</label><input name="bank_account_no" class="form-control form-control-sm" maxlength="40" value="<?= Security::e($pharmacy['bank_account_no'] ?? '') ?>"></div>
      <div class="col-6"><label class="form-label small">IFSC</label><input name="bank_ifsc" class="form-control form-control-sm text-uppercase" maxlength="20" value="<?= Security::e($pharmacy['bank_ifsc'] ?? '') ?>"></div>
      <div class="col-6"><label class="form-label small">Branch</label><input name="bank_branch" class="form-control form-control-sm" maxlength="120" value="<?= Security::e($pharmacy['bank_branch'] ?? '') ?>"></div>
      <div class="col-12"><label class="form-label small">UPI ID</label><input name="upi_id" class="form-control form-control-sm" maxlength="80" placeholder="name@bank" value="<?= Security::e($pharmacy['upi_id'] ?? '') ?>"></div>
      <div class="col-12"><label class="form-label small">Terms &amp; conditions <span class="text-secondary">(your own wording)</span></label><textarea name="invoice_terms" class="form-control form-control-sm" rows="3" maxlength="1000"><?= Security::e($pharmacy['invoice_terms'] ?? '') ?></textarea></div>
      <div class="col-6"><label class="form-label small">Authorised signatory</label><input name="signatory_name" class="form-control form-control-sm" maxlength="120" value="<?= Security::e($pharmacy['signatory_name'] ?? '') ?>"></div>
      <div class="col-6"><label class="form-label small">Designation</label><input name="signatory_designation" class="form-control form-control-sm" maxlength="80" value="<?= Security::e($pharmacy['signatory_designation'] ?? '') ?>"></div>
    </div>
    <button class="btn btn-primary btn-sm mt-1"><i class="bi bi-check-lg me-1"></i>Save invoice settings</button>
  </form>
</div>

<div class="card-soft mt-3" style="max-width:640px">
  <h2 class="h6 mb-1">Tax &amp; compliance settings</h2>
  <p class="text-secondary small mb-3">
    Your registered state determines whether sales show as CGST+SGST (in-state) or IGST (out-of-state) on GST
    invoices. This doesn't count against your profile edit limit above — set it once and update it any time.
  </p>
  <form method="post" action="/pharmacy/profile/tax-settings/save">
    <input type="hidden" name="_csrf" value="<?= Security::e(Security::csrfToken()) ?>">
    <div class="row g-2 mb-2">
      <div class="col-6">
        <label class="form-label small">Registered state</label>
        <select name="state_code" class="form-select form-select-sm">
          <option value="">Not set</option>
          <?php foreach (\App\Models\PharmacyProfile::STATES as $code => $name): ?>
            <option value="<?= Security::e($code) ?>" <?= (string)($pharmacy['state_code'] ?? '') === (string)$code ? 'selected' : '' ?>><?= Security::e($name) ?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <div class="col-6">
        <label class="form-label small">Drug licence no. <span class="text-secondary">(optional)</span></label>
        <input type="text" name="drug_licence_no" class="form-control form-control-sm" maxlength="40"
               value="<?= Security::e($pharmacy['drug_licence_no'] ?? '') ?>">
        <div class="form-text small">Shown on invoices only when set.</div>
      </div>
    </div>
    <button class="btn btn-primary btn-sm mt-1"><i class="bi bi-check-lg me-1"></i>Save tax settings</button>
  </form>
</div>

<div class="card-soft mt-3" style="max-width:640px">
  <div class="d-flex justify-content-between align-items-center mb-2">
    <h2 class="h6 mb-0">Business type</h2>
    <?php if (!$hasDistributorMode): ?><span class="badge bg-secondary">Professional plan feature</span><?php endif; ?>
  </div>
  <?php if ($hasDistributorMode): ?>
    <p class="text-secondary small mb-3">Distributor mode enables B2B billing, bulk sales, and distributor-oriented tax reports alongside your normal retail billing — the same invoice and tax engine either way.</p>
    <form method="post" action="/pharmacy/profile/business-type/save">
      <input type="hidden" name="_csrf" value="<?= Security::e(Security::csrfToken()) ?>">
      <div class="row g-2">
        <?php foreach (['retail' => 'Retail Pharmacy', 'distributor' => 'Distributor', 'retail_distributor' => 'Retail + Distributor'] as $val => $label): ?>
          <div class="col-12">
            <div class="form-check">
              <input class="form-check-input" type="radio" name="business_type" id="bt_<?= $val ?>" value="<?= $val ?>" <?= ($pharmacy['business_type'] ?? 'retail') === $val ? 'checked' : '' ?>>
              <label class="form-check-label" for="bt_<?= $val ?>"><?= Security::e($label) ?></label>
            </div>
          </div>
        <?php endforeach; ?>
      </div>
      <button class="btn btn-primary btn-sm mt-3"><i class="bi bi-check-lg me-1"></i>Save business type</button>
    </form>
  <?php else: ?>
    <p class="text-secondary small mb-0">
      Your pharmacy is set up as a <strong>Retail Pharmacy</strong>. Distributor mode (B2B billing, bulk sales,
      distributor tax reports) is available on the Professional plan.
      <a href="/subscription">Upgrade to Professional</a> to enable it.
    </p>
  <?php endif; ?>
</div>

<?php require __DIR__ . '/../layouts/footer.php'; ?>
