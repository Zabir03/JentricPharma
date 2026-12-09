/**
 * JentricPharma — client-side BillingEngine.
 *
 * A line-for-line port of app/Core/BillingEngine.php (which itself composes
 * UnitEngine::priceLine / resolveTaxSplit / overallDiscount). It exists ONLY
 * to make on-screen totals instant and to price a bill while offline. The
 * server never trusts it: every checkout/sync is re-priced from the database
 * by PHP, and tests/test_billing_engine_parity.php feeds the same vectors to
 * both implementations so they cannot drift apart silently.
 *
 * Money rounding must match PHP's round() exactly (PHP < 8.4 "pre-rounds" to
 * 15 significant digits before rounding half away from zero), which is what
 * phpRound() below reproduces — plain Math.round() would disagree on values
 * like 1.005.
 */
(function (root, factory) {
  if (typeof module === 'object' && module.exports) module.exports = factory();
  else root.BillingEngine = factory();
})(typeof self !== 'undefined' ? self : this, function () {
  'use strict';

  function roundHelper(v) { return v >= 0 ? Math.floor(v + 0.5) : Math.ceil(v - 0.5); }

  /** PHP 8.2 round($value, $places) (half away from zero, with pre-rounding). */
  function phpRound(value, places) {
    if (!isFinite(value) || value === 0) return value;
    var precisionPlaces = 14 - Math.floor(Math.log10(Math.abs(value)));
    var f1 = Math.pow(10, Math.abs(places));
    var tmp;
    if (precisionPlaces > places && precisionPlaces - 15 < places) {
      var use = precisionPlaces < -60 ? -60 : precisionPlaces;
      tmp = use >= 0 ? value * Math.pow(10, use) : value / Math.pow(10, -use);
      tmp = roundHelper(tmp);
      use = Math.max(-60, places - use);
      tmp = tmp / Math.pow(10, Math.abs(use));
    } else {
      tmp = places >= 0 ? value * f1 : value / f1;
      if (Math.abs(tmp) >= 1e15) return value;
    }
    tmp = roundHelper(tmp);
    return places > 0 ? tmp / f1 : tmp * f1;
  }
  function r2(v) { return phpRound(v, 2); }

  function stateCodeFromGstin(gstin) {
    gstin = gstin == null ? '' : String(gstin).trim();
    return gstin.length >= 2 ? gstin.substr(0, 2) : null;
  }

  /** UnitEngine::priceLine */
  function priceLine(baseQty, packPrice, unitsPerPack, discountPct, gstPct) {
    if (unitsPerPack < 1) unitsPerPack = 1;
    var unitPrice = packPrice / unitsPerPack;
    var subtotal = unitPrice * baseQty;
    var discount = subtotal * ((discountPct || 0) / 100);
    var taxable = subtotal - discount;
    var gst = taxable * ((gstPct || 0) / 100);
    var total = taxable + gst;
    return {
      unit_price: phpRound(unitPrice, 4), subtotal: r2(subtotal), discount: r2(discount),
      taxable: r2(taxable), gst: r2(gst), total: r2(total)
    };
  }

  /** UnitEngine::resolveTaxSplit */
  function resolveTaxSplit(gstAmount, sellerState, buyerState) {
    gstAmount = r2(Math.max(0, gstAmount));
    var inter = sellerState != null && buyerState != null && sellerState !== buyerState;
    if (inter) return { type: 'interstate', cgst: 0, sgst: 0, igst: gstAmount };
    var half = r2(gstAmount / 2);
    return { type: 'intrastate', cgst: r2(gstAmount - half), sgst: half, igst: 0 };
  }

  /** UnitEngine::overallDiscount */
  function overallDiscount(baseAmount, pct) {
    if (!isFinite(pct)) pct = 0;
    pct = Math.max(0, Math.min(100, pct));
    baseAmount = Math.max(0, baseAmount);
    var amount = r2(baseAmount * pct / 100);
    return { pct: r2(pct), amount: amount, final: r2(baseAmount - amount) };
  }

  /** BillingEngine::price — same inputs/outputs as the PHP method. */
  function price(lines, ctx) {
    ctx = ctx || {};
    var sellerState = ctx.seller_state == null ? null : ctx.seller_state;
    var buyerState = stateCodeFromGstin(ctx.buyer_gstin) || (ctx.buyer_state ? String(ctx.buyer_state) : null);
    var out = [], summary = {};
    var subtotal = 0, discountTotal = 0, gstTotal = 0, itemGrand = 0, cgstT = 0, sgstT = 0, igstT = 0;

    lines.forEach(function (line) {
      var p = priceLine(line.qty_units | 0, +line.pack_price, line.units_per_pack | 0, +(line.discount_pct || 0), +line.gst_pct);
      var split = resolveTaxSplit(p.gst, sellerState, buyerState);
      var o = {};
      Object.keys(line).forEach(function (k) { o[k] = line[k]; });
      o.free_units = line.free_units | 0;
      o.unit_price = p.unit_price; o.line_subtotal = p.subtotal;
      o.discount_pct = +(line.discount_pct || 0); o.discount_amt = p.discount; o.taxable = p.taxable;
      o.gst_pct = +line.gst_pct; o.gst_amt = p.gst;
      o.cgst_amt = split.cgst; o.sgst_amt = split.sgst; o.igst_amt = split.igst; o.line_total = p.total;
      out.push(o);

      subtotal += p.subtotal; discountTotal += p.discount; gstTotal += p.gst; itemGrand += p.total;
      cgstT += split.cgst; sgstT += split.sgst; igstT += split.igst;

      var key = (+line.gst_pct).toFixed(2);
      var row = summary[key] || (summary[key] = { gst_pct: +line.gst_pct, taxable: 0, cgst: 0, sgst: 0, igst: 0, tax: 0 });
      row.taxable += p.taxable; row.cgst += split.cgst; row.sgst += split.sgst; row.igst += split.igst; row.tax += p.gst;
    });

    subtotal = r2(subtotal); discountTotal = r2(discountTotal); gstTotal = r2(gstTotal); itemGrand = r2(itemGrand);
    var od = overallDiscount(itemGrand, +(ctx.overall_discount_pct || 0));
    var other = r2(Math.max(0, +(ctx.other_charges || 0)));
    var preRound = r2(od.final + other);
    var roundOff = 0, grand = preRound;
    if (ctx.round_off) { grand = phpRound(preRound, 0); roundOff = r2(grand - preRound); }

    var summaryRows = Object.keys(summary).sort(function (a, b) { return parseFloat(a) - parseFloat(b); }).map(function (k) {
      var r = summary[k];
      return { gst_pct: r.gst_pct, taxable: r2(r.taxable), cgst: r2(r.cgst), sgst: r2(r.sgst), igst: r2(r.igst), tax: r2(r.tax) };
    });
    var type = resolveTaxSplit(0, sellerState, buyerState).type;

    return {
      lines: out, subtotal: subtotal, discount_total: discountTotal, taxable_total: r2(subtotal - discountTotal),
      gst_total: gstTotal, cgst_total: r2(cgstT), sgst_total: r2(sgstT), igst_total: r2(igstT), item_grand: itemGrand,
      overall_discount_pct: od.pct, overall_discount_amt: od.amount, other_charges: other,
      round_off: roundOff, grand_total: grand, tax_type: type,
      place_of_supply: type === 'interstate' ? buyerState : sellerState, tax_summary: summaryRows
    };
  }

  /** BillingEngine::settle */
  function settle(grand, paid) {
    paid = Math.max(0, paid);
    if (paid >= grand - 0.001) return { status: 'paid', balance: 0, change: r2(paid - grand) };
    return { status: paid <= 0 ? 'unpaid' : 'partial', balance: r2(grand - paid), change: 0 };
  }

  /** UnitEngine::toBaseUnits */
  function toBaseUnits(qty, unit, unitsPerPack, packsPerCase) {
    unitsPerPack = Math.max(1, unitsPerPack | 0); packsPerCase = Math.max(1, packsPerCase | 0);
    if (unit === 'pack') return qty * unitsPerPack;
    if (unit === 'case') return qty * unitsPerPack * packsPerCase;
    return qty;
  }

  return { phpRound: phpRound, priceLine: priceLine, resolveTaxSplit: resolveTaxSplit, overallDiscount: overallDiscount,
           price: price, settle: settle, toBaseUnits: toBaseUnits, stateCodeFromGstin: stateCodeFromGstin };
});
