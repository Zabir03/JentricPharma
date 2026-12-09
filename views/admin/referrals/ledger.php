<?php
use App\Core\Security;
use App\Referral\{Money, Partners, Web};
$title = 'Ledger & reports'; $tab = 'ledger'; require __DIR__ . '/_nav.php';
?>
<div class="row g-3 mt-1">
  <div class="col-lg-7"><div class="card-soft p-3">
    <h2 class="h6">Commissions by administrator</h2>
    <form method="get" class="d-flex flex-wrap gap-2 align-items-end mb-2">
      <div><label class="form-label small mb-0">From</label><input type="date" name="from" value="<?= Security::e($from) ?>" class="form-control form-control-sm"></div>
      <div><label class="form-label small mb-0">To</label><input type="date" name="to" value="<?= Security::e($to) ?>" class="form-control form-control-sm"></div>
      <button class="btn btn-sm btn-outline-secondary">Show</button>
      <a class="btn btn-sm btn-outline-secondary" href="?from=<?= Security::e($from) ?>&to=<?= Security::e($to) ?>&format=csv"><i class="bi bi-download me-1"></i>CSV</a>
    </form>
    <div class="table-responsive"><table class="table table-sm mb-0">
      <thead><tr><th>Administrator</th><th>Role</th><th class="text-end">Purchases</th><th class="text-end">Earned</th><th class="text-end">Reversed</th><th class="text-end">Net</th></tr></thead>
      <tbody><?php foreach ($rows as $r): ?><tr><td class="small"><a href="/admin/referrals/partner?id=<?= (int)$r['id'] ?>"><?= Security::e($r['full_name']) ?></a> <code class="small"><?= Security::e($r['admin_code']) ?></code></td><td class="small"><?= Security::e(Partners::TIERS[$r['tier']]) ?></td><td class="text-end small"><?= (int)$r['purchases'] ?></td><td class="text-end small"><?= Money::fmt((int)$r['earned']) ?></td><td class="text-end small"><?= Money::fmt((int)$r['reversed']) ?></td><td class="text-end small fw-semibold"><?= Money::fmt((int)$r['earned'] - (int)$r['reversed'] + (int)$r['adjusted']) ?></td></tr><?php endforeach; ?>
      <?php if (!$rows): ?><tr><td colspan="6" class="text-center text-secondary py-3">No ledger activity in this period.</td></tr><?php endif; ?></tbody>
    </table></div>
  </div></div>
  <div class="col-lg-5"><div class="card-soft p-3">
    <h2 class="h6">Trace a purchase</h2>
    <p class="small text-secondary mb-2">Shows every step of one referral purchase — checkout, payment, referral captured, attribution, the commission rule in force, ledger rows and flags — so you can see exactly where it stopped.</p>
    <form method="get" class="d-flex gap-2"><input name="ref" class="form-control form-control-sm" placeholder="Payment id (pay_…) or customer email" value="<?= Security::e($ref) ?>" aria-label="Payment id or customer email"><button class="btn btn-sm btn-outline-secondary">Trace</button></form>
    <?php if (!empty($trace)): ?>
      <ol class="list-unstyled small mt-3 mb-2" data-trace>
        <?php foreach ($trace['steps'] as [$label, $ok, $detail]): ?>
          <li class="d-flex gap-2 py-1 border-bottom"><span class="<?= $ok === true ? 'text-success' : ($ok === false ? 'text-danger' : 'text-secondary') ?>" aria-hidden="true"><i class="bi <?= $ok === true ? 'bi-check-circle-fill' : ($ok === false ? 'bi-x-circle-fill' : 'bi-info-circle') ?>"></i></span>
            <span><strong><?= Security::e($label) ?></strong><?= $ok === false ? ' <span class="visually-hidden">(problem)</span>' : '' ?><br><span class="text-secondary"><?= Security::e($detail) ?></span></span></li>
        <?php endforeach; ?>
      </ol>
      <?php if (!empty($refPay) && $refPay['kind'] !== 'addon'): ?>
        <form method="post" action="/admin/referrals/ledger/retry"><input type="hidden" name="_csrf" value="<?= Security::e($csrf) ?>"><input type="hidden" name="payment_ref" value="<?= Security::e($traceRef) ?>"><button class="btn btn-sm btn-outline-primary">Retry commission for <?= Security::e($traceRef) ?></button></form>
        <p class="small text-secondary mt-1 mb-0">Safe to run again: a payment can only ever be credited once per role.</p>
      <?php endif; ?>
    <?php endif; ?>
  </div></div>
</div>
<?php require __DIR__ . '/../../layouts/footer.php'; ?>
