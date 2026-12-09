/**
 * JentricPharma — billing screen logic (no DOM, no network).
 *
 * Everything the billing screen decides — how a line converts between
 * strips and tablets, whether stock/expiry allow it, what the bill totals to,
 * what gets sent to the server — lives here so it can be unit-tested in Node
 * (tests/js/billing_core.test.js) and reused unchanged by the offline queue.
 * Money is always computed by BillingEngine (a tested port of the server's
 * engine); this file never does its own GST/rounding maths.
 *
 * A bill's `lines[i]` keeps the medicine snapshot it was searched with
 * (price, GST, units, sellable batches) so the bill stays priceable and
 * editable even if the connection drops mid-bill.
 */
(function (root, factory) {
  var engine = (typeof module === 'object' && module.exports) ? require('./billing-engine.js') : root.BillingEngine;
  if (typeof module === 'object' && module.exports) module.exports = factory(engine);
  else root.BillingCore = factory(engine);
})(typeof self !== 'undefined' ? self : this, function (E) {
  'use strict';

  var SOON_DAYS = 90;   // "expires soon" warning window
  var seq = 0;

  function uuid() {
    var c = (typeof crypto !== 'undefined') ? crypto : null;
    if (c && c.randomUUID) return c.randomUUID();
    return 'xxxxxxxx-xxxx-4xxx-yxxx-xxxxxxxxxxxx'.replace(/[xy]/g, function (ch) {
      var r = Math.random() * 16 | 0; return (ch === 'x' ? r : (r & 0x3 | 0x8)).toString(16);
    });
  }

  function newBill(opts) {
    opts = opts || {};
    return {
      txnId: uuid(),                       // also the server's idempotency key
      billingType: opts.billingType || 'retail',
      customer: null,                      // {id?, name, phone, address, gst, state, pin}
      buyerReg: '',                        // the buyer pharmacy's registration number (distributor bills)
      lines: [],
      overallPct: 0, otherCharges: 0,
      payMethod: 'cash', received: null,   // null = "exact / not typed yet"
      payRef: '', dueDate: '', terms: '',
      shipTo: { name: '', address: '', state: '', pin: '' },
      createdAt: Date.now()
    };
  }

  // ---------------------------------------------------------------- units
  function unitFactor(med, unit) {
    return E.toBaseUnits(1, unit, med.units_per_pack, med.packs_per_case);
  }
  /** Units this medicine can be sold in, in the order the selector shows them. Same-name base/pack (e.g. bottle/bottle) is ONE unit. */
  function unitOptions(med) {
    var opts = [{ key: 'unit', label: med.base_unit || 'unit' }];
    var single = String(med.base_unit || '').toLowerCase().trim() === String(med.pack_unit || '').toLowerCase().trim();
    if (!single && med.units_per_pack > 1) opts.push({ key: 'pack', label: med.pack_unit || 'pack' });
    if (med.packs_per_case > 1) opts.push({ key: 'case', label: med.case_unit || 'case' });
    return opts;
  }
  function defaultUnit(med) {
    // Same default the classic POS used for Enter: one full strip/pack when the medicine has one.
    return unitOptions(med).some(function (o) { return o.key === 'pack'; }) ? 'pack' : 'unit';
  }

  // ---------------------------------------------------------------- stock & expiry
  function todayStr(now) { var d = now ? new Date(now) : new Date(); return d.getFullYear() + '-' + ('0' + (d.getMonth() + 1)).slice(-2) + '-' + ('0' + d.getDate()).slice(-2); }

  /** {status:'none'|'ok'|'soon'|'expired', days} for a YYYY-MM-DD expiry. */
  function expiryInfo(expiry, now) {
    if (!expiry) return { status: 'none', days: null };
    var t = Date.parse(expiry + 'T00:00:00'), n = Date.parse(todayStr(now) + 'T00:00:00');
    if (isNaN(t)) return { status: 'none', days: null };
    var days = Math.round((t - n) / 86400000);
    return { status: days < 0 ? 'expired' : (days <= SOON_DAYS ? 'soon' : 'ok'), days: days };
  }

  function sellableBatches(med, now) {
    return (med.batches || []).filter(function (b) { return b.qty > 0 && expiryInfo(b.expiry, now).status !== 'expired'; });
  }
  /** Sellable units for the medicine (expired stock never counts). Falls back to the total when batches weren't loaded. */
  function sellableTotal(med, now) {
    if (med.batches && med.batches.length) return sellableBatches(med, now).reduce(function (s, b) { return s + b.qty; }, 0);
    return med.batches ? 0 : (med.stock || 0);
  }

  function lineUnits(line) {
    var f = unitFactor(line.med, line.unit);
    return { billed: Math.max(0, Math.round(line.qty * f)), free: Math.max(0, Math.round((line.free || 0) * f)) };
  }

  /**
   * Add a medicine (or bump an existing line: same medicine + same batch choice).
   * `addUnits` is in the line's unit. Returns {line, merged}.
   */
  function addLine(bill, med, opts) {
    opts = opts || {};
    var unit = opts.unit || defaultUnit(med);
    var qty = opts.qty || 1;
    var batchId = opts.batchId != null ? opts.batchId : null;
    var existing = bill.lines.filter(function (l) { return l.med.id === med.id && (l.batchId || null) === batchId; })[0];
    if (existing) {
      // Same medicine + same batch: increase the quantity, converting units if they differ.
      var total = lineUnits(existing).billed + Math.round(qty * unitFactor(med, unit));
      var f = unitFactor(existing.med, existing.unit);
      if (total % f === 0) existing.qty = total / f;
      else { existing.unit = 'unit'; existing.qty = total; }
      existing.med = med; // refresh the snapshot (price/stock) with the latest search
      return { line: existing, merged: true };
    }
    var line = {
      key: 'L' + (++seq) + '_' + Date.now().toString(36),
      med: med, unit: unit, qty: qty, free: 0,
      discount: med.default_discount_pct || 0,
      batchId: batchId, rate: null           // rate = per-pack override (distributor only); null = list price
    };
    bill.lines.push(line);
    return { line: line, merged: false };
  }

  function removeLine(bill, key) { bill.lines = bill.lines.filter(function (l) { return l.key !== key; }); }

  // ---------------------------------------------------------------- pricing
  function packPrice(line) { return line.rate != null ? line.rate : line.med.pack_price; }

  /** Price the whole bill with the shared engine. */
  function compute(bill, ctx) {
    ctx = ctx || {};
    var dist = bill.billingType === 'distributor';
    var engineLines = bill.lines.map(function (l) {
      var u = lineUnits(l);
      return {
        key: l.key, qty_units: u.billed, free_units: dist ? u.free : 0,
        discount_pct: +l.discount || 0, pack_price: +packPrice(l) || 0,
        units_per_pack: l.med.units_per_pack, gst_pct: l.med.gst_pct
      };
    });
    var cust = bill.customer || {};
    var res = E.price(engineLines, {
      seller_state: ctx.sellerState || null,
      buyer_gstin: cust.gst || null,
      buyer_state: dist ? (cust.state || null) : null,
      overall_discount_pct: +bill.overallPct || 0,
      other_charges: dist ? (+bill.otherCharges || 0) : 0,
      round_off: dist
    });
    res.byKey = {};
    res.lines.forEach(function (l) { res.byKey[l.key] = l; });
    return res;
  }

  /** Payment view: what's being received and what remains / is returned. */
  function payment(bill, grand, caps) {
    var received = bill.received == null ? grand : Math.max(0, +bill.received || 0);
    var s = E.settle(grand, received);
    var creditOk = bill.billingType === 'distributor' && caps && caps.distributor_advanced;
    return { received: received, status: s.status, balance: s.balance, change: s.change, creditOk: !!creditOk,
             short: s.status !== 'paid' && !creditOk };
  }

  // ---------------------------------------------------------------- validation
  /**
   * Contextual checks, one message per problem, each tied to a line/field so the
   * screen can mark exactly what to fix. `errors` block completing the bill;
   * `warnings` are information (never block a legitimate sale).
   */
  function validate(bill, caps, now) {
    var errors = [], warnings = [];
    var dist = bill.billingType === 'distributor';
    var perMedAuto = {}, perBatchExplicit = {};

    bill.lines.forEach(function (l) {
      var u = lineUnits(l);
      var name = l.med.name;
      if (!(l.qty > 0) || u.billed <= 0) errors.push({ key: l.key, field: 'qty', msg: 'Enter a quantity for ' + name + '.' });
      if (l.qty !== Math.floor(l.qty)) errors.push({ key: l.key, field: 'qty', msg: 'Quantity for ' + name + ' must be a whole number.' });
      if (l.discount < 0 || l.discount > 100 || isNaN(l.discount)) errors.push({ key: l.key, field: 'discount', msg: 'Discount for ' + name + ' must be between 0 and 100.' });
      if (l.rate != null && !(l.rate >= 0)) errors.push({ key: l.key, field: 'rate', msg: 'Rate for ' + name + ' is not valid.' });
      var need = u.billed + (dist ? u.free : 0);
      // Editing an invoice: a line that still takes the same units from the same batch keeps what it already holds,
      // so an expired / sold-out batch on it is a note, not an error (the goods were valid when they were sold).
      var unchanged = !!(l.orig && (l.orig.batchId || null) === (l.batchId || null) && l.orig.units === need);
      if (unchanged) {
        var ob = l.batchId != null ? (l.med.batches || []).filter(function (x) { return x.id === l.batchId; })[0] : null;
        if (ob && expiryInfo(ob.expiry, now).status === 'expired') warnings.push({ key: l.key, msg: 'Batch ' + ob.batch_no + ' of ' + name + ' has expired since this invoice was made — the line is unchanged.' });
        return;
      }
      if (l.batchId != null) {
        var b = (l.med.batches || []).filter(function (x) { return x.id === l.batchId; })[0];
        if (!b) errors.push({ key: l.key, field: 'batch', msg: 'The chosen batch for ' + name + ' is no longer available.' });
        else if (expiryInfo(b.expiry, now).status === 'expired') errors.push({ key: l.key, field: 'batch', msg: 'Batch ' + b.batch_no + ' of ' + name + ' is expired and cannot be billed.' });
        else {
          perBatchExplicit[b.id] = (perBatchExplicit[b.id] || 0) + need;
          if (expiryInfo(b.expiry, now).status === 'soon') warnings.push({ key: l.key, msg: name + ': batch ' + b.batch_no + ' expires in ' + expiryInfo(b.expiry, now).days + ' days.' });
        }
      } else {
        perMedAuto[l.med.id] = (perMedAuto[l.med.id] || 0) + need;
      }
    });

    // Stock: explicit batches against their own quantity; "auto" lines pool what's left of the medicine.
    var seen = {};
    bill.lines.forEach(function (l) {
      var name = l.med.name;
      var uu = lineUnits(l), needU = uu.billed + (dist ? uu.free : 0);
      if (l.orig && (l.orig.batchId || null) === (l.batchId || null) && l.orig.units === needU) return; // unchanged edit line
      if (l.batchId != null) {
        var b = (l.med.batches || []).filter(function (x) { return x.id === l.batchId; })[0];
        if (b && perBatchExplicit[b.id] > b.qty && !seen['b' + b.id]) {
          seen['b' + b.id] = 1;
          errors.push({ key: l.key, field: 'qty', msg: 'Only ' + b.qty + ' units in batch ' + b.batch_no + ' of ' + name + ' (bill needs ' + perBatchExplicit[b.id] + ').' });
        }
      } else if (!seen['m' + l.med.id]) {
        seen['m' + l.med.id] = 1;
        var explicit = (l.med.batches || []).reduce(function (s, x) { return s + (perBatchExplicit[x.id] || 0); }, 0);
        var avail = sellableTotal(l.med, now) - explicit;
        var needAuto = perMedAuto[l.med.id] || 0;
        if (needAuto > avail) {
          errors.push({ key: l.key, field: 'qty', msg: 'Only ' + Math.max(0, avail) + ' units of ' + name + ' available (bill needs ' + needAuto + ').' });
        } else if ((l.med.min_stock || 0) > 0 && avail - needAuto <= l.med.min_stock) {
          warnings.push({ key: l.key, msg: 'Low stock: ' + (avail - needAuto) + ' units of ' + name + ' will be left.' });
        }
        var soon = sellableBatches(l.med, now).filter(function (x) { return expiryInfo(x.expiry, now).status === 'soon'; })[0];
        if (soon && sellableBatches(l.med, now)[0] === soon) warnings.push({ key: l.key, msg: name + ': nearest batch ' + soon.batch_no + ' expires in ' + expiryInfo(soon.expiry, now).days + ' days.' });
      }
    });

    // Customer / GSTIN
    var c = bill.customer;
    if (dist && (!c || !String(c.name || '').trim())) errors.push({ field: 'customer', msg: 'Select or add the buyer for a distributor invoice.' });
    if (c && c.gst) {
      if (!/^[0-9A-Z]{15}$/.test(c.gst)) errors.push({ field: 'customer', msg: 'GSTIN must be 15 letters/digits.' });
      else if (!gstinChecksumOk(c.gst)) warnings.push({ field: 'customer', msg: 'This GSTIN\'s check character looks wrong — please double-check it.' });
    }
    if (dist && bill.buyerReg && !/^[A-Za-z0-9][A-Za-z0-9 \-\/\.\(\)]{2,59}$/.test(String(bill.buyerReg).trim())) errors.push({ field: 'reg', msg: 'Registration number may only contain letters, digits, spaces and - / . ( ) — 3 to 60 characters.' });
    if (dist && bill.dueDate && isNaN(Date.parse(bill.dueDate))) errors.push({ field: 'due', msg: 'Due date is not valid.' });
    if (!bill.lines.length) errors.push({ field: 'lines', msg: 'Add at least one medicine.' });
    return { errors: errors, warnings: warnings };
  }

  var GST_CHARS = '0123456789ABCDEFGHIJKLMNOPQRSTUVWXYZ';
  /** The check character of a GSTIN (Luhn-style mod 36) — a soft typo catcher, never a hard block. */
  function gstinChecksumOk(g) {
    g = String(g || '').toUpperCase();
    if (!/^[0-9A-Z]{15}$/.test(g)) return false;
    var sum = 0;
    for (var i = 0; i < 14; i++) {
      var d = GST_CHARS.indexOf(g[i]) * (i % 2 === 0 ? 1 : 2);
      sum += Math.floor(d / 36) + (d % 36);
    }
    return GST_CHARS[(36 - (sum % 36)) % 36] === g[14];
  }

  // ---------------------------------------------------------------- server payload
  function buildPayload(bill, totals, caps, opts) {
    opts = opts || {};
    var dist = bill.billingType === 'distributor';
    var c = bill.customer || {};
    var pay = payment(bill, totals.grand_total, caps);
    var p = {
      client_id: bill.txnId,
      billing_type: bill.billingType,
      cart: bill.lines.map(function (l) {
        var u = lineUnits(l);
        var line = { medicine_id: l.med.id, qty_units: u.billed, discount_pct: +l.discount || 0, batch_id: l.batchId };
        if (dist) line.free_units = u.free;
        if (opts.edit) line.rate_pack = l.rate != null ? l.rate : l.med.pack_price;            // an edit keeps the invoiced rate unless changed
        else if (dist && l.rate != null && Math.abs(l.rate - l.med.pack_price) > 0.0001) line.rate_pack = l.rate;
        return line;
      }),
      customer_id: c.id || null,
      customer_name: c.name || '', customer_phone: c.phone || '', customer_address: c.address || '',
      customer_gst_number: c.gst || '', customer_state_code: c.state || '', customer_pin: c.pin || '',
      payment_method: pay.balance > 0 && +pay.received <= 0 ? 'credit' : bill.payMethod,
      amount_paid: pay.received,
      payment_reference: bill.payRef || '',
      overall_discount_pct: +bill.overallPct || 0,
      expected_total: totals.grand_total
    };
    if (dist) {
      p.other_charges = +bill.otherCharges || 0;
      p.due_date = bill.dueDate || ''; p.payment_terms = bill.terms || '';
      p.ship_to_name = bill.shipTo.name || ''; p.ship_to_address = bill.shipTo.address || '';
      p.ship_to_state_code = bill.shipTo.state || ''; p.ship_to_pin = bill.shipTo.pin || '';
      p.customer_registration_no = bill.buyerReg || '';
    }
    return p;
  }

  // ---------------------------------------------------------------- draft (autosave) serialisation
  function serialize(bill) { return JSON.parse(JSON.stringify(bill)); }
  function deserialize(obj) {
    if (!obj || !Array.isArray(obj.lines) || !obj.txnId) return null;
    var b = newBill({ billingType: obj.billingType });
    ['txnId', 'customer', 'buyerReg', 'overallPct', 'otherCharges', 'payMethod', 'received', 'payRef', 'dueDate', 'terms', 'shipTo', 'createdAt'].forEach(function (k) { if (obj[k] !== undefined) b[k] = obj[k]; });
    b.lines = obj.lines.filter(function (l) { return l && l.med && l.med.id; });
    return b;
  }

  function money(n) { return '₹' + (Math.round((+n || 0) * 100) / 100).toLocaleString('en-IN', { minimumFractionDigits: 2, maximumFractionDigits: 2 }); }

  return {
    newBill: newBill, unitOptions: unitOptions, defaultUnit: defaultUnit, unitFactor: unitFactor,
    expiryInfo: expiryInfo, sellableBatches: sellableBatches, sellableTotal: sellableTotal,
    lineUnits: lineUnits, addLine: addLine, removeLine: removeLine, packPrice: packPrice,
    compute: compute, payment: payment, validate: validate, gstinChecksumOk: gstinChecksumOk,
    buildPayload: buildPayload, serialize: serialize, deserialize: deserialize, money: money, uuid: uuid,
    SOON_DAYS: SOON_DAYS
  };
});
