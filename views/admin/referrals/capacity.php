<?php
use App\Core\Security;
$title = 'Limits'; $tab = 'capacity'; require __DIR__ . '/_nav.php';
?>
<p class="small text-secondary mt-3">Defaults: <?= (int)$R->settings->int('referral.limit.state_per_state') ?> State Admins per state, <?= (int)$R->settings->int('referral.limit.district_per_district') ?> District Admins per district (change them in Settings). An override here replaces the default for one state or district. Lowering a limit never removes anyone; it only stops new seats.</p>
<div class="row g-3">
  <div class="col-lg-6"><div class="card-soft p-3">
    <h2 class="h6">Set a limit for a state</h2>
    <form method="post" action="/admin/referrals/capacity" class="row g-2"><input type="hidden" name="_csrf" value="<?= Security::e($csrf) ?>"><input type="hidden" name="tier" value="state">
      <div class="col-7"><select name="state_id" class="form-select form-select-sm" required><option value="">State…</option><?php foreach ($states as $s): ?><option value="<?= (int)$s['id'] ?>"><?= Security::e($s['name']) ?></option><?php endforeach; ?></select></div>
      <div class="col-3"><input name="max_count" class="form-control form-control-sm" inputmode="numeric" placeholder="Max"></div>
      <div class="col-2"><button class="btn btn-sm btn-outline-primary w-100">Save</button></div>
      <div class="col-12 form-text">Leave "Max" empty to go back to the default.</div></form>
  </div></div>
  <div class="col-lg-6"><div class="card-soft p-3">
    <h2 class="h6">Set a limit for a district</h2>
    <form method="get" class="d-flex gap-2 mb-2"><select name="state_id" class="form-select form-select-sm" onchange="this.form.submit()"><option value="">State…</option><?php foreach ($states as $s): ?><option value="<?= (int)$s['id'] ?>" <?= $sid === (int)$s['id'] ? 'selected' : '' ?>><?= Security::e($s['name']) ?></option><?php endforeach; ?></select><noscript><button class="btn btn-sm btn-outline-secondary">Show</button></noscript></form>
    <?php if ($sid): ?>
    <form method="post" action="/admin/referrals/capacity" class="row g-2"><input type="hidden" name="_csrf" value="<?= Security::e($csrf) ?>"><input type="hidden" name="tier" value="district"><input type="hidden" name="_back" value="/admin/referrals/capacity?state_id=<?= $sid ?>">
      <div class="col-7"><select name="district_id" class="form-select form-select-sm" required><?php foreach ($districts as $d): ?><option value="<?= (int)$d['id'] ?>"><?= Security::e($d['name']) ?></option><?php endforeach; ?></select></div>
      <div class="col-3"><input name="max_count" class="form-control form-control-sm" inputmode="numeric" placeholder="Max"></div>
      <div class="col-2"><button class="btn btn-sm btn-outline-primary w-100">Save</button></div></form>
    <?php endif; ?>
  </div></div>
</div>
<div class="card-soft p-0 mt-3"><table class="table table-sm mb-0">
  <thead><tr><th>Scope</th><th>Region</th><th class="text-end">Limit</th><th>Updated</th></tr></thead>
  <tbody><?php foreach ($overrides as $o): ?><tr><td class="small text-capitalize"><?= Security::e($o['tier']) ?></td><td class="small"><?= Security::e($o['tier'] === 'state' ? $o['state_name'] : $o['district_name'] . ', ' . $o['district_state']) ?></td><td class="text-end small"><?= (int)$o['max_count'] ?></td><td class="small text-secondary"><?= Security::e($o['updated_at'] ?? '') ?></td></tr><?php endforeach; ?>
  <?php if (!$overrides): ?><tr><td colspan="4" class="text-center text-secondary py-3">No overrides — the defaults apply everywhere.</td></tr><?php endif; ?></tbody>
</table></div>
<?php require __DIR__ . '/../../layouts/footer.php'; ?>
