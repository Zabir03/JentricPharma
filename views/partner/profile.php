<?php
use App\Core\Security;
use App\Referral\Partners;
$title = 'Profile'; $active = 'profile'; require __DIR__ . '/_top.php';
?>
<div class="page-head"><h1 class="h4 mb-1">Profile &amp; password</h1></div>
<div class="row g-3 mt-1">
  <div class="col-lg-6"><div class="card-soft p-3 h-100">
    <dl class="row small mb-0 text-break">
      <dt class="col-5 text-secondary fw-normal">Name</dt><dd class="col-7"><?= Security::e($me['full_name']) ?></dd>
      <dt class="col-5 text-secondary fw-normal">Role</dt><dd class="col-7"><?= Security::e(Partners::TIERS[$me['tier']]) ?></dd>
      <dt class="col-5 text-secondary fw-normal">Admin ID</dt><dd class="col-7"><code><?= Security::e($me['admin_code']) ?></code></dd>
      <dt class="col-5 text-secondary fw-normal">Region</dt><dd class="col-7"><?= Security::e($me['tier'] === 'co' ? 'All India' : trim(($me['district_name'] ? $me['district_name'] . ', ' : '') . $me['state_name'])) ?></dd>
      <dt class="col-5 text-secondary fw-normal">Email</dt><dd class="col-7"><?= Security::e($me['email']) ?></dd>
      <dt class="col-5 text-secondary fw-normal">Mobile</dt><dd class="col-7"><?= Security::e($me['phone']) ?></dd>
      <dt class="col-5 text-secondary fw-normal">ID card valid until</dt><dd class="col-7"><?= $me['card_valid_until'] ? Security::e(date('d M Y', strtotime($me['card_valid_until']))) : '—' ?></dd>
    </dl>
    <p class="small text-secondary mt-3 mb-0">To correct your name, contact details or region, ask the platform team — they can update them for you.</p>
  </div></div>
  <div class="col-lg-6"><div class="card-soft p-3 h-100">
    <h2 class="h6">Change password</h2>
    <?php if (!empty($error)): ?><div class="alert alert-danger py-2 small" role="alert"><?= Security::e($error) ?></div><?php endif; ?>
    <form method="post" action="/partner/password" class="row g-2">
      <input type="hidden" name="_csrf" value="<?= Security::e($csrf) ?>">
      <div class="col-12"><label class="form-label small" for="pw0">Current password</label><input type="password" name="current_password" id="pw0" class="form-control" required autocomplete="current-password"></div>
      <div class="col-sm-6"><label class="form-label small" for="pw1">New password</label><input type="password" name="password" id="pw1" class="form-control" required minlength="10" autocomplete="new-password"></div>
      <div class="col-sm-6"><label class="form-label small" for="pw2">Repeat new password</label><input type="password" name="password_confirm" id="pw2" class="form-control" required minlength="10" autocomplete="new-password"></div>
      <div class="col-12"><button class="btn btn-primary btn-sm">Change password</button></div>
    </form>
  </div></div>
</div>
<?php require __DIR__ . '/_bottom.php'; ?>
