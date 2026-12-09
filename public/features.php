<?php
/**
 * JentricPharma — Features page (STANDALONE). See public/landing.php for
 * the shared-file contract; this page follows the exact same pattern.
 */
require __DIR__ . '/../views/marketing/_bootstrap.php';

$currentPage = 'features';
$pageTitle = $appName . ' Features | Pharmacy Billing, Inventory & Stock Management Software';
$pageDescription = 'Explore every ' . $appName . ' feature: POS billing with GST invoices, medicine and batch inventory, expiry tracking, barcode scanning, purchases, suppliers, staff roles, and sales and profit reports.';
$pageKeywords = 'pharmacy software features, pharmacy billing software, pharmacy inventory management software, medicine batch tracking, pharmacy expiry management, pharmacy barcode scanning, pharmacy purchase management, pharmacy sales reports';
$canonicalPath = '/features';
$includeSoftwareSchema = false;
$includeFaqSchema = false;
?>
<!doctype html>
<html lang="en">
<head>
<?php require __DIR__ . '/../views/marketing/_headmeta.php'; ?>
<!-- Google tag (gtag.js) -->
<script async src="https://www.googletagmanager.com/gtag/js?id=AW-18447532124"></script>
<script>
  window.dataLayer = window.dataLayer || [];
  function gtag(){dataLayer.push(arguments);}
  gtag('js', new Date());

  gtag('config', 'AW-18447532124');
</script>
<script async src="https://pagead2.googlesyndication.com/pagead/js/adsbygoogle.js?client=ca-pub-5342575041320402"
     crossorigin="anonymous"></script>
</head>
<body>

<?php require __DIR__ . '/../views/marketing/_nav.php'; ?>

<main>

<!-- FEATURES -->
<section id="features">
  <div class="wrap">
    <div class="sec-head reveal">
      <span class="eyebrow"><i class="bi bi-grid-1x2" aria-hidden="true"></i> Everything included</span>
      <h1>Pharmacy Software Features for Everyday Operations</h1>
      <p>From the front counter to the back office, billing, stock, suppliers, customers, staff, and reports work together in one practical pharmacy management system.</p>
    </div>
    <div class="feat-grid">
      <?php
      $features = [
        ['bi-bag-check','Pharmacy billing and GST invoices','Create bills quickly with cart-based POS billing, per-line discounts, automatic GST calculation, and change calculation. Sell full strips or single tablets.'],
        ['bi-upc-scan','Pharmacy barcode scanning','Scan with a USB/Bluetooth scanner or your phone camera when adding medicines and checking out customers.'],
        ['bi-box-seam','Medicine and batch inventory','Keep medicine stock organized in base units with batch numbers and expiry dates. Oldest stock sells first (FEFO).'],
        ['bi-bell','Expiry and low-stock management','See low-stock medicines, upcoming expiries, and expired batches early so you can act before stock becomes a loss.'],
        ['bi-receipt','GST invoices &amp; WhatsApp sharing','Professional, GST-compliant PDF invoices for every sale, shareable to customers on WhatsApp in one tap.'],
        ['bi-clock-history','Sales history','Search and reopen any past invoice by number, customer, or date range.'],
        ['bi-people','Staff roles &amp; permissions','Add staff and grant access area by area — POS, inventory, or purchases. Reports stay owner-only.'],
        ['bi-truck','Supplier and purchase management','Record purchases, manage supplier details, and keep pharmacy stock in sync automatically as purchases are received.'],
        ['bi-graph-up-arrow','Pharmacy sales and profit reports','See daily and monthly sales, profit, and top medicines by margin. Cost is captured at sale time for clearer results.'],
        ['bi-file-medical','Digital prescription storage','Attach and securely store prescriptions against a sale or customer.'],
        ['bi-shield-lock','Secure multi-branch data','Each pharmacy\'s data is fully isolated. Email verification, role-based access, and audit logging.'],
        ['bi-phone','Works on any device','Responsive interface with light &amp; dark themes — counter desktop or phone in hand.'],
      ];
      foreach ($features as $f): ?>
        <div class="feat reveal">
          <div class="ic"><i class="bi <?= $f[0] ?>" aria-hidden="true"></i></div>
          <h3><?= $f[1] ?></h3>
          <p><?= $f[2] ?></p>
        </div>
      <?php endforeach; ?>
    </div>
  </div>
</section>

