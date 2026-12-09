<?php
/**
 * One credit note: what came back, where the stock went, what was refunded / adjusted, and print.
 * @var array $ret   SaleReturn::find()
 * @var array $print posPrintConfig()
 * @var array $caps  billing capabilities
 */
use App\Core\Security;
use App\Models\SaleReturn;
$title = 'Credit note ' . $ret['return_no'] . ' — JentricPharma';
$m = fn($v) => number_format((float)$v, 2);
$isDist = $ret['billing_type'] === 'distributor';
$inter = ($ret['tax_type'] ?? 'intrastate') === 'interstate';
$jf = JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE;
require __DIR__ . '/../layouts/header.php';
?>
<script type="application/json" id="printConfig"><?= json_encode($print, $jf) ?></script>

<div class="page-head d-flex flex-wrap justify-content-between align-items-center gap-2">
  <div>
    <a href="/returns" class="small text-secondary text-decoration-none"><i class="bi bi-arrow-left me-1"></i>Returns</a>
    <h1 class="h4 mt-1 mb-0">Credit note <?= Security::e($ret['return_no']) ?>
      <?php if ($isDist): ?><span class="badge bg-secondary-subtle text-secondary-emphasis ms-1 fs-6">Distributor</span><?php endif; ?></h1>
    <p class="text-secondary small mb-0"><?= Security::e(date('d M Y, g:i A', strtotime($ret['created_at']))) ?> · against invoice
      <a href="/pos/receipt?id=<?= (int)$ret['sale_id'] ?>"><?= Security::e($ret['invoice_no']) ?></a><?= $ret['created_by_name'] ? ' · by ' . Security::e($ret['created_by_name']) : '' ?></p>
  </div>
  <div class="d-flex gap-2 flex-wrap">
    <div class="btn-group">
      <button type="button" class="btn btn-sm btn-primary" id="rPrint"><i class="bi bi-printer me-1"></i>Print</button>
      <select id="rFmt" class="form-select form-select-sm" aria-label="Print once in another format" style="max-width:150px">
        <option value="">Other format…</option><option value="a4">A4</option>
        <?php if (!empty($caps['thermal'])): ?><option value="80">Thermal 80 mm</option><option value="58">Thermal 58 mm</option><?php endif; ?>
      </select>
    </div>
    <a href="/pos/receipt?id=<?= (int)$ret['sale_id'] ?>" class="btn btn-sm btn-outline-secondary"><i class="bi bi-receipt me-1"></i>View invoice</a>
    <a href="/settings/printing" class="btn btn-sm btn-outline-secondary"><i class="bi bi-gear me-1"></i>Printer settings</a>
  </div>
</div>
<?php if (!empty($flash)): ?><div class="alert alert-<?= $flash['type'] === 'error' ? 'danger' : 'success' ?> py-2 small mt-3"><?= Security::e($flash['msg']) ?></div><?php endif; ?>

