<?php
/**
 * JentricPharma — Documentation page (STANDALONE). Same shared-file contract as public/about.php /
 * public/landing.php: _bootstrap.php (config, helpers, live plan data), _headmeta.php, _nav.php, _footer.php.
 *
 * Content policy (same as the rest of the marketing site): describe only what the platform actually does.
 * Every statement maps to shipped code. Not described because it does not exist: staff attendance, purchase
 * returns to suppliers. No certifications, compliance, encryption-at-rest, backup or uptime claims are made.
 * Plan-dependent features are labelled as such; exact limits/prices are read from the live plan data.
 */
require __DIR__ . '/../views/marketing/_bootstrap.php';

$currentPage = 'docs';
$pageTitle = 'Pharmacy Software Documentation & User Guide | ' . $appName;
$pageDescription = 'How ' . $appName . ' works: getting started, pharmacy billing and GST invoices, inventory with batches and expiry, barcode scanning, purchases, staff access, reports, security and subscriptions.';
$pageKeywords = 'pharmacy software documentation, pharmacy management software guide, pharmacy billing software help, JentricPharma user guide';
$canonicalPath = '/docs';
$includeSoftwareSchema = false;
$includeFaqSchema = false;

$retentionDays = max(1, (int)($cfg['app']['pharmacy_retention_days'] ?? 30));
$sessionHours = max(1, (int)round((int)($cfg['security']['session_lifetime'] ?? 7200) / 3600));
$supportEmail = trim((string)($support['email'] ?? ''));
$supportWa = preg_replace('/\D+/', '', (string)($support['whatsapp'] ?? ''));
$demoDays = null;
foreach ($tierPlans as $tp) { if ($tp['code'] === 'demo' && !empty($tp['duration_days'])) $demoDays = (int)$tp['duration_days']; }
$updated = @filemtime(__FILE__) ?: time();

$toc = [
  'introduction'  => 'Introduction',
  'who'           => 'Who it is for',
  'getting-started' => 'Getting started',
  'features'      => 'Key features',
  'pharmacy'      => 'Pharmacy profile and settings',
  'inventory'     => 'Inventory management',
  'billing'       => 'Billing and POS',
  'gst'           => 'GST and invoicing',
  'barcode'       => 'Barcode support',
  'purchases'     => 'Purchases and suppliers',
  'customers'     => 'Customers and prescriptions',
  'reports'       => 'Sales and profit reports',
  'staff'         => 'Staff management',
  'security'      => 'Security and access control',
  'subscription'  => 'Account and subscription',
  'concepts'      => 'Key terms',
  'faq'           => 'FAQ',
  'support'       => 'Support and contact',
];
$faqItems = [
  ['Do I need to install any software?', 'No. ' . $appName . ' runs in a web browser, so it works on the counter computer, a laptop, a tablet or a phone. You only need an internet connection and your login.'],
  ['Can I try it before paying?', 'Yes. The Demo plan is free' . ($demoDays ? ' for ' . $demoDays . ' days' : '') . ' and needs no payment. Choose "Start Demo" on the pricing page.'],
  ['Does it work without internet?', 'On plans that include offline billing, a bill made while the connection is down is saved on the device and sent to the server automatically when you are back online. Other screens need an internet connection.'],
  ['Can I use my barcode scanner?', 'Yes. A USB or Bluetooth scanner works in the billing search box like a keyboard. When receiving stock or adding a medicine you can also scan with the device camera.'],
  ['Can I print thermal receipts?', 'Yes, on plans that include them: 58 mm and 80 mm thermal receipts, as well as A4 invoices. Printing uses your browser\'s print dialog and the printer installed on your computer.'],
  ['What happens if my subscription ends?', 'Your data stays safe and viewable. Adding or changing data is paused until you renew from the Subscription page.'],
  ['Can my staff see profit figures?', 'No. Profit and reports are only for the pharmacy owner. Staff only see the areas the owner gives them.'],
  ['Can other pharmacies see my data?', 'No. Every pharmacy\'s records are kept separate, and every request is checked on the server against the signed-in user\'s own pharmacy.'],
  ['Is there a refund policy?', 'Yes. See the refund policy on the pricing page for the refund window and how to request a refund.'],
];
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

