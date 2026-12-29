<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use App\Core\Money;

final class ReportService
{
    /** @return array{from: string, to: string} */
    public static function normalizeRange(?string $from, ?string $to): array
    {
        $validDate = fn(?string $d): bool => is_string($d) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $d) === 1;
        return [
            'from' => $validDate($from) ? $from : date('Y-m-01'),
            'to' => $validDate($to) ? $to : date('Y-m-d'),
        ];
    }

    /** @return array<string, mixed> */
    public static function salesReport(string $period, string $from, string $to): array
    {
        $dateExpr = Database::dateOnly('created_at');
        $groupExpr = match ($period) {
            'weekly' => Database::dateFormatWeek('created_at'),
            'monthly' => Database::dateFormatMonth('created_at'),
            'yearly' => Database::dateFormatYear('created_at'),
            default => $dateExpr,
        };

        $rows = Database::fetchAll(
            "SELECT {$groupExpr} AS label,
                    COUNT(*) AS bills,
                    COALESCE(SUM(subtotal), 0) AS subtotal,
                    COALESCE(SUM(discount_amount), 0) AS discounts,
                    COALESCE(SUM(tax_amount), 0) AS taxes,
                    COALESCE(SUM(grand_total), 0) AS total_sales
             FROM invoices
             WHERE status = 'completed' AND {$dateExpr} BETWEEN ? AND ?
             GROUP BY {$groupExpr}
             ORDER BY label ASC",
            [$from, $to]
        );

        $sumSales = 0.0;
        $sumBills = 0;
        $sumDisc = 0.0;
        $sumTax = 0.0;
        foreach ($rows as &$r) {
            $r['bills'] = (int) $r['bills'];
            $r['subtotal'] = Money::round2((float) $r['subtotal']);
            $r['discounts'] = Money::round2((float) $r['discounts']);
            $r['taxes'] = Money::round2((float) $r['taxes']);
            $r['total_sales'] = Money::round2((float) $r['total_sales']);
            $sumSales += $r['total_sales'];
            $sumBills += $r['bills'];
            $sumDisc += $r['discounts'];
            $sumTax += $r['taxes'];
        }

        return [
            'period' => $period,
            'from' => $from,
            'to' => $to,
            'rows' => $rows,
            'summary' => [
                'total_sales' => Money::round2($sumSales),
                'total_bills' => $sumBills,
                'total_discounts' => Money::round2($sumDisc),
                'total_taxes' => Money::round2($sumTax),
                'average_bill' => $sumBills > 0 ? Money::round2($sumSales / $sumBills) : 0.0,
            ],
        ];
    }

    /** @return array<string, mixed> */
    public static function productReport(string $from, string $to): array
    {
        $dateExpr = Database::dateOnly('i.created_at');
        $rows = Database::fetchAll(
            "SELECT ii.sku_snapshot AS sku, ii.product_name_snapshot AS product_name, ii.unit_snapshot AS unit,
                    SUM(ii.quantity) AS quantity_sold,
                    SUM(ii.line_total) AS revenue,
                    SUM(ii.quantity * ii.purchase_cost) AS cost_total,
                    SUM(ii.line_total - (ii.quantity * ii.purchase_cost)) AS gross_profit
             FROM invoice_items ii
             INNER JOIN invoices i ON i.id = ii.invoice_id
             WHERE i.status = 'completed' AND {$dateExpr} BETWEEN ? AND ?
             GROUP BY ii.product_id, ii.sku_snapshot, ii.product_name_snapshot, ii.unit_snapshot
             ORDER BY revenue DESC",
            [$from, $to]
        );
        foreach ($rows as &$r) {
            $r['quantity_sold'] = round((float) $r['quantity_sold'], 3);
            $r['revenue'] = Money::round2((float) $r['revenue']);
            $r['cost_total'] = Money::round2((float) $r['cost_total']);
            $r['gross_profit'] = Money::round2((float) $r['gross_profit']);
        }
        return ['from' => $from, 'to' => $to, 'rows' => $rows];
    }

    /** @return array<string, mixed> */
    public static function categoryReport(string $from, string $to): array
    {
        $dateExpr = Database::dateOnly('i.created_at');
        $rows = Database::fetchAll(
            "SELECT c.name AS category_name,
                    SUM(ii.quantity) AS quantity_sold,
                    SUM(ii.line_total) AS revenue,
                    SUM(ii.line_total - (ii.quantity * ii.purchase_cost)) AS gross_profit
             FROM invoice_items ii
             INNER JOIN invoices i ON i.id = ii.invoice_id
             INNER JOIN products p ON p.id = ii.product_id
             INNER JOIN categories c ON c.id = p.category_id
             WHERE i.status = 'completed' AND {$dateExpr} BETWEEN ? AND ?
             GROUP BY c.id, c.name
             ORDER BY revenue DESC",
            [$from, $to]
        );
        foreach ($rows as &$r) {
            $r['quantity_sold'] = round((float) $r['quantity_sold'], 3);
            $r['revenue'] = Money::round2((float) $r['revenue']);
            $r['gross_profit'] = Money::round2((float) $r['gross_profit']);
        }
        return ['from' => $from, 'to' => $to, 'rows' => $rows];
    }

    /** @return array<string, mixed> */
    public static function paymentReport(string $from, string $to): array
    {
        $dateExpr = Database::dateOnly('created_at');
        $rows = Database::fetchAll(
            "SELECT payment_method AS method, COUNT(*) AS bills, COALESCE(SUM(grand_total), 0) AS total_amount
             FROM invoices
             WHERE status = 'completed' AND {$dateExpr} BETWEEN ? AND ?
             GROUP BY payment_method
             ORDER BY total_amount DESC",
            [$from, $to]
        );
        foreach ($rows as &$r) {
            $r['bills'] = (int) $r['bills'];
            $r['total_amount'] = Money::round2((float) $r['total_amount']);
        }
        return ['from' => $from, 'to' => $to, 'rows' => $rows];
    }

    /** @return array<string, mixed> */
    public static function discountReport(string $from, string $to): array
    {
        $dateExpr = Database::dateOnly('i.created_at');
        $rows = Database::fetchAll(
            "SELECT i.invoice_number, i.created_at, i.customer_name, i.subtotal, i.discount_type, i.discount_value, i.discount_amount, i.grand_total, u.full_name AS cashier_name
             FROM invoices i
             INNER JOIN users u ON u.id = i.cashier_id
             WHERE i.status = 'completed' AND i.discount_amount > 0 AND {$dateExpr} BETWEEN ? AND ?
             ORDER BY i.created_at DESC",
            [$from, $to]
        );
        $sum = 0.0;
        foreach ($rows as &$r) {
            $r['subtotal'] = Money::round2((float) $r['subtotal']);
            $r['discount_amount'] = Money::round2((float) $r['discount_amount']);
            $r['grand_total'] = Money::round2((float) $r['grand_total']);
            $sum += $r['discount_amount'];
        }
        return ['from' => $from, 'to' => $to, 'total_discounts' => Money::round2($sum), 'rows' => $rows];
    }

    /** @return array<string, mixed> */
    public static function expenseReport(string $from, string $to): array
    {
        $byCategory = Database::fetchAll(
            'SELECT ec.name AS category_name, COUNT(e.id) AS entries, COALESCE(SUM(e.amount), 0) AS total_amount
             FROM expenses e
             INNER JOIN expense_categories ec ON ec.id = e.expense_category_id
             WHERE e.deleted_at IS NULL AND e.expense_date BETWEEN ? AND ?
             GROUP BY ec.id, ec.name
             ORDER BY total_amount DESC',
            [$from, $to]
        );
        $items = Database::fetchAll(
            'SELECT e.expense_date, ec.name AS category_name, e.name, e.amount, e.description
             FROM expenses e
             INNER JOIN expense_categories ec ON ec.id = e.expense_category_id
             WHERE e.deleted_at IS NULL AND e.expense_date BETWEEN ? AND ?
             ORDER BY e.expense_date DESC',
            [$from, $to]
        );
        $total = 0.0;
        foreach ($byCategory as &$c) {
            $c['entries'] = (int) $c['entries'];
            $c['total_amount'] = Money::round2((float) $c['total_amount']);
            $total += $c['total_amount'];
        }
        foreach ($items as &$it) {
            $it['amount'] = Money::round2((float) $it['amount']);
        }
        return ['from' => $from, 'to' => $to, 'total_expenses' => Money::round2($total), 'by_category' => $byCategory, 'rows' => $items];
    }

    /** @return array<string, mixed> */
    public static function profitReport(string $from, string $to): array
    {
        $dateExpr = Database::dateOnly('created_at');
        $sales = Database::fetchOne(
            "SELECT COUNT(*) AS bills,
                    COALESCE(SUM(subtotal), 0) AS gross_sales,
                    COALESCE(SUM(discount_amount), 0) AS discounts,
                    COALESCE(SUM(tax_amount), 0) AS taxes,
                    COALESCE(SUM(grand_total), 0) AS total_collected,
                    COALESCE(SUM(subtotal - discount_amount), 0) AS net_revenue
             FROM invoices
             WHERE status = 'completed' AND {$dateExpr} BETWEEN ? AND ?",
            [$from, $to]
        );

        $cogs = (float) Database::fetchColumn(
            "SELECT COALESCE(SUM(ii.quantity * ii.purchase_cost), 0)
             FROM invoice_items ii
             INNER JOIN invoices i ON i.id = ii.invoice_id
             WHERE i.status = 'completed' AND " . Database::dateOnly('i.created_at') . ' BETWEEN ? AND ?',
            [$from, $to]
        );

        $expenses = (float) Database::fetchColumn(
            'SELECT COALESCE(SUM(amount), 0) FROM expenses WHERE deleted_at IS NULL AND expense_date BETWEEN ? AND ?',
            [$from, $to]
        );

        $netRevenue = Money::round2((float) ($sales['net_revenue'] ?? 0));
        $cogs = Money::round2($cogs);
        $expenses = Money::round2($expenses);
        $grossProfit = Money::round2($netRevenue - $cogs);
        $netProfit = Money::round2($grossProfit - $expenses);
        $marginPct = $netRevenue > 0 ? round(($netProfit / $netRevenue) * 100, 2) : 0.0;

        return [
            'from' => $from,
            'to' => $to,
            'bills' => (int) ($sales['bills'] ?? 0),
            'gross_sales' => Money::round2((float) ($sales['gross_sales'] ?? 0)),
            'discounts' => Money::round2((float) ($sales['discounts'] ?? 0)),
            'taxes' => Money::round2((float) ($sales['taxes'] ?? 0)),
            'total_collected' => Money::round2((float) ($sales['total_collected'] ?? 0)),
            'net_revenue' => $netRevenue,
            'cogs' => $cogs,
            'gross_profit' => $grossProfit,
            'expenses' => $expenses,
            'estimated_net_profit' => $netProfit,
            'net_margin_percent' => $marginPct,
        ];
    }
}
