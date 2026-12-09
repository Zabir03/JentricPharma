<?php use App\Core\Security; $title='Receipt '.($sale['invoice_no']??'');
require __DIR__ . '/../layouts/header.php'; ?>

<?php
  $isVoid = ($sale['status'] ?? 'completed') === 'void';
  $isDistSale = ($sale['billing_type'] ?? 'retail') === 'distributor';
  $caps = $caps ?? []; $returns = $returns ?? []; $editHistory = $editHistory ?? []; $print = $print ?? [];
  $rs = $sale['return_status'] ?? 'none';
  $canEditNow = !$isVoid && !empty($canEditInvoice) && $rs === 'none';
  $canReturnNow = !$isVoid && !empty($canReturn) && $rs !== 'full';
  $jf = JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE;
  $platformContact = trim(implode('  ·  ', array_filter([$supEmail ?? '', $supPhone ?? ''])));
?>
<script type="application/json" id="printConfig"><?= json_encode($print, $jf) ?></script>

<div class="page-head d-flex flex-wrap justify-content-between align-items-center gap-2">
  <div>
    <h1 class="h4 mb-1">Invoice <?= Security::e($sale['invoice_no']) ?>
      <?php if ($isVoid): ?><span class="badge badge-suspended">Void</span><?php endif; ?>
      <?php if ($rs === 'partial'): ?><span class="badge bg-warning-subtle text-warning-emphasis">Partly returned</span><?php elseif ($rs === 'full'): ?><span class="badge bg-warning-subtle text-warning-emphasis">Fully returned</span><?php endif; ?>
      <?php if ($isDistSale): ?><span class="badge bg-secondary-subtle text-secondary-emphasis">Distributor</span><?php endif; ?></h1>
    <p class="text-secondary mb-0"><?= Security::e(date('d M Y, g:i A', strtotime($sale['created_at']))) ?> · <?= !empty($sale['customer_name']) ? Security::e($sale['customer_name']) : 'Walk-in' ?> · ₹<?= number_format((float)$sale['grand_total'], 2) ?></p>
  </div>
  <div class="d-flex gap-2 flex-wrap">
    <a href="/pos" class="btn btn-sm btn-primary"><i class="bi bi-plus-lg me-1"></i>New bill</a>
    <div class="btn-group">
      <button type="button" class="btn btn-sm btn-outline-secondary" id="rcPrint"><i class="bi bi-printer me-1"></i>Reprint</button>
      <select id="rcFmt" class="form-select form-select-sm" aria-label="Print once in another format" style="max-width:150px">
        <option value="">Other format…</option><option value="a4">A4 invoice</option>
        <?php if (!empty($caps['thermal'])): ?><option value="80">Thermal 80 mm</option><option value="58">Thermal 58 mm</option><?php endif; ?>
      </select>
    </div>
    <a href="/pos/invoice?id=<?= (int)$sale['id'] ?>" target="_blank" class="btn btn-sm btn-outline-secondary"><i class="bi bi-file-pdf me-1"></i>PDF</a>
    <?php if (!empty($canWhatsApp) && !empty($waLink)): ?>
      <a href="<?= Security::e($waLink) ?>" target="_blank" class="btn btn-sm btn-success" id="waShareBtn"
         data-pdf-url="<?= Security::e($waPdfUrl) ?>"
         data-filename="Invoice-<?= Security::e(preg_replace('/[^A-Za-z0-9\-]/', '', $sale['invoice_no'])) ?>.pdf"
         data-share-text="<?= Security::e($waShareText) ?>"><i class="bi bi-whatsapp me-1"></i>WhatsApp</a>
    <?php endif; ?>
    <a href="/prescriptions/upload?sale_id=<?= (int)$sale['id'] ?>" class="btn btn-sm btn-outline-secondary"><i class="bi bi-paperclip me-1"></i>Attach Rx</a>
    <?php if ($canEditNow): ?>
      <a href="/sales/edit?id=<?= (int)$sale['id'] ?>" class="btn btn-sm btn-outline-secondary"><i class="bi bi-pencil-square me-1"></i>Edit invoice</a>
    <?php endif; ?>
    <?php if ($canReturnNow): ?>
      <a href="/sales/return?id=<?= (int)$sale['id'] ?>" class="btn btn-sm btn-outline-secondary"><i class="bi bi-arrow-return-left me-1"></i>Return</a>
    <?php endif; ?>
    <?php if (!$isVoid && $rs === 'none' && $auth->hasRole('pharmacy_owner')): ?>
      <form method="post" action="/sales/void" onsubmit="return confirm('Void invoice <?= Security::e(addslashes($sale['invoice_no'])) ?>? This restores the sold stock and cannot be undone.')">
        <input type="hidden" name="_csrf" value="<?= Security::e(Security::csrfToken()) ?>">
        <input type="hidden" name="id" value="<?= (int)$sale['id'] ?>">
        <input type="hidden" name="back" value="/pos/receipt?id=<?= (int)$sale['id'] ?>">
        <button class="btn btn-sm btn-outline-danger"><i class="bi bi-x-circle me-1"></i>Void sale</button>
      </form>
    <?php endif; ?>
  </div>
