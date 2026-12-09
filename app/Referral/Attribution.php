<?php
namespace App\Referral;

use PDO;
use App\Core\Crypto;

/**
 * Customer referral attribution — see the documented policy (design §4.3):
 *  - /r/{token} stores the click server-side (session) + a signed httpOnly cookie for N days;
 *  - first valid touch wins; an expired/invalid earlier touch is replaced;
 *  - an optional referral code (a District Admin ID) is used only when no link touch exists;
 *  - bound ONCE per pharmacy at account creation (unique pharmacy_id), never retroactively;
 *  - self-referral is refused and flagged; geography is never used as evidence of a referral;
 *  - nothing about the referrer is ever read from request parameters at signup/checkout.
 */
final class Attribution
{
    private const SKEY = '_ref';
    public const COOKIE = 'jp_ref';

    public function __construct(private PDO $db, private Settings $settings, private Flags $flags) {}

    private function windowSeconds(): int { return max(1, $this->settings->int('referral.attribution_days')) * 86400; }

    /** Handle a customer link click. Returns a status string for logging/tests; never throws. */
    public function captureClick(string $token, bool $loggedInCustomer, ?int $loggedInPartnerId, bool $https): string
    {
        $links = new Links($this->db);
        $link = $links->resolve($token, ['customer']);
        if (!$link) return 'invalid';
        $clicked = $_SESSION['_ref_clicked'] ?? [];
        if (empty($clicked[$link['id']])) {
            $links->countClick((int)$link['id']);
            $_SESSION['_ref_clicked'] = array_slice([$link['id'] => 1] + $clicked, 0, 20, true);
        }
        if ($loggedInCustomer) return 'existing_customer'; // existing pharmacies are never attributed
        if ($loggedInPartnerId !== null && in_array($loggedInPartnerId, $this->chainIds((int)$link['partner_id']), true)) return 'self';
        $existing = $this->current();
        if ($existing && $existing['link_id'] !== (int)$link['id']) return 'kept_existing';
        if ($existing) return 'already';
        $ts = time();
        $_SESSION[self::SKEY] = ['l' => (int)$link['id'], 't' => $ts];
        $val = $link['id'] . '.' . $ts . '.' . Crypto::sign('ref|' . $link['id'] . '|' . $ts);
        if (!headers_sent()) {
            setcookie(self::COOKIE, $val, ['expires' => $ts + $this->windowSeconds(), 'path' => '/', 'secure' => $https, 'httponly' => true, 'samesite' => 'Lax']);
        }
        $_COOKIE[self::COOKIE] = $val;
        return 'stored';
    }

    /** The visitor's current, still-valid link attribution (session first, then the signed cookie). */
    public function current(): ?array
    {
        $cand = null;
        if (!empty($_SESSION[self::SKEY]['l'])) {
            $cand = ['l' => (int)$_SESSION[self::SKEY]['l'], 't' => (int)$_SESSION[self::SKEY]['t']];
        } elseif (!empty($_COOKIE[self::COOKIE]) && is_string($_COOKIE[self::COOKIE])
            && preg_match('/^(\d{1,10})\.(\d{10})\.([a-f0-9]{24})$/', $_COOKIE[self::COOKIE], $m)
            && Crypto::verify('ref|' . $m[1] . '|' . $m[2], $m[3])) {
            $cand = ['l' => (int)$m[1], 't' => (int)$m[2]];
        }
        if (!$cand || $cand['t'] + $this->windowSeconds() < time()) return null;
        $link = (new Links($this->db))->find($cand['l']);
        if (!$link || !$link['token']) return null;
        if (!(new Links($this->db))->resolve($link['token'], ['customer'])) return null;
        return ['link_id' => (int)$link['id'], 'partner_id' => (int)$link['partner_id'], 'source' => 'link', 'first_touch_at' => date('Y-m-d H:i:s', $cand['t'])];
    }

