<?php
namespace App\Referral;

use PDO;
use App\Core\Crypto;

/**
 * Bank details and payout requests.
 *  - Bank details: encrypted account number, masked display, every change goes back to "pending" and needs the
 *    Platform Owner's verification before any payout; saving needs the partner's current password (caller checks).
 *  - Payout request: KYC approved + verified bank + amount >= minimum + <= withdrawable, computed inside a
 *    transaction holding a row lock on the partner, so two concurrent requests can never overdraw. One open
 *    request at a time. Status changes are conditional UPDATEs (double clicks / two admins can't double-apply).
 *  - "Approved" is not "paid": money counts as paid only when the owner records the bank reference (UTR, unique).
 */
final class Payouts
{
    public function __construct(private PDO $db, private Settings $settings, private Commissions $commissions) {}

    public function currentBank(int $partnerId): ?array
    {
        $st = $this->db->prepare("SELECT * FROM partner_bank_accounts WHERE partner_id = ? AND status IN ('pending','verified','rejected') ORDER BY id DESC LIMIT 1");
        $st->execute([$partnerId]);
        return $st->fetch(PDO::FETCH_ASSOC) ?: null;
    }

    public function saveBank(int $partnerId, array $in): int
    {
        $holder = trim(preg_replace('/\s+/u', ' ', (string)($in['holder_name'] ?? '')));
        if (mb_strlen($holder) < 3 || mb_strlen($holder) > 150) throw new ReferralException('Enter the account holder\'s name as printed on the passbook.');
        $acct = preg_replace('/\s+/', '', (string)($in['account_number'] ?? ''));
        if (!preg_match('/^\d{9,18}$/', $acct)) throw new ReferralException('Enter a valid bank account number (9 to 18 digits).');
        if (($in['account_number_confirm'] ?? null) !== null && preg_replace('/\s+/', '', (string)$in['account_number_confirm']) !== $acct) throw new ReferralException('The account numbers do not match.');
        $ifsc = strtoupper(trim((string)($in['ifsc'] ?? '')));
        if (!preg_match('/^[A-Z]{4}0[A-Z0-9]{6}$/', $ifsc)) throw new ReferralException('Enter a valid 11-character IFSC (e.g. SBIN0001234).');
        $bank = trim((string)($in['bank_name'] ?? ''));
        $this->db->beginTransaction();
        try {
            $this->db->prepare('SELECT id FROM partners WHERE id = ? FOR UPDATE')->execute([$partnerId]);
            $open = $this->db->prepare("SELECT COUNT(*) FROM partner_payouts WHERE partner_id = ? AND status IN ('requested','approved')");
            $open->execute([$partnerId]);
            if ((int)$open->fetchColumn() > 0) throw new ReferralException('You can\'t change bank details while a payout request is open.');
            $this->db->prepare("UPDATE partner_bank_accounts SET status = 'replaced' WHERE partner_id = ? AND status IN ('pending','verified','rejected')")->execute([$partnerId]);
            $this->db->prepare('INSERT INTO partner_bank_accounts (partner_id, holder_name, account_enc, account_last4, ifsc, bank_name, status, created_at) VALUES (?, ?, ?, ?, ?, ?, \'pending\', ?)')
                ->execute([$partnerId, $holder, Crypto::encrypt($acct), substr($acct, -4), $ifsc, $bank !== '' ? mb_substr($bank, 0, 100) : null, date('Y-m-d H:i:s')]);
            $id = (int)$this->db->lastInsertId();
            $this->db->commit();
            return $id;
        } catch (\Throwable $e) {
            if ($this->db->inTransaction()) $this->db->rollBack();
            throw $e;
        }
    }

    public function reviewBank(int $bankId, bool $verify, string $note, int $userId): bool
    {
        if (!$verify && trim($note) === '') throw new ReferralException('Say why the bank details were rejected.');
        $st = $this->db->prepare("UPDATE partner_bank_accounts SET status = ?, review_note = ?, verified_by = ?, verified_at = ? WHERE id = ? AND status = 'pending'");
        $st->execute([$verify ? 'verified' : 'rejected', mb_substr(trim($note), 0, 500) ?: null, $userId, date('Y-m-d H:i:s'), $bankId]);
        return $st->rowCount() > 0;
    }

