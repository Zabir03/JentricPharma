<?php
/**
 * Sales return form for one invoice (retail or distributor). Rows are (invoice line × batch): a medicine
 * sold from two batches is two rows, because stock must go back to the batch it came from.
 * Quantities are typed in loose units or packs and converted in the browser; the SERVER re-derives
 * everything (eligible quantity, money, GST, stock) — the refund shown here is only an estimate.
 *
 * @var array  $el      SaleReturn::eligibility() — ['sale'=>…, 'lines'=>[…]]
 * @var array  $prev    earlier credit notes on this invoice
 * @var array  $old     the operator's previous entries after a refused attempt
 * @var ?string $error
 */
use App\Core\Security;
$sale = $el['sale']; $isDist = ($sale['billing_type'] ?? 'retail') === 'distributor';
$title = 'Return — ' . $sale['invoice_no'] . ' — JentricPharma';
$m = fn($v) => number_format((float)$v, 2);
$oldQ = is_array($old['q'] ?? null) ? $old['q'] : []; $oldA = is_array($old['act'] ?? null) ? $old['act'] : [];   // entries come back from $_POST: never trust their shape
$reasonSel = is_string($old['reason_code'] ?? null) ? $old['reason_code'] : 'customer_return';
$methodSel = is_string($old['refund_method'] ?? null) ? $old['refund_method'] : 'cash';
$prev = $prev ?? [];
require __DIR__ . '/../layouts/header.php';
?>
<div class="page-head d-flex flex-wrap justify-content-between align-items-center gap-2">
  <div>
    <a href="/pos/receipt?id=<?= (int)$sale['id'] ?>" class="small text-secondary text-decoration-none"><i class="bi bi-arrow-left me-1"></i>Invoice <?= Security::e($sale['invoice_no']) ?></a>
    <h1 class="h4 mt-1 mb-0">Return — <?= Security::e($sale['invoice_no']) ?>
      <?php if ($isDist): ?><span class="badge bg-secondary-subtle text-secondary-emphasis ms-1 fs-6">Distributor</span><?php endif; ?></h1>
    <p class="text-secondary small mb-0"><?= Security::e(date('d M Y, g:i A', strtotime($sale['created_at']))) ?> · <?= $sale['customer_name'] ? Security::e($sale['customer_name']) : 'Walk-in' ?> · Invoice total ₹<?= $m($sale['grand_total']) ?><?= (float)$sale['returned_total'] > 0 ? ' · already returned ₹' . $m($sale['returned_total']) : '' ?></p>
  </div>
  <button type="button" class="btn btn-sm btn-outline-secondary" id="retAll"><i class="bi bi-arrow-counterclockwise me-1"></i>Return everything that's left</button>
</div>

<?php if (!empty($error)): ?><div class="alert alert-danger py-2 small mt-3" role="alert"><?= Security::e($error) ?></div><?php endif; ?>
<?php if ($prev): ?>
  <div class="alert alert-light border py-2 small mt-3 mb-0">Earlier returns on this invoice:
    <?php foreach ($prev as $p): ?><a class="me-2" href="/returns/view?id=<?= (int)$p['id'] ?>"><?= Security::e($p['return_no']) ?> (₹<?= $m($p['refund_total']) ?>)</a><?php endforeach; ?></div>
<?php endif; ?>

