<?php use App\Core\Security; $title='Receive stock — JentricPharma';
require __DIR__ . '/../layouts/header.php'; ?>

<div class="page-head">
  <a href="/medicines" class="small text-secondary text-decoration-none"><i class="bi bi-arrow-left me-1"></i>Medicines</a>
  <h1 class="h4 mt-1 mb-0">Receive stock</h1>
</div>

<?php if (!empty($msg)): ?><div class="alert alert-success py-2 small mt-3"><?= Security::e($msg) ?></div><?php endif; ?>
<?php if (!empty($error)): ?><div class="alert alert-danger py-2 small mt-3"><?= Security::e($error) ?></div><?php endif; ?>

<div class="card-soft mt-3" style="max-width:560px">
  <label class="form-label small fw-semibold mb-1"><i class="bi bi-upc-scan me-1"></i>Scan barcode <span class="text-secondary fw-normal">(optional — selects the medicine below)</span></label>
  <div class="input-group input-group-sm">
    <input type="text" id="receiveBarcodeInput" autocomplete="off" class="form-control" placeholder="Scan or type barcode, then Enter">
    <button class="btn btn-outline-secondary" type="button" onclick="startCamera()" title="Scan with camera"><i class="bi bi-camera"></i></button>
  </div>
  <div id="cameraBox" class="mt-2 d-none">
    <div id="reader" style="width:100%;max-width:320px"></div>
    <button class="btn btn-sm btn-outline-danger mt-1" type="button" onclick="stopCamera()">Stop camera</button>
  </div>
  <div id="receiveBarcodeMsg" class="small mt-1"></div>
</div>

<form method="post" action="/inventory/receive" class="card-soft mt-3" style="max-width:560px">
  <input type="hidden" name="_csrf" value="<?= Security::e($csrf) ?>">
  <div class="mb-3">
    <label class="form-label small">Medicine</label>
    <select name="medicine_id" id="receiveMedicineSelect" class="form-select" required>
      <option value="">Select…</option>
      <?php foreach ($medicines as $m): ?>
        <option value="<?= (int)$m['id'] ?>">
          <?= Security::e($m['name']) ?> (<?= (int)$m['units_per_pack'] ?> <?= Security::e($m['base_unit']) ?>/<?= Security::e($m['pack_unit']) ?>)
        </option>
      <?php endforeach; ?>
    </select>
  </div>
  <div class="row g-3">
    <div class="col-6">
      <label class="form-label small">Quantity</label>
      <input name="qty" type="number" min="1" class="form-control" required>
    </div>
    <div class="col-6">
      <label class="form-label small">Unit received</label>
      <select name="unit" class="form-select">
        <option value="case">Box / Case</option>
        <option value="pack" selected>Strip / Pack</option>
        <option value="unit">Single unit</option>
      </select>
    </div>
    <div class="col-12 col-md-4">
      <label class="form-label small">Batch no.</label>
      <input name="batch_no" class="form-control">
    </div>
    <div class="col-6 col-md-4">
      <label class="form-label small">Mfg date</label>
      <input name="mfg_date" type="date" class="form-control">
    </div>
    <div class="col-6 col-md-4">
      <label class="form-label small">Expiry date</label>
      <input name="expiry_date" type="date" class="form-control">
    </div>
  </div>
  <div class="mt-4 d-flex gap-2">
    <button class="btn btn-primary" type="submit">Add to stock</button>
    <a href="/medicines" class="btn btn-outline-secondary">Done</a>
  </div>
</form>

<script src="https://unpkg.com/html5-qrcode@2.3.8/html5-qrcode.min.js"></script>
<script>
/* ---- Barcode -> select the medicine instantly --------------------------
 * Scanning a product already in this pharmacy's catalog jumps straight to
 * picking it in the dropdown (and focuses Quantity) instead of the
 * pharmacist hunting for it by name — batch/expiry/quantity still vary per
 * delivery, so those stay manual, but the medicine itself never has to be
 * typed when it's already known from the barcode.
 */
(function(){
  var input = document.getElementById('receiveBarcodeInput');
  var msg = document.getElementById('receiveBarcodeMsg');
  var select = document.getElementById('receiveMedicineSelect');
  if (!input || !msg || !select) return;

  var lastLookup = null, inFlight = false, pendingCode = null;

  function lookup(code){
    code = (code || '').trim();
    if (!code || code === lastLookup) return;
    if (inFlight) { pendingCode = code; return; }
    lastLookup = code;
    inFlight = true;
    fetch('/api/barcode?code=' + encodeURIComponent(code), { headers: { 'X-Requested-With': 'fetch' } })
      .then(function(r){ return r.json(); })
      .then(function(data){
        if (data.found && select.querySelector('option[value="' + data.id + '"]')) {
          select.value = data.id;
          msg.className = 'small mt-1 text-success';
          msg.textContent = 'Selected "' + data.name + '". Enter the quantity, batch and expiry for this delivery.';
          var qty = document.querySelector('[name="qty"]');
          if (qty) { try { qty.focus(); qty.select(); } catch(e){} }
        } else {
          msg.className = 'small mt-1 text-danger';
          msg.textContent = 'No medicine found for barcode: ' + code + '. Add it first, or pick it manually below.';
        }
      })
      .catch(function(){ msg.className = 'small mt-1 text-danger'; msg.textContent = 'Could not look up this barcode — check your connection.'; })
      .finally(function(){
        inFlight = false;
        if (pendingCode) { var c = pendingCode; pendingCode = null; lookup(c); }
      });
  }

  window.lookupReceiveBarcode = lookup;

  input.addEventListener('keydown', function(e){
    if (e.key === 'Enter') { e.preventDefault(); lookup(input.value); input.value = ''; }
  });
})();

let html5Qr = null;
function startCamera(){
  document.getElementById('cameraBox').classList.remove('d-none');
  if (html5Qr) return;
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
    (decoded) => {
      stopCamera();
      window.lookupReceiveBarcode(decoded);
    },
    () => {}
  ).catch(err => {
    alert('Could not start camera: ' + err + '\nYou can still type the barcode or pick the medicine manually.');
    document.getElementById('cameraBox').classList.add('d-none');
  });
}
function stopCamera(){
  const box = document.getElementById('cameraBox');
  if (html5Qr) { html5Qr.stop().then(()=>{ html5Qr.clear(); html5Qr=null; box.classList.add('d-none'); }).catch(()=>{ box.classList.add('d-none'); }); }
  else box.classList.add('d-none');
}
</script>

<?php require __DIR__ . '/../layouts/footer.php'; ?>
