<?php
use App\Core\Security;
use App\Referral\Partners;
$title = 'Apply'; $me = null; require __DIR__ . '/_top.php';
$o = fn(string $k) => Security::e((string)($old[$k] ?? ''));
$geo = $R->geo();
$roleName = Partners::TIERS[$tier];
?>
<div class="auth-card" style="max-width:720px">
  <h1 class="h5 mb-1">Apply as <?= Security::e($roleName) ?></h1>
  <p class="small text-secondary mb-3">
    <?php if ($link['partner_id']): ?>Invited by <strong><?= Security::e($link['owner_name']) ?></strong> (<?= Security::e($link['owner_code']) ?>).<?php else: ?>Invitation from the JentricPharma platform team.<?php endif; ?>
    Your application is reviewed by the platform team before you can sign in.
  </p>
  <?php if (!empty($error)): ?><div class="alert alert-danger py-2 small" role="alert"><?= Security::e($error) ?></div><?php endif; ?>

  <form method="post" action="/partner/apply/<?= Security::e($link['token']) ?>" enctype="multipart/form-data" autocomplete="on">
    <input type="hidden" name="_csrf" value="<?= Security::e($csrf) ?>">
    <h2 class="h6 mt-2">Your details</h2>
    <div class="row g-2">
      <div class="col-md-6"><label class="form-label small" for="a_name">Full legal name</label>
        <input name="full_name" id="a_name" class="form-control" required maxlength="150" value="<?= $o('full_name') ?>" autocomplete="name"></div>
      <div class="col-md-6"><label class="form-label small" for="a_dob">Date of birth</label>
        <input type="date" name="dob" id="a_dob" class="form-control" required value="<?= $o('dob') ?>" max="<?= date('Y-m-d', strtotime('-18 years')) ?>"></div>
      <div class="col-md-6"><label class="form-label small" for="a_email">Email</label>
        <input type="email" name="email" id="a_email" class="form-control" required maxlength="150" value="<?= $o('email') ?>" autocomplete="email">
        <div class="form-text small">We'll send a 6-digit code to confirm it's yours. Once your application is submitted, this address is permanent.</div></div>
      <div class="col-md-6"><label class="form-label small" for="a_phone">Mobile number</label>
        <input type="tel" name="phone" id="a_phone" class="form-control" required inputmode="numeric" maxlength="13" value="<?= $o('phone') ?>" autocomplete="tel" placeholder="10-digit mobile"></div>
      <div class="col-12"><label class="form-label small" for="a_addr">Current address</label>
        <textarea name="address" id="a_addr" class="form-control" rows="2" required maxlength="500"><?= $o('address') ?></textarea></div>
    </div>

    <?php if ($tier !== 'co'): ?>
    <h2 class="h6 mt-3">Region</h2>
    <div class="row g-2">
      <?php if ($tier === 'district'): $st = $geo->state((int)$fixedState); ?>
        <div class="col-md-6"><label class="form-label small">State</label>
          <input class="form-control" value="<?= Security::e($st['name'] ?? '') ?>" disabled></div>
        <div class="col-md-6"><label class="form-label small" for="a_district">District</label>
          <select name="district_id" id="a_district" class="form-select" required>
            <option value="">Choose…</option>
            <?php foreach ($geo->districts((int)$fixedState) as $d): ?>
              <option value="<?= (int)$d['id'] ?>" <?= (string)($old['district_id'] ?? '') === (string)$d['id'] ? 'selected' : '' ?>><?= Security::e($d['name']) ?></option>
            <?php endforeach; ?>
          </select></div>
      <?php else: ?>
        <div class="col-md-6"><label class="form-label small" for="a_state">State / Union Territory</label>
          <select name="state_id" id="a_state" class="form-select" required>
            <option value="">Choose…</option>
            <?php foreach ($geo->states() as $s): ?>
              <option value="<?= (int)$s['id'] ?>" <?= (string)($old['state_id'] ?? '') === (string)$s['id'] ? 'selected' : '' ?>><?= Security::e($s['name']) ?></option>
            <?php endforeach; ?>
          </select></div>
      <?php endif; ?>
    </div>
    <?php endif; ?>

    <h2 class="h6 mt-3">Background</h2>
    <div class="row g-2">
      <div class="col-md-6"><label class="form-label small" for="a_qual">Highest qualification</label>
        <input name="qualification" id="a_qual" class="form-control" required maxlength="150" value="<?= $o('qualification') ?>"></div>
      <div class="col-12"><label class="form-label small" for="a_exp">Relevant experience <span class="text-secondary">(optional)</span></label>
        <textarea name="experience" id="a_exp" class="form-control" rows="2" maxlength="1000"><?= $o('experience') ?></textarea></div>
    </div>

    <h2 class="h6 mt-3">Identity (KYC)</h2>
    <div class="row g-2">
      <div class="col-md-6"><label class="form-label small" for="a_pan">PAN</label>
        <input name="pan" id="a_pan" class="form-control" required maxlength="10" pattern="[A-Za-z]{5}[0-9]{4}[A-Za-z]" style="text-transform:uppercase" autocomplete="off" placeholder="ABCDE1234F">
        <div class="form-text">Stored encrypted; only the last 4 characters are ever shown.</div></div>
      <div class="col-md-6"><label class="form-label small" for="a_doctype">Identity / address document</label>
        <select name="id_doc_type" id="a_doctype" class="form-select" required>
          <?php foreach (Partners::ID_DOC_TYPES as $k => $label): ?>
            <option value="<?= $k ?>" <?= ($old['id_doc_type'] ?? '') === $k ? 'selected' : '' ?>><?= Security::e($label) ?></option>
          <?php endforeach; ?>
        </select>
        <div class="form-text">If you upload Aadhaar, use the masked version (only the last 4 digits visible). We never ask for your full Aadhaar number.</div></div>
      <div class="col-md-6"><label class="form-label small" for="a_photo">Passport-size photo (JPG/PNG, max 2 MB)</label>
        <input type="file" name="photo" id="a_photo" class="form-control" required accept="image/jpeg,image/png"></div>
      <div class="col-md-6"><label class="form-label small" for="a_doc">Document file (JPG/PNG/PDF, max 5 MB)</label>
        <input type="file" name="id_doc" id="a_doc" class="form-control" required accept="image/jpeg,image/png,application/pdf"></div>
    </div>

    <h2 class="h6 mt-3">Sign-in password</h2>
    <div class="row g-2">
      <div class="col-md-6"><label class="form-label small" for="a_pw">Password (10+ characters, letters and numbers)</label>
        <input type="password" name="password" id="a_pw" class="form-control" required minlength="10" autocomplete="new-password"></div>
      <div class="col-md-6"><label class="form-label small" for="a_pw2">Repeat password</label>
        <input type="password" name="password_confirm" id="a_pw2" class="form-control" required minlength="10" autocomplete="new-password"></div>
    </div>

    <div class="form-check mt-3">
      <input class="form-check-input" type="checkbox" name="declaration" value="1" id="a_decl" required <?= !empty($old['declaration']) ? 'checked' : '' ?>>
      <label class="form-check-label small" for="a_decl">
        I confirm these details are true and the documents are mine. I consent to JentricPharma processing this information to verify my identity,
        manage my administrator account and pay my commissions, and I understand it is kept encrypted or access-controlled and is not shared for any other purpose.
      </label>
    </div>

    <div class="mt-3" id="captchaWrap">
      <label class="form-label small d-block" for="a_cap">Security verification</label>
      <div class="d-flex align-items-center gap-2">
        <span class="fw-semibold" id="captchaQuestion" aria-live="polite"><?= Security::e($captcha['question'] ?? '') ?></span>
        <button type="button" class="btn btn-sm btn-link ms-auto px-0 text-decoration-none" id="captchaRefresh"><i class="bi bi-arrow-repeat"></i> New question</button>
      </div>
      <input type="hidden" name="captcha_id" id="a_cap_id" value="<?= Security::e($captcha['id'] ?? '') ?>">
      <input type="text" name="captcha_answer" id="a_cap" class="form-control mt-2" required inputmode="numeric" autocomplete="off" placeholder="Enter your answer">
    </div>

    <div class="alert alert-danger py-2 small mt-3 d-none" id="a_email_needed" role="alert">Please verify your email address with the 6-digit code before submitting.</div>
    <button class="btn btn-primary w-100 mt-3">Submit application</button>
  </form>
