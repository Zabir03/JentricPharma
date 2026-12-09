<?php use App\Core\Security; $title = 'Tax & GST — JentricPharma';
require __DIR__ . '/../layouts/header.php';
$d = $dashboard;
$fmt = fn($n) => number_format((float)$n, 2);
$tabs = ['dashboard' => 'Dashboard', 'output' => 'Output Tax Register', 'credit' => 'Credit Notes', 'input' => 'Input Tax Register', 'hsn' => 'HSN Summary', 'rate' => 'Tax Rate Summary'];
$filters = $filters ?? [];
$activeFilters = array_filter($filters, fn($v) => $v !== '' && $v !== null);
$qs = fn(array $over = []) => http_build_query(array_merge(['range' => $range, 'month' => $month, 'fy' => $fy, 'from' => $from, 'to' => $to, 'tab' => $tab], $activeFilters, $over));
$exportable = in_array($tab, ['output', 'credit', 'hsn', 'rate'], true);
$canExport = !empty($caps['tax_export']); $canPdf = !empty($caps['tax_pdf']);
?>

<div class="page-head d-flex justify-content-between align-items-center flex-wrap gap-2">
  <div>
    <a href="/reports" class="small text-secondary text-decoration-none"><i class="bi bi-arrow-left me-1"></i>Reports</a>
    <h1 class="h4 mt-1 mb-0">Tax &amp; GST</h1>
    <p class="text-secondary mb-0 small"><?= Security::e($rangeLabel) ?><?= $activeFilters ? ' · filtered' : '' ?></p>
  </div>
  <?php if ($exportable): ?>
  <div class="d-flex gap-2 align-items-center">
    <?php if ($canPdf): ?><a class="btn btn-sm btn-outline-secondary" href="/reports/tax/export?<?= $qs(['format'=>'pdf']) ?>"><i class="bi bi-file-earmark-pdf me-1"></i>PDF</a><?php endif; ?>
    <?php if ($canExport): ?>
      <a class="btn btn-sm btn-outline-secondary" href="/reports/tax/export?<?= $qs(['format'=>'csv']) ?>"><i class="bi bi-filetype-csv me-1"></i>CSV</a>
      <a class="btn btn-sm btn-outline-secondary" href="/reports/tax/export?<?= $qs(['format'=>'xlsx']) ?>"><i class="bi bi-file-earmark-spreadsheet me-1"></i>Excel</a>
    <?php endif; ?>
    <?php if (!$canPdf && !$canExport): ?><span class="small text-secondary" title="PDF / CSV / Excel downloads are not included in your plan"><i class="bi bi-lock me-1"></i>Downloads not in your plan</span><?php endif; ?>
  </div>
  <?php endif; ?>
</div>
<?php if (!empty($flash)): ?><div class="alert alert-<?= $flash['type']==='error'?'danger':'success' ?> py-2 small mt-2"><?= Security::e($flash['msg']) ?></div><?php endif; ?>

