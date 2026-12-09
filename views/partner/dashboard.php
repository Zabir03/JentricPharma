<?php
use App\Core\Security;
use App\Referral\{Money, Partners, Web};
$title = 'Dashboard'; $active = 'dashboard'; require __DIR__ . '/_top.php';
$P = $R->partners();
$region = $me['tier'] === 'co' ? 'All India' : trim(($me['district_name'] ? $me['district_name'] . ', ' : '') . $me['state_name']);
?>
<div class="page-head d-flex flex-wrap justify-content-between align-items-start gap-2">
  <div>
    <h1 class="h4 mb-1">Welcome, <?= Security::e($me['full_name']) ?></h1>
    <p class="text-secondary mb-0"><?= Security::e(Partners::TIERS[$me['tier']]) ?> · <?= Security::e($region) ?> · <code><?= Security::e($me['admin_code']) ?></code></p>
  </div>
  <?php if ($me['kyc_status'] === 'approved'): ?><a class="btn btn-outline-secondary btn-sm" href="/partner/id-card"><i class="bi bi-person-badge me-1"></i>Download ID card</a><?php endif; ?>
</div>

<?php if ($me['kyc_status'] !== 'approved'): ?>
  <div class="alert alert-warning small mt-3"><i class="bi bi-person-vcard me-1"></i>KYC status: <strong><?= Security::e(str_replace('_', ' ', $me['kyc_status'])) ?></strong>.
    <?= $me['kyc_note'] ? 'Note from the platform team: ' . Security::e($me['kyc_note']) . ' ' : '' ?>Payouts and your ID card unlock once KYC is approved. <a href="/partner/kyc" class="alert-link">Review documents</a></div>
<?php endif; ?>
<?php if ($P->can($me, 'payouts') && (!$bank || $bank['status'] !== 'verified')): ?>
  <div class="alert alert-light border small"><i class="bi bi-bank me-1"></i><?= !$bank ? 'Add your bank details so payouts can be made.' : 'Bank details: ' . Security::e($bank['status']) . ($bank['review_note'] ? ' — ' . Security::e($bank['review_note']) : '') . '.' ?> <a href="/partner/bank">Bank details</a></div>
<?php endif; ?>

<?php if ($wallet): ?>
<h2 class="h6 mt-4 mb-2">Your earnings</h2>
<div class="row g-3">
  <?php foreach ([['Total earned', $wallet['earned'], 'bi-graph-up', 'Commission credited for referral purchases'], ['Pending', $wallet['held'], 'bi-hourglass-split', 'In the holding period'],
                  ['Available', max(0, $wallet['withdrawable']), 'bi-wallet2', 'Approved and ready to withdraw'], ['Paid out', $wallet['paid'], 'bi-check2-circle', 'Transferred to your bank']] as [$l, $v, $i, $hint]): ?>
    <div class="col-6 col-lg-3"><div class="card-soft p-3 h-100">
      <div class="small text-secondary"><i class="bi <?= $i ?> me-1"></i><?= $l ?></div>
      <div class="fs-5 fw-semibold mt-1"><?= Money::fmt((int)$v) ?></div>
      <div class="small text-secondary"><?= $hint ?></div>
    </div></div>
  <?php endforeach; ?>
</div>
<?php if ($wallet['in_payout'] > 0 || $wallet['reversed'] > 0): ?><p class="small text-secondary mt-2 mb-0"><?= $wallet['in_payout'] > 0 ? Money::fmt((int)$wallet['in_payout']) . ' is in a payout request. ' : '' ?><?= $wallet['reversed'] > 0 ? Money::fmt((int)$wallet['reversed']) . ' was reversed after refunds.' : '' ?></p><?php endif; ?>
<?php if ($wallet['withdrawable'] < 0): ?><p class="small text-danger mt-2">Your balance is <?= Money::fmt($wallet['withdrawable']) ?> after a refund was reversed; it is recovered from future earnings.</p><?php endif; ?>
<?php endif; ?>

