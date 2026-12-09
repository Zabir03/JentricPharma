/**
 * JentricPharma — billing screen (DOM layer). Logic lives in billing-core.js,
 * money in billing-engine.js, queue/sync in offline-pos.js; this file only
 * wires them to the markup in views/pos/billing.php.
 *
 * The same screen also EDITS an existing invoice (cfg.edit, from /sales/edit): it opens with that invoice's lines,
 * customer and payment loaded, saves through /api/pos/edit (stock reconciled + audited server-side) and never uses
 * the offline queue or the draft store. Retail and distributor invoices alike.
 *
 * Design rules: totals update on every keystroke with no request; the server
 * is only asked to search, and to save the finished bill (which it re-prices);
 * focus always returns to the search box after a line is dealt with; nothing
 * the cashier typed is discarded because a request failed.
 */
(function () {
  'use strict';
  var cfgEl = document.getElementById('posConfig');
  if (!cfgEl || !window.BillingCore) return;

  var cfg = JSON.parse(cfgEl.textContent), caps = cfg.caps;
  var C = window.BillingCore, OP = window.OfflinePOS, P = window.PrintPrefs;
  var edit = cfg.edit || null;
  var $ = function (id) { return document.getElementById(id); };
  var root = $('bill');
  var el = {
    item: $('itemInput'), itemSuggest: $('itemSuggest'), scanMsg: $('scanMsg'), lines: $('lines'), empty: $('emptyState'),
    cust: $('custInput'), custSuggest: $('custSuggest'), custChip: $('custChip'), custChipText: $('custChipText'),
    custForm: $('custForm'), pill: $('billPill'), net: $('netPill'), done: $('billDone'), sumCard: $('sumCard'),
    recv: $('recvInput'), payRes: $('payResult'), payRef: $('payRef'), issues: $('issues'), complete: $('completeBtn'),
    completeLbl: $('completeLbl'), toast: $('toast'), queue: $('queuePanel'), queueList: $('queueList'), queueTitle: $('queueTitle')
  };

  var money = C.money;
  var esc = function (s) { return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]; }); };
  var store = {
    get: function (k) { try { return localStorage.getItem(k); } catch (e) { return null; } },
    set: function (k, v) { try { localStorage.setItem(k, v); } catch (e) {} }
  };

  var bill, totals, issues = { errors: [], warnings: [] };
  var phase = 'draft';            // draft | processing | completed | unconfirmed
  var saved = null;               // result of the last successful save
  var draftTimer = null, toastTimer = null, syncedFlash = 0;

  // ================================================================ helpers
  function newBill() {
    if (edit) {                       // an invoice being edited: its own type/lines/customer/payment, nothing remembered from the last sale
      bill = C.deserialize(edit.bill) || C.newBill({ billingType: edit.bill.billingType });
      saved = null; phase = 'draft';
      return;
    }
    var t = store.get('pos.type');
    var type = (t === 'distributor' && caps.distributor) ? 'distributor' : (t === 'retail' ? 'retail' : cfg.defaultType);
    bill = C.newBill({ billingType: type });
    var m = store.get('pos.method'); if (m) bill.payMethod = m;
    saved = null; phase = 'draft';
  }
  function toast(msg, kind) {
    el.toast.textContent = msg; el.toast.hidden = false; el.toast.className = 'bill-toast' + (kind ? ' is-' + kind : '');
    clearTimeout(toastTimer); toastTimer = setTimeout(function () { el.toast.hidden = true; }, 2600);
  }
  function focusSearch() { try { el.item.focus({ preventScroll: true }); el.item.select(); } catch (e) {} }
  function lineByKey(k) { return bill.lines.filter(function (l) { return l.key === k; })[0]; }
  function fmtExp(d) { return d ? d.slice(5, 7) + '/' + d.slice(2, 4) : '—'; }
  function isDist() { return bill.billingType === 'distributor'; }
  function locked() { return phase !== 'draft'; }

  // ================================================================ rendering
  function batchOptions(l) {
    var sel = C.sellableBatches(l.med), o = ['<option value="">Auto · nearest expiry</option>'];
    var chosenOk = l.batchId == null;
    sel.forEach(function (b) {
      var soon = C.expiryInfo(b.expiry).status === 'soon';
      if (b.id === l.batchId) chosenOk = true;
      o.push('<option value="' + b.id + '"' + (b.id === l.batchId ? ' selected' : '') + '>' + esc(b.batch_no || '#' + b.id) +
        ' · exp ' + fmtExp(b.expiry) + ' · ' + b.qty + ' avail' + (soon ? ' ⚠' : '') + '</option>');
    });
    if (!chosenOk) o.push('<option value="' + l.batchId + '" selected>Batch unavailable</option>');
    return o.join('');
  }
  function rateCell(l) {
    var opts = C.unitOptions(l.med), lab = (opts.filter(function (x) { return x.key === l.unit; })[0] || opts[0]).label;
    var perUnit = C.packPrice(l) / Math.max(1, l.med.units_per_pack) * C.unitFactor(l.med, l.unit);
    if (isDist() && caps.distributor_advanced) {
      return '<input data-f="rate" type="number" min="0" step="0.01" inputmode="decimal" class="bill-num bill-num-w" value="' +
        (l.rate != null ? l.rate : l.med.pack_price) + '" aria-label="Rate per pack"><div class="unit-note">/ ' + esc(l.med.pack_unit || 'pack') + '</div>';
    }
    return '<span class="tnum">' + money(perUnit) + '</span><div class="unit-note">/ ' + esc(lab) + '</div>';
  }
  function rowHtml(l, i) {
    var opts = C.unitOptions(l.med).map(function (u) { return '<option value="' + u.key + '"' + (u.key === l.unit ? ' selected' : '') + '>' + esc(u.label) + '</option>'; }).join('');
    var sub = [l.med.generic_name, l.med.manufacturer, l.med.hsn_code ? 'HSN ' + l.med.hsn_code : ''].filter(Boolean).join(' · ');
    return '<tr class="bill-row" data-key="' + l.key + '">' +
      '<td class="c-n">' + (i + 1) + '</td>' +
      '<td class="c-med"><div class="nm">' + esc(l.med.name) + '</div>' + (sub ? '<div class="sub">' + esc(sub) + '</div>' : '') + '<div class="row-msg" data-msg></div></td>' +
      '<td class="c-batch"><select data-f="batch" class="form-select form-select-sm" aria-label="Batch">' + batchOptions(l) + '</select></td>' +
      '<td class="c-qty"><div class="qty-wrap"><input data-f="qty" type="number" min="1" step="1" inputmode="numeric" class="bill-num" value="' + l.qty + '" aria-label="Quantity">' +
        '<select data-f="unit" class="form-select form-select-sm" aria-label="Unit">' + opts + '</select></div></td>' +
      '<td class="c-free col-adv"><input data-f="free" type="number" min="0" step="1" inputmode="numeric" class="bill-num" value="' + (l.free || 0) + '" aria-label="Free quantity"></td>' +
      '<td class="c-rate">' + rateCell(l) + '</td>' +
      '<td class="c-mrp col-dist tnum">' + (l.med.mrp_pack != null ? money(l.med.mrp_pack) : '—') + '</td>' +
      '<td class="c-disc"><input data-f="discount" type="number" min="0" max="100" step="0.5" inputmode="decimal" class="bill-num" value="' + (+l.discount || 0) + '" aria-label="Discount percent"></td>' +
      '<td class="c-tax tnum">' + (+l.med.gst_pct) + '%</td>' +
      '<td class="c-amt tnum" data-amt>' + money(0) + '</td>' +
      '<td class="c-x"><button type="button" class="bill-x" data-act="remove" aria-label="Remove ' + esc(l.med.name) + '"><i class="bi bi-x-lg"></i></button></td></tr>';
  }
  function renderLines() {
    el.lines.innerHTML = bill.lines.map(rowHtml).join('');
    el.empty.hidden = bill.lines.length > 0;
    root.classList.toggle('has-lines', bill.lines.length > 0);
  }
  function paintRows() {
    Array.prototype.forEach.call(el.lines.children, function (tr) {
      var k = tr.getAttribute('data-key'), lt = totals.byKey[k];
      if (lt) tr.querySelector('[data-amt]').textContent = money(lt.line_total);
      var msgs = [], bad = {};
      issues.errors.forEach(function (e) { if (e.key === k) { msgs.push('<span class="m-err">' + esc(e.msg) + '</span>'); bad[e.field] = 1; } });
      issues.warnings.forEach(function (w) { if (w.key === k) msgs.push('<span class="m-warn">' + esc(w.msg) + '</span>'); });
      tr.querySelector('[data-msg]').innerHTML = msgs.join('');
      Array.prototype.forEach.call(tr.querySelectorAll('[data-f]'), function (inp) {
        inp.classList.toggle('is-invalid', !!bad[inp.getAttribute('data-f')] || (inp.getAttribute('data-f') === 'batch' && bad.batch));
      });
    });
  }
  function paintSummary() {
    $('sSub').textContent = money(totals.subtotal);
    $('sDisc').textContent = '−' + money(totals.discount_total);
    $('sTaxable').textContent = money(totals.taxable_total);
    var inter = totals.tax_type === 'interstate';
    Array.prototype.forEach.call(root.querySelectorAll('.tax-intra'), function (n) { n.hidden = inter; });
    Array.prototype.forEach.call(root.querySelectorAll('.tax-inter'), function (n) { n.hidden = !inter; });
    $('sCgst').textContent = money(totals.cgst_total); $('sSgst').textContent = money(totals.sgst_total); $('sIgst').textContent = money(totals.igst_total);
    $('sOd').textContent = totals.overall_discount_amt > 0 ? '−' + money(totals.overall_discount_amt) : '';
    $('rowRound').hidden = !isDist() || totals.round_off === 0;
    $('sRound').textContent = (totals.round_off < 0 ? '−' : '+') + money(Math.abs(totals.round_off));
    $('sGrand').textContent = money(totals.grand_total);
  }
  function paintPay() {
    var pay = C.payment(bill, totals.grand_total, caps);
    if (bill.received == null && document.activeElement !== el.recv) el.recv.value = totals.grand_total.toFixed(2);
    var t;
    if (!bill.lines.length) t = '';
    else if (pay.status === 'paid') t = pay.change > 0 ? '<span class="pay-ok">Return change ' + money(pay.change) + '</span>' : '<span class="pay-ok">Paid in full</span>';
    else if (pay.creditOk) t = '<span class="pay-warn">Balance due ' + money(pay.balance) + ' (on credit)</span>';
    else t = '<span class="pay-bad">Short by ' + money(pay.balance) + '</span>';
    el.payRes.innerHTML = t;
    el.payRef.hidden = bill.payMethod === 'cash';
  }
  function paintIssues() {
    var show = issues.errors.filter(function (e) { return !e.key; });
    el.issues.innerHTML = show.slice(0, 3).map(function (e) { return '<div class="m-err">' + esc(e.msg) + '</div>'; }).join('') +
      issues.warnings.filter(function (w) { return !w.key; }).slice(0, 2).map(function (w) { return '<div class="m-warn">' + esc(w.msg) + '</div>'; }).join('');
    if (!bill.lines.length) el.issues.innerHTML = '';
  }
  function paintMode() {
    root.setAttribute('data-type', bill.billingType);
    root.setAttribute('data-phase', phase);
    Array.prototype.forEach.call(root.querySelectorAll('#typeSeg button'), function (b) { b.setAttribute('aria-pressed', b.getAttribute('data-type') === bill.billingType ? 'true' : 'false'); });
    Array.prototype.forEach.call(root.querySelectorAll('#payMethods button'), function (b) { b.setAttribute('aria-pressed', b.getAttribute('data-m') === bill.payMethod ? 'true' : 'false'); });
    var pill = { draft: [edit ? 'Editing' : 'Draft', 'pill-draft'], processing: ['Saving…', 'pill-busy'], completed: [edit ? 'Updated' : 'Completed', 'pill-ok'], unconfirmed: ['Not confirmed', 'pill-bad'] }[phase];
    if (phase === 'draft' && bill.lines.length && !issues.errors.length) pill = ['Ready', 'pill-ready'];
    el.pill.textContent = pill[0]; el.pill.className = 'pill ' + pill[1];
    el.complete.disabled = phase === 'processing' || !cfg.canSell;
    el.completeLbl.innerHTML = phase === 'processing' ? '<span class="spinner-border spinner-border-sm me-1"></span>Saving…' :
      phase === 'unconfirmed' ? '<i class="bi bi-arrow-repeat me-1"></i>Retry (safe — will not apply twice)' :
      edit ? '<i class="bi bi-check2-circle me-1"></i>Save changes' : '<i class="bi bi-check2-circle me-1"></i>Complete sale';
    el.sumCard.inert = el.done.hidden === false; root.querySelector('.bill-left').inert = phase !== 'draft' && phase !== 'unconfirmed' ? true : false;
    el.cust.disabled = phase !== 'draft';
  }
  function paintCustomer() {
    var c = bill.customer;
    el.custChip.hidden = !c; el.cust.hidden = !!c;
    if (c) el.custChipText.textContent = (c.name || c.phone || 'Customer') + (c.phone && c.name ? ' · ' + c.phone : '') + (c.gst ? ' · ' + c.gst : '');
  }
  function syncFormFields() {
    $('odPct').value = +bill.overallPct || ''; $('otherCh').value = +bill.otherCharges || '';
    $('dueDate').value = bill.dueDate || ''; $('terms').value = bill.terms || '';
    $('shipName').value = bill.shipTo.name || ''; $('shipAddr').value = bill.shipTo.address || '';
    $('shipState').value = bill.shipTo.state || ''; $('shipPin').value = bill.shipTo.pin || '';
    $('custReg').value = bill.buyerReg || '';
    el.payRef.value = bill.payRef || '';
    if (bill.received != null) el.recv.value = bill.received;
  }
  function recalc() {
    totals = C.compute(bill, { sellerState: cfg.sellerState });
    issues = C.validate(bill, caps);
    paintSummary(); paintRows(); paintPay(); paintIssues(); paintMode(); scheduleDraft();
  }
  function fullRender() { renderLines(); paintCustomer(); syncFormFields(); recalc(); }

  // ================================================================ draft autosave
  function scheduleDraft() {
    if (!OP || phase !== 'draft' || edit) return;
    clearTimeout(draftTimer);
    draftTimer = setTimeout(function () {
      // Re-check: the bill may have been completed since this was scheduled (a fast server answers within the 400 ms).
      // Saving it then would re-store a FINISHED bill — same transaction id — as a draft; the next bill would restore it
      // and its checkout would be answered with the previous invoice (idempotency), so the new sale would be lost.
      if (phase !== 'draft' || edit) return;
      if (bill.lines.length || bill.customer) OP.saveBillDraft(C.serialize(bill)).catch(function () {});
      else OP.clearBillDraft();
    }, 400);
  }

  // ================================================================ adding items
  function outOfStock(m) { return C.sellableTotal(m) <= 0; }
  function addMedicine(m, o) {
    o = o || {};
    if (locked()) return;
    if (outOfStock(m)) { msg('warn', m.name + ' is out of stock.'); return; }
    var r = C.addLine(bill, m, { unit: o.unit, qty: o.qty });
    renderLines(); recalc();
    var tr = el.lines.querySelector('[data-key="' + r.line.key + '"]');
    if (tr) { tr.classList.add('just-added'); setTimeout(function () { tr.classList.remove('just-added'); }, 900); }
    msg('ok', (r.merged ? 'Quantity increased: ' : 'Added: ') + m.name);
    if (o.focusQty && tr) { var q = tr.querySelector('[data-f="qty"]'); q.focus(); q.select(); } else focusSearch();
  }
  function msg(kind, text) { el.scanMsg.textContent = text; el.scanMsg.className = 'bill-msg is-' + kind; }

  // ---------------------------------------------------------------- medicine search
  var sItems = [], sActive = 0, sTimer = null, sCtl = null, sPending = null, sCache = {};
  function searchNow(q) {
    if (sCache[q]) return Promise.resolve(sCache[q]);
    // A longer text that CONTAINS a shorter one which already found nothing can't match either — no request needed.
    for (var k in sCache) { if (k && sCache[k].length === 0 && q.length > k.length && q.toLowerCase().indexOf(k.toLowerCase()) !== -1) return Promise.resolve([]); }
    if (sCtl) sCtl.abort();
    sCtl = window.AbortController ? new AbortController() : null;
    var p = fetch('/api/pos/search?q=' + encodeURIComponent(q), { headers: { 'X-Requested-With': 'fetch' }, signal: sCtl && sCtl.signal })
      .then(function (r) {
        if (!r.ok || (r.headers.get('content-type') || '').indexOf('application/json') === -1) throw new Error('auth');
        return r.json();
      })
      .then(function (d) {
        var res = d.results || [];
        sCache[q] = res; if (Object.keys(sCache).length > 60) sCache = {};
        if (OP && caps.offline) OP.cacheMedicines(res);
        return res;
      })
      .catch(function (e) {
        if (e && e.name === 'AbortError') throw e;
        // No server (offline / dropped): fall back to the medicines cached on this device.
        return OP ? OP.searchCachedMedicines(q).then(function (r) { r.forEach(function (m) { m._cached = true; }); return r; }) : [];
      });
    return p;
  }
  function renderSuggest(list, q) {
    sItems = list; sActive = 0;
    if (!list.length) {
      el.itemSuggest.innerHTML = '<div class="opt-none">No medicine matches “' + esc(q) + '”. Check the spelling, or add it in Medicines.</div>';
    } else {
      el.itemSuggest.innerHTML = list.map(function (m, i) {
        var oos = outOfStock(m), b = C.sellableBatches(m)[0], ei = b ? C.expiryInfo(b.expiry) : null;
        var sub = [m.generic_name, m.manufacturer].filter(Boolean).join(' · ');
        return '<div class="opt' + (oos ? ' opt-off' : '') + (i === 0 ? ' is-active' : '') + '" role="option" id="opt' + i + '" data-i="' + i + '">' +
          '<div class="opt-main"><span class="opt-name">' + esc(m.name) + '</span>' + (sub ? '<span class="opt-sub">' + esc(sub) + '</span>' : '') + '</div>' +
          '<div class="opt-meta">' + (oos ? '<span class="tag tag-bad">Out of stock</span>' : '<span class="tag">Stock ' + C.sellableTotal(m) + '</span>') +
          (b ? '<span>Batch ' + esc(b.batch_no || '#' + b.id) + ' · ' + fmtExp(b.expiry) + (ei && ei.status === 'soon' ? ' <span class="tag tag-warn">soon</span>' : '') + '</span>' : '') +
          (m.mrp_pack != null ? '<span>MRP ' + money(m.mrp_pack) + '</span>' : '') +
          '<span class="fw-semibold">' + money(m.pack_price) + '/' + esc(m.pack_unit || 'pack') + '</span><span>GST ' + (+m.gst_pct) + '%</span>' +
          (m._cached ? '<span class="tag">cached</span>' : '') + '</div></div>';
      }).join('');
    }
    el.itemSuggest.hidden = false; el.item.setAttribute('aria-expanded', 'true');
    el.item.setAttribute('aria-activedescendant', list.length ? 'opt0' : '');
  }
  function closeSuggest() { el.itemSuggest.hidden = true; el.item.setAttribute('aria-expanded', 'false'); sItems = []; }
  function moveActive(d) {
    if (!sItems.length) return;
    var n = el.itemSuggest.children.length;
    sActive = (sActive + d + n) % n;
    Array.prototype.forEach.call(el.itemSuggest.children, function (c, i) { c.classList.toggle('is-active', i === sActive); });
    var a = el.itemSuggest.children[sActive]; a.scrollIntoView({ block: 'nearest' }); el.item.setAttribute('aria-activedescendant', a.id);
  }
  function onSearchInput() {
    var q = el.item.value.trim();
    clearTimeout(sTimer);
    if (!q) { closeSuggest(); sPending = null; return; }
    sTimer = setTimeout(function () {
      sPending = searchNow(q);
      sPending.then(function (res) { if (el.item.value.trim() === q) renderSuggest(res, q); }).catch(function () {});
    }, 110);
  }
  // A scanner types the whole code and Enter within a few ms: treat "looks like a code and matches a barcode exactly" as a scan.
  var scanQueue = [], scanBusy = false;
  function handleEnter() {
    var q = el.item.value.trim();
    if (!q) return;
    var looksCode = /^[0-9A-Za-z\-]{6,}$/.test(q);
    if (sItems.length && !looksCode) { var m = sItems[sActive]; if (m) { closeSuggest(); el.item.value = ''; addMedicine(m, { focusQty: true }); } return; }
    el.item.value = ''; closeSuggest(); scanQueue.push(q); runScans();
  }
  function runScans() {
    if (scanBusy || !scanQueue.length) return;
    scanBusy = true;
    var code = scanQueue.shift();
    searchNow(code).then(function (res) {
      var m = res.filter(function (x) { return x.barcode === code || x.custom_barcode === code; })[0];
      if (m) addMedicine(m, {});
      else if (res.length === 1 && !/^\d{6,}$/.test(code)) { sItems = res; addMedicine(res[0], { focusQty: true }); }
      else if (res.length > 1 || (res.length === 1)) { el.item.value = code; renderSuggest(res, code); el.item.focus(); msg('warn', 'Several matches — pick one.'); }
      else msg('warn', 'Barcode not found. Please select or add the product.');
    }).catch(function () {}).then(function () { scanBusy = false; runScans(); });
  }

  // ---------------------------------------------------------------- camera
  var qr = null;
  function startCamera() {
    $('cameraBox').hidden = false;
    if (qr || !window.BarcodeTool) return;
    BarcodeTool.loadHtml5Qrcode().then(function () {
      qr = new Html5Qrcode('reader');
      return qr.start({ facingMode: 'environment' }, {
        fps: 15, qrbox: { width: 250, height: 150 },
        formatsToSupport: [Html5QrcodeSupportedFormats.EAN_13, Html5QrcodeSupportedFormats.EAN_8, Html5QrcodeSupportedFormats.UPC_A, Html5QrcodeSupportedFormats.UPC_E,
          Html5QrcodeSupportedFormats.CODE_128, Html5QrcodeSupportedFormats.CODE_39, Html5QrcodeSupportedFormats.QR_CODE],
        experimentalFeatures: { useBarCodeDetectorIfSupported: true }
      }, function (decoded) { stopCamera(); scanQueue.push(decoded); runScans(); }, function () {});
    }).catch(function () { msg('warn', 'The camera could not be started. A USB scanner or typing the code still works.'); $('cameraBox').hidden = true; qr = null; });
  }
  function stopCamera() {
    if (qr) qr.stop().then(function () { qr.clear(); qr = null; $('cameraBox').hidden = true; }).catch(function () { $('cameraBox').hidden = true; });
    else $('cameraBox').hidden = true;
  }

  // ================================================================ customer
  var cTimer = null, cItems = [], cActive = 0;
  function setCustomer(c) { bill.customer = c; paintCustomer(); recalc(); if (c) focusSearch(); }
  function renderCust(list, q) {
    cItems = list; cActive = 0;
    el.custSuggest.innerHTML = (list.length ? list.map(function (c, i) {
      return '<div class="opt' + (i === 0 ? ' is-active' : '') + '" role="option" data-i="' + i + '"><div class="opt-main"><span class="opt-name">' + esc(c.name) + '</span><span class="opt-sub">' +
        esc([c.phone, c.gst_number].filter(Boolean).join(' · ')) + '</span></div></div>';
    }).join('') : '<div class="opt-none">No saved customer matches “' + esc(q) + '”. Press Enter to use it as a walk-in name/phone, or “+ Customer” to save one.</div>');
    el.custSuggest.hidden = false;
  }
  function pickCust(c) {
    bill.buyerReg = c.registration_number || ''; $('custReg').value = bill.buyerReg;   // the saved profile's number, editable for this invoice
    el.custSuggest.hidden = true; el.cust.value = '';
    setCustomer({ id: +c.id, name: c.name, phone: c.phone || '', address: c.address || '', gst: c.gst_number || '', state: c.state_code || '', pin: c.pin_code || '' });
  }
  el.cust.addEventListener('input', function () {
    var q = el.cust.value.trim(); clearTimeout(cTimer);
    if (!q) { el.custSuggest.hidden = true; return; }
    cTimer = setTimeout(function () {
      fetch('/api/customers/search?q=' + encodeURIComponent(q), { headers: { 'X-Requested-With': 'fetch' } })
        .then(function (r) { if (!r.ok) throw 0; return r.json(); })
        .then(function (d) { if (el.cust.value.trim() === q) renderCust(d.results || [], q); })
        .catch(function () { cItems = []; el.custSuggest.innerHTML = '<div class="opt-none">Offline — press Enter to use “' + esc(q) + '” as a walk-in name/phone.</div>'; el.custSuggest.hidden = false; });
    }, 140);
  });
  el.cust.addEventListener('keydown', function (e) {
    if (e.key === 'ArrowDown' || e.key === 'ArrowUp') {
      if (!cItems.length) return; e.preventDefault();
      cActive = (cActive + (e.key === 'ArrowDown' ? 1 : -1) + cItems.length) % cItems.length;
      Array.prototype.forEach.call(el.custSuggest.children, function (c, i) { c.classList.toggle('is-active', i === cActive); });
    } else if (e.key === 'Enter') {
      e.preventDefault(); var q = el.cust.value.trim();
      if (cItems.length) pickCust(cItems[cActive]);
      else if (q) { var digits = /^[\d+\s-]{6,}$/.test(q); el.custSuggest.hidden = true; el.cust.value = ''; setCustomer(digits ? { name: '', phone: q } : { name: q, phone: '' }); }
    } else if (e.key === 'Escape') { el.custSuggest.hidden = true; focusSearch(); }
  });
  el.custSuggest.addEventListener('mousedown', function (e) { var o = e.target.closest('[data-i]'); if (o && cItems[+o.getAttribute('data-i')]) { e.preventDefault(); pickCust(cItems[+o.getAttribute('data-i')]); } });
  $('custClear').addEventListener('click', function () { setCustomer(null); el.cust.hidden = false; el.cust.focus(); });
  $('custAddBtn').addEventListener('click', function () { el.custForm.hidden = false; $('qcName').value = el.cust.value.trim(); el.cust.value = ''; el.custSuggest.hidden = true; $('qcName').focus(); });
  $('qcCancel').addEventListener('click', function () { el.custForm.hidden = true; $('qcMsg').textContent = ''; focusSearch(); });
  el.custForm.addEventListener('keydown', function (e) { if (e.key === 'Escape') { $('qcCancel').click(); } });
  el.custForm.addEventListener('submit', function (e) {
    e.preventDefault();
    var body = { name: $('qcName').value.trim(), phone: $('qcPhone').value.trim(), gst_number: $('qcGst').value.trim().toUpperCase(),
      state_code: $('qcState').value, pin_code: $('qcPin').value.trim(), address: $('qcAddr').value.trim(), customer_type: isDist() ? 'business' : 'retail',
      registration_number: isDist() ? $('qcReg').value.trim() : '' };
    if (!body.name && !body.phone) { $('qcMsg').textContent = 'Enter a name or a phone number.'; return; }
    if (!body.name) body.name = body.phone;
    function done(c) { el.custForm.hidden = true; $('qcMsg').textContent = ''; el.custForm.reset(); if (isDist()) { bill.buyerReg = body.registration_number || (c && c.registration_number) || bill.buyerReg; $('custReg').value = bill.buyerReg; } setCustomer(c); }
    api('/api/customers/quick', body).then(function (r) {
      if (r.ok) { var c = r.customer; done({ id: c.id, name: c.name, phone: c.phone || '', address: c.address || '', gst: c.gst_number || '', state: c.state_code || '', pin: c.pin_code || '' }); if (r.existing) toast('That phone number already had a customer — selected them.'); }
      else $('qcMsg').textContent = r.message || 'Could not save the customer.';
    }).catch(function () {
      // Offline: keep the details on this bill; the server links/creates the customer by phone when the bill syncs.
      done({ name: body.name, phone: body.phone, address: body.address, gst: body.gst_number, state: body.state_code, pin: body.pin_code });
      toast('Offline — the customer will be saved when this bill syncs.');
    });
  });

  // ================================================================ network
  function csrfFresh() { return fetch('/api/csrf-token', { headers: { 'X-Requested-With': 'fetch' } }).then(function (r) { return r.json(); }).then(function (d) { cfg.csrf = d.csrf; return d.csrf; }); }
  /** JSON POST with the CSRF header; refreshes an expired token once. Rejects only when the server can't be reached. */
  function api(url, body, timeoutMs) {
    function once() {
      var ctl = window.AbortController ? new AbortController() : null, t = ctl && setTimeout(function () { ctl.abort(); }, timeoutMs || 20000);
      return fetch(url, { method: 'POST', headers: { 'Content-Type': 'application/json', 'X-Requested-With': 'fetch', 'X-CSRF-Token': cfg.csrf }, body: JSON.stringify(body), signal: ctl && ctl.signal })
        .then(function (r) {
          clearTimeout(t);
          if ((r.headers.get('content-type') || '').indexOf('application/json') === -1) return { ok: false, kind: 'auth', message: 'Your session has expired — please log in again. Your bill is kept on this screen.' };
          return r.json().then(function (j) { j._status = r.status; return j; });
        });
    }
    return once().then(function (j) { return j._status === 419 ? csrfFresh().then(once) : j; });
  }

  // ================================================================ completing a bill
  function showIssues() {
    var first = issues.errors[0];
    if (first && first.key) {
      var tr = el.lines.querySelector('[data-key="' + first.key + '"]'), f = tr && tr.querySelector('[data-f="' + (first.field || 'qty') + '"]');
      if (f) { f.focus(); f.scrollIntoView({ block: 'center' }); }
    } else if (first && first.field === 'customer') { el.cust.hidden = false; el.cust.focus(); }
    else if (first && first.field === 'lines') focusSearch();
    toast(first ? first.msg : 'Please check the bill.', 'bad');
  }
  function complete() {
    if (phase === 'processing' || phase === 'completed' || !cfg.canSell) return;
    recalc();
    if (issues.errors.length) { showIssues(); return; }
    var pay = C.payment(bill, totals.grand_total, caps);
    if (pay.short) { toast('Amount received (' + money(pay.received) + ') is less than the total (' + money(totals.grand_total) + ').', 'bad'); el.recv.focus(); el.recv.select(); return; }
    var payload = C.buildPayload(bill, totals, caps, { edit: !!edit }), snapshot = C.serialize(bill);
    var summary = { items: bill.lines.length, total: totals.grand_total, customer: (bill.customer && (bill.customer.name || bill.customer.phone)) || 'Walk-in', type: bill.billingType };
    if (edit) { saveEdit(payload, summary); return; }
    phase = 'processing'; paintMode();

    var goOffline = function (why) {
      if (OP && caps.offline) {
        OP.enqueue(payload, snapshot, summary).then(function () {
          if (OP.clearBillDraft) OP.clearBillDraft();
          toast(why + ' Sale saved on this device — it will sync automatically.', 'warn');
          startNew(); OP.syncNow();
        });
      } else {
        phase = 'unconfirmed'; paintMode();
        toast('Could not reach the server, so this bill is NOT confirmed. Press Retry when the connection is back — it will not create a duplicate.', 'bad');
      }
    };
    if (!navigator.onLine) { goOffline('You are offline.'); return; }

    api('/api/pos/checkout', payload).then(function (r) {
      if (r.ok) { onSaved(r, summary); return; }
      if (r.kind === 'server') { goOffline('The server is busy.'); return; }
      // Refused: nothing was created on the server. Keep everything, show why, and use a fresh transaction id for the corrected bill.
      phase = 'draft'; bill.txnId = C.uuid(); paintMode();
      msg('err', r.message || 'The bill could not be saved.'); toast(r.message || 'The bill could not be saved.', 'bad');
      if (r.kind === 'stock') el.item.focus();
    }).catch(function () { goOffline('The connection dropped.'); });
  }
  /** Save an edit of the invoice: needs the live server (stock is reconciled there), so it is never queued offline. */
  function saveEdit(payload, summary) {
    if (!navigator.onLine) { msg('err', 'You are offline. An invoice edit needs the server — reconnect and press Save changes.'); toast('You are offline — reconnect to save the edit.', 'bad'); return; }
    phase = 'processing'; paintMode();
    api('/api/pos/edit?id=' + edit.saleId, payload).then(function (r) {
      if (r.ok) { onSaved(r, summary); return; }
      // Refused: nothing changed on the server. Keep what was typed, say why, and use a fresh edit key for the corrected attempt.
      phase = 'draft'; bill.txnId = C.uuid(); paintMode();
      msg('err', r.message || 'The change could not be saved.'); toast(r.message || 'The change could not be saved.', 'bad');
      if (r.kind === 'stock') el.item.focus();
    }).catch(function () {
      phase = 'unconfirmed'; paintMode();
      toast('Could not reach the server, so this change is NOT confirmed. Press Retry — it will not be applied twice.', 'bad');
    });
  }
  function onSaved(r, summary) {
    phase = 'completed'; saved = r; saved.summary = summary;
    if (OP && !edit) OP.clearBillDraft();
    if (!edit) { store.set('pos.method', bill.payMethod); store.set('pos.type', bill.billingType); }
    paintMode();
    var pay = C.payment(bill, totals.grand_total, caps);
    el.done.hidden = false;
    var rs = P ? P.resolve(bill.billingType) : { format: 'std' };
    var fmts = [['a4', 'A4 invoice']];
    if (caps.thermal) fmts.push(['80', 'Thermal 80 mm'], ['58', 'Thermal 58 mm']);
    var what = edit ? 'Invoice updated' : 'Sale saved successfully';
    el.done.innerHTML = '<div class="done-head"><i class="bi bi-check-circle-fill"></i><div><div class="done-title">' + what + '</div>' +
      '<div class="done-inv">Invoice No: <strong>' + esc(r.invoice_no) + '</strong>' + (r.already_processed ? ' <span class="tag">already saved earlier</span>' : '') + '</div></div></div>' +
      '<div class="done-amt">' + money(r.grand_total) + (edit && r.previous_total != null && Math.abs(r.previous_total - r.grand_total) > 0.004 ? '<span class="text-secondary"> · was ' + money(r.previous_total) + '</span>' : '') +
        (r.balance_due > 0 ? '<span class="pay-warn"> · balance due ' + money(r.balance_due) + '</span>' : (!edit && pay.change > 0 ? '<span class="pay-ok"> · change ' + money(pay.change) + '</span>' : '')) + '</div>' +
      (r.total_mismatch ? '<div class="m-warn">The total changed from ' + money(r.expected_total) + ' to ' + money(r.grand_total) + ' when saved (prices or stock changed).</div>' : '') +
      '<div class="done-btns">' +
      '<div class="btn-group"><button type="button" class="btn btn-primary" id="dPrint"><i class="bi bi-printer me-1"></i>' + (edit ? 'Reprint' : 'Print') + ' <kbd class="bill-kbd">Ctrl+P</kbd></button>' +
      '<select id="dFmt" class="form-select form-select-sm" aria-label="Print once in another format"><option value="">Other format…</option>' + fmts.map(function (f) { return '<option value="' + f[0] + '">' + f[1] + '</option>'; }).join('') + '</select></div>' +
      '<a class="btn btn-outline-secondary" target="_blank" rel="noopener" href="/pos/invoice?id=' + r.sale_id + '"><i class="bi bi-file-pdf me-1"></i>PDF</a>' +
      '<a class="btn btn-outline-secondary" href="/pos/receipt?id=' + r.sale_id + '"><i class="bi bi-eye me-1"></i>View invoice</a>' +
      (edit ? '<a class="btn btn-success" id="dNew" href="/pos"><i class="bi bi-plus-lg me-1"></i>New bill</a>'
            : '<button type="button" class="btn btn-success" id="dNew"><i class="bi bi-plus-lg me-1"></i>New bill <kbd class="bill-kbd">Enter</kbd></button>') + '</div>' +
      '<div class="done-print small text-secondary">Prints as <strong>' + esc(P ? P.label(rs.format) : rs.format) + '</strong>' + (cfg.print && cfg.print.label ? ' on ' + esc(cfg.print.label) : '') +
        ' · <a href="/settings/printing">Printer settings</a></div>';
    $('dPrint').onclick = function () { printSaved(); };
    if (!edit) $('dNew').onclick = startNew;
    $('dFmt').onchange = function () { var f = this.value; this.value = ''; if (f) printSaved(f); };
    $('dNew').focus();
    if (P && P.autoPrint()) printSaved();
  }
  /** Print the saved invoice in the saved format (or, once, in a format picked from "Other format…"). Failure never undoes the sale. */
  function printSaved(fmt) {
    if (!saved || !P) return;
    P.print('sale', saved.sale_id, { type: bill.billingType, format: fmt || undefined });
  }
  function startNew() {
    if (edit) { location.href = '/pos'; return; }
    var keepType = bill.billingType, keepMethod = bill.payMethod;
    newBill(); bill.billingType = keepType; bill.payMethod = keepMethod;
    el.done.hidden = true; el.item.value = ''; closeSuggest(); msg('', '');
    fullRender(); focusSearch();
  }

  // ================================================================ events: bill lines
  el.lines.addEventListener('input', function (e) {
    var f = e.target.getAttribute('data-f'), tr = e.target.closest('tr'); if (!f || !tr) return;
    var l = lineByKey(tr.getAttribute('data-key')); if (!l) return;
    var v = e.target.value;
    if (f === 'qty') l.qty = v === '' ? 0 : parseFloat(v);
    else if (f === 'free') l.free = v === '' ? 0 : parseFloat(v);
    else if (f === 'discount') l.discount = v === '' ? 0 : parseFloat(v);
    else if (f === 'rate') l.rate = v === '' ? null : parseFloat(v);
    else return;
    recalc();
  });
  el.lines.addEventListener('change', function (e) {
    var f = e.target.getAttribute('data-f'), tr = e.target.closest('tr'); if (!f || !tr) return;
    var l = lineByKey(tr.getAttribute('data-key')); if (!l) return;
    if (f === 'unit') { l.unit = e.target.value; var k = l.key; renderLines(); recalc(); var q = el.lines.querySelector('[data-key="' + k + '"] [data-f="qty"]'); if (q) { q.focus(); q.select(); } }
    else if (f === 'batch') {
      l.batchId = e.target.value ? +e.target.value : null;
      var dup = bill.lines.filter(function (o) { return o !== l && o.med.id === l.med.id && (o.batchId || null) === (l.batchId || null); })[0];
      if (dup) { C.removeLine(bill, l.key); C.addLine(bill, l.med, { unit: l.unit, qty: l.qty, batchId: l.batchId }); toast('Merged with the existing line for that batch.'); }
      renderLines(); recalc();
    }
  });
  el.lines.addEventListener('click', function (e) {
    var b = e.target.closest('[data-act="remove"]'); if (!b) return;
    C.removeLine(bill, b.closest('tr').getAttribute('data-key')); renderLines(); recalc(); focusSearch();
  });
  el.lines.addEventListener('keydown', function (e) {
    var f = e.target.getAttribute && e.target.getAttribute('data-f'); if (!f) return;
    if (e.key === 'Enter' && f !== 'batch' && f !== 'unit') { e.preventDefault(); focusSearch(); }
    else if ((e.key === 'ArrowUp' || e.key === 'ArrowDown') && e.target.tagName === 'INPUT') {
      var tr = e.target.closest('tr'), sib = e.key === 'ArrowDown' ? tr.nextElementSibling : tr.previousElementSibling;
      if (sib) { e.preventDefault(); var t = sib.querySelector('[data-f="' + f + '"]'); if (t) { t.focus(); t.select(); } }
    } else if (e.key === 'Escape') { focusSearch(); }
  });
  el.lines.addEventListener('focusin', function (e) { if (e.target.tagName === 'INPUT') e.target.select(); });

  // ================================================================ events: summary / payment / type
  function bindNum(id, apply) { $(id).addEventListener('input', function () { apply(this.value === '' ? 0 : parseFloat(this.value)); recalc(); }); }
  bindNum('odPct', function (v) { bill.overallPct = Math.max(0, Math.min(100, v || 0)); });
  bindNum('otherCh', function (v) { bill.otherCharges = Math.max(0, v || 0); });
  el.recv.addEventListener('input', function () { bill.received = el.recv.value === '' ? null : parseFloat(el.recv.value); recalc(); });
  el.recv.addEventListener('keydown', function (e) { if (e.key === 'Enter') { e.preventDefault(); complete(); } });
  $('recvExact').addEventListener('click', function () { bill.received = null; el.recv.value = totals.grand_total.toFixed(2); recalc(); });
  el.payRef.addEventListener('input', function () { bill.payRef = el.payRef.value; scheduleDraft(); });
  $('custReg').addEventListener('input', function () { bill.buyerReg = this.value; recalc(); });
  $('dueDate').addEventListener('input', function () { bill.dueDate = this.value; recalc(); });
  $('terms').addEventListener('input', function () { bill.terms = this.value; scheduleDraft(); });
  [['shipName', 'name'], ['shipAddr', 'address'], ['shipState', 'state'], ['shipPin', 'pin']].forEach(function (p) {
    $(p[0]).addEventListener('input', function () { bill.shipTo[p[1]] = this.value; scheduleDraft(); });
  });
  $('payMethods').addEventListener('click', function (e) { var b = e.target.closest('[data-m]'); if (!b) return; bill.payMethod = b.getAttribute('data-m'); paintMode(); paintPay(); scheduleDraft(); });
  var seg = $('typeSeg');
  if (seg) seg.addEventListener('click', function (e) {
    var b = e.target.closest('[data-type]'); if (!b || locked()) return;
    var t = b.getAttribute('data-type'); if (t === bill.billingType) return;
    bill.billingType = t; store.set('pos.type', t);
    if (t === 'retail') { bill.lines.forEach(function (l) { l.free = 0; l.rate = null; }); bill.otherCharges = 0; }
    fullRender(); focusSearch();
  });
  $('autoPrint').checked = !!(P && P.autoPrint());
  $('autoPrint').addEventListener('change', function () { if (!P) return; var d = P.getDevice(); d.auto = this.checked; P.setDevice(d); });
  if (edit) { $('clearBtn').textContent = 'Cancel edit'; $('clearBtn').title = 'Leave without saving — the invoice is unchanged'; }
  el.complete.addEventListener('click', complete);
  var clearArmed = 0;
  $('clearBtn').addEventListener('click', function () {
    if (edit) { location.href = '/pos/receipt?id=' + edit.saleId; return; }   // "Cancel edit": nothing was changed on the server
    if (!bill.lines.length && !bill.customer) { startNew(); return; }
    if (Date.now() - clearArmed < 3000) { clearArmed = 0; this.textContent = 'Clear'; if (OP) OP.clearBillDraft(); startNew(); toast('Sale cleared.'); }
    else { clearArmed = Date.now(); this.textContent = 'Confirm clear?'; var b = this; setTimeout(function () { b.textContent = 'Clear'; }, 3000); }
  });
  el.item.addEventListener('input', onSearchInput);
  el.item.addEventListener('keydown', function (e) {
    if (e.key === 'ArrowDown') { if (sItems.length) { e.preventDefault(); moveActive(1); } }
    else if (e.key === 'ArrowUp') { if (sItems.length) { e.preventDefault(); moveActive(-1); } }
    else if (e.key === 'Enter') { e.preventDefault(); handleEnter(); }
    else if (e.key === 'Escape') { closeSuggest(); }
  });
  el.itemSuggest.addEventListener('mousedown', function (e) {
    var o = e.target.closest('[data-i]'); if (!o) return; e.preventDefault();
    var m = sItems[+o.getAttribute('data-i')]; if (m) { closeSuggest(); el.item.value = ''; addMedicine(m, { focusQty: true }); }
  });
  el.item.addEventListener('blur', function () { setTimeout(closeSuggest, 120); });
  $('camBtn').addEventListener('click', startCamera); $('camStop').addEventListener('click', stopCamera);

  // ---------------------------------------------------------------- keyboard shortcuts (never hijack plain typing)
  document.addEventListener('keydown', function (e) {
    var mod = e.ctrlKey || e.metaKey, k = e.key;
    if (mod && (k === 'k' || k === 'K')) { e.preventDefault(); if (!locked()) focusSearch(); }
    else if (mod && k === 'Enter') { e.preventDefault(); if (phase === 'completed') startNew(); else complete(); }
    else if (mod && (k === 's' || k === 'S')) { e.preventDefault(); if (OP && phase === 'draft') { OP.saveBillDraft(C.serialize(bill)); toast('Draft saved on this device.'); } }
    else if (mod && (k === 'p' || k === 'P')) { e.preventDefault(); if (phase === 'completed') printSaved(); else toast('Complete the sale first, then print.'); }
    else if (k === 'F2') { e.preventDefault(); if (!locked() && !bill.customer) el.cust.focus(); }
    else if (k === 'F4') { e.preventDefault(); if (!locked()) { el.recv.focus(); el.recv.select(); } }
    else if (k === 'F9') { e.preventDefault(); complete(); }
    else if (k === 'Enter' && phase === 'completed' && document.activeElement && !/^(INPUT|SELECT|TEXTAREA)$/.test(document.activeElement.tagName) && !document.activeElement.closest('a,button')) { startNew(); }
    else if (k === '/' && !/^(INPUT|SELECT|TEXTAREA)$/.test((document.activeElement || {}).tagName || '') && !locked()) { e.preventDefault(); focusSearch(); }
  });
  window.addEventListener('beforeunload', function (e) { if (phase === 'processing') { e.preventDefault(); e.returnValue = ''; } });

  // ================================================================ sync status + queue panel
  function statusLabel(r) {
    return { pending: ['Pending sync', 'pill-warn'], syncing: ['Syncing…', 'pill-busy'], failed: ['Sync failed — will retry', 'pill-bad'],
      conflict: ['Needs your review', 'pill-bad'], synced: ['Synced', 'pill-ok'], blocked: ['Other login', 'pill-bad'] }[r.status] || [r.status, 'pill-draft'];
  }
  function renderQueue() {
    if (!OP) return;
    OP.getPendingSales().then(function (rows) {
      rows.sort(function (a, b) { return b.createdAt - a.createdAt; });
      var att = rows.filter(function (r) { return r.status !== 'synced'; }), conflict = rows.filter(function (r) { return r.status === 'conflict' || r.status === 'failed'; });
      el.queue.hidden = !rows.length;
      el.queueTitle.textContent = att.length ? att.length + ' bill' + (att.length === 1 ? '' : 's') + ' waiting on this device' : 'Recently synced bills';
      if (conflict.length) el.queue.open = true;
      el.queueList.innerHTML = rows.map(function (r) {
        var st = statusLabel(r), s = r.summary || {};
        var extra = r.status === 'synced' ? ('Invoice <a href="/pos/receipt?id=' + r.saleId + '">' + esc(r.invoiceNo) + '</a>' + (r.totalMismatch ? ' · <span class="m-warn">total changed to ' + money(r.finalTotal) + ' at sync</span>' : '') + (r.message ? ' · ' + esc(r.message) : ''))
          : esc(r.message || '');
        var actions = '';
        if (r.status === 'conflict' || r.status === 'failed') actions += '<button class="btn btn-sm btn-outline-secondary" data-q="retry" data-id="' + esc(r.clientId) + '">Retry</button> ';
        if (r.status !== 'synced' && r.status !== 'syncing' && r.billState) actions += '<button class="btn btn-sm btn-outline-primary" data-q="reopen" data-id="' + esc(r.clientId) + '">Edit &amp; resubmit</button>';
        return '<div class="q-row"><div><span class="pill ' + st[1] + '">' + st[0] + '</span> <span class="small">' + (s.items || '?') + ' item' + (s.items === 1 ? '' : 's') + ' · ' + money(s.total || 0) + ' · ' + esc(s.customer || 'Walk-in') + '</span>' +
          '<div class="small text-secondary">' + new Date(r.createdAt).toLocaleString() + (extra ? ' — ' + extra : '') + '</div></div><div>' + actions + '</div></div>';
      }).join('');
      paintNet(rows);
    });
  }
  function paintNet(rows) {
    var online = navigator.onLine, n = { pending: 0, failed: 0, conflict: 0 };
    (rows || []).forEach(function (r) { if (n[r.status] !== undefined) n[r.status]++; if (r.status === 'syncing') n.pending++; });
    var t, cls;
    if (!online) { t = caps.offline ? 'Offline — bills sync when the connection returns' : 'Offline — reconnect to save bills'; cls = 'pill-warn'; }
    else if (OP && OP.isSyncing()) { t = 'Syncing…'; cls = 'pill-busy'; }
    else if (n.conflict) { t = 'Needs review (' + n.conflict + ')'; cls = 'pill-bad'; }
    else if (n.failed) { t = 'Sync failed — Retry'; cls = 'pill-bad'; }
    else if (n.pending) { t = 'Sync pending (' + n.pending + ')'; cls = 'pill-warn'; }
    else if (Date.now() - syncedFlash < 6000) { t = '✓ Synced successfully'; cls = 'pill-ok'; }
    else { t = 'Online'; cls = 'pill-online'; }
    el.net.textContent = t; el.net.className = 'pill ' + cls;
  }
  el.net.addEventListener('click', function () {
    if (!OP) return;
    if (!el.queue.hidden) { el.queue.open = true; el.queue.scrollIntoView({ block: 'nearest' }); }
    OP.syncNow(true);
  });
  el.queueList.addEventListener('click', function (e) {
    var b = e.target.closest('[data-q]'); if (!b || !OP) return;
    var id = b.getAttribute('data-id');
    if (b.getAttribute('data-q') === 'retry') { OP.retry(id); return; }
    OP.getSale(id).then(function (r) {
      if (!r || !r.billState) return;
      if (bill.lines.length) { toast('Finish or clear the current bill first, then reopen this one.', 'warn'); return; }
      var b2 = C.deserialize(r.billState); if (!b2) return;
      b2.txnId = C.uuid();               // a corrected bill is a NEW transaction
      // The queued copy is only removed after the draft is safely stored, so nothing can be lost in between.
      bill = b2; phase = 'draft';
      OP.saveBillDraft(C.serialize(bill)).then(function () { return OP.removeSale(id); }).then(function () { fullRender(); toast('Bill reopened — fix it and complete again.'); focusSearch(); });
    });
  });

  // ================================================================ boot
  newBill();
  fullRender();
  if (!caps.distributor_advanced) Array.prototype.forEach.call(root.querySelectorAll('.bill-adv-only'), function (n) { n.hidden = true; });
  focusSearch();

  if (OP) {
    OP.onChange(function () { renderQueue(); });
    var prevSyncing = false;
    setInterval(function () { var s = OP.isSyncing(); if (prevSyncing && !s) { OP.getPendingSales().then(function (rows) { if (rows.some(function (r) { return r.status === 'synced' && Date.now() - r.syncedAt < 8000; })) syncedFlash = Date.now(); renderQueue(); }); } prevSyncing = s; }, 700);
    window.addEventListener('online', renderQueue); window.addEventListener('offline', renderQueue);
    renderQueue();
    if (caps.offline) setTimeout(function () { OP.syncCatalog(); }, 4000);

    // Restore an unfinished bill (refresh / crash / closed tab), refreshing prices and stock from the server when reachable.
    OP.loadBillDraft().then(function (d) {
      if (edit) return;                 // an invoice being edited must never be replaced by an old unfinished sale
      var b = C.deserialize(d);
      if (!b || !b.lines.length || bill.lines.length) return;
      if (b.billingType === 'distributor' && !caps.distributor) b.billingType = 'retail';
      bill = b; fullRender();
      var ids = b.lines.map(function (l) { return l.med.id; }).filter(function (v, i, a) { return a.indexOf(v) === i; });
      if (navigator.onLine) {
        fetch('/api/pos/search?ids=' + ids.join(','), { headers: { 'X-Requested-With': 'fetch' } }).then(function (r) { return r.json(); }).then(function (d2) {
          (d2.results || []).forEach(function (m) { bill.lines.forEach(function (l) { if (l.med.id === m.id) l.med = m; }); });
          fullRender();
        }).catch(function () {});
      }
      toast('Unfinished bill restored (draft).', 'warn');
    });
  }
})();
