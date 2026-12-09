<?php
namespace App\Models;

use PDO;
use RuntimeException;
use App\Core\Security;

/**
 * StaffManager — a Pharmacy Owner managing their own staff.
 *
 * Every method is scoped to ONE pharmacy (the owner's). An owner can never
 * see or touch another pharmacy's staff. Staff are always created with the
 * 'staff' role; owners assign granular permissions per person.
 *
 * Permission areas (granular):
 *   pos           - POS billing
 *   inventory     - Inventory & medicines
 *   purchases     - Purchases & suppliers
 *   invoice_edit  - Edit a completed invoice (correct medicines/qty/
 *                   discounts on an existing sale, without voiding it)
 *   sale_return   - Record a sales return (credit note): refunds money and
 *                   puts stock back, so — like invoice_edit — it is never bundled
 * (Reports/profit stay owner-only and are never grantable here.)
 *
 * The "Pharmacist" preset is a sensible default bundle the owner can apply
 * with one click, then fine-tune. invoice_edit and sale_return are deliberately NOT part of
 * any preset — editing a completed sale (and its inventory) is sensitive
 * enough that an owner should always grant it to a specific person on
 * purpose, not get it bundled in by picking a preset.
 */
class StaffManager
{
    /** All grantable permission areas with labels. */
    public const AREAS = [
        'pos'          => 'POS billing',
        'inventory'    => 'Inventory & medicines',
        'purchases'    => 'Purchases & suppliers',
        'invoice_edit' => 'Edit invoices',
        'sale_return'  => 'Process returns',
    ];

    /** Preset bundles. */
    public const PRESETS = [
        'pharmacist' => ['pos', 'inventory'],          // default Pharmacist
        'full'       => ['pos', 'inventory', 'purchases'],
        'cashier'    => ['pos'],
    ];

    public function __construct(private PDO $db, private array $securityConfig) {}

    /** List staff for this pharmacy (excludes the owner themselves). */
    public function all(int $pharmacyId): array
    {
        $stmt = $this->db->prepare(
            "SELECT u.* FROM users u
               JOIN roles r ON r.id = u.role_id
              WHERE u.pharmacy_id = :pid AND r.slug = 'staff'
              ORDER BY u.id DESC"
        );
        $stmt->execute(['pid' => $pharmacyId]);
        return $stmt->fetchAll();
    }

    /** Find one staff member, scoped to this pharmacy. */
    public function find(int $pharmacyId, int $userId): ?array
    {
        $stmt = $this->db->prepare(
            "SELECT u.* FROM users u
               JOIN roles r ON r.id = u.role_id
              WHERE u.id = :id AND u.pharmacy_id = :pid AND r.slug = 'staff' LIMIT 1"
        );
        $stmt->execute(['id' => $userId, 'pid' => $pharmacyId]);
        return $stmt->fetch() ?: null;
    }

    /** Decode a staff member's permissions into an array of area keys. */
    public static function permissionsOf(array $user): array
    {
        if (empty($user['permissions'])) return [];
        $decoded = json_decode($user['permissions'], true);
        return is_array($decoded) ? array_values(array_intersect($decoded, array_keys(self::AREAS))) : [];
    }

    /** Normalise a list of requested areas down to valid ones. */
    private function cleanAreas(array $areas): array
    {
        return array_values(array_intersect($areas, array_keys(self::AREAS)));
    }

    /** Public wrapper for re-displaying a form after a validation error. */
    public function cleanAreasPublic(array $areas): array
    {
        return $this->cleanAreas($areas);
    }

    /** Create a staff member under this pharmacy. */
    public function create(int $pharmacyId, int $ownerId, array $d): int
    {
        $name = trim($d['name'] ?? '');
        $email = trim($d['email'] ?? '');
        $password = $d['password'] ?? '';
        if ($name === '' || $email === '') {
            throw new RuntimeException('Name and email are required.');
        }
        if (strlen($password) < 8) {
            throw new RuntimeException('Password must be at least 8 characters.');
        }
        // unique email
        $chk = $this->db->prepare('SELECT COUNT(*) FROM users WHERE email = ?');
        $chk->execute([$email]);
        if ((int)$chk->fetchColumn() > 0) {
            throw new RuntimeException('A user with that email already exists.');
        }

        $staffRole = (int)$this->db->query("SELECT id FROM roles WHERE slug='staff'")->fetchColumn();
        $perms = json_encode($this->cleanAreas($d['permissions'] ?? []));
        $hash = Security::hashPassword($password, $this->securityConfig);
        $token = bin2hex(random_bytes(16));

        // 'disabled', not 'inactive' — matches the users.status ENUM('active','disabled')
        // in the actual schema (SETUP_ALL.sql). Writing 'inactive' here would hard-fail
        // under MySQL strict mode (the MySQL 8 default) as an invalid enum literal.
        $status = $d['status'] ?? 'active';
        if (!in_array($status, ['active','disabled'], true)) {
            $status = 'active';
        }
        $stmt = $this->db->prepare(
            'INSERT INTO users
               (pharmacy_id, role_id, name, email, phone, password_hash, status,
                permissions, session_token, created_by, email_verified_at)
             VALUES (:pid, :role, :name, :email, :phone, :hash, :status,
                :perms, :token, :owner, :verified)'
        );
        $stmt->execute([
            'pid' => $pharmacyId, 'role' => $staffRole,
            'name' => $name, 'email' => $email, 'phone' => $d['phone'] ?? null,
            'hash' => $hash,
            'status' => $status,
            'perms' => $perms, 'token' => $token, 'owner' => $ownerId,
            // Mandatory email verification: a staff login is NOT pre-verified any more. The staff member enters a code
            // sent to this address at first sign-in (the same /verify-email gate owners use); until then the owner may
            // still correct a mistyped address, after that it is permanent.
            'verified' => null,
        ]);
        return (int)$this->db->lastInsertId();
    }

