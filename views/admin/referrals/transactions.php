<?php
use App\Core\Security;
use App\Referral\{Commissions, Money};
$title = 'Transactions'; $tab = 'transactions'; require __DIR__ . '/_nav.php';
$pages = max(1, (int)ceil($res['count'] / $res['per']));
$qs = function (array $over = []) use ($f): string { return '?' . http_build_query(array_filter($over + $f, fn($v) => $v !== '' && $v !== 0 && $v !== null)); };
?>
<div class="card-soft p-3 mt-3">
  <form method="get" class="row g-2 align-items-end" aria-label="Filter referral transactions">
    <div class="col-6 col-md-2"><label class="form-label small mb-0" for="tx_from">From</label><input type="date" id="tx_from" name="from" value="<?= Security::e($f['from']) ?>" class="form-control form-control-sm"></div>
    <div class="col-6 col-md-2"><label class="form-label small mb-0" for="tx_to">To</label><input type="date" id="tx_to" name="to" value="<?= Security::e($f['to']) ?>" class="form-control form-control-sm"></div>
    <div class="col-6 col-md-2"><label class="form-label small mb-0" for="tx_state">State</label>
      <select id="tx_state" name="state_id" class="form-select form-select-sm" onchange="this.form.district_id && (this.form.district_id.value='')"><option value="">All</option>
        <?php foreach ($states as $st): ?><option value="<?= (int)$st['id'] ?>"<?= (int)$f['state_id'] === (int)$st['id'] ? ' selected' : '' ?>><?= Security::e($st['name']) ?></option><?php endforeach; ?></select></div>
    <div class="col-6 col-md-2"><label class="form-label small mb-0" for="tx_district">District</label>
      <select id="tx_district" name="district_id" class="form-select form-select-sm"<?= $districts ? '' : ' disabled' ?>><option value=""><?= $districts ? 'All' : 'Choose a state' ?></option>
        <?php foreach ($districts as $d): ?><option value="<?= (int)$d['id'] ?>"<?= (int)$f['district_id'] === (int)$d['id'] ? ' selected' : '' ?>><?= Security::e($d['name']) ?></option><?php endforeach; ?></select></div>
    <div class="col-6 col-md-2"><label class="form-label small mb-0" for="tx_plan">Plan</label>
      <select id="tx_plan" name="plan_id" class="form-select form-select-sm"><option value="">All</option>
        <?php foreach ($plans as $pl): ?><option value="<?= (int)$pl['id'] ?>"<?= (int)$f['plan_id'] === (int)$pl['id'] ? ' selected' : '' ?>><?= Security::e($pl['name']) ?></option><?php endforeach; ?></select></div>
    <div class="col-6 col-md-2"><label class="form-label small mb-0" for="tx_mode">Payments</label>
      <select id="tx_mode" name="mode" class="form-select form-select-sm"><?php foreach (['all' => 'Live and test', 'live' => 'Live only', 'test' => 'Test only'] as $k => $l): ?><option value="<?= $k ?>"<?= $f['mode'] === $k ? ' selected' : '' ?>><?= $l ?></option><?php endforeach; ?></select></div>
    <div class="col-12 col-md-4"><label class="form-label small mb-0" for="tx_q">Payment id or pharmacy</label><input id="tx_q" name="q" value="<?= Security::e($f['q']) ?>" class="form-control form-control-sm" placeholder="pay_… or pharmacy name"></div>
    <?php if ($f['partner_id']): ?><input type="hidden" name="partner_id" value="<?= (int)$f['partner_id'] ?>"><?php endif; ?>
    <div class="col-12 col-md-8 d-flex flex-wrap gap-2">
      <button class="btn btn-sm btn-primary">Show</button>
      <a class="btn btn-sm btn-outline-secondary" href="<?= Security::e($qs(['format' => 'csv', 'page' => null])) ?>"><i class="bi bi-download me-1"></i>CSV</a>
      <a class="btn btn-sm btn-outline-secondary" href="/admin/referrals/transactions">Reset</a>
      <?php if ($partner): ?><span class="small align-self-center">Administrator: <strong><?= Security::e($partner['full_name']) ?></strong> <code><?= Security::e($partner['admin_code']) ?></code> <a href="<?= Security::e($qs(['partner_id' => null])) ?>">(clear)</a></span><?php endif; ?>
    </div>
  </form>
