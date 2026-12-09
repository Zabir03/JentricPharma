<?php use App\Core\Security; $title = 'Barcode Generator — JentricPharma';
require __DIR__ . '/../layouts/header.php'; ?>

<div class="page-head">
  <a href="/medicines" class="small text-secondary text-decoration-none"><i class="bi bi-arrow-left me-1"></i>Medicines</a>
  <h1 class="h4 mt-1 mb-0">Barcode Generator</h1>
  <p class="text-secondary mb-0">Generate a unique code and print a scannable label for any product — loose stock, repackaged items, or anything with no barcode of its own. This tool only generates and prints; it doesn't save anything to a medicine record. To attach a code to a specific medicine, use the Custom barcode field on its <a href="/medicines">Add/Edit page</a> instead.</p>
</div>

<div class="card-soft mt-3" style="max-width:520px">
  <label class="form-label small">Label text <span class="text-secondary">(optional — printed above the code)</span></label>
  <input type="text" id="bgLabelField" class="form-control mb-3" placeholder="e.g. Paracetamol 500mg (loose)">

  <label class="form-label small">Code</label>
  <div class="input-group">
    <input type="text" id="bgCodeField" class="form-control" placeholder="Click Generate, or type your own">
    <button class="btn btn-outline-success" type="button" id="bgGenBtn" title="Generate a unique code">
      <i class="bi bi-magic"></i> Generate
    </button>
  </div>
  <div class="form-text">Generated codes are numeric and start with 200 (reserved for store-internal use), so they scan reliably as CODE128.</div>

  <div id="bgPreview" class="mt-3 text-center d-none"
       style="background:#fff;border:1px solid var(--border,#e3eae8);border-radius:10px;padding:10px">
    <svg id="bgSvg"></svg>
    <div class="mt-1">
      <button type="button" class="btn btn-sm btn-outline-secondary" id="bgPrintBtn"><i class="bi bi-printer"></i> Print label</button>
    </div>
  </div>
</div>

<script src="<?= asset('/js/barcode-tool.js') ?>"></script>
<script>
(function(){
  var labelField = document.getElementById('bgLabelField');
  var codeField = document.getElementById('bgCodeField');
  var genBtn = document.getElementById('bgGenBtn');
  var preview = document.getElementById('bgPreview');
  var svg = document.getElementById('bgSvg');
  var printBtn = document.getElementById('bgPrintBtn');

  function renderPreview(code){
    if (!code) { preview.classList.add('d-none'); return; }
    BarcodeTool.render(svg, code).then(function(ok){
      if (ok) preview.classList.remove('d-none'); else preview.classList.add('d-none');
    });
  }

  genBtn.addEventListener('click', function(){
    codeField.value = BarcodeTool.makeCode();
    renderPreview(codeField.value);
  });

  codeField.addEventListener('input', function(){ renderPreview(codeField.value.trim()); });

  printBtn.addEventListener('click', function(){
    if (!codeField.value.trim()) return;
    BarcodeTool.printLabel(codeField.value.trim(), labelField.value.trim());
  });
})();
</script>

<?php require __DIR__ . '/../layouts/footer.php'; ?>
