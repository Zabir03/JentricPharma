<?php
/**
 * Front controller. All web requests enter here.
 * public/index.php is the document root; everything else stays outside web root.
 */

// Harden the session cookie before starting the session — PHP's own
// defaults vary by host and are often not fully locked down. Secure is
// only forced on HTTPS requests (same detection the .htaccess HTTPS
// redirect and landing.php's canonical URL already use, so local HTTP
// testing still works), HttpOnly stops JS from ever reading the cookie,
// and SameSite=Lax is defense-in-depth alongside the app's CSRF tokens.
$isHttps = ((($_SERVER['HTTPS'] ?? '') !== '' && $_SERVER['HTTPS'] !== 'off')
         || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https'));
session_set_cookie_params([
    'lifetime' => 0,
    'path'     => '/',
    'domain'   => '',
    'secure'   => $isHttps,
    'httponly' => true,
    'samesite' => 'Lax',
]);
session_name('PHARMA_SESS');
session_start();

require __DIR__ . '/../app/Core/Database.php';
require __DIR__ . '/../app/Core/Cache.php';
require __DIR__ . '/../app/Core/Security.php';
require __DIR__ . '/../app/Core/Validation.php';
require __DIR__ . '/../app/Core/Auth.php';
require __DIR__ . '/../app/Core/UnitEngine.php';
require __DIR__ . '/../app/Core/BillingEngine.php';
require __DIR__ . '/../app/Core/AmountInWords.php';
require __DIR__ . '/../app/Core/InvoiceData.php';
require __DIR__ . '/../app/Core/PosEditState.php';
require __DIR__ . '/../app/Core/PrintSample.php';
require __DIR__ . '/../app/Core/InvoiceA4Pdf.php';
require __DIR__ . '/../app/Core/SimpleXlsx.php';
require __DIR__ . '/../app/Core/TaxReportPdf.php';
require __DIR__ . '/../app/Core/SimplePdf.php';
require __DIR__ . '/../app/Core/SubscriptionReceiptPdf.php';
require __DIR__ . '/../app/Core/WhatsApp.php';
require __DIR__ . '/../app/Core/FileUpload.php';
require __DIR__ . '/../app/Core/Mailer.php';
require __DIR__ . '/../app/Core/EmailTemplate.php';
require __DIR__ . '/../app/Core/TaxReportService.php';
require __DIR__ . '/../app/Core/TaxAuditLog.php';
require __DIR__ . '/../app/Core/OfflineSync.php';
require __DIR__ . '/../app/Core/Razorpay.php';
require __DIR__ . '/../app/Core/PlanLimits.php';
require __DIR__ . '/../app/Core/PlanPricing.php';
require __DIR__ . '/../app/Core/MathCaptcha.php';
require __DIR__ . '/../app/Core/EmailOtp.php';
require __DIR__ . '/../app/Middleware/AccessControl.php';
require __DIR__ . '/../app/Models/Medicine.php';
require __DIR__ . '/../app/Models/Inventory.php';
require __DIR__ . '/../app/Models/Sale.php';
require __DIR__ . '/../app/Models/Customer.php';
require __DIR__ . '/../app/Models/Report.php';
require __DIR__ . '/../app/Models/Supplier.php';
require __DIR__ . '/../app/Models/Purchase.php';
require __DIR__ . '/../app/Models/Prescription.php';
require __DIR__ . '/../app/Models/Verification.php';
require __DIR__ . '/../app/Models/PlatformAdmin.php';
require __DIR__ . '/../app/Models/SupportTicket.php';
require __DIR__ . '/../app/Models/StaffManager.php';
require __DIR__ . '/../app/Models/PasswordReset.php';
require __DIR__ . '/../app/Models/Payment.php';
require __DIR__ . '/../app/Models/MedicineMaster.php';
require __DIR__ . '/../app/Models/PharmacyCertificate.php';
require __DIR__ . '/../app/Models/PendingSignup.php';
require __DIR__ . '/../app/Models/PharmacyProfile.php';
require __DIR__ . '/../app/Models/PlatformSettings.php';
require __DIR__ . '/../app/Models/Refund.php';
require __DIR__ . '/../app/Models/PrintSettings.php';
require __DIR__ . '/../app/Models/SaleReturn.php';
require __DIR__ . '/../app/Models/AuditLog.php';
require __DIR__ . '/../app/Core/Notifications.php';

use App\Core\Database;
use App\Core\Security;
use App\Core\EmailOtp;
use App\Core\Validation;
use App\Core\Auth;
use App\Core\UnitEngine;
use App\Core\SimplePdf;
use App\Core\InvoiceData;
use App\Core\PosEditState;
use App\Core\PrintSample;
use App\Core\InvoiceA4Pdf;
use App\Core\SimpleXlsx;
use App\Core\TaxReportPdf;
use App\Core\SubscriptionReceiptPdf;
use App\Core\WhatsApp;
use App\Core\FileUpload;
use App\Core\MailerFactory;
use App\Core\EmailTemplate;
use App\Core\TaxReportService;
use App\Core\TaxAuditLog;
use App\Core\OfflineSync;
use App\Core\Razorpay;
use App\Core\PlanLimits;
use App\Core\PlanPricing;
use App\Core\MathCaptcha;
use App\Middleware\AccessControl;
use App\Models\Medicine;
use App\Models\Inventory;
use App\Models\Sale;
use App\Models\Customer;
use App\Models\Report;
use App\Models\Supplier;
use App\Models\Purchase;
use App\Models\Prescription;
use App\Models\Verification;
use App\Models\PlatformAdmin;
use App\Models\SupportTicket;
use App\Models\StaffManager;
use App\Models\PasswordReset;
use App\Models\Payment;
use App\Models\MedicineMaster;
use App\Models\PharmacyCertificate;
use App\Models\PendingSignup;
use App\Models\PharmacyProfile;
use App\Models\PlatformSettings;
use App\Models\Refund;
use App\Models\PrintSettings;
use App\Models\SaleReturn;
use App\Models\AuditLog;

// where uploaded prescription files live (OUTSIDE the web root /public)
const PRESCRIPTION_DIR = __DIR__ . '/../storage/prescriptions';
const REG_CERT_DIR = __DIR__ . '/../storage/registration_certs';

/**
 * Mailer for verification emails. Driven by config['mail']['driver']:
 *  - 'log'  => LogMailer (writes to storage/logs/mail.log, no account needed)
 *  - 'smtp' => SmtpMailer (sends real email via your provider)
 * On any SMTP misconfiguration we fall back to the log so the app never
 * fatally breaks on a mail error.
 */
function makeMailer(): \App\Core\Mailer {
    global $config;
    return MailerFactory::make($config['mail'] ?? [], (string)($config['app']['env'] ?? 'production'));
}

$config = require __DIR__ . '/../config/config.php';

date_default_timezone_set($config['app']['timezone'] ?? 'UTC');

// Never rely on the host's php.ini default for this — explicitly force
// errors to stay out of the response body unless APP_DEBUG=true (local
// dev only). Errors are still logged either way.
ini_set('log_errors', '1');
if ($config['app']['debug']) {
    ini_set('display_errors', '1');
    error_reporting(E_ALL);
} else {
    ini_set('display_errors', '0');
    error_reporting(E_ALL & ~E_DEPRECATED & ~E_NOTICE);
}

$db     = Database::connect($config['db']);
$auth   = new Auth($db, $config['security']['session_lifetime'] ?? null);
$ac     = new AccessControl($auth);
$planLimits = new PlanLimits($db);

// crude router: path → handler
$path = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH);
$path = rtrim($path, '/') ?: '/';
$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';

/**
 * Referral programme (app/Referral). Its classes are loaded only by the requests that use them — the partner
 * portal and owner screens, signup, and the payment/refund hooks — so no other page pays for them.
 */
function referral(): \App\Referral\Context {
    static $ctx = null;
    if ($ctx === null) {
        global $config, $db;
        foreach (['Core/Crypto', 'Core/QrCode', 'Referral/Support', 'Referral/Geo', 'Referral/Partners', 'Referral/Links', 'Referral/PartnerAuth',
                  'Referral/Attribution', 'Referral/Commissions', 'Referral/Payouts', 'Referral/IdCard', 'Referral/Context', 'Referral/Web'] as $f) {
            require_once __DIR__ . '/../app/' . $f . '.php';
        }
        // PII_KEY in .env is the dedicated encryption key for PAN / bank numbers; without it the app key is used.
        \App\Core\Crypto::setKey((string)(($config['app']['pii_key'] ?? '') !== '' ? $config['app']['pii_key'] : $config['app']['key']));
        $ctx = new \App\Referral\Context($db);
        $ctx->paymentsTestMode = str_starts_with((string)($config['razorpay']['key_id'] ?? ''), 'rzp_test_');
    }
    return $ctx;
}
if (preg_match('#^/(partner(/|$)|r/|verify-partner/|admin/referrals(/|$))#', $path) || (($config['app']['partner_host'] ?? '') !== '')) {
    if ((require __DIR__ . '/../app/Referral/routes.php') === true) return;
}

// small helpers shared with views
function view(string $name, array $data = []): void {
    extract($data);
    require __DIR__ . '/../views/' . $name . '.php';
}
function redirect(string $to): void { header("Location: $to"); exit; }
/**
 * URL for a file under public/, with a ?v=<mtime> cache-busting query
 * string — lets .htaccess safely tell browsers to cache CSS/JS for a long
 * time (see public/.htaccess) without ever serving a stale copy after a
 * deploy: the moment the file's contents change, its mtime changes, so the
 * URL changes too. Falls back to the bare path if the file can't be stat'd
 * (e.g. missing), so a deploy hiccup never breaks the page.
 */
function asset(string $path): string {
    $full = __DIR__ . $path;
    $mtime = @filemtime($full);
    return $mtime ? $path . '?v=' . $mtime : $path;
}
/**
 * Append to the audit trail (activity_logs, read by the Super Admin Audit Log). $opt: target_type + target_id (what
 * the action was done TO), status 'failure' for a refused/failed attempt, label (actor name/email snapshot for an
 * actor who is not the logged-in user, e.g. a failed login). The acting user's role and name, the IP and the user
 * agent are filled in from the session/request. Never pass a password, OTP or token in $details or $opt.
 */
function logActivity(PDO $db, ?int $uid, ?int $pid, string $action, string $details='', array $opt = []): void {
    $isSelf = $uid !== null && $uid === (int)($_SESSION['user_id'] ?? 0);
    AuditLog::record($db, [
        'user_id' => $uid, 'pharmacy_id' => $pid, 'action' => $action, 'details' => $details,
        'role' => $isSelf ? ($_SESSION['role_slug'] ?? null) : ($opt['role'] ?? null),
        'label' => $opt['label'] ?? ($isSelf ? ($_SESSION['user_name'] ?? null) : null),
        'target_type' => $opt['target_type'] ?? null, 'target_id' => $opt['target_id'] ?? null,
        'status' => $opt['status'] ?? 'success',
        'ip' => $_SERVER['REMOTE_ADDR'] ?? null, 'user_agent' => $_SERVER['HTTP_USER_AGENT'] ?? null,
    ]);
}

/** Audit a forgot-password step for the (logged-out) account behind $email, attributed to that account. */
function auditPasswordResetEvent(PDO $db, string $email, string $action, string $details): void {
    $u = $db->prepare('SELECT u.id, u.pharmacy_id, u.name, r.slug FROM users u JOIN roles r ON r.id = u.role_id WHERE u.email = ? LIMIT 1');
    $u->execute([$email]);
    $row = $u->fetch();
    if (!$row) return;
    logActivity($db, (int)$row['id'], $row['pharmacy_id'] !== null ? (int)$row['pharmacy_id'] : null, $action, $details,
        ['label' => $row['name'] . ' <' . $email . '>', 'role' => $row['slug'], 'target_type' => 'user', 'target_id' => (int)$row['id']]);
}

/**
 * The invoice PDF for a sale — the A4 tax-invoice layout, built from InvoiceData like the A4 print page and the
 * thermal receipts, for retail and distributor sales on every plan. (The old "classic" retail PDF layout was
 * retired; the PDF download, WhatsApp file share and the customer's public link all use this one.)
 */
function invoicePdfBytes(array $sale, array $pharmacy, array $platformInfo): string {
    return InvoiceA4Pdf::render(InvoiceData::build($sale, $pharmacy, $platformInfo));
}

/**
 * The report period from the query string, shared by the Tax & GST screen and its exports so both
 * always describe the same rows: 'month' (default), 'fy' (Indian financial year) or 'custom'.
 * @return array{range:string,from:string,toEx:string,label:string}
 */
function taxReportRange(TaxReportService $svc, array $q): array {
    $range = $q['range'] ?? 'month';
    if ($range === 'fy') {
        $b = $svc->fyBounds((string)($q['fy'] ?? $svc->fyForDate(date('Y-m-d'))));
        return ['range' => 'fy', 'from' => $b['from'], 'toEx' => $b['to_exclusive'], 'label' => 'FY ' . $b['label']];
    }
    if ($range === 'custom') {
        $from = preg_match('/^\d{4}-\d{2}-\d{2}$/', (string)($q['from'] ?? '')) ? $q['from'] : date('Y-m-01');
        $to = preg_match('/^\d{4}-\d{2}-\d{2}$/', (string)($q['to'] ?? '')) ? $q['to'] : date('Y-m-d');
        return ['range' => 'custom', 'from' => $from, 'toEx' => date('Y-m-d', strtotime($to . ' +1 day')), 'label' => $from . ' to ' . $to];
    }
    $month = preg_match('/^\d{4}-\d{2}$/', (string)($q['month'] ?? '')) ? $q['month'] : date('Y-m');
    $from = $month . '-01';
    return ['range' => 'month', 'from' => $from, 'toEx' => date('Y-m-d', strtotime($from . ' +1 month')), 'label' => date('F Y', strtotime($from))];
}

/**
 * One medicine as the billing screen (and its offline cache) sees it: pricing,
 * GST, units and its SELLABLE batches. Purchase cost is deliberately absent.
 */
function posMedicinePayload(array $r, array $batches): array {
    return [
        'id' => (int)$r['id'], 'name' => $r['name'], 'generic_name' => $r['generic_name'], 'brand_name' => $r['brand_name'],
        'manufacturer' => $r['manufacturer'], 'hsn_code' => $r['hsn_code'], 'barcode' => $r['barcode'], 'custom_barcode' => $r['custom_barcode'],
        'base_unit' => $r['base_unit'], 'pack_unit' => $r['pack_unit'], 'case_unit' => $r['case_unit'],
        'units_per_pack' => (int)$r['units_per_pack'], 'packs_per_case' => (int)$r['packs_per_case'],
        'pack_price' => (float)$r['sale_pack_price'], 'mrp_pack' => $r['mrp_pack_price'] !== null ? (float)$r['mrp_pack_price'] : null,
        'gst_pct' => (float)$r['gst_pct'], 'default_discount_pct' => (float)$r['default_discount_pct'],
        'stock' => (int)$r['stock_units'], 'min_stock' => (int)$r['min_stock_units'],
        'batches' => array_map(fn($b) => [
            'id' => (int)$b['id'], 'batch_no' => $b['batch_no'], 'expiry' => $b['expiry_date'], 'qty' => (int)$b['qty_units'],
        ], $batches),
    ];
}

/**
 * The message to show for a caught exception on a public page: the app's own validation messages (RuntimeException etc.) are
 * meant for people, but a database error's text can reveal table and column names, so it is logged and replaced by $fallback.
 */
function publicError(\Throwable $e, string $fallback): string {
    if ($e instanceof \PDOException) {
        error_log('database error: ' . $e->getMessage());
        return $fallback;
    }
    return $e->getMessage();
}

/** Emit a JSON response and stop routing this request. */
function jsonOut(array $data, int $status = 200): void {
    http_response_code($status);
    header('Content-Type: application/json');
    echo json_encode($data);
}

/**
 * The saved printing setup as the billing / receipt / return pages use it: the format each billing type
 * resolves to (PrintSettings::resolve — plan-aware, so the browser never has to decide entitlements),
 * plus auto-print and the owner's printer label. Rendered into a JSON block read by public/js/print-prefs.js.
 */
function posPrintConfig(PDO $db, int $pid, array $caps): array {
    $s = (new PrintSettings($db))->get($pid);
    return [
        'resolved' => PrintSettings::resolveAll($s, $caps),
        'autoPrint' => $s['auto_print'], 'label' => $s['printer_label'], 'configured' => $s['configured'], 'mode' => $s['mode'],
        'caps' => ['a4' => (bool)$caps['a4'], 'thermal' => (bool)$caps['thermal']],
    ];
}

/** What the owner has not filled in yet that an invoice prints — drives the "complete your profile" hint on the billing screen. */
function profileGaps(array $ph): array {
    $gaps = [];
    if (trim((string)($ph['address'] ?? '')) === '') $gaps[] = 'address';
    if (trim((string)($ph['phone'] ?? '')) === '') $gaps[] = 'phone number';
    if (trim((string)($ph['state_code'] ?? '')) === '') $gaps[] = 'state (needed for the CGST/SGST/IGST split)';
    return $gaps;
}

/** Render the sales-return form for an invoice (also used to re-show it, with the operator's entries, after an error). */
function returnFormView(PDO $db, Auth $auth, int $pid, int $saleId, array $old = [], ?string $error = null): void {
    $el = (new SaleReturn($db, new Inventory($db)))->eligibility($pid, $saleId);
    if (!$el) { http_response_code(404); view('layouts/404'); return; }
    if ($el['sale']['status'] !== 'completed') {
        $_SESSION['flash'] = ['type' => 'error', 'msg' => 'Only a completed invoice can have a return.'];
        redirect('/pos/receipt?id=' . $saleId);
    }
    $left = array_sum(array_column($el['lines'], 'eligible_units'));
    if ($left <= 0 && $error === null) {
        $_SESSION['flash'] = ['type' => 'error', 'msg' => 'Everything on this invoice has already been returned.'];
        redirect('/pos/receipt?id=' . $saleId);
    }
    view('returns/new', [
        'auth' => $auth, 'csrf' => Security::csrfToken(), 'el' => $el, 'old' => $old, 'error' => $error,
        'reasons' => SaleReturn::REASONS, 'methods' => SaleReturn::METHODS, 'discardReasons' => SaleReturn::DISCARD_BY_DEFAULT,
        'returnKey' => bin2hex(random_bytes(16)),
        'prev' => (new SaleReturn($db, new Inventory($db)))->forSale($pid, $saleId),
    ]);
}

/**
 * Why billing writes are blocked right now, or null if they're allowed.
 * The JSON endpoints can't use AccessControl::requireActiveSubscription()
 * (it redirects, which would break a fetch() caller), so they re-check the
 * same underlying subscription/demo state and report a clean message.
 */
function posBlockedReason(AccessControl $ac, PDO $db, PlanLimits $planLimits, ?int $pid): ?string {
    if (!$pid) return 'No pharmacy context for this account.';
    if ($ac->subscriptionState($db)['state'] === 'expired') {
        return 'Your subscription has expired — renew to save new bills.';
    }
    if ($planLimits->demoState($pid)['expired']) {
        return 'Your demo has expired — upgrade your plan to save new bills.';
    }
    return null;
}

/**
 * The single JSON entry point for saving a bill, shared by
 * POST /api/pos/checkout (online) and POST /api/pos/sync (a bill queued while
 * offline) — both end in OfflineSync::syncOne() -> Sale::checkout(), so an
 * offline bill is validated, priced, GST-split, stock-checked and numbered by
 * exactly the same code as an online one. See OfflineSync for the rules.
 */
function posSubmit(PDO $db, AccessControl $ac, PlanLimits $planLimits, bool $viaQueue): void {
    $ac->requireRole('pharmacy_owner', 'staff');
    $ac->requireArea('pos');
    $pid = $ac->scopedPharmacyId();
    if (!Security::checkCsrf($_SERVER['HTTP_X_CSRF_TOKEN'] ?? null)) {
        jsonOut(['ok' => false, 'kind' => 'auth', 'message' => 'Session expired — please reload the page.'], 419);
        return;
    }
    if ($blocked = posBlockedReason($ac, $db, $planLimits, $pid)) {
        jsonOut(['ok' => false, 'kind' => 'entitlement', 'message' => $blocked]);
        return;
    }
    $payload = json_decode(file_get_contents('php://input'), true);
    if (!is_array($payload)) {
        jsonOut(['ok' => false, 'kind' => 'validation', 'message' => 'Malformed request.'], 400);
        return;
    }
    $result = OfflineSync::syncOne($db, new Sale($db, new Inventory($db)), $planLimits, $pid, (int)$_SESSION['user_id'], $payload, $viaQueue);
    if (!empty($result['ok']) && empty($result['already_processed'])) {
        $bt = $result['billing_type'] ?? 'retail';
        logActivity($db, $_SESSION['user_id'], $pid, 'sale',
            'Invoice ' . $result['invoice_no'] . ' ₹' . $result['grand_total'] . ($bt === 'distributor' ? ' (distributor)' : '') . ($viaQueue ? ' (synced from offline)' : ''));
        TaxAuditLog::record($db, 'sale_created', $pid, $_SESSION['user_id'], 'sales', $result['sale_id'], null, [
            'invoice_no' => $result['invoice_no'], 'grand_total' => $result['grand_total'], 'billing_type' => $bt,
        ], $viaQueue ? 'Synced from offline POS queue' : '');
    }
    jsonOut($result);
}

/**
 * Decide what to actually charge for a billing cadence ('monthly'|'yearly').
 * If the pharmacy has a capacity tier with a real price set for that
 * cadence, use it (this is what makes the pricing cards commercially
 * accurate). Otherwise fall back to the flat legacy rate from config —
 * covers pharmacies with no tier assigned yet, and an admin who left a
 * tier's price blank. Never blocks checkout (fail-open, like the existing
 * subscription-state checks).
 */
/** Consistent message when a route is blocked by the feature-permission catalog. */
function featureUpgradeMessage(): string {
    return "This feature isn't included in your current plan. Upgrade your subscription to access it.";
}

/**
 * The price to charge for a capacity tier + billing cadence, or null if
 * there isn't one (no tier assigned, or the tier has no price set for
 * that cadence) — every call site treats null as "block checkout with a
 * clear message", never as license to fall back to a stale flat rate.
 *
 * The amount is the PAYABLE price from PlanPricing::forCycle() — the tier's
 * active admin-set discount for that cycle if there is one, else its original
 * price (identical to before when no discount is switched on). A payable price
 * below PlanPricing::MIN_CHARGE (Razorpay's ₹1 minimum, e.g. a free Demo tier
 * saved as 0.00) is also null: it can never be charged online, so it must not
 * be offered as a "Pay & activate" option.
 */