<form method="get" action="/reports/tax" class="card-soft mt-3 d-flex gap-2 flex-wrap align-items-end">
  <input type="hidden" name="tab" value="<?= Security::e($tab) ?>">
  <div>
    <label class="form-label small mb-1">Range</label>
    <select name="range" class="form-select form-select-sm" onchange="this.form.submit()">
      <option value="month" <?= $range==='month'?'selected':'' ?>>Month</option>
      <option value="fy" <?= $range==='fy'?'selected':'' ?>>Financial year</option>
      <option value="custom" <?= $range==='custom'?'selected':'' ?>>Custom range</option>
    </select>
  </div>
  <?php if ($range === 'month'): ?>
    <div><label class="form-label small mb-1">Month</label><input type="month" name="month" value="<?= Security::e($month) ?>" class="form-control form-control-sm"></div>
  <?php elseif ($range === 'fy'): ?>
    <div><label class="form-label small mb-1">Financial year (start)</label>
      <select name="fy" class="form-select form-select-sm">
        <?php $curFyStart = (int)substr($fy, 0, 4); for ($y = $curFyStart - 3; $y <= $curFyStart + 1; $y++): $label = sprintf('%04d-%02d', $y, ($y+1)%100); ?>
          <option value="<?= $y ?>" <?= (int)substr($fy,0,4)===$y?'selected':'' ?>>FY <?= $label ?></option>
        <?php endfor; ?>
      </select>
    </div>
  <?php else: ?>
    <div><label class="form-label small mb-1">From</label><input type="date" name="from" value="<?= Security::e($from) ?>" class="form-control form-control-sm"></div>
    <div><label class="form-label small mb-1">To</label><input type="date" name="to" value="<?= Security::e($to) ?>" class="form-control form-control-sm"></div>
  <?php endif; ?>
  <button class="btn btn-sm btn-primary">Apply</button>
  <?php if ($tab !== 'input'): ?>
  <details class="w-100" <?= $activeFilters ? 'open' : '' ?>>
    <summary class="small text-secondary" style="cursor:pointer">Filters<?= $activeFilters ? ' (' . count($activeFilters) . ' active)' : '' ?></summary>
    <div class="row g-2 mt-1">
      <div class="col-6 col-md-3"><label class="form-label small mb-1">Invoice no.</label><input name="invoice" value="<?= Security::e($filters['invoice'] ?? '') ?>" class="form-control form-control-sm" maxlength="40"></div>
      <div class="col-6 col-md-3"><label class="form-label small mb-1">Customer (name / phone)</label><input name="customer" value="<?= Security::e($filters['customer'] ?? '') ?>" class="form-control form-control-sm" maxlength="80"></div>
      <div class="col-6 col-md-3"><label class="form-label small mb-1">Customer GSTIN</label><input name="gstin" value="<?= Security::e($filters['gstin'] ?? '') ?>" class="form-control form-control-sm text-uppercase" maxlength="15"></div>
      <div class="col-6 col-md-3"><label class="form-label small mb-1">HSN (starts with)</label><input name="hsn" value="<?= Security::e($filters['hsn'] ?? '') ?>" class="form-control form-control-sm" maxlength="8"></div>
      <div class="col-6 col-md-3"><label class="form-label small mb-1">GST rate %</label>
        <select name="rate" class="form-select form-select-sm"><option value="">All</option>
          <?php foreach ([0, 5, 12, 18, 28] as $rt): ?><option value="<?= $rt ?>" <?= ($filters['rate'] ?? null) !== null && (float)$filters['rate'] === (float)$rt ? 'selected' : '' ?>><?= $rt ?>%</option><?php endforeach; ?></select></div>
      <div class="col-6 col-md-3"><label class="form-label small mb-1">Billing type</label>
        <select name="billing_type" class="form-select form-select-sm"><option value="">All</option>
          <?php foreach (['retail' => 'Retail', 'distributor' => 'Distributor'] as $k => $l): ?><option value="<?= $k ?>" <?= ($filters['billing_type'] ?? '') === $k ? 'selected' : '' ?>><?= $l ?></option><?php endforeach; ?></select></div>
      <div class="col-6 col-md-3"><label class="form-label small mb-1">Payment status</label>
        <select name="payment_status" class="form-select form-select-sm"><option value="">All</option>
          <?php foreach (['paid' => 'Paid', 'partial' => 'Partly paid', 'unpaid' => 'Unpaid'] as $k => $l): ?><option value="<?= $k ?>" <?= ($filters['payment_status'] ?? '') === $k ? 'selected' : '' ?>><?= $l ?></option><?php endforeach; ?></select></div>
      <div class="col-6 col-md-3 d-flex align-items-end"><a class="btn btn-sm btn-link" href="/reports/tax?<?= http_build_query(['range'=>$range,'month'=>$month,'fy'=>$fy,'from'=>$from,'to'=>$to,'tab'=>$tab]) ?>">Clear filters</a></div>
    </div>
  </details>
  <?php else: ?><span class="small text-secondary">The purchase register shows the whole period (sales filters don't apply).</span><?php endif; ?>
</form>

<ul class="nav nav-tabs mt-3">
  <?php foreach ($tabs as $key => $label): ?>
    <li class="nav-item"><a class="nav-link <?= $tab===$key?'active':'' ?>" href="/reports/tax?<?= $qs(['tab'=>$key,'page'=>1]) ?>"><?= $label ?></a></li>
  <?php endforeach; ?>
</ul>

<div class="tab-content-area mt-3">
<?php if ($tab === 'dashboard'): ?>
  <div class="row g-3">
    <div class="col-12 col-md-6">
      <div class="card-soft h-100">
        <h2 class="h6 mb-3">Output Tax (Sales)</h2>
        <table class="table table-sm mb-0">
          <tr><td class="text-secondary">Total sales</td><td class="text-end">₹<?= $fmt($d['total_sales']) ?></td></tr>
          <tr><td class="text-secondary">Taxable sales</td><td class="text-end">₹<?= $fmt($d['taxable_sales']) ?></td></tr>
          <tr><td class="text-secondary">Output CGST</td><td class="text-end">₹<?= $fmt($d['output_cgst']) ?></td></tr>
          <tr><td class="text-secondary">Output SGST</td><td class="text-end">₹<?= $fmt($d['output_sgst']) ?></td></tr>
          <tr><td class="text-secondary">Output IGST</td><td class="text-end">₹<?= $fmt($d['output_igst']) ?></td></tr>
          <tr class="fw-semibold"><td>Total Output Tax</td><td class="text-end">₹<?= $fmt($d['output_tax_total']) ?></td></tr>
          <?php if (!empty($d['credit_notes'])): ?>
            <tr><td class="text-secondary">Less: credit notes (<?= (int)$d['credit_notes'] ?> return<?= $d['credit_notes'] == 1 ? '' : 's' ?>)</td><td class="text-end text-danger">− ₹<?= $fmt($d['credit_note_tax_total']) ?></td></tr>
            <tr class="fw-semibold"><td>Net Output Tax</td><td class="text-end">₹<?= $fmt($d['net_output_tax_total']) ?></td></tr>
          <?php endif; ?>
        </table>
        <?php if (!empty($d['credit_notes'])): ?><div class="small text-secondary mt-2">Returns reverse the GST of the goods that came back — see the <a href="/reports/tax?<?= $qs(['tab' => 'credit', 'page' => 1]) ?>">Credit Notes</a> tab.</div><?php endif; ?>
      </div>
    </div>
    <div class="col-12 col-md-6">
      <div class="card-soft h-100">
        <h2 class="h6 mb-3">Input Tax (Purchases)</h2>
        <table class="table table-sm mb-0">
          <tr><td class="text-secondary">Total purchases</td><td class="text-end">₹<?= $fmt($d['total_purchases']) ?></td></tr>
          <tr><td class="text-secondary">Taxable purchases</td><td class="text-end">₹<?= $fmt($d['taxable_purchases']) ?></td></tr>
          <tr><td class="text-secondary">Input CGST</td><td class="text-end">₹<?= $fmt($d['input_cgst']) ?></td></tr>
          <tr><td class="text-secondary">Input SGST</td><td class="text-end">₹<?= $fmt($d['input_sgst']) ?></td></tr>
          <tr><td class="text-secondary">Input IGST</td><td class="text-end">₹<?= $fmt($d['input_igst']) ?></td></tr>
          <tr class="fw-semibold"><td>Total Input Tax</td><td class="text-end">₹<?= $fmt($d['input_tax_total']) ?></td></tr>
        </table>
      </div>
    </div>
    <div class="col-12">
      <div class="card-soft">
        <h2 class="h6 mb-3">Input Tax Credit (ITC) Breakdown</h2>
        <table class="table table-sm mb-0">
          <tr><td class="text-secondary">Eligible ITC</td><td class="text-end text-success">₹<?= $fmt($d['eligible_itc']) ?></td></tr>
          <tr><td class="text-secondary">Partially eligible</td><td class="text-end">₹<?= $fmt($d['partially_eligible_itc']) ?></td></tr>
          <tr><td class="text-secondary">Ineligible</td><td class="text-end text-secondary">₹<?= $fmt($d['ineligible_itc']) ?></td></tr>
          <tr><td class="text-secondary">Reversed</td><td class="text-end text-danger">₹<?= $fmt($d['reversed_itc']) ?></td></tr>
          <tr><td class="text-secondary">Pending review</td><td class="text-end text-warning">₹<?= $fmt($d['pending_review_itc']) ?></td></tr>
        </table>
      </div>
    </div>
    <div class="col-12">
      <div class="card-soft" style="background:var(--shell-bg)">
        <h2 class="h6 mb-1">Calculated Net GST Position</h2>
        <p class="text-secondary small mb-2">Output Tax − Eligible ITC ± Adjustments. This is a calculation from your own records in this system — it is <strong>not</strong> a filed return and not a guaranteed final liability. Confirm with your accountant before filing.</p>
        <div class="d-flex justify-content-between fs-5 fw-bold">
          <span>₹<?= $fmt($d['net_output_tax_total'] ?? $d['output_tax_total']) ?> − ₹<?= $fmt($d['eligible_itc']) ?></span>
          <span>= ₹<?= $fmt($d['calculated_net_gst_position']) ?></span>
        </div>
      </div>
    </div>
  </div>

<?php elseif ($tab === 'output'): $r = $outputRegister; ?>
  <div class="card-soft p-0">
    <div class="table-responsive">
      <table class="table table-sm mb-0">
        <thead><tr><th>Date</th><th>Invoice</th><th>Customer</th><th>GSTIN</th><th>HSN</th><th>Medicine</th>
          <th class="text-end">Taxable</th><th class="text-end">Rate</th><th class="text-end">CGST</th><th class="text-end">SGST</th><th class="text-end">IGST</th><th class="text-end">Line total</th><th class="text-end">Invoice total</th><th>Payment</th></tr></thead>
        <tbody>
        <?php foreach ($r['rows'] as $row): ?>
          <tr>
            <td class="small"><?= Security::e(substr($row['created_at'],0,10)) ?></td>
            <td class="small"><?= Security::e($row['invoice_no']) ?><?= ($row['billing_type'] ?? '') === 'distributor' ? ' <span class="badge bg-secondary-subtle text-secondary-emphasis">Dist</span>' : '' ?></td>
            <td class="small"><?= Security::e($row['customer_name'] ?? '—') ?></td>
            <td class="small"><?= Security::e($row['customer_gst_number'] ?? '—') ?></td>
            <td class="small"><?= Security::e($row['hsn_code'] ?? '—') ?></td>
            <td class="small"><?= Security::e($row['medicine_name']) ?></td>
            <td class="text-end small">₹<?= $fmt($row['taxable_value']) ?></td>
            <td class="text-end small"><?= $fmt($row['gst_pct']) ?>%</td>
            <td class="text-end small">₹<?= $fmt($row['cgst_amt']) ?></td>
            <td class="text-end small">₹<?= $fmt($row['sgst_amt']) ?></td>
            <td class="text-end small">₹<?= $fmt($row['igst_amt']) ?></td>
            <td class="text-end small fw-semibold">₹<?= $fmt($row['line_total']) ?></td>
            <td class="text-end small text-secondary">₹<?= $fmt($row['invoice_total']) ?></td>
            <td class="small"><?= Security::e($row['payment_status']) ?></td>
          </tr>
        <?php endforeach; ?>
        <?php if (empty($r['rows'])): ?><tr><td colspan="14" class="text-center text-secondary py-4">No sales match this period and these filters.</td></tr><?php endif; ?>
        </tbody>
        <?php if (!empty($outputTotals) && $outputTotals['lines'] > 0): $ot = $outputTotals; ?>
        <tfoot><tr class="fw-semibold">
          <td colspan="6" class="small">Total — all <?= number_format($ot['lines']) ?> lines on <?= number_format($ot['invoices']) ?> invoices (not just this page)</td>
          <td class="text-end small">₹<?= $fmt($ot['taxable_value']) ?></td><td></td>
          <td class="text-end small">₹<?= $fmt($ot['cgst_amt']) ?></td><td class="text-end small">₹<?= $fmt($ot['sgst_amt']) ?></td><td class="text-end small">₹<?= $fmt($ot['igst_amt']) ?></td>
          <td class="text-end small">₹<?= $fmt($ot['line_total']) ?></td><td></td><td></td>
        </tr></tfoot>
        <?php endif; ?>
      </table>
    </div>
    <?php if ($r['pages'] > 1): ?>
    <div class="d-flex justify-content-between align-items-center p-3 border-top">
      <span class="text-secondary small">Page <?= $r['page'] ?> of <?= $r['pages'] ?> (<?= number_format($r['total']) ?> lines)</span>
      <div class="d-flex gap-2">
        <?php if ($r['page'] > 1): ?><a class="btn btn-sm btn-outline-secondary" href="/reports/tax?<?= $qs(['page'=>$r['page']-1]) ?>">Previous</a><?php endif; ?>
        <?php if ($r['page'] < $r['pages']): ?><a class="btn btn-sm btn-outline-secondary" href="/reports/tax?<?= $qs(['page'=>$r['page']+1]) ?>">Next</a><?php endif; ?>
      </div>
    </div>
    <?php endif; ?>
  </div>

<?php elseif ($tab === 'credit'): $r = $creditRegister; $ct = $creditTotals; ?>
  <div class="card-soft p-0">
    <div class="table-responsive">
      <table class="table table-sm mb-0">
        <thead><tr><th>Date</th><th>Credit note</th><th>Against invoice</th><th>Customer</th><th>HSN</th><th>Item</th><th class="text-end">Qty</th><th class="text-end">Taxable</th><th class="text-end">GST %</th><th class="text-end">CGST</th><th class="text-end">SGST</th><th class="text-end">IGST</th><th class="text-end">Credit value</th></tr></thead>
        <tbody>
        <?php foreach ($r['rows'] as $row): ?>
          <tr>
            <td class="small text-nowrap"><?= Security::e(substr($row['created_at'], 0, 10)) ?></td>
            <td class="small"><?= Security::e($row['return_no']) ?></td>
            <td class="small"><?= Security::e($row['against_invoice']) ?></td>
            <td class="small"><?= Security::e($row['customer_name'] ?? '') ?><?= !empty($row['customer_gst_number']) ? '<div class="text-secondary">' . Security::e($row['customer_gst_number']) . '</div>' : '' ?></td>
            <td class="small"><?= Security::e($row['hsn_code'] ?? '') ?></td>
            <td class="small"><?= Security::e($row['medicine_name']) ?></td>
            <td class="text-end small"><?= (int)$row['qty_units'] ?></td>
            <td class="text-end small">₹<?= $fmt($row['taxable_value']) ?></td>
            <td class="text-end small"><?= $fmt($row['gst_pct']) ?>%</td>
            <td class="text-end small">₹<?= $fmt($row['cgst_amt']) ?></td>
            <td class="text-end small">₹<?= $fmt($row['sgst_amt']) ?></td>
            <td class="text-end small">₹<?= $fmt($row['igst_amt']) ?></td>
            <td class="text-end small fw-semibold">₹<?= $fmt($row['line_total']) ?></td>
          </tr>
        <?php endforeach; ?>
        <?php if (empty($r['rows'])): ?><tr><td colspan="13" class="text-center text-secondary py-4">No credit notes (returns) in this range.</td></tr><?php endif; ?>
        </tbody>
        <?php if ($r['rows']): ?><tfoot><tr class="fw-semibold"><td colspan="7">Total (<?= (int)$ct['credit_notes'] ?> credit note<?= $ct['credit_notes'] == 1 ? '' : 's' ?>, all pages)</td>
          <td class="text-end">₹<?= $fmt($ct['taxable_value']) ?></td><td></td><td class="text-end">₹<?= $fmt($ct['cgst_amt']) ?></td><td class="text-end">₹<?= $fmt($ct['sgst_amt']) ?></td><td class="text-end">₹<?= $fmt($ct['igst_amt']) ?></td><td class="text-end">₹<?= $fmt($ct['line_total']) ?></td></tr></tfoot><?php endif; ?>
      </table>
    </div>
  </div>
  <?php if ($r['pages'] > 1): ?>
    <nav class="mt-3 d-flex justify-content-between align-items-center"><span class="small text-secondary">Page <?= (int)$r['page'] ?> of <?= (int)$r['pages'] ?></span>
      <div class="btn-group"><?php if ($r['page'] > 1): ?><a class="btn btn-sm btn-outline-secondary" href="/reports/tax?<?= $qs(['page' => $r['page'] - 1]) ?>">Previous</a><?php endif; ?>
      <?php if ($r['page'] < $r['pages']): ?><a class="btn btn-sm btn-outline-secondary" href="/reports/tax?<?= $qs(['page' => $r['page'] + 1]) ?>">Next</a><?php endif; ?></div></nav>
  <?php endif; ?>

<?php elseif ($tab === 'input'): $r = $inputRegister; ?>
  <div class="card-soft p-0">
    <div class="table-responsive">
      <table class="table table-sm mb-0">
        <thead><tr><th>Date</th><th>Supplier</th><th>Inv. No.</th><th>GSTIN</th><th>HSN</th><th>Medicine</th>
          <th class="text-end">Taxable</th><th class="text-end">Rate</th><th class="text-end">CGST</th><th class="text-end">SGST</th><th class="text-end">IGST</th><th>ITC Status</th></tr></thead>
        <tbody>
        <?php foreach ($r['rows'] as $row):
          $itcBadge = ['eligible'=>'badge-active','ineligible'=>'badge-suspended','reversed'=>'badge-suspended','partially_eligible'=>'bg-info text-dark','pending_review'=>'bg-secondary'];
        ?>
          <tr>
            <td class="small"><?= Security::e($row['purchased_on']) ?></td>
            <td class="small"><?= Security::e($row['supplier_name'] ?? '—') ?></td>
            <td class="small"><?= Security::e($row['supplier_invoice_no'] ?? '—') ?></td>
            <td class="small"><?= Security::e($row['supplier_gstin_snapshot'] ?? '—') ?></td>
            <td class="small"><?= Security::e($row['hsn_code'] ?? '—') ?></td>
            <td class="small"><?= Security::e($row['medicine_name']) ?></td>
            <td class="text-end small">₹<?= $fmt($row['taxable_value']) ?></td>
            <td class="text-end small"><?= $fmt($row['gst_pct']) ?>%</td>
            <td class="text-end small">₹<?= $fmt($row['cgst_amt']) ?></td>
            <td class="text-end small">₹<?= $fmt($row['sgst_amt']) ?></td>
            <td class="text-end small">₹<?= $fmt($row['igst_amt']) ?></td>
            <td>
              <form method="post" action="/purchases/itc-status/save" class="d-flex align-items-center gap-1">
                <input type="hidden" name="_csrf" value="<?= Security::e(Security::csrfToken()) ?>">
                <input type="hidden" name="purchase_item_id" value="<?= (int)$row['purchase_item_id'] ?>">
                <input type="hidden" name="back" value="/reports/tax?<?= $qs([]) ?>">
                <select name="itc_status" class="form-select form-select-sm" style="width:auto" onchange="this.form.submit()">
                  <?php foreach (['pending_review'=>'Pending Review','eligible'=>'Eligible','ineligible'=>'Ineligible','partially_eligible'=>'Partially Eligible','reversed'=>'Reversed'] as $val=>$label): ?>
                    <option value="<?= $val ?>" <?= $row['itc_status']===$val?'selected':'' ?>><?= $label ?></option>
                  <?php endforeach; ?>
                </select>
              </form>
            </td>
          </tr>
        <?php endforeach; ?>
        <?php if (empty($r['rows'])): ?><tr><td colspan="12" class="text-center text-secondary py-4">No purchases in this range.</td></tr><?php endif; ?>
        </tbody>
      </table>
    </div>
    <?php if ($r['pages'] > 1): ?>
    <div class="d-flex justify-content-between align-items-center p-3 border-top">
      <span class="text-secondary small">Page <?= $r['page'] ?> of <?= $r['pages'] ?> (<?= number_format($r['total']) ?> lines)</span>
      <div class="d-flex gap-2">
        <?php if ($r['page'] > 1): ?><a class="btn btn-sm btn-outline-secondary" href="/reports/tax?<?= $qs(['page'=>$r['page']-1]) ?>">Previous</a><?php endif; ?>
        <?php if ($r['page'] < $r['pages']): ?><a class="btn btn-sm btn-outline-secondary" href="/reports/tax?<?= $qs(['page'=>$r['page']+1]) ?>">Next</a><?php endif; ?>
      </div>
    </div>
    <?php endif; ?>
  </div>

<?php elseif ($tab === 'hsn'): ?>
  <div class="card-soft p-0">
    <div class="table-responsive">
      <table class="table table-sm mb-0">
        <thead><tr><th>HSN</th><th class="text-end">Qty</th><th class="text-end">Taxable Value</th><th class="text-end">CGST</th><th class="text-end">SGST</th><th class="text-end">IGST</th><th class="text-end">Total Tax</th><th class="text-end">Total Value</th></tr></thead>
        <tbody>
        <?php foreach ($hsnSummary as $row): ?>
          <tr>
            <td class="small"><?= Security::e($row['hsn_code']) ?></td>
            <td class="text-end small"><?= number_format((int)$row['qty']) ?></td>
            <td class="text-end small">₹<?= $fmt($row['taxable_value']) ?></td>
            <td class="text-end small">₹<?= $fmt($row['cgst']) ?></td>
            <td class="text-end small">₹<?= $fmt($row['sgst']) ?></td>
            <td class="text-end small">₹<?= $fmt($row['igst']) ?></td>
            <td class="text-end small">₹<?= $fmt($row['total_tax']) ?></td>
            <td class="text-end small fw-semibold">₹<?= $fmt($row['total_value']) ?></td>
          </tr>
        <?php endforeach; ?>
        <?php if (empty($hsnSummary)): ?><tr><td colspan="8" class="text-center text-secondary py-4">No sales in this range.</td></tr><?php endif; ?>
        </tbody>
      </table>
    </div>
  </div>

<?php elseif ($tab === 'rate'): ?>
  <div class="card-soft p-0">
    <div class="table-responsive">
      <table class="table table-sm mb-0">
        <thead><tr><th>GST Rate</th><th class="text-end">Taxable Value</th><th class="text-end">CGST</th><th class="text-end">SGST</th><th class="text-end">IGST</th><th class="text-end">Total Tax</th></tr></thead>
        <tbody>
        <?php foreach ($rateSummary as $row): ?>
          <tr>
            <td class="small"><?= $fmt($row['gst_pct']) ?>%</td>
            <td class="text-end small">₹<?= $fmt($row['taxable_value']) ?></td>
            <td class="text-end small">₹<?= $fmt($row['cgst']) ?></td>
            <td class="text-end small">₹<?= $fmt($row['sgst']) ?></td>
            <td class="text-end small">₹<?= $fmt($row['igst']) ?></td>
            <td class="text-end small fw-semibold">₹<?= $fmt($row['total_tax']) ?></td>
          </tr>
        <?php endforeach; ?>
        <?php if (empty($rateSummary)): ?><tr><td colspan="6" class="text-center text-secondary py-4">No sales in this range.</td></tr><?php endif; ?>
        </tbody>
      </table>
    </div>
  </div>
<?php endif; ?>
</div>

<?php require __DIR__ . '/../layouts/footer.php'; ?>
