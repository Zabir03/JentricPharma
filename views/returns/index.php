<?php
/**
 * Return history (credit notes), newest first.
 * @var array $result SaleReturn::history()
 * @var array $filters q, from, to
 * @var string $find   invoice search text ("start a return")   @var ?array $found matching invoices   @var bool $canReturn
 */
$find = $find ?? ''; $found = $found ?? null; $canReturn = $canReturn ?? false;
use App\Core\Security;
use App\Models\SaleReturn;
$title = 'Returns — JentricPharma';
$rows = $result['rows']; $page = $result['page']; $pages = $result['pages']; $total = $result['total'];
function rqs($extra) { return '/returns?' . http_build_query(array_merge($_GET, $extra)); }
require __DIR__ . '/../layouts/header.php';
?>
<div class="page-head d-flex flex-wrap gap-2 justify-content-between align-items-center">
  <div>
    <h1 class="h4 mb-1">Returns</h1>
    <p class="text-secondary mb-0"><?= number_format($total) ?> credit note<?= $total == 1 ? '' : 's' ?> · Refunded ₹<?= number_format($result['sum_refund'], 2) ?></p>
  </div>
  <a href="/sales" class="btn btn-sm btn-outline-secondary"><i class="bi bi-receipt-cutoff me-1"></i>Browse all sales</a>
</div>

<div class="card-soft mt-3" id="startReturn">
  <form method="get" action="/returns" class="row g-2 align-items-end" role="search">
    <div class="col-12 col-md-9">
      <label class="form-label fw-semibold mb-1" for="findInv"><i class="bi bi-search me-1"></i>Start a return — find the invoice</label>
      <input id="findInv" name="find" value="<?= Security::e($find) ?>" class="form-control" autocomplete="off" autofocus
             placeholder="Invoice number, customer name or phone — press Enter" maxlength="60">
    </div>
    <div class="col-12 col-md-3 d-grid"><button class="btn btn-primary">Find invoice</button></div>
  </form>
  <?php if ($found !== null): ?>
    <?php if (!$found): ?>
      <p class="small text-secondary mt-2 mb-0">No invoice matches “<?= Security::e($find) ?>”. Check the number, or search by the customer's name or phone.</p>
    <?php else: ?>
      <div class="table-responsive mt-2"><table class="table table-sm align-middle mb-0">
        <tbody>
        <?php foreach ($found as $f): $open = $f['status'] === 'completed' && $f['return_status'] !== 'full'; ?>
          <tr>
            <td class="fw-semibold text-nowrap"><a class="text-decoration-none" href="/pos/receipt?id=<?= (int)$f['id'] ?>"><?= Security::e($f['invoice_no']) ?></a></td>
            <td class="small text-secondary text-nowrap"><?= Security::e(date('d M Y, g:i A', strtotime($f['created_at']))) ?></td>
            <td><?= $f['customer_name'] ? Security::e($f['customer_name']) : '<span class="text-secondary">Walk-in</span>' ?></td>
            <td class="text-end text-nowrap">₹<?= number_format((float)$f['grand_total'], 2) ?></td>
            <td class="text-end text-nowrap">
              <?php if ($f['status'] === 'void'): ?><span class="badge badge-suspended">Void</span>
              <?php elseif ($f['return_status'] === 'full'): ?><span class="badge bg-warning-subtle text-warning-emphasis">Fully returned</span>
              <?php elseif ($canReturn): ?><a href="/sales/return?id=<?= (int)$f['id'] ?>" class="btn btn-sm btn-primary"><i class="bi bi-arrow-return-left me-1"></i>Return</a>
              <?php else: ?><span class="small text-secondary">No permission to process returns</span><?php endif; ?>
            </td>
          </tr>
        <?php endforeach; ?>
        </tbody></table></div>
    <?php endif; ?>
  <?php endif; ?>
</div>

