<?php
/**
 * Settings → Printer settings. Configure once; every invoice / credit note then prints in that format
 * automatically. Pharmacy-wide defaults (owner) + an optional override for THIS computer.
 *
 * @var array $settings  PrintSettings::get()
 * @var array $resolved  PrintSettings::resolveAll() — what each billing type actually prints as
 * @var array $caps      billing capabilities
 * @var bool  $isOwner
 * @var string $businessType
 */
use App\Core\Security;
$title = 'Printer settings — JentricPharma';
$jf = JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE;
$fmtName = ['a4' => 'A4 invoice', 'std' => 'A4 invoice', '80' => 'Thermal 80 mm', '58' => 'Thermal 58 mm'];
$dis = $isOwner ? '' : 'disabled';
$manual = $settings['mode'] === 'manual';
require __DIR__ . '/../layouts/header.php';
?>
<script type="application/json" id="printConfig"><?= json_encode([
    'resolved' => $resolved, 'autoPrint' => $settings['auto_print'], 'label' => $settings['printer_label'],
    'configured' => $settings['configured'], 'mode' => $settings['mode'], 'caps' => ['a4' => (bool)$caps['a4'], 'thermal' => (bool)$caps['thermal']],
], $jf) ?></script>

<div class="page-head">
  <h1 class="h4 mb-1">Printer settings</h1>
  <p class="text-secondary mb-0">Choose once — every invoice and credit note then prints this way automatically.</p>
</div>
<?php if (!empty($flash)): ?><div class="alert alert-<?= $flash['type'] === 'error' ? 'danger' : 'success' ?> py-2 small mt-3"><?= Security::e($flash['msg']) ?></div><?php endif; ?>
<?php if (!$settings['configured']): ?>
  <div class="alert alert-info py-2 small mt-3"><i class="bi bi-magic me-1"></i>Nothing saved yet, so the <strong>recommended</strong> setup is in use: retail bills print as a receipt, distributor invoices on A4<?= empty($caps['thermal']) ? ' (your plan has no thermal receipts, so retail bills print as an A4 invoice)' : '' ?>. You can leave it as it is.</div>
<?php endif; ?>

