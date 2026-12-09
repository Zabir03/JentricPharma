<?php
/**
 * JentricPharma — public Home page (STANDALONE).
 *
 * This file is self-contained marketing content. It does NOT touch the
 * admin application or any session. Shared chrome (SEO head, nav, footer,
 * chat widget) and the live-pricing data prep live in views/marketing/ —
 * see _bootstrap.php for the one deliberate database exception (read-only
 * pricing lookup for the "starting from" figure quoted below).
 *
 * Content policy for this page: every feature described below is backed by
 * real, shipped functionality (medicines/batches/expiry, stock movements,
 * POS billing + GST invoices, purchases, suppliers, sales & profit reports,
 * staff roles, prescriptions, barcode scanning). No fabricated statistics,
 * customer counts, ratings, or awards are used anywhere on this page.
 *
 * It is plain PHP + HTML + CSS, no framework, no build step.
 */
require __DIR__ . '/../views/marketing/_bootstrap.php';

$currentPage = 'home';
$pageTitle = 'Pharmacy Management & Billing Software in India | ' . $appName;
$pageDescription = $appName . ' is cloud-based pharmacy management software for Indian medical stores: GST billing, batch and expiry tracking, stock, purchases, suppliers and reports — in your browser.';
$pageKeywords = 'pharmacy management software, pharmacy inventory management software, pharmacy billing software, medical store software, pharmacy POS software India, pharmacy software Assam, pharmacy stock management software, medicine inventory management software';
$canonicalPath = '/';
$includeSoftwareSchema = true;
$includeFaqSchema = false;
?>
<!doctype html>
<html lang="en">
<head>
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
<?php require __DIR__ . '/../views/marketing/_headmeta.php'; ?>

</head>

<body>

<?php require __DIR__ . '/../views/marketing/_nav.php'; ?>

<main>

<!-- HERO -->
<div class="hero" id="top">
  <div class="wrap hero-grid">
    <div class="reveal in">
      <span class="eyebrow"><i class="bi bi-box-seam" aria-hidden="true"></i> Pharmacy management software for India</span>
      <h1>Pharmacy Management Software for <span class="hl">Modern Indian Pharmacies</span></h1>
      <p class="lead"><?= $h($appName) ?> is cloud-based pharmacy software that brings GST billing, medicine inventory, stock, purchases, suppliers, customers and reports into one simple platform — no installation needed.</p>
      <div class="hero-cta">
        <a class="btn btn-primary" href="/pricing"><i class="bi bi-rocket-takeoff" aria-hidden="true"></i> Get Started</a>
        <a class="btn btn-ghost" href="<?= $h($waDemo) ?>" target="_blank" rel="noopener"><i class="bi bi-calendar-check" aria-hidden="true"></i> Book a Demo</a>
      </div>
      <p class="hero-note">Built in Assam. Made for pharmacies across India. GST-ready billing, batch and expiry tracking, and supplier management on any device.</p>
    </div>
    <div class="reveal in">
      <div class="mock" role="img" aria-label="Illustrative preview of the <?= $h($appName) ?> pharmacy dashboard, showing example counts for low-stock and expiring medicines, an example day's sales total, and a sample medicine stock list with GST invoice total">
        <div class="mock-top"><span class="dot"></span><span class="dot"></span><span class="dot"></span>
          <span style="margin-left:auto;font-size:.78rem;color:var(--muted);font-family:Sora">Dashboard</span></div>
        <div class="mock-body">
          <div class="mstat-row">
            <div class="mstat"><b>18</b><span>Low stock</span></div>
            <div class="mstat"><b>6</b><span>Expiring soon</span></div>
            <div class="mstat"><b>₹9.4k</b><span>Today's sales</span></div>
            <div class="mstat"><b>3</b><span>Pending purchases</span></div>
          </div>
          <div class="mrow"><span>Paracetamol 500 &times; 10</span><span class="pill pill-ok">In stock</span></div>
          <div class="mrow"><span>Amoxicillin 250 &times; 6</span><span class="pill pill-low">Low stock</span></div>
          <div class="mrow"><span>Cetirizine 10 &times; 15</span><span class="pill pill-ok">In stock</span></div>
          <div class="mtotal"><span>Grand total</span><span>&#8377; 312.40</span></div>
        </div>
      </div>
    </div>
  </div>
