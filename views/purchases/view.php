<?php use App\Core\Security; $title='Purchase '.($purchase['purchase_no']??'');
require __DIR__ . '/../layouts/header.php'; ?>

<div class="page-head d-flex justify-content-between align-items-start">
  <div>
    <a href="/purchases" class="small text-secondary text-decoration-none"><i class="bi bi-arrow-left me-1"></i>Purchases</a>
    <h1 class="h4 mt-1 mb-0"><?= Security::e($purchase['purchase_no']) ?></h1>
    <p class="text-secondary mb-0 small">
      <?= Security::e($purchase['supplier_name'] ?? 'No supplier') ?>
      <?= !empty($purchase['supplier_invoice_no']) ? ' · Inv '.Security::e($purchase['supplier_invoice_no']) : '' ?>
      · <?= Security::e(date('d M Y', strtotime($purchase['created_at']))) ?>
    </p>
  </div>
  <span class="badge <?= $purchase['payment_status']==='paid'?'badge-active':'badge-suspended' ?> align-self-center">
    <?= Security::e(ucfirst($purchase['payment_status'])) ?>
  </span>
</div>

<div class="card-soft mt-3 p-0">
  <div class="table-responsive">
    <table class="table table-sm align-middle mb-0">
      <thead><tr><th>Medicine</th><th>Batch</th><th>Expiry</th><th class="text-end">Qty (units)</th><th class="text-end">Unit cost</th><th class="text-end">Line total</th></tr></thead>
      <tbody>
      <?php foreach ($purchase['items'] as $it): ?>
        <tr>
          <td><?= Security::e($it['medicine_name']) ?></td>
          <td class="small text-secondary"><?= Security::e($it['batch_no'] ?? '—') ?></td>
          <td class="small text-secondary"><?= Security::e($it['expiry_date'] ?? '—') ?></td>
          <td class="text-end"><?= (int)$it['qty_units'] ?></td>
          <td class="text-end">₹<?= number_format((float)$it['unit_cost'],2) ?></td>
          <td class="text-end">₹<?= number_format((float)$it['line_total'],2) ?></td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
  </div>
</div>

<div class="card-soft mt-3" style="max-width:320px; margin-left:auto">
  <div class="d-flex justify-content-between small"><span class="text-secondary">Subtotal</span><span>₹<?= number_format((float)$purchase['subtotal'],2) ?></span></div>
  <div class="d-flex justify-content-between small"><span class="text-secondary">GST</span><span>₹<?= number_format((float)$purchase['gst_total'],2) ?></span></div>
  <div class="d-flex justify-content-between fw-bold fs-6 mt-1"><span>Grand Total</span><span>₹<?= number_format((float)$purchase['grand_total'],2) ?></span></div>
  <div class="d-flex justify-content-between small mt-2"><span class="text-secondary">Paid</span><span>₹<?= number_format((float)$purchase['amount_paid'],2) ?></span></div>
  <div class="d-flex justify-content-between small"><span class="text-secondary">Balance</span><span>₹<?= number_format((float)$purchase['grand_total'] - (float)$purchase['amount_paid'],2) ?></span></div>
</div>

<?php require __DIR__ . '/../layouts/footer.php'; ?>