</div>

<div class="row g-3 mt-1">
  <div class="col-4"><div class="card-soft p-3 h-100"><div class="small text-secondary">Referral purchases</div><div class="fs-5 fw-semibold" data-stat="tx_count"><?= (int)$res['count'] ?></div></div></div>
  <div class="col-4"><div class="card-soft p-3 h-100"><div class="small text-secondary">Amount paid by customers</div><div class="fs-5 fw-semibold"><?= Money::fmt((int)$res['value']) ?></div></div></div>
  <div class="col-4"><div class="card-soft p-3 h-100"><div class="small text-secondary"><?= ['partner' => 'Commission credited to this administrator', 'district' => 'District Admins\' commission', 'all' => 'Commission credited (all roles)'][$res['commission_scope'] ?? 'all'] ?></div><div class="fs-5 fw-semibold"><?= Money::fmt((int)$res['commission']) ?></div></div></div>
</div>

<div class="card-soft p-0 mt-3"><div class="table-responsive">
  <table class="table table-sm align-middle mb-0">
    <thead><tr><th>Date</th><th>Pharmacy</th><th>Payment</th><th class="text-end">Paid</th><th>District Admin</th><th>State Admin</th><th>Co-Super Admin</th><th>Status</th></tr></thead>
    <tbody>
    <?php foreach ($res['rows'] as $r): $t = $r['tiers']; $rev = array_sum(array_column($t, 'reversed')); ?>
      <tr>
        <td class="small text-secondary text-nowrap"><?= Security::e(date('d M Y H:i', strtotime($r['created_at']))) ?></td>
        <td class="small"><?= Security::e($r['pharmacy_name'] ?? ('#' . $r['pharmacy_id'])) ?><br><span class="text-secondary"><?= Security::e(Commissions::TXN[$r['txn_type']] ?? '') ?></span></td>
        <td class="small"><a href="/admin/referrals/ledger?ref=<?= rawurlencode($r['payment_ref']) ?>"><code><?= Security::e($r['payment_ref']) ?></code></a><?= $r['is_test'] ? ' <span class="badge text-bg-warning">Test</span>' : '' ?></td>
        <td class="small text-end"><?= Money::fmt((int)$r['amount_paise']) ?></td>
        <?php foreach (['district', 'state', 'co'] as $tier): ?>
          <td class="small"><?php if (!empty($t[$tier])): ?><a href="<?= Security::e($qs(['partner_id' => $t[$tier]['partner_id'], 'page' => null])) ?>"><?= Security::e($t[$tier]['admin_code']) ?></a><br><?= Money::fmt($t[$tier]['amount']) ?><?= $t[$tier]['reversed'] ? ' <span class="text-danger">−' . Money::fmt($t[$tier]['reversed']) . '</span>' : '' ?><?php else: ?><span class="text-secondary">—</span><?php endif; ?></td>
        <?php endforeach; ?>
        <td class="small"><?= $rev > 0 ? '<span class="badge bg-danger">Reversed ' . Money::fmt($rev) . '</span>' : (strtotime($r['release_at']) > time() ? '<span class="badge bg-warning text-dark">Pending until ' . Security::e(date('d M', strtotime($r['release_at']))) . '</span>' : '<span class="badge bg-success">Available</span>') ?></td>
      </tr>
    <?php endforeach; ?>
    <?php if (!$res['rows']): ?><tr><td colspan="8" class="text-center text-secondary py-4">No referral purchases match these filters. A purchase that should be here but isn't can be investigated with <a href="/admin/referrals/ledger">Trace a purchase</a>.</td></tr><?php endif; ?>
    </tbody>
  </table>
</div></div>
<?php if ($pages > 1): ?><nav class="mt-2 small">Page <?= $res['page'] ?> of <?= $pages ?>
  <?php if ($res['page'] > 1): ?><a class="ms-2" href="<?= Security::e($qs(['page' => $res['page'] - 1])) ?>">Previous</a><?php endif; ?>
  <?php if ($res['page'] < $pages): ?><a class="ms-2" href="<?= Security::e($qs(['page' => $res['page'] + 1])) ?>">Next</a><?php endif; ?></nav><?php endif; ?>
<?php require __DIR__ . '/../../layouts/footer.php'; ?>
