<?php
/**
 * Trial (Day 7 / Day 10) and paid-subscription expiry (7/3/1/0 days before
 * ends_on) reminder emails. Run once daily from a real crontab, e.g.:
 *
 *   0 9 * * *  php /full/path/to/PharmaCloud/cron/reminders.php >> /full/path/to/PharmaCloud/storage/logs/cron.log 2>&1
 *
 * CLI-only bootstrap (mirrors database/seed.php) — deliberately does NOT
 * touch app/Core/Auth.php or app/Middleware/AccessControl.php, which are
 * $_SESSION-based and meaningless in a CLI process. Reads pharmacy/
 * subscription state directly instead.
 *
 * Never writes to any enforcement-relevant column (pharmacies.plan_expires_at,
 * subscriptions.status, etc.) — this script only reads state and sends mail.
 * Existing trial/subscription expiry ENFORCEMENT is unchanged and untouched;
 * see AccessControl::requireActiveSubscription().
 *
 * Idempotent: every send is preceded by an INSERT IGNORE into reminder_log
 * keyed on (pharmacy_id, reminder_type, reference_id) — if 0 rows are
 * affected, it was already sent (by an earlier run, or a concurrently
 * overlapping one) and is skipped. A flock() lock file also prevents two
 * invocations from running at the same time in the first place.
 */

require __DIR__ . '/../app/Core/Database.php';
require __DIR__ . '/../app/Core/Mailer.php';
require __DIR__ . '/../app/Core/ReminderLog.php';
require __DIR__ . '/../app/Core/Security.php';
require __DIR__ . '/../app/Core/EmailTemplate.php';
require __DIR__ . '/../app/Models/PlatformSettings.php';

use App\Core\Database;
use App\Core\MailerFactory;
use App\Core\ReminderLog;
use App\Core\EmailTemplate;
use App\Models\PlatformSettings;

$config = require __DIR__ . '/../config/config.php';
date_default_timezone_set($config['app']['timezone'] ?? 'UTC');

$logFile = __DIR__ . '/../storage/logs/reminders.log';
function logReminder(string $line): void {
    global $logFile;
    $dir = dirname($logFile);
    if (!is_dir($dir)) @mkdir($dir, 0750, true);
    file_put_contents($logFile, '[' . date('Y-m-d H:i:s') . '] ' . $line . "\n", FILE_APPEND | LOCK_EX);
}

// ---- single-instance lock: skip this run entirely if a previous one is
// still in progress (e.g. an overlapping/duplicate cron trigger) ----
$lockDir = __DIR__ . '/../storage/locks';
if (!is_dir($lockDir)) @mkdir($lockDir, 0750, true);
$lockFp = fopen($lockDir . '/reminders.lock', 'c');
if (!$lockFp || !flock($lockFp, LOCK_EX | LOCK_NB)) {
    logReminder('Skipped run: another instance is already in progress.');
    exit(0);
}

$db = Database::connect($config['db']);
$mailer = MailerFactory::make($config['mail'] ?? [], (string)($config['app']['env'] ?? 'production'));
$reminderLog = new ReminderLog($db);
$settings = new PlatformSettings($db);
$appName = $config['app']['name'] ?? 'JentricPharma';
$baseUrl = rtrim($config['app']['base_url'] ?? '', '/');
$supportEmail = $config['support']['email'] ?? '';

// ---- Super-Admin-configurable schedule (Stage 2) — falls back to the
// original hardcoded 7/10 (trial) and 7/3/1/0 (expiry) schedule if nothing
// has been configured yet at /admin/settings/notifications, so an
// unconfigured install behaves exactly as before. ----
$remindersEnabled = $settings->getBool('notify.sub_reminders.enabled', true);
$trialDays = $settings->getJson('notify.sub_reminders.trial_days', [7, 10]);
$expiryDays = $settings->getJson('notify.sub_reminders.expiry_days', [7, 3, 1, 0]);
if (!is_array($trialDays) || !$trialDays) { $trialDays = [7, 10]; }
if (!is_array($expiryDays) || !$expiryDays) { $expiryDays = [7, 3, 1, 0]; }
$trialDays = array_values(array_unique(array_map('intval', $trialDays)));
$expiryDays = array_values(array_unique(array_map('intval', $expiryDays)));
sort($trialDays);
sort($expiryDays);

if (!$remindersEnabled) {
    logReminder('Reminders disabled via /admin/settings/notifications — skipping run.');
    flock($lockFp, LOCK_UN);
    fclose($lockFp);
    exit(0);
}

function sendReminder(App\Core\Mailer $mailer, string $to, string $subject, string $htmlBody, string $context): bool
{
    try {
        $ok = $mailer->send($to, $subject, $htmlBody, null, true);
        logReminder(($ok ? 'Sent ' : 'Mailer declined ') . $context . " to $to");
        return $ok;
    } catch (\Throwable $e) {
        logReminder("ERROR sending $context to $to: " . $e->getMessage());
        return false;
    }
}

$sentCount = 0;

