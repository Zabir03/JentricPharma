<?php
namespace App\Models;

use PDO;

/** Prescription records. Tenant-scoped. Files live outside web root. */
class Prescription
{
    public function __construct(private PDO $db, private string $storageDir) {}

    public function all(int $pharmacyId, int $limit = 100): array
    {
        $stmt = $this->db->prepare(
            'SELECT p.*, s.invoice_no, c.name AS customer_name
               FROM prescriptions p
               LEFT JOIN sales s ON s.id = p.sale_id AND s.pharmacy_id = p.pharmacy_id
               LEFT JOIN customers c ON c.id = p.customer_id AND c.pharmacy_id = p.pharmacy_id
              WHERE p.pharmacy_id = :pid
              ORDER BY p.id DESC LIMIT ' . (int)$limit
        );
        $stmt->execute(['pid' => $pharmacyId]);
        return $stmt->fetchAll();
    }

    public function find(int $pharmacyId, int $id): ?array
    {
        $stmt = $this->db->prepare(
            'SELECT p.*, s.invoice_no, c.name AS customer_name
               FROM prescriptions p
               LEFT JOIN sales s ON s.id = p.sale_id AND s.pharmacy_id = p.pharmacy_id
               LEFT JOIN customers c ON c.id = p.customer_id AND c.pharmacy_id = p.pharmacy_id
              WHERE p.id = :id AND p.pharmacy_id = :pid LIMIT 1'
        );
        $stmt->execute(['id' => $id, 'pid' => $pharmacyId]);
        return $stmt->fetch() ?: null;
    }

    public function forSale(int $pharmacyId, int $saleId): array
    {
        $stmt = $this->db->prepare(
            'SELECT * FROM prescriptions WHERE pharmacy_id = :pid AND sale_id = :sid ORDER BY id DESC'
        );
        $stmt->execute(['pid' => $pharmacyId, 'sid' => $saleId]);
        return $stmt->fetchAll();
    }

    public function create(int $pharmacyId, array $d): int
    {
        $stmt = $this->db->prepare(
            'INSERT INTO prescriptions
               (pharmacy_id, sale_id, customer_id, patient_name, doctor_name, notes,
                stored_name, original_name, mime_type, file_size, uploaded_by)
             VALUES
               (:pid, :sale, :cust, :patient, :doctor, :notes,
                :stored, :orig, :mime, :size, :by)'
        );
        $stmt->execute([
            'pid' => $pharmacyId,
            'sale' => $d['sale_id'] ?? null,
            'cust' => $d['customer_id'] ?? null,
            'patient' => $d['patient_name'] ?? null,
            'doctor' => $d['doctor_name'] ?? null,
            'notes' => $d['notes'] ?? null,
            'stored' => $d['stored_name'],
            'orig' => $d['original_name'] ?? null,
            'mime' => $d['mime_type'],
            // FileUpload::store() returns the byte count as 'size' (this used to read only 'file_size', so every upload showed "0 B")
            'size' => (int)($d['file_size'] ?? $d['size'] ?? 0),
            'by' => $d['uploaded_by'] ?? null,
        ]);
        return (int)$this->db->lastInsertId();
    }

    /**
     * Resolve the absolute on-disk path for a prescription, but ONLY if it
     * belongs to the given pharmacy. Returns null otherwise — this is the
     * gate that stops one pharmacy downloading another's files.
     */
    public function filePath(int $pharmacyId, int $id): ?array
    {
        $row = $this->find($pharmacyId, $id);
        if (!$row) return null;
        $path = rtrim($this->storageDir, '/') . '/' . $row['stored_name'];
        // Defence in depth: ensure resolved path stays within storage dir
        $real = realpath($path);
        $base = realpath($this->storageDir);
        if ($real === false || $base === false || !str_starts_with($real, $base)) {
            return null;
        }
        return ['path' => $real, 'mime' => $row['mime_type'], 'name' => $row['original_name'] ?? 'prescription'];
    }

    public function delete(int $pharmacyId, int $id): bool
    {
        $info = $this->filePath($pharmacyId, $id);
        $stmt = $this->db->prepare('DELETE FROM prescriptions WHERE id = :id AND pharmacy_id = :pid');
        $ok = $stmt->execute(['id' => $id, 'pid' => $pharmacyId]);
        if ($ok && $info && is_file($info['path'])) {
            @unlink($info['path']);
        }
        return $ok;
    }
}
