<?php
namespace App\Referral;

use PDO;
use RuntimeException;
use App\Models\AuditLog;
use App\Models\PlatformSettings;

/** A business-rule failure with a message that is safe to show to the user. */
class ReferralException extends RuntimeException {}

/** Integer-paise money helpers — no floating point in any stored or compared amount. */
final class Money
{
    /** Parse "1,234.50" / "70" / "0.5" (rupees) into paise. Throws on anything else. */
    public static function toPaise($rupees, bool $allowZero = true): int
    {
        $s = str_replace([',', ' ', '₹'], '', trim((string)$rupees));
        if (!preg_match('/^\d{1,9}(\.\d{1,2})?$/', $s)) throw new ReferralException('Enter an amount in rupees, e.g. 70 or 70.50.');
        [$r, $p] = array_pad(explode('.', $s, 2), 2, '0');
        $paise = (int)$r * 100 + (int)str_pad($p, 2, '0');
        if (!$allowZero && $paise <= 0) throw new ReferralException('The amount must be more than ₹0.');
        return $paise;
    }

    /** "₹1,234.50" (always 2 decimals for money in financial screens). */
    public static function fmt(int $paise): string
    {
        $neg = $paise < 0; $paise = abs($paise);
        return ($neg ? '−' : '') . '₹' . number_format(intdiv($paise, 100)) . '.' . str_pad((string)($paise % 100), 2, '0', STR_PAD_LEFT);
    }

    /** "5" / "5.25" (percent) -> basis points. */
    public static function toBp($percent): int
    {
        $s = trim((string)$percent);
        if (!preg_match('/^\d{1,3}(\.\d{1,2})?$/', $s)) throw new ReferralException('Enter a percentage such as 5 or 2.5.');
        [$a, $b] = array_pad(explode('.', $s, 2), 2, '0');
        $bp = (int)$a * 100 + (int)str_pad($b, 2, '0');
        if ($bp <= 0 || $bp > 10000) throw new ReferralException('The percentage must be above 0 and at most 100.');
        return $bp;
    }

    public static function bpLabel(int $bp): string
    {
        return rtrim(rtrim(number_format($bp / 100, 2, '.', ''), '0'), '.') . '%';
    }

    /** round-half-up percentage of an integer amount, all in integers */
    public static function percentOf(int $basePaise, int $bp): int
    {
        return intdiv($basePaise * $bp + 5000, 10000);
    }
}

/** Typed access to the referral settings (stored in the existing platform `settings` table). */
final class Settings
{
    public const DEFAULTS = [
        'referral.enabled' => '1',
        'referral.limit.co_max' => '10',
        'referral.limit.state_per_state' => '2',
        'referral.limit.district_per_district' => '2',
        'referral.limit.count_pending' => '1',
        'referral.attribution_days' => '30',
        'referral.holding_days' => '10',
        'referral.commission_base' => 'gross',
        'referral.max_total_percent' => '40',
        'referral.min_payout_paise' => '50000',
        'referral.card_valid_months' => '12',
        'referral.id_prefix.co' => 'JPC',
        'referral.id_prefix.state' => 'JPS',
        'referral.id_prefix.district' => 'JPD',
        'referral.apply_per_ip_per_hour' => '5',
    ];
    private array $cache = [];

    public function __construct(private PDO $db) {}

    public function get(string $key): string
    {
        if (!array_key_exists($key, $this->cache)) {
            $this->cache[$key] = (new PlatformSettings($this->db))->get($key, self::DEFAULTS[$key] ?? '') ?? (self::DEFAULTS[$key] ?? '');
        }
        return $this->cache[$key];
    }
    public function int(string $key): int { return (int)$this->get($key); }
    public function bool(string $key): bool { return $this->get($key) === '1'; }

