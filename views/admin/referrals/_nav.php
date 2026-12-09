<?php
use App\Core\Security;
$title = ($title ?? 'Referrals') . ' — Referrals — JentricPharma';
require __DIR__ . '/../../layouts/header.php';
$tabs = ['overview' => ['/admin/referrals', 'Overview'], 'partners' => ['/admin/referrals/partners', 'Administrators'], 'links' => ['/admin/referrals/links', 'Invitations'],
    'rules' => ['/admin/referrals/rules', 'Commission rules'], 'transactions' => ['/admin/referrals/transactions', 'Transactions'], 'payouts' => ['/admin/referrals/payouts', 'Payouts'], 'ledger' => ['/admin/referrals/ledger', 'Ledger & trace'],
    'flags' => ['/admin/referrals/flags', 'Review flags'], 'settings' => ['/admin/referrals/settings', 'Settings'], 'capacity' => ['/admin/referrals/capacity', 'Limits'], 'geo' => ['/admin/referrals/geo', 'Geography']];
?>
<div class="page-head">
  <h1 class="h4 mb-1">Referral programme</h1>
  <ul class="nav nav-pills small flex-wrap gap-1 mt-2">
    <?php foreach ($tabs as $k => [$href, $label]): ?>
      <li class="nav-item"><a class="nav-link py-1 px-2<?= ($tab ?? '') === $k ? ' active' : '' ?>" href="<?= $href ?>"><?= $label ?></a></li>
    <?php endforeach; ?>
  </ul>
</div>
<?php if (!empty($flash)): ?><div class="alert alert-<?= $flash['type'] === 'error' ? 'danger' : 'success' ?> py-2 small mt-2" role="status"><?= Security::e($flash['msg']) ?></div><?php endif; ?>
<?php if (empty($GLOBALS['config']['app']['pii_key'])): ?>
  <div class="alert alert-warning py-2 small mt-2"><i class="bi bi-shield-exclamation me-1"></i><strong>PII_KEY is not set.</strong> PAN and bank numbers are being encrypted with the app key. Set a dedicated PII_KEY in .env <em>before</em> collecting real data, and never change or lose it afterwards.</div>
<?php endif; ?>
