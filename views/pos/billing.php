<?php
/**
 * The billing screen. The cart lives in the browser (public/js/billing-ui.js) so
 * every keystroke updates totals instantly and nothing is lost to a slow
 * request; the server only authoritatively prices and saves the finished bill
 * (POST /api/pos/checkout — see OfflineSync / Sale::checkout). Markup only here.
 *
 * The SAME screen opens on an existing invoice when $edit is set (route /sales/edit): lines, customer and
 * payment are loaded from the invoice, the billing type is fixed, and "Save changes" posts to /api/pos/edit.
 *
 * @var array $caps        billing entitlements (PlanLimits::billingCapabilities)
 * @var string $defaultType 'retail'|'distributor'
 * @var ?array $edit       PosEditState::build() result when editing an invoice, else null
 * @var array $print       posPrintConfig() — the saved printer setup, resolved for this plan
 * @var array $profileGaps pharmacy profile details an invoice would print but that are still empty
 */
use App\Core\Security;
use App\Models\PharmacyProfile;
$edit = $edit ?? null; $print = $print ?? []; $profileGaps = $profileGaps ?? []; $isOwner = $isOwner ?? false;
$title = ($edit ? 'Edit invoice ' . $edit['invoiceNo'] : 'New Bill') . ' — JentricPharma';
require __DIR__ . '/../layouts/header.php';

$cfg = [
    'csrf' => $csrf, 'caps' => $caps, 'defaultType' => $defaultType, 'sellerState' => $sellerState,
    'canSell' => (bool)$canCreateSale, 'states' => PharmacyProfile::STATES,
    'edit' => $edit, 'print' => ['label' => $print['label'] ?? ''],
];
$jf = JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE;
?>
<script type="application/json" id="posConfig"><?= json_encode($cfg, $jf) ?></script>
<script type="application/json" id="printConfig"><?= json_encode($print, $jf) ?></script>

<?php if (!empty($flash)): ?>
  <div class="alert alert-<?= $flash['type']==='error'?'danger':'success' ?> py-2 small mb-2"><?= Security::e($flash['msg']) ?></div>
<?php endif; ?>
<?php if ($edit): ?>
  <div class="alert alert-info d-flex flex-wrap align-items-center gap-2 py-2 small mb-2" role="status">
    <i class="bi bi-pencil-square"></i>
    <div class="flex-grow-1"><strong>Editing invoice <?= Security::e($edit['invoiceNo']) ?></strong> · <?= $edit['bill']['billingType'] === 'distributor' ? 'Distributor' : 'Retail' ?>
      <?= $edit['editCount'] > 0 ? ' · edited ' . (int)$edit['editCount'] . ' time' . ($edit['editCount'] == 1 ? '' : 's') . ' before' : '' ?>
      <span class="text-secondary">— the invoice number stays the same; every change is kept in its history and stock is reconciled once.</span></div>
    <a class="btn btn-sm btn-outline-secondary" href="/pos/receipt?id=<?= (int)$edit['saleId'] ?>">Cancel edit</a>
  </div>
<?php elseif ($profileGaps): ?>
  <div class="alert alert-warning py-2 small mb-2" role="status"><i class="bi bi-info-circle me-1"></i>Your invoices will print without your <?= Security::e(implode(', ', $profileGaps)) ?>.
    <?php if ($isOwner): ?><a href="/pharmacy/profile" class="alert-link">Complete your pharmacy profile</a> — it is used on every invoice automatically.<?php else: ?>Ask the owner to complete the pharmacy profile.<?php endif; ?></div>
<?php endif; ?>
<?php if (!$canCreateSale): ?>
  <div class="alert alert-warning py-2 small mb-2"><i class="bi bi-lock me-1"></i>Your plan doesn't include creating bills. <a href="/subscription" class="alert-link">Upgrade</a> to bill sales.</div>
<?php endif; ?>