<!-- INVENTORY -->
<section id="inventory" class="alt">
  <div class="wrap">
    <article class="topic reveal">
      <div class="topic-copy">
        <span class="eyebrow"><i class="bi bi-box-seam" aria-hidden="true"></i> Pharmacy inventory</span>
        <h2>Simple Pharmacy Inventory Management</h2>
        <p>Every medicine record carries the details that matter for day-to-day inventory work: current stock level, batch and expiry information, and where that stock came from. Purchases and sales adjust quantities automatically, so your pharmacy stock view stays useful and current.</p>
        <ul>
          <li><i class="bi bi-check2" aria-hidden="true"></i> Stock levels updated automatically by every sale, purchase, and manual adjustment</li>
          <li><i class="bi bi-check2" aria-hidden="true"></i> Batch and expiry information attached to each stock entry</li>
          <li><i class="bi bi-check2" aria-hidden="true"></i> A complete stock movement history for each medicine — purchases, sales, and adjustments</li>
          <li><i class="bi bi-check2" aria-hidden="true"></i> Low-stock alerts so reordering happens before you run out</li>
        </ul>
      </div>
      <div class="topic-visual">
        <div class="mock" role="img" aria-label="Illustrative example of the inventory screen listing medicines with stock quantity and status">
          <div class="mock-top"><span class="dot"></span><span class="dot"></span><span class="dot"></span><span style="margin-left:auto;font-size:.78rem;color:var(--muted);font-family:Sora">Inventory</span></div>
          <div class="mock-body">
            <div class="mrow"><span>Paracetamol 500mg — 240 units</span><span class="pill pill-ok">In stock</span></div>
            <div class="mrow"><span>Azithromycin 500mg — 14 units</span><span class="pill pill-low">Low stock</span></div>
            <div class="mrow"><span>Insulin Glargine — 32 units</span><span class="pill pill-ok">In stock</span></div>
            <div class="mrow"><span>Cough Syrup 100ml — 5 units</span><span class="pill pill-low">Low stock</span></div>
          </div>
        </div>
      </div>
    </article>
  </div>
</section>

<!-- MEDICINES -->
<section id="medicines">
  <div class="wrap">
    <article class="topic rev reveal">
      <div class="topic-copy">
        <span class="eyebrow"><i class="bi bi-capsule" aria-hidden="true"></i> Medicine management</span>
        <h2>Manage Medicines and Stock Easily</h2>
        <p>Each medicine record can hold the fields a pharmacy actually needs to buy and sell it correctly: name, brand and generic information, category, unit of measure, purchase price, selling price, and applicable GST rate — plus a minimum-stock threshold so alerts trigger at the right level.</p>
        <ul>
          <li><i class="bi bi-check2" aria-hidden="true"></i> Add medicines individually, or import a list in bulk via CSV</li>
          <li><i class="bi bi-check2" aria-hidden="true"></i> Look up any medicine instantly by barcode</li>
          <li><i class="bi bi-check2" aria-hidden="true"></i> Purchase price and selling price stored per medicine, with GST applied automatically at billing</li>
          <li><i class="bi bi-check2" aria-hidden="true"></i> Categorize medicines so related products are easy to find</li>
        </ul>
      </div>
      <div class="topic-visual">
        <div class="showcase-frame" role="img" aria-label="Illustrative example of a medicine record form with name, brand, category, unit, and pricing fields">
          <div class="showcase-top"><span class="dot"></span><span class="dot"></span><span class="dot"></span><span class="lbl">Medicine record</span></div>
          <div class="showcase-body">
            <table class="sc-table">
              <tr><td style="color:var(--muted)">Name</td><td>Amoxicillin 250mg Capsule</td></tr>
              <tr><td style="color:var(--muted)">Brand / Generic</td><td>Novamox / Amoxicillin</td></tr>
              <tr><td style="color:var(--muted)">Category</td><td>Antibiotics</td></tr>
              <tr><td style="color:var(--muted)">Unit</td><td>Strip of 10</td></tr>
              <tr><td style="color:var(--muted)">Purchase / Sale price</td><td>₹28.00 / ₹42.00</td></tr>
              <tr><td style="color:var(--muted)">GST</td><td>12%</td></tr>
            </table>
          </div>
        </div>
      </div>
    </article>
  </div>
</section>

