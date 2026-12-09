<?php

namespace App\Models;

use PDO;

/**
 * Platform-wide (Super-Admin-configurable) settings — subscription reminder
 * schedule, platform GST details, refund policy, etc. — stored in the
 * existing generic `settings` table (id, pharmacy_id NULL, skey, svalue)
 * under pharmacy_id IS NULL rows. That table already exists and was unused
 * before this class; no schema change is needed to introduce it.
 *
 * Important: `settings`'s UNIQUE (pharmacy_id, skey) index does NOT actually
 * enforce uniqueness across pharmacy_id IS NULL rows — MySQL/MariaDB never
 * treats two NULLs as equal for a unique index, so two platform-wide rows
 * with the same skey could otherwise both be inserted. set() below never
 * relies on that constraint (no INSERT ... ON DUPLICATE KEY UPDATE); it
 * always looks the row up by skey first, then updates-or-inserts.
 */
class PlatformSettings
{
    public function __construct(private PDO $db) {}

    public function get(string $key, ?string $default = null): ?string
    {
        $stmt = $this->db->prepare('SELECT svalue FROM settings WHERE pharmacy_id IS NULL AND skey = :k LIMIT 1');
        $stmt->execute(['k' => $key]);
        $val = $stmt->fetchColumn();
        return $val === false ? $default : $val;
    }

    public function set(string $key, ?string $value): void
    {
        $stmt = $this->db->prepare('SELECT id FROM settings WHERE pharmacy_id IS NULL AND skey = :k LIMIT 1');
        $stmt->execute(['k' => $key]);
        $id = $stmt->fetchColumn();
        if ($id !== false) {
            $this->db->prepare('UPDATE settings SET svalue = :v WHERE id = :id')
                ->execute(['v' => $value, 'id' => (int)$id]);
        } else {
            $this->db->prepare('INSERT INTO settings (pharmacy_id, skey, svalue) VALUES (NULL, :k, :v)')
                ->execute(['k' => $key, 'v' => $value]);
        }
    }

    /** @return mixed */
    public function getJson(string $key, mixed $default = null): mixed
    {
        $raw = $this->get($key, null);
        if ($raw === null) return $default;
        $decoded = json_decode($raw, true);
        return ($decoded === null && $raw !== 'null') ? $default : $decoded;
    }

    public function setJson(string $key, mixed $value): void
    {
        $this->set($key, json_encode($value, JSON_UNESCAPED_UNICODE));
    }

    public function getBool(string $key, bool $default = false): bool
    {
        $raw = $this->get($key, null);
        if ($raw === null) return $default;
        return filter_var($raw, FILTER_VALIDATE_BOOLEAN);
    }

    public function setBool(string $key, bool $value): void
    {
        $this->set($key, $value ? '1' : '0');
    }

    /** Every platform-wide key at once, one query — used by settings screens so they don't do N round trips. */
    public function allPlatform(): array
    {
        $stmt = $this->db->query('SELECT skey, svalue FROM settings WHERE pharmacy_id IS NULL');
        $out = [];
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $out[$row['skey']] = $row['svalue'];
        }
        return $out;
    }
}
