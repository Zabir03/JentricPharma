/**
 * JentricPharma — printing, in one place.
 *
 *  - WHICH format: the pharmacy's saved printer settings, already resolved by the server for this plan
 *    (<script type="application/json" id="printConfig">), optionally overridden for THIS device only
 *    (localStorage 'print.device' = {retail?, distributor?, auto?} — written by Settings > Printer settings
 *    and by the billing screen's "print automatically" tick). Nothing here asks the operator to choose a
 *    printer or a size at print time: configure once, used automatically.
 *  - HOW: the print page is loaded into a hidden frame and the browser's own print flow takes over. A web
 *    page cannot see the physical printer, so it can only know that the invoice page failed to load /
 *    print; it says so honestly and offers Retry · Change printer · Preview · Close. The sale itself is
 *    ALWAYS already saved — printing is a separate, repeatable step.
 *
 * Formats the operator ever sees: A4 invoice · Thermal (80 / 58 mm). Internally 'a4' is the full A4 layout; a plan that
 * does not include it prints its standard invoice page on A4 paper instead ('std') — the same paper, so it is one
 * choice ("A4 invoice") in every screen and the plan decides which layout that is.
 */
(function (root) {
  'use strict';
  var el = document.getElementById('printConfig'), cfg = { resolved: { retail: { format: 'std' }, distributor: { format: 'a4' } }, caps: {} };
  try { if (el) cfg = JSON.parse(el.textContent); } catch (e) {}
  var KEY = 'print.device';

  function device() { try { return JSON.parse(localStorage.getItem(KEY) || 'null') || {}; } catch (e) { return {}; } }
  function setDevice(o) { try { if (o && Object.keys(o).length) localStorage.setItem(KEY, JSON.stringify(o)); else localStorage.removeItem(KEY); return true; } catch (e) { return false; } }

  function allowed(fmt, type) {
    if (fmt === 'std') return true;
    if (fmt === 'a4') return type === 'distributor' || !!cfg.caps.a4;
    return !!cfg.caps.thermal;               // '80' | '58'
  }
  /** The format to print a bill of this billing type in: this device's choice if it has one, else the pharmacy's saved (server-resolved) one. */
  function resolve(type) {
    type = type === 'distributor' ? 'distributor' : 'retail';
    var d = device(), srv = (cfg.resolved && cfg.resolved[type]) || { format: 'std' };
    if (d[type] && allowed(d[type], type)) return { format: d[type], source: 'device' };
    return { format: srv.format, source: srv.source || 'auto' };
  }
  function autoPrint() { var d = device(); return typeof d.auto === 'boolean' ? d.auto : !!cfg.autoPrint; }

  /** URL of the print page. kind: 'sale' | 'return'. preview=true -> without the automatic print() call. */
  function url(kind, id, format, preview) {
    var ap = preview ? '' : '&autoprint=1';
    if (kind === 'return') return '/returns/print?id=' + id + '&format=' + (format === 'std' ? 'a4' : format) + ap;
    if (format === 'std') return '/pos/receipt?id=' + id + ap;
    return '/pos/print?id=' + id + '&format=' + format + ap;
  }

  function label(format) { return { a4: 'A4 invoice', std: 'A4 invoice', '80': 'Thermal 80 mm', '58': 'Thermal 58 mm' }[format] || format; }
  /** "A4 invoice" on a plan without the full A4 layout is its standard invoice page (also A4 paper). */
  function effective(format, type) { return format === 'a4' && !allowed('a4', type) ? 'std' : format; }

  // ---------------------------------------------------------------- failure panel
  function esc(s) { return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]; }); }
  function failure(o) {
    var old = document.getElementById('printFail'); if (old) old.remove();
    var box = document.createElement('div');
    box.id = 'printFail'; box.className = 'print-fail'; box.setAttribute('role', 'alertdialog'); box.setAttribute('aria-live', 'assertive');
    box.innerHTML = '<div class="print-fail-msg"><i class="bi bi-exclamation-triangle-fill"></i><div><strong>' + esc(o.what) + ' saved successfully, but printing could not be completed.</strong>' +
      (o.reason ? '<div class="small text-secondary">' + esc(o.reason) + '</div>' : '') + '</div></div>' +
      '<div class="print-fail-btns"><button type="button" class="btn btn-sm btn-primary" data-a="retry">Retry print</button>' +
      '<a class="btn btn-sm btn-outline-secondary" href="/settings/printing">Change printer</a>' +
      '<a class="btn btn-sm btn-outline-secondary" target="_blank" rel="noopener" href="' + esc(o.previewUrl) + '">Download / preview</a>' +
      '<button type="button" class="btn btn-sm btn-outline-secondary" data-a="close">Close</button></div>';
    box.addEventListener('click', function (e) {
      var a = e.target.getAttribute && e.target.getAttribute('data-a');
      if (a === 'close') box.remove();
      else if (a === 'retry') { box.remove(); o.retry(); }
    });
    document.body.appendChild(box);
    var b = box.querySelector('[data-a="retry"]'); if (b) b.focus();
  }

  /**
   * Print a saved invoice ('sale') or credit note ('return'). Never throws; resolves {ok, format}.
   * o.type = billing type (decides the format), o.format = force a format, o.silentFail = don't show the panel.
   */
  function print(kind, id, o) {
    o = o || {};
    var fmt = effective(o.format || resolve(o.type).format, o.type), printUrl = url(kind, id, fmt, false), preview = url(kind, id, fmt, true);
    var what = kind === 'return' ? 'Credit note' : 'Invoice';
    var retry = function () { print(kind, id, o); };
    function fail(reason) {
      if (!o.silentFail) failure({ what: what, reason: reason, previewUrl: preview, retry: retry });
      return { ok: false, format: fmt, reason: reason };
    }
    // 1. can the print page be produced at all? (auth, plan entitlement, network)
    return fetch(preview, { credentials: 'same-origin', headers: { 'X-Requested-With': 'fetch' } }).then(function (r) {
      if (!r.ok) return fail(r.status === 403 ? 'Your plan does not include this print format — change it in Printer settings.' : 'The invoice page could not be prepared (error ' + r.status + ').');
      if ((r.headers.get('content-type') || '').indexOf('text/html') === -1) return fail('Your session may have expired — please sign in again.');
      // 2. hand it to the browser's print flow in a hidden frame
      return new Promise(function (resolve) {
        var f = document.createElement('iframe'), done = false;
        f.className = 'print-frame'; f.setAttribute('aria-hidden', 'true'); f.tabIndex = -1;
        var t = setTimeout(function () { if (!done) { done = true; f.remove(); resolve(fail('The print window did not open. Your browser may be blocking printing.')); } }, 15000);
        f.addEventListener('load', function () { if (!done) { done = true; clearTimeout(t); resolve({ ok: true, format: fmt }); } });
        f.addEventListener('error', function () { if (!done) { done = true; clearTimeout(t); f.remove(); resolve(fail('The invoice page failed to load.')); } });
        f.src = printUrl; document.body.appendChild(f);
        setTimeout(function () { f.remove(); }, 180000);
      });
    }).catch(function () { return fail('The server could not be reached.'); });
  }

  root.PrintPrefs = {
    config: cfg, resolve: resolve, effective: effective, autoPrint: autoPrint, url: url, label: label, print: print,
    getDevice: device, setDevice: setDevice, clearDevice: function () { return setDevice({}); }
  };
})(window);
