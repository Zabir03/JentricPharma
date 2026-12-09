<?php
namespace App\Models;

use PDO;
use RuntimeException;

/**
 * Medicine data access. Every method is tenant-scoped: a pharmacy_id is
 * always required so one pharmacy can never read or write another's rows.
 */
class Medicine
{
    public function __construct(private PDO $db) {}

    public function all(int $pharmacyId, string $search = ''): array
    {
        $sql = 'SELECT m.*,
                   (SELECT COALESCE(SUM(b.qty_units),0)
                      FROM medicine_batches b
                     WHERE b.medicine_id = m.id AND b.pharmacy_id = m.pharmacy_id) AS stock_units
                FROM medicines m
                WHERE m.pharmacy_id = :pid AND m.status = "active"';
        $params = ['pid' => $pharmacyId];
        if ($search !== '') {
            $sql .= ' AND (m.name LIKE :q1 OR m.generic_name LIKE :q2 OR m.barcode LIKE :q3)';
            $like = '%' . $search . '%';
            $params['q1'] = $like;
            $params['q2'] = $like;
            $params['q3'] = $like;
        }
        $sql .= ' ORDER BY m.name';
        $stmt = $this->db->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll();
    }

    /**
     * Paginated version of all() for the main Medicines list page — as a
     * pharmacy's catalog grows into the thousands, loading every row (each
     * with its own stock subquery) on every visit gets expensive with no
     * ceiling. all() itself is left unchanged/unpaginated since other
     * callers (purchase-entry dropdown, stock-receive dropdown, CSV export)
     * genuinely need the full list.
     */
    public function paginated(int $pharmacyId, string $search = '', int $page = 1, int $perPage = 50): array
    {
        $where = 'm.pharmacy_id = :pid AND m.status = "active"';
        $params = ['pid' => $pharmacyId];
        if ($search !== '') {
            $where .= ' AND (m.name LIKE :q1 OR m.generic_name LIKE :q2 OR m.barcode LIKE :q3)';
            $like = '%' . $search . '%';
            $params['q1'] = $like; $params['q2'] = $like; $params['q3'] = $like;
        }
        $cnt = $this->db->prepare("SELECT COUNT(*) FROM medicines m WHERE $where");
        $cnt->execute($params);
        $total = (int)$cnt->fetchColumn();

        $perPage = max(1, min(200, $perPage));
        $pages = max(1, (int)ceil($total / $perPage));
        $page = max(1, min($pages, $page));
        $offset = ($page - 1) * $perPage;

        $stmt = $this->db->prepare(
            "SELECT m.*,
                (SELECT COALESCE(SUM(b.qty_units),0) FROM medicine_batches b
                  WHERE b.medicine_id = m.id AND b.pharmacy_id = m.pharmacy_id) AS stock_units
             FROM medicines m WHERE $where ORDER BY m.name LIMIT $perPage OFFSET $offset"
        );
        $stmt->execute($params);

        return ['rows' => $stmt->fetchAll(), 'total' => $total, 'pages' => $pages, 'page' => $page];
    }

    /** Columns the billing screen needs for a medicine (stock is added separately, in one grouped query). */
    private const BILLING_COLS =
        'm.id, m.name, m.generic_name, m.brand_name, m.manufacturer, m.hsn_code, m.barcode, m.custom_barcode,
         m.base_unit, m.pack_unit, m.case_unit, m.units_per_pack, m.packs_per_case,
         m.sale_pack_price, m.mrp_pack_price, m.gst_pct, m.default_discount_pct, m.min_stock_units';

