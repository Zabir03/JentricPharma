<?php
/**
 * Shared branded HTML email layout — used by subscription reminders and
 * receipts (see cron/reminders.php and public/index.php's
 * sendSubscriptionReceiptEmail()). Rendered via App\Core\EmailTemplate::render().
 *
 * Table-based layout with every style inline, since email clients (Outlook
 * especially) ignore or strip <style> blocks and external stylesheets.
 *
 * Expected variables (all escaped here — callers pass raw strings):
 *   string $appName
 *   string $headline
 *   string $greeting          e.g. "Hi Owner Name,"
 *   string[] $paragraphs      each becomes its own <p>
 *   array<string,string> $details   optional label => value rows (a simple 2-col table)
 *   ?string $ctaUrl, ?string $ctaLabel   optional button
 *   string $footerNote        e.g. support contact / "you're receiving this because..."
 */
use App\Core\Security;

$e = fn($s) => Security::e((string)$s);
$paragraphs = $paragraphs ?? [];
$details = $details ?? [];
$ctaUrl = $ctaUrl ?? null;
$ctaLabel = $ctaLabel ?? null;
$footerNote = $footerNote ?? '';
?>
<!doctype html>
<html lang="en">
<head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"></head>
<body style="margin:0;padding:0;background:#f6f8f7;font-family:Arial,Helvetica,sans-serif;">
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:#f6f8f7;padding:24px 0;">
  <tr><td align="center">
    <table role="presentation" width="560" cellpadding="0" cellspacing="0" style="background:#ffffff;border-radius:12px;overflow:hidden;max-width:560px;width:100%;">
      <tr>
        <td style="background:#0f766e;padding:20px 28px;">
          <span style="color:#ffffff;font-size:18px;font-weight:bold;"><?= $e($appName) ?></span>
        </td>
      </tr>
      <tr>
        <td style="padding:28px;color:#0f1e1c;">
          <h1 style="margin:0 0 16px;font-size:20px;color:#0f1e1c;"><?= $e($headline) ?></h1>
          <?php if (!empty($greeting)): ?>
            <p style="margin:0 0 12px;font-size:14px;line-height:1.6;"><?= $e($greeting) ?></p>
          <?php endif; ?>
          <?php foreach ($paragraphs as $p): ?>
            <p style="margin:0 0 12px;font-size:14px;line-height:1.6;color:#2c3b39;"><?= $e($p) ?></p>
          <?php endforeach; ?>
          <?php if (!empty($details)): ?>
            <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="margin:16px 0;border:1px solid #e3eae8;border-radius:10px;">
              <?php foreach ($details as $label => $value): ?>
                <tr>
                  <td style="padding:8px 14px;font-size:13px;color:#5c6b68;border-bottom:1px solid #e3eae8;width:45%;"><?= $e($label) ?></td>
                  <td style="padding:8px 14px;font-size:13px;color:#0f1e1c;font-weight:bold;border-bottom:1px solid #e3eae8;"><?= $e($value) ?></td>
                </tr>
              <?php endforeach; ?>
            </table>
          <?php endif; ?>
          <?php if ($ctaUrl && $ctaLabel): ?>
            <p style="margin:20px 0;">
              <a href="<?= $e($ctaUrl) ?>" style="display:inline-block;background:#0f766e;color:#ffffff;text-decoration:none;padding:12px 22px;border-radius:999px;font-size:14px;font-weight:bold;"><?= $e($ctaLabel) ?></a>
            </p>
          <?php endif; ?>
        </td>
      </tr>
      <?php if ($footerNote !== ''): ?>
      <tr>
        <td style="padding:16px 28px;background:#f6f8f7;color:#7d918d;font-size:12px;line-height:1.5;">
          <?= $e($footerNote) ?>
        </td>
      </tr>
      <?php endif; ?>
    </table>
  </td></tr>
</table>
</body>
</html>
