<?php
use App\Core\Security;
use App\Referral\{Partners, Web};
$title = 'My network'; $active = 'network'; require __DIR__ . '/_top.php';
?>
<div class="page-head">
  <h1 class="h4 mb-1">My network</h1>
  <p class="text-secondary mb-0"><?= $me['tier'] === 'co' ? 'State Administrators who joined through your invitations, with how many District Administrators each has.' : 'District Administrators in your state who joined through your invitations.' ?>
    Personal documents and bank details are never shown here.</p>
</div>
<div class="card-soft p-0 mt-3"><div class="table-responsive">
  <table class="table table-sm align-middle mb-0 table-stack">
    <thead><tr><th>Name</th><th>Admin ID</th><th>Region</th><th>Status</th><?php if ($me['tier'] === 'co'): ?><th class="text-end">District Admins</th><?php endif; ?><th>Joined</th></tr></thead>
    <tbody>
    <?php foreach ($rows as $c): ?>
      <tr>
        <td class="small fw-semibold"><?= Security::e($c['full_name']) ?></td>
        <td><code class="small"><?= Security::e($c['admin_code'] ?? '—') ?></code></td>
        <td class="small"><?= Security::e(trim(($c['district_name'] ? $c['district_name'] . ', ' : '') . $c['state_name'])) ?></td>
        <td><?= Web::statusBadge($c['status']) ?></td>
        <?php if ($me['tier'] === 'co'): ?><td class="text-end small"><?= (int)$c['child_count'] ?></td><?php endif; ?>
        <td class="small text-secondary"><?= Security::e(date('d M Y', strtotime($c['approved_at'] ?? $c['created_at']))) ?></td>
      </tr>
    <?php endforeach; ?>
    <?php if (!$rows): ?><tr><td colspan="6" class="text-center text-secondary py-4">Nobody has joined through your links yet.</td></tr><?php endif; ?>
    </tbody>
  </table>
</div></div>
<?php require __DIR__ . '/_bottom.php'; ?>
