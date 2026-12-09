<?php
use App\Core\Security;
use App\Referral\{Commissions, Partners};
$title = 'Commission rules'; $tab = 'rules'; require __DIR__ . '/_nav.php';
$tierName = ['district' => 'District Admin', 'state' => 'State Admin', 'co' => 'Co-Super Admin'];
$now = time();
?>
<p class="small text-secondary mt-3">One rule per plan (or all plans), role and purchase type. A plan-specific rule beats an "all plans" rule. Saving creates a new version that starts now (or later) — past commissions keep the rule they were credited under. No rule, or an inactive rule, means that role earns nothing. Add-on purchases never earn commission; direct customers never generate any.</p>
<div class="card-soft p-0"><div class="table-responsive">
  <table class="table table-sm align-middle mb-0">
    <thead><tr><th>Plan</th><th>Role</th><th>Purchase</th><th>Rule</th><th>From</th><th>Until</th><th>Version</th></tr></thead>
    <tbody>
    <?php foreach ($rules as $r): $future = strtotime($r['effective_from']) > $now; ?>
      <tr class="<?= $future ? 'table-warning' : '' ?>"><td class="small"><?= Security::e($r['plan_name'] ?? 'All plans') ?></td><td class="small"><?= $tierName[$r['tier']] ?></td><td class="small"><?= Commissions::TXN[$r['txn_type']] ?></td>
        <td class="small fw-semibold"><?= Security::e(Commissions::describeRule($r)) ?></td><td class="small"><?= Security::e($r['effective_from']) ?><?= $future ? ' <span class="badge bg-warning text-dark">scheduled</span>' : '' ?></td><td class="small"><?= Security::e($r['effective_to'] ?? '—') ?></td><td class="small">v<?= (int)$r['version'] ?></td></tr>
    <?php endforeach; ?>
    <?php if (!$rules): ?><tr><td colspan="7" class="text-center text-secondary py-4">No rules yet — nobody earns commission until you add one.</td></tr><?php endif; ?>
    </tbody>
  </table>
</div></div>

<div class="card-soft p-3 mt-3" style="max-width:820px">
  <h2 class="h6">Add or change a rule</h2>
  <form method="post" action="/admin/referrals/rules" class="row g-2">
    <input type="hidden" name="_csrf" value="<?= Security::e($csrf) ?>"><input type="hidden" name="_once" value="<?= \App\Referral\Web::onceToken() ?>">
    <div class="col-md-4"><label class="form-label small">Plan</label><select name="plan_id" class="form-select form-select-sm"><option value="">All plans</option><?php foreach ($plans as $pl): ?><option value="<?= (int)$pl['id'] ?>"><?= Security::e($pl['name']) ?></option><?php endforeach; ?></select></div>
    <div class="col-md-4"><label class="form-label small">Role</label><select name="tier" class="form-select form-select-sm"><?php foreach ($tierName as $k => $l): ?><option value="<?= $k ?>"><?= $l ?></option><?php endforeach; ?></select></div>
    <div class="col-md-4"><label class="form-label small">Purchase type</label><select name="txn_type" class="form-select form-select-sm"><?php foreach (Commissions::TXN as $k => $l): ?><option value="<?= $k ?>"><?= $l ?></option><?php endforeach; ?></select></div>
    <div class="col-md-3"><label class="form-label small">Method</label><select name="calc_type" class="form-select form-select-sm"><option value="fixed">Fixed amount</option><option value="percent">Percentage</option></select></div>
    <div class="col-md-3"><label class="form-label small">Fixed amount (₹)</label><input name="fixed_amount" class="form-control form-control-sm" inputmode="decimal" placeholder="e.g. 250"></div>
    <div class="col-md-3"><label class="form-label small">Percentage (%)</label><input name="percent" class="form-control form-control-sm" inputmode="decimal" placeholder="e.g. 10 or 7.5"></div>
    <div class="col-md-3"><label class="form-label small">Cap (₹, optional)</label><input name="cap_amount" class="form-control form-control-sm" inputmode="decimal"></div>
    <div class="col-md-4"><label class="form-label small">Starts</label><input type="datetime-local" name="effective_from" class="form-control form-control-sm"><div class="form-text">Empty = now. Cannot be in the past.</div></div>
    <div class="col-md-4"><label class="form-label small">Ends (optional)</label><input type="datetime-local" name="effective_to" class="form-control form-control-sm"></div>
    <div class="col-md-4 d-flex align-items-end"><div class="form-check"><input class="form-check-input" type="checkbox" name="is_active" value="1" id="r_act" checked><label class="form-check-label small" for="r_act">Active (untick = this role earns nothing)</label></div></div>
    <div class="col-12"><input name="note" class="form-control form-control-sm" maxlength="255" placeholder="Note (why this change)"></div>
    <div class="col-12"><button class="btn btn-primary btn-sm" onclick="return confirm('Save this rule as a new version?');">Save rule</button></div>
  </form>
</div>

<details class="mt-3"><summary class="small">Rule history (latest 100)</summary>
  <table class="table table-sm mt-2"><tbody><?php foreach ($history as $r): ?><tr><td class="small">#<?= (int)$r['id'] ?> v<?= (int)$r['version'] ?></td><td class="small"><?= Security::e($r['plan_name'] ?? 'All plans') ?> · <?= $tierName[$r['tier']] ?> · <?= Commissions::TXN[$r['txn_type']] ?></td><td class="small"><?= Security::e(Commissions::describeRule($r)) ?></td><td class="small"><?= Security::e($r['effective_from']) ?> → <?= Security::e($r['effective_to'] ?? 'open') ?></td><td class="small text-secondary"><?= Security::e($r['note'] ?? '') ?></td></tr><?php endforeach; ?></tbody></table>
</details>
<?php require __DIR__ . '/../../layouts/footer.php'; ?>
