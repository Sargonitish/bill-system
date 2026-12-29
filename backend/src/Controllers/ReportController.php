<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\CsvExporter;
use App\Core\Database;
use App\Core\PdfGenerator;
use App\Core\Request;
use App\Core\Response;
use App\Services\ReportService;

final class ReportController
{
    public static function sales(Request $request): void
    {
        $period = strtolower((string) $request->query('period', 'daily'));
        if (!in_array($period, ['daily', 'weekly', 'monthly', 'yearly'], true)) {
            $period = 'daily';
        }
        $range = ReportService::normalizeRange(
            (string) $request->query('from', ''),
            (string) $request->query('to', '')
        );
        Response::ok(ReportService::salesReport($period, $range['from'], $range['to']));
    }

    public static function products(Request $request): void
    {
        $range = ReportService::normalizeRange((string) $request->query('from', ''), (string) $request->query('to', ''));
        Response::ok(ReportService::productReport($range['from'], $range['to']));
    }

    public static function categories(Request $request): void
    {
        $range = ReportService::normalizeRange((string) $request->query('from', ''), (string) $request->query('to', ''));
        Response::ok(ReportService::categoryReport($range['from'], $range['to']));
    }

    public static function payments(Request $request): void
    {
        $range = ReportService::normalizeRange((string) $request->query('from', ''), (string) $request->query('to', ''));
        Response::ok(ReportService::paymentReport($range['from'], $range['to']));
    }

    public static function discounts(Request $request): void
    {
        $range = ReportService::normalizeRange((string) $request->query('from', ''), (string) $request->query('to', ''));
        Response::ok(ReportService::discountReport($range['from'], $range['to']));
    }

    public static function expenses(Request $request): void
    {
        $range = ReportService::normalizeRange((string) $request->query('from', ''), (string) $request->query('to', ''));
        Response::ok(ReportService::expenseReport($range['from'], $range['to']));
    }

    public static function profit(Request $request): void
    {
        $range = ReportService::normalizeRange((string) $request->query('from', ''), (string) $request->query('to', ''));
        Response::ok(ReportService::profitReport($range['from'], $range['to']));
    }

    public static function export(Request $request): void
    {
        $type = strtolower((string) $request->query('type', 'sales'));
        $format = strtolower((string) $request->query('format', 'csv'));
        $period = strtolower((string) $request->query('period', 'daily'));
        $range = ReportService::normalizeRange((string) $request->query('from', ''), (string) $request->query('to', ''));

        $title = 'Bakery Report';
        $headers = [];
        $rows = [];

        switch ($type) {
            case 'products':
                $title = 'Product-wise Sales Report';
                $headers = ['SKU', 'Product', 'Unit', 'Qty Sold', 'Revenue', 'Cost', 'Gross Profit'];
                foreach (ReportService::productReport($range['from'], $range['to'])['rows'] as $r) {
                    $rows[] = [$r['sku'], $r['product_name'], $r['unit'], $r['quantity_sold'], $r['revenue'], $r['cost_total'], $r['gross_profit']];
                }
                break;
            case 'categories':
                $title = 'Category-wise Sales Report';
                $headers = ['Category', 'Qty Sold', 'Revenue', 'Gross Profit'];
                foreach (ReportService::categoryReport($range['from'], $range['to'])['rows'] as $r) {
                    $rows[] = [$r['category_name'], $r['quantity_sold'], $r['revenue'], $r['gross_profit']];
                }
                break;
            case 'payments':
                $title = 'Payment Method Sales Report';
                $headers = ['Method', 'Bills', 'Total Amount'];
                foreach (ReportService::paymentReport($range['from'], $range['to'])['rows'] as $r) {
                    $rows[] = [strtoupper((string) $r['method']), $r['bills'], $r['total_amount']];
                }
                break;
            case 'discounts':
                $title = 'Discount Report';
                $headers = ['Invoice No', 'Date', 'Customer', 'Subtotal', 'Type', 'Discount', 'Grand Total'];
                foreach (ReportService::discountReport($range['from'], $range['to'])['rows'] as $r) {
                    $rows[] = [$r['invoice_number'], $r['created_at'], $r['customer_name'], $r['subtotal'], $r['discount_type'], $r['discount_amount'], $r['grand_total']];
                }
                break;
            case 'expenses':
                $title = 'Expense Report';
                $headers = ['Date', 'Category', 'Expense', 'Amount', 'Notes'];
                foreach (ReportService::expenseReport($range['from'], $range['to'])['rows'] as $r) {
                    $rows[] = [$r['expense_date'], $r['category_name'], $r['name'], $r['amount'], $r['description'] ?? ''];
                }
                break;
            case 'profit':
                $title = 'Profit & Loss Estimate Report';
                $p = ReportService::profitReport($range['from'], $range['to']);
                $headers = ['Metric', 'Value'];
                $rows = [
                    ['Completed Bills', $p['bills']],
                    ['Gross Sales', $p['gross_sales']],
                    ['Discounts', $p['discounts']],
                    ['Taxes Collected', $p['taxes']],
                    ['Net Revenue (Excl. Tax)', $p['net_revenue']],
                    ['Cost of Goods Sold', $p['cogs']],
                    ['Gross Profit', $p['gross_profit']],
                    ['Operating Expenses', $p['expenses']],
                    ['Estimated Net Profit', $p['estimated_net_profit']],
                    ['Net Margin (%)', $p['net_margin_percent']],
                ];
                break;
            default:
                $title = ucfirst($period) . ' Sales Report';
                $headers = ['Period', 'Bills', 'Subtotal', 'Discounts', 'Taxes', 'Total Sales'];
                foreach (ReportService::salesReport($period, $range['from'], $range['to'])['rows'] as $r) {
                    $rows[] = [$r['label'], $r['bills'], $r['subtotal'], $r['discounts'], $r['taxes'], $r['total_sales']];
                }
                break;
        }

        $fileBase = "report-{$type}-{$range['from']}-to-{$range['to']}";
        if ($format === 'pdf') {
            $bakery = (string) (Database::fetchColumn('SELECT bakery_name FROM business_settings WHERE id = 1') ?: 'Hearth & Crumb Bakery');
            $pdf = PdfGenerator::reportPdf($title, ["Period: {$range['from']} to {$range['to']}"], $headers, $rows, $bakery);
            Response::pdf($fileBase . '.pdf', $pdf);
        }

        $csv = CsvExporter::generate($headers, $rows);
        Response::csv($fileBase . '.csv', $csv);
    }
}
