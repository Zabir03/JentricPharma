<?php
use App\Core\Security;
use App\Referral\{Money, Partners, Web};
$title = 'Overview'; $tab = 'overview'; require __DIR__ . '/_nav.php';
$sum = fn(string $tier, string $st) => (int)($counts[$tier][$st] ?? 0);
?>
<div class="row g-3 mt-1">
  <?php foreach (Partners::TIERS as $t => $label): ?>
    <div class="col-md-4"><div class="card-soft p-3 h-100">
      <div class="small text-secondary"><?= $label ?>s</div>
      <div class="fs-4 fw-semibold"><?= $sum($t, 'approved') ?> <span class="fs-6 fw-normal text-secondary">active</span></div>
      <div class="small text-secondary"><?= $sum($t, 'pending') ?> pending · <?= $sum($t, 'suspended') ?> suspended</div>
    </div></div>
  <?php endforeach; ?>
  <div class="col-6 col-md-3"><div class="card-soft p-3 h-100"><div class="small text-secondary">Commissions earned</div><div class="fw-semibold"><?= Money::fmt($totals['earned']) ?></div><div class="small text-secondary">adjustments <?= Money::fmt($totals['adjusted']) ?></div></div></div>
  <div class="col-6 col-md-3"><div class="card-soft p-3 h-100"><div class="small text-secondary">Reversed</div><div class="fw-semibold"><?= Money::fmt($totals['reversed']) ?></div></div></div>
  <div class="col-6 col-md-3"><div class="card-soft p-3 h-100"><div class="small text-secondary">Held (not yet released)</div><div class="fw-semibold"><?= Money::fmt($totals['held']) ?></div></div></div>
  <div class="col-6 col-md-3"><div class="card-soft p-3 h-100"><div class="small text-secondary">Paid out</div><div class="fw-semibold"><?= Money::fmt((int)($payouts['paid']['sum'] ?? 0)) ?></div></div></div>
</div>

<?php $h = $health; ?>
<div class="card-soft p-3 mt-3" data-health>
  <div class="d-flex flex-wrap justify-content-between align-items-start gap-2">
    <h2 class="h6 mb-0">Payments &amp; referral health</h2>
    <a class="small" href="/admin/referrals/transactions">All referral transactions</a>
  </div>
  <ul class="list-unstyled small mb-0 mt-2">
    <li class="py-1"><i class="bi <?= $h['enabled'] ? 'bi-check-circle text-success' : 'bi-x-circle text-danger' ?> me-1"></i>Referral programme is <strong><?= $h['enabled'] ? 'on' : 'OFF — no referral is captured or credited' ?></strong>.</li>
    <li class="py-1"><i class="bi <?= $h['rules'] ? 'bi-check-circle text-success' : 'bi-x-circle text-danger' ?> me-1"></i><?= $h['rules'] ? $h['rules'] . ' commission rule(s) in force.' : '<strong>No commission rule is in force</strong> — referred purchases are recorded but earn ₹0.' ?> <a href="/admin/referrals/rules">Rules</a></li>
    <li class="py-1"><i class="bi <?= $h['testMode'] ? 'bi-cone-striped text-warning' : 'bi-check-circle text-success' ?> me-1"></i>Razorpay is in <strong><?= $h['testMode'] ? 'TEST mode' : 'live mode' ?></strong><?= $h['testMode'] ? ' — purchases are test payments; their commissions are labelled "Test" and are never paid out' : '' ?>.
      <?= !empty($totals['test_net']) ? 'Test-mode commissions so far: ' . Money::fmt((int)$totals['test_net']) . ' (not included in the figures above).' : '' ?></li>
    <li class="py-1"><i class="bi <?= $h['webhookOk'] ? 'bi-check-circle text-success' : 'bi-exclamation-triangle text-warning' ?> me-1"></i><?= $h['webhookOk'] ? 'Last verified Razorpay webhook: ' . Security::e($h['webhookOk']) . '.' : 'No Razorpay webhook has reached the site yet. Payments still complete through the customer\'s browser; for a customer who closed the page after paying, use "Check with Razorpay".' ?>
      <?= $h['webhookRejected'] ? '<span class="text-danger">Last rejected webhook (wrong secret?): ' . Security::e($h['webhookRejected']) . '.</span>' : '' ?> <a href="/admin/settings/razorpay">Razorpay settings</a></li>
    <li class="py-1 d-flex flex-wrap align-items-center gap-2"><span><i class="bi <?= $h['unfinished'] ? 'bi-hourglass-split text-warning' : 'bi-check-circle text-success' ?> me-1"></i><?= (int)$h['unfinished'] ?> checkout(s) from the last 7 days started but not confirmed on this site.</span>
      <?php if ($h['unfinished']): ?><form method="post" action="/admin/settings/razorpay/reconcile" class="d-inline"><input type="hidden" name="_csrf" value="<?= Security::e($csrf) ?>"><input type="hidden" name="_back" value="/admin/referrals"><button class="btn btn-sm btn-outline-primary py-0">Check with Razorpay</button></form><?php endif; ?></li>
    <li class="py-1"><i class="bi <?= $h['noCommission'] ? 'bi-x-circle text-danger' : 'bi-check-circle text-success' ?> me-1"></i><?= $h['noCommission'] ? '<strong>' . (int)$h['noCommission'] . ' referred purchase(s) need attention</strong> (credited nothing, or failed).' : 'Every referred purchase so far was credited.' ?> <a href="/admin/referrals/flags">Review flags</a> · <a href="/admin/referrals/ledger">Trace a purchase</a></li>
  </ul>
