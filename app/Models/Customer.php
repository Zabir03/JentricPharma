<?php
namespace App\Models;

use PDO;
use RuntimeException;
use App\Core\Validation;

/**
 * Customer data access. Tenant-scoped throughout.
 * Purchase history is derived from the sales table, so it stays in sync
 * automatically — no separate ledger to maintain.
 */
class Customer
{
    public function __construct(private PDO $db) {}

    public function all(int $pharmacyId, string $search = ''): array
    {
        $sql = 'SELECT c.*,
                  (SELECT COUNT(*) FROM sales s
                     WHERE s.customer_id = c.id AND s.status = "completed") AS visits,
                  (SELECT COALESCE(SUM(s.grand_total - s.returned_total),0) FROM sales s
                     WHERE s.customer_id = c.id AND s.status = "completed") AS total_spent
                FROM customers c
                WHERE c.pharmacy_id = :pid AND c.status = "active"';
        $params = ['pid' => $pharmacyId];
        if ($search !== '') {
            $sql .= ' AND (c.name LIKE :q OR c.phone LIKE :q)';
            $params['q'] = '%' . $search . '%';
        }
        $sql .= ' ORDER BY c.name';
        $stmt = $this->db->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll();
    }

    /** Paginated version of all() for the main Customers list page (see Medicine::paginated() for why). */
    public function paginated(int $pharmacyId, string $search = '', int $page = 1, int $perPage = 50): array
    {
        $where = 'c.pharmacy_id = :pid AND c.status = "active"';
        $params = ['pid' => $pharmacyId];
        if ($search !== '') {
            $where .= ' AND (c.name LIKE :q OR c.phone LIKE :q)';
            $params['q'] = '%' . $search . '%';
        }
        $cnt = $this->db->prepare("SELECT COUNT(*) FROM customers c WHERE $where");
        $cnt->execute($params);
        $total = (int)$cnt->fetchColumn();

        $perPage = max(1, min(200, $perPage));
        $pages = max(1, (int)ceil($total / $perPage));
        $page = max(1, min($pages, $page));
        $offset = ($page - 1) * $perPage;

        $stmt = $this->db->prepare(
            "SELECT c.*,
                (SELECT COUNT(*) FROM sales s WHERE s.customer_id = c.id AND s.status = \"completed\") AS visits,
                (SELECT COALESCE(SUM(s.grand_total - s.returned_total),0) FROM sales s WHERE s.customer_id = c.id AND s.status = \"completed\") AS total_spent
             FROM customers c WHERE $where ORDER BY c.name LIMIT $perPage OFFSET $offset"
        );
        $stmt->execute($params);

        return ['rows' => $stmt->fetchAll(), 'total' => $total, 'pages' => $pages, 'page' => $page];
    }

    public function find(int $pharmacyId, int $id): ?array
    {
        $stmt = $this->db->prepare(
            'SELECT * FROM customers WHERE id = :id AND pharmacy_id = :pid LIMIT 1'
        );
        $stmt->execute(['id' => $id, 'pid' => $pharmacyId]);
        return $stmt->fetch() ?: null;
    }

    /**
     * Normalize a phone number to a stable form (digits only, common Indian
     * "+91"/"91"/leading-0" prefixes stripped down to the bare 10-digit
     * mobile number where recognisable) so the SAME real customer typed
     * inconsistently across visits ("9876543210" vs "+91 98765 43210" vs
     * "098765-43210") is always matched/stored as one record, not silently
     * fragmented into duplicates.
     */
    private function normalizePhone(?string $phone): ?string
    {
        if ($phone === null) return null;
        $digits = preg_replace('/\D+/', '', $phone);
        if ($digits === '' || $digits === null) return null;
        if (strlen($digits) === 12 && str_starts_with($digits, '91')) $digits = substr($digits, 2);
        elseif (strlen($digits) === 11 && str_starts_with($digits, '0')) $digits = substr($digits, 1);
        return $digits;
    }

    public function findByPhone(int $pharmacyId, string $phone): ?array
    {
        $stmt = $this->db->prepare(
            'SELECT * FROM customers
              WHERE phone = :ph AND pharmacy_id = :pid AND status = "active" LIMIT 1'
        );
        $stmt->execute(['ph' => $this->normalizePhone($phone), 'pid' => $pharmacyId]);
        return $stmt->fetch() ?: null;
    }

    /**
     * Normalise the B2B fields shared by create()/update(): customer type,
     * 2-digit GST state code (defaults to the GSTIN's own prefix — it IS the
     * state code by definition), PIN, drug licence. Blank stays NULL.
     */
    private function b2bFields(array $d, ?array $current = null): array
    {
        $pick = fn(string $k) => array_key_exists($k, $d) ? $d[$k] : ($current[$k] ?? null);
        $gst = Validation::gstin($d['gst_number'] ?? ($current['gst_number'] ?? null));
        $state = trim((string)($pick('state_code') ?? ''));
        if ($state === '' && $gst) $state = substr($gst, 0, 2);
        if ($state !== '' && !preg_match('/^\d{2}$/', $state)) {
            throw new \RuntimeException('State code must be the 2-digit GST state code (e.g. 27).');
        }
        $pin = trim((string)($pick('pin_code') ?? ''));
        if ($pin !== '' && !preg_match('/^\d{6}$/', $pin)) {
            throw new \RuntimeException('PIN code must be 6 digits.');
        }
        $type = ($pick('customer_type') === 'business' || $gst) ? 'business' : 'retail';
        $lic = trim((string)($pick('drug_licence_no') ?? ''));
        return [
            'type' => $type, 'state' => $state !== '' ? $state : null, 'pin' => $pin !== '' ? $pin : null,
            'lic' => $lic !== '' ? mb_substr($lic, 0, 40) : null,
            'reg' => Validation::registrationNo($pick('registration_number')),
        ];
    }

    public function create(int $pharmacyId, array $d): int
    {
        $b = $this->b2bFields($d);
        $stmt = $this->db->prepare(
            'INSERT INTO customers (pharmacy_id, name, phone, email, address, gst_number, notes,
                                    customer_type, state_code, pin_code, drug_licence_no, registration_number)
             VALUES (:pid, :name, :phone, :email, :address, :gst, :notes, :ctype, :state, :pin, :lic, :reg)'
        );
        $stmt->execute([
            'pid' => $pharmacyId,
            'name' => $d['name'],
            'phone' => Validation::phone($d['phone'] ?? null),
            'email' => Validation::email($d['email'] ?? null),
            'address' => $d['address'] ?? null,
            'gst' => Validation::gstin($d['gst_number'] ?? null),
            'notes' => $d['notes'] ?? null,
            'ctype' => $b['type'], 'state' => $b['state'], 'pin' => $b['pin'], 'lic' => $b['lic'], 'reg' => $b['reg'],
        ]);
        return (int)$this->db->lastInsertId();
    }

    /**
     * Fast customer lookup for the billing screen: name / phone / GSTIN
     * prefix-or-contains, tiny row (no per-customer sales subqueries — those
     * make all() too slow to run on every keystroke), capped result count.
     */
    public function quickSearch(int $pharmacyId, string $q, int $limit = 8): array
    {
        $q = trim($q);
        if ($q === '') return [];
        $like = '%' . $q . '%';
        $stmt = $this->db->prepare(
            'SELECT id, name, phone, address, gst_number, customer_type, state_code, pin_code, registration_number
               FROM customers
              WHERE pharmacy_id = :pid AND status = "active"
                AND (name LIKE :q1 OR phone LIKE :q2 OR gst_number LIKE :q3)
              ORDER BY (name LIKE :qs) DESC, name
              LIMIT ' . max(1, min(20, $limit))
        );
        $stmt->execute(['pid' => $pharmacyId, 'q1' => $like, 'q2' => $like, 'q3' => $like, 'qs' => $q . '%']);
        return $stmt->fetchAll();
    }

    public function update(int $pharmacyId, int $id, array $d): bool
    {
        $current = $this->find($pharmacyId, $id);
        if (!$current) return false;
        $b = $this->b2bFields($d, $current);
        $stmt = $this->db->prepare(
            'UPDATE customers SET name=:name, phone=:phone, email=:email,
                address=:address, gst_number=:gst, notes=:notes,
                customer_type=:ctype, state_code=:state, pin_code=:pin, drug_licence_no=:lic, registration_number=:reg
             WHERE id=:id AND pharmacy_id=:pid'
        );
        return $stmt->execute([
            'name' => $d['name'],
            'phone' => Validation::phone($d['phone'] ?? null),
            'email' => Validation::email($d['email'] ?? null),
            'address' => $d['address'] ?? null,
            'gst' => Validation::gstin($d['gst_number'] ?? null),
            'notes' => $d['notes'] ?? null,
            'ctype' => $b['type'], 'state' => $b['state'], 'pin' => $b['pin'], 'lic' => $b['lic'], 'reg' => $b['reg'],
            'id' => $id, 'pid' => $pharmacyId,
        ]);
    }

    /**
     * Record a registration number typed on an invoice on the customer's profile — ONLY if the profile has none yet.
     * A number that is already stored is never overwritten from a bill (that would silently rewrite a saved party).
     */
    public function fillRegistrationIfEmpty(int $pharmacyId, int $id, ?string $reg): void
    {
        if ($reg === null || $reg === '') return;
        $this->db->prepare(
            'UPDATE customers SET registration_number = :r
              WHERE id = :id AND pharmacy_id = :pid AND (registration_number IS NULL OR registration_number = "")'
        )->execute(['r' => $reg, 'id' => $id, 'pid' => $pharmacyId]);
    }

    public function archive(int $pharmacyId, int $id): bool
    {
        $stmt = $this->db->prepare(
            'UPDATE customers SET status="archived" WHERE id=:id AND pharmacy_id=:pid'
        );
        return $stmt->execute(['id' => $id, 'pid' => $pharmacyId]);
    }

    /** A customer's invoices (purchase history / ledger). */
    public function purchaseHistory(int $pharmacyId, int $customerId, int $limit = 50): array
    {
        $stmt = $this->db->prepare(
            'SELECT id, invoice_no, grand_total, payment_method, created_at
               FROM sales
              WHERE pharmacy_id = :pid AND customer_id = :cid AND status = "completed"
              ORDER BY id DESC LIMIT ' . (int)$limit
        );
        $stmt->execute(['pid' => $pharmacyId, 'cid' => $customerId]);
        return $stmt->fetchAll();
    }
}
