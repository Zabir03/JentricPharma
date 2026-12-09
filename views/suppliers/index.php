<?php use App\Core\Security; $title='Suppliers — JentricPharma';
require __DIR__ . '/../layouts/header.php';
$rows = $result['rows']; $page = $result['page']; $pages = $result['pages']; $total = $result['total'];
function qs($extra){ $p = array_merge($_GET, $extra); return '/suppliers?' . http_build_query($p); }
?>

<div class="page-head d-flex flex-wrap gap-2 justify-content-between align-items-center">
  <div><h1 class="h4 mb-1">Suppliers</h1>
  <p class="text-secondary mb-0">Vendors & purchase history</p></div>
  <a href="/suppliers/form" class="btn btn-primary btn-sm"><i class="bi bi-plus-lg me-1"></i>Add supplier</a>
</div>

<form method="get" action="/suppliers" class="mt-3 mb-3">
  <div class="input-group input-group-sm" style="max-width:360px">
    <span class="input-group-text"><i class="bi bi-search"></i></span>
    <input name="q" value="<?= Security::e($search) ?>" class="form-control" placeholder="Search name or phone">
    <button class="btn btn-outline-secondary">Search</button>
  </div>
</form>

<div class="card-soft p-0">
  <div class="table-responsive">
    <table class="table table-hover align-middle mb-0">
      <thead><tr><th>Name</th><th>Phone</th><th class="text-end">Orders</th><th class="text-end">Total purchased</th><th></th></tr></thead>
      <tbody>
      <?php foreach ($rows as $r): ?>
        <tr>
          <td class="fw-semibold"><?= Security::e($r['name']) ?></td>
          <td class="text-secondary"><?= Security::e($r['phone'] ?? '—') ?></td>
          <td class="text-end"><?= (int)$r['orders'] ?></td>
          <td class="text-end">₹<?= number_format((float)$r['total_purchased'],2) ?></td>
          <td class="text-end">
            <a href="/suppliers/view?id=<?= (int)$r['id'] ?>" class="btn btn-sm btn-outline-secondary"><i class="bi bi-eye"></i></a>
            <a href="/suppliers/form?id=<?= (int)$r['id'] ?>" class="btn btn-sm btn-outline-secondary"><i class="bi bi-pencil"></i></a>
          </td>
        </tr>
      <?php endforeach; ?>
      <?php if (empty($rows)): ?>
        <tr><td colspan="5" class="text-center text-secondary py-4">No suppliers yet. <a href="/suppliers/form">Add one</a>.</td></tr>
      <?php endif; ?>
      </tbody>
    </table>
  </div>
</div>
<p class="text-secondary small mt-2"><?= number_format($total) ?> supplier<?= $total==1?'':'s' ?></p>

<?php if ($pages > 1): ?>
  <nav class="mt-2 d-flex justify-content-between align-items-center">
    <span class="small text-secondary">Page <?= $page ?> of <?= $pages ?></span>
    <div class="btn-group">
      <?php if ($page > 1): ?><a href="<?= Security::e(qs(['page'=>$page-1])) ?>" class="btn btn-sm btn-outline-secondary">Previous</a><?php endif; ?>
      <?php if ($page < $pages): ?><a href="<?= Security::e(qs(['page'=>$page+1])) ?>" class="btn btn-sm btn-outline-secondary">Next</a><?php endif; ?>
    </div>
  </nav>
<?php endif; ?>

<?php require __DIR__ . '/../layouts/footer.php'; ?>
