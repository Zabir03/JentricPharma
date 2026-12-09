<?php use App\Core\Security; $title=Security::e($supplier['name']).' — JentricPharma';
$totalBought = array_sum(array_map(fn($h)=>(float)$h['grand_total'], $history));
require __DIR__ . '/../layouts/header.php'; ?>

<div class="page-head d-flex justify-content-between align-items-start">
  <div>
    <a href="/suppliers" class="small text-secondary text-decoration-none"><i class="bi bi-arrow-left me-1"></i>Suppliers</a>
    <h1 class="h4 mt-1 mb-0"><?= Security::e($supplier['name']) ?></h1>
    <p class="text-secondary mb-0 small">
      <?= Security::e($supplier['contact_person'] ?? '') ?>
      <?= !empty($supplier['phone']) ? ' · '.Security::e($supplier['phone']) : '' ?>
      <?= !empty($supplier['gst_number']) ? ' · GST '.Security::e($supplier['gst_number']) : '' ?>
    </p>
  </div>
  <a href="/suppliers/form?id=<?= (int)$supplier['id'] ?>" class="btn btn-sm btn-outline-secondary"><i class="bi bi-pencil me-1"></i>Edit</a>
</div>

<div class="row g-3 mt-1">
  <div class="col-6 col-md-4"><div class="stat-card"><div class="stat-icon bg-teal"><i class="bi bi-bag-check"></i></div>
    <div><div class="stat-num"><?= count($history) ?></div><div class="stat-label">Orders</div></div></div></div>
  <div class="col-6 col-md-4"><div class="stat-card"><div class="stat-icon bg-indigo"><i class="bi bi-currency-rupee"></i></div>
    <div><div class="stat-num">₹<?= number_format($totalBought,0) ?></div><div class="stat-label">Total purchased</div></div></div></div>
</div>

<h2 class="h6 mt-4 mb-2">Purchase history</h2>
<div class="card-soft p-0">
  <div class="table-responsive">
    <table class="table table-hover align-middle mb-0">
      <thead><tr><th>PO</th><th>Supplier inv.</th><th>Date</th><th>Payment</th><th class="text-end">Total</th><th></th></tr></thead>
      <tbody>
      <?php foreach ($history as $h): ?>
        <tr>
          <td><code><?= Security::e($h['purchase_no']) ?></code></td>
          <td class="small text-secondary"><?= Security::e($h['supplier_invoice_no'] ?? '—') ?></td>
          <td class="small text-secondary"><?= Security::e(date('d M Y', strtotime($h['created_at']))) ?></td>
          <td><span class="badge <?= $h['payment_status']==='paid'?'badge-active':'badge-suspended' ?>"><?= Security::e(ucfirst($h['payment_status'])) ?></span></td>
          <td class="text-end">₹<?= number_format((float)$h['grand_total'],2) ?></td>
          <td class="text-end"><a href="/purchases/view?id=<?= (int)$h['id'] ?>" class="btn btn-sm btn-outline-secondary"><i class="bi bi-eye"></i></a></td>
        </tr>
      <?php endforeach; ?>
      <?php if (empty($history)): ?>
        <tr><td colspan="6" class="text-center text-secondary py-4">No purchases yet.</td></tr>
      <?php endif; ?>
      </tbody>
    </table>
  </div>
</div>

<?php require __DIR__ . '/../layouts/footer.php'; ?>
