<?php

namespace App\Core;

use PDO;

/**
 * GST/tax reporting — output tax register (sales), input tax register
 * (purchases), HSN summary, tax-rate summary, and a "Reports -> Tax & GST"
 * dashboard with a calculated net GST position.
 *
 * Same conventions as App\Models\Report: tenant-scoped everywhere, sargable
 * date-range filters on created_at/purchased_on (never DATE()/substr() in a
 * WHERE clause, so the existing pharmacy_id+date indexes stay usable), and
 * every figure read from the already-snapshotted sale_items/purchase_items
 * columns — never recomputed from today's medicine/GST-settings state, so
 * a historical month's report can never drift from what was actually
 * invoiced at the time.
 *
 * ONE filter model serves every sales-side view: the dashboard's output block,
 * the paginated register, the HSN and rate summaries, and the PDF / CSV / Excel
 * exports all build their WHERE clause from outputBase() — so a filtered
 * dashboard, register total, PDF total and CSV/XLSX total are the same number
 * by construction (tests/test_tax_report.php asserts it).
 *
 * Note on the overall (whole-bill) discount: it is applied to the invoice's
 * payable total AFTER line GST (see UnitEngine::overallDiscount()), so line
 * taxable/GST figures — which is what every report here sums — are unchanged
 * by it. Reports therefore show tax as invoiced per line.
 *
 * Credit notes (sales returns, App\Models\SaleReturn) are the other half of the output side: a return
 * reverses the GST of the goods that came back, so the dashboard's net output tax, the HSN and rate
 * summaries are all NET of them (the sales register and its exports stay sales-only, with the credit notes in
 * their own register/tab — the same split GSTR-1 uses). They obey the same filters as the sales side.
 *
 * "Calculated Net GST Position" is exactly that — a calculation from this
 * platform's own records, not a filed return or a guaranteed final
 * liability. Every screen/export that shows it says so.
 */
class TaxReportService
{
    public const BILLING_TYPES = ['retail', 'distributor'];
    public const PAYMENT_STATUSES = ['paid', 'partial', 'unpaid'];

    public function __construct(private PDO $db) {}

    /**
     * India financial-year bounds (1 Apr - 31 Mar), e.g. '2026-27' ->
     * ['2026-04-01', '2027-04-01' (exclusive)]. Accepts either "2026-27" or
     * a plain start year "2026".
     */
    public function fyBounds(string $fy): array
    {
        $startYear = (int)substr($fy, 0, 4);
        if ($startYear <= 0) {
            $startYear = (int)date('Y');
        }
        return [
            'from' => sprintf('%04d-04-01', $startYear),
            'to_exclusive' => sprintf('%04d-04-01', $startYear + 1),
            'label' => sprintf('%04d-%02d', $startYear, ($startYear + 1) % 100),
        ];
    }

    /** The financial year a given date falls in, e.g. '2026-06-15' -> '2026-27'. */
    public function fyForDate(string $date): string
    {
        $y = (int)substr($date, 0, 4);
        $m = (int)substr($date, 5, 2);
        $startYear = $m >= 4 ? $y : $y - 1;
        return sprintf('%04d-%02d', $startYear, ($startYear + 1) % 100);
    }

    // ------------------------------------------------------------------ filters

    /**
     * Whitelist + clean whatever came from the query string. Anything not
     * recognised is dropped; free-text values are length-capped. The result is
     * the ONLY filter shape the queries below accept.
     * @return array{invoice:string,customer:string,gstin:string,hsn:string,rate:?float,billing_type:string,payment_status:string}
     */
    public static function normalizeFilters(array $in): array
    {
        $txt = fn(string $k, int $n) => mb_substr(trim((string)($in[$k] ?? '')), 0, $n);
        $rate = $in['rate'] ?? '';
        return [
            'invoice' => $txt('invoice', 40),
            'customer' => $txt('customer', 80),
            'gstin' => strtoupper($txt('gstin', 15)),
            'hsn' => preg_replace('/[^0-9A-Za-z]/', '', $txt('hsn', 8)),
            'rate' => ($rate !== '' && is_numeric($rate) && (float)$rate >= 0 && (float)$rate <= 100) ? round((float)$rate, 2) : null,
            'billing_type' => in_array($in['billing_type'] ?? '', self::BILLING_TYPES, true) ? $in['billing_type'] : '',
            'payment_status' => in_array($in['payment_status'] ?? '', self::PAYMENT_STATUSES, true) ? $in['payment_status'] : '',
        ];
    }