    public function clear(bool $https): void
    {
        unset($_SESSION[self::SKEY]);
        if (!empty($_COOKIE[self::COOKIE]) && !headers_sent()) {
            setcookie(self::COOKIE, '', ['expires' => time() - 3600, 'path' => '/', 'secure' => $https, 'httponly' => true, 'samesite' => 'Lax']);
        }
        unset($_COOKIE[self::COOKIE]);
    }

    /** The approved district admin (plus display info) currently attributed, for the "Referred by" note. */
    public function currentReferrer(): ?array
    {
        $c = $this->current();
        if (!$c) return null;
        $st = $this->db->prepare("SELECT full_name, admin_code FROM partners WHERE id = ? AND status = 'approved'");
        $st->execute([$c['partner_id']]);
        $r = $st->fetch(PDO::FETCH_ASSOC);
        return $r ?: null;
    }

    /**
     * Decide the referral for a signup being submitted now. Returns null for a direct purchase.
     * Throws ReferralException only for a typed referral code that isn't valid (so the user can fix it).
     */
    public function forSignup(?string $code, string $email, ?string $phone, ?int $sessionPartnerId = null): ?array
    {
        if (!$this->settings->bool('referral.enabled')) return null;
        $cand = $this->current();
        $code = strtoupper(trim((string)$code));
        if (!$cand && $code !== '') {
            $st = $this->db->prepare("SELECT id FROM partners WHERE admin_code = ? AND tier = 'district' AND status = 'approved'");
            $st->execute([$code]);
            $pid = $st->fetchColumn();
            if (!$pid) throw new ReferralException('That referral code is not valid. Check it or leave the box empty.');
            $cand = ['link_id' => null, 'partner_id' => (int)$pid, 'source' => 'code', 'first_touch_at' => date('Y-m-d H:i:s')];
        }
        if (!$cand) return null;
        if ($sessionPartnerId !== null && in_array($sessionPartnerId, $this->chainIds($cand['partner_id']), true)) {
            $this->flags->raise('self_referral', 'A signed-in administrator in the referral chain started a signup (' . $email . '); not attributed.', $cand['partner_id'], null, null, 'high');
            return null;
        }
        if (($match = $this->selfReferralMatch($cand['partner_id'], $email, $phone)) !== '') {
            $this->flags->raise('self_referral', 'Signup ' . $email . ' uses the ' . $match . ' of an administrator in the referral chain; not attributed (self-referral).', $cand['partner_id'], null, null, 'high');
            return null;
        }
        // not proof of anything on its own (shared networks exist), so it is attributed but flagged for review
        $ip = (string)($_SERVER['REMOTE_ADDR'] ?? '');
        if ($ip !== '') {
            $st = $this->db->prepare('SELECT consent_ip FROM partners WHERE id = ?');
            $st->execute([$cand['partner_id']]);
            if ($st->fetchColumn() === $ip) {
                $this->flags->raise('same_ip_signup', 'Signup ' . $email . ' came from the same IP address the referring District Admin applied from (' . $ip . '). Check it is a genuine new pharmacy.', $cand['partner_id'], null, null, 'warn');
            }
        }
        return $cand;
    }

    public function isSelfReferral(int $partnerId, string $email, ?string $phone): bool
    {
        return $this->selfReferralMatch($partnerId, $email, $phone) !== '';
    }

    /** '' when the buyer is not an administrator of this referral chain, else what matched: 'email' or 'mobile number'. */
    public function selfReferralMatch(int $partnerId, string $email, ?string $phone): string
    {
        $email = strtolower(trim($email));
        $phone = preg_replace('/\D+/', '', (string)$phone);
        if (strlen($phone) === 12 && str_starts_with($phone, '91')) $phone = substr($phone, 2);
        foreach ($this->chainIds($partnerId) as $id) {
            $st = $this->db->prepare('SELECT email, phone FROM partners WHERE id = ?');
            $st->execute([$id]);
            $r = $st->fetch(PDO::FETCH_ASSOC);
            if (!$r) continue;
            if (strtolower($r['email']) === $email) return 'email';
            if ($phone !== '' && strlen($phone) >= 10 && $r['phone'] === $phone) return 'mobile number';
        }
        return '';
    }

