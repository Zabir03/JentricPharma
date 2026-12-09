<?php use App\Core\Security; $title='Medicine Database — Admin';
require __DIR__ . '/../layouts/header.php';
$csrfField = '<input type="hidden" name="_csrf" value="'.Security::e($csrf).'">';
?>

<div class="page-head">
  <h1 class="h4 mt-1 mb-0">Medicine Master Database</h1>
  <p class="text-secondary mb-0 small">A shared reference catalog used to speed up adding medicines. This does not affect any pharmacy's stock, pricing, or billing.</p>
</div>

<?php if (!empty($flash)): ?>
  <div class="alert alert-<?= $flash['type']==='error'?'danger':'success' ?> py-2 small mt-2"><?= Security::e($flash['msg']) ?></div>
<?php endif; ?>

<div class="card-soft mt-3">
  <div class="d-flex align-items-center justify-content-between flex-wrap gap-2">
    <div>
      <div class="stat-num h3 mb-0"><?= number_format((int)$total) ?></div>
      <div class="text-secondary small">medicines currently in the master database</div>
    </div>
  </div>
</div>

<div class="card-soft mt-3">
  <p class="fw-semibold mb-2"><i class="bi bi-upload me-1"></i>Import medicines from a CSV file</p>
  <p class="text-secondary small">
    The CSV needs a header row with any of these column names (any order — extra columns are ignored):
    <code>brand_name</code>, <code>generic_name</code>, <code>manufacturer</code>, <code>strength</code>, <code>dosage_form</code>, <code>pack_size</code>.
    Only <code>brand_name</code> is required per row; rows without one are skipped.
  </p>
  <form method="post" action="/admin/medicine-master/import" enctype="multipart/form-data" class="d-flex gap-2 flex-wrap align-items-center">
    <?= $csrfField ?>
    <input type="file" name="csv" accept=".csv" class="form-control form-control-sm" style="max-width:320px" required>
    <button class="btn btn-primary btn-sm"><i class="bi bi-upload me-1"></i>Import</button>
  </form>
  <p class="text-secondary small mt-3 mb-0">
    Large files are imported in batches, so importing tens of thousands of rows (or more) is fine — it may take a little
    while for very large files, but won't time out on typical shared hosting.
  </p>
</div>

<div class="card-soft mt-3">
  <div class="d-flex align-items-center justify-content-between flex-wrap gap-2 mb-3">
    <p class="fw-semibold mb-0">Browse / delete medicines</p>
    <form method="get" action="/admin/medicine-master" class="d-flex gap-2">
      <input type="search" name="q" value="<?= Security::e($search) ?>" class="form-control form-control-sm" style="max-width:280px" placeholder="Search brand, generic, or manufacturer">
      <button class="btn btn-outline-secondary btn-sm"><i class="bi bi-search"></i></button>
      <?php if ($search !== ''): ?><a href="/admin/medicine-master" class="btn btn-outline-secondary btn-sm">Clear</a><?php endif; ?>
    </form>
  </div>
  <div class="table-responsive">
    <table class="table table-sm align-middle mb-0">
      <thead><tr><th>Brand</th><th>Generic</th><th>Manufacturer</th><th>Strength</th><th>Form</th><th class="text-end">Action</th></tr></thead>
      <tbody>
        <?php foreach ($rows as $r): ?>
        <tr>
          <td class="small"><?= Security::e($r['brand_name']) ?></td>
          <td class="small"><?= Security::e($r['generic_name'] ?? '—') ?></td>
          <td class="small"><?= Security::e($r['manufacturer'] ?? '—') ?></td>
          <td class="small"><?= Security::e($r['strength'] ?? '—') ?></td>
          <td class="small"><?= Security::e($r['dosage_form'] ?? '—') ?></td>
          <td class="text-end">
            <form method="post" action="/admin/medicine-master/delete" class="d-inline"
                  onsubmit="return confirm('Permanently delete <?= Security::e(addslashes($r['brand_name'])) ?> from the master database? This cannot be undone.');">
              <?= $csrfField ?>
              <input type="hidden" name="id" value="<?= (int)$r['id'] ?>">
              <button class="btn btn-sm btn-outline-danger" title="Delete"><i class="bi bi-trash"></i></button>
            </form>
          </td>
        </tr>
        <?php endforeach; ?>
        <?php if (empty($rows)): ?>
        <tr><td colspan="6" class="text-center text-secondary py-4"><?= $search !== '' ? 'No medicines match your search.' : 'No medicines in the master database yet.' ?></td></tr>
        <?php endif; ?>
      </tbody>
    </table>
  </div>
  <?php if ($pages > 1): ?>
  <div class="d-flex justify-content-between align-items-center mt-3">
    <span class="text-secondary small">Page <?= (int)$page ?> of <?= (int)$pages ?> (<?= number_format((int)$listTotal) ?> matching)</span>
    <div class="d-flex gap-2">
      <?php if ($page > 1): ?>
        <a class="btn btn-sm btn-outline-secondary" href="/admin/medicine-master?q=<?= urlencode($search) ?>&page=<?= $page - 1 ?>">Previous</a>
      <?php endif; ?>
      <?php if ($page < $pages): ?>
        <a class="btn btn-sm btn-outline-secondary" href="/admin/medicine-master?q=<?= urlencode($search) ?>&page=<?= $page + 1 ?>">Next</a>
      <?php endif; ?>
    </div>
  </div>
  <?php endif; ?>
</div>

<?php require __DIR__ . '/../layouts/footer.php'; ?>