    /** Human-readable summary of the active filters, for report/export headers. */
    public static function describeFilters(array $f): string
    {
        $parts = [];
        if (($f['invoice'] ?? '') !== '') $parts[] = 'Invoice contains "' . $f['invoice'] . '"';
        if (($f['customer'] ?? '') !== '') $parts[] = 'Customer contains "' . $f['customer'] . '"';
        if (($f['gstin'] ?? '') !== '') $parts[] = 'GSTIN ' . $f['gstin'];
        if (($f['hsn'] ?? '') !== '') $parts[] = 'HSN ' . $f['hsn'] . '*';
        if (($f['rate'] ?? null) !== null) $parts[] = 'GST rate ' . rtrim(rtrim(number_format($f['rate'], 2), '0'), '.') . '%';
        if (($f['billing_type'] ?? '') !== '') $parts[] = ucfirst($f['billing_type']) . ' billing';
        if (($f['payment_status'] ?? '') !== '') $parts[] = 'Payment ' . $f['payment_status'];
        return $parts ? implode(' · ', $parts) : 'No filters';
    }

    /**
     * FROM/WHERE for the sales side, used by every sales-side query here.
     * Sale-level filters go on `s`, line-level (HSN, rate) on `si`.
     * @return array{0:string,1:array} [FROM ... WHERE ... sql, params]
     */
    private function outputBase(int $pid, string $from, string $toEx, array $f): array
    {
        $sql = 'FROM sales s JOIN sale_items si ON si.sale_id = s.id
                WHERE s.pharmacy_id = :pid AND s.status = "completed" AND s.created_at >= :f AND s.created_at < :t';
        $p = ['pid' => $pid, 'f' => $from, 't' => $toEx];
        if (($f['invoice'] ?? '') !== '') { $sql .= ' AND s.invoice_no LIKE :fi'; $p['fi'] = '%' . $this->like($f['invoice']) . '%'; }
        if (($f['customer'] ?? '') !== '') { $sql .= ' AND (s.customer_name LIKE :fc1 OR s.customer_phone LIKE :fc2)'; $p['fc1'] = $p['fc2'] = '%' . $this->like($f['customer']) . '%'; }
        if (($f['gstin'] ?? '') !== '') { $sql .= ' AND s.customer_gst_number LIKE :fg'; $p['fg'] = $this->like($f['gstin']) . '%'; }
        if (($f['billing_type'] ?? '') !== '') { $sql .= ' AND s.billing_type = :fb'; $p['fb'] = $f['billing_type']; }
        if (($f['payment_status'] ?? '') !== '') { $sql .= ' AND s.payment_status = :fp'; $p['fp'] = $f['payment_status']; }
        if (($f['hsn'] ?? '') !== '') { $sql .= ' AND si.hsn_code LIKE :fh'; $p['fh'] = $this->like($f['hsn']) . '%'; }
        if (($f['rate'] ?? null) !== null) { $sql .= ' AND si.gst_pct = :fr'; $p['fr'] = $f['rate']; }
        return [$sql, $p];
    }

    private function like(string $s): string { return addcslashes($s, '%_\\'); }

    /**
     * FROM/WHERE for the credit-note side: return lines joined to their return and the ORIGINAL invoice (whose
     * customer / GSTIN / payment status the filters are about). Same filter keys as outputBase().
     * @return array{0:string,1:array}
     */
    private function creditBase(int $pid, string $from, string $toEx, array $f): array
    {
        $sql = 'FROM sale_returns r JOIN sale_return_items ri ON ri.return_id = r.id
                JOIN sales s ON s.id = r.sale_id AND s.pharmacy_id = r.pharmacy_id
                WHERE r.pharmacy_id = :pid AND r.created_at >= :f AND r.created_at < :t';
        $p = ['pid' => $pid, 'f' => $from, 't' => $toEx];
        if (($f['invoice'] ?? '') !== '') { $sql .= ' AND (s.invoice_no LIKE :fi1 OR r.return_no LIKE :fi2)'; $p['fi1'] = $p['fi2'] = '%' . $this->like($f['invoice']) . '%'; }
        if (($f['customer'] ?? '') !== '') { $sql .= ' AND (s.customer_name LIKE :fc1 OR s.customer_phone LIKE :fc2)'; $p['fc1'] = $p['fc2'] = '%' . $this->like($f['customer']) . '%'; }
        if (($f['gstin'] ?? '') !== '') { $sql .= ' AND s.customer_gst_number LIKE :fg'; $p['fg'] = $this->like($f['gstin']) . '%'; }
        if (($f['billing_type'] ?? '') !== '') { $sql .= ' AND r.billing_type = :fb'; $p['fb'] = $f['billing_type']; }
        if (($f['payment_status'] ?? '') !== '') { $sql .= ' AND s.payment_status = :fp'; $p['fp'] = $f['payment_status']; }
        if (($f['hsn'] ?? '') !== '') { $sql .= ' AND ri.hsn_code LIKE :fh'; $p['fh'] = $this->like($f['hsn']) . '%'; }
        if (($f['rate'] ?? null) !== null) { $sql .= ' AND ri.gst_pct = :fr'; $p['fr'] = $f['rate']; }
        return [$sql, $p];
    }