</div>

<!-- OVERVIEW -->
<section id="overview">
  <div class="wrap">
    <div class="sec-head reveal">
      <span class="eyebrow"><i class="bi bi-diagram-3" aria-hidden="true"></i> The category</span>
      <h2>Everything You Need to Manage Your Pharmacy</h2>
      <p>Running a pharmacy involves more than counting stock. <?= $h($appName) ?> helps you organize medicines, monitor batches and expiry dates, create GST bills, record purchases, manage suppliers, and understand sales without relying on scattered registers or spreadsheets. See the <a href="/features">full feature list</a> for everyday operations.</p>
    </div>
    <div class="card-grid reveal">
      <div class="info-card">
        <h3><i class="bi bi-box-seam" aria-hidden="true"></i> Inventory &amp; Medicines</h3>
        <p>Medicine records, batches, units, and categories, kept in sync with every sale and purchase.</p>
      </div>
      <div class="info-card">
        <h3><i class="bi bi-bag-check" aria-hidden="true"></i> Sales &amp; Purchases</h3>
        <p>POS billing with GST invoices on one side, supplier purchases and receiving on the other — both update stock automatically.</p>
      </div>
      <div class="info-card">
        <h3><i class="bi bi-graph-up-arrow" aria-hidden="true"></i> Suppliers &amp; Reports</h3>
        <p>Supplier profiles and purchase history, plus sales and profit reports to understand how the pharmacy is performing.</p>
      </div>
    </div>
  </div>
</section>

<!-- PROBLEMS -->
<section id="problems" class="alt">
  <div class="wrap">
    <div class="sec-head reveal">
      <span class="eyebrow"><i class="bi bi-exclamation-triangle" aria-hidden="true"></i> Common challenges</span>
      <h2>Reduce Manual Pharmacy Work</h2>
      <p>Common problems with registers, memory, and disconnected spreadsheets can make pharmacy stock and billing harder to manage than they need to be.</p>
    </div>
    <div class="card-grid reveal">
      <div class="problem-card">
        <div class="pr-label"><i class="bi bi-journal-x" aria-hidden="true"></i> The problem</div>
        <p class="pr-text">Manual inventory records make it hard to know exactly how much stock is on hand without a physical count.</p>
        <div class="sol-label"><i class="bi bi-check-circle" aria-hidden="true"></i> How it helps</div>
        <p class="sol-text">Stock quantities update automatically with every sale and purchase, so the on-screen count matches the shelf.</p>
      </div>
      <div class="problem-card">
        <div class="pr-label"><i class="bi bi-journal-x" aria-hidden="true"></i> The problem</div>
        <p class="pr-text">Expiry dates are easy to lose track of across hundreds of batches, leading to dead stock.</p>
        <div class="sol-label"><i class="bi bi-check-circle" aria-hidden="true"></i> How it helps</div>
        <p class="sol-text">Batch-level expiry tracking surfaces medicines expiring soon before they become unsellable.</p>
      </div>
      <div class="problem-card">
        <div class="pr-label"><i class="bi bi-journal-x" aria-hidden="true"></i> The problem</div>
        <p class="pr-text">Low-stock items get noticed only after a customer asks for something that's already run out.</p>
        <div class="sol-label"><i class="bi bi-check-circle" aria-hidden="true"></i> How it helps</div>
        <p class="sol-text">Each medicine has a minimum-stock threshold, and items below it are flagged automatically.</p>
      </div>
      <div class="problem-card">
        <div class="pr-label"><i class="bi bi-journal-x" aria-hidden="true"></i> The problem</div>
        <p class="pr-text">Purchase records and supplier invoices get scattered across paper files and phone messages.</p>
        <div class="sol-label"><i class="bi bi-check-circle" aria-hidden="true"></i> How it helps</div>
        <p class="sol-text">Every purchase is recorded against a supplier with its invoice number and payment status in one place.</p>
      </div>
      <div class="problem-card">
        <div class="pr-label"><i class="bi bi-journal-x" aria-hidden="true"></i> The problem</div>
        <p class="pr-text">Billing by hand is slow, and GST calculation errors creep in under pressure at a busy counter.</p>
        <div class="sol-label"><i class="bi bi-check-circle" aria-hidden="true"></i> How it helps</div>
        <p class="sol-text">Barcode-driven POS billing calculates GST automatically and generates a compliant invoice in seconds.</p>
      </div>
      <div class="problem-card">
        <div class="pr-label"><i class="bi bi-journal-x" aria-hidden="true"></i> The problem</div>
        <p class="pr-text">It's hard to tell which medicines are actually profitable without knowing cost at the time of each sale.</p>
        <div class="sol-label"><i class="bi bi-check-circle" aria-hidden="true"></i> How it helps</div>
        <p class="sol-text">Cost is captured at the moment of sale, so profit &amp; loss and top-medicine reports stay accurate.</p>
      </div>
    </div>
  </div>