<section class="doc-hero alt" aria-labelledby="docs-title">
  <div class="wrap">
    <div class="sec-head left">
      <span class="eyebrow"><i class="bi bi-journal-text" aria-hidden="true"></i> Documentation</span>
      <h1 id="docs-title"><?= $h($appName) ?> Documentation</h1>
      <p>A practical guide to the pharmacy management software: what it does, how to get started, and how billing, stock, GST, staff access and subscriptions work. Written for pharmacy owners, their staff, and anyone evaluating the platform.</p>
      <p class="doc-meta">Last updated <time datetime="<?= $h(date('Y-m-d', $updated)) ?>"><?= $h(date('j F Y', $updated)) ?></time></p>
    </div>
  </div>
</section>

<section class="doc-main">
  <div class="wrap doc-layout">
    <details class="doc-toc" id="docToc" open>
      <summary>On this page <i class="bi bi-chevron-down" aria-hidden="true"></i></summary>
      <nav aria-label="Documentation sections">
        <ol>
          <?php foreach ($toc as $id => $label): ?><li><a href="#<?= $h($id) ?>"><?= $h($label) ?></a></li><?php endforeach; ?>
        </ol>
      </nav>
    </details>

    <div class="doc-body">

      <section id="introduction" aria-labelledby="introduction-h">
        <h2 id="introduction-h">Introduction</h2>
        <p><?= $h($appName) ?> is cloud-based pharmacy management software for Indian pharmacies and medical stores. It brings counter billing, GST invoices, medicine and batch-level stock, expiry tracking, purchases, suppliers, customers, staff access and reports into one system that runs in a web browser — there is nothing to install.</p>
        <p>Many pharmacies still keep stock in registers or spreadsheets and bill separately. That makes it hard to know what is on the shelf, which batches are close to expiry and what each sale actually earned. In <?= $h($appName) ?> these pieces are connected: a sale reduces stock from the right batch, a purchase adds it back, and the same invoice records feed the sales, profit and GST reports, so the numbers agree with each other.</p>
        <p>Each pharmacy has its own account, and everything it records belongs to that pharmacy alone.</p>
      </section>

      <section id="who" aria-labelledby="who-h">
        <h2 id="who-h">Who it is for</h2>
        <ul>
          <li><strong>Retail pharmacies and medical stores</strong> that bill customers at the counter and need accurate stock and expiry control.</li>
          <li><strong>Owner-run pharmacies</strong> that want clear sales and profit figures without extra paperwork.</li>
          <li><strong>Pharmacies with staff</strong>, where the owner decides exactly which parts of the system each person can use.</li>
          <li><strong>Distributors and wholesalers</strong> that bill other pharmacies with batch-wise B2B invoices and credit terms — on plans that include distributor billing.</li>
        </ul>
      </section>

      <section id="getting-started" aria-labelledby="getting-started-h">
        <h2 id="getting-started-h">Getting started</h2>
        <ol class="doc-steps">
          <li><strong>Create your account.</strong> Sign up with your pharmacy details, including its registration number, and choose a plan<?= $demoDays ? ' — or start the free ' . $demoDays . '-day Demo' : '' ?>. Paid plans are paid through Razorpay's secure checkout. Confirm your email with the one-time code we send you.</li>
          <li><strong>Complete your pharmacy profile.</strong> Add your address, GSTIN, drug licence and invoice details. These print on your invoices exactly as saved.</li>
          <li><strong>Add medicines and stock.</strong> Add medicines one by one or import a CSV file, each with its pack size, prices and GST rate. Then receive stock batch by batch with expiry dates, or record a purchase from a supplier.</li>
          <li><strong>Start billing.</strong> Open <em>New Bill</em>, search or scan a medicine, enter the quantity and complete the sale. Print the invoice or share it with the customer.</li>
          <li><strong>Review your day.</strong> The dashboard shows today's sales and anything that needs attention, such as expired, expiring, low or out-of-stock medicines.</li>
        </ol>
      </section>

      <section id="features" aria-labelledby="features-h">
        <h2 id="features-h">Key features</h2>
        <p class="doc-note"><i class="bi bi-info-circle" aria-hidden="true"></i><span>Some features depend on your plan. The <a href="/pricing">pricing and plan comparison</a> shows exactly what each plan includes.</span></p>
        <p>The sections below explain each part of the platform. For a shorter overview, see the <a href="/features">pharmacy software features page</a>.</p>
      </section>

      <section id="pharmacy" aria-labelledby="pharmacy-h">
        <h2 id="pharmacy-h">Pharmacy profile and settings</h2>
        <p>The pharmacy owner manages the business details that appear on invoices: name, address, city and PIN, state, phone, email, GSTIN, drug licence number and registration number. Optional invoice settings include bank details, UPI ID, terms and conditions, and an authorised signatory. Nothing is printed for a field that is left empty.</p>
        <p>Under <em>Printer settings</em> you choose how invoices print — automatically by bill type or a fixed format — and can run a test print to check the layout on your own printer.</p>
      </section>

      <section id="inventory" aria-labelledby="inventory-h">
        <h2 id="inventory-h">Inventory management</h2>
        <p>Stock is tracked per batch, each with its own expiry date, and counted in the smallest unit (for example a tablet). Prices are set per pack, so a strip can still be sold loose by the tablet.</p>
        <ul>
          <li><strong>Batch and expiry tracking:</strong> every batch keeps its own quantity and expiry date, and sales take stock from the batch that expires first.</li>
          <li><strong>Alerts:</strong> expired, expiring-soon, low-stock and out-of-stock medicines are listed so you can reorder, sell first or write off in time.</li>
          <li><strong>Stock history:</strong> every sale, purchase, return and write-off is recorded as a stock movement, so the on-screen count can always be traced.</li>
          <li><strong>Bulk import:</strong> add many medicines at once from a CSV file.</li>
        </ul>
      </section>

      <section id="billing" aria-labelledby="billing-h">
        <h2 id="billing-h">Billing and POS</h2>
        <p>The <em>New Bill</em> screen is built for a busy counter and can be used entirely from the keyboard: search by name or scan a barcode, set the quantity and complete the sale.</p>
        <div class="doc-cards">
          <div class="doc-card"><h3><i class="bi bi-receipt" aria-hidden="true"></i> At the counter</h3>
            <ul><li>Line and whole-bill discounts</li><li>Cash, UPI, card or split payments, with change calculated</li><li>Customer name or phone on the bill</li></ul></div>
          <div class="doc-card"><h3><i class="bi bi-printer" aria-hidden="true"></i> Printing and sharing</h3>
            <ul><li>Thermal receipts (58 mm / 80 mm) and A4 invoices, depending on plan</li><li>PDF download for every invoice</li><li>Sharing over WhatsApp, on plans that include it</li></ul></div>
          <div class="doc-card"><h3><i class="bi bi-pencil-square" aria-hidden="true"></i> Edits and returns</h3>
            <p>An edited invoice keeps its number and stores what it looked like before each change. A return creates a separate credit note, so the original invoice is never altered.</p></div>
          <div class="doc-card"><h3><i class="bi bi-wifi-off" aria-hidden="true"></i> Offline billing</h3>
            <p>On plans with offline billing, a bill made without internet is saved on the device and synced automatically, with the same checks as an online bill.</p></div>
        </div>
      </section>

      <section id="gst" aria-labelledby="gst-h">
        <h2 id="gst-h">GST and invoicing</h2>
        <p>GST is calculated on every line from the medicine's GST rate. A sale within your own state is taxed as CGST + SGST; a sale to a buyer registered in another state is taxed as IGST. Invoices show the HSN code, the tax breakdown and the amount in words.</p>
        <p>Every invoice keeps the prices and tax exactly as they were when it was issued, so a later price change never rewrites an old invoice. On plans that include it, the <em>Tax &amp; GST</em> report summarises sales and purchases by rate and HSN, with downloads in PDF, CSV or Excel.</p>
      </section>

      <section id="barcode" aria-labelledby="barcode-h">
        <h2 id="barcode-h">Barcode support</h2>
        <ul>
          <li><strong>Scanner billing:</strong> a USB or Bluetooth barcode scanner works directly in the billing search box.</li>
          <li><strong>Camera scanning:</strong> when receiving stock or adding a medicine, you can scan with the device camera.</li>
          <li><strong>Barcode generator:</strong> print your own barcodes for products that do not have one — on plans that include the custom barcode generator.</li>
        </ul>
      </section>

      <section id="purchases" aria-labelledby="purchases-h">
        <h2 id="purchases-h">Purchases and suppliers</h2>
        <p>Keep a record for each supplier and enter purchases with the supplier's invoice number. Recording a purchase adds the stock batch by batch and stores what you paid, so profit is calculated from real costs. Each purchase carries a payment status (paid, partly paid or unpaid), and each supplier page shows its purchase history.</p>
      </section>

      <section id="customers" aria-labelledby="customers-h">
        <h2 id="customers-h">Customers and prescriptions</h2>
        <p>A customer can be saved with just a name or a phone number, and their purchase history builds up automatically. Business customers can also carry a GSTIN and registration number for B2B invoices.</p>
        <p>Prescriptions can be uploaded as JPG, PNG or PDF files (up to 8 MB) and attached to a sale or a customer. They are stored privately and only shown to your pharmacy's signed-in users.</p>
      </section>

      <section id="reports" aria-labelledby="reports-h">
        <h2 id="reports-h">Sales and profit reports</h2>
        <p>The dashboard shows today's sales and the items that need a decision. Reports cover daily and monthly sales and, for the owner, profit and loss with the cost captured at the moment of each sale — so changing a cost price later never rewrites past profit. Top medicines by profit show what actually earns. Returns are deducted from revenue, GST and profit.</p>
      </section>

      <section id="staff" aria-labelledby="staff-h">
        <h2 id="staff-h">Staff management</h2>
        <p>The owner adds staff accounts and chooses what each person can do:</p>
        <ul>
          <li>POS billing</li>
          <li>Inventory and medicines</li>
          <li>Purchases and suppliers</li>
          <li>Editing invoices</li>
          <li>Processing returns</li>
        </ul>
        <p>Reports and profit figures stay with the owner. The owner can deactivate a staff member or reset their password at any time, which signs that person out immediately. The number of users depends on your plan.</p>
      </section>

      <section id="security" aria-labelledby="security-h">
        <h2 id="security-h">Security and access control</h2>
        <p>These are the protections the platform uses today:</p>
        <ul>
          <li><strong>Separate data for every pharmacy.</strong> Every request is limited on the server to the signed-in user's own pharmacy.</li>
          <li><strong>Permissions checked on the server.</strong> Hidden menu items are not the only protection; changing a web address cannot open a screen the account is not allowed to use.</li>
          <li><strong>Passwords are never stored as text.</strong> Only a one-way bcrypt hash is kept. Password resets use a short-lived emailed code.</li>
          <li><strong>Email verification.</strong> A new pharmacy owner confirms their email with a one-time code.</li>
          <li><strong>Sign-in protection.</strong> Repeated failed sign-ins are temporarily blocked. Sessions expire after <?= $sessionHours ?> hour<?= $sessionHours === 1 ? '' : 's' ?>, and session cookies cannot be read by page scripts.</li>
          <li><strong>Protected forms.</strong> Forms and data changes carry a security token, so another website cannot submit actions on your behalf.</li>
          <li><strong>Private files.</strong> Uploaded files are checked for their real type and stored outside the public website folder.</li>
          <li><strong>Audit trail.</strong> Sign-ins, failed sign-in attempts, password changes, staff and permission changes, and administrative actions are recorded. Passwords and codes are never recorded.</li>
        </ul>
      </section>

      <section id="subscription" aria-labelledby="subscription-h">
        <h2 id="subscription-h">Account and subscription</h2>
        <h3>Plans</h3>
        <p>Each plan sets a capacity — such as the number of medicines and users — and which features are switched on. <?= $demoDays ? 'The Demo plan is a free ' . $demoDays . '-day trial. ' : '' ?>Paid plans are billed monthly or yearly; current prices are on the <a href="/pricing">pricing page</a>. Owners can upgrade from the <em>Subscription</em> page after signing in, and extra medicine capacity can be added on some plans.</p>
        <h3>Payments and renewal</h3>
        <p>Payments are made through Razorpay's checkout; card and UPI details are entered there, not on <?= $h($appName) ?>. The app shows a notice when a subscription is about to end. If it does end, your data stays viewable, but adding or changing data is paused until you renew.</p>
        <h3>Refunds</h3>
        <p>The refund window and how to request a refund are explained in the <a href="/pricing#refund">refund policy</a>.</p>
        <h3>Closing an account</h3>
        <p>When a pharmacy account is deleted, it is first deactivated: its users are signed out, nothing is erased, and it can be restored for <?= $retentionDays ?> days. After that, it may be permanently deleted, which erases the pharmacy's business data and uploaded files. Records of subscriptions, payments and the audit log are kept. The <a href="/terms">Terms &amp; Conditions</a> describe your responsibilities and ours in full.</p>
      </section>

      <section id="concepts" aria-labelledby="concepts-h">
        <h2 id="concepts-h">Key terms</h2>
        <dl>
          <dt>Base unit, pack and case</dt>
          <dd>The smallest unit (a tablet), a pack (a strip of 10) and an optional case (a box of strips). Prices are set per pack; the per-unit price is worked out for loose sales.</dd>
          <dt>Batch and FEFO</dt>
          <dd>Stock is held in batches with their own expiry dates. FEFO — first expiry, first out — means sales use the batch that expires first.</dd>
          <dt>Invoice number</dt>
          <dd>Each pharmacy has its own sequence (INV-000001, INV-000002…). An edited invoice keeps its number.</dd>
          <dt>Credit note</dt>
          <dd>The record of a return (CN-000001…). It refunds or credits returned goods without changing the original invoice.</dd>
          <dt>Retail and distributor billing</dt>
          <dd>Retail is counter billing to customers. Distributor billing is for selling to other businesses, with batch-wise lines, credit terms and the buyer's GSTIN.</dd>
        </dl>
      </section>

      <section id="faq" aria-labelledby="faq-h">
        <h2 id="faq-h">Frequently asked questions</h2>
        <div class="faq-list">
          <?php foreach ($faqItems as [$q, $a]): ?>
            <details class="faq-item">
              <summary><?= $h($q) ?><i class="bi bi-chevron-down" aria-hidden="true"></i></summary>
              <p><?= $h($a) ?><?= str_starts_with($q, 'Is there a refund') ? ' <a href="/pricing#refund">Read the refund policy</a>.' : '' ?></p>
            </details>
          <?php endforeach; ?>
        </div>
      </section>

      <section id="support" aria-labelledby="support-h">
        <h2 id="support-h">Support and contact</h2>
        <ul>
          <li><strong>Pharmacy owners and staff:</strong> open a ticket from <em>Support</em> in the app menu and follow the replies there.</li>
          <?php if ($supportEmail !== ''): ?><li><strong>Email:</strong> <a href="mailto:<?= $h($supportEmail) ?>"><?= $h($supportEmail) ?></a></li><?php endif; ?>
          <?php if ($supportWa !== ''): ?><li><strong>WhatsApp:</strong> <a href="<?= $h($waGeneral) ?>" target="_blank" rel="noopener noreferrer">+<?= $h($supportWa) ?></a></li><?php endif; ?>
          <li>Or use the <a href="/contact">contact page</a>. Back to the <a href="/">pharmacy management software home page</a>.</li>
        </ul>
        <p class="doc-credit">Built by our dedicated team with a focus on making pharmacy management simpler, faster, and more accessible.</p>
      </section>

    </div>
  </div>