<div class="bill" id="bill" data-type="<?= Security::e($defaultType) ?>" data-adv="<?= !empty($caps['distributor_advanced']) ? '1' : '0' ?>">

  <!-- ===== TOP BAR: billing type · customer · status ===== -->
  <div class="bill-top">
    <?php if (!empty($caps['distributor']) && !$edit): ?>
    <div class="bill-seg" role="group" aria-label="Billing type" id="typeSeg">
      <button type="button" data-type="retail" aria-pressed="<?= $defaultType==='retail'?'true':'false' ?>">Retail</button>
      <button type="button" data-type="distributor" aria-pressed="<?= $defaultType==='distributor'?'true':'false' ?>">Distributor</button>
    </div>
    <?php endif; ?>

    <div class="bill-cust">
      <i class="bi bi-person"></i>
      <input id="custInput" type="text" class="bill-cust-input" autocomplete="off" spellcheck="false"
             placeholder="Walk-in customer · search name, phone or GSTIN" aria-label="Customer">
      <input id="custReg" type="text" class="bill-cust-reg bill-dist-only" maxlength="60" autocomplete="off" spellcheck="false"
             placeholder="Pharmacy reg. no." aria-label="Buyer pharmacy registration number" title="The buyer pharmacy's registration number — printed on the invoice">
      <span id="custChip" class="bill-chip" hidden><span id="custChipText"></span><button type="button" id="custClear" aria-label="Remove customer">&times;</button></span>
      <kbd class="bill-kbd d-none d-xl-inline">F2</kbd>
      <button type="button" id="custAddBtn" class="btn btn-sm btn-outline-secondary"><i class="bi bi-plus-lg"></i> Customer</button>
      <div id="custSuggest" class="bill-suggest" role="listbox" hidden></div>
    </div>

    <div class="bill-status">
      <span id="billPill" class="pill pill-draft">Draft</span>
      <button type="button" id="netPill" class="pill pill-online" title="Connection and sync status">Online</button>
    </div>
  </div>

  <!-- quick add customer — inline, no popup -->
  <form id="custForm" class="bill-quick card-soft" hidden autocomplete="off">
    <div class="row g-2">
      <div class="col-12 col-md-4"><label class="form-label small mb-1" for="qcName">Name</label><input id="qcName" class="form-control form-control-sm" maxlength="150" placeholder="name or phone is enough"></div>
      <div class="col-6 col-md-3"><label class="form-label small mb-1" for="qcPhone">Phone</label><input id="qcPhone" class="form-control form-control-sm" inputmode="tel" maxlength="15"></div>
      <div class="col-6 col-md-3"><label class="form-label small mb-1" for="qcGst">GSTIN</label><input id="qcGst" class="form-control form-control-sm text-uppercase" maxlength="15"></div>
      <div class="col-12 col-md-2 d-flex align-items-end gap-1">
        <button class="btn btn-sm btn-primary flex-grow-1" type="submit">Save</button>
        <button class="btn btn-sm btn-outline-secondary" type="button" id="qcCancel">Cancel</button>
      </div>
      <div class="col-12 col-md-4 bill-dist-only"><label class="form-label small mb-1" for="qcState">State</label>
        <select id="qcState" class="form-select form-select-sm"><option value="">— from GSTIN —</option>
          <?php foreach (PharmacyProfile::STATES as $code => $stName): ?><option value="<?= $code ?>"><?= $code ?> — <?= Security::e($stName) ?></option><?php endforeach; ?>
        </select></div>
      <div class="col-12 col-md-4 bill-dist-only"><label class="form-label small mb-1" for="qcReg">Pharmacy registration no.</label><input id="qcReg" class="form-control form-control-sm" maxlength="60"></div>
      <div class="col-6 col-md-2 bill-dist-only"><label class="form-label small mb-1" for="qcPin">PIN</label><input id="qcPin" class="form-control form-control-sm" inputmode="numeric" maxlength="6"></div>
      <div class="col-12 col-md-6 bill-dist-only"><label class="form-label small mb-1" for="qcAddr">Address</label><input id="qcAddr" class="form-control form-control-sm" maxlength="500"></div>
      <div class="col-12"><div id="qcMsg" class="small text-danger" role="alert"></div></div>
    </div>
  </form>

  <div class="bill-main">
    <!-- ===== LEFT: search + bill lines ===== -->
    <section class="bill-left" aria-label="Bill items">
      <div class="bill-search card-soft">
        <div class="bill-search-row">
          <i class="bi bi-search"></i>
          <input id="itemInput" type="text" class="bill-search-input" autocomplete="off" spellcheck="false" autofocus
                 placeholder="Search medicine, generic, HSN or scan a barcode" aria-label="Search medicine or scan barcode"
                 role="combobox" aria-expanded="false" aria-controls="itemSuggest" aria-autocomplete="list">
          <kbd class="bill-kbd d-none d-md-inline">Ctrl K</kbd>
          <button type="button" id="camBtn" class="btn btn-sm btn-outline-secondary" title="Scan with camera"><i class="bi bi-camera"></i></button>
        </div>
        <div id="itemSuggest" class="bill-suggest" role="listbox" hidden></div>
        <div id="scanMsg" class="bill-msg" aria-live="polite"></div>
        <div id="cameraBox" class="mt-2" hidden>
          <div id="reader" style="width:100%;max-width:340px"></div>
          <button type="button" class="btn btn-sm btn-outline-danger mt-1" id="camStop">Stop camera</button>
        </div>
      </div>

      <div class="bill-table-wrap card-soft p-0">
        <table class="bill-table" aria-label="Current bill">
          <thead>
            <tr>
              <th class="c-n">#</th><th class="c-med">Medicine</th><th class="c-batch">Batch / Expiry</th>
              <th class="c-qty">Qty</th><th class="c-free col-adv">Free</th><th class="c-rate">Rate</th>
              <th class="c-mrp col-dist">MRP</th><th class="c-disc">Disc %</th><th class="c-tax">GST</th>
              <th class="c-amt">Amount</th><th class="c-x"><span class="visually-hidden">Remove</span></th>
            </tr>
          </thead>
          <tbody id="lines"></tbody>
        </table>
        <div id="emptyState" class="bill-empty">
          <i class="bi bi-upc-scan"></i>
          <div><strong><?= $edit ? 'This invoice has no items' : 'Start a sale' ?></strong></div>
          <div class="small text-secondary">Type a medicine name, or scan a barcode. <kbd class="bill-kbd">Enter</kbd> adds the top result.</div>
        </div>
      </div>
    </section>

    <!-- ===== RIGHT: summary · payment · actions ===== -->
    <aside class="bill-right" aria-label="Bill summary">
      <div id="billDone" class="bill-done" hidden></div>

      <div class="bill-sum card-soft" id="sumCard">
        <dl class="bill-rows">
          <div><dt>Subtotal</dt><dd id="sSub">₹0.00</dd></div>
          <div><dt>Item discount</dt><dd id="sDisc">−₹0.00</dd></div>
          <div><dt>Taxable amount</dt><dd id="sTaxable">₹0.00</dd></div>
          <div class="tax-intra"><dt>CGST</dt><dd id="sCgst">₹0.00</dd></div>
          <div class="tax-intra"><dt>SGST</dt><dd id="sSgst">₹0.00</dd></div>
          <div class="tax-inter" hidden><dt>IGST</dt><dd id="sIgst">₹0.00</dd></div>
          <div class="row-input"><dt><label for="odPct">Overall discount</label></dt>
            <dd><input id="odPct" type="number" min="0" max="100" step="0.5" inputmode="decimal" class="bill-num"> %<span id="sOd" class="ms-2 text-secondary"></span></dd></div>
          <div class="row-input bill-dist-only"><dt><label for="otherCh">Other charges</label></dt>
            <dd>₹ <input id="otherCh" type="number" min="0" step="0.01" inputmode="decimal" class="bill-num bill-num-w" title="Freight / packing — added as entered, no GST applied"></dd></div>
          <div id="rowRound" class="bill-dist-only" hidden><dt>Round off</dt><dd id="sRound">₹0.00</dd></div>
        </dl>
        <div class="bill-grand"><span>Grand total</span><strong id="sGrand">₹0.00</strong></div>
        <div id="sWords" class="bill-words bill-dist-only"></div>

        <div class="bill-pay">
          <div class="bill-pay-methods" role="group" aria-label="Payment method" id="payMethods">
            <button type="button" data-m="cash" aria-pressed="true"><i class="bi bi-cash-coin"></i> Cash</button>
            <button type="button" data-m="upi" aria-pressed="false"><i class="bi bi-phone"></i> UPI</button>
            <button type="button" data-m="card" aria-pressed="false"><i class="bi bi-credit-card"></i> Card</button>
            <button type="button" data-m="split" aria-pressed="false">Split</button>
          </div>
          <div class="bill-recv">
            <label for="recvInput">Received <kbd class="bill-kbd d-none d-xl-inline">F4</kbd></label>
            <div class="input-group input-group-sm">
              <span class="input-group-text">₹</span>
              <input id="recvInput" type="number" min="0" step="0.01" inputmode="decimal" class="form-control text-end fw-semibold">
              <button type="button" class="btn btn-outline-secondary" id="recvExact" title="Set received = total">Exact</button>
            </div>
          </div>
          <div id="payResult" class="bill-payres" aria-live="polite"></div>
          <input id="payRef" class="form-control form-control-sm mt-1" placeholder="UPI / card reference (optional)" maxlength="80" hidden>
        </div>

        <details id="distMore" class="bill-more bill-dist-only">
          <summary>More invoice details</summary>
          <div class="row g-2 mt-1 bill-adv-only">
            <div class="col-6"><label class="form-label small mb-1" for="dueDate">Due date</label><input id="dueDate" type="date" class="form-control form-control-sm"></div>
            <div class="col-6"><label class="form-label small mb-1" for="terms">Payment terms</label><input id="terms" class="form-control form-control-sm" maxlength="160" placeholder="e.g. Net 30"></div>
            <div class="col-12"><label class="form-label small mb-1" for="shipName">Ship to (if different)</label><input id="shipName" class="form-control form-control-sm" maxlength="150" placeholder="Name"></div>
            <div class="col-12"><input id="shipAddr" class="form-control form-control-sm" maxlength="500" placeholder="Address"></div>
            <div class="col-7"><select id="shipState" class="form-select form-select-sm"><option value="">State</option>
              <?php foreach (PharmacyProfile::STATES as $code => $stName): ?><option value="<?= $code ?>"><?= $code ?> — <?= Security::e($stName) ?></option><?php endforeach; ?></select></div>
            <div class="col-5"><input id="shipPin" class="form-control form-control-sm" inputmode="numeric" maxlength="6" placeholder="PIN"></div>
          </div>
        </details>

        <div id="issues" class="bill-issues" role="alert" aria-live="assertive"></div>
      </div>

      <div class="bill-actions">
        <button type="button" id="completeBtn" class="btn btn-primary bill-complete">
          <span id="completeLbl"><i class="bi bi-check2-circle me-1"></i><?= $edit ? 'Save changes' : 'Complete sale' ?></span>
          <kbd class="bill-kbd d-none d-md-inline">Ctrl+Enter</kbd>
        </button>
        <button type="button" id="clearBtn" class="btn btn-outline-secondary" title="Clear this sale">Clear</button>
      </div>
      <label class="bill-auto small text-secondary"><input type="checkbox" id="autoPrint"> Print automatically after saving</label>
      <div class="bill-auto small"><a href="/settings/printing" class="text-secondary"><i class="bi bi-printer me-1"></i>Printer settings</a></div>
    </aside>
  </div>

  <!-- offline / sync queue -->
  <details id="queuePanel" class="bill-queue card-soft" hidden>
    <summary><i class="bi bi-cloud-arrow-up me-1"></i><span id="queueTitle">Sales on this device</span></summary>
    <div id="queueList" class="mt-2"></div>
  </details>

  <div id="toast" class="bill-toast" role="status" aria-live="polite" hidden></div>
</div>

<script defer src="<?= asset('/js/barcode-tool.js') ?>"></script>
<script defer src="<?= asset('/js/billing-engine.js') ?>"></script>
<script defer src="<?= asset('/js/billing-core.js') ?>"></script>
<script defer src="<?= asset('/js/print-prefs.js') ?>"></script>
<script defer src="<?= asset('/js/billing-ui.js') ?>"></script>

<?php require __DIR__ . '/../layouts/footer.php'; ?>
