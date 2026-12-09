<?php
/**
 * JentricPharma — shared marketing-site bootstrap (STANDALONE, read-only).
 *
 * Required first by every public marketing page (public/landing.php,
 * features.php, pricing.php, about.php, contact.php). Does NOT touch the
 * admin application or any session — same "standalone" contract the old
 * single-file public/landing.php documented, just factored out so six pages
 * can share it instead of six copies drifting apart.
 *
 * ONE deliberate exception: the pricing block below makes a single,
 * read-only database query for the live capacity-tier plans/prices
 * (subscription_plans / capacity_addons — admin-configured in the app, so
 * every marketing page must reflect them automatically rather than
 * hardcoding numbers). Wrapped in its own try/catch with its own
 * short-lived PDO connection (separate from the app's), so if the database
 * is ever unreachable, pages silently fall back to a static two-plan
 * pricing display instead of failing.
 */

// Shared plan-price calculation (pure, no DB) — the same one checkout charges by.
require_once __DIR__ . '/../../app/Core/PlanPricing.php';
use App\Core\PlanPricing;

// --- Pull contact details from the existing config (read-only) ---
$cfg = @include __DIR__ . '/../../config/config.php';
if (!is_array($cfg)) { $cfg = @include __DIR__ . '/../config/config.php'; }
$support = is_array($cfg) && isset($cfg['support']) ? $cfg['support'] : [];
$social = is_array($cfg) && isset($cfg['support']['social']) ? $cfg['support']['social'] : [];
$appName = (is_array($cfg) && isset($cfg['app']['name'])) ? $cfg['app']['name'] : 'JentricPharma';

$waNumber = $support['whatsapp'] ?? '919876543210';      // digits only, intl format
$email    = $support['email']    ?? 'support@jentricpharma.app';
// Always use a root-relative path so "Login" works no matter the domain/config.
$loginUrl = '/login';
$signupUrl = '/signup';

// Pre-built contact links
function wa_link($num, $msg) { return 'https://wa.me/' . preg_replace('/\D+/', '', $num) . '?text=' . rawurlencode($msg); }
$waGeneral = wa_link($waNumber, "Hi, I'm interested in $appName. I'd like to know more.");
$waDemo    = wa_link($waNumber, "Hi, I'd like to book a demo of $appName for my pharmacy.");
function plan_wa($num, $appName, $plan) { return 'https://wa.me/' . preg_replace('/\D+/', '', $num) . '?text=' . rawurlencode("Hi, I'd like to subscribe to the $plan plan on $appName. Please share the details."); }

$h = fn($s) => htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8');

