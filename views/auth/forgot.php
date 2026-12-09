<?php use App\Core\Security; $title='Forgot password — JentricPharma';
// standalone auth page (no sidebar)
?><!doctype html>
<html lang="en"><head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= $title ?></title>
<link rel="icon" href="/favicon.ico" sizes="any">
<link rel="icon" type="image/svg+xml" href="/apexpharma-logo.svg">
<link rel="apple-touch-icon" href="/apexpharma-180.png">
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
<link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.css" rel="stylesheet">
<style>body{background:#f4f6f8}.box{max-width:420px;margin:7vh auto;background:#fff;border:1px solid #e5e9ed;border-radius:16px;padding:2rem}</style>
</head><body>
<div class="box">
  <h1 class="h4 mb-1">Reset password</h1>

  <?php if (!empty($error)): ?>
    <div class="alert alert-danger py-2 small"><?= Security::e($error) ?></div>
  <?php endif; ?>

  <?php if (empty($sent)): ?>
    <p class="text-secondary small">Enter your email and we'll send a 6-digit reset code.</p>
    <form method="post" action="/forgot">
      <input type="hidden" name="_csrf" value="<?= Security::e($csrf) ?>">
      <div class="mb-3">
        <label class="form-label small">Email</label>
        <input name="email" type="email" class="form-control" required value="<?= Security::e($email) ?>">
      </div>
      <button class="btn btn-primary w-100">Send reset code</button>
    </form>
  <?php else: ?>
    <p class="text-secondary small">If an account exists for <strong><?= Security::e($email) ?></strong>, a 6-digit code has been sent. Enter it below with your new password.</p>
    <form method="post" action="/forgot/reset">
      <input type="hidden" name="_csrf" value="<?= Security::e($csrf) ?>">
      <input type="hidden" name="email" value="<?= Security::e($email) ?>">
      <div class="mb-3">
        <label class="form-label small">6-digit code</label>
        <input name="code" inputmode="numeric" maxlength="6" class="form-control text-center" style="letter-spacing:.3em" placeholder="000000" required>
      </div>
      <div class="mb-3">
        <label class="form-label small">New password</label>
        <input name="new_password" type="password" minlength="8" class="form-control" required placeholder="min 8 characters">
      </div>
      <button class="btn btn-primary w-100">Reset password</button>
    </form>
    <form method="post" action="/forgot" class="mt-2">
      <input type="hidden" name="_csrf" value="<?= Security::e($csrf) ?>">
      <input type="hidden" name="email" value="<?= Security::e($email) ?>">
      <button class="btn btn-link btn-sm p-0">Didn't get it? Resend code</button>
    </form>
  <?php endif; ?>

  <hr class="my-3">
  <a href="/login" class="small text-decoration-none"><i class="bi bi-arrow-left me-1"></i>Back to login</a>
</div>
</body></html>
