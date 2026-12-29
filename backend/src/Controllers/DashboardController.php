<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Database;
use App\Core\Money;
use App\Core\Request;
use App\Core\Response;

final class DashboardController
{
    public static function overview(Request $request): void
    {
        $today = date('Y-m-d');
        $monthStart = date('Y-m-01');
        $dateExpr = Database::dateOnly('created_at');

        // Today's sales & bills
        $todayStats = Database::fetchOne(
            "SELECT COALESCE(SUM(grand_total), 0) AS sales,
                    COUNT(*) AS bills,
                    COALESCE(SUM(discount_amount), 0) AS discounts,
                    COALESCE(SUM(tax_amount), 0) AS taxes
             FROM invoices
             WHERE status = 'completed' AND {$dateExpr} = ?",
            [$today]
        );

        // Monthly sales & bills
        $monthStats = Database::fetchOne(
            "SELECT COALESCE(SUM(grand_total), 0) AS sales,
                    COUNT(*) AS bills,
                    COALESCE(SUM(subtotal - discount_amount), 0) AS net_revenue
             FROM invoices
             WHERE status = 'completed' AND {$dateExpr} >= ?",
            [$monthStart]
        );

        // Monthly COGS (from historical invoice_items purchase_cost snapshot)
        $cogsRow = Database::fetchOne(
            "SELECT COALESCE(SUM(ii.quantity * ii.purchase_cost), 0) AS cogs
             FROM invoice_items ii
             INNER JOIN invoices i ON i.id = ii.invoice_id
             WHERE i.status = 'completed' AND " . Database::dateOnly('i.created_at') . ' >= ?',
            [$monthStart]
        );

        // Expenses (total all-time and monthly)
        $monthExp = (float) Database::fetchColumn(
            'SELECT COALESCE(SUM(amount), 0) FROM expenses WHERE deleted_at IS NULL AND expense_date >= ?',
            [$monthStart]
        );
        $totalExp = (float) Database::fetchColumn(
            'SELECT COALESCE(SUM(amount), 0) FROM expenses WHERE deleted_at IS NULL'
        );

        // Product & stock counts
        $productCounts = Database::fetchOne(
            "SELECT COUNT(*) AS total,
                    SUM(CASE WHEN COALESCE(inv.available_quantity, 0) <= 0 THEN 1 ELSE 0 END) AS out_of_stock,
                    SUM(CASE WHEN COALESCE(inv.available_quantity, 0) > 0 AND COALESCE(inv.available_quantity, 0) <= p.min_stock_level THEN 1 ELSE 0 END) AS low_stock
             FROM products p
             LEFT JOIN inventory inv ON inv.product_id = p.id
             WHERE p.deleted_at IS NULL"
        );

        // Alert product lists
        $lowStockItems = Database::fetchAll(
            "SELECT p.id, p.sku, p.name, p.unit, p.min_stock_level, COALESCE(inv.available_quantity, 0) AS available_quantity, c.name AS category_name
             FROM products p
             INNER JOIN categories c ON c.id = p.category_id
             LEFT JOIN inventory inv ON inv.product_id = p.id
             WHERE p.deleted_at IS NULL AND COALESCE(inv.available_quantity, 0) <= p.min_stock_level
             ORDER BY COALESCE(inv.available_quantity, 0) ASC, p.name ASC
             LIMIT 10"
        );

        // Recent transactions
        $recentInvoices = Database::fetchAll(
            "SELECT i.id, i.invoice_number, i.customer_name, i.grand_total, i.payment_method, i.status, i.created_at, u.full_name AS cashier_name
             FROM invoices i
             INNER JOIN users u ON u.id = i.cashier_id
             ORDER BY i.created_at DESC, i.id DESC
             LIMIT 8"
        );

        // Best-selling products (last 30 days)
        $thirtyDaysAgo = date('Y-m-d', strtotime('-30 days'));
        $bestSellers = Database::fetchAll(
            "SELECT ii.product_id, ii.product_name_snapshot AS name, ii.unit_snapshot AS unit,
                    SUM(ii.quantity) AS qty_sold,
                    SUM(ii.line_total) AS revenue
             FROM invoice_items ii
             INNER JOIN invoices i ON i.id = ii.invoice_id
             WHERE i.status = 'completed' AND " . Database::dateOnly('i.created_at') . " >= ?
             GROUP BY ii.product_id, ii.product_name_snapshot, ii.unit_snapshot
             ORDER BY revenue DESC
             LIMIT 6",
            [$thirtyDaysAgo]
        );

        // 14-day daily sales trend
        $fourteenDaysAgo = date('Y-m-d', strtotime('-13 days'));
        $trendRaw = Database::fetchAll(
            "SELECT {$dateExpr} AS sale_date, COALESCE(SUM(grand_total), 0) AS total, COUNT(*) AS bills
             FROM invoices
             WHERE status = 'completed' AND {$dateExpr} >= ?
             GROUP BY {$dateExpr}
             ORDER BY sale_date ASC",
            [$fourteenDaysAgo]
        );
        $trendMap = [];
        foreach ($trendRaw as $r) {
            $trendMap[(string) $r['sale_date']] = ['total' => Money::round2((float) $r['total']), 'bills' => (int) $r['bills']];
        }
        $salesTrend = [];
        for ($d = 13; $d >= 0; $d--) {
            $dt = date('Y-m-d', strtotime("-{$d} days"));
            $salesTrend[] = [
                'date' => $dt,
                'label' => date('d M', strtotime($dt)),
                'sales' => $trendMap[$dt]['total'] ?? 0.0,
                'bills' => $trendMap[$dt]['bills'] ?? 0,
            ];
        }

        // Payment method split (month)
        $paymentSplit = Database::fetchAll(
            "SELECT payment_method AS method, COALESCE(SUM(grand_total), 0) AS total, COUNT(*) AS bills
             FROM invoices
             WHERE status = 'completed' AND {$dateExpr} >= ?
             GROUP BY payment_method
             ORDER BY total DESC",
            [$monthStart]
        );

        // Category revenue split (month)
        $categorySplit = Database::fetchAll(
            "SELECT c.name AS category, COALESCE(SUM(ii.line_total), 0) AS total
             FROM invoice_items ii
             INNER JOIN invoices i ON i.id = ii.invoice_id
             INNER JOIN products p ON p.id = ii.product_id
             INNER JOIN categories c ON c.id = p.category_id
             WHERE i.status = 'completed' AND " . Database::dateOnly('i.created_at') . " >= ?
             GROUP BY c.id, c.name
             ORDER BY total DESC",
            [$monthStart]
        );

        $unreadMessages = (int) Database::fetchColumn('SELECT COUNT(*) FROM contact_messages WHERE is_read = 0');

        $monthSales = Money::round2((float) ($monthStats['sales'] ?? 0));
        $monthNetRevenue = Money::round2((float) ($monthStats['net_revenue'] ?? 0));
        $monthCogs = Money::round2((float) ($cogsRow['cogs'] ?? 0));
        $grossProfit = Money::round2($monthNetRevenue - $monthCogs);
        $estimatedNetProfit = Money::round2($grossProfit - $monthExp);

        Response::ok([
            'kpis' => [
                'today_sales' => Money::round2((float) ($todayStats['sales'] ?? 0)),
                'today_bills' => (int) ($todayStats['bills'] ?? 0),
                'monthly_sales' => $monthSales,
                'monthly_bills' => (int) ($monthStats['bills'] ?? 0),
                'total_products' => (int) ($productCounts['total'] ?? 0),
                'low_stock_count' => (int) ($productCounts['low_stock'] ?? 0),
                'out_of_stock_count' => (int) ($productCounts['out_of_stock'] ?? 0),
                'monthly_expenses' => Money::round2($monthExp),
                'total_expenses' => Money::round2($totalExp),
                'gross_profit' => $grossProfit,
                'estimated_profit' => $estimatedNetProfit,
                'unread_messages' => $unreadMessages,
            ],
            'low_stock_items' => $lowStockItems,
            'recent_transactions' => $recentInvoices,
            'best_selling_products' => $bestSellers,
            'charts' => [
                'sales_trend' => $salesTrend,
                'payment_split' => $paymentSplit,
                'category_split' => $categorySplit,
            ],
        ]);
    }
}
