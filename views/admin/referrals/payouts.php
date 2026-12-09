<?php
use App\Core\Security;
use App\Referral\{Money, Partners, Web};
$title = 'Payouts'; $tab = 'payouts'; require __DIR__ . '/_nav.php';
$f = '<input type="hidden" name="_csrf" value="' . Security::e($csrf) . '"><input type="hidden" name="_back" value="/admin/referrals/payouts?status=' . Security::e($status) . '">';
?>
<?php if ($banks): ?>
<div class="card-soft p-0 mt-3">
  <h2 class="h6 p-3 pb-0">Bank details waiting for verification</h2>
  <div class="table-responsive"><table class="table table-sm align-middle mb-0"><tbody>
  <?php foreach ($banks as $b): ?>
    <tr><td class="small"><a href="/admin/referrals/partner?id=<?= (int)$b['partner_id'] ?>"><?= Security::e($b['full_name']) ?></a><br><code><?= Security::e($b['admin_code']) ?></code></td>
      <td class="small"><?= Security::e($b['holder_name']) ?><br><?= Security::e(($b['bank_name'] ? $b['bank_name'] . ' · ' : '') . $b['ifsc'] . ' · ****' . $b['account_last4']) ?></td>
      <td class="small text-secondary"><?= Security::e($b['created_at']) ?></td>
      <td><form method="post" action="/admin/referrals/bank/review" class="d-flex gap-1"><?= $f ?><input type="hidden" name="bank_id" value="<?= (int)$b['id'] ?>">
        <input name="note" class="form-control form-control-sm" style="width:170px" placeholder="Note (needed to reject)">
        <button name="decision" value="verify" class="btn btn-sm btn-outline-success" title="Check the holder name matches the administrator before verifying">Verify</button>
        <button name="decision" value="reject" class="btn btn-sm btn-outline-danger">Reject</button></form></td></tr>
  <?php endforeach; ?>
  </tbody></table></div>
  <p class="small text-secondary px-3 pb-2 mb-0">Verify only when the holder name matches the administrator's KYC name (for example with a penny-drop or a cancelled cheque).</p>
</div>
<?php endif; ?>

<ul class="nav nav-tabs small mt-3">
  <?php foreach (['requested', 'approved', 'paid', 'rejected', 'failed', 'cancelled'] as $s): ?>
    <li class="nav-item"><a class="nav-link<?= $status === $s ? ' active' : '' ?>" href="?status=<?= $s ?>"><?= ucfirst($s) ?> <span class="badge bg-light text-secondary border"><?= (int)($counts[$s]['count'] ?? 0) ?></span></a></li>
  <?php endforeach; ?>
</ul>
<?php if ($reveal): ?><div class="alert alert-warning small mt-2">Account number for payout #<?= (int)$reveal['payout'] ?>: <code class="user-select-all"><?= Security::e($reveal['account']) ?></code> (this view was logged)</div><?php endif; ?>
<div class="card-soft p-0 border-top-0"><div class="table-responsive">
  <table class="table table-sm align-middle mb-0">
    <thead><tr><th>#</th><th>Administrator</th><th class="text-end">Amount</th><th>To</th><th>Balance check</th><th>Requested</th><th>Action</th></tr></thead>
    <tbody>
    <?php foreach ($rows as $o): $w = $wallets[$o['partner_id']]; $ok = $w['withdrawable'] >= 0; ?>
      <tr>
        <td class="small"><?= (int)$o['id'] ?></td>
        <td class="small"><a href="/admin/referrals/partner?id=<?= (int)$o['partner_id'] ?>"><?= Security::e($o['full_name']) ?></a><br><code><?= Security::e($o['admin_code']) ?></code> · KYC <?= Security::e($o['kyc_status']) ?></td>
        <td class="text-end small fw-semibold"><?= Money::fmt((int)$o['amount_paise']) ?></td>
        <td class="small"><?= Security::e($o['bank_snapshot']) ?></td>
        <td class="small <?= $ok ? 'text-success' : 'text-danger' ?>"><?= $ok ? 'Covered' : 'Short by ' . Money::fmt(-$w['withdrawable']) ?></td>
        <td class="small text-secondary"><?= Security::e($o['requested_at']) ?><?= $o['utr'] ? '<br>UTR ' . Security::e($o['utr']) . ' · ' . Security::e($o['paid_on']) : '' ?><?= $o['review_note'] ? '<br>' . Security::e($o['review_note']) : '' ?><?= $o['failure_reason'] ? '<br>' . Security::e($o['failure_reason']) : '' ?></td>
        <td style="min-width:300px">
          <?php if ($o['status'] === 'requested'): ?>
            <form method="post" action="/admin/referrals/payouts/action" class="d-flex gap-1 mb-1" onsubmit="return confirm('Approve this payout? You still need to make the transfer and record it.');"><?= $f ?><input type="hidden" name="payout_id" value="<?= (int)$o['id'] ?>"><input type="hidden" name="action" value="approve"><button class="btn btn-sm btn-outline-success">Approve</button></form>
          <?php endif; ?>
          <?php if ($o['status'] === 'approved'): ?>
            <form method="post" action="/admin/referrals/payouts/reveal" class="d-inline"><input type="hidden" name="_csrf" value="<?= Security::e($csrf) ?>"><input type="hidden" name="payout_id" value="<?= (int)$o['id'] ?>"><button class="btn btn-link btn-sm p-0 mb-1">Show account number (logged)</button></form>
            <form method="post" action="/admin/referrals/payouts/action" class="d-flex flex-wrap gap-1 mb-1" onsubmit="return confirm('Record this payout as PAID? Only do this after the bank transfer has gone through.');"><?= $f ?><input type="hidden" name="payout_id" value="<?= (int)$o['id'] ?>"><input type="hidden" name="action" value="paid">
              <input name="utr" class="form-control form-control-sm" style="width:140px" placeholder="UTR / reference" required pattern="[A-Za-z0-9]{6,30}">
              <input type="date" name="paid_on" class="form-control form-control-sm" style="width:140px" required max="<?= date('Y-m-d') ?>" value="<?= date('Y-m-d') ?>">
              <button class="btn btn-sm btn-success">Mark paid</button></form>
            <form method="post" action="/admin/referrals/payouts/action" class="d-flex gap-1 mb-1"><?= $f ?><input type="hidden" name="payout_id" value="<?= (int)$o['id'] ?>"><input type="hidden" name="action" value="failed"><input name="note" class="form-control form-control-sm" style="width:180px" placeholder="Why the transfer failed" required><button class="btn btn-sm btn-outline-warning">Failed</button></form>
          <?php endif; ?>
          <?php if (in_array($o['status'], ['requested', 'approved'], true)): ?>
            <form method="post" action="/admin/referrals/payouts/action" class="d-flex gap-1"><?= $f ?><input type="hidden" name="payout_id" value="<?= (int)$o['id'] ?>"><input type="hidden" name="action" value="reject"><input name="note" class="form-control form-control-sm" style="width:180px" placeholder="Reason" required><button class="btn btn-sm btn-outline-danger">Reject</button></form>
          <?php endif; ?>
        </td>
      </tr>
    <?php endforeach; ?>
    <?php if (!$rows): ?><tr><td colspan="7" class="text-center text-secondary py-4">Nothing here.</td></tr><?php endif; ?>
    </tbody>
  </table>
</div></div>
<p class="small text-secondary mt-2">Approving reserves the amount but moves no money. Make the bank transfer yourself, then record the UTR — the payout only counts as paid once that is recorded. Each UTR can be used once.</p>
<?php require __DIR__ . '/../../layouts/footer.php'; ?>