    /** Credit-note totals for the same period + filters (what the dashboard subtracts). */
    public function creditNoteTotals(int $pid, string $from, string $toEx, array $filters = []): array
    {
        [$base, $p] = $this->creditBase($pid, $from, $toEx, $filters);
        $st = $this->db->prepare(
            "SELECT COUNT(*) AS line_count, COUNT(DISTINCT r.id) AS credit_notes,
                    COALESCE(SUM(ri.line_subtotal - ri.discount_amt), 0) AS taxable_value,
                    COALESCE(SUM(ri.cgst_amt), 0) AS cgst_amt, COALESCE(SUM(ri.sgst_amt), 0) AS sgst_amt,
                    COALESCE(SUM(ri.igst_amt), 0) AS igst_amt, COALESCE(SUM(ri.gst_amt), 0) AS tax_amt,
                    COALESCE(SUM(ri.refund_amt), 0) AS line_total
             $base"
        );
        $st->execute($p);
        $r = $st->fetch();
        foreach (['taxable_value', 'cgst_amt', 'sgst_amt', 'igst_amt', 'tax_amt', 'line_total'] as $k) $r[$k] = round((float)$r[$k], 2);
        $r['lines'] = (int)$r['line_count']; $r['credit_notes'] = (int)$r['credit_notes'];
        return $r;
    }

    private const CREDIT_COLS =
        'r.created_at, r.return_no, s.invoice_no AS against_invoice, r.billing_type, s.customer_name, s.customer_gst_number,
         s.place_of_supply_state_code, ri.hsn_code, ri.medicine_name, ri.qty_units,
         (ri.line_subtotal - ri.discount_amt) AS taxable_value, ri.gst_pct, ri.cgst_amt, ri.sgst_amt, ri.igst_amt,
         ri.gst_amt AS tax_amt, ri.refund_amt AS line_total';

    /** Credit-note register — one row per returned line, paginated, same filters. */
    public function creditNoteRegister(int $pid, string $from, string $toEx, int $page = 1, int $perPage = 50, array $filters = []): array
    {
        [$base, $p] = $this->creditBase($pid, $from, $toEx, $filters);
        $cnt = $this->db->prepare("SELECT COUNT(*) $base");
        $cnt->execute($p);
        $total = (int)$cnt->fetchColumn();
        $perPage = max(1, min(500, $perPage));
        $pages = max(1, (int)ceil($total / $perPage));
        $page = max(1, min($pages, $page));
        $offset = ($page - 1) * $perPage;
        $st = $this->db->prepare('SELECT ' . self::CREDIT_COLS . " $base ORDER BY r.created_at DESC, r.id DESC, ri.id ASC LIMIT $perPage OFFSET $offset");
        $st->execute($p);
        return ['rows' => $st->fetchAll(), 'total' => $total, 'pages' => $pages, 'page' => $page];
    }

    /** Subtract credit-note rows (already grouped by $key) from the sales rows grouped by the same key. */
    private function netOfCredit(array $rows, array $credit, string $key, array $sumCols, string $sortCol): array
    {
        $by = [];
        foreach ($rows as $r) $by[(string)$r[$key]] = $r;
        foreach ($credit as $c) {
            $k = (string)$c[$key];
            if (!isset($by[$k])) { $by[$k] = [$key => $c[$key]] + array_fill_keys($sumCols, 0); }
            foreach ($sumCols as $col) $by[$k][$col] = round((float)$by[$k][$col] - (float)$c[$col], 2);
        }
        $out = array_values($by);
        usort($out, fn($a, $b) => $sortCol === $key ? ((float)$a[$key] <=> (float)$b[$key]) : ((float)$b[$sortCol] <=> (float)$a[$sortCol]));
        return $out;
    }

    // ------------------------------------------------------------------ dashboard

