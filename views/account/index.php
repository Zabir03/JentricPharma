<?php use App\Core\Security; $title='My Account — JentricPharma';
require __DIR__ . '/../layouts/header.php'; ?>

<div class="page-head">
  <h1 class="h4 mb-1">My Account</h1>
  <p class="text-secondary mb-0"><?= Security::e($user['name'] ?? '') ?> · <?= Security::e($user['email'] ?? '') ?></p>
</div>

<?php if (!empty($flash)): ?>
  <div class="alert alert-<?= $flash['type']==='error'?'danger':'success' ?> py-2 small mt-2"><?= Security::e($flash['msg']) ?></div>
<?php endif; ?>

<div class="card-soft mt-3" style="max-width:460px">
  <h2 class="h6 mb-3">Change password</h2>
  <form method="post" action="/account/password">
    <input type="hidden" name="_csrf" value="<?= Security::e($csrf) ?>">
    <div class="mb-3">
      <label class="form-label small">Current password</label>
      <input name="current_password" type="password" class="form-control" required>
    </div>
    <div class="mb-3">
      <label class="form-label small">New password</label>
      <input name="new_password" type="password" minlength="8" class="form-control" required placeholder="min 8 characters">
    </div>
    <button class="btn btn-primary">Update password</button>
    <p class="small text-secondary mt-3 mb-0">For your security you'll be logged out and asked to sign in with the new password.</p>
  </form>
</div>

<?php require __DIR__ . '/../layouts/footer.php'; ?>
