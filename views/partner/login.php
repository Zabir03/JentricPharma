<?php use App\Core\Security; $title = 'Sign in'; $me = null; require __DIR__ . '/_top.php'; ?>
<div class="auth-card">
  <div class="text-center mb-4">
    <span class="brand-mark brand-mark-lg"><i class="bi bi-capsule-pill"></i></span>
    <h1 class="h4 mt-3 mb-1">Partner portal</h1>
    <p class="text-secondary small mb-0">For Co-Super, State and District Administrators</p>
  </div>
  <?php if (!empty($flash)): ?><div class="alert alert-<?= $flash['type'] === 'error' ? 'danger' : 'success' ?> py-2 small"><?= Security::e($flash['msg']) ?></div><?php endif; ?>
  <?php if (!empty($error)): ?><div class="alert alert-danger py-2 small" role="alert"><?= Security::e($error) ?></div><?php endif; ?>
  <form method="post" action="/partner/login" autocomplete="on">
    <input type="hidden" name="_csrf" value="<?= Security::e($csrf) ?>">
    <div class="mb-3">
      <label class="form-label small" for="p_email">Email</label>
      <input type="email" name="email" id="p_email" class="form-control" required autofocus value="<?= Security::e($email ?? '') ?>" autocomplete="username">
    </div>
    <div class="mb-3">
      <label class="form-label small" for="p_password">Password</label>
      <input type="password" name="password" id="p_password" class="form-control" required autocomplete="current-password">
    </div>
    <button class="btn btn-primary w-100">Sign in</button>
  </form>
  <div class="text-center mt-3 small"><a href="/partner/forgot">Forgot password?</a></div>
  <p class="text-secondary small text-center mt-3 mb-0">New administrators join through an invitation link from the platform team or their State Administrator.</p>
</div>
<?php require __DIR__ . '/_bottom.php'; ?>
