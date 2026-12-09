<?php
namespace App\Referral;

use PDO;
use App\Core\Crypto;
use App\Core\FileUpload;
use App\Core\Security;
use App\Core\Validation;

/**
 * Referral partners: Co-Super Admins (tier co), State Admins (state), District Admins (district).
 * Applications, approval workflow, capacity, region changes, permissions, KYC and admin IDs.
 * Every state change is a conditional UPDATE inside a transaction, audited by the caller-supplied actor.
 */
final class Partners
{
    public const TIERS = ['co' => 'Co-Super Admin', 'state' => 'State Administrator', 'district' => 'District Administrator'];
    public const CO_PERMISSIONS = [
        'invite_state' => 'Create State Admin invitation links',
        'view_network' => 'See State/District Admins in their network',
        'view_stats' => 'See onboarding and sales statistics for their network',
        'earnings' => 'See own commissions and wallet',
        'payouts' => 'Register bank details and request payouts',
        'view_applications' => 'Read-only view of pending applications from their links',
    ];
    public const CO_DEFAULT_PERMISSIONS = ['invite_state', 'view_network', 'view_stats', 'earnings', 'payouts'];
    public const ID_DOC_TYPES = ['pan_card' => 'PAN card', 'voter_id' => 'Voter ID', 'passport' => 'Passport',
        'driving_licence' => 'Driving licence', 'aadhaar_masked' => 'Aadhaar (masked — first 8 digits hidden)'];
    public const KYC_DIR = __DIR__ . '/../../storage/partner_kyc';

    public function __construct(private PDO $db, private Settings $settings) {}

