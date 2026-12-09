<?php
/**
 * Shared <head> metadata for every marketing page. Requires _bootstrap.php
 * already included, plus these variables set by the calling page before
 * requiring this file:
 *   $pageTitle, $pageDescription, $pageKeywords, $canonicalPath (e.g. '/features')
 *   $includeSoftwareSchema (bool) — SoftwareApplication schema (Home only)
 *   $includeFaqSchema (bool)      — FAQPage schema (only the page that
 *                                    visibly renders the full FAQ list, needs $faqs)
 *
 * Organization + WebSite JSON-LD render on every page — they describe the
 * site/company, not page-specific content, so there's nothing to duplicate.
 */
$canonicalUrl = $siteBase ? ($siteBase . $canonicalPath) : '';
?>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= $h($pageTitle) ?></title>
<link rel="icon" href="/favicon.ico" sizes="any">
<link rel="icon" type="image/svg+xml" href="/apexpharma-logo.svg">
<link rel="apple-touch-icon" href="/apexpharma-180.png">
<meta name="description" content="<?= $h($pageDescription) ?>">
<meta name="keywords" content="<?= $h($pageKeywords) ?>">
<meta name="msvalidate.01" content="FB6B1D2D41B9692EE31014B04546DFA6" />
<meta name="robots" content="index, follow">
<meta name="yandex-verification" content="74fd26ad2f01c54e" />
<?php if ($canonicalUrl): ?><link rel="canonical" href="<?= $h($canonicalUrl) ?>"><?php endif; ?>
<meta property="og:type" content="website">
<meta property="og:site_name" content="<?= $h($appName) ?>">
<meta property="og:title" content="<?= $h($pageTitle) ?>">
<meta property="og:description" content="<?= $h($pageDescription) ?>">
<?php if ($canonicalUrl): ?><meta property="og:url" content="<?= $h($canonicalUrl) ?>"><?php endif; ?>
<meta property="og:image" content="<?= $h($ogImage) ?>">
<meta property="og:image:width" content="512">
<meta property="og:image:height" content="512">
<meta property="og:image:alt" content="<?= $h($appName) ?> logo">
<meta property="og:locale" content="en_IN">
<meta name="twitter:card" content="summary">
<meta name="twitter:title" content="<?= $h($pageTitle) ?>">
<meta name="twitter:description" content="<?= $h($pageDescription) ?>">
<meta name="twitter:image" content="<?= $h($ogImage) ?>">
<?php
$orgSchema = [
  '@context' => 'https://schema.org',
  '@type' => 'Organization',
  'name' => $appName,
  'url' => $siteBase . '/',
  'logo' => $ogImage,
  'contactPoint' => [[
    '@type' => 'ContactPoint',
    'email' => $email,
    'contactType' => 'customer support',
  ]],
];
$websiteSchema = [
  '@context' => 'https://schema.org',
  '@type' => 'WebSite',
  'name' => $appName,
  'url' => $siteBase . '/',
];
?>
<script type="application/ld+json"><?= json_encode($orgSchema, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) ?></script>
<script type="application/ld+json"><?= json_encode($websiteSchema, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) ?></script>
<?php if (!empty($includeSoftwareSchema)):
  $softwareSchema = [
    '@context' => 'https://schema.org',
    '@type' => 'SoftwareApplication',
    'name' => $appName,
    'applicationCategory' => 'BusinessApplication',
    'applicationSubCategory' => 'Pharmacy Inventory Management Software',
    'operatingSystem' => 'Web, Android, iOS',
    'description' => $pageDescription,
    'url' => $canonicalUrl,
    'offers' => [
      ['@type' => 'Offer', 'name' => 'Monthly Plan', 'price' => (string)$planMonthlyPrice, 'priceCurrency' => 'INR'],
      ['@type' => 'Offer', 'name' => 'Yearly Plan', 'price' => (string)$planYearlyPrice, 'priceCurrency' => 'INR'],
    ],
  ];
?>
<script type="application/ld+json"><?= json_encode($softwareSchema, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) ?></script>
<?php endif; ?>
<?php if (!empty($includeFaqSchema) && !empty($faqs)):
  $faqSchema = [
    '@context' => 'https://schema.org',
    '@type' => 'FAQPage',
    'mainEntity' => array_map(function ($f) {
      return [
        '@type' => 'Question',
        'name' => $f[0],
        'acceptedAnswer' => ['@type' => 'Answer', 'text' => $f[1]],
      ];
    }, $faqs),
  ];
?>
<script type="application/ld+json"><?= json_encode($faqSchema, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) ?></script>
<?php endif; ?>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Sora:wght@400;500;600;700;800&family=Inter:wght@400;500;600&display=swap" rel="stylesheet">
<link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
<link rel="stylesheet" href="<?= ml_asset('/css/marketing.css') ?>">
