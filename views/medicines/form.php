<?php use App\Core\Security; $e=$editing ?? [];
$title=($e ? 'Edit':'Add').' medicine — PharmaCloud';
function v($e,$k,$d=''){ return Security::e((string)($e[$k] ?? $d)); }
require __DIR__ . '/../layouts/header.php'; ?>

<div class="page-head">
  <a href="/medicines" class="small text-secondary text-decoration-none"><i class="bi bi-arrow-left me-1"></i>Medicines</a>
  <h1 class="h4 mt-1 mb-0"><?= $e ? 'Edit medicine' : 'Add medicine' ?></h1>
</div>

<?php if (!$e): ?>
<!-- Medicine database search — optional, quickly fills the form below. Purely additive. -->
<div class="card-soft mt-3 position-relative">
  <label class="form-label small mb-1"><i class="bi bi-search me-1"></i>Search medicine database <span class="text-secondary">(optional — auto-fills the form)</span></label>
  <input type="text" id="mmSearchInput" class="form-control form-control-sm" autocomplete="off" autocapitalize="off" spellcheck="false" data-lpignore="true" name="mm_search_no_autofill"
         placeholder="Start typing a medicine name…">
  <div id="mmSuggest" class="list-group shadow-sm" style="display:none"></div>
  <p class="text-secondary small mt-2 mb-0">Selecting a result fills in the name, generic name, manufacturer, and category below — you still set pricing, units, and stock yourself.</p>
</div>
<?php endif; ?>

<?php if (!empty($error)): ?><div class="alert alert-danger py-2 small mt-3"><?= Security::e($error) ?></div><?php endif; ?>

