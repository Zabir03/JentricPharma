<?php
/**
 * Shared marketing footer. Requires _bootstrap.php already included.
 * Social URLs come from config/config.php's support.social array (one
 * place, not hardcoded per page) — see config/config.php.
 */
$socialLinks = [
  'instagram' => ['bi-instagram', 'Instagram'],
  'facebook'  => ['bi-facebook',  'Facebook'],
  'youtube'   => ['bi-youtube',   'YouTube'],
  'linkedin'  => ['bi-linkedin',  'LinkedIn'],
];
?>
<footer>
  <div class="wrap">
    <div class="foot-grid">
      <div>
        <div class="foot-brand"><span style="width:30px;height:30px;border-radius:9px;background:var(--teal);display:grid;place-items:center;color:#fff"><i class="bi bi-capsule-pill" aria-hidden="true"></i></span> <?= $h($appName) ?></div>
        <p style="max-width:34ch;margin:.8rem 0 0;font-size:.92rem">Pharmacy management software for medicines, batches, expiry, billing, purchases, sales, suppliers, and reports — built in Assam for pharmacies across India.</p>
        <div class="foot-social">
          <?php foreach ($socialLinks as $key => [$icon, $label]):
            $url = $social[$key] ?? null; ?>
            <?php if (!empty($url)): ?>
              <a href="<?= $h($url) ?>" target="_blank" rel="noopener noreferrer" aria-label="<?= $h($appName) ?> on <?= $h($label) ?>"><i class="bi <?= $icon ?>" aria-hidden="true"></i></a>
            <?php else: ?>
              <span class="foot-social-disabled" aria-disabled="true" aria-label="<?= $h($label) ?> (coming soon)" title="<?= $h($label) ?> — coming soon"><i class="bi <?= $icon ?>" aria-hidden="true"></i></span>
            <?php endif; ?>
          <?php endforeach; ?>
        </div>
      </div>
      <div class="foot-links">
        <a href="/">Home</a>
        <a href="/features">Features</a>
        <a href="/pricing">Pricing</a>
        <a href="/docs">Documentation</a>
        <a href="/about">About</a>
        <a href="/pricing#faq">FAQ</a>
        <a href="/pricing#refund">Refund Policy</a>
        <a href="/terms">Terms &amp; Conditions</a>
        <a href="/contact">Contact</a>
        <a href="<?= $h($loginUrl) ?>">Login</a>
      </div>
    </div>
    <div class="foot-bottom">
      <span>&copy; <?= date('Y') ?> <?= $h($appName) ?>. All rights reserved.</span>
      <span>Made for pharmacies.</span>
    </div>
  </div>
</footer>
