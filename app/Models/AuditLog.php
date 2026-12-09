<?php
namespace App\Models;

use PDO;
use PDOException;

/**
 * The platform audit trail (activity_logs). Writes come from logActivity() in public/index.php via record(); the
 * Super Admin Audit Log screen reads through search(). Append-only by design: nothing in the application updates or
 * deletes a row (purging a pharmacy keeps its audit rows), and only super_admin routes read it.
 *
 * Never put a password, OTP, token or other secret into $details or $label — callers pass ids and plain facts only.
 */
class AuditLog
{
    public const ROLES = ['super_admin' => 'Super Admin', 'pharmacy_owner' => 'Owner', 'staff' => 'Staff'];
    public const STATUSES = ['success' => 'Success', 'failure' => 'Failure'];
    public const TARGET_TYPES = ['pharmacy' => 'Pharmacy', 'user' => 'User', 'subscription' => 'Subscription', 'plan' => 'Plan', 'refund' => 'Refund', 'sale' => 'Invoice'];

    /** Set once an INSERT finds the pre-migration-045 table shape, so later writes in the same request skip the retry. */
    private static bool $legacyShape = false;

    public function __construct(private PDO $db) {}

    /**
     * Append one audit row. Keys: user_id, pharmacy_id, role, label, action, target_type, target_id, details,
     * status ('success'|'failure'), ip, user_agent. Only 'action' is required.
     *
     * Falls back to the original activity_logs columns when migration_045 has not run yet ("unknown column"), so
     * deploying the code first can never break a login or any other request that logs.
     */
    public static function record(PDO $db, array $e): void
    {
        $cut = fn($v, int $n) => $v === null || $v === '' ? null : mb_substr((string)$v, 0, $n);
        $base = [$e['user_id'] ?? null, $e['pharmacy_id'] ?? null];
        if (!self::$legacyShape) {
            try {
                $db->prepare('INSERT INTO activity_logs (user_id, pharmacy_id, user_role, user_label, action, target_type, target_id, details, status, ip_address, user_agent)
                              VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)')
                   ->execute(array_merge($base, [
                       $cut($e['role'] ?? null, 30), $cut($e['label'] ?? null, 190), $cut($e['action'], 100),
                       $cut($e['target_type'] ?? null, 40), isset($e['target_id']) ? (int)$e['target_id'] : null,
                       (string)($e['details'] ?? ''), ($e['status'] ?? 'success') === 'failure' ? 'failure' : 'success',
                       $cut($e['ip'] ?? null, 45), $cut($e['user_agent'] ?? null, 255),
                   ]));
                return;
            } catch (PDOException $ex) {
                if (($ex->errorInfo[1] ?? null) !== 1054) throw $ex; // 1054 = unknown column: migration_045 not applied yet
                self::$legacyShape = true;
            }
        }
        $db->prepare('INSERT INTO activity_logs (user_id, pharmacy_id, action, details, ip_address) VALUES (?, ?, ?, ?, ?)')
           ->execute(array_merge($base, [$cut($e['action'], 100), (string)($e['details'] ?? ''), $cut($e['ip'] ?? null, 45)]));
    }

    /** Every distinct action recorded so far (loose index scan on idx_logs_action — cheap at any table size). */
    public function actions(): array
    {
        return $this->db->query('SELECT DISTINCT action FROM activity_logs ORDER BY action')->fetchAll(PDO::FETCH_COLUMN);
    }

    /**
     * One page of audit rows, newest first, with keyset paging (never OFFSET, never a COUNT(*) over the table).
     *
     * @param array $f filters: from, to (Y-m-d), user (id, email or name), role, action, pharmacy (id, code or name),
     *                 status, target_type, target_id
     * @param ?int $before show rows older than this id (the "Older" link)
     * @param ?int $after  show rows newer than this id (the "Newer" link)
     * @return array{rows:array, older:?int, newer:?int}
     */
    public function search(array $f, ?int $before = null, ?int $after = null, int $limit = 50): array
    {
        $limit = max(10, min(200, $limit));
        [$where, $params, $alts] = $this->filterSql($f);
        if ($where === null) return ['rows' => [], 'older' => null, 'newer' => null];
        if ($after !== null) { $where[] = 'a.id > ?'; $params[] = $after; }
        elseif ($before !== null) { $where[] = 'a.id < ?'; $params[] = $before; }
        $order = $after !== null ? 'ASC' : 'DESC';

        // An "x OR y" across two indexes makes MySQL/MariaDB scan the table (measured ~0.6 s at 1M rows). Instead each
        // OR branch runs as its own index-backed query for the next page of ids; the branches are merged here.
        $branches = [[[], []]];
        foreach ($alts as $group) {
            $next = [];
            foreach ($branches as [$bw, $bp]) foreach ($group as [$sql, $sp]) $next[] = [array_merge($bw, [$sql]), array_merge($bp, $sp)];
            $branches = $next;
        }
        $ids = [];
        foreach ($branches as [$bw, $bp]) {
            $w = array_merge($where, $bw);
            $st = $this->db->prepare('SELECT a.id FROM activity_logs a' . ($w ? ' WHERE ' . implode(' AND ', $w) : '') . " ORDER BY a.id $order LIMIT " . ($limit + 1));
            $st->execute(array_merge($params, $bp));
            foreach ($st->fetchAll(PDO::FETCH_COLUMN) as $id) $ids[(int)$id] = true;
        }
        $ids = array_keys($ids);
        $order === 'ASC' ? sort($ids) : rsort($ids);
        $more = count($ids) > $limit;
        $ids = array_slice($ids, 0, $limit);

        $rows = [];
        if ($ids) {
            $stmt = $this->db->query(
                'SELECT a.*, u.name AS user_name, u.email AS user_email,
                        p.name AS pharmacy_name, p.pharmacy_code, tp.name AS target_pharmacy_name
                   FROM activity_logs a
                   LEFT JOIN users u ON u.id = a.user_id
                   LEFT JOIN pharmacies p ON p.id = a.pharmacy_id
                   LEFT JOIN pharmacies tp ON a.target_type = \'pharmacy\' AND tp.id = a.target_id
                  WHERE a.id IN (' . implode(',', $ids) . ') ORDER BY a.id DESC'
            );
            $rows = $stmt->fetchAll();
        }

        $first = $rows ? (int)$rows[0]['id'] : null;
        $last = $rows ? (int)$rows[count($rows) - 1]['id'] : null;
        return [
            'rows' => $rows,
            // older rows exist below this page if we were paging backwards and found extra, or paged forwards at all
            'older' => $rows && ($order === 'DESC' ? $more : true) ? $last : null,
            'newer' => $rows && ($order === 'ASC' ? $more : $before !== null) ? $first : null,
        ];
    }