    /** Full account number for the Platform Owner making a transfer (caller audits every view). */
    public function revealAccount(int $bankId): ?string
    {
        $st = $this->db->prepare('SELECT account_enc FROM partner_bank_accounts WHERE id = ?');
        $st->execute([$bankId]);
        return Crypto::decrypt($st->fetchColumn() ?: null);
    }

    public function pendingBanks(): array
    {
        return $this->db->query("SELECT b.id, b.partner_id, b.holder_name, b.account_last4, b.ifsc, b.bank_name, b.created_at, p.full_name, p.admin_code, p.tier
                                   FROM partner_bank_accounts b JOIN partners p ON p.id = b.partner_id WHERE b.status = 'pending' ORDER BY b.id LIMIT 200")->fetchAll(PDO::FETCH_ASSOC);
    }

    /** Create a payout request. All checks happen inside one transaction with the partner row locked. */
    public function request(array $partner, int $amountPaise): int
    {
        $pid = (int)$partner['id'];
        $min = max(100, $this->settings->int('referral.min_payout_paise'));
        if ($amountPaise < $min) throw new ReferralException('The minimum payout is ' . Money::fmt($min) . '.');
        $this->db->beginTransaction();
        try {
            $l = $this->db->prepare('SELECT status, kyc_status FROM partners WHERE id = ? FOR UPDATE');
            $l->execute([$pid]);
            $p = $l->fetch(PDO::FETCH_ASSOC);
            if (!$p || $p['status'] !== 'approved') throw new ReferralException('Your account is not active.');
            if ($p['kyc_status'] !== 'approved') throw new ReferralException('Payouts are available once your KYC is approved.');
            $bank = $this->currentBank($pid);
            if (!$bank || $bank['status'] !== 'verified') throw new ReferralException('Add bank details and wait for them to be verified before requesting a payout.');
            $open = $this->db->prepare("SELECT COUNT(*) FROM partner_payouts WHERE partner_id = ? AND status IN ('requested','approved')");
            $open->execute([$pid]);
            if ((int)$open->fetchColumn() > 0) throw new ReferralException('You already have a payout request in progress.');
            $w = $this->commissions->wallet($pid);
            if ($amountPaise > $w['withdrawable']) throw new ReferralException('That is more than your withdrawable balance of ' . Money::fmt(max(0, $w['withdrawable'])) . '.');
            $snap = $bank['holder_name'] . ' · ' . $bank['ifsc'] . ' · ****' . $bank['account_last4'] . ($bank['bank_name'] ? ' · ' . $bank['bank_name'] : '');
            $this->db->prepare("INSERT INTO partner_payouts (partner_id, amount_paise, status, bank_account_id, bank_snapshot, requested_at) VALUES (?, ?, 'requested', ?, ?, ?)")
                ->execute([$pid, $amountPaise, (int)$bank['id'], $snap, date('Y-m-d H:i:s')]);
            $id = (int)$this->db->lastInsertId();
            $this->db->commit();
            return $id;
        } catch (\Throwable $e) {
            if ($this->db->inTransaction()) $this->db->rollBack();
            throw $e;
        }
    }

    public function find(int $id): ?array
    {
        $st = $this->db->prepare('SELECT o.*, p.full_name, p.admin_code, p.tier, p.email, p.kyc_status, p.status AS partner_status FROM partner_payouts o JOIN partners p ON p.id = o.partner_id WHERE o.id = ?');
        $st->execute([$id]);
        return $st->fetch(PDO::FETCH_ASSOC) ?: null;
    }

    public function cancelByPartner(int $id, int $partnerId): bool
    {
        $st = $this->db->prepare("UPDATE partner_payouts SET status = 'cancelled', review_note = 'Cancelled by the administrator' WHERE id = ? AND partner_id = ? AND status = 'requested'");
        $st->execute([$id, $partnerId]);
        return $st->rowCount() > 0;
    }

    /** approve | reject | paid | failed. Returns the payout row after the change. */
    public function transition(int $id, string $action, array $in, int $userId): array
    {
        $now = date('Y-m-d H:i:s');
        $note = mb_substr(trim((string)($in['note'] ?? '')), 0, 500);
        if (in_array($action, ['approve', 'paid'], true)) {
            // a refund/dispute reversal after the request may have shrunk the balance: never approve or pay more
            // than the ledger still supports (this payout is already counted in "in payout", so the rest must be >= 0)
            $o = $this->find($id);
            if ($o && in_array($o['status'], ['requested', 'approved'], true) && $this->commissions->wallet((int)$o['partner_id'])['withdrawable'] < 0) {
                throw new ReferralException('Commissions were reversed after this request, so the balance no longer covers it. Reject it and ask for a new request.');
            }
        }
        switch ($action) {
            case 'approve':
                if ($o && $o['partner_status'] !== 'approved') throw new ReferralException('The administrator\'s account is not active.');
                $st = $this->db->prepare("UPDATE partner_payouts SET status = 'approved', reviewed_at = ?, reviewed_by = ?, review_note = ? WHERE id = ? AND status = 'requested'");
                $st->execute([$now, $userId, $note ?: null, $id]);
                break;
            case 'reject':
                if ($note === '') throw new ReferralException('Give a reason for the rejection.');
                $st = $this->db->prepare("UPDATE partner_payouts SET status = 'rejected', reviewed_at = ?, reviewed_by = ?, review_note = ? WHERE id = ? AND status IN ('requested','approved')");
                $st->execute([$now, $userId, $note, $id]);
                break;
            case 'paid':
                $utr = strtoupper(trim((string)($in['utr'] ?? '')));
                if (!preg_match('/^[A-Z0-9]{6,30}$/', $utr)) throw new ReferralException('Enter the bank transfer reference (UTR), 6–30 letters/digits.');
                $on = trim((string)($in['paid_on'] ?? ''));
                if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $on) || strtotime($on) > time() || strtotime($on) < time() - 90 * 86400) throw new ReferralException('Enter the date the transfer was made (within the last 90 days).');
                try {
                    $st = $this->db->prepare("UPDATE partner_payouts SET status = 'paid', paid_at = ?, paid_by = ?, paid_on = ?, utr = ?, review_note = COALESCE(?, review_note) WHERE id = ? AND status = 'approved'");
                    $st->execute([$now, $userId, $on, $utr, $note ?: null, $id]);
                } catch (\PDOException $e) {
                    if ($e->getCode() === '23000') throw new ReferralException('That UTR is already recorded on another payout.');
                    throw $e;
                }
                break;
            case 'failed':
                if ($note === '') throw new ReferralException('Record why the transfer failed.');
                $st = $this->db->prepare("UPDATE partner_payouts SET status = 'failed', failure_reason = ?, reviewed_at = ?, reviewed_by = ? WHERE id = ? AND status = 'approved'");
                $st->execute([$note, $now, $userId, $id]);
                break;
            default:
                throw new ReferralException('Unknown action.');
        }
        if ($st->rowCount() === 0) throw new ReferralException('This payout has already moved on — refresh the page.');
        return $this->find($id);
    }

    public function listForPartner(int $partnerId, int $limit = 50): array
    {
        $st = $this->db->prepare('SELECT id, amount_paise, status, bank_snapshot, requested_at, reviewed_at, review_note, paid_on, utr, failure_reason FROM partner_payouts WHERE partner_id = ? ORDER BY id DESC LIMIT ' . (int)$limit);
        $st->execute([$partnerId]);
        return $st->fetchAll(PDO::FETCH_ASSOC);
    }

    public function queue(string $status = 'requested', int $page = 1, int $per = 50): array
    {
        $st = $this->db->prepare('SELECT o.*, p.full_name, p.admin_code, p.tier, p.kyc_status FROM partner_payouts o JOIN partners p ON p.id = o.partner_id
                                   WHERE o.status = ? ORDER BY o.requested_at ASC LIMIT ' . (int)$per . ' OFFSET ' . ((max(1, $page) - 1) * $per));
        $st->execute([$status]);
        return $st->fetchAll(PDO::FETCH_ASSOC);
    }

    public function queueCounts(): array
    {
        $out = [];
        foreach ($this->db->query('SELECT status, COUNT(*) c, SUM(amount_paise) s FROM partner_payouts GROUP BY status')->fetchAll(PDO::FETCH_ASSOC) as $r) {
            $out[$r['status']] = ['count' => (int)$r['c'], 'sum' => (int)$r['s']];
        }
        return $out;
    }
}