    /**
     * The GST Dashboard summary: output tax (sales), input tax (purchases),
     * ITC breakdown, and the calculated net position, for one date range.
     * The output block honours the same filters as the register/exports.
     */
    public function dashboard(int $pharmacyId, string $from, string $toExclusive, array $filters = []): array
    {
        [$base, $p] = $this->outputBase($pharmacyId, $from, $toExclusive, $filters);
        $out = $this->db->prepare(
            "SELECT COUNT(DISTINCT s.id) AS invoices,
                    COALESCE(SUM(si.line_subtotal - si.discount_amt), 0) AS taxable_sales,
                    COALESCE(SUM(si.cgst_amt), 0) AS output_cgst,
                    COALESCE(SUM(si.sgst_amt), 0) AS output_sgst,
                    COALESCE(SUM(si.igst_amt), 0) AS output_igst,
                    COALESCE(SUM(si.gst_amt), 0) AS output_tax_total
             $base"
        );
        $out->execute($p);
        $o = $out->fetch();

        // Invoice-level total: each matching INVOICE counted once. (Summing s.grand_total across the
        // join to sale_items — as this used to — multiplies every invoice by its number of lines.)
        $tot = $this->db->prepare("SELECT COALESCE(SUM(g.grand_total), 0) FROM (SELECT DISTINCT s.id, s.grand_total $base) g");
        $tot->execute($p);
        $totalSales = (float)$tot->fetchColumn();

        $in = $this->db->prepare(
            'SELECT
                COUNT(DISTINCT p.id) AS purchases,
                COALESCE(SUM(p.grand_total), 0) AS total_purchases,
                COALESCE(SUM(pi.unit_cost * pi.qty_units), 0) AS taxable_purchases,
                COALESCE(SUM(pi.cgst_amt), 0) AS input_cgst,
                COALESCE(SUM(pi.sgst_amt), 0) AS input_sgst,
                COALESCE(SUM(pi.igst_amt), 0) AS input_igst,
                COALESCE(SUM(pi.cgst_amt + pi.sgst_amt + pi.igst_amt), 0) AS input_tax_total,
                COALESCE(SUM(CASE WHEN pi.itc_status = "eligible" THEN pi.cgst_amt + pi.sgst_amt + pi.igst_amt ELSE 0 END), 0) AS eligible_itc,
                COALESCE(SUM(CASE WHEN pi.itc_status = "ineligible" THEN pi.cgst_amt + pi.sgst_amt + pi.igst_amt ELSE 0 END), 0) AS ineligible_itc,
                COALESCE(SUM(CASE WHEN pi.itc_status = "reversed" THEN pi.cgst_amt + pi.sgst_amt + pi.igst_amt ELSE 0 END), 0) AS reversed_itc,
                COALESCE(SUM(CASE WHEN pi.itc_status = "pending_review" THEN pi.cgst_amt + pi.sgst_amt + pi.igst_amt ELSE 0 END), 0) AS pending_review_itc,
                COALESCE(SUM(CASE WHEN pi.itc_status = "partially_eligible" THEN pi.cgst_amt + pi.sgst_amt + pi.igst_amt ELSE 0 END), 0) AS partially_eligible_itc
             FROM purchases p
             JOIN purchase_items pi ON pi.purchase_id = p.id
             WHERE p.pharmacy_id = :pid AND p.status = "completed"
               AND p.purchased_on >= :f AND p.purchased_on < :t'
        );
        $in->execute(['pid' => $pharmacyId, 'f' => $from, 't' => $toExclusive]);
        $i = $in->fetch();

        $eligibleItc = round((float)$i['eligible_itc'], 2);
        $outputTax = round((float)$o['output_tax_total'], 2);
        // Returns reverse the GST of the goods that came back: the position is on NET output tax.
        $cn = $this->creditNoteTotals($pharmacyId, $from, $toExclusive, $filters);
        $netOutputTax = round($outputTax - $cn['tax_amt'], 2);
        $netPosition = round($netOutputTax - $eligibleItc, 2);

        return [
            'total_sales' => round($totalSales, 2),
            'taxable_sales' => round((float)$o['taxable_sales'], 2),
            'invoices' => (int)$o['invoices'],
            'output_cgst' => round((float)$o['output_cgst'], 2),
            'output_sgst' => round((float)$o['output_sgst'], 2),
            'output_igst' => round((float)$o['output_igst'], 2),
            'output_tax_total' => $outputTax,

            // credit notes (sales returns) in the same period, and what is left after them
            'credit_notes' => $cn['credit_notes'], 'credit_note_value' => $cn['line_total'], 'credit_note_taxable' => $cn['taxable_value'],
            'credit_note_cgst' => $cn['cgst_amt'], 'credit_note_sgst' => $cn['sgst_amt'], 'credit_note_igst' => $cn['igst_amt'],
            'credit_note_tax_total' => $cn['tax_amt'],
            'net_taxable_sales' => round((float)$o['taxable_sales'] - $cn['taxable_value'], 2),
            'net_output_cgst' => round((float)$o['output_cgst'] - $cn['cgst_amt'], 2),
            'net_output_sgst' => round((float)$o['output_sgst'] - $cn['sgst_amt'], 2),
            'net_output_igst' => round((float)$o['output_igst'] - $cn['igst_amt'], 2),
            'net_output_tax_total' => $netOutputTax,

            'total_purchases' => round((float)$i['total_purchases'], 2),
            'taxable_purchases' => round((float)$i['taxable_purchases'], 2),
            'purchases' => (int)$i['purchases'],
            'input_cgst' => round((float)$i['input_cgst'], 2),
            'input_sgst' => round((float)$i['input_sgst'], 2),
            'input_igst' => round((float)$i['input_igst'], 2),
            'input_tax_total' => round((float)$i['input_tax_total'], 2),
            'eligible_itc' => $eligibleItc,
            'ineligible_itc' => round((float)$i['ineligible_itc'], 2),
            'reversed_itc' => round((float)$i['reversed_itc'], 2),
            'pending_review_itc' => round((float)$i['pending_review_itc'], 2),
            'partially_eligible_itc' => round((float)$i['partially_eligible_itc'], 2),

            // Deliberately named to make clear this is a calculation from
            // this platform's own records, not a filed return or a
            // guaranteed final government liability — see class docblock.
            'calculated_net_gst_position' => $netPosition,
        ];
    }