<!-- EXPIRY -->
<section id="expiry">
  <div class="wrap">
    <article class="topic reveal">
      <div class="topic-copy">
        <span class="eyebrow"><i class="bi bi-hourglass-split" aria-hidden="true"></i> Medicine expiry</span>
        <h2>Pharmacy Expiry Management at Batch Level</h2>
        <p>Expired medicines can't be sold, so knowing what's approaching its expiry date — and acting on it — is one of the most valuable habits a pharmacy can build. Each batch carries its own expiry date, and medicines nearing or past that date are surfaced separately so they're easy to review and write off.</p>
        <ul>
          <li><i class="bi bi-check2" aria-hidden="true"></i> Expiry dates tracked at the batch level, not just the medicine level</li>
          <li><i class="bi bi-check2" aria-hidden="true"></i> A dedicated view for medicines expiring soon and medicines already expired</li>
          <li><i class="bi bi-check2" aria-hidden="true"></i> Oldest-expiring stock is sold first when billing (first-expiry-first-out)</li>
        </ul>
      </div>
      <div class="topic-visual">
        <div class="showcase-frame" role="img" aria-label="Illustrative expiry tracking table listing medicine, batch, expiry date, quantity, and status">
          <div class="showcase-top"><span class="dot"></span><span class="dot"></span><span class="dot"></span><span class="lbl">Expiry tracking</span></div>
          <div class="showcase-body">
            <table class="sc-table">
              <thead><tr><th>Medicine</th><th>Batch</th><th>Expiry</th><th>Qty</th><th>Status</th></tr></thead>
              <tbody>
                <tr><td>Cetirizine 10mg</td><td>CTZ-2211</td><td>28 Aug 2026</td><td>60</td><td><span class="sc-badge pill-low">Expiring soon</span></td></tr>
                <tr><td>Cough Syrup 100ml</td><td>CS-1187</td><td>03 Jun 2026</td><td>12</td><td><span class="sc-badge pill-exp">Expired</span></td></tr>
                <tr><td>Paracetamol 500mg</td><td>PCM-3390</td><td>14 Feb 2027</td><td>240</td><td><span class="sc-badge pill-ok">Healthy</span></td></tr>
              </tbody>
            </table>
          </div>
        </div>
      </div>
    </article>
  </div>
</section>

<!-- STOCK -->
<section id="stock" class="alt">
  <div class="wrap">
    <article class="topic rev reveal">
      <div class="topic-copy">
        <span class="eyebrow"><i class="bi bi-bar-chart-steps" aria-hidden="true"></i> Stock management</span>
        <h2>Understand Your Pharmacy Stock</h2>
        <p>Every change to stock — a purchase received, a sale made, a manual correction, or a write-off for damage or expiry — is recorded as an entry in that medicine's stock history. That gives you a clear trail of why current stock is what it is, not just a single number.</p>
        <ul>
          <li><i class="bi bi-check2" aria-hidden="true"></i> Current stock level for every medicine, always up to date</li>
          <li><i class="bi bi-check2" aria-hidden="true"></i> Low-stock items flagged automatically against each medicine's minimum threshold</li>
          <li><i class="bi bi-check2" aria-hidden="true"></i> A movement history showing purchases, sales, adjustments, and write-offs</li>
        </ul>
      </div>
      <div class="topic-visual">
        <div class="showcase-frame" role="img" aria-label="Illustrative stock movement history for a medicine, showing purchase, sale, and adjustment entries">
          <div class="showcase-top"><span class="dot"></span><span class="dot"></span><span class="dot"></span><span class="lbl">Stock movement</span></div>
          <div class="showcase-body">
            <table class="sc-table">
              <thead><tr><th>Date</th><th>Reason</th><th>Qty change</th></tr></thead>
              <tbody>
                <tr><td>11 Aug</td><td>Sale</td><td>&minus;12</td></tr>
                <tr><td>09 Aug</td><td>Purchase received</td><td>+200</td></tr>
                <tr><td>07 Aug</td><td>Adjustment (recount)</td><td>&minus;3</td></tr>
                <tr><td>02 Aug</td><td>Write-off (expired)</td><td>&minus;8</td></tr>
              </tbody>
            </table>
          </div>
        </div>
      </div>
    </article>
  </div>
</section>