<div class="row g-3 mt-1">
  <div class="col-12 col-xl-7">
    <form method="post" action="/settings/printing/save" class="card-soft" id="psForm">
      <input type="hidden" name="_csrf" value="<?= Security::e($csrf) ?>">
      <h2 class="h6 mb-3">This pharmacy <?= $isOwner ? '' : '<span class="badge bg-secondary-subtle text-secondary-emphasis ms-1">owner only</span>' ?></h2>

      <div class="mb-3">
        <div class="form-check"><input class="form-check-input" type="radio" name="mode" id="modeAuto" value="auto" <?= !$manual ? 'checked' : '' ?> <?= $dis ?>>
          <label class="form-check-label" for="modeAuto"><strong>Automatic</strong> <span class="text-secondary">(recommended)</span> — retail bills print as a thermal receipt, distributor invoices on A4. Your plan decides what is available.</label></div>
        <div class="form-check mt-1"><input class="form-check-input" type="radio" name="mode" id="modeManual" value="manual" <?= $manual ? 'checked' : '' ?> <?= $dis ?>>
          <label class="form-check-label" for="modeManual"><strong>Manual</strong> — I choose the format for each billing type.</label></div>
      </div>

      <div class="row g-3">
        <div class="col-12 col-md-4">
          <label class="form-label small" for="thermal_paper">Thermal paper width</label>
          <select name="thermal_paper" id="thermal_paper" class="form-select form-select-sm" <?= $dis ?>>
            <option value="80" <?= $settings['thermal_paper'] === '80' ? 'selected' : '' ?>>80 mm</option>
            <option value="58" <?= $settings['thermal_paper'] === '58' ? 'selected' : '' ?>>58 mm</option>
          </select>
          <div class="form-text">Used whenever a thermal receipt is printed. Check the roll's width.</div>
        </div>
        <div class="col-12 col-md-4 manual-only">
          <label class="form-label small" for="retail_format">Retail invoice format</label>
          <select name="retail_format" id="retail_format" class="form-select form-select-sm" <?= $dis ?>>
            <option value="thermal" <?= $settings['retail_format'] === 'thermal' ? 'selected' : '' ?> <?= empty($caps['thermal']) ? 'disabled' : '' ?>>Thermal receipt</option>
            <option value="a4" <?= $settings['retail_format'] === 'a4' ? 'selected' : '' ?>>A4 invoice</option>
          </select>
        </div>
        <div class="col-12 col-md-4 manual-only">
          <label class="form-label small" for="distributor_format">Distributor invoice format</label>
          <select name="distributor_format" id="distributor_format" class="form-select form-select-sm" <?= $dis ?>>
            <option value="a4" <?= $settings['distributor_format'] === 'a4' ? 'selected' : '' ?>>A4 invoice</option>
            <option value="thermal" <?= $settings['distributor_format'] === 'thermal' ? 'selected' : '' ?> <?= empty($caps['thermal']) ? 'disabled' : '' ?>>Thermal receipt</option>
          </select>
        </div>
        <div class="col-12 col-md-8">
          <label class="form-label small" for="printer_label">Printer name <span class="text-secondary">(for your reference)</span></label>
          <div class="input-group input-group-sm">
            <input name="printer_label" id="printer_label" class="form-control" maxlength="120" value="<?= Security::e($settings['printer_label']) ?>" placeholder="e.g. Counter thermal printer" <?= $dis ?>>
            <button type="button" class="btn btn-outline-secondary" id="usbBtn" <?= $dis ?>><i class="bi bi-usb-plug me-1"></i>Detect USB printer</button>
          </div>
          <div class="form-text" id="usbMsg">Shown next to “Prints as …” on the billing screen. The printer itself is picked in your browser's print window, or set as the computer's default.</div>
        </div>
        <div class="col-12 col-md-4 d-flex align-items-end">
          <div class="form-check"><input class="form-check-input" type="checkbox" name="auto_print" id="auto_print" value="1" <?= $settings['auto_print'] ? 'checked' : '' ?> <?= $dis ?>>
            <label class="form-check-label small" for="auto_print">Print automatically after saving a sale</label></div>
        </div>
      </div>

      <?php if ($isOwner): ?><div class="mt-3"><button class="btn btn-primary btn-sm"><i class="bi bi-check2 me-1"></i>Save settings</button></div><?php endif; ?>
    </form>

    <div class="card-soft mt-3">
      <h2 class="h6 mb-2"><i class="bi bi-display me-1"></i>This computer only</h2>
      <p class="small text-secondary mb-2">The counter PC may have the receipt printer while the office PC prints A4. Set that here — it only affects this browser and overrides the pharmacy settings above.</p>
      <div class="row g-2 align-items-end">
        <div class="col-6 col-md-4"><label class="form-label small mb-1" for="dvRetail">Retail invoices</label>
          <select id="dvRetail" class="form-select form-select-sm"><option value="">Use pharmacy setting</option>
            <?php if (!empty($caps['thermal'])): ?><option value="80">Thermal 80 mm</option><option value="58">Thermal 58 mm</option><?php endif; ?>
            <option value="a4">A4 invoice</option></select></div>
        <div class="col-6 col-md-4"><label class="form-label small mb-1" for="dvDist">Distributor invoices</label>
          <select id="dvDist" class="form-select form-select-sm"><option value="">Use pharmacy setting</option>
            <option value="a4">A4 invoice</option><?php if (!empty($caps['thermal'])): ?><option value="80">Thermal 80 mm</option><option value="58">Thermal 58 mm</option><?php endif; ?></select></div>
        <div class="col-6 col-md-2"><label class="form-label small mb-1" for="dvAuto">Auto-print</label>
          <select id="dvAuto" class="form-select form-select-sm"><option value="">Pharmacy</option><option value="1">On</option><option value="0">Off</option></select></div>
        <div class="col-6 col-md-2 d-grid"><button type="button" class="btn btn-sm btn-outline-primary" id="dvSave">Save here</button></div>
      </div>
      <div class="small mt-2" id="dvMsg" role="status"></div>
    </div>
  </div>

  <div class="col-12 col-xl-5">
    <div class="card-soft">
      <h2 class="h6 mb-2">Prints as</h2>
      <ul class="list-unstyled small mb-3">
        <li class="mb-1"><i class="bi bi-bag me-1"></i>Retail invoices: <strong id="curRetail"><?= Security::e($fmtName[$resolved['retail']['format']] ?? $resolved['retail']['format']) ?></strong> <span class="text-secondary">(<?= $resolved['retail']['source'] === 'manual' ? 'your choice' : 'automatic' ?>)</span></li>
        <li><i class="bi bi-truck me-1"></i>Distributor invoices: <strong id="curDist"><?= Security::e($fmtName[$resolved['distributor']['format']] ?? $resolved['distributor']['format']) ?></strong> <span class="text-secondary">(<?= $resolved['distributor']['source'] === 'manual' ? 'your choice' : 'automatic' ?>)</span></li>
      </ul>
      <h2 class="h6 mb-2">Test print</h2>
      <p class="small text-secondary">Prints a sample invoice with <em>your</em> pharmacy details, through the real layout — nothing is saved.</p>
      <div class="d-flex flex-wrap gap-2">
        <?php if (!empty($caps['thermal'])): ?>
          <button type="button" class="btn btn-sm btn-outline-secondary" data-test="80"><i class="bi bi-receipt me-1"></i>Test 80 mm</button>
          <button type="button" class="btn btn-sm btn-outline-secondary" data-test="58"><i class="bi bi-receipt me-1"></i>Test 58 mm</button>
        <?php endif; ?>
        <button type="button" class="btn btn-sm btn-outline-secondary" data-test="a4"><i class="bi bi-file-earmark me-1"></i>Test A4</button>
      </div>
      <div class="small text-secondary mt-2" id="testMsg" role="status"></div>
    </div>

    <div class="card-soft mt-3">
      <h2 class="h6 mb-2"><i class="bi bi-info-circle me-1"></i>How printing works</h2>
      <ul class="small text-secondary ps-3 mb-0">
        <li class="mb-1">This app prepares the invoice in the right layout and paper size. A website <strong>cannot</strong> read which printer is connected or its paper size — the browser and Windows own that — so nothing here claims to “detect” one.</li>
        <li class="mb-1"><strong>One click, no print window:</strong> set the receipt printer as the computer's default printer, then open Chrome / Edge with the <code>--kiosk-printing</code> option (add it to the browser shortcut's Target). Invoices then go straight to that printer.</li>
        <li class="mb-1"><strong>USB printer:</strong> “Detect USB printer” asks Chrome / Edge to list USB printers so you can pick yours and save its name. (Network and Bluetooth printers can't be listed by a website.)</li>
        <li>Direct printer control or auto-detecting every printer needs a small local print helper installed on the counter PC (for example QZ Tray) — not part of this app.</li>
      </ul>
    </div>
  </div>
</div>

<script defer src="<?= asset('/js/print-prefs.js') ?>"></script>
<script>
window.addEventListener('DOMContentLoaded', function () {
  var $ = function (id) { return document.getElementById(id); }, P = window.PrintPrefs;
  // manual-only fields follow the mode radios
  function syncMode() { var m = $('modeManual') && $('modeManual').checked; Array.prototype.forEach.call(document.querySelectorAll('.manual-only'), function (n) { n.style.opacity = m ? '1' : '.55'; });   /* dimmed, never disabled: a disabled field isn't submitted and would reset the saved manual choice */ }
  ['modeAuto', 'modeManual'].forEach(function (i) { if ($(i)) $(i).addEventListener('change', syncMode); }); syncMode();

  // this-computer override
  var dev = P.getDevice();
  $('dvRetail').value = dev.retail || ''; $('dvDist').value = dev.distributor || ''; $('dvAuto').value = typeof dev.auto === 'boolean' ? (dev.auto ? '1' : '0') : '';
  $('dvSave').onclick = function () {
    var d = {}; if ($('dvRetail').value) d.retail = $('dvRetail').value; if ($('dvDist').value) d.distributor = $('dvDist').value; if ($('dvAuto').value !== '') d.auto = $('dvAuto').value === '1';
    var ok = P.setDevice(d);
    $('dvMsg').className = 'small mt-2 ' + (ok ? 'text-success' : 'text-danger');
    $('dvMsg').textContent = !ok ? 'This browser blocked saving (private window?).' : (Object.keys(d).length ? 'Saved for this computer. It stays after you log out and restart the browser.' : 'This computer now follows the pharmacy settings.');
    var r = P.resolve('retail'), t = P.resolve('distributor'); $('curRetail').textContent = P.label(r.format); $('curDist').textContent = P.label(t.format);
  };

  // USB printer probe — real WebUSB, Chrome/Edge over HTTPS only; lists USB-class-7 devices the user picks
  $('usbBtn').onclick = function () {
    var msg = $('usbMsg');
    if (!navigator.usb) { msg.className = 'form-text text-danger'; msg.textContent = 'This browser cannot list printers (WebUSB needs Chrome or Edge on a secure https:// page). Type the printer name instead.'; return; }
    navigator.usb.requestDevice({ filters: [{ classCode: 7 }] }).then(function (d) {
      var name = (d.manufacturerName ? d.manufacturerName + ' ' : '') + (d.productName || 'USB printer');
      $('printer_label').value = name; msg.className = 'form-text text-success'; msg.textContent = 'Found: ' + name + ' — press Save settings to keep it.';
    }).catch(function (e) { msg.className = 'form-text text-secondary'; msg.textContent = e && e.name === 'NotFoundError' ? 'No USB printer was chosen (or none is visible to the browser). Network printers can\'t be listed — type the name instead.' : 'Could not read USB devices: ' + (e && e.message || e); });
  };

  // test print: a sample invoice through the real template, in a hidden frame
  Array.prototype.forEach.call(document.querySelectorAll('[data-test]'), function (b) {
    b.onclick = function () {
      var f = b.getAttribute('data-test'), u = '/settings/printing/test?format=' + f + '&type=retail&autoprint=1';
      $('testMsg').textContent = 'Preparing the test page…';
      fetch(u.replace('&autoprint=1', ''), { credentials: 'same-origin' }).then(function (r) {
        if (!r.ok) throw new Error(r.status === 403 ? 'Your plan does not include this format.' : 'The test page could not be prepared (error ' + r.status + ').');
        var fr = document.createElement('iframe'); fr.className = 'print-frame'; fr.src = u; document.body.appendChild(fr); setTimeout(function () { fr.remove(); }, 120000);
        $('testMsg').textContent = 'Sent to the print window. If nothing appeared, check that pop-ups / printing are allowed for this site, then try again — or open a preview: ';
        var a = document.createElement('a'); a.href = u.replace('&autoprint=1', ''); a.target = '_blank'; a.rel = 'noopener'; a.textContent = 'preview'; $('testMsg').appendChild(a);
      }).catch(function (e) { $('testMsg').textContent = e.message || 'The server could not be reached.'; });
    };
  });
});
</script>
<?php require __DIR__ . '/../layouts/footer.php'; ?>
