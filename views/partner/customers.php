<?php
use App\Core\Security;
use App\Referral\{Money, Web};
$title = 'My customers'; $active = 'customers'; require __DIR__ . '/_top.php';
?>
<div class="page-head">
  <h1 class="h4 mb-1">My customers</h1>
  <p class="text-secondary mb-0">Pharmacies that signed up through your referral link or code. Only you and the platform team can see this list.</p>
</div>
<div class="card-soft p-0 mt-3"><div class="table-responsive">
  <table class="table table-sm align-middle mb-0 table-stack">
    <thead><tr><th>Pharmacy</th><th>Plan</th><th>Joined</th><th>Via</th><th class="text-end">Paid purchases</th><th class="text-end">Your net earnings</th><th>Status</th></tr></thead>
    <tbody>
    <?php foreach ($rows as $c): ?>
      <tr>
        <td class="small fw-semibold"><?= Security::e($c['pharmacy_name']) ?></td>
        <td class="small"><?= Security::e($c['plan_name'] ?? '—') ?></td>
        <td class="small text-secondary"><?= Security::e(date('d M Y', strtotime($c['created_at']))) ?></td>
        <td class="small"><?= $c['source'] === 'code' ? 'Referral code' : 'Link' ?></td>
        <td class="text-end small"><?= (int)$c['purchases'] ?></td>
        <td class="text-end small"><?= Money::fmt((int)$c['earned_paise']) ?></td>
        <td><?= Web::statusBadge($c['status']) ?></td>
      </tr>
    <?php endforeach; ?>
    <?php if (!$rows): ?><tr><td colspan="7" class="text-center text-secondary py-4"><?= $page > 1 ? 'No more customers.' : 'No customers yet — share your referral link to get started.' ?></td></tr><?php endif; ?>
    </tbody>
  </table>
</div></div>
<nav class="mt-2 d-flex gap-2">
  <?php if ($page > 1): ?><a class="btn btn-sm btn-outline-secondary" href="?page=<?= $page - 1 ?>">Previous</a><?php endif; ?>
  <?php if (!empty($hasMore)): ?><a class="btn btn-sm btn-outline-secondary" href="?page=<?= $page + 1 ?>">Next</a><?php endif; ?>
</nav>
<?php require __DIR__ . '/_bottom.php'; ?>