</div>

<div class="row g-3 mt-1">
  <div class="col-md-4"><a class="card-soft p-3 d-block text-decoration-none h-100" href="/admin/referrals/payouts"><div class="small text-secondary">Payout requests waiting</div><div class="fs-5 fw-semibold"><?= (int)($payouts['requested']['count'] ?? 0) ?> requested · <?= (int)($payouts['approved']['count'] ?? 0) ?> approved</div></a></div>
  <div class="col-md-4"><a class="card-soft p-3 d-block text-decoration-none h-100" href="/admin/referrals/payouts"><div class="small text-secondary">Bank details to verify</div><div class="fs-5 fw-semibold"><?= (int)$pendingBanks ?></div></a></div>
  <div class="col-md-4"><a class="card-soft p-3 d-block text-decoration-none h-100" href="/admin/referrals/flags"><div class="small text-secondary">Open review flags</div><div class="fs-5 fw-semibold <?= $flagsOpen ? 'text-danger' : '' ?>"><?= (int)$flagsOpen ?></div></a></div>
</div>

<div class="card-soft p-0 mt-3">
  <div class="p-3 pb-0 d-flex justify-content-between"><h2 class="h6">Applications waiting for review</h2><a class="small" href="/admin/referrals/partners?status=pending">All pending</a></div>
  <div class="table-responsive"><table class="table table-sm align-middle mb-0">
    <thead><tr><th>Applicant</th><th>Role</th><th>Region</th><th>Invited by</th><th>KYC</th><th>Applied</th></tr></thead>
    <tbody>
    <?php foreach ($pending['rows'] as $r): ?>
      <tr><td class="small"><a href="/admin/referrals/partner?id=<?= (int)$r['id'] ?>"><?= Security::e($r['full_name']) ?></a><br><code class="small"><?= Security::e($r['application_ref']) ?></code></td>
        <td class="small"><?= Security::e(Partners::TIERS[$r['tier']]) ?></td>
        <td class="small"><?= Security::e(trim(($r['district_name'] ? $r['district_name'] . ', ' : '') . ($r['state_name'] ?? 'All India'))) ?></td>
        <td class="small"><?= Security::e($r['parent_name'] ?? 'Platform') ?></td>
        <td><?= Web::statusBadge($r['kyc_status']) ?></td>
        <td class="small text-secondary"><?= Security::e(date('d M Y', strtotime($r['created_at']))) ?></td></tr>
    <?php endforeach; ?>
    <?php if (!$pending['rows']): ?><tr><td colspan="6" class="text-center text-secondary py-3">Nothing waiting.</td></tr><?php endif; ?>
    </tbody></table></div>
</div>

<div class="card-soft p-3 mt-3" style="max-width:640px">
  <h2 class="h6">Void a pharmacy's referral</h2>
  <p class="small text-secondary">Stops all future commissions for that pharmacy (past ledger entries stay; reverse them individually if needed).</p>
  <form method="post" action="/admin/referrals/attribution/void" class="row g-2" onsubmit="return confirm('Void this referral? Future payments by this pharmacy will earn no commission.');">
    <input type="hidden" name="_csrf" value="<?= Security::e($csrf) ?>">
    <div class="col-sm-4"><input name="pharmacy_id" class="form-control form-control-sm" inputmode="numeric" placeholder="Pharmacy ID" required></div>
    <div class="col-sm-8"><input name="reason" class="form-control form-control-sm" placeholder="Reason (required)" required maxlength="500"></div>
    <div class="col-12"><button class="btn btn-sm btn-outline-danger">Void referral</button></div>
  </form>
</div>
<?php require __DIR__ . '/../../layouts/footer.php'; ?>