// --- Scheme/host detection, shared by every page's canonical URL + OG image ---
$scheme = ((($_SERVER['HTTPS'] ?? '') !== '' && $_SERVER['HTTPS'] !== 'off')
        || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https')) ? 'https' : 'http';
$host = $_SERVER['HTTP_HOST'] ?? (parse_url($cfg['app']['base_url'] ?? '', PHP_URL_HOST) ?: '');
$siteBase = $host ? ($scheme . '://' . $host) : '';
// PNG, not SVG: Facebook, LinkedIn and WhatsApp link previews do not render SVG og:images.
$ogImage = $siteBase . '/apexpharma-512.png';

/**
 * URL for a file under public/, with a ?v=<mtime> cache-busting query
 * string — same convention public/index.php's asset() uses for the
 * authenticated app, kept under its own name here since these marketing
 * pages are standalone files that never load index.php.
 */
if (!function_exists('ml_asset')) {
    function ml_asset(string $path): string {
        $full = __DIR__ . '/../../public' . $path;
        $mtime = @filemtime($full);
        return $mtime ? $path . '?v=' . $mtime : $path;
    }
}

// Last-resort static numbers — used ONLY if the DB query below is
// unreachable (see the try/catch), or somehow returns no priced tiers.
$planMonthlyPrice = 399;
$planYearlyPrice  = 3999;
$refundDays = 7;

// --- Live capacity-tier pricing (read-only, single query, fallback-safe) ---
$tierPlans = [];
$tierAddons = [];
$planFeatureKeys = []; // [plan code => ['export', 'reports.advanced', ...]]
try {
    $dbCfg = is_array($cfg) ? ($cfg['db'] ?? []) : [];
    if (!empty($dbCfg) && ($dbCfg['driver'] ?? 'mysql') !== 'sqlite') {
        $dsn = sprintf('mysql:host=%s;port=%s;dbname=%s;charset=%s',
            $dbCfg['host'], $dbCfg['port'], $dbCfg['database'], $dbCfg['charset'] ?? 'utf8mb4');
        $pdo = new PDO($dsn, $dbCfg['username'], $dbCfg['password'], [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_TIMEOUT => 3,
        ]);
        $tierPlans = $pdo->query(
            "SELECT id, code, name, description, medicine_limit, user_limit, invoice_monthly_limit,
                    export_monthly_limit, duration_days, price_monthly, price_yearly,
                    discount_monthly_enabled, discount_price_monthly, discount_yearly_enabled, discount_price_yearly,
                    support_level, is_featured
               FROM subscription_plans WHERE is_active = 1 ORDER BY sort_order ASC, id ASC"
        )->fetchAll(PDO::FETCH_ASSOC);
        $tierAddons = $pdo->query(
            "SELECT name, extra_medicines, price FROM capacity_addons WHERE is_active = 1 ORDER BY sort_order ASC, id ASC"
        )->fetchAll(PDO::FETCH_ASSOC);
        if ($tierPlans) {
            $idToCode = [];
            foreach ($tierPlans as $tp) { $idToCode[(int)$tp['id']] = $tp['code']; }
            $placeholders = implode(',', array_fill(0, count($idToCode), '?'));
            $fkStmt = $pdo->prepare(
                "SELECT pf.plan_id, f.`key` FROM plan_features pf
                   JOIN features f ON f.id = pf.feature_id
                  WHERE f.is_active = 1 AND pf.plan_id IN ($placeholders)"
            );
            $fkStmt->execute(array_keys($idToCode));
            foreach ($fkStmt->fetchAll(PDO::FETCH_ASSOC) as $fk) {
                $code = $idToCode[(int)$fk['plan_id']] ?? null;
                if ($code !== null) $planFeatureKeys[$code][] = $fk['key'];
            }
        }
    }
} catch (\Throwable $e) {
    $tierPlans = [];
    $tierAddons = [];
    $planFeatureKeys = [];
}
// "Starting from" price for FAQ answers / SEO structured data / the chat
// widget — the cheapest PAID (non-demo) live tier, so it stays in sync with
// whatever's actually configured in subscription_plans instead of a
// hardcoded number. Only stays at the static fallback above if the DB was
// unreachable or no priced tier exists. Uses the PAYABLE price (after any
// active admin discount — PlanPricing), i.e. what checkout actually charges.
foreach ($tierPlans as $tp) {
    $tpMonthly = PlanPricing::forCycle($tp, 'monthly')['payable'];
    if ($tp['code'] === 'demo' || $tpMonthly === null) continue;
    if (!isset($cheapestTierPrice) || $tpMonthly < $cheapestTierPrice) {
        $cheapestTierPrice = $tpMonthly;
        $planMonthlyPrice = $cheapestTierPrice;
        $tpYearly = PlanPricing::forCycle($tp, 'yearly')['payable'];
        $planYearlyPrice = $tpYearly !== null ? $tpYearly : $planYearlyPrice;
    }
}
$fmtCap = fn($n) => $n === null ? 'Unlimited' : number_format((int)$n);
$featOf = function ($row) use ($planFeatureKeys) {
    $keys = $planFeatureKeys[$row['code']] ?? [];
    return [
        'export' => in_array('export', $keys, true),
        'advanced_reports' => in_array('reports.advanced', $keys, true),
        'analytics' => in_array('analytics.advanced', $keys, true),
        'barcode_custom' => in_array('barcode.custom_generator', $keys, true),
        'distributor_mode' => in_array('business.distributor_mode', $keys, true),
        'distributor_advanced' => in_array('billing.distributor_advanced', $keys, true),
        'tax_report' => in_array('tax.report', $keys, true),
        'tax_pdf' => in_array('tax.report_pdf', $keys, true),
        'tax_export' => in_array('tax.report_export', $keys, true),
        'invoice_a4' => in_array('invoice.a4', $keys, true),
        'invoice_thermal' => in_array('invoice.thermal', $keys, true),
        'offline' => in_array('billing.offline', $keys, true),
    ];
};

// Chat-assistant pricing summary — built from the SAME live plan data as the
// Pricing page, so the chat assistant's pricing answer automatically stays
// in sync with the current plans/prices instead of going stale.
if (!empty($tierPlans)) {
    $chatPlanLines = [];
    foreach ($tierPlans as $tp) {
        $isDemoTp = $tp['code'] === 'demo';
        if ($isDemoTp) {
            $priceBit = !empty($tp['duration_days']) ? 'Free — ' . (int)$tp['duration_days'] . '-day trial' : 'Free trial';
        } elseif ($tp['price_monthly'] !== null) {
            // Payable prices (after any active discount), with the original shown alongside when discounted.
            $chatCycle = function (string $cyc) use ($tp): string {
                $pp = PlanPricing::forCycle($tp, $cyc);
                return PlanPricing::money($pp['payable']) . '/' . PlanPricing::unit($cyc)
                    . ($pp['discount_active'] ? ' (was ' . PlanPricing::money($pp['original']) . ')' : '');
            };
            $priceBit = $chatCycle('monthly');
            if ($tp['price_yearly'] !== null) {
                $priceBit .= ' or ' . $chatCycle('yearly');
            }
        } else {
            $priceBit = 'Contact us for pricing';
        }
        $userWord = ((int)($tp['user_limit'] ?? 2) === 1) ? 'user' : 'users';
        $chatPlanLines[] = '• <b>' . $h($tp['name']) . '</b> — ' . $priceBit
            . ' — up to ' . $fmtCap($tp['medicine_limit']) . ' medicines, ' . $fmtCap($tp['user_limit']) . ' ' . $userWord;
    }
    $chatPricingHtml = 'Our current plans are:<br>' . implode('<br>', $chatPlanLines)
        . '<br>See our <a href="/pricing">Pricing page</a> for the full feature comparison, or tap “Get Started” to choose one.';
} else {
    $chatPricingHtml = 'Our plans are:<br>• <b>Monthly</b> — ' . PlanPricing::money((float)$planMonthlyPrice) . '/month<br>'
        . '• <b>Yearly</b> — ' . PlanPricing::money((float)$planYearlyPrice) . '/year (best value)<br>'
        . 'Visit our <a href="/pricing">Pricing page</a> to choose and pay securely online.';
}
