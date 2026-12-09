<?php use App\Core\Security; $title='Purchases — JentricPharma';
require __DIR__ . '/../layouts/header.php'; ?>

<div class="page-head d-flex flex-wrap gap-2 justify-content-between align-items-center">
  <div><h1 class="h4 mb-1">Purchases</h1>
  <p class="text-secondary mb-0">Stock purchases & supplier bills</p></div>
  <a href="/purchases/new" class="btn btn-primary btn-sm"><i class="bi bi-plus-lg me-1"></i>Record purchase</a>
</div>

<div class="card-soft p-0 mt-3">
  <div class="table-responsive">
    <table class="table table-hover align-middle mb-0">
      <thead><tr><th>PO</th><th>Supplier</th><th>Date</th><th>Payment</th><th class="text-end">Total</th><th></th></tr></thead>
      <tbody>
      <?php foreach ($rows as $r): ?>
        <tr>
          <td><code><?= Security::e($r['purchase_no']) ?></code></td>
          <td><?= Security::e($r['supplier_name'] ?? '—') ?></td>
          <td class="small text-secondary"><?= Security::e(date('d M Y', strtotime($r['created_at']))) ?></td>
          <td><span class="badge <?= $r['payment_status']==='paid'?'badge-active':'badge-suspended' ?>"><?= Security::e(ucfirst($r['payment_status'])) ?></span></td>
          <td class="text-end">₹<?= number_format((float)$r['grand_total'],2) ?></td>
          <td class="text-end"><a href="/purchases/view?id=<?= (int)$r['id'] ?>" class="btn btn-sm btn-outline-secondary"><i class="bi bi-eye"></i></a></td>
        </tr>
      <?php endforeach; ?>
      <?php if (empty($rows)): ?>
        <tr><td colspan="6" class="text-center text-secondary py-4">No purchases yet. <a href="/purchases/new">Record one</a>.</td></tr>
      <?php endif; ?>
      </tbody>
    </table>
  </div>
</div>

<?php require __DIR__ . '/../layouts/footer.php'; ?>
