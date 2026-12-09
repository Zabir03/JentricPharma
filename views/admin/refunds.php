<?php use App\Core\Security; $title = 'Refund Requests — JentricPharma';
require __DIR__ . '/../layouts/header.php';
$csrfField = '<input type="hidden" name="_csrf" value="'.Security::e($csrf).'">';
$statusBadge = ['requested' => 'bg-secondary', 'approved' => 'bg-info text-dark', 'processed' => 'badge-active', 'rejected' => 'badge-suspended', 'failed' => 'badge-suspended'];
?>

<div class="page-head">
  <h1 class="h4 mb-1">Refund Requests</h1>
  <p class="text-secondary mb-0">Every refund is reviewed here — nothing is ever refunded automatically. Approve, then Process to actually call Razorpay.</p>
</div>

<?php if (!empty($flash)): ?>
  <div class="alert alert-<?= $flash['type']==='error'?'danger':'success' ?> py-2 small mt-2"><?= Security::e($flash['msg']) ?></div>
<?php endif; ?>

<form method="get" action="/admin/refunds" class="mt-3 mb-3 d-flex gap-2 flex-wrap align-items-center">
  <select name="status" class="form-select form-select-sm" style="max-width:180px">
    <option value="">Any status</option>
    <?php foreach (['requested' => 'Requested', 'approved' => 'Approved', 'processed' => 'Processed', 'rejected' => 'Rejected', 'failed' => 'Failed'] as $val => $label): ?>
      <option value="<?= $val ?>" <?= $status === $val ? 'selected' : '' ?>><?= $label ?></option>
    <?php endforeach; ?>
  </select>
  <button class="btn btn-outline-secondary btn-sm">Filter</button>
  <?php if ($status !== ''): ?><a href="/admin/refunds" class="btn btn-outline-secondary btn-sm">Clear</a><?php endif; ?>
</form>

<div class="card-soft p-0">
  <div class="table-responsive">
    <table class="table table-hover align-middle mb-0 table-sm">
      <thead><tr>
        <th>Pharmacy</th><th>Payment</th><th class="text-end">Amount</th><th>Reason</th>
        <th>Status</th><th>Requested</th><th>Admin note</th><th></th>
      </tr></thead>
      <tbody>
      <?php foreach ($rows as $r): ?>
        <tr>
          <td class="small fw-semibold"><?= Security::e($r['pharmacy_name']) ?></td>
          <td class="small text-capitalize"><?= Security::e($r['payment_plan']) ?><br><code class="small"><?= Security::e($r['razorpay_payment_id'] ?? '—') ?></code></td>
          <td class="text-end small">Rs. <?= number_format((float)$r['payment_amount'], 2) ?></td>
          <td class="small" style="max-width:220px"><?= Security::e($r['reason'] ?? '—') ?></td>
          <td><span class="badge <?= $statusBadge[$r['status']] ?? 'bg-secondary' ?>"><?= Security::e(ucfirst($r['status'])) ?></span></td>
          <td class="small text-secondary"><?= Security::e($r['requested_at']) ?></td>
          <td class="small text-secondary" style="max-width:200px"><?= Security::e($r['admin_note'] ?? '—') ?></td>
          <td style="white-space:nowrap">
            <?php if ($r['status'] === 'requested'): ?>
              <form method="post" action="/admin/refunds/approve" class="d-inline" onsubmit="return confirm('Approve this refund request?');">
                <?= $csrfField ?>
                <input type="hidden" name="id" value="<?= (int)$r['id'] ?>">
                <button class="btn btn-sm btn-outline-success" title="Approve"><i class="bi bi-check-lg"></i></button>
              </form>
              <button type="button" class="btn btn-sm btn-outline-danger" title="Reject" onclick="document.getElementById('rej<?= (int)$r['id'] ?>').classList.toggle('d-none')"><i class="bi bi-x-lg"></i></button>
            <?php elseif ($r['status'] === 'approved'): ?>
              <form method="post" action="/admin/refunds/process" class="d-inline" onsubmit="return confirm('Process this refund via Razorpay now? This will actually refund the payment.');">
                <?= $csrfField ?>
                <input type="hidden" name="id" value="<?= (int)$r['id'] ?>">
                <button class="btn btn-sm btn-primary" title="Process via Razorpay"><i class="bi bi-credit-card me-1"></i>Process</button>
              </form>
            <?php elseif ($r['status'] === 'processed'): ?>
              <span class="small text-secondary">Refund <?= Security::e($r['razorpay_refund_id'] ?? '') ?></span>
            <?php endif; ?>
          </td>
        </tr>
        <?php if ($r['status'] === 'requested'): ?>
        <tr id="rej<?= (int)$r['id'] ?>" class="d-none">
          <td colspan="8" class="bg-light">
            <form method="post" action="/admin/refunds/reject" class="d-flex gap-2 align-items-center flex-wrap">
              <?= $csrfField ?>
              <input type="hidden" name="id" value="<?= (int)$r['id'] ?>">
              <input name="admin_note" class="form-control form-control-sm" style="max-width:320px" placeholder="Reason for rejection (required)" required>
              <button class="btn btn-sm btn-danger">Confirm reject</button>
            </form>
          </td>
        </tr>
        <?php endif; ?>
      <?php endforeach; ?>
      <?php if (empty($rows)): ?>
        <tr><td colspan="8" class="text-center text-secondary py-4">No refund requests match.</td></tr>
      <?php endif; ?>
      </tbody>
    </table>
  </div>
  <?php if (($pages ?? 1) > 1): ?>
  <div class="d-flex justify-content-between align-items-center p-3 border-top">
    <span class="text-secondary small">Page <?= (int)$page ?> of <?= (int)$pages ?> (<?= number_format((int)$total) ?> matching)</span>
    <div class="d-flex gap-2">
      <?php if ($page > 1): ?><a class="btn btn-sm btn-outline-secondary" href="/admin/refunds?status=<?= urlencode($status) ?>&page=<?= $page - 1 ?>">Previous</a><?php endif; ?>
      <?php if ($page < $pages): ?><a class="btn btn-sm btn-outline-secondary" href="/admin/refunds?status=<?= urlencode($status) ?>&page=<?= $page + 1 ?>">Next</a><?php endif; ?>
    </div>
  </div>
  <?php endif; ?>
</div>

<?php require __DIR__ . '/../layouts/footer.php'; ?>
