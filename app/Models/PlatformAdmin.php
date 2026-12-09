<?php
namespace App\Models;

use PDO;
use RuntimeException;
use App\Core\Cache;
use App\Core\PlanPricing;
use App\Core\Validation;

/**
 * PlatformAdmin — Super-Admin-only operations across ALL pharmacies.
 *
 * Every method here is platform-level and must only be reachable behind a
 * super_admin role check (enforced in the router). Unlike the tenant
 * models, these are deliberately NOT scoped to one pharmacy.
 */
class PlatformAdmin
{
    public function __construct(private PDO $db) {}

    // ---------------- Pharmacies ----------------

    /**
     * @param bool $includeDeleted false (default) = only non-deleted pharmacies,
     *   matching every other list/count of "how many pharmacies do I have" in
     *   the app. true = ONLY soft-deleted ones (for the admin's "Deleted"
     *   view) — never mixes deleted and live rows in one result set, since
     *   the two views need different actions (delete vs restore).
     * @param ?int $page Pass a page number (1-based) to paginate (returns the
     *   ['rows'=>...,'total'=>...,'pages'=>...,'page'=>...] shape used
     *   elsewhere, e.g. Medicine::paginated()). Null (default) keeps the
     *   original behavior — every matching row, unpaginated — for any other
     *   caller that doesn't want to change shape.
     * @return array|array{rows:array,total:int,pages:int,page:int}
     */
    public function allPharmacies(string $search = '', bool $includeDeleted = false, ?int $page = null, int $perPage = 25): array
    {
        // medicine_count mirrors the existing user_count correlated subquery
        // below — both are index-backed (users.pharmacy_id, and
        // medicines(pharmacy_id, status) from migration_020) so this stays
        // cheap even as the medicine catalog grows.
        $sql = 'SELECT p.*,
                  (SELECT COUNT(*) FROM users u WHERE u.pharmacy_id = p.id) AS user_count,
                  (SELECT COUNT(*) FROM medicines m WHERE m.pharmacy_id = p.id AND m.status = "active") AS medicine_count,
                  (SELECT status FROM subscriptions s WHERE s.pharmacy_id = p.id
                     ORDER BY s.id DESC LIMIT 1) AS sub_status,
                  (SELECT ends_on FROM subscriptions s WHERE s.pharmacy_id = p.id
                     ORDER BY s.id DESC LIMIT 1) AS sub_ends_on,
                  sp.name AS plan_name' . ($includeDeleted ? ', du.name AS deleted_by_name, pu.name AS purged_by_name' : '') . '
                FROM pharmacies p
                LEFT JOIN subscription_plans sp ON sp.id = p.plan_id'
                . ($includeDeleted ? ' LEFT JOIN users du ON du.id = p.deleted_by LEFT JOIN users pu ON pu.id = p.purged_by' : '');
        $where = [$includeDeleted ? 'p.deleted_at IS NOT NULL' : 'p.deleted_at IS NULL'];
        $params = [];
        if ($search !== '') {
            $where[] = '(p.name LIKE :q1 OR p.pharmacy_code LIKE :q2)';
            $params['q1'] = '%' . $search . '%';
            $params['q2'] = '%' . $search . '%';
        }
        $sql .= ' WHERE ' . implode(' AND ', $where);

        if ($page === null) {
            $sql .= ' ORDER BY p.id DESC';
            $stmt = $this->db->prepare($sql);
            $stmt->execute($params);
            return $stmt->fetchAll();
        }

        $cnt = $this->db->prepare(
            'SELECT COUNT(*) FROM pharmacies p WHERE ' . implode(' AND ', $where)
        );
        $cnt->execute($params);
        $total = (int)$cnt->fetchColumn();

        $perPage = max(1, min(200, $perPage));
        $pages = max(1, (int)ceil($total / $perPage));
        $page = max(1, min($pages, $page));
        $offset = ($page - 1) * $perPage;

        $sql .= " ORDER BY p.id DESC LIMIT $perPage OFFSET $offset";
        $stmt = $this->db->prepare($sql);
        $stmt->execute($params);

        return ['rows' => $stmt->fetchAll(), 'total' => $total, 'pages' => $pages, 'page' => $page];
    }

    public function findPharmacy(int $id): ?array
    {
        $stmt = $this->db->prepare('SELECT * FROM pharmacies WHERE id = :id LIMIT 1');
        $stmt->execute(['id' => $id]);
        return $stmt->fetch() ?: null;
    }

    /**
     * Cross-pharmacy subscription-payments overview (Stage 4) — unlike
     * Payment::forPharmacy(), which is always scoped to one tenant, this is
     * the platform-wide list for Super Admin. Paginated the same way as
     * allPharmacies() above.
     *
     * @param string $status '' (any) or one of payments.status's enum values.
     */
    public function allPayments(string $search = '', string $status = '', int $page = 1, int $perPage = 25): array
    {
        $where = [];
        $params = [];
        if ($search !== '') {
            $where[] = '(p.name LIKE :q1 OR p.pharmacy_code LIKE :q2 OR pay.razorpay_payment_id LIKE :q3 OR pay.razorpay_order_id LIKE :q4)';
            $like = '%' . $search . '%';
            $params['q1'] = $like; $params['q2'] = $like; $params['q3'] = $like; $params['q4'] = $like;
        }
        if ($status !== '') {
            $where[] = 'pay.status = :status';
            $params['status'] = $status;
        }
        $whereSql = $where ? ' WHERE ' . implode(' AND ', $where) : '';

        $cnt = $this->db->prepare("SELECT COUNT(*) FROM payments pay JOIN pharmacies p ON p.id = pay.pharmacy_id$whereSql");
        $cnt->execute($params);
        $total = (int)$cnt->fetchColumn();

        $perPage = max(1, min(200, $perPage));
        $pages = max(1, (int)ceil($total / $perPage));
        $page = max(1, min($pages, $page));
        $offset = ($page - 1) * $perPage;

        $stmt = $this->db->prepare(
            "SELECT pay.*, p.name AS pharmacy_name, p.owner_name
               FROM payments pay
               JOIN pharmacies p ON p.id = pay.pharmacy_id
               $whereSql
               ORDER BY pay.id DESC LIMIT $perPage OFFSET $offset"
        );
        $stmt->execute($params);

        return ['rows' => $stmt->fetchAll(), 'total' => $total, 'pages' => $pages, 'page' => $page];
    }

    /** Same 15-char GSTIN format check used on every owner-facing GST field (signup, PharmacyProfile) — kept consistent here too. */
    private function normalizeGst(?string $gst): ?string
    {
        $gst = $gst !== null ? strtoupper(trim($gst)) : null;
        if ($gst === '') $gst = null;
        if ($gst !== null && !preg_match('/^[0-9A-Z]{15}$/', $gst)) {
            throw new RuntimeException('GST number should be 15 characters (letters and numbers), or left blank.');
        }
        return $gst;
    }

    public function createPharmacy(array $d): int
    {
        if (trim($d['name'] ?? '') === '') {
            throw new RuntimeException('Pharmacy name is required.');
        }
        $regNumber = Validation::registrationNumber($d['registration_number'] ?? '');
        // unique code: use provided or generate
        $code = trim($d['pharmacy_code'] ?? '');
        if ($code === '') {
            $code = 'PH-' . str_pad((string)random_int(1, 99999), 5, '0', STR_PAD_LEFT);
        }
        $chk = $this->db->prepare('SELECT COUNT(*) FROM pharmacies WHERE pharmacy_code = ?');
        $chk->execute([$code]);
        if ((int)$chk->fetchColumn() > 0) {
            throw new RuntimeException('That pharmacy code is already in use.');
        }

        $status = $d['status'] ?? 'active';
        if (!in_array($status, ['active', 'suspended'], true)) {
            $status = 'active';
        }
        $stmt = $this->db->prepare(
            'INSERT INTO pharmacies (pharmacy_code, name, owner_name, email, phone, address, gst_number, registration_number, status)
             VALUES (:code, :name, :owner, :email, :phone, :address, :gst, :regnum, :status)'
        );
        $stmt->execute([
            'code' => $code, 'name' => $d['name'],
            'owner' => $d['owner_name'] ?? null, 'email' => $d['email'] ?? null,
            'phone' => $d['phone'] ?? null, 'address' => $d['address'] ?? null,
            'gst' => $this->normalizeGst($d['gst_number'] ?? null),
            'regnum' => $regNumber,
            'status' => $status,
        ]);
        return (int)$this->db->lastInsertId();
    }

