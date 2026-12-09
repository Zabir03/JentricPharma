<?php use App\Core\Security; $title = 'Sign in — JentricPharma'; ?>
<!doctype html>
<html lang="en" data-bs-theme="light">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
<title><?= $title ?></title>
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
<div class="auth-card">
  <div class="text-center mb-4">
    <span class="brand-mark brand-mark-lg"><i class="bi bi-capsule-pill"></i></span>
    <h1 class="h4 mt-3 mb-1">JentricPharma</h1>
    <p class="text-secondary small mb-0">Pharmacy Management Platform</p>
  </div>

  <?php if (!empty($error)): ?>
    <div class="alert alert-danger py-2 small"><?= Security::e($error) ?></div>
  <?php endif; ?>

  <form method="post" action="/login" autocomplete="on">
    <input type="hidden" name="_csrf" value="<?= Security::e($csrf) ?>">
    <div class="mb-3">
      <label class="form-label small">Email</label>
      <input type="email" name="email" class="form-control" required autofocus
             placeholder="you@pharmacy.com">
    </div>
    <div class="mb-3">
      <label class="form-label small">Password</label>
      <input type="password" name="password" class="form-control" required
             placeholder="••••••••">
    </div>
    <button class="btn btn-primary w-100" type="submit">Sign in</button>
    <div class="text-center mt-3">
      <a href="/forgot" class="small text-decoration-none">Forgot password?</a>
    </div>
  </form>

  
</div>
<script src="<?= asset('/js/app.js') ?>"></script>
</body>
</html>