    /** [district, state, co] ids following parent_id (max 3 levels). */
    public function chainIds(int $partnerId): array
    {
        $ids = [];
        $id = $partnerId;
        for ($i = 0; $i < 3 && $id; $i++) {
            $ids[] = $id;
            $st = $this->db->prepare('SELECT parent_id FROM partners WHERE id = ?');
            $st->execute([$id]);
            $id = (int)$st->fetchColumn();
        }
        return $ids;
    }

    /** Permanently bind a pharmacy to the referrer. Re-checks the partner is still approved. Idempotent. */
    public function bind(int $pharmacyId, array $cand): bool
    {
        $st = $this->db->prepare("SELECT status, tier FROM partners WHERE id = ?");
        $st->execute([(int)$cand['partner_id']]);
        $p = $st->fetch(PDO::FETCH_ASSOC);
        if (!$p || $p['status'] !== 'approved' || $p['tier'] !== 'district') return false;
        $ins = $this->db->prepare('INSERT IGNORE INTO referral_attributions (pharmacy_id, partner_id, link_id, source, first_touch_at, created_at) VALUES (?, ?, ?, ?, ?, ?)');
        $ins->execute([$pharmacyId, (int)$cand['partner_id'], $cand['link_id'] ?: null, $cand['source'] === 'code' ? 'code' : 'link', $cand['first_touch_at'] ?? null, date('Y-m-d H:i:s')]);
        return $ins->rowCount() > 0;
    }

    public function forPharmacy(int $pharmacyId): ?array
    {
        $st = $this->db->prepare("SELECT * FROM referral_attributions WHERE pharmacy_id = ? AND status = 'active'");
        $st->execute([$pharmacyId]);
        return $st->fetch(PDO::FETCH_ASSOC) ?: null;
    }

    public function void(int $pharmacyId, string $reason, int $userId): bool
    {
        if (trim($reason) === '') throw new ReferralException('A reason is required.');
        $st = $this->db->prepare("UPDATE referral_attributions SET status = 'void', void_reason = ?, voided_by = ?, voided_at = ? WHERE pharmacy_id = ? AND status = 'active'");
        $st->execute([mb_substr(trim($reason), 0, 500), $userId, date('Y-m-d H:i:s'), $pharmacyId]);
        return $st->rowCount() > 0;
    }

    /** A district admin's referred customers (their own only), with purchase totals — one query, paginated. */
    public function customersOf(int $partnerId, int $page = 1, int $per = 25): array
    {
        $st = $this->db->prepare("SELECT a.pharmacy_id, a.source, a.status, a.created_at, ph.name AS pharmacy_name, sp.name AS plan_name,
                                         (SELECT COALESCE(SUM(l.amount_paise),0) FROM commission_ledger l WHERE l.partner_id = a.partner_id AND l.pharmacy_id = a.pharmacy_id) AS earned_paise,
                                         (SELECT COUNT(*) FROM commission_ledger l WHERE l.partner_id = a.partner_id AND l.pharmacy_id = a.pharmacy_id AND l.entry_type = 'commission') AS purchases
                                    FROM referral_attributions a JOIN pharmacies ph ON ph.id = a.pharmacy_id LEFT JOIN subscription_plans sp ON sp.id = ph.plan_id
                                   WHERE a.partner_id = ? ORDER BY a.created_at DESC, a.id DESC LIMIT " . (int)$per . ' OFFSET ' . (max(0, $page - 1) * $per));
        $st->execute([$partnerId]);
        return $st->fetchAll(PDO::FETCH_ASSOC);
    }
}