// =====================================================================
// 1) Free-trial reminders — Day 7 and Day 10 of a duration-bound plan
//    (Demo). Anchored on pharmacies.plan_started_at, which
//    PlatformAdmin::assignPlan() sets whenever a duration-bound plan is
//    assigned. Paid tiers have duration_days = NULL and never match here.
// =====================================================================
$stmt = $db->query(
    "SELECT p.id AS pharmacy_id, p.name AS pharmacy_name, p.owner_name, p.email,
            p.plan_id, p.plan_started_at, sp.name AS plan_name
       FROM pharmacies p
       JOIN subscription_plans sp ON sp.id = p.plan_id
      WHERE p.deleted_at IS NULL
        AND p.plan_expires_at IS NOT NULL
        AND p.plan_started_at IS NOT NULL
        AND sp.duration_days IS NOT NULL"
);
foreach ($stmt->fetchAll() as $row) {
    if (empty($row['email'])) continue;
    $pharmacyId = (int)$row['pharmacy_id'];

    // Already on paid cover (or admin manually gave them a real subscription
    // while still nominally on the Demo tier) — no trial reminders needed.
    if ($reminderLog->hasActivePaidSubscription($pharmacyId)) continue;

    $daysElapsed = (int)floor((time() - strtotime($row['plan_started_at'])) / 86400);
    $greeting = 'Hi ' . ($row['owner_name'] ?: $row['pharmacy_name']) . ',';
    $renewUrl = $baseUrl !== '' ? "$baseUrl/subscription" : '/subscription';

    // Same "at least N days elapsed" semantics as before (not an exact-day
    // match) — if a cron run is ever missed, the reminder still fires once
    // the threshold is crossed; ReminderLog::claim() stops it firing twice.
    foreach ($trialDays as $n) {
        if ($daysElapsed < $n) continue;
        if (!$reminderLog->claim($pharmacyId, "trial_day$n", (int)$row['plan_id'])) continue;

        $isLast = ($n === max($trialDays));
        $headline = $isLast
            ? "Your $appName free trial is ending soon"
            : "You're $n days into your $appName free trial";
        $html = EmailTemplate::render('_notice', [
            'appName' => $appName,
            'headline' => $headline,
            'greeting' => $greeting,
            'paragraphs' => [
                $isLast
                    ? "Your {$row['plan_name']} free trial of $appName is ending soon."
                    : "You've completed $n day" . ($n === 1 ? '' : 's') . " on your {$row['plan_name']} free trial of $appName.",
                $isLast
                    ? "Choose a plan now so you don't lose access to your pharmacy's data and workflows."
                    : "Take a look at your plan and see if it's time to upgrade — your data and setup carry over automatically.",
            ],
            'ctaUrl' => $renewUrl,
            'ctaLabel' => 'Review plans',
            'footerNote' => $supportEmail !== '' ? "Questions? Contact us at $supportEmail." : '',
        ]);
        if (sendReminder($mailer, $row['email'], $headline, $html, "trial_day$n")) $sentCount++;
    }
}

// =====================================================================
// 2) Paid-subscription expiry reminders — 7, 3, 1, and 0 days before
//    ends_on. Only the pharmacy's CURRENT active subscription (latest
//    ends_on among status='active' rows) is considered, so a renewed/
//    superseded old row never triggers a stale reminder.
// =====================================================================
$today = date('Y-m-d');
$horizon = date('Y-m-d', strtotime('+' . max($expiryDays) . ' days'));
$stmt = $db->prepare(
    "SELECT s.id AS sub_id, s.pharmacy_id, s.plan, s.amount, s.ends_on,
            p.name AS pharmacy_name, p.owner_name, p.email
       FROM subscriptions s
       JOIN pharmacies p ON p.id = s.pharmacy_id
      WHERE s.status = 'active'
        AND p.deleted_at IS NULL
        AND s.ends_on BETWEEN :today AND :horizon"
);
$stmt->execute(['today' => $today, 'horizon' => $horizon]);

// Keep only the row with the furthest ends_on per pharmacy (their real
// "current" subscription), so renewals never leave a stale row reminding.
$current = [];
foreach ($stmt->fetchAll() as $row) {
    $pid = (int)$row['pharmacy_id'];
    if (!isset($current[$pid]) || $row['ends_on'] > $current[$pid]['ends_on']) {
        $current[$pid] = $row;
    }
}

foreach ($current as $row) {
    if (empty($row['email'])) continue;
    $pharmacyId = (int)$row['pharmacy_id'];
    $subId = (int)$row['sub_id'];
    $greeting = 'Hi ' . ($row['owner_name'] ?: $row['pharmacy_name']) . ',';
    $renewUrl = $baseUrl !== '' ? "$baseUrl/subscription" : '/subscription';
    $daysLeft = (int)round((strtotime($row['ends_on']) - strtotime($today)) / 86400);

    foreach ($expiryDays as $n) {
        if ($daysLeft !== $n) continue;
        if (!$reminderLog->claim($pharmacyId, "sub_expiry_$n", $subId)) continue;

        $when = $n === 0 ? 'today' : ($n === 1 ? 'tomorrow' : "in $n days");
        $subject = $n === 0
            ? "Your $appName subscription expires today"
            : "Your $appName subscription expires $when";
        $html = EmailTemplate::render('_notice', [
            'appName' => $appName,
            'headline' => $subject,
            'greeting' => $greeting,
            'paragraphs' => [
                "Your {$row['plan']} subscription for {$row['pharmacy_name']} on $appName expires $when.",
                'Renew now to avoid any interruption to billing/POS.',
            ],
            'details' => [
                'Plan' => ucfirst($row['plan']),
                'Expiry date' => $row['ends_on'],
                'Amount' => 'Rs. ' . number_format((float)$row['amount'], 2),
            ],
            'ctaUrl' => $renewUrl,
            'ctaLabel' => 'Renew now',
            'footerNote' => $supportEmail !== '' ? "Questions? Contact us at $supportEmail." : '',
        ]);
        if (sendReminder($mailer, $row['email'], $subject, $html, "sub_expiry_$n")) $sentCount++;
    }
}

logReminder("Run complete. $sentCount reminder(s) sent.");
flock($lockFp, LOCK_UN);
fclose($lockFp);