<?php if (!empty($stats)): $lv = $stats['live']; $ts = $stats['test']; ?>
<h2 class="h6 mt-4 mb-2">Referral purchases<?= $me['tier'] === 'district' ? '' : ' in your network' ?></h2>
<div class="row g-3">
  <?php $cards = [];
    if ($me['tier'] === 'district') {
        $cl = (int)($linkStats['clicks'] ?? 0);
        $cards[] = ['Customers referred', (string)(int)$customerCount, 'bi-people', 'Pharmacies that signed up through you'];
        $cards[] = ['Link visits', (string)$cl, 'bi-link-45deg', (int)($linkStats['links'] ?? 0) . ' referral link(s)'];
        $cards[] = ['Conversion', $cl > 0 ? number_format(100 * (int)$customerCount / $cl, 1) . '%' : '—', 'bi-funnel', 'Sign-ups per link visit'];
    }
    $cards[] = ['Paid purchases', (string)$lv['purchases'], 'bi-bag-check', 'Successful subscriptions credited'];
    $cards[] = ['Purchase value', Money::fmt($lv['purchase_value']), 'bi-receipt', 'Total paid by these customers'];
    foreach ($cards as [$l, $v, $i, $hint]): ?>
    <div class="col-6 col-lg"><div class="card-soft p-3 h-100">
      <div class="small text-secondary"><i class="bi <?= $i ?> me-1"></i><?= $l ?></div>
      <div class="fs-5 fw-semibold mt-1" data-stat="<?= Security::e(strtolower(str_replace(' ', '_', $l))) ?>"><?= Security::e($v) ?></div>
      <div class="small text-secondary"><?= $hint ?></div>
    </div></div>
  <?php endforeach; ?>
</div>
<?php if ($ts['purchases'] > 0 || !empty($testMode)): ?>
  <div class="alert alert-warning small mt-3 mb-0" data-test-mode>
    <i class="bi bi-cone-striped me-1"></i><strong>Test mode.</strong>
    <?= !empty($testMode) ? 'The platform is taking test payments (Razorpay test mode) — no real money changes hands. ' : '' ?>
    Test purchases credited to you: <strong data-stat="test_purchases"><?= (int)$ts['purchases'] ?></strong>, worth <?= Money::fmt($ts['purchase_value']) ?>,
    your test commission <strong data-stat="test_commission"><?= Money::fmt($ts['earned'] - $ts['reversed']) ?></strong>.
    Test amounts are shown for checking only and are never paid out.
  </div>
<?php endif; ?>
<?php endif; ?>

<div class="row g-3 mt-1">
  <?php if ($me['tier'] === 'district'): ?>
    <div class="col-md-6"><div class="card-soft p-3 h-100">
      <div class="small text-secondary mb-1">Grow your referrals</div>
      <a class="btn btn-sm btn-primary me-1 mb-1" href="/partner/links"><i class="bi bi-share me-1"></i>Share your referral link</a>
      <a class="btn btn-sm btn-outline-secondary mb-1" href="/partner/customers">See customers</a>
      <a class="btn btn-sm btn-outline-secondary mb-1" href="/partner/earnings">Full transaction history</a>
    </div></div>
  <?php elseif ($children): ?>
    <div class="col-md-6"><div class="card-soft p-3 h-100">
      <div class="small text-secondary"><?= $me['tier'] === 'co' ? 'State Administrators' : 'District Administrators' ?> in your network</div>
      <div class="fs-4 fw-semibold"><?= count(array_filter($children, fn($c) => $c['status'] === 'approved')) ?> active</div>
      <span class="small text-secondary"><?= count(array_filter($children, fn($c) => $c['status'] === 'pending')) ?> application(s) pending review</span>
    </div></div>
  <?php endif; ?>
  <?php if ($recent): ?>
  <div class="col-md-6"><div class="card-soft p-3 h-100">
    <div class="small text-secondary mb-2">Recent referral activity</div>
    <?php foreach ($recent as $e): ?>
      <div class="d-flex justify-content-between small border-bottom py-1">
        <span><?= Security::e($e['plan_name'] ?? $e['reason'] ?? ucfirst($e['entry_type'])) ?><?= !empty($e['is_test']) ? ' <span class="badge text-bg-warning">Test</span>' : '' ?><?= $e['pharmacy_name'] ?? null ? ' · ' . Security::e($e['pharmacy_name']) : '' ?> <span class="text-secondary"><?= Security::e(date('d M', strtotime($e['created_at']))) ?></span></span>
        <span class="<?= $e['amount_paise'] < 0 ? 'text-danger' : '' ?>"><?= Money::fmt((int)$e['amount_paise']) ?></span>
      </div>
    <?php endforeach; ?>
    <a class="small" href="/partner/earnings">All earnings</a>
  </div></div>
  <?php endif; ?>
</div>
<?php require __DIR__ . '/_bottom.php'; ?>
