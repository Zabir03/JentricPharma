<?php
use App\Core\Security;
$title = 'Notification Settings — JentricPharma';
require __DIR__ . '/../layouts/header.php';
$csrfField = '<input type="hidden" name="_csrf" value="'.Security::e($csrf).'">';
$s = $settings;
$daysToCsv = fn($arr) => implode(', ', array_map('intval', is_array($arr) ? $arr : []));
?>

<div class="page-head">
  <h1 class="h4 mb-1">Subscription Reminder Emails</h1>
  <p class="text-secondary mb-0">Controls the automatic trial/expiry reminder emails sent by <code>cron/reminders.php</code>. Changes take effect on the next scheduled run — no code changes needed.</p>
</div>

<?php if (!empty($flash)): ?>
  <div class="alert alert-<?= $flash['type']==='error'?'danger':'success' ?> py-2 small mt-2"><?= Security::e($flash['msg']) ?></div>
<?php endif; ?>

<div class="card-soft mt-3">
  <form method="post" action="/admin/settings/notifications/save">
    <?= $csrfField ?>
    <div class="row g-3">
      <div class="col-12">
        <div class="form-check">
          <input class="form-check-input" type="checkbox" name="enabled" id="notifEnabled" value="1" <?= !empty($s['enabled']) ? 'checked' : '' ?>>
          <label class="form-check-label" for="notifEnabled">Send automatic subscription reminder emails</label>
        </div>
        <div class="form-text small">When off, <code>cron/reminders.php</code> exits immediately and sends nothing — the dashboard's own expiry banner is unaffected.</div>
      </div>

      <div class="col-12 col-md-6">
        <label class="form-label small">Free-trial reminder days *</label>
        <input name="trial_days" class="form-control form-control-sm" required
               value="<?= Security::e($daysToCsv($s['trial_days'] ?? [7, 10])) ?>" placeholder="7, 10">
        <div class="form-text small">Days since the trial started. Comma-separated, e.g. <code>7, 10</code>.</div>
      </div>
      <div class="col-12 col-md-6">
        <label class="form-label small">Expiry reminder days *</label>
        <input name="expiry_days" class="form-control form-control-sm" required
               value="<?= Security::e($daysToCsv($s['expiry_days'] ?? [7, 3, 1, 0])) ?>" placeholder="7, 3, 1, 0">
        <div class="form-text small">Days remaining before a paid subscription's expiry date. Use <code>0</code> for "expires today". Comma-separated.</div>
      </div>

      <div class="col-12 col-md-6">
        <label class="form-label small">Sender / brand name</label>
        <input name="sender_name" class="form-control form-control-sm" maxlength="100"
               value="<?= Security::e($s['sender_name'] ?? '') ?>" placeholder="JentricPharma">
      </div>
      <div class="col-12 col-md-6">
        <label class="form-label small">Reply-to email</label>
        <input type="email" name="reply_to" class="form-control form-control-sm" maxlength="150"
               value="<?= Security::e($s['reply_to'] ?? '') ?>" placeholder="support@jentricpharma.com">
        <div class="form-text small">Shown as the reply-to address; leave blank to use the platform's default support email.</div>
      </div>
    </div>
    <div class="mt-3 d-flex gap-2">
      <button class="btn btn-sm btn-primary">Save settings</button>
    </div>
  </form>
</div>

<div class="card-soft mt-3">
  <p class="fw-semibold mb-2"><i class="bi bi-envelope-check me-1"></i>Send a test email</p>
  <p class="text-secondary small mb-3">Sends the branded reminder template to your own admin account's email address — does not touch <code>reminder_log</code>, so it won't affect real dedup state.</p>
  <form method="post" action="/admin/settings/notifications/test">
    <?= $csrfField ?>
    <button class="btn btn-sm btn-outline-secondary"><i class="bi bi-send me-1"></i>Send test email to me</button>
  </form>
</div>

<?php require __DIR__ . '/../layouts/footer.php'; ?>
