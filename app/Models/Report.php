<?php
namespace App\Models;

use PDO;

/**
 * Sales reporting. All aggregates are tenant-scoped.
 *
 * Date handling is kept portable: we group on substrings of the stored
 * 'Y-m-d H:i:s' created_at, which works identically on MySQL and SQLite
 * (no engine-specific date functions needed).
 *   daily  -> substr(created_at,1,10)  = 'YYYY-MM-DD'
 *   month  -> substr(created_at,1,7)   = 'YYYY-MM'
 *
 * WHERE clauses filter on created_at directly with a plain range
 * (>= start AND < endExclusive) rather than wrapping the column in
 * substr()/DATE() — a function on the indexed column defeats the
 * (pharmacy_id, created_at) index (idx_sales_pharmacy_created) and
 * forces a full per-pharmacy scan. A lexicographic range on the raw
 * 'Y-m-d H:i:s' string is exactly equivalent to the substring-equality
 * check (same character prefix), on MySQL and SQLite alike, so results
 * are identical — only the plan changes. GROUP BY still buckets on the
 * substring, which only runs over the already-narrowed row set.
 *
 * RETURNS: every revenue / GST / discount / profit figure is NET of credit notes (sales returns,
 * App\Models\SaleReturn), counted on the day the return happened — a return never leaves phantom
 * revenue, and the original invoice is never rewritten. Results carry two extra keys, `returns` (how
 * many credit notes) and `returned` (their value), so the UI can show the gross story as well.
 * For profit, the cost of goods is reversed only for returned stock that went back on the shelf
 * (a discarded return is a genuine loss: the cost stays in, the revenue goes out).
 */
class Report
{
    public function __construct(private PDO $db) {}

    /** Exclusive upper bound for a 'YYYY-MM-DD' date, e.g. '2026-06-16' -> '2026-06-17'. */
    private function nextDay(string $date): string
    {
        return date('Y-m-d', strtotime($date . ' +1 day'));
    }

    /** Exclusive upper bound for a 'YYYY-MM' month, e.g. '2026-06' -> '2026-07'. */
    private function nextMonth(string $month): string
    {
        return date('Y-m', strtotime($month . '-01 +1 month'));
    }

    /** Credit notes in [$from, $toEx) (either bound may be null): count + value + GST + discount. */
    private function returnTotals(int $pid, ?string $from, ?string $toEx): array
    {
        $sql = 'SELECT COUNT(*) AS n, COALESCE(SUM(refund_total),0) AS refund, COALESCE(SUM(gst_total),0) AS gst, COALESCE(SUM(discount_total),0) AS discount
                  FROM sale_returns WHERE pharmacy_id = :pid';
        $p = ['pid' => $pid];
        if ($from !== null) { $sql .= ' AND created_at >= :f'; $p['f'] = $from; }
        if ($toEx !== null) { $sql .= ' AND created_at < :t'; $p['t'] = $toEx; }
        $st = $this->db->prepare($sql);
        $st->execute($p);
        return $st->fetch();
    }

    /** Sales totals row minus that period's returns (same keys, plus returns / returned). */
    private function netTotals(array $row, array $ret): array
    {
        $row['revenue']  = round((float)$row['revenue'] - (float)$ret['refund'], 2);
        $row['gst']      = round((float)$row['gst'] - (float)$ret['gst'], 2);
        $row['discount'] = round((float)$row['discount'] - (float)$ret['discount'], 2);
        $row['returns']  = (int)$ret['n'];
        $row['returned'] = round((float)$ret['refund'], 2);
        return $row;
    }

    /** Merge per-bucket (day / month) returns into a sales series; a bucket with only returns still appears. */
    private function netSeries(array $rows, array $returns, string $bucket): array
    {
        $by = [];
        foreach ($rows as $r) $by[$r[$bucket]] = $r;
        foreach ($returns as $r) {
            $k = $r[$bucket];
            $by[$k] ??= [$bucket => $k, 'invoices' => 0, 'revenue' => 0, 'gst' => 0];
            $by[$k]['revenue'] = round((float)$by[$k]['revenue'] - (float)$r['refund'], 2);
            $by[$k]['gst'] = round((float)$by[$k]['gst'] - (float)$r['gst'], 2);
            $by[$k]['returns'] = (int)$r['n'];
        }
        ksort($by);
        return array_values($by);
    }