<form method="post" action="/medicines/save" class="card-soft mt-3">
  <input type="hidden" name="_csrf" value="<?= Security::e($csrf) ?>">
  <input type="hidden" name="id" id="medIdField" value="<?= (int)($e['id'] ?? 0) ?>">

  <div class="row g-3">
    <div class="col-12 col-md-6">
      <label class="form-label small">Medicine name *</label>
      <input name="name" class="form-control" required value="<?= v($e,'name') ?>">
    </div>
    <div class="col-12 col-md-6">
      <label class="form-label small">Generic name</label>
      <input name="generic_name" class="form-control" value="<?= v($e,'generic_name') ?>">
    </div>
    <div class="col-6 col-md-4">
      <label class="form-label small">Brand</label>
      <input name="brand_name" class="form-control" value="<?= v($e,'brand_name') ?>">
    </div>
    <div class="col-6 col-md-4">
      <label class="form-label small">Category</label>
      <input name="category" class="form-control" value="<?= v($e,'category') ?>">
    </div>
    <div class="col-12 col-md-4">
      <label class="form-label small">Manufacturer</label>
      <input name="manufacturer" class="form-control" value="<?= v($e,'manufacturer') ?>">
    </div>
    <div class="col-12 col-md-6">
      <label class="form-label small">Barcode</label>
      <div class="input-group">
        <input name="barcode" id="barcodeField" class="form-control" value="<?= v($e,'barcode') ?>" placeholder="Scan or type, then Enter">
        <button class="btn btn-outline-secondary" type="button" onclick="startCamera()" title="Scan with camera"><i class="bi bi-camera"></i></button>
      </div>
      <div id="cameraBox" class="mt-2 d-none">
        <div id="reader" style="width:100%;max-width:320px"></div>
        <button class="btn btn-sm btn-outline-danger mt-1" type="button" onclick="stopCamera()">Stop camera</button>
      </div>
      <div class="form-text">A USB/Bluetooth scanner will fill this when focused, then look it up automatically.</div>
      <div id="barcodeLookupMsg" class="small mt-1"></div>
    </div>
    <div class="col-12 col-md-6">
      <label class="form-label small">Custom barcode <span class="text-secondary">(your own — optional)</span></label>
      <div class="input-group">
        <input name="custom_barcode" id="customBarcodeField" class="form-control"
               value="<?= v($e,'custom_barcode') ?>" placeholder="Generate your own code">
        <button class="btn btn-outline-success" type="button" id="genBarcodeBtn" title="Generate a unique code">
          <i class="bi bi-magic"></i> Generate
        </button>
      </div>
      <div class="form-text">Use this for medicines with no barcode. Generate one, print the label, and stick it on the product.</div>
      <div id="customBarcodePreview" class="mt-2 text-center<?= v($e,'custom_barcode') ? '' : ' d-none' ?>"
           style="background:#fff;border:1px solid var(--border,#e3eae8);border-radius:10px;padding:10px">
        <svg id="customBarcodeSvg"></svg>
        <div class="mt-1">
          <button type="button" class="btn btn-sm btn-outline-secondary" id="printBarcodeBtn"><i class="bi bi-printer"></i> Print label</button>
        </div>
      </div>
    </div>
  </div>

  <hr class="my-4">
  <p class="fw-semibold mb-1">Units & packing</p>
  <p class="small text-secondary" id="unitsHelp">Stock is tracked in base units. Example: 1 strip = 10 tablets, 1 box = 20 strips.</p>
  <div class="btn-group btn-group-sm mb-3" role="group" aria-label="Quick-pick medicine type">
    <button type="button" class="btn btn-outline-secondary" id="pickTablet">Tablets / Capsules</button>
    <button type="button" class="btn btn-outline-secondary" id="pickLiquid">Liquid / Syrup (bottle)</button>
  </div>
  <div class="row g-3">
    <div class="col-4 col-md-2">
      <label class="form-label small">Base unit</label>
      <input name="base_unit" id="baseUnitField" class="form-control" value="<?= v($e,'base_unit','tablet') ?>">
    </div>
    <div class="col-4 col-md-2">
      <label class="form-label small">Pack unit</label>
      <input name="pack_unit" id="packUnitField" class="form-control" value="<?= v($e,'pack_unit','strip') ?>">
    </div>
    <div class="col-4 col-md-2">
      <label class="form-label small">Case unit</label>
      <input name="case_unit" class="form-control" value="<?= v($e,'case_unit','box') ?>">
    </div>
    <div class="col-6 col-md-3">
      <label class="form-label small">Base units per pack</label>
      <input name="units_per_pack" id="unitsPerPackField" type="number" min="1" class="form-control" value="<?= v($e,'units_per_pack','1') ?>">
    </div>
    <div class="col-6 col-md-3">
      <label class="form-label small">Packs per case</label>
      <input name="packs_per_case" class="form-control" type="number" min="1" value="<?= v($e,'packs_per_case','1') ?>">
    </div>
  </div>

  <hr class="my-4">
  <p class="fw-semibold mb-3">Pricing & stock</p>
  <div class="row g-3">
    <div class="col-6 col-md-3">
      <label class="form-label small">Purchase price / pack</label>
      <input name="purchase_pack_price" type="number" step="0.01" min="0" class="form-control" value="<?= v($e,'purchase_pack_price','0') ?>">
    </div>
    <div class="col-6 col-md-3">
      <label class="form-label small">Sale price / pack</label>
      <input name="sale_pack_price" type="number" step="0.01" min="0" class="form-control" value="<?= v($e,'sale_pack_price','0') ?>">
    </div>
    <div class="col-6 col-md-3">
      <label class="form-label small">MRP / pack <span class="text-secondary">(optional)</span></label>
      <input name="mrp_pack_price" type="number" step="0.01" min="0" class="form-control" value="<?= v($e,'mrp_pack_price','') ?>">
      <div class="form-text">Printed on distributor invoices when set.</div>
    </div>
    <div class="col-6 col-md-3">
      <label class="form-label small">Default discount %</label>
      <input name="discount_pct" type="number" step="0.01" min="0" max="100" class="form-control" value="<?= v($e,'default_discount_pct','0') ?>">
      <div class="form-text">Pre-fills the discount box at POS — staff can still change it per sale.</div>
    </div>
    <div class="col-6 col-md-3">
      <label class="form-label small">GST %</label>
      <input name="gst_pct" type="number" step="0.01" min="0" class="form-control" value="<?= v($e,'gst_pct','0') ?>">
    </div>
    <div class="col-6 col-md-3">
      <label class="form-label small">HSN code <span class="text-secondary">(optional)</span></label>
      <input name="hsn_code" inputmode="numeric" pattern="\d{4}(\d{2}(\d{2})?)?" maxlength="8" class="form-control" value="<?= v($e,'hsn_code') ?>" placeholder="e.g. 3004">
      <div class="form-text">4, 6, or 8 digits. Shown on GST invoices when set.</div>
    </div>
    <div class="col-6 col-md-3">
      <label class="form-label small">Min stock (units)</label>
      <input name="min_stock_units" type="number" min="0" class="form-control" value="<?= v($e,'min_stock_units','0') ?>">
    </div>
    <div class="col-12">
      <label class="form-label small">Description</label>
      <textarea name="description" class="form-control" rows="2"><?= v($e,'description') ?></textarea>
    </div>
  </div>

  <script>
  (function(){
    var base = document.getElementById('baseUnitField');
    var pack = document.getElementById('packUnitField');
    var upp = document.getElementById('unitsPerPackField');
    var help = document.getElementById('unitsHelp');
    var tabletBtn = document.getElementById('pickTablet');
    var liquidBtn = document.getElementById('pickLiquid');
    if (!base || !tabletBtn || !liquidBtn) return;
    tabletBtn.addEventListener('click', function(){
      base.value = 'tablet'; pack.value = 'strip'; upp.value = upp.value > 1 ? upp.value : 10;
      help.textContent = 'Stock is tracked in base units. Example: 1 strip = 10 tablets, 1 box = 20 strips.';
    });
    liquidBtn.addEventListener('click', function(){
      base.value = 'bottle'; pack.value = 'bottle'; upp.value = 1;
      help.textContent = 'Sold as a whole bottle — stock reduces by 1 bottle per sale, no splitting into ml.';
    });
  })();
  </script>

  <div class="mt-4 d-flex gap-2">
    <button class="btn btn-primary" type="submit">Save medicine</button>
    <a href="/medicines" class="btn btn-outline-secondary">Cancel</a>
  </div>