</section>

<!-- PRODUCT INTERFACE SHOWCASE -->
<section id="product">
  <div class="wrap">
    <div class="sec-head reveal">
      <span class="eyebrow"><i class="bi bi-display" aria-hidden="true"></i> Product</span>
      <h2>See the Pharmacy Software Interface</h2>
      <p>A closer look at the screens pharmacy owners and staff use for everyday operations. See the full <a href="/features">features list</a> for details.</p>
    </div>
    <div class="tabs reveal">
      <div class="tab-btns" role="tablist" aria-label="Product screens">
        <button class="tab-btn" role="tab" data-tab="t-dash" aria-selected="true">Dashboard</button>
        <button class="tab-btn" role="tab" data-tab="t-inv" aria-selected="false">Inventory</button>
        <button class="tab-btn" role="tab" data-tab="t-med" aria-selected="false">Medicines</button>
        <button class="tab-btn" role="tab" data-tab="t-batch" aria-selected="false">Batches</button>
        <button class="tab-btn" role="tab" data-tab="t-exp" aria-selected="false">Expiry</button>
        <button class="tab-btn" role="tab" data-tab="t-sales" aria-selected="false">Sales</button>
        <button class="tab-btn" role="tab" data-tab="t-purch" aria-selected="false">Purchases</button>
        <button class="tab-btn" role="tab" data-tab="t-sup" aria-selected="false">Suppliers</button>
        <button class="tab-btn" role="tab" data-tab="t-rep" aria-selected="false">Reports</button>
      </div>

      <div class="tab-panel active" id="t-dash" role="tabpanel">
        <div class="showcase-frame">
          <div class="showcase-top"><span class="dot"></span><span class="dot"></span><span class="dot"></span><span class="lbl">Dashboard — illustrative example</span></div>
          <div class="showcase-body">
            <div class="sc-grid4">
              <div class="sc-tile"><b>18</b><span>Low stock</span></div>
              <div class="sc-tile"><b>6</b><span>Expiring soon</span></div>
              <div class="sc-tile"><b>₹9.4k</b><span>Today's sales</span></div>
              <div class="sc-tile"><b>3</b><span>Pending purchases</span></div>
            </div>
          </div>
        </div>
      </div>
      <div class="tab-panel" id="t-inv" role="tabpanel">
        <div class="showcase-frame">
          <div class="showcase-top"><span class="dot"></span><span class="dot"></span><span class="dot"></span><span class="lbl">Inventory — illustrative example</span></div>
          <div class="showcase-body">
            <table class="sc-table"><thead><tr><th>Medicine</th><th>Stock</th><th>Status</th></tr></thead><tbody>
              <tr><td>Paracetamol 500mg</td><td>240</td><td><span class="sc-badge pill-ok">In stock</span></td></tr>
              <tr><td>Azithromycin 500mg</td><td>14</td><td><span class="sc-badge pill-low">Low stock</span></td></tr>
            </tbody></table>
          </div>
        </div>
      </div>
      <div class="tab-panel" id="t-med" role="tabpanel">
        <div class="showcase-frame">
          <div class="showcase-top"><span class="dot"></span><span class="dot"></span><span class="dot"></span><span class="lbl">Medicine record — illustrative example</span></div>
          <div class="showcase-body">
            <table class="sc-table">
              <tr><td style="color:var(--muted)">Name</td><td>Amoxicillin 250mg Capsule</td></tr>
              <tr><td style="color:var(--muted)">Category</td><td>Antibiotics</td></tr>
              <tr><td style="color:var(--muted)">Sale price / GST</td><td>₹42.00 / 12%</td></tr>
            </table>
          </div>
        </div>
      </div>
      <div class="tab-panel" id="t-batch" role="tabpanel">
        <div class="showcase-frame">
          <div class="showcase-top"><span class="dot"></span><span class="dot"></span><span class="dot"></span><span class="lbl">Batches — illustrative example</span></div>
          <div class="showcase-body">
            <table class="sc-table"><thead><tr><th>Batch</th><th>Mfg date</th><th>Expiry</th><th>Qty</th></tr></thead><tbody>
              <tr><td>PCM-3390</td><td>10 Feb 2025</td><td>14 Feb 2027</td><td>240</td></tr>
              <tr><td>CTZ-2211</td><td>02 Jul 2025</td><td>28 Aug 2026</td><td>60</td></tr>
            </tbody></table>
          </div>
        </div>
      </div>
      <div class="tab-panel" id="t-exp" role="tabpanel">
        <div class="showcase-frame">
          <div class="showcase-top"><span class="dot"></span><span class="dot"></span><span class="dot"></span><span class="lbl">Expiry — illustrative example</span></div>
          <div class="showcase-body">
            <table class="sc-table"><thead><tr><th>Medicine</th><th>Expiry</th><th>Status</th></tr></thead><tbody>
              <tr><td>Cetirizine 10mg</td><td>28 Aug 2026</td><td><span class="sc-badge pill-low">Expiring soon</span></td></tr>
              <tr><td>Cough Syrup 100ml</td><td>03 Jun 2026</td><td><span class="sc-badge pill-exp">Expired</span></td></tr>
            </tbody></table>
          </div>
        </div>
      </div>
      <div class="tab-panel" id="t-sales" role="tabpanel">
        <div class="showcase-frame">
          <div class="showcase-top"><span class="dot"></span><span class="dot"></span><span class="dot"></span><span class="lbl">POS billing — illustrative example</span></div>
          <div class="showcase-body">
            <table class="sc-table"><thead><tr><th>Item</th><th>Qty</th><th>Amount</th></tr></thead><tbody>
              <tr><td>Paracetamol 500</td><td>10</td><td>₹42.00</td></tr>
              <tr><td>Cetirizine 10</td><td>15</td><td>₹96.00</td></tr>
            </tbody></table>
          </div>
        </div>
      </div>
      <div class="tab-panel" id="t-purch" role="tabpanel">
        <div class="showcase-frame">
          <div class="showcase-top"><span class="dot"></span><span class="dot"></span><span class="dot"></span><span class="lbl">Purchases — illustrative example</span></div>
          <div class="showcase-body">
            <table class="sc-table"><thead><tr><th>Supplier</th><th>Invoice</th><th>Status</th></tr></thead><tbody>
              <tr><td>MedLine Distributors</td><td>INV-8821</td><td><span class="sc-badge pill-ok">Paid</span></td></tr>
              <tr><td>Wellness Pharma Supply</td><td>INV-4407</td><td><span class="sc-badge pill-low">Pending</span></td></tr>
            </tbody></table>
          </div>
        </div>
      </div>
      <div class="tab-panel" id="t-sup" role="tabpanel">
        <div class="showcase-frame">
          <div class="showcase-top"><span class="dot"></span><span class="dot"></span><span class="dot"></span><span class="lbl">Supplier profile — illustrative example</span></div>
          <div class="showcase-body">
            <table class="sc-table">
              <tr><td style="color:var(--muted)">Supplier</td><td>MedLine Distributors</td></tr>
              <tr><td style="color:var(--muted)">GST number</td><td>27ABCDE1234F1Z5</td></tr>
            </table>
          </div>
        </div>
      </div>
      <div class="tab-panel" id="t-rep" role="tabpanel">
        <div class="showcase-frame">
          <div class="showcase-top"><span class="dot"></span><span class="dot"></span><span class="dot"></span><span class="lbl">Reports — illustrative example</span></div>
          <div class="showcase-body">
            <div class="sc-grid4">
              <div class="sc-tile"><b>₹2.86L</b><span>This month's sales</span></div>
              <div class="sc-tile"><b>₹61.2k</b><span>This month's profit</span></div>
            </div>
          </div>
        </div>
      </div>
    </div>
  </div>
