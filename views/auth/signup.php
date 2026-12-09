<?php use App\Core\Security; $title = 'Start your pharmacy — ' . ($appName ?? 'JentricPharma'); ?>
<!doctype html>
<html lang="en" data-bs-theme="light">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
<title><?= Security::e($title) ?></title>
<meta name="robots" content="noindex, nofollow">
<link rel="icon" href="/favicon.ico" sizes="any">
<link rel="icon" type="image/svg+xml" href="/apexpharma-logo.svg">
<link rel="apple-touch-icon" href="/apexpharma-180.png">
<link rel="preconnect" href="https://cdn.jsdelivr.net" crossorigin>
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
<link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
<link href="<?= asset('/css/app.css') ?>" rel="stylesheet">
</head>
<body class="auth-body">
<div class="auth-card" style="max-width:460px">
  <div class="text-center mb-4">
    <span class="brand-mark brand-mark-lg"><i class="bi bi-capsule-pill"></i></span>
    <h1 class="h4 mt-3 mb-1">Start your pharmacy</h1>
    <p class="text-secondary small mb-0">Create your account and pay securely — you're set up in minutes.</p>
  </div>

  <?php if (!empty($error)): ?>
    <div class="alert alert-danger py-2 small"><?= Security::e($error) ?></div>
  <?php endif; ?>

  <?php if (empty($razorpayConfigured)): ?>
    <div class="alert alert-secondary py-2 small">
      Online signup isn't available right now. Please
      <a href="/subscription" class="alert-link">contact us</a> to get started, or try again later.
    </div>
  <?php else: ?>

  <div id="signupMsg"></div>

  <form id="signupForm" autocomplete="on">
    <div class="mb-3">
      <label class="form-label small">Pharmacy name</label>
      <input type="text" name="pharmacy_name" id="f_pharmacy_name" class="form-control" required
             placeholder="e.g. Sunrise Medical Store">
    </div>
    <div class="mb-3">
      <label class="form-label small">Your name</label>
      <input type="text" name="owner_name" id="f_owner_name" class="form-control" required
             placeholder="Your full name">
    </div>
    <div class="mb-3">
      <label class="form-label small">Email</label>
      <input type="email" name="email" id="f_email" class="form-control" required maxlength="150"
             placeholder="you@pharmacy.com" autocomplete="email">
      <div class="form-text small">We'll send a 6-digit code to confirm it's yours. After registration this address is permanent and cannot be changed.</div>
    </div>
    <div class="mb-3">
      <label class="form-label small">Phone <span class="text-secondary">(optional)</span></label>
      <input type="tel" name="phone" id="f_phone" class="form-control" placeholder="10-digit mobile number">
    </div>
    <div class="mb-3">
      <label class="form-label small">Registration Number *</label>
      <input type="text" name="registration_number" id="f_registration_number" class="form-control" required
             maxlength="100" placeholder="Your pharmacy's registration/license number">
    </div>
    <div class="mb-3">
      <label class="form-label small">GST number <span class="text-secondary">(optional)</span></label>
      <input type="text" name="gst_number" id="f_gst_number" class="form-control" maxlength="20"
             placeholder="e.g. 22AAAAA0000A1Z5" style="text-transform:uppercase">
      <div class="form-text small">Add it now or later — it'll appear on your printed invoices once set.</div>
    </div>
    <div class="mb-3">
      <label class="form-label small">Password</label>
      <input type="password" name="password" id="f_password" class="form-control" required minlength="8"
             placeholder="At least 8 characters">
    </div>

    <div class="mb-3">
      <label class="form-label small d-block">Choose a plan tier</label>
      <div class="row g-2">
        <?php foreach (($tierPlans ?? []) as $tp): $isDemoTp = $tp['code'] === 'demo';
          // Payable = what /signup/start will actually charge (same PlanPricing
          // calculation as resolveCheckoutAmount()); orig only when discounted.
          $tpMo = \App\Core\PlanPricing::forCycle($tp, 'monthly');
          $tpYr = \App\Core\PlanPricing::forCycle($tp, 'yearly'); ?>
          <div class="col-6">
            <input type="radio" class="btn-check tier-radio" name="tier" id="tier_<?= Security::e($tp['code']) ?>"
                   value="<?= Security::e($tp['code']) ?>" <?= ($selectedTier===$tp['code'])?'checked':'' ?>
                   data-demo="<?= $isDemoTp ? '1' : '' ?>"
                   data-monthly="<?= $tpMo['payable'] !== null ? Security::e((string)$tpMo['payable']) : '' ?>"
                   data-yearly="<?= $tpYr['payable'] !== null ? Security::e((string)$tpYr['payable']) : '' ?>"
                   data-monthly-orig="<?= $tpMo['discount_active'] ? Security::e((string)$tpMo['original']) : '' ?>"
                   data-yearly-orig="<?= $tpYr['discount_active'] ? Security::e((string)$tpYr['original']) : '' ?>">
            <label class="btn btn-outline-primary w-100 text-start py-2" for="tier_<?= Security::e($tp['code']) ?>">
              <span class="d-block fw-semibold small"><?= Security::e($tp['name']) ?></span>
              <span class="d-block small tier-price" data-code="<?= Security::e($tp['code']) ?>">
                <?php if ($isDemoTp): ?>Free<?= !empty($tp['duration_days']) ? ' · ' . (int)$tp['duration_days'] . '-day trial' : ' trial' ?>
                <?php elseif ($tpMo['payable'] !== null): ?>from <?php if ($tpMo['discount_active']): ?><s><?= Security::e(\App\Core\PlanPricing::money($tpMo['original'])) ?></s> <?= Security::e(\App\Core\PlanPricing::money($tpMo['payable'])) ?><?php else: ?>₹<?= number_format((float)$tpMo['payable'],0) ?><?php endif; ?>/mo<?php endif; ?>
              </span>
            </label>
          </div>
        <?php endforeach; ?>
      </div>
      <?php if (empty($tierPlans)): ?>
        <p class="small text-secondary mb-0">No plans configured yet — contact support to get started.</p>
      <?php endif; ?>
    </div>

    <div class="mb-3" id="billingCycleWrap">
      <label class="form-label small d-block">Billing cycle</label>
      <div class="row g-2">
        <?php foreach (($plans ?? []) as $planKey => $planPrice): ?>
          <div class="col-6">
            <input type="radio" class="btn-check" name="plan" id="plan_<?= Security::e($planKey) ?>"
                   value="<?= Security::e($planKey) ?>" <?= ($selectedPlan===$planKey)?'checked':'' ?>>
            <label class="btn btn-outline-secondary w-100 text-start py-2" for="plan_<?= Security::e($planKey) ?>">
              <span class="d-block text-capitalize fw-semibold small"><?= Security::e($planKey) ?></span>
              <span class="d-block small cadence-price" data-cadence="<?= Security::e($planKey) ?>">₹<?= number_format((float)$planPrice,2) ?></span>
            </label>
          </div>
        <?php endforeach; ?>
      </div>
    </div>

    <!-- Referral (optional). A referral link is applied on the server from the visitor's own session/cookie;
         the code box is only for someone who was told a District Admin ID instead of being sent a link. -->
    <?php if (!empty($referrer)): ?>
      <div class="alert alert-info py-2 small mb-3" id="referredBy">
        <i class="bi bi-person-check me-1"></i>Referred by <strong><?= Security::e($referrer['full_name']) ?></strong> (<?= Security::e($referrer['admin_code']) ?>)
      </div>
    <?php else: ?>
      <div class="mb-3">
        <label class="form-label small" for="f_referral_code">Referral code <span class="text-secondary">(optional)</span></label>
        <input type="text" id="f_referral_code" class="form-control" maxlength="30" autocomplete="off" spellcheck="false"
               placeholder="e.g. JPD-UP-000042" style="text-transform:uppercase">
      </div>
    <?php endif; ?>

    <!-- Security verification: the question is generated and checked on the
         server; only its id and text are on this page, never the answer. -->
    <div class="mb-3" id="captchaWrap">
      <label class="form-label small d-block" for="f_captcha_answer">Security verification</label>
      <div class="d-flex flex-wrap align-items-center gap-2 border rounded-3 px-3 py-2 bg-body-tertiary">
        <span class="small text-secondary">Solve the following question:</span>
        <span class="fw-semibold" id="captchaQuestion" aria-live="polite"><?= Security::e($captcha['question'] ?? '') ?></span>
        <button type="button" class="btn btn-sm btn-link ms-auto px-0 text-decoration-none" id="captchaRefresh">
          <i class="bi bi-arrow-clockwise me-1" aria-hidden="true"></i>New question
        </button>
      </div>
      <input type="hidden" id="f_captcha_id" value="<?= Security::e($captcha['id'] ?? '') ?>">
      <input type="text" name="captcha_answer" id="f_captcha_answer" class="form-control mt-2" required
             inputmode="numeric" pattern="[0-9]*" maxlength="4" autocomplete="off" spellcheck="false"
             placeholder="Enter your answer" aria-describedby="captchaQuestion captchaError">
      <div class="invalid-feedback" id="captchaError"></div>
    </div>

    <button class="btn btn-primary w-100" type="submit" id="signupBtn">
      <i class="bi bi-credit-card me-1" id="signupBtnIcon"></i><span id="signupBtnLabel">Pay &amp; create my account</span>
    </button>
    <p class="text-secondary small text-center mt-2 mb-0" id="signupPayNote">
      You'll be securely redirected to pay by card, UPI, or netbanking.
    </p>
  </form>

  <?php endif; ?>

  <div class="text-center mt-3">
    <a href="/login" class="small text-decoration-none">Already have an account? Sign in</a>
  </div>
