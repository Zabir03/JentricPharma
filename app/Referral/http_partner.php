<?php
/**
 * Partner portal, referral links and card verification. Included by routes.php (index.php scope + $R).
 * Every handler re-derives who is asking from the server session (PartnerAuth::current re-reads the row and
 * its status on every request); ids in the URL/form only ever select among the signed-in partner's OWN records.
 */

use App\Core\Security;
use App\Core\MathCaptcha;
use App\Core\Crypto;
use App\Core\EmailOtp;
use App\Referral\{Audit, IdCard, Links, Money, PartnerAuth, Partners, RateLimit, ReferralException, Web};

$pauth = new PartnerAuth($db, (int)($config['security']['session_lifetime'] ?? 7200) ?: 7200);
$P = $R->partners();
$portal = Web::portalBase($config);
header('X-Frame-Options: DENY');
header('Referrer-Policy: same-origin');

$pview = function (string $name, array $data = []) use ($pauth, $R) {
    view('partner/' . $name, $data + ['me' => $pauth->current(), 'R' => $R, 'csrf' => Security::csrfToken(), 'flash' => Web::takeFlash()]);
};
$notFound = function () use ($pview) { http_response_code(404); $pview('message', ['title' => 'Not found', 'heading' => 'Page not found', 'body' => 'This page does not exist.']); };
$forbidden = function () use ($pview) { http_response_code(403); $pview('message', ['title' => 'Not available', 'heading' => 'Not available', 'body' => 'Your account does not have access to this page.']); };
$requireMe = function () use ($pauth): array {
    $me = $pauth->current();
    if (!$me) { Web::flash('error', 'Please sign in to continue.'); redirect('/partner/login'); }
    header('Cache-Control: private, no-store');
    return $me;
};
$postGuard = function () use ($pview): bool {
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') return true;
    if (Web::csrfOk()) return true;
    http_response_code(419);
    $pview('message', ['title' => 'Session expired', 'heading' => 'Session expired', 'body' => 'Please go back, refresh the page and try again.']);
    return false;
};
$notify = function (array $p, string $subject, string $text) use ($config): void {
    // security notices to the administrator's own email (detects a takeover of their account); best effort
    try {
        makeMailer()->send($p['email'], $subject, "Hello {$p['full_name']},\n\n$text\n\nIf this was not you, sign in, change your password and contact the platform team immediately.\n\n— " . ($config['app']['name'] ?? 'JentricPharma'));
    } catch (\Throwable $e) { error_log('partner notice mail failed: ' . $e->getMessage()); }
};
$linkUrl = fn(array $l) => $l['kind'] === 'customer' ? Web::baseUrl($config) . '/r/' . $l['token'] : $portal . '/partner/apply/' . $l['token'];

// ====================================================================================== public: referral link
if (preg_match('#^/r/([^/]+)$#', $path, $m)) {
    header('Cache-Control: no-store');
    header('X-Robots-Tag: noindex');
    $isCustomer = $auth->check();
    $partnerId = ($pp = $pauth->current()) ? (int)$pp['id'] : null;
    $clickStatus = $R->settings->bool('referral.enabled') ? $R->attribution()->captureClick($m[1], $isCustomer, $partnerId, Web::https($config)) : 'disabled';
    // The click is deliberately not recorded for someone already signed in (the administrator who owns the link, or an existing
    // account). Say so instead of silently dropping it — otherwise a test purchase made in that browser looks like a lost referral.
    if ($clickStatus === 'self' || $clickStatus === 'existing_customer') {
        $isOwner = $clickStatus === 'existing_customer' && $auth->roleSlug() === 'super_admin';
        $pview('message', ['title' => 'Referral link', 'notice' => $isOwner ? 'owner' : $clickStatus, 'heading' => 'This referral link was not applied',
            'body' => $clickStatus === 'self'
                ? 'You are signed in as an administrator of this referral link. Purchases made in this browser are never credited to you (self-referral protection). To check the link, open it in a private / incognito window or on the customer\'s own phone, and sign up with the customer\'s email and mobile number.'
                : ($isOwner
                    ? 'You are signed in as the Platform Owner, so this browser is not treated as a new customer. To test the link, open it in a private / incognito window.'
                    : 'You are signed in to an existing pharmacy account. Referral links only apply to new pharmacies signing up for the first time.'),
            'actions' => [['/pricing', 'Continue to plans (not referred)', false], [$clickStatus === 'self' ? '/partner/dashboard' : '/dashboard', 'Back to my account', true]]]);
        return;
    }
    redirect('/pricing');
}

