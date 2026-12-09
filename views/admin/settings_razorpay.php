<?php
use App\Core\Security;
$title = 'Razorpay Configuration — JentricPharma';
require __DIR__ . '/../layouts/header.php';
$csrfField = '<input type="hidden" name="_csrf" value="'.Security::e($csrf).'">';
?>

<div class="page-head">
  <h1 class="h4 mb-1">Razorpay Configuration</h1>
  <p class="text-secondary mb-0">
    Status only — the actual Key ID / Key Secret / Webhook Secret are set in the server's <code>.env</code> file and
    are never editable or fully displayed from this screen. This avoids storing live payment credentials in the
    application database, where they'd be a bigger blast radius if the app were ever compromised.
  </p>
</div>

<?php if (!empty($flash)): ?>
  <div class="alert alert-<?= $flash['type']==='error'?'danger':'success' ?> py-2 small mt-2"><?= Security::e($flash['msg']) ?></div>
<?php endif; ?>

<div class="card-soft mt-3">
  <table class="table table-sm mb-0">
    <tr>
      <td class="text-secondary" style="width:200px">Configured</td>
      <td>
        <?php if ($configured): ?><span class="badge badge-active">Yes</span>
        <?php else: ?><span class="badge badge-suspended">No</span><?php endif; ?>
      </td>
    </tr>
    <tr>
      <td class="text-secondary">Key ID</td>
      <td><code><?= $maskedKeyId ? Security::e($maskedKeyId) : '<span class="text-danger">not set</span>' ?></code></td>
    </tr>
    <tr>
      <td class="text-secondary">Mode</td>
      <td>
        <?php if ($mode === 'live'): ?><span class="badge bg-danger">Live</span>
        <?php elseif ($mode === 'test'): ?><span class="badge bg-warning text-dark">Test</span>
        <?php else: ?><span class="text-secondary">Unknown</span><?php endif; ?>
      </td>
    </tr>
    <tr>
      <td class="text-secondary">Key Secret</td>
      <td><?= $hasSecret ? '<span class="badge badge-active">Set</span>' : '<span class="badge badge-suspended">Not set</span>' ?></td>
    </tr>
    <tr>
      <td class="text-secondary">Webhook Secret</td>
      <td><?= $hasWebhookSecret ? '<span class="badge badge-active">Set</span>' : '<span class="badge badge-suspended">Not set</span>' ?></td>
    </tr>
    <tr>
      <td class="text-secondary">Webhooks received</td>
      <td class="small">
        <?php $wh = $webhook ?? []; ?>
        <?= !empty($wh['ok']) ? 'Last verified: <strong>' . Security::e($wh['ok']) . '</strong>' . (!empty($wh['event']) ? ' (' . Security::e($wh['event']) . ')' : '') : '<span class="text-danger">None verified yet</span>' ?>
        <?= !empty($wh['rejected']) ? '<br><span class="text-danger">Last rejected (wrong secret or forged): ' . Security::e($wh['rejected']) . '</span>' : '' ?>
        <div class="text-secondary mt-1">Webhook URL for the Razorpay dashboard: <code><?= Security::e($wh['url'] ?? '/webhooks/razorpay') ?></code> (events: payment.captured, order.paid, refund.processed, payment.dispute.*).
          Payments still complete without webhooks — through the customer's browser and the "Check with Razorpay" button on the referral payments screen — but a webhook also completes a payment whose customer closed the page early.
          Some free hosts (InfinityFree included) block incoming webhooks entirely; if this stays "None verified yet" after a test payment, that is the likely reason.</div>
      </td>
    </tr>
  </table>
</div>

<div class="card-soft mt-3">
  <p class="fw-semibold mb-2"><i class="bi bi-plug me-1"></i>Test connection</p>
  <p class="text-secondary small mb-3">Creates a real ₹1.00 Razorpay order (nothing is charged — an order alone doesn't collect payment) using the keys currently in <code>.env</code>, to confirm they actually work.</p>
  <form method="post" action="/admin/settings/razorpay/test">
    <?= $csrfField ?>
    <button class="btn btn-sm btn-outline-primary"><i class="bi bi-send me-1"></i>Send test order</button>
  </form>
</div>

<div class="card-soft mt-3">
  <p class="fw-semibold mb-2"><i class="bi bi-arrow-repeat me-1"></i>Check unfinished payments with Razorpay</p>
  <p class="text-secondary small mb-3">Asks Razorpay about signups and renewals from the last 7 days that were started but never confirmed on this site (for example the customer closed the page right after paying and no webhook arrived). A payment Razorpay shows as captured, for exactly the order's amount, is completed the normal way — account or plan activated, referral commission credited once. Nothing is charged or changed at Razorpay.</p>
  <form method="post" action="/admin/settings/razorpay/reconcile">
    <?= $csrfField ?>
    <button class="btn btn-sm btn-outline-primary"><i class="bi bi-arrow-repeat me-1"></i>Check with Razorpay</button>
  </form>
</div>

<?php require __DIR__ . '/../layouts/footer.php'; ?>
