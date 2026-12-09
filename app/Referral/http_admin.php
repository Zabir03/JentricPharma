<?php
/**
 * Platform Owner screens for the referral programme (/admin/referrals/*). Super Admin only; every change is a
 * POST with a CSRF token and is written to the audit log. Included by routes.php (index.php scope + $R).
 */

use App\Core\Security;
use App\Referral\{Audit, Commissions, IdCard, Links, Money, Partners, ReferralException, Web};

$ac->requireRole('super_admin');
header('Cache-Control: private, no-store');
if ($method === 'POST' && !Web::csrfOk()) { http_response_code(419); echo 'Session expired. Go back, refresh the page and try again.'; return; }

$P = $R->partners();
$uid = (int)$_SESSION['user_id'];
$actor = Web::userActor();
$aview = function (string $name, array $data = []) use ($auth, $R) {
    view('admin/referrals/' . $name, $data + ['auth' => $auth, 'R' => $R, 'csrf' => Security::csrfToken(), 'flash' => Web::takeFlash()]);
};
$back = function (string $fallback): void {
    $to = (string)($_POST['_back'] ?? '');
    redirect(preg_match('#^/admin/referrals[\w/\-?=&%.]*$#', $to) ? $to : $fallback);
};
$pid = Web::intParam($_POST, 'id');
$detail = '/admin/referrals/partner?id=' . $pid;