</section>

<!-- HOW IT WORKS -->
<section id="how-it-works" class="alt">
  <div class="wrap">
    <div class="sec-head reveal">
      <span class="eyebrow"><i class="bi bi-signpost-split" aria-hidden="true"></i> Getting started</span>
      <h2>How <?= $h($appName) ?> Works</h2>
      <p>From setup to insight, in four steps.</p>
    </div>
    <div class="steps reveal">
      <div class="step">
        <div class="num">1</div>
        <h3>Set up your pharmacy</h3>
        <p>Create your account and add your medicine inventory — one by one or via CSV import.</p>
      </div>
      <div class="step">
        <div class="num">2</div>
        <h3>Run daily operations</h3>
        <p>Manage purchases, sales, suppliers, stock, and medicine information as your pharmacy operates.</p>
      </div>
      <div class="step">
        <div class="num">3</div>
        <h3>Monitor inventory</h3>
        <p>Track stock levels, expiry dates, and reports as they update in real time.</p>
      </div>
      <div class="step">
        <div class="num">4</div>
        <h3>Make informed decisions</h3>
        <p>Use sales, profit, and stock data to decide what to reorder, discount, or discontinue.</p>
      </div>
    </div>
  </div>
</section>

<!-- BENEFITS -->
<section id="benefits">
  <div class="wrap">
    <div class="sec-head reveal">
      <span class="eyebrow"><i class="bi bi-stars" aria-hidden="true"></i> Why it matters</span>
      <h2>Why Pharmacies Choose <?= $h($appName) ?></h2>
      <p>Simple tools for pharmacy owners and staff who want less manual work and clearer visibility into everyday operations.</p>
    </div>
    <div class="benefit-list reveal">
      <div class="benefit-item"><i class="bi bi-check-circle-fill" aria-hidden="true"></i><span>Centralized inventory information instead of scattered registers</span></div>
      <div class="benefit-item"><i class="bi bi-check-circle-fill" aria-hidden="true"></i><span>Better visibility into what's low on stock, and when</span></div>
      <div class="benefit-item"><i class="bi bi-check-circle-fill" aria-hidden="true"></i><span>Easier medicine organization by category, brand, and batch</span></div>
      <div class="benefit-item"><i class="bi bi-check-circle-fill" aria-hidden="true"></i><span>Clear expiry visibility at the batch level</span></div>
      <div class="benefit-item"><i class="bi bi-check-circle-fill" aria-hidden="true"></i><span>Organized purchasing tied directly to supplier records</span></div>
      <div class="benefit-item"><i class="bi bi-check-circle-fill" aria-hidden="true"></i><span>Supplier history in one place instead of scattered invoices</span></div>
      <div class="benefit-item"><i class="bi bi-check-circle-fill" aria-hidden="true"></i><span>Sales and profit reports you can actually act on</span></div>
      <div class="benefit-item"><i class="bi bi-check-circle-fill" aria-hidden="true"></i><span>Faster, more accurate billing at the counter</span></div>
    </div>
  </div>
