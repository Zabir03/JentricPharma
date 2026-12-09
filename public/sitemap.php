<?php
/**
 * JentricPharma — dynamic XML sitemap.
 *
 * Static robots.txt can't know the deployed domain (it's configurable via
 * APP_URL/.env), so — same pattern as public/landing.php's canonical URL —
 * this detects scheme+host from the live request instead of hardcoding one.
 *
 * Only lists real, public, non-authenticated pages. The rest of the app
 * sits behind login and is intentionally excluded (see public/robots.txt).
 */

$scheme = ((($_SERVER['HTTPS'] ?? '') !== '' && $_SERVER['HTTPS'] !== 'off')
        || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https')) ? 'https' : 'http';
$host = $_SERVER['HTTP_HOST'] ?? '';
$base = $host ? ($scheme . '://' . $host) : '';

$urls = [
    ['loc' => $base . '/',         'changefreq' => 'weekly',  'priority' => '1.0'],
    ['loc' => $base . '/features', 'changefreq' => 'weekly',  'priority' => '0.8'],
    ['loc' => $base . '/pricing',  'changefreq' => 'weekly',  'priority' => '0.8'],
    ['loc' => $base . '/docs',     'changefreq' => 'monthly', 'priority' => '0.7'],
    ['loc' => $base . '/about',    'changefreq' => 'monthly', 'priority' => '0.5'],
    ['loc' => $base . '/contact',  'changefreq' => 'monthly', 'priority' => '0.5'],
    ['loc' => $base . '/terms',    'changefreq' => 'yearly',  'priority' => '0.3'],
    ['loc' => $base . '/signup',   'changefreq' => 'monthly', 'priority' => '0.6'],
    ['loc' => $base . '/login',    'changefreq' => 'monthly', 'priority' => '0.3'],
];

header('Content-Type: application/xml; charset=utf-8');
echo '<?xml version="1.0" encoding="UTF-8"?>' . "\n";
?>
<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">
<?php foreach ($urls as $u): ?>
  <url>
    <loc><?= htmlspecialchars($u['loc'], ENT_QUOTES, 'UTF-8') ?></loc>
    <changefreq><?= $u['changefreq'] ?></changefreq>
    <priority><?= $u['priority'] ?></priority>
  </url>
<?php endforeach; ?>
</urlset>