</div>
<?php if (!empty($flash)): ?><div class="alert alert-<?= $flash['type'] === 'error' ? 'danger' : 'success' ?> py-2 small mt-3 d-print-none"><?= Security::e($flash['msg']) ?></div><?php endif; ?>
<?php if (!empty($sale['edited_at'])): ?>
  <p class="text-secondary small mb-0 d-print-none"><i class="bi bi-clock-history me-1"></i>Last edited <?= Security::e(date('d M Y, H:i', strtotime($sale['edited_at']))) ?><?= (int)($sale['edit_count'] ?? 0) > 1 ? ' (' . (int)$sale['edit_count'] . ' edits)' : '' ?> — <a href="#editHistory">see what changed</a>.</p>
<?php endif; ?>
<?php if ($returns): ?>
  <div class="alert alert-warning py-2 small mt-2 mb-0 d-print-none"><i class="bi bi-arrow-return-left me-1"></i>₹<?= number_format((float)$sale['returned_total'], 2) ?> of this invoice has been returned
    (<?= Security::e(implode(', ', array_map(fn($r) => $r['return_no'], $returns))) ?>) — the invoice below is the original, unchanged. Editing and voiding are closed once a return exists.</div>
<?php endif; ?>

<div class="invoice-doc mt-3" id="invoiceDoc">
  <div class="invoice-doc-header">
    <div class="invoice-brand">
      <div class="invoice-brand-name"><?= Security::e($pharmacy['name'] ?? 'Pharmacy') ?></div>
    </div>
    <div class="invoice-title-block">
      <div class="invoice-title">Tax Invoice<?php if ($isVoid): ?><span class="badge-void">Void</span><?php endif; ?></div>
      <div class="invoice-number">Invoice <?= Security::e($sale['invoice_no']) ?></div>
    </div>
  </div>
  <hr class="invoice-doc-divider">

  <div class="invoice-cards">
    <div class="invoice-card">
      <div class="invoice-card-label">Billed by</div>
      <?php $addrLine = implode(', ', array_filter([trim((string)($pharmacy['address'] ?? '')), trim((string)($pharmacy['city'] ?? ''))], fn($v) => $v !== '')) . (!empty($pharmacy['pin_code']) ? ' - ' . $pharmacy['pin_code'] : ''); ?>
      <?php if (trim($addrLine, ' ,-') !== ''): ?><div class="invoice-card-line"><?= Security::e(trim($addrLine, ' ,-')) ?></div><?php endif; ?>
      <?php if (!empty($pharmacy['state_name'])): ?><div class="invoice-card-line">State: <?= Security::e($pharmacy['state_name']) ?><?= !empty($pharmacy['state_code']) ? ' (' . Security::e($pharmacy['state_code']) . ')' : '' ?></div><?php endif; ?>
      <?php if (!empty($pharmacy['phone'])): ?><div class="invoice-card-line">Phone: <?= Security::e($pharmacy['phone']) ?></div><?php endif; ?>
      <?php if (!empty($pharmacy['email'])): ?><div class="invoice-card-line">Email: <?= Security::e($pharmacy['email']) ?></div><?php endif; ?>
      <?php if (!empty($pharmacy['gst_number'])): ?><div class="invoice-card-line">GSTIN: <?= Security::e($pharmacy['gst_number']) ?></div><?php endif; ?>
      <?php if (!empty($pharmacy['registration_number'])): ?><div class="invoice-card-line">Reg. No: <?= Security::e($pharmacy['registration_number']) ?></div><?php endif; ?>
      <?php if (!empty($pharmacy['drug_licence_no'])): ?><div class="invoice-card-line">Drug Licence No: <?= Security::e($pharmacy['drug_licence_no']) ?></div><?php endif; ?>
    </div>
    <div class="invoice-card invoice-card-alt">
      <div class="invoice-card-label">Invoice details</div>
      <div class="invoice-meta-row"><span>Invoice No</span><strong><?= Security::e($sale['invoice_no']) ?></strong></div>
      <div class="invoice-meta-row"><span>Invoice Date</span><strong><?= Security::e(date('d M Y, H:i', strtotime($sale['created_at']))) ?></strong></div>
      <?php if (!empty($sale['customer_name'])): ?><div class="invoice-meta-row"><span>Customer</span><strong><?= Security::e($sale['customer_name']) ?></strong></div><?php endif; ?>
      <?php if (!empty($sale['customer_phone'])): ?><div class="invoice-meta-row"><span>Contact</span><strong><?= Security::e($sale['customer_phone']) ?></strong></div><?php endif; ?>
      <?php if (!empty($sale['customer_address'])): ?><div class="invoice-meta-row"><span>Address</span><strong><?= Security::e($sale['customer_address']) ?></strong></div><?php endif; ?>
      <?php if (!empty($sale['customer_gst_number'])): ?><div class="invoice-meta-row"><span>Customer GSTIN</span><strong><?= Security::e($sale['customer_gst_number']) ?></strong></div><?php endif; ?>
      <?php if (!empty($sale['customer_registration_no'])): ?><div class="invoice-meta-row"><span>Customer Reg. No</span><strong><?= Security::e($sale['customer_registration_no']) ?></strong></div><?php endif; ?>
      <?php if (!empty($sale['place_of_supply_state_code'])): ?><div class="invoice-meta-row"><span>Place of Supply</span><strong><?= Security::e(\App\Models\PharmacyProfile::STATES[$sale['place_of_supply_state_code']] ?? $sale['place_of_supply_state_code']) ?></strong></div><?php endif; ?>
      <?php if (!empty($sale['payment_method'])): ?><div class="invoice-meta-row"><span>Payment Method</span><strong><?= Security::e(strtoupper($sale['payment_method'])) ?></strong></div><?php endif; ?>
    </div>
  </div>

  <div class="table-responsive">
    <table class="table invoice-table mb-0">
      <thead><tr><th>#</th><th>Item</th><th>HSN</th><th class="text-end">Qty</th><th class="text-end">Price</th><th class="text-end">Disc%</th><th class="text-end">GST%</th><th class="text-end">Net</th></tr></thead>
      <tbody>
        <?php foreach ($sale['items'] as $i => $it): ?>
        <tr>
          <td class="text-secondary"><?= (int)$i + 1 ?></td>
          <td><?= Security::e($it['medicine_name']) ?>
            <?php if (!empty($it['batch_no'])): ?><div class="small text-secondary">Batch <?= Security::e($it['batch_no']) ?><?= !empty($it['expiry_date']) ? ' · Exp ' . Security::e(date('m/y', strtotime($it['expiry_date']))) : '' ?></div><?php endif; ?>
            <?php if ((int)($it['free_qty_units'] ?? 0) > 0): ?><div class="small text-secondary">+ <?= (int)$it['free_qty_units'] ?> free</div><?php endif; ?></td>
          <td class="text-secondary"><?= !empty($it['hsn_code']) ? Security::e($it['hsn_code']) : '—' ?></td>
          <td class="text-end"><?= (int)$it['qty_units'] ?></td>
          <td class="text-end">₹<?= number_format((float)$it['unit_price'],2) ?></td>
          <td class="text-end"><?= (float)$it['discount_pct']>0 ? rtrim(rtrim(number_format($it['discount_pct'],2),'0'),'.').'%' : '—' ?></td>
          <td class="text-end"><?= (float)$it['gst_pct']>0 ? rtrim(rtrim(number_format($it['gst_pct'],2),'0'),'.').'%' : '—' ?></td>
          <td class="text-end fw-semibold">₹<?= number_format((float)$it['line_total'],2) ?></td>
        </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>

  <?php
    // Sums the actual per-line snapshot (same source as InvoiceData) —
    // never both CGST/SGST and IGST, never re-derived from gst_total/2,
    // and falls back to a single combined "GST" row for any sale that
    // predates this split.
    $cgstSum = array_sum(array_column($sale['items'], 'cgst_amt'));
    $sgstSum = array_sum(array_column($sale['items'], 'sgst_amt'));
    $igstSum = array_sum(array_column($sale['items'], 'igst_amt'));
  ?>
  <div class="invoice-totals">
    <div class="invoice-totals-inner">
      <div class="invoice-total-row"><span>Subtotal</span><span>₹<?= number_format((float)$sale['subtotal'],2) ?></span></div>
      <?php if ((float)$sale['discount_total'] > 0): ?>
        <div class="invoice-total-row"><span>Item discount</span><span>− ₹<?= number_format((float)$sale['discount_total'],2) ?></span></div>
      <?php endif; ?>
      <?php if ($cgstSum > 0 || $sgstSum > 0): ?>
        <div class="invoice-total-row"><span>CGST</span><span>₹<?= number_format($cgstSum,2) ?></span></div>
        <div class="invoice-total-row"><span>SGST</span><span>₹<?= number_format($sgstSum,2) ?></span></div>
      <?php elseif ($igstSum > 0): ?>
        <div class="invoice-total-row"><span>IGST</span><span>₹<?= number_format($igstSum,2) ?></span></div>
      <?php else: ?>
        <div class="invoice-total-row"><span>GST</span><span>₹<?= number_format((float)$sale['gst_total'],2) ?></span></div>
      <?php endif; ?>
      <?php if ((float)($sale['overall_discount_amt'] ?? 0) > 0): ?>
        <div class="invoice-total-row"><span>Overall discount (<?= rtrim(rtrim(number_format((float)$sale['overall_discount_pct'],2),'0'),'.') ?>%)</span><span>− ₹<?= number_format((float)$sale['overall_discount_amt'],2) ?></span></div>
      <?php endif; ?>
      <?php if ((float)($sale['other_charges'] ?? 0) > 0): ?>
        <div class="invoice-total-row"><span>Other charges</span><span>₹<?= number_format((float)$sale['other_charges'],2) ?></span></div>
      <?php endif; ?>
      <?php if (abs((float)($sale['round_off'] ?? 0)) > 0.004): ?>
        <div class="invoice-total-row"><span>Round off</span><span><?= (float)$sale['round_off'] < 0 ? '−' : '+' ?> ₹<?= number_format(abs((float)$sale['round_off']),2) ?></span></div>
      <?php endif; ?>
      <div class="invoice-grand-total"><span>Grand Total</span><span>₹<?= number_format((float)$sale['grand_total'],2) ?></span></div>
      <div class="invoice-total-row small"><span>Paid (<?= Security::e(strtoupper($sale['payment_method'])) ?>)</span><span>₹<?= number_format((float)$sale['amount_paid'],2) ?></span></div>
      <div class="invoice-total-row small"><span>Change</span><span>₹<?= number_format((float)$sale['change_due'],2) ?></span></div>
      <?php if ((float)($sale['balance_due'] ?? 0) > 0): ?>
        <div class="invoice-total-row fw-bold"><span>Balance due (<?= Security::e($sale['payment_status']) ?><?= !empty($sale['due_date']) ? ', by ' . Security::e(date('d M Y', strtotime($sale['due_date']))) : '' ?>)</span><span>₹<?= number_format((float)$sale['balance_due'],2) ?></span></div>
      <?php endif; ?>
    </div>
  </div>

  <div class="invoice-footer">
    <p class="mb-1">Thank you for your purchase. Get well soon.</p>
    <?php
      $footerBits = array_filter([$pharmacy['name'] ?? '', $pharmacy['phone'] ?? '']);
    ?>
    <?php if ($footerBits): ?><p class="mb-0 invoice-footer-fine"><?= Security::e(implode('  ·  ', $footerBits)) ?></p><?php endif; ?>
    <p class="mb-0 invoice-footer-credit">Generated via <?= Security::e($appName ?? 'JentricPharma') ?><?= $platformContact !== '' ? '  ·  '.Security::e($platformContact) : '' ?></p>
  </div>
