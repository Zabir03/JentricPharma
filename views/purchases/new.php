<?php use App\Core\Security; $title='New purchase — JentricPharma';
require __DIR__ . '/../layouts/header.php';
// build a JSON map of medicine -> name/units for the row template's option lists.
// json_encode() (not string-concatenated HTML) is what keeps this safe — see the
// client-side esc() calls below wherever these values reach innerHTML.
$medMap = [];
foreach ($medicines as $m) {
  $medMap[(int)$m['id']] = ['name'=>$m['name'],'base'=>$m['base_unit'],'pack'=>$m['pack_unit'],'case'=>$m['case_unit'],'ppc'=>(int)$m['packs_per_case'],'hsn'=>$m['hsn_code'] ?? ''];
}
?>

<div class="page-head">
  <a href="/purchases" class="small text-secondary text-decoration-none"><i class="bi bi-arrow-left me-1"></i>Purchases</a>
  <h1 class="h4 mt-1 mb-0">Record purchase</h1>
  <p class="text-secondary mb-0 small">Stock is added automatically when you save.</p>
</div>

<?php if (!empty($flash)): ?>
  <div class="alert alert-danger py-2 small mt-3"><?= Security::e($flash['msg']) ?></div>
<?php endif; ?>

<?php if (empty($medicines)): ?>
  <div class="alert alert-warning py-2 small mt-3">
    Add a medicine first before recording a purchase. <a href="/medicines/form">Add medicine</a>.
  </div>