    /**
     * Create a pharmacy AND its owner login in one transaction. Generates a
     * random password and returns it once (it is hashed in storage), so the
     * super admin can hand it over / it can be emailed.
     *
     * @return array{pharmacy_id:int, code:string, owner_email:string, password:string}
     */
    public function createPharmacyWithOwner(array $d, array $securityConfig): array
    {
        $email = trim($d['email'] ?? '');
        if ($email === '') {
            throw new RuntimeException('Owner email is required to create a login.');
        }
        $chk = $this->db->prepare('SELECT COUNT(*) FROM users WHERE email = ?');
        $chk->execute([$email]);
        if ((int)$chk->fetchColumn() > 0) {
            throw new RuntimeException('A user with that email already exists.');
        }

        $this->db->beginTransaction();
        try {
            $pharmacyId = $this->createPharmacy($d);
            $code = $this->findPharmacy($pharmacyId)['pharmacy_code'];

            $ownerRole = (int)$this->db->query("SELECT id FROM roles WHERE slug='pharmacy_owner'")->fetchColumn();
            // readable but strong temp password
            $password = $this->generatePassword();
            $hash = \App\Core\Security::hashPassword($password, $securityConfig);

            $stmt = $this->db->prepare(
                'INSERT INTO users (pharmacy_id, role_id, name, email, phone, password_hash, status, email_verified_at)
                 VALUES (:pid, :role, :name, :email, :phone, :hash, "active", NULL)'
            );
            $stmt->execute([
                'pid' => $pharmacyId, 'role' => $ownerRole,
                'name' => $d['owner_name'] ?: $d['name'],
                'email' => $email, 'phone' => $d['phone'] ?? null, 'hash' => $hash,
            ]);

            $this->db->commit();
            return [
                'pharmacy_id' => $pharmacyId, 'code' => $code,
                'owner_email' => $email, 'password' => $password,
            ];
        } catch (\Throwable $e) {
            $this->db->rollBack();
            throw $e;
        }
    }

    /** Generate a readable temporary password (no ambiguous chars). */
    private function generatePassword(int $len = 10): string
    {
        $alphabet = 'ABCDEFGHJKLMNPQRSTUVWXYZabcdefghijkmnpqrstuvwxyz23456789';
        $out = '';
        $max = strlen($alphabet) - 1;
        for ($i = 0; $i < $len; $i++) {
            $out .= $alphabet[random_int(0, $max)];
        }
        return $out;
    }

    public function updatePharmacy(int $id, array $d): bool
    {
        if (!$this->findPharmacy($id)) return false;
        $regNumber = Validation::registrationNumber($d['registration_number'] ?? '');
        $stmt = $this->db->prepare(
            'UPDATE pharmacies SET name=:name, owner_name=:owner, email=:email,
                phone=:phone, address=:address, gst_number=:gst, registration_number=:regnum
             WHERE id=:id'
        );
        return $stmt->execute([
            'name' => $d['name'], 'owner' => $d['owner_name'] ?? null,
            'email' => $d['email'] ?? null, 'phone' => $d['phone'] ?? null,
            'address' => $d['address'] ?? null, 'gst' => $this->normalizeGst($d['gst_number'] ?? null),
            'regnum' => $regNumber,
            'id' => $id,
        ]);
    }

    /** Set pharmacy status: 'active' or 'suspended'. */
    public function setPharmacyStatus(int $id, string $status): bool
    {
        if (!in_array($status, ['active', 'suspended'], true)) {
            throw new RuntimeException('Invalid status.');
        }
        $stmt = $this->db->prepare('UPDATE pharmacies SET status = :s WHERE id = :id');
        return $stmt->execute(['s' => $status, 'id' => $id]);
    }

    /**
     * Support-side resolution for a pharmacy that has used up its
     * self-service Pharmacy Profile edits (see PharmacyProfile::updateProfile()):
     * zero out the used count so the owner can save again, without touching
     * profile_edit_limit (so it stays whatever it was — 2 by default, or
     * whatever an admin previously raised it to).
     */
    public function resetProfileEditCount(int $id): bool
    {
        $stmt = $this->db->prepare('UPDATE pharmacies SET profile_edits_used = 0 WHERE id = :id');
        return $stmt->execute(['id' => $id]);
    }

    /**
     * Soft-delete a pharmacy: sets deleted_at, and immediately kicks out
     * any of its users who are mid-session by rotating their session_token
     * (the same revocation mechanism StaffManager::setStatus() already
     * uses for one deactivated staffer — applied here to the whole tenant).
     *
     * Does NOT touch a single row of the pharmacy's own data (sales,
     * payments, purchases, subscriptions, prescriptions, medicines,
     * customers, ...) — everything stays exactly as it was, just hidden
     * from the default admin list and blocked from login, and reversible
     * via restorePharmacy(). This replaces what used to be a real
     * `DELETE FROM pharmacies` (cascading away the tenant's entire
     * financial/audit history with no way back) — see migration_023 in
     * SETUP_ALL.sql for the schema side of this change.
     *
     * Safety unchanged: the caller must pass the exact pharmacy name as
     * typed confirmation, or nothing happens. Who deleted it and the
     * optional reason are stored on the row (shown in the Deleted list).
     */
    public function deletePharmacy(int $id, string $typedName, ?int $adminId = null, ?string $reason = null): bool
    {
        $ph = $this->findPharmacy($id);
        if (!$ph) {
            throw new RuntimeException('Pharmacy not found.');
        }
        if ($ph['deleted_at'] !== null) {
            throw new RuntimeException('This pharmacy is already deleted.');
        }
        if (trim($typedName) !== trim($ph['name'])) {
            throw new RuntimeException('The name you typed does not match. Deletion cancelled.');
        }
        $reason = trim(preg_replace('/[\x00-\x1F\x7F]+/u', ' ', (string)$reason));
        $this->db->beginTransaction();
        try {
            $stmt = $this->db->prepare('UPDATE pharmacies SET deleted_at = :now, deleted_by = :by, delete_reason = :reason WHERE id = :id');
            $stmt->execute(['now' => date('Y-m-d H:i:s'), 'by' => $adminId, 'reason' => $reason !== '' ? mb_substr($reason, 0, 255) : null, 'id' => $id]);

            // Force-logout every session this pharmacy's users currently
            // hold — same mechanism as a single staff deactivation
            // (StaffManager::setStatus()), applied tenant-wide. One
            // bin2hex(random_bytes(16)) per user, same as everywhere else
            // in this app that mints a session_token — not a SQL-side
            // RAND()-derived value, which isn't a CSPRNG. Auth::check()
            // also re-validates deleted_at on every request as a second,
            // independent layer (in case a session_token was never set on
            // an older account).
            $userIds = $this->db->prepare('SELECT id FROM users WHERE pharmacy_id = :pid');
            $userIds->execute(['pid' => $id]);
            $rotate = $this->db->prepare('UPDATE users SET session_token = :t WHERE id = :uid');
            foreach ($userIds->fetchAll(PDO::FETCH_COLUMN) as $uid) {
                $rotate->execute(['t' => bin2hex(random_bytes(16)), 'uid' => $uid]);
            }

            $this->db->commit();
            return true;
        } catch (\Throwable $e) {
            $this->db->rollBack();
            throw $e;
        }
    }