</div>

<?php if ($returns): ?>
<div class="card-soft mt-3 d-print-none" id="returnsList">
  <p class="small fw-semibold mb-2"><i class="bi bi-arrow-return-left me-1"></i>Returns against this invoice</p>
  <div class="table-responsive"><table class="table table-sm align-middle mb-0">
    <thead><tr><th>Credit note</th><th>Date</th><th>Reason</th><th class="text-end">Value</th><th>Settled</th><th></th></tr></thead><tbody>
    <?php foreach ($returns as $r): ?>
      <tr><td class="fw-semibold"><?= Security::e($r['return_no']) ?></td>
        <td class="small"><?= Security::e(date('d M Y, g:i A', strtotime($r['created_at']))) ?></td>
        <td class="small"><?= Security::e(\App\Models\SaleReturn::REASONS[$r['reason_code']] ?? $r['reason_code']) ?></td>
        <td class="text-end">₹<?= number_format((float)$r['refund_total'], 2) ?></td>
        <td class="small"><?php
          $bits = [];
          if ((float)$r['balance_adjusted'] > 0) $bits[] = '₹' . number_format((float)$r['balance_adjusted'], 2) . ' off the balance';
          if ((float)$r['refund_paid'] > 0) $bits[] = '₹' . number_format((float)$r['refund_paid'], 2) . ' ' . Security::e(strtolower(\App\Models\SaleReturn::METHODS[$r['refund_method']] ?? $r['refund_method'])) . ' refund';
          if ((float)$r['credit_open'] > 0) $bits[] = '₹' . number_format((float)$r['credit_open'], 2) . ' open credit';
          echo implode(' · ', $bits) ?: '—'; ?></td>
        <td class="text-end"><a href="/returns/view?id=<?= (int)$r['id'] ?>" class="btn btn-sm btn-outline-secondary"><i class="bi bi-eye"></i></a></td></tr>
    <?php endforeach; ?></tbody></table></div>
