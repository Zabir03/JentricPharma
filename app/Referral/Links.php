<?php
namespace App\Referral;

use PDO;

/** Invitation links (invite_co / invite_state / invite_district) and District Admins' customer referral links. */
final class Links
{
    public const KINDS = ['invite_co' => 'Co-Super Admin invitation', 'invite_state' => 'State Admin invitation',
        'invite_district' => 'District Admin invitation', 'customer' => 'Customer referral link'];

    public function __construct(private PDO $db) {}

    public function create(?int $partnerId, string $kind, ?int $stateId, ?string $label, ?int $maxUses, ?string $expiresAt, ?int $createdByUserId): array
    {
        if (!isset(self::KINDS[$kind])) throw new ReferralException('Unknown link type.');
        if ($maxUses !== null && ($maxUses < 1 || $maxUses > 1000)) throw new ReferralException('Maximum uses must be between 1 and 1000.');
        if ($expiresAt !== null) {
            $ts = strtotime($expiresAt);
            if (!$ts || $ts <= time()) throw new ReferralException('The expiry must be in the future.');
            $expiresAt = date('Y-m-d H:i:s', $ts);
        }
        $token = bin2hex(random_bytes(16));
        $this->db->prepare('INSERT INTO partner_links (partner_id, created_by_user_id, kind, token, state_id, label, max_uses, expires_at, created_at)
                            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)')
            ->execute([$partnerId, $createdByUserId, $kind, $token, $stateId, $label !== null ? mb_substr(trim($label), 0, 100) : null, $maxUses, $expiresAt, date('Y-m-d H:i:s')]);
        return ['id' => (int)$this->db->lastInsertId(), 'token' => $token];
    }

    public function forPartner(int $partnerId, ?string $kind = null): array
    {
        $st = $this->db->prepare('SELECT * FROM partner_links WHERE partner_id = ?' . ($kind ? ' AND kind = ?' : '') . ' ORDER BY revoked_at IS NULL DESC, id DESC LIMIT 200');
        $st->execute($kind ? [$partnerId, $kind] : [$partnerId]);
        return $st->fetchAll(PDO::FETCH_ASSOC);
    }

    public function ownerLinks(): array
    {
        return $this->db->query("SELECT * FROM partner_links WHERE kind = 'invite_co' ORDER BY revoked_at IS NULL DESC, id DESC LIMIT 200")->fetchAll(PDO::FETCH_ASSOC);
    }

    public function find(int $id): ?array
    {
        $st = $this->db->prepare('SELECT * FROM partner_links WHERE id = ?');
        $st->execute([$id]);
        return $st->fetch(PDO::FETCH_ASSOC) ?: null;
    }

    /**
     * Resolve a token to a usable link + its owner. Returns null when the token is malformed, unknown,
     * revoked, expired, used up, of the wrong kind, or its owner is not an approved partner.
     */
    public function resolve(string $token, array $kinds): ?array
    {
        if (!preg_match('/^[a-f0-9]{32}$/', $token)) return null;
        $st = $this->db->prepare('SELECT l.*, p.status AS owner_status, p.tier AS owner_tier, p.state_id AS owner_state_id, p.full_name AS owner_name,
                                         p.permissions AS owner_permissions, p.admin_code AS owner_code
                                    FROM partner_links l LEFT JOIN partners p ON p.id = l.partner_id WHERE l.token = ?');
        $st->execute([$token]);
        $l = $st->fetch(PDO::FETCH_ASSOC);
        if (!$l || !in_array($l['kind'], $kinds, true)) return null;
        if ($l['revoked_at'] || ($l['expires_at'] && strtotime($l['expires_at']) < time())) return null;
        if ($l['max_uses'] !== null && (int)$l['uses'] >= (int)$l['max_uses']) return null;
        if ($l['partner_id'] !== null && $l['owner_status'] !== 'approved') return null;
        if ($l['kind'] === 'invite_state') {
            $perms = json_decode((string)$l['owner_permissions'], true);
            if ($l['owner_tier'] !== 'co' || !is_array($perms) || !in_array('invite_state', $perms, true)) return null;
        }
        if ($l['kind'] === 'invite_district' && ($l['owner_tier'] !== 'state' || (int)$l['state_id'] !== (int)$l['owner_state_id'])) return null;
        if ($l['kind'] === 'customer' && $l['owner_tier'] !== 'district') return null;
        if ($l['kind'] === 'invite_co' && $l['partner_id'] !== null) return null;
        return $l;
    }

    /** Revoke — only the owning partner (when $partnerId given) or the Platform Owner (null). */
    public function revoke(int $id, ?int $partnerId, string $by): bool
    {
        $sql = 'UPDATE partner_links SET revoked_at = ?, revoked_by = ? WHERE id = ? AND revoked_at IS NULL';
        $a = [date('Y-m-d H:i:s'), mb_substr($by, 0, 120), $id];
        if ($partnerId !== null) { $sql .= ' AND partner_id = ?'; $a[] = $partnerId; }
        $st = $this->db->prepare($sql);
        $st->execute($a);
        return $st->rowCount() > 0;
    }

    public function countClick(int $id): void
    {
        $this->db->prepare('UPDATE partner_links SET clicks = clicks + 1 WHERE id = ?')->execute([$id]);
    }
}