    /**
     * Billing-screen search, built to stay instant on a large catalogue. Instead of one "%q%" over seven
     * columns (which no index can serve, so every keystroke scanned the whole tenant) it works in stages,
     * each one an index lookup, and stops as soon as the list is full:
     *   1. exact barcode / custom barcode — what a scanner sends (idx_med_pharmacy_barcode, uq custom barcode);
     *   2. name PREFIX — what a person types first (idx_med_pharm_status_name range scan, already sorted by name);
     *   3. "contains" across name / generic / brand / barcode / HSN / manufacturer — only for whatever is still
     *      missing, so it runs for odd searches (a generic name, a typo) and never for the common ones.
     * Stock for the final handful of ids comes from ONE grouped query, not a subquery per candidate row.
     * Same result order as before (exact code, then names starting with the text, then A–Z), same columns.
     */
    public function searchForBilling(int $pharmacyId, string $q, int $limit = 15): array
    {
        $q = trim($q);
        if ($q === '') return [];
        $limit = max(1, min(30, $limit));
        $found = [];   // id => row, in result order

        // 1. exact code. A code has no spaces; a long one is (almost certainly) a scan, so it is the whole answer.
        $looksLikeCode = (bool)preg_match('/^[0-9A-Za-z\-\.\/]{4,64}$/', $q);
        if ($looksLikeCode) {
            $st = $this->db->prepare('SELECT ' . self::BILLING_COLS . ' FROM medicines m
                WHERE m.pharmacy_id = :pid AND m.status = "active" AND m.barcode = :q1 LIMIT ' . $limit);
            $st->execute(['pid' => $pharmacyId, 'q1' => $q]);
            foreach ($st->fetchAll() as $r) $found[(int)$r['id']] = $r;
            $st = $this->db->prepare('SELECT ' . self::BILLING_COLS . ' FROM medicines m
                WHERE m.pharmacy_id = :pid AND m.status = "active" AND m.custom_barcode = :q1 LIMIT ' . $limit);
            $st->execute(['pid' => $pharmacyId, 'q1' => $q]);
            foreach ($st->fetchAll() as $r) $found[(int)$r['id']] ??= $r;
            if ($found && strlen($q) >= 6) return $this->withStock($pharmacyId, array_values($found));
        }

        $escaped = addcslashes($q, '%_\\');

        // 2. name prefix
        if (count($found) < $limit) {
            $st = $this->db->prepare('SELECT ' . self::BILLING_COLS . ' FROM medicines m
                WHERE m.pharmacy_id = :pid AND m.status = "active" AND m.name LIKE :p ORDER BY m.name LIMIT ' . $limit);
            $st->execute(['pid' => $pharmacyId, 'p' => $escaped . '%']);
            foreach ($st->fetchAll() as $r) { if (count($found) >= $limit) break; $found[(int)$r['id']] ??= $r; }
        }

        // 3. contains, for what is still missing. No SQL ORDER BY on purpose: with one, the database must read
        //    every match before it can sort, so a common fragment scanned the whole tenant; without it the scan
        //    stops at the first few hits. The hits are put in A-Z order below. (USE INDEX keeps the planner from
        //    walking the name index and fetching each row one by one.)
        if (count($found) < $limit) {
            $like = '%' . $escaped . '%';
            $skip = $found ? ' AND m.id NOT IN (' . implode(',', array_map('intval', array_keys($found))) . ')' : '';
            $st = $this->db->prepare('SELECT ' . self::BILLING_COLS . ' FROM medicines m USE INDEX (idx_med_pharmacy_status)
                WHERE m.pharmacy_id = :pid AND m.status = "active" ' . $skip . '
                  AND (m.name LIKE :l1 OR m.generic_name LIKE :l2 OR m.brand_name LIKE :l3 OR m.barcode LIKE :l4
                       OR m.custom_barcode LIKE :l5 OR m.hsn_code LIKE :l6 OR m.manufacturer LIKE :l7)
                LIMIT ' . ($limit - count($found)));
            $st->execute(['pid' => $pharmacyId, 'l1' => $like, 'l2' => $like, 'l3' => $like, 'l4' => $like, 'l5' => $like, 'l6' => $like, 'l7' => $like]);
            $more = $st->fetchAll();
            usort($more, fn($a, $b) => strcasecmp((string)$a['name'], (string)$b['name']));
            foreach ($more as $r) $found[(int)$r['id']] ??= $r;
        }
        return $this->withStock($pharmacyId, array_values($found));
    }

    /** Add `stock_units` (sum over batches, tenant-scoped) to medicine rows with ONE grouped query. */
    private function withStock(int $pharmacyId, array $rows): array
    {
        if (!$rows) return [];
        $ids = array_map(fn($r) => (int)$r['id'], $rows);
        $ph = implode(',', array_fill(0, count($ids), '?'));
        $st = $this->db->prepare("SELECT medicine_id, SUM(qty_units) AS s FROM medicine_batches WHERE pharmacy_id = ? AND medicine_id IN ($ph) GROUP BY medicine_id");
        $st->execute([$pharmacyId, ...$ids]);
        $stock = [];
        foreach ($st->fetchAll() as $r) $stock[(int)$r['medicine_id']] = (int)$r['s'];
        foreach ($rows as &$r) $r['stock_units'] = $stock[(int)$r['id']] ?? 0;
        unset($r);
        return $rows;
    }

    /** Cursor page of active medicines (id order) for the offline device cache — same columns as searchForBilling(). */
    public function catalogPage(int $pharmacyId, int $afterId, int $limit): array
    {
        $stmt = $this->db->prepare(
            'SELECT m.id, m.name, m.generic_name, m.brand_name, m.manufacturer, m.hsn_code, m.barcode, m.custom_barcode,
                    m.base_unit, m.pack_unit, m.case_unit, m.units_per_pack, m.packs_per_case,
                    m.sale_pack_price, m.mrp_pack_price, m.gst_pct, m.default_discount_pct, m.min_stock_units,
                    (SELECT COALESCE(SUM(b.qty_units),0) FROM medicine_batches b
                      WHERE b.medicine_id = m.id AND b.pharmacy_id = m.pharmacy_id) AS stock_units
               FROM medicines m
              WHERE m.pharmacy_id = :pid AND m.status = "active" AND m.id > :after
              ORDER BY m.id LIMIT ' . max(1, min(500, $limit))
        );
        $stmt->execute(['pid' => $pharmacyId, 'after' => $afterId]);
        return $stmt->fetchAll();
    }

    /** Same columns as searchForBilling(), for specific ids (refreshing a restored draft bill). Tenant-scoped, max 50. */
    public function byIdsForBilling(int $pharmacyId, array $ids, bool $includeArchived = false): array
    {
        $ids = array_slice(array_values(array_unique(array_filter(array_map('intval', $ids)))), 0, 50);
        if (!$ids) return [];
        $ph = implode(',', array_fill(0, count($ids), '?'));
        $stmt = $this->db->prepare(
            "SELECT m.id, m.name, m.generic_name, m.brand_name, m.manufacturer, m.hsn_code, m.barcode, m.custom_barcode,
                    m.base_unit, m.pack_unit, m.case_unit, m.units_per_pack, m.packs_per_case,
                    m.sale_pack_price, m.mrp_pack_price, m.gst_pct, m.default_discount_pct, m.min_stock_units,
                    (SELECT COALESCE(SUM(b.qty_units),0) FROM medicine_batches b
                      WHERE b.medicine_id = m.id AND b.pharmacy_id = m.pharmacy_id) AS stock_units
               FROM medicines m
              WHERE m.pharmacy_id = ? AND m.id IN ($ph)" . ($includeArchived ? '' : " AND m.status = 'active'")
        );
        $stmt->execute([$pharmacyId, ...$ids]);
        return $stmt->fetchAll();
    }

    public function find(int $pharmacyId, int $id): ?array
    {
        $stmt = $this->db->prepare(
            'SELECT * FROM medicines WHERE id = :id AND pharmacy_id = :pid LIMIT 1'
        );
        $stmt->execute(['id' => $id, 'pid' => $pharmacyId]);
        return $stmt->fetch() ?: null;
    }

    public function findByBarcode(int $pharmacyId, string $barcode): ?array
    {
        // Match EITHER the manufacturer barcode OR the pharmacy's own custom
        // barcode, so scanning either one finds the medicine.
        $stmt = $this->db->prepare(
            'SELECT * FROM medicines
             WHERE (barcode = :bc OR custom_barcode = :bc2)
               AND pharmacy_id = :pid AND status = "active" LIMIT 1'
        );
        $stmt->execute(['bc' => $barcode, 'bc2' => $barcode, 'pid' => $pharmacyId]);
        return $stmt->fetch() ?: null;
    }

    /** Is this custom barcode already used by another medicine in this pharmacy? */
    public function customBarcodeExists(int $pharmacyId, string $code, int $exceptId = 0): bool
    {
        $stmt = $this->db->prepare(
            'SELECT COUNT(*) FROM medicines
             WHERE custom_barcode = :c AND pharmacy_id = :pid AND id <> :ex'
        );
        $stmt->execute(['c' => $code, 'pid' => $pharmacyId, 'ex' => $exceptId]);
        return (int)$stmt->fetchColumn() > 0;
    }

    /** Clamp price/GST/discount/stock fields to sane, non-negative ranges — shared by create()/update()/bulkImport(). */
    private function clampNumbers(array $d): array
    {
        return [
            'pp' => max(0, (float)($d['purchase_pack_price'] ?? 0)),
            'sp' => max(0, (float)($d['sale_pack_price'] ?? 0)),
            'gst' => max(0, min(100, (float)($d['gst_pct'] ?? 0))),
            'disc' => max(0, min(100, (float)($d['discount_pct'] ?? 0))),
            'minstock' => max(0, (int)($d['min_stock_units'] ?? 0)),
        ];
    }

    /** Printed MRP per pack — optional. Blank stays NULL (never invented); negatives are rejected as blank. */
    private function normalizeMrp(array $d): ?float
    {
        $v = $d['mrp_pack_price'] ?? '';
        if ($v === '' || $v === null || !is_numeric($v) || (float)$v < 0) return null;
        return round((float)$v, 2);
    }

    /**
     * HSN (Harmonized System of Nomenclature) code — a plain, owner-entered
     * classification code (4/6/8 digits per GST rules), not looked up
     * against any bundled reference list (none is shipped, so nothing here
     * can go stale or be mistaken for authoritative tax advice). Blank is
     * valid (not every install needs it immediately); anything non-blank
     * must be digits-only in one of the three standard lengths.
     */
    private function normalizeHsn(array $d): ?string
    {
        $hsn = trim((string)($d['hsn_code'] ?? ''));
        if ($hsn === '') return null;
        if (!preg_match('/^\d{4}(\d{2}(\d{2})?)?$/', $hsn)) {
            throw new RuntimeException('HSN code must be 4, 6, or 8 digits.');
        }
        return $hsn;
    }

    /**
     * A "pack" that's literally the same named unit as the base unit (e.g. a
     * liquid sold whole-bottle: base_unit=pack_unit='bottle') can only ever
     * mean ONE of itself — a pack of 1 bottle IS the bottle. Every view that
     * displays base/pack unit prices and options (POS search results,
     * add-to-cart control, medicine catalog list) collapses to a single
     * control whenever the two unit names match, so units_per_pack MUST be
     * 1 whenever that's true, regardless of what was typed/imported —
     * otherwise the collapsed (single-looking) UI would silently sell a
     * different quantity than it displays. Shared by create()/update()/bulkImport().
     */
    private function resolveUnitsPerPack(string $baseUnit, string $packUnit, $raw): int
    {
        if (strtolower(trim($baseUnit)) === strtolower(trim($packUnit))) {
            return 1;
        }
        return max(1, (int)$raw);
    }

    public function create(int $pharmacyId, array $d): int
    {
        $customBarcode = ($d['custom_barcode'] ?? '') !== '' ? $d['custom_barcode'] : null;
        if ($customBarcode !== null && $this->customBarcodeExists($pharmacyId, $customBarcode)) {
            throw new RuntimeException('That custom barcode is already used by another medicine.');
        }
        $n = $this->clampNumbers($d);
        $hsn = $this->normalizeHsn($d);
        $baseUnit = $d['base_unit'] ?? 'tablet';
        $packUnit = $d['pack_unit'] ?? 'strip';
        $stmt = $this->db->prepare(
            'INSERT INTO medicines
              (pharmacy_id, name, generic_name, brand_name, category, barcode,
               custom_barcode, manufacturer, base_unit, pack_unit, case_unit, units_per_pack,
               packs_per_case, purchase_pack_price, sale_pack_price, gst_pct, default_discount_pct,
               min_stock_units, description, hsn_code, mrp_pack_price)
             VALUES
              (:pid, :name, :generic, :brand, :category, :barcode,
               :custom_barcode, :manufacturer, :base_unit, :pack_unit, :case_unit, :upp,
               :ppc, :pp, :sp, :gst, :disc, :minstock, :descr, :hsn, :mrp)'
        );
        $stmt->execute([
            'pid' => $pharmacyId,
            'name' => $d['name'],
            'generic' => $d['generic_name'] ?? null,
            'brand' => $d['brand_name'] ?? null,
            'category' => $d['category'] ?? null,
            'barcode' => $d['barcode'] ?? null,
            'custom_barcode' => $customBarcode,
            'manufacturer' => $d['manufacturer'] ?? null,
            'base_unit' => $baseUnit,
            'pack_unit' => $packUnit,
            'case_unit' => $d['case_unit'] ?? 'box',
            'upp' => $this->resolveUnitsPerPack($baseUnit, $packUnit, $d['units_per_pack'] ?? 1),
            'ppc' => max(1, (int)($d['packs_per_case'] ?? 1)),
            'pp' => $n['pp'], 'sp' => $n['sp'], 'gst' => $n['gst'], 'disc' => $n['disc'], 'minstock' => $n['minstock'],
            'descr' => $d['description'] ?? null,
            'hsn' => $hsn,
            'mrp' => $this->normalizeMrp($d),
        ]);
        return (int)$this->db->lastInsertId();
    }

    public function update(int $pharmacyId, int $id, array $d): bool
    {
        // Confirm ownership first
        if (!$this->find($pharmacyId, $id)) return false;
        $customBarcode = ($d['custom_barcode'] ?? '') !== '' ? $d['custom_barcode'] : null;
        if ($customBarcode !== null && $this->customBarcodeExists($pharmacyId, $customBarcode, $id)) {
            throw new RuntimeException('That custom barcode is already used by another medicine.');
        }
        $n = $this->clampNumbers($d);
        $hsn = $this->normalizeHsn($d);
        $baseUnit = $d['base_unit'] ?? 'tablet';
        $packUnit = $d['pack_unit'] ?? 'strip';
        $stmt = $this->db->prepare(
            'UPDATE medicines SET
               name=:name, generic_name=:generic, brand_name=:brand, category=:category,
               barcode=:barcode, custom_barcode=:custom_barcode, manufacturer=:manufacturer, base_unit=:base_unit,
               pack_unit=:pack_unit, case_unit=:case_unit, units_per_pack=:upp,
               packs_per_case=:ppc, purchase_pack_price=:pp, sale_pack_price=:sp,
               gst_pct=:gst, default_discount_pct=:disc, min_stock_units=:minstock, description=:descr,
               hsn_code=:hsn, mrp_pack_price=:mrp
             WHERE id=:id AND pharmacy_id=:pid'
        );
        return $stmt->execute([
            'name' => $d['name'],
            'generic' => $d['generic_name'] ?? null,
            'brand' => $d['brand_name'] ?? null,
            'category' => $d['category'] ?? null,
            'barcode' => $d['barcode'] ?? null,
            'custom_barcode' => $customBarcode,
            'manufacturer' => $d['manufacturer'] ?? null,
            'base_unit' => $baseUnit,
            'pack_unit' => $packUnit,
            'case_unit' => $d['case_unit'] ?? 'box',
            'upp' => $this->resolveUnitsPerPack($baseUnit, $packUnit, $d['units_per_pack'] ?? 1),
            'ppc' => max(1, (int)($d['packs_per_case'] ?? 1)),
            'pp' => $n['pp'], 'sp' => $n['sp'], 'gst' => $n['gst'], 'disc' => $n['disc'], 'minstock' => $n['minstock'],
            'descr' => $d['description'] ?? null,
            'hsn' => $hsn,
            'mrp' => $this->normalizeMrp($d),
            'id' => $id,
            'pid' => $pharmacyId,
        ]);
    }

    /** Soft-delete (archive) — keeps history intact. */
    public function archive(int $pharmacyId, int $id): bool
    {
        $stmt = $this->db->prepare(
            'UPDATE medicines SET status="archived" WHERE id=:id AND pharmacy_id=:pid'
        );
        return $stmt->execute(['id' => $id, 'pid' => $pharmacyId]);
    }

    /**
     * Bulk-insert medicines from parsed CSV rows (chunked, one transaction
     * per chunk — same shape as MedicineMaster::bulkImport()). The caller
     * is responsible for trimming $rows to the pharmacy's remaining
     * capacity BEFORE calling this (checked once, not per row, to avoid
     * N+1 limit checks on a large file). Rows missing a name are skipped.
     *
     * If a row also carries stock/batch/expiry data (already normalised —
     * 'stock_units' as a non-negative int, 'expiry_date' as a valid
     * Y-m-d string or null — the caller validates these BEFORE calling, the
     * same "parse once, up front" convention as the capacity check above),
     * and an $inventory instance is supplied, a batch is received for the
     * medicine right after it's inserted, inside the SAME chunk
     * transaction — mirroring how Purchase::record() adds stock atomically
     * with the record it belongs to. A row with no (or invalid/zero) stock
     * quantity behaves exactly as before: the medicine is created with no
     * batch, same as manually adding one via the single Add Medicine form.
     *
     * NOTE on partial failure: each chunk commits independently. If a later
     * chunk fails, earlier chunks stay committed — the exception carries
     * how many rows were already inserted so the caller can report an
     * accurate "N medicines were added before the error" message instead
     * of implying nothing happened.
     */
    public function bulkImport(
        int $pharmacyId, array $rows, ?Inventory $inventory = null, ?int $userId = null, int $chunkSize = 500
    ): array {
        $inserted = 0;
        $skipped = 0;
        $stocked = 0;
        $errors = []; // ['row' => 1-based file row number, 'reason' => string], capped below
        $maxErrors = 50;
        $rowNum = 1; // header was row 1; data rows start at 2
        $chunks = array_chunk($rows, $chunkSize);
        foreach ($chunks as $chunk) {
            $this->db->beginTransaction();
            try {
                $stmt = $this->db->prepare(
                    'INSERT INTO medicines
                      (pharmacy_id, name, generic_name, brand_name, category, barcode,
                       manufacturer, base_unit, pack_unit, case_unit, units_per_pack, packs_per_case,
                       purchase_pack_price, sale_pack_price, gst_pct, default_discount_pct, min_stock_units, hsn_code)
                     VALUES
                      (:pid, :name, :generic, :brand, :category, :barcode,
                       :manufacturer, :base_unit, :pack_unit, :case_unit, :upp, :ppc,
                       :pp, :sp, :gst, :disc, :minstock, :hsn)'
                );
                foreach ($chunk as $row) {
                    $rowNum++;
                    $name = trim((string)($row['name'] ?? ''));
                    if ($name === '') {
                        $skipped++;
                        if (count($errors) < $maxErrors) {
                            $errors[] = ['row' => $rowNum, 'reason' => 'Missing medicine name'];
                        }
                        continue;
                    }
                    $n = $this->clampNumbers($row);
                    $baseUnit = trim((string)($row['base_unit'] ?? '')) ?: 'tablet';
                    $packUnit = trim((string)($row['pack_unit'] ?? '')) ?: 'strip';
                    // Bulk import is lenient about HSN (unlike the single
                    // add/edit form): a malformed value is simply dropped
                    // rather than halting an entire chunk of otherwise-good
                    // rows over one cosmetic field the owner can fill in later.
                    $csvHsn = trim((string)($row['hsn_code'] ?? ''));
                    $hsn = preg_match('/^\d{4}(\d{2}(\d{2})?)?$/', $csvHsn) ? $csvHsn : null;
                    $stmt->execute([
                        'pid' => $pharmacyId, 'name' => $name,
                        'generic' => trim((string)($row['generic_name'] ?? '')) ?: null,
                        'brand' => trim((string)($row['brand_name'] ?? '')) ?: null,
                        'category' => trim((string)($row['category'] ?? '')) ?: null,
                        'barcode' => trim((string)($row['barcode'] ?? '')) ?: null,
                        'manufacturer' => trim((string)($row['manufacturer'] ?? '')) ?: null,
                        'base_unit' => $baseUnit,
                        'pack_unit' => $packUnit,
                        'case_unit' => trim((string)($row['case_unit'] ?? '')) ?: 'box',
                        'upp' => $this->resolveUnitsPerPack($baseUnit, $packUnit, $row['units_per_pack'] ?? 1),
                        'ppc' => max(1, (int)($row['packs_per_case'] ?? 1)),
                        'pp' => $n['pp'], 'sp' => $n['sp'], 'gst' => $n['gst'], 'disc' => $n['disc'], 'minstock' => $n['minstock'],
                        'hsn' => $hsn,
                    ]);
                    $inserted++;

                    $stockUnits = (int)($row['stock_units'] ?? 0);
                    if ($inventory !== null && $stockUnits > 0) {
                        $medicineId = (int)$this->db->lastInsertId();
                        $batchNo = trim((string)($row['batch_no'] ?? '')) ?: null;
                        $expiry = trim((string)($row['expiry_date'] ?? '')) ?: null;
                        $inventory->receiveWithinTransaction(
                            $pharmacyId, $medicineId, $stockUnits, $batchNo, $expiry, null, $userId,
                            'purchase', 'csv_import'
                        );
                        $stocked++;
                    }
                }
                $this->db->commit();
            } catch (\Throwable $e) {
                $this->db->rollBack();
                throw new RuntimeException(
                    "Import stopped after $inserted medicine(s) were already added (this chunk failed: {$e->getMessage()}). "
                    . "Those $inserted are saved — re-uploading the same file will duplicate them, so remove already-imported rows first.",
                    0, $e
                );
            }
        }
        return ['inserted' => $inserted, 'skipped' => $skipped, 'stocked' => $stocked, 'errors' => $errors];
    }

    /** Medicines at or below their reorder threshold. */
    public function lowStock(int $pharmacyId): array
    {
        $stmt = $this->db->prepare(
            'SELECT * FROM (
                SELECT m.*,
                    (SELECT COALESCE(SUM(b.qty_units),0)
                       FROM medicine_batches b WHERE b.medicine_id = m.id) AS stock_units
                FROM medicines m
                WHERE m.pharmacy_id = :pid AND m.status = "active"
             ) t
             WHERE t.stock_units <= t.min_stock_units
             ORDER BY t.stock_units ASC'
        );
        $stmt->execute(['pid' => $pharmacyId]);
        return $stmt->fetchAll();
    }

    /**
     * Dashboard KPI aggregate: total active medicines, out-of-stock count,
     * low-stock count (mutually exclusive from out-of-stock — stock_units
     * > 0), and total stock value at cost. Same correlated-subquery shape
     * as lowStock() above, for consistency.
     */
    public function stockOverview(int $pharmacyId): array
    {
        $stmt = $this->db->prepare(
            'SELECT
                COUNT(*) AS total_medicines,
                COALESCE(SUM(CASE WHEN t.stock_units <= 0 THEN 1 ELSE 0 END), 0) AS out_of_stock,
                COALESCE(SUM(CASE WHEN t.stock_units > 0 AND t.stock_units <= t.min_stock_units THEN 1 ELSE 0 END), 0) AS low_stock,
                COALESCE(SUM(t.stock_units * (t.purchase_pack_price / NULLIF(t.units_per_pack, 0))), 0) AS stock_value
             FROM (
                -- one grouped pass over the batches instead of a subquery per medicine (~3x faster on a large
                -- catalogue; identical figures — this runs on every dashboard load)
                SELECT m.min_stock_units, m.purchase_pack_price, m.units_per_pack, COALESCE(b.s, 0) AS stock_units
                FROM medicines m
                LEFT JOIN (SELECT medicine_id, SUM(qty_units) AS s FROM medicine_batches WHERE pharmacy_id = :pid_b GROUP BY medicine_id) b
                       ON b.medicine_id = m.id
                WHERE m.pharmacy_id = :pid AND m.status = "active"
             ) t'
        );
        $stmt->execute(['pid' => $pharmacyId, 'pid_b' => $pharmacyId]);
        $row = $stmt->fetch() ?: ['total_medicines' => 0, 'out_of_stock' => 0, 'low_stock' => 0, 'stock_value' => 0];
        return [
            'total_medicines' => (int)$row['total_medicines'],
            'out_of_stock'    => (int)$row['out_of_stock'],
            'low_stock'       => (int)$row['low_stock'],
            'stock_value'     => round((float)$row['stock_value'], 2),
        ];
    }
}