</section>

</main>

<?php require __DIR__ . '/../views/marketing/_footer.php'; ?>

<?php
// Structured data describing THIS page only, matching what is visible on it.
$docSchema = [
  '@context' => 'https://schema.org',
  '@type' => 'TechArticle',
  'headline' => $appName . ' Documentation',
  'description' => $pageDescription,
  'dateModified' => date('c', $updated),
  'inLanguage' => 'en-IN',
  'author' => ['@type' => 'Organization', 'name' => $appName, 'url' => $siteBase . '/'],
  'publisher' => ['@type' => 'Organization', 'name' => $appName, 'logo' => ['@type' => 'ImageObject', 'url' => $ogImage]],
];
if ($siteBase) { $docSchema['url'] = $siteBase . $canonicalPath; $docSchema['mainEntityOfPage'] = $siteBase . $canonicalPath; }
$crumbSchema = [
  '@context' => 'https://schema.org',
  '@type' => 'BreadcrumbList',
  'itemListElement' => [
    ['@type' => 'ListItem', 'position' => 1, 'name' => 'Home', 'item' => $siteBase . '/'],
    ['@type' => 'ListItem', 'position' => 2, 'name' => 'Documentation', 'item' => $siteBase . $canonicalPath],
  ],
];
?>
<script type="application/ld+json"><?= json_encode($docSchema, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG) ?></script>
<script type="application/ld+json"><?= json_encode($crumbSchema, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG) ?></script>
<script>
  // The contents list starts open (so it works without JavaScript); on tablets and phones it is collapsed so the
  // guide itself is on the first screen, and it closes again after a section is chosen.
  (function () {
    var toc = document.getElementById('docToc');
    if (!toc || !window.matchMedia) return;
    var small = window.matchMedia('(max-width: 920px)');
    if (small.matches) toc.removeAttribute('open');
    toc.addEventListener('click', function (e) { if (e.target.closest('a') && small.matches) toc.removeAttribute('open'); });
  })();
</script>
<script src="<?= ml_asset('/js/marketing.js') ?>" defer></script>
<?php require __DIR__ . '/../views/marketing/_chatwidget.php'; ?>
</body>
</html>