</div>
<script src="<?= asset('/js/email-verify.js') ?>"></script>
<script>
(function () {
  // Mandatory email verification — enforced again on the server when the application is submitted.
  var csrf = <?= json_encode($csrf) ?>, linkToken = <?= json_encode($link['token']) ?>;
  var emailInput = document.getElementById('a_email');
  var check = EmailVerify.attach(emailInput, {
    verifiedEmail: <?= json_encode((string)($verifiedEmail ?? '')) ?>,
    request: function (action, email, code) {
      var body = new URLSearchParams({ _csrf: csrf, link: linkToken, action: action, email: email, code: code });
      return fetch('/partner/apply/email-otp', { method: 'POST', body: body, credentials: 'same-origin' }).then(function (r) { return r.json(); });
    },
    onChange: function (ok) { if (ok) document.getElementById('a_email_needed').classList.add('d-none'); }
  });
  emailInput.form.addEventListener('submit', function (e) {
    if (!check.isVerified()) { e.preventDefault(); document.getElementById('a_email_needed').classList.remove('d-none'); check.focus(); }
  });
})();
</script>
<script>
document.getElementById('captchaRefresh').addEventListener('click', function () {
  var body = new URLSearchParams({ _csrf: <?= json_encode($csrf) ?>, captcha_id: document.getElementById('a_cap_id').value });
  fetch('/partner/captcha', { method: 'POST', body: body, credentials: 'same-origin' }).then(function (r) { return r.json(); }).then(function (j) {
    if (j && j.captcha) { document.getElementById('a_cap_id').value = j.captcha.id; document.getElementById('captchaQuestion').textContent = j.captcha.question; document.getElementById('a_cap').value = ''; }
  }).catch(function () {});
});
</script>
<?php require __DIR__ . '/_bottom.php'; ?>