    /** Validate + save the editable settings form. Returns [old => new] changes for the audit log. */
    public function save(array $in): array
    {
        $rules = [
            'referral.enabled' => fn($v) => in_array($v, ['0', '1'], true),
            'referral.limit.co_max' => fn($v) => ctype_digit($v) && (int)$v >= 0 && (int)$v <= 1000,
            'referral.limit.state_per_state' => fn($v) => ctype_digit($v) && (int)$v >= 0 && (int)$v <= 100,
            'referral.limit.district_per_district' => fn($v) => ctype_digit($v) && (int)$v >= 0 && (int)$v <= 100,
            'referral.limit.count_pending' => fn($v) => in_array($v, ['0', '1'], true),
            'referral.attribution_days' => fn($v) => ctype_digit($v) && (int)$v >= 1 && (int)$v <= 365,
            'referral.holding_days' => fn($v) => ctype_digit($v) && (int)$v >= 0 && (int)$v <= 365,
            'referral.commission_base' => fn($v) => in_array($v, ['gross', 'net_of_gst'], true),
            'referral.max_total_percent' => fn($v) => ctype_digit($v) && (int)$v >= 1 && (int)$v <= 100,
            'referral.min_payout_paise' => fn($v) => ctype_digit($v) && (int)$v >= 100 && (int)$v <= 100000000,
            'referral.card_valid_months' => fn($v) => ctype_digit($v) && (int)$v >= 1 && (int)$v <= 120,
            'referral.id_prefix.co' => fn($v) => (bool)preg_match('/^[A-Z]{2,6}$/', $v),
            'referral.id_prefix.state' => fn($v) => (bool)preg_match('/^[A-Z]{2,6}$/', $v),
            'referral.id_prefix.district' => fn($v) => (bool)preg_match('/^[A-Z]{2,6}$/', $v),
            'referral.apply_per_ip_per_hour' => fn($v) => ctype_digit($v) && (int)$v >= 1 && (int)$v <= 1000,
        ];
        $ps = new PlatformSettings($this->db);
        $changes = [];
        $prefixes = [];
        foreach ($rules as $k => $ok) {
            if (!array_key_exists($k, $in)) continue;
            $v = trim((string)$in[$k]);
            if (str_starts_with($k, 'referral.id_prefix')) { $v = strtoupper($v); $prefixes[] = $v; }
            if (!$ok($v)) throw new ReferralException('Invalid value for ' . $k . '.');
        }
        if (count($prefixes) !== count(array_unique($prefixes))) throw new ReferralException('Each role needs a different ID prefix.');
        foreach ($rules as $k => $ok) {
            if (!array_key_exists($k, $in)) continue;
            $v = trim((string)$in[$k]);
            if (str_starts_with($k, 'referral.id_prefix')) $v = strtoupper($v);
            $old = $this->get($k);
            if ($old !== $v) { $ps->set($k, $v); $changes[$k] = [$old, $v]; $this->cache[$k] = $v; }
        }
        return $changes;
    }
}

/** Audit trail for referral actions — the existing activity_logs table, via AuditLog::record(). */
final class Audit
{
    /** $actor: ['type'=>'user','id'=>..,'label'=>..,'role'=>..] or ['type'=>'partner','id'=>..,'label'=>..] or null (system) */
    public static function log(PDO $db, ?array $actor, string $action, string $details, string $targetType, ?int $targetId, string $status = 'success'): void
    {
        try {
            AuditLog::record($db, [
                'user_id' => ($actor['type'] ?? '') === 'user' ? (int)$actor['id'] : null,
                'pharmacy_id' => null,
                'action' => $action,
                'details' => mb_substr($details, 0, 1000),
                'role' => ($actor['type'] ?? '') === 'partner' ? 'partner' : ($actor['role'] ?? (($actor['type'] ?? '') === 'user' ? 'super_admin' : 'system')),
                'label' => $actor['label'] ?? 'system',
                'target_type' => $targetType, 'target_id' => $targetId,
                'status' => $status,
                'ip' => $_SERVER['REMOTE_ADDR'] ?? null, 'user_agent' => $_SERVER['HTTP_USER_AGENT'] ?? null,
            ]);
        } catch (\Throwable $e) {
            error_log('referral audit failed: ' . $e->getMessage());
        }
    }
}

/** Fraud / review cases. */
final class Flags
{
    public function __construct(private PDO $db) {}

