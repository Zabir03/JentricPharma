<?php use App\Core\Security; $title=Security::e($customer['name']).' — JentricPharma';
$totalSpent = array_sum(array_map(fn($h)=>(float)$h['grand_total'], $history));
require __DIR__ . '/../layouts/header.php'; ?>

<div class="page-head d-flex justify-content-between align-items-start">
  <div>
    <a href="/customers" class="small text-secondary text-decoration-none"><i class="bi bi-arrow-left me-1"></i>Customers</a>
    <h1 class="h4 mt-1 mb-0"><?= Security::e($customer['name']) ?></h1>
    <p class="text-secondary mb-0 small">
      <?= Security::e($customer['phone'] ?? '') ?>
      <?= !empty($customer['email']) ? ' · '.Security::e($customer['email']) : '' ?>
    </p>
  </div>
  <a href="/customers/form?id=<?= (int)$customer['id'] ?>" class="btn btn-sm btn-outline-secondary"><i class="bi bi-pencil me-1"></i>Edit</a>
</div>

<div class="row g-3 mt-1">
  <div class="col-6 col-md-4">
    <div class="stat-card"><div class="stat-icon bg-teal"><i class="bi bi-receipt"></i></div>
      <div><div class="stat-num"><?= count($history) ?></div><div class="stat-label">Visits</div></div></div>
  </div>
  <div class="col-6 col-md-4">
    <div class="stat-card"><div class="stat-icon bg-indigo"><i class="bi bi-currency-rupee"></i></div>
      <div><div class="stat-num">₹<?= number_format($totalSpent,0) ?></div><div class="stat-label">Total spent</div></div></div>
  </div>
</div>

<?php if (!empty($customer['address']) || !empty($customer['gst_number']) || !empty($customer['registration_number']) || !empty($customer['notes'])): ?>
<div class="card-soft mt-3">
  <?php if (!empty($customer['address'])): ?><div class="small"><span class="text-secondary">Address:</span> <?= Security::e($customer['address']) ?></div><?php endif; ?>
  <?php if (!empty($customer['gst_number'])): ?><div class="small mt-1"><span class="text-secondary">GSTIN:</span> <?= Security::e($customer['gst_number']) ?></div><?php endif; ?>
  <?php if (!empty($customer['registration_number'])): ?><div class="small mt-1"><span class="text-secondary">Registration no.:</span> <?= Security::e($customer['registration_number']) ?></div><?php endif; ?>
  <?php if (!empty($customer['notes'])): ?><div class="small mt-1"><span class="text-secondary">Notes:</span> <?= Security::e($customer['notes']) ?></div><?php endif; ?>
</div>
<?php endif; ?>

<h2 class="h6 mt-4 mb-2">Purchase history</h2>
<div class="card-soft p-0">
  <div class="table-responsive">
    <table class="table table-hover align-middle mb-0">
      <thead><tr><th>Invoice</th><th>Date</th><th>Payment</th><th class="text-end">Total</th><th></th></tr></thead>
      <tbody>
      <?php foreach ($history as $h): ?>
        <tr>
          <td><code><?= Security::e($h['invoice_no']) ?></code></td>
          <td class="small text-secondary"><?= Security::e(date('d M Y, H:i', strtotime($h['created_at']))) ?></td>
          <td class="small"><?= Security::e(strtoupper($h['payment_method'])) ?></td>
          <td class="text-end">₹<?= number_format((float)$h['grand_total'],2) ?></td>
          <td class="text-end"><a href="/pos/receipt?id=<?= (int)$h['id'] ?>" class="btn btn-sm btn-outline-secondary"><i class="bi bi-eye"></i></a></td>
        </tr>
      <?php endforeach; ?>
      <?php if (empty($history)): ?>
        <tr><td colspan="5" class="text-center text-secondary py-4">No purchases yet.</td></tr>
      <?php endif; ?>
      </tbody>
    </table>
  </div>
</div>

<?php require __DIR__ . '/../layouts/footer.php'; ?>
