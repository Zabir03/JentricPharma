<?php
/**
 * JentricPharma — Contact page (STANDALONE). See public/landing.php for the
 * shared-file contract; this page follows the exact same pattern. No
 * server-side contact form exists in the app today (WhatsApp/email only),
 * so this page matches that existing content rather than adding new
 * business logic.
 */
require __DIR__ . '/../views/marketing/_bootstrap.php';

$currentPage = 'contact';
$pageTitle = 'Contact ' . $appName . ' | Pharmacy Software Support & Sales';
$pageDescription = 'Get in touch with ' . $appName . ' on WhatsApp or email for pharmacy management software plans, renewals, upgrades, or a live demo.';
$pageKeywords = 'contact JentricPharma, pharmacy software support, pharmacy management software demo, pharmacy software WhatsApp support';
$canonicalPath = '/contact';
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

<!-- CONTACT -->
<section id="contact" class="contact">
  <div class="wrap">
    <div class="sec-head reveal">
      <span class="eyebrow"><i class="bi bi-headset" aria-hidden="true"></i> Get in touch</span>
      <h1>Get Your Pharmacy Management System Started</h1>
      <p>Reach us on WhatsApp or email about pharmacy management software plans, renewals, upgrades, or a live demo.</p>
    </div>
    <div class="contact-card reveal">
      <div class="contact-left">
        <h2 id="contactHeading">Talk to the team</h2>
        <p id="contactMsg">Tap WhatsApp for the fastest reply, or send us an email — we usually respond the same day.</p>
        <a class="cmethod" href="<?= $h($waGeneral) ?>" target="_blank" rel="noopener">
          <span class="ic ic-wa"><i class="bi bi-whatsapp"></i></span>
          <span><b>WhatsApp</b><span>Chat with us instantly</span></span>
        </a>
        <a class="cmethod" href="mailto:<?= $h($email) ?>?subject=<?= rawurlencode($appName.' enquiry') ?>">
          <span class="ic ic-mail"><i class="bi bi-envelope"></i></span>
          <span><b>Email</b><span><?= $h($email) ?></span></span>
        </a>
      </div>
      <div class="contact-right">
        <h3>Built in Assam for Indian Pharmacies</h3>
        <ul>
          <li><i class="bi bi-check2"></i> Live in a day — we help you set up</li>
          <li><i class="bi bi-check2"></i> Works on the hardware you already have</li>
          <li><i class="bi bi-check2"></i> Your data stays private and isolated</li>
          <li><i class="bi bi-check2"></i> No long lock-in — monthly option available</li>
        </ul>
        <div class="contact-actions">
          <a class="btn btn-wa" href="<?= $h($waGeneral) ?>" target="_blank" rel="noopener"><i class="bi bi-whatsapp"></i> Chat on WhatsApp</a>
          <a class="btn btn-ghost" style="border-color:#6fd3bf;color:#dcefea" href="mailto:<?= $h($email) ?>"><i class="bi bi-envelope"></i> Email us</a>
        </div>
      </div>
    </div>
    <p style="text-align:center;color:var(--muted);margin-top:24px;font-size:.92rem">
      Looking for pricing details first? <a href="/pricing" style="color:var(--teal);font-weight:600">View our plans</a>, or see <a href="/features" style="color:var(--teal);font-weight:600">everything included</a>.
    </p>
  </div>
</section>

</main>

<?php require __DIR__ . '/../views/marketing/_footer.php'; ?>

<script src="<?= ml_asset('/js/marketing.js') ?>" defer></script>
<?php require __DIR__ . '/../views/marketing/_chatwidget.php'; ?>
</body>
</html>