    /** Profit-side effect of returns in a range: revenue (ex-GST), cost reversed, GST, discount. */
    private function returnProfitTotals(int $pid, ?string $from, ?string $toEx): array
    {
        $sql = 'SELECT COALESCE(SUM(ri.line_subtotal - ri.discount_amt), 0) AS net_sales,
                       COALESCE(SUM(CASE WHEN ri.stock_action = "restock"
                                         THEN ri.unit_cost * ri.qty_units * si.qty_units / GREATEST(1, si.qty_units + si.free_qty_units) ELSE 0 END), 0) AS cogs,
                       COALESCE(SUM(ri.gst_amt), 0) AS gst, COALESCE(SUM(ri.discount_amt), 0) AS discounts
                  FROM sale_return_items ri
                  JOIN sale_returns r ON r.id = ri.return_id
                  LEFT JOIN sale_items si ON si.id = ri.sale_item_id
                 WHERE r.pharmacy_id = :pid';
        $p = ['pid' => $pid];
        if ($from !== null) { $sql .= ' AND r.created_at >= :f'; $p['f'] = $from; }
        if ($toEx !== null) { $sql .= ' AND r.created_at < :t'; $p['t'] = $toEx; }
        $st = $this->db->prepare($sql);
        $st->execute($p);
        return $st->fetch();
    }

    /**
     * Money still owed on completed invoices (distributor credit / part payments): how many invoices, how much, and how much
     * of it is past its due date. Uses idx_sales_pharm_paystatus (pharmacy, payment_status, due_date).
     * @return array{count:int,amount:float,overdue_count:int,overdue_amount:float}
     */
    public function receivables(int $pharmacyId): array
    {
        $stmt = $this->db->prepare(
            'SELECT COUNT(*) AS n, COALESCE(SUM(balance_due),0) AS amt,
                    COALESCE(SUM(due_date IS NOT NULL AND due_date < CURDATE()),0) AS od_n,
                    COALESCE(SUM(CASE WHEN due_date IS NOT NULL AND due_date < CURDATE() THEN balance_due ELSE 0 END),0) AS od_amt
               FROM sales
              WHERE pharmacy_id = :pid AND payment_status IN ("partial","unpaid") AND status = "completed" AND balance_due > 0'
        );
        $stmt->execute(['pid' => $pharmacyId]);
        $r = $stmt->fetch();
        return ['count' => (int)$r['n'], 'amount' => round((float)$r['amt'], 2), 'overdue_count' => (int)$r['od_n'], 'overdue_amount' => round((float)$r['od_amt'], 2)];
    }

    /** Totals for a single day (defaults to today). */
    public function dayTotals(int $pharmacyId, string $date): array
    {
        $stmt = $this->db->prepare(
            'SELECT
                COUNT(*)                       AS invoices,
                COALESCE(SUM(grand_total),0)   AS revenue,
                COALESCE(SUM(gst_total),0)     AS gst,
                COALESCE(SUM(discount_total),0) AS discount
             FROM sales
             WHERE pharmacy_id = :pid AND status = "completed"
               AND created_at >= :d AND created_at < :d_end'
        );
        $stmt->execute(['pid' => $pharmacyId, 'd' => $date, 'd_end' => $this->nextDay($date)]);
        return $this->netTotals($stmt->fetch(), $this->returnTotals($pharmacyId, $date, $this->nextDay($date)));
    }

    /** All-time totals (no date bound) — same shape as dayTotals()/monthTotals(). */
    public function allTimeTotals(int $pharmacyId): array
    {
        $stmt = $this->db->prepare(
            'SELECT
                COUNT(*)                       AS invoices,
                COALESCE(SUM(grand_total),0)   AS revenue,
                COALESCE(SUM(gst_total),0)     AS gst,
                COALESCE(SUM(discount_total),0) AS discount
             FROM sales
             WHERE pharmacy_id = :pid AND status = "completed"'
        );
        $stmt->execute(['pid' => $pharmacyId]);
        return $this->netTotals($stmt->fetch(), $this->returnTotals($pharmacyId, null, null));
    }

    /** Per-day series across a date range (inclusive). */
    public function dailySeries(int $pharmacyId, string $from, string $to): array
    {
        $stmt = $this->db->prepare(
            'SELECT substr(created_at,1,10) AS day,
                    COUNT(*) AS invoices,
                    COALESCE(SUM(grand_total),0) AS revenue,
                    COALESCE(SUM(gst_total),0)   AS gst
             FROM sales
             WHERE pharmacy_id = :pid AND status = "completed"
               AND created_at >= :f AND created_at < :t_end
             GROUP BY day ORDER BY day'
        );
        $stmt->execute(['pid' => $pharmacyId, 'f' => $from, 't_end' => $this->nextDay($to)]);
        $rows = $stmt->fetchAll();
        $rs = $this->db->prepare(
            'SELECT substr(created_at,1,10) AS day, COUNT(*) AS n, COALESCE(SUM(refund_total),0) AS refund, COALESCE(SUM(gst_total),0) AS gst
               FROM sale_returns WHERE pharmacy_id = :pid AND created_at >= :f AND created_at < :t_end GROUP BY day'
        );
        $rs->execute(['pid' => $pharmacyId, 'f' => $from, 't_end' => $this->nextDay($to)]);
        return $this->netSeries($rows, $rs->fetchAll(), 'day');
    }

