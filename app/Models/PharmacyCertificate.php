<?php

namespace App\Models;

use PDO;

/**
 * Pharmacy Registration Certificate — exactly one per pharmacy, stored
 * directly on the pharmacies row (re-uploading replaces it). Files live
 * outside the web root, same secure pattern as Prescription.php: random
 * storage names, real content-type verification (via FileUpload), and
 * path-traversal-safe resolution before ever serving a file.
 */
class PharmacyCertificate
{
    public function __construct(private PDO $db, private string $storageDir) {}

    /** Certificate metadata for one pharmacy, or null if none uploaded yet. */
    public function get(int $pharmacyId): ?array
    {
        $stmt = $this->db->prepare(
            'SELECT id, name, pharmacy_code,
                    reg_cert_stored_name, reg_cert_original_name, reg_cert_mime_type,
                    reg_cert_size, reg_cert_uploaded_at, reg_cert_uploaded_by
               FROM pharmacies WHERE id = :pid LIMIT 1'
        );
        $stmt->execute(['pid' => $pharmacyId]);
        $row = $stmt->fetch();
        if (!$row) return null;
        $row['uploaded'] = !empty($row['reg_cert_stored_name']);
        return $row;
    }

    /**
     * Store a new certificate for a pharmacy, replacing any existing one.
     * $fileInfo is the array returned by FileUpload::store().
     * The OLD physical file (if any) is deleted so files don't accumulate.
     */
    public function upload(int $pharmacyId, array $fileInfo, int $uploadedByUserId): void
    {
        $old = $this->get($pharmacyId);

        $stmt = $this->db->prepare(
            'UPDATE pharmacies SET
               reg_cert_stored_name = :stored, reg_cert_original_name = :orig,
               reg_cert_mime_type = :mime, reg_cert_size = :size,
               reg_cert_uploaded_at = :now, reg_cert_uploaded_by = :by
             WHERE id = :pid'
        );
        $stmt->execute([
            'stored' => $fileInfo['stored_name'], 'orig' => $fileInfo['original_name'],
            'mime' => $fileInfo['mime_type'], 'size' => $fileInfo['size'],
            'now' => date('Y-m-d H:i:s'), 'by' => $uploadedByUserId, 'pid' => $pharmacyId,
        ]);

        // Clean up the old file now that the DB points at the new one.
        if ($old && !empty($old['reg_cert_stored_name'])) {
            $oldPath = rtrim($this->storageDir, '/') . '/' . $old['reg_cert_stored_name'];
            if (is_file($oldPath)) {
                @unlink($oldPath);
            }
        }
    }

    /**
     * Resolve a pharmacy's certificate to a safe, verified file path —
     * tenant-scoped (only that pharmacy's file) with the same
     * defence-in-depth path check used for prescriptions: the resolved
     * real path must stay inside the storage directory.
     */
    public function resolvePath(int $pharmacyId): ?array
    {
        $row = $this->get($pharmacyId);
        if (!$row || empty($row['reg_cert_stored_name'])) return null;

        $path = rtrim($this->storageDir, '/') . '/' . $row['reg_cert_stored_name'];
        $real = realpath($path);
        $base = realpath($this->storageDir);
        if ($real === false || $base === false || !str_starts_with($real, $base)) {
            return null;
        }
        return ['path' => $real, 'mime' => $row['reg_cert_mime_type'], 'name' => $row['reg_cert_original_name'] ?? 'registration-certificate'];
    }

    /** For the admin list: every pharmacy with whether a certificate has been uploaded. */
    public function statusForAllPharmacies(): array
    {
        $stmt = $this->db->query(
            'SELECT id, name, pharmacy_code, reg_cert_original_name, reg_cert_uploaded_at,
                    (reg_cert_stored_name IS NOT NULL AND reg_cert_stored_name <> \'\') AS has_cert
               FROM pharmacies ORDER BY name'
        );
        return $stmt->fetchAll();
    }
}