<h2 class="h6 mt-4 mb-0 text-secondary">Return history</h2>
<div class="card-soft mt-2">
  <form method="get" action="/returns" class="row g-2 align-items-end">
    <div class="col-12 col-md-5"><label class="form-label small">Search</label>
      <input name="q" value="<?= Security::e($filters['q']) ?>" class="form-control form-control-sm" placeholder="Credit note no, invoice no, customer name or phone"></div>
    <div class="col-6 col-md-3"><label class="form-label small">From date</label><input type="date" name="from" value="<?= Security::e($filters['from']) ?>" class="form-control form-control-sm"></div>
    <div class="col-6 col-md-3"><label class="form-label small">To date</label><input type="date" name="to" value="<?= Security::e($filters['to']) ?>" class="form-control form-control-sm"></div>
    <div class="col-12 col-md-1 d-grid"><button class="btn btn-sm btn-primary">Search</button></div>
  </form>
  <?php if ($filters['q'] !== '' || $filters['from'] !== '' || $filters['to'] !== ''): ?>
    <div class="mt-2"><a href="/returns" class="small text-decoration-none"><i class="bi bi-x-circle me-1"></i>Clear filters</a></div><?php endif; ?>
</div>

<div class="card-soft p-0 mt-3">
  <div class="table-responsive">
    <table class="table table-hover align-middle mb-0">
      <thead><tr><th>Credit note</th><th>Date</th><th>Invoice</th><th>Customer</th><th>Reason</th><th class="text-end">Refund</th><th></th></tr></thead>
      <tbody>
      <?php foreach ($rows as $r): ?>
        <tr>
          <td class="fw-semibold"><?= Security::e($r['return_no']) ?>
            <?php if ($r['billing_type'] === 'distributor'): ?><span class="badge bg-secondary-subtle text-secondary-emphasis ms-1">Distributor</span><?php endif; ?></td>
          <td class="small"><?= Security::e(date('d M Y, g:i A', strtotime($r['created_at']))) ?></td>
          <td><a href="/pos/receipt?id=<?= (int)$r['sale_id'] ?>" class="text-decoration-none"><?= Security::e($r['invoice_no']) ?></a></td>
          <td><?= $r['customer_name'] ? Security::e($r['customer_name']) : '<span class="text-secondary">Walk-in</span>' ?>
            <?php if (!empty($r['customer_phone'])): ?><div class="small text-secondary"><?= Security::e($r['customer_phone']) ?></div><?php endif; ?></td>
          <td class="small"><?= Security::e(SaleReturn::REASONS[$r['reason_code']] ?? $r['reason_code']) ?></td>
          <td class="text-end fw-semibold">₹<?= number_format((float)$r['refund_total'], 2) ?>
            <?php if ((float)$r['credit_open'] > 0): ?><div class="small text-warning-emphasis fw-normal">Open credit ₹<?= number_format((float)$r['credit_open'], 2) ?></div><?php endif; ?></td>
          <td class="text-end"><a href="/returns/view?id=<?= (int)$r['id'] ?>" class="btn btn-sm btn-outline-secondary" title="View"><i class="bi bi-eye"></i></a></td>
        </tr>
      <?php endforeach; ?>
      <?php if (!$rows): ?><tr><td colspan="7" class="text-center text-secondary py-4">No returns found.</td></tr><?php endif; ?>
      </tbody>
    </table>
  </div>
</div>

<?php if ($pages > 1): ?>
  <nav class="mt-3 d-flex justify-content-between align-items-center">
    <span class="small text-secondary">Page <?= $page ?> of <?= $pages ?></span>
    <div class="btn-group">
      <?php if ($page > 1): ?><a href="<?= Security::e(rqs(['page' => $page - 1])) ?>" class="btn btn-sm btn-outline-secondary">Previous</a><?php endif; ?>
      <?php if ($page < $pages): ?><a href="<?= Security::e(rqs(['page' => $page + 1])) ?>" class="btn btn-sm btn-outline-secondary">Next</a><?php endif; ?>
    </div>
  </nav>
<?php endif; ?>
<?php require __DIR__ . '/../layouts/footer.php'; ?>