<!-- SALES & BILLING -->
<section id="sales">
  <div class="wrap">
    <article class="topic reveal">
      <div class="topic-copy">
        <span class="eyebrow"><i class="bi bi-receipt" aria-hidden="true"></i> Sales &amp; billing</span>
        <h2>Fast Pharmacy Billing for Busy Counters</h2>
        <p>Billing is built around how a pharmacy counter actually works: scan or search a medicine, apply a discount if needed, and check out. GST is calculated automatically, the invoice is generated as a PDF, and it can be shared with the customer on WhatsApp immediately.</p>
        <ul>
          <li><i class="bi bi-check2" aria-hidden="true"></i> Cart-based POS billing with barcode scanning</li>
          <li><i class="bi bi-check2" aria-hidden="true"></i> Automatic GST calculation and per-line discounts</li>
          <li><i class="bi bi-check2" aria-hidden="true"></i> GST-ready PDF invoices, shareable on WhatsApp</li>
          <li><i class="bi bi-check2" aria-hidden="true"></i> Payment method recorded per sale, and full sales history searchable by invoice, customer, or date</li>
          <li><i class="bi bi-check2" aria-hidden="true"></i> Keyboard-friendly counter billing: search or scan, Enter to add, Ctrl+Enter to complete, unfinished bills restored after a refresh</li>
          <li><i class="bi bi-check2" aria-hidden="true"></i> Offline billing that queues bills on the device and syncs them automatically without duplicates</li>
          <li><i class="bi bi-check2" aria-hidden="true"></i> Professional plan: distributor (B2B) invoices with batch, expiry, free quantity, GST summary and A4 PDF; Tax &amp; GST reports with PDF, CSV and Excel downloads</li>
        </ul>
      </div>
      <div class="topic-visual">
        <div class="mock" role="img" aria-label="Illustrative POS billing cart showing medicines, a discount line, and a GST invoice total">
          <div class="mock-top"><span class="dot"></span><span class="dot"></span><span class="dot"></span><span style="margin-left:auto;font-size:.78rem;color:var(--muted);font-family:Sora">POS Billing</span></div>
          <div class="mock-body">
            <div class="mrow"><span>Paracetamol 500 &times; 10</span><span class="pill pill-ok">₹42.00</span></div>
            <div class="mrow"><span>Cetirizine 10 &times; 15</span><span class="pill pill-ok">₹96.00</span></div>
            <div class="mrow"><span>Discount (5%)</span><span class="pill pill-low">&minus;₹6.90</span></div>
            <div class="mtotal"><span>Grand total (incl. GST)</span><span>&#8377; 312.40</span></div>
          </div>
        </div>
      </div>
    </article>
  </div>
</section>

<!-- PURCHASES -->
<section id="purchases" class="alt">
  <div class="wrap">
    <article class="topic rev reveal">
      <div class="topic-copy">
        <span class="eyebrow"><i class="bi bi-truck" aria-hidden="true"></i> Purchasing</span>
        <h2>Connect Pharmacy Purchases to Inventory</h2>
        <p>Purchasing connects directly to inventory: record a purchase against a supplier with the supplier's invoice number, and stock quantities update as that purchase is received — no separate step to re-enter what came in.</p>
        <ul>
          <li><i class="bi bi-check2" aria-hidden="true"></i> Record purchases against a supplier, with supplier invoice number attached</li>
          <li><i class="bi bi-check2" aria-hidden="true"></i> Stock updates automatically as purchases are received</li>
          <li><i class="bi bi-check2" aria-hidden="true"></i> Each purchase carries a payment status, so you can see what's settled and what's still pending</li>
          <li><i class="bi bi-check2" aria-hidden="true"></i> Full purchase history, searchable by supplier or date</li>
        </ul>
      </div>
      <div class="topic-visual">
        <div class="showcase-frame" role="img" aria-label="Illustrative purchase history table with supplier, invoice number, amount, and payment status">
          <div class="showcase-top"><span class="dot"></span><span class="dot"></span><span class="dot"></span><span class="lbl">Purchases</span></div>
          <div class="showcase-body">
            <table class="sc-table">
              <thead><tr><th>Supplier</th><th>Invoice</th><th>Amount</th><th>Status</th></tr></thead>
              <tbody>
                <tr><td>MedLine Distributors</td><td>INV-8821</td><td>₹18,400</td><td><span class="sc-badge pill-ok">Paid</span></td></tr>
                <tr><td>Wellness Pharma Supply</td><td>INV-4407</td><td>₹6,250</td><td><span class="sc-badge pill-low">Pending</span></td></tr>
              </tbody>
            </table>
          </div>
        </div>
      </div>
    </article>
  </div>
