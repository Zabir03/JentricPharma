<?php
/**
 * Standalone print page (no app chrome) for one saved invoice, rendered from
 * InvoiceData. Three purpose-built layouts — NOT one layout squeezed:
 *   a4   full A4 invoice (repeats the table header on every printed page)
 *   80   80mm thermal receipt   (72mm printable width)
 *   58   58mm thermal receipt   (48mm printable width)
 * Uses the browser's own print dialog; no printer hardware integration is claimed.
 * The same templates print a CREDIT NOTE ($d['is_credit_note'], from InvoiceData::buildCreditNote) and a
 * TEST PRINT ($d['is_test'], sample data from Settings > Printer settings).
 *
 * @var array  $d          InvoiceData::build() result
 * @var string $format     'a4' | '80' | '58'
 * @var bool   $autoprint
 */
use App\Core\Security;
$e = fn($v) => Security::e((string)$v);
$m = fn($v) => number_format((float)$v, 2);
$q = fn($v) => rtrim(rtrim(number_format((float)$v, 2, '.', ''), '0'), '.');
$inter = $d['meta']['tax_type'] === 'interstate';
$t = $d['totals'];
$s = $d['seller']; $b = $d['buyer']; $mt = $d['meta'];
$thermal = $format !== 'a4';
$cn = !empty($d['is_credit_note']); $cr = $d['credit'] ?? null; $test = !empty($d['is_test']);
$methodName = ['cash' => 'Cash', 'upi' => 'UPI', 'card' => 'Card', 'bank' => 'Bank transfer', 'credit_note' => 'Credit note'];
$page = $format === 'a4' ? 'A4' : ($format === '58' ? '58mm auto' : '80mm auto');
?><!doctype html>
<html lang="en"><head><meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= $cn ? 'Credit note' : 'Invoice' ?> <?= $e($mt['invoice_no']) ?></title>
<style>
  @page { size: <?= $page ?>; margin: <?= $thermal ? '2mm' : '10mm 10mm 14mm' ?>; <?php if (!$thermal): ?>@bottom-center { content: "Page " counter(page) " of " counter(pages); font: 8pt Arial, sans-serif; color:#555; }<?php endif; ?> }
  * { box-sizing: border-box; }
  body { margin:0; color:#111; background:#fff; font-family: <?= $thermal ? "'Courier New', ui-monospace, monospace" : 'Arial, Helvetica, sans-serif' ?>; }
  .void { position:fixed; top:38%; left:0; right:0; text-align:center; font-size:90pt; color:#ddd; z-index:-1; }
  .muted { color:#555; } .r { text-align:right; } .c { text-align:center; } .b { font-weight:700; }
  table { border-collapse:collapse; width:100%; }
  <?php if (!$thermal): ?>
  body { font-size:9pt; }
  .head { display:flex; justify-content:space-between; gap:12px; border-bottom:1.5px solid #111; padding-bottom:6px; }
  .head h1 { margin:0 0 2px; font-size:15pt; } .head .t { text-align:right; } .head .t h2 { margin:0 0 2px; font-size:14pt; letter-spacing:.5px; }
  .parties { display:flex; gap:8px; margin:8px 0; } .party { flex:1; border:1px solid #999; } .party h4 { margin:0; padding:2px 6px; background:#e8e8e8; font-size:8pt; }
  .party div { padding:1px 6px; font-size:8.5pt; } .party div:last-child { padding-bottom:4px; }
  table.items th { background:#e8e8e8; font-size:7.5pt; text-align:left; padding:4px 3px; border-top:1px solid #111; border-bottom:1px solid #111; }
  table.items td { padding:3px; border-bottom:1px solid #ccc; vertical-align:top; font-size:8pt; }
  table.items th.n, table.items td.n { text-align:right; white-space:nowrap; }
  table.items thead { display: table-header-group; } table.items tr { break-inside: avoid; }
  .small { font-size:7pt; color:#555; }
  .summary { display:flex; gap:16px; margin-top:8px; break-inside: avoid; } .summary .l { flex:1.3; } .summary .rr { flex:1; }
  table.gst th, table.gst td { font-size:7.5pt; padding:2px 4px; border-bottom:1px solid #ccc; text-align:right; } table.gst th:first-child, table.gst td:first-child { text-align:left; } table.gst th { background:#e8e8e8; }
  table.tot td { padding:1.5px 0; font-size:8.5pt; } table.tot tr.g td { background:#ddd; font-weight:700; font-size:11pt; padding:4px 4px; }
  .sig { margin-top:26px; text-align:right; font-size:8.5pt; } .sig .line { display:inline-block; width:170px; border-top:1px solid #111; margin-top:34px; padding-top:2px; }
  .foot { margin-top:10px; font-size:7pt; color:#666; text-align:center; }
  <?php else: $w = $format === '58' ? '48mm' : '72mm'; $fs = $format === '58' ? '7.5pt' : '9pt'; ?>
  body { width:<?= $w ?>; font-size:<?= $fs ?>; line-height:1.25; }
  h1 { font-size:<?= $format === '58' ? '10pt' : '12pt' ?>; margin:0; text-align:center; }
  .sep { border-top:1px dashed #000; margin:3px 0; }
  .li { margin:2px 0; } .li .nm { font-weight:700; } .li .row { display:flex; justify-content:space-between; gap:4px; }
  .tt { display:flex; justify-content:space-between; gap:4px; } .tt.g { font-weight:700; font-size:<?= $format === '58' ? '9.5pt' : '11.5pt' ?>; border-top:1px solid #000; border-bottom:1px solid #000; padding:2px 0; margin:3px 0; }
  .fine { font-size:<?= $format === '58' ? '6.5pt' : '7.5pt' ?>; }
  .wrapany { display:inline-block; max-width:100%; overflow-wrap:break-word; word-break:break-word; }
  <?php endif; ?>
  .testbanner { border:1.5px dashed #000; text-align:center; font-weight:700; padding:2px 4px; margin:0 0 4px; }
  @media screen { body { margin:12px auto; <?= $thermal ? 'padding:6px; border:1px dashed #aaa;' : 'max-width:190mm;' ?> } .noprint { text-align:center; margin:8px; font-family:Arial,sans-serif; } }
  @media print { .noprint { display:none; } }
</style></head>
<body>
<div class="noprint"><button onclick="window.print()">Print</button></div>
<?php if ($d['is_void']): ?><div class="void">VOID</div><?php endif; ?>
<?php if ($test): ?><div class="testbanner">TEST PRINT — sample data, not a real invoice</div><?php endif; ?>

<?php if ($format === 'a4'): ?>
  <div class="head">
    <div>
      <h1><?= $e($s['name']) ?></h1>
      <?php if ($s['address'] !== ''): ?><div><?= $e($s['address']) ?><?= $s['pin'] !== '' ? ' - ' . $e($s['pin']) : '' ?></div><?php endif; ?>
      <?php if ($s['phone'] !== '' || $s['email'] !== ''): ?><div><?= $s['phone'] !== '' ? 'Phone: ' . $e($s['phone']) : '' ?> <?= $s['email'] !== '' ? ' Email: ' . $e($s['email']) : '' ?></div><?php endif; ?>
      <?php if ($s['gstin'] !== '' || $s['dl'] !== '' || $s['reg_no'] !== ''): ?><div><?= $s['gstin'] !== '' ? 'GSTIN: <b>' . $e($s['gstin']) . '</b>' : '' ?> <?= $s['dl'] !== '' ? ' Drug Licence: ' . $e($s['dl']) : '' ?> <?= $s['reg_no'] !== '' ? ' Reg. No: ' . $e($s['reg_no']) : '' ?></div><?php endif; ?>
      <?php if ($s['state'] !== ''): ?><div>State: <?= $e($s['state']) ?> (<?= $e($s['state_code']) ?>)</div><?php endif; ?>
    </div>
    <div class="t">
      <h2><?= strtoupper($e($d['title'])) ?><?= $d['is_void'] ? ' (VOID)' : '' ?></h2>
      <div><?= $cn ? 'Credit Note No' : 'Invoice No' ?>: <b><?= $e($mt['invoice_no']) ?></b></div>
      <div>Date: <b><?= $e($mt['date']) ?></b></div>
      <?php if ($cn && $cr): ?><div>Against invoice: <b><?= $e($cr['against']) ?></b> (<?= $e($cr['against_date']) ?>)</div><?php endif; ?>
      <?php if ($mt['due_date'] !== ''): ?><div>Due date: <b><?= $e($mt['due_date']) ?></b></div><?php endif; ?>
      <?php if ($mt['terms'] !== ''): ?><div>Terms: <?= $e($mt['terms']) ?></div><?php endif; ?>
      <?php if ($mt['place_of_supply'] !== ''): ?><div>Place of supply: <?= $e($mt['place_of_supply']) ?></div><?php endif; ?>
    </div>
  </div>
  <div class="parties">
    <div class="party"><h4><?= $cn ? 'Credit To' : 'Bill To' ?></h4>
      <div class="b"><?= $e($b['name'] !== '' ? $b['name'] : 'Walk-in customer') ?></div>
      <?php if ($b['address'] !== ''): ?><div><?= $e($b['address']) ?></div><?php endif; ?>
      <?php if ($b['state'] !== '' || $b['pin'] !== ''): ?><div><?= $e($b['state']) ?><?= $b['state_code'] !== '' ? ' (' . $e($b['state_code']) . ')' : '' ?><?= $b['pin'] !== '' ? ' - ' . $e($b['pin']) : '' ?></div><?php endif; ?>
      <?php if ($b['phone'] !== ''): ?><div>Phone: <?= $e($b['phone']) ?></div><?php endif; ?>
      <?php if ($b['gstin'] !== ''): ?><div>GSTIN: <?= $e($b['gstin']) ?></div><?php endif; ?>
      <?php if ($b['reg_no'] !== ''): ?><div>Reg. No: <?= $e($b['reg_no']) ?></div><?php endif; ?>
    </div>
    <?php if ($d['ship']): $sh = $d['ship']; ?>
    <div class="party"><h4>Ship To</h4>
      <div class="b"><?= $e($sh['name']) ?></div>
      <?php if ($sh['address'] !== ''): ?><div><?= $e($sh['address']) ?></div><?php endif; ?>
      <?php if ($sh['state'] !== '' || $sh['pin'] !== ''): ?><div><?= $e($sh['state']) ?><?= $sh['state_code'] !== '' ? ' (' . $e($sh['state_code']) . ')' : '' ?><?= $sh['pin'] !== '' ? ' - ' . $e($sh['pin']) : '' ?></div><?php endif; ?>
    </div>
    <?php endif; ?>
  </div>

  <table class="items">
    <thead><tr>
      <th>#</th><th>Description</th><th>HSN</th><?php if ($d['cols']['batch']): ?><th>Batch / Exp</th><?php endif; ?>
      <th class="n">Qty</th><?php if ($d['cols']['free']): ?><th class="n">Free</th><?php endif; ?><?php if ($d['cols']['mrp']): ?><th class="n">MRP</th><?php endif; ?>
      <th class="n">Rate</th><th class="n">Disc%</th><th class="n">Taxable</th><th class="n">GST%</th><th class="n">Amount</th>
    </tr></thead>
    <tbody>
    <?php foreach ($d['rows'] as $r): ?>
      <tr>
        <td><?= (int)$r['no'] ?></td>
        <td><b><?= $e($r['name']) ?></b><?php $sub = trim(implode(' · ', array_filter([$r['sub'], $r['pack']]))); if ($sub !== ''): ?><div class="small"><?= $e($sub) ?></div><?php endif; ?></td>
        <td><?= $e($r['hsn']) ?></td>
        <?php if ($d['cols']['batch']): ?><td><?= $e($r['batch']) ?><?= $r['expiry'] !== '' ? '<div class="small">Exp ' . $e($r['expiry']) . '</div>' : '' ?></td><?php endif; ?>
        <td class="n"><b><?= $q($r['qty']) ?></b><?= $r['qty_unit'] !== '' ? '<div class="small">' . $e($r['qty_unit']) . '</div>' : '' ?></td>
        <?php if ($d['cols']['free']): ?><td class="n"><?= $r['free'] ? $q($r['free']) : '' ?></td><?php endif; ?>
        <?php if ($d['cols']['mrp']): ?><td class="n"><?= $r['mrp'] !== null ? $m($r['mrp']) : '' ?></td><?php endif; ?>
        <td class="n"><?= $m($r['rate']) ?></td><td class="n"><?= $r['disc_pct'] > 0 ? $q($r['disc_pct']) : '' ?></td>
        <td class="n"><?= $m($r['taxable']) ?></td><td class="n"><?= $q($r['gst_pct']) ?></td><td class="n"><b><?= $m($r['total']) ?></b></td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table>

  <div class="summary">
    <div class="l">
      <table class="gst"><thead><tr><th>GST %</th><th>Taxable</th><?php if ($inter): ?><th>IGST</th><?php else: ?><th>CGST</th><th>SGST</th><?php endif; ?><th>Total tax</th></tr></thead><tbody>
        <?php foreach ($d['gst_summary'] as $g): ?><tr><td><?= $q($g['gst_pct']) ?>%</td><td><?= $m($g['taxable']) ?></td>
          <?php if ($inter): ?><td><?= $m($g['igst']) ?></td><?php else: ?><td><?= $m($g['cgst']) ?></td><td><?= $m($g['sgst']) ?></td><?php endif; ?><td><b><?= $m($g['tax']) ?></b></td></tr><?php endforeach; ?>
      </tbody></table>
      <p><span class="small"><?= $cn ? 'Amount credited in words' : 'Amount payable in words' ?></span><br><b><?= $e($d['words']) ?></b></p>
      <?php if ($cn && $cr): ?>
        <p><span class="small">Reason for return</span><br><b><?= $e($cr['reason']) ?></b><?= $cr['note'] !== '' ? ' — ' . $e($cr['note']) : '' ?></p>
        <p>Settled by: <?= $e($methodName[$cr['method']] ?? $cr['method']) ?><?= $mt['payment_ref'] !== '' ? ' &nbsp; Ref: ' . $e($mt['payment_ref']) : '' ?></p>
      <?php else: ?>
      <p>Payment: <?= $e(ucfirst($mt['payment_method'])) ?> (<?= $e($mt['payment_status']) ?>)<?= $mt['payment_ref'] !== '' ? ' &nbsp; Ref: ' . $e($mt['payment_ref']) : '' ?></p>
      <?php endif; ?>
      <?php if ($d['bank'] || $d['upi']): ?><p><span class="small b">Bank details</span><br>
        <?php foreach (($d['bank'] ?? []) as $k => $v): ?><?= $e($k) ?>: <?= $e($v) ?><br><?php endforeach; ?><?= $d['upi'] ? 'UPI: ' . $e($d['upi']) : '' ?></p><?php endif; ?>
      <?php if ($d['terms']): ?><p><span class="small b">Terms &amp; conditions</span><br><span class="small"><?= nl2br($e($d['terms'])) ?></span></p><?php endif; ?>
    </div>
    <div class="rr">
      <table class="tot">
        <tr><td>Gross amount</td><td class="r"><?= $m($t['gross']) ?></td></tr>
        <tr><td>Less: discount</td><td class="r">-<?= $m($t['discount']) ?></td></tr>
        <tr><td>Taxable amount</td><td class="r"><?= $m($t['taxable']) ?></td></tr>
        <?php if ($inter): ?><tr><td>IGST</td><td class="r"><?= $m($t['igst']) ?></td></tr>
        <?php else: ?><tr><td>CGST</td><td class="r"><?= $m($t['cgst']) ?></td></tr><tr><td>SGST</td><td class="r"><?= $m($t['sgst']) ?></td></tr><?php endif; ?>
        <?php if ($t['overall_discount'] > 0): ?><tr><td>Less: bill discount</td><td class="r">-<?= $m($t['overall_discount']) ?></td></tr><?php endif; ?>
        <?php if ($t['other'] > 0): ?><tr><td>Other charges</td><td class="r"><?= $m($t['other']) ?></td></tr><?php endif; ?>
        <?php if (abs($t['round_off']) > 0.004): ?><tr><td>Round off</td><td class="r"><?= ($t['round_off'] < 0 ? '-' : '') . $m(abs($t['round_off'])) ?></td></tr><?php endif; ?>
        <tr class="g"><td><?= $cn ? 'CREDIT NOTE TOTAL' : 'GRAND TOTAL' ?></td><td class="r">Rs. <?= $m($t['grand']) ?></td></tr>
        <?php if ($cn && $cr): ?>
          <?php if ($cr['balance_adjusted'] > 0): ?><tr><td>Set against invoice balance</td><td class="r"><?= $m($cr['balance_adjusted']) ?></td></tr><?php endif; ?>
          <?php if ($cr['refund_paid'] > 0): ?><tr><td>Refunded</td><td class="r"><?= $m($cr['refund_paid']) ?></td></tr><?php endif; ?>
          <?php if ($cr['credit_open'] > 0): ?><tr><td class="b">Open credit</td><td class="r b"><?= $m($cr['credit_open']) ?></td></tr><?php endif; ?>
        <?php else: ?>
        <tr><td>Amount paid</td><td class="r"><?= $m($t['paid']) ?></td></tr>
        <?php if ($t['balance'] > 0): ?><tr><td class="b">Balance due</td><td class="r b"><?= $m($t['balance']) ?></td></tr><?php endif; ?>
        <?php if ($t['change'] > 0): ?><tr><td>Change returned</td><td class="r"><?= $m($t['change']) ?></td></tr><?php endif; ?>
        <?php endif; ?>
      </table>
      <div class="sig">For <b><?= $e($s['name']) ?></b><br><span class="line"><?= $d['signatory']['name'] !== '' ? $e($d['signatory']['name']) . ($d['signatory']['designation'] !== '' ? ', ' . $e($d['signatory']['designation']) : '') : 'Authorized Signatory' ?></span>
        <?php if ($d['signatory']['name'] !== ''): ?><br><span class="small">Authorized Signatory</span><?php endif; ?></div>
    </div>
  </div>
  <div class="foot">This is a computer generated <?= $cn ? 'credit note' : 'invoice' ?><?= !empty($d['platform']['name']) ? ' · Generated by ' . $e($d['platform']['name']) : '' ?></div>

<?php else: /* ================= thermal ================= */ ?>
  <h1><?= $e($s['name']) ?></h1>
  <div class="c fine">
    <?php if ($s['address'] !== ''): ?><?= $e($s['address']) ?><br><?php endif; ?>
    <?php if ($s['phone'] !== ''): ?>Ph: <?= $e($s['phone']) ?><br><?php endif; ?>
    <?php if ($s['gstin'] !== ''): ?>GSTIN: <?= $e($s['gstin']) ?><br><?php endif; ?>
    <?php if ($s['dl'] !== ''): ?>DL: <?= $e($s['dl']) ?><br><?php endif; ?>
    <?php if ($s['reg_no'] !== ''): ?><span class="wrapany">Reg. No: <?= $e($s['reg_no']) ?></span><?php endif; ?>
  </div>
  <div class="sep"></div>
  <?php if ($cn): ?><div class="c b">CREDIT NOTE</div><?php endif; ?>
  <div class="tt"><span><?= $cn ? 'CN' : 'Inv' ?>: <b><?= $e($mt['invoice_no']) ?></b></span><span><?= $e($mt['date']) ?> <?= $e($mt['time']) ?></span></div>
  <?php if ($cn && $cr): ?><div class="fine">Against invoice <?= $e($cr['against']) ?> (<?= $e($cr['against_date']) ?>)</div><?php endif; ?>
  <?php if ($b['name'] !== '' || $b['phone'] !== ''): ?><div>To: <?= $e(trim($b['name'] . ' ' . $b['phone'])) ?></div><?php endif; ?>
  <?php if ($b['gstin'] !== ''): ?><div class="fine">GSTIN: <?= $e($b['gstin']) ?></div><?php endif; ?>
  <?php if ($b['reg_no'] !== ''): ?><div class="fine">Reg. No: <?= $e($b['reg_no']) ?></div><?php endif; ?>
  <div class="sep"></div>
  <?php foreach ($d['rows'] as $r): ?>
    <div class="li">
      <div class="nm"><?= $e($r['name']) ?></div>
      <?php if ($r['batch'] !== ''): ?><div class="fine">Batch <?= $e($r['batch']) ?><?= $r['expiry'] !== '' ? ' Exp ' . $e($r['expiry']) : '' ?><?= $r['hsn'] !== '' ? ' HSN ' . $e($r['hsn']) : '' ?></div><?php endif; ?>
      <div class="row"><span><?= $q($r['qty']) ?><?= $r['free'] ? '+' . $q($r['free']) . 'F' : '' ?> x <?= $m($r['rate']) ?><?= $r['disc_pct'] > 0 ? ' -' . $q($r['disc_pct']) . '%' : '' ?> <span class="fine">(GST <?= $q($r['gst_pct']) ?>%)</span></span><b><?= $m($r['total']) ?></b></div>
    </div>
  <?php endforeach; ?>
  <div class="sep"></div>
  <div class="tt"><span>Subtotal</span><span><?= $m($t['gross']) ?></span></div>
  <?php if ($t['discount'] > 0): ?><div class="tt"><span>Discount</span><span>-<?= $m($t['discount']) ?></span></div><?php endif; ?>
  <div class="tt"><span>Taxable</span><span><?= $m($t['taxable']) ?></span></div>
  <?php if ($inter): ?><div class="tt"><span>IGST</span><span><?= $m($t['igst']) ?></span></div>
  <?php else: ?><div class="tt"><span>CGST</span><span><?= $m($t['cgst']) ?></span></div><div class="tt"><span>SGST</span><span><?= $m($t['sgst']) ?></span></div><?php endif; ?>
  <?php if ($t['overall_discount'] > 0): ?><div class="tt"><span>Bill discount</span><span>-<?= $m($t['overall_discount']) ?></span></div><?php endif; ?>
  <?php if ($t['other'] > 0): ?><div class="tt"><span>Other charges</span><span><?= $m($t['other']) ?></span></div><?php endif; ?>
  <?php if (abs($t['round_off']) > 0.004): ?><div class="tt"><span>Round off</span><span><?= ($t['round_off'] < 0 ? '-' : '') . $m(abs($t['round_off'])) ?></span></div><?php endif; ?>
  <div class="tt g"><span><?= $cn ? 'CREDIT' : 'TOTAL' ?></span><span>Rs.<?= $m($t['grand']) ?></span></div>
  <div class="fine"><?= $e($d['words']) ?></div>
  <?php if ($cn && $cr): ?>
    <div class="fine">Reason: <?= $e($cr['reason']) ?></div>
    <?php if ($cr['balance_adjusted'] > 0): ?><div class="tt"><span>Set against balance</span><span><?= $m($cr['balance_adjusted']) ?></span></div><?php endif; ?>
    <?php if ($cr['refund_paid'] > 0): ?><div class="tt"><span>Refunded (<?= $e($methodName[$cr['method']] ?? $cr['method']) ?>)</span><span><?= $m($cr['refund_paid']) ?></span></div><?php endif; ?>
    <?php if ($cr['credit_open'] > 0): ?><div class="tt b"><span>Open credit</span><span><?= $m($cr['credit_open']) ?></span></div><?php endif; ?>
  <?php else: ?>
  <div class="tt"><span><?= $e(ucfirst($mt['payment_method'])) ?> paid</span><span><?= $m($t['paid']) ?></span></div>
  <?php if ($t['balance'] > 0): ?><div class="tt b"><span>Balance due</span><span><?= $m($t['balance']) ?></span></div><?php endif; ?>
  <?php if ($t['change'] > 0): ?><div class="tt"><span>Change</span><span><?= $m($t['change']) ?></span></div><?php endif; ?>
  <?php endif; ?>
  <?php if ($d['gst_summary']): ?><div class="sep"></div><div class="fine b">GST summary</div>
    <?php foreach ($d['gst_summary'] as $g): ?><div class="tt fine"><span><?= $q($g['gst_pct']) ?>% on <?= $m($g['taxable']) ?></span><span><?= $m($g['tax']) ?></span></div><?php endforeach; ?><?php endif; ?>
  <?php if ($d['upi']): ?><div class="fine c">UPI: <?= $e($d['upi']) ?></div><?php endif; ?>
  <div class="sep"></div>
  <div class="c fine"><?= $cn ? 'Goods returned. Thank you.' : 'Thank you! Get well soon.' ?></div>
<?php endif; ?>

<?php if (!empty($autoprint)): ?><script>window.addEventListener('load', function () { setTimeout(function () { window.print(); }, 250); });</script><?php endif; ?>
</body></html>