    // ------------------------------------------------------------------ output register

    private const OUTPUT_COLS =
        's.created_at, s.invoice_no, s.customer_name, s.customer_gst_number, s.place_of_supply_state_code,
         s.billing_type, s.payment_status, s.grand_total AS invoice_total,
         si.hsn_code, si.medicine_name, si.qty_units,
         (si.line_subtotal - si.discount_amt) AS taxable_value, si.gst_pct,
         si.cgst_amt, si.sgst_amt, si.igst_amt, si.gst_amt AS tax_amt, si.line_total';

    /** Output tax register — one row per sale line, paginated (server-side), same filters as everything else. */
    public function outputTaxRegister(int $pharmacyId, string $from, string $toExclusive, int $page = 1, int $perPage = 50, array $filters = [], ?int $knownTotal = null): array
    {
        [$base, $p] = $this->outputBase($pharmacyId, $from, $toExclusive, $filters);
        // $knownTotal: the caller already ran outputTotals() (which counts the same rows) — skip a second full COUNT over the join.
        if ($knownTotal !== null) {
            $total = $knownTotal;
        } else {
            $cnt = $this->db->prepare("SELECT COUNT(*) $base");
            $cnt->execute($p);
            $total = (int)$cnt->fetchColumn();
        }

        $perPage = max(1, min(500, $perPage));
        $pages = max(1, (int)ceil($total / $perPage));
        $page = max(1, min($pages, $page));
        $offset = ($page - 1) * $perPage;

        $stmt = $this->db->prepare('SELECT ' . self::OUTPUT_COLS . " $base ORDER BY s.created_at DESC, s.id DESC, si.id ASC LIMIT $perPage OFFSET $offset");
        $stmt->execute($p);

        return ['rows' => $stmt->fetchAll(), 'total' => $total, 'pages' => $pages, 'page' => $page];
    }

    /** Column totals for the WHOLE filtered set (not just the visible page) — what the register footer, PDF, CSV and XLSX all show. */
    public function outputTotals(int $pharmacyId, string $from, string $toExclusive, array $filters = []): array
    {
        [$base, $p] = $this->outputBase($pharmacyId, $from, $toExclusive, $filters);
        $stmt = $this->db->prepare(
            "SELECT COUNT(*) AS line_count, COUNT(DISTINCT s.id) AS invoices,
                    COALESCE(SUM(si.line_subtotal - si.discount_amt), 0) AS taxable_value,
                    COALESCE(SUM(si.cgst_amt), 0) AS cgst_amt, COALESCE(SUM(si.sgst_amt), 0) AS sgst_amt,
                    COALESCE(SUM(si.igst_amt), 0) AS igst_amt, COALESCE(SUM(si.gst_amt), 0) AS tax_amt,
                    COALESCE(SUM(si.line_total), 0) AS line_total
             $base"
        );
        $stmt->execute($p);
        $r = $stmt->fetch();
        foreach (['taxable_value', 'cgst_amt', 'sgst_amt', 'igst_amt', 'tax_amt', 'line_total'] as $k) $r[$k] = round((float)$r[$k], 2);
        $r['lines'] = (int)$r['line_count']; $r['invoices'] = (int)$r['invoices'];
        return $r;
    }

