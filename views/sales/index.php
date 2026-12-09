<?php use App\Core\Security; $title='Sales — JentricPharma';
require __DIR__ . '/../layouts/header.php';
$rows = $result['rows']; $page = $result['page']; $pages = $result['pages']; $total = $result['total'];
$print = $print ?? [];
$jf = JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE;
function qs($extra){ $p = array_merge($_GET, $extra); return '/sales?' . http_build_query($p); }
$today = date('Y-m-d'); $flagNow = $filters['flag'] ?? '';
$rangeChips = [
    'Today' => [$today, $today],
    'Yesterday' => [date('Y-m-d', strtotime('-1 day')), date('Y-m-d', strtotime('-1 day'))],
    'Last 7 days' => [date('Y-m-d', strtotime('-6 days')), $today],
    'This month' => [date('Y-m-01'), $today],
];
$flagChips = ['due' => 'Unpaid', 'returned' => 'Returned', 'void' => 'Void'];
?>

<script type="application/json" id="printConfig"><?= json_encode($print, $jf) ?></script>
<div class="page-head d-flex flex-wrap gap-2 justify-content-between align-items-center">
  <div>
    <h1 class="h4 mb-1">Sales</h1>
    <p class="text-secondary mb-0"><?= number_format($total) ?> invoice<?= $total==1?'':'s' ?> · Net total ₹<?= number_format($sumTotal, 2) ?> <span class="small">(after returns)</span></p>
  </div>
  <div class="d-flex gap-2">
    <a href="/returns" class="btn btn-sm btn-outline-secondary"><i class="bi bi-arrow-return-left me-1"></i>Returns</a>
    <a href="/pos" class="btn btn-sm btn-primary"><i class="bi bi-bag me-1"></i>New bill</a>
  </div>
</div>
<?php if (!empty($flash)): ?><div class="alert alert-<?= $flash['type'] === 'error' ? 'danger' : 'success' ?> py-2 small mt-3"><?= Security::e($flash['msg']) ?></div><?php endif; ?>

<!-- Quick filters -->
<div class="chip-row mt-3" role="group" aria-label="Quick filters">
  <?php foreach ($rangeChips as $lbl => [$f, $t]): $on = $filters['from'] === $f && $filters['to'] === $t; ?>
    <a href="<?= Security::e(qs(['from' => $f, 'to' => $t, 'page' => 1])) ?>" class="chip <?= $on ? 'is-on' : '' ?>"><?= $lbl ?></a>
  <?php endforeach; ?>
  <span class="chip-sep" aria-hidden="true"></span>
  <?php foreach ($flagChips as $k => $lbl): $on = $flagNow === $k; ?>
    <a href="<?= Security::e(qs(['flag' => $on ? '' : $k, 'page' => 1])) ?>" class="chip <?= $on ? 'is-on' : '' ?>"><?= $lbl ?></a>
  <?php endforeach; ?>
  <?php if ($filters['q'] !== '' || $filters['from'] !== '' || $filters['to'] !== '' || $flagNow !== ''): ?>
    <a href="/sales" class="chip chip-clear"><i class="bi bi-x-lg me-1"></i>Clear</a>
  <?php endif; ?>
</div>

<!-- Search + filters -->
<div class="card-soft mt-2">
  <form method="get" action="/sales" class="row g-2 align-items-end">
    <div class="col-12 col-md-5">
      <label class="form-label small">Search</label>
      <input name="q" value="<?= Security::e($filters['q']) ?>" class="form-control form-control-sm"
             autofocus placeholder="Invoice no, customer name or phone">
    </div>
    <div class="col-6 col-md-3">
      <label class="form-label small">From date</label>
      <input type="date" name="from" value="<?= Security::e($filters['from']) ?>" class="form-control form-control-sm">
    </div>
    <div class="col-6 col-md-3">
      <label class="form-label small">To date</label>
      <input type="date" name="to" value="<?= Security::e($filters['to']) ?>" class="form-control form-control-sm">
    </div>
    <div class="col-12 col-md-1 d-grid">
      <?php if ($flagNow !== ''): ?><input type="hidden" name="flag" value="<?= Security::e($flagNow) ?>"><?php endif; ?>
      <button class="btn btn-sm btn-primary">Search</button>
    </div>
  </form>
</div>

