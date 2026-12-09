<?php
/**
 * JentricPharma — Terms & Conditions (STANDALONE). Same shared-file contract as public/docs.php.
 *
 * Written for this platform only. Every factual statement matches the codebase / existing published policy:
 *  - refunds: the existing policy on /pricing#refund ($refundDays from _bootstrap.php) — summarised and linked, not changed
 *  - payments: Razorpay checkout; prices from the live plan data on /pricing
 *  - third parties actually used: Razorpay, an SMTP email provider, the hosting provider, WhatsApp (share/contact links),
 *    YouTube (homepage demo video, loaded only when played) and public CDNs for fonts/icons/scripts. No analytics.
 *  - account deletion: soft delete + retention period (config app.pharmacy_retention_days) then permanent deletion
 *  - subscription lapse: data viewable, changes paused (AccessControl::requireActiveSubscription)
 * GOVERNING LAW: the business's registered city/state is not recorded in this codebase, so section 20 uses neutral
 * "competent courts in India" wording. Replace it with the specific jurisdiction once confirmed.
 */
require __DIR__ . '/../views/marketing/_bootstrap.php';

$currentPage = 'terms';
$pageTitle = 'Terms & Conditions | ' . $appName;
$pageDescription = 'The terms that apply when you use ' . $appName . ', the cloud-based pharmacy management software: accounts, subscriptions, payments, your pharmacy data, acceptable use and liability.';
$pageKeywords = 'JentricPharma terms and conditions, pharmacy software terms of service';
$canonicalPath = '/terms';
$includeSoftwareSchema = false;
$includeFaqSchema = false;

$retentionDays = max(1, (int)($cfg['app']['pharmacy_retention_days'] ?? 30));
$supportEmail = trim((string)($support['email'] ?? '')) ?: $email;
$supportWa = preg_replace('/\D+/', '', (string)($support['whatsapp'] ?? ''));
$updated = @filemtime(__FILE__) ?: time();

$sections = [
  'introduction' => 'Introduction', 'acceptance' => 'Acceptance of terms', 'service' => 'Description of the service',
  'accounts' => 'Eligibility and account registration', 'subscriptions' => 'Subscriptions and plans',
  'responsibilities' => 'Your responsibilities', 'data' => 'Pharmacy and business data', 'privacy' => 'Privacy and personal data',
  'ip' => 'Software and intellectual property', 'prohibited' => 'Prohibited activities', 'availability' => 'Availability and service changes',
  'backup' => 'Data backup and responsibility', 'third-party' => 'Third-party services', 'payments' => 'Payments and refunds',
  'termination' => 'Suspension and termination', 'medical' => 'Medical disclaimer', 'liability' => 'Limitation of liability',
  'indemnity' => 'Indemnification', 'changes' => 'Changes to these terms', 'law' => 'Governing law and jurisdiction', 'contact' => 'Contact information',
];
$n = 0;
$heading = function (string $id) use (&$n, $sections, $h) { $n++; return '<h2 id="' . $h($id) . '-h">' . $n . '. ' . $h($sections[$id]) . '</h2>'; };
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

<section class="doc-hero alt" aria-labelledby="terms-title">
  <div class="wrap">
    <div class="sec-head left">
      <span class="eyebrow"><i class="bi bi-file-earmark-text" aria-hidden="true"></i> Legal</span>
      <h1 id="terms-title">Terms &amp; Conditions</h1>
      <p>These terms govern your use of <?= $h($appName) ?>, the cloud-based pharmacy management software, and its website. Please read them carefully before creating an account.</p>
      <p class="doc-meta">Last updated <time datetime="<?= $h(date('Y-m-d', $updated)) ?>"><?= $h(date('j F Y', $updated)) ?></time></p>
    </div>
  </div>
</section>