    /**
     * Stream every matching register row, in the same order the screen shows, with constant
     * memory (unbuffered cursor) — for CSV/XLSX/PDF export of sets far too large to load at once.
     * The connection can't run other queries until the generator is exhausted or closed.
     * @return \Generator<int,array>
     */
    public function streamOutputRows(int $pharmacyId, string $from, string $toExclusive, array $filters = []): \Generator
    {
        [$base, $p] = $this->outputBase($pharmacyId, $from, $toExclusive, $filters);
        $hadBuffered = null;
        try { $hadBuffered = $this->db->getAttribute(PDO::MYSQL_ATTR_USE_BUFFERED_QUERY); $this->db->setAttribute(PDO::MYSQL_ATTR_USE_BUFFERED_QUERY, false); } catch (\Throwable $e) { /* not MySQL: fine */ }
        $stmt = $this->db->prepare('SELECT ' . self::OUTPUT_COLS . " $base ORDER BY s.created_at DESC, s.id DESC, si.id ASC");
        try {
            $stmt->execute($p);
            while (($row = $stmt->fetch()) !== false) yield $row;
        } finally {
            $stmt->closeCursor();
            if ($hadBuffered !== null) { try { $this->db->setAttribute(PDO::MYSQL_ATTR_USE_BUFFERED_QUERY, $hadBuffered); } catch (\Throwable $e) {} }
        }
    }

    /** Input tax register — one row per purchase line, paginated. */
    public function inputTaxRegister(int $pharmacyId, string $from, string $toExclusive, int $page = 1, int $perPage = 50): array
    {
        $cnt = $this->db->prepare(
            'SELECT COUNT(*) FROM purchases p JOIN purchase_items pi ON pi.purchase_id = p.id
              WHERE p.pharmacy_id = :pid AND p.status = "completed" AND p.purchased_on >= :f AND p.purchased_on < :t'
        );
        $cnt->execute(['pid' => $pharmacyId, 'f' => $from, 't' => $toExclusive]);
        $total = (int)$cnt->fetchColumn();

        $perPage = max(1, min(500, $perPage));
        $pages = max(1, (int)ceil($total / $perPage));
        $page = max(1, min($pages, $page));
        $offset = ($page - 1) * $perPage;

        $stmt = $this->db->prepare(
            "SELECT p.purchased_on, p.supplier_invoice_no, p.supplier_gstin_snapshot, s.name AS supplier_name,
                    pi.id AS purchase_item_id, pi.hsn_code, pi.medicine_name, pi.qty_units, pi.pack_cost,
                    (pi.unit_cost * pi.qty_units) AS taxable_value, pi.gst_pct,
                    pi.cgst_amt, pi.sgst_amt, pi.igst_amt, pi.itc_status, pi.line_total
               FROM purchases p
               JOIN purchase_items pi ON pi.purchase_id = p.id
               LEFT JOIN suppliers s ON s.id = p.supplier_id AND s.pharmacy_id = p.pharmacy_id
              WHERE p.pharmacy_id = :pid AND p.status = 'completed' AND p.purchased_on >= :f AND p.purchased_on < :t
              ORDER BY p.purchased_on DESC, p.id DESC
              LIMIT $perPage OFFSET $offset"
        );
        $stmt->execute(['pid' => $pharmacyId, 'f' => $from, 't' => $toExclusive]);

        return ['rows' => $stmt->fetchAll(), 'total' => $total, 'pages' => $pages, 'page' => $page];
    }

