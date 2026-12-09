<?php
namespace App\Models;

use PDO;

/** Supplier data access. Tenant-scoped throughout. */
class Supplier
{
    public function __construct(private PDO $db) {}

    public function all(int $pharmacyId, string $search = ''): array
    {
        $sql = 'SELECT s.*,
                  (SELECT COUNT(*) FROM purchases p
                     WHERE p.supplier_id = s.id AND p.status = "completed") AS orders,
                  (SELECT COALESCE(SUM(p.grand_total),0) FROM purchases p
                     WHERE p.supplier_id = s.id AND p.status = "completed") AS total_purchased
                FROM suppliers s
                WHERE s.pharmacy_id = :pid AND s.status = "active"';
        $params = ['pid' => $pharmacyId];
        if ($search !== '') {
            $sql .= ' AND (s.name LIKE :q OR s.phone LIKE :q)';
            $params['q'] = '%' . $search . '%';
        }
        $sql .= ' ORDER BY s.name';
        $stmt = $this->db->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll();
    }

    /** Paginated version of all() for the main Suppliers list page (see Medicine::paginated() for why). */
    public function paginated(int $pharmacyId, string $search = '', int $page = 1, int $perPage = 50): array
    {
        $where = 's.pharmacy_id = :pid AND s.status = "active"';
        $params = ['pid' => $pharmacyId];
        if ($search !== '') {
            $where .= ' AND (s.name LIKE :q OR s.phone LIKE :q)';
            $params['q'] = '%' . $search . '%';
        }
        $cnt = $this->db->prepare("SELECT COUNT(*) FROM suppliers s WHERE $where");
        $cnt->execute($params);
        $total = (int)$cnt->fetchColumn();

        $perPage = max(1, min(200, $perPage));
        $pages = max(1, (int)ceil($total / $perPage));
        $page = max(1, min($pages, $page));
        $offset = ($page - 1) * $perPage;

        $stmt = $this->db->prepare(
            "SELECT s.*,
                (SELECT COUNT(*) FROM purchases p WHERE p.supplier_id = s.id AND p.status = \"completed\") AS orders,
                (SELECT COALESCE(SUM(p.grand_total),0) FROM purchases p WHERE p.supplier_id = s.id AND p.status = \"completed\") AS total_purchased
             FROM suppliers s WHERE $where ORDER BY s.name LIMIT $perPage OFFSET $offset"
        );
        $stmt->execute($params);

        return ['rows' => $stmt->fetchAll(), 'total' => $total, 'pages' => $pages, 'page' => $page];
    }

    public function find(int $pharmacyId, int $id): ?array
    {
        $stmt = $this->db->prepare(
            'SELECT * FROM suppliers WHERE id = :id AND pharmacy_id = :pid LIMIT 1'
        );
        $stmt->execute(['id' => $id, 'pid' => $pharmacyId]);
        return $stmt->fetch() ?: null;
    }

    public function create(int $pharmacyId, array $d): int
    {
        $stmt = $this->db->prepare(
            'INSERT INTO suppliers (pharmacy_id, name, contact_person, phone, email, address, gst_number, notes)
             VALUES (:pid, :name, :contact, :phone, :email, :address, :gst, :notes)'
        );
        $stmt->execute([
            'pid' => $pharmacyId, 'name' => $d['name'],
            'contact' => $d['contact_person'] ?? null,
            'phone' => $d['phone'] ?? null, 'email' => $d['email'] ?? null,
            'address' => $d['address'] ?? null, 'gst' => $d['gst_number'] ?? null,
            'notes' => $d['notes'] ?? null,
        ]);
        return (int)$this->db->lastInsertId();
    }

    public function update(int $pharmacyId, int $id, array $d): bool
    {
        if (!$this->find($pharmacyId, $id)) return false;
        $stmt = $this->db->prepare(
            'UPDATE suppliers SET name=:name, contact_person=:contact, phone=:phone,
                email=:email, address=:address, gst_number=:gst, notes=:notes
             WHERE id=:id AND pharmacy_id=:pid'
        );
        return $stmt->execute([
            'name' => $d['name'], 'contact' => $d['contact_person'] ?? null,
            'phone' => $d['phone'] ?? null, 'email' => $d['email'] ?? null,
            'address' => $d['address'] ?? null, 'gst' => $d['gst_number'] ?? null,
            'notes' => $d['notes'] ?? null, 'id' => $id, 'pid' => $pharmacyId,
        ]);
    }

    public function archive(int $pharmacyId, int $id): bool
    {
        $stmt = $this->db->prepare(
            'UPDATE suppliers SET status="archived" WHERE id=:id AND pharmacy_id=:pid'
        );
        return $stmt->execute(['id' => $id, 'pid' => $pharmacyId]);
    }

    /** A supplier's purchase orders (ledger). */
    public function purchaseHistory(int $pharmacyId, int $supplierId, int $limit = 50): array
    {
        $stmt = $this->db->prepare(
            'SELECT id, purchase_no, supplier_invoice_no, grand_total, payment_status, created_at
               FROM purchases
              WHERE pharmacy_id = :pid AND supplier_id = :sid AND status = "completed"
              ORDER BY id DESC LIMIT ' . (int)$limit
        );
        $stmt->execute(['pid' => $pharmacyId, 'sid' => $supplierId]);
        return $stmt->fetchAll();
    }
}
