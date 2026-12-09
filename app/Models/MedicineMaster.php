<?php

namespace App\Models;

use PDO;

/**
 * The shared medicine reference catalog (NOT scoped to any one pharmacy —
 * this is a global lookup list used only to speed up adding a medicine to
 * a pharmacy's own inventory). It never holds stock, price, or batch data.
 *
 * Search strategy:
 *   - MySQL (production): uses a FULLTEXT index in boolean mode, which
 *     stays fast even with very large tables (this is the realistic way to
 *     get fast prefix/partial search in plain MySQL without adding a
 *     separate search engine).
 *   - SQLite (local testing only): falls back to LIKE, since SQLite in
 *     this app doesn't use FTS5. Behaviour/results are equivalent for
 *     correctness testing; only the underlying speed strategy differs.
 */
class MedicineMaster
{
    public function __construct(private PDO $db) {}

    private function isMySql(): bool
    {
        return $this->db->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql';
    }

    /**
     * Search by brand name, generic name, or manufacturer. Prefix matches
     * are ranked first, then other partial matches, then alphabetical.
     */
    public function search(string $q, int $limit = 15): array
    {
        $q = trim($q);
        if ($q === '') {
            return [];
        }
        $limit = max(1, min(50, $limit));

        if ($this->isMySql()) {
            // Boolean-mode FULLTEXT with a trailing wildcard behaves like a
            // fast prefix/partial search and scales well on large tables.
            $boolQ = '+' . str_replace(['+', '-', '*', '"'], '', $q) . '*';
            $stmt = $this->db->prepare(
                'SELECT *, MATCH(brand_name, generic_name, manufacturer) AGAINST (:bq IN BOOLEAN MODE) AS relevance
                   FROM medicine_master
                  WHERE MATCH(brand_name, generic_name, manufacturer) AGAINST (:bq2 IN BOOLEAN MODE)
                  ORDER BY relevance DESC, brand_name ASC
                  LIMIT :lim'
            );
            $stmt->bindValue('bq', $boolQ);
            $stmt->bindValue('bq2', $boolQ);
            $stmt->bindValue('lim', $limit, PDO::PARAM_INT);
            $stmt->execute();
            $rows = $stmt->fetchAll();
            // FULLTEXT needs a minimum word length (usually 3+ chars) and
            // can miss very short queries — fall back to LIKE for those.
            if ($rows) {
                return $rows;
            }
        }

        // LIKE-based fallback (SQLite tests, or short queries on MySQL).
        $like = '%' . $q . '%';
        $stmt = $this->db->prepare(
            'SELECT * FROM medicine_master
              WHERE brand_name LIKE :l1 OR generic_name LIKE :l2 OR manufacturer LIKE :l3
              ORDER BY brand_name ASC
              LIMIT ' . (int)$limit
        );
        $stmt->execute(['l1' => $like, 'l2' => $like, 'l3' => $like]);
        $rows = $stmt->fetchAll();

        // Prefix matches first, like the existing POS search ordering.
        $ql = strtolower($q);
        usort($rows, function ($a, $b) use ($ql) {
            $as = (strncmp(strtolower($a['brand_name']), $ql, strlen($ql)) === 0) ? 0 : 1;
            $bs = (strncmp(strtolower($b['brand_name']), $ql, strlen($ql)) === 0) ? 0 : 1;
            if ($as !== $bs) return $as - $bs;
            return strcasecmp($a['brand_name'], $b['brand_name']);
        });
        return $rows;
    }

    public function find(int $id): ?array
    {
        $stmt = $this->db->prepare('SELECT * FROM medicine_master WHERE id = :id LIMIT 1');
        $stmt->execute(['id' => $id]);
        return $stmt->fetch() ?: null;
    }

    public function count(): int
    {
        return (int)$this->db->query('SELECT COUNT(*) FROM medicine_master')->fetchColumn();
    }