</form>

<script src="<?= asset('/js/barcode-tool.js') ?>"></script>
<script>
let html5Qr = null;
function startCamera(){
  document.getElementById('cameraBox').classList.remove('d-none');
  if (html5Qr) return;
  BarcodeTool.loadHtml5Qrcode().then(function(){
    html5Qr = new Html5Qrcode("reader");
    html5Qr.start({ facingMode: "environment" },
      {
        fps: 15, qrbox: { width: 250, height: 150 },
        formatsToSupport: [
          Html5QrcodeSupportedFormats.EAN_13, Html5QrcodeSupportedFormats.EAN_8,
          Html5QrcodeSupportedFormats.UPC_A, Html5QrcodeSupportedFormats.UPC_E,
          Html5QrcodeSupportedFormats.CODE_128, Html5QrcodeSupportedFormats.CODE_39,
          Html5QrcodeSupportedFormats.QR_CODE,
        ],
        experimentalFeatures: { useBarCodeDetectorIfSupported: true },
      },
      (decoded) => { document.getElementById('barcodeField').value = decoded; stopCamera(); lookupBarcode(decoded); },
      () => {}
    ).catch(err => {
      alert('Could not start camera: ' + err + '\nYou can still type the barcode or use a USB scanner.');
      document.getElementById('cameraBox').classList.add('d-none');
    });
  }).catch(function(err){
    alert('Could not start camera: ' + err + '\nYou can still type the barcode or use a USB scanner.');
    document.getElementById('cameraBox').classList.add('d-none');
  });
}
function stopCamera(){
  const box = document.getElementById('cameraBox');
  if (html5Qr) { html5Qr.stop().then(()=>{ html5Qr.clear(); html5Qr=null; box.classList.add('d-none'); }).catch(()=>{ box.classList.add('d-none'); }); }
  else box.classList.add('d-none');
}

/* ---- Barcode -> instant autofill --------------------------------------
 * Scanning (or typing + Enter) a barcode that already belongs to a
 * medicine in this pharmacy fills in everything already on file — instead
 * of leaving every field blank and risking a duplicate record for the
 * same product — and switches the form to update that existing medicine.
 * A barcode with no match is left as-is: the pharmacist is adding a new
 * product, so nothing changes except the barcode field itself.
 */