</section>

<!-- DEMO VIDEO -->
<section id="demo" class="alt">
  <div class="wrap">
    <div class="sec-head reveal">
      <span class="eyebrow"><i class="bi bi-play-btn" aria-hidden="true"></i> See it in action</span>
      <h2>Watch a Pharmacy Billing and Inventory Demo</h2>
      <p>A quick walkthrough of billing a sale, scanning a barcode, and sharing a GST invoice.</p>
    </div>
    <div class="video-wrap reveal">
      <div class="video-frame">
        <button type="button" class="video-facade" aria-label="Play the <?= $h($appName) ?> pharmacy billing and inventory demo video"
             data-embed-src="https://www.youtube.com/embed/pM6FWfnTu3k?si=Cju4LUxutlW9mlog&amp;autoplay=1"
             data-embed-title="<?= $h($appName) ?> pharmacy billing and inventory demo video">
          <img src="https://i.ytimg.com/vi/pM6FWfnTu3k/hqdefault.jpg" width="480" height="360" loading="lazy" decoding="async"
               alt="Preview of the <?= $h($appName) ?> demo video showing pharmacy billing and inventory screens">
          <span class="play"><i class="bi bi-play-fill" aria-hidden="true"></i></span>
        </button>
      </div>
    </div>
  </div>
