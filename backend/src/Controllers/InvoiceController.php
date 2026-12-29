<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Database;
use App\Core\Money;
use App\Core\PdfGenerator;
use App\Core\Request;
use App\Core\Response;
use App\Services\BillingService;
use RuntimeException;

final class InvoiceController
{
    public static function index(Request $request): void
    {
        $user = $request->user();
        $where = ['1=1'];
        $params = [];

        // Cashiers only see their own bills unless explicitly granted can_view_all_bills
        if (!$request->isSuperAdmin() && empty($user['can_view_all_bills'])) {
            $where[] = 'i.cashier_id = ?';
            $params[] = (int) ($user['id'] ?? 0);
        }

        $search = trim((string) $request->query('search', ''));
        if ($search !== '') {
            $where[] = '(LOWER(i.invoice_number) LIKE LOWER(?) OR LOWER(COALESCE(i.customer_name, \'\')) LIKE LOWER(?))';
            $params[] = '%' . $search . '%';
            $params[] = '%' . $search . '%';
        }

        $status = trim((string) $request->query('status', ''));
        if (in_array($status, ['completed', 'cancelled', 'refunded'], true)) {
            $where[] = 'i.status = ?';
            $params[] = $status;
        }

        $method = trim((string) $request->query('payment_method', ''));
        if (in_array($method, ['cash', 'upi', 'card', 'other'], true)) {
            $where[] = 'i.payment_method = ?';
            $params[] = $method;
        }

        $dateExpr = Database::dateOnly('i.created_at');
        $from = trim((string) $request->query('from', ''));
        $to = trim((string) $request->query('to', ''));
        if ($from !== '') {
            $where[] = "{$dateExpr} >= ?";
            $params[] = $from;
        }
        if ($to !== '') {
            $where[] = "{$dateExpr} <= ?";
            $params[] = $to;
        }

        $rows = Database::fetchAll(
            'SELECT i.*, u.full_name AS cashier_name,
                    (SELECT COUNT(*) FROM invoice_items ii WHERE ii.invoice_id = i.id) AS item_count
             FROM invoices i
             INNER JOIN users u ON u.id = i.cashier_id
             WHERE ' . implode(' AND ', $where) . '
             ORDER BY i.created_at DESC, i.id DESC
             LIMIT 300',
            $params
        );

        foreach ($rows as &$r) {
            $r['id'] = (int) $r['id'];
            $r['item_count'] = (int) $r['item_count'];
            $r['subtotal'] = Money::round2((float) $r['subtotal']);
            $r['discount_amount'] = Money::round2((float) $r['discount_amount']);
            $r['tax_amount'] = Money::round2((float) $r['tax_amount']);
            $r['grand_total'] = Money::round2((float) $r['grand_total']);
        }

        Response::ok($rows);
    }

    public static function show(Request $request): void
    {
        $id = (int) $request->param('id');
        try {
            $invoice = BillingService::getInvoiceDetail($id);
        } catch (RuntimeException $e) {
            Response::error($e->getMessage(), 404);
        }

        $user = $request->user();
        if (!$request->isSuperAdmin() && empty($user['can_view_all_bills']) && (int) $invoice['cashier_id'] !== (int) ($user['id'] ?? 0)) {
            Response::error('You do not have permission to view this invoice.', 403);
        }

        Response::ok($invoice);
    }

    public static function cancel(Request $request): void
    {
        $id = (int) $request->param('id');
        $data = $request->all();
        $status = (string) ($data['status'] ?? 'cancelled');
        $reason = (string) ($data['reason'] ?? '');

        try {
            $invoice = BillingService::cancelOrRefund($id, $status, $reason, (int) $request->userId(), $request);
        } catch (RuntimeException $e) {
            Response::error($e->getMessage(), 422);
        }

        Response::ok($invoice, 'Invoice ' . $status . ' and inventory restored.');
    }

    public static function pdf(Request $request): void
    {
        $id = (int) $request->param('id');
        try {
            $invoice = BillingService::getInvoiceDetail($id);
        } catch (RuntimeException $e) {
            Response::error($e->getMessage(), 404);
        }

        $user = $request->user();
        if (!$request->isSuperAdmin() && empty($user['can_view_all_bills']) && (int) $invoice['cashier_id'] !== (int) ($user['id'] ?? 0)) {
            Response::error('Forbidden.', 403);
        }

        $business = Database::fetchOne('SELECT * FROM business_settings WHERE id = 1') ?: [];
        $binary = PdfGenerator::invoicePdf($invoice, $invoice['items'], $business);
        $inline = (string) $request->query('inline', '0') === '1';
        Response::pdf($invoice['invoice_number'] . '.pdf', $binary, $inline);
    }
}
