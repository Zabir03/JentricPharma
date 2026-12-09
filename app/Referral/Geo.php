<?php
namespace App\Referral;

use PDO;

/** States / Union Territories and districts — database-backed reference data. */
final class Geo
{
    private static array $stateCache = [];

    public function __construct(private PDO $db) {}

    public function states(bool $activeOnly = true): array
    {
        $k = $activeOnly ? 'a' : 'all';
        if (!isset(self::$stateCache[$k])) {
            self::$stateCache[$k] = $this->db->query('SELECT id, code, name, type, is_active FROM geo_states'
                . ($activeOnly ? ' WHERE is_active = 1' : '') . ' ORDER BY name')->fetchAll(PDO::FETCH_ASSOC);
        }
        return self::$stateCache[$k];
    }

    public function state(int $id): ?array
    {
        $st = $this->db->prepare('SELECT * FROM geo_states WHERE id = ?');
        $st->execute([$id]);
        return $st->fetch(PDO::FETCH_ASSOC) ?: null;
    }

    public function districts(int $stateId, bool $activeOnly = true): array
    {
        $st = $this->db->prepare('SELECT id, name, is_active FROM geo_districts WHERE state_id = ?' . ($activeOnly ? ' AND is_active = 1' : '') . ' ORDER BY name');
        $st->execute([$stateId]);
        return $st->fetchAll(PDO::FETCH_ASSOC);
    }

    public function district(int $id): ?array
    {
        $st = $this->db->prepare('SELECT d.*, s.code AS state_code, s.name AS state_name, s.is_active AS state_active FROM geo_districts d JOIN geo_states s ON s.id = d.state_id WHERE d.id = ?');
        $st->execute([$id]);
        return $st->fetch(PDO::FETCH_ASSOC) ?: null;
    }

    /** Server-side check of a state (+ optional district) choice. Returns [state, district|null]. */
    public function validate(int $stateId, ?int $districtId, bool $districtRequired): array
    {
        $s = $this->state($stateId);
        if (!$s || !$s['is_active']) throw new ReferralException('Please choose a valid state or Union Territory.');
        $d = null;
        if ($districtRequired || $districtId) {
            $d = $districtId ? $this->district($districtId) : null;
            if (!$d || !$d['is_active'] || (int)$d['state_id'] !== $stateId) throw new ReferralException('Please choose a valid district in ' . $s['name'] . '.');
        }
        return [$s, $d];
    }

    public function label(?int $stateId, ?int $districtId): string
    {
        if (!$stateId) return 'All India';
        $s = $this->state($stateId);
        $d = $districtId ? $this->district($districtId) : null;
        return trim(($d ? $d['name'] . ', ' : '') . ($s['name'] ?? ''));
    }

    // ---- Super Admin maintenance --------------------------------------------------------------------------------
    public function setStateActive(int $id, bool $on): void
    {
        $this->db->prepare('UPDATE geo_states SET is_active = ? WHERE id = ?')->execute([$on ? 1 : 0, $id]);
        self::$stateCache = [];
    }

    public function saveDistrict(int $stateId, ?int $id, string $name, bool $active): int
    {
        $name = trim(preg_replace('/\s+/u', ' ', $name));
        if ($name === '' || mb_strlen($name) > 100) throw new ReferralException('District name is required (max 100 characters).');
        if (!$this->state($stateId)) throw new ReferralException('Unknown state.');
        $dup = $this->db->prepare('SELECT id FROM geo_districts WHERE state_id = ? AND name = ? AND id <> ?');
        $dup->execute([$stateId, $name, $id ?? 0]);
        if ($dup->fetchColumn()) throw new ReferralException('That district already exists in this state.');
        if ($id) {
            $d = $this->district($id);
            if (!$d || (int)$d['state_id'] !== $stateId) throw new ReferralException('Unknown district.');
            $this->db->prepare('UPDATE geo_districts SET name = ?, is_active = ? WHERE id = ?')->execute([$name, $active ? 1 : 0, $id]);
            return $id;
        }
        $this->db->prepare('INSERT INTO geo_districts (state_id, name, is_active) VALUES (?, ?, ?)')->execute([$stateId, $name, $active ? 1 : 0]);
        return (int)$this->db->lastInsertId();
    }

    /** Add any names from a pasted list (one per line) that don't exist yet. Returns how many were added. */
    public function bulkAdd(int $stateId, string $lines): int
    {
        $added = 0;
        foreach (preg_split('/\R/u', $lines) as $n) {
            $n = trim(preg_replace('/\s+/u', ' ', $n));
            if ($n === '' || mb_strlen($n) > 100) continue;
            $st = $this->db->prepare('INSERT IGNORE INTO geo_districts (state_id, name) VALUES (?, ?)');
            $st->execute([$stateId, $n]);
            $added += $st->rowCount();
        }
        return $added;
    }
}