</section>

<!-- CLOSING CTA -->
<section id="explore-more">
  <div class="wrap">
    <div class="sec-head reveal">
      <span class="eyebrow"><i class="bi bi-signpost-2" aria-hidden="true"></i> Learn more</span>
      <h2>Explore <?= $h($appName) ?> in Detail</h2>
      <p>See the full feature list, compare pricing plans, read the user guide, or learn who we build for.</p>
    </div>
    <div class="card-grid cols-2 reveal">
      <div class="info-card">
        <h3><i class="bi bi-grid-1x2" aria-hidden="true"></i> Features</h3>
        <p>Inventory, medicines, expiry, stock, billing, purchases, suppliers, and reports in detail. <a href="/features" style="color:var(--teal);font-weight:600">See all features &rarr;</a></p>
      </div>
      <div class="info-card">
        <h3><i class="bi bi-tag" aria-hidden="true"></i> Pricing</h3>
        <p>Compare plans, billing cycles, and the full feature comparison table. <a href="/pricing" style="color:var(--teal);font-weight:600">View pricing &rarr;</a></p>
      </div>
      <div class="info-card">
        <h3><i class="bi bi-journal-text" aria-hidden="true"></i> Documentation</h3>
        <p>How billing, GST invoices, stock, staff access and subscriptions work, step by step. <a href="/docs" style="color:var(--teal);font-weight:600">Read the pharmacy software guide &rarr;</a></p>
      </div>
      <div class="info-card">
        <h3><i class="bi bi-shop" aria-hidden="true"></i> About</h3>
        <p>Who we build for, and how pharmacy management software works. <a href="/about" style="color:var(--teal);font-weight:600">Learn more &rarr;</a></p>
      </div>
    </div>
    <p style="text-align:center;color:var(--muted);margin-top:24px;font-size:.92rem">
      Have a question first? <a href="/contact" style="color:var(--teal);font-weight:600">Contact our team</a> or chat with the assistant in the corner of this page. Using the platform is subject to our <a href="/terms" style="color:var(--teal);font-weight:600">Terms &amp; Conditions</a>.
    </p>
  </div>
</section>

</main>

<?php require __DIR__ . '/../views/marketing/_footer.php'; ?>

<script src="<?= ml_asset('/js/marketing.js') ?>" defer></script>
<?php require __DIR__ . '/../views/marketing/_chatwidget.php'; ?>
</body>
</html>