    /** Totals for a single month, e.g. '2026-06'. */
    public function monthTotals(int $pharmacyId, string $month): array
    {
        $stmt = $this->db->prepare(
            'SELECT
                COUNT(*)                        AS invoices,
                COALESCE(SUM(grand_total),0)    AS revenue,
                COALESCE(SUM(gst_total),0)      AS gst,
                COALESCE(SUM(discount_total),0) AS discount
             FROM sales
             WHERE pharmacy_id = :pid AND status = "completed"
               AND created_at >= :m AND created_at < :m_end'
        );
        $stmt->execute(['pid' => $pharmacyId, 'm' => $month . '-01', 'm_end' => $this->nextMonth($month) . '-01']);
        return $this->netTotals($stmt->fetch(), $this->returnTotals($pharmacyId, $month . '-01', $this->nextMonth($month) . '-01'));
    }

    /** Per-month series for a given year, e.g. '2026'. */
    public function monthlySeries(int $pharmacyId, string $year): array
    {
        $stmt = $this->db->prepare(
            'SELECT substr(created_at,1,7) AS month,
                    COUNT(*) AS invoices,
                    COALESCE(SUM(grand_total),0) AS revenue,
                    COALESCE(SUM(gst_total),0)   AS gst
             FROM sales
             WHERE pharmacy_id = :pid AND status = "completed"
               AND created_at >= :y AND created_at < :y_end
             GROUP BY month ORDER BY month'
        );
        $stmt->execute(['pid' => $pharmacyId, 'y' => $year . '-01-01', 'y_end' => ((int)$year + 1) . '-01-01']);
        $rows = $stmt->fetchAll();
        $rs = $this->db->prepare(
            'SELECT substr(created_at,1,7) AS month, COUNT(*) AS n, COALESCE(SUM(refund_total),0) AS refund, COALESCE(SUM(gst_total),0) AS gst
               FROM sale_returns WHERE pharmacy_id = :pid AND created_at >= :y AND created_at < :y_end GROUP BY month'
        );
        $rs->execute(['pid' => $pharmacyId, 'y' => $year . '-01-01', 'y_end' => ((int)$year + 1) . '-01-01']);
        return $this->netSeries($rows, $rs->fetchAll(), 'month');
    }

    /**
     * Profit & Loss for a date range (inclusive).
     *
     * Profit is computed on the NET sale value (after discount, EXCLUDING
     * GST, since GST is collected on behalf of the government and is not
     * income). Cost is the unit_cost captured on each sale line at the
     * time of sale.
     *
     *   net_sales   = SUM(line_subtotal - discount_amt)      [ex-GST]
     *   cost_of_goods = SUM(unit_cost * qty_units)
     *   gross_profit  = net_sales - cost_of_goods
     */
    public function profitLoss(int $pharmacyId, string $from, string $to): array
    {
        $stmt = $this->db->prepare(
            'SELECT
                COALESCE(SUM(si.line_subtotal - si.discount_amt), 0) AS net_sales,
                COALESCE(SUM(si.unit_cost * si.qty_units), 0)        AS cost_of_goods,
                COALESCE(SUM(si.gst_amt), 0)                          AS gst_collected,
                COALESCE(SUM(si.discount_amt), 0)                     AS discounts,
                COUNT(DISTINCT s.id)                                  AS invoices
             FROM sale_items si
             JOIN sales s ON s.id = si.sale_id
             WHERE s.pharmacy_id = :pid AND s.status = "completed"
               AND s.created_at >= :f AND s.created_at < :t_end'
        );
        $stmt->execute(['pid' => $pharmacyId, 'f' => $from, 't_end' => $this->nextDay($to)]);
        $row = $stmt->fetch();
        $rp = $this->returnProfitTotals($pharmacyId, $from, $this->nextDay($to));
        $row['net_sales'] = (float)$row['net_sales'] - (float)$rp['net_sales'];
        $row['cost_of_goods'] = (float)$row['cost_of_goods'] - (float)$rp['cogs'];
        $row['gst_collected'] = (float)$row['gst_collected'] - (float)$rp['gst'];
        $row['discounts'] = (float)$row['discounts'] - (float)$rp['discounts'];

        $net  = (float)$row['net_sales'];
        $cogs = (float)$row['cost_of_goods'];
        $gross = $net - $cogs;
        $margin = $net > 0 ? ($gross / $net) * 100 : 0.0;

        return [
            'net_sales'      => round($net, 2),
            'cost_of_goods'  => round($cogs, 2),
            'gross_profit'   => round($gross, 2),
            'margin_pct'     => round($margin, 2),
            'gst_collected'  => round((float)$row['gst_collected'], 2),
            'discounts'      => round((float)$row['discounts'], 2),
            'invoices'       => (int)$row['invoices'],
        ];
    }