    /** Update a staff member's profile + permissions (not password). */
    public function update(int $pharmacyId, int $userId, array $d): bool
    {
        $staff = $this->find($pharmacyId, $userId);
        if (!$staff) throw new RuntimeException('Staff member not found.');

        $name = trim($d['name'] ?? '');
        // Permanent email lock: once a staff login's address is verified it can never be changed — not by the owner,
        // not through a crafted POST. An omitted email keeps the current one. Before verification (registration not
        // finished) the owner may still correct a typo.
        $email = trim((string)($d['email'] ?? $staff['email']));
        if ($name === '' || $email === '') {
            throw new RuntimeException('Name and email are required.');
        }
        $emailChanged = strcasecmp($email, (string)$staff['email']) !== 0;
        if ($emailChanged && !empty($staff['email_verified_at'])) {
            throw new RuntimeException('This staff member\'s email address is verified and permanent. It cannot be changed.');
        }
        if ($emailChanged && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            throw new RuntimeException('Enter a valid email address.');
        }
        // email unique among OTHER users
        $chk = $this->db->prepare('SELECT COUNT(*) FROM users WHERE email = ? AND id <> ?');
        $chk->execute([$email, $userId]);
        if ((int)$chk->fetchColumn() > 0) {
            throw new RuntimeException('Another user already uses that email.');
        }

        $perms = json_encode($this->cleanAreas($d['permissions'] ?? []));
        $status = self::normalStatus((string)($d['status'] ?? $staff['status'])) ?? $staff['status'];

        // The CASE keeps the stored address whenever it is verified, so even a race with the staff member verifying
        // in between cannot change a verified address.
        $stmt = $this->db->prepare(
            'UPDATE users SET name=:name, email=CASE WHEN email_verified_at IS NULL THEN :email ELSE email END, phone=:phone,
                permissions=:perms, status=:status
             WHERE id=:id AND pharmacy_id=:pid'
        );
        return $stmt->execute([
            'name' => $name, 'email' => $email, 'phone' => $d['phone'] ?? null,
            'perms' => $perms, 'status' => $status,
            'id' => $userId, 'pid' => $pharmacyId,
        ]);
    }

    /**
     * users.status is ENUM('active','disabled'). The staff screens post 'disabled' (and older code used 'inactive'),
     * so both mean "deactivated". Anything else is rejected (null).
     */
    public static function normalStatus(string $s): ?string
    {
        return match ($s) { 'active' => 'active', 'disabled', 'inactive' => 'disabled', default => null };
    }

    /** Activate / deactivate. Deactivating also rotates the token (kicks them out). */
    public function setStatus(int $pharmacyId, int $userId, string $status): bool
    {
        // Previously only 'active'/'inactive' were accepted, but the staff list posts 'disabled' (the real ENUM value),
        // so every "Deactivate" click failed with "Invalid status." and a departing staff member kept access.
        $status = self::normalStatus($status) ?? throw new RuntimeException('Invalid status.');
        if (!$this->find($pharmacyId, $userId)) {
            throw new RuntimeException('Staff member not found.');
        }
        $token = bin2hex(random_bytes(16)); // force re-login regardless
        $stmt = $this->db->prepare(
            'UPDATE users SET status=:s, session_token=:t WHERE id=:id AND pharmacy_id=:pid'
        );
        return $stmt->execute(['s' => $status, 't' => $token, 'id' => $userId, 'pid' => $pharmacyId]);
    }

    /**
     * Reset a staff member's password and FORCE re-login by rotating the
     * session_token (any active session for them becomes invalid).
     */
    public function resetPassword(int $pharmacyId, int $userId, string $newPassword): bool
    {
        if (strlen($newPassword) < 8) {
            throw new RuntimeException('Password must be at least 8 characters.');
        }
        if (!$this->find($pharmacyId, $userId)) {
            throw new RuntimeException('Staff member not found.');
        }
        $hash = Security::hashPassword($newPassword, $this->securityConfig);
        $token = bin2hex(random_bytes(16));
        $stmt = $this->db->prepare(
            'UPDATE users SET password_hash=:h, session_token=:t WHERE id=:id AND pharmacy_id=:pid'
        );
        return $stmt->execute(['h' => $hash, 't' => $token, 'id' => $userId, 'pid' => $pharmacyId]);
    }

    /** Permanently remove a staff member. */
    public function delete(int $pharmacyId, int $userId): bool
    {
        if (!$this->find($pharmacyId, $userId)) {
            throw new RuntimeException('Staff member not found.');
        }
        $stmt = $this->db->prepare(
            "DELETE FROM users WHERE id=:id AND pharmacy_id=:pid
               AND role_id = (SELECT id FROM roles WHERE slug='staff')"
        );
        return $stmt->execute(['id' => $userId, 'pid' => $pharmacyId]);
    }
}