// ====================================================================================== public: card verification
if (preg_match('#^/verify-partner/([A-Za-z0-9-]{4,30})$#', $path, $m)) {
    header('Cache-Control: no-store');
    header('X-Robots-Tag: noindex, nofollow');
    $card = null; $state = null;
    if (!RateLimit::hit($db, 'verify', Web::ip(), 60, 3600)) {
        http_response_code(429);
        $pview('verify', ['card' => null, 'state' => 'limited']);
        return;
    }
    $p = $P->findByCode($m[1]);
    $sig = (string)($_GET['s'] ?? '');
    if ($p && $p['card_issued_at'] && hash_equals(IdCard::signature($p), $sig)) { $card = $p; $state = IdCard::state($p); }
    $pview('verify', ['card' => $card, 'state' => $state]);
    return;
}

if (!$postGuard()) return;

switch (true) {
    case $path === '/partner':
        redirect($pauth->current() ? '/partner/dashboard' : '/partner/login');

    // ---------------------------------------------------------------- sign in / out / reset
    case $path === '/partner/login' && $method === 'GET':
        if ($pauth->current()) redirect('/partner/dashboard');
        $pview('login', ['error' => null, 'email' => '']);
        break;

    case $path === '/partner/login' && $method === 'POST':
        $email = trim((string)($_POST['email'] ?? ''));
        $res = $pauth->attempt($email, (string)($_POST['password'] ?? ''), Web::ip());
        if ($res['ok']) {
            Audit::log($db, Web::partnerActor($res['partner']), 'partner_login', 'Signed in to the partner portal', 'partner', (int)$res['partner']['id']);
            redirect('/partner/dashboard');
        }
        if (!empty($res['verify'])) {
            // Password accepted, email never verified: no session yet — a code goes to the address on the account first.
            $vp = $res['partner'];
            $_SESSION['_pverify'] = ['id' => (int)$vp['id'], 'at' => time()];
            try {
                (new EmailOtp($db, makeMailer(), $config['app']['name'] ?? 'JentricPharma'))->send('partner_login', (string)$vp['email'], Web::ip());
                $_SESSION['_pverify_notice'] = ['type' => 'success', 'msg' => 'To finish signing in, enter the 6-digit code we sent to your email address.'];
            } catch (\RuntimeException $e) {
                $_SESSION['_pverify_notice'] = ['type' => 'error', 'msg' => $e->getMessage()];
            }
            Audit::log($db, Web::partnerActor($vp), 'partner_login_verify_required', 'Password accepted; email address not yet verified — verification code requested', 'partner', (int)$vp['id']);
            redirect('/partner/verify-email');
        }
        Audit::log($db, ['type' => 'partner', 'id' => 0, 'label' => mb_substr($email, 0, 150) ?: '(blank)'], 'partner_login_failed', $res['message'], 'partner', null, 'failure');
        http_response_code(str_starts_with($res['message'], 'Too many') ? 429 : 200);
        $pview('login', ['error' => $res['message'], 'email' => $email]);
        break;

    case $path === '/partner/logout' && $method === 'POST':
        if ($me = $pauth->current()) Audit::log($db, Web::partnerActor($me), 'partner_logout', '', 'partner', (int)$me['id']);
        $pauth->logout();
        redirect('/partner/login');

    case $path === '/partner/forgot' && $method === 'GET':
        $pview('forgot', ['sent' => false, 'error' => null, 'email' => '']);
        break;

    case $path === '/partner/forgot' && $method === 'POST':
        $email = strtolower(trim((string)($_POST['email'] ?? '')));
        if (!RateLimit::hit($db, 'pforgot', Web::ip(), 10, 3600)) {
            http_response_code(429);
            $pview('forgot', ['sent' => false, 'error' => 'Too many requests. Please try again later.', 'email' => $email]);
            break;
        }
        if (filter_var($email, FILTER_VALIDATE_EMAIL) && ($r = $pauth->issueResetCode($email))) {
            try {
                makeMailer()->send($r['partner']['email'], 'Your partner portal reset code',
                    "Hello {$r['partner']['full_name']},\n\nYour password reset code is {$r['code']}. It expires in 15 minutes.\n\nIf you did not ask for this, ignore this email — your password has not changed.");
            } catch (\Throwable $e) { error_log('partner reset mail failed: ' . $e->getMessage()); }
            Audit::log($db, Web::partnerActor($r['partner'] + ['admin_code' => null, 'application_ref' => '']), 'partner_reset_requested', 'Reset code emailed', 'partner', (int)$r['partner']['id']);
        }
        $pview('forgot', ['sent' => true, 'error' => null, 'email' => $email]); // same answer whether or not the account exists
        break;

    case $path === '/partner/forgot/reset' && $method === 'POST':
        $email = strtolower(trim((string)($_POST['email'] ?? '')));
        try {
            $pauth->resetWithCode($email, trim((string)($_POST['code'] ?? '')), (string)($_POST['password'] ?? ''), (string)($_POST['password_confirm'] ?? ''), $config['security']);
            Audit::log($db, ['type' => 'partner', 'id' => 0, 'label' => $email], 'partner_password_reset', 'Password reset with an emailed code', 'partner', null);
            Web::flash('success', 'Password changed. Please sign in.');
            redirect('/partner/login');
        } catch (ReferralException $e) {
            $pview('forgot', ['sent' => true, 'error' => $e->getMessage(), 'email' => $email]);
        }
        break;

    // ---------------------------------------------------------------- mandatory email verification at sign-in
    // Reached only after a correct password for an approved partner whose address was never verified. The session is
    // started only after a code sent to the address ON THE ACCOUNT is accepted; the address then locks for good.
    case $path === '/partner/verify-email':
        $pv = $_SESSION['_pverify'] ?? null;
        if (!is_array($pv) || empty($pv['id']) || time() - (int)($pv['at'] ?? 0) > 900) {
            unset($_SESSION['_pverify'], $_SESSION['_pverify_notice']);
            Web::flash('error', 'Please sign in again.');
            redirect('/partner/login');
        }
        $vp = $P->find((int)$pv['id']);
        if (!$vp || $vp['status'] !== 'approved') { unset($_SESSION['_pverify'], $_SESSION['_pverify_notice']); redirect('/partner/login'); }
        if (!empty($vp['email_verified_at'])) {
            unset($_SESSION['_pverify'], $_SESSION['_pverify_notice']);
            Web::flash('success', 'Your email address is already verified. Please sign in.');
            redirect('/partner/login');
        }
        $otp = new EmailOtp($db, makeMailer(), $config['app']['name'] ?? 'JentricPharma');
        if ($method === 'POST') {
            try {
                if (($_POST['action'] ?? '') === 'resend') {
                    $otp->send('partner_login', (string)$vp['email'], Web::ip());
                    $_SESSION['_pverify_notice'] = ['type' => 'success', 'msg' => 'A new code has been sent.'];
                } else {
                    $otp->verify('partner_login', (string)$vp['email'], (string)($_POST['code'] ?? ''));
                    if (!$pauth->markEmailVerified((int)$vp['id'], (string)$vp['email'])) throw new \RuntimeException('Please sign in again.');
                    $otp->consume('partner_login', (string)$vp['email']);
                    unset($_SESSION['_pverify'], $_SESSION['_pverify_notice']);
                    $vp = $P->find((int)$vp['id']);
                    $pauth->establish($vp);
                    Audit::log($db, Web::partnerActor($vp), 'partner_email_verified', 'Email address verified with a one-time code (now permanent); signed in', 'partner', (int)$vp['id']);
                    redirect('/partner/dashboard');
                }
            } catch (\RuntimeException $e) {
                if (($_POST['action'] ?? '') !== 'resend') {
                    Audit::log($db, Web::partnerActor($vp), 'partner_email_verify_failed', $e->getMessage(), 'partner', (int)$vp['id'], 'failure');
                }
                $_SESSION['_pverify_notice'] = ['type' => 'error', 'msg' => $e->getMessage()];
            }
            redirect('/partner/verify-email');
        }
        $notice = $_SESSION['_pverify_notice'] ?? null; unset($_SESSION['_pverify_notice']);
        header('Cache-Control: no-store');
        $pview('verify_email', ['email' => (string)$vp['email'], 'notice' => $notice]);
        break;

    // ---------------------------------------------------------------- applications: prove the email first (mandatory)
    case $path === '/partner/apply/email-otp' && $method === 'POST':
        header('Content-Type: application/json');
        header('Cache-Control: no-store');
        $olink = $R->links()->resolve((string)($_POST['link'] ?? ''), ['invite_co', 'invite_state', 'invite_district']);
        if (!$olink || !$R->settings->bool('referral.enabled')) {
            http_response_code(404);
            echo json_encode(['success' => false, 'message' => 'This invitation link is not valid.']);
            break;
        }
        $otpEmail = EmailOtp::normalize((string)($_POST['email'] ?? ''));
        $otp = new EmailOtp($db, makeMailer(), $config['app']['name'] ?? 'JentricPharma');
        try {
            if (!EmailOtp::isValidEmail($otpEmail)) throw new \RuntimeException('Enter a valid email address.');
            if (($_POST['action'] ?? '') === 'send') {
                $dup = $db->prepare('SELECT COUNT(*) FROM partners WHERE email = ?');
                $dup->execute([$otpEmail]);
                if ((int)$dup->fetchColumn() > 0) throw new \RuntimeException('An application with this email already exists.');
                $otp->send('partner_apply', $otpEmail, Web::ip());
                echo json_encode(['success' => true, 'message' => 'We sent a 6-digit code to ' . $otpEmail . '. It expires in 10 minutes.']);
            } else {
                $otp->verify('partner_apply', $otpEmail, (string)($_POST['code'] ?? ''));
                echo json_encode(['success' => true, 'verified' => true, 'message' => 'Email verified.']);
            }
        } catch (\RuntimeException $e) {
            http_response_code(422);
            echo json_encode(['success' => false, 'message' => $e->getMessage()]);
        } catch (\Throwable $e) {
            error_log('partner apply email otp failed: ' . $e->getMessage());
            http_response_code(500);
            echo json_encode(['success' => false, 'message' => 'Something went wrong. Please try again.']);
        }
        break;

    // ---------------------------------------------------------------- applications through an invitation link
    case (bool)preg_match('#^/partner/apply/([a-f0-9]{32})$#', $path, $m):
        $token = $m[1];
        $link = $R->links()->resolve($token, ['invite_co', 'invite_state', 'invite_district']);
        if (!$link || !$R->settings->bool('referral.enabled')) {
            http_response_code(404);
            $pview('message', ['title' => 'Invitation not valid', 'heading' => 'This invitation link is not valid',
                'body' => 'It may have expired, been used up or been withdrawn. Ask the person who invited you for a new link.']);
            break;
        }
        $tier = ['invite_co' => 'co', 'invite_state' => 'state', 'invite_district' => 'district'][$link['kind']];
        $fixedState = $tier === 'district' ? (int)$link['owner_state_id'] : null;
        $form = ['link' => $link, 'tier' => $tier, 'fixedState' => $fixedState, 'old' => [], 'error' => null];
        if ($method === 'GET') {
            if (empty($_SESSION['_apply_clicked'][$link['id']])) { $R->links()->countClick((int)$link['id']); $_SESSION['_apply_clicked'][$link['id']] = 1; }
            $pview('apply', $form + ['captcha' => MathCaptcha::issue()]);
            break;
        }
        $old = array_diff_key($_POST, array_flip(['password', 'password_confirm', '_csrf', 'captcha_answer', 'captcha_id', 'pan']));
        // if the form is shown again after an error, keep the email field confirmed when this session already verified it
        $applyVerified = function () use ($db): string {
            $e = EmailOtp::normalize((string)($_POST['email'] ?? ''));
            return ($e !== '' && (new EmailOtp($db, makeMailer()))->proof('partner_apply', $e) !== null) ? $e : '';
        };
        $stored = [];
        try {
            if (!RateLimit::hit($db, 'apply', Web::ip(), max(1, $R->settings->int('referral.apply_per_ip_per_hour')), 3600)) {
                throw new ReferralException('Too many applications from this connection. Please try again in an hour.');
            }
            $cap = MathCaptcha::verify($_POST['captcha_id'] ?? null, $_POST['captcha_answer'] ?? null);
            if ($cap !== MathCaptcha::OK) throw new ReferralException(MathCaptcha::message($cap));
            $v = $P->validateApplicant($_POST, true);
            // Mandatory: this browser session must have verified exactly this address with a one-time code (server-side check).
            $emailVerifiedAt = (new EmailOtp($db, makeMailer()))->proof('partner_apply', $v['email']);
            if ($emailVerifiedAt === null) throw new ReferralException('Please verify your email address with the 6-digit code before submitting.');
            $parent = $link['partner_id'] ? $P->find((int)$link['partner_id']) : null;
            $stateId = $tier === 'co' ? null : ($fixedState ?: Web::intParam($_POST, 'state_id'));
            [$sid, $did] = $P->validatePlacement($tier, $parent, $stateId, $tier === 'district' ? Web::intParam($_POST, 'district_id') : null, $R->geo());
            $stored = $P->storeKycFiles($_FILES, true);
            $id = $P->insert($tier, $parent ? (int)$parent['id'] : null, $sid, $did, $v, $stored, (int)$link['id'], Security::hashPassword($v['password'], $config['security']), null, $emailVerifiedAt);
            (new EmailOtp($db, makeMailer()))->consume('partner_apply', $v['email']);
            $row = $P->find($id);
            Audit::log($db, ['type' => 'partner', 'id' => $id, 'label' => $v['name'] . ' (' . $row['application_ref'] . ')'], 'partner_applied',
                'Applied as ' . Partners::TIERS[$tier] . ' via link #' . $link['id'] . ($parent ? ' of ' . $parent['admin_code'] : '') . ' — ' . $R->geo()->label($sid, $did), 'partner', $id);
            try {
                makeMailer()->send($v['email'], 'Application received — ' . $row['application_ref'],
                    "Hello {$v['name']},\n\nThank you for applying to become a " . Partners::TIERS[$tier] . ". Your application reference is {$row['application_ref']}.\n\nThe platform team will review your details and documents. You will be able to sign in at {$portal}/partner/login once it is approved.");
            } catch (\Throwable $e) { error_log('partner application mail failed: ' . $e->getMessage()); }
            $_SESSION['_apply_done'] = $row['application_ref'];
            redirect('/partner/apply-done');
        } catch (ReferralException $e) {
            $P->deleteKycFiles($stored);
            http_response_code(422);
            $pview('apply', array_merge($form, ['old' => $old, 'error' => $e->getMessage(), 'captcha' => MathCaptcha::issue(), 'verifiedEmail' => $applyVerified()]));
        } catch (\Throwable $e) {
            $P->deleteKycFiles($stored);
            error_log('partner application failed: ' . $e->getMessage());
            http_response_code(500);
            $pview('apply', array_merge($form, ['old' => $old, 'error' => 'Something went wrong while saving your application. Please try again.', 'captcha' => MathCaptcha::issue(), 'verifiedEmail' => $applyVerified()]));
        }
        break;

    case $path === '/partner/apply-done':
        $ref = $_SESSION['_apply_done'] ?? null;
        if (!$ref) redirect('/partner/login');
        $pview('message', ['title' => 'Application received', 'heading' => 'Application received',
            'body' => 'Your application reference is ' . $ref . '. Keep it for your records. We will email you once it has been reviewed; you can sign in after it is approved.']);
        break;

    case $path === '/partner/captcha' && $method === 'POST':
        header('Content-Type: application/json');
        header('Cache-Control: no-store');
        echo json_encode(['success' => true, 'captcha' => MathCaptcha::refresh(is_string($_POST['captcha_id'] ?? null) ? $_POST['captcha_id'] : null)]);
        break;

    // ---------------------------------------------------------------- signed-in area
    case $path === '/partner/dashboard':
        $me = $requireMe();
        $data = ['wallet' => $P->can($me, 'earnings') ? $R->commissions()->wallet((int)$me['id']) : null,
            'recent' => $P->can($me, 'earnings') ? $R->commissions()->entries((int)$me['id'], 1, 5, $me['tier'] === 'district')['rows'] : [],
            'children' => in_array($me['tier'], ['co', 'state'], true) && $P->can($me, 'view_stats') ? $P->children((int)$me['id']) : [],
            'customerCount' => 0, 'bank' => $P->can($me, 'payouts') ? $R->payouts()->currentBank((int)$me['id']) : null];
        // referral figures — all from the server's own records (attributions, link counters and the commission ledger)
        $data['stats'] = $P->can($me, 'earnings') ? $R->commissions()->stats((int)$me['id']) : null;
        $data['testMode'] = $R->paymentsTestMode;
        if ($me['tier'] === 'district') {
            $c = $db->prepare("SELECT COUNT(*) FROM referral_attributions WHERE partner_id = ? AND status = 'active'");
            $c->execute([(int)$me['id']]);
            $data['customerCount'] = (int)$c->fetchColumn();
            $l = $db->prepare("SELECT COUNT(*) AS links, COALESCE(SUM(clicks), 0) AS clicks FROM partner_links WHERE partner_id = ? AND kind = 'customer'");
            $l->execute([(int)$me['id']]);
            $data['linkStats'] = array_map('intval', $l->fetch(PDO::FETCH_ASSOC));
        }
        $pview('dashboard', $data);
        break;

    case $path === '/partner/links' && $method === 'GET':
        $me = $requireMe();
        $kind = ['co' => 'invite_state', 'state' => 'invite_district', 'district' => 'customer'][$me['tier']];
        if ($kind === 'invite_state' && !$P->can($me, 'invite_state')) { $forbidden(); break; }
        $rows = $R->links()->forPartner((int)$me['id'], $kind);
        $pview('links', ['kind' => $kind, 'rows' => $rows, 'linkUrl' => $linkUrl]);
        break;

    case $path === '/partner/links/create' && $method === 'POST':
        $me = $requireMe();
        $kind = ['co' => 'invite_state', 'state' => 'invite_district', 'district' => 'customer'][$me['tier']];
        if ($kind === 'invite_state' && !$P->can($me, 'invite_state')) { $forbidden(); break; }
        try {
            $active = array_filter($R->links()->forPartner((int)$me['id'], $kind), fn($l) => !$l['revoked_at']);
            if (count($active) >= 20) throw new ReferralException('You already have 20 active links. Revoke one you no longer use first.');
            $max = trim((string)($_POST['max_uses'] ?? '')) === '' ? null : (int)$_POST['max_uses'];
            $exp = trim((string)($_POST['expires_on'] ?? '')) === '' ? null : trim((string)$_POST['expires_on']) . ' 23:59:59';
            $l = $R->links()->create((int)$me['id'], $kind, $kind === 'invite_district' ? (int)$me['state_id'] : null, (string)($_POST['label'] ?? ''), $max, $exp, null);
            Audit::log($db, Web::partnerActor($me), 'partner_link_create', Links::KINDS[$kind] . ' #' . $l['id'] . ' created', 'partner_link', $l['id']);
            Web::flash('success', 'Link created.');
        } catch (ReferralException $e) { Web::flash('error', $e->getMessage()); }
        redirect('/partner/links');

    case $path === '/partner/links/revoke' && $method === 'POST':
        $me = $requireMe();
        $id = Web::intParam($_POST, 'id');
        if ($R->links()->revoke($id, (int)$me['id'], 'partner ' . $me['admin_code'])) {
            Audit::log($db, Web::partnerActor($me), 'partner_link_revoke', 'Link #' . $id . ' revoked', 'partner_link', $id);
            Web::flash('success', 'Link revoked. It can no longer be used.');
        } else Web::flash('error', 'That link was not found or is already revoked.');
        redirect('/partner/links');

    case $path === '/partner/network':
        $me = $requireMe();
        if ($me['tier'] === 'district' || !$P->can($me, 'view_network')) { $forbidden(); break; }
        $showPending = $me['tier'] === 'state' || $P->can($me, 'view_applications');
        $rows = array_values(array_filter($P->children((int)$me['id']), fn($c) => $showPending || $c['status'] !== 'pending'));
        $pview('network', ['rows' => $rows, 'showPending' => $showPending]);
        break;

    case $path === '/partner/customers':
        $me = $requireMe();
        if ($me['tier'] !== 'district') { $forbidden(); break; }
        $page = max(1, Web::intParam($_GET, 'page'));
        $rows = $R->attribution()->customersOf((int)$me['id'], $page, 26); // one extra row only tells us whether a next page exists
        $pview('customers', ['rows' => array_slice($rows, 0, 25), 'page' => $page, 'hasMore' => count($rows) > 25]);
        break;

    case $path === '/partner/earnings':
        $me = $requireMe();
        if (!$P->can($me, 'earnings')) { $forbidden(); break; }
        $page = max(1, Web::intParam($_GET, 'page'));
        $pview('earnings', ['wallet' => $R->commissions()->wallet((int)$me['id']), 'ledger' => $R->commissions()->entries((int)$me['id'], $page, 25, $me['tier'] === 'district'),
            'byPlan' => $R->commissions()->byPlan((int)$me['id']), 'holdingDays' => $R->settings->int('referral.holding_days')]);
        break;

    case $path === '/partner/payouts' && $method === 'GET':
        $me = $requireMe();
        if (!$P->can($me, 'payouts')) { $forbidden(); break; }
        $pview('payouts', ['wallet' => $R->commissions()->wallet((int)$me['id']), 'rows' => $R->payouts()->listForPartner((int)$me['id']),
            'bank' => $R->payouts()->currentBank((int)$me['id']), 'min' => $R->settings->int('referral.min_payout_paise')]);
        break;

    case $path === '/partner/payouts/request' && $method === 'POST':
        $me = $requireMe();
        if (!$P->can($me, 'payouts')) { $forbidden(); break; }
        try {
            if (!$pauth->verifyPassword($me, (string)($_POST['password'] ?? ''))) throw new ReferralException('Your password is incorrect.');
            $amount = Money::toPaise($_POST['amount'] ?? '', false);
            $id = $R->payouts()->request($me, $amount);
            Audit::log($db, Web::partnerActor($me), 'partner_payout_request', 'Requested payout #' . $id . ' of ' . Money::fmt($amount), 'partner_payout', $id);
            $notify($me, 'Payout requested', 'A payout of ' . Money::fmt($amount) . ' was requested from your partner account.');
            Web::flash('success', 'Payout of ' . Money::fmt($amount) . ' requested. The platform team will review it.');
        } catch (ReferralException $e) {
            Audit::log($db, Web::partnerActor($me), 'partner_payout_request', 'Refused: ' . $e->getMessage(), 'partner', (int)$me['id'], 'failure');
            Web::flash('error', $e->getMessage());
        }
        redirect('/partner/payouts');

    case $path === '/partner/payouts/cancel' && $method === 'POST':
        $me = $requireMe();
        if (!$P->can($me, 'payouts')) { $forbidden(); break; }
        $id = Web::intParam($_POST, 'id');
        if ($R->payouts()->cancelByPartner($id, (int)$me['id'])) {
            Audit::log($db, Web::partnerActor($me), 'partner_payout_cancel', 'Cancelled payout #' . $id, 'partner_payout', $id);
            Web::flash('success', 'Payout request cancelled.');
        } else Web::flash('error', 'Only a request that has not been reviewed yet can be cancelled.');
        redirect('/partner/payouts');

    case $path === '/partner/bank' && $method === 'GET':
        $me = $requireMe();
        if (!$P->can($me, 'payouts')) { $forbidden(); break; }
        $pview('bank', ['bank' => $R->payouts()->currentBank((int)$me['id']), 'error' => null]);
        break;

    case $path === '/partner/bank' && $method === 'POST':
        $me = $requireMe();
        if (!$P->can($me, 'payouts')) { $forbidden(); break; }
        try {
            if (!$pauth->verifyPassword($me, (string)($_POST['password'] ?? ''))) throw new ReferralException('Your password is incorrect.');
            $bid = $R->payouts()->saveBank((int)$me['id'], $_POST);
            Audit::log($db, Web::partnerActor($me), 'partner_bank_saved', 'Bank details submitted for verification (account ending ' . substr(preg_replace('/\D/', '', (string)$_POST['account_number']), -4) . ')', 'partner_bank', $bid);
            $notify($me, 'Your bank details were changed', 'New bank details (account ending ' . substr(preg_replace('/\D/', '', (string)$_POST['account_number']), -4) . ') were saved on your partner account. Payouts are paused until the platform team verifies them.');
            Web::flash('success', 'Bank details saved. They will be verified by the platform team before your next payout.');
            redirect('/partner/bank');
        } catch (ReferralException $e) {
            http_response_code(422);
            $pview('bank', ['bank' => $R->payouts()->currentBank((int)$me['id']), 'error' => $e->getMessage()]);
        }
        break;

    case $path === '/partner/kyc' && $method === 'GET':
        $me = $requireMe();
        $pview('kyc', ['error' => null]);
        break;

    case $path === '/partner/kyc' && $method === 'POST':
        $me = $requireMe();
        $stored = [];
        try {
            if ($me['kyc_status'] === 'approved') throw new ReferralException('Your KYC is already approved. Contact the platform team to change it.');
            $stored = $P->storeKycFiles($_FILES, false);
            $P->replaceKyc((int)$me['id'], $stored, $_POST['id_doc_type'] ?? null, $_POST['pan'] ?? null);
            Audit::log($db, Web::partnerActor($me), 'partner_kyc_updated', 'KYC resubmitted: ' . implode(', ', array_keys($stored)) . (trim((string)($_POST['pan'] ?? '')) !== '' ? ' + PAN' : ''), 'partner', (int)$me['id']);
            Web::flash('success', 'Thank you — your documents were submitted for review.');
            redirect('/partner/kyc');
        } catch (ReferralException $e) {
            $P->deleteKycFiles($stored);
            http_response_code(422);
            $pview('kyc', ['error' => $e->getMessage()]);
        }
        break;

    case $path === '/partner/kyc/file':
        $me = $requireMe();
        $k = ($_GET['k'] ?? '') === 'photo' ? 'photo' : 'id_doc';
        Audit::log($db, Web::partnerActor($me), 'partner_kyc_view', 'Viewed own ' . $k, 'partner', (int)$me['id']);
        if (!Web::sendKycFile($me[$k . '_file'] ?? null, $me[$k . '_mime'] ?? null)) $notFound();
        break;

    case $path === '/partner/profile':
        $me = $requireMe();
        $pview('profile', ['error' => null]);
        break;

    case $path === '/partner/password' && $method === 'POST':
        $me = $requireMe();
        try {
            $pauth->changePassword($me, (string)($_POST['current_password'] ?? ''), (string)($_POST['password'] ?? ''), (string)($_POST['password_confirm'] ?? ''), $config['security']);
            Audit::log($db, Web::partnerActor($me), 'partner_password_change', 'Password changed; other sessions signed out', 'partner', (int)$me['id']);
            $notify($me, 'Your password was changed', 'The password of your partner account was changed.');
            Web::flash('success', 'Password changed. Any other signed-in devices have been signed out.');
            redirect('/partner/profile');
        } catch (ReferralException $e) {
            http_response_code(422);
            $pview('profile', ['error' => $e->getMessage()]);
        }
        break;

    case $path === '/partner/id-card':
        $me = $requireMe();
        if ($me['kyc_status'] !== 'approved' || !$me['admin_code'] || !$me['card_issued_at']) {
            Web::flash('error', 'Your ID card becomes available once your KYC has been approved.');
            redirect('/partner/dashboard');
        }
        Audit::log($db, Web::partnerActor($me), 'partner_card_download', 'Downloaded ID card', 'partner', (int)$me['id']);
        Web::pdf(IdCard::render($me, $config['app']['name'] ?? 'JentricPharma', Web::baseUrl($config), (string)($config['mail']['from_email'] ?? '')), 'id-card-' . $me['admin_code'] . '.pdf');
        break;

    default:
        $notFound();
}