    /** Undo a soft-delete. The pharmacy and all its data were never touched — this just makes it visible/usable again. */
    public function restorePharmacy(int $id): bool
    {
        $ph = $this->findPharmacy($id);
        if (!$ph) {
            throw new RuntimeException('Pharmacy not found.');
        }
        if (!empty($ph['purged_at'])) {
            throw new RuntimeException('This pharmacy was permanently deleted and cannot be restored.');
        }
        if ($ph['deleted_at'] === null) {
            throw new RuntimeException('This pharmacy is not deleted.');
        }
        // purged_at IS NULL in the WHERE too: a purge that commits between the check above and this
        // statement can never be "restored" into an empty tenant.
        $stmt = $this->db->prepare('UPDATE pharmacies SET deleted_at = NULL, deleted_by = NULL, delete_reason = NULL WHERE id = :id AND purged_at IS NULL');
        $stmt->execute(['id' => $id]);
        if ($stmt->rowCount() !== 1) {
            throw new RuntimeException('This pharmacy can no longer be restored.');
        }
        return true;
    }

    // ---------------- Permanent deletion (purge) ----------------

    /**
     * Tenant data removed by purgePharmacy(), leaf tables first so no foreign key is ever violated whatever the
     * delete rules are on a given database (production has drifted from SETUP_ALL.sql before — see migration_023).
     * Each step: [table, [table => column that must exist], SQL with one "?" = the pharmacy id]. A step whose
     * tables/columns don't exist on this database (e.g. never-built stub tables) is skipped, never an error.
     *
     * KEPT on purpose (the platform's own records about the tenant, and the audit trail):
     *   pharmacies (anonymised tombstone row), subscriptions, payments, refunds, pharmacy_capacity_addons,
     *   activity_logs, tax_audit_log.
     */
    private const PURGE_STEPS = [
        ['sale_return_items', ['sale_return_items' => 'return_id', 'sale_returns' => 'pharmacy_id'], 'DELETE ri FROM `sale_return_items` ri JOIN `sale_returns` r ON r.id = ri.return_id WHERE r.pharmacy_id = ?'],
        ['sale_returns', ['sale_returns' => 'pharmacy_id'], 'DELETE FROM `sale_returns` WHERE pharmacy_id = ?'],
        ['sale_edit_history', ['sale_edit_history' => 'pharmacy_id'], 'DELETE FROM `sale_edit_history` WHERE pharmacy_id = ?'],
        ['prescriptions', ['prescriptions' => 'pharmacy_id'], 'DELETE FROM `prescriptions` WHERE pharmacy_id = ?'],
        ['sale_items', ['sale_items' => 'sale_id', 'sales' => 'pharmacy_id'], 'DELETE si FROM `sale_items` si JOIN `sales` s ON s.id = si.sale_id WHERE s.pharmacy_id = ?'],
        ['sales', ['sales' => 'pharmacy_id'], 'DELETE FROM `sales` WHERE pharmacy_id = ?'],
        ['stock_movements', ['stock_movements' => 'pharmacy_id'], 'DELETE FROM `stock_movements` WHERE pharmacy_id = ?'],
        ['purchase_items', ['purchase_items' => 'purchase_id', 'purchases' => 'pharmacy_id'], 'DELETE pi FROM `purchase_items` pi JOIN `purchases` pu ON pu.id = pi.purchase_id WHERE pu.pharmacy_id = ?'],
        ['purchases', ['purchases' => 'pharmacy_id'], 'DELETE FROM `purchases` WHERE pharmacy_id = ?'],
        ['medicine_batches', ['medicine_batches' => 'pharmacy_id'], 'DELETE FROM `medicine_batches` WHERE pharmacy_id = ?'],
        ['medicines', ['medicines' => 'pharmacy_id'], 'DELETE FROM `medicines` WHERE pharmacy_id = ?'],
        ['customers', ['customers' => 'pharmacy_id'], 'DELETE FROM `customers` WHERE pharmacy_id = ?'],
        ['suppliers', ['suppliers' => 'pharmacy_id'], 'DELETE FROM `suppliers` WHERE pharmacy_id = ?'],
        ['ticket_messages', ['ticket_messages' => 'ticket_id', 'support_tickets' => 'pharmacy_id'], 'DELETE tm FROM `ticket_messages` tm JOIN `support_tickets` t ON t.id = tm.ticket_id WHERE t.pharmacy_id = ?'],
        ['support_tickets', ['support_tickets' => 'pharmacy_id'], 'DELETE FROM `support_tickets` WHERE pharmacy_id = ?'],
        ['export_logs', ['export_logs' => 'pharmacy_id'], 'DELETE FROM `export_logs` WHERE pharmacy_id = ?'],
        ['reminder_log', ['reminder_log' => 'pharmacy_id'], 'DELETE FROM `reminder_log` WHERE pharmacy_id = ?'],
        ['invoice_counters', ['invoice_counters' => 'pharmacy_id'], 'DELETE FROM `invoice_counters` WHERE pharmacy_id = ?'],
        ['pharmacy_print_settings', ['pharmacy_print_settings' => 'pharmacy_id'], 'DELETE FROM `pharmacy_print_settings` WHERE pharmacy_id = ?'],
        ['notifications', ['notifications' => 'pharmacy_id'], 'DELETE FROM `notifications` WHERE pharmacy_id = ?'],
        ['employees', ['employees' => 'pharmacy_id'], 'DELETE FROM `employees` WHERE pharmacy_id = ?'],
        ['inventory', ['inventory' => 'pharmacy_id'], 'DELETE FROM `inventory` WHERE pharmacy_id = ?'],
        ['returns', ['returns' => 'pharmacy_id'], 'DELETE FROM `returns` WHERE pharmacy_id = ?'],
        ['expenses', ['expenses' => 'pharmacy_id'], 'DELETE FROM `expenses` WHERE pharmacy_id = ?'],
        ['settings', ['settings' => 'pharmacy_id'], 'DELETE FROM `settings` WHERE pharmacy_id = ?'],
        ['pending_signups', ['pending_signups' => 'created_pharmacy_id'], 'DELETE FROM `pending_signups` WHERE created_pharmacy_id = ?'],
        ['verifications', ['verifications' => 'user_id', 'users' => 'pharmacy_id'], 'DELETE v FROM `verifications` v JOIN `users` u ON u.id = v.user_id WHERE u.pharmacy_id = ?'],
        ['users', ['users' => 'pharmacy_id'], 'DELETE FROM `users` WHERE pharmacy_id = ?'],
    ];

    /** pharmacies columns the tombstone keeps; every other NULLable column is cleared (contact, identity, bank, files...). */
    private const TOMBSTONE_KEEP = ['plan_id', 'deleted_at', 'deleted_by', 'delete_reason', 'purged_at', 'purged_by', 'created_at', 'updated_at'];

    /**
     * When a soft-deleted pharmacy may be permanently deleted.
     * @return array{eligible:bool, eligible_at:?string, days_left:?int, purged:bool}
     */
    public static function purgeEligibility(array $ph, int $retentionDays, ?int $now = null): array
    {
        $now ??= time();
        if (!empty($ph['purged_at'])) return ['eligible' => false, 'eligible_at' => null, 'days_left' => null, 'purged' => true];
        if (empty($ph['deleted_at'])) return ['eligible' => false, 'eligible_at' => null, 'days_left' => null, 'purged' => false];
        $at = strtotime($ph['deleted_at'] . ' +' . max(1, $retentionDays) . ' days');
        return ['eligible' => $at <= $now, 'eligible_at' => date('Y-m-d H:i:s', $at),
                'days_left' => $at <= $now ? 0 : (int)ceil(($at - $now) / 86400), 'purged' => false];
    }