(function(){
  var field = document.getElementById('barcodeField');
  var msg = document.getElementById('barcodeLookupMsg');
  var idField = document.getElementById('medIdField');
  if (!field || !msg || !idField) return;

  var lastLookup = null, inFlight = false, pendingCode = null;

  function setVal(sel, value){
    var el = document.querySelector(sel);
    if (el && value !== undefined && value !== null && value !== '') el.value = value;
  }

  function applyRecord(m){
    idField.value = m.id;
    setVal('[name="name"]', m.name);
    setVal('[name="generic_name"]', m.generic_name);
    setVal('[name="brand_name"]', m.brand_name);
    setVal('[name="category"]', m.category);
    setVal('[name="manufacturer"]', m.manufacturer);
    setVal('#customBarcodeField', m.custom_barcode);
    setVal('[name="base_unit"]', m.base_unit);
    setVal('[name="pack_unit"]', m.pack_unit);
    setVal('[name="case_unit"]', m.case_unit);
    setVal('[name="units_per_pack"]', m.units_per_pack);
    setVal('[name="packs_per_case"]', m.packs_per_case);
    setVal('[name="purchase_pack_price"]', m.purchase_pack_price);
    setVal('[name="sale_pack_price"]', m.sale_pack_price);
    setVal('[name="gst_pct"]', m.gst_pct);
    setVal('[name="hsn_code"]', m.hsn_code);
    setVal('[name="discount_pct"]', m.default_discount_pct);
    setVal('[name="min_stock_units"]', m.min_stock_units);
    setVal('[name="description"]', m.description);
    var customPreview = document.getElementById('customBarcodePreview');
    if (m.custom_barcode && customPreview && customPreview.classList.contains('d-none')) {
      document.getElementById('customBarcodeField').dispatchEvent(new Event('input'));
    }
  }

  window.lookupBarcode = function(code){
    code = (code || '').trim();
    if (!code || code === lastLookup) return;
    if (inFlight) { pendingCode = code; return; }
    lastLookup = code;
    inFlight = true;
    fetch('/api/barcode?code=' + encodeURIComponent(code), { headers: { 'X-Requested-With': 'fetch' } })
      .then(function(r){ return r.json(); })
      .then(function(data){
        if (data.found) {
          applyRecord(data);
          msg.className = 'small mt-1 text-success';
          msg.textContent = 'Existing medicine "' + data.name + '" found — editing it instead of creating a duplicate.';
        } else {
          // No match: keep whatever was typed, but make sure we're not still
          // pointed at the id of a DIFFERENT medicine an earlier scan on this
          // same page load happened to match.
          idField.value = <?= (int)($e['id'] ?? 0) ?>;
          msg.className = 'small mt-1 text-secondary';
          msg.textContent = 'No existing medicine with this barcode — fill in the details below to add it.';
        }
      })
      .catch(function(){ msg.className = 'small mt-1 text-danger'; msg.textContent = 'Could not look up this barcode — check your connection.'; })
      .finally(function(){
        inFlight = false;
        if (pendingCode) { var c = pendingCode; pendingCode = null; window.lookupBarcode(c); }
      });
  };

  // USB/Bluetooth scanners "type" into the focused field and send Enter.
  field.addEventListener('keydown', function(e){
    if (e.key === 'Enter') { e.preventDefault(); window.lookupBarcode(field.value); }
  });
  // Fallback for scanners that don't send Enter, or a manually typed code —
  // but only once the value actually changed, so re-focusing/tabbing through
  // an unchanged field (e.g. its own barcode, on the Edit page) never fires
  // a pointless lookup.
  var valueOnFocus = field.value;
  field.addEventListener('focus', function(){ valueOnFocus = field.value; });
  field.addEventListener('blur', function(){
    if (field.value.trim() !== valueOnFocus.trim()) window.lookupBarcode(field.value);
  });
})();

/* ---- Custom barcode: generate, show as scannable image, print ---- */
(function(){
  var field = document.getElementById('customBarcodeField');
  var genBtn = document.getElementById('genBarcodeBtn');
  var preview = document.getElementById('customBarcodePreview');
  var svg = document.getElementById('customBarcodeSvg');
  var printBtn = document.getElementById('printBarcodeBtn');
  if (!field) return;

  function renderPreview(code){
    if (!code){ preview.classList.add('d-none'); return; }
    BarcodeTool.render(svg, code).then(function(ok){
      if (ok) preview.classList.remove('d-none'); else preview.classList.add('d-none');
    });
  }

  genBtn && genBtn.addEventListener('click', function(){
    field.value = BarcodeTool.makeCode();
    renderPreview(field.value);
  });

  field.addEventListener('input', function(){ renderPreview(field.value.trim()); });
  if (field.value.trim()) renderPreview(field.value.trim());

  printBtn && printBtn.addEventListener('click', function(){
    if (!field.value.trim()) return;
    var name = (document.querySelector('[name="name"]')||{}).value || '';
    BarcodeTool.printLabel(field.value.trim(), name);
  });
})();

