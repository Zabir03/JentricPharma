<?php use App\Core\Security; use App\Core\UnitEngine; $title='Medicines — JentricPharma';
require __DIR__ . '/../layouts/header.php';
$rows = $result['rows']; $page = $result['page']; $pages = $result['pages']; $total = $result['total'];
function qs($extra){ $p = array_merge($_GET, $extra); return '/medicines?' . http_build_query($p); }
?>

<div class="page-head d-flex flex-wrap gap-2 justify-content-between align-items-center">
  <div>
    <h1 class="h4 mb-1">Medicines</h1>
    <p class="text-secondary mb-0">Your pharmacy's catalogue & stock</p>
  </div>
  <div class="d-flex gap-2">
    <?php if (!empty($canExport)): ?>
      <?php $expOk = empty($exportCheck) || ($exportCheck['allowed'] ?? true); ?>
      <a href="<?= $expOk ? '/medicines/export' : '#' ?>"
         class="btn btn-outline-secondary btn-sm <?= $expOk ? '' : 'disabled' ?>"
         <?= $expOk ? '' : 'title="Monthly export limit reached ('.(int)($exportCheck['current']??0).'/'.(int)($exportCheck['limit']??0).'). Upgrade to export more." aria-disabled="true"' ?>>
        <i class="bi bi-download me-1"></i>Export CSV
      </a>
    <?php endif; ?>
    <a href="/medicines/import" class="btn btn-outline-secondary btn-sm"><i class="bi bi-upload me-1"></i>Import CSV</a>
    <a href="/inventory/receive" class="btn btn-outline-secondary btn-sm"><i class="bi bi-box-arrow-in-down me-1"></i>Receive stock</a>
    <a href="/medicines/form" class="btn btn-primary btn-sm"><i class="bi bi-plus-lg me-1"></i>Add medicine</a>
  </div>
</div>

<form method="get" class="mt-3 mb-3" action="/medicines">
  <div class="input-group input-group-sm" style="max-width:380px">
    <span class="input-group-text"><i class="bi bi-search"></i></span>
    <input type="text" name="q" value="<?= Security::e($search) ?>" class="form-control" placeholder="Search name, generic, or barcode">
    <button class="btn btn-outline-secondary" type="submit">Search</button>
  </div>
</form>

<div class="card-soft p-0">
  <div class="table-responsive">
    <table class="table table-hover align-middle mb-0">
      <thead>
        <tr><th>Name</th><th>Pack</th><th class="text-end">Pack ₹</th><th class="text-end">Unit ₹</th><th>Stock</th><th></th></tr>
      </thead>
      <tbody>
      <?php foreach ($rows as $r):
        $upp = (int)$r['units_per_pack']; $ppc=(int)$r['packs_per_case'];
        $stock=(int)$r['stock_units'];
        $low = $stock <= (int)$r['min_stock_units'];
        $tabPrice = UnitEngine::unitPrice((float)$r['sale_pack_price'], $upp);
      ?>
        <tr>
          <td>
            <div class="fw-semibold"><?= Security::e($r['name']) ?></div>
            <?php if ($r['generic_name']): ?><div class="small text-secondary"><?= Security::e($r['generic_name']) ?></div><?php endif; ?>
          </td>
          <td class="small text-secondary">
            <?php if (strtolower(trim($r['pack_unit'])) === strtolower(trim($r['base_unit']))): ?>
              Sold as 1 <?= Security::e($r['base_unit']) ?>
            <?php else: ?>
              1 <?= Security::e($r['pack_unit']) ?> = <?= $upp ?> <?= Security::e($r['base_unit']) ?><?= $upp===1?'':'s' ?>
            <?php endif; ?>
          </td>
          <td class="text-end">₹<?= number_format((float)$r['sale_pack_price'],2) ?></td>
          <td class="text-end">₹<?= number_format($tabPrice,2) ?></td>
          <td>
            <span class="badge <?= $low ? 'badge-suspended':'badge-active' ?>">
              <?= UnitEngine::describe($stock,$upp,$ppc,$r['base_unit'],$r['pack_unit'],$r['case_unit']) ?>
            </span>
            <?php if ($low): ?><div class="small text-danger mt-1">Low stock</div><?php endif; ?>
          </td>
          <td class="text-end">
            <a href="/medicines/form?id=<?= (int)$r['id'] ?>" class="btn btn-sm btn-outline-secondary"><i class="bi bi-pencil"></i></a>
            <form method="post" action="/medicines/delete" class="d-inline"
                  onsubmit="return confirm('Remove <?= Security::e(addslashes($r['name'])) ?>? It will be hidden from your list. Past sales and stock history are kept.');">
              <input type="hidden" name="_csrf" value="<?= Security::e(Security::csrfToken()) ?>">
              <input type="hidden" name="id" value="<?= (int)$r['id'] ?>">
              <button type="submit" class="btn btn-sm btn-outline-danger" title="Delete"><i class="bi bi-trash"></i></button>
            </form>
          </td>
        </tr>
      <?php endforeach; ?>
      <?php if (empty($rows)): ?>
        <tr><td colspan="6" class="text-center text-secondary py-4">No medicines yet. <a href="/medicines/form">Add your first</a>.</td></tr>
      <?php endif; ?>
      </tbody>
    </table>
  </div>
</div>
<p class="text-secondary small mt-2"><?= number_format($total) ?> medicine<?= $total==1?'':'s' ?></p>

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
