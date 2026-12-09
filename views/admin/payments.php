<?php use App\Core\Security; $title = 'Payments — JentricPharma';
require __DIR__ . '/../layouts/header.php';
$statusBadge = ['created' => 'badge-suspended', 'paid' => 'badge-active', 'failed' => 'badge-suspended'];
?>

<div class="page-head">
  <h1 class="h4 mb-1">Subscription Payments</h1>
  <p class="text-secondary mb-0">Every Razorpay payment attempt across all pharmacies — successful, pending, and failed.</p>
</div>

<form method="get" action="/admin/payments" class="mt-3 mb-3 d-flex gap-2 flex-wrap align-items-center">
  <div class="input-group input-group-sm" style="max-width:320px">
    <span class="input-group-text"><i class="bi bi-search"></i></span>
    <input name="q" value="<?= Security::e($search) ?>" class="form-control" placeholder="Pharmacy, code, payment/order id">
  </div>
  <select name="status" class="form-select form-select-sm" style="max-width:160px">
    <option value="">Any status</option>
    <?php foreach (['created' => 'Pending', 'paid' => 'Paid', 'failed' => 'Failed'] as $val => $label): ?>
      <option value="<?= $val ?>" <?= $status === $val ? 'selected' : '' ?>><?= $label ?></option>
    <?php endforeach; ?>
  </select>
  <button class="btn btn-outline-secondary btn-sm">Filter</button>
  <?php if ($search !== '' || $status !== ''): ?><a href="/admin/payments" class="btn btn-outline-secondary btn-sm">Clear</a><?php endif; ?>
</form>

<div class="card-soft p-0">
  <div class="table-responsive">
    <table class="table table-hover align-middle mb-0 table-sm">
      <thead><tr>
        <th>Pharmacy</th><th>Plan</th><th class="text-end">Amount</th><th class="text-end">GST</th>
        <th>Status</th><th>Paid at</th><th>Receipt</th><th>Payment ID</th><th>Order ID</th>
      </tr></thead>
      <tbody>
      <?php foreach ($rows as $r): ?>
        <tr>
          <td>
            <div class="fw-semibold small"><?= Security::e($r['pharmacy_name']) ?></div>
            <?php if (!empty($r['owner_name'])): ?><div class="text-secondary small"><?= Security::e($r['owner_name']) ?></div><?php endif; ?>
          </td>
          <td class="small"><?= Security::e(ucfirst($r['plan'])) ?></td>
          <td class="text-end small">Rs. <?= number_format((float)$r['amount'], 2) ?></td>
          <td class="text-end small">
            <?= $r['gst_amount'] !== null ? 'Rs. ' . number_format((float)$r['gst_amount'], 2) : '<span class="text-secondary">—</span>' ?>
          </td>
          <td><span class="badge <?= $statusBadge[$r['status']] ?? 'badge-suspended' ?>"><?= Security::e(ucfirst($r['status'])) ?></span></td>
          <td class="small text-secondary"><?= $r['paid_at'] ? Security::e($r['paid_at']) : '—' ?></td>
          <td class="small">
            <?php if ($r['status'] === 'paid' && !empty($r['razorpay_payment_id'])): ?>
              <a href="/admin/subscriptions/receipt?payment_id=<?= (int)$r['id'] ?>" target="_blank" title="View receipt PDF"><?= Security::e($r['receipt_no'] ?? 'View') ?></a>
            <?php else: ?><span class="text-secondary">—</span><?php endif; ?>
          </td>
          <td class="small text-secondary"><code><?= Security::e($r['razorpay_payment_id'] ?? '—') ?></code></td>
          <td class="small text-secondary"><code><?= Security::e($r['razorpay_order_id']) ?></code></td>
        </tr>
      <?php endforeach; ?>
      <?php if (empty($rows)): ?>
        <tr><td colspan="9" class="text-center text-secondary py-4">No payments match.</td></tr>
      <?php endif; ?>
      </tbody>
    </table>
  </div>
  <?php if (($pages ?? 1) > 1): ?>
  <div class="d-flex justify-content-between align-items-center p-3 border-top">
    <span class="text-secondary small">Page <?= (int)$page ?> of <?= (int)$pages ?> (<?= number_format((int)$total) ?> matching)</span>
    <div class="d-flex gap-2">
      <?php if ($page > 1): ?>
        <a class="btn btn-sm btn-outline-secondary" href="/admin/payments?q=<?= urlencode($search) ?>&status=<?= urlencode($status) ?>&page=<?= $page - 1 ?>">Previous</a>
      <?php endif; ?>
      <?php if ($page < $pages): ?>
        <a class="btn btn-sm btn-outline-secondary" href="/admin/payments?q=<?= urlencode($search) ?>&status=<?= urlencode($status) ?>&page=<?= $page + 1 ?>">Next</a>
      <?php endif; ?>
    </div>
  </div>
  <?php endif; ?>
</div>

<?php require __DIR__ . '/../layouts/footer.php'; ?>
