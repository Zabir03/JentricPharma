<?php
/**
 * JentricPharma — About page (STANDALONE). See public/landing.php for the
 * shared-file contract; this page follows the exact same pattern.
 *
 * Content policy: no fabricated statistics, customer counts, ratings,
 * founding dates, or team size — only what's genuinely true of the product
 * (same policy already stated in the Home page).
 */
require __DIR__ . '/../views/marketing/_bootstrap.php';

$currentPage = 'about';
$pageTitle = 'About ' . $appName . ' | Pharmacy Software Built in Assam for India';
$pageDescription = 'About ' . $appName . ' — pharmacy management software built in Assam for retail pharmacies, independent medical stores, hospital pharmacies, and pharmacy chains across India.';
$pageKeywords = 'about JentricPharma, pharmacy software Assam, pharmacy management software India, pharmacy inventory software for medical stores';
$canonicalPath = '/about';
$includeSoftwareSchema = false;
$includeFaqSchema = false;
?>
<!doctype html>
<html lang="en">
<head>
<?php require __DIR__ . '/../views/marketing/_headmeta.php'; ?>
<!-- Google tag (gtag.js) -->
<script async src="https://www.googletagmanager.com/gtag/js?id=G-Z929FZ5JB5"></script>
<script>
  window.dataLayer = window.dataLayer || [];
  function gtag(){dataLayer.push(arguments);}
  gtag('js', new Date());

  gtag('config', 'G-Z929FZ5JB5');
</script>
<script async src="https://pagead2.googlesyndication.com/pagead/js/adsbygoogle.js?client=ca-pub-5342575041320402"
     crossorigin="anonymous"></script>

</head>
<body>

<?php require __DIR__ . '/../views/marketing/_nav.php'; ?>

<main>

<!-- ABOUT INTRO -->
<section id="about-intro">
  <div class="wrap">
    <div class="sec-head reveal">
      <span class="eyebrow"><i class="bi bi-info-circle" aria-hidden="true"></i> About us</span>
      <h1>About <?= $h($appName) ?></h1>
      <p><?= $h($appName) ?> is pharmacy management software built in Assam for pharmacies across India. It brings billing, medicine and batch inventory, expiry tracking, purchases, suppliers, staff roles, and sales &amp; profit reporting into one platform, so pharmacy owners and staff spend less time on manual record-keeping and more time at the counter. Every feature described on this site is real, shipped functionality — see our <a href="/features" style="color:var(--teal);font-weight:600">Features page</a> for the full list.</p>
    </div>
  </div>
</section>

<!-- PHARMACY TYPES / SOLUTIONS -->
<section id="solutions" class="alt">
  <div class="wrap">
    <div class="sec-head reveal">
      <span class="eyebrow"><i class="bi bi-shop" aria-hidden="true"></i> Who it's for</span>
      <h2>Pharmacy Software for Indian Businesses</h2>
      <p>Built in Assam for pharmacies across India, <?= $h($appName) ?> supports retail pharmacies, independent medical stores, hospital pharmacies, and pharmacy chains with the everyday tools they need.</p>
    </div>
    <div class="card-grid reveal">
      <div class="info-card">
        <h3><i class="bi bi-shop-window" aria-hidden="true"></i> Retail Pharmacies</h3>
        <p>Day-to-day counter billing, stock control, and expiry visibility for a single storefront.</p>
      </div>
      <div class="info-card">
        <h3><i class="bi bi-person-workspace" aria-hidden="true"></i> Independent Pharmacies</h3>
        <p>A single owner-operator gets full visibility into stock, sales, and suppliers without extra staff overhead.</p>
      </div>
      <div class="info-card">
        <h3><i class="bi bi-bag-heart" aria-hidden="true"></i> Medical Stores</h3>
        <p>Fast billing, barcode scanning, and low-stock alerts suited to high-footfall, high-turnover counters.</p>
      </div>
      <div class="info-card">
        <h3><i class="bi bi-diagram-3" aria-hidden="true"></i> Pharmacy Chains</h3>
        <p>Multiple branches, each with its own isolated inventory and sales data under one account structure.</p>
      </div>
      <div class="info-card">
        <h3><i class="bi bi-hospital" aria-hidden="true"></i> Hospital Pharmacies</h3>
        <p>The same batch, expiry, and stock-control discipline that higher-volume, compliance-conscious dispensing needs.</p>
      </div>
    </div>
  </div>
</section>

<!-- EDUCATIONAL / LEARN -->
<section id="learn">
  <div class="wrap">
    <div class="sec-head reveal">
      <span class="eyebrow"><i class="bi bi-mortarboard" aria-hidden="true"></i> Learn</span>
      <h2>Pharmacy Management Software, Explained</h2>
      <p>A short, practical guide for pharmacy owners evaluating pharmacy inventory, billing, and stock management software.</p>
    </div>
    <div class="learn-grid reveal">
      <article class="learn-item">
        <h3>What is pharmacy inventory management software?</h3>
        <p>It's software that records and tracks a pharmacy's medicine stock — quantities, batches, expiry dates, and pricing — so the pharmacy always has an accurate, real-time view of what it has on hand, instead of relying on manual counts.</p>
      </article>
      <article class="learn-item">
        <h3>What does pharmacy management software do?</h3>
        <p>It's the broader category that typically pairs inventory with billing, purchasing, and supplier management, so a pharmacy can run its core operations — buying, stocking, and selling medicines — from one connected system.</p>
      </article>
      <article class="learn-item">
        <h3>Why is medicine expiry tracking important?</h3>
        <p>Expired medicines cannot legally be sold, and stock that expires unnoticed becomes a direct loss. Tracking expiry at the batch level gives a pharmacy time to discount, redistribute, or write off stock before it's too late — and to sell older batches first.</p>
      </article>
      <article class="learn-item">
        <h3>What should pharmacy inventory software track?</h3>
        <p>At minimum: medicine identity (name, brand, generic), batch number, expiry date, quantity on hand, purchase and selling price, and a record of how purchases and sales change that quantity over time.</p>
      </article>
      <article class="learn-item">
        <h3>What should pharmacies consider when choosing inventory software?</h3>
        <p>Whether it tracks batches and expiry (not just totals), whether billing and GST invoicing are built in, whether staff access can be restricted by role, and whether it fits how your pharmacy actually buys from suppliers and sells at the counter.</p>
      </article>
      <article class="learn-item">
        <h3>How does pharmacy POS software fit in?</h3>
        <p>POS (point-of-sale) software is the billing side of pharmacy management — it's what a pharmacy uses to check a customer out, apply discounts, calculate GST, and print or share an invoice, drawing on the same inventory the rest of the system tracks.</p>
      </article>
    </div>
  </div>
</section>

<!-- CTA -->
<section class="alt">
  <div class="wrap" style="text-align:center">
    <p style="color:var(--muted);font-size:1.02rem;margin:0 0 1.2rem">Have questions about which plan fits your pharmacy?</p>
    <a class="btn btn-primary" href="/contact"><i class="bi bi-headset" aria-hidden="true"></i> Contact Us</a>
  </div>
</section>

</main>

<?php require __DIR__ . '/../views/marketing/_footer.php'; ?>

<script src="<?= ml_asset('/js/marketing.js') ?>" defer></script>
<?php require __DIR__ . '/../views/marketing/_chatwidget.php'; ?>
</body>
</html>