<?php else: ?>
<form method="post" action="/purchases/save" class="mt-3">
  <input type="hidden" name="_csrf" value="<?= Security::e($csrf) ?>">

  <div class="card-soft">
    <div class="row g-3">
      <div class="col-12 col-md-4">
        <label class="form-label small">Supplier</label>
        <select name="supplier_id" id="supplierSelect" class="form-select form-select-sm" onchange="syncSupplierGstin(this)">
          <option value="">— None —</option>
          <?php foreach ($suppliers as $s): ?>
            <option value="<?= (int)$s['id'] ?>"><?= Security::e($s['name']) ?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <div class="col-6 col-md-4">
        <label class="form-label small">Supplier invoice no.</label>
        <input name="supplier_invoice_no" class="form-control form-control-sm">
      </div>
      <div class="col-6 col-md-4">
        <label class="form-label small">Purchase date</label>
        <input name="purchased_on" type="date" value="<?= date('Y-m-d') ?>" class="form-control form-control-sm">
      </div>
      <div class="col-12 col-md-6">
        <label class="form-label small">Supplier GSTIN <span class="text-secondary">(this invoice — overrides the supplier's saved GSTIN if different)</span></label>
        <input name="supplier_gstin" id="supplierGstinField" class="form-control form-control-sm" maxlength="15" style="text-transform:uppercase" placeholder="e.g. 18ABCDE1234F1Z5">
        <div class="form-text small">Determines CGST+SGST vs IGST on this purchase's input tax.</div>
      </div>
    </div>
  </div>

  <div class="card-soft mt-3 p-0">
    <div class="table-responsive">
      <table class="table table-sm align-middle mb-0" id="lines">
        <thead><tr>
          <th style="min-width:180px">Medicine</th><th style="width:90px">HSN</th><th style="width:80px">Qty</th>
          <th style="width:110px">Unit</th><th style="width:110px">Cost/pack ₹</th>
          <th style="min-width:120px">Batch</th><th style="min-width:140px">Expiry</th>
          <th style="min-width:140px">ITC status</th><th></th>
        </tr></thead>
        <tbody id="lineBody">
          <!-- one starter row -->
        </tbody>
      </table>
    </div>
    <div class="p-2">
      <button type="button" class="btn btn-sm btn-outline-secondary" onclick="addRow()"><i class="bi bi-plus-lg me-1"></i>Add line</button>
    </div>
  </div>

  <div class="card-soft mt-3" style="max-width:360px">
    <div class="mb-2">
      <label class="form-label small">Amount paid now ₹</label>
      <input name="amount_paid" type="number" step="0.01" min="0" value="0" class="form-control form-control-sm">
      <div class="form-text small">Leave 0 for credit; partial / full sets the status automatically.</div>
    </div>
    <button class="btn btn-primary w-100"><i class="bi bi-check2-circle me-1"></i>Save purchase &amp; add stock</button>
  </div>
</form>

<script>
const MEDS = <?= json_encode($medMap) ?>;
// Escapes for the HTML-string context these values are assigned into via
// innerHTML below — medicine name/unit labels are free-text fields any
// inventory-permission staffer can set (medicines/form.php), so they must
// never reach innerHTML unescaped (this is what purchases/new.php was
// missing before — see medicines/form.php's/pos/index.php's identical esc()).
function esc(s){ return String(s).replace(/[&<>"]/g, function(c){ return {'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;'}[c]; }); }
function medOptions() {
  let o = '';
  for (const id in MEDS) { o += `<option value="${id}">${esc(MEDS[id].name)}</option>`; }
  return o;
}

function unitOptions(medId) {
  const m = MEDS[medId];
  if (!m) return '<option value="unit">unit</option>';
  let o = `<option value="unit">${esc(m.base)}</option><option value="pack" selected>${esc(m.pack)}</option>`;
  if (m.ppc > 1) o += `<option value="case">${esc(m.case)}</option>`;
  return o;
}

const ITC_OPTIONS = [
  ['pending_review', 'Pending Review'], ['eligible', 'Eligible'], ['ineligible', 'Ineligible'],
  ['partially_eligible', 'Partially Eligible'], ['reversed', 'Reversed'],
];
function itcOptions() {
  return ITC_OPTIONS.map(([v, l]) => `<option value="${v}">${l}</option>`).join('');
}
function addRow() {
  const tr = document.createElement('tr');
  tr.innerHTML = `
    <td><select name="medicine_id[]" class="form-select form-select-sm med-sel" onchange="syncUnits(this)"><option value="">Select…</option>${medOptions()}</select></td>
    <td class="small text-secondary hsn-cell">—</td>
    <td><input name="qty[]" type="number" min="1" value="1" class="form-control form-control-sm"></td>
    <td><select name="unit[]" class="form-select form-select-sm unit-sel"><option value="pack">pack</option></select></td>
    <td><input name="pack_cost[]" type="number" step="0.01" min="0" value="0" class="form-control form-control-sm"></td>
    <td><input name="batch_no[]" class="form-control form-control-sm"></td>
    <td><input name="expiry_date[]" type="date" class="form-control form-control-sm"></td>
    <td><select name="itc_status[]" class="form-select form-select-sm">${itcOptions()}</select></td>
    <td><button type="button" class="btn btn-sm btn-link text-danger p-0" onclick="this.closest('tr').remove()"><i class="bi bi-x-lg"></i></button></td>`;
  document.getElementById('lineBody').appendChild(tr);
}
function syncUnits(sel) {
  const tr = sel.closest('tr');
  tr.querySelector('.unit-sel').innerHTML = unitOptions(sel.value);
  const m = MEDS[sel.value];
  tr.querySelector('.hsn-cell').textContent = (m && m.hsn) ? m.hsn : '—';
}

const SUPPLIER_GSTINS = <?= json_encode(array_column($suppliers, 'gst_number', 'id')) ?>;
function syncSupplierGstin(sel) {
  const g = SUPPLIER_GSTINS[sel.value];
  const field = document.getElementById('supplierGstinField');
  // Only auto-fill if the field is still empty — never overwrite something
  // the owner already typed for this specific invoice.
  if (g && !field.value.trim()) field.value = g;
}
addRow(); // start with one row
</script>
<?php endif; ?>

<?php require __DIR__ . '/../layouts/footer.php'; ?>