    /**
     * Permanently delete a soft-deleted pharmacy once its retention period has passed.
     *
     * One transaction: every tenant table is emptied for this pharmacy (PURGE_STEPS) and the pharmacies row becomes an
     * anonymised tombstone ("Deleted pharmacy #id", contact/identity columns cleared, purged_at/purged_by set). If any
     * statement fails, everything rolls back — a purge is all or nothing. The pharmacy row is locked (FOR UPDATE) and
     * every precondition is re-checked under that lock, so a concurrent restore or a second purge cannot interleave.
     * Uploaded files (prescriptions, registration certificate) are removed only AFTER the commit, so a rolled-back
     * purge never loses a file; a file that cannot be removed is reported, not fatal.
     *
     * @return array{counts:array<string,int>, files_removed:int, files_failed:int, code:string}
     */
    public function purgePharmacy(int $id, string $typedName, int $adminId, int $retentionDays, string $prescriptionDir, string $certDir): array
    {
        $files = [];
        $counts = [];
        $this->db->beginTransaction();
        try {
            $lock = $this->db->prepare('SELECT * FROM pharmacies WHERE id = ? FOR UPDATE');
            $lock->execute([$id]);
            $ph = $lock->fetch();
            if (!$ph) {
                throw new RuntimeException('Pharmacy not found.');
            }
            if (!empty($ph['purged_at'])) {
                throw new RuntimeException('This pharmacy has already been permanently deleted.');
            }
            if ($ph['deleted_at'] === null) {
                throw new RuntimeException('Only a deleted pharmacy can be permanently deleted. Delete it first; it becomes eligible after the retention period.');
            }
            $elig = self::purgeEligibility($ph, $retentionDays);
            if (!$elig['eligible']) {
                throw new RuntimeException('Not yet eligible: permanent deletion is available from ' . date('d M Y, H:i', strtotime($elig['eligible_at'])) . ' (' . $elig['days_left'] . ' day(s) left).');
            }
            if (trim($typedName) !== trim($ph['name'])) {
                throw new RuntimeException('The name you typed does not match. Permanent deletion cancelled.');
            }

            $cols = $this->columnsByTable();
            $has = fn(string $t, string $c) => isset($cols[$t][$c]);

            if ($has('prescriptions', 'stored_name')) {
                $rx = $this->db->prepare('SELECT stored_name FROM prescriptions WHERE pharmacy_id = ? AND stored_name IS NOT NULL');
                $rx->execute([$id]);
                foreach ($rx->fetchAll(PDO::FETCH_COLUMN) as $name) $files[] = [$prescriptionDir, (string)$name];
            }
            if (!empty($ph['reg_cert_stored_name'])) $files[] = [$certDir, (string)$ph['reg_cert_stored_name']];

            foreach (self::PURGE_STEPS as [$table, $needs, $sql]) {
                foreach ($needs as $t => $c) if (!$has($t, $c)) continue 2;
                $st = $this->db->prepare($sql);
                $st->execute([$id]);
                $counts[$table] = $st->rowCount();
            }

            $set = ['name = :name', 'status = :status', 'purged_at = :now', 'purged_by = :by'];
            foreach ($cols['pharmacies'] ?? [] as $c => $nullable) {
                if ($nullable && !in_array($c, self::TOMBSTONE_KEEP, true)) $set[] = "`$c` = NULL";
            }
            $this->db->prepare('UPDATE pharmacies SET ' . implode(', ', $set) . ' WHERE id = :id')->execute([
                'name' => 'Deleted pharmacy #' . $id, 'status' => 'suspended', 'now' => date('Y-m-d H:i:s'), 'by' => $adminId, 'id' => $id,
            ]);

            $this->db->commit();
        } catch (\Throwable $e) {
            if ($this->db->inTransaction()) $this->db->rollBack();
            throw $e;
        }

        $removed = 0; $failed = 0;
        foreach ($files as [$dir, $name]) {
            $base = realpath($dir);
            $real = $base !== false ? realpath(rtrim($dir, '/\\') . DIRECTORY_SEPARATOR . basename($name)) : false;
            if ($real === false) continue; // already gone
            if (!str_starts_with($real, $base . DIRECTORY_SEPARATOR) || !is_file($real)) { $failed++; continue; }
            if (@unlink($real)) $removed++; else $failed++;
        }
        return ['counts' => $counts, 'files_removed' => $removed, 'files_failed' => $failed, 'code' => (string)$ph['pharmacy_code']];
    }