    /** HSN summary — quantity + taxable value + tax, grouped by HSN code, for the sales side. */
    public function hsnSummary(int $pharmacyId, string $from, string $toExclusive, array $filters = []): array
    {
        [$base, $p] = $this->outputBase($pharmacyId, $from, $toExclusive, $filters);
        $stmt = $this->db->prepare(
            "SELECT COALESCE(NULLIF(si.hsn_code,''), '(not set)') AS hsn_code,
                    SUM(si.qty_units) AS qty,
                    COALESCE(SUM(si.line_subtotal - si.discount_amt), 0) AS taxable_value,
                    COALESCE(SUM(si.cgst_amt), 0) AS cgst,
                    COALESCE(SUM(si.sgst_amt), 0) AS sgst,
                    COALESCE(SUM(si.igst_amt), 0) AS igst,
                    COALESCE(SUM(si.gst_amt), 0) AS total_tax,
                    COALESCE(SUM(si.line_total), 0) AS total_value
               $base
              GROUP BY hsn_code ORDER BY total_value DESC"
        );
        $stmt->execute($p);
        $rows = $stmt->fetchAll();

        // net of returns: the same grouping over the credit-note lines, subtracted
        [$cb, $cp] = $this->creditBase($pharmacyId, $from, $toExclusive, $filters);
        $cs = $this->db->prepare(
            "SELECT COALESCE(NULLIF(ri.hsn_code,''), '(not set)') AS hsn_code, SUM(ri.qty_units) AS qty,
                    COALESCE(SUM(ri.line_subtotal - ri.discount_amt), 0) AS taxable_value,
                    COALESCE(SUM(ri.cgst_amt), 0) AS cgst, COALESCE(SUM(ri.sgst_amt), 0) AS sgst, COALESCE(SUM(ri.igst_amt), 0) AS igst,
                    COALESCE(SUM(ri.gst_amt), 0) AS total_tax, COALESCE(SUM(ri.refund_amt), 0) AS total_value
               $cb GROUP BY hsn_code"
        );
        $cs->execute($cp);
        $credit = $cs->fetchAll();
        return $credit ? $this->netOfCredit($rows, $credit, 'hsn_code', ['qty', 'taxable_value', 'cgst', 'sgst', 'igst', 'total_tax', 'total_value'], 'total_value') : $rows;
    }

    /** Tax-rate summary — taxable value + tax, grouped by the GST% actually charged at sale time. */
    public function taxRateSummary(int $pharmacyId, string $from, string $toExclusive, array $filters = []): array
    {
        [$base, $p] = $this->outputBase($pharmacyId, $from, $toExclusive, $filters);
        $stmt = $this->db->prepare(
            "SELECT si.gst_pct,
                    COALESCE(SUM(si.line_subtotal - si.discount_amt), 0) AS taxable_value,
                    COALESCE(SUM(si.cgst_amt), 0) AS cgst,
                    COALESCE(SUM(si.sgst_amt), 0) AS sgst,
                    COALESCE(SUM(si.igst_amt), 0) AS igst,
                    COALESCE(SUM(si.gst_amt), 0) AS total_tax
               $base
              GROUP BY si.gst_pct ORDER BY si.gst_pct"
        );
        $stmt->execute($p);
        $rows = $stmt->fetchAll();

        [$cb, $cp] = $this->creditBase($pharmacyId, $from, $toExclusive, $filters);
        $cs = $this->db->prepare(
            "SELECT ri.gst_pct, COALESCE(SUM(ri.line_subtotal - ri.discount_amt), 0) AS taxable_value,
                    COALESCE(SUM(ri.cgst_amt), 0) AS cgst, COALESCE(SUM(ri.sgst_amt), 0) AS sgst, COALESCE(SUM(ri.igst_amt), 0) AS igst,
                    COALESCE(SUM(ri.gst_amt), 0) AS total_tax
               $cb GROUP BY ri.gst_pct"
        );
        $cs->execute($cp);
        $credit = $cs->fetchAll();
        return $credit ? $this->netOfCredit($rows, $credit, 'gst_pct', ['taxable_value', 'cgst', 'sgst', 'igst', 'total_tax'], 'gst_pct') : $rows;
    }

    // ------------------------------------------------------------------ export datasets