function resolveCheckoutAmount(PDO $db, ?int $capacityPlanId, string $cadence): ?float {
    if (!$capacityPlanId) {
        return null;
    }
    $cycle = $cadence === 'yearly' ? 'yearly' : 'monthly';
    $stmt = $db->prepare("SELECT price_$cycle, discount_{$cycle}_enabled, discount_price_$cycle
                            FROM subscription_plans WHERE id = :id AND is_active = 1 LIMIT 1");
    $stmt->execute(['id' => $capacityPlanId]);
    $row = $stmt->fetch(PDO::FETCH_ASSOC);
    if (!$row) {
        return null;
    }
    return PlanPricing::chargeable(PlanPricing::forCycle($row, $cycle)['payable']);
}

/**
 * Email a payment confirmation receipt (with a PDF attached) to the
 * pharmacy owner, once a payment has actually been confirmed as paid.
 * Call this ONLY from a spot that has just confirmed payment AND created
 * the subscription — every existing call site already guards against
 * double-processing (Payment::markPaid()'s return value / the pending
 * signup's 'pending'-status check), so calling this right next to
 * createSubscription() sends exactly one receipt per successful payment.
 *
 * Purely additive: never touches subscriptions/payments/pharmacies, only
 * reads from them. All failures (bad SMTP config, no owner email on file,
 * a PDF-rendering hiccup) are swallowed here — same best-effort pattern
 * as every other notification email in this app (OTP, password reset) —
 * so a mail problem can never affect a payment that already succeeded.
 */
function sendSubscriptionReceiptEmail(
    PDO $db, array $config, int $pharmacyId,
    string $cadence, float $amount, string $startsOn, string $endsOn, string $transactionId
): void {
    try {
        // Recipient: the pharmacy owner's login email (same lookup
        // PasswordReset::ownerOfPharmacy() uses), falling back to the
        // pharmacy's own contact email if no owner user is found.
        $ownerStmt = $db->prepare(
            "SELECT u.email FROM users u
               JOIN roles r ON r.id = u.role_id
              WHERE u.pharmacy_id = :pid AND r.slug = 'pharmacy_owner'
              ORDER BY u.id ASC LIMIT 1"
        );
        $ownerStmt->execute(['pid' => $pharmacyId]);
        $to = $ownerStmt->fetchColumn() ?: null;

        $phStmt = $db->prepare(
            'SELECT p.name AS pharmacy_name, p.email AS pharmacy_email, sp.name AS tier_name
               FROM pharmacies p
               LEFT JOIN subscription_plans sp ON sp.id = p.plan_id
              WHERE p.id = :id LIMIT 1'
        );
        $phStmt->execute(['id' => $pharmacyId]);
        $ph = $phStmt->fetch() ?: [];
        if (!$to) $to = $ph['pharmacy_email'] ?? null;
        if (!$to) return; // no address on file for this pharmacy — nothing to send to

        $appName = $config['app']['name'] ?? 'JentricPharma';
        $planName = !empty($ph['tier_name'])
            ? $ph['tier_name'] . ' (' . ucfirst($cadence) . ')'
            : ucfirst($cadence) . ' plan';
        $purchaseDate = date('Y-m-d H:i:s');

        // ---- GST snapshot (Stage 3) — computed ONCE per payments row, from
        // platform.gst.* settings AS THEY ARE RIGHT NOW, then persisted.
        // A later edit to those settings can never change what's already
        // been snapshotted here — see migration_034's comment. ----
        $ps = new PlatformSettings($db);
        $gstEnabled = $ps->getBool('platform.gst.enabled', false);
        $gstRate = (float)($ps->get('platform.gst.rate') ?: '18');
        $platformGstin = $ps->get('platform.gst.gstin', '') ?? '';
        $platformBizName = $ps->get('platform.gst.business_name') ?: $appName;
        $platformAddress = $ps->get('platform.gst.address', '') ?? '';

        $receiptNo = null; $taxable = null; $gstAmount = null; $rateApplied = null; $gstinSnapshot = null;
        $payStmt = $db->prepare(
            'SELECT id, receipt_no, gst_rate_applied, gst_taxable_value, gst_amount, platform_gstin_snapshot
               FROM payments WHERE razorpay_payment_id = :tid ORDER BY id DESC LIMIT 1'
        );
        $payStmt->execute(['tid' => $transactionId]);
        $paymentRow = $payStmt->fetch();
        if ($paymentRow) {
            if (!empty($paymentRow['receipt_no'])) {
                // Already snapshotted (e.g. this receipt is being re-sent) —
                // reuse exactly what was stored, never recompute.
                $receiptNo = $paymentRow['receipt_no'];
                $taxable = $paymentRow['gst_taxable_value'];
                $gstAmount = $paymentRow['gst_amount'];
                $rateApplied = $paymentRow['gst_rate_applied'];
                $gstinSnapshot = $paymentRow['platform_gstin_snapshot'];
            } else {
                $receiptNo = sprintf('RCPT-%06d', (int)$paymentRow['id']);
                if ($gstEnabled) {
                    $taxable = round($amount / (1 + $gstRate / 100), 2);
                    $gstAmount = round($amount - $taxable, 2);
                    $rateApplied = $gstRate;
                    $gstinSnapshot = $platformGstin;
                }
                $db->prepare(
                    'UPDATE payments SET receipt_no=:rn, gst_rate_applied=:gr, gst_taxable_value=:tv,
                            gst_amount=:ga, platform_gstin_snapshot=:gs WHERE id=:id'
                )->execute([
                    'rn' => $receiptNo, 'gr' => $rateApplied, 'tv' => $taxable,
                    'ga' => $gstAmount, 'gs' => $gstinSnapshot, 'id' => $paymentRow['id'],
                ]);
            }
        }

        $details = [
            'Plan' => $planName,
            'Purchase date' => date('d M Y, H:i', strtotime($purchaseDate)),
            'Valid' => "$startsOn to $endsOn",
        ];
        if ($receiptNo) $details['Receipt number'] = $receiptNo;
        if ($taxable !== null && $gstAmount !== null) {
            $details['Taxable value'] = 'Rs. ' . number_format((float)$taxable, 2);
            $details['GST (' . rtrim(rtrim(number_format((float)$rateApplied, 2), '0'), '.') . '%)'] = 'Rs. ' . number_format((float)$gstAmount, 2);
        }
        $details['Amount paid'] = 'Rs. ' . number_format($amount, 2);
        $details['Payment status'] = 'Paid';
        $details['Transaction ID'] = $transactionId;

        $html = EmailTemplate::render('_notice', [
            'appName' => $appName,
            'headline' => 'Payment confirmation — subscription receipt',
            'greeting' => 'Hi,',
            'paragraphs' => ['Thank you for your payment — your subscription is now active. A PDF copy of this receipt is attached for your records.'],
            'details' => $details,
            'footerNote' => "Thank you for using $appName.",
        ]);

        $pdf = SubscriptionReceiptPdf::render([
            'app_name'                => $appName,
            'pharmacy_name'           => $ph['pharmacy_name'] ?? '',
            'plan_name'               => $planName,
            'purchase_date'           => $purchaseDate,
            'starts_on'               => $startsOn,
            'ends_on'                 => $endsOn,
            'amount'                  => $amount,
            'status'                  => 'paid',
            'transaction_id'          => $transactionId,
            'receipt_no'              => $receiptNo,
            'gst_rate_applied'        => $rateApplied,
            'gst_taxable_value'       => $taxable,
            'gst_amount'              => $gstAmount,
            'platform_gstin'          => $gstinSnapshot,
            'platform_business_name'  => $platformBizName,
            'platform_address'        => $platformAddress,
        ]);

        makeMailer()->send($to, "Payment confirmation - $appName subscription", $html, [
            'filename' => 'subscription-receipt-' . $transactionId . '.pdf',
            'mime'     => 'application/pdf',
            'content'  => $pdf,
        ], true);
    } catch (\Throwable $e) {
        error_log('Subscription receipt email failed for pharmacy #' . $pharmacyId . ': ' . $e->getMessage());
    }
}

/**
 * Reconstructs the data SubscriptionReceiptPdf::render() needs for a given
 * `payments` row, for on-demand viewing (as opposed to sendSubscriptionReceiptEmail()
 * above, which builds the same shape at payment-confirmation time).
 *
 * Only ever offered for 'monthly'/'yearly' plan payments that reached 'paid' —
 * an admin-created subscription never has a payments row at all, and an addon
 * payment isn't a subscription receipt.
 *
 * The exact subscription that payment created is found without any schema
 * change: applySubscriptionPayment() (above) always writes
 * "...via Razorpay payment {paymentId}" into subscriptions.notes, so the
 * payment's own razorpay_payment_id reliably matches back to one row. If no
 * match is found (e.g. notes were hand-edited), starts_on/ends_on are left
 * as '—' — never fabricated.
 */
function buildSubscriptionReceiptData(PDO $db, array $config, array $payment): ?array
{
    if ($payment['status'] !== 'paid' || !in_array($payment['plan'], ['monthly', 'yearly'], true)) {
        return null;
    }
    $pharmacyId = (int)$payment['pharmacy_id'];
    $paymentId  = (string)($payment['razorpay_payment_id'] ?? '');

    $phStmt = $db->prepare(
        'SELECT p.name AS pharmacy_name, sp.name AS tier_name
           FROM pharmacies p
           LEFT JOIN subscription_plans sp ON sp.id = p.plan_id
          WHERE p.id = :id LIMIT 1'
    );
    $phStmt->execute(['id' => $pharmacyId]);
    $ph = $phStmt->fetch() ?: [];

    $startsOn = null;
    $endsOn = null;
    if ($paymentId !== '') {
        // Escape LIKE wildcards in the payment id before matching against notes.
        $needle = '%' . str_replace(['%', '_'], ['\\%', '\\_'], $paymentId) . '%';
        $subStmt = $db->prepare(
            "SELECT starts_on, ends_on FROM subscriptions
              WHERE pharmacy_id = :pid AND notes LIKE :needle ESCAPE '\\\\'
              ORDER BY id DESC LIMIT 1"
        );
        $subStmt->execute(['pid' => $pharmacyId, 'needle' => $needle]);
        $subRow = $subStmt->fetch();
        if ($subRow) {
            $startsOn = $subRow['starts_on'];
            $endsOn = $subRow['ends_on'];
        }
    }

    $appName = $config['app']['name'] ?? 'JentricPharma';
    $planName = !empty($ph['tier_name'])
        ? $ph['tier_name'] . ' (' . ucfirst($payment['plan']) . ')'
        : ucfirst($payment['plan']) . ' plan';

    $ps = new PlatformSettings($db);

    return [
        'app_name'               => $appName,
        'pharmacy_name'          => $ph['pharmacy_name'] ?? '',
        'plan_name'              => $planName,
        'purchase_date'          => $payment['paid_at'] ?? $payment['created_at'],
        'starts_on'              => $startsOn ?? '—',
        'ends_on'                => $endsOn ?? '—',
        'amount'                 => (float)$payment['amount'],
        'status'                 => 'paid',
        'transaction_id'         => $paymentId !== '' ? $paymentId : ('order ' . $payment['razorpay_order_id']),
        // Read straight from the payments row — NEVER recomputed from
        // current settings here, so an old receipt (or one from before
        // GST was configured) always shows exactly what was true when it
        // was actually issued, never today's rate. Null on older rows
        // simply means "no GST breakdown was captured for this payment."
        'receipt_no'             => $payment['receipt_no'] ?? null,
        'gst_rate_applied'       => $payment['gst_rate_applied'] ?? null,
        'gst_taxable_value'      => $payment['gst_taxable_value'] ?? null,
        'gst_amount'             => $payment['gst_amount'] ?? null,
        'platform_gstin'         => $payment['platform_gstin_snapshot'] ?? null,
        'platform_business_name' => $ps->get('platform.gst.business_name') ?: $appName,
        'platform_address'      => $ps->get('platform.gst.address', '') ?? '',
    ];
}

/**
 * "Check with Razorpay": completes payments that were made but never reached the site — the customer closed the page before
 * the browser callback ran AND the webhook could not get through (free hosts such as InfinityFree block incoming webhooks).
 * For each recent unfinished signup / subscription order it asks Razorpay's API (outbound calls work everywhere) which
 * payments exist for that order, and applies a captured one of exactly the order's amount through the SAME functions the
 * callback and webhook use — so activation, referral attribution and commissions behave identically and stay idempotent.
 * Read-only towards Razorpay; never creates, captures or refunds anything there.
 */
function reconcileRazorpayOrders(PDO $db, array $config, int $maxOrders = 25): array
{
    $rzCfg = $config['razorpay'] ?? [];
    $rz = new Razorpay($rzCfg['key_id'] ?? '', $rzCfg['key_secret'] ?? '');
    if (!$rz->isConfigured()) throw new \RuntimeException('Razorpay keys are not set in .env.');
    $out = ['checked' => 0, 'completed' => [], 'unpaid' => 0, 'errors' => []];
    $since = date('Y-m-d H:i:s', time() - 7 * 86400);
    $settled = date('Y-m-d H:i:s', time() - 120); // leave checkouts that may still be in progress alone
    $captured = function (array $items, int $paise): ?array {
        foreach ($items as $p) {
            if (($p['status'] ?? '') === 'captured' && (int)($p['amount'] ?? -1) === $paise && strtoupper((string)($p['currency'] ?? '')) === 'INR'
                && preg_match('/^pay_[A-Za-z0-9]{6,40}$/', (string)($p['id'] ?? ''))) return $p;
        }
        return null;
    };
    $pendingModel = new PendingSignup($db);
    $st = $db->prepare("SELECT * FROM pending_signups WHERE status = 'pending' AND created_at >= ? AND created_at <= ? ORDER BY id DESC LIMIT " . (int)$maxOrders);
    $st->execute([$since, $settled]);
    foreach ($st->fetchAll() as $pending) {
        $out['checked']++;
        try {
            $p = $captured($rz->orderPayments((string)$pending['razorpay_order_id']), (int)round((float)$pending['amount'] * 100));
            if (!$p) { $out['unpaid']++; continue; }
            $r = createAccountFromPendingSignup($db, $config, $pendingModel, $pending, (string)$p['id']);
            if ($r['created']) $out['completed'][] = 'signup ' . $pending['email'] . ' (' . $p['id'] . ')';
        } catch (\Throwable $e) { $out['errors'][] = $pending['razorpay_order_id'] . ': ' . publicError($e, 'database error'); }
    }
    $payModel = new Payment($db);
    $st = $db->prepare("SELECT * FROM payments WHERE status <> 'paid' AND razorpay_order_id IS NOT NULL AND created_at >= ? AND created_at <= ? ORDER BY id DESC LIMIT " . (int)$maxOrders);
    $st->execute([$since, $settled]);
    foreach ($st->fetchAll() as $row) {
        $out['checked']++;
        try {
            $p = $captured($rz->orderPayments((string)$row['razorpay_order_id']), (int)round((float)$row['amount'] * 100));
            if (!$p) { $out['unpaid']++; continue; }
            if ($payModel->markPaid((int)$row['id'], (int)$row['pharmacy_id'], (string)$p['id'], 'reconciled')) {
                if (!empty($row['addon_id'])) applyAddonPayment($db, $row, (string)$p['id']);
                else applySubscriptionPayment($db, $config, $row, (string)$p['id']);
                $out['completed'][] = 'pharmacy #' . (int)$row['pharmacy_id'] . ' ' . $row['plan'] . ' (' . $p['id'] . ')';
            }
        } catch (\Throwable $e) { $out['errors'][] = $row['razorpay_order_id'] . ': ' . publicError($e, 'database error'); }
    }
    return $out;
}

/**
 * Turns a paid-for PendingSignup into a real pharmacy + owner user +
 * subscription, atomically. Shared by BOTH /signup/verify (the browser
 * callback) and the Razorpay webhook, so a signup completes reliably even
 * if the browser closes right after paying — and the two paths can never
 * behave differently from each other, because they call this same function.
 *
 * Idempotent: if this pending signup was already completed (e.g. the
 * webhook and the browser callback both fire), it does NOT create a second
 * pharmacy — it just reports success and returns the existing user.
 */
function createAccountFromPendingSignup(
    PDO $db, array $config, \App\Models\PendingSignup $pendingModel, array $pending, string $paymentId
): array {
    if ($pending['status'] !== 'pending') {
        // Already handled by the other path (webhook vs browser race) —
        // fetch the user that was created then, so the caller can still log
        // them in, without creating anything new.
        if (!empty($pending['created_pharmacy_id'])) {
            $u = $db->prepare(
                'SELECT u.*, r.slug AS role_slug, r.name AS role_name
                   FROM users u JOIN roles r ON r.id = u.role_id
                  WHERE u.pharmacy_id = :pid AND u.email = :email LIMIT 1'
            );
            $u->execute(['pid' => $pending['created_pharmacy_id'], 'email' => $pending['email']]);
            return ['created' => false, 'already_done' => true, 'user' => $u->fetch() ?: null];
        }
        return ['created' => false, 'already_done' => true, 'user' => null];
    }

    $pa = new \App\Models\PlatformAdmin($db);
    $db->beginTransaction();
    try {
        $pharmacyId = $pa->createPharmacy([
            'name' => $pending['pharmacy_name'], 'owner_name' => $pending['owner_name'],
            'email' => $pending['email'], 'phone' => $pending['phone'],
            'gst_number' => $pending['gst_number'] ?? null,
            'registration_number' => $pending['registration_number'],
        ]);
        $ownerRoleId = (int)$db->query("SELECT id FROM roles WHERE slug='pharmacy_owner'")->fetchColumn();
        // email_verified_at comes from the signup form's one-time-code check (EmailOtp). A pending signup created before
        // that check existed has NULL here, and that owner verifies with a code at first sign-in, as before.
        $ins = $db->prepare(
            'INSERT INTO users (pharmacy_id, role_id, name, email, phone, password_hash, status, email_verified_at)
             VALUES (:pid, :role, :name, :email, :phone, :hash, "active", :verified)'
        );
        $ins->execute([
            'pid' => $pharmacyId, 'role' => $ownerRoleId, 'name' => $pending['owner_name'],
            'email' => $pending['email'], 'phone' => $pending['phone'], 'hash' => $pending['password_hash'],
            'verified' => $pending['email_verified_at'] ?? null,
        ]);
        $newUserId = (int)$db->lastInsertId();
        $ends = \App\Models\PlatformAdmin::deriveEnd(date('Y-m-d'), $pending['plan']);
        $pa->createSubscription($pharmacyId, [
            'plan' => $pending['plan'], 'amount' => $pending['amount'],
            'starts_on' => date('Y-m-d'), 'ends_on' => $ends, 'status' => 'active',
            'notes' => 'Self-signup via Razorpay payment ' . $paymentId,
        ]);
        $db->commit();
        sendSubscriptionReceiptEmail($db, $config, $pharmacyId, $pending['plan'], (float)$pending['amount'], date('Y-m-d'), $ends, $paymentId);
    } catch (\Throwable $e) {
        $db->rollBack();
        // A duplicate-email error here means the OTHER path (webhook vs
        // browser callback) won the same race and already created this
        // account moments ago — that's success, not a failure, even though
        // THIS call's own insert lost. Report it as already_done (with the
        // real user) instead of a scary "contact support" error to a
        // customer whose payment and signup actually succeeded.
        if ($e->getCode() === '23000') {
            $u = $db->prepare(
                'SELECT u.*, r.slug AS role_slug, r.name AS role_name
                   FROM users u JOIN roles r ON r.id = u.role_id
                  WHERE u.email = :email LIMIT 1'
            );
            $u->execute(['email' => $pending['email']]);
            $winner = $u->fetch();
            if ($winner) {
                return ['created' => false, 'already_done' => true, 'user' => $winner];
            }
        }
        return ['created' => false, 'already_done' => false, 'user' => null, 'message' => publicError($e, 'Could not create your account. Please contact support.')];
    }
    try {
        logActivity($db, $newUserId, $pharmacyId, 'account_create', 'Self-signup (paid, payment ' . $paymentId . '): pharmacy and owner account created',
            ['label' => $pending['owner_name'] . ' <' . $pending['email'] . '>', 'role' => 'pharmacy_owner', 'target_type' => 'pharmacy', 'target_id' => $pharmacyId]);
    } catch (\Throwable $e) { error_log('account_create audit failed: ' . $e->getMessage()); }

    // Auto-assign the capacity tier the customer chose on the pricing page
    // (best-effort — an unknown/renamed tier code must never block account
    // creation, which has already succeeded at this point). Logged (not
    // silently swallowed) so a stale/renamed tier code is at least
    // discoverable instead of a customer silently ending up unrestricted.
    if (!empty($pending['desired_tier'])) {
        try {
            $tierStmt = $db->prepare('SELECT id FROM subscription_plans WHERE code = :code AND is_active = 1 LIMIT 1');
            $tierStmt->execute(['code' => $pending['desired_tier']]);
            $tierId = $tierStmt->fetchColumn();
            if ($tierId) {
                $pa->assignPlan($pharmacyId, (int)$tierId);
            } else {
                error_log("Signup tier auto-assign: unknown/inactive tier code '{$pending['desired_tier']}' for pharmacy #$pharmacyId (payment $paymentId) — left unassigned.");
            }
        } catch (\Throwable $e) {
            error_log("Signup tier auto-assign failed for pharmacy #$pharmacyId (payment $paymentId): " . $e->getMessage());
        }
    }

    $marked = $pendingModel->markCompleted((int)$pending['id'], $pharmacyId);
    if (!$marked) {
        // Someone else (webhook vs browser race) completed it in the tiny
        // gap between our check and now. The account still only got
        // created ONCE (we're inside the very code that just made it), so
        // this is safe — just report success.
    }

    // Referral: bind the pharmacy to the referrer snapshotted at checkout, then credit commissions for this verified
    // payment. Runs after everything above has succeeded and can never undo or block the account (failures are flagged).
    try { referral()->afterPaidSignup($pending, $pharmacyId, $paymentId); } catch (\Throwable $e) { error_log('signup referral hook failed: ' . $e->getMessage()); }

    // Only a legacy (pre-verification) pending signup still needs the post-account code.
    if (empty($pending['email_verified_at'])) {
        try {
            $verif = new \App\Models\Verification($db, makeMailer());
            $verif->issue($newUserId, $pending['email'], $config['app']['name'] ?? 'BharatPharmSys');
        } catch (\Throwable $e) { /* best-effort — they can request a resend after logging in */ }
    }

    $u = $db->prepare(
        'SELECT u.*, r.slug AS role_slug, r.name AS role_name
           FROM users u JOIN roles r ON r.id = u.role_id
          WHERE u.pharmacy_id = :pid AND u.email = :email LIMIT 1'
    );
    $u->execute(['pid' => $pharmacyId, 'email' => $pending['email']]);
    return ['created' => true, 'already_done' => false, 'user' => $u->fetch() ?: null];
}

/**
 * Creates a pharmacy + owner account immediately for the free Demo plan —
 * no Razorpay order, no payment, no pending_signups row. Mirrors the
 * account-creation steps of createAccountFromPendingSignup() (pharmacy +
 * owner user + capacity-tier assignment + OTP email) but deliberately
 * creates NO `subscriptions` billing row and sends no payment receipt,
 * since nothing was purchased.
 *
 * This is safe without any other change: AccessControl::subscriptionState()
 * already treats a pharmacy with zero `subscriptions` rows as active (the
 * 'none' state — "brand-new pharmacies are not locked out before setup"),
 * and PlatformAdmin::assignPlan() already computes plan_expires_at from the
 * plan's duration_days generically, the same mechanism admin-assigned
 * trials already use.
 */
function createFreeDemoAccount(PDO $db, array $config, array $d, int $demoTierId): array
{
    $pa = new PlatformAdmin($db);
    $db->beginTransaction();
    try {
        $pharmacyId = $pa->createPharmacy([
            'name' => $d['pharmacy_name'], 'owner_name' => $d['owner_name'],
            'email' => $d['email'], 'phone' => $d['phone'],
            'gst_number' => $d['gst_number'],
            'registration_number' => $d['registration_number'],
        ]);
        $ownerRoleId = (int)$db->query("SELECT id FROM roles WHERE slug='pharmacy_owner'")->fetchColumn();
        $ins = $db->prepare(
            'INSERT INTO users (pharmacy_id, role_id, name, email, phone, password_hash, status, email_verified_at)
             VALUES (:pid, :role, :name, :email, :phone, :hash, "active", :verified)'
        );
        $ins->execute([
            'pid' => $pharmacyId, 'role' => $ownerRoleId, 'name' => $d['owner_name'],
            'email' => $d['email'], 'phone' => $d['phone'],
            'hash' => Security::hashPassword($d['password'], $config['security']),
            // the verified-at time of the signup form's one-time-code check (EmailOtp)
            'verified' => $d['email_verified_at'] ?? null,
        ]);
        $newUserId = (int)$db->lastInsertId();
        // Same call the admin "assign plan" action already uses — sets
        // plan_started_at/plan_expires_at from the Demo plan's duration_days.
        $pa->assignPlan($pharmacyId, $demoTierId);
        $db->commit();
    } catch (\Throwable $e) {
        $db->rollBack();
        if ($e->getCode() === '23000') {
            return ['created' => false, 'user' => null, 'message' => 'An account with that email already exists. Try logging in instead.'];
        }
        return ['created' => false, 'user' => null, 'message' => publicError($e, 'Could not create your demo account. Please contact support.')];
    }
    try {
        logActivity($db, $newUserId, $pharmacyId, 'account_create', 'Self-signup (free Demo): pharmacy and owner account created',
            ['label' => $d['owner_name'] . ' <' . $d['email'] . '>', 'role' => 'pharmacy_owner', 'target_type' => 'pharmacy', 'target_id' => $pharmacyId]);
    } catch (\Throwable $e) { error_log('account_create audit failed: ' . $e->getMessage()); }

    if (empty($d['email_verified_at'])) {
        try {
            $verif = new Verification($db, makeMailer());
            $verif->issue($newUserId, $d['email'], $config['app']['name'] ?? 'BharatPharmSys');
        } catch (\Throwable $e) { /* best-effort — they can request a resend after logging in */ }
    }

    $u = $db->prepare(
        'SELECT u.*, r.slug AS role_slug, r.name AS role_name
           FROM users u JOIN roles r ON r.id = u.role_id
          WHERE u.pharmacy_id = :pid AND u.email = :email LIMIT 1'
    );
    $u->execute(['pid' => $pharmacyId, 'email' => $d['email']]);
    return ['created' => true, 'user' => $u->fetch() ?: null];
}

/**
 * Applies a successfully-verified SUBSCRIPTION payment (payments.plan =
 * 'monthly'/'yearly'): creates the billing subscription row, and — if the
 * payment recorded a target_plan_id that differs from the pharmacy's
 * CURRENT plan_id — flips the capacity tier via PlatformAdmin::assignPlan()
 * first. This is what makes "Demo -> Small -> Medium -> Professional"
 * happen automatically right after payment, with no admin step: before
 * this, /subscription/checkout could only ever charge for the pharmacy's
 * existing tier, so plan_id never changed here.
 *
 * A genuine tier change starts the new billing period from TODAY — an
 * upgrade shouldn't inherit unused days left on the OLD, lower tier, which
 * has no sensible meaning once the tier itself has changed. A same-tier
 * renewal keeps the existing "extend from current paid cover" behavior via
 * PlatformAdmin::activeCoverEndDate(), unchanged from before.
 *
 * Shared by /subscription/verify (browser callback) and the
 * /webhooks/razorpay reliability net, so both paths behave identically —
 * the same reasoning createAccountFromPendingSignup() above is shared for.
 */
function applySubscriptionPayment(PDO $db, array $config, array $row, string $paymentId): void
{
    $pharmacyId = (int)$row['pharmacy_id'];
    $pa = new PlatformAdmin($db);

    $targetPlanId = !empty($row['target_plan_id']) ? (int)$row['target_plan_id'] : null;
    $isTierChange = false;
    if ($targetPlanId) {
        $phStmt = $db->prepare('SELECT plan_id FROM pharmacies WHERE id = :id LIMIT 1');
        $phStmt->execute(['id' => $pharmacyId]);
        $currentPlanId = $phStmt->fetchColumn();
        $isTierChange = ((int)$currentPlanId !== $targetPlanId);
        if ($isTierChange) {
            $pa->assignPlan($pharmacyId, $targetPlanId);
        }
    }

    $start = $isTierChange ? date('Y-m-d') : ($pa->activeCoverEndDate($pharmacyId) ?? date('Y-m-d'));
    $ends  = PlatformAdmin::deriveEnd($start, $row['plan']);
    $pa->createSubscription($pharmacyId, [
        'plan' => $row['plan'], 'amount' => $row['amount'],
        'starts_on' => $start, 'ends_on' => $ends, 'status' => 'active',
        'notes' => ($isTierChange ? 'Plan upgraded and auto-activated' : 'Auto-activated')
            . ' via Razorpay payment ' . $paymentId,
    ]);
    logActivity($db, null, $pharmacyId,
        $isTierChange ? 'subscription_upgrade' : 'subscription_payment',
        ($isTierChange ? 'Upgraded to plan #' . $targetPlanId . ', paid ' : 'Paid ') . $row['plan'] . ' (Razorpay ' . $paymentId . ')');
    sendSubscriptionReceiptEmail($db, $config, $pharmacyId, $row['plan'], (float)$row['amount'], $start, $ends, $paymentId);
    // Referral commissions for a referred pharmacy (none for a direct customer). After activation; never throws into it.
    try { referral()->afterPayment($paymentId); } catch (\Throwable $e) { error_log('subscription referral hook failed: ' . $e->getMessage()); }
}

/**
 * Applies a successfully-verified EXTRA-MEDICINE-CAPACITY payment
 * (payments.plan = 'addon'): grants the capacity immediately via
 * PlatformAdmin::grantAddon(), which already bumps the PlanLimits cache —
 * so the new capacity is usable on the very next request, no logout or
 * page-refresh dance needed. granted_by is left NULL (grantAddon()'s
 * $adminUserId param is nullable for exactly this) to mark the grant as
 * self-service/Razorpay-driven rather than admin-mediated, so the two stay
 * distinguishable in the pharmacy's add-on history.
 *
 * Shared by /subscription/addon/verify and the /webhooks/razorpay
 * reliability net.
 */
function applyAddonPayment(PDO $db, array $row, string $paymentId): void
{
    $pharmacyId = (int)$row['pharmacy_id'];
    $addonId = !empty($row['addon_id']) ? (int)$row['addon_id'] : null;
    $pa = new PlatformAdmin($db);
    $pkg = $addonId ? $pa->findAddonPackage($addonId) : null;
    $extra = $pkg ? (int)$pkg['extra_medicines'] : 0;
    if ($extra <= 0) {
        // The package was removed/misconfigured between checkout and
        // verify — extremely unlikely, but never silently grant zero
        // capacity for money already paid; log loudly for manual follow-up.
        error_log("Addon payment $paymentId verified but package #$addonId did not resolve to a positive extra_medicines amount for pharmacy #$pharmacyId — no capacity granted automatically; needs a manual grant via /admin/subscriptions.");
        return;
    }
    $pa->grantAddon($pharmacyId, $addonId, $extra, (float)$row['amount'], null,
        'Self-service purchase via Razorpay ' . $paymentId);
    logActivity($db, null, $pharmacyId, 'addon_purchase', "+$extra medicines (Razorpay $paymentId)");
}

/**
 * ---- Future desktop client contract (Stage 9 — documentation only) --------
 *
 * No desktop application is being built now. This block exists so that
 * WHEN one is (a native wrapper, Electron/Tauri shell, or similar), it has
 * a documented, already-working JSON surface to build against instead of
 * needing new endpoints invented for it — the same routes the web/PWA
 * client already uses for real, live traffic today. Session-cookie auth
 * (PHARMA_SESS) is assumed throughout; a future desktop client would either
 * embed a cookie-aware webview or would need a token-auth variant added
 * separately — NOT designed or built here.
 *
 * Auth:
 *   POST /login                 form login -> session cookie
 *   GET  /api/csrf-token         {csrf} — fetch a fresh CSRF token for an
 *                                 already-authenticated session
 *
 * Billing (POS):
 *   GET  /api/medicines/search?q=  {results:[{id,name,base_unit,pack_unit,
 *                                 case_unit,units_per_pack,packs_per_case,
 *                                 unit_price,pack_price,stock,stock_text,
 *                                 gst_pct,hsn_code,default_discount_pct}]}
 *   POST /pos/add, /pos/scan, /pos/update, /pos/remove, /pos/discount,
 *        /pos/clear              cart mutations (session-cart based); each
 *                                 returns {ok,message,cartHtml} when sent
 *                                 with X-Requested-With: fetch
 *   POST /pos/checkout           {ok,redirect} | {ok:false,message} — the
 *                                 single source of truth for creating a
 *                                 sale (tax split, stock, idempotency_key)
 *
 * Offline queue sync (Stage 8 — what a desktop client would reuse as-is
 * for its own local queue, same as the browser PWA does):
 *   POST /api/pos/sync           body: {client_id, cart:[{medicine_id,
 *                                 qty_units,discount_pct}], customer_*,
 *                                 payment_method, amount_paid,
 *                                 overall_discount_pct} (CSRF via
 *                                 X-CSRF-Token header, not a form field) ->
 *                                 {ok,sale_id,invoice_no,grand_total} |
 *                                 {ok:false,message}. See OfflineSync::syncOne().
 *
 * Tax reporting:
 *   GET  /reports/tax?tab=dashboard|output|input|hsn|rate&range=...
 *                                 HTML today; see TaxReportService for the
 *                                 underlying data shape a future JSON
 *                                 variant of this route would expose as-is.
 *
 * Nothing above is a versioned/stable "v1" API — it is the same routes the
 * web app uses, documented for reuse. If a real desktop client is ever
 * built, revisit this block rather than trusting it as a frozen contract.
 */

switch (true) {

    case $path === '/' :
        $auth->check() ? redirect('/dashboard') : redirect('/login');
        break;

    // ==========================================================
    // SELF-SERVICE SIGNUP — a new pharmacy can register AND pay in
    // one flow, from the landing page, with no manual step needed.
    // The pharmacy/owner account is only ever created AFTER a
    // verified payment (see /signup/verify below) — an abandoned
    // or failed signup never leaves a free, unpaid account behind.
    // ==========================================================

    // ---- show the signup form (public, no login) ----
    case $path === '/signup':
        $rzCfg = $config['razorpay'] ?? [];
        $rz = new Razorpay($rzCfg['key_id'] ?? '', $rzCfg['key_secret'] ?? '');
        $planFromUrl = $_GET['plan'] ?? 'monthly';
        if (!in_array($planFromUrl, ['monthly', 'yearly'], true)) { $planFromUrl = 'monthly'; }
        $pa = new PlatformAdmin($db);
        $tierPlans = $pa->listPlans(true);
        $tierFromUrl = $_GET['tier'] ?? '';
        view('auth/signup', [
            'razorpayConfigured' => $rz->isConfigured(),
            'razorpayKeyId'      => $rzCfg['key_id'] ?? '',
            // Just the two cadence keys for the billing-cycle radio tiles —
            // the placeholder 0 price only ever shows for the instant before
            // updateCadencePrices() (in the inline script below) fills in the
            // selected tier's real price_monthly/price_yearly; there's no
            // flat rate to show here anymore.
            'plans'              => ['monthly' => 0, 'yearly' => 0],
            'selectedPlan'       => $planFromUrl,
            'tierPlans'          => $tierPlans,
            'selectedTier'       => $tierFromUrl,
            'csrf'               => Security::csrfToken(),
            'appName'            => $config['app']['name'] ?? 'BharatPharmSys',
            'error'              => $_SESSION['signup_error'] ?? null,
            // Security question (id + text only; the answer stays in the session).
            'captcha'            => MathCaptcha::issue(),
            // "Referred by" note — only when this visitor arrived through a valid referral link (server-side check).
            'referrer'           => (!empty($_SESSION['_ref']) || !empty($_COOKIE['jp_ref'])) ? (function () {
                try { return referral()->attribution()->currentReferrer(); } catch (\Throwable $e) { return null; }
            })() : null,
        ]);
        unset($_SESSION['signup_error']);
        break;

    // ---- signup security question: issue a fresh one (refresh button, or after a failed attempt) ----
    case $path === '/signup/captcha' && $method === 'POST':
        $body = json_decode(file_get_contents('php://input'), true) ?: [];
        header('Content-Type: application/json');
        header('Cache-Control: no-store');
        if (!Security::checkCsrf($body['_csrf'] ?? null)) {
            http_response_code(419);
            echo json_encode(['success' => false, 'message' => 'Session expired. Please refresh the page and try again.']);
            break;
        }
        // Invalidates the question being replaced, then returns only the new id + text.
        echo json_encode(['success' => true, 'captcha' => MathCaptcha::refresh(is_string($body['captcha_id'] ?? null) ? $body['captcha_id'] : null)]);
        break;

    // ---- signup step 1 (mandatory): prove the email address before ANY account, pending signup or payment exists ----
    // send: emails a 6-digit code (hashed in storage, 10 min, 5 guesses, cooldown + daily/IP limits — see EmailOtp).
    // verify: checks it. /signup/start below refuses unless THIS browser session verified EXACTLY the submitted address.
    case ($path === '/signup/email-otp/send' || $path === '/signup/email-otp/verify') && $method === 'POST':
        $body = json_decode(file_get_contents('php://input'), true) ?: [];
        header('Content-Type: application/json');
        header('Cache-Control: no-store');
        if (!Security::checkCsrf($body['_csrf'] ?? null)) {
            http_response_code(419);
            echo json_encode(['success' => false, 'message' => 'Session expired. Please refresh the page and try again.']);
            break;
        }
        $otpEmail = EmailOtp::normalize((string)($body['email'] ?? ''));
        $otp = new EmailOtp($db, makeMailer(), $config['app']['name'] ?? 'JentricPharma');
        try {
            if (!EmailOtp::isValidEmail($otpEmail)) throw new \RuntimeException('Enter a valid email address.');
            if ($path === '/signup/email-otp/send') {
                // same answer /signup/start already gives for a taken address — nothing new is revealed
                $chk = $db->prepare('SELECT COUNT(*) FROM users WHERE email = :e');
                $chk->execute(['e' => $otpEmail]);
                if ((int)$chk->fetchColumn() > 0) throw new \RuntimeException('An account with that email already exists. Try logging in instead.');
                $otp->send('pharmacy_signup', $otpEmail, $_SERVER['REMOTE_ADDR'] ?? '');
                echo json_encode(['success' => true, 'message' => 'We sent a 6-digit code to ' . $otpEmail . '. It expires in 10 minutes.']);
            } else {
                $otp->verify('pharmacy_signup', $otpEmail, (string)($body['code'] ?? ''));
                logActivity($db, null, null, 'email_verified', 'Signup email address verified with a one-time code (before account creation)',
                    ['label' => $otpEmail]);
                echo json_encode(['success' => true, 'verified' => true, 'message' => 'Email verified.']);
            }
        } catch (\RuntimeException $e) {
            if ($path === '/signup/email-otp/verify') {
                logActivity($db, null, null, 'email_verify_failed', 'Signup email code rejected: ' . $e->getMessage(), ['label' => $otpEmail, 'status' => 'failure']);
            }
            http_response_code(422);
            echo json_encode(['success' => false, 'message' => $e->getMessage()]);
        } catch (\Throwable $e) {
            error_log('signup email otp failed: ' . $e->getMessage());
            http_response_code(500);
            echo json_encode(['success' => false, 'message' => 'Something went wrong. Please try again.']);
        }
        break;

    // ---- start signup: validate details, create a Razorpay order ----
    case $path === '/signup/start' && $method === 'POST':
        $body = json_decode(file_get_contents('php://input'), true) ?: [];
        header('Content-Type: application/json');
        if (!Security::checkCsrf($body['_csrf'] ?? null)) {
            http_response_code(419);
            echo json_encode(['success' => false, 'message' => 'Session expired. Please refresh the page and try again.']);
            break;
        }
        // Security question — checked on the server BEFORE any other validation,
        // duplicate-email lookup, account, pending signup or Razorpay order, so
        // a request that fails it creates nothing and learns nothing. Single use:
        // the client fetches a new question (/signup/captcha) after every attempt.
        $captchaStatus = MathCaptcha::verify($body['captcha_id'] ?? null, $body['captcha_answer'] ?? null);
        if ($captchaStatus !== MathCaptcha::OK) {
            http_response_code(400);
            echo json_encode(['success' => false, 'message' => MathCaptcha::message($captchaStatus), 'captcha_error' => $captchaStatus]);
            break;
        }
        $pharmacyName = trim($body['pharmacy_name'] ?? '');
        $ownerName    = trim($body['owner_name'] ?? '');
        $email        = trim($body['email'] ?? '');
        $phone        = trim($body['phone'] ?? '');
        $password     = (string)($body['password'] ?? '');
        $plan         = $body['plan'] ?? '';
        $tier         = trim($body['tier'] ?? '');
        $gstNumber    = strtoupper(trim($body['gst_number'] ?? ''));
        $registrationNumber = trim($body['registration_number'] ?? '');

        $errors = [];
        if ($pharmacyName === '') $errors[] = 'Pharmacy name is required.';
        if ($ownerName === '') $errors[] = 'Your name is required.';
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) $errors[] = 'A valid email is required.';
        if (strlen($password) < 8) $errors[] = 'Password must be at least 8 characters.';
        // GST number is optional, but if given it must look like a real 15-character GSTIN.
        if ($gstNumber !== '' && !preg_match('/^[0-9A-Z]{15}$/', $gstNumber)) {
            $errors[] = 'GST number should be 15 characters (letters and numbers), or left blank.';
        }
        // Registration Number is mandatory (replaces the old certificate-upload requirement).
        try {
            $registrationNumber = Validation::registrationNumber($registrationNumber);
        } catch (\RuntimeException $e) {
            $errors[] = $e->getMessage();
        }
        $rzCfg = $config['razorpay'] ?? [];
        // Demo is free and has no monthly/yearly cadence, so it skips price/
        // cadence validation entirely and just needs an active demo tier to exist.
        $isDemoTier = ($tier === 'demo');
        $tierId = null;
        $demoTierId = null;
        if ($isDemoTier) {
            $demoStmt = $db->prepare("SELECT id FROM subscription_plans WHERE code = 'demo' AND is_active = 1 LIMIT 1");
            $demoStmt->execute();
            $demoTierId = $demoStmt->fetchColumn() ?: null;
            if (!$demoTierId) $errors[] = 'The free demo plan is not available right now. Please contact support.';
        } else {
            // A tier is mandatory (no more untiered/flat-rate signup) — the
            // client already enforces this, this is the server-side backstop.
            // Price then comes ONLY from that tier's price_monthly/price_yearly;
            // there is no flat-rate fallback anymore.
            $amount = null;
            if ($tier === '') {
                $errors[] = 'Please choose a plan tier.';
            } else {
                $tierStmt = $db->prepare("SELECT id FROM subscription_plans WHERE code = :code AND code <> 'demo' AND is_active = 1 LIMIT 1");
                $tierStmt->execute(['code' => $tier]);
                $tierId = $tierStmt->fetchColumn() ?: null;
                if (!$tierId) {
                    $errors[] = 'Please choose a valid plan tier.';
                } elseif (!in_array($plan, ['monthly', 'yearly'], true)) {
                    $errors[] = 'Please choose a valid plan.';
                } else {
                    $amount = resolveCheckoutAmount($db, (int)$tierId, $plan);
                    if ($amount === null) {
                        $errors[] = 'This plan doesn\'t have a price set for that billing cycle. Please contact support.';
                    }
                }
            }
        }
        $emailVerifiedAt = null;
        if ($email !== '' && filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $chk = $db->prepare('SELECT COUNT(*) FROM users WHERE email = :e');
            $chk->execute(['e' => $email]);
            if ((int)$chk->fetchColumn() > 0) {
                $errors[] = 'An account with that email already exists. Try logging in instead.';
            } else {
                // Mandatory: no account, pending signup or payment order unless this browser session proved it controls
                // exactly this address (step 1 above). Enforced here on the server — the button state in the form is only a hint.
                $emailVerifiedAt = (new EmailOtp($db, makeMailer()))->proof('pharmacy_signup', $email);
                if ($emailVerifiedAt === null) {
                    $errors[] = 'Please verify your email address with the 6-digit code before continuing.';
                }
            }
        }
        // Referral: decided here, on the server, from the visitor's own signed referral session/cookie or the optional
        // District Admin code — never from a partner id/link sent by the browser. Never blocks a signup except for a
        // mistyped code (so the customer can correct it). See app/Referral/Attribution.php for the full policy.
        $refCand = null;
        $refCode = mb_substr(trim((string)($body['referral_code'] ?? '')), 0, 30);
        if (!$errors && ($refCode !== '' || !empty($_SESSION['_ref']) || !empty($_COOKIE['jp_ref']))) {
            try {
                $refCand = referral()->attribution()->forSignup($refCode, $email, $phone,
                    isset($_SESSION['partner']['id']) ? (int)$_SESSION['partner']['id'] : null);
            } catch (\App\Referral\ReferralException $e) {
                $errors[] = $e->getMessage();
            } catch (\Throwable $e) {
                error_log('signup referral lookup failed: ' . $e->getMessage());
                $refCand = null;
            }
        }
        if ($errors) {
            http_response_code(400);
            echo json_encode(['success' => false, 'message' => implode(' ', $errors)]);
            break;
        }

        // ---- Demo tier: free, so create the account right now — no Razorpay
        // order, no pending_signups row, no payment to wait for. ----
        if ($isDemoTier) {
            try {
                $result = createFreeDemoAccount($db, $config, [
                    'pharmacy_name' => $pharmacyName, 'owner_name' => $ownerName,
                    'email' => $email, 'phone' => $phone ?: null, 'password' => $password,
                    'gst_number' => $gstNumber ?: null,
                    'registration_number' => $registrationNumber,
                    'email_verified_at' => $emailVerifiedAt,
                ], (int)$demoTierId);
            } catch (\Throwable $e) {
                http_response_code(500);
                echo json_encode(['success' => false, 'message' => 'Could not create your demo account. Please contact support.']);
                break;
            }
            if ($result['created'] && $result['user']) {
                (new EmailOtp($db, makeMailer()))->consume('pharmacy_signup', $email);
                if ($refCand) {
                    try {
                        referral()->bindNewPharmacy((int)$result['user']['pharmacy_id'], $refCand, $email, $phone ?: null);
                        referral()->attribution()->clear(\App\Referral\Web::https($config));
                    } catch (\Throwable $e) { error_log('demo signup referral bind failed: ' . $e->getMessage()); }
                }
                $auth->establishSession($result['user']);
                logActivity($db, (int)$result['user']['id'], (int)$result['user']['pharmacy_id'],
                    'signup', 'Self-signup — free demo trial');
                echo json_encode(['success' => true, 'immediate' => true]);
            } else {
                http_response_code(500);
                echo json_encode(['success' => false, 'message' => $result['message'] ?? 'Could not create your demo account. Please contact support.']);
            }
            break;
        }

        $rz = new Razorpay($rzCfg['key_id'] ?? '', $rzCfg['key_secret'] ?? '');
        if (!$rz->isConfigured()) {
            http_response_code(503);
            echo json_encode(['success' => false, 'message' => 'Online signup is not set up yet. Please contact support.']);
            break;
        }
        try {
            $receipt = 'signup_' . time() . '_' . random_int(100, 999);
            $order = $rz->createOrder((float)$amount, $receipt, ['type' => 'signup', 'email' => $email, 'plan' => $plan]);
            $pendingModel = new PendingSignup($db);
            $pendingModel->create([
                'pharmacy_name' => $pharmacyName, 'owner_name' => $ownerName,
                'email' => $email, 'phone' => $phone ?: null,
                'password_hash' => Security::hashPassword($password, $config['security']),
                'plan' => $plan, 'amount' => $amount, 'desired_tier' => $tier ?: null,
                'gst_number' => $gstNumber ?: null,
                'registration_number' => $registrationNumber,
                'email_verified_at' => $emailVerifiedAt,
            ], $order['id']);
            if ($refCand) {
                try { referral()->snapshotOnPending($order['id'], $refCand); } catch (\Throwable $e) { error_log('signup referral snapshot failed: ' . $e->getMessage()); }
            }
            echo json_encode([
                'success'   => true,
                'order_id'  => $order['id'],
                'amount'    => (int)round($amount * 100),
                'currency'  => 'INR',
                'key_id'    => $rzCfg['key_id'],
                'name'      => $config['app']['name'] ?? 'BharatPharmSys',
                'description' => ucfirst($plan) . ' subscription — new pharmacy signup',
                'prefill_name'    => $ownerName,
                'prefill_email'   => $email,
                'prefill_contact' => $phone,
            ]);
        } catch (\Throwable $e) {
            http_response_code(502);
            echo json_encode(['success' => false, 'message' => 'Could not start payment: ' . publicError($e, 'please try again in a moment.')]);
        }
        break;

    // ---- confirm payment: create the pharmacy + owner account + subscription ----
    case $path === '/signup/verify' && $method === 'POST':
        $body = json_decode(file_get_contents('php://input'), true) ?: [];
        header('Content-Type: application/json');
        if (!Security::checkCsrf($body['_csrf'] ?? null)) {
            http_response_code(419);
            echo json_encode(['success' => false, 'message' => 'Session expired. Please refresh the page.']);
            break;
        }
        $orderId   = (string)($body['razorpay_order_id'] ?? '');
        $paymentId = (string)($body['razorpay_payment_id'] ?? '');
        $signature = (string)($body['razorpay_signature'] ?? '');
        $rzCfg = $config['razorpay'] ?? [];
        $rz = new Razorpay($rzCfg['key_id'] ?? '', $rzCfg['key_secret'] ?? '');
        $pendingModel = new PendingSignup($db);
        $pending = $pendingModel->findByOrderId($orderId);
        if (!$pending) {
            http_response_code(404);
            echo json_encode(['success' => false, 'message' => 'Signup record not found.']);
            break;
        }
        if (!$rz->verifySignature($orderId, $paymentId, $signature)) {
            $pendingModel->markFailed((int)$pending['id']);
            http_response_code(400);
            echo json_encode(['success' => false, 'message' => 'Payment could not be verified. If money was deducted, contact support.']);
            break;
        }
        // createAccountFromPendingSignup() is defined below (shared with the webhook, so
        // both paths use IDENTICAL account-creation logic — see function definition).
        $result = createAccountFromPendingSignup($db, $config, $pendingModel, $pending, $paymentId);
        if ($result['created'] || $result['already_done']) {
            (new EmailOtp($db, makeMailer()))->consume('pharmacy_signup', (string)$pending['email']);
            if (!empty($_SESSION['_ref']) || !empty($_COOKIE['jp_ref'])) {
                try { referral()->attribution()->clear(\App\Referral\Web::https($config)); } catch (\Throwable $e) { /* cosmetic */ }
            }
            if ($result['user']) {
                $auth->establishSession($result['user']);
                logActivity($db, (int)$result['user']['id'], (int)$result['user']['pharmacy_id'],
                    'signup', 'Self-signup via Razorpay payment ' . $paymentId);
            }
            echo json_encode(['success' => true]);
        } else {
            http_response_code(500);
            echo json_encode(['success' => false, 'message' => $result['message'] ?? 'Could not create your account. Please contact support.']);
        }
        break;

    // ---- show login ----
    case $path === '/login' && $method === 'GET':
        if ($auth->check()) redirect('/dashboard');
        view('auth/login', ['csrf' => Security::csrfToken(), 'error' => null]);
        break;

    // ---- handle login ----
    case $path === '/login' && $method === 'POST':
        if (!Security::checkCsrf($_POST['_csrf'] ?? null)) {
            http_response_code(419);
            view('auth/login', ['csrf' => Security::csrfToken(), 'error' => 'Session expired. Please try again.']);
            break;
        }
        $email = trim($_POST['email'] ?? '');
        $pass  = $_POST['password'] ?? '';
        $ip    = $_SERVER['REMOTE_ADDR'] ?? '';
        if ($auth->tooManyFailedAttempts($email, $ip)) {
            http_response_code(429);
            view('auth/login', ['csrf' => Security::csrfToken(),
                'error' => 'Too many failed login attempts. Please wait a few minutes and try again.']);
            break;
        }
        $user  = $auth->attempt($email, $pass);
        if ($user) {
            logActivity($db, (int)$user['id'], $auth->pharmacyId(), 'login', 'Successful login',
                ['label' => $user['name'] . ' <' . $user['email'] . '>', 'target_type' => 'user', 'target_id' => (int)$user['id']]);
            // Super admins are exempt from email verification. Owners and staff
            // must verify their email via OTP before using the system.
            if (!$auth->hasRole('super_admin') && empty($user['email_verified_at'])) {
                redirect('/verify-email');
            }
            redirect('/dashboard');
        } else {
            $auth->recordFailedAttempt($email, $ip);
            // Bounded by the throttle above (a blocked request returns before reaching here). The typed email is
            // kept as the actor label so a Super Admin can see attempts against an account; the password never is.
            logActivity($db, null, null, 'login_failed', 'Invalid email or password (or the account/pharmacy is inactive)',
                ['label' => $email !== '' ? $email : '(blank)', 'status' => 'failure']);
            view('auth/login', ['csrf' => Security::csrfToken(), 'error' => 'Invalid email or password.']);
        }
        break;

    // ---- logout ----
    case $path === '/logout' && $method === 'POST':
        // POST + CSRF-gated (not a plain GET link) so a third-party page
        // can't force a visitor's session to be destroyed via e.g. an
        // <img src="/logout">.
        if (!Security::checkCsrf($_POST['_csrf'] ?? null)) { http_response_code(419); echo 'Session expired.'; break; }
        logActivity($db, $_SESSION['user_id'] ?? null, $auth->pharmacyId(), 'logout', '');
        $auth->logout();
        redirect('/login');
        break;

    // ---- dashboard (role-aware) ----
    case $path === '/dashboard':
        $ac->requireLogin();
        $user = $auth->user();
        $stats = [];
        if ($auth->hasRole('super_admin')) {
            $stats['pharmacies']    = $db->query('SELECT COUNT(*) FROM pharmacies WHERE deleted_at IS NULL')->fetchColumn();
            // LEFT JOIN (not a plain WHERE pharmacy_id ...) so super_admin
            // users (pharmacy_id NULL) are still counted, and only users
            // belonging to a soft-deleted pharmacy are excluded.
            $stats['users']         = $db->query(
                'SELECT COUNT(*) FROM users u LEFT JOIN pharmacies p ON p.id = u.pharmacy_id
                  WHERE p.id IS NULL OR p.deleted_at IS NULL'
            )->fetchColumn();
            $stats['subscriptions'] = $db->query("SELECT COUNT(*) FROM subscriptions WHERE status='active'")->fetchColumn();
            // Platform revenue = money earned from pharmacy subscriptions.
            // All-time: sum of every subscription's amount. This month: subscriptions starting in the current month.
            $stats['revenue_total'] = (float)$db->query('SELECT COALESCE(SUM(amount),0) FROM subscriptions')->fetchColumn();
            $monthStart = date('Y-m-01');
            $monthEnd   = date('Y-m-t');
            $rm = $db->prepare('SELECT COALESCE(SUM(amount),0) FROM subscriptions WHERE starts_on BETWEEN :a AND :b');
            $rm->execute(['a' => $monthStart, 'b' => $monthEnd]);
            $stats['revenue_month'] = (float)$rm->fetchColumn();
        } else {
            $pid = $ac->scopedPharmacyId();
            $s = $db->prepare('SELECT COUNT(*) FROM users WHERE pharmacy_id = ?');
            $s->execute([$pid]);
            $stats['team'] = $s->fetchColumn();
            $sub = $db->prepare('SELECT plan, status, ends_on FROM subscriptions WHERE pharmacy_id = ? ORDER BY id DESC LIMIT 1');
            $sub->execute([$pid]);
            $stats['subscription'] = $sub->fetch() ?: null;
            // Authoritative expiry/countdown state — same method the header
            // banner already uses (app/Middleware/AccessControl.php), so the
            // dashboard countdown never disagrees with it.
            $stats['sub_state'] = $ac->subscriptionState($db);

            // What the dashboard shows is what needs a decision today. Each section only runs for a part the pharmacy's plan
            // actually includes (same feature keys /sales, /reports, /alerts gate on) — an omitted section, never a fake zero.
            // Cost-sensitive figures (profit, stock value at cost) are owner-only, matching StaffManager's rule that
            // "Reports/profit stay owner-only" — a cashier's dashboard used to show them.
            $isOwnerUser = $auth->hasRole('pharmacy_owner');
            $stats['is_owner'] = $isOwnerUser;
            $stats['can'] = [
                'pos' => $ac->canAccessArea('pos'), 'inventory' => $ac->canAccessArea('inventory'),
                'purchases' => $ac->canAccessArea('purchases'), 'sale_return' => $ac->canAccessArea('sale_return'),
            ];
            if ($planLimits->hasFeature($pid, 'inventory.view')) {
                $stats['stock'] = (new Medicine($db))->stockOverview($pid);
                $invDash = new Inventory($db);
                $stats['expiring_soon'] = $invDash->countExpiringBetween($pid, date('Y-m-d'), date('Y-m-d', strtotime('+30 days')));
                $stats['expired'] = $invDash->countExpired($pid, date('Y-m-d'));
            }
            if ($planLimits->hasFeature($pid, 'sales.view')) {
                $repModel = new Report($db);
                $stats['sales_today'] = $repModel->dayTotals($pid, date('Y-m-d'));
                $stats['sales_month'] = $repModel->monthTotals($pid, date('Y-m'));
                $stats['receivables'] = $repModel->receivables($pid);
                $stats['recent'] = (new Sale($db, new Inventory($db)))->recent($pid, 6);
                if ($isOwnerUser && $planLimits->hasFeature($pid, 'reports.advanced')) {
                    $stats['profit_today'] = $repModel->profitLoss($pid, date('Y-m-d'), date('Y-m-d'));
                    $stats['profit_month'] = $repModel->profitLoss($pid, date('Y-m-01'), date('Y-m-d'));
                }
                // The all-time totals scan the whole invoice history, so they load AFTER the page (see /api/dashboard/alltime).
                $stats['alltime_url'] = $isOwnerUser ? '/api/dashboard/alltime' : null;
            }
        }
        // Stage 10: has this owner already asked to be notified about the
        // desktop app? Read from activity_logs (no new table — same
        // convention logActivity() already uses everywhere) so the button
        // shows its real state on every visit, not just right after clicking.
        $desktopAppNotified = false;
        if ($auth->hasRole('pharmacy_owner')) {
            $dn = $db->prepare("SELECT 1 FROM activity_logs WHERE user_id = ? AND action = 'desktop_app_interest' LIMIT 1");
            $dn->execute([$_SESSION['user_id']]);
            $desktopAppNotified = (bool)$dn->fetchColumn();
        }
        view('dashboard/index', ['auth' => $auth, 'user' => $user, 'stats' => $stats, 'desktopAppNotified' => $desktopAppNotified]);
        break;

    // ---- Dashboard: all-time totals, fetched after the page has rendered. They read the pharmacy's whole invoice
    // history (~50-250 ms on a busy shop), so they must never hold up the landing page. Owner only, plan-gated. ----
    case $path === '/api/dashboard/alltime' && $method === 'GET':
        $ac->requireRole('pharmacy_owner');
        $pid = $ac->scopedPharmacyId();
        if (!$planLimits->hasFeature($pid, 'sales.view')) { jsonOut(['ok' => true, 'sales' => null, 'profit' => null]); break; }
        $repDash = new Report($db);
        jsonOut(['ok' => true, 'sales' => $repDash->allTimeTotals($pid),
                 'profit' => $planLimits->hasFeature($pid, 'reports.advanced') ? $repDash->allTimeProfitLoss($pid) : null]);
        break;

    // ---- Stage 10: "Notify Me" for the desktop app — genuinely records
    // interest (activity_logs row), never just flips a button with nothing
    // behind it. Owner-only, matching where the dashboard card is shown. ----
    case $path === '/desktop-app/notify-me' && $method === 'POST':
        $ac->requireRole('pharmacy_owner');
        $pid = $ac->scopedPharmacyId();
        $isAjax = ($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '') !== '';
        if (!Security::checkCsrf($_POST['_csrf'] ?? null)) {
            if ($isAjax) { header('Content-Type: application/json'); http_response_code(419); echo json_encode(['ok'=>false, 'message'=>'Session expired.']); }
            else { http_response_code(419); echo 'Session expired.'; }
            break;
        }
        $already = $db->prepare("SELECT 1 FROM activity_logs WHERE user_id = ? AND action = 'desktop_app_interest' LIMIT 1");
        $already->execute([$_SESSION['user_id']]);
        if (!$already->fetchColumn()) {
            logActivity($db, $_SESSION['user_id'], $pid, 'desktop_app_interest', 'Asked to be notified about the desktop app');
        }
        if ($isAjax) { header('Content-Type: application/json'); echo json_encode(['ok'=>true]); break; }
        $_SESSION['flash'] = ['type'=>'success', 'msg'=>"You're on the list — we'll email you when the desktop app is ready."];
        redirect('/dashboard');
        break;

    // ---- super-admin: list pharmacies ----
    case $path === '/admin/pharmacies':
        $ac->requireRole('super_admin');
        $pa = new PlatformAdmin($db);
        $search = trim($_GET['q'] ?? '');
        $showDeleted = !empty($_GET['deleted']);
        $page = max(1, (int)($_GET['page'] ?? 1));
        $creds = $_SESSION['new_owner_creds'] ?? null;
        unset($_SESSION['new_owner_creds']);
        $result = $pa->allPharmacies($search, $showDeleted, $page, 25);
        view('admin/pharmacies', ['auth' => $auth, 'rows' => $result['rows'],
            'total' => $result['total'], 'pages' => $result['pages'], 'page' => $result['page'],
            'search' => $search, 'showDeleted' => $showDeleted,
            'retentionDays' => (int)$config['app']['pharmacy_retention_days'],
            'flash' => $_SESSION['flash'] ?? null, 'creds' => $creds]);
        unset($_SESSION['flash']);
        break;

    // ---- super-admin: cross-pharmacy subscription-payments overview ----
    case $path === '/admin/payments':
        $ac->requireRole('super_admin');
        $pa = new PlatformAdmin($db);
        $search = trim($_GET['q'] ?? '');
        $status = trim($_GET['status'] ?? '');
        $page = max(1, (int)($_GET['page'] ?? 1));
        $result = $pa->allPayments($search, $status, $page, 25);
        view('admin/payments', ['auth' => $auth, 'rows' => $result['rows'],
            'total' => $result['total'], 'pages' => $result['pages'], 'page' => $result['page'],
            'search' => $search, 'status' => $status]);
        break;

    // ---- super-admin: platform audit log (read-only — no route anywhere edits or deletes audit rows) ----
    case $path === '/admin/audit-logs':
        $ac->requireRole('super_admin');
        $auditModel = new AuditLog($db);
        $auditFilters = [];
        foreach (['from', 'to', 'user', 'role', 'action', 'pharmacy', 'status', 'target_type', 'target_id'] as $k) {
            $auditFilters[$k] = mb_substr(trim((string)($_GET[$k] ?? '')), 0, 150);
        }
        $cursor = fn(string $k) => ctype_digit((string)($_GET[$k] ?? '')) ? (int)$_GET[$k] : null;
        view('admin/audit_logs', ['auth' => $auth, 'filters' => $auditFilters, 'actions' => $auditModel->actions(),
            'result' => $auditModel->search($auditFilters, $cursor('before'), $cursor('after'), 50)]);
        break;

    // ---- super-admin: refund request management ----
    case $path === '/admin/refunds':
        $ac->requireRole('super_admin');
        $status = trim($_GET['status'] ?? '');
        $page = max(1, (int)($_GET['page'] ?? 1));
        $result = (new Refund($db))->listAll($status, $page, 25);
        view('admin/refunds', ['auth' => $auth, 'rows' => $result['rows'],
            'total' => $result['total'], 'pages' => $result['pages'], 'page' => $result['page'],
            'status' => $status, 'csrf' => Security::csrfToken(), 'flash' => $_SESSION['flash'] ?? null]);
        unset($_SESSION['flash']);
        break;

    // ---- super-admin: approve a refund request (does not call Razorpay yet) ----
    case $path === '/admin/refunds/approve' && $method === 'POST':
        $ac->requireRole('super_admin');
        if (!Security::checkCsrf($_POST['_csrf'] ?? null)) { http_response_code(419); echo 'Session expired.'; break; }
        $ok = (new Refund($db))->approve((int)($_POST['id'] ?? 0), (int)$_SESSION['user_id'], trim($_POST['admin_note'] ?? ''));
        if ($ok) logActivity($db, $_SESSION['user_id'], null, 'refund_approve', 'Approved refund #' . (int)($_POST['id'] ?? 0), ['target_type' => 'refund', 'target_id' => (int)($_POST['id'] ?? 0)]);
        $_SESSION['flash'] = $ok
            ? ['type' => 'success', 'msg' => 'Refund request approved. Process it below to actually refund via Razorpay.']
            : ['type' => 'error', 'msg' => 'Could not approve — it may have already been reviewed.'];
        redirect('/admin/refunds');
        break;

    // ---- super-admin: reject a refund request ----
    case $path === '/admin/refunds/reject' && $method === 'POST':
        $ac->requireRole('super_admin');
        if (!Security::checkCsrf($_POST['_csrf'] ?? null)) { http_response_code(419); echo 'Session expired.'; break; }
        try {
            $ok = (new Refund($db))->reject((int)($_POST['id'] ?? 0), (int)$_SESSION['user_id'], trim($_POST['admin_note'] ?? ''));
            if ($ok) logActivity($db, $_SESSION['user_id'], null, 'refund_reject', 'Rejected refund #' . (int)($_POST['id'] ?? 0), ['target_type' => 'refund', 'target_id' => (int)($_POST['id'] ?? 0)]);
            $_SESSION['flash'] = $ok
                ? ['type' => 'success', 'msg' => 'Refund request rejected.']
                : ['type' => 'error', 'msg' => 'Could not reject — it may have already been processed.'];
        } catch (\Throwable $e) {
            $_SESSION['flash'] = ['type' => 'error', 'msg' => $e->getMessage()];
        }
        redirect('/admin/refunds');
        break;

    // ---- super-admin: actually process an approved refund via Razorpay ----
    case $path === '/admin/refunds/process' && $method === 'POST':
        $ac->requireRole('super_admin');
        if (!Security::checkCsrf($_POST['_csrf'] ?? null)) { http_response_code(419); echo 'Session expired.'; break; }
        $refundModel = new Refund($db);
        $refundId = (int)($_POST['id'] ?? 0);
        $refundRow = $refundModel->find($refundId);
        try {
            if (!$refundRow || $refundRow['status'] !== 'approved') {
                throw new \RuntimeException('This refund is not in an approved, ready-to-process state.');
            }
            if (!empty($refundRow['razorpay_refund_id'])) {
                throw new \RuntimeException('This refund has already been processed.');
            }
            $payModel = new Payment($db);
            $payment = $payModel->find((int)$refundRow['payment_id']);
            if (!$payment || empty($payment['razorpay_payment_id'])) {
                throw new \RuntimeException('Underlying payment has no Razorpay payment id — cannot refund.');
            }
            $rzCfg = $config['razorpay'] ?? [];
            $rz = new Razorpay($rzCfg['key_id'] ?? '', $rzCfg['key_secret'] ?? '');
            if (!$rz->isConfigured()) {
                throw new \RuntimeException('Razorpay is not configured — cannot process refunds.');
            }
            $result = $rz->refund($payment['razorpay_payment_id'], (float)$payment['amount'], ['refund_request_id' => $refundId]);
            $refundModel->markProcessed($refundId, (string)($result['id'] ?? ''), (float)$payment['amount']);
            // Referral: reverse the commissions of the refunded payment (keyed by the Razorpay refund id, so the
            // refund.processed webhook for the same refund can't reverse it a second time).
            try {
                referral()->afterRefund((string)$payment['razorpay_payment_id'], (int)round((float)$payment['amount'] * 100),
                    'refund:' . (!empty($result['id']) ? $result['id'] : 'req' . $refundId), 'Refund #' . $refundId . ' processed', (int)$_SESSION['user_id']);
            } catch (\Throwable $e) { error_log('refund referral hook failed: ' . $e->getMessage()); }
            logActivity($db, $_SESSION['user_id'], (int)$payment['pharmacy_id'], 'refund_process', 'Processed refund #' . $refundId . ' via Razorpay ' . ($result['id'] ?? ''));
            $_SESSION['flash'] = ['type' => 'success', 'msg' => 'Refund processed successfully via Razorpay.'];
        } catch (\Throwable $e) {
            $refundModel->markFailed($refundId, $e->getMessage());
            $_SESSION['flash'] = ['type' => 'error', 'msg' => 'Refund processing failed: ' . $e->getMessage()];
        }
        redirect('/admin/refunds');
        break;

    // ---- super-admin: view/download ANY pharmacy's registration certificate (read-only) ----
    // No upload/replace/delete endpoint exists for admin, by design — this
    // route only ever reads the file, it never writes to it.
    case $path === '/admin/pharmacy-certificate/file':
        $ac->requireRole('super_admin');
        $targetPid = (int)($_GET['pharmacy_id'] ?? 0);
        $certModel = new PharmacyCertificate($db, REG_CERT_DIR);
        $info = $certModel->resolvePath($targetPid);
        if (!$info || !is_file($info['path'])) { http_response_code(404); view('layouts/404'); break; }
        header('Content-Type: ' . $info['mime']);
        header('Content-Disposition: inline; filename="' . preg_replace('/[^\w.\-]/', '_', $info['name']) . '"');
        header('Content-Length: ' . filesize($info['path']));
        header('X-Content-Type-Options: nosniff');
        header('Cache-Control: private, max-age=0, must-revalidate');
        readfile($info['path']);
        break;

    // ---- super-admin: new/edit pharmacy form ----
    case $path === '/admin/pharmacies/form':
        $ac->requireRole('super_admin');
        $pa = new PlatformAdmin($db);
        $editing = null;
        if (!empty($_GET['id'])) {
            $editing = $pa->findPharmacy((int)$_GET['id']);
            if (!$editing) { http_response_code(404); view('layouts/404'); break; }
        }
        view('admin/pharmacy_form', ['auth' => $auth, 'editing' => $editing,
            'csrf' => Security::csrfToken(), 'error' => null]);
        break;

    // ---- super-admin: save pharmacy ----
    case $path === '/admin/pharmacies/save' && $method === 'POST':
        $ac->requireRole('super_admin');
        if (!Security::checkCsrf($_POST['_csrf'] ?? null)) { http_response_code(419); echo 'Session expired.'; break; }
        $pa = new PlatformAdmin($db);
        try {
            if (!empty($_POST['id'])) {
                $pa->updatePharmacy((int)$_POST['id'], $_POST);
                logActivity($db, $_SESSION['user_id'], null, 'pharmacy_update', 'Pharmacy #' . (int)$_POST['id'], ['target_type' => 'pharmacy', 'target_id' => (int)$_POST['id']]);
                $_SESSION['flash'] = ['type'=>'success', 'msg'=>'Pharmacy saved.'];
                redirect('/admin/pharmacies');
            } else {
                // New pharmacy: also create an owner login with a generated password.
                $createLogin = !empty(trim($_POST['email'] ?? ''));
                if ($createLogin) {
                    $res = $pa->createPharmacyWithOwner($_POST, $config['security']);
                    logActivity($db, $_SESSION['user_id'], null, 'pharmacy_create', 'Pharmacy #' . $res['pharmacy_id'] . ' + owner', ['target_type' => 'pharmacy', 'target_id' => $res['pharmacy_id']]);
                    // Try to email the credentials to the owner.
                    $emailed = false;
                    try {
                        $loginUrl = rtrim($config['app']['base_url'] ?? '', '/') . '/login';
                        $msg = "Welcome to PharmaCloud!\n\n"
                             . "Your pharmacy \"{$_POST['name']}\" has been set up. You can now log in:\n\n"
                             . "Login: {$loginUrl}\n"
                             . "Email: {$res['owner_email']}\n"
                             . "Password: {$res['password']}\n\n"
                             . "Please log in and change your password. You'll be asked to verify your email.\n";
                        $emailed = makeMailer()->send($res['owner_email'], 'Your PharmaCloud login', $msg);
                    } catch (\Throwable $mailErr) {
                        $emailed = false;
                    }
                    // Show the credentials once to the super admin (always — in case email fails).
                    $_SESSION['new_owner_creds'] = [
                        'pharmacy' => $_POST['name'], 'code' => $res['code'],
                        'email' => $res['owner_email'], 'password' => $res['password'],
                        'emailed' => $emailed,
                    ];
                    redirect('/admin/pharmacies');
                } else {
                    $newId = $pa->createPharmacy($_POST);
                    logActivity($db, $_SESSION['user_id'], null, 'pharmacy_create', 'Pharmacy #' . $newId, ['target_type' => 'pharmacy', 'target_id' => $newId]);
                    $_SESSION['flash'] = ['type'=>'success', 'msg'=>'Pharmacy saved (no owner email given, so no login was created).'];
                    redirect('/admin/pharmacies');
                }
            }
        } catch (\Throwable $e) {
            view('admin/pharmacy_form', ['auth' => $auth, 'editing' => $_POST,
                'csrf' => Security::csrfToken(), 'error' => $e->getMessage()]);
        }
        break;

    // ---- super-admin: toggle pharmacy status (suspend/activate) ----
    case $path === '/admin/pharmacies/status' && $method === 'POST':
        $ac->requireRole('super_admin');
        if (!Security::checkCsrf($_POST['_csrf'] ?? null)) { http_response_code(419); echo 'Session expired.'; break; }
        $pa = new PlatformAdmin($db);
        try {
            $pa->setPharmacyStatus((int)($_POST['id'] ?? 0), $_POST['status'] ?? 'active');
            logActivity($db, $_SESSION['user_id'], null, 'pharmacy_status', 'Pharmacy #' . (int)($_POST['id'] ?? 0) . ' -> ' . ($_POST['status'] ?? ''), ['target_type' => 'pharmacy', 'target_id' => (int)($_POST['id'] ?? 0)]);
            $_SESSION['flash'] = ['type'=>'success', 'msg'=>'Pharmacy status updated.'];
        } catch (\Throwable $e) {
            $_SESSION['flash'] = ['type'=>'error', 'msg'=>$e->getMessage()];
        }
        redirect('/admin/pharmacies');
        break;

    // ---- super-admin: reset a pharmacy's self-service profile edit count ----
    case $path === '/admin/pharmacies/reset-profile-edits' && $method === 'POST':
        $ac->requireRole('super_admin');
        if (!Security::checkCsrf($_POST['_csrf'] ?? null)) { http_response_code(419); echo 'Session expired.'; break; }
        $pa = new PlatformAdmin($db);
        try {
            $pa->resetProfileEditCount((int)($_POST['id'] ?? 0));
            logActivity($db, $_SESSION['user_id'], null, 'pharmacy_profile_edit_reset', 'Pharmacy #' . (int)($_POST['id'] ?? 0) . ' profile edit count reset', ['target_type' => 'pharmacy', 'target_id' => (int)($_POST['id'] ?? 0)]);
            $_SESSION['flash'] = ['type'=>'success', 'msg'=>'Profile edit count reset — the owner can edit their profile again.'];
        } catch (\Throwable $e) {
            $_SESSION['flash'] = ['type'=>'error', 'msg'=>$e->getMessage()];
        }
        redirect('/admin/pharmacies');
        break;

    // ---- super-admin: soft-delete a pharmacy (type-name confirmation) ----
    // Reversible — see /admin/pharmacies/restore. No data is erased; the
    // pharmacy is hidden from the default list and its users are logged
    // out and blocked from logging back in until restored.
    case $path === '/admin/pharmacies/delete' && $method === 'POST':
        $ac->requireRole('super_admin');
        if (!Security::checkCsrf($_POST['_csrf'] ?? null)) { http_response_code(419); echo 'Session expired.'; break; }
        $pa = new PlatformAdmin($db);
        $phid = (int)($_POST['id'] ?? 0);
        $delReason = trim((string)($_POST['reason'] ?? ''));
        try {
            $pa->deletePharmacy($phid, $_POST['confirm_name'] ?? '', (int)$_SESSION['user_id'], $delReason);
            logActivity($db, $_SESSION['user_id'], null, 'pharmacy_delete', 'Deleted (soft) pharmacy #' . $phid . ($delReason !== '' ? ' — reason: ' . mb_substr($delReason, 0, 255) : ''),
                ['target_type' => 'pharmacy', 'target_id' => $phid]);
            $_SESSION['flash'] = ['type'=>'success', 'msg'=>'Pharmacy deleted. Its data is untouched and this can be undone from the Deleted list for '
                . (int)$config['app']['pharmacy_retention_days'] . ' days; after that it can be permanently deleted.'];
        } catch (\Throwable $e) {
            logActivity($db, $_SESSION['user_id'], null, 'pharmacy_delete', 'Refused: ' . $e->getMessage(), ['target_type' => 'pharmacy', 'target_id' => $phid, 'status' => 'failure']);
            $_SESSION['flash'] = ['type'=>'error', 'msg'=>$e->getMessage()];
        }
        redirect('/admin/pharmacies');
        break;

    // ---- super-admin: restore a soft-deleted pharmacy ----
    case $path === '/admin/pharmacies/restore' && $method === 'POST':
        $ac->requireRole('super_admin');
        if (!Security::checkCsrf($_POST['_csrf'] ?? null)) { http_response_code(419); echo 'Session expired.'; break; }
        $pa = new PlatformAdmin($db);
        $phid = (int)($_POST['id'] ?? 0);
        try {
            $pa->restorePharmacy($phid);
            logActivity($db, $_SESSION['user_id'], null, 'pharmacy_restore', 'Restored pharmacy #' . $phid, ['target_type' => 'pharmacy', 'target_id' => $phid]);
            $_SESSION['flash'] = ['type'=>'success', 'msg'=>'Pharmacy restored. Its users can log in again.'];
        } catch (\Throwable $e) {
            logActivity($db, $_SESSION['user_id'], null, 'pharmacy_restore', 'Refused: ' . $e->getMessage(), ['target_type' => 'pharmacy', 'target_id' => $phid, 'status' => 'failure']);
            $_SESSION['flash'] = ['type'=>'error', 'msg'=>$e->getMessage()];
        }
        redirect('/admin/pharmacies?deleted=1');
        break;

    // ---- super-admin: PERMANENTLY delete a soft-deleted pharmacy, only after the retention period ----
    // Irreversible. Requires: already soft-deleted, retention period over (config app.pharmacy_retention_days),
    // the exact pharmacy name typed, and the "cannot be undone" box ticked. PlatformAdmin::purgePharmacy() re-checks
    // all of it under a row lock inside one transaction, so a crafted POST gains nothing over the UI.
    case $path === '/admin/pharmacies/purge' && $method === 'POST':
        $ac->requireRole('super_admin');
        if (!Security::checkCsrf($_POST['_csrf'] ?? null)) { http_response_code(419); echo 'Session expired.'; break; }
        $phid = (int)($_POST['id'] ?? 0);
        try {
            if (empty($_POST['acknowledge'])) {
                throw new RuntimeException('Tick "I understand this cannot be undone" to permanently delete.');
            }
            @set_time_limit(300); // a large tenant is many rows; the transaction keeps it all-or-nothing either way
            $res = (new PlatformAdmin($db))->purgePharmacy($phid, (string)($_POST['confirm_name'] ?? ''), (int)$_SESSION['user_id'],
                (int)$config['app']['pharmacy_retention_days'], PRESCRIPTION_DIR, REG_CERT_DIR);
            $summary = implode(', ', array_map(fn($t, $n) => "$t: $n", array_keys(array_filter($res['counts'])), array_filter($res['counts'])));
            logActivity($db, $_SESSION['user_id'], null, 'pharmacy_purge',
                'Permanently deleted pharmacy #' . $phid . ' (' . $res['code'] . '). Rows removed — ' . ($summary !== '' ? $summary : 'none')
                . '. Files removed: ' . $res['files_removed'] . ($res['files_failed'] ? ', files NOT removed: ' . $res['files_failed'] : '') . '.',
                ['target_type' => 'pharmacy', 'target_id' => $phid]);
            $_SESSION['flash'] = ['type' => 'success', 'msg' => 'Pharmacy permanently deleted. Its subscription, payment and audit records were kept.'
                . ($res['files_failed'] ? ' ' . $res['files_failed'] . ' uploaded file(s) could not be removed from storage — check file permissions.' : '')];
        } catch (\Throwable $e) {
            logActivity($db, $_SESSION['user_id'], null, 'pharmacy_purge', 'Refused: ' . $e->getMessage(), ['target_type' => 'pharmacy', 'target_id' => $phid, 'status' => 'failure']);
            $_SESSION['flash'] = ['type' => 'error', 'msg' => $e->getMessage()];
        }
        redirect('/admin/pharmacies?deleted=1');
        break;

    // ---- super-admin: manage one pharmacy's subscriptions ----
    case $path === '/admin/subscriptions':
        $ac->requireRole('super_admin');
        $pa = new PlatformAdmin($db);
        $pharmacy = $pa->findPharmacy((int)($_GET['pharmacy'] ?? 0));
        if (!$pharmacy) { http_response_code(404); view('layouts/404'); break; }
        view('admin/subscriptions', ['auth' => $auth, 'pharmacy' => $pharmacy,
            'subs' => $pa->subscriptionsFor((int)$pharmacy['id']),
            'plans' => $pa->listPlans(true),
            'planInfo' => $pa->usageFor((int)$pharmacy['id']),
            'medicineCapacity' => $planLimits->medicineCapacityBreakdown((int)$pharmacy['id']),
            'addonPackages' => $pa->listAddonPackages(true),
            'myAddons' => $pa->activeAddonsFor((int)$pharmacy['id']),
            'payments' => (new Payment($db))->forPharmacy((int)$pharmacy['id'], 50),
            'csrf' => Security::csrfToken(), 'flash' => $_SESSION['flash'] ?? null]);
        unset($_SESSION['flash']);
        break;

    // ---- super-admin: view/download a pharmacy's subscription payment receipt ----
    case $path === '/admin/subscriptions/receipt':
        $ac->requireRole('super_admin');
        $payModel = new Payment($db);
        $payment = $payModel->find((int)($_GET['payment_id'] ?? 0));
        $data = $payment ? buildSubscriptionReceiptData($db, $config, $payment) : null;
        if (!$data) { http_response_code(404); view('layouts/404'); break; }
        $pdfBytes = SubscriptionReceiptPdf::render($data);
        header('Content-Type: application/pdf');
        header('Content-Disposition: inline; filename="subscription-receipt-' . preg_replace('/[^A-Za-z0-9\-]/', '', $data['transaction_id']) . '.pdf"');
        header('Content-Length: ' . strlen($pdfBytes));
        header('Cache-Control: private, max-age=0, must-revalidate');
        echo $pdfBytes;
        break;

    // ---- super-admin: create subscription ----
    case $path === '/admin/subscriptions/create' && $method === 'POST':
        $ac->requireRole('super_admin');
        if (!Security::checkCsrf($_POST['_csrf'] ?? null)) { http_response_code(419); echo 'Session expired.'; break; }
        $pa = new PlatformAdmin($db);
        $pharmacyId = (int)($_POST['pharmacy_id'] ?? 0);
        try {
            $pa->createSubscription($pharmacyId, $_POST);
            logActivity($db, $_SESSION['user_id'], null, 'subscription_create', 'Pharmacy #' . $pharmacyId, ['target_type' => 'pharmacy', 'target_id' => $pharmacyId]);
            $_SESSION['flash'] = ['type'=>'success', 'msg'=>'Subscription created.'];
        } catch (\Throwable $e) {
            $_SESSION['flash'] = ['type'=>'error', 'msg'=>$e->getMessage()];
        }
        redirect('/admin/subscriptions?pharmacy=' . $pharmacyId);
        break;

    // ---- super-admin: extend subscription ----
    case $path === '/admin/subscriptions/extend' && $method === 'POST':
        $ac->requireRole('super_admin');
        if (!Security::checkCsrf($_POST['_csrf'] ?? null)) { http_response_code(419); echo 'Session expired.'; break; }
        $pa = new PlatformAdmin($db);
        $pharmacyId = (int)($_POST['pharmacy_id'] ?? 0);
        try {
            $pa->extendSubscription((int)($_POST['id'] ?? 0), $_POST['by'] ?? '1m');
            logActivity($db, $_SESSION['user_id'], null, 'subscription_extend', 'Sub #' . (int)($_POST['id'] ?? 0) . ' by ' . preg_replace('/[^0-9a-z]/i', '', (string)($_POST['by'] ?? '1m')), ['target_type' => 'subscription', 'target_id' => (int)($_POST['id'] ?? 0)]);
            $_SESSION['flash'] = ['type'=>'success', 'msg'=>'Subscription extended.'];
        } catch (\Throwable $e) {
            $_SESSION['flash'] = ['type'=>'error', 'msg'=>$e->getMessage()];
        }
        redirect('/admin/subscriptions?pharmacy=' . $pharmacyId);
        break;

    // ---- super-admin: change subscription status ----
    case $path === '/admin/subscriptions/status' && $method === 'POST':
        $ac->requireRole('super_admin');
        if (!Security::checkCsrf($_POST['_csrf'] ?? null)) { http_response_code(419); echo 'Session expired.'; break; }
        $pa = new PlatformAdmin($db);
        $pharmacyId = (int)($_POST['pharmacy_id'] ?? 0);
        try {
            $pa->setSubscriptionStatus((int)($_POST['id'] ?? 0), $_POST['status'] ?? 'active');
            logActivity($db, $_SESSION['user_id'], null, 'subscription_status', 'Sub #' . (int)($_POST['id'] ?? 0) . ' -> ' . preg_replace('/[^a-z]/', '', (string)($_POST['status'] ?? 'active')), ['target_type' => 'subscription', 'target_id' => (int)($_POST['id'] ?? 0)]);
            $_SESSION['flash'] = ['type'=>'success', 'msg'=>'Subscription updated.'];
        } catch (\Throwable $e) {
            $_SESSION['flash'] = ['type'=>'error', 'msg'=>$e->getMessage()];
        }
        redirect('/admin/subscriptions?pharmacy=' . $pharmacyId);
        break;

    // ---- super-admin: capacity plans (Demo/Small/Medium/Professional/...) list + editor ----
    case $path === '/admin/plans':
        $ac->requireRole('super_admin');
        $pa = new PlatformAdmin($db);
        $editing = null;
        if (!empty($_GET['id'])) {
            $editing = $pa->findPlan((int)$_GET['id']);
            if (!$editing) { http_response_code(404); view('layouts/404'); break; }
        }
        view('admin/plans', ['auth' => $auth, 'plans' => $pa->listPlans(), 'editing' => $editing,
            'featureNames' => $pa->featureNamesByPlan(),
            'csrf' => Security::csrfToken(), 'flash' => $_SESSION['flash'] ?? null, 'error' => null]);
        unset($_SESSION['flash']);
        break;

    // ---- super-admin: save (create or update) a capacity plan ----
    case $path === '/admin/plans/save' && $method === 'POST':
        $ac->requireRole('super_admin');
        if (!Security::checkCsrf($_POST['_csrf'] ?? null)) { http_response_code(419); echo 'Session expired.'; break; }
        $pa = new PlatformAdmin($db);
        try {
            $id = !empty($_POST['id']) ? (int)$_POST['id'] : null;
            $before = $id ? $pa->findPlan($id) : null;
            $savedId = $pa->savePlan($id, $_POST);
            // Record what each billing cycle's price/discount was and is now,
            // so a pricing change is traceable in the Audit Log.
            $after = $pa->findPlan($savedId) ?? [];
            $priceTrail = [];
            foreach (PlanPricing::CYCLES as $cyc) {
                $describe = function (?array $row) use ($cyc): string {
                    if (!$row) return '—';
                    $p = PlanPricing::forCycle($row, $cyc);
                    if ($p['original'] === null) return 'no price';
                    return PlanPricing::money($p['original'])
                        . ($p['discount_active'] ? ' → ' . PlanPricing::money($p['payable']) . ' (' . PlanPricing::percentLabel($p['percent']) . ' off)' : '');
                };
                $old = $describe($before); $new = $describe($after);
                $priceTrail[] = $cyc . ': ' . ($old === $new ? $new : "$old ⇒ $new");
            }
            logActivity($db, $_SESSION['user_id'], null, 'plan_save', 'Plan ' . ($_POST['code'] ?? '') . ' — ' . implode('; ', $priceTrail));
            $_SESSION['flash'] = ['type' => 'success', 'msg' => 'Plan saved.'];
            redirect('/admin/plans');
        } catch (\Throwable $e) {
            view('admin/plans', ['auth' => $auth, 'plans' => $pa->listPlans(),
                'editing' => array_merge($_POST, ['id' => $_POST['id'] ?? null]),
                'featureNames' => $pa->featureNamesByPlan(),
                'csrf' => Security::csrfToken(), 'flash' => null, 'error' => $e->getMessage()]);
        }
        break;

    // ---- super-admin: activate/deactivate a capacity plan ----
    case $path === '/admin/plans/status' && $method === 'POST':
        $ac->requireRole('super_admin');
        if (!Security::checkCsrf($_POST['_csrf'] ?? null)) { http_response_code(419); echo 'Session expired.'; break; }
        $pa = new PlatformAdmin($db);
        $pa->setPlanActive((int)($_POST['id'] ?? 0), !empty($_POST['active']));
        $_SESSION['flash'] = ['type' => 'success', 'msg' => 'Plan updated.'];
        redirect('/admin/plans');
        break;

    // ---- super-admin: assign/change/upgrade/downgrade a pharmacy's capacity plan, or extend its demo ----
    case $path === '/admin/plans/assign' && $method === 'POST':
        $ac->requireRole('super_admin');
        if (!Security::checkCsrf($_POST['_csrf'] ?? null)) { http_response_code(419); echo 'Session expired.'; break; }
        $pa = new PlatformAdmin($db);
        $pharmacyId = (int)($_POST['pharmacy_id'] ?? 0);
        try {
            if (($_POST['action'] ?? '') === 'extend_demo') {
                $pa->extendDemo($pharmacyId, (int)($_POST['days'] ?? 0));
                logActivity($db, $_SESSION['user_id'], $pharmacyId, 'plan_extend_demo', (string)($_POST['days'] ?? ''));
                $_SESSION['flash'] = ['type' => 'success', 'msg' => 'Demo extended.'];
            } elseif (($_POST['action'] ?? '') === 'unassign') {
                $pa->unassignPlan($pharmacyId);
                logActivity($db, $_SESSION['user_id'], $pharmacyId, 'plan_unassign', '');
                $_SESSION['flash'] = ['type' => 'success', 'msg' => 'Plan removed — pharmacy is now unrestricted.'];
            } else {
                $pa->assignPlan($pharmacyId, (int)($_POST['plan_id'] ?? 0));
                logActivity($db, $_SESSION['user_id'], $pharmacyId, 'plan_assign', 'Plan #' . (int)($_POST['plan_id'] ?? 0));
                TaxAuditLog::record($db, 'plan_changed', $pharmacyId, $_SESSION['user_id'], 'pharmacies', $pharmacyId, null, ['plan_id' => (int)($_POST['plan_id'] ?? 0)]);
                $_SESSION['flash'] = ['type' => 'success', 'msg' => 'Pharmacy plan updated.'];
            }
        } catch (\Throwable $e) {
            $_SESSION['flash'] = ['type' => 'error', 'msg' => $e->getMessage()];
        }
        redirect('/admin/subscriptions?pharmacy=' . $pharmacyId);
        break;

    // ---- super-admin: extra medicine-capacity add-on packages ----
    case $path === '/admin/addons':
        $ac->requireRole('super_admin');
        $pa = new PlatformAdmin($db);
        $editing = null;
        if (!empty($_GET['id'])) {
            $editing = $pa->findAddonPackage((int)$_GET['id']);
            if (!$editing) { http_response_code(404); view('layouts/404'); break; }
        }
        view('admin/addons', ['auth' => $auth, 'packages' => $pa->listAddonPackages(), 'editing' => $editing,
            'plans' => $pa->listPlans(true),
            'csrf' => Security::csrfToken(), 'flash' => $_SESSION['flash'] ?? null, 'error' => null]);
        unset($_SESSION['flash']);
        break;

    case $path === '/admin/addons/save' && $method === 'POST':
        $ac->requireRole('super_admin');
        if (!Security::checkCsrf($_POST['_csrf'] ?? null)) { http_response_code(419); echo 'Session expired.'; break; }
        $pa = new PlatformAdmin($db);
        try {
            $id = !empty($_POST['id']) ? (int)$_POST['id'] : null;
            $pa->saveAddonPackage($id, $_POST);
            logActivity($db, $_SESSION['user_id'], null, 'addon_package_save', $_POST['name'] ?? '');
            $_SESSION['flash'] = ['type' => 'success', 'msg' => 'Package saved.'];
            redirect('/admin/addons');
        } catch (\Throwable $e) {
            view('admin/addons', ['auth' => $auth, 'packages' => $pa->listAddonPackages(),
                'editing' => array_merge($_POST, ['id' => $_POST['id'] ?? null]),
                'plans' => $pa->listPlans(true),
                'csrf' => Security::csrfToken(), 'flash' => null, 'error' => $e->getMessage()]);
        }
        break;

    case $path === '/admin/addons/status' && $method === 'POST':
        $ac->requireRole('super_admin');
        if (!Security::checkCsrf($_POST['_csrf'] ?? null)) { http_response_code(419); echo 'Session expired.'; break; }
        $pa = new PlatformAdmin($db);
        $pa->setAddonPackageActive((int)($_POST['id'] ?? 0), !empty($_POST['active']));
        $_SESSION['flash'] = ['type' => 'success', 'msg' => 'Package updated.'];
        redirect('/admin/addons');
        break;

    // ---- super-admin: grant/revoke a pharmacy's extra medicine capacity ----
    case $path === '/admin/addons/grant' && $method === 'POST':
        $ac->requireRole('super_admin');
        if (!Security::checkCsrf($_POST['_csrf'] ?? null)) { http_response_code(419); echo 'Session expired.'; break; }
        $pa = new PlatformAdmin($db);
        $pharmacyId = (int)($_POST['pharmacy_id'] ?? 0);
        try {
            $packageId = !empty($_POST['addon_id']) ? (int)$_POST['addon_id'] : null;
            $extra = (int)($_POST['extra_medicines'] ?? 0);
            if ($packageId && $extra <= 0) {
                $pkg = $pa->findAddonPackage($packageId);
                $extra = $pkg ? (int)$pkg['extra_medicines'] : 0;
            }
            $pricePaid = ($_POST['price_paid'] ?? '') !== '' ? (float)$_POST['price_paid'] : null;
            $pa->grantAddon($pharmacyId, $packageId, $extra, $pricePaid, (int)$_SESSION['user_id'], trim($_POST['notes'] ?? '') ?: null);
            logActivity($db, $_SESSION['user_id'], $pharmacyId, 'addon_grant', "+$extra medicines");
            $_SESSION['flash'] = ['type' => 'success', 'msg' => 'Extra capacity granted.'];
        } catch (\Throwable $e) {
            $_SESSION['flash'] = ['type' => 'error', 'msg' => $e->getMessage()];
        }
        redirect('/admin/subscriptions?pharmacy=' . $pharmacyId);
        break;

    case $path === '/admin/addons/revoke' && $method === 'POST':
        $ac->requireRole('super_admin');
        if (!Security::checkCsrf($_POST['_csrf'] ?? null)) { http_response_code(419); echo 'Session expired.'; break; }
        $pa = new PlatformAdmin($db);
        $pharmacyId = (int)($_POST['pharmacy_id'] ?? 0);
        $pa->revokeAddon((int)($_POST['id'] ?? 0));
        logActivity($db, $_SESSION['user_id'], $pharmacyId, 'addon_revoke', 'Grant #' . (int)($_POST['id'] ?? 0));
        $_SESSION['flash'] = ['type' => 'success', 'msg' => 'Extra capacity revoked.'];
        redirect('/admin/subscriptions?pharmacy=' . $pharmacyId);
        break;

    // ---- super-admin: feature-permission catalog ----
    case $path === '/admin/features':
        $ac->requireRole('super_admin');
        $pa = new PlatformAdmin($db);
        $editing = null;
        if (!empty($_GET['id'])) {
            $editing = $pa->findFeature((int)$_GET['id']);
            if (!$editing) { http_response_code(404); view('layouts/404'); break; }
        }
        view('admin/features', ['auth' => $auth, 'features' => $pa->listFeatures(), 'editing' => $editing,
            'csrf' => Security::csrfToken(), 'flash' => $_SESSION['flash'] ?? null, 'error' => null]);
        unset($_SESSION['flash']);
        break;

    case $path === '/admin/features/save' && $method === 'POST':
        $ac->requireRole('super_admin');
        if (!Security::checkCsrf($_POST['_csrf'] ?? null)) { http_response_code(419); echo 'Session expired.'; break; }
        $pa = new PlatformAdmin($db);
        try {
            $id = !empty($_POST['id']) ? (int)$_POST['id'] : null;
            $pa->saveFeature($id, $_POST);
            logActivity($db, $_SESSION['user_id'], null, 'feature_save', $_POST['key'] ?? '');
            $_SESSION['flash'] = ['type' => 'success', 'msg' => 'Feature saved.'];
            redirect('/admin/features');
        } catch (\Throwable $e) {
            view('admin/features', ['auth' => $auth, 'features' => $pa->listFeatures(),
                'editing' => array_merge($_POST, ['id' => $_POST['id'] ?? null]),
                'csrf' => Security::csrfToken(), 'flash' => null, 'error' => $e->getMessage()]);
        }
        break;

    case $path === '/admin/features/status' && $method === 'POST':
        $ac->requireRole('super_admin');
        if (!Security::checkCsrf($_POST['_csrf'] ?? null)) { http_response_code(419); echo 'Session expired.'; break; }
        $pa = new PlatformAdmin($db);
        $pa->setFeatureActive((int)($_POST['id'] ?? 0), !empty($_POST['active']));
        $_SESSION['flash'] = ['type' => 'success', 'msg' => 'Feature updated.'];
        redirect('/admin/features');
        break;

    // ---- super-admin: assign features to a plan (checkbox matrix) ----
    case $path === '/admin/plan-features':
        $ac->requireRole('super_admin');
        $pa = new PlatformAdmin($db);
        $plan = $pa->findPlan((int)($_GET['plan_id'] ?? 0));
        if (!$plan) { http_response_code(404); view('layouts/404'); break; }
        view('admin/plan_features', ['auth' => $auth, 'plan' => $plan,
            'features' => $pa->listFeatures(true), 'assigned' => $pa->featureKeysForPlan((int)$plan['id']),
            'csrf' => Security::csrfToken(), 'flash' => $_SESSION['flash'] ?? null]);
        unset($_SESSION['flash']);
        break;

    case $path === '/admin/plan-features/save' && $method === 'POST':
        $ac->requireRole('super_admin');
        if (!Security::checkCsrf($_POST['_csrf'] ?? null)) { http_response_code(419); echo 'Session expired.'; break; }
        $pa = new PlatformAdmin($db);
        $planId = (int)($_POST['plan_id'] ?? 0);
        try {
            $before = $pa->featureKeysForPlan($planId);
            $pa->setPlanFeatures($planId, $_POST['feature_ids'] ?? []);
            $after = $pa->featureKeysForPlan($planId);
            $enabled = array_values(array_diff($after, $before)); $disabled = array_values(array_diff($before, $after));
            logActivity($db, $_SESSION['user_id'], null, 'plan_features_save', 'Plan #' . $planId . ($enabled ? ' enabled: ' . implode(',', $enabled) : '') . ($disabled ? ' disabled: ' . implode(',', $disabled) : ''));
            // Who switched which feature on/off for which plan, and when — kept in the tax/billing audit trail.
            if ($enabled || $disabled) {
                TaxAuditLog::record($db, 'plan_features_change', null, $_SESSION['user_id'], 'subscription_plans', $planId,
                    ['features' => $before], ['features' => $after], 'enabled: ' . ($enabled ? implode(', ', $enabled) : '-') . ' | disabled: ' . ($disabled ? implode(', ', $disabled) : '-'));
            }
            $_SESSION['flash'] = ['type' => 'success', 'msg' => 'Plan features updated.'];
        } catch (\Throwable $e) {
            $_SESSION['flash'] = ['type' => 'error', 'msg' => $e->getMessage()];
        }
        redirect('/admin/plan-features?plan_id=' . $planId);
        break;

    // ---- super-admin: dashboard tab keywords (list/create/edit) ----
    case $path === '/admin/tab-keywords':
        $ac->requireRole('super_admin');
        $pa = new PlatformAdmin($db);
        $editing = null;
        if (!empty($_GET['id'])) {
            $editing = $pa->findTabKeyword((int)$_GET['id']);
            if (!$editing) { http_response_code(404); view('layouts/404'); break; }
        }
        view('admin/tab_keywords', ['auth' => $auth, 'rows' => $pa->listTabKeywords(), 'editing' => $editing,
            'csrf' => Security::csrfToken(), 'flash' => $_SESSION['flash'] ?? null, 'error' => null]);
        unset($_SESSION['flash']);
        break;

    // ---- super-admin: save (create or update) a tab keyword ----
    case $path === '/admin/tab-keywords/save' && $method === 'POST':
        $ac->requireRole('super_admin');
        if (!Security::checkCsrf($_POST['_csrf'] ?? null)) { http_response_code(419); echo 'Session expired.'; break; }
        $pa = new PlatformAdmin($db);
        try {
            $id = !empty($_POST['id']) ? (int)$_POST['id'] : null;
            $pa->saveTabKeyword($id, $_POST);
            logActivity($db, $_SESSION['user_id'], null, 'tab_keyword_save', 'Tab ' . ($_POST['tab_key'] ?? ''));
            $_SESSION['flash'] = ['type' => 'success', 'msg' => 'Keyword saved.'];
            redirect('/admin/tab-keywords');
        } catch (\Throwable $e) {
            view('admin/tab_keywords', ['auth' => $auth, 'rows' => $pa->listTabKeywords(),
                'editing' => array_merge($_POST, ['id' => $_POST['id'] ?? null]),
                'csrf' => Security::csrfToken(), 'flash' => null, 'error' => $e->getMessage()]);
        }
        break;

    // ---- super-admin: activate/deactivate a tab keyword ----
    case $path === '/admin/tab-keywords/status' && $method === 'POST':
        $ac->requireRole('super_admin');
        if (!Security::checkCsrf($_POST['_csrf'] ?? null)) { http_response_code(419); echo 'Session expired.'; break; }
        $pa = new PlatformAdmin($db);
        $pa->setTabKeywordActive((int)($_POST['id'] ?? 0), !empty($_POST['active']));
        $_SESSION['flash'] = ['type' => 'success', 'msg' => 'Keyword updated.'];
        redirect('/admin/tab-keywords');
        break;

    // ---- super-admin: keyboard shortcuts (list/create/edit) ----
    case $path === '/admin/shortcuts':
        $ac->requireRole('super_admin');
        $pa = new PlatformAdmin($db);
        $editing = null;
        if (!empty($_GET['id'])) {
            $editing = $pa->findShortcut((int)$_GET['id']);
            if (!$editing) { http_response_code(404); view('layouts/404'); break; }
        }
        view('admin/shortcuts', ['auth' => $auth, 'rows' => $pa->listShortcuts(), 'editing' => $editing,
            'csrf' => Security::csrfToken(), 'flash' => $_SESSION['flash'] ?? null, 'error' => null]);
        unset($_SESSION['flash']);
        break;

    // ---- super-admin: save (create or update) a keyboard shortcut ----
    case $path === '/admin/shortcuts/save' && $method === 'POST':
        $ac->requireRole('super_admin');
        if (!Security::checkCsrf($_POST['_csrf'] ?? null)) { http_response_code(419); echo 'Session expired.'; break; }
        $pa = new PlatformAdmin($db);
        try {
            $id = !empty($_POST['id']) ? (int)$_POST['id'] : null;
            $pa->saveShortcut($id, $_POST);
            logActivity($db, $_SESSION['user_id'], null, 'shortcut_save', 'Tab ' . ($_POST['tab_key'] ?? ''));
            $_SESSION['flash'] = ['type' => 'success', 'msg' => 'Shortcut saved.'];
            redirect('/admin/shortcuts');
        } catch (\Throwable $e) {
            view('admin/shortcuts', ['auth' => $auth, 'rows' => $pa->listShortcuts(),
                'editing' => array_merge($_POST, ['id' => $_POST['id'] ?? null]),
                'csrf' => Security::csrfToken(), 'flash' => null, 'error' => $e->getMessage()]);
        }
        break;

    // ---- super-admin: enable/disable a keyboard shortcut ----
    case $path === '/admin/shortcuts/status' && $method === 'POST':
        $ac->requireRole('super_admin');
        if (!Security::checkCsrf($_POST['_csrf'] ?? null)) { http_response_code(419); echo 'Session expired.'; break; }
        $pa = new PlatformAdmin($db);
        $pa->setShortcutActive((int)($_POST['id'] ?? 0), !empty($_POST['active']));
        $_SESSION['flash'] = ['type' => 'success', 'msg' => 'Shortcut updated.'];
        redirect('/admin/shortcuts');
        break;

    // ---- super-admin: subscription reminder-email settings ----
    case $path === '/admin/settings/notifications':
        $ac->requireRole('super_admin');
        $ps = new PlatformSettings($db);
        $notifySettings = [
            'enabled'     => $ps->getBool('notify.sub_reminders.enabled', true),
            'trial_days'  => $ps->getJson('notify.sub_reminders.trial_days', [7, 10]),
            'expiry_days' => $ps->getJson('notify.sub_reminders.expiry_days', [7, 3, 1, 0]),
            'sender_name' => $ps->get('notify.sub_reminders.sender_name', $config['app']['name'] ?? 'JentricPharma'),
            'reply_to'    => $ps->get('notify.sub_reminders.reply_to', $config['support']['email'] ?? ''),
        ];
        view('admin/settings_notifications', ['auth' => $auth, 'settings' => $notifySettings,
            'csrf' => Security::csrfToken(), 'flash' => $_SESSION['flash'] ?? null]);
        unset($_SESSION['flash']);
        break;

    // ---- super-admin: save subscription reminder-email settings ----
    case $path === '/admin/settings/notifications/save' && $method === 'POST':
        $ac->requireRole('super_admin');
        if (!Security::checkCsrf($_POST['_csrf'] ?? null)) { http_response_code(419); echo 'Session expired.'; break; }
        $ps = new PlatformSettings($db);
        try {
            $parseDays = function (string $raw): array {
                $days = array_filter(array_map('trim', explode(',', $raw)), fn($v) => $v !== '');
                $days = array_values(array_unique(array_map('intval', $days)));
                foreach ($days as $d) {
                    if ($d < 0 || $d > 365) throw new \RuntimeException('Reminder days must be whole numbers between 0 and 365.');
                }
                rsort($days);
                return $days;
            };
            $trialDays = $parseDays($_POST['trial_days'] ?? '');
            $expiryDays = $parseDays($_POST['expiry_days'] ?? '');
            if (!$trialDays) throw new \RuntimeException('Enter at least one trial-reminder day.');
            if (!$expiryDays) throw new \RuntimeException('Enter at least one expiry-reminder day.');
            $replyTo = trim($_POST['reply_to'] ?? '');
            if ($replyTo !== '' && !filter_var($replyTo, FILTER_VALIDATE_EMAIL)) {
                throw new \RuntimeException('Reply-to must be a valid email address.');
            }

            $ps->setBool('notify.sub_reminders.enabled', !empty($_POST['enabled']));
            $ps->setJson('notify.sub_reminders.trial_days', $trialDays);
            $ps->setJson('notify.sub_reminders.expiry_days', $expiryDays);
            $ps->set('notify.sub_reminders.sender_name', trim($_POST['sender_name'] ?? '') ?: null);
            $ps->set('notify.sub_reminders.reply_to', $replyTo !== '' ? $replyTo : null);

            logActivity($db, $_SESSION['user_id'], null, 'settings_notifications_save', 'Updated subscription reminder settings');
            $_SESSION['flash'] = ['type' => 'success', 'msg' => 'Notification settings saved.'];
        } catch (\Throwable $e) {
            $_SESSION['flash'] = ['type' => 'error', 'msg' => $e->getMessage()];
        }
        redirect('/admin/settings/notifications');
        break;

    // ---- super-admin: send a test reminder email to their own address ----
    case $path === '/admin/settings/notifications/test' && $method === 'POST':
        $ac->requireRole('super_admin');
        if (!Security::checkCsrf($_POST['_csrf'] ?? null)) { http_response_code(419); echo 'Session expired.'; break; }
        $adminEmail = $auth->user()['email'] ?? null;
        if (!$adminEmail) {
            $_SESSION['flash'] = ['type' => 'error', 'msg' => 'Your admin account has no email on file.'];
            redirect('/admin/settings/notifications');
        }
        $html = EmailTemplate::render('_notice', [
            'appName'    => $config['app']['name'] ?? 'JentricPharma',
            'headline'   => 'Test: subscription reminder email',
            'greeting'   => 'Hi,',
            'paragraphs' => [
                'This is a test email triggered from Super Admin > Notification Settings.',
                'If you can read this correctly, HTML subscription reminder emails are working.',
            ],
            'footerNote' => 'Sent from /admin/settings/notifications.',
        ]);
        $ok = makeMailer()->send($adminEmail, 'JentricPharma — Test reminder email', $html, null, true);
        logActivity($db, $_SESSION['user_id'], null, 'settings_notifications_test', $ok ? 'Test email sent' : 'Test email failed');
        $_SESSION['flash'] = $ok
            ? ['type' => 'success', 'msg' => "Test email sent to $adminEmail."]
            : ['type' => 'error', 'msg' => 'Could not send test email — check mail configuration (storage/logs/mail.log or SMTP settings).'];
        redirect('/admin/settings/notifications');
        break;

    // ---- super-admin: platform GST settings (subscription-billing GST —
    // NOT the pharmacy's own retail-sale GST, which lives entirely on
    // medicines/sales and is untouched by this screen) ----
    case $path === '/admin/settings/gst':
        $ac->requireRole('super_admin');
        $ps = new PlatformSettings($db);
        $gstSettings = [
            'enabled'       => $ps->getBool('platform.gst.enabled', false),
            'gstin'         => $ps->get('platform.gst.gstin', ''),
            'business_name' => $ps->get('platform.gst.business_name', $config['app']['name'] ?? 'JentricPharma'),
            'address'       => $ps->get('platform.gst.address', ''),
            'rate'          => $ps->get('platform.gst.rate', '18'),
        ];
        view('admin/settings_gst', ['auth' => $auth, 'settings' => $gstSettings,
            'csrf' => Security::csrfToken(), 'flash' => $_SESSION['flash'] ?? null]);
        unset($_SESSION['flash']);
        break;

    // ---- super-admin: save platform GST settings ----
    case $path === '/admin/settings/gst/save' && $method === 'POST':
        $ac->requireRole('super_admin');
        if (!Security::checkCsrf($_POST['_csrf'] ?? null)) { http_response_code(419); echo 'Session expired.'; break; }
        $ps = new PlatformSettings($db);
        try {
            $gstin = strtoupper(trim($_POST['gstin'] ?? ''));
            if ($gstin !== '' && !preg_match('/^[0-9A-Z]{15}$/', $gstin)) {
                throw new \RuntimeException('GSTIN must be exactly 15 characters (letters and numbers).');
            }
            $rate = trim($_POST['rate'] ?? '');
            if ($rate === '' || !is_numeric($rate) || (float)$rate < 0 || (float)$rate > 100) {
                throw new \RuntimeException('GST rate must be a number between 0 and 100.');
            }
            $businessName = trim($_POST['business_name'] ?? '');
            if (!empty($_POST['enabled']) && $gstin === '') {
                throw new \RuntimeException('Enter a GSTIN before enabling GST on receipts.');
            }

            $ps->setBool('platform.gst.enabled', !empty($_POST['enabled']));
            $ps->set('platform.gst.gstin', $gstin ?: null);
            $ps->set('platform.gst.business_name', $businessName ?: null);
            $ps->set('platform.gst.address', trim($_POST['address'] ?? '') ?: null);
            $ps->set('platform.gst.rate', (string)(float)$rate);

            logActivity($db, $_SESSION['user_id'], null, 'settings_gst_save', 'Updated platform GST settings');
            $_SESSION['flash'] = ['type' => 'success', 'msg' => 'GST settings saved. This only affects receipts issued from now on — past receipts are unchanged.'];
        } catch (\Throwable $e) {
            $_SESSION['flash'] = ['type' => 'error', 'msg' => $e->getMessage()];
        }
        redirect('/admin/settings/gst');
        break;

    // ---- super-admin: Razorpay configuration status (read-only — the
    // actual secrets stay in .env; see config/config.php) ----
    case $path === '/admin/settings/razorpay':
        $ac->requireRole('super_admin');
        $rzCfg = $config['razorpay'] ?? [];
        $keyId = (string)($rzCfg['key_id'] ?? '');
        $mode = str_starts_with($keyId, 'rzp_live_') ? 'live'
              : (str_starts_with($keyId, 'rzp_test_') ? 'test' : 'unknown');
        $maskedKeyId = $keyId === '' ? null : (substr($keyId, 0, 12) . str_repeat('*', max(0, strlen($keyId) - 12)));
        view('admin/settings_razorpay', ['auth' => $auth,
            'configured' => (new Razorpay($keyId, (string)($rzCfg['key_secret'] ?? '')))->isConfigured(),
            'maskedKeyId' => $maskedKeyId,
            'mode' => $mode,
            'hasSecret' => !empty($rzCfg['key_secret']),
            'hasWebhookSecret' => !empty($rzCfg['webhook_secret']),
            'webhook' => ['ok' => (new PlatformSettings($db))->get('razorpay.webhook.last_ok_at'), 'event' => (new PlatformSettings($db))->get('razorpay.webhook.last_event'),
                'rejected' => (new PlatformSettings($db))->get('razorpay.webhook.last_rejected_at'), 'url' => rtrim((string)($config['app']['base_url'] ?? ''), '/') . '/webhooks/razorpay'],
            'csrf' => Security::csrfToken(), 'flash' => $_SESSION['flash'] ?? null]);
        unset($_SESSION['flash']);
        break;

    // ---- super-admin: send a harmless test order to verify the CURRENT
    // .env Razorpay keys actually work, without ever displaying or storing
    // the secret itself ----
    // ---- super-admin: complete paid orders that never reached the site (see reconcileRazorpayOrders) ----
    case $path === '/admin/settings/razorpay/reconcile' && $method === 'POST':
        $ac->requireRole('super_admin');
        if (!Security::checkCsrf($_POST['_csrf'] ?? null)) { http_response_code(419); echo 'Session expired.'; break; }
        try {
            $rc = reconcileRazorpayOrders($db, $config);
            $summary = 'Checked ' . $rc['checked'] . ' unfinished order(s) with Razorpay: ' . count($rc['completed']) . ' paid and now completed'
                . ($rc['completed'] ? ' (' . implode(', ', $rc['completed']) . ')' : '') . ', ' . $rc['unpaid'] . ' not paid'
                . ($rc['errors'] ? ', ' . count($rc['errors']) . ' could not be checked (' . implode('; ', array_slice($rc['errors'], 0, 3)) . ')' : '') . '.';
            logActivity($db, $_SESSION['user_id'], null, 'razorpay_reconcile', $summary, ['status' => $rc['errors'] ? 'failure' : 'success']);
            $flashMsg = ['type' => $rc['errors'] ? 'error' : 'success', 'msg' => $summary];
        } catch (\Throwable $e) {
            $flashMsg = ['type' => 'error', 'msg' => 'Could not check with Razorpay: ' . publicError($e, 'please try again.')];
        }
        if ((string)($_POST['_back'] ?? '') === '/admin/referrals') { $_SESSION['ref_flash'] = $flashMsg; redirect('/admin/referrals'); }
        $_SESSION['flash'] = $flashMsg;
        redirect('/admin/settings/razorpay');
        break;

    case $path === '/admin/settings/razorpay/test' && $method === 'POST':
        $ac->requireRole('super_admin');
        if (!Security::checkCsrf($_POST['_csrf'] ?? null)) { http_response_code(419); echo 'Session expired.'; break; }
        $rzCfg = $config['razorpay'] ?? [];
        $rz = new Razorpay($rzCfg['key_id'] ?? '', $rzCfg['key_secret'] ?? '');
        try {
            if (!$rz->isConfigured()) {
                throw new \RuntimeException('Razorpay keys are not set in .env.');
            }
            $order = $rz->createOrder(1.00, 'admin_test_' . time(), ['purpose' => 'admin_settings_test']);
            logActivity($db, $_SESSION['user_id'], null, 'razorpay_test', 'Test order created: ' . ($order['id'] ?? '?'));
            $_SESSION['flash'] = ['type' => 'success', 'msg' => 'Test order created successfully (id: ' . ($order['id'] ?? '?') . '). Razorpay credentials are working.'];
        } catch (\Throwable $e) {
            logActivity($db, $_SESSION['user_id'], null, 'razorpay_test', 'Test order FAILED: ' . $e->getMessage(), ['status' => 'failure']);
            $_SESSION['flash'] = ['type' => 'error', 'msg' => 'Test order failed: ' . $e->getMessage()];
        }
        redirect('/admin/settings/razorpay');
        break;

    // ---- medicines: list ----
    case $path === '/medicines':
        $ac->requireRole('pharmacy_owner', 'staff');
        $ac->requireArea('inventory');
        $pid = $ac->scopedPharmacyId();
        if (!$planLimits->hasFeature($pid, 'inventory.view')) {
            $_SESSION['flash'] = ['type' => 'error', 'msg' => featureUpgradeMessage()];
            redirect('/dashboard');
        }
        $medModel = new Medicine($db);
        $search = trim($_GET['q'] ?? '');
        $page = max(1, (int)($_GET['page'] ?? 1));
        $result = $medModel->paginated($pid, $search, $page, 50);
        view('medicines/index', ['auth' => $auth, 'result' => $result, 'search' => $search,
            'canExport' => $planLimits->hasFeature($pid, 'export'),
            'exportCheck' => $planLimits->checkLimit($pid, 'exports')]);
        break;

    // ---- medicines: export to CSV (feature + monthly-limit gated) ----
    case $path === '/medicines/export':
        $ac->requireRole('pharmacy_owner', 'staff');
        $ac->requireArea('inventory');
        $pid = $ac->scopedPharmacyId();
        if (!$planLimits->hasFeature($pid, 'export')) {
            $_SESSION['flash'] = ['type' => 'error', 'msg' => 'Export is not available on your current plan. Upgrade to enable it.'];
            redirect('/medicines');
        }
        try {
            $planLimits->assertLimit($pid, 'exports');
        } catch (\Throwable $e) {
            $_SESSION['flash'] = ['type' => 'error', 'msg' => $e->getMessage()];
            redirect('/medicines');
        }
        $medModel = new Medicine($db);
        $rows = $medModel->all($pid);
        $db->prepare('INSERT INTO export_logs (pharmacy_id, user_id, export_type, row_count) VALUES (:pid, :uid, :type, :n)')
           ->execute(['pid' => $pid, 'uid' => $_SESSION['user_id'], 'type' => 'medicines', 'n' => count($rows)]);
        logActivity($db, $_SESSION['user_id'], $pid, 'medicine_export', count($rows) . ' medicines');
        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename="medicines-' . date('Y-m-d') . '.csv"');
        $out = fopen('php://output', 'w');
        fputcsv($out, ['Name', 'Generic Name', 'Brand Name', 'Category', 'Manufacturer', 'Barcode', 'Base Unit', 'Pack Unit', 'Units Per Pack', 'Purchase Pack Price', 'Sale Pack Price', 'GST %', 'Min Stock Units']);
        foreach ($rows as $r) {
            fputcsv($out, [
                $r['name'], $r['generic_name'], $r['brand_name'], $r['category'], $r['manufacturer'], $r['barcode'],
                $r['base_unit'], $r['pack_unit'], $r['units_per_pack'], $r['purchase_pack_price'], $r['sale_pack_price'],
                $r['gst_pct'], $r['min_stock_units'],
            ]);
        }
        fclose($out);
        break;

    // ---- medicines: custom barcode generator (standalone tool, generate & print only) ----
    case $path === '/medicines/barcode-generator' && $method === 'GET':
        $ac->requireRole('pharmacy_owner', 'staff');
        $ac->requireArea('inventory');
        $pid = $ac->scopedPharmacyId();
        if (!$planLimits->hasFeature($pid, 'barcode.custom_generator')) {
            $_SESSION['flash'] = ['type' => 'error', 'msg' => featureUpgradeMessage()];
            redirect('/dashboard');
        }
        view('medicines/barcode_generator', ['auth' => $auth]);
        break;

    // ---- medicines: bulk CSV import (capacity-checked, per-pharmacy) ----
    case $path === '/medicines/import' && $method === 'GET':
        $ac->requireRole('pharmacy_owner', 'staff');
        $ac->requireArea('inventory');
        $pid = $ac->scopedPharmacyId();
        view('medicines/import', ['auth' => $auth, 'csrf' => Security::csrfToken(),
            'breakdown' => $planLimits->medicineCapacityBreakdown($pid),
            'flash' => $_SESSION['flash'] ?? null, 'importErrors' => $_SESSION['import_errors'] ?? null]);
        unset($_SESSION['flash'], $_SESSION['import_errors']);
        break;

    case $path === '/medicines/import' && $method === 'POST':
        $ac->requireRole('pharmacy_owner', 'staff');
        $ac->requireArea('inventory');
        $pid = $ac->scopedPharmacyId();
        $ac->requireActiveSubscription($db); // blocked (read-only) if subscription expired
        if (!Security::checkCsrf($_POST['_csrf'] ?? null)) { http_response_code(419); echo 'Session expired.'; break; }
        if (!$planLimits->hasFeature($pid, 'inventory.create')) {
            $_SESSION['flash'] = ['type' => 'error', 'msg' => featureUpgradeMessage()];
            redirect('/medicines/import');
        }
        if (empty($_FILES['csv']) || $_FILES['csv']['error'] !== UPLOAD_ERR_OK) {
            $_SESSION['flash'] = ['type' => 'error', 'msg' => 'Please choose a CSV file to upload.'];
            redirect('/medicines/import');
        }
        $handle = fopen($_FILES['csv']['tmp_name'], 'r');
        if (!$handle) {
            $_SESSION['flash'] = ['type' => 'error', 'msg' => 'Could not read the uploaded file.'];
            redirect('/medicines/import');
        }
        $header = fgetcsv($handle);
        if (!$header) {
            fclose($handle);
            $_SESSION['flash'] = ['type' => 'error', 'msg' => 'The CSV file appears to be empty.'];
            redirect('/medicines/import');
        }
        // Match columns by header NAME (order-independent). Unknown extra columns are ignored.
        $header = array_map(fn($h) => strtolower(trim((string)$h)), $header);
        $colIndex = array_flip($header);
        $rows = [];
        // Circuit breaker: bail out of parsing (not just capacity-trimming
        // afterward) once a file is unreasonably large, so a huge/malformed
        // upload can't build an unbounded in-memory array before anything
        // else runs.
        $maxImportRows = 20000;
        while (($line = fgetcsv($handle)) !== false) {
            if (count($rows) >= $maxImportRows) {
                fclose($handle);
                $_SESSION['flash'] = ['type' => 'error', 'msg' => "That file has more than $maxImportRows rows. Please split it into smaller files."];
                redirect('/medicines/import');
            }
            $get = fn($col) => isset($colIndex[$col]) ? ($line[$colIndex[$col]] ?? '') : '';
            // A few CSV exports use different header names for the same
            // thing (e.g. "qty" vs "stock"); check each alias in order and
            // use the first one actually present, same order-independent
            // exact-name matching as every other column above.
            $getAny = function (array $cols) use ($get) {
                foreach ($cols as $col) {
                    $v = trim((string)$get($col));
                    if ($v !== '') return $v;
                }
                return '';
            };
            $rawStock = $getAny(['stock', 'stock_units', 'quantity', 'qty']);
            $rawExpiry = $getAny(['expiry_date', 'expiry', 'exp_date', 'exp']);
            $rows[] = [
                'name' => $get('name'), 'generic_name' => $get('generic_name'), 'brand_name' => $get('brand_name'),
                'category' => $get('category'), 'barcode' => $get('barcode'), 'manufacturer' => $get('manufacturer'),
                'base_unit' => $get('base_unit'), 'pack_unit' => $get('pack_unit'), 'case_unit' => $get('case_unit'),
                'units_per_pack' => $get('units_per_pack'), 'packs_per_case' => $get('packs_per_case'),
                'purchase_pack_price' => $get('purchase_pack_price'),
                'sale_pack_price' => $get('sale_pack_price'), 'gst_pct' => $get('gst_pct'),
                'discount_pct' => $get('discount_pct'),
                'min_stock_units' => $get('min_stock_units'),
                'hsn_code' => $get('hsn_code'),
                // Stock/batch/expiry are optional and additive: a row with
                // none of these behaves exactly as before (medicine only,
                // no batch). Invalid values are normalised to "not
                // provided" here — never rejected — same cast-and-clamp
                // convention as the price/GST fields above, so one bad
                // value can't abort the whole row or chunk.
                'stock_units' => ctype_digit($rawStock) ? (int)$rawStock : 0,
                'batch_no' => $getAny(['batch_no', 'batch_number', 'batch']),
                // Only accept a strict, unambiguous Y-m-d date (the same
                // format HTML5 <input type="date"> submits everywhere else
                // in the app, e.g. views/inventory/receive.php) — there's
                // no shared multi-format date parser elsewhere in this
                // codebase to reuse, and guessing at DD/MM vs MM/DD would
                // risk silently storing the wrong expiry date.
                'expiry_date' => (preg_match('/^\d{4}-\d{2}-\d{2}$/', $rawExpiry)
                    && checkdate((int)substr($rawExpiry, 5, 2), (int)substr($rawExpiry, 8, 2), (int)substr($rawExpiry, 0, 4)))
                    ? $rawExpiry : '',
            ];
        }
        fclose($handle);

        // Capacity check ONCE for the whole batch (never per row — avoids N+1).
        $check = $planLimits->checkLimit($pid, 'medicines');
        $remaining = $check['limit'] === null ? PHP_INT_MAX : max(0, $check['limit'] - $check['current']);
        $requested = count($rows);
        $excess = max(0, $requested - $remaining);
        if ($excess > 0) {
            $rows = array_slice($rows, 0, $remaining);
        }

        try {
            $medModel = new Medicine($db);
            $result = $medModel->bulkImport($pid, $rows, new Inventory($db), $_SESSION['user_id'] ?? null);
            logActivity($db, $_SESSION['user_id'], $pid, 'medicine_import',
                'Imported ' . $result['inserted'] . ' medicines (' . $result['skipped'] . ' skipped, ' . $result['stocked'] . ' with stock)');
            $msg = 'Imported ' . $result['inserted'] . ' medicine(s), ready to sell.';
            if ($result['stocked'] > 0) $msg .= ' ' . $result['stocked'] . ' also received opening stock from the file.';
            if ($result['skipped'] > 0) $msg .= ' ' . $result['skipped'] . ' row(s) skipped — see details below.';
            if ($excess > 0) $msg .= " You can add only $remaining more medicine(s) under your current plan — $excess row(s) were not imported. Add extra capacity or upgrade your plan to import the rest.";
            $_SESSION['flash'] = ['type' => $excess > 0 ? 'error' : 'success', 'msg' => $msg];
            $_SESSION['import_errors'] = $result['errors'] ?: null;
        } catch (\Throwable $e) {
            $_SESSION['flash'] = ['type' => 'error', 'msg' => 'Import failed: ' . $e->getMessage()];
        }
        redirect('/medicines/import');
        break;

    // ---- medicines: downloadable CSV import template ----
    case $path === '/medicines/import/template':
        $ac->requireRole('pharmacy_owner', 'staff');
        $ac->requireArea('inventory');
        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename="medicine_import_template.csv"');
        $out = fopen('php://output', 'w');
        fputs($out, "\xEF\xBB\xBF"); // UTF-8 BOM so Excel opens it cleanly, not as ANSI
        fputcsv($out, ['name', 'generic_name', 'brand_name', 'category', 'manufacturer', 'barcode',
            'base_unit', 'pack_unit', 'case_unit', 'units_per_pack', 'packs_per_case',
            'purchase_pack_price', 'sale_pack_price', 'discount_pct', 'gst_pct', 'hsn_code', 'min_stock_units',
            'stock', 'batch_no', 'expiry_date']);
        fputcsv($out, ['Paracetamol 500mg', 'Paracetamol', 'Crocin', 'Tablet', 'GSK', '',
            'tablet', 'strip', 'box', '10', '10', '18.00', '25.00', '0', '5', '3004', '20',
            '200', 'B2201', '2027-06-30']);
        fputcsv($out, ['Cough Syrup 100ml', 'Dextromethorphan', 'Benadryl', 'Syrup', 'J&J', '',
            'bottle', 'bottle', 'box', '1', '20', '60.00', '85.00', '5', '12', '3004', '5',
            '30', 'S1104', '2027-03-31']);
        fclose($out);
        break;

    // ---- medicines: new/edit form ----
    case $path === '/medicines/form':
        $ac->requireRole('pharmacy_owner', 'staff');
        $ac->requireArea('inventory');
        $pid = $ac->scopedPharmacyId();
        $medModel = new Medicine($db);
        $editing = null;
        if (!empty($_GET['id'])) {
            $editing = $medModel->find($pid, (int)$_GET['id']);
            if (!$editing) { http_response_code(404); view('layouts/404'); break; }
        }
        view('medicines/form', ['auth' => $auth, 'editing' => $editing, 'csrf' => Security::csrfToken(), 'error' => null]);
        break;

    // ---- medicines: save (create or update) ----
    case $path === '/medicines/save' && $method === 'POST':
        $ac->requireRole('pharmacy_owner', 'staff');
        $ac->requireArea('inventory');
        $pid = $ac->scopedPharmacyId();
        $ac->requireActiveSubscription($db); // blocked (read-only) if subscription expired
        if (!Security::checkCsrf($_POST['_csrf'] ?? null)) { http_response_code(419); echo 'Session expired.'; break; }
        $medModel = new Medicine($db);
        $data = $_POST;
        if (trim($data['name'] ?? '') === '') {
            view('medicines/form', ['auth' => $auth, 'editing' => $_POST, 'csrf' => Security::csrfToken(), 'error' => 'Medicine name is required.']);
            break;
        }
        if (!empty($_POST['id'])) {
            if (!$planLimits->hasFeature($pid, 'inventory.edit')) {
                view('medicines/form', ['auth' => $auth, 'editing' => $_POST, 'csrf' => Security::csrfToken(), 'error' => featureUpgradeMessage()]);
                break;
            }
            try {
                $medModel->update($pid, (int)$_POST['id'], $data);
            } catch (\Throwable $e) {
                view('medicines/form', ['auth' => $auth, 'editing' => $_POST, 'csrf' => Security::csrfToken(), 'error' => $e->getMessage()]);
                break;
            }
            logActivity($db, $_SESSION['user_id'], $pid, 'medicine_update', 'Updated medicine #' . (int)$_POST['id']);
        } else {
            if (!$planLimits->hasFeature($pid, 'inventory.create')) {
                view('medicines/form', ['auth' => $auth, 'editing' => $_POST, 'csrf' => Security::csrfToken(), 'error' => featureUpgradeMessage()]);
                break;
            }
            try {
                $planLimits->assertLimit($pid, 'medicines');
                $newId = $medModel->create($pid, $data);
            } catch (\Throwable $e) {
                view('medicines/form', ['auth' => $auth, 'editing' => $_POST, 'csrf' => Security::csrfToken(), 'error' => $e->getMessage()]);
                break;
            }
            logActivity($db, $_SESSION['user_id'], $pid, 'medicine_create', 'Created medicine #' . $newId);
        }
        redirect('/medicines');
        break;

    // ---- medicines: delete (soft delete = archive; keeps stock & sale history safe) ----
    case $path === '/medicines/delete' && $method === 'POST':
        $ac->requireRole('pharmacy_owner', 'staff');
        $ac->requireArea('inventory');
        $pid = $ac->scopedPharmacyId();
        $ac->requireActiveSubscription($db); // blocked (read-only) if subscription expired
        if (!Security::checkCsrf($_POST['_csrf'] ?? null)) { http_response_code(419); echo 'Session expired.'; break; }
        if (!$planLimits->hasFeature($pid, 'inventory.delete')) {
            $_SESSION['flash'] = ['type' => 'error', 'msg' => featureUpgradeMessage()];
            redirect('/medicines');
        }
        $medModel = new Medicine($db);
        $mid = (int)($_POST['id'] ?? 0);
        if ($medModel->archive($pid, $mid)) {
            logActivity($db, $_SESSION['user_id'], $pid, 'medicine_delete', 'Archived medicine #' . $mid);
            $_SESSION['flash'] = ['type'=>'success', 'msg'=>'Medicine removed from your list.'];
        } else {
            $_SESSION['flash'] = ['type'=>'error', 'msg'=>'Could not remove that medicine.'];
        }
        redirect('/medicines');
        break;

    // ---- inventory: receive stock form ----
    case $path === '/inventory/receive' && $method === 'GET':
        $ac->requireRole('pharmacy_owner', 'staff');
        $ac->requireArea('inventory');
        $pid = $ac->scopedPharmacyId();
        $medModel = new Medicine($db);
        view('inventory/receive', ['auth' => $auth, 'medicines' => $medModel->all($pid), 'csrf' => Security::csrfToken(), 'msg' => null, 'error' => null]);
        break;

    // ---- inventory: receive stock submit ----
    case $path === '/inventory/receive' && $method === 'POST':
        $ac->requireRole('pharmacy_owner', 'staff');
        $ac->requireArea('inventory');
        $pid = $ac->scopedPharmacyId();
        $ac->requireActiveSubscription($db); // blocked (read-only) if subscription expired
        if (!Security::checkCsrf($_POST['_csrf'] ?? null)) { http_response_code(419); echo 'Session expired.'; break; }
        $medModel = new Medicine($db);
        $invModel = new Inventory($db);
        $error = null; $msg = null;
        try {
            $mid  = (int)($_POST['medicine_id'] ?? 0);
            $med  = $medModel->find($pid, $mid);
            if (!$med) throw new RuntimeException('Select a valid medicine.');
            // accept qty in chosen unit, convert to base units
            $qty  = (int)($_POST['qty'] ?? 0);
            $unit = $_POST['unit'] ?? 'unit';
            $baseQty = UnitEngine::toBaseUnits($qty, $unit, (int)$med['units_per_pack'], (int)$med['packs_per_case']);
            $invModel->receiveStock(
                $pid, $mid, $baseQty,
                $_POST['batch_no'] ?? null,
                $_POST['expiry_date'] ?: null,
                $_POST['mfg_date'] ?: null,
                $_SESSION['user_id'], 'purchase'
            );
            logActivity($db, $_SESSION['user_id'], $pid, 'stock_receive', "Received $baseQty units of #$mid");
            $msg = "Added " . UnitEngine::describe($baseQty, (int)$med['units_per_pack'], (int)$med['packs_per_case'],
                       $med['base_unit'], $med['pack_unit'], $med['case_unit']) . " to stock.";
        } catch (\Throwable $e) {
            $error = $e->getMessage();
        }
        view('inventory/receive', ['auth' => $auth, 'medicines' => $medModel->all($pid), 'csrf' => Security::csrfToken(), 'msg' => $msg, 'error' => $error]);
        break;

    // ---- POS: billing screen — the ONE billing screen (new sales; editing an invoice is a mode of it, see /sales/edit) ----
    case $path === '/pos':
        $ac->requireRole('pharmacy_owner', 'staff');
        $ac->requireArea('pos');
        $pid = $ac->scopedPharmacyId();
        if (!$planLimits->hasFeature($pid, 'sales.view')) {
            $_SESSION['flash'] = ['type' => 'error', 'msg' => featureUpgradeMessage()];
            redirect('/dashboard');
        }
        $caps = $planLimits->billingCapabilities($pid);
        $phStmt = $db->prepare('SELECT name, state_code, business_type, address, phone FROM pharmacies WHERE id = :id LIMIT 1');
        $phStmt->execute(['id' => $pid]);
        $ph = $phStmt->fetch() ?: [];
        view('pos/billing', [
            'auth' => $auth, 'csrf' => Security::csrfToken(), 'caps' => $caps,
            'defaultType' => (($ph['business_type'] ?? 'retail') === 'distributor' && $caps['distributor']) ? 'distributor' : 'retail',
            'sellerState' => $ph['state_code'] ?? null,
            'canCreateSale' => $planLimits->hasFeature($pid, 'sales.create'),
            'flash' => $_SESSION['flash'] ?? null,
            'edit' => null,
            'print' => posPrintConfig($db, $pid, $caps),
            'profileGaps' => profileGaps($ph), 'isOwner' => $auth->hasRole('pharmacy_owner'),
        ]);
        unset($_SESSION['flash']);
        break;

    // ---- the classic session-cart editor no longer exists: an old bookmark lands on Sales History ----
    case $path === '/pos/edit':
        redirect('/sales');
        break;

    // ---- barcode lookup (JSON) — used by scanner/camera on any page ----
    case $path === '/api/barcode' && $method === 'GET':
        $ac->requireRole('pharmacy_owner', 'staff');
        $ac->requireArea('inventory');
        $pid = $ac->scopedPharmacyId();
        header('Content-Type: application/json');
        $code = trim($_GET['code'] ?? '');
        if ($code === '') { echo json_encode(['found'=>false, 'error'=>'No code']); break; }
        $medModel = new Medicine($db);
        $m = $medModel->findByBarcode($pid, $code);
        if (!$m) { echo json_encode(['found'=>false, 'code'=>$code]); break; }
        $stock = (new Inventory($db))->stockUnits($pid, (int)$m['id']);
        // Full record — used both by the fast POS lookup (id/name/stock/price)
        // and by the Add-Medicine / Receive-Stock barcode autofill, which
        // needs every field already on the `medicines` row so scanning an
        // existing product's barcode there can fill (or re-load) the form
        // instead of the pharmacist re-typing what's already on file.
        echo json_encode(['found'=>true, 'id'=>(int)$m['id'], 'name'=>$m['name'],
            'generic_name'=>$m['generic_name'], 'brand_name'=>$m['brand_name'], 'category'=>$m['category'],
            'barcode'=>$m['barcode'], 'custom_barcode'=>$m['custom_barcode'], 'manufacturer'=>$m['manufacturer'],
            'base_unit'=>$m['base_unit'], 'pack_unit'=>$m['pack_unit'], 'case_unit'=>$m['case_unit'],
            'units_per_pack'=>(int)$m['units_per_pack'], 'packs_per_case'=>(int)$m['packs_per_case'],
            'purchase_pack_price'=>(float)$m['purchase_pack_price'], 'sale_pack_price'=>(float)$m['sale_pack_price'],
            'gst_pct'=>(float)$m['gst_pct'], 'default_discount_pct'=>(float)$m['default_discount_pct'],
            'min_stock_units'=>(int)$m['min_stock_units'], 'description'=>$m['description'],
            'stock_units'=>$stock,
            'unit_price'=>(float)UnitEngine::unitPrice((float)$m['sale_pack_price'], (int)$m['units_per_pack'])]);
        break;

    // ---- Stage 8 (offline POS): fresh CSRF token before flushing the sync
    // queue. The session's token doesn't itself expire while the session is
    // alive, but a device can sit offline for hours; this doubles as a
    // lightweight "am I still logged in" probe — a session that's expired
    // or been logged out gets redirected to /login (like any other route),
    // which the fetch in offline-pos.js detects by content-type (not JSON)
    // rather than trying to sync under a dead session. ----
    case $path === '/api/csrf-token' && $method === 'GET':
        $ac->requireRole('pharmacy_owner', 'staff');
        header('Content-Type: application/json');
        echo json_encode(['csrf' => Security::csrfToken()]);
        break;

    // ---- Save a bill (online): same entry point the offline queue uses — see posSubmit() ----
    case $path === '/api/pos/checkout' && $method === 'POST':
        posSubmit($db, $ac, $planLimits, false);
        break;

    // ---- Flush ONE queued offline bill. The client calls this once per pending
    // record so a single bad/conflicting bill never blocks the rest of the queue
    // and every result is unambiguous. Enforces the 'billing.offline' entitlement
    // server-side (a hidden button is not a permission check). ----
    case $path === '/api/pos/sync' && $method === 'POST':
        posSubmit($db, $ac, $planLimits, true);
        break;

    // ---- Billing screen: live medicine search, each result carrying its sellable batches ----
    case $path === '/api/pos/search' && $method === 'GET':
        $ac->requireRole('pharmacy_owner', 'staff');
        $ac->requireArea('pos');
        $pid = $ac->scopedPharmacyId();
        if (!$planLimits->hasFeature($pid, 'sales.view')) { jsonOut(['results' => [], 'message' => featureUpgradeMessage()], 403); break; }
        $q = trim((string)($_GET['q'] ?? ''));
        if (isset($_GET['ids'])) {
            $rows = (new Medicine($db))->byIdsForBilling($pid, explode(',', (string)$_GET['ids']));
        } elseif ($q === '' || mb_strlen($q) > 80) {
            jsonOut(['results' => []]); break;
        } else {
            $rows = (new Medicine($db))->searchForBilling($pid, $q, 15);
        }
        $batchMap = (new Inventory($db))->sellableBatchesFor($pid, array_column($rows, 'id'));
        $out = array_map(fn($r) => posMedicinePayload($r, $batchMap[(int)$r['id']] ?? []), $rows);
        jsonOut(['results' => $out, 'count' => count($out)]);
        break;

    // ---- Offline prefetch: the whole sellable catalogue, one cursor page at a time ----
    // Gated by the same 'billing.offline' entitlement as queueing/syncing: a plan
    // without offline billing has no use for (and no right to) a bulk device copy.
    case $path === '/api/pos/catalog' && $method === 'GET':
        $ac->requireRole('pharmacy_owner', 'staff');
        $ac->requireArea('pos');
        $pid = $ac->scopedPharmacyId();
        if (!$planLimits->hasFeature($pid, 'sales.view') || !$planLimits->hasFeature($pid, 'billing.offline')) { jsonOut(['results' => [], 'next' => null], 403); break; }
        $limit = max(1, min(500, (int)($_GET['limit'] ?? 400)));
        $rows = (new Medicine($db))->catalogPage($pid, max(0, (int)($_GET['after'] ?? 0)), $limit);
        $batchMap = (new Inventory($db))->sellableBatchesFor($pid, array_column($rows, 'id'));
        jsonOut([
            'results' => array_map(fn($r) => posMedicinePayload($r, $batchMap[(int)$r['id']] ?? []), $rows),
            'next' => count($rows) === $limit ? (int)end($rows)['id'] : null,
        ]);
        break;

    // ---- Billing screen: fast customer lookup (name / phone / GSTIN) ----
    case $path === '/api/customers/search' && $method === 'GET':
        $ac->requireRole('pharmacy_owner', 'staff');
        $ac->requireArea('pos');
        $pid = $ac->scopedPharmacyId();
        $q = trim((string)($_GET['q'] ?? ''));
        jsonOut(['results' => mb_strlen($q) > 60 ? [] : (new Customer($db))->quickSearch($pid, $q, 8)]);
        break;

    // ---- Billing screen: add a customer without leaving the bill ----
    case $path === '/api/customers/quick' && $method === 'POST':
        $ac->requireRole('pharmacy_owner', 'staff');
        $ac->requireArea('pos');
        $pid = $ac->scopedPharmacyId();
        if (!Security::checkCsrf($_SERVER['HTTP_X_CSRF_TOKEN'] ?? null)) { jsonOut(['ok' => false, 'message' => 'Session expired — please reload the page.'], 419); break; }
        if ($blocked = posBlockedReason($ac, $db, $planLimits, $pid)) { jsonOut(['ok' => false, 'message' => $blocked]); break; }
        $in = json_decode(file_get_contents('php://input'), true);
        $custModel = new Customer($db);
        $name = trim((string)($in['name'] ?? ''));
        // A name OR a phone number is enough; every other detail is optional. (A customer row needs some
        // label, so a phone-only customer is named by their number.)
        if (!is_array($in) || ($name === '' && trim((string)($in['phone'] ?? '')) === '')) { jsonOut(['ok' => false, 'message' => 'Enter a name or a phone number.']); break; }
        if ($name === '') $name = trim((string)$in['phone']);
        try {
            // Same phone = same customer: hand back the existing profile instead of a duplicate.
            $existing = trim((string)($in['phone'] ?? '')) !== '' ? $custModel->findByPhone($pid, (string)$in['phone']) : null;
            $cid = $existing ? (int)$existing['id'] : $custModel->create($pid, [
                'name' => mb_substr($name, 0, 150), 'phone' => $in['phone'] ?? null,
                'address' => mb_substr(trim((string)($in['address'] ?? '')), 0, 500) ?: null,
                'gst_number' => $in['gst_number'] ?? null, 'state_code' => $in['state_code'] ?? '',
                'pin_code' => $in['pin_code'] ?? '', 'customer_type' => $in['customer_type'] ?? 'retail',
                'registration_number' => $in['registration_number'] ?? null,
            ]);
            $row = $custModel->find($pid, $cid);
            jsonOut(['ok' => true, 'existing' => (bool)$existing, 'customer' => [
                'id' => (int)$row['id'], 'name' => $row['name'], 'phone' => $row['phone'], 'address' => $row['address'],
                'gst_number' => $row['gst_number'], 'customer_type' => $row['customer_type'],
                'state_code' => $row['state_code'], 'pin_code' => $row['pin_code'], 'registration_number' => $row['registration_number'] ?? null,
            ]]);
        } catch (\Throwable $e) {
            jsonOut(['ok' => false, 'message' => $e instanceof \PDOException ? 'Could not save the customer right now.' : $e->getMessage()]);
        }
        break;

    // ---- Medicine MASTER CATALOG search (shared reference list, NOT stock) ----
    // Used to help fill in the Add Medicine form quickly, and as a
    // secondary "not in my inventory yet" helper on the billing screen.
    // This never returns pricing/stock — it holds no such data by design,
    // so it can never be used to sell something not actually in stock.
    case $path === '/api/medicine-master/search' && $method === 'GET':
        $ac->requireRole('pharmacy_owner', 'staff');
        $ac->requireArea('inventory');
        header('Content-Type: application/json');
        $q = trim($_GET['q'] ?? '');
        $mm = new MedicineMaster($db);
        if (isset($_GET['id'])) {
            // deep-link lookup by id (used when arriving from the POS "search
            // master database" helper) — returns a single record if found.
            $row = $mm->find((int)$_GET['id']);
            echo json_encode(['results' => $row ? [$row] : [], 'count' => $row ? 1 : 0]);
            break;
        }
        $rows = $q === '' ? [] : $mm->search($q, 15);
        $out = array_map(fn($r) => [
            'id' => (int)$r['id'], 'brand_name' => $r['brand_name'],
            'generic_name' => $r['generic_name'], 'manufacturer' => $r['manufacturer'],
            'strength' => $r['strength'], 'dosage_form' => $r['dosage_form'],
            'pack_size' => $r['pack_size'],
        ], $rows);
        echo json_encode(['results' => $out, 'count' => count($out)]);
        break;

    // ---- super-admin: medicine master catalog management (view + import) ----
    case $path === '/admin/medicine-master' && $method === 'GET':
        $ac->requireRole('super_admin');
        $mm = new MedicineMaster($db);
        $mmSearch = trim($_GET['q'] ?? '');
        $mmPage = max(1, (int)($_GET['page'] ?? 1));
        $mmList = $mm->paginated($mmSearch, $mmPage, 50);
        // paginated() already counts all rows when there's no search filter,
        // so reuse that instead of running COUNT(*) twice.
        $mmTotal = $mmSearch === '' ? $mmList['total'] : $mm->count();
        view('admin/medicine_master', [
            'auth' => $auth, 'csrf' => Security::csrfToken(),
            'total' => $mmTotal,
            'rows' => $mmList['rows'],
            'page' => $mmList['page'],
            'pages' => $mmList['pages'],
            'listTotal' => $mmList['total'],
            'search' => $mmSearch,
            'flash' => $_SESSION['flash'] ?? null,
        ]);
        unset($_SESSION['flash']);
        break;

    // ---- super-admin: permanently delete one medicine from the master catalog ----
    case $path === '/admin/medicine-master/delete' && $method === 'POST':
        $ac->requireRole('super_admin');
        if (!Security::checkCsrf($_POST['_csrf'] ?? null)) { http_response_code(419); echo 'Session expired.'; break; }
        $mm = new MedicineMaster($db);
        $mmId = (int)($_POST['id'] ?? 0);
        try {
            $mm->delete($mmId);
            logActivity($db, $_SESSION['user_id'], null, 'medicine_master_delete', 'Deleted master medicine #' . $mmId);
            $_SESSION['flash'] = ['type' => 'success', 'msg' => 'Medicine deleted from the master database.'];
        } catch (\Throwable $e) {
            $_SESSION['flash'] = ['type' => 'error', 'msg' => $e->getMessage()];
        }
        redirect('/admin/medicine-master');
        break;

    // ---- super-admin: bulk-import medicines into the master catalog via CSV ----
    case $path === '/admin/medicine-master/import' && $method === 'POST':
        $ac->requireRole('super_admin');
        if (!Security::checkCsrf($_POST['_csrf'] ?? null)) { http_response_code(419); echo 'Session expired.'; break; }
        $mm = new MedicineMaster($db);
        if (empty($_FILES['csv']) || $_FILES['csv']['error'] !== UPLOAD_ERR_OK) {
            $_SESSION['flash'] = ['type' => 'error', 'msg' => 'Please choose a CSV file to upload.'];
            redirect('/admin/medicine-master');
            break;
        }
        $handle = fopen($_FILES['csv']['tmp_name'], 'r');
        if (!$handle) {
            $_SESSION['flash'] = ['type' => 'error', 'msg' => 'Could not read the uploaded file.'];
            redirect('/admin/medicine-master');
            break;
        }
        $header = fgetcsv($handle);
        if (!$header) {
            fclose($handle);
            $_SESSION['flash'] = ['type' => 'error', 'msg' => 'The CSV file appears to be empty.'];
            redirect('/admin/medicine-master');
            break;
        }
        // Match columns by header NAME (order-independent), matching common
        // export formats: brand_name, generic_name, manufacturer, strength,
        // dosage_form, pack_size. Unknown extra columns are simply ignored.
        $header = array_map(fn($h) => strtolower(trim((string)$h)), $header);
        $colIndex = array_flip($header);
        $rows = [];
        // Circuit breaker against an unbounded in-memory array from a huge/
        // malformed file (this is the global reference catalog, so the cap
        // is generous, but still bounded).
        $maxImportRows = 100000;
        while (($line = fgetcsv($handle)) !== false) {
            if (count($rows) >= $maxImportRows) {
                fclose($handle);
                $_SESSION['flash'] = ['type' => 'error', 'msg' => "That file has more than $maxImportRows rows. Please split it into smaller files."];
                redirect('/admin/medicine-master');
            }
            $get = fn($col) => isset($colIndex[$col]) ? ($line[$colIndex[$col]] ?? '') : '';
            $rows[] = [
                'brand_name' => $get('brand_name'), 'generic_name' => $get('generic_name'),
                'manufacturer' => $get('manufacturer'), 'strength' => $get('strength'),
                'dosage_form' => $get('dosage_form'), 'pack_size' => $get('pack_size'),
            ];
        }
        fclose($handle);
        try {
            $result = $mm->bulkImport($rows, 'import');
            logActivity($db, $_SESSION['user_id'] ?? null, null, 'medicine_master_import',
                'Imported ' . $result['inserted'] . ' medicines (' . $result['skipped'] . ' skipped)');
            $_SESSION['flash'] = ['type' => 'success',
                'msg' => 'Imported ' . $result['inserted'] . ' medicines. ' .
                         ($result['skipped'] > 0 ? $result['skipped'] . ' rows skipped (missing brand name).' : '')];
        } catch (\Throwable $e) {
            $_SESSION['flash'] = ['type' => 'error', 'msg' => 'Import failed: ' . $e->getMessage()];
        }
        redirect('/admin/medicine-master');
        break;

    // ---- POS: receipt / invoice view ----
    // ---- sales / invoice history (owner + staff with POS) ----
    case $path === '/sales':
        $ac->requireRole('pharmacy_owner', 'staff');
        $ac->requireArea('pos');
        $pid = $ac->scopedPharmacyId();
        if (!$planLimits->hasFeature($pid, 'sales.view')) {
            $_SESSION['flash'] = ['type' => 'error', 'msg' => featureUpgradeMessage()];
            redirect('/dashboard');
        }
        $invModel = new Inventory($db);
        $saleModel = new Sale($db, $invModel);
        $filters = [
            'q'    => trim($_GET['q'] ?? ''),
            'from' => trim($_GET['from'] ?? ''),
            'to'   => trim($_GET['to'] ?? ''),
            'flag' => in_array($_GET['flag'] ?? '', ['due', 'returned', 'void'], true) ? $_GET['flag'] : '',
        ];
        $page = max(1, (int)($_GET['page'] ?? 1));
        $result = $saleModel->history($pid, $filters, $page, 25);
        $sumTotal = $saleModel->historyTotal($pid, $filters);
        view('sales/index', ['auth'=>$auth, 'result'=>$result, 'filters'=>$filters,
            'sumTotal'=>$sumTotal, 'canEditInvoice'=>$ac->canAccessArea('invoice_edit'), 'canReturn'=>$ac->canAccessArea('sale_return'),
            'print'=>posPrintConfig($db, $pid, $planLimits->billingCapabilities($pid)), 'flash'=>$_SESSION['flash'] ?? null]);
        unset($_SESSION['flash']);
        break;

    case $path === '/pos/receipt':
        $ac->requireRole('pharmacy_owner', 'staff');
        $ac->requireArea('pos');
        $pid = $ac->scopedPharmacyId();
        $invModel = new Inventory($db);
        $saleModel = new Sale($db, $invModel);
        $sale = $saleModel->find($pid, (int)($_GET['id'] ?? 0));
        if (!$sale) { http_response_code(404); view('layouts/404'); break; }
        // pharmacy details for the header
        $ph = $db->prepare('SELECT * FROM pharmacies WHERE id = :id');
        $ph->execute(['id' => $pid]);
        $pharmacy = $ph->fetch();
        $prescModel = new Prescription($db, PRESCRIPTION_DIR);
        // Build WhatsApp share link: invoice details + public PDF link.
        // Admin-controlled — see /admin/features ('billing.whatsapp_share')
        // and /admin/plan-features. No plan assigned = on (legacy default).
        $canWhatsApp = $planLimits->hasFeature($pid, 'billing.whatsapp_share');
        $waLink = null;
        $waPdfUrl = null; // authenticated PDF endpoint — used by the receipt page's own
                          // (logged-in) browser to fetch the bytes for a direct file share
        $waShareText = null; // message used when the PDF itself is attached to the share
        if ($canWhatsApp) {
            $baseUrl = rtrim($config['app']['base_url'] ?? '', '/');
            // Public, login-free link (signed — no session required) so a
            // customer opening it from WhatsApp actually sees their invoice
            // instead of being bounced to the staff login page. Used as the
            // text-message fallback when direct file sharing isn't supported
            // by the browser/device.
            $publicToken = Security::sign($pid . ':' . $sale['id'], $config['app']['key']);
            $publicPath = '/invoice/public?id=' . (int)$sale['id'] . '&token=' . $publicToken;
            $invoiceUrl = $baseUrl !== '' ? $baseUrl . $publicPath : $publicPath;
            $waMessage = WhatsApp::invoiceMessage($sale, $pharmacy['name'] ?? 'Pharmacy', $invoiceUrl);
            $waLink = WhatsApp::link($sale['customer_phone'] ?? null, $waMessage);
            $waPdfUrl = '/pos/invoice?id=' . (int)$sale['id'];
            $waShareText = WhatsApp::invoiceMessage($sale, $pharmacy['name'] ?? 'Pharmacy');
        }
        // Platform branding/contact shown on the invoice header/footer —
        // same config source as the /subscription "contact support" links.
        $invPlatformEmail = $config['support']['email'] ?? '';
        $invPlatformPhone = !empty($config['support']['whatsapp']) ? '+' . $config['support']['whatsapp'] : '';
        $rcCaps = $planLimits->billingCapabilities($pid);
        view('pos/receipt', ['auth'=>$auth, 'sale'=>$sale, 'pharmacy'=>$pharmacy,
            'prescriptions'=>$prescModel->forSale($pid, (int)$sale['id']),
            'canWhatsApp'=>$canWhatsApp, 'waLink'=>$waLink,
            'waPdfUrl'=>$waPdfUrl, 'waShareText'=>$waShareText,
            'appName'=>$config['app']['name'] ?? 'JentricPharma',
            'supEmail'=>$invPlatformEmail, 'supPhone'=>$invPlatformPhone, 'caps'=>$rcCaps,
            'canEditInvoice'=>$ac->canAccessArea('invoice_edit'), 'canReturn'=>$ac->canAccessArea('sale_return'),
            'returns'=>(new SaleReturn($db, $invModel))->forSale($pid, (int)$sale['id']),
            'editHistory'=>$saleModel->editHistory($pid, (int)$sale['id']),
            'print'=>posPrintConfig($db, $pid, $rcCaps), 'flash'=>$_SESSION['flash'] ?? null]);
        unset($_SESSION['flash']);
        break;

    // ---- POS: print page (A4 / thermal 80mm / thermal 58mm) — browser print dialog, tenant-scoped, entitlement-checked ----
    case $path === '/pos/print':
        $ac->requireRole('pharmacy_owner', 'staff');
        $ac->requireArea('pos');
        $pid = $ac->scopedPharmacyId();
        $sale = (new Sale($db, new Inventory($db)))->find($pid, (int)($_GET['id'] ?? 0));
        if (!$sale) { http_response_code(404); view('layouts/404'); break; }
        $format = (string)($_GET['format'] ?? 'auto');
        if ($format === 'auto') { // the pharmacy's saved printer settings decide (plan-aware)
            $format = PrintSettings::resolve((new PrintSettings($db))->get($pid), (string)($sale['billing_type'] ?? 'retail'), $planLimits->billingCapabilities($pid))['format'];
        }
        if ($format === 'std') { // the standard invoice page, printed on A4 paper — available to every plan
            redirect('/pos/receipt?id=' . (int)$sale['id'] . (!empty($_GET['autoprint']) ? '&autoprint=1' : ''));
        }
        if (!in_array($format, ['a4', '80', '58'], true)) { http_response_code(400); echo 'Unknown print format.'; break; }
        $isDistSale = ($sale['billing_type'] ?? 'retail') === 'distributor';
        $allowed = $format === 'a4' ? ($isDistSale || $planLimits->hasFeature($pid, 'invoice.a4')) : $planLimits->hasFeature($pid, 'invoice.thermal');
        if (!$allowed) { http_response_code(403); echo featureUpgradeMessage(); break; }
        $ph = $db->prepare('SELECT * FROM pharmacies WHERE id = :id');
        $ph->execute(['id' => $pid]);
        view('pos/print', [
            'd' => InvoiceData::build($sale, $ph->fetch() ?: [], ['name' => $config['app']['name'] ?? 'JentricPharma']),
            'format' => $format, 'autoprint' => !empty($_GET['autoprint']),
        ]);
        break;

    // ---- POS: invoice PDF download (staff/owner, logged in) ----
    case $path === '/pos/invoice':
        $ac->requireRole('pharmacy_owner', 'staff');
        $ac->requireArea('pos');
        $pid = $ac->scopedPharmacyId();
        $invModel = new Inventory($db);
        $saleModel = new Sale($db, $invModel);
        $sale = $saleModel->find($pid, (int)($_GET['id'] ?? 0));
        if (!$sale) { http_response_code(404); view('layouts/404'); break; }
        $ph = $db->prepare('SELECT * FROM pharmacies WHERE id = :id');
        $ph->execute(['id' => $pid]);
        $pharmacy = $ph->fetch() ?: [];
        $platformInfo = [
            'name' => $config['app']['name'] ?? 'JentricPharma',
            'support_email' => $config['support']['email'] ?? '',
            'support_phone' => !empty($config['support']['whatsapp']) ? '+' . $config['support']['whatsapp'] : '',
        ];
        // ?format=a4 (older links / bookmarks) is accepted and ignored: there is one invoice PDF layout.
        $pdfBytes = invoicePdfBytes($sale, $pharmacy, $platformInfo);
        $filename = 'Invoice-' . preg_replace('/[^A-Za-z0-9\-]/', '', $sale['invoice_no']) . '.pdf';
        // 'inline' lets it preview in-browser; the link uses download attr for saving
        header('Content-Type: application/pdf');
        header('Content-Disposition: inline; filename="' . $filename . '"');
        header('Content-Length: ' . strlen($pdfBytes));
        header('Cache-Control: private, max-age=0, must-revalidate');
        echo $pdfBytes;
        break;

    // ---- Invoice PDF: public, login-free (signed link shared with the
    // customer over WhatsApp) — no requireRole/requireArea, deliberately.
    // The sale's own pharmacy_id is looked up first so the signature can be
    // checked before anything is disclosed; an invalid/missing/mismatched
    // token behaves exactly like a 404, never revealing whether the sale id
    // exists. ----
    case $path === '/invoice/public':
        $saleId = (int)($_GET['id'] ?? 0);
        $token = $_GET['token'] ?? '';
        $owner = $saleId > 0
            ? $db->prepare('SELECT pharmacy_id FROM sales WHERE id = :id LIMIT 1')
            : null;
        $ownerPid = null;
        if ($owner) {
            $owner->execute(['id' => $saleId]);
            $row = $owner->fetch();
            $ownerPid = $row ? (int)$row['pharmacy_id'] : null;
        }
        if (!$ownerPid || !Security::verifySignature($ownerPid . ':' . $saleId, $token, $config['app']['key'])) {
            http_response_code(404); view('layouts/404'); break;
        }
        $invModel = new Inventory($db);
        $saleModel = new Sale($db, $invModel);
        $sale = $saleModel->find($ownerPid, $saleId);
        if (!$sale) { http_response_code(404); view('layouts/404'); break; }
        $ph = $db->prepare('SELECT * FROM pharmacies WHERE id = :id');
        $ph->execute(['id' => $ownerPid]);
        $pharmacy = $ph->fetch() ?: [];
        $platformInfo = [
            'name' => $config['app']['name'] ?? 'JentricPharma',
            'support_email' => $config['support']['email'] ?? '',
            'support_phone' => !empty($config['support']['whatsapp']) ? '+' . $config['support']['whatsapp'] : '',
        ];
        $pdfBytes = invoicePdfBytes($sale, $pharmacy, $platformInfo);
        $filename = 'Invoice-' . preg_replace('/[^A-Za-z0-9\-]/', '', $sale['invoice_no']) . '.pdf';
        header('Content-Type: application/pdf');
        header('Content-Disposition: inline; filename="' . $filename . '"');
        header('Content-Length: ' . strlen($pdfBytes));
        header('Cache-Control: private, max-age=0, must-revalidate');
        echo $pdfBytes;
        break;

    // ---- POS: void a completed sale (reverses its stock deduction) ----
    // Owner-only: a financial correction, same trust level as staff
    // management/certificate uploads, not a POS-billing action. Not
    // feature/subscription-gated — like /staff/status, an owner must always
    // be able to correct a mis-rung sale regardless of plan/subscription
    // state, and this reverses a mistake rather than consuming new capacity.
    case $path === '/sales/void' && $method === 'POST':
        $ac->requireRole('pharmacy_owner');
        $pid = $ac->scopedPharmacyId();
        if (!Security::checkCsrf($_POST['_csrf'] ?? null)) { http_response_code(419); echo 'Session expired.'; break; }
        $invModel = new Inventory($db);
        $saleModel = new Sale($db, $invModel);
        $saleId = (int)($_POST['id'] ?? 0);
        try {
            $saleModel->voidSale($pid, $saleId, (int)$_SESSION['user_id'], trim($_POST['note'] ?? '') ?: null);
            logActivity($db, $_SESSION['user_id'], $pid, 'sale_void', 'Sale #' . $saleId);
            TaxAuditLog::record($db, 'sale_void', $pid, $_SESSION['user_id'], 'sales', $saleId,
                ['status' => 'completed'], ['status' => 'void'], trim($_POST['note'] ?? ''));
            $_SESSION['flash'] = ['type' => 'success', 'msg' => 'Sale voided and stock restored.'];
        } catch (\Throwable $e) {
            $_SESSION['flash'] = ['type' => 'error', 'msg' => $e->getMessage()];
        }
        // 'back' only ever comes from the two forms above (both same-origin,
        // hardcoded values) — still constrained to a same-site relative path
        // (single leading slash, not '//...') rather than trusted as-is, so
        // a POST crafted outside those forms can never turn this into an
        // open redirect.
        $back = (string)($_POST['back'] ?? '/sales');
        redirect((str_starts_with($back, '/') && !str_starts_with($back, '//')) ? $back : '/sales');
        break;

    // ---- Invoice edit: the SAME billing screen, opened on an existing invoice ----
    // Retail and distributor invoices alike. The screen loads the invoice's lines/customer/payment into the
    // familiar client-side bill (see PosEditState) and saves through POST /api/pos/edit, which reconciles
    // stock and writes an audit snapshot atomically (Sale::editSale()). Nothing here mutates anything.
    case $path === '/sales/edit' && $method === 'GET':
        $ac->requireRole('pharmacy_owner', 'staff');
        $ac->requireArea('invoice_edit');
        $pid = $ac->scopedPharmacyId();
        $ac->requireActiveSubscription($db);
        if (!$planLimits->hasFeature($pid, 'sales.view')) {
            $_SESSION['flash'] = ['type' => 'error', 'msg' => featureUpgradeMessage()];
            redirect('/dashboard');
        }
        $id = (int)($_GET['id'] ?? 0);
        $invModel = new Inventory($db);
        $saleModel = new Sale($db, $invModel);
        $sale = $saleModel->find($pid, $id);
        if (!$sale) { $_SESSION['flash'] = ['type'=>'error','msg'=>'Invoice not found.']; redirect('/sales'); }
        if ($sale['status'] !== 'completed') {
            $_SESSION['flash'] = ['type'=>'error','msg'=>'Only a completed invoice can be edited.'];
            redirect('/pos/receipt?id=' . $id);
        }
        if (($sale['return_status'] ?? 'none') !== 'none') {
            $_SESSION['flash'] = ['type'=>'error','msg'=>'This invoice has returns against it, so it can no longer be edited. Record a further return, or bill the customer again.'];
            redirect('/pos/receipt?id=' . $id);
        }
        $caps = $planLimits->billingCapabilities($pid);
        if (($sale['billing_type'] ?? 'retail') === 'distributor' && !$caps['distributor']) {
            $_SESSION['flash'] = ['type'=>'error','msg'=>'Distributor billing is not included in your current plan, so this invoice cannot be edited.'];
            redirect('/pos/receipt?id=' . $id);
        }
        $phStmt = $db->prepare('SELECT name, state_code, business_type, address, phone FROM pharmacies WHERE id = :id LIMIT 1');
        $phStmt->execute(['id' => $pid]);
        $ph = $phStmt->fetch() ?: [];
        $editState = PosEditState::build($db, $pid, $sale, $invModel, new Medicine($db));
        view('pos/billing', [
            'auth' => $auth, 'csrf' => Security::csrfToken(), 'caps' => $caps,
            'defaultType' => $editState['bill']['billingType'], 'sellerState' => $ph['state_code'] ?? null,
            'canCreateSale' => true, 'flash' => $_SESSION['flash'] ?? null,
            'edit' => $editState,
            'print' => posPrintConfig($db, $pid, $caps),
            'profileGaps' => [], 'isOwner' => $auth->hasRole('pharmacy_owner'),
        ]);
        unset($_SESSION['flash']);
        break;

    // ---- Invoice edit: save (JSON). Same validation as a new bill (OfflineSync::prepareBill), plus the invoice's own rules. ----
    case $path === '/api/pos/edit' && $method === 'POST':
        $ac->requireRole('pharmacy_owner', 'staff');
        $ac->requireArea('invoice_edit');
        $pid = $ac->scopedPharmacyId();
        if (!Security::checkCsrf($_SERVER['HTTP_X_CSRF_TOKEN'] ?? null)) { jsonOut(['ok' => false, 'kind' => 'auth', 'message' => 'Session expired — please reload the page.'], 419); break; }
        if ($blocked = posBlockedReason($ac, $db, $planLimits, $pid)) { jsonOut(['ok' => false, 'kind' => 'entitlement', 'message' => $blocked]); break; }
        $payload = json_decode(file_get_contents('php://input'), true);
        if (!is_array($payload)) { jsonOut(['ok' => false, 'kind' => 'validation', 'message' => 'Malformed request.'], 400); break; }
        $editId = (int)($_GET['id'] ?? 0);
        $result = OfflineSync::editOne($db, new Sale($db, new Inventory($db)), $planLimits, $pid, (int)$_SESSION['user_id'], $editId, $payload);
        if (!empty($result['ok']) && empty($result['already_processed'])) {
            logActivity($db, $_SESSION['user_id'], $pid, 'sale_edit',
                'Invoice ' . $result['invoice_no'] . ' edited (edit #' . ($result['edit_no'] ?? '?') . '): ₹' . $result['previous_total'] . ' -> ₹' . $result['grand_total']);
            TaxAuditLog::record($db, 'sale_edit', $pid, $_SESSION['user_id'], 'sales', $editId,
                ['grand_total' => $result['previous_total']], ['grand_total' => $result['grand_total'], 'edit_no' => $result['edit_no'] ?? null], 'Invoice edited');
        }
        jsonOut($result);
        break;

    // ---- Sales return: the form (what was sold, what has come back, what can still go back) ----
    case $path === '/sales/return' && $method === 'GET':
        $ac->requireRole('pharmacy_owner', 'staff');
        $ac->requireArea('sale_return');
        $pid = $ac->scopedPharmacyId();
        $ac->requireActiveSubscription($db);
        returnFormView($db, $auth, $pid, (int)($_GET['id'] ?? 0));
        break;

    // ---- Sales return: record it (a credit note). Everything is decided server-side by SaleReturn::create(). ----
    case $path === '/sales/return' && $method === 'POST':
        $ac->requireRole('pharmacy_owner', 'staff');
        $ac->requireArea('sale_return');
        $pid = $ac->scopedPharmacyId();
        $ac->requireActiveSubscription($db);
        if (!Security::checkCsrf($_POST['_csrf'] ?? null)) { http_response_code(419); echo 'Session expired.'; break; }
        $saleId = (int)($_POST['sale_id'] ?? 0);
        $lines = [];
        foreach ((array)($_POST['q'] ?? []) as $itemId => $byBatch) {
            foreach ((array)$byBatch as $batchKey => $qty) {
                $act = $_POST['act'][$itemId][$batchKey] ?? '';
                $lines[] = [
                    'sale_item_id' => (int)$itemId, 'batch_id' => ((int)$batchKey) ?: null,
                    'qty_units' => is_scalar($qty) ? $qty : 0, 'stock_action' => in_array($act, ['restock', 'discard'], true) ? $act : null,
                ];
            }
        }
        $rk = (string)($_POST['return_key'] ?? '');
        $retModel = new SaleReturn($db, new Inventory($db));
        try {
            $res = $retModel->create($pid, $saleId, $lines, [
                'reason_code' => (string)($_POST['reason_code'] ?? ''), 'reason_note' => (string)($_POST['reason_note'] ?? ''),
                'refund_method' => (string)($_POST['refund_method'] ?? 'cash'), 'refund_reference' => (string)($_POST['refund_reference'] ?? ''),
                'user_id' => (int)$_SESSION['user_id'],
                'idempotency_key' => preg_match('/^[A-Za-z0-9_-]{8,56}$/', $rk) ? 'ret_' . $rk : '',
            ]);
            if (empty($res['already_processed'])) {
                logActivity($db, $_SESSION['user_id'], $pid, 'sale_return', 'Credit note ' . $res['return_no'] . ' against ' . $res['invoice_no'] . ': ₹' . $res['refund_total']);
                TaxAuditLog::record($db, 'sale_return', $pid, $_SESSION['user_id'], 'sale_returns', $res['id'], null,
                    ['return_no' => $res['return_no'], 'invoice_no' => $res['invoice_no'], 'refund_total' => $res['refund_total'], 'gst_reversed' => $res['gst_total']],
                    (string)($_POST['reason_code'] ?? ''));
            }
            $_SESSION['flash'] = ['type' => 'success', 'msg' => 'Return recorded as credit note ' . $res['return_no'] . '.'];
            redirect('/returns/view?id=' . (int)$res['id']);
        } catch (\PDOException $e) {
            error_log('Return DB error: ' . $e->getMessage());
            returnFormView($db, $auth, $pid, $saleId, $_POST, 'The server was busy and could not record the return. Nothing was changed — please try again.');
        } catch (\Throwable $e) {
            returnFormView($db, $auth, $pid, $saleId, $_POST, $e->getMessage());
        }
        break;

    // ---- Return history ----
    case $path === '/returns':
        $ac->requireRole('pharmacy_owner', 'staff');
        $ac->requireArea('pos');
        $pid = $ac->scopedPharmacyId();
        $filters = ['q' => trim((string)($_GET['q'] ?? '')), 'from' => trim((string)($_GET['from'] ?? '')), 'to' => trim((string)($_GET['to'] ?? ''))];
        // "Find the invoice to return": search by invoice no / customer name / phone. An EXACT invoice number that can be
        // returned goes straight to its return form — type it, press Enter, you are there.
        $find = trim((string)($_GET['find'] ?? ''));
        $found = null;
        $canReturn = $ac->canAccessArea('sale_return');
        if ($find !== '' && mb_strlen($find) <= 60) {
            $found = (new Sale($db, new Inventory($db)))->history($pid, ['q' => $find], 1, 8)['rows'];
            if ($canReturn && count($found) === 1 && strcasecmp($found[0]['invoice_no'], $find) === 0
                && $found[0]['status'] === 'completed' && $found[0]['return_status'] !== 'full') {
                redirect('/sales/return?id=' . (int)$found[0]['id']);
            }
        }
        view('returns/index', [
            'auth' => $auth, 'filters' => $filters, 'find' => $find, 'found' => $found, 'canReturn' => $canReturn,
            'result' => (new SaleReturn($db, new Inventory($db)))->history($pid, $filters, max(1, (int)($_GET['page'] ?? 1)), 25),
        ]);
        break;

    // ---- One credit note ----
    case $path === '/returns/view':
        $ac->requireRole('pharmacy_owner', 'staff');
        $ac->requireArea('pos');
        $pid = $ac->scopedPharmacyId();
        $ret = (new SaleReturn($db, new Inventory($db)))->find($pid, (int)($_GET['id'] ?? 0));
        if (!$ret) { http_response_code(404); view('layouts/404'); break; }
        $caps = $planLimits->billingCapabilities($pid);
        view('returns/view', [
            'auth' => $auth, 'ret' => $ret, 'print' => posPrintConfig($db, $pid, $caps), 'caps' => $caps,
            'flash' => $_SESSION['flash'] ?? null,
        ]);
        unset($_SESSION['flash']);
        break;

    // ---- A credit note on paper: same A4 / 80 mm / 58 mm templates as an invoice (browser print dialog) ----
    case $path === '/returns/print':
        $ac->requireRole('pharmacy_owner', 'staff');
        $ac->requireArea('pos');
        $pid = $ac->scopedPharmacyId();
        $saleModel = new Sale($db, new Inventory($db));
        $ret = (new SaleReturn($db, new Inventory($db)))->find($pid, (int)($_GET['id'] ?? 0));
        $sale = $ret ? $saleModel->find($pid, (int)$ret['sale_id']) : null;
        if (!$ret || !$sale) { http_response_code(404); view('layouts/404'); break; }
        $caps = $planLimits->billingCapabilities($pid);
        $format = (string)($_GET['format'] ?? 'auto');
        if ($format === 'auto') {
            $format = PrintSettings::resolve((new PrintSettings($db))->get($pid), (string)$ret['billing_type'], $caps)['format'];
        }
        if ($format === 'std') $format = 'a4'; // a credit note has one A4 layout; "standard" means A4 paper
        if (!in_array($format, ['a4', '80', '58'], true)) { http_response_code(400); echo 'Unknown print format.'; break; }
        if ($format !== 'a4' && !$caps['thermal']) { http_response_code(403); echo featureUpgradeMessage(); break; }
        $ph = $db->prepare('SELECT * FROM pharmacies WHERE id = :id');
        $ph->execute(['id' => $pid]);
        view('pos/print', [
            'd' => InvoiceData::buildCreditNote($ret, $sale, $ph->fetch() ?: [], ['name' => $config['app']['name'] ?? 'JentricPharma']),
            'format' => $format, 'autoprint' => !empty($_GET['autoprint']),
        ]);
        break;

    // ---- Printer settings: configure once, used automatically ----
    case $path === '/settings/printing' && $method === 'GET':
        $ac->requireRole('pharmacy_owner', 'staff');
        $ac->requireArea('pos');
        $pid = $ac->scopedPharmacyId();
        $caps = $planLimits->billingCapabilities($pid);
        $settings = (new PrintSettings($db))->get($pid);
        $ph = $db->prepare('SELECT business_type FROM pharmacies WHERE id = :id');
        $ph->execute(['id' => $pid]);
        view('settings/printing', [
            'auth' => $auth, 'csrf' => Security::csrfToken(), 'settings' => $settings, 'caps' => $caps,
            'resolved' => PrintSettings::resolveAll($settings, $caps), 'isOwner' => $auth->hasRole('pharmacy_owner'),
            'businessType' => (string)$ph->fetchColumn(), 'flash' => $_SESSION['flash'] ?? null,
        ]);
        unset($_SESSION['flash']);
        break;

    case $path === '/settings/printing/save' && $method === 'POST':
        $ac->requireRole('pharmacy_owner'); // the pharmacy-wide default is the owner's call; staff can still override on their own device
        $pid = $ac->scopedPharmacyId();
        if (!Security::checkCsrf($_POST['_csrf'] ?? null)) { http_response_code(419); echo 'Session expired.'; break; }
        try {
            $saved = (new PrintSettings($db))->save($pid, $_POST, (int)$_SESSION['user_id']);
            logActivity($db, $_SESSION['user_id'], $pid, 'print_settings_update', 'Printing: ' . $saved['mode'] . ', thermal ' . $saved['thermal_paper'] . 'mm, retail ' . $saved['retail_format'] . ', distributor ' . $saved['distributor_format']);
            $_SESSION['flash'] = ['type' => 'success', 'msg' => 'Printer settings saved. They are used automatically from now on.'];
        } catch (\Throwable $e) {
            $_SESSION['flash'] = ['type' => 'error', 'msg' => $e->getMessage()];
        }
        redirect('/settings/printing');
        break;

    // ---- Test print: a sample invoice through the real templates (nothing is saved) ----
    case $path === '/settings/printing/test' && $method === 'GET':
        $ac->requireRole('pharmacy_owner', 'staff');
        $ac->requireArea('pos');
        $pid = $ac->scopedPharmacyId();
        $caps = $planLimits->billingCapabilities($pid);
        $format = (string)($_GET['format'] ?? 'a4');
        if ($format === 'std') $format = 'a4';
        if (!in_array($format, ['a4', '80', '58'], true)) { http_response_code(400); echo 'Unknown print format.'; break; }
        if ($format !== 'a4' && !$caps['thermal']) { http_response_code(403); echo featureUpgradeMessage(); break; }
        $type = ($_GET['type'] ?? 'retail') === 'distributor' ? 'distributor' : 'retail';
        $ph = $db->prepare('SELECT * FROM pharmacies WHERE id = :id');
        $ph->execute(['id' => $pid]);
        $pharmacyRow = $ph->fetch() ?: [];
        $d = InvoiceData::build(PrintSample::sale($pharmacyRow, $type), $pharmacyRow, ['name' => $config['app']['name'] ?? 'JentricPharma']);
        $d['is_test'] = true;
        view('pos/print', ['d' => $d, 'format' => $format, 'autoprint' => !empty($_GET['autoprint'])]);
        break;

    // ---- customers: list ----
    case $path === '/customers':
        $ac->requireRole('pharmacy_owner', 'staff');
        $ac->requireArea('pos');
        $pid = $ac->scopedPharmacyId();
        $custModel = new Customer($db);
        $search = trim($_GET['q'] ?? '');
        $page = max(1, (int)($_GET['page'] ?? 1));
        $result = $custModel->paginated($pid, $search, $page, 50);
        view('customers/index', ['auth'=>$auth, 'result'=>$result, 'search'=>$search]);
        break;

    // ---- customers: new/edit form ----
    case $path === '/customers/form':
        $ac->requireRole('pharmacy_owner', 'staff');
        $ac->requireArea('pos');
        $pid = $ac->scopedPharmacyId();
        $custModel = new Customer($db);
        $editing = null;
        if (!empty($_GET['id'])) {
            $editing = $custModel->find($pid, (int)$_GET['id']);
            if (!$editing) { http_response_code(404); view('layouts/404'); break; }
        }
        view('customers/form', ['auth'=>$auth, 'editing'=>$editing, 'csrf'=>Security::csrfToken(), 'error'=>null]);
        break;

    // ---- customers: save ----
    case $path === '/customers/save' && $method === 'POST':
        $ac->requireRole('pharmacy_owner', 'staff');
        $ac->requireArea('pos');
        $pid = $ac->scopedPharmacyId();
        $ac->requireActiveSubscription($db); // blocked (read-only) if subscription expired
        if (!Security::checkCsrf($_POST['_csrf'] ?? null)) { http_response_code(419); echo 'Session expired.'; break; }
        $custModel = new Customer($db);
        // A name OR a phone number is enough; everything else is optional (a phone-only customer is named by the number).
        if (trim($_POST['name'] ?? '') === '' && trim($_POST['phone'] ?? '') === '') {
            view('customers/form', ['auth'=>$auth, 'editing'=>$_POST, 'csrf'=>Security::csrfToken(), 'error'=>'Enter a name or a phone number.']);
            break;
        }
        if (trim($_POST['name'] ?? '') === '') $_POST['name'] = trim($_POST['phone']);
        try {
            if (!empty($_POST['id'])) {
                $custModel->update($pid, (int)$_POST['id'], $_POST);
            } else {
                $custModel->create($pid, $_POST);
            }
        } catch (\Throwable $e) {
            view('customers/form', ['auth'=>$auth, 'editing'=>$_POST, 'csrf'=>Security::csrfToken(), 'error'=>$e->getMessage()]);
            break;
        }
        redirect('/customers');
        break;

    // ---- customers: delete (archive; past sales are kept, link set to NULL) ----
    case $path === '/customers/delete' && $method === 'POST':
        $ac->requireRole('pharmacy_owner', 'staff');
        $ac->requireArea('pos');
        $pid = $ac->scopedPharmacyId();
        $ac->requireActiveSubscription($db); // blocked (read-only) if subscription expired
        if (!Security::checkCsrf($_POST['_csrf'] ?? null)) { http_response_code(419); echo 'Session expired.'; break; }
        $custModel = new Customer($db);
        $cidDel = (int)($_POST['id'] ?? 0);
        if ($custModel->archive($pid, $cidDel)) {
            logActivity($db, $_SESSION['user_id'], $pid, 'customer_delete', 'Archived customer #' . $cidDel);
            $_SESSION['flash'] = ['type'=>'success', 'msg'=>'Customer removed.'];
        } else {
            $_SESSION['flash'] = ['type'=>'error', 'msg'=>'Could not remove that customer.'];
        }
        redirect('/customers');
        break;

    // ---- customers: detail + purchase history ----
    case $path === '/customers/view':
        $ac->requireRole('pharmacy_owner', 'staff');
        $ac->requireArea('pos');
        $pid = $ac->scopedPharmacyId();
        $custModel = new Customer($db);
        $customer = $custModel->find($pid, (int)($_GET['id'] ?? 0));
        if (!$customer) { http_response_code(404); view('layouts/404'); break; }
        $history = $custModel->purchaseHistory($pid, (int)$customer['id']);
        view('customers/view', ['auth'=>$auth, 'customer'=>$customer, 'history'=>$history]);
        break;

    // ---- reports: sales (daily + monthly) ----
    case $path === '/reports':
        $ac->requireRole('pharmacy_owner');
        $pid = $ac->scopedPharmacyId();
        if (!$planLimits->hasFeature($pid, 'reports.basic')) {
            $_SESSION['flash'] = ['type' => 'error', 'msg' => featureUpgradeMessage()];
            redirect('/dashboard');
        }
        $canAdvancedReports = $planLimits->hasFeature($pid, 'reports.advanced');
        $canAdvancedAnalytics = $planLimits->hasFeature($pid, 'analytics.advanced');
        $repModel = new Report($db);
        // selected day / month (default today / this month)
        $day   = $_GET['day']   ?? date('Y-m-d');
        $month = $_GET['month'] ?? date('Y-m');
        $year  = substr($month, 0, 4);
        // P&L range (default: this month)
        $plFrom = $_GET['pl_from'] ?? date('Y-m-01');
        $plTo   = $_GET['pl_to']   ?? date('Y-m-d');
        // Only compute the gated sections when the plan actually includes them.
        $emptyPl = ['net_sales'=>0,'cost_of_goods'=>0,'gross_profit'=>0,'margin_pct'=>0,'gst_collected'=>0,'discounts'=>0,'invoices'=>0];
        view('reports/index', [
            'auth'=>$auth,
            'day'=>$day, 'month'=>$month, 'year'=>$year,
            'dayTotals'=>$repModel->dayTotals($pid, $day),
            'monthTotals'=>$repModel->monthTotals($pid, $month),
            'dailySeries'=>$repModel->dailySeries($pid, date('Y-m-d', strtotime($month.'-01')), date('Y-m-t', strtotime($month.'-01'))),
            'monthlySeries'=>$repModel->monthlySeries($pid, $year),
            'plFrom'=>$plFrom, 'plTo'=>$plTo,
            'canAdvancedReports'=>$canAdvancedReports,
            'canAdvancedAnalytics'=>$canAdvancedAnalytics,
            'pl'=>$canAdvancedReports ? $repModel->profitLoss($pid, $plFrom, $plTo) : $emptyPl,
            'topProfit'=>$canAdvancedAnalytics ? $repModel->topByProfit($pid, $plFrom, $plTo, 8) : [],
        ]);
        break;

    // ---- Reports -> Tax & GST ----
    case $path === '/reports/tax':
        $ac->requireRole('pharmacy_owner');
        $pid = $ac->scopedPharmacyId();
        // Entitlement is decided here, on the server, from the pharmacy's plan (feature 'tax.report').
        if (!$planLimits->hasFeature($pid, 'tax.report')) {
            $_SESSION['flash'] = ['type' => 'error', 'msg' => featureUpgradeMessage()];
            redirect('/reports');
        }
        $taxSvc = new TaxReportService($db);
        $rg = taxReportRange($taxSvc, $_GET);
        $filters = TaxReportService::normalizeFilters($_GET);
        $tab = (string)($_GET['tab'] ?? 'dashboard');
        if (!in_array($tab, ['dashboard', 'output', 'credit', 'input', 'hsn', 'rate'], true)) $tab = 'dashboard';
        $page = max(1, (int)($_GET['page'] ?? 1));
        // The input (purchase) register has no sales filters, so it always shows the whole period.
        $from = $rg['from']; $toExclusive = $rg['toEx'];
        $outTotals = $tab === 'output' ? $taxSvc->outputTotals($pid, $from, $toExclusive, $filters) : null;

        view('reports/tax', [
            'auth' => $auth, 'range' => $rg['range'], 'rangeLabel' => $rg['label'],
            'month' => $_GET['month'] ?? date('Y-m'), 'fy' => $_GET['fy'] ?? $taxSvc->fyForDate(date('Y-m-d')),
            'from' => $_GET['from'] ?? date('Y-m-01'), 'to' => $_GET['to'] ?? date('Y-m-d'),
            'tab' => $tab, 'filters' => $filters, 'caps' => $planLimits->billingCapabilities($pid),
            // Only the tab being shown is computed (each is a full scan of the period's invoice lines).
            'dashboard' => $tab === 'dashboard' ? $taxSvc->dashboard($pid, $from, $toExclusive, $filters) : [],
            'outputTotals' => $outTotals,
            'outputRegister' => $tab === 'output' ? $taxSvc->outputTaxRegister($pid, $from, $toExclusive, $page, 50, $filters, $outTotals['lines']) : null,
            'creditRegister' => $tab === 'credit' ? $taxSvc->creditNoteRegister($pid, $from, $toExclusive, $page, 50, $filters) : null,
            'creditTotals' => $tab === 'credit' ? $taxSvc->creditNoteTotals($pid, $from, $toExclusive, $filters) : null,
            'inputRegister' => $tab === 'input' ? $taxSvc->inputTaxRegister($pid, $from, $toExclusive, $page, 50) : null,
            'hsnSummary' => $tab === 'hsn' ? $taxSvc->hsnSummary($pid, $from, $toExclusive, $filters) : null,
            'rateSummary' => $tab === 'rate' ? $taxSvc->taxRateSummary($pid, $from, $toExclusive, $filters) : null,
            'flash' => $_SESSION['flash'] ?? null,
        ]);
        unset($_SESSION['flash']);
        break;

    // ---- Tax & GST: download the CURRENT tab as PDF / CSV / Excel ----
    // Entitlements are re-derived from the plan on the server ('tax.report_pdf' /
    // 'tax.report_export'); the dataset comes from the same queries as the screen.
    case $path === '/reports/tax/export' && $method === 'GET':
        $ac->requireRole('pharmacy_owner');
        $pid = $ac->scopedPharmacyId();
        $back = '/reports/tax?' . http_build_query(array_diff_key($_GET, ['format' => 1]));
        $format = (string)($_GET['format'] ?? '');
        $need = ['pdf' => 'tax.report_pdf', 'csv' => 'tax.report_export', 'xlsx' => 'tax.report_export'][$format] ?? null;
        if (!$planLimits->hasFeature($pid, 'tax.report') || $need === null || !$planLimits->hasFeature($pid, $need)) {
            // A direct hit on a download the plan doesn't include (the buttons aren't even shown): a real 403, no file.
            http_response_code(403);
            header('Content-Type: text/plain; charset=utf-8');
            echo featureUpgradeMessage();
            break;
        }
        try {
            $planLimits->assertLimit($pid, 'exports');
        } catch (\Throwable $e) {
            $_SESSION['flash'] = ['type' => 'error', 'msg' => $e->getMessage()];
            redirect($back);
        }
        $taxSvc = new TaxReportService($db);
        $rg = taxReportRange($taxSvc, $_GET);
        $filters = TaxReportService::normalizeFilters($_GET);
        $tab = (string)($_GET['tab'] ?? 'output');
        if (!in_array($tab, ['output', 'credit', 'hsn', 'rate'], true)) $tab = 'output';
        $ph = $db->prepare('SELECT name, gst_number FROM pharmacies WHERE id = :id');
        $ph->execute(['id' => $pid]);
        $phRow = $ph->fetch() ?: [];
        $ds = $taxSvc->exportDataset($tab, $pid, $rg['from'], $rg['toEx'], $filters, (string)($phRow['gst_number'] ?? ''));
        $fileBase = 'tax-' . $tab . '-' . $rg['from'] . '_to_' . date('Y-m-d', strtotime($rg['toEx'] . ' -1 day'));
        if ($format === 'xlsx' && $ds['count'] > 200000) {
            $_SESSION['flash'] = ['type' => 'error', 'msg' => 'That is ' . number_format($ds['count']) . ' rows — too many for one Excel sheet download. Narrow the filters or use CSV.'];
            redirect($back);
        }
        if ($format === 'pdf' && $ds['count'] > TaxReportPdf::MAX_ROWS) {
            $_SESSION['flash'] = ['type' => 'error', 'msg' => 'This report has ' . number_format($ds['count']) . ' rows — too many for a PDF (limit ' . number_format(TaxReportPdf::MAX_ROWS) . '). Narrow the filters, or download CSV / Excel.'];
            redirect($back);
        }
        // Log BEFORE streaming: the row cursor is unbuffered and the connection can't run other queries while it is open.
        $db->prepare('INSERT INTO export_logs (pharmacy_id, user_id, export_type, row_count) VALUES (:pid, :uid, :type, :n)')
           ->execute(['pid' => $pid, 'uid' => $_SESSION['user_id'], 'type' => 'tax_' . $tab . '_' . $format, 'n' => $ds['count']]);
        logActivity($db, $_SESSION['user_id'], $pid, 'tax_report_export', strtoupper($format) . ' ' . $tab . ' ' . $ds['count'] . ' rows');
        TaxAuditLog::record($db, 'tax_report_exported', $pid, $_SESSION['user_id'], null, null, null,
            ['format' => $format, 'tab' => $tab, 'period' => $rg['label'], 'filters' => $filters, 'rows' => $ds['count']]);

        if ($format === 'pdf') {
            try {
                $bytes = TaxReportPdf::render($ds, ['business' => $phRow['name'] ?? '', 'gstin' => $phRow['gst_number'] ?? '', 'period' => $rg['label'],
                    'filters' => TaxReportService::describeFilters($filters), 'generated' => date('d M Y H:i')]);
            } catch (\Throwable $e) {
                $_SESSION['flash'] = ['type' => 'error', 'msg' => $e->getMessage()];
                redirect($back);
            }
            header('Content-Type: application/pdf');
            header('Content-Disposition: attachment; filename="' . $fileBase . '.pdf"');
            header('Content-Length: ' . strlen($bytes));
            echo $bytes;
            break;
        }
        if ($format === 'xlsx') {
            $x = new SimpleXlsx($ds['columns'], $ds['title']);
            foreach ($ds['rows'] as $r) $x->addRow(array_map(fn($c) => $r[$c['key']] ?? null, $ds['columns']));
            if ($ds['totals']) $x->addRow(array_map(fn($c) => $ds['totals'][$c['key']] ?? null, $ds['columns']), true);
            $buf = fopen('php://temp/maxmemory:8388608', 'w+b');
            $x->write($buf);
            header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
            header('Content-Disposition: attachment; filename="' . $fileBase . '.xlsx"');
            header('Content-Length: ' . ftell($buf));
            rewind($buf);
            fpassthru($buf);
            fclose($buf);
            break;
        }
        // CSV (UTF-8 with BOM so Excel shows names/₹ correctly). Text cells that start with = + - @ are
        // prefixed with a quote so a spreadsheet can never run them as a formula.
        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename="' . $fileBase . '.csv"');
        $out = fopen('php://output', 'w');
        fwrite($out, "\xEF\xBB\xBF");
        fputcsv($out, array_column($ds['columns'], 'label'));
        $csvCell = function ($v, string $type) {
            if ($v === null) return '';
            if ($type === 'num') return is_numeric($v) ? number_format((float)$v, 2, '.', '') : $v;
            $v = (string)$v;
            return ($v !== '' && strpos("=+-@\t\r", $v[0]) !== false) ? "'" . $v : $v;
        };
        foreach ($ds['rows'] as $r) fputcsv($out, array_map(fn($c) => $csvCell($r[$c['key']] ?? null, $c['type']), $ds['columns']));
        if ($ds['totals']) fputcsv($out, array_map(fn($c) => $csvCell($ds['totals'][$c['key']] ?? null, $c['type']), $ds['columns']));
        fclose($out);
        break;

    // ---- update one purchase line's ITC status (e.g. accountant review) ----
    case $path === '/purchases/itc-status/save' && $method === 'POST':
        $ac->requireRole('pharmacy_owner', 'staff');
        $ac->requireArea('purchases');
        $pid = $ac->scopedPharmacyId();
        if (!Security::checkCsrf($_POST['_csrf'] ?? null)) { http_response_code(419); echo 'Session expired.'; break; }
        $purModel = new Purchase($db, new Inventory($db));
        $itemId = (int)($_POST['purchase_item_id'] ?? 0);
        $newStatus = $_POST['itc_status'] ?? '';
        try {
            $previous = $purModel->updateItcStatus($pid, $itemId, $newStatus);
            TaxAuditLog::record($db, 'itc_status_change', $pid, $_SESSION['user_id'], 'purchase_items', $itemId,
                ['itc_status' => $previous], ['itc_status' => $newStatus]);
            $_SESSION['flash'] = ['type' => 'success', 'msg' => 'ITC status updated.'];
        } catch (\Throwable $e) {
            $_SESSION['flash'] = ['type' => 'error', 'msg' => $e->getMessage()];
        }
        $back = (string)($_POST['back'] ?? '/reports/tax?tab=input');
        redirect((str_starts_with($back, '/') && !str_starts_with($back, '//')) ? $back : '/reports/tax?tab=input');
        break;

    // ---- suppliers: list ----
    case $path === '/suppliers':
        $ac->requireRole('pharmacy_owner', 'staff');
        $ac->requireArea('purchases');
        $pid = $ac->scopedPharmacyId();
        if (!$planLimits->hasFeature($pid, 'suppliers.manage')) {
            $_SESSION['flash'] = ['type' => 'error', 'msg' => featureUpgradeMessage()];
            redirect('/dashboard');
        }
        $supModel = new Supplier($db);
        $search = trim($_GET['q'] ?? '');
        $page = max(1, (int)($_GET['page'] ?? 1));
        $result = $supModel->paginated($pid, $search, $page, 50);
        view('suppliers/index', ['auth'=>$auth, 'result'=>$result, 'search'=>$search]);
        break;

    // ---- suppliers: form ----
    case $path === '/suppliers/form':
        $ac->requireRole('pharmacy_owner', 'staff');
        $ac->requireArea('purchases');
        $pid = $ac->scopedPharmacyId();
        if (!$planLimits->hasFeature($pid, 'suppliers.manage')) {
            $_SESSION['flash'] = ['type' => 'error', 'msg' => featureUpgradeMessage()];
            redirect('/dashboard');
        }
        $supModel = new Supplier($db);
        $editing = null;
        if (!empty($_GET['id'])) {
            $editing = $supModel->find($pid, (int)$_GET['id']);
            if (!$editing) { http_response_code(404); view('layouts/404'); break; }
        }
        view('suppliers/form', ['auth'=>$auth, 'editing'=>$editing, 'csrf'=>Security::csrfToken(), 'error'=>null]);
        break;

    // ---- suppliers: save ----
    case $path === '/suppliers/save' && $method === 'POST':
        $ac->requireRole('pharmacy_owner', 'staff');
        $ac->requireArea('purchases');
        $pid = $ac->scopedPharmacyId();
        $ac->requireActiveSubscription($db); // blocked (read-only) if subscription expired
        if (!Security::checkCsrf($_POST['_csrf'] ?? null)) { http_response_code(419); echo 'Session expired.'; break; }
        if (!$planLimits->hasFeature($pid, 'suppliers.manage')) {
            $_SESSION['flash'] = ['type' => 'error', 'msg' => featureUpgradeMessage()];
            redirect('/suppliers');
        }
        $supModel = new Supplier($db);
        if (trim($_POST['name'] ?? '') === '') {
            view('suppliers/form', ['auth'=>$auth, 'editing'=>$_POST, 'csrf'=>Security::csrfToken(), 'error'=>'Supplier name is required.']);
            break;
        }
        if (!empty($_POST['id'])) { $supModel->update($pid, (int)$_POST['id'], $_POST); }
        else { $supModel->create($pid, $_POST); }
        redirect('/suppliers');
        break;

    // ---- suppliers: detail + purchase history ----
    case $path === '/suppliers/view':
        $ac->requireRole('pharmacy_owner', 'staff');
        $ac->requireArea('purchases');
        $pid = $ac->scopedPharmacyId();
        if (!$planLimits->hasFeature($pid, 'suppliers.manage')) {
            $_SESSION['flash'] = ['type' => 'error', 'msg' => featureUpgradeMessage()];
            redirect('/dashboard');
        }
        $supModel = new Supplier($db);
        $supplier = $supModel->find($pid, (int)($_GET['id'] ?? 0));
        if (!$supplier) { http_response_code(404); view('layouts/404'); break; }
        view('suppliers/view', ['auth'=>$auth, 'supplier'=>$supplier,
            'history'=>$supModel->purchaseHistory($pid, (int)$supplier['id'])]);
        break;

    // ---- purchases: list ----
    case $path === '/purchases':
        $ac->requireRole('pharmacy_owner', 'staff');
        $ac->requireArea('purchases');
        $pid = $ac->scopedPharmacyId();
        if (!$planLimits->hasFeature($pid, 'purchases.manage')) {
            $_SESSION['flash'] = ['type' => 'error', 'msg' => featureUpgradeMessage()];
            redirect('/dashboard');
        }
        $invModel = new Inventory($db);
        $purModel = new Purchase($db, $invModel);
        view('purchases/index', ['auth'=>$auth, 'rows'=>$purModel->recent($pid)]);
        break;

    // ---- purchases: entry form ----
    case $path === '/purchases/new':
        $ac->requireRole('pharmacy_owner', 'staff');
        $ac->requireArea('purchases');
        $pid = $ac->scopedPharmacyId();
        if (!$planLimits->hasFeature($pid, 'purchases.manage')) {
            $_SESSION['flash'] = ['type' => 'error', 'msg' => featureUpgradeMessage()];
            redirect('/dashboard');
        }
        $medModel = new Medicine($db);
        $supModel = new Supplier($db);
        view('purchases/new', ['auth'=>$auth,
            'medicines'=>$medModel->all($pid), 'suppliers'=>$supModel->all($pid),
            'csrf'=>Security::csrfToken(), 'flash'=>$_SESSION['flash'] ?? null]);
        unset($_SESSION['flash']);
        break;

    // ---- purchases: save ----
    case $path === '/purchases/save' && $method === 'POST':
        $ac->requireRole('pharmacy_owner', 'staff');
        $ac->requireArea('purchases');
        $pid = $ac->scopedPharmacyId();
        $ac->requireActiveSubscription($db); // blocked (read-only) if subscription expired
        if (!Security::checkCsrf($_POST['_csrf'] ?? null)) { http_response_code(419); echo 'Session expired.'; break; }
        if (!$planLimits->hasFeature($pid, 'purchases.manage')) {
            $_SESSION['flash'] = ['type' => 'error', 'msg' => featureUpgradeMessage()];
            redirect('/purchases');
        }
        $invModel = new Inventory($db);
        $purModel = new Purchase($db, $invModel);
        // build lines from parallel arrays
        $lines = [];
        $mids = $_POST['medicine_id'] ?? [];
        foreach ($mids as $i => $mid) {
            if ((int)$mid <= 0 || (int)($_POST['qty'][$i] ?? 0) <= 0) continue;
            $lines[] = [
                'medicine_id' => (int)$mid,
                'qty' => (int)$_POST['qty'][$i],
                'unit' => $_POST['unit'][$i] ?? 'pack',
                'pack_cost' => (float)($_POST['pack_cost'][$i] ?? 0),
                'batch_no' => trim($_POST['batch_no'][$i] ?? '') ?: null,
                'expiry_date' => trim($_POST['expiry_date'][$i] ?? '') ?: null,
                'itc_status' => $_POST['itc_status'][$i] ?? null,
            ];
        }
        try {
            if (empty($lines)) throw new RuntimeException('Add at least one valid line item.');
            $result = $purModel->record($pid, $lines, [
                'supplier_id' => (int)($_POST['supplier_id'] ?? 0) ?: null,
                'supplier_invoice_no' => trim($_POST['supplier_invoice_no'] ?? '') ?: null,
                'supplier_gstin' => trim($_POST['supplier_gstin'] ?? '') ?: null,
                'amount_paid' => (float)($_POST['amount_paid'] ?? 0),
                'purchased_on' => $_POST['purchased_on'] ?: date('Y-m-d'),
                'user_id' => $_SESSION['user_id'],
            ]);
            logActivity($db, $_SESSION['user_id'], $pid, 'purchase', 'PO ' . $result['purchase_no'] . ' ₹' . $result['grand_total']);
            TaxAuditLog::record($db, 'purchase_created', $pid, $_SESSION['user_id'], 'purchases', $result['id'], null, [
                'purchase_no' => $result['purchase_no'], 'gst_total' => $result['gst_total'],
                'grand_total' => $result['grand_total'],
            ]);
            redirect('/purchases/view?id=' . $result['id']);
        } catch (\Throwable $e) {
            $_SESSION['flash'] = ['type'=>'error', 'msg'=>$e->getMessage()];
            redirect('/purchases/new');
        }
        break;

    // ---- purchases: detail ----
    case $path === '/purchases/view':
        $ac->requireRole('pharmacy_owner', 'staff');
        $ac->requireArea('purchases');
        $pid = $ac->scopedPharmacyId();
        if (!$planLimits->hasFeature($pid, 'purchases.manage')) {
            $_SESSION['flash'] = ['type' => 'error', 'msg' => featureUpgradeMessage()];
            redirect('/dashboard');
        }
        $invModel = new Inventory($db);
        $purModel = new Purchase($db, $invModel);
        $purchase = $purModel->find($pid, (int)($_GET['id'] ?? 0));
        if (!$purchase) { http_response_code(404); view('layouts/404'); break; }
        view('purchases/view', ['auth'=>$auth, 'purchase'=>$purchase]);
        break;

    // ---- alerts dashboard: expiry + low stock ----
    case $path === '/alerts':
        $ac->requireRole('pharmacy_owner', 'staff');
        $ac->requireArea('inventory');
        $pid = $ac->scopedPharmacyId();
        $invModel = new Inventory($db);
        $medModel = new Medicine($db);
        $today = date('Y-m-d');
        // window for "expiring soon" — default 90 days, adjustable
        $days = max(1, min(365, (int)($_GET['days'] ?? 90)));
        $until = date('Y-m-d', strtotime("+$days days"));
        view('alerts/index', [
            'auth'=>$auth,
            'expired'=>$invModel->expired($pid, $today),
            'expiring'=>$invModel->expiringBetween($pid, $today, $until),
            'lowStock'=>$medModel->lowStock($pid),
            'days'=>$days,
            'csrf'=>Security::csrfToken(),
            'flash'=>$_SESSION['flash'] ?? null,
        ]);
        unset($_SESSION['flash']);
        break;

    // ---- alerts: write off an expired/damaged batch ----
    case $path === '/alerts/writeoff' && $method === 'POST':
        $ac->requireRole('pharmacy_owner', 'staff');
        $ac->requireArea('inventory');
        $pid = $ac->scopedPharmacyId();
        if (!Security::checkCsrf($_POST['_csrf'] ?? null)) { http_response_code(419); echo 'Session expired.'; break; }
        $invModel = new Inventory($db);
        try {
            $batchId = (int)($_POST['batch_id'] ?? 0);
            $reason = ($_POST['reason'] ?? 'expiry') === 'damage' ? 'damage' : 'expiry';
            $invModel->writeOffBatch($pid, $batchId, $reason, $_SESSION['user_id'], $_POST['note'] ?? null);
            logActivity($db, $_SESSION['user_id'], $pid, 'stock_writeoff', "Wrote off batch #$batchId ($reason)");
            $_SESSION['flash'] = ['type'=>'success', 'msg'=>'Stock written off and removed from inventory.'];
        } catch (\Throwable $e) {
            $_SESSION['flash'] = ['type'=>'error', 'msg'=>$e->getMessage()];
        }
        redirect('/alerts');
        break;

    // ---- prescriptions: list ----
    case $path === '/prescriptions':
        $ac->requireRole('pharmacy_owner', 'staff');
        $ac->requireArea('pos');
        $pid = $ac->scopedPharmacyId();
        $prescModel = new Prescription($db, PRESCRIPTION_DIR);
        view('prescriptions/index', ['auth'=>$auth, 'rows'=>$prescModel->all($pid),
            'flash'=>$_SESSION['flash'] ?? null]);
        unset($_SESSION['flash']);
        break;

    // ---- prescriptions: upload form ----
    case $path === '/prescriptions/upload':
        $ac->requireRole('pharmacy_owner', 'staff');
        $ac->requireArea('pos');
        $pid = $ac->scopedPharmacyId();
        // optional pre-link to a sale
        $saleId = (int)($_GET['sale_id'] ?? 0) ?: null;
        view('prescriptions/upload', ['auth'=>$auth, 'saleId'=>$saleId,
            'csrf'=>Security::csrfToken(), 'error'=>null]);
        break;

    // ---- prescriptions: save upload ----
    case $path === '/prescriptions/save' && $method === 'POST':
        $ac->requireRole('pharmacy_owner', 'staff');
        $ac->requireArea('pos');
        $pid = $ac->scopedPharmacyId();
        $ac->requireActiveSubscription($db); // blocked (read-only) if subscription expired
        if (!Security::checkCsrf($_POST['_csrf'] ?? null)) { http_response_code(419); echo 'Session expired.'; break; }
        $prescModel = new Prescription($db, PRESCRIPTION_DIR);
        $saleId = (int)($_POST['sale_id'] ?? 0) ?: null;
        try {
            // A sale_id must actually belong to THIS pharmacy — otherwise a
            // guessed/incremented id from another tenant would get linked,
            // leaking that tenant's invoice number via this prescription's
            // list/detail views (which join sales without a tenant filter).
            if ($saleId !== null) {
                $saleChk = $db->prepare('SELECT COUNT(*) FROM sales WHERE id = :id AND pharmacy_id = :pid');
                $saleChk->execute(['id' => $saleId, 'pid' => $pid]);
                if ((int)$saleChk->fetchColumn() === 0) {
                    throw new RuntimeException('That sale was not found for this pharmacy.');
                }
            }
            if (empty($_FILES['file']) || ($_FILES['file']['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
                throw new RuntimeException('Please choose a file to upload.');
            }
            $stored = FileUpload::store($_FILES['file'], PRESCRIPTION_DIR);
            $prescModel->create($pid, array_merge($stored, [
                'sale_id' => $saleId,
                'patient_name' => trim($_POST['patient_name'] ?? '') ?: null,
                'doctor_name' => trim($_POST['doctor_name'] ?? '') ?: null,
                'notes' => trim($_POST['notes'] ?? '') ?: null,
                'uploaded_by' => $_SESSION['user_id'],
            ]));
            logActivity($db, $_SESSION['user_id'], $pid, 'prescription_upload', $stored['original_name']);
            $_SESSION['flash'] = ['type'=>'success', 'msg'=>'Prescription uploaded.'];
            redirect($saleId ? '/pos/receipt?id=' . $saleId : '/prescriptions');
        } catch (\Throwable $e) {
            view('prescriptions/upload', ['auth'=>$auth, 'saleId'=>$saleId,
                'csrf'=>Security::csrfToken(), 'error'=>$e->getMessage()]);
        }
        break;

    // ---- prescriptions: secure download/view ----
    case $path === '/prescriptions/file':
        $ac->requireRole('pharmacy_owner', 'staff');
        $ac->requireArea('pos');
        $pid = $ac->scopedPharmacyId();
        $prescModel = new Prescription($db, PRESCRIPTION_DIR);
        $info = $prescModel->filePath($pid, (int)($_GET['id'] ?? 0));
        if (!$info || !is_file($info['path'])) { http_response_code(404); view('layouts/404'); break; }
        header('Content-Type: ' . $info['mime']);
        header('Content-Disposition: inline; filename="' . preg_replace('/[^\w.\-]/','_',$info['name']) . '"');
        header('Content-Length: ' . filesize($info['path']));
        header('X-Content-Type-Options: nosniff');
        header('Cache-Control: private, max-age=0, must-revalidate');
        readfile($info['path']);
        break;

    // ---- prescriptions: delete ----
    case $path === '/prescriptions/delete' && $method === 'POST':
        $ac->requireRole('pharmacy_owner', 'staff');
        $ac->requireArea('pos');
        $pid = $ac->scopedPharmacyId();
        if (!Security::checkCsrf($_POST['_csrf'] ?? null)) { http_response_code(419); echo 'Session expired.'; break; }
        $prescModel = new Prescription($db, PRESCRIPTION_DIR);
        $prescModel->delete($pid, (int)($_POST['id'] ?? 0));
        logActivity($db, $_SESSION['user_id'], $pid, 'prescription_delete', 'id ' . (int)($_POST['id'] ?? 0));
        $_SESSION['flash'] = ['type'=>'success', 'msg'=>'Prescription deleted.'];
        redirect('/prescriptions');
        break;

    // ---- email verification: show page (issues a code if needed) ----
    case $path === '/verify-email':
        $ac->requireLogin();
        $user = $auth->user();
        $verif = new Verification($db, makeMailer());
        if ($verif->isVerified((int)$user['id'])) { redirect('/dashboard'); }
        $notice = $_SESSION['flash'] ?? null; unset($_SESSION['flash']);
        // auto-issue on first view (best-effort; ignore cooldown errors)
        if (empty($_SESSION['verify_issued'])) {
            try { $verif->issue((int)$user['id'], $user['email']); $_SESSION['verify_issued'] = true; }
            catch (\Throwable $e) { /* cooldown or send error — user can resend */ }
        }
        view('auth/verify_email', ['auth'=>$auth, 'user'=>$user,
            'csrf'=>Security::csrfToken(), 'notice'=>$notice]);
        break;

    // ---- email verification: submit code ----
    case $path === '/verify-email/check' && $method === 'POST':
        $ac->requireLogin();
        $user = $auth->user();
        if (!Security::checkCsrf($_POST['_csrf'] ?? null)) { http_response_code(419); echo 'Session expired.'; break; }
        $verif = new Verification($db, makeMailer());
        try {
            $verif->verify((int)$user['id'], $_POST['code'] ?? '');
            logActivity($db, (int)$user['id'], $auth->pharmacyId(), 'email_verified', $user['email']);
            unset($_SESSION['verify_issued']);
            $_SESSION['flash'] = ['type'=>'success', 'msg'=>'Email verified successfully.'];
            redirect('/dashboard');
        } catch (\Throwable $e) {
            $_SESSION['flash'] = ['type'=>'error', 'msg'=>$e->getMessage()];
            redirect('/verify-email');
        }
        break;

    // ---- email verification: resend code ----
    case $path === '/verify-email/resend' && $method === 'POST':
        $ac->requireLogin();
        $user = $auth->user();
        if (!Security::checkCsrf($_POST['_csrf'] ?? null)) { http_response_code(419); echo 'Session expired.'; break; }
        $verif = new Verification($db, makeMailer());
        try {
            $verif->issue((int)$user['id'], $user['email']);
            $_SESSION['flash'] = ['type'=>'success', 'msg'=>'A new code has been sent.'];
        } catch (\Throwable $e) {
            $_SESSION['flash'] = ['type'=>'error', 'msg'=>$e->getMessage()];
        }
        redirect('/verify-email');
        break;

    // ---- email verification: correct a mistyped address — ONLY while it is still unverified ----
    // Registration is not finished until the address is verified, so the signed-in person (who has just proved the
    // password) may fix a typo made by themselves, their pharmacy owner or the platform admin. The UPDATE itself
    // carries "email_verified_at IS NULL", so a verified address can never change through this route, whatever is
    // posted. Codes are re-sent only to the new address (and Verification::verify() rejects a code that was sent to
    // a different address than the one now on the account).
    case $path === '/verify-email/change' && $method === 'POST':
        $ac->requireLogin();
        $user = $auth->user();
        if (!Security::checkCsrf($_POST['_csrf'] ?? null)) { http_response_code(419); echo 'Session expired.'; break; }
        $newEmail = trim((string)($_POST['email'] ?? ''));
        try {
            if (!empty($user['email_verified_at'])) throw new \RuntimeException('Your email address is verified and permanent. It cannot be changed.');
            if (!EmailOtp::isValidEmail(EmailOtp::normalize($newEmail))) throw new \RuntimeException('Enter a valid email address.');
            if (strcasecmp($newEmail, (string)$user['email']) === 0) throw new \RuntimeException('That is already the address on your account.');
            $dup = $db->prepare('SELECT COUNT(*) FROM users WHERE email = :e AND id <> :id');
            $dup->execute(['e' => $newEmail, 'id' => (int)$user['id']]);
            if ((int)$dup->fetchColumn() > 0) throw new \RuntimeException('Another account already uses that email address.');
            try {
                $upd = $db->prepare('UPDATE users SET email = :e WHERE id = :id AND email_verified_at IS NULL');
                $upd->execute(['e' => $newEmail, 'id' => (int)$user['id']]);
            } catch (\PDOException $e) {
                if ($e->getCode() === '23000') throw new \RuntimeException('Another account already uses that email address.');
                throw $e;
            }
            if ($upd->rowCount() !== 1) throw new \RuntimeException('Your email address is verified and permanent. It cannot be changed.');
            // keep the pharmacy's contact email in step when it was simply the owner's (unverified) login address
            if (($user['role_slug'] ?? '') === 'pharmacy_owner' && !empty($user['pharmacy_id'])) {
                $db->prepare('UPDATE pharmacies SET email = :new WHERE id = :pid AND email = :old')
                   ->execute(['new' => $newEmail, 'pid' => (int)$user['pharmacy_id'], 'old' => (string)$user['email']]);
            }
            logActivity($db, (int)$user['id'], $auth->pharmacyId(), 'email_corrected_unverified',
                'Unverified login email corrected before verification: ' . $user['email'] . ' → ' . $newEmail,
                ['target_type' => 'user', 'target_id' => (int)$user['id']]);
            unset($_SESSION['verify_issued']);
            try {
                (new Verification($db, makeMailer()))->issue((int)$user['id'], $newEmail);
                $_SESSION['verify_issued'] = true;
                $_SESSION['flash'] = ['type' => 'success', 'msg' => 'Email address updated. We sent a new code to ' . $newEmail . '.'];
            } catch (\Throwable $e) {
                $_SESSION['flash'] = ['type' => 'success', 'msg' => 'Email address updated. ' . $e->getMessage()];
            }
        } catch (\RuntimeException $e) {
            $_SESSION['flash'] = ['type' => 'error', 'msg' => $e->getMessage()];
        }
        redirect('/verify-email');
        break;

    // ---- support: list tickets (role-aware scope) ----
    case $path === '/support':
        $ac->requireLogin();
        $st = new SupportTicket($db);
        $isAdmin = $auth->hasRole('super_admin');
        $scope = $isAdmin ? null : $ac->scopedPharmacyId();
        $filter = $_GET['status'] ?? '';
        view('support/index', ['auth'=>$auth, 'isAdmin'=>$isAdmin,
            'rows'=>$st->all($scope, $filter), 'filter'=>$filter,
            'flash'=>$_SESSION['flash'] ?? null]);
        unset($_SESSION['flash']);
        break;

    // ---- support: new ticket form (pharmacy users only) ----
    case $path === '/support/new':
        $ac->requireRole('pharmacy_owner', 'staff');
        view('support/new', ['auth'=>$auth, 'csrf'=>Security::csrfToken(), 'error'=>null]);
        break;

    // ---- support: create ticket ----
    case $path === '/support/create' && $method === 'POST':
        $ac->requireRole('pharmacy_owner', 'staff');
        $pid = $ac->scopedPharmacyId();
        if (!Security::checkCsrf($_POST['_csrf'] ?? null)) { http_response_code(419); echo 'Session expired.'; break; }
        $st = new SupportTicket($db);
        try {
            $tid = $st->open($pid, (int)$_SESSION['user_id'],
                $_POST['subject'] ?? '', $_POST['body'] ?? '', $_POST['priority'] ?? 'normal');
            logActivity($db, $_SESSION['user_id'], $pid, 'support_open', 'Ticket #' . $tid);
            redirect('/support/view?id=' . $tid);
        } catch (\Throwable $e) {
            view('support/new', ['auth'=>$auth, 'csrf'=>Security::csrfToken(), 'error'=>$e->getMessage()]);
        }
        break;

    // ---- support: view ticket + thread ----
    case $path === '/support/view':
        $ac->requireLogin();
        $st = new SupportTicket($db);
        $isAdmin = $auth->hasRole('super_admin');
        $scope = $isAdmin ? null : $ac->scopedPharmacyId();
        $ticket = $st->find($scope, (int)($_GET['id'] ?? 0));
        if (!$ticket) { http_response_code(404); view('layouts/404'); break; }
        view('support/view', ['auth'=>$auth, 'isAdmin'=>$isAdmin, 'ticket'=>$ticket,
            'csrf'=>Security::csrfToken(), 'flash'=>$_SESSION['flash'] ?? null]);
        unset($_SESSION['flash']);
        break;

    // ---- support: reply ----
    case $path === '/support/reply' && $method === 'POST':
        $ac->requireLogin();
        if (!Security::checkCsrf($_POST['_csrf'] ?? null)) { http_response_code(419); echo 'Session expired.'; break; }
        $st = new SupportTicket($db);
        $isAdmin = $auth->hasRole('super_admin');
        $scope = $isAdmin ? null : $ac->scopedPharmacyId();
        $tid = (int)($_POST['id'] ?? 0);
        try {
            $st->reply($scope, $tid, (int)$_SESSION['user_id'], $_POST['body'] ?? '', $isAdmin);
            logActivity($db, $_SESSION['user_id'], $auth->pharmacyId(), 'support_reply', 'Ticket #' . $tid);
        } catch (\Throwable $e) {
            $_SESSION['flash'] = ['type'=>'error', 'msg'=>$e->getMessage()];
        }
        redirect('/support/view?id=' . $tid);
        break;

    // ---- support: change status (close/reopen) ----
    case $path === '/support/status' && $method === 'POST':
        $ac->requireLogin();
        if (!Security::checkCsrf($_POST['_csrf'] ?? null)) { http_response_code(419); echo 'Session expired.'; break; }
        $st = new SupportTicket($db);
        $isAdmin = $auth->hasRole('super_admin');
        $scope = $isAdmin ? null : $ac->scopedPharmacyId();
        $tid = (int)($_POST['id'] ?? 0);
        try {
            $st->setStatus($scope, $tid, $_POST['status'] ?? 'open');
        } catch (\Throwable $e) {
            $_SESSION['flash'] = ['type'=>'error', 'msg'=>$e->getMessage()];
        }
        redirect('/support/view?id=' . $tid);
        break;

    // ---- support: delete a ticket (owner/staff for their own; super admin for any) ----
    case $path === '/support/delete' && $method === 'POST':
        $ac->requireLogin();
        if (!Security::checkCsrf($_POST['_csrf'] ?? null)) { http_response_code(419); echo 'Session expired.'; break; }
        $st = new SupportTicket($db);
        $isAdmin = $auth->hasRole('super_admin');
        $scope = $isAdmin ? null : $ac->scopedPharmacyId();
        $tid = (int)($_POST['id'] ?? 0);
        try {
            $st->delete($scope, $tid);
            logActivity($db, $_SESSION['user_id'], $auth->pharmacyId(), 'support_delete', 'Ticket #' . $tid);
            $_SESSION['flash'] = ['type'=>'success', 'msg'=>'Support ticket deleted.'];
        } catch (\Throwable $e) {
            $_SESSION['flash'] = ['type'=>'error', 'msg'=>$e->getMessage()];
        }
        redirect('/support');
        break;

    // ---- staff: list (owner only) ----
    // Not feature-gated: an owner must always be able to SEE their team,
    // even on a plan without 'staff.manage' — otherwise they'd have no way
    // to find and deactivate/remove an existing staff member.
    case $path === '/staff':
        $ac->requireRole('pharmacy_owner');
        $pid = $ac->scopedPharmacyId();
        $sm = new StaffManager($db, $config['security']);
        view('staff/index', ['auth'=>$auth, 'rows'=>$sm->all($pid),
            'usage'=>$planLimits->checkLimit($pid, 'users'), 'plan'=>$planLimits->planFor($pid),
            'flash'=>$_SESSION['flash'] ?? null]);
        unset($_SESSION['flash']);
        break;

    // ---- staff: add/edit form ----
    // 'staff.manage' only gates ADDING a new staff member (matches the same
    // create-vs-edit split used for inventory.create/inventory.edit) —
    // editing an existing staffer's own details/permissions is never
    // blocked by this gate.
    case $path === '/staff/form':
        $ac->requireRole('pharmacy_owner');
        $pid = $ac->scopedPharmacyId();
        $isNewStaff = empty($_GET['id']);
        if ($isNewStaff && !$planLimits->hasFeature($pid, 'staff.manage')) {
            $_SESSION['flash'] = ['type' => 'error', 'msg' => featureUpgradeMessage()];
            redirect('/staff');
        }
        if ($isNewStaff) {
            $staffLimitCheck = $planLimits->checkLimit($pid, 'users');
            if (!$staffLimitCheck['allowed']) {
                $_SESSION['flash'] = ['type' => 'error', 'msg' =>
                    "You've reached your plan's user limit ({$staffLimitCheck['current']}/{$staffLimitCheck['limit']}). Upgrade your plan to add more staff."];
                redirect('/staff');
            }
        }
        $sm = new StaffManager($db, $config['security']);
        $editing = null;
        if (!empty($_GET['id'])) {
            $editing = $sm->find($pid, (int)$_GET['id']);
            if (!$editing) { http_response_code(404); view('layouts/404'); break; }
        }
        view('staff/form', ['auth'=>$auth, 'editing'=>$editing,
            'areas'=>StaffManager::AREAS, 'presets'=>StaffManager::PRESETS,
            'currentPerms'=>$editing ? StaffManager::permissionsOf($editing) : StaffManager::PRESETS['pharmacist'],
            'csrf'=>Security::csrfToken(), 'error'=>null]);
        break;

    // ---- staff: save (create or update) ----
    case $path === '/staff/save' && $method === 'POST':
        $ac->requireRole('pharmacy_owner');
        $pid = $ac->scopedPharmacyId();
        $ac->requireActiveSubscription($db); // blocked (read-only) if subscription expired
        if (!Security::checkCsrf($_POST['_csrf'] ?? null)) { http_response_code(419); echo 'Session expired.'; break; }
        $sm = new StaffManager($db, $config['security']);
        $data = [
            'name' => $_POST['name'] ?? '',
            'phone' => $_POST['phone'] ?? '', 'password' => $_POST['password'] ?? '',
            'status' => $_POST['status'] ?? 'active',
            'permissions' => $_POST['permissions'] ?? [],
        ];
        // A verified address is shown read-only (no field is posted); StaffManager::update() then keeps the stored one
        // and refuses any attempt to change it.
        if (isset($_POST['email'])) $data['email'] = (string)$_POST['email'];
        try {
            $permList = implode(', ', $sm->cleanAreasPublic(is_array($data['permissions']) ? $data['permissions'] : [])) ?: 'none';
            if (!empty($_POST['id'])) {
                $sm->update($pid, (int)$_POST['id'], $data);
                logActivity($db, $_SESSION['user_id'], $pid, 'staff_update', 'Staff #' . (int)$_POST['id'] . ' — permissions: ' . $permList
                    . ($data['password'] !== '' ? ' — password changed' : ''), ['target_type' => 'user', 'target_id' => (int)$_POST['id']]);
            } else {
                if (!$planLimits->hasFeature($pid, 'staff.manage')) {
                    throw new RuntimeException(featureUpgradeMessage());
                }
                $planLimits->assertLimit($pid, 'users');
                $newId = $sm->create($pid, (int)$_SESSION['user_id'], $data);
                logActivity($db, $_SESSION['user_id'], $pid, 'staff_create', 'Staff #' . $newId . ' — permissions: ' . $permList, ['target_type' => 'user', 'target_id' => $newId]);
            }
            $_SESSION['flash'] = ['type'=>'success', 'msg'=>'Staff member saved.'];
            redirect('/staff');
        } catch (\Throwable $e) {
            $editing = !empty($_POST['id']) ? array_merge($sm->find($pid, (int)$_POST['id']) ?: [], $data, ['id'=>(int)$_POST['id']]) : $data;
            view('staff/form', ['auth'=>$auth, 'editing'=>$editing,
                'areas'=>StaffManager::AREAS, 'presets'=>StaffManager::PRESETS,
                'currentPerms'=>$sm->cleanAreasPublic($data['permissions']),
                'csrf'=>Security::csrfToken(), 'error'=>$e->getMessage()]);
        }
        break;

    // ---- staff: toggle status (activate/deactivate) ----
    case $path === '/staff/status' && $method === 'POST':
        $ac->requireRole('pharmacy_owner');
        $pid = $ac->scopedPharmacyId();
        if (!Security::checkCsrf($_POST['_csrf'] ?? null)) { http_response_code(419); echo 'Session expired.'; break; }
        // Not feature-gated: activating/deactivating an EXISTING staffer is
        // a revocation control, not a capacity-consuming action — an owner
        // must always be able to cut off a departing/compromised staff
        // member's access regardless of plan.
        $sm = new StaffManager($db, $config['security']);
        try {
            $sm->setStatus($pid, (int)($_POST['id'] ?? 0), $_POST['status'] ?? 'active');
            logActivity($db, $_SESSION['user_id'], $pid, 'staff_status', 'Staff #' . (int)($_POST['id'] ?? 0) . ' -> ' . (StaffManager::normalStatus((string)($_POST['status'] ?? 'active')) === 'disabled' ? 'disabled (deactivated)' : 'active'),
                ['target_type' => 'user', 'target_id' => (int)($_POST['id'] ?? 0)]);
            $_SESSION['flash'] = ['type'=>'success', 'msg'=>'Staff status updated.'];
        } catch (\Throwable $e) {
            $_SESSION['flash'] = ['type'=>'error', 'msg'=>$e->getMessage()];
        }
        redirect('/staff');
        break;

    // ---- staff: reset password (forces their re-login) ----
    case $path === '/staff/reset-password' && $method === 'POST':
        $ac->requireRole('pharmacy_owner');
        $pid = $ac->scopedPharmacyId();
        if (!Security::checkCsrf($_POST['_csrf'] ?? null)) { http_response_code(419); echo 'Session expired.'; break; }
        // Not feature-gated — see /staff/status above.
        $sm = new StaffManager($db, $config['security']);
        try {
            $sm->resetPassword($pid, (int)($_POST['id'] ?? 0), $_POST['password'] ?? '');
            logActivity($db, $_SESSION['user_id'], $pid, 'staff_pwreset', 'Staff #' . (int)($_POST['id'] ?? 0), ['target_type' => 'user', 'target_id' => (int)($_POST['id'] ?? 0)]);
            $_SESSION['flash'] = ['type'=>'success', 'msg'=>'Password reset. The staff member must log in again.'];
        } catch (\Throwable $e) {
            $_SESSION['flash'] = ['type'=>'error', 'msg'=>$e->getMessage()];
        }
        redirect('/staff');
        break;

    // ---- staff: delete ----
    case $path === '/staff/delete' && $method === 'POST':
        $ac->requireRole('pharmacy_owner');
        $pid = $ac->scopedPharmacyId();
        if (!Security::checkCsrf($_POST['_csrf'] ?? null)) { http_response_code(419); echo 'Session expired.'; break; }
        // Not feature-gated — see /staff/status above.
        $sm = new StaffManager($db, $config['security']);
        try {
            $sm->delete($pid, (int)($_POST['id'] ?? 0));
            logActivity($db, $_SESSION['user_id'], $pid, 'staff_delete', 'Staff #' . (int)($_POST['id'] ?? 0), ['target_type' => 'user', 'target_id' => (int)($_POST['id'] ?? 0)]);
            $_SESSION['flash'] = ['type'=>'success', 'msg'=>'Staff member removed.'];
        } catch (\Throwable $e) {
            $_SESSION['flash'] = ['type'=>'error', 'msg'=>$e->getMessage()];
        }
        redirect('/staff');
        break;

    // ==========================================================
    // PHARMACY REGISTRATION CERTIFICATE — owner-only (staff has no
    // access at all; enforced here on the server, not just hidden in
    // the UI). One certificate per pharmacy; re-uploading replaces it.
    // ==========================================================

    // ---- owner: view certificate status + upload form ----
    case $path === '/pharmacy/certificate':
        $ac->requireRole('pharmacy_owner'); // staff excluded — this route does not accept 'staff'
        $pid = $ac->scopedPharmacyId();
        $certModel = new PharmacyCertificate($db, REG_CERT_DIR);
        view('pharmacy/certificate', [
            'auth' => $auth, 'cert' => $certModel->get($pid),
            'csrf' => Security::csrfToken(), 'flash' => $_SESSION['flash'] ?? null,
        ]);
        unset($_SESSION['flash']);
        break;

    // ---- owner: upload or replace the certificate ----
    case $path === '/pharmacy/certificate/upload' && $method === 'POST':
        $ac->requireRole('pharmacy_owner'); // staff excluded
        $pid = $ac->scopedPharmacyId();
        if (!Security::checkCsrf($_POST['_csrf'] ?? null)) { http_response_code(419); echo 'Session expired.'; break; }
        try {
            if (empty($_FILES['certificate'])) {
                throw new \RuntimeException('Please choose a file to upload.');
            }
            $stored = FileUpload::store($_FILES['certificate'], REG_CERT_DIR);
            $certModel = new PharmacyCertificate($db, REG_CERT_DIR);
            $certModel->upload($pid, $stored, (int)($_SESSION['user_id'] ?? 0));
            logActivity($db, $_SESSION['user_id'] ?? null, $pid, 'registration_certificate_upload',
                'Uploaded registration certificate: ' . $stored['original_name']);
            $_SESSION['flash'] = ['type' => 'success', 'msg' => 'Registration certificate uploaded.'];
        } catch (\Throwable $e) {
            $_SESSION['flash'] = ['type' => 'error', 'msg' => $e->getMessage()];
        }
        redirect('/pharmacy/certificate');
        break;

    // ---- owner: view/download own pharmacy's certificate file ----
    case $path === '/pharmacy/certificate/file':
        $ac->requireRole('pharmacy_owner'); // staff excluded — direct URL access also blocked here
        $pid = $ac->scopedPharmacyId();
        $certModel = new PharmacyCertificate($db, REG_CERT_DIR);
        $info = $certModel->resolvePath($pid);
        if (!$info || !is_file($info['path'])) { http_response_code(404); view('layouts/404'); break; }
        header('Content-Type: ' . $info['mime']);
        header('Content-Disposition: inline; filename="' . preg_replace('/[^\w.\-]/', '_', $info['name']) . '"');
        header('Content-Length: ' . filesize($info['path']));
        header('X-Content-Type-Options: nosniff');
        header('Cache-Control: private, max-age=0, must-revalidate');
        readfile($info['path']);
        break;

    // ---- owner: view/edit pharmacy profile (name, address, phone, email, GST) ----
    case $path === '/pharmacy/profile':
        $ac->requireRole('pharmacy_owner'); // staff excluded, same as certificate/subscription pages
        $pid = $ac->scopedPharmacyId();
        $profileModel = new PharmacyProfile($db);
        view('pharmacy/profile', [
            'auth' => $auth, 'pharmacy' => $profileModel->get($pid),
            'csrf' => Security::csrfToken(), 'flash' => $_SESSION['flash'] ?? null,
            'waNum' => $config['support']['whatsapp'] ?? '', 'supEmail' => $config['support']['email'] ?? '',
            'hasDistributorMode' => $planLimits->hasFeature($pid, 'business.distributor_mode'),
        ]);
        unset($_SESSION['flash']);
        break;

    case $path === '/pharmacy/profile/save' && $method === 'POST':
        $ac->requireRole('pharmacy_owner');
        $pid = $ac->scopedPharmacyId();
        if (!Security::checkCsrf($_POST['_csrf'] ?? null)) { http_response_code(419); echo 'Session expired.'; break; }
        $profileModel = new PharmacyProfile($db);
        try {
            $profileModel->updateProfile($pid, [
                'name' => $_POST['name'] ?? null,
                'address' => $_POST['address'] ?? null,
                'phone' => $_POST['phone'] ?? null,
                'email' => $_POST['email'] ?? null,
                'gst_number' => $_POST['gst_number'] ?? null,
            ]);
            logActivity($db, $_SESSION['user_id'], $pid, 'pharmacy_profile_update', 'Pharmacy profile updated (name/address/phone/email/GST)');
            $_SESSION['flash'] = ['type' => 'success', 'msg' => 'Pharmacy profile updated.'];
        } catch (\Throwable $e) {
            $_SESSION['flash'] = ['type' => 'error', 'msg' => $e->getMessage()];
        }
        redirect('/pharmacy/profile');
        break;

    // ---- owner: save tax/compliance settings (state, drug licence) — does
    // NOT count against profile_edits_used, see PharmacyProfile::updateTaxSettings() ----
    case $path === '/pharmacy/profile/tax-settings/save' && $method === 'POST':
        $ac->requireRole('pharmacy_owner');
        $pid = $ac->scopedPharmacyId();
        if (!Security::checkCsrf($_POST['_csrf'] ?? null)) { http_response_code(419); echo 'Session expired.'; break; }
        $profileModel = new PharmacyProfile($db);
        try {
            $before = $profileModel->get($pid);
            $profileModel->updateTaxSettings($pid, [
                'state_code' => $_POST['state_code'] ?? null,
                'drug_licence_no' => $_POST['drug_licence_no'] ?? null,
            ]);
            logActivity($db, $_SESSION['user_id'], $pid, 'pharmacy_tax_settings_update', 'Tax/compliance settings updated (state/drug licence)');
            TaxAuditLog::record($db, 'pharmacy_tax_settings_change', $pid, $_SESSION['user_id'], 'pharmacies', $pid,
                ['state_code' => $before['state_code'] ?? null, 'drug_licence_no' => $before['drug_licence_no'] ?? null],
                ['state_code' => $_POST['state_code'] ?? null, 'drug_licence_no' => $_POST['drug_licence_no'] ?? null]);
            $_SESSION['flash'] = ['type' => 'success', 'msg' => 'Tax settings saved.'];
        } catch (\Throwable $e) {
            $_SESSION['flash'] = ['type' => 'error', 'msg' => $e->getMessage()];
        }
        redirect('/pharmacy/profile');
        break;

    // ---- owner: bank details / terms / signatory printed on A4 + distributor invoices ----
    case $path === '/pharmacy/profile/invoice-settings/save' && $method === 'POST':
        $ac->requireRole('pharmacy_owner');
        $pid = $ac->scopedPharmacyId();
        if (!Security::checkCsrf($_POST['_csrf'] ?? null)) { http_response_code(419); echo 'Session expired.'; break; }
        try {
            (new PharmacyProfile($db))->updateInvoiceSettings($pid, $_POST);
            logActivity($db, $_SESSION['user_id'], $pid, 'pharmacy_invoice_settings_update', 'Invoice settings (bank / terms / signatory) updated');
            $_SESSION['flash'] = ['type' => 'success', 'msg' => 'Invoice settings saved.'];
        } catch (\Throwable $e) {
            $_SESSION['flash'] = ['type' => 'error', 'msg' => $e->getMessage()];
        }
        redirect('/pharmacy/profile');
        break;

    // ---- owner: save business type (Distributor mode) — Professional
    // plan only, checked server-side, never trusted from the client ----
    case $path === '/pharmacy/profile/business-type/save' && $method === 'POST':
        $ac->requireRole('pharmacy_owner');
        $pid = $ac->scopedPharmacyId();
        if (!Security::checkCsrf($_POST['_csrf'] ?? null)) { http_response_code(419); echo 'Session expired.'; break; }
        $requested = $_POST['business_type'] ?? 'retail';
        try {
            if ($requested !== 'retail' && !$planLimits->hasFeature($pid, 'business.distributor_mode')) {
                throw new \RuntimeException('Distributor mode is a Professional-plan feature. Upgrade your plan to enable it.');
            }
            $profileModel = new PharmacyProfile($db);
            $before = $profileModel->get($pid);
            $profileModel->updateBusinessType($pid, $requested);
            logActivity($db, $_SESSION['user_id'], $pid, 'business_type_change', 'Business type set to ' . $requested);
            TaxAuditLog::record($db, 'business_type_change', $pid, $_SESSION['user_id'], 'pharmacies', $pid,
                ['business_type' => $before['business_type'] ?? 'retail'], ['business_type' => $requested]);
            $_SESSION['flash'] = ['type' => 'success', 'msg' => 'Business type updated.'];
        } catch (\Throwable $e) {
            $_SESSION['flash'] = ['type' => 'error', 'msg' => $e->getMessage()];
        }
        redirect('/pharmacy/profile');
        break;

    // ---- owner: subscription info + contact support ----
    case $path === '/subscription':
        $ac->requireRole('pharmacy_owner');
        $pid = $ac->scopedPharmacyId();
        $subStmt = $db->prepare('SELECT * FROM subscriptions WHERE pharmacy_id = :pid ORDER BY id DESC LIMIT 1');
        $subStmt->execute(['pid' => $pid]);
        $sub = $subStmt->fetch() ?: null;
        $phStmt = $db->prepare('SELECT * FROM pharmacies WHERE id = :id');
        $phStmt->execute(['id' => $pid]);
        $pharmacy = $phStmt->fetch();
        $waNum = $config['support']['whatsapp'] ?? '';
        $supEmail = $config['support']['email'] ?? '';
        $ctx = ($pharmacy['name'] ?? '') . ' (' . ($pharmacy['pharmacy_code'] ?? '') . ')';
        // ---- Automatic payment (Razorpay) additions — purely additive ----
        $rzCfg = $config['razorpay'] ?? [];
        $rz = new Razorpay($rzCfg['key_id'] ?? '', $rzCfg['key_secret'] ?? '');
        $payModel = new Payment($db);
        $pa = new PlatformAdmin($db);
        // Price/cadence tiles shown come ONLY from this pharmacy's own
        // capacity tier — no flat-rate fallback. A cadence is simply
        // omitted (not shown as a buyable tile) if the tier has no price
        // set for it; the view shows a "contact support" message if this
        // ends up empty (no tier assigned, or the tier has no pricing at all).
        $renewPlans = [];
        foreach (['monthly', 'yearly'] as $cadence) {
            $tierAmount = resolveCheckoutAmount($db, $pharmacy['plan_id'] ? (int)$pharmacy['plan_id'] : null, $cadence);
            if ($tierAmount !== null) $renewPlans[$cadence] = $tierAmount;
        }
        // ---- Refund eligibility (Stage 5) — computed fresh per payment,
        // never trusted from the client. Keyed by payment id so the view
        // can show a Request Refund button or the request's current
        // status inline on each payment-history row. ----
        $refundModel = new Refund($db);
        $refundWindowDays = (int)((new PlatformSettings($db))->get('refund.window_days', '7'));
        $paymentHistory = $payModel->forPharmacy($pid, 10);
        $refundInfo = [];
        foreach ($paymentHistory as $ph) {
            $refundInfo[$ph['id']] = [
                'eligibility' => $refundModel->eligibility($ph, $refundWindowDays),
                'latest' => $refundModel->latestForPayment((int)$ph['id']),
            ];
        }
        view('subscription/index', [
            'auth'=>$auth, 'sub'=>$sub, 'pharmacy'=>$pharmacy,
            'waNum'=>$waNum, 'supEmail'=>$supEmail,
            'waPlans'=>WhatsApp::link($waNum, "Hi, I'd like to know more about subscription PLANS for $ctx."),
            'waRenew'=>WhatsApp::link($waNum, "Hi, I'd like to RENEW my subscription for $ctx."),
            'waUpgrade'=>WhatsApp::link($waNum, "Hi, I'd like to UPGRADE my subscription for $ctx."),
            // new, additive:
            'razorpayConfigured' => $rz->isConfigured(),
            'razorpayKeyId'      => $rzCfg['key_id'] ?? '',
            'plans'              => $renewPlans,
            'csrf'               => Security::csrfToken(),
            'flash'              => $_SESSION['flash'] ?? null,
            'paymentHistory'     => $paymentHistory,
            'refundInfo'         => $refundInfo,
            'refundWindowDays'   => $refundWindowDays,
            'ownerEmail'         => $auth->user()['email'] ?? '',
            'ownerName'          => $auth->user()['name'] ?? '',
            'appName'            => $config['app']['name'] ?? 'BharatPharmSys',
            'capacityPlan'       => $planLimits->planFor($pid),
            'capacityUsage'      => $planLimits->usage($pid),
            'demoState'          => $planLimits->demoState($pid),
            'medicineCapacity'   => $planLimits->medicineCapacityBreakdown($pid),
            // Fail-closed: only packages explicitly assigned to THIS
            // pharmacy's own tier are ever shown — never another tier's,
            // and never one an admin hasn't finished assigning yet. A
            // pharmacy with no tier at all (plan_id 0/null — legacy,
            // pre-dates the capacity-tier system) gets `plan_id = 0`,
            // which matches nothing (real ids start at 1): no tier means
            // no purchasable package, not "show everything unscoped".
            'addonPackages'      => $pa->listAddonPackages(true, (int)($pharmacy['plan_id'] ?? 0)),
            'myAddons'           => $pa->activeAddonsFor($pid),
            'allPlans'           => $pa->listPlans(true),
        ]);
        unset($_SESSION['flash']);
        break;

    // ---- pharmacy owner: request a refund for one of their own payments ----
    case $path === '/subscription/refund/request' && $method === 'POST':
        $ac->requireRole('pharmacy_owner');
        if (!Security::checkCsrf($_POST['_csrf'] ?? null)) { http_response_code(419); echo 'Session expired.'; break; }
        $pid = $ac->scopedPharmacyId();
        $payModel = new Payment($db);
        $payment = $payModel->find((int)($_POST['payment_id'] ?? 0));
        try {
            if (!$payment || (int)$payment['pharmacy_id'] !== (int)$pid) {
                throw new \RuntimeException('Payment not found.');
            }
            $reason = trim($_POST['reason'] ?? '');
            $windowDays = (int)((new PlatformSettings($db))->get('refund.window_days', '7'));
            (new Refund($db))->requestRefund($payment, (int)$_SESSION['user_id'], $reason, $windowDays);
            logActivity($db, $_SESSION['user_id'], $pid, 'refund_request', 'Requested refund for payment #' . $payment['id']);
            $_SESSION['flash'] = ['type' => 'success', 'msg' => 'Refund request submitted. Our team will review it shortly.'];
        } catch (\Throwable $e) {
            $_SESSION['flash'] = ['type' => 'error', 'msg' => $e->getMessage()];
        }
        redirect('/subscription');
        break;

    // ---- pharmacy owner: view/download a receipt for one of their own subscription payments ----
    case $path === '/subscription/receipt':
        $ac->requireRole('pharmacy_owner');
        $pid = $ac->scopedPharmacyId();
        $payModel = new Payment($db);
        $payment = $payModel->find((int)($_GET['id'] ?? 0));
        if (!$payment || (int)$payment['pharmacy_id'] !== (int)$pid) {
            http_response_code(404); view('layouts/404'); break;
        }
        $data = buildSubscriptionReceiptData($db, $config, $payment);
        if (!$data) { http_response_code(404); view('layouts/404'); break; }
        $pdfBytes = SubscriptionReceiptPdf::render($data);
        header('Content-Type: application/pdf');
        header('Content-Disposition: inline; filename="subscription-receipt-' . preg_replace('/[^A-Za-z0-9\-]/', '', $data['transaction_id']) . '.pdf"');
        header('Content-Length: ' . strlen($pdfBytes));
        header('Cache-Control: private, max-age=0, must-revalidate');
        echo $pdfBytes;
        break;

    // ---- pharmacy owner: start an automatic subscription payment (create Razorpay order) ----
    case $path === '/subscription/checkout' && $method === 'POST':
        $ac->requireRole('pharmacy_owner');
        $pid = $ac->scopedPharmacyId();
        $body = json_decode(file_get_contents('php://input'), true) ?: [];
        header('Content-Type: application/json');
        if (!Security::checkCsrf($body['_csrf'] ?? null)) {
            http_response_code(419);
            echo json_encode(['success' => false, 'message' => 'Session expired. Please refresh the page and try again.']);
            break;
        }
        $plan = $body['plan'] ?? '';
        $rzCfg = $config['razorpay'] ?? [];
        // Price is decided ONLY from server-side data — never trust a client-sent amount.
        // Comes ONLY from a capacity tier's own price_monthly/price_yearly — no flat-rate fallback.
        $myPlanId = null;
        if (in_array($plan, ['monthly', 'yearly'], true)) {
            $phTierStmt = $db->prepare('SELECT plan_id FROM pharmacies WHERE id = :id LIMIT 1');
            $phTierStmt->execute(['id' => $pid]);
            $myPlanId = $phTierStmt->fetchColumn() ?: null;
        }
        // Which tier this checkout is actually for: defaults to the
        // pharmacy's current tier (a plain renewal). The client may
        // additionally request a different target_plan_id — self-service
        // checkout only ever allows renewing the current tier or moving to
        // a STRICTLY HIGHER one (by sort_order); a self-service downgrade
        // is never allowed here (that stays admin-mediated via
        // /admin/plans/assign, to avoid a customer accidentally shrinking
        // their own capacity through a UI slip).
        $pa = new PlatformAdmin($db);
        $targetPlanId = $myPlanId ? (int)$myPlanId : null;
        $requestedTargetPlanId = !empty($body['target_plan_id']) ? (int)$body['target_plan_id'] : null;
        if (in_array($plan, ['monthly', 'yearly'], true) && $requestedTargetPlanId) {
            $reqPlan = $pa->findPlan($requestedTargetPlanId);
            if (!$reqPlan || !$reqPlan['is_active']) {
                http_response_code(400);
                echo json_encode(['success' => false, 'message' => 'That plan is not available.']);
                break;
            }
            if ($myPlanId) {
                $curPlan = $pa->findPlan((int)$myPlanId);
                $isSameTier = ((int)$requestedTargetPlanId === (int)$myPlanId);
                $isUpgrade = $curPlan && ((int)$reqPlan['sort_order'] > (int)$curPlan['sort_order']);
                if (!$isSameTier && !$isUpgrade) {
                    http_response_code(400);
                    echo json_encode(['success' => false, 'message' => 'You can only renew your current plan or upgrade to a higher one here. Contact support for a downgrade.']);
                    break;
                }
            }
            $targetPlanId = $requestedTargetPlanId;
        }
        $amount = in_array($plan, ['monthly', 'yearly'], true)
            ? resolveCheckoutAmount($db, $targetPlanId, $plan)
            : null;
        if (!in_array($plan, ['monthly', 'yearly'], true) || $amount === null) {
            http_response_code(400);
            echo json_encode(['success' => false, 'message' => $targetPlanId
                ? "This plan doesn't have a price set for that billing cycle. Please contact support."
                : 'Your account has no plan assigned. Please contact support to select one.']);
            break;
        }
        $rz = new Razorpay($rzCfg['key_id'] ?? '', $rzCfg['key_secret'] ?? '');
        if (!$rz->isConfigured()) {
            http_response_code(503);
            echo json_encode(['success' => false, 'message' => 'Online payment is not set up yet. Please contact support to renew.']);
            break;
        }
        try {
            $receipt = 'sub_' . $pid . '_' . time();
            $order = $rz->createOrder((float)$amount, $receipt, ['pharmacy_id' => $pid, 'plan' => $plan]);
            $payModel = new Payment($db);
            $payModel->create($pid, $plan, (float)$amount, $order['id'], $targetPlanId);
            $u = $auth->user();
            $isUpgradePurchase = $targetPlanId && $myPlanId && ((int)$targetPlanId !== (int)$myPlanId);
            $targetPlanName = $targetPlanId ? ($pa->findPlan((int)$targetPlanId)['name'] ?? '') : '';
            echo json_encode([
                'success'   => true,
                'order_id'  => $order['id'],
                'amount'    => (int)round($amount * 100), // paise, for the Razorpay widget
                'currency'  => 'INR',
                'key_id'    => $rzCfg['key_id'],
                'name'      => $config['app']['name'] ?? 'BharatPharmSys',
                'description' => ($isUpgradePurchase ? "Upgrade to $targetPlanName — " : '') . ucfirst($plan) . ' subscription',
                'prefill_name'    => $u['name'] ?? '',
                'prefill_email'   => $u['email'] ?? '',
                'prefill_contact' => $u['phone'] ?? '',
            ]);
        } catch (\Throwable $e) {
            http_response_code(502);
            echo json_encode(['success' => false, 'message' => 'Could not start payment: ' . publicError($e, 'please try again in a moment.')]);
        }
        break;

    // ---- pharmacy owner: confirm a Razorpay payment and activate the subscription ----
    case $path === '/subscription/verify' && $method === 'POST':
        $ac->requireRole('pharmacy_owner');
        $pid = $ac->scopedPharmacyId();
        $body = json_decode(file_get_contents('php://input'), true) ?: [];
        header('Content-Type: application/json');
        if (!Security::checkCsrf($body['_csrf'] ?? null)) {
            http_response_code(419);
            echo json_encode(['success' => false, 'message' => 'Session expired. Please refresh the page.']);
            break;
        }
        $orderId   = (string)($body['razorpay_order_id'] ?? '');
        $paymentId = (string)($body['razorpay_payment_id'] ?? '');
        $signature = (string)($body['razorpay_signature'] ?? '');
        $rzCfg = $config['razorpay'] ?? [];
        $rz = new Razorpay($rzCfg['key_id'] ?? '', $rzCfg['key_secret'] ?? '');
        $payModel = new Payment($db);
        $row = $payModel->findByOrderId($pid, $orderId);
        if (!$row) {
            http_response_code(404);
            echo json_encode(['success' => false, 'message' => 'Payment record not found.']);
            break;
        }
        // Cryptographic proof this callback genuinely came from Razorpay for THIS order.
        if (!$rz->verifySignature($orderId, $paymentId, $signature)) {
            $payModel->markFailed((int)$row['id'], $pid);
            http_response_code(400);
            echo json_encode(['success' => false, 'message' => 'Payment could not be verified. If money was deducted, contact support.']);
            break;
        }
        $firstTime = $payModel->markPaid((int)$row['id'], $pid, $paymentId, $signature);
        if ($firstTime) {
            applySubscriptionPayment($db, $config, $row, $paymentId);
        }
        // If !$firstTime, this payment was already processed (e.g. a duplicate
        // callback) — we still report success without creating a 2nd subscription.
        $_SESSION['flash'] = ['type' => 'success', 'msg' => 'Payment received — your subscription is now active.'];
        echo json_encode(['success' => true]);
        break;

    // ---- pharmacy owner: start an automatic extra-medicine-capacity payment (create Razorpay order) ----
    case $path === '/subscription/addon/checkout' && $method === 'POST':
        $ac->requireRole('pharmacy_owner');
        $pid = $ac->scopedPharmacyId();
        $body = json_decode(file_get_contents('php://input'), true) ?: [];
        header('Content-Type: application/json');
        if (!Security::checkCsrf($body['_csrf'] ?? null)) {
            http_response_code(419);
            echo json_encode(['success' => false, 'message' => 'Session expired. Please refresh the page and try again.']);
            break;
        }
        $addonId = (int)($body['addon_id'] ?? 0);
        $pa = new PlatformAdmin($db);
        $pkg = $addonId ? $pa->findAddonPackage($addonId) : null;
        // Re-check EVERYTHING server-side — active, and assigned to this
        // pharmacy's own tier — never trust that the client only offered
        // what /subscription already filtered to. Fail-closed, same rule
        // as PlatformAdmin::listAddonPackages(): a package with no plan_id
        // is unassigned/unconfigured and is never purchasable, not "for
        // everyone" — otherwise a crafted request could still buy a
        // catalog entry the admin hasn't finished scoping yet.
        $phTierStmt = $db->prepare('SELECT plan_id FROM pharmacies WHERE id = :id LIMIT 1');
        $phTierStmt->execute(['id' => $pid]);
        $myPlanId = $phTierStmt->fetchColumn() ?: null;
        $applies = $pkg && !empty($pkg['is_active'])
            && $pkg['plan_id'] !== null && (int)$pkg['plan_id'] === (int)$myPlanId;
        if (!$applies) {
            http_response_code(400);
            echo json_encode(['success' => false, 'message' => 'That package is not available for your plan.']);
            break;
        }
        $rzCfg = $config['razorpay'] ?? [];
        $rz = new Razorpay($rzCfg['key_id'] ?? '', $rzCfg['key_secret'] ?? '');
        if (!$rz->isConfigured()) {
            http_response_code(503);
            echo json_encode(['success' => false, 'message' => 'Online payment is not set up yet. Please contact support.']);
            break;
        }
        try {
            $price = (float)$pkg['price'];
            $receipt = 'addon_' . $pid . '_' . time();
            $order = $rz->createOrder($price, $receipt, ['pharmacy_id' => $pid, 'addon_id' => $addonId]);
            $payModel = new Payment($db);
            $payModel->create($pid, 'addon', $price, $order['id'], null, $addonId);
            $u = $auth->user();
            echo json_encode([
                'success'   => true,
                'order_id'  => $order['id'],
                'amount'    => (int)round($price * 100), // paise, for the Razorpay widget
                'currency'  => 'INR',
                'key_id'    => $rzCfg['key_id'],
                'name'      => $config['app']['name'] ?? 'BharatPharmSys',
                'description' => '+' . (int)$pkg['extra_medicines'] . ' medicine capacity',
                'prefill_name'    => $u['name'] ?? '',
                'prefill_email'   => $u['email'] ?? '',
                'prefill_contact' => $u['phone'] ?? '',
            ]);
        } catch (\Throwable $e) {
            http_response_code(502);
            echo json_encode(['success' => false, 'message' => 'Could not start payment: ' . publicError($e, 'please try again in a moment.')]);
        }
        break;

    // ---- pharmacy owner: confirm a Razorpay payment and grant the extra medicine capacity ----
    case $path === '/subscription/addon/verify' && $method === 'POST':
        $ac->requireRole('pharmacy_owner');
        $pid = $ac->scopedPharmacyId();
        $body = json_decode(file_get_contents('php://input'), true) ?: [];
        header('Content-Type: application/json');
        if (!Security::checkCsrf($body['_csrf'] ?? null)) {
            http_response_code(419);
            echo json_encode(['success' => false, 'message' => 'Session expired. Please refresh the page.']);
            break;
        }
        $orderId   = (string)($body['razorpay_order_id'] ?? '');
        $paymentId = (string)($body['razorpay_payment_id'] ?? '');
        $signature = (string)($body['razorpay_signature'] ?? '');
        $rzCfg = $config['razorpay'] ?? [];
        $rz = new Razorpay($rzCfg['key_id'] ?? '', $rzCfg['key_secret'] ?? '');
        $payModel = new Payment($db);
        $row = $payModel->findByOrderId($pid, $orderId);
        if (!$row) {
            http_response_code(404);
            echo json_encode(['success' => false, 'message' => 'Payment record not found.']);
            break;
        }
        if (!$rz->verifySignature($orderId, $paymentId, $signature)) {
            $payModel->markFailed((int)$row['id'], $pid);
            http_response_code(400);
            echo json_encode(['success' => false, 'message' => 'Payment could not be verified. If money was deducted, contact support.']);
            break;
        }
        $firstTime = $payModel->markPaid((int)$row['id'], $pid, $paymentId, $signature);
        if ($firstTime) {
            applyAddonPayment($db, $row, $paymentId);
        }
        $_SESSION['flash'] = ['type' => 'success', 'msg' => 'Payment received — your extra medicine capacity is active now.'];
        echo json_encode(['success' => true]);
        break;

    // ---- Razorpay webhook (server-to-server, no login/session/CSRF — verified by signature) ----
    // Optional reliability net: if the owner's browser closes right after paying,
    // before /subscription/verify runs, this still activates the subscription.
    // Configure the SAME URL in Razorpay Dashboard -> Settings -> Webhooks, and
    // set config['razorpay']['webhook_secret'] to the secret shown there.
    // If webhook_secret is left blank, this endpoint deliberately does nothing
    // (never processes an unverified payload) — the checkout flow above already
    // works fully without a webhook configured.
    case $path === '/webhooks/razorpay' && $method === 'POST':
        $rawBody = file_get_contents('php://input');
        $sig = $_SERVER['HTTP_X_RAZORPAY_SIGNATURE'] ?? '';
        $webhookSecret = $config['razorpay']['webhook_secret'] ?? '';
        header('Content-Type: application/json');
        if ($webhookSecret === '' || !Razorpay::verifyWebhookSignature($rawBody, $sig, $webhookSecret)) {
            // Never processed — but recorded, so a wrong webhook secret shows up on Settings -> Razorpay instead of
            // payments silently relying on the browser callback alone. Nothing from the payload is stored.
            error_log('Razorpay webhook rejected: ' . ($webhookSecret === '' ? 'RAZORPAY_WEBHOOK_SECRET is not set' : 'signature does not match'));
            try { (new PlatformSettings($db))->set('razorpay.webhook.last_rejected_at', date('Y-m-d H:i:s')); } catch (\Throwable $e) { /* best effort */ }
            http_response_code(200); // ack quietly; never process an unverified payload
            echo json_encode(['ok' => true, 'processed' => false]);
            break;
        }
        $evt = json_decode($rawBody, true) ?: [];
        $eventType = $evt['event'] ?? '';
        try {
            $ps = new PlatformSettings($db);
            $ps->set('razorpay.webhook.last_ok_at', date('Y-m-d H:i:s'));
            $ps->set('razorpay.webhook.last_event', mb_substr(preg_replace('/[^a-z._]/', '', (string)$eventType), 0, 60));
        } catch (\Throwable $e) { /* best effort */ }
        if (in_array($eventType, ['payment.captured', 'order.paid'], true)) {
            $entity = $evt['payload']['payment']['entity'] ?? [];
            $orderId = (string)($entity['order_id'] ?? '');
            $paymentId = (string)($entity['id'] ?? '');
            if ($orderId !== '' && $paymentId !== '') {
                $payModel = new Payment($db);
                // Webhook is a trusted, already-signature-verified server call, so
                // it may look up the order across all pharmacies (no session exists here).
                $row = $payModel->findByPaymentIdOrOrderIdAny($orderId, $paymentId);
                if ($row && $row['status'] !== 'paid') {
                    $markedNow = $payModel->markPaid((int)$row['id'], (int)$row['pharmacy_id'], $paymentId, 'webhook');
                    // markPaid()'s guarded UPDATE is the real idempotency check
                    // (also covers the browser callback racing this same
                    // webhook) — only apply the payment's effect if THIS call
                    // was the one that actually flipped it to paid.
                    if ($markedNow) {
                        if (!empty($row['addon_id'])) {
                            applyAddonPayment($db, $row, $paymentId);
                        } else {
                            applySubscriptionPayment($db, $config, $row, $paymentId);
                        }
                    }
                } elseif (!$row) {
                    // Not an existing-pharmacy renewal — check if it's a NEW self-signup
                    // that paid but whose browser closed before /signup/verify ran.
                    $pendingModel = new PendingSignup($db);
                    $pending = $pendingModel->findByOrderId($orderId);
                    if ($pending) {
                        createAccountFromPendingSignup($db, $config, $pendingModel, $pending, $paymentId);
                    }
                }
            }
        }
        // Referral commission reversals for money that went back to the customer (signature-verified events only).
        // A refund made from the Razorpay dashboard arrives here; a refund made in the app is keyed by the same
        // Razorpay refund id, so whichever arrives second changes nothing. The amount is the refund entity's own.
        if ($eventType === 'refund.processed') {
            $rf = $evt['payload']['refund']['entity'] ?? [];
            if (!empty($rf['id']) && !empty($rf['payment_id']) && (int)($rf['amount'] ?? 0) > 0) {
                try { referral()->afterRefund((string)$rf['payment_id'], (int)$rf['amount'], 'refund:' . $rf['id'], 'Razorpay refund ' . $rf['id']); }
                catch (\Throwable $e) { error_log('webhook referral refund failed: ' . $e->getMessage()); }
            }
        } elseif (str_starts_with($eventType, 'payment.dispute.')) {
            $dp = $evt['payload']['dispute']['entity'] ?? [];
            $dPay = (string)($dp['payment_id'] ?? ($evt['payload']['payment']['entity']['id'] ?? ''));
            if (!empty($dp['id']) && $dPay !== '') {
                try {
                    if ($eventType === 'payment.dispute.lost') {
                        referral()->afterRefund($dPay, (int)($dp['amount'] ?? 0), 'dispute:' . $dp['id'], 'Razorpay dispute ' . $dp['id'] . ' lost');
                    } elseif ($eventType === 'payment.dispute.created') {
                        referral()->flags->raise('dispute', 'Customer dispute ' . $dp['id'] . ' opened on payment ' . $dPay . ' — commissions stay held/visible; they are reversed automatically if the dispute is lost.',
                            null, null, $dPay, 'high', 'dispute:' . $dp['id']);
                    }
                } catch (\Throwable $e) { error_log('webhook referral dispute failed: ' . $e->getMessage()); }
            }
        }
        echo json_encode(['ok' => true, 'processed' => true]);
        break;

    // ---- super admin: reset a pharmacy owner's password ----
    case $path === '/admin/reset-owner' && $method === 'POST':
        $ac->requireRole('super_admin');
        if (!Security::checkCsrf($_POST['_csrf'] ?? null)) { http_response_code(419); echo 'Session expired.'; break; }
        $pr = new PasswordReset($db, $config['security'], makeMailer());
        $pid = (int)($_POST['pharmacy_id'] ?? 0);
        try {
            $owner = $pr->ownerOfPharmacy($pid);
            if (!$owner) throw new RuntimeException('This pharmacy has no owner account.');
            $newPass = trim($_POST['password'] ?? '');
            if ($newPass === '') {
                // generate one if left blank
                $alphabet='ABCDEFGHJKLMNPQRSTUVWXYZabcdefghijkmnpqrstuvwxyz23456789';
                $newPass=''; for($i=0;$i<10;$i++) $newPass.=$alphabet[random_int(0,strlen($alphabet)-1)];
            }
            $pr->adminResetOwner((int)$owner['id'], $newPass);
            logActivity($db, $_SESSION['user_id'], $pid, 'owner_pwreset', 'Owner password reset by Super Admin for pharmacy #' . $pid, ['target_type' => 'user', 'target_id' => (int)$owner['id']]);
            // email the owner + show once to admin
            $emailed = false;
            try {
                $loginUrl = rtrim($config['app']['base_url'] ?? '', '/') . '/login';
                $msg = "Your PharmaCloud password has been reset by the administrator.\n\n"
                     . "Login: $loginUrl\nEmail: {$owner['email']}\nNew password: $newPass\n\n"
                     . "Please log in and change it.";
                $emailed = makeMailer()->send($owner['email'], 'Your PharmaCloud password was reset', $msg);
            } catch (\Throwable $e) { $emailed = false; }
            $_SESSION['new_owner_creds'] = ['pharmacy'=>'(password reset)', 'code'=>'',
                'email'=>$owner['email'], 'password'=>$newPass, 'emailed'=>$emailed];
            $_SESSION['flash'] = ['type'=>'success', 'msg'=>'Owner password reset.'];
        } catch (\Throwable $e) {
            $_SESSION['flash'] = ['type'=>'error', 'msg'=>$e->getMessage()];
        }
        redirect('/admin/pharmacies');
        break;

    // ---- my account: change own password ----
    case $path === '/account':
        $ac->requireLogin();
        view('account/index', ['auth'=>$auth, 'user'=>$auth->user(),
            'csrf'=>Security::csrfToken(), 'flash'=>$_SESSION['flash'] ?? null]);
        unset($_SESSION['flash']);
        break;

    case $path === '/account/password' && $method === 'POST':
        $ac->requireLogin();
        if (!Security::checkCsrf($_POST['_csrf'] ?? null)) { http_response_code(419); echo 'Session expired.'; break; }
        $pr = new PasswordReset($db, $config['security']);
        try {
            $pr->changeOwn((int)$_SESSION['user_id'], $_POST['current_password'] ?? '', $_POST['new_password'] ?? '');
            logActivity($db, $_SESSION['user_id'], $auth->pharmacyId(), 'self_pwchange', '');
            // their session_token rotated -> log them out cleanly to re-login
            $auth->logout();
            $_SESSION['flash'] = ['type'=>'success', 'msg'=>'Password changed. Please log in again.'];
            redirect('/login');
        } catch (\Throwable $e) {
            logActivity($db, $_SESSION['user_id'], $auth->pharmacyId(), 'self_pwchange', 'Refused: ' . $e->getMessage(), ['status' => 'failure']);
            $_SESSION['flash'] = ['type'=>'error', 'msg'=>$e->getMessage()];
            redirect('/account');
        }
        break;

    // ---- forgot password: request a code ----
    case $path === '/forgot' && $method === 'GET':
        if ($auth->check()) redirect('/dashboard');
        view('auth/forgot', ['csrf'=>Security::csrfToken(), 'sent'=>false, 'error'=>null, 'email'=>'']);
        break;

    case $path === '/forgot' && $method === 'POST':
        if (!Security::checkCsrf($_POST['_csrf'] ?? null)) { http_response_code(419); echo 'Session expired.'; break; }
        $pr = new PasswordReset($db, $config['security'], makeMailer());
        $email = trim($_POST['email'] ?? '');
        try {
            // returns false for unknown, but we don't reveal that. Only a real request is audited (it is per-account
            // rate limited); probes for unknown emails are not, so this form can't be used to flood the audit log.
            if ($pr->requestReset($email)) auditPasswordResetEvent($db, $email, 'password_reset_request', 'Password reset code requested');
            view('auth/forgot', ['csrf'=>Security::csrfToken(), 'sent'=>true, 'error'=>null, 'email'=>$email]);
        } catch (\Throwable $e) {
            view('auth/forgot', ['csrf'=>Security::csrfToken(), 'sent'=>false, 'error'=>publicError($e, 'Something went wrong. Please try again.'), 'email'=>$email]);
        }
        break;

    // ---- forgot password: confirm code + set new password ----
    case $path === '/forgot/reset' && $method === 'POST':
        if (!Security::checkCsrf($_POST['_csrf'] ?? null)) { http_response_code(419); echo 'Session expired.'; break; }
        $pr = new PasswordReset($db, $config['security'], makeMailer());
        $email = trim($_POST['email'] ?? '');
        try {
            $pr->confirmReset($email, $_POST['code'] ?? '', $_POST['new_password'] ?? '');
            auditPasswordResetEvent($db, $email, 'password_reset', 'Password reset with an emailed code');
            $_SESSION['flash'] = ['type'=>'success', 'msg'=>'Password reset. Please log in.'];
            redirect('/login');
        } catch (\Throwable $e) {
            view('auth/forgot', ['csrf'=>Security::csrfToken(), 'sent'=>true, 'error'=>publicError($e, 'Something went wrong. Please try again.'), 'email'=>$email]);
        }
        break;

    default:
        http_response_code(404);
        view('layouts/404', []);
}