    /** [table => [column => isNullable]] for the tables a purge touches, read from information_schema once. */
    private function columnsByTable(): array
    {
        $tables = array_unique(array_merge(['pharmacies', 'prescriptions'], ...array_map(fn($s) => array_keys($s[1]), self::PURGE_STEPS)));
        $in = implode(',', array_fill(0, count($tables), '?'));
        $st = $this->db->prepare("SELECT TABLE_NAME, COLUMN_NAME, IS_NULLABLE FROM information_schema.COLUMNS
                                   WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME IN ($in)");
        $st->execute(array_values($tables));
        $out = [];
        foreach ($st->fetchAll(PDO::FETCH_NUM) as [$t, $c, $n]) $out[$t][$c] = $n === 'YES';
        return $out;
    }

    // ---------------- Subscriptions ----------------

    public function subscriptionsFor(int $pharmacyId): array
    {
        $stmt = $this->db->prepare(
            'SELECT * FROM subscriptions WHERE pharmacy_id = :pid ORDER BY id DESC'
        );
        $stmt->execute(['pid' => $pharmacyId]);
        return $stmt->fetchAll();
    }

    public function currentSubscription(int $pharmacyId): ?array
    {
        $stmt = $this->db->prepare(
            'SELECT * FROM subscriptions WHERE pharmacy_id = :pid ORDER BY id DESC LIMIT 1'
        );
        $stmt->execute(['pid' => $pharmacyId]);
        return $stmt->fetch() ?: null;
    }

    public function findSubscription(int $id): ?array
    {
        $stmt = $this->db->prepare('SELECT * FROM subscriptions WHERE id = :id LIMIT 1');
        $stmt->execute(['id' => $id]);
        return $stmt->fetch() ?: null;
    }

    /**
     * The latest end date among this pharmacy's CURRENTLY VALID subscriptions
     * (not suspended, not force-expired, and end date not already in the
     * past). Used so that paying for a renewal EXTENDS from existing paid
     * cover instead of wasting time still remaining on the current plan.
     * Returns null if there is no current valid cover (start from today).
     */
    public function activeCoverEndDate(int $pharmacyId): ?string
    {
        $stmt = $this->db->prepare('SELECT status, ends_on FROM subscriptions WHERE pharmacy_id = :pid');
        $stmt->execute(['pid' => $pharmacyId]);
        $today = date('Y-m-d');
        $best = null;
        foreach ($stmt->fetchAll() as $r) {
            if (($r['status'] ?? '') === 'suspended') continue;
            if (($r['status'] ?? '') === 'expired') continue;
            $ends = (string)($r['ends_on'] ?? '');
            if ($ends === '' || $ends < $today) continue;
            if ($best === null || $ends > $best) $best = $ends;
        }
        return $best;
    }

    /** Create a subscription. Duration derives ends_on from the plan. */
    public function createSubscription(int $pharmacyId, array $d): int
    {
        if (!$this->findPharmacy($pharmacyId)) {
            throw new RuntimeException('Pharmacy not found.');
        }
        $plan = in_array($d['plan'] ?? '', ['monthly','quarterly','yearly'], true) ? $d['plan'] : 'monthly';
        $start = $d['starts_on'] ?? date('Y-m-d');
        $ends = $d['ends_on'] ?? self::deriveEnd($start, $plan);

        $subStatus = $d['status'] ?? 'active';
        if (!in_array($subStatus, ['active','suspended','expired'], true)) {
            $subStatus = 'active';
        }
        $stmt = $this->db->prepare(
            'INSERT INTO subscriptions
               (pharmacy_id, plan, setup_cost, maintenance_cost, amount, starts_on, ends_on, status, notes)
             VALUES (:pid, :plan, :setup, :maint, :amount, :start, :end, :status, :notes)'
        );
        $stmt->execute([
            'pid' => $pharmacyId, 'plan' => $plan,
            'setup' => (float)($d['setup_cost'] ?? 0),
            'maint' => (float)($d['maintenance_cost'] ?? 0),
            'amount' => (float)($d['amount'] ?? 0),
            'start' => $start, 'end' => $ends,
            'status' => $subStatus,
            'notes' => $d['notes'] ?? null,
        ]);
        return (int)$this->db->lastInsertId();
    }

    /** Modify an existing subscription (plan, costs, dates, status). */
    public function updateSubscription(int $id, array $d): bool
    {
        $sub = $this->findSubscription($id);
        if (!$sub) return false;
        $plan = in_array($d['plan'] ?? $sub['plan'], ['monthly','quarterly','yearly'], true) ? ($d['plan'] ?? $sub['plan']) : $sub['plan'];
        $newStatus = $d['status'] ?? $sub['status'];
        if (!in_array($newStatus, ['active','suspended','expired'], true)) {
            $newStatus = $sub['status'];
        }
        $stmt = $this->db->prepare(
            'UPDATE subscriptions SET plan=:plan, setup_cost=:setup, maintenance_cost=:maint,
                amount=:amount, starts_on=:start, ends_on=:end, status=:status, notes=:notes
             WHERE id=:id'
        );
        return $stmt->execute([
            'plan' => $plan,
            'setup' => (float)($d['setup_cost'] ?? $sub['setup_cost']),
            'maint' => (float)($d['maintenance_cost'] ?? $sub['maintenance_cost']),
            'amount' => (float)($d['amount'] ?? $sub['amount']),
            'start' => $d['starts_on'] ?? $sub['starts_on'],
            'end' => $d['ends_on'] ?? $sub['ends_on'],
            'status' => $newStatus,
            'notes' => $d['notes'] ?? $sub['notes'],
            'id' => $id,
        ]);
    }

    /** Extend a subscription by N days/months from its current end date. */
    public function extendSubscription(int $id, string $by): bool
    {
        $sub = $this->findSubscription($id);
        if (!$sub) return false;
        $base = strtotime($sub['ends_on']);
        $newEnd = match ($by) {
            '1m' => strtotime('+1 month', $base),
            '3m' => strtotime('+3 months', $base),
            '6m' => strtotime('+6 months', $base),
            '1y' => strtotime('+1 year', $base),
            '30d' => strtotime('+30 days', $base),
            default => throw new RuntimeException('Invalid extension period.'),
        };
        $stmt = $this->db->prepare(
            "UPDATE subscriptions SET ends_on = :end, status = 'active' WHERE id = :id"
        );
        return $stmt->execute(['end' => date('Y-m-d', $newEnd), 'id' => $id]);
    }

    public function setSubscriptionStatus(int $id, string $status): bool
    {
        if (!in_array($status, ['active','suspended','expired'], true)) {
            throw new RuntimeException('Invalid status.');
        }
        $stmt = $this->db->prepare('UPDATE subscriptions SET status = :s WHERE id = :id');
        return $stmt->execute(['s' => $status, 'id' => $id]);
    }

    public static function deriveEnd(string $start, string $plan): string
    {
        $base = strtotime($start);
        return match ($plan) {
            'monthly'   => date('Y-m-d', strtotime('+1 month', $base)),
            'quarterly' => date('Y-m-d', strtotime('+3 months', $base)),
            'yearly'    => date('Y-m-d', strtotime('+1 year', $base)),
            default     => date('Y-m-d', strtotime('+1 month', $base)),
        };
    }

    /** Platform-wide stats for the dashboard. */
    public function stats(): array
    {
        return [
            'pharmacies' => (int)$this->db->query('SELECT COUNT(*) FROM pharmacies')->fetchColumn(),
            'active_pharmacies' => (int)$this->db->query("SELECT COUNT(*) FROM pharmacies WHERE status='active'")->fetchColumn(),
            'users' => (int)$this->db->query('SELECT COUNT(*) FROM users')->fetchColumn(),
            'active_subs' => (int)$this->db->query("SELECT COUNT(*) FROM subscriptions WHERE status='active'")->fetchColumn(),
        ];
    }

    // ---------------- Capacity plans (Demo/Small/Medium/Professional/...) ----------------

    /** All capacity tiers, active first then by sort_order (or every tier including inactive). */
    public function listPlans(bool $activeOnly = false): array
    {
        $sql = 'SELECT * FROM subscription_plans';
        if ($activeOnly) $sql .= ' WHERE is_active = 1';
        $sql .= ' ORDER BY sort_order ASC, id ASC';
        return $this->db->query($sql)->fetchAll();
    }

    public function findPlan(int $id): ?array
    {
        $stmt = $this->db->prepare('SELECT * FROM subscription_plans WHERE id = :id LIMIT 1');
        $stmt->execute(['id' => $id]);
        return $stmt->fetch() ?: null;
    }

    /**
     * Create or update a capacity tier. Limit fields are NULL when left
     * blank in the form, meaning "unlimited" for that dimension — never a
     * hardcoded branch per plan name, just data the enforcement layer reads.
     */
    public function savePlan(?int $id, array $d): int
    {
        $code = trim($d['code'] ?? '');
        $name = trim($d['name'] ?? '');
        if ($code === '' || $name === '') {
            throw new RuntimeException('Plan code and name are required.');
        }
        // Prices + discounts (monthly and yearly, independent): validated on
        // the server here — never trust the form's min/step attributes alone.
        $priceErrors = PlanPricing::validate($d);
        if ($priceErrors) {
            throw new RuntimeException(implode(' ', $priceErrors));
        }
        $prices = PlanPricing::normalize($d);
        $toLimit = fn($v) => ($v === '' || $v === null) ? null : max(0, (int)$v);
        // NOTE: subscription_plans.features (a legacy 3-flag JSON column) is
        // deliberately no longer written here. Since migration_013, real
        // feature enforcement (PlanLimits::hasFeature()) reads exclusively
        // from the features/plan_features catalog tables, managed at
        // /admin/plan-features — writing this stale column gave admins the
        // false impression that toggling it here had any effect.
        $params = [
            'code' => $code, 'name' => $name,
            'description' => trim($d['description'] ?? '') ?: null,
            'medicine_limit' => $toLimit($d['medicine_limit'] ?? null),
            'user_limit' => $toLimit($d['user_limit'] ?? null),
            'invoice_monthly_limit' => $toLimit($d['invoice_monthly_limit'] ?? null),
            'export_monthly_limit' => $toLimit($d['export_monthly_limit'] ?? null),
            'duration_days' => $toLimit($d['duration_days'] ?? null),
            'price_monthly' => $prices['price_monthly'],
            'price_yearly' => $prices['price_yearly'],
            'discount_monthly_enabled' => $prices['discount_monthly_enabled'],
            'discount_price_monthly' => $prices['discount_price_monthly'],
            'discount_yearly_enabled' => $prices['discount_yearly_enabled'],
            'discount_price_yearly' => $prices['discount_price_yearly'],
            'support_level' => trim($d['support_level'] ?? '') ?: null,
            'is_featured' => !empty($d['is_featured']) ? 1 : 0,
            'is_active' => !empty($d['is_active']) ? 1 : 0,
            'sort_order' => (int)($d['sort_order'] ?? 0),
        ];
        if ($id) {
            $chk = $this->db->prepare('SELECT COUNT(*) FROM subscription_plans WHERE code = ? AND id <> ?');
            $chk->execute([$code, $id]);
            if ((int)$chk->fetchColumn() > 0) throw new RuntimeException('That plan code is already in use.');
            $stmt = $this->db->prepare(
                'UPDATE subscription_plans SET code=:code, name=:name, description=:description,
                    medicine_limit=:medicine_limit, user_limit=:user_limit,
                    invoice_monthly_limit=:invoice_monthly_limit, export_monthly_limit=:export_monthly_limit,
                    duration_days=:duration_days,
                    price_monthly=:price_monthly, price_yearly=:price_yearly,
                    discount_monthly_enabled=:discount_monthly_enabled, discount_price_monthly=:discount_price_monthly,
                    discount_yearly_enabled=:discount_yearly_enabled, discount_price_yearly=:discount_price_yearly,
                    support_level=:support_level, is_featured=:is_featured,
                    is_active=:is_active, sort_order=:sort_order
                 WHERE id=:id'
            );
            $params['id'] = $id;
            $stmt->execute($params);
            Cache::bump('planlimits');
            return $id;
        }
        $chk = $this->db->prepare('SELECT COUNT(*) FROM subscription_plans WHERE code = ?');
        $chk->execute([$code]);
        if ((int)$chk->fetchColumn() > 0) throw new RuntimeException('That plan code is already in use.');
        // The legacy `features` JSON column is not listed: it is no longer
        // written (see the NOTE above) and defaults to NULL. Listing it here
        // with no bound value made every new-plan INSERT fail (SQLSTATE HY093).
        $stmt = $this->db->prepare(
            'INSERT INTO subscription_plans
               (code, name, description, medicine_limit, user_limit, invoice_monthly_limit,
                export_monthly_limit, duration_days, price_monthly, price_yearly,
                discount_monthly_enabled, discount_price_monthly, discount_yearly_enabled, discount_price_yearly,
                support_level, is_featured, is_active, sort_order)
             VALUES
               (:code, :name, :description, :medicine_limit, :user_limit, :invoice_monthly_limit,
                :export_monthly_limit, :duration_days, :price_monthly, :price_yearly,
                :discount_monthly_enabled, :discount_price_monthly, :discount_yearly_enabled, :discount_price_yearly,
                :support_level, :is_featured, :is_active, :sort_order)'
        );
        $stmt->execute($params);
        Cache::bump('planlimits');
        return (int)$this->db->lastInsertId();
    }

    public function setPlanActive(int $id, bool $active): bool
    {
        $stmt = $this->db->prepare('UPDATE subscription_plans SET is_active = :a WHERE id = :id');
        $ok = $stmt->execute(['a' => $active ? 1 : 0, 'id' => $id]);
        Cache::bump('planlimits');
        return $ok;
    }

    /**
     * Assign/change/upgrade/downgrade a pharmacy's capacity tier. Starts the
     * clock on plan_expires_at only if the plan is duration-bound (e.g.
     * Demo); non-time-boxed plans (Small/Medium/Professional) leave it NULL
     * — their access is governed by the existing billing subscription, not
     * a plan-level countdown.
     */
    public function assignPlan(int $pharmacyId, int $planId): bool
    {
        $plan = $this->findPlan($planId);
        if (!$plan) throw new RuntimeException('Plan not found.');
        if (!$this->findPharmacy($pharmacyId)) throw new RuntimeException('Pharmacy not found.');
        $expiresAt = !empty($plan['duration_days'])
            ? date('Y-m-d H:i:s', strtotime('+' . (int)$plan['duration_days'] . ' days'))
            : null;
        $stmt = $this->db->prepare(
            'UPDATE pharmacies SET plan_id = :plan_id, plan_started_at = :started, plan_expires_at = :expires WHERE id = :id'
        );
        $ok = $stmt->execute([
            'plan_id' => $planId, 'started' => date('Y-m-d H:i:s'), 'expires' => $expiresAt, 'id' => $pharmacyId,
        ]);
        Cache::bump('planlimits');
        return $ok;
    }

    /** Remove a pharmacy's capacity tier (falls back to unrestricted/legacy behavior). */
    public function unassignPlan(int $pharmacyId): bool
    {
        $stmt = $this->db->prepare('UPDATE pharmacies SET plan_id = NULL, plan_started_at = NULL, plan_expires_at = NULL WHERE id = :id');
        $ok = $stmt->execute(['id' => $pharmacyId]);
        Cache::bump('planlimits');
        return $ok;
    }

    /** Push a duration-bound plan's (e.g. Demo) expiry forward by N days from now. */
    public function extendDemo(int $pharmacyId, int $days): bool
    {
        if (!$this->findPharmacy($pharmacyId)) throw new RuntimeException('Pharmacy not found.');
        $stmt = $this->db->prepare(
            'UPDATE pharmacies SET plan_expires_at = :expires WHERE id = :id'
        );
        return $stmt->execute([
            'expires' => date('Y-m-d H:i:s', strtotime('+' . max(1, $days) . ' days')),
            'id' => $pharmacyId,
        ]);
    }

    /** Current tier + usage for one pharmacy, for the admin subscriptions page. */
    public function usageFor(int $pharmacyId): array
    {
        $limits = new \App\Core\PlanLimits($this->db);
        return [
            'plan' => $limits->planFor($pharmacyId),
            'usage' => $limits->usage($pharmacyId),
            'demo' => $limits->demoState($pharmacyId),
        ];
    }

    // ---------------- Extra medicine-capacity add-ons ----------------

    /**
     * Admin-configurable add-on packages (capacity + price), active first
     * then sort_order.
     *
     * @param int|null $scopeToPlanId When given (the customer-facing
     *   /subscription page passes the pharmacy's own plan_id), ONLY
     *   packages explicitly assigned to that exact tier are returned
     *   (plan_id = that tier) — fail-closed. A package with no plan_id set
     *   is a catalog entry an admin hasn't finished configuring yet and is
     *   never shown to any customer's self-service purchase view, so one
     *   plan's pricing can never leak to another plan's customers just
     *   because a package was left unassigned. Admin screens call this
     *   with no third argument and see EVERY package regardless of
     *   scoping (including unassigned ones, so there's somewhere to assign
     *   them from) — they're managing the catalog, not shopping in it.
     */
    public function listAddonPackages(bool $activeOnly = false, ?int $scopeToPlanId = null): array
    {
        $sql = 'SELECT * FROM capacity_addons';
        $where = [];
        $params = [];
        if ($activeOnly) $where[] = 'is_active = 1';
        if ($scopeToPlanId !== null) {
            $where[] = 'plan_id = :scope_plan_id';
            $params['scope_plan_id'] = $scopeToPlanId;
        }
        if ($where) $sql .= ' WHERE ' . implode(' AND ', $where);
        $sql .= ' ORDER BY sort_order ASC, id ASC';
        $stmt = $this->db->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll();
    }

    public function findAddonPackage(int $id): ?array
    {
        $stmt = $this->db->prepare('SELECT * FROM capacity_addons WHERE id = :id LIMIT 1');
        $stmt->execute(['id' => $id]);
        return $stmt->fetch() ?: null;
    }

    public function saveAddonPackage(?int $id, array $d): int
    {
        $name = trim($d['name'] ?? '');
        $extra = (int)($d['extra_medicines'] ?? 0);
        $price = (float)($d['price'] ?? 0);
        if ($name === '' || $extra <= 0) {
            throw new RuntimeException('Package name and a positive medicine amount are required.');
        }
        // Blank ("— all plans —") = NULL = offered to every tier, same as
        // every package before this field existed.
        $planId = ($d['plan_id'] ?? '') !== '' ? (int)$d['plan_id'] : null;
        if ($planId !== null && !$this->findPlan($planId)) {
            throw new RuntimeException('Selected plan was not found.');
        }
        $params = [
            'name' => $name, 'extra_medicines' => $extra, 'price' => $price, 'plan_id' => $planId,
            'is_active' => !empty($d['is_active']) ? 1 : 0,
            'sort_order' => (int)($d['sort_order'] ?? 0),
        ];
        if ($id) {
            $stmt = $this->db->prepare(
                'UPDATE capacity_addons SET name=:name, extra_medicines=:extra_medicines, price=:price, plan_id=:plan_id,
                    is_active=:is_active, sort_order=:sort_order WHERE id=:id'
            );
            $params['id'] = $id;
            $stmt->execute($params);
            return $id;
        }
        $stmt = $this->db->prepare(
            'INSERT INTO capacity_addons (name, extra_medicines, price, plan_id, is_active, sort_order)
             VALUES (:name, :extra_medicines, :price, :plan_id, :is_active, :sort_order)'
        );
        $stmt->execute($params);
        return (int)$this->db->lastInsertId();
    }

    public function setAddonPackageActive(int $id, bool $active): bool
    {
        $stmt = $this->db->prepare('UPDATE capacity_addons SET is_active = :a WHERE id = :id');
        return $stmt->execute(['a' => $active ? 1 : 0, 'id' => $id]);
    }

    /**
     * Grant extra medicine capacity to a pharmacy. $extraMedicines is
     * snapshotted onto the grant row so later edits to the package (or its
     * deletion) never retroactively change what a pharmacy already has.
     *
     * @param int|null $adminUserId Who granted it — a super admin's user id
     *   for an admin-mediated grant (the admin records what was actually
     *   agreed/paid via $pricePaid for their own bookkeeping), or NULL for
     *   a self-service grant made automatically after a verified Razorpay
     *   payment (see /subscription/addon/verify) — granted_by is nullable
     *   specifically so the history table can tell the two apart.
     */
    public function grantAddon(int $pharmacyId, ?int $addonPackageId, int $extraMedicines, ?float $pricePaid, ?int $adminUserId, ?string $notes = null): int
    {
        if (!$this->findPharmacy($pharmacyId)) throw new RuntimeException('Pharmacy not found.');
        if ($extraMedicines <= 0) throw new RuntimeException('Extra medicine amount must be positive.');
        $stmt = $this->db->prepare(
            'INSERT INTO pharmacy_capacity_addons (pharmacy_id, addon_id, extra_medicines, price_paid, status, granted_by, notes)
             VALUES (:pid, :addon_id, :extra, :price, "active", :by, :notes)'
        );
        $stmt->execute([
            'pid' => $pharmacyId, 'addon_id' => $addonPackageId, 'extra' => $extraMedicines,
            'price' => $pricePaid, 'by' => $adminUserId, 'notes' => $notes,
        ]);
        Cache::bump('planlimits');
        return (int)$this->db->lastInsertId();
    }

    public function revokeAddon(int $id): bool
    {
        $stmt = $this->db->prepare("UPDATE pharmacy_capacity_addons SET status = 'revoked' WHERE id = :id");
        $ok = $stmt->execute(['id' => $id]);
        Cache::bump('planlimits');
        return $ok;
    }

    /** Active add-on grants for one pharmacy, for the admin subscriptions page. */
    public function activeAddonsFor(int $pharmacyId): array
    {
        $stmt = $this->db->prepare(
            "SELECT pca.*, ca.name AS package_name
               FROM pharmacy_capacity_addons pca
               LEFT JOIN capacity_addons ca ON ca.id = pca.addon_id
              WHERE pca.pharmacy_id = :pid AND pca.status = 'active'
              ORDER BY pca.id DESC"
        );
        $stmt->execute(['pid' => $pharmacyId]);
        return $stmt->fetchAll();
    }

    // ---------------- Feature-permission catalog ----------------

    /** All feature keys in the catalog, active first then by category/sort_order. */
    public function listFeatures(bool $activeOnly = false): array
    {
        $sql = 'SELECT * FROM features';
        if ($activeOnly) $sql .= ' WHERE is_active = 1';
        $sql .= ' ORDER BY category ASC, sort_order ASC, id ASC';
        return $this->db->query($sql)->fetchAll();
    }

    public function findFeature(int $id): ?array
    {
        $stmt = $this->db->prepare('SELECT * FROM features WHERE id = :id LIMIT 1');
        $stmt->execute(['id' => $id]);
        return $stmt->fetch() ?: null;
    }

    public function saveFeature(?int $id, array $d): int
    {
        $key = trim($d['key'] ?? '');
        $name = trim($d['name'] ?? '');
        if ($key === '' || $name === '') {
            throw new RuntimeException('Feature key and name are required.');
        }
        $category = in_array($d['category'] ?? '', ['essential','standard','advanced','professional'], true)
            ? $d['category'] : 'standard';
        $params = [
            'key' => $key, 'name' => $name, 'description' => trim($d['description'] ?? '') ?: null,
            'category' => $category, 'is_active' => !empty($d['is_active']) ? 1 : 0,
            'sort_order' => (int)($d['sort_order'] ?? 0),
        ];
        if ($id) {
            $chk = $this->db->prepare('SELECT COUNT(*) FROM features WHERE `key` = ? AND id <> ?');
            $chk->execute([$key, $id]);
            if ((int)$chk->fetchColumn() > 0) throw new RuntimeException('That feature key is already in use.');
            $stmt = $this->db->prepare(
                'UPDATE features SET `key`=:key, name=:name, description=:description,
                    category=:category, is_active=:is_active, sort_order=:sort_order WHERE id=:id'
            );
            $params['id'] = $id;
            $stmt->execute($params);
            Cache::bump('planlimits');
            return $id;
        }
        $chk = $this->db->prepare('SELECT COUNT(*) FROM features WHERE `key` = ?');
        $chk->execute([$key]);
        if ((int)$chk->fetchColumn() > 0) throw new RuntimeException('That feature key is already in use.');
        $stmt = $this->db->prepare(
            'INSERT INTO features (`key`, name, description, category, is_active, sort_order)
             VALUES (:key, :name, :description, :category, :is_active, :sort_order)'
        );
        $stmt->execute($params);
        Cache::bump('planlimits');
        return (int)$this->db->lastInsertId();
    }

    public function setFeatureActive(int $id, bool $active): bool
    {
        $stmt = $this->db->prepare('UPDATE features SET is_active = :a WHERE id = :id');
        $ok = $stmt->execute(['a' => $active ? 1 : 0, 'id' => $id]);
        Cache::bump('planlimits');
        return $ok;
    }

    /** Feature keys currently included in a plan (for pre-checking the admin checkbox matrix). */
    public function featureKeysForPlan(int $planId): array
    {
        $stmt = $this->db->prepare(
            "SELECT f.`key` FROM plan_features pf JOIN features f ON f.id = pf.feature_id WHERE pf.plan_id = :pid"
        );
        $stmt->execute(['pid' => $planId]);
        return $stmt->fetchAll(PDO::FETCH_COLUMN);
    }

    /**
     * Feature display names for every plan, in ONE query (not one query
     * per plan) — used by the Capacity Plans list to show what's really
     * enforced (plan_features), replacing the old display that read the
     * now-unenforced subscription_plans.features JSON column.
     * Returns [plan_id => ['Feature name', ...]].
     */
    public function featureNamesByPlan(): array
    {
        $stmt = $this->db->query(
            "SELECT pf.plan_id, f.name FROM plan_features pf
               JOIN features f ON f.id = pf.feature_id
              WHERE f.is_active = 1
              ORDER BY pf.plan_id, f.sort_order, f.id"
        );
        $out = [];
        foreach ($stmt->fetchAll() as $row) {
            $out[(int)$row['plan_id']][] = $row['name'];
        }
        return $out;
    }

    /** Replace a plan's full feature set in one transaction (checkbox-matrix save). */
    public function setPlanFeatures(int $planId, array $featureIds): void
    {
        if (!$this->findPlan($planId)) throw new RuntimeException('Plan not found.');
        $featureIds = array_values(array_unique(array_map('intval', $featureIds)));
        $this->db->beginTransaction();
        try {
            $this->db->prepare('DELETE FROM plan_features WHERE plan_id = :pid')->execute(['pid' => $planId]);
            if ($featureIds) {
                $stmt = $this->db->prepare('INSERT INTO plan_features (plan_id, feature_id) VALUES (:pid, :fid)');
                foreach ($featureIds as $fid) {
                    $stmt->execute(['pid' => $planId, 'fid' => $fid]);
                }
            }
            $this->db->commit();
            Cache::bump('planlimits');
        } catch (\Throwable $e) {
            $this->db->rollBack();
            throw $e;
        }
    }

    // ---------------- Dashboard tab keywords ----------------

    /** Every tab keyword, active first then sort_order (or every row including inactive). */
    public function listTabKeywords(bool $activeOnly = false): array
    {
        $sql = 'SELECT * FROM dashboard_tab_keywords';
        if ($activeOnly) $sql .= ' WHERE is_active = 1';
        $sql .= ' ORDER BY sort_order ASC, id ASC';
        return $this->db->query($sql)->fetchAll();
    }

    public function findTabKeyword(int $id): ?array
    {
        $stmt = $this->db->prepare('SELECT * FROM dashboard_tab_keywords WHERE id = :id LIMIT 1');
        $stmt->execute(['id' => $id]);
        return $stmt->fetch() ?: null;
    }

    /**
     * Create or update a tab's keyword. tab_key is free text so the admin
     * can label a future/custom tab too, not just the ones seeded today.
     */
    public function saveTabKeyword(?int $id, array $d): int
    {
        $tabKey = trim($d['tab_key'] ?? '');
        $label = trim($d['label'] ?? '');
        if ($tabKey === '' || $label === '') {
            throw new RuntimeException('Tab key and keyword are required.');
        }
        $params = [
            'tab_key' => $tabKey, 'label' => $label,
            'is_active' => !empty($d['is_active']) ? 1 : 0,
            'sort_order' => (int)($d['sort_order'] ?? 0),
        ];
        if ($id) {
            $chk = $this->db->prepare('SELECT COUNT(*) FROM dashboard_tab_keywords WHERE tab_key = ? AND id <> ?');
            $chk->execute([$tabKey, $id]);
            if ((int)$chk->fetchColumn() > 0) throw new RuntimeException('That tab key already has a keyword.');
            $stmt = $this->db->prepare(
                'UPDATE dashboard_tab_keywords SET tab_key=:tab_key, label=:label, is_active=:is_active, sort_order=:sort_order WHERE id=:id'
            );
            $params['id'] = $id;
            $stmt->execute($params);
            return $id;
        }
        $chk = $this->db->prepare('SELECT COUNT(*) FROM dashboard_tab_keywords WHERE tab_key = ?');
        $chk->execute([$tabKey]);
        if ((int)$chk->fetchColumn() > 0) throw new RuntimeException('That tab key already has a keyword.');
        $stmt = $this->db->prepare(
            'INSERT INTO dashboard_tab_keywords (tab_key, label, is_active, sort_order) VALUES (:tab_key, :label, :is_active, :sort_order)'
        );
        $stmt->execute($params);
        return (int)$this->db->lastInsertId();
    }

    public function setTabKeywordActive(int $id, bool $active): bool
    {
        $stmt = $this->db->prepare('UPDATE dashboard_tab_keywords SET is_active = :a WHERE id = :id');
        return $stmt->execute(['a' => $active ? 1 : 0, 'id' => $id]);
    }

    // ---------------- Dashboard keyboard shortcuts ----------------

    /**
     * Active shortcuts for a given dashboard, or every shortcut (admin
     * screen) when $scope is null. 'both'-scoped rows (Dashboard, Support)
     * are included whenever a specific scope is requested, since they
     * appear identically on both sidebars.
     */
    public function listShortcuts(bool $activeOnly = false, ?string $scope = null): array
    {
        $sql = 'SELECT * FROM dashboard_shortcuts';
        $where = [];
        $params = [];
        if ($activeOnly) $where[] = 'is_active = 1';
        if ($scope !== null) { $where[] = "scope IN (:scope, 'both')"; $params['scope'] = $scope; }
        if ($where) $sql .= ' WHERE ' . implode(' AND ', $where);
        $sql .= ' ORDER BY scope ASC, sort_order ASC, id ASC';
        $stmt = $this->db->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll();
    }

    public function findShortcut(int $id): ?array
    {
        $stmt = $this->db->prepare('SELECT * FROM dashboard_shortcuts WHERE id = :id LIMIT 1');
        $stmt->execute(['id' => $id]);
        return $stmt->fetch() ?: null;
    }

    /**
     * Create or update a shortcut. shortcut_key must be exactly 'g' + one
     * letter/digit — no Ctrl/Alt/Cmd/Meta combos are ever allowed, which is
     * what structurally guarantees these can never collide with a browser
     * or OS shortcut (those always require a modifier key). Also rejects
     * any shortcut_key already active on an overlapping scope, so two tabs
     * on the same sidebar can never fight over the same keys.
     */
    public function saveShortcut(?int $id, array $d): int
    {
        $tabKey = trim($d['tab_key'] ?? '');
        $label = trim($d['label'] ?? '');
        $shortcutKey = strtolower(trim($d['shortcut_key'] ?? ''));
        $href = trim($d['href'] ?? '');
        $description = trim($d['description'] ?? '');
        $scope = in_array($d['scope'] ?? '', ['customer', 'admin', 'both'], true) ? $d['scope'] : 'customer';
        if ($tabKey === '' || $label === '' || $href === '') {
            throw new RuntimeException('Tab key, label, and destination are required.');
        }
        if ($description === '') {
            throw new RuntimeException("A description is required — it's what customers see explaining what this shortcut does (the raw key combo itself is no longer shown on the dashboard).");
        }
        if (!preg_match('/^g [a-z0-9]$/', $shortcutKey)) {
            throw new RuntimeException("Shortcut must be 'g' followed by a single letter or digit (e.g. 'g m') — no Ctrl/Alt/Cmd combos, to avoid clashing with browser or system shortcuts.");
        }
        if ($href[0] !== '/') {
            throw new RuntimeException('Destination must be a path starting with / (e.g. /medicines).');
        }

        $collisionSql = "SELECT COUNT(*) FROM dashboard_shortcuts
                           WHERE shortcut_key = :key AND is_active = 1 AND id <> :self_id
                             AND (scope = :scope OR scope = 'both' OR :scope2 = 'both')";
        $collision = $this->db->prepare($collisionSql);
        $collision->execute(['key' => $shortcutKey, 'self_id' => $id ?? 0, 'scope' => $scope, 'scope2' => $scope]);
        if ((int)$collision->fetchColumn() > 0) {
            throw new RuntimeException("The shortcut '{$shortcutKey}' is already used by another tab on this dashboard. Choose a different key.");
        }

        $params = [
            'tab_key' => $tabKey, 'label' => $label, 'shortcut_key' => $shortcutKey, 'href' => $href,
            'description' => $description, 'scope' => $scope,
            'is_active' => !empty($d['is_active']) ? 1 : 0,
            'sort_order' => (int)($d['sort_order'] ?? 0),
        ];
        if ($id) {
            $chk = $this->db->prepare('SELECT COUNT(*) FROM dashboard_shortcuts WHERE tab_key = ? AND id <> ?');
            $chk->execute([$tabKey, $id]);
            if ((int)$chk->fetchColumn() > 0) throw new RuntimeException('That tab key already has a shortcut.');
            $stmt = $this->db->prepare(
                'UPDATE dashboard_shortcuts SET tab_key=:tab_key, label=:label, shortcut_key=:shortcut_key,
                    href=:href, description=:description, scope=:scope, is_active=:is_active, sort_order=:sort_order WHERE id=:id'
            );
            $params['id'] = $id;
            $stmt->execute($params);
            return $id;
        }
        $chk = $this->db->prepare('SELECT COUNT(*) FROM dashboard_shortcuts WHERE tab_key = ?');
        $chk->execute([$tabKey]);
        if ((int)$chk->fetchColumn() > 0) throw new RuntimeException('That tab key already has a shortcut.');
        $stmt = $this->db->prepare(
            'INSERT INTO dashboard_shortcuts (tab_key, label, shortcut_key, href, description, scope, is_active, sort_order)
             VALUES (:tab_key, :label, :shortcut_key, :href, :description, :scope, :is_active, :sort_order)'
        );
        $stmt->execute($params);
        return (int)$this->db->lastInsertId();
    }

    public function setShortcutActive(int $id, bool $active): bool
    {
        $stmt = $this->db->prepare('UPDATE dashboard_shortcuts SET is_active = :a WHERE id = :id');
        return $stmt->execute(['a' => $active ? 1 : 0, 'id' => $id]);
    }
}