<div class="row g-3 mt-1">
  <div class="col-12 col-lg-8">
    <div class="card-soft p-0">
      <div class="table-responsive">
        <table class="table align-middle mb-0">
          <thead><tr><th>#</th><th>Medicine</th><th>Batch</th><th class="text-end">Qty</th><th>Stock</th><th class="text-end">Taxable</th><th class="text-end">GST</th><th class="text-end">Refund</th></tr></thead>
          <tbody>
          <?php foreach ($ret['items'] as $i => $it): ?>
            <tr>
              <td class="text-secondary"><?= $i + 1 ?></td>
              <td><?= Security::e($it['medicine_name']) ?></td>
              <td class="small"><?= $it['batch_no'] !== null && $it['batch_no'] !== '' ? Security::e($it['batch_no']) : '—' ?><?= !empty($it['expiry_date']) ? '<div class="text-secondary">Exp ' . Security::e(date('m/y', strtotime($it['expiry_date']))) . '</div>' : '' ?></td>
              <td class="text-end"><?= (int)$it['qty_units'] ?></td>
              <td class="small"><?= $it['stock_action'] === 'restock' ? '<span class="text-success">Put back in stock</span>' : '<span class="text-secondary">Not restocked</span>' ?></td>
              <td class="text-end">₹<?= $m($it['line_subtotal'] - $it['discount_amt']) ?></td>
              <td class="text-end">₹<?= $m($it['gst_amt']) ?> <span class="small text-secondary">(<?= rtrim(rtrim(number_format((float)$it['gst_pct'], 2), '0'), '.') ?>%)</span></td>
              <td class="text-end fw-semibold">₹<?= $m($it['refund_amt']) ?></td>
            </tr>
          <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    </div>
  </div>
  <div class="col-12 col-lg-4">
    <div class="card-soft">
      <dl class="mb-0 small">
        <div class="d-flex justify-content-between"><dt class="fw-normal">Reason</dt><dd class="mb-1"><?= Security::e(SaleReturn::REASONS[$ret['reason_code']] ?? $ret['reason_code']) ?></dd></div>
        <?php if (!empty($ret['reason_note'])): ?><div class="text-secondary mb-2"><?= Security::e($ret['reason_note']) ?></div><?php endif; ?>
        <div class="d-flex justify-content-between"><dt class="fw-normal">Taxable value</dt><dd class="mb-1">₹<?= $m($ret['subtotal'] - $ret['discount_total']) ?></dd></div>
        <?php if ($inter): ?>
          <div class="d-flex justify-content-between"><dt class="fw-normal">IGST reversed</dt><dd class="mb-1">₹<?= $m($ret['igst_total']) ?></dd></div>
        <?php else: ?>
          <div class="d-flex justify-content-between"><dt class="fw-normal">CGST reversed</dt><dd class="mb-1">₹<?= $m($ret['cgst_total']) ?></dd></div>
          <div class="d-flex justify-content-between"><dt class="fw-normal">SGST reversed</dt><dd class="mb-1">₹<?= $m($ret['sgst_total']) ?></dd></div>
        <?php endif; ?>
        <?php if ((float)$ret['overall_discount_amt'] > 0): ?>
          <div class="d-flex justify-content-between"><dt class="fw-normal">Bill discount share</dt><dd class="mb-1">− ₹<?= $m($ret['overall_discount_amt']) ?></dd></div><?php endif; ?>
        <hr class="my-2">
        <div class="d-flex justify-content-between fs-6 fw-bold"><dt>Credit note total</dt><dd class="mb-2">₹<?= $m($ret['refund_total']) ?></dd></div>
        <?php if ((float)$ret['balance_adjusted'] > 0): ?><div class="d-flex justify-content-between"><dt class="fw-normal">Set against unpaid balance</dt><dd class="mb-1">₹<?= $m($ret['balance_adjusted']) ?></dd></div><?php endif; ?>
        <?php if ((float)$ret['refund_paid'] > 0): ?><div class="d-flex justify-content-between"><dt class="fw-normal">Refunded (<?= Security::e(SaleReturn::METHODS[$ret['refund_method']] ?? $ret['refund_method']) ?>)</dt><dd class="mb-1">₹<?= $m($ret['refund_paid']) ?></dd></div><?php endif; ?>
        <?php if ((float)$ret['credit_open'] > 0): ?><div class="d-flex justify-content-between text-warning-emphasis"><dt class="fw-normal">Open credit (settle outside this system)</dt><dd class="mb-1">₹<?= $m($ret['credit_open']) ?></dd></div><?php endif; ?>
        <?php if (!empty($ret['refund_reference'])): ?><div class="text-secondary">Ref: <?= Security::e($ret['refund_reference']) ?></div><?php endif; ?>
      </dl>
    </div>
  </div>
</div>

<script defer src="<?= asset('/js/print-prefs.js') ?>"></script>
<script>
window.addEventListener('DOMContentLoaded', function () {
  var id = <?= (int)$ret['id'] ?>, type = <?= json_encode($isDist ? 'distributor' : 'retail') ?>;
  document.getElementById('rPrint').onclick = function () { PrintPrefs.print('return', id, { type: type }); };
  document.getElementById('rFmt').onchange = function () { var f = this.value; this.value = ''; if (f) PrintPrefs.print('return', id, { type: type, format: f }); };
});
</script>
<?php require __DIR__ . '/../layouts/footer.php'; ?>