    /**
     * WHERE fragments for the filters. Free-text user / pharmacy filters are resolved to ids against the (small,
     * indexed) users / pharmacies tables first, so the audit table itself is only ever probed through indexes.
     * Returns [AND-conditions, their params, OR-groups]; each OR-group is a list of [condition, params] alternatives
     * that search() runs as separate queries. Returns [null, [], []] when a filter can match nothing.
     */
    private function filterSql(array $f): array
    {
        $w = []; $p = []; $alts = [];
        $date = fn($v) => is_string($v) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $v) && strtotime($v) !== false ? $v : null;
        if ($from = $date($f['from'] ?? null)) { $w[] = 'a.created_at >= ?'; $p[] = $from . ' 00:00:00'; }
        if ($to = $date($f['to'] ?? null)) { $w[] = 'a.created_at < ?'; $p[] = date('Y-m-d', strtotime($to . ' +1 day')) . ' 00:00:00'; }
        if (isset(self::ROLES[$f['role'] ?? ''])) { $w[] = 'a.user_role = ?'; $p[] = $f['role']; }
        if (isset(self::STATUSES[$f['status'] ?? ''])) { $w[] = 'a.status = ?'; $p[] = $f['status']; }
        if (($f['action'] ?? '') !== '') { $w[] = 'a.action = ?'; $p[] = mb_substr((string)$f['action'], 0, 100); }
        if (isset(self::TARGET_TYPES[$f['target_type'] ?? ''])) {
            $w[] = 'a.target_type = ?'; $p[] = $f['target_type'];
            if (ctype_digit((string)($f['target_id'] ?? ''))) { $w[] = 'a.target_id = ?'; $p[] = (int)$f['target_id']; }
        }

        $user = trim((string)($f['user'] ?? ''));
        if ($user !== '') {
            if (ctype_digit($user)) {
                $w[] = 'a.user_id = ?'; $p[] = (int)$user;
            } else {
                $s = $this->db->prepare('SELECT id FROM users WHERE email = ? OR email LIKE ? OR name LIKE ? ORDER BY id LIMIT 200');
                $like = $this->like($user);
                $s->execute([$user, $like . '%', '%' . $like . '%']);
                $ids = array_map('intval', $s->fetchAll(PDO::FETCH_COLUMN));
                // an email with no account (e.g. a failed login for an unknown address) is only on the label snapshot
                $group = [['a.user_label LIKE ?', [$like . '%']]];
                if ($ids) array_unshift($group, ['a.user_id IN (' . implode(',', $ids) . ')', []]);
                $alts[] = $group;
            }
        }

        $ph = trim((string)($f['pharmacy'] ?? ''));
        if ($ph !== '') {
            if (ctype_digit($ph)) {
                $ids = [(int)$ph];
            } else {
                $s = $this->db->prepare('SELECT id FROM pharmacies WHERE pharmacy_code = ? OR name LIKE ? ORDER BY id LIMIT 200');
                $s->execute([$ph, '%' . $this->like($ph) . '%']);
                $ids = array_map('intval', $s->fetchAll(PDO::FETCH_COLUMN));
                if (!$ids) return [null, [], []];
            }
            $in = implode(',', $ids);
            // the pharmacy's own users' actions OR Super Admin actions taken on that pharmacy
            $alts[] = [["a.pharmacy_id IN ($in)", []], ["a.target_type = 'pharmacy' AND a.target_id IN ($in)", []]];
        }
        return [$w, $p, $alts];
    }

    private function like(string $s): string
    {
        return addcslashes($s, '%_\\');
    }
}