</section>

<!-- SUPPLIERS -->
<section id="suppliers">
  <div class="wrap">
    <article class="topic reveal">
      <div class="topic-copy">
        <span class="eyebrow"><i class="bi bi-people" aria-hidden="true"></i> Suppliers</span>
        <h2>Keep Pharmacy Suppliers and Purchases Organized</h2>
        <p>Every supplier gets a profile — contact details and GST number — with their full purchase history attached, so you can see what you've bought from them and when without hunting through old invoices.</p>
        <ul>
          <li><i class="bi bi-check2" aria-hidden="true"></i> Supplier profiles with contact person and GST number</li>
          <li><i class="bi bi-check2" aria-hidden="true"></i> Complete purchase history per supplier</li>
          <li><i class="bi bi-check2" aria-hidden="true"></i> Payment status visible per purchase, so pending supplier payments don't get lost</li>
        </ul>
      </div>
      <div class="topic-visual">
        <div class="showcase-frame" role="img" aria-label="Illustrative supplier profile card with contact details and recent purchase history">
          <div class="showcase-top"><span class="dot"></span><span class="dot"></span><span class="dot"></span><span class="lbl">Supplier profile</span></div>
          <div class="showcase-body">
            <table class="sc-table">
              <tr><td style="color:var(--muted)">Supplier</td><td>MedLine Distributors</td></tr>
              <tr><td style="color:var(--muted)">Contact person</td><td>R. Sharma</td></tr>
              <tr><td style="color:var(--muted)">GST number</td><td>27ABCDE1234F1Z5</td></tr>
              <tr><td style="color:var(--muted)">Purchases (last 90 days)</td><td>7 purchases · ₹1,12,600</td></tr>
            </table>
          </div>
        </div>
      </div>
    </article>
  </div>
</section>

<!-- REPORTS -->
<section id="reports" class="alt">
  <div class="wrap">
    <article class="topic rev reveal">
      <div class="topic-copy">
        <span class="eyebrow"><i class="bi bi-graph-up-arrow" aria-hidden="true"></i> Reports</span>
        <h2>Make Better Decisions With Pharmacy Reports</h2>
        <p>Daily and monthly sales reports show trends over time, and profit &amp; loss is calculated with the medicine's cost captured at the moment it was sold — so margins stay accurate even as purchase prices change. Alongside reports, inventory, expiry, and low-stock information stays visible in real time through the Inventory and Alerts screens.</p>
        <ul>
          <li><i class="bi bi-check2" aria-hidden="true"></i> Daily and monthly sales reports</li>
          <li><i class="bi bi-check2" aria-hidden="true"></i> Profit &amp; loss, with cost captured at time of sale</li>
          <li><i class="bi bi-check2" aria-hidden="true"></i> Top medicines by profit</li>
          <li><i class="bi bi-check2" aria-hidden="true"></i> Live low-stock and expiry visibility alongside your reports</li>
        </ul>
      </div>
      <div class="topic-visual">
        <div class="showcase-frame" role="img" aria-label="Illustrative monthly sales and profit report with a top-medicines-by-profit table">
          <div class="showcase-top"><span class="dot"></span><span class="dot"></span><span class="dot"></span><span class="lbl">Reports</span></div>
          <div class="showcase-body">
            <div class="sc-grid4">
              <div class="sc-tile"><b>₹2.86L</b><span>This month's sales</span></div>
              <div class="sc-tile"><b>₹61.2k</b><span>This month's profit</span></div>
              <div class="sc-tile"><b>412</b><span>Invoices this month</span></div>
              <div class="sc-tile"><b>₹694</b><span>Average bill value</span></div>
            </div>
          </div>
        </div>
      </div>
    </article>
  </div>
</section>

<!-- CTA -->
<section>
  <div class="wrap" style="text-align:center">
    <p style="color:var(--muted);font-size:1.02rem;margin:0 0 1.2rem">Ready to see plans sized to your pharmacy?</p>
    <a class="btn btn-primary" href="/pricing"><i class="bi bi-rocket-takeoff" aria-hidden="true"></i> View Pricing</a>
  </div>
</section>

</main>

<?php require __DIR__ . '/../views/marketing/_footer.php'; ?>

<script src="<?= ml_asset('/js/marketing.js') ?>" defer></script>
<?php require __DIR__ . '/../views/marketing/_chatwidget.php'; ?>
</body>
</html>
