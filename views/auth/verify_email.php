<?php use App\Core\Security; $title='Verify email — JentricPharma';
require __DIR__ . '/../layouts/header.php'; ?>

<div class="page-head">
  <h1 class="h4 mb-1">Verify your email</h1>
  <p class="text-secondary mb-0">We sent a 6-digit code to <strong><?= Security::e($user['email']) ?></strong></p>
</div>

<?php if (!empty($notice)): ?>
  <div class="alert alert-<?= $notice['type']==='error'?'danger':'success' ?> py-2 small mt-2"><?= Security::e($notice['msg']) ?></div>
<?php endif; ?>

<form method="post" action="/verify-email/check" class="card-soft mt-3" style="max-width:360px">
  <input type="hidden" name="_csrf" value="<?= Security::e($csrf) ?>">
  <label class="form-label small">Enter the 6-digit code</label>
  <input name="code" inputmode="numeric" pattern="[0-9]*" maxlength="6" autocomplete="one-time-code"
         class="form-control form-control-lg text-center" style="letter-spacing:.4em" placeholder="000000" autofocus required>
  <button class="btn btn-primary w-100 mt-3">Verify</button>
</form>

<form method="post" action="/verify-email/resend" class="mt-2">
  <input type="hidden" name="_csrf" value="<?= Security::e($csrf) ?>">
  <button class="btn btn-link btn-sm p-0">Didn't get it? Resend code</button>
</form>

<p class="small text-secondary mt-3" style="max-width:360px">
  The code expires in 15 minutes. For your security, it can be entered a limited number of times.
</p>

<details class="mt-3" style="max-width:360px">
  <summary class="small">Wrong email address? Correct it</summary>
  <form method="post" action="/verify-email/change" class="card-soft mt-2">
    <input type="hidden" name="_csrf" value="<?= Security::e($csrf) ?>">
    <label class="form-label small" for="ve_new_email">Correct email address</label>
    <input type="email" name="email" id="ve_new_email" class="form-control" required maxlength="150" autocomplete="email">
    <button class="btn btn-outline-primary btn-sm w-100 mt-2">Save and send a new code</button>
    <p class="small text-secondary mt-2 mb-0">
      You can correct your address only until it is verified. Once verified, your email address is permanent and cannot
      be changed by you or by anyone else.
    </p>
  </form>
</details>

<?php require __DIR__ . '/../layouts/footer.php'; ?>