    /**
     * A tab of the report as a neutral table for the exporters:
     *   ['title','columns'=>[['key','label','type'=>text|num|pct]], 'rows'=>iterable, 'totals'=>?assoc, 'count'=>int]
     * Built from the SAME queries as the on-screen tab, so an export can only ever equal the screen.
     */
    public function exportDataset(string $tab, int $pharmacyId, string $from, string $toExclusive, array $filters, string $sellerGstin = ''): array
    {
        $n = fn(string $k, string $l, string $t = 'num') => ['key' => $k, 'label' => $l, 'type' => $t];
        if ($tab === 'hsn') {
            $rows = $this->hsnSummary($pharmacyId, $from, $toExclusive, $filters);
            $t = ['hsn_code' => 'TOTAL'];
            foreach (['qty', 'taxable_value', 'cgst', 'sgst', 'igst', 'total_tax', 'total_value'] as $k) $t[$k] = round(array_sum(array_column($rows, $k)), 2);
            return ['title' => 'HSN Summary', 'count' => count($rows), 'rows' => $rows, 'totals' => $t, 'columns' => [
                $n('hsn_code', 'HSN', 'text'), $n('qty', 'Qty'), $n('taxable_value', 'Taxable value'), $n('cgst', 'CGST'), $n('sgst', 'SGST'), $n('igst', 'IGST'), $n('total_tax', 'Total tax'), $n('total_value', 'Total value')]];
        }
        if ($tab === 'rate') {
            $rows = $this->taxRateSummary($pharmacyId, $from, $toExclusive, $filters);
            $t = ['gst_pct' => 'TOTAL'];
            foreach (['taxable_value', 'cgst', 'sgst', 'igst', 'total_tax'] as $k) $t[$k] = round(array_sum(array_column($rows, $k)), 2);
            return ['title' => 'Tax Rate Summary', 'count' => count($rows), 'rows' => $rows, 'totals' => $t, 'columns' => [
                $n('gst_pct', 'GST rate %'), $n('taxable_value', 'Taxable value'), $n('cgst', 'CGST'), $n('sgst', 'SGST'), $n('igst', 'IGST'), $n('total_tax', 'Total tax')]];
        }
        if ($tab === 'credit') {
            $tot = $this->creditNoteTotals($pharmacyId, $from, $toExclusive, $filters);
            [$base, $p] = $this->creditBase($pharmacyId, $from, $toExclusive, $filters);
            $st = $this->db->prepare('SELECT ' . self::CREDIT_COLS . " $base ORDER BY r.created_at DESC, r.id DESC, ri.id ASC");
            $st->execute($p);
            $rows = array_map(function ($r) use ($sellerGstin) { $r['date'] = substr($r['created_at'], 0, 10); $r['seller_gstin'] = $sellerGstin; return $r; }, $st->fetchAll());
            $t = ['return_no' => 'TOTAL', 'taxable_value' => $tot['taxable_value'], 'cgst_amt' => $tot['cgst_amt'], 'sgst_amt' => $tot['sgst_amt'],
                  'igst_amt' => $tot['igst_amt'], 'tax_amt' => $tot['tax_amt'], 'line_total' => $tot['line_total']];
            return ['title' => 'Credit Note Register', 'count' => count($rows), 'rows' => $rows, 'totals' => $t, 'columns' => [
                $n('date', 'Date', 'text'), $n('return_no', 'Credit note', 'text'), $n('against_invoice', 'Against invoice', 'text'), $n('billing_type', 'Type', 'text'),
                $n('customer_name', 'Customer', 'text'), $n('customer_gst_number', 'Customer GSTIN', 'text'), $n('seller_gstin', 'Seller GSTIN', 'text'),
                $n('hsn_code', 'HSN', 'text'), $n('medicine_name', 'Item', 'text'), $n('qty_units', 'Qty'), $n('taxable_value', 'Taxable value'), $n('gst_pct', 'GST %'),
                $n('cgst_amt', 'CGST'), $n('sgst_amt', 'SGST'), $n('igst_amt', 'IGST'), $n('tax_amt', 'Total tax'), $n('line_total', 'Credit value')]];
        }
        // default: the output tax register (sales invoices; credit notes have their own register)
        $tot = $this->outputTotals($pharmacyId, $from, $toExclusive, $filters);
        $gen = (function () use ($pharmacyId, $from, $toExclusive, $filters, $sellerGstin) {
            foreach ($this->streamOutputRows($pharmacyId, $from, $toExclusive, $filters) as $r) {
                $r['date'] = substr($r['created_at'], 0, 10);
                $r['seller_gstin'] = $sellerGstin;
                yield $r;
            }
        })();
        $t = ['invoice_no' => 'TOTAL', 'taxable_value' => $tot['taxable_value'], 'cgst_amt' => $tot['cgst_amt'], 'sgst_amt' => $tot['sgst_amt'],
              'igst_amt' => $tot['igst_amt'], 'tax_amt' => $tot['tax_amt'], 'line_total' => $tot['line_total']];
        return ['title' => 'Output Tax Register', 'count' => $tot['lines'], 'rows' => $gen, 'totals' => $t, 'columns' => [
            $n('date', 'Date', 'text'), $n('invoice_no', 'Invoice', 'text'), $n('billing_type', 'Type', 'text'), $n('customer_name', 'Customer', 'text'),
            $n('customer_gst_number', 'Customer GSTIN', 'text'), $n('seller_gstin', 'Seller GSTIN', 'text'), $n('hsn_code', 'HSN', 'text'), $n('medicine_name', 'Item', 'text'),
            $n('taxable_value', 'Taxable value'), $n('gst_pct', 'GST %'), $n('cgst_amt', 'CGST'), $n('sgst_amt', 'SGST'), $n('igst_amt', 'IGST'), $n('tax_amt', 'Total tax'),
            $n('line_total', 'Line total'), $n('invoice_total', 'Invoice total'), $n('payment_status', 'Payment', 'text')]];
    }
}