/* ---- Medicine database search: fills the form, does not touch pricing/stock ---- */
(function(){
  var input = document.getElementById('mmSearchInput');
  var box = document.getElementById('mmSuggest');
  if (!input || !box) return; // not present on the Edit page (by design)

  // Move the dropdown to be a direct child of <body> and position it with
  // 'fixed' coordinates computed from the input's real screen location.
  // This guarantees it always renders ON TOP of every other section of the
  // page (cart, cards, anything) — it can never be clipped by a parent
  // card's boundary or hidden behind later content, regardless of the
  // layout around the search box.
  document.body.appendChild(box);
  box.style.position = 'fixed';
  box.style.zIndex = '999999';
  box.style.maxHeight = '320px';
  box.style.overflowY = 'auto';
  box.style.margin = '0';

  function reposition(){
    var r = input.getBoundingClientRect();
    box.style.left = r.left + 'px';
    box.style.top = (r.bottom + 4) + 'px';
    box.style.width = r.width + 'px';
  }

  var timer = null, items = [];

  function esc(s){ return String(s).replace(/[&<>"]/g, function(c){ return {'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;'}[c]; }); }
  function hide(){ box.style.display='none'; box.innerHTML=''; items=[]; }

  function render(list){
    items = list;
    reposition();
    if (!list.length){
      box.innerHTML = '<div class="list-group-item small text-secondary">No matches.</div>';
      box.style.display = 'block';
      return;
    }
    box.innerHTML = list.map(function(m, i){
      var bits = [m.generic_name, m.manufacturer, m.strength].filter(Boolean).join(' · ');
      return '<button type="button" class="list-group-item list-group-item-action" data-i="'+i+'">'
        + '<span class="fw-semibold d-block">'+esc(m.brand_name)+(m.strength?' '+esc(m.strength):'')+'</span>'
        + (bits ? '<span class="small text-secondary">'+esc(bits)+'</span>' : '')
        + '</button>';
    }).join('');
    box.style.display = 'block';
  }

  function fill(m){
    var nameEl = document.querySelector('[name="name"]');
    var genEl = document.querySelector('[name="generic_name"]');
    var mfrEl = document.querySelector('[name="manufacturer"]');
    var catEl = document.querySelector('[name="category"]');
    if (nameEl) nameEl.value = m.brand_name + (m.strength ? ' ' + m.strength : '');
    if (genEl && m.generic_name) genEl.value = m.generic_name;
    if (mfrEl && m.manufacturer) mfrEl.value = m.manufacturer;
    if (catEl && m.dosage_form) catEl.value = m.dosage_form;
    input.value = m.brand_name + (m.strength ? ' ' + m.strength : '');
    hide();
  }

  function search(q){
    fetch('/api/medicine-master/search?q=' + encodeURIComponent(q))
      .then(function(r){ return r.json(); })
      .then(function(data){ if (input.value.trim() === q) render(data.results || []); })
      .catch(function(){ hide(); });
  }

  input.addEventListener('input', function(){
    var q = input.value.trim();
    if (timer) clearTimeout(timer);
    if (q === '') { hide(); return; }
    timer = setTimeout(function(){ search(q); }, 180); // debounced, same feel as POS search
  });

  // Keep the dropdown correctly aligned with the input if the page scrolls
  // or the window resizes while it's open.
  window.addEventListener('scroll', function(){ if (box.style.display === 'block') reposition(); }, true);
  window.addEventListener('resize', function(){ if (box.style.display === 'block') reposition(); });

  box.addEventListener('click', function(e){
    var btn = e.target.closest('[data-i]');
    if (btn) fill(items[parseInt(btn.getAttribute('data-i'), 10)]);
  });

  document.addEventListener('click', function(e){
    if (!e.target.closest('#mmSearchInput') && !e.target.closest('#mmSuggest')) hide();
  });

  // Deep-link support: arriving from the POS "not in my inventory" helper
  // with ?from_master=ID pre-fills the form automatically on load.
  var params = new URLSearchParams(window.location.search);
  var fromMaster = params.get('from_master');
  if (fromMaster) {
    fetch('/api/medicine-master/search?id=' + encodeURIComponent(fromMaster))

      .then(function(r){ return r.json(); })
      .then(function(data){ if (data.results && data.results[0]) fill(data.results[0]); })
      .catch(function(){});
  }
})();
</script>

<?php require __DIR__ . '/../layouts/footer.php'; ?>
