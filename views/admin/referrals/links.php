<?php
use App\Core\Security;
use App\Referral\Web;
$title = 'Invitations'; $tab = 'links'; require __DIR__ . '/_nav.php';
?>
<p class="small text-secondary mt-3">Co-Super Admins join through these links. State Admins are invited by Co-Super Admins (with that permission) and District Admins by their State Admin — those links appear on each administrator's page.</p>
<div class="card-soft p-0"><div class="table-responsive">
  <table class="table table-sm align-middle mb-0">
    <thead><tr><th>Label</th><th>Link</th><th class="text-end">Opens</th><th class="text-end">Uses</th><th>Expires</th><th>Status</th><th></th></tr></thead>
    <tbody>
    <?php foreach ($rows as $l): $url = $portal . '/partner/apply/' . $l['token']; ?>
      <tr><td class="small"><?= Security::e($l['label'] ?: '—') ?></td>
        <td><input class="form-control form-control-sm font-monospace" value="<?= Security::e($url) ?>" readonly onclick="this.select()" aria-label="Link"></td>
        <td class="text-end small"><?= (int)$l['clicks'] ?></td><td class="text-end small"><?= (int)$l['uses'] ?><?= $l['max_uses'] !== null ? ' / ' . (int)$l['max_uses'] : '' ?></td>
        <td class="small"><?= $l['expires_at'] ? Security::e(substr($l['expires_at'], 0, 10)) : '—' ?></td>
        <td><?= Web::statusBadge($l['revoked_at'] ? 'void' : 'active') ?></td>
        <td><?php if (!$l['revoked_at']): ?><form method="post" action="/admin/referrals/links/revoke"><input type="hidden" name="_csrf" value="<?= Security::e($csrf) ?>"><input type="hidden" name="link_id" value="<?= (int)$l['id'] ?>"><button class="btn btn-sm btn-outline-danger">Revoke</button></form><?php endif; ?></td></tr>
    <?php endforeach; ?>
    <?php if (!$rows): ?><tr><td colspan="7" class="text-center text-secondary py-4">No invitation links yet.</td></tr><?php endif; ?>
    </tbody>
  </table>
</div></div>
<div class="card-soft p-3 mt-3" style="max-width:640px">
  <h2 class="h6">New Co-Super Admin invitation</h2>
  <form method="post" action="/admin/referrals/links/create" class="row g-2">
    <input type="hidden" name="_csrf" value="<?= Security::e($csrf) ?>">
    <div class="col-12"><input name="label" class="form-control form-control-sm" maxlength="100" placeholder="Label, e.g. who it is for"></div>
    <div class="col-6"><label class="form-label small">Maximum uses</label><input type="number" name="max_uses" min="1" max="1000" value="1" class="form-control form-control-sm"></div>
    <div class="col-6"><label class="form-label small">Expires on</label><input type="date" name="expires_on" min="<?= date('Y-m-d', strtotime('+1 day')) ?>" value="<?= date('Y-m-d', strtotime('+14 days')) ?>" class="form-control form-control-sm"></div>
    <div class="col-12"><button class="btn btn-primary btn-sm">Create link</button></div>
  </form>
</div>
<?php require __DIR__ . '/../../layouts/footer.php'; ?>