</div>
<?php endif; ?>

<?php if ($editHistory): ?>
<div class="card-soft mt-3 d-print-none" id="editHistory">
  <p class="small fw-semibold mb-2"><i class="bi bi-clock-history me-1"></i>Edit history <span class="text-secondary fw-normal">— the invoice as it was before each edit</span></p>
  <?php foreach ($editHistory as $h): $b = $h['before']; ?>
    <details class="mb-1">
      <summary class="small">Edit #<?= (int)$h['edit_no'] ?> · <?= Security::e(date('d M Y, g:i A', strtotime($h['edited_at']))) ?><?= $h['editor_name'] ? ' · ' . Security::e($h['editor_name']) : '' ?> ·
        ₹<?= number_format((float)$h['grand_before'], 2) ?> → ₹<?= number_format((float)$h['grand_after'], 2) ?></summary>
      <div class="small text-secondary ps-3 pt-1">
        Before: <?= Security::e(($b['sale']['customer_name'] ?? '') !== '' ? $b['sale']['customer_name'] : 'Walk-in') ?>
        · paid ₹<?= number_format((float)($b['sale']['amount_paid'] ?? 0), 2) ?> (<?= Security::e((string)($b['sale']['payment_method'] ?? '')) ?>)
        <ul class="mb-1 mt-1"><?php foreach (($b['items'] ?? []) as $bi): ?>
          <li><?= Security::e($bi['medicine_name']) ?> — <?= (int)$bi['qty_units'] ?><?= (int)($bi['free_qty_units'] ?? 0) > 0 ? ' + ' . (int)$bi['free_qty_units'] . ' free' : '' ?> units<?= !empty($bi['batch_no']) ? ', batch ' . Security::e($bi['batch_no']) : '' ?> · ₹<?= number_format((float)$bi['line_total'], 2) ?></li>
        <?php endforeach; ?></ul>
      </div>
    </details>
  <?php endforeach; ?>
