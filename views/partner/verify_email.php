<?php use App\Core\Security; $title = 'Confirm your email'; $me = null; require __DIR__ . '/_top.php';
// show the address partly masked: enough to recognise it, not enough to harvest it from a shoulder-surfed screen
$at = strpos($email, '@');
$masked = $at === false ? $email : (mb_substr($email, 0, min(2, $at)) . str_repeat('•', max(1, $at - 2)) . substr($email, $at));
?>
<div class="auth-card">
  <div class="text-center mb-4">
    <span class="brand-mark brand-mark-lg"><i class="bi bi-envelope-check"></i></span>
    <h1 class="h4 mt-3 mb-1">Confirm your email address</h1>
    <p class="text-secondary small mb-0">Enter the 6-digit code we sent to <strong><?= Security::e($masked) ?></strong> to finish signing in.</p>
  </div>
  <?php if (!empty($notice)): ?><div class="alert alert-<?= $notice['type'] === 'error' ? 'danger' : 'success' ?> py-2 small" role="status"><?= Security::e($notice['msg']) ?></div><?php endif; ?>
  <form method="post" action="/partner/verify-email" autocomplete="off">
    <input type="hidden" name="_csrf" value="<?= Security::e($csrf) ?>">
    <input type="hidden" name="action" value="verify">
    <label class="form-label small" for="pv_code">Verification code</label>
    <input name="code" id="pv_code" inputmode="numeric" pattern="[0-9]*" maxlength="6" autocomplete="one-time-code" required autofocus
           class="form-control form-control-lg text-center" style="letter-spacing:.4em" placeholder="000000">
    <button class="btn btn-primary w-100 mt-3">Verify and sign in</button>
  </form>
  <form method="post" action="/partner/verify-email" class="text-center mt-2">
    <input type="hidden" name="_csrf" value="<?= Security::e($csrf) ?>">
    <input type="hidden" name="action" value="resend">
    <button class="btn btn-link btn-sm">Didn't get it? Send a new code</button>
  </form>
  <p class="text-secondary small mt-3 mb-0">This is a one-time step. Once confirmed, this email address is permanent for your account and
    cannot be changed. If the address is wrong, contact the platform team before verifying.</p>
  <div class="text-center mt-3 small"><a href="/partner/login">Back to sign in</a></div>
</div>
<?php require __DIR__ . '/_bottom.php'; ?>
