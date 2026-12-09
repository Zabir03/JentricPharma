<?php use App\Core\Security; $title='Import Medicines — JentricPharma';
require __DIR__ . '/../layouts/header.php';
$b = $breakdown ?? ['base'=>null,'addon'=>0,'total'=>null,'used'=>0,'remaining'=>null,'pct'=>null];
?>

<div class="page-head">
  <a href="/medicines" class="small text-secondary text-decoration-none"><i class="bi bi-arrow-left me-1"></i>Medicines</a>
  <h1 class="h4 mt-1 mb-0">Import medicines from CSV</h1>
  <p class="text-secondary mb-0">Add many medicines at once — imported rows are ready to sell immediately if you fill in the stock column. Existing medicines are never removed or changed by an import.</p>
</div>

<?php if (!empty($flash)): ?>
  <div class="alert alert-<?= $flash['type']==='error'?'danger':'success' ?> py-2 small mt-2" style="max-width:720px"><?= Security::e($flash['msg']) ?></div>
<?php endif; ?>

<?php if (!empty($importErrors)): ?>
  <div class="card-soft mt-2" style="max-width:720px">
    <p class="small fw-semibold mb-2"><i class="bi bi-exclamation-triangle text-warning me-1"></i>Rows that were skipped</p>
    <div class="table-responsive" style="max-height:220px">
      <table class="table table-sm mb-0">
        <thead><tr><th style="width:80px">Row</th><th>Reason</th></tr></thead>
        <tbody>
          <?php foreach ($importErrors as $err): ?>
            <tr><td><?= (int)$err['row'] ?></td><td class="text-secondary"><?= Security::e($err['reason']) ?></td></tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
    <p class="text-secondary small mb-0 mt-2">Row numbers match the CSV file, including the header row. Fix these rows and re-import just them — already-imported medicines won't be duplicated as long as you remove their rows first.</p>
  </div>
<?php endif; ?>

<div class="row g-3 mt-1">
  <div class="col-12 col-lg-7">
    <div class="card-soft">
      <h2 class="h6 mb-2">1. Get the template</h2>
      <p class="small text-secondary mb-3">Download the template, fill in one row per medicine in Excel, Google Sheets, or LibreOffice, then save/export it as CSV — don't rename the header row.</p>
      <a href="/medicines/import/template" class="btn btn-sm btn-outline-primary mb-1"><i class="bi bi-download me-1"></i>Download CSV template</a>

      <h2 class="h6 mb-2 mt-4">2. Upload it</h2>
      <form method="post" action="/medicines/import" enctype="multipart/form-data">
        <input type="hidden" name="_csrf" value="<?= Security::e(Security::csrfToken()) ?>">
        <div class="mb-2">
          <input type="file" name="csv" accept=".csv,text/csv" class="form-control form-control-sm" required>
        </div>
        <?php if ($b['remaining'] !== null): ?>
          <p class="small text-secondary">You can add up to <strong><?= (int)$b['remaining'] ?></strong> more medicine(s) under your current plan. Rows beyond that won't be imported.</p>
        <?php endif; ?>
        <button class="btn btn-sm btn-primary"><i class="bi bi-upload me-1"></i>Import</button>
      </form>
    </div>

    <div class="card-soft mt-3">
      <h2 class="h6 mb-2">Your capacity</h2>
      <div class="row g-3">
        <div class="col-6">
          <div class="small text-secondary">Medicines</div>
          <div class="fw-semibold"><?= (int)$b['used'] ?> / <?= $b['total'] !== null ? (int)$b['total'] : '∞' ?></div>
        </div>
        <div class="col-6">
          <div class="small text-secondary">Remaining</div>
          <div class="fw-semibold"><?= $b['remaining'] !== null ? (int)$b['remaining'] : 'Unlimited' ?></div>
        </div>
      </div>
    </div>
  </div>

  <div class="col-12 col-lg-5">
    <div class="card-soft">
      <h2 class="h6 mb-2">Template columns</h2>
      <p class="small text-secondary mb-2">Only <strong>name</strong> is required. Fill in whatever you know for the rest — leave a cell blank to skip it.</p>
      <table class="table table-sm small mb-0">
        <tbody>
          <tr><td><code>name</code></td><td class="text-secondary">Required — medicine name</td></tr>
          <tr><td><code>generic_name</code>, <code>brand_name</code>, <code>category</code>, <code>manufacturer</code>, <code>barcode</code></td><td class="text-secondary">Optional details</td></tr>
          <tr><td><code>base_unit</code>, <code>pack_unit</code>, <code>case_unit</code></td><td class="text-secondary">e.g. tablet/strip/box, or <strong>bottle/bottle/box</strong> for liquids</td></tr>
          <tr><td><code>units_per_pack</code>, <code>packs_per_case</code></td><td class="text-secondary">e.g. 10 tablets/strip — use 1 for a liquid bottle (sold whole, not split)</td></tr>
          <tr><td><code>purchase_pack_price</code>, <code>sale_pack_price</code></td><td class="text-secondary">Price per pack (strip/bottle)</td></tr>
          <tr><td><code>discount_pct</code>, <code>gst_pct</code></td><td class="text-secondary">Default discount % and GST % for this medicine</td></tr>
          <tr><td><code>hsn_code</code></td><td class="text-secondary">Optional — 4, 6, or 8-digit HSN classification code. Left blank or malformed values are simply skipped, not treated as an error.</td></tr>
          <tr><td><code>min_stock_units</code></td><td class="text-secondary">Low-stock alert threshold</td></tr>
          <tr><td><code>stock</code>, <code>batch_no</code>, <code>expiry_date</code></td><td class="text-secondary"><strong>Fill these in to make the medicine sellable immediately</strong> — otherwise you'll need to add stock separately before it can be sold. Date format YYYY-MM-DD.</td></tr>
        </tbody>
      </table>
    </div>
  </div>
</div>

<?php require __DIR__ . '/../layouts/footer.php'; ?>