    /**
     * Paginated listing for the admin management screen. With no query,
     * browses newest-first via the primary key (cheap, indexed). With a
     * query, reuses the same FULLTEXT/LIKE strategy as search() so large
     * tables stay fast either way.
     */
    public function paginated(string $q = '', int $page = 1, int $perPage = 50): array
    {
        $q = trim($q);
        $perPage = max(1, min(200, $perPage));

        if ($q === '') {
            $total = $this->count();
            $pages = max(1, (int)ceil($total / $perPage));
            $page = max(1, min($pages, $page));
            $offset = ($page - 1) * $perPage;
            $stmt = $this->db->prepare(
                "SELECT * FROM medicine_master ORDER BY id DESC LIMIT $perPage OFFSET $offset"
            );
            $stmt->execute();
            return ['rows' => $stmt->fetchAll(), 'total' => $total, 'pages' => $pages, 'page' => $page];
        }

        if ($this->isMySql()) {
            $boolQ = '+' . str_replace(['+', '-', '*', '"'], '', $q) . '*';
            $cnt = $this->db->prepare(
                'SELECT COUNT(*) FROM medicine_master WHERE MATCH(brand_name, generic_name, manufacturer) AGAINST (:bq IN BOOLEAN MODE)'
            );
            $cnt->execute(['bq' => $boolQ]);
            $total = (int)$cnt->fetchColumn();
            if ($total > 0) {
                $pages = max(1, (int)ceil($total / $perPage));
                $page = max(1, min($pages, $page));
                $offset = ($page - 1) * $perPage;
                $stmt = $this->db->prepare(
                    'SELECT *, MATCH(brand_name, generic_name, manufacturer) AGAINST (:bq2 IN BOOLEAN MODE) AS relevance
                       FROM medicine_master
                      WHERE MATCH(brand_name, generic_name, manufacturer) AGAINST (:bq3 IN BOOLEAN MODE)
                      ORDER BY relevance DESC, brand_name ASC
                      LIMIT :lim OFFSET :off'
                );
                $stmt->bindValue('bq2', $boolQ);
                $stmt->bindValue('bq3', $boolQ);
                $stmt->bindValue('lim', $perPage, PDO::PARAM_INT);
                $stmt->bindValue('off', $offset, PDO::PARAM_INT);
                $stmt->execute();
                return ['rows' => $stmt->fetchAll(), 'total' => $total, 'pages' => $pages, 'page' => $page];
            }
            // FULLTEXT needs a minimum word length and can miss short queries — fall through to LIKE.
        }

        $like = '%' . $q . '%';
        $where = 'brand_name LIKE :l1 OR generic_name LIKE :l2 OR manufacturer LIKE :l3';
        $params = ['l1' => $like, 'l2' => $like, 'l3' => $like];
        $cnt = $this->db->prepare("SELECT COUNT(*) FROM medicine_master WHERE $where");
        $cnt->execute($params);
        $total = (int)$cnt->fetchColumn();
        $pages = max(1, (int)ceil($total / $perPage));
        $page = max(1, min($pages, $page));
        $offset = ($page - 1) * $perPage;
        $stmt = $this->db->prepare(
            "SELECT * FROM medicine_master WHERE $where ORDER BY brand_name ASC LIMIT $perPage OFFSET $offset"
        );
        $stmt->execute($params);
        return ['rows' => $stmt->fetchAll(), 'total' => $total, 'pages' => $pages, 'page' => $page];
    }

    /**
     * Permanently remove one medicine from the master catalog by id (the
     * primary key — a single indexed row lookup/delete, no table scan).
     * Safe against invalid/non-existent ids: throws instead of silently
     * deleting nothing, so the caller can show a clear error.
     */
    public function delete(int $id): bool
    {
        if (!$this->find($id)) {
            throw new \RuntimeException('Medicine not found.');
        }
        $stmt = $this->db->prepare('DELETE FROM medicine_master WHERE id = :id');
        $stmt->execute(['id' => $id]);
        return $stmt->rowCount() > 0;
    }

    /**
     * Bulk-insert rows efficiently (chunked, one transaction per chunk) so
     * importing large files doesn't time out. Each row is
     * [brand_name, generic_name, manufacturer, strength, dosage_form, pack_size].
     * Returns the number of rows actually inserted (blank brand_name rows
     * are skipped and counted separately).
     */
    public function bulkImport(array $rows, string $source = 'import', int $chunkSize = 500): array
    {
        $inserted = 0;
        $skipped = 0;
        $chunks = array_chunk($rows, $chunkSize);
        foreach ($chunks as $chunk) {
            $this->db->beginTransaction();
            try {
                $stmt = $this->db->prepare(
                    'INSERT INTO medicine_master (brand_name, generic_name, manufacturer, strength, dosage_form, pack_size, source)
                     VALUES (:b, :g, :m, :s, :d, :p, :src)'
                );
                foreach ($chunk as $row) {
                    $brand = trim((string)($row['brand_name'] ?? ''));
                    if ($brand === '') {
                        $skipped++;
                        continue;
                    }
                    $stmt->execute([
                        'b' => $brand,
                        'g' => trim((string)($row['generic_name'] ?? '')) ?: null,
                        'm' => trim((string)($row['manufacturer'] ?? '')) ?: null,
                        's' => trim((string)($row['strength'] ?? '')) ?: null,
                        'd' => trim((string)($row['dosage_form'] ?? '')) ?: null,
                        'p' => trim((string)($row['pack_size'] ?? '')) ?: null,
                        'src' => $source,
                    ]);
                    $inserted++;
                }
                $this->db->commit();
            } catch (\Throwable $e) {
                $this->db->rollBack();
                throw $e;
            }
        }
        return ['inserted' => $inserted, 'skipped' => $skipped];
    }

    /** Remove all rows from a given source (e.g. clear a bad import and retry). */
    public function deleteBySource(string $source): int
    {
        $stmt = $this->db->prepare('DELETE FROM medicine_master WHERE source = :s');
        $stmt->execute(['s' => $source]);
        return $stmt->rowCount();
    }
}