switch (true) {
    // ------------------------------------------------------------------ overview
    case $path === '/admin/referrals':
        // payment health: unfinished checkouts (paid at Razorpay but never confirmed here?), referred purchases that earned
        // nothing, and whether Razorpay's webhooks reach the site at all
        $since = date('Y-m-d H:i:s', time() - 7 * 86400); $settled = date('Y-m-d H:i:s', time() - 120);
        $u = $db->prepare("SELECT (SELECT COUNT(*) FROM pending_signups WHERE status = 'pending' AND created_at >= ? AND created_at <= ?)
                                + (SELECT COUNT(*) FROM payments WHERE status <> 'paid' AND razorpay_order_id IS NOT NULL AND created_at >= ? AND created_at <= ?)");
        $u->execute([$since, $settled, $since, $settled]);
        $nc = $db->query("SELECT COUNT(*) FROM referral_flags WHERE status = 'open' AND kind IN ('no_commission', 'commission_error', 'allocation_cap', 'attribution_error')")->fetchColumn();
        $ps = new \App\Models\PlatformSettings($db);
        $aview('overview', ['counts' => $P->counts(), 'totals' => $R->commissions()->totals(), 'flagsOpen' => $R->flags->countOpen(),
            'payouts' => $R->payouts()->queueCounts(), 'pendingBanks' => count($R->payouts()->pendingBanks()),
            'pending' => $P->search(['status' => 'pending'], 1, 10),
            'health' => ['unfinished' => (int)$u->fetchColumn(), 'noCommission' => (int)$nc, 'testMode' => $R->paymentsTestMode,
                'webhookOk' => $ps->get('razorpay.webhook.last_ok_at'), 'webhookRejected' => $ps->get('razorpay.webhook.last_rejected_at'),
                'enabled' => $R->settings->bool('referral.enabled'), 'rules' => (int)$db->query('SELECT COUNT(*) FROM commission_rules WHERE is_active = 1 AND (effective_to IS NULL OR effective_to > ' . $db->quote(date('Y-m-d H:i:s')) . ')')->fetchColumn()]]);
        break;

    // ------------------------------------------------------------------ partners
    case $path === '/admin/referrals/partners':
        $f = ['tier' => $_GET['tier'] ?? '', 'status' => in_array($_GET['status'] ?? '', ['pending', 'approved', 'rejected', 'suspended', 'deactivated'], true) ? $_GET['status'] : '',
            'kyc' => in_array($_GET['kyc'] ?? '', ['submitted', 'under_review', 'approved', 'rejected', 'reverify'], true) ? $_GET['kyc'] : '',
            'state_id' => Web::intParam($_GET, 'state_id'), 'q' => mb_substr(trim((string)($_GET['q'] ?? '')), 0, 100)];
        $aview('partners', ['f' => $f, 'res' => $P->search($f, max(1, Web::intParam($_GET, 'page')), 25), 'states' => $R->geo()->states(false)]);
        break;

    case $path === '/admin/referrals/partner' && $method === 'GET':
        $p = $P->find(Web::intParam($_GET, 'id'));
        if (!$p) { http_response_code(404); view('layouts/404'); break; }
        $id = (int)$p['id'];
        $aview('partner', ['p' => $p, 'children' => $P->children($id), 'wallet' => $R->commissions()->wallet($id),
            'ledger' => $R->commissions()->entries($id, max(1, Web::intParam($_GET, 'page')), 25, true),
            'payouts' => $R->payouts()->listForPartner($id, 20), 'bank' => $R->payouts()->currentBank($id),
            'links' => $R->links()->forPartner($id), 'history' => $P->regionHistory($id),
            'customers' => $p['tier'] === 'district' ? $R->attribution()->customersOf($id, 1, 50) : [],
            'states' => $R->geo()->states(), 'districts' => $p['state_id'] ? $R->geo()->districts((int)$p['state_id']) : [],
            'parents' => $p['tier'] === 'district' ? $P->approvedByTier('state') : ($p['tier'] === 'state' ? $P->approvedByTier('co') : []),
            'capUsed' => $P->capacityUsed($p['tier'], $p['state_id'] ? (int)$p['state_id'] : null, $p['district_id'] ? (int)$p['district_id'] : null, $id),
            'capLimit' => $P->capacityLimit($p['tier'], $p['state_id'] ? (int)$p['state_id'] : null, $p['district_id'] ? (int)$p['district_id'] : null),
            'tempPassword' => $_SESSION['ref_temp_pw'][$id] ?? null, 'portal' => Web::portalBase($config), 'base' => Web::baseUrl($config)]);
        unset($_SESSION['ref_temp_pw']);
        break;

    case $path === '/admin/referrals/partner/approve' && $method === 'POST':
        try {
            $override = trim((string)($_POST['override_reason'] ?? '')) ?: null;
            $r = $P->approve($pid, $uid, $override);
            Audit::log($db, $actor, 'partner_approve', 'Approved partner #' . $pid . ' as ' . $r['admin_code'] . ($override ? ' — capacity override: ' . $override : ''), 'partner', $pid);
            $p = $P->find($pid);
            try {
                makeMailer()->send($p['email'], 'Your application has been approved',
                    "Hello {$p['full_name']},\n\nYour application {$p['application_ref']} has been approved. Your administrator ID is {$r['admin_code']}.\n\nSign in at " . Web::portalBase($config) . '/partner/login with this email address and '
                    // an account the owner created never chose a password: it was given a temporary one
                    . ($p['invite_link_id'] ? 'the password you chose when applying.' : 'the temporary password the platform team gave you, then change it under Profile & password.'));
            } catch (\Throwable $e) { error_log('approve mail failed: ' . $e->getMessage()); }
            Web::flash('success', 'Approved. Administrator ID ' . $r['admin_code'] . ' issued.');
        } catch (ReferralException $e) {
            Audit::log($db, $actor, 'partner_approve', 'Refused for partner #' . $pid . ': ' . $e->getMessage(), 'partner', $pid, 'failure');
            Web::flash('error', $e->getMessage());
        }
        redirect($detail);

    case $path === '/admin/referrals/partner/status' && $method === 'POST':
        $action = (string)($_POST['action'] ?? '');
        try {
            $P->changeStatus($pid, $action, (string)($_POST['note'] ?? ''), $uid);
            Audit::log($db, $actor, 'partner_' . $action, ucfirst($action) . ' partner #' . $pid . ': ' . trim((string)($_POST['note'] ?? '')), 'partner', $pid);
            Web::flash('success', 'Done — the account is now ' . ['reject' => 'rejected', 'suspend' => 'suspended', 'reactivate' => 'active', 'deactivate' => 'deactivated'][$action] . '.');
        } catch (ReferralException $e) { Web::flash('error', $e->getMessage()); }
        redirect($detail);

    case $path === '/admin/referrals/partner/kyc' && $method === 'POST':
        try {
            $P->reviewKyc($pid, (string)($_POST['kyc_status'] ?? ''), (string)($_POST['note'] ?? ''), $uid);
            Audit::log($db, $actor, 'partner_kyc_review', 'KYC of partner #' . $pid . ' set to ' . $_POST['kyc_status'] . ': ' . trim((string)($_POST['note'] ?? '')), 'partner', $pid);
            Web::flash('success', 'KYC status updated.');
        } catch (ReferralException $e) { Web::flash('error', $e->getMessage()); }
        redirect($detail);

    case $path === '/admin/referrals/partner/kyc-file' && $method === 'GET':
        $p = $P->find(Web::intParam($_GET, 'id'));
        $k = ($_GET['k'] ?? '') === 'photo' ? 'photo' : 'id_doc';
        if ($p) Audit::log($db, $actor, 'partner_kyc_view', 'Viewed ' . $k . ' of partner #' . $p['id'], 'partner', (int)$p['id']);
        if (!$p || !Web::sendKycFile($p[$k . '_file'], $p[$k . '_mime'])) { http_response_code(404); echo 'File not found.'; }
        break;

    case $path === '/admin/referrals/partner/details' && $method === 'POST':
        // contact details only (name, email, mobile, address, qualification); region, role and KYC have their own audited actions
        try {
            $before = $P->find($pid);
            if (!$before) throw new ReferralException('Administrator not found.');
            $changed = $P->updateDetails($pid, $_POST);
            if ($changed) Audit::log($db, $actor, 'partner_details', 'Details of partner #' . $pid . ' changed: ' . implode('; ', array_map(fn($k, $c) => "$k: {$c[0]} → {$c[1]}", array_keys($changed), $changed)), 'partner', $pid);
            Web::flash('success', $changed ? 'Details saved.' : 'Nothing changed.');
        } catch (ReferralException $e) { Web::flash('error', $e->getMessage()); }
        redirect($detail);

    case $path === '/admin/referrals/partner/pan' && $method === 'POST':
        // full PAN on explicit request only (needed e.g. for TDS filing); every reveal is audited
        $p = $P->find($pid);
        $pan = $p ? \App\Core\Crypto::decrypt($p['pan_enc']) : null;
        Audit::log($db, $actor, 'partner_pan_reveal', 'Revealed PAN of partner #' . $pid, 'partner', $pid, $pan ? 'success' : 'failure');
        Web::flash($pan ? 'success' : 'error', $pan ? 'PAN: ' . $pan : 'The PAN could not be decrypted — check that PII_KEY is unchanged.');
        redirect($detail);

    case $path === '/admin/referrals/partner/permissions' && $method === 'POST':
        try {
            [$before, $after] = $P->setPermissions($pid, (array)($_POST['perms'] ?? []));
            Audit::log($db, $actor, 'partner_permissions', 'Permissions of partner #' . $pid . ': [' . implode(',', $before) . '] → [' . implode(',', $after) . ']', 'partner', $pid);
            Web::flash('success', 'Permissions saved.');
        } catch (ReferralException $e) { Web::flash('error', $e->getMessage()); }
        redirect($detail);

    case $path === '/admin/referrals/partner/reassign' && $method === 'POST':
        try {
            [$from, $to] = $P->reassign($pid, Web::intParam($_POST, 'state_id') ?: null, Web::intParam($_POST, 'district_id') ?: null, Web::intParam($_POST, 'parent_id') ?: null,
                (string)($_POST['reason'] ?? ''), $uid, $R->geo(), trim((string)($_POST['override_reason'] ?? '')) ?: null);
            Audit::log($db, $actor, 'partner_reassign', "Partner #$pid moved from $from to $to: " . trim((string)$_POST['reason']), 'partner', $pid);
            Web::flash('success', "Moved from $from to $to.");
        } catch (ReferralException $e) { Web::flash('error', $e->getMessage()); }
        redirect($detail);

    case $path === '/admin/referrals/partner/reset-password' && $method === 'POST':
        $p = $P->find($pid);
        if ($p) {
            $_SESSION['ref_temp_pw'][$pid] = $P->resetPassword($pid, $config['security']);
            Audit::log($db, $actor, 'partner_password_reset', 'Temporary password issued for partner #' . $pid . ' (all sessions signed out)', 'partner', $pid);
        }
        redirect($detail);

    case $path === '/admin/referrals/partner/card-reissue' && $method === 'POST':
        $p = $P->find($pid);
        if ($p && $p['status'] === 'approved') {
            $months = max(1, $R->settings->int('referral.card_valid_months'));
            $db->prepare('UPDATE partners SET card_issued_at = ?, card_valid_until = ? WHERE id = ?')->execute([date('Y-m-d H:i:s'), date('Y-m-d', strtotime("+$months months")), $pid]);
            Audit::log($db, $actor, 'partner_card_reissue', 'ID card re-issued for partner #' . $pid . ' (older QR codes stop verifying)', 'partner', $pid);
            Web::flash('success', 'Card re-issued. QR codes on older printed cards no longer verify.');
        } else Web::flash('error', 'Only an active administrator can be issued a card.');
        redirect($detail);

    case $path === '/admin/referrals/partner/card' && $method === 'GET':
        $p = $P->find(Web::intParam($_GET, 'id'));
        if (!$p || !$p['admin_code'] || !$p['card_issued_at']) { http_response_code(404); echo 'No card has been issued for this administrator.'; break; }
        Audit::log($db, $actor, 'partner_card_download', 'Downloaded ID card of partner #' . $p['id'], 'partner', (int)$p['id']);
        Web::pdf(IdCard::render($p, $config['app']['name'] ?? 'JentricPharma', Web::baseUrl($config), (string)($config['mail']['from_email'] ?? '')), 'id-card-' . $p['admin_code'] . '.pdf');
        break;

    case $path === '/admin/referrals/partner/adjust' && $method === 'POST':
        try {
            if (!Web::consumeOnce($_POST['_once'] ?? null)) throw new ReferralException('This adjustment was already submitted (or the page is out of date). Check the ledger before trying again.');
            $amt = Money::toPaise(ltrim((string)($_POST['amount'] ?? ''), '-'), false) * (($_POST['direction'] ?? '') === 'debit' ? -1 : 1);
            if (!$P->find($pid)) throw new ReferralException('Not found.');
            $eid = $R->commissions()->adjust($pid, $amt, (string)($_POST['reason'] ?? ''), $uid);
            Audit::log($db, $actor, 'referral_adjustment', 'Adjustment ' . Money::fmt($amt) . ' for partner #' . $pid . ': ' . trim((string)$_POST['reason']), 'commission_ledger', $eid);
            Web::flash('success', 'Adjustment of ' . Money::fmt($amt) . ' recorded.');
        } catch (ReferralException $e) { Web::flash('error', $e->getMessage()); }
        redirect($detail);

    case $path === '/admin/referrals/partner/new' && $method === 'GET':
        $aview('partner_new', ['states' => $R->geo()->states(), 'cos' => $P->approvedByTier('co'), 'stateAdmins' => $P->approvedByTier('state'),
            'districts' => [], 'error' => null, 'old' => []]);
        break;

    case $path === '/admin/referrals/partner/new' && $method === 'POST':
        $tier = (string)($_POST['tier'] ?? '');
        try {
            if (!isset(Partners::TIERS[$tier])) throw new ReferralException('Choose a role.');
            $stateId = $tier === 'co' ? null : (Web::intParam($_POST, 'state_id') ?: null);
            $districtId = $tier === 'district' ? (Web::intParam($_POST, 'district_id') ?: null) : null;
            $parentId = $tier === 'co' ? 0 : Web::intParam($_POST, 'parent_id');
            if ($tier !== 'co' && !$stateId) throw new ReferralException('Choose the state.');
            if ($tier === 'district' && !$districtId) throw new ReferralException('Choose the district.');
            if ($tier !== 'co' && !$parentId) throw new ReferralException('Choose the ' . ($tier === 'state' ? 'Co-Super Admin' : 'State Administrator') . ' this administrator will report to.');
            $parent = $parentId ? $P->find($parentId) : null;
            // the state/district pair and the parent are re-checked here: a district must belong to the chosen state,
            // and a District Admin's parent must be an approved State Admin of that same state
            [$sid, $did] = $P->validatePlacement($tier, $parent, $stateId, $districtId, $R->geo());
            $v = $P->validateApplicant($_POST + ['declaration' => '1', 'id_doc_type' => $_POST['id_doc_type'] ?? 'pan_card'], false);
            $override = trim((string)($_POST['override_reason'] ?? '')) ?: null;
            $id = $P->insert($tier, $parent ? (int)$parent['id'] : null, $sid, $did, $v, [], null, null, $override);
            $_SESSION['ref_temp_pw'][$id] = $P->resetPassword($id, $config['security']);
            Audit::log($db, $actor, 'partner_create', 'Created ' . Partners::TIERS[$tier] . ' #' . $id . ' (' . $v['email'] . ') — ' . $R->geo()->label($sid, $did) . ($override ? ' — capacity override: ' . $override : ''), 'partner', $id);
            Web::flash('success', 'Created as a pending application. Review KYC and approve it below; share the temporary password with them securely.');
            redirect('/admin/referrals/partner?id=' . $id);
        } catch (ReferralException $e) {
            http_response_code(422);
            $oldState = Web::intParam($_POST, 'state_id');
            $aview('partner_new', ['states' => $R->geo()->states(), 'cos' => $P->approvedByTier('co'), 'stateAdmins' => $P->approvedByTier('state'),
                'districts' => $oldState ? $R->geo()->districts($oldState) : [], 'error' => $e->getMessage(),
                'old' => array_diff_key($_POST, ['_csrf' => 1, 'pan' => 1])]);
        }
        break;

    case $path === '/admin/referrals/districts':
        // districts of one ACTIVE state, for the dependent dropdowns; an unknown/inactive state is a clear 404, not an empty list
        header('Content-Type: application/json');
        $st = $R->geo()->state(Web::intParam($_GET, 'state_id'));
        if (!$st || !(int)$st['is_active']) { http_response_code(404); echo json_encode(['error' => 'Unknown state.']); break; }
        echo json_encode(array_map(fn($d) => ['id' => (int)$d['id'], 'name' => $d['name']], $R->geo()->districts((int)$st['id'])));
        break;

    // ------------------------------------------------------------------ owner invitation links (Co-Super Admin)
    case $path === '/admin/referrals/links' && $method === 'GET':
        $aview('links', ['rows' => $R->links()->ownerLinks(), 'portal' => Web::portalBase($config)]);
        break;

    case $path === '/admin/referrals/links/create' && $method === 'POST':
        try {
            $max = trim((string)($_POST['max_uses'] ?? '')) === '' ? null : (int)$_POST['max_uses'];
            $exp = trim((string)($_POST['expires_on'] ?? '')) === '' ? null : trim((string)$_POST['expires_on']) . ' 23:59:59';
            $l = $R->links()->create(null, 'invite_co', null, (string)($_POST['label'] ?? ''), $max, $exp, $uid);
            Audit::log($db, $actor, 'partner_link_create', 'Co-Super Admin invitation link #' . $l['id'] . ' created', 'partner_link', $l['id']);
            Web::flash('success', 'Invitation link created.');
        } catch (ReferralException $e) { Web::flash('error', $e->getMessage()); }
        redirect('/admin/referrals/links');

    case $path === '/admin/referrals/links/revoke' && $method === 'POST':
        $lid = Web::intParam($_POST, 'link_id');
        if ($R->links()->revoke($lid, null, 'super_admin #' . $uid)) {
            Audit::log($db, $actor, 'partner_link_revoke', 'Link #' . $lid . ' revoked', 'partner_link', $lid);
            Web::flash('success', 'Link revoked.');
        } else Web::flash('error', 'Link not found or already revoked.');
        $back('/admin/referrals/links');

    // ------------------------------------------------------------------ settings, capacity, geography
    case $path === '/admin/referrals/settings' && $method === 'GET':
        $aview('settings', ['error' => null]);
        break;

    case $path === '/admin/referrals/settings' && $method === 'POST':
        try {
            $in = (array)($_POST['s'] ?? []);
            foreach (['referral.enabled', 'referral.limit.count_pending'] as $b) $in[$b] = !empty($in[$b]) ? '1' : '0';
            if (isset($in['referral.min_payout_rupees'])) { $in['referral.min_payout_paise'] = (string)Money::toPaise($in['referral.min_payout_rupees'], false); unset($in['referral.min_payout_rupees']); }
            $changes = $R->settings->save($in);
            if ($changes) Audit::log($db, $actor, 'referral_settings', implode('; ', array_map(fn($k, $c) => "$k: {$c[0]} → {$c[1]}", array_keys($changes), $changes)), 'settings', null);
            Web::flash('success', $changes ? 'Settings saved.' : 'Nothing changed.');
            redirect('/admin/referrals/settings');
        } catch (ReferralException $e) {
            http_response_code(422);
            $aview('settings', ['error' => $e->getMessage()]);
        }
        break;

    case $path === '/admin/referrals/capacity' && $method === 'GET':
        $sid = Web::intParam($_GET, 'state_id');
        $aview('capacity', ['overrides' => $P->capacityOverrides(), 'states' => $R->geo()->states(false), 'sid' => $sid, 'districts' => $sid ? $R->geo()->districts($sid, false) : []]);
        break;

    case $path === '/admin/referrals/capacity' && $method === 'POST':
        try {
            $tier = (string)($_POST['tier'] ?? '');
            $scope = Web::intParam($_POST, $tier === 'state' ? 'state_id' : 'district_id');
            if (!$scope) throw new ReferralException('Choose the state or district.');
            $max = trim((string)($_POST['max_count'] ?? '')) === '' ? null : (int)$_POST['max_count'];
            $P->setCapacityOverride($tier, $scope, $max, $uid);
            Audit::log($db, $actor, 'referral_capacity', ucfirst($tier) . ' #' . $scope . ' limit ' . ($max === null ? 'reset to default' : 'set to ' . $max), 'settings', null);
            Web::flash('success', 'Limit saved.');
        } catch (ReferralException $e) { Web::flash('error', $e->getMessage()); }
        $back('/admin/referrals/capacity');

    case $path === '/admin/referrals/geo' && $method === 'GET':
        $sid = Web::intParam($_GET, 'state_id');
        $aview('geo', ['states' => $R->geo()->states(false), 'sid' => $sid, 'state' => $sid ? $R->geo()->state($sid) : null, 'districts' => $sid ? $R->geo()->districts($sid, false) : []]);
        break;

    case $path === '/admin/referrals/geo' && $method === 'POST':
        $sid = Web::intParam($_POST, 'state_id');
        try {
            switch ((string)($_POST['op'] ?? '')) {
                case 'state_active':
                    $R->geo()->setStateActive($sid, !empty($_POST['active']));
                    Audit::log($db, $actor, 'referral_geo', 'State #' . $sid . (!empty($_POST['active']) ? ' enabled' : ' disabled'), 'geo_state', $sid);
                    break;
                case 'district':
                    $did = $R->geo()->saveDistrict($sid, Web::intParam($_POST, 'district_id') ?: null, (string)($_POST['name'] ?? ''), !empty($_POST['active']));
                    Audit::log($db, $actor, 'referral_geo', 'District #' . $did . ' saved: ' . trim((string)$_POST['name']) . (!empty($_POST['active']) ? '' : ' (inactive)'), 'geo_district', $did);
                    break;
                case 'bulk':
                    $n = $R->geo()->bulkAdd($sid, (string)($_POST['lines'] ?? ''));
                    Audit::log($db, $actor, 'referral_geo', "$n districts added to state #$sid", 'geo_state', $sid);
                    Web::flash('success', "$n new district(s) added.");
                    redirect('/admin/referrals/geo?state_id=' . $sid);
                default: throw new ReferralException('Unknown action.');
            }
            Web::flash('success', 'Saved.');
        } catch (ReferralException $e) { Web::flash('error', $e->getMessage()); }
        redirect('/admin/referrals/geo?state_id=' . $sid);

    // ------------------------------------------------------------------ commission rules
    case $path === '/admin/referrals/rules' && $method === 'GET':
        $aview('rules', ['rules' => $R->commissions()->currentRules(), 'history' => $R->commissions()->ruleHistory(100),
            'plans' => $db->query("SELECT id, name, code FROM subscription_plans WHERE code <> 'demo' ORDER BY sort_order, id")->fetchAll(PDO::FETCH_ASSOC)]);
        break;

    case $path === '/admin/referrals/rules' && $method === 'POST':
        try {
            if (!Web::consumeOnce($_POST['_once'] ?? null)) throw new ReferralException('This rule was already saved (or the page is out of date). Check the list before saving again.');
            $rid = $R->commissions()->saveRule($_POST, $uid);
            $st = $db->prepare('SELECT * FROM commission_rules WHERE id = ?'); $st->execute([$rid]); $rule = $st->fetch(PDO::FETCH_ASSOC);
            Audit::log($db, $actor, 'referral_rule', 'Rule v' . $rule['version'] . ' (' . $rule['tier'] . '/' . $rule['txn_type'] . '/plan ' . ($rule['plan_id'] ?? 'all') . '): '
                . Commissions::describeRule($rule) . ' from ' . $rule['effective_from'] . ($rule['effective_to'] ? ' to ' . $rule['effective_to'] : ''), 'commission_rule', $rid);
            Web::flash('success', 'Rule saved as version ' . $rule['version'] . '. Earlier purchases keep the rule they were credited under.');
        } catch (ReferralException $e) { Web::flash('error', $e->getMessage()); }
        redirect('/admin/referrals/rules');

    // ------------------------------------------------------------------ payouts + bank verification
    case $path === '/admin/referrals/payouts' && $method === 'GET':
        $status = in_array($_GET['status'] ?? 'requested', ['requested', 'approved', 'paid', 'rejected', 'failed', 'cancelled'], true) ? ($_GET['status'] ?? 'requested') : 'requested';
        $rows = $R->payouts()->queue($status, max(1, Web::intParam($_GET, 'page')), 50);
        $wallets = $R->commissions()->walletsFor(array_column($rows, 'partner_id'));
        $aview('payouts', ['status' => $status, 'rows' => $rows, 'wallets' => $wallets, 'counts' => $R->payouts()->queueCounts(), 'banks' => $R->payouts()->pendingBanks(),
            'reveal' => $_SESSION['ref_reveal'] ?? null]);
        unset($_SESSION['ref_reveal']);
        break;

    case $path === '/admin/referrals/payouts/action' && $method === 'POST':
        $oid = Web::intParam($_POST, 'payout_id');
        $act = (string)($_POST['action'] ?? '');
        try {
            $o = $R->payouts()->transition($oid, $act, $_POST, $uid);
            Audit::log($db, $actor, 'partner_payout_' . $act, 'Payout #' . $oid . ' (' . Money::fmt((int)$o['amount_paise']) . ' to ' . $o['admin_code'] . ') → ' . $o['status']
                . ($o['utr'] && $act === 'paid' ? ', UTR ' . $o['utr'] . ' on ' . $o['paid_on'] : '') . (trim((string)($_POST['note'] ?? '')) !== '' ? ': ' . trim((string)$_POST['note']) : ''), 'partner_payout', $oid);
            if (in_array($o['status'], ['paid', 'rejected', 'failed'], true)) {
                try {
                    makeMailer()->send($o['email'], 'Payout #' . $oid . ' ' . $o['status'], "Hello {$o['full_name']},\n\nYour payout #$oid of " . Money::fmt((int)$o['amount_paise']) . ' is now ' . $o['status']
                        . ($o['status'] === 'paid' ? ' (bank reference ' . $o['utr'] . ', ' . $o['paid_on'] . ').' : '.' . ($o['review_note'] || $o['failure_reason'] ? ' Note: ' . ($o['failure_reason'] ?: $o['review_note']) : '')));
                } catch (\Throwable $e) { error_log('payout mail failed: ' . $e->getMessage()); }
            }
            Web::flash('success', 'Payout #' . $oid . ' is now ' . $o['status'] . '.');
        } catch (ReferralException $e) {
            Audit::log($db, $actor, 'partner_payout_' . preg_replace('/\W/', '', $act), 'Refused for payout #' . $oid . ': ' . $e->getMessage(), 'partner_payout', $oid, 'failure');
            Web::flash('error', $e->getMessage());
        }
        $back('/admin/referrals/payouts');

    case $path === '/admin/referrals/payouts/reveal' && $method === 'POST':
        $oid = Web::intParam($_POST, 'payout_id');
        $o = $R->payouts()->find($oid);
        if ($o && $o['status'] === 'approved') {
            $acct = $R->payouts()->revealAccount((int)$o['bank_account_id']);
            Audit::log($db, $actor, 'partner_bank_reveal', 'Revealed the account number for payout #' . $oid, 'partner_payout', $oid, $acct ? 'success' : 'failure');
            $_SESSION['ref_reveal'] = ['payout' => $oid, 'account' => $acct ?? '(could not decrypt — check PII_KEY)'];
        } else Web::flash('error', 'The full account number is shown only for an approved payout that is being paid.');
        redirect('/admin/referrals/payouts?status=approved');

    case $path === '/admin/referrals/bank/review' && $method === 'POST':
        $bid = Web::intParam($_POST, 'bank_id');
        try {
            $ok = $R->payouts()->reviewBank($bid, ($_POST['decision'] ?? '') === 'verify', (string)($_POST['note'] ?? ''), $uid);
            if ($ok) Audit::log($db, $actor, 'partner_bank_review', 'Bank account #' . $bid . ' ' . (($_POST['decision'] ?? '') === 'verify' ? 'verified' : 'rejected: ' . trim((string)$_POST['note'])), 'partner_bank', $bid);
            Web::flash($ok ? 'success' : 'error', $ok ? 'Bank details reviewed.' : 'Already reviewed or replaced.');
        } catch (ReferralException $e) { Web::flash('error', $e->getMessage()); }
        $back('/admin/referrals/payouts');

    // ------------------------------------------------------------------ every referral purchase, filterable + CSV
    case $path === '/admin/referrals/transactions' && $method === 'GET':
        $d = fn(string $k, string $def) => preg_match('/^\d{4}-\d{2}-\d{2}$/', (string)($_GET[$k] ?? '')) ? $_GET[$k] : $def;
        $f = ['from' => $d('from', date('Y-m-d', strtotime('-90 days'))), 'to' => $d('to', date('Y-m-d')), 'mode' => in_array($_GET['mode'] ?? '', ['live', 'test', 'all'], true) ? $_GET['mode'] : 'all',
            'partner_id' => Web::intParam($_GET, 'partner_id'), 'state_id' => Web::intParam($_GET, 'state_id'), 'district_id' => Web::intParam($_GET, 'district_id'),
            'plan_id' => Web::intParam($_GET, 'plan_id'), 'q' => mb_substr(trim((string)($_GET['q'] ?? '')), 0, 100)];
        if (($_GET['format'] ?? '') === 'csv') {
            Audit::log($db, $actor, 'referral_export', 'Referral transactions exported (' . $f['from'] . ' to ' . $f['to'] . ', ' . $f['mode'] . ')', 'commission_ledger', null);
            header('Content-Type: text/csv; charset=utf-8');
            header('Content-Disposition: attachment; filename="referral-transactions-' . $f['from'] . '-to-' . $f['to'] . '.csv"');
            $out = fopen('php://output', 'w');
            $cell = fn($v) => is_string($v) && preg_match('/^[=+\-@\t\r]/', $v) ? "'" . $v : $v; // no spreadsheet formula injection
            fputcsv($out, ['Date', 'Mode', 'Payment ID', 'Pharmacy', 'Type', 'Amount paid (INR)', 'District Admin', 'District commission', 'State Admin', 'State commission', 'Co-Super Admin', 'Co commission', 'Reversed (INR)']);
            for ($pg = 1; $pg < 1000; $pg++) {
                $res = $R->commissions()->transactions($f, $pg, 500);
                foreach ($res['rows'] as $r) {
                    $t = $r['tiers']; $rev = array_sum(array_column($t, 'reversed'));
                    fputcsv($out, array_map($cell, [$r['created_at'], $r['is_test'] ? 'TEST' : 'live', $r['payment_ref'], $r['pharmacy_name'], Commissions::TXN[$r['txn_type']] ?? $r['txn_type'],
                        number_format((int)$r['amount_paise'] / 100, 2, '.', ''),
                        $t['district']['admin_code'] ?? '', number_format(($t['district']['amount'] ?? 0) / 100, 2, '.', ''),
                        $t['state']['admin_code'] ?? '', number_format(($t['state']['amount'] ?? 0) / 100, 2, '.', ''),
                        $t['co']['admin_code'] ?? '', number_format(($t['co']['amount'] ?? 0) / 100, 2, '.', ''), number_format($rev / 100, 2, '.', '')]));
                }
                if (count($res['rows']) < 500) break;
            }
            fclose($out);
            break;
        }
        $aview('transactions', ['f' => $f, 'res' => $R->commissions()->transactions($f, max(1, Web::intParam($_GET, 'page')), 50),
            'states' => $R->geo()->states(false), 'districts' => $f['state_id'] ? $R->geo()->districts($f['state_id']) : [],
            'plans' => $db->query('SELECT id, name FROM subscription_plans ORDER BY sort_order, id')->fetchAll(PDO::FETCH_ASSOC),
            'partner' => $f['partner_id'] ? $P->find($f['partner_id']) : null]);
        break;

    // ------------------------------------------------------------------ ledger, reports, reconciliation
    case $path === '/admin/referrals/ledger' && $method === 'GET':
        $from = preg_match('/^\d{4}-\d{2}-\d{2}$/', (string)($_GET['from'] ?? '')) ? $_GET['from'] : date('Y-m-01');
        $to = preg_match('/^\d{4}-\d{2}-\d{2}$/', (string)($_GET['to'] ?? '')) ? $_GET['to'] : date('Y-m-d');
        $toEx = date('Y-m-d', strtotime($to . ' +1 day'));
        $ref = trim((string)($_GET['ref'] ?? ''));
        if (($_GET['format'] ?? '') === 'csv') {
            Audit::log($db, $actor, 'referral_export', "Commission report $from to $to exported", 'commission_ledger', null);
            header('Content-Type: text/csv; charset=utf-8');
            header('Content-Disposition: attachment; filename="commissions-' . $from . '-to-' . $to . '.csv"');
            $out = fopen('php://output', 'w');
            fputcsv($out, ['Admin ID', 'Name', 'Role', 'State', 'District', 'Purchases', 'Earned (INR)', 'Reversed (INR)', 'Adjusted (INR)', 'Net (INR)']);
            $cell = fn($v) => is_string($v) && preg_match('/^[=+\-@\t\r]/', $v) ? "'" . $v : $v; // no spreadsheet formula injection
            for ($pg = 1; $pg < 1000; $pg++) {
                $rows = $R->commissions()->report($from, $toEx, $pg, 500);
                foreach ($rows as $r) fputcsv($out, array_map($cell, [$r['admin_code'], $r['full_name'], Partners::TIERS[$r['tier']], $r['state_name'], $r['district_name'], $r['purchases'],
                    number_format($r['earned'] / 100, 2, '.', ''), number_format($r['reversed'] / 100, 2, '.', ''), number_format($r['adjusted'] / 100, 2, '.', ''),
                    number_format(($r['earned'] - $r['reversed'] + $r['adjusted']) / 100, 2, '.', '')]));
                if (count($rows) < 500) break;
            }
            fclose($out);
            break;
        }
        $trace = $ref !== '' ? $R->trace(mb_substr($ref, 0, 190)) : null;
        $tref = $trace['ref'] ?? null;
        $aview('ledger', ['from' => $from, 'to' => $to, 'rows' => $R->commissions()->report($from, $toEx, max(1, Web::intParam($_GET, 'page')), 50),
            'ref' => $ref, 'trace' => $trace, 'refPay' => $tref ? $R->resolvePayment($tref) : null, 'traceRef' => $tref]);
        break;

    case $path === '/admin/referrals/ledger/reverse' && $method === 'POST':
        $eid = Web::intParam($_POST, 'entry_id');
        try {
            $amt = $R->commissions()->reverseEntry($eid, (string)($_POST['reason'] ?? ''), $uid);
            Audit::log($db, $actor, 'referral_reversal', 'Manual reversal of entry #' . $eid . ' (' . Money::fmt($amt) . '): ' . trim((string)$_POST['reason']), 'commission_ledger', $eid);
            Web::flash('success', Money::fmt($amt) . ' reversed.');
        } catch (ReferralException $e) { Web::flash('error', $e->getMessage()); }
        $back('/admin/referrals/ledger');

    case $path === '/admin/referrals/ledger/retry' && $method === 'POST':
        $ref = trim((string)($_POST['payment_ref'] ?? ''));
        $res = $R->afterPayment($ref);
        Audit::log($db, $actor, 'referral_retry', 'Commission retry for ' . $ref . ': ' . $res['status'], 'payment', null);
        Web::flash(in_array($res['status'], ['credited', 'already', 'direct', 'nothing'], true) ? 'success' : 'error',
            ['credited' => 'Commission credited.', 'already' => 'Already credited — nothing to do.', 'direct' => 'This was a direct purchase (no referral).',
             'nothing' => 'Nothing to credit: ' . implode('; ', $res['notes'] ?? []), 'unknown_payment' => 'No verified subscription payment with that reference.',
             'blocked' => 'Blocked by the allocation cap — review the rules.', 'disabled' => 'The referral programme is switched off.', 'error' => 'Failed — see the review flags.'][$res['status']] ?? $res['status']);
        redirect('/admin/referrals/ledger?ref=' . rawurlencode($ref));

    case $path === '/admin/referrals/attribution/void' && $method === 'POST':
        $ph = Web::intParam($_POST, 'pharmacy_id');
        try {
            if ($R->attribution()->void($ph, (string)($_POST['reason'] ?? ''), $uid)) {
                Audit::log($db, $actor, 'referral_attribution_void', 'Referral of pharmacy #' . $ph . ' voided: ' . trim((string)$_POST['reason']), 'pharmacy', $ph);
                Web::flash('success', 'Referral voided — no further commissions will be credited for this pharmacy.');
            } else Web::flash('error', 'No active referral for that pharmacy.');
        } catch (ReferralException $e) { Web::flash('error', $e->getMessage()); }
        $back('/admin/referrals');

    // ------------------------------------------------------------------ fraud / review flags
    case $path === '/admin/referrals/flags' && $method === 'GET':
        $status = in_array($_GET['status'] ?? 'open', ['open', 'resolved', 'dismissed'], true) ? ($_GET['status'] ?? 'open') : 'open';
        $aview('flags', ['status' => $status, 'rows' => $R->flags->list($status, max(1, Web::intParam($_GET, 'page')), 50)]);
        break;

    case $path === '/admin/referrals/flags/resolve' && $method === 'POST':
        $fid = Web::intParam($_POST, 'flag_id');
        try {
            if ($R->flags->resolve($fid, (string)($_POST['status'] ?? ''), (string)($_POST['note'] ?? ''), $uid)) {
                Audit::log($db, $actor, 'referral_flag_resolve', 'Flag #' . $fid . ' ' . $_POST['status'] . ': ' . trim((string)$_POST['note']), 'referral_flag', $fid);
                Web::flash('success', 'Flag closed.');
            } else Web::flash('error', 'Already closed.');
        } catch (ReferralException $e) { Web::flash('error', $e->getMessage()); }
        redirect('/admin/referrals/flags');

    default:
        http_response_code(404);
        view('layouts/404', []);
}