</div>

<?php if (!empty($razorpayConfigured)): ?>
<script src="https://checkout.razorpay.com/v1/checkout.js"></script>
<script src="<?= asset('/js/email-verify.js') ?>"></script>
<script>
(function(){
  var csrf = <?= json_encode($csrf) ?>;
  var form = document.getElementById('signupForm');
  // Step 1 (mandatory): confirm the email address with a one-time code. The server enforces this on /signup/start.
  var emailCheck = EmailVerify.attach(document.getElementById('f_email'), {
    request: function (action, email, code) {
      return fetch('/signup/email-otp/' + (action === 'send' ? 'send' : 'verify'), {
        method: 'POST', headers: {'Content-Type': 'application/json'}, credentials: 'same-origin',
        body: JSON.stringify({ email: email, code: code, _csrf: csrf })
      }).then(function (r) { return r.json(); });
    }
  });
  var btn = document.getElementById('signupBtn');
  var msgBox = document.getElementById('signupMsg');

  function showMsg(text, isError){
    msgBox.innerHTML = '<div class="alert alert-' + (isError?'danger':'secondary') + ' py-2 small">' + text + '</div>';
  }

  // When a tier is picked, show that tier's real price on the cadence
  // buttons (falls back to the flat rate already rendered server-side if
  // the tier has no price set for a cadence).
  function updateCadencePrices(){
    var tierEl = form.querySelector('input[name="tier"]:checked');
    if (!tierEl) return;
    var fmt = function(v){ return '₹' + Number(v).toLocaleString('en-IN', {minimumFractionDigits:2, maximumFractionDigits:2}); };
    form.querySelectorAll('.cadence-price').forEach(function(el){
      var cadence = el.getAttribute('data-cadence');
      var val = cadence === 'yearly' ? tierEl.getAttribute('data-yearly') : tierEl.getAttribute('data-monthly');
      // An active admin discount: show the original struck through, then the
      // payable price (the amount the server will charge), and the saving.
      var orig = cadence === 'yearly' ? tierEl.getAttribute('data-yearly-orig') : tierEl.getAttribute('data-monthly-orig');
      if (!val) return;
      if (orig) {
        var save = Math.round((Number(orig) - Number(val)) * 100) / 100;
        var pct = Math.round(save / Number(orig) * 10000) / 100;
        el.innerHTML = '<s class="text-secondary">' + fmt(orig) + '</s> ' + fmt(val)
          + '<span class="d-block text-success">Save ' + pct + '% (' + fmt(save) + ')</span>';
      } else {
        el.textContent = fmt(val);
      }
    });
  }
  // The Demo tier is free and has no monthly/yearly cadence — hide the
  // billing-cycle picker and relabel the submit button while it's selected.
  var billingWrap = document.getElementById('billingCycleWrap');
  var payNote = document.getElementById('signupPayNote');
  var btnIcon = document.getElementById('signupBtnIcon');
  var btnLabel = document.getElementById('signupBtnLabel');
  function isDemoSelected(){
    var tierEl = form.querySelector('input[name="tier"]:checked');
    return !!(tierEl && tierEl.getAttribute('data-demo') === '1');
  }
  function updateDemoMode(){
    var demo = isDemoSelected();
    billingWrap.style.display = demo ? 'none' : '';
    payNote.style.display = demo ? 'none' : '';
    btnIcon.className = demo ? 'bi bi-rocket-takeoff me-1' : 'bi bi-credit-card me-1';
    btnLabel.textContent = demo ? 'Start my free demo' : 'Pay & create my account';
  }
  form.querySelectorAll('input[name="tier"]').forEach(function(el){
    el.addEventListener('change', function(){ updateCadencePrices(); updateDemoMode(); });
  });

  // ---- Security question (server-generated, server-verified, single use) ----
  var capQ = document.getElementById('captchaQuestion');
  var capId = document.getElementById('f_captcha_id');
  var capAns = document.getElementById('f_captcha_answer');
  var capErr = document.getElementById('captchaError');
  var capBtn = document.getElementById('captchaRefresh');
  function captchaError(text){
    capErr.textContent = text || '';
    capAns.classList.toggle('is-invalid', !!text);
  }
  // Fetch a new question (invalidating the current one). Only the question
  // is replaced — every other field keeps what the user typed.
  function refreshCaptcha(keepError){
    capBtn.disabled = true;
    return fetch('/signup/captcha', {
      method: 'POST', headers: {'Content-Type':'application/json'},
      body: JSON.stringify({ _csrf: csrf, captcha_id: capId.value })
    })
    .then(function(r){ return r.json(); })
    .then(function(resp){
      if (resp && resp.success && resp.captcha) {
        capId.value = resp.captcha.id;
        capQ.textContent = resp.captcha.question;
        capAns.value = '';
        if (!keepError) captchaError('');
      } else {
        captchaError((resp && resp.message) || 'Could not load a new question. Please reload the page.');
      }
    })
    .catch(function(){ captchaError('Could not load a new question. Please check your connection and try again.'); })
    .then(function(){ capBtn.disabled = false; });
  }
  capBtn.addEventListener('click', function(){ refreshCaptcha(false); capAns.focus(); });
  capAns.addEventListener('input', function(){
    capAns.value = capAns.value.replace(/[^0-9]/g, '').slice(0, 4);
    capAns.setCustomValidity('');
    if (capAns.classList.contains('is-invalid')) captchaError('');
  });
  // Left empty, the browser's own "required" check (used by every field on
  // this form) stops the submit — give it the security-question wording.
  capAns.addEventListener('invalid', function(){
    if (!capAns.value) capAns.setCustomValidity('Please solve the security question.');
  });
  updateCadencePrices();
  updateDemoMode();

  form.addEventListener('submit', function(e){
    e.preventDefault();
    msgBox.innerHTML = '';
    var demo = isDemoSelected();
    var planEl = form.querySelector('input[name="plan"]:checked');
    var tierEl = form.querySelector('input[name="tier"]:checked');
    var data = {
      pharmacy_name: document.getElementById('f_pharmacy_name').value.trim(),
      owner_name: document.getElementById('f_owner_name').value.trim(),
      email: document.getElementById('f_email').value.trim(),
      phone: document.getElementById('f_phone').value.trim(),
      registration_number: document.getElementById('f_registration_number').value.trim(),
      gst_number: document.getElementById('f_gst_number').value.trim().toUpperCase(),
      password: document.getElementById('f_password').value,
      plan: demo ? 'demo' : (planEl ? planEl.value : ''),
      tier: tierEl ? tierEl.value : '',
      captcha_id: capId.value,
      captcha_answer: capAns.value.trim(),
      referral_code: (document.getElementById('f_referral_code') || {value: ''}).value.trim().toUpperCase(),
      _csrf: csrf
    };
    if (!emailCheck.isVerified()) { emailCheck.focus(); return; }
    if (!data.tier) { showMsg('Please choose a plan tier.', true); return; }
    if (!data.plan) { showMsg('Please choose a billing cycle.', true); return; }
    if (!data.registration_number) { showMsg('Please enter your pharmacy Registration Number.', true); return; }
    if (!data.captcha_answer) { captchaError('Please solve the security question.'); capAns.focus(); return; }
    captchaError('');

    btn.disabled = true;
    var originalHtml = btn.innerHTML;
    btn.innerHTML = 'Starting…';

    fetch('/signup/start', {
      method: 'POST', headers: {'Content-Type':'application/json'}, body: JSON.stringify(data)
    })
    .then(function(r){ return r.json(); })
    .then(function(resp){
      if (!resp.success) {
        if (resp.captcha_error) {
          captchaError(resp.message || 'Incorrect answer. Please try again.');
          capAns.focus();
        } else {
          showMsg(resp.message || 'Could not start signup.', true);
        }
        // Every attempt uses up the question on the server — show a new one
        // (the button stays disabled until it has arrived, so a quick retry
        // can't resubmit the used-up question).
        refreshCaptcha(!!resp.captcha_error).then(function(){ btn.disabled = false; btn.innerHTML = originalHtml; });
        return;
      }
      // A paid signup continues in the Razorpay window; the question was used
      // up, so have a new one ready in case the window is closed and retried.
      if (!resp.immediate) refreshCaptcha(false);
      if (resp.immediate) {
        // Demo tier: the account was already created server-side, no
        // payment step needed — same success redirect as a paid signup
        // uses after /signup/verify confirms payment.
        showMsg('Account created — redirecting…', false);
        window.location.href = '/dashboard';
        return;
      }
      var options = {
        key: resp.key_id, amount: resp.amount, currency: resp.currency,
        name: resp.name, description: resp.description, order_id: resp.order_id,
        prefill: { name: resp.prefill_name, email: resp.prefill_email, contact: resp.prefill_contact },
        theme: { color: '#0f766e' },
        handler: function(response){
          showMsg('Confirming your payment…', false);
          fetch('/signup/verify', {
            method: 'POST', headers: {'Content-Type':'application/json'},
            body: JSON.stringify({
              razorpay_order_id: response.razorpay_order_id,
              razorpay_payment_id: response.razorpay_payment_id,
              razorpay_signature: response.razorpay_signature,
              _csrf: csrf
            })
          })
          .then(function(r){ return r.json(); })
          .then(function(v){
            if (v.success) {
              showMsg('Account created — redirecting…', false);
              window.location.href = '/dashboard';
            } else {
              showMsg(v.message || 'Payment could not be confirmed. If money was deducted, contact support.', true);
              btn.disabled = false; btn.innerHTML = originalHtml;
            }
          })
          .catch(function(){
            showMsg('Network error confirming payment. If money was deducted, contact support.', true);
            btn.disabled = false; btn.innerHTML = originalHtml;
          });
        },
        modal: { ondismiss: function(){
          showMsg('Payment window closed. No charge was made.', false);
          btn.disabled = false; btn.innerHTML = originalHtml;
        }}
      };
      var rzp = new Razorpay(options);
      rzp.on('payment.failed', function(resp){
        showMsg('Payment failed: ' + (resp.error && resp.error.description ? resp.error.description : 'please try again.'), true);
        btn.disabled = false; btn.innerHTML = originalHtml;
      });
      rzp.open();
      btn.disabled = false; btn.innerHTML = originalHtml;
    })
    .catch(function(err){
      showMsg((err && err.message) || 'Network error. Please try again.', true);
      refreshCaptcha(false).then(function(){ btn.disabled = false; btn.innerHTML = originalHtml; });
    });
  });
})();
</script>
<?php endif; ?>
</body>
</html>