    /** All-time profit & loss (no date bound) — same logic as profitLoss(), for a "Total profit" KPI. */
    public function allTimeProfitLoss(int $pharmacyId): array
    {
        $stmt = $this->db->prepare(
            'SELECT
                COALESCE(SUM(si.line_subtotal - si.discount_amt), 0) AS net_sales,
                COALESCE(SUM(si.unit_cost * si.qty_units), 0)        AS cost_of_goods
             FROM sale_items si
             JOIN sales s ON s.id = si.sale_id
             WHERE s.pharmacy_id = :pid AND s.status = "completed"'
        );
        $stmt->execute(['pid' => $pharmacyId]);
        $row = $stmt->fetch();
        $rp = $this->returnProfitTotals($pharmacyId, null, null);

        $net  = (float)$row['net_sales'] - (float)$rp['net_sales'];
        $cogs = (float)$row['cost_of_goods'] - (float)$rp['cogs'];

        return [
            'net_sales'     => round($net, 2),
            'cost_of_goods' => round($cogs, 2),
            'gross_profit'  => round($net - $cogs, 2),
        ];
    }

    /**
     * Top medicines by gross profit in a range. Useful for "what actually
     * makes money" — high revenue isn't always high margin.
     */
    public function topByProfit(int $pharmacyId, string $from, string $to, int $limit = 10): array
    {
        // With returns in the period the ranking can change, so read a wider slice before netting and cutting to $limit.
        $fetchLimit = $this->returnTotals($pharmacyId, $from, $this->nextDay($to))['n'] > 0 ? 1000 : $limit;
        $stmt = $this->db->prepare(
            'SELECT si.medicine_name,
                    SUM(si.qty_units) AS units_sold,
                    COALESCE(SUM(si.line_subtotal - si.discount_amt), 0) AS net_sales,
                    COALESCE(SUM(si.unit_cost * si.qty_units), 0) AS cost,
                    COALESCE(SUM(si.line_subtotal - si.discount_amt) - SUM(si.unit_cost * si.qty_units), 0) AS profit
             FROM sale_items si
             JOIN sales s ON s.id = si.sale_id
             WHERE s.pharmacy_id = :pid AND s.status = "completed"
               AND s.created_at >= :f AND s.created_at < :t_end
             GROUP BY si.medicine_name
             ORDER BY profit DESC
             LIMIT ' . (int)$fetchLimit
        );
        $stmt->execute(['pid' => $pharmacyId, 'f' => $from, 't_end' => $this->nextDay($to)]);
        $rows = $stmt->fetchAll();

        // net of returns, per medicine
        $rs = $this->db->prepare(
            'SELECT ri.medicine_name, SUM(ri.qty_units) AS units,
                    COALESCE(SUM(ri.line_subtotal - ri.discount_amt), 0) AS net_sales,
                    COALESCE(SUM(CASE WHEN ri.stock_action = "restock"
                                      THEN ri.unit_cost * ri.qty_units * si.qty_units / GREATEST(1, si.qty_units + si.free_qty_units) ELSE 0 END), 0) AS cost
               FROM sale_return_items ri JOIN sale_returns r ON r.id = ri.return_id LEFT JOIN sale_items si ON si.id = ri.sale_item_id
              WHERE r.pharmacy_id = :pid AND r.created_at >= :f AND r.created_at < :t_end GROUP BY ri.medicine_name'
        );
        $rs->execute(['pid' => $pharmacyId, 'f' => $from, 't_end' => $this->nextDay($to)]);
        $ret = $rs->fetchAll();
        if (!$ret) return $rows;
        $by = [];
        foreach ($rows as $r) $by[$r['medicine_name']] = $r;
        foreach ($ret as $r) {
            $k = $r['medicine_name'];
            $by[$k] ??= ['medicine_name' => $k, 'units_sold' => 0, 'net_sales' => 0, 'cost' => 0, 'profit' => 0];
            $by[$k]['units_sold'] = (int)$by[$k]['units_sold'] - (int)$r['units'];
            $by[$k]['net_sales'] = round((float)$by[$k]['net_sales'] - (float)$r['net_sales'], 2);
            $by[$k]['cost'] = round((float)$by[$k]['cost'] - (float)$r['cost'], 2);
            $by[$k]['profit'] = round((float)$by[$k]['net_sales'] - (float)$by[$k]['cost'], 2);
        }
        $out = array_values($by);
        usort($out, fn($a, $b) => (float)$b['profit'] <=> (float)$a['profit']);
        return array_slice($out, 0, max(1, $limit));
    }
}
