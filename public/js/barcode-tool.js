/* Shared barcode helpers.
 * Lazy-loads the two CDN libraries (html5-qrcode, JsBarcode) only the first
 * time they're actually needed, instead of every page that might use a
 * camera or a barcode preview paying for them unconditionally. Also
 * centralizes the custom-barcode generate/render/print logic so it isn't
 * duplicated between the per-medicine form and the standalone barcode
 * generator tool. */
(function (window) {
  'use strict';

  var HTML5_QRCODE_URL = 'https://unpkg.com/html5-qrcode@2.3.8/html5-qrcode.min.js';
  var JSBARCODE_URL = 'https://cdn.jsdelivr.net/npm/jsbarcode@3.11.6/dist/JsBarcode.all.min.js';

  var loaded = {};
  function loadScript(src) {
    if (loaded[src]) return loaded[src];
    loaded[src] = new Promise(function (resolve, reject) {
      var s = document.createElement('script');
      s.src = src;
      s.onload = function () { resolve(); };
      s.onerror = function () { reject(new Error('Failed to load ' + src)); };
      document.head.appendChild(s);
    });
    return loaded[src];
  }

  function loadHtml5Qrcode() { return loadScript(HTML5_QRCODE_URL); }
  function loadJsBarcode() { return loadScript(JSBARCODE_URL); }

  // Numeric code, prefixed "200" (the 200-299 range is reserved for
  // store-internal barcodes), followed by time + random digits — numeric
  // so it scans reliably as CODE128.
  function makeCode() {
    var t = Date.now().toString().slice(-9);
    var r = Math.floor(100 + Math.random() * 900);
    return '200' + t + r;
  }

  // Renders `code` into the given <svg> element, lazy-loading JsBarcode
  // first. Resolves true on success, false if rendering failed or code was
  // empty (caller decides whether to hide the preview).
  function render(svgEl, code) {
    if (!code) return Promise.resolve(false);
    return loadJsBarcode().then(function () {
      try {
        window.JsBarcode(svgEl, code, { format: 'CODE128', displayValue: true, fontSize: 14, height: 60, margin: 8 });
        return true;
      } catch (e) { return false; }
    });
  }

  // Opens a small print window rendering `code` as a barcode label under `name`.
  function printLabel(code, name) {
    if (!code) return;
    var w = window.open('', '_blank', 'width=400,height=300');
    if (!w) return;
    var safeName = (name || 'Medicine').replace(/[<>&]/g, '');
    w.document.write('<html><head><title>Barcode label</title>' +
      '<script src="' + JSBARCODE_URL + '"><\/script>' +
      '<style>body{font-family:sans-serif;text-align:center;padding:14px}h4{margin:0 0 6px;font-size:14px}</style></head><body>' +
      '<h4>' + safeName + '</h4><svg id="lbl"></svg>' +
      '<script>JsBarcode("#lbl","' + code + '",{format:"CODE128",displayValue:true,height:60,fontSize:14});' +
      'window.onload=function(){setTimeout(function(){window.print();},300);};<\/script>' +
      '</body></html>');
    w.document.close();
  }

  window.BarcodeTool = {
    loadHtml5Qrcode: loadHtml5Qrcode,
    loadJsBarcode: loadJsBarcode,
    makeCode: makeCode,
    render: render,
    printLabel: printLabel
  };
})(window);