<!-- Results -->
<div class="card-soft p-0 mt-3">
  <div class="table-responsive">
    <table class="table table-hover align-middle mb-0">
      <thead><tr>
        <th>Invoice</th><th>Date</th><th>Customer</th>
        <th class="text-end">Amount</th><th></th>
      </tr></thead>
      <tbody>
      <?php foreach ($rows as $s): $isVoid = ($s['status'] ?? 'completed') === 'void'; $rstat = $s['return_status'] ?? 'none'; ?>
        <tr class="<?= $isVoid ? 'text-decoration-line-through text-secondary' : '' ?>">
          <td class="fw-semibold"><?= Security::e($s['invoice_no']) ?>
            <?php if ($isVoid): ?><span class="badge badge-suspended ms-1">Void</span><?php endif; ?>
            <?php if (($s['billing_type'] ?? 'retail') === 'distributor'): ?><span class="badge bg-secondary-subtle text-secondary-emphasis ms-1">Distributor</span><?php endif; ?>
            <?php if ($rstat !== 'none'): ?><span class="badge bg-warning-subtle text-warning-emphasis ms-1"><?= $rstat === 'full' ? 'Returned' : 'Part returned' ?></span><?php endif; ?>
          </td>
          <td class="small"><?= Security::e(date('d M Y, g:i A', strtotime($s['created_at']))) ?></td>
          <td>
            <?= $s['customer_name'] ? Security::e($s['customer_name']) : '<span class="text-secondary">Walk-in</span>' ?>
            <?php if (!empty($s['customer_phone'])): ?>
              <div class="small text-secondary"><?= Security::e($s['customer_phone']) ?></div>
            <?php endif; ?>
          </td>
          <td class="text-end fw-semibold">₹<?= number_format((float)$s['grand_total'], 2) ?>
            <?php if (!$isVoid && (float)($s['returned_total'] ?? 0) > 0): ?><div class="small text-secondary fw-normal">Returned ₹<?= number_format((float)$s['returned_total'], 2) ?></div><?php endif; ?>
            <?php if (!$isVoid && (float)($s['balance_due'] ?? 0) > 0): ?><div class="small text-danger fw-normal">Due ₹<?= number_format((float)$s['balance_due'], 2) ?><?= !empty($s['due_date']) ? ' · by ' . Security::e(date('d M', strtotime($s['due_date']))) : '' ?></div><?php endif; ?></td>
          <td class="text-end" style="white-space:nowrap">
            <a href="/pos/receipt?id=<?= (int)$s['id'] ?>" class="btn btn-sm btn-outline-secondary" title="View"><i class="bi bi-eye"></i></a>
            <a href="/pos/invoice?id=<?= (int)$s['id'] ?>" target="_blank" class="btn btn-sm btn-outline-secondary" title="PDF"><i class="bi bi-file-pdf"></i></a>
            <button type="button" class="btn btn-sm btn-outline-secondary" title="Reprint" data-reprint="<?= (int)$s['id'] ?>" data-type="<?= Security::e($s['billing_type'] ?? 'retail') ?>"><i class="bi bi-printer"></i></button>
            <?php if (!$isVoid && !empty($canEditInvoice) && $rstat === 'none'): ?>
              <a href="/sales/edit?id=<?= (int)$s['id'] ?>" class="btn btn-sm btn-outline-secondary" title="Edit invoice"><i class="bi bi-pencil-square"></i></a>
            <?php endif; ?>
            <?php if (!$isVoid && !empty($canReturn) && $rstat !== 'full'): ?>
              <a href="/sales/return?id=<?= (int)$s['id'] ?>" class="btn btn-sm btn-outline-secondary" title="Return"><i class="bi bi-arrow-return-left"></i></a>
            <?php endif; ?>
            <?php if (!$isVoid && $rstat === 'none' && ($auth->hasRole('pharmacy_owner') ?? false)): ?>
              <form method="post" action="/sales/void" class="d-inline" onsubmit="return confirm('Void invoice <?= Security::e(addslashes($s['invoice_no'])) ?>? This restores the sold stock and cannot be undone.')">
                <input type="hidden" name="_csrf" value="<?= Security::e(Security::csrfToken()) ?>">
                <input type="hidden" name="id" value="<?= (int)$s['id'] ?>">
                <input type="hidden" name="back" value="/sales">
                <button class="btn btn-sm btn-outline-danger" title="Void sale"><i class="bi bi-x-circle"></i></button>
              </form>
            <?php endif; ?>
          </td>
        </tr>
      <?php endforeach; ?>
      <?php if (empty($rows)): ?>
        <tr><td colspan="5" class="text-center text-secondary py-4">No invoices found.</td></tr>
      <?php endif; ?>
      </tbody>
    </table>
  </div>
</div>

<!-- Pagination -->
<?php if ($pages > 1): ?>
  <nav class="mt-3 d-flex justify-content-between align-items-center">
    <span class="small text-secondary">Page <?= $page ?> of <?= $pages ?></span>
    <div class="btn-group">
      <?php if ($page > 1): ?>
        <a href="<?= Security::e(qs(['page'=>$page-1])) ?>" class="btn btn-sm btn-outline-secondary">Previous</a>
      <?php endif; ?>
      <?php if ($page < $pages): ?>
        <a href="<?= Security::e(qs(['page'=>$page+1])) ?>" class="btn btn-sm btn-outline-secondary">Next</a>
      <?php endif; ?>
    </div>
  </nav>
<?php endif; ?>

<script defer src="<?= asset('/js/print-prefs.js') ?>"></script>
<script>
window.addEventListener('DOMContentLoaded', function () {
  Array.prototype.forEach.call(document.querySelectorAll('[data-reprint]'), function (b) {
    b.addEventListener('click', function () { PrintPrefs.print('sale', +b.getAttribute('data-reprint'), { type: b.getAttribute('data-type') }); });
  });
});
</script>
<?php require __DIR__ . '/../layouts/footer.php'; ?>
