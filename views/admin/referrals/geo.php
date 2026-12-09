<?php
use App\Core\Security;
$title = 'Geography'; $tab = 'geo'; require __DIR__ . '/_nav.php';
?>
<p class="small text-secondary mt-3">States, Union Territories and districts used by every referral form. The seed list is an open dataset with documented corrections — check new or recently split districts against the official Local Government Directory before relying on them. Districts are never deleted (they may be referenced by administrators); switch them off instead.</p>
<div class="row g-3">
  <div class="col-lg-5"><div class="card-soft p-0" style="max-height:640px;overflow:auto">
    <table class="table table-sm align-middle mb-0"><thead><tr><th>State / UT</th><th>Code</th><th></th></tr></thead><tbody>
    <?php foreach ($states as $s): ?>
      <tr class="<?= $sid === (int)$s['id'] ? 'table-active' : '' ?>"><td class="small"><a href="?state_id=<?= (int)$s['id'] ?>"><?= Security::e($s['name']) ?></a><?= $s['is_active'] ? '' : ' <span class="badge bg-secondary">off</span>' ?></td><td class="small"><code><?= Security::e($s['code']) ?></code></td>
        <td><form method="post" action="/admin/referrals/geo"><input type="hidden" name="_csrf" value="<?= Security::e($csrf) ?>"><input type="hidden" name="op" value="state_active"><input type="hidden" name="state_id" value="<?= (int)$s['id'] ?>"><input type="hidden" name="active" value="<?= $s['is_active'] ? '' : '1' ?>"><button class="btn btn-link btn-sm p-0"><?= $s['is_active'] ? 'Switch off' : 'Switch on' ?></button></form></td></tr>
    <?php endforeach; ?></tbody></table>
  </div></div>
  <div class="col-lg-7">
    <?php if ($state): ?>
    <div class="card-soft p-3">
      <h2 class="h6"><?= Security::e($state['name']) ?> — <?= count($districts) ?> districts</h2>
      <div style="max-height:360px;overflow:auto"><table class="table table-sm align-middle mb-0"><tbody>
        <?php foreach ($districts as $d): ?>
          <tr><td><form method="post" action="/admin/referrals/geo" class="d-flex gap-2 align-items-center"><input type="hidden" name="_csrf" value="<?= Security::e($csrf) ?>"><input type="hidden" name="op" value="district"><input type="hidden" name="state_id" value="<?= (int)$state['id'] ?>"><input type="hidden" name="district_id" value="<?= (int)$d['id'] ?>">
            <input name="name" class="form-control form-control-sm" value="<?= Security::e($d['name']) ?>" maxlength="100" aria-label="District name">
            <div class="form-check mb-0"><input class="form-check-input" type="checkbox" name="active" value="1" <?= $d['is_active'] ? 'checked' : '' ?> id="d<?= (int)$d['id'] ?>"><label class="form-check-label small" for="d<?= (int)$d['id'] ?>">active</label></div>
            <button class="btn btn-sm btn-outline-secondary">Save</button></form></td></tr>
        <?php endforeach; ?>
      </tbody></table></div>
      <form method="post" action="/admin/referrals/geo" class="mt-3"><input type="hidden" name="_csrf" value="<?= Security::e($csrf) ?>"><input type="hidden" name="op" value="bulk"><input type="hidden" name="state_id" value="<?= (int)$state['id'] ?>">
        <label class="form-label small">Add districts (one per line; existing names are skipped)</label>
        <textarea name="lines" class="form-control form-control-sm" rows="3"></textarea>
        <button class="btn btn-sm btn-outline-primary mt-2">Add</button></form>
    </div>
    <?php else: ?><p class="small text-secondary">Choose a state to see and edit its districts.</p><?php endif; ?>
  </div>
</div>
<?php require __DIR__ . '/../../layouts/footer.php'; ?>
