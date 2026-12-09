<?php
use App\Core\Security;
use App\Referral\Partners;
$title = 'Verify an ID card'; $me = null; require __DIR__ . '/_top.php';
$labels = ['active' => ['success', 'bi-patch-check-fill', 'Active — this is a current JentricPharma administrator'],
    'suspended' => ['danger', 'bi-x-octagon-fill', 'Not active — this administrator is currently suspended'],
    'inactive' => ['danger', 'bi-x-octagon-fill', 'Not active — this card has been withdrawn'],
    'expired' => ['warning', 'bi-clock-history', 'Expired — this card is past its validity date']];
?>
<div class="auth-card">
  <h1 class="h5 mb-3"><i class="bi bi-qr-code-scan me-2"></i>ID card verification</h1>
  <?php if ($state === 'limited'): ?>
    <div class="alert alert-warning small mb-0">Too many checks from this connection. Please try again later.</div>
  <?php elseif (!$card): ?>
    <div class="alert alert-danger small mb-0"><strong>This card could not be verified.</strong> The code is not genuine or the card has been replaced. Do not rely on it.</div>
  <?php else: [$cls, $icon, $text] = $labels[$state]; ?>
    <div class="alert alert-<?= $cls ?> small"><i class="bi <?= $icon ?> me-1"></i><strong><?= Security::e($text) ?></strong></div>
    <dl class="row small mb-0 text-break">
      <dt class="col-5 text-secondary fw-normal">Name</dt><dd class="col-7"><?= Security::e($card['full_name']) ?></dd>
      <dt class="col-5 text-secondary fw-normal">Role</dt><dd class="col-7"><?= Security::e(Partners::TIERS[$card['tier']]) ?></dd>
      <dt class="col-5 text-secondary fw-normal">Admin ID</dt><dd class="col-7"><code><?= Security::e($card['admin_code']) ?></code></dd>
      <dt class="col-5 text-secondary fw-normal">Region</dt><dd class="col-7"><?= Security::e($card['tier'] === 'co' ? 'All India' : trim(($card['district_name'] ? $card['district_name'] . ', ' : '') . $card['state_name'])) ?></dd>
      <dt class="col-5 text-secondary fw-normal">Valid until</dt><dd class="col-7"><?= Security::e(date('d M Y', strtotime((string)$card['card_valid_until']))) ?></dd>
    </dl>
    <p class="small text-secondary mt-3 mb-0">Administrators never collect cash on the platform's behalf. Subscriptions are paid only through the secure online checkout.</p>
  <?php endif; ?>
</div>
<?php require __DIR__ . '/_bottom.php'; ?>
