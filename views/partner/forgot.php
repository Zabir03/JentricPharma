<?php use App\Core\Security; $title = 'Reset password'; $me = null; require __DIR__ . '/_top.php'; ?>
<div class="auth-card">
  <h1 class="h5 mb-3">Reset your partner password</h1>
  <?php if (!empty($error)): ?><div class="alert alert-danger py-2 small" role="alert"><?= Security::e($error) ?></div><?php endif; ?>
  <?php if (empty($sent)): ?>
    <form method="post" action="/partner/forgot">
      <input type="hidden" name="_csrf" value="<?= Security::e($csrf) ?>">
      <label class="form-label small" for="f_email">Your email</label>
      <input type="email" name="email" id="f_email" class="form-control mb-3" required value="<?= Security::e($email ?? '') ?>">
      <button class="btn btn-primary w-100">Email me a code</button>
    </form>
  <?php else: ?>
    <p class="small text-secondary">If an active partner account uses that address, a 6-digit code is on its way. It expires in 15 minutes.</p>
    <form method="post" action="/partner/forgot/reset">
      <input type="hidden" name="_csrf" value="<?= Security::e($csrf) ?>">
      <input type="hidden" name="email" value="<?= Security::e($email ?? '') ?>">
      <label class="form-label small" for="f_code">Code</label>
      <input name="code" id="f_code" class="form-control mb-2" inputmode="numeric" pattern="\d{6}" maxlength="6" required autocomplete="one-time-code">
      <label class="form-label small" for="f_pw">New password</label>
      <input type="password" name="password" id="f_pw" class="form-control mb-2" minlength="10" required autocomplete="new-password">
      <label class="form-label small" for="f_pw2">Repeat new password</label>
      <input type="password" name="password_confirm" id="f_pw2" class="form-control mb-3" minlength="10" required autocomplete="new-password">
      <button class="btn btn-primary w-100">Set new password</button>
    </form>
  <?php endif; ?>
  <div class="text-center mt-3 small"><a href="/partner/login">Back to sign in</a></div>
</div>
<?php require __DIR__ . '/_bottom.php'; ?>