</div>
<?php endif; ?>

<?php if (!empty($prescriptions)): ?>
<div class="card-soft mt-3" style="max-width:480px">
  <p class="small fw-semibold mb-2"><i class="bi bi-paperclip me-1"></i>Linked prescriptions</p>
  <?php foreach ($prescriptions as $rx): ?>
    <a href="/prescriptions/file?id=<?= (int)$rx['id'] ?>" target="_blank" class="d-block small text-decoration-none mb-1">
      <i class="bi <?= ($rx['mime_type']??'')==='application/pdf'?'bi-file-pdf':'bi-file-image' ?> me-1"></i>
      <?= App\Core\Security::e($rx['original_name'] ?? 'file') ?>
    </a>
  <?php endforeach; ?>
</div>
<?php endif; ?>

<?php if (!empty($canWhatsApp) && !empty($waLink)): ?>
<script>
(function(){
  // Progressive enhancement: where the browser/device supports the Web
  // Share API with file attachments (most modern mobile browsers), share
  // the actual invoice PDF bytes so the customer receives the file itself
  // in the WhatsApp chat, not just a link. Everywhere else (most desktop
  // browsers), the button's normal href still opens the wa.me link with a
  // text message (which now points to the public /invoice/public link
  // rather than the old staff-only one, so it works for the customer too).
  var btn = document.getElementById('waShareBtn');
  if (!btn || !navigator.canShare || !navigator.share) return;

  btn.addEventListener('click', function (e) {
    e.preventDefault();
    var pdfUrl = btn.getAttribute('data-pdf-url');
    var filename = btn.getAttribute('data-filename');
    var text = btn.getAttribute('data-share-text') || '';
    var fallback = btn.getAttribute('href');

    fetch(pdfUrl, { credentials: 'same-origin' })
      .then(function (res) { if (!res.ok) throw new Error('pdf fetch failed'); return res.blob(); })
      .then(function (blob) {
        var file = new File([blob], filename, { type: 'application/pdf' });
        if (!navigator.canShare({ files: [file] })) throw new Error('file share unsupported');
        return navigator.share({ files: [file], title: filename, text: text });
      })
      .catch(function (err) {
        if (err && err.name === 'AbortError') return; // user closed the share sheet — no-op
        window.open(fallback, '_blank');
      });
  });
})();
</script>
<?php endif; ?>

<script defer src="<?= asset('/js/print-prefs.js') ?>"></script>
<script>
window.addEventListener('DOMContentLoaded', function () {
  var id = <?= (int)$sale['id'] ?>, type = <?= json_encode($isDistSale ? 'distributor' : 'retail') ?>;
  var reprint = document.getElementById('rcPrint'), fmt = document.getElementById('rcFmt');
  if (reprint) reprint.onclick = function () { PrintPrefs.print('sale', id, { type: type }); };
  if (fmt) fmt.onchange = function () { var f = this.value; this.value = ''; if (f) PrintPrefs.print('sale', id, { type: type, format: f }); };
});
</script>
<?php if (!empty($_GET['autoprint'])): ?><script>window.addEventListener('load', function () { setTimeout(function () { window.print(); }, 300); });</script><?php endif; ?>

<?php require __DIR__ . '/../layouts/footer.php'; ?>
