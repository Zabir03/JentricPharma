<?php
use App\Core\Security;
use App\Referral\{Partners, Web};
$title = 'Administrators'; $tab = 'partners'; require __DIR__ . '/_nav.php';
$pages = max(1, (int)ceil($res['total'] / $res['per']));
$qs = fn(int $p) => '?' . http_build_query(array_filter($f + ['page' => $p]));
?>
<form method="get" class="d-flex flex-wrap gap-2 mt-3 align-items-center">
  <input name="q" class="form-control form-control-sm" style="max-width:240px" placeholder="Name, email, ID, phone…" value="<?= Security::e($f['q']) ?>">
  <select name="tier" class="form-select form-select-sm" style="max-width:190px"><option value="">Any role</option><?php foreach (Partners::TIERS as $k => $l): ?><option value="<?= $k ?>" <?= $f['tier'] === $k ? 'selected' : '' ?>><?= $l ?></option><?php endforeach; ?></select>
  <select name="status" class="form-select form-select-sm" style="max-width:150px"><option value="">Any status</option><?php foreach (['pending', 'approved', 'suspended', 'rejected', 'deactivated'] as $s): ?><option value="<?= $s ?>" <?= $f['status'] === $s ? 'selected' : '' ?>><?= ucfirst($s) ?></option><?php endforeach; ?></select>
  <select name="kyc" class="form-select form-select-sm" style="max-width:150px"><option value="">Any KYC</option><?php foreach (['submitted', 'under_review', 'approved', 'rejected', 'reverify'] as $s): ?><option value="<?= $s ?>" <?= $f['kyc'] === $s ? 'selected' : '' ?>><?= ucfirst(str_replace('_', ' ', $s)) ?></option><?php endforeach; ?></select>
  <select name="state_id" class="form-select form-select-sm" style="max-width:200px"><option value="">Any state</option><?php foreach ($states as $s): ?><option value="<?= (int)$s['id'] ?>" <?= (int)$f['state_id'] === (int)$s['id'] ? 'selected' : '' ?>><?= Security::e($s['name']) ?></option><?php endforeach; ?></select>
  <button class="btn btn-sm btn-outline-secondary">Filter</button>
  <a class="btn btn-sm btn-primary ms-auto" href="/admin/referrals/partner/new"><i class="bi bi-person-plus me-1"></i>Add administrator</a>
</form>
<div class="card-soft p-0 mt-3"><div class="table-responsive">
  <table class="table table-sm table-hover align-middle mb-0">
    <thead><tr><th>Name</th><th>ID / application</th><th>Role</th><th>Region</th><th>Parent</th><th>Status</th><th>KYC</th></tr></thead>
    <tbody>
    <?php foreach ($res['rows'] as $r): ?>
      <tr>
        <td class="small"><a href="/admin/referrals/partner?id=<?= (int)$r['id'] ?>" class="fw-semibold"><?= Security::e($r['full_name']) ?></a><br><span class="text-secondary"><?= Security::e($r['email']) ?></span></td>
        <td class="small"><code><?= Security::e($r['admin_code'] ?? $r['application_ref']) ?></code></td>
        <td class="small"><?= Security::e(Partners::TIERS[$r['tier']]) ?></td>
        <td class="small"><?= Security::e(trim(($r['district_name'] ? $r['district_name'] . ', ' : '') . ($r['state_name'] ?? 'All India'))) ?></td>
        <td class="small"><?= Security::e($r['parent_name'] ?? '—') ?></td>
        <td><?= Web::statusBadge($r['status']) ?></td>
        <td><?= Web::statusBadge($r['kyc_status']) ?></td>
      </tr>
    <?php endforeach; ?>
    <?php if (!$res['rows']): ?><tr><td colspan="7" class="text-center text-secondary py-4">No administrators match.</td></tr><?php endif; ?>
    </tbody>
  </table>
</div></div>
<nav class="mt-2 small"><?= (int)$res['total'] ?> found · page <?= $res['page'] ?> of <?= $pages ?>
  <?php if ($res['page'] > 1): ?><a class="ms-2" href="<?= Security::e($qs($res['page'] - 1)) ?>">Previous</a><?php endif; ?>
  <?php if ($res['page'] < $pages): ?><a class="ms-2" href="<?= Security::e($qs($res['page'] + 1)) ?>">Next</a><?php endif; ?></nav>
<?php require __DIR__ . '/../../layouts/footer.php'; ?>