    public function raise(string $kind, string $details, ?int $partnerId = null, ?int $pharmacyId = null, ?string $paymentRef = null, string $severity = 'warn', ?string $dedupe = null): void
    {
        try {
            $this->db->prepare('INSERT IGNORE INTO referral_flags (kind, severity, partner_id, pharmacy_id, payment_ref, details, dedupe_key, created_at)
                                VALUES (?, ?, ?, ?, ?, ?, ?, ?)')
                ->execute([$kind, $severity, $partnerId, $pharmacyId, $paymentRef, mb_substr($details, 0, 1000), $dedupe, date('Y-m-d H:i:s')]);
        } catch (\Throwable $e) {
            error_log('referral flag failed: ' . $e->getMessage());
        }
    }

    public function list(string $status = 'open', int $page = 1, int $per = 50): array
    {
        $st = $this->db->prepare('SELECT f.*, p.full_name AS partner_name, p.admin_code FROM referral_flags f LEFT JOIN partners p ON p.id = f.partner_id
                                   WHERE f.status = ? ORDER BY f.id DESC LIMIT ' . (int)$per . ' OFFSET ' . (max(0, $page - 1) * $per));
        $st->execute([$status]);
        return $st->fetchAll(PDO::FETCH_ASSOC);
    }

    public function countOpen(): int
    {
        return (int)$this->db->query("SELECT COUNT(*) FROM referral_flags WHERE status = 'open'")->fetchColumn();
    }

    public function resolve(int $id, string $status, string $note, int $userId): bool
    {
        if (!in_array($status, ['resolved', 'dismissed'], true)) throw new ReferralException('Invalid status.');
        if (trim($note) === '') throw new ReferralException('Add a note explaining the outcome.');
        $st = $this->db->prepare("UPDATE referral_flags SET status = ?, resolution_note = ?, resolved_by = ?, resolved_at = ? WHERE id = ? AND status = 'open'");
        $st->execute([$status, mb_substr($note, 0, 500), $userId, date('Y-m-d H:i:s'), $id]);
        return $st->rowCount() > 0;
    }
}

/**
 * Rate limiting for the public referral endpoints and the partner login, in its own table (referral_rate_events) so it
 * can never feed the pharmacy login's per-IP throttle (which counts every login_attempts row from an IP).
 */
final class RateLimit
{
    /** Count one event for (bucket, ip) and say whether it is still within $max per $windowSeconds. */
    public static function hit(PDO $db, string $bucket, string $ip, int $max, int $windowSeconds): bool
    {
        if (self::count($db, $bucket, $ip, $windowSeconds) >= $max) return false;
        self::record($db, $bucket, $ip);
        return true;
    }

    public static function count(PDO $db, string $bucket, ?string $ip, int $windowSeconds): int
    {
        $sql = 'SELECT COUNT(*) FROM referral_rate_events WHERE bucket = ? AND created_at >= ?';
        $a = [mb_substr($bucket, 0, 190), date('Y-m-d H:i:s', time() - $windowSeconds)];
        if ($ip !== null) { $sql .= ' AND ip = ?'; $a[] = $ip; }
        $st = $db->prepare($sql);
        $st->execute($a);
        return (int)$st->fetchColumn();
    }

    /** Events from one IP across every bucket with this prefix (e.g. failed logins against any partner account). */
    public static function countIpPrefix(PDO $db, string $prefix, string $ip, int $windowSeconds): int
    {
        $st = $db->prepare('SELECT COUNT(*) FROM referral_rate_events WHERE ip = ? AND created_at >= ? AND bucket LIKE ?');
        $st->execute([$ip, date('Y-m-d H:i:s', time() - $windowSeconds), str_replace(['%', '_'], ['\\%', '\\_'], $prefix) . '%']);
        return (int)$st->fetchColumn();
    }

    public static function record(PDO $db, string $bucket, string $ip): void
    {
        $db->prepare('INSERT INTO referral_rate_events (bucket, ip, created_at) VALUES (?, ?, ?)')->execute([mb_substr($bucket, 0, 190), mb_substr($ip, 0, 45), date('Y-m-d H:i:s')]);
        if (random_int(1, 200) === 1) $db->prepare('DELETE FROM referral_rate_events WHERE created_at < ? LIMIT 5000')->execute([date('Y-m-d H:i:s', time() - 2 * 86400)]);
    }
}