<form method="post" action="/sales/return" id="retForm" class="mt-3" data-od="<?= (float)$sale['overall_discount_pct'] ?>" data-discard="<?= Security::e(json_encode($discardReasons)) ?>" autocomplete="off">
  <input type="hidden" name="_csrf" value="<?= Security::e($csrf) ?>">
  <input type="hidden" name="sale_id" value="<?= (int)$sale['id'] ?>">
  <input type="hidden" name="return_key" value="<?= Security::e($returnKey) ?>">
  <noscript><div class="alert alert-warning small">This page needs JavaScript to enter quantities.</div></noscript>

  <div class="card-soft p-0">
    <div class="table-responsive">
      <table class="table align-middle mb-0" id="retTable">
        <thead><tr><th>Medicine</th><th>Batch</th><th class="text-end">Sold</th><th class="text-end">Returned</th><th class="text-end">Can return</th>
          <th style="min-width:170px">Return quantity</th><th style="min-width:170px">Stock</th><th class="text-end">Refund ≈</th></tr></thead>
        <tbody>
        <?php foreach ($el['lines'] as $ln):
          foreach ($ln['allocations'] as $a):
            $bk = (int)($a['batch_id'] ?? 0); $id = (int)$ln['sale_item_id'];
            $q0 = (is_array($oldQ[$id] ?? null) && is_scalar($oldQ[$id][$bk] ?? null)) ? $oldQ[$id][$bk] : ''; $act0 = (is_array($oldA[$id] ?? null) && is_scalar($oldA[$id][$bk] ?? null)) ? (string)$oldA[$id][$bk] : '';
            $canR = $a['can_restock']; ?>
          <tr data-row data-elig="<?= (int)$a['eligible'] ?>" data-upp="<?= (int)$ln['units_per_pack'] ?>" data-lt="<?= (float)$ln['line_total'] ?>" data-sold="<?= (int)$ln['sold_units'] ?>" data-restock="<?= $canR ? 1 : 0 ?>" class="<?= $a['eligible'] < 1 ? 'text-secondary' : '' ?>">
            <td><div class="fw-semibold"><?= Security::e($ln['medicine_name']) ?></div>
              <div class="small text-secondary">₹<?= $m($ln['unit_price'] * $ln['units_per_pack']) ?>/pack<?= $ln['gst_pct'] > 0 ? ' · GST ' . rtrim(rtrim(number_format($ln['gst_pct'], 2), '0'), '.') . '%' : '' ?></div></td>
            <td class="small"><?= $a['batch_no'] !== null && $a['batch_no'] !== '' ? Security::e($a['batch_no']) : '—' ?>
              <?php if (!empty($a['expiry_date'])): ?><div class="text-secondary">Exp <?= Security::e(date('m/y', strtotime($a['expiry_date']))) ?><?= $a['expired'] ? ' <span class="badge bg-danger-subtle text-danger-emphasis">expired</span>' : '' ?></div><?php endif; ?></td>
            <td class="text-end"><?= (int)$a['sold'] ?></td>
            <td class="text-end"><?= (int)$a['returned'] ?></td>
            <td class="text-end fw-semibold"><?= (int)$a['eligible'] ?></td>
            <td>
              <?php if ($a['eligible'] > 0): ?>
              <div class="input-group input-group-sm">
                <input type="number" min="0" step="1" inputmode="numeric" class="form-control text-end qty-in" aria-label="Quantity to return of <?= Security::e($ln['medicine_name']) ?>" value="<?= Security::e((string)$q0) ?>">
                <select class="form-select unit-sel" aria-label="Unit" style="max-width:96px">
                  <option value="unit">loose</option>
                  <?php if ($ln['units_per_pack'] > 1): ?><option value="pack">pack of <?= (int)$ln['units_per_pack'] ?></option><?php endif; ?>
                </select>
                <button type="button" class="btn btn-outline-secondary all-btn" title="Return everything left on this line">All</button>
              </div>
              <input type="hidden" class="q-hidden" name="q[<?= $id ?>][<?= $bk ?>]" value="<?= Security::e((string)$q0) ?>">
              <?php else: ?><span class="small">Fully returned</span><?php endif; ?>
            </td>
            <td>
              <?php if ($a['eligible'] > 0): ?>
              <select class="form-select form-select-sm act-sel" name="act[<?= $id ?>][<?= $bk ?>]" data-touched="<?= $act0 !== '' ? 1 : 0 ?>" aria-label="What happens to the returned stock">
                <option value="restock" <?= $act0 === 'restock' || ($act0 === '' && $canR) ? 'selected' : '' ?> <?= $canR ? '' : 'disabled' ?>>Put back in stock</option>
                <option value="discard" <?= $act0 === 'discard' || !$canR ? 'selected' : '' ?>>Do not restock (damaged / expired)</option>
              </select>
              <?php if (!$canR): ?><div class="small text-secondary mt-1"><?= $a['batch_id'] === null ? 'No batch record on this old invoice.' : 'Expired batch — cannot go back into stock.' ?></div><?php endif; ?>
              <?php endif; ?>
            </td>
            <td class="text-end fw-semibold refund-cell">₹0.00</td>
          </tr>
        <?php endforeach; endforeach; ?>
        </tbody>
        <tfoot><tr><td colspan="7" class="text-end fw-semibold">Estimated refund<?= (float)$sale['overall_discount_pct'] > 0 ? ' (after the ' . rtrim(rtrim(number_format((float)$sale['overall_discount_pct'], 2), '0'), '.') . '% bill discount)' : '' ?></td>
          <td class="text-end fw-bold fs-6" id="retTotal">₹0.00</td></tr></tfoot>
      </table>
    </div>
  </div>

  <div class="card-soft mt-3">
    <div class="row g-3">
      <div class="col-12 col-md-4">
        <label class="form-label small" for="reason_code">Reason</label>
        <select name="reason_code" id="reason_code" class="form-select form-select-sm">
          <?php foreach ($reasons as $k => $lbl): ?><option value="<?= Security::e($k) ?>" <?= $reasonSel === $k ? 'selected' : '' ?>><?= Security::e($lbl) ?></option><?php endforeach; ?>
        </select>
      </div>
      <div class="col-12 col-md-8">
        <label class="form-label small" for="reason_note">Note <span class="text-secondary">(optional)</span></label>
        <input name="reason_note" id="reason_note" class="form-control form-control-sm" maxlength="255" value="<?= Security::e(is_string($old['reason_note'] ?? null) ? $old['reason_note'] : '') ?>">
      </div>
      <div class="col-12 col-md-4">
        <label class="form-label small" for="refund_method"><?= $isDist ? 'Settle by' : 'Refund by' ?></label>
        <select name="refund_method" id="refund_method" class="form-select form-select-sm">
          <?php foreach ($methods as $k => $lbl): if ($k === 'credit_note' && !$isDist) continue; ?>
            <option value="<?= Security::e($k) ?>" <?= $methodSel === $k ? 'selected' : '' ?>><?= Security::e($lbl) ?></option><?php endforeach; ?>
        </select>
      </div>
      <div class="col-12 col-md-4">
        <label class="form-label small" for="refund_reference">Reference <span class="text-secondary">(optional)</span></label>
        <input name="refund_reference" id="refund_reference" class="form-control form-control-sm" maxlength="80" value="<?= Security::e(is_string($old['refund_reference'] ?? null) ? $old['refund_reference'] : '') ?>" placeholder="UPI / bank ref">
      </div>
      <div class="col-12 col-md-4 d-flex align-items-end">
        <div class="small text-secondary">
          <?php if ($isDist && (float)$sale['balance_due'] > 0): ?>The credit is applied to this invoice's unpaid balance (₹<?= $m($sale['balance_due']) ?>) first.
          <?php else: ?>Freight / other charges are not refunded by a return.<?php endif; ?></div>
      </div>
    </div>
    <div class="mt-3 d-flex gap-2 align-items-center">
      <button class="btn btn-primary" id="retSubmit" type="submit"><i class="bi bi-check2-circle me-1"></i>Record return</button>
      <a href="/pos/receipt?id=<?= (int)$sale['id'] ?>" class="btn btn-outline-secondary">Cancel</a>
      <span class="small text-danger" id="retMsg" role="alert"></span>
    </div>
  </div>