<section class="doc-main">
  <div class="wrap doc-layout">
    <details class="doc-toc" id="docToc" open>
      <summary>Contents <i class="bi bi-chevron-down" aria-hidden="true"></i></summary>
      <nav aria-label="Terms sections">
        <ol>
          <?php foreach ($sections as $id => $label): ?><li><a href="#<?= $h($id) ?>"><?= $h($label) ?></a></li><?php endforeach; ?>
        </ol>
      </nav>
    </details>

    <div class="doc-body">

      <section id="introduction" aria-labelledby="introduction-h">
        <?= $heading('introduction') ?>
        <p><?= $h($appName) ?> (“<?= $h($appName) ?>”, “we”, “us” or “our”) provides web-based software that helps pharmacies, medical stores and pharmaceutical distributors in India manage billing, GST invoices, medicine inventory, purchases, suppliers, customers, staff access and reports. In these terms, “you” means the person or business that creates an account or uses the service, including staff members who use it under a pharmacy's account.</p>
        <p>For a plain-language description of how the platform works, see the <a href="/docs">documentation</a>.</p>
      </section>

      <section id="acceptance" aria-labelledby="acceptance-h">
        <?= $heading('acceptance') ?>
        <p>By creating an account, signing in or otherwise using <?= $h($appName) ?>, you agree to these terms. If you use the service on behalf of a pharmacy or business, you confirm that you are authorised to accept these terms for it. If you do not agree, please do not use the service.</p>
      </section>

      <section id="service" aria-labelledby="service-h">
        <?= $heading('service') ?>
        <p><?= $h($appName) ?> is software delivered over the internet. Depending on your plan, it includes tools such as point-of-sale billing, GST invoice generation, batch and expiry tracking, stock management, purchase and supplier records, customer and prescription records, staff permissions and reports. The features included in each plan are listed on the <a href="/pricing">pricing page</a> and may differ between plans.</p>
        <p>The service is a record-keeping and business management tool. It does not file returns or make decisions on your behalf.</p>
      </section>

      <section id="accounts" aria-labelledby="accounts-h">
        <?= $heading('accounts') ?>
        <ul>
          <li>You must be at least 18 years old, able to enter into a binding contract under Indian law, and authorised to act for the pharmacy or business you register.</li>
          <li>You must give accurate and complete information when registering — including the pharmacy's name, contact details and registration number — and keep it up to date.</li>
          <li>The account owner is responsible for the staff accounts they create and for the permissions they give those accounts.</li>
          <li>You are responsible for keeping login credentials confidential and for all activity under your account. Tell us promptly if you suspect unauthorised access.</li>
        </ul>
      </section>

      <section id="subscriptions" aria-labelledby="subscriptions-h">
        <?= $heading('subscriptions') ?>
        <p>Access is provided under a subscription plan. Each plan sets limits such as the number of medicines and users, and which features are available. Current plans and prices are shown on the <a href="/pricing">pricing page</a>; any trial plan, where offered, is limited in time and capacity as described there.</p>
        <ul>
          <li>Paid plans are purchased for the period you choose (for example monthly or yearly) and must be renewed to continue.</li>
          <li>You may upgrade your plan from your account. Changes take effect as shown when you make them.</li>
          <li>If a subscription or trial ends, your data remains viewable, but adding or changing data is paused until a valid plan is active again.</li>
          <li>Prices are in Indian Rupees and are subject to applicable taxes as shown at checkout and on your receipt. We may change plans or prices for future periods; a change does not affect a period you have already paid for.</li>
        </ul>
      </section>

      <section id="responsibilities" aria-labelledby="responsibilities-h">
        <?= $heading('responsibilities') ?>
        <p>When using <?= $h($appName) ?>, you agree to:</p>
        <ul>
          <li>provide accurate information and keep your account details current;</li>
          <li>protect your passwords and not share accounts between people;</li>
          <li>use the service only for lawful purposes and in line with the laws that apply to your pharmacy business, including drug, prescription, tax and consumer laws;</li>
          <li>not attempt to access accounts, data or parts of the service you are not authorised to use; and</li>
          <li>not misuse the service or interfere with its normal operation.</li>
        </ul>
        <p>You remain responsible for your business's legal and regulatory obligations — for example licensing, prescription requirements and GST filings. The software helps you keep records; it does not guarantee that your business complies with any law.</p>
      </section>

      <section id="data" aria-labelledby="data-h">
        <?= $heading('data') ?>
        <p>You own the business data you enter into <?= $h($appName) ?>, including products and medicines, inventory and batches, sales and invoices, purchases, customer information, supplier information, prescriptions, business details and any other records you or your staff enter.</p>
        <p>You are responsible for the accuracy and lawfulness of that data, including prices, tax rates and HSN codes you configure, and for having a proper basis to record any personal information about your customers. We use your data only to provide, secure and support the service, and keep each pharmacy's data separate from every other pharmacy's.</p>
      </section>

      <section id="privacy" aria-labelledby="privacy-h">
        <?= $heading('privacy') ?>
        <p>We handle personal data — such as account holders' names, email addresses and phone numbers, and the customer details you choose to record — only to operate the service. How accounts and data are protected is described in the <a href="/docs#security">security section of the documentation</a>, and what happens to data when an account closes is described under <a href="/docs#subscription">account and subscription</a>.</p>
        <p>Where you enter personal information about your own customers, you are responsible for collecting and using it in line with the law and for informing those customers where required.</p>
      </section>

      <section id="ip" aria-labelledby="ip-h">
        <?= $heading('ip') ?>
        <p>The <?= $h($appName) ?> software, source code, website, design, branding, logos, documentation and other content we provide are owned by us or our licensors and are protected by intellectual property laws. A subscription gives you a limited, non-exclusive, non-transferable right to use the service for your own business during your subscription and in line with these terms. It does not transfer ownership of the software or any part of it.</p>
      </section>

      <section id="prohibited" aria-labelledby="prohibited-h">
        <?= $heading('prohibited') ?>
        <p>You must not:</p>
        <ul>
          <li>access or try to access another user's account or another pharmacy's data;</li>
          <li>hack, probe or test the security of the service, or circumvent any security or access control;</li>
          <li>copy, modify, decompile or reverse engineer the software, except where the law expressly allows it;</li>
          <li>upload malware or any harmful code;</li>
          <li>use the service for fraudulent, misleading or unlawful activity, including selling medicines in breach of the law;</li>
          <li>overload, disrupt or abuse the service, or use automated tools to extract data from it without permission; or</li>
          <li>resell or provide the service to third parties without our written consent.</li>
        </ul>
      </section>

      <section id="availability" aria-labelledby="availability-h">
        <?= $heading('availability') ?>
        <p>We work to keep <?= $h($appName) ?> available and reliable, but we do not guarantee uninterrupted or error-free operation. The service may occasionally be unavailable because of maintenance, updates, technical problems, internet connectivity, or interruptions at third-party providers such as hosting or payment services.</p>
        <p>We may improve, change or retire features over time. Where a change materially reduces the core features of a plan you have already paid for, we will try to give reasonable notice.</p>
      </section>

      <section id="backup" aria-labelledby="backup-h">
        <?= $heading('backup') ?>
        <p>We take reasonable steps to protect the data stored in the service, but no online system can promise that data will never be lost or damaged. You are responsible for keeping your own copies of records that are important to your business — for example by downloading invoice PDFs and, on plans that include them, report and data exports.</p>
      </section>

      <section id="third-party" aria-labelledby="third-party-h">
        <?= $heading('third-party') ?>
        <p>Parts of the service rely on third-party providers, which have their own terms and privacy policies:</p>
        <ul>
          <li><strong>Razorpay</strong> processes subscription payments. Card, UPI and bank details are entered on Razorpay's checkout and are not stored by us.</li>
          <li>An <strong>email delivery provider</strong> sends account emails such as verification codes and receipts.</li>
          <li>A <strong>hosting provider</strong> runs the servers the service is hosted on.</li>
          <li><strong>WhatsApp</strong> is used when you choose to share an invoice or contact us there.</li>
          <li><strong>YouTube</strong> hosts the demo video on our home page, which loads only when you play it.</li>
          <li>Public content delivery networks serve fonts, icons and scripts used by the website.</li>
        </ul>
        <p>We are not responsible for the services, availability or policies of these third parties.</p>
      </section>

      <section id="payments" aria-labelledby="payments-h">
        <?= $heading('payments') ?>
        <p>Subscription fees are payable in advance for the chosen period through the payment options offered at checkout. A receipt is issued for each successful payment.</p>
        <p>Refunds follow our published <a href="/pricing#refund">refund policy</a>: if you are not satisfied, you may request a full refund within <?= (int)$refundDays ?> days of your first payment. After that window, fees for the current period are not refundable, though you may stop renewing at any time. Requests can be made from your account or by email to <a href="mailto:<?= $h($supportEmail) ?>"><?= $h($supportEmail) ?></a>.</p>
      </section>

      <section id="termination" aria-labelledby="termination-h">
        <?= $heading('termination') ?>
        <p>We may suspend or terminate an account if it violates these terms, is used for fraud, abuse or illegal activity, puts the security of the service or other users at risk, or remains unpaid. Where reasonable, we will tell you the reason and give you an opportunity to resolve it.</p>
        <p>When an account is deleted, it is first deactivated: its users can no longer sign in, but its data is kept and the account can be restored for <?= $retentionDays ?> days. After that period the account may be permanently deleted, which erases the pharmacy's business data and uploaded files. We keep records we need for billing, tax, security and audit purposes. If you want to close your account, contact us.</p>
      </section>

      <section id="medical" aria-labelledby="medical-h">
        <?= $heading('medical') ?>
        <p><?= $h($appName) ?> is pharmacy management software. It does not provide medical diagnosis, medical advice, treatment recommendations or professional medical consultation, and it is not a substitute for a qualified doctor or pharmacist.</p>
        <p>Medicine names, prices, stock, expiry dates and other details in the software are the records entered by your pharmacy. All decisions about dispensing and selling medicines remain the responsibility of your pharmacy and its qualified professionals.</p>
      </section>

      <section id="liability" aria-labelledby="liability-h">
        <?= $heading('liability') ?>
        <p>The service is provided on an “as is” and “as available” basis. To the extent permitted by law, we are not liable for any indirect, incidental or consequential loss — including loss of profits, revenue, business or data — arising from your use of, or inability to use, the service.</p>
        <p>To the extent permitted by law, our total liability for any claim relating to the service is limited to the subscription fees you paid us for the subscription period in which the claim arose. Nothing in these terms excludes or limits liability that cannot be excluded or limited under applicable law.</p>
      </section>

      <section id="indemnity" aria-labelledby="indemnity-h">
        <?= $heading('indemnity') ?>
        <p>You agree to indemnify us against claims, losses and reasonable costs brought by third parties that arise from your breach of these terms, your misuse of the service, or the data you enter into it — to the extent the claim is caused by you or your staff.</p>
      </section>

      <section id="changes" aria-labelledby="changes-h">
        <?= $heading('changes') ?>
        <p>We may update these terms from time to time. The latest version will always be published on this page with its “last updated” date. If a change is significant, we will try to notify account holders. Continuing to use the service after an update means you accept the updated terms.</p>
      </section>

      <section id="law" aria-labelledby="law-h">
        <?= $heading('law') ?>
        <p>These terms are governed by the laws of India. Any dispute arising from them or from your use of the service will be subject to the jurisdiction of the competent courts in India. We encourage you to contact us first so we can try to resolve any concern informally.</p>
      </section>

      <section id="contact" aria-labelledby="contact-h">
        <?= $heading('contact') ?>
        <p>For questions about these terms, contact us:</p>
        <ul>
          <li><strong>Email:</strong> <a href="mailto:<?= $h($supportEmail) ?>"><?= $h($supportEmail) ?></a></li>
          <?php if ($supportWa !== ''): ?><li><strong>WhatsApp:</strong> <a href="<?= $h($waGeneral) ?>" target="_blank" rel="noopener noreferrer">+<?= $h($supportWa) ?></a></li><?php endif; ?>
          <li>Or use our <a href="/contact">contact page</a>.</li>
        </ul>
        <p>Related pages: <a href="/">pharmacy management software home</a> · <a href="/docs">documentation</a> · <a href="/pricing">pricing and refund policy</a>.</p>
      </section>

    </div>
  </div>
</section>

</main>

<?php require __DIR__ . '/../views/marketing/_footer.php'; ?>

<?php
$crumbSchema = [
  '@context' => 'https://schema.org',
  '@type' => 'BreadcrumbList',
  'itemListElement' => [
    ['@type' => 'ListItem', 'position' => 1, 'name' => 'Home', 'item' => $siteBase . '/'],
    ['@type' => 'ListItem', 'position' => 2, 'name' => 'Terms & Conditions', 'item' => $siteBase . $canonicalPath],
  ],
];
?>
<script type="application/ld+json"><?= json_encode($crumbSchema, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG) ?></script>
<script>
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