    // ---------------------------------------------------------------- reads
    public function find(int $id): ?array
    {
        $st = $this->db->prepare('SELECT p.*, s.name AS state_name, s.code AS state_code, d.name AS district_name,
                                         pp.full_name AS parent_name, pp.admin_code AS parent_code, pp.tier AS parent_tier
                                    FROM partners p
                                    LEFT JOIN geo_states s ON s.id = p.state_id
                                    LEFT JOIN geo_districts d ON d.id = p.district_id
                                    LEFT JOIN partners pp ON pp.id = p.parent_id
                                   WHERE p.id = ?');
        $st->execute([$id]);
        return $st->fetch(PDO::FETCH_ASSOC) ?: null;
    }

    public function findByCode(string $code): ?array
    {
        $st = $this->db->prepare('SELECT id FROM partners WHERE admin_code = ?');
        $st->execute([strtoupper(trim($code))]);
        $id = $st->fetchColumn();
        return $id ? $this->find((int)$id) : null;
    }

    public function permissions(array $p): array
    {
        if ($p['tier'] !== 'co') return [];
        $perms = json_decode((string)$p['permissions'], true);
        return is_array($perms) ? array_values(array_intersect($perms, array_keys(self::CO_PERMISSIONS))) : [];
    }

    /** Can this partner use a capability? State/District admins have a fixed set; co admins per-permission. */
    public function can(array $p, string $perm): bool
    {
        if ($p['status'] !== 'approved') return false;
        if ($p['tier'] === 'co') return in_array($perm, $this->permissions($p), true);
        return in_array($perm, ['earnings', 'payouts', 'view_network', 'view_stats'], true);
    }

    /** Owner list with filters; paginated. */
    public function search(array $f, int $page = 1, int $per = 25): array
    {
        $w = []; $a = [];
        if (!empty($f['tier']) && isset(self::TIERS[$f['tier']])) { $w[] = 'p.tier = ?'; $a[] = $f['tier']; }
        if (!empty($f['status'])) { $w[] = 'p.status = ?'; $a[] = $f['status']; }
        if (!empty($f['kyc'])) { $w[] = 'p.kyc_status = ?'; $a[] = $f['kyc']; }
        if (!empty($f['state_id'])) { $w[] = 'p.state_id = ?'; $a[] = (int)$f['state_id']; }
        if (!empty($f['parent_id'])) { $w[] = 'p.parent_id = ?'; $a[] = (int)$f['parent_id']; }
        if (!empty($f['q'])) {
            $w[] = '(p.full_name LIKE ? OR p.email LIKE ? OR p.admin_code LIKE ? OR p.application_ref LIKE ? OR p.phone LIKE ?)';
            $like = '%' . str_replace(['%', '_'], ['\\%', '\\_'], trim($f['q'])) . '%';
            array_push($a, $like, $like, $like, $like, $like);
        }
        $where = $w ? 'WHERE ' . implode(' AND ', $w) : '';
        $cnt = $this->db->prepare("SELECT COUNT(*) FROM partners p $where");
        $cnt->execute($a);
        $total = (int)$cnt->fetchColumn();
        $per = max(1, min(100, $per)); $page = max(1, $page);
        $st = $this->db->prepare("SELECT p.id, p.tier, p.status, p.kyc_status, p.admin_code, p.application_ref, p.full_name, p.email, p.phone, p.state_id, p.district_id,
                                         p.created_at, p.approved_at, s.name AS state_name, d.name AS district_name, pp.full_name AS parent_name
                                    FROM partners p
                                    LEFT JOIN geo_states s ON s.id = p.state_id
                                    LEFT JOIN geo_districts d ON d.id = p.district_id
                                    LEFT JOIN partners pp ON pp.id = p.parent_id
                                    $where ORDER BY p.id DESC LIMIT $per OFFSET " . (($page - 1) * $per));
        $st->execute($a);
        return ['rows' => $st->fetchAll(PDO::FETCH_ASSOC), 'total' => $total, 'page' => $page, 'per' => $per];
    }

    /** Direct children (for network views) with their own child counts — one query. */
    public function children(int $parentId): array
    {
        $st = $this->db->prepare("SELECT p.id, p.tier, p.status, p.admin_code, p.full_name, p.created_at, p.approved_at,
                                         s.name AS state_name, d.name AS district_name,
                                         (SELECT COUNT(*) FROM partners c WHERE c.parent_id = p.id AND c.status IN ('approved','suspended')) AS child_count
                                    FROM partners p
                                    LEFT JOIN geo_states s ON s.id = p.state_id
                                    LEFT JOIN geo_districts d ON d.id = p.district_id
                                   WHERE p.parent_id = ? ORDER BY p.status = 'approved' DESC, p.id DESC LIMIT 500");
        $st->execute([$parentId]);
        return $st->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * Every approved partner of a tier with its state — the parent choices in the owner's forms. Not paginated on
     * purpose: a capped list (the first version used search()'s 100-row page, which also lacked state_id) silently
     * hides valid parents.
     */
    public function approvedByTier(string $tier): array
    {
        $st = $this->db->prepare("SELECT p.id, p.full_name, p.admin_code, p.state_id, s.name AS state_name
                                    FROM partners p LEFT JOIN geo_states s ON s.id = p.state_id
                                   WHERE p.tier = ? AND p.status = 'approved' ORDER BY s.name, p.full_name, p.id");
        $st->execute([$tier]);
        return $st->fetchAll(PDO::FETCH_ASSOC);
    }

    public function counts(): array
    {
        $out = [];
        foreach ($this->db->query('SELECT tier, status, COUNT(*) c FROM partners GROUP BY tier, status')->fetchAll(PDO::FETCH_ASSOC) as $r) {
            $out[$r['tier']][$r['status']] = (int)$r['c'];
        }
        return $out;
    }

    // ---------------------------------------------------------------- capacity
    public function capacityLimit(string $tier, ?int $stateId, ?int $districtId): int
    {
        if ($tier === 'co') return $this->settings->int('referral.limit.co_max');
        $st = $this->db->prepare('SELECT max_count FROM partner_capacity WHERE tier = ? AND ' . ($tier === 'state' ? 'state_id = ? AND district_id IS NULL' : 'district_id = ?') . ' ORDER BY id DESC LIMIT 1');
        $st->execute([$tier, $tier === 'state' ? $stateId : $districtId]);
        $o = $st->fetchColumn();
        if ($o !== false) return (int)$o;
        return $this->settings->int($tier === 'state' ? 'referral.limit.state_per_state' : 'referral.limit.district_per_district');
    }

    private function countedStatuses(): array
    {
        return $this->settings->bool('referral.limit.count_pending') ? ['approved', 'suspended', 'pending'] : ['approved', 'suspended'];
    }

    /** Seats in use for a scope (optionally excluding one partner). */
    public function capacityUsed(string $tier, ?int $stateId, ?int $districtId, ?int $excludeId = null): int
    {
        $in = implode(',', array_map(fn($s) => $this->db->quote($s), $this->countedStatuses()));
        $sql = "SELECT COUNT(*) FROM partners WHERE tier = ? AND status IN ($in) AND id <> ?";
        $a = [$tier, $excludeId ?? 0];
        if ($tier === 'state') { $sql .= ' AND state_id = ?'; $a[] = $stateId; }
        if ($tier === 'district') { $sql .= ' AND district_id = ?'; $a[] = $districtId; }
        $st = $this->db->prepare($sql);
        $st->execute($a);
        return (int)$st->fetchColumn();
    }

    /**
     * Lock the scope (MUST be inside a transaction) and throw if no seat is free. The lock is a row lock on the
     * state/district row (or the co_max settings row), held until commit — so two concurrent registrations for
     * the last seat are serialised and only one can succeed.
     */
    public function assertCapacity(string $tier, ?int $stateId, ?int $districtId, ?int $excludeId = null, ?string $overrideReason = null): void
    {
        if ($tier === 'state') $this->db->prepare('SELECT id FROM geo_states WHERE id = ? FOR UPDATE')->execute([$stateId]);
        elseif ($tier === 'district') $this->db->prepare('SELECT id FROM geo_districts WHERE id = ? FOR UPDATE')->execute([$districtId]);
        else $this->db->query("SELECT id FROM settings WHERE pharmacy_id IS NULL AND skey = 'referral.limit.co_max' FOR UPDATE")->fetchAll();
        $limit = $this->capacityLimit($tier, $stateId, $districtId);
        $used = $this->capacityUsed($tier, $stateId, $districtId, $excludeId);
        if ($used >= $limit && ($overrideReason === null || trim($overrideReason) === '')) {
            $where = $tier === 'co' ? 'nationally' : ($tier === 'state' ? 'for this state' : 'for this district');
            throw new ReferralException('No ' . self::TIERS[$tier] . ' seats are available ' . $where . " ($used of $limit in use).");
        }
    }

    public function setCapacityOverride(string $tier, int $scopeId, ?int $max, int $userId): void
    {
        if (!in_array($tier, ['state', 'district'], true)) throw new ReferralException('Invalid tier.');
        $col = $tier === 'state' ? 'state_id' : 'district_id';
        $this->db->prepare("DELETE FROM partner_capacity WHERE tier = ? AND $col = ?")->execute([$tier, $scopeId]);
        if ($max !== null) {
            if ($max < 0 || $max > 100) throw new ReferralException('Limit must be between 0 and 100.');
            $this->db->prepare("INSERT INTO partner_capacity (tier, $col, max_count, updated_by) VALUES (?, ?, ?, ?)")->execute([$tier, $scopeId, $max, $userId]);
        }
    }

    public function capacityOverrides(): array
    {
        return $this->db->query('SELECT c.*, s.name AS state_name, d.name AS district_name, ds.name AS district_state
                                   FROM partner_capacity c LEFT JOIN geo_states s ON s.id = c.state_id
                                   LEFT JOIN geo_districts d ON d.id = c.district_id LEFT JOIN geo_states ds ON ds.id = d.state_id
                                  ORDER BY c.tier, s.name, d.name')->fetchAll(PDO::FETCH_ASSOC);
    }

    // ---------------------------------------------------------------- applications
    /**
     * Validate an application/creation form. Returns normalised fields. $files: ['photo' => $_FILES[..], 'id_doc' => ..]
     * Files are optional only when $requireFiles is false (owner-created accounts upload KYC later).
     */
    public function validateApplicant(array $in, bool $requirePassword = true): array
    {
        $name = trim(preg_replace('/\s+/u', ' ', (string)($in['full_name'] ?? '')));
        if (mb_strlen($name) < 3 || mb_strlen($name) > 150 || !preg_match("/^[\p{L} .'-]+$/u", $name)) throw new ReferralException('Enter your full legal name (letters only).');
        $email = strtolower(trim((string)($in['email'] ?? '')));
        if (!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 150) throw new ReferralException('Enter a valid email address.');
        $phone = preg_replace('/\D+/', '', (string)($in['phone'] ?? ''));
        if (strlen($phone) === 12 && str_starts_with($phone, '91')) $phone = substr($phone, 2);
        if (!preg_match('/^[6-9]\d{9}$/', $phone)) throw new ReferralException('Enter a valid 10-digit Indian mobile number.');
        $dob = trim((string)($in['dob'] ?? ''));
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $dob) || !strtotime($dob)) throw new ReferralException('Enter your date of birth.');
        $age = (int)date_diff(date_create($dob), date_create('today'))->y;
        if ($age < 18 || $age > 100) throw new ReferralException('Applicants must be at least 18 years old.');
        $address = trim((string)($in['address'] ?? ''));
        if (mb_strlen($address) < 10 || mb_strlen($address) > 500) throw new ReferralException('Enter your full current address.');
        $qual = trim((string)($in['qualification'] ?? ''));
        if (mb_strlen($qual) < 2 || mb_strlen($qual) > 150) throw new ReferralException('Enter your highest educational qualification.');
        $exp = trim((string)($in['experience'] ?? ''));
        if (mb_strlen($exp) > 1000) throw new ReferralException('Experience must be under 1000 characters.');
        $pan = strtoupper(preg_replace('/\s+/', '', (string)($in['pan'] ?? '')));
        if (!preg_match('/^[A-Z]{5}[0-9]{4}[A-Z]$/', $pan)) throw new ReferralException('Enter a valid PAN (e.g. ABCDE1234F).');
        $docType = (string)($in['id_doc_type'] ?? '');
        if (!isset(self::ID_DOC_TYPES[$docType])) throw new ReferralException('Choose the type of identity document you are uploading.');
        if (empty($in['declaration'])) throw new ReferralException('Please accept the declaration and consent.');
        $out = compact('name', 'email', 'phone', 'dob', 'address', 'qual', 'exp', 'pan', 'docType');
        if ($requirePassword) {
            $pw = (string)($in['password'] ?? '');
            if (strlen($pw) < 10 || !preg_match('/[A-Za-z]/', $pw) || !preg_match('/\d/', $pw)) throw new ReferralException('Choose a password of at least 10 characters with letters and numbers.');
            if (($in['password_confirm'] ?? null) !== $pw) throw new ReferralException('The two passwords do not match.');
            $out['password'] = $pw;
        }
        $dup = $this->db->prepare('SELECT COUNT(*) FROM partners WHERE email = ?');
        $dup->execute([$email]);
        if ((int)$dup->fetchColumn() > 0) throw new ReferralException('An application with this email already exists.');
        return $out;
    }

    /** Store the two KYC files (photo JPEG/PNG up to 2 MB, ID document JPEG/PNG/PDF up to 5 MB). */
    public function storeKycFiles(array $files, bool $required): array
    {
        $out = [];
        foreach (['photo' => [2, ['image/jpeg', 'image/png'], 'a passport-size photo (JPG or PNG)'], 'id_doc' => [5, ['image/jpeg', 'image/png', 'application/pdf'], 'your identity document (JPG, PNG or PDF)']] as $k => [$mb, $types, $label]) {
            $f = $files[$k] ?? null;
            if (!$f || ($f['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
                if ($required) throw new ReferralException('Please upload ' . $label . '.');
                continue;
            }
            if (($f['size'] ?? 0) > $mb * 1024 * 1024) throw new ReferralException(ucfirst($label) . " must be under $mb MB.");
            try {
                $stored = FileUpload::store($f, self::KYC_DIR);
            } catch (\RuntimeException $e) {
                throw new ReferralException($e->getMessage());
            }
            if (!in_array($stored['mime_type'], $types, true)) {
                @unlink(self::KYC_DIR . '/' . $stored['stored_name']);
                throw new ReferralException('Please upload ' . $label . '.');
            }
            $out[$k] = $stored;
        }
        return $out;
    }

    public function deleteKycFiles(array $stored): void
    {
        foreach ($stored as $s) if (!empty($s['stored_name'])) @unlink(self::KYC_DIR . '/' . basename($s['stored_name']));
    }

    /**
     * Create a partner record (status pending, or approved for owner-created accounts via approve()).
     * Runs the capacity check under lock in the same transaction as the insert. Returns the new id.
     */
    public function insert(string $tier, ?int $parentId, ?int $stateId, ?int $districtId, array $v, array $files, ?int $linkId, ?string $passwordHash, ?string $overrideReason = null, ?string $emailVerifiedAt = null): int
    {
        $own = !$this->db->inTransaction();
        if ($own) $this->db->beginTransaction();
        try {
            if ($linkId) {
                // lock the link row and re-check it (max uses / revoked / expired) atomically
                $l = $this->db->prepare('SELECT * FROM partner_links WHERE id = ? FOR UPDATE');
                $l->execute([$linkId]);
                $link = $l->fetch(PDO::FETCH_ASSOC);
                if (!$link || $link['revoked_at'] || ($link['expires_at'] && strtotime($link['expires_at']) < time())
                    || ($link['max_uses'] !== null && (int)$link['uses'] >= (int)$link['max_uses'])) {
                    throw new ReferralException('This invitation link is no longer valid.');
                }
            }
            $this->assertCapacity($tier, $stateId, $districtId, null, $overrideReason);
            $ref = $this->newApplicationRef();
            $perms = $tier === 'co' ? json_encode(self::CO_DEFAULT_PERMISSIONS) : null;
            $this->db->prepare('INSERT INTO partners (tier, status, kyc_status, application_ref, parent_id, invite_link_id, state_id, district_id, full_name, email, phone,
                                   password_hash, dob, address, qualification, experience, pan_enc, pan_last4, photo_file, photo_mime, id_doc_type, id_doc_file, id_doc_mime,
                                   declaration_at, consent_ip, permissions, capacity_override, created_at, email_verified_at)
                                VALUES (?, \'pending\', \'submitted\', ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)')
                ->execute([$tier, $ref, $parentId, $linkId, $stateId, $districtId, $v['name'], $v['email'], $v['phone'],
                    $passwordHash ?? Security::hashPassword(bin2hex(random_bytes(16)), ['password_algo' => PASSWORD_BCRYPT, 'password_cost' => 12]),
                    $v['dob'], $v['address'], $v['qual'], $v['exp'] !== '' ? $v['exp'] : null,
                    Crypto::encrypt($v['pan']), substr($v['pan'], -4),
                    $files['photo']['stored_name'] ?? null, $files['photo']['mime_type'] ?? null, $v['docType'],
                    $files['id_doc']['stored_name'] ?? null, $files['id_doc']['mime_type'] ?? null,
                    date('Y-m-d H:i:s'), $_SERVER['REMOTE_ADDR'] ?? null, $perms, $overrideReason, date('Y-m-d H:i:s'),
                    $emailVerifiedAt]); // set only when the applicant proved the address with a one-time code (EmailOtp)
            $id = (int)$this->db->lastInsertId();
            if ($linkId) $this->db->prepare('UPDATE partner_links SET uses = uses + 1 WHERE id = ?')->execute([$linkId]);
            if ($own) $this->db->commit();
            return $id;
        } catch (\Throwable $e) {
            if ($own && $this->db->inTransaction()) $this->db->rollBack();
            if ($e instanceof \PDOException && $e->getCode() === '23000') throw new ReferralException('An application with this email already exists.');
            throw $e;
        }
    }

    private function newApplicationRef(): string
    {
        $alphabet = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';
        for ($try = 0; $try < 5; $try++) {
            $s = 'APP-';
            for ($i = 0; $i < 8; $i++) $s .= $alphabet[random_int(0, strlen($alphabet) - 1)];
            $c = $this->db->prepare('SELECT COUNT(*) FROM partners WHERE application_ref = ?');
            $c->execute([$s]);
            if (!(int)$c->fetchColumn()) return $s;
        }
        throw new ReferralException('Could not allocate an application reference — please try again.');
    }

    /** Validate the parent/region combination for a tier (used by applications and owner creation). */
    public function validatePlacement(string $tier, ?array $parent, ?int $stateId, ?int $districtId, Geo $geo): array
    {
        if ($tier === 'co') {
            if ($parent) throw new ReferralException('A Co-Super Admin has no parent.');
            return [null, null];
        }
        if ($tier === 'state') {
            if (!$parent || $parent['tier'] !== 'co' || $parent['status'] !== 'approved') throw new ReferralException('A State Administrator must be invited by an approved Co-Super Admin.');
            [$s] = $geo->validate((int)$stateId, null, false);
            return [(int)$s['id'], null];
        }
        if (!$parent || $parent['tier'] !== 'state' || $parent['status'] !== 'approved') throw new ReferralException('A District Administrator must be invited by an approved State Administrator.');
        if ((int)$stateId !== (int)$parent['state_id']) throw new ReferralException('The district must be in the inviting State Administrator\'s state.');
        [$s, $d] = $geo->validate((int)$stateId, (int)$districtId, true);
        return [(int)$s['id'], (int)$d['id']];
    }

    // ---------------------------------------------------------------- owner workflow
    /** Approve a pending application: re-check parent + capacity under lock, issue the admin ID, create the customer link. */
    public function approve(int $id, int $userId, ?string $overrideReason = null): array
    {
        $this->db->beginTransaction();
        try {
            $p = $this->lockRow($id);
            if ($p['status'] !== 'pending') throw new ReferralException('Only pending applications can be approved.');
            if ($p['parent_id']) {
                $par = $this->lockRow((int)$p['parent_id']);
                if ($par['status'] !== 'approved') throw new ReferralException('The inviting administrator is not active, so this application cannot be approved.');
            }
            $this->assertCapacity($p['tier'], $p['state_id'] ? (int)$p['state_id'] : null, $p['district_id'] ? (int)$p['district_id'] : null, $id, $overrideReason);
            $stateCode = 'IN';
            if ($p['state_id']) {
                $sc = $this->db->prepare('SELECT code FROM geo_states WHERE id = ?');
                $sc->execute([(int)$p['state_id']]);
                $stateCode = (string)$sc->fetchColumn();
            }
            $code = $this->settings->get('referral.id_prefix.' . $p['tier']) . '-' . $stateCode . '-' . str_pad((string)$id, 6, '0', STR_PAD_LEFT);
            $months = max(1, $this->settings->int('referral.card_valid_months'));
            $now = date('Y-m-d H:i:s');
            $this->db->prepare("UPDATE partners SET status = 'approved', admin_code = ?, approved_at = ?, approved_by = ?, status_changed_at = ?, status_changed_by = ?,
                                       capacity_override = COALESCE(?, capacity_override), card_issued_at = ?, card_valid_until = ?
                                 WHERE id = ? AND status = 'pending'")
                ->execute([$code, $now, $userId, $now, $userId, ($overrideReason !== null && trim($overrideReason) !== '') ? mb_substr(trim($overrideReason), 0, 255) : null,
                    $now, date('Y-m-d', strtotime("+$months months")), $id]);
            if ($p['tier'] === 'district') (new Links($this->db))->create($id, 'customer', null, 'Customer referral link', null, null, null);
            $this->db->commit();
            return ['admin_code' => $code];
        } catch (\Throwable $e) {
            if ($this->db->inTransaction()) $this->db->rollBack();
            throw $e;
        }
    }

    /** reject (pending), suspend (approved), reactivate (suspended), deactivate (approved/suspended). */
    public function changeStatus(int $id, string $action, string $note, int $userId): void
    {
        $map = ['reject' => [['pending'], 'rejected'], 'suspend' => [['approved'], 'suspended'],
                'reactivate' => [['suspended'], 'approved'], 'deactivate' => [['approved', 'suspended', 'pending'], 'deactivated']];
        if (!isset($map[$action])) throw new ReferralException('Unknown action.');
        if (trim($note) === '' && $action !== 'reactivate') throw new ReferralException('Add a reason — it is recorded in the audit log.');
        [$from, $to] = $map[$action];
        $this->db->beginTransaction();
        try {
            $p = $this->lockRow($id);
            if (!in_array($p['status'], $from, true)) throw new ReferralException('This action is not available for a ' . $p['status'] . ' account.');
            if ($action === 'reactivate' && $p['parent_id']) {
                $par = $this->find((int)$p['parent_id']);
                if (!$par || $par['status'] !== 'approved') throw new ReferralException('Reactivate the parent administrator first.');
            }
            $in = implode(',', array_map(fn($s) => $this->db->quote($s), $from));
            $this->db->prepare("UPDATE partners SET status = ?, status_note = ?, status_changed_at = ?, status_changed_by = ?,
                                       session_version = session_version + 1 WHERE id = ? AND status IN ($in)")
                ->execute([$to, mb_substr(trim($note), 0, 500) ?: null, date('Y-m-d H:i:s'), $userId, $id]);
            if (in_array($to, ['deactivated', 'rejected'], true)) {
                $this->db->prepare('UPDATE partner_links SET revoked_at = ?, revoked_by = ? WHERE partner_id = ? AND revoked_at IS NULL')
                    ->execute([date('Y-m-d H:i:s'), 'system: account ' . $to, $id]);
            }
            $this->db->commit();
        } catch (\Throwable $e) {
            if ($this->db->inTransaction()) $this->db->rollBack();
            throw $e;
        }
    }

    public function reviewKyc(int $id, string $status, string $note, int $userId): void
    {
        if (!in_array($status, ['under_review', 'approved', 'rejected', 'reverify'], true)) throw new ReferralException('Invalid KYC status.');
        if ($status !== 'under_review' && $status !== 'approved' && trim($note) === '') throw new ReferralException('Tell the applicant what is wrong or missing.');
        $p = $this->find($id);
        if (!$p) throw new ReferralException('Not found.');
        if ($status === 'approved' && (!$p['photo_file'] || !$p['id_doc_file'] || !$p['pan_enc'])) throw new ReferralException('KYC cannot be approved until the photo, identity document and PAN are on file.');
        $this->db->prepare('UPDATE partners SET kyc_status = ?, kyc_note = ?, kyc_reviewed_at = ?, kyc_reviewed_by = ? WHERE id = ?')
            ->execute([$status, mb_substr(trim($note), 0, 500) ?: null, date('Y-m-d H:i:s'), $userId, $id]);
    }

    public function setPermissions(int $id, array $perms): array
    {
        $p = $this->find($id);
        if (!$p || $p['tier'] !== 'co') throw new ReferralException('Permissions apply to Co-Super Admins only.');
        $clean = array_values(array_intersect(array_keys(self::CO_PERMISSIONS), $perms));
        $this->db->prepare('UPDATE partners SET permissions = ? WHERE id = ?')->execute([json_encode($clean), $id]);
        return [$this->permissions($p), $clean];
    }

    /** Move a partner to another state/district (and, for a district admin, optionally another parent). */
    public function reassign(int $id, ?int $stateId, ?int $districtId, ?int $newParentId, string $reason, int $userId, Geo $geo, ?string $overrideReason = null): array
    {
        if (trim($reason) === '') throw new ReferralException('A reason is required for a region change.');
        $this->db->beginTransaction();
        try {
            $p = $this->lockRow($id);
            if ($p['tier'] === 'co') throw new ReferralException('Co-Super Admins have national scope.');
            if (!in_array($p['status'], ['pending', 'approved', 'suspended'], true)) throw new ReferralException('This account cannot be reassigned.');
            $parent = $this->find($newParentId ?: (int)$p['parent_id']);
            if ($p['tier'] === 'state') {
                $kids = $this->db->prepare("SELECT COUNT(*) FROM partners WHERE parent_id = ? AND status IN ('pending','approved','suspended')");
                $kids->execute([$id]);
                if ((int)$kids->fetchColumn() > 0 && (int)$stateId !== (int)$p['state_id']) throw new ReferralException('Move or deactivate this State Administrator\'s District Administrators before changing their state.');
            }
            [$sid, $did] = $this->validatePlacement($p['tier'], $parent, $stateId, $districtId, $geo);
            if ($sid === (int)$p['state_id'] && $did === ($p['district_id'] ? (int)$p['district_id'] : null) && (int)$parent['id'] === (int)$p['parent_id']) throw new ReferralException('Nothing to change.');
            $this->assertCapacity($p['tier'], $sid, $did, $id, $overrideReason);
            $from = $geo->label($p['state_id'] ? (int)$p['state_id'] : null, $p['district_id'] ? (int)$p['district_id'] : null);
            $to = $geo->label($sid, $did);
            $this->db->prepare('UPDATE partners SET state_id = ?, district_id = ?, parent_id = ? WHERE id = ?')->execute([$sid, $did, (int)$parent['id'], $id]);
            $this->db->prepare('INSERT INTO partner_region_history (partner_id, from_label, to_label, from_state_id, from_district_id, to_state_id, to_district_id, reason, changed_by_user_id, created_at)
                                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)')
                ->execute([$id, $from, $to, $p['state_id'], $p['district_id'], $sid, $did, mb_substr(trim($reason), 0, 500), $userId, date('Y-m-d H:i:s')]);
            // invitation links of a state admin are bound to the old state: revoke them
            if ($p['tier'] === 'state' && $sid !== (int)$p['state_id']) {
                $this->db->prepare("UPDATE partner_links SET revoked_at = ?, revoked_by = 'system: region change' WHERE partner_id = ? AND kind = 'invite_district' AND revoked_at IS NULL")
                    ->execute([date('Y-m-d H:i:s'), $id]);
            }
            $this->db->commit();
            return [$from, $to];
        } catch (\Throwable $e) {
            if ($this->db->inTransaction()) $this->db->rollBack();
            throw $e;
        }
    }

    /** Owner correction of contact details. Same validation as an application. Returns [field => [old, new]] for the audit log. */
    public function updateDetails(int $id, array $in): array
    {
        $p = $this->find($id);
        if (!$p) throw new ReferralException('Administrator not found.');
        $name = trim(preg_replace('/\s+/u', ' ', (string)($in['full_name'] ?? '')));
        if (mb_strlen($name) < 3 || mb_strlen($name) > 150 || !preg_match("/^[\p{L} .'-]+$/u", $name)) throw new ReferralException('Enter the full legal name (letters only).');
        $email = strtolower(trim((string)($in['email'] ?? '')));
        if (!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 150) throw new ReferralException('Enter a valid email address.');
        $phone = preg_replace('/\D+/', '', (string)($in['phone'] ?? ''));
        if (strlen($phone) === 12 && str_starts_with($phone, '91')) $phone = substr($phone, 2);
        if (!preg_match('/^[6-9]\d{9}$/', $phone)) throw new ReferralException('Enter a valid 10-digit Indian mobile number.');
        $address = trim((string)($in['address'] ?? ''));
        if (mb_strlen($address) < 10 || mb_strlen($address) > 500) throw new ReferralException('Enter the full current address.');
        $qual = trim((string)($in['qualification'] ?? ''));
        if (mb_strlen($qual) < 2 || mb_strlen($qual) > 150) throw new ReferralException('Enter the highest educational qualification.');
        $new = ['full_name' => $name, 'email' => $email, 'phone' => $phone, 'address' => $address, 'qualification' => $qual];
        $changed = [];
        foreach ($new as $k => $v) if ((string)$p[$k] !== $v) $changed[$k] = [(string)$p[$k], $v];
        // Permanent email lock: a verified address can never be changed, by the platform owner or anyone else. An
        // unverified one (application not yet confirmed by the person) may still be corrected.
        if (isset($changed['email']) && !empty($p['email_verified_at'])) {
            throw new ReferralException('This administrator\'s email address is verified and permanent. It cannot be changed.');
        }
        if (!$changed) return [];
        try {
            // a new email is a new sign-in name: sign the administrator out everywhere. The WHERE keeps the guard
            // atomic: if the address became verified in the meantime, nothing is written.
            $st = $this->db->prepare('UPDATE partners SET full_name = ?, email = ?, phone = ?, address = ?, qualification = ?' . (isset($changed['email']) ? ', session_version = session_version + 1' : '') . ' WHERE id = ?'
                . (isset($changed['email']) ? ' AND email_verified_at IS NULL' : ''));
            $st->execute([$name, $email, $phone, $address, $qual, $id]);
            if (isset($changed['email']) && $st->rowCount() !== 1) {
                throw new ReferralException('This administrator\'s email address is verified and permanent. It cannot be changed.');
            }
        } catch (\PDOException $e) {
            if ($e->getCode() === '23000') throw new ReferralException('Another administrator already uses that email address.');
            throw $e;
        }
        return $changed;
    }

    public function regionHistory(int $id): array
    {
        $st = $this->db->prepare('SELECT * FROM partner_region_history WHERE partner_id = ? ORDER BY id DESC');
        $st->execute([$id]);
        return $st->fetchAll(PDO::FETCH_ASSOC);
    }

    /** Owner-initiated password reset: returns a one-time temporary password (shown once, never stored in clear). */
    public function resetPassword(int $id, array $sec): string
    {
        $alphabet = 'ABCDEFGHJKMNPQRSTUVWXYZabcdefghjkmnpqrstuvwxyz23456789';
        $pw = '';
        for ($i = 0; $i < 12; $i++) $pw .= $alphabet[random_int(0, strlen($alphabet) - 1)];
        $pw .= random_int(10, 99);
        $this->db->prepare('UPDATE partners SET password_hash = ?, session_version = session_version + 1 WHERE id = ?')->execute([Security::hashPassword($pw, $sec), $id]);
        return $pw;
    }

    /** Partner replaces KYC files (allowed until KYC is approved). */
    public function replaceKyc(int $id, array $files, ?string $docType, ?string $pan): void
    {
        $p = $this->find($id);
        if (!$p) throw new ReferralException('Not found.');
        if ($p['kyc_status'] === 'approved') throw new ReferralException('Your KYC is already approved. Contact the platform team to change it.');
        $sets = []; $a = []; $old = [];
        if (!empty($files['photo'])) { $sets[] = 'photo_file = ?, photo_mime = ?'; array_push($a, $files['photo']['stored_name'], $files['photo']['mime_type']); $old[] = ['stored_name' => $p['photo_file']]; }
        if (!empty($files['id_doc'])) {
            if (!isset(self::ID_DOC_TYPES[(string)$docType])) throw new ReferralException('Choose the document type.');
            $sets[] = 'id_doc_file = ?, id_doc_mime = ?, id_doc_type = ?'; array_push($a, $files['id_doc']['stored_name'], $files['id_doc']['mime_type'], $docType); $old[] = ['stored_name' => $p['id_doc_file']];
        }
        if ($pan !== null && $pan !== '') {
            $pan = strtoupper(preg_replace('/\s+/', '', $pan));
            if (!preg_match('/^[A-Z]{5}[0-9]{4}[A-Z]$/', $pan)) throw new ReferralException('Enter a valid PAN (e.g. ABCDE1234F).');
            $sets[] = 'pan_enc = ?, pan_last4 = ?'; array_push($a, Crypto::encrypt($pan), substr($pan, -4));
        }
        if (!$sets) throw new ReferralException('Nothing to update.');
        $a[] = $id;
        $this->db->prepare('UPDATE partners SET ' . implode(', ', $sets) . ", kyc_status = 'submitted' WHERE id = ?")->execute($a);
        $this->deleteKycFiles(array_filter($old, fn($o) => !empty($o['stored_name'])));
    }

    private function lockRow(int $id): array
    {
        $st = $this->db->prepare('SELECT * FROM partners WHERE id = ? FOR UPDATE');
        $st->execute([$id]);
        $p = $st->fetch(PDO::FETCH_ASSOC);
        if (!$p) throw new ReferralException('Administrator not found.');
        return $p;
    }
}