</form>

<script>
(function () {
  var form = document.getElementById('retForm'), od = parseFloat(form.getAttribute('data-od')) || 0;
  var discard = JSON.parse(form.getAttribute('data-discard') || '[]'), reason = document.getElementById('reason_code');
  var rows = Array.prototype.slice.call(form.querySelectorAll('tr[data-row]'));
  function fmt(n) { return '₹' + (Math.round(n * 100) / 100).toLocaleString('en-IN', { minimumFractionDigits: 2, maximumFractionDigits: 2 }); }
  function baseOf(tr) {
    var qi = tr.querySelector('.qty-in'); if (!qi) return 0;
    var v = parseFloat(qi.value) || 0, us = tr.querySelector('.unit-sel'), f = us && us.value === 'pack' ? (+tr.getAttribute('data-upp') || 1) : 1;
    return Math.max(0, Math.round(v * f));
  }
  function refresh() {
    var total = 0;
    rows.forEach(function (tr) {
      var qi = tr.querySelector('.qty-in'); if (!qi) return;
      var elig = +tr.getAttribute('data-elig'), b = baseOf(tr);
      if (b > elig) {                    // never more than what is left: clamp in the unit being used, else fall back to loose units
        var us = tr.querySelector('.unit-sel'), f = us.value === 'pack' ? (+tr.getAttribute('data-upp') || 1) : 1;
        if (Math.floor(elig / f) >= 1) qi.value = Math.floor(elig / f); else { us.value = 'unit'; qi.value = elig; }
        b = baseOf(tr);
      }
      tr.querySelector('.q-hidden').value = b > 0 ? b : '';
      var r = (+tr.getAttribute('data-lt')) * b / Math.max(1, +tr.getAttribute('data-sold')) * (1 - od / 100);
      tr.querySelector('.refund-cell').textContent = b > 0 ? fmt(r) : '₹0.00';
      total += b > 0 ? r : 0;
    });
    document.getElementById('retTotal').textContent = fmt(total);
  }
  function setAll(tr) {
    var qi = tr.querySelector('.qty-in'); if (!qi) return;
    var elig = +tr.getAttribute('data-elig'), upp = +tr.getAttribute('data-upp') || 1, us = tr.querySelector('.unit-sel');
    if (us.value === 'pack' && elig % upp === 0) qi.value = elig / upp; else { us.value = 'unit'; qi.value = elig; }
    refresh();
  }
  function applyReasonDefaults() {
    var d = discard.indexOf(reason.value) !== -1;
    rows.forEach(function (tr) {
      var a = tr.querySelector('.act-sel'); if (!a || a.getAttribute('data-touched') === '1') return;
      a.value = (d || tr.getAttribute('data-restock') !== '1') ? 'discard' : 'restock';
    });
  }
  form.addEventListener('input', function (e) { if (e.target.classList.contains('qty-in')) refresh(); });
  form.addEventListener('change', function (e) {
    if (e.target.classList.contains('unit-sel')) refresh();
    if (e.target.classList.contains('act-sel')) e.target.setAttribute('data-touched', '1');
  });
  form.addEventListener('click', function (e) { var b = e.target.closest('.all-btn'); if (b) setAll(b.closest('tr')); });
  document.getElementById('retAll').addEventListener('click', function () { rows.forEach(setAll); });
  reason.addEventListener('change', applyReasonDefaults);
  form.addEventListener('submit', function (e) {
    refresh();
    var any = rows.some(function (tr) { return baseOf(tr) > 0; });
    if (!any) { e.preventDefault(); document.getElementById('retMsg').textContent = 'Enter the quantity to return for at least one medicine.'; return; }
    var btn = document.getElementById('retSubmit');      // double-click protection (the server ignores a repeat too)
    if (btn.disabled) { e.preventDefault(); return; }
    btn.disabled = true; btn.innerHTML = '<span class="spinner-border spinner-border-sm me-1"></span>Processing return…';
  });
  // restore quantities typed before a refused attempt (they come back in loose units)
  rows.forEach(function (tr) { var h = tr.querySelector('.q-hidden'); var qi = tr.querySelector('.qty-in'); if (h && qi && h.value) qi.value = h.value; });
  applyReasonDefaults(); refresh();
  // keyboard: start on the first quantity; Enter moves to the next row's quantity (never submits by accident); Ctrl+Enter records
  var qtys = rows.map(function (tr) { return tr.querySelector('.qty-in'); }).filter(Boolean);
  if (qtys.length) { qtys[0].focus(); qtys[0].select(); }
  form.addEventListener('keydown', function (e) {
    if (e.key !== 'Enter' || !e.target.classList.contains('qty-in')) return;
    e.preventDefault();
    if (e.ctrlKey || e.metaKey) { document.getElementById('retSubmit').click(); return; }
    var i = qtys.indexOf(e.target), nxt = qtys[i + 1];
    if (nxt) { nxt.focus(); nxt.select(); } else document.getElementById('reason_code').focus();
  });
})();
</script>
<?php require __DIR__ . '/../layouts/footer.php'; ?>
