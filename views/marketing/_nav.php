<?php
/**
 * Shared marketing nav. Requires _bootstrap.php already included, plus
 * $currentPage set by the calling page ('home'|'features'|'pricing'|'docs'|'about'|'contact')
 * so the matching link gets aria-current="page".
 */
$navItems = [
  'home'     => ['/',         'Home'],
  'features' => ['/features', 'Features'],
  'pricing'  => ['/pricing',  'Pricing'],
  'docs'     => ['/docs',     'Docs'],
  'about'    => ['/about',    'About'],
  'contact'  => ['/contact',  'Contact'],
];
?>
<header class="nav">
  <div class="wrap nav-inner">
    <a href="/" class="brand"><span class="logo"><i class="bi bi-capsule-pill" aria-hidden="true"></i></span><?= $h($appName) ?></a>
    <nav class="nav-links" id="navLinks" aria-label="Primary">
      <?php foreach ($navItems as $key => [$href, $label]): ?>
        <a class="lk" href="<?= $h($href) ?>"<?= $currentPage === $key ? ' aria-current="page"' : '' ?>><?= $h($label) ?></a>
      <?php endforeach; ?>
      <a class="lk nav-login" href="<?= $h($loginUrl) ?>"><i class="bi bi-box-arrow-in-right" aria-hidden="true"></i> Login</a>
      <a class="btn btn-primary btn-sm" href="/pricing">Get Started</a>
    </nav>
    <button class="menu-btn" id="menuBtn" aria-label="Open menu" aria-expanded="false" aria-controls="navLinks"><i class="bi bi-list" aria-hidden="true"></i></button>
  </div>
</header>
