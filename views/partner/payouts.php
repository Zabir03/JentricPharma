<?php
use App\Core\Security;
use App\Referral\{Money, Web};
$title = 'Payouts'; $active = 'payouts'; require __DIR__ . '/_top.php';
$open = array_filter($rows, fn($r) => in_array($r['status'], ['requested', 'approved'], true));
$ready = $me['kyc_status'] === 'approved' && $bank && $bank['status'] === 'verified';
?>
<div class="page-head">
  <h1 class="h4 mb-1">Payouts</h1>
  <p class="text-secondary mb-0">Withdrawable balance: <strong><?= Money::fmt(max(0, (int)$wallet['withdrawable'])) ?></strong>. Minimum payout <?= Money::fmt((int)$min) ?>. Transfers are made by the platform team to your verified bank account.</p>
</div>

<div class="card-soft p-3 mt-3" style="max-width:560px">
  <h2 class="h6">Request a payout</h2>
  <?php if (!$ready): ?>
    <p class="small text-secondary mb-0">Payouts need approved KYC (<a href="/partner/kyc">documents</a>) and verified bank details (<a href="/partner/bank">bank details</a>).</p>
  <?php elseif ($open): ?>
    <p class="small text-secondary mb-0">You have a request in progress. You can request again once it has been paid or closed.</p>
  <?php elseif ($wallet['withdrawable'] < $min): ?>
    <p class="small text-secondary mb-0">Your withdrawable balance is below the minimum payout.</p>
  <?php else: ?>
    <form method="post" action="/partner/payouts/request" class="row g-2">
      <input type="hidden" name="_csrf" value="<?= Security::e($csrf) ?>">
      <div class="col-sm-6"><label class="form-label small" for="po_amt">Amount (₹)</label>
        <input name="amount" id="po_amt" class="form-control" required inputmode="decimal" value="<?= number_format($wallet['withdrawable'] / 100, 2, '.', '') ?>"></div>
      <div class="col-sm-6"><label class="form-label small" for="po_pw">Your password</label>
        <input type="password" name="password" id="po_pw" class="form-control" required autocomplete="current-password"></div>
      <div class="col-12 small text-secondary">To: <?= Security::e($bank['holder_name'] . ' · ' . $bank['ifsc'] . ' · ****' . $bank['account_last4']) ?></div>
      <div class="col-12"><button class="btn btn-primary btn-sm">Request payout</button></div>
    </form>
  <?php endif; ?>
</div>

<div class="card-soft p-0 mt-3"><div class="table-responsive">
  <table class="table table-sm align-middle mb-0 table-stack">
    <thead><tr><th>#</th><th>Requested</th><th class="text-end">Amount</th><th>To</th><th>Status</th><th>Reference / note</th><th></th></tr></thead>
    <tbody>
    <?php foreach ($rows as $r): ?>
      <tr>
        <td class="small"><?= (int)$r['id'] ?></td>
        <td class="small text-secondary"><?= Security::e(date('d M Y', strtotime($r['requested_at']))) ?></td>
        <td class="text-end small fw-semibold"><?= Money::fmt((int)$r['amount_paise']) ?></td>
        <td class="small"><?= Security::e($r['bank_snapshot']) ?></td>
        <td><?= Web::statusBadge($r['status']) ?></td>
        <td class="small"><?= $r['utr'] ? 'UTR ' . Security::e($r['utr']) . ' · ' . Security::e($r['paid_on']) : Security::e($r['failure_reason'] ?: ($r['review_note'] ?? '')) ?></td>
        <td><?php if ($r['status'] === 'requested'): ?>
          <form method="post" action="/partner/payouts/cancel"><input type="hidden" name="_csrf" value="<?= Security::e($csrf) ?>"><input type="hidden" name="id" value="<?= (int)$r['id'] ?>"><button class="btn btn-sm btn-outline-secondary">Cancel</button></form>
        <?php endif; ?></td>
      </tr>
    <?php endforeach; ?>
    <?php if (!$rows): ?><tr><td colspan="7" class="text-center text-secondary py-4">No payout requests yet.</td></tr><?php endif; ?>
    </tbody>
  </table>
</div></div>
<?php require __DIR__ . '/_bottom.php'; ?>
