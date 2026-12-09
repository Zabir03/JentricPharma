<?php
use App\Core\Security;
use App\Referral\Partners;
$title = 'Add administrator'; $tab = 'partners'; require __DIR__ . '/_nav.php';
$o = fn(string $k) => Security::e((string)($old[$k] ?? ''));
$tier = $old['tier'] ?? 'co';
?>
<div class="card-soft p-3 mt-3" style="max-width:820px">
  <h2 class="h6">Add an administrator directly</h2>
  <p class="small text-secondary">The account is created as a pending application under the same capacity limits as an invitation, with a temporary password shown once. They upload their photo and documents after signing in; approve it from their page.</p>
  <?php if (!empty($error)): ?><div class="alert alert-danger py-2 small" role="alert"><?= Security::e($error) ?></div><?php endif; ?>
  <form method="post" action="/admin/referrals/partner/new" class="row g-2">
    <input type="hidden" name="_csrf" value="<?= Security::e($csrf) ?>">
    <div class="col-md-4"><label class="form-label small" for="n_tier">Role</label>
      <select name="tier" class="form-select form-select-sm" id="n_tier"><?php foreach (Partners::TIERS as $k => $l): ?><option value="<?= $k ?>" <?= $tier === $k ? 'selected' : '' ?>><?= $l ?></option><?php endforeach; ?></select></div>
    <div class="col-md-4" data-for="state district"><label class="form-label small" for="n_state">State / Union Territory</label>
      <select name="state_id" id="n_state" class="form-select form-select-sm" required><option value="">Choose a state…</option><?php foreach ($states as $s): ?><option value="<?= (int)$s['id'] ?>" <?= (string)($old['state_id'] ?? '') === (string)$s['id'] ? 'selected' : '' ?>><?= Security::e($s['name']) ?></option><?php endforeach; ?></select></div>
    <div class="col-md-4" data-for="district"><label class="form-label small" for="n_district">District</label>
      <select name="district_id" id="n_district" class="form-select form-select-sm" required><option value="">Choose a state first</option><?php foreach ($districts as $d): ?><option value="<?= (int)$d['id'] ?>" <?= (string)($old['district_id'] ?? '') === (string)$d['id'] ? 'selected' : '' ?>><?= Security::e($d['name']) ?></option><?php endforeach; ?></select></div>
    <div class="col-md-4" data-for="state"><label class="form-label small" for="n_co">Reports to (Co-Super Admin)</label>
      <select name="parent_id" id="n_co" class="form-select form-select-sm" required><option value=""><?= $cos ? 'Choose…' : 'No approved Co-Super Admin yet' ?></option><?php foreach ($cos as $c): ?><option value="<?= (int)$c['id'] ?>" <?= (string)($old['parent_id'] ?? '') === (string)$c['id'] ? 'selected' : '' ?>><?= Security::e($c['full_name'] . ' (' . $c['admin_code'] . ')') ?></option><?php endforeach; ?></select></div>
    <div class="col-md-4" data-for="district"><label class="form-label small" for="n_sa">Reports to (State Administrator)</label>
      <select name="parent_id" id="n_sa" class="form-select form-select-sm" required><option value="">Choose a state first</option></select></div>
    <div class="col-12" data-for="state district"><div id="n_msg" class="small mt-1" role="status" aria-live="polite"></div></div>
    <div class="w-100"></div>
    <div class="col-md-6"><label class="form-label small">Full name</label><input name="full_name" class="form-control form-control-sm" required value="<?= $o('full_name') ?>"></div>
    <div class="col-md-6"><label class="form-label small">Email</label><input type="email" name="email" class="form-control form-control-sm" required value="<?= $o('email') ?>"></div>
    <div class="col-md-4"><label class="form-label small">Mobile</label><input name="phone" class="form-control form-control-sm" required value="<?= $o('phone') ?>"></div>
    <div class="col-md-4"><label class="form-label small">Date of birth</label><input type="date" name="dob" class="form-control form-control-sm" required value="<?= $o('dob') ?>"></div>
    <div class="col-md-4"><label class="form-label small">PAN</label><input name="pan" class="form-control form-control-sm" required maxlength="10" style="text-transform:uppercase" autocomplete="off"></div>
    <div class="col-md-8"><label class="form-label small">Address</label><input name="address" class="form-control form-control-sm" required value="<?= $o('address') ?>"></div>
    <div class="col-md-4"><label class="form-label small">Qualification</label><input name="qualification" class="form-control form-control-sm" required value="<?= $o('qualification') ?>"></div>
    <div class="col-md-6"><label class="form-label small">Identity document they will upload</label><select name="id_doc_type" class="form-select form-select-sm"><?php foreach (Partners::ID_DOC_TYPES as $k => $l): ?><option value="<?= $k ?>"><?= Security::e($l) ?></option><?php endforeach; ?></select></div>
    <div class="col-md-6"><label class="form-label small">Capacity override reason <span class="text-secondary">(only if the region is full)</span></label><input name="override_reason" class="form-control form-control-sm" maxlength="255" value="<?= $o('override_reason') ?>"></div>
    <div class="col-12"><button class="btn btn-primary btn-sm">Create</button></div>
  </form>
</div>
<?php require __DIR__ . '/_region_script.php'; ?>
<script>
(function () {
  var tier = document.getElementById('n_tier');
  var region = refRegion({
    state: document.getElementById('n_state'), district: document.getElementById('n_district'), parent: document.getElementById('n_sa'),
    msg: document.getElementById('n_msg'),
    parents: <?= json_encode(array_map(fn($a) => ['id' => (int)$a['id'], 'name' => $a['full_name'] . ' (' . $a['admin_code'] . ')', 'state' => (int)$a['state_id']], $stateAdmins), JSON_HEX_TAG | JSON_HEX_AMP) ?>,
    selectedDistrict: <?= json_encode((string)($old['district_id'] ?? '')) ?>, selectedParent: <?= json_encode((string)($old['parent_id'] ?? '')) ?>
  });
  // show only the fields of the chosen role; hidden fields are disabled so they are never submitted
  function show() {
    document.querySelectorAll('[data-for]').forEach(function (el) {
      var on = el.getAttribute('data-for').split(' ').indexOf(tier.value) !== -1;
      el.style.display = on ? '' : 'none';
      el.querySelectorAll('select').forEach(function (s) { s.disabled = !on; });
    });
    if (tier.value !== 'co') region.refresh();
  }
  tier.addEventListener('change', show); show();
})();
</script>
<?php require __DIR__ . '/../../layouts/footer.php'; ?>
