<?php
use App\Core\Security;
use App\Referral\{Commissions, Money};
$title = 'Earnings'; $active = 'earnings'; require __DIR__ . '/_top.php';
$pages = max(1, (int)ceil($ledger['total'] / $ledger['per']));
?>
<div class="page-head">
  <h1 class="h4 mb-1">Earnings</h1>
  <p class="text-secondary mb-0">Commissions are held for <?= (int)$holdingDays ?> days after each payment (to cover the refund window), then become withdrawable. Refunds reverse the matching commission.</p>
</div>
<div class="row g-3 mt-1">
  <?php foreach ([['Withdrawable', $wallet['withdrawable']], ['Held', $wallet['held']], ['In payout', $wallet['in_payout']], ['Paid out', $wallet['paid']], ['Earned', $wallet['earned']], ['Reversed', -$wallet['reversed']], ['Adjustments', $wallet['adjustments']]] as [$l, $v]): ?>
    <div class="col-6 col-md-3 col-xl"><div class="card-soft p-3 h-100"><div class="small text-secondary"><?= $l ?></div><div class="fw-semibold <?= $v < 0 ? 'text-danger' : '' ?>"><?= Money::fmt((int)$v) ?></div></div></div>
  <?php endforeach; ?>
</div>
<?php if (!empty($wallet['test_net'])): ?><div class="alert alert-warning small mt-3 mb-0"><i class="bi bi-cone-striped me-1"></i>Rows marked <span class="badge text-bg-warning">Test</span> come from Razorpay test-mode purchases (<?= Money::fmt((int)$wallet['test_net']) ?> in total). They are shown so you can check the referral works, but they are not included in the figures above and are never paid out.</div><?php endif; ?>

<?php if ($byPlan): ?>
<div class="card-soft p-3 mt-3" style="max-width:520px">
  <h2 class="h6">By plan</h2>
  <?php foreach ($byPlan as $b): ?><div class="d-flex justify-content-between small border-bottom py-1"><span><?= Security::e($b['plan_name']) ?> · <?= (int)$b['purchases'] ?> purchase(s)<?= !empty($b['is_test']) ? ' <span class="badge text-bg-warning">Test</span>' : '' ?></span><span><?= Money::fmt((int)$b['net_paise']) ?></span></div><?php endforeach; ?>
</div>
<?php endif; ?>

<div class="card-soft p-0 mt-3"><div class="table-responsive">
  <table class="table table-sm align-middle mb-0 table-stack">
    <thead><tr><th>Date</th><th>Type</th><th>Detail</th><?php if ($me['tier'] === 'district'): ?><th>Customer</th><?php endif; ?><th class="text-end">Base</th><th class="text-end">Amount</th><th>Available from</th></tr></thead>
    <tbody>
    <?php foreach ($ledger['rows'] as $e): ?>
      <tr>
        <td class="small text-secondary"><?= Security::e(date('d M Y', strtotime($e['created_at']))) ?></td>
        <td class="small text-capitalize"><?= Security::e($e['entry_type']) ?><?= !empty($e['is_test']) ? ' <span class="badge text-bg-warning">Test</span>' : '' ?></td>
        <td class="small"><?= Security::e(trim(($e['plan_name'] ? $e['plan_name'] . ' · ' : '') . ($e['txn_type'] ? Commissions::TXN[$e['txn_type']] : '') . ($e['entry_type'] !== 'commission' ? ' · ' . $e['reason'] : ''), ' ·')) ?></td>
        <?php if ($me['tier'] === 'district'): ?><td class="small"><?= Security::e($e['pharmacy_name'] ?? '—') ?></td><?php endif; ?>
        <td class="text-end small text-secondary"><?= $e['base_paise'] !== null ? Money::fmt((int)$e['base_paise']) : '—' ?></td>
        <td class="text-end small fw-semibold <?= $e['amount_paise'] < 0 ? 'text-danger' : '' ?>"><?= Money::fmt((int)$e['amount_paise']) ?></td>
        <td class="small"><?= strtotime($e['release_at']) > time() ? '<span class="badge bg-warning text-dark">' . Security::e(date('d M Y', strtotime($e['release_at']))) . '</span>' : '<span class="text-secondary">Released</span>' ?></td>
      </tr>
    <?php endforeach; ?>
    <?php if (!$ledger['rows']): ?><tr><td colspan="7" class="text-center text-secondary py-4">No earnings yet.</td></tr><?php endif; ?>
    </tbody>
  </table>
</div></div>
<?php if ($pages > 1): ?><nav class="mt-2 small">Page <?= $ledger['page'] ?> of <?= $pages ?>
  <?php if ($ledger['page'] > 1): ?><a class="ms-2" href="?page=<?= $ledger['page'] - 1 ?>">Previous</a><?php endif; ?>
  <?php if ($ledger['page'] < $pages): ?><a class="ms-2" href="?page=<?= $ledger['page'] + 1 ?>">Next</a><?php endif; ?></nav><?php endif; ?>
<?php require __DIR__ . '/_bottom.php'; ?>
