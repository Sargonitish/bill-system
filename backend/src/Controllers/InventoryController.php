<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\CsvExporter;
use App\Core\Database;
use App\Core\Money;
use App\Core\PdfGenerator;
use App\Core\Request;
use App\Core\Response;
use App\Core\Validator;
use App\Services\AuditService;
use App\Services\InventoryService;
use RuntimeException;

final class InventoryController
{
    public static function index(Request $request): void
    {
        $search = trim((string) $request->query('search', ''));
        $filter = trim((string) $request->query('filter', 'all'));
        $where = ['p.deleted_at IS NULL'];
        $params = [];

        if ($search !== '') {
            $where[] = '(LOWER(p.name) LIKE LOWER(?) OR LOWER(p.sku) LIKE LOWER(?))';
            $params[] = '%' . $search . '%';
            $params[] = '%' . $search . '%';
        }
        if ($filter === 'low') {
            $where[] = 'COALESCE(inv.available_quantity, 0) > 0 AND COALESCE(inv.available_quantity, 0) <= p.min_stock_level';
        } elseif ($filter === 'out') {
            $where[] = 'COALESCE(inv.available_quantity, 0) <= 0';
        } elseif ($filter === 'in') {
            $where[] = 'COALESCE(inv.available_quantity, 0) > p.min_stock_level';
        }

        $rows = Database::fetchAll(
            'SELECT p.id, p.sku, p.name, p.unit, p.purchase_cost, p.selling_price, p.min_stock_level, p.status,
                    c.name AS category_name, COALESCE(inv.available_quantity, 0) AS available_quantity, inv.updated_at
             FROM products p
             INNER JOIN categories c ON c.id = p.category_id
             LEFT JOIN inventory inv ON inv.product_id = p.id
             WHERE ' . implode(' AND ', $where) . '
             ORDER BY COALESCE(inv.available_quantity, 0) ASC, p.name ASC',
            $params
        );

        $totalValue = 0.0;
        $retailValue = 0.0;
        foreach ($rows as &$r) {
            $qty = round((float) $r['available_quantity'], 3);
            $min = round((float) $r['min_stock_level'], 3);
            $cost = Money::round2((float) $r['purchase_cost']);
            $price = Money::round2((float) $r['selling_price']);
            $stockVal = Money::round2($qty * $cost);
            $retVal = Money::round2($qty * $price);
            $totalValue += $stockVal;
            $retailValue += $retVal;

            $r['id'] = (int) $r['id'];
            $r['available_quantity'] = $qty;
            $r['min_stock_level'] = $min;
            $r['purchase_cost'] = $cost;
            $r['selling_price'] = $price;
            $r['stock_value'] = $stockVal;
            $r['retail_value'] = $retVal;
            $r['stock_state'] = $qty <= 0 ? 'out_of_stock' : ($qty <= $min ? 'low_stock' : 'in_stock');
        }

        Response::ok([
            'items' => $rows,
            'summary' => [
                'total_skus' => count($rows),
                'total_cost_value' => Money::round2($totalValue),
                'total_retail_value' => Money::round2($retailValue),
            ],
        ]);
    }

    public static function alerts(Request $request): void
    {
        $rows = Database::fetchAll(
            'SELECT p.id, p.sku, p.name, p.unit, p.min_stock_level, c.name AS category_name,
                    COALESCE(inv.available_quantity, 0) AS available_quantity
             FROM products p
             INNER JOIN categories c ON c.id = p.category_id
             LEFT JOIN inventory inv ON inv.product_id = p.id
             WHERE p.deleted_at IS NULL AND COALESCE(inv.available_quantity, 0) <= p.min_stock_level
             ORDER BY COALESCE(inv.available_quantity, 0) ASC, p.name ASC'
        );

        $low = [];
        $out = [];
        foreach ($rows as $r) {
            $qty = round((float) $r['available_quantity'], 3);
            $item = [
                'id' => (int) $r['id'],
                'sku' => (string) $r['sku'],
                'name' => (string) $r['name'],
                'unit' => (string) $r['unit'],
                'category_name' => (string) $r['category_name'],
                'available_quantity' => $qty,
                'min_stock_level' => round((float) $r['min_stock_level'], 3),
                'stock_state' => $qty <= 0 ? 'out_of_stock' : 'low_stock',
            ];
            if ($qty <= 0) {
                $out[] = $item;
            } else {
                $low[] = $item;
            }
        }

        Response::ok([
            'out_of_stock' => $out,
            'low_stock' => $low,
            'total_alerts' => count($out) + count($low),
        ]);
    }

    public static function transactions(Request $request): void
    {
        $where = ['1=1'];
        $params = [];

        $productId = (int) $request->query('product_id', 0);
        if ($productId > 0) {
            $where[] = 't.product_id = ?';
            $params[] = $productId;
        }
        $type = trim((string) $request->query('type', ''));
        if (in_array($type, ['stock_in', 'stock_out', 'adjustment', 'sale', 'sale_return'], true)) {
            $where[] = 't.type = ?';
            $params[] = $type;
        }
        $from = trim((string) $request->query('from', ''));
        $to = trim((string) $request->query('to', ''));
        $dateExpr = Database::dateOnly('t.created_at');
        if ($from !== '') {
            $where[] = "{$dateExpr} >= ?";
            $params[] = $from;
        }
        if ($to !== '') {
            $where[] = "{$dateExpr} <= ?";
            $params[] = $to;
        }

        $rows = Database::fetchAll(
            'SELECT t.*, p.name AS product_name, p.sku, p.unit, u.full_name AS user_name
             FROM inventory_transactions t
             INNER JOIN products p ON p.id = t.product_id
             LEFT JOIN users u ON u.id = t.created_by
             WHERE ' . implode(' AND ', $where) . '
             ORDER BY t.created_at DESC, t.id DESC
             LIMIT 250',
            $params
        );
        Response::ok($rows);
    }

    public static function stockIn(Request $request): void
    {
        self::handleManualMove($request, 'stock_in');
    }

    public static function stockOut(Request $request): void
    {
        self::handleManualMove($request, 'stock_out');
    }

    public static function adjust(Request $request): void
    {
        $data = $request->all();
        $v = new Validator();
        if (!$v->validate($data, [
            'product_id' => ['required', 'integer'],
            'new_quantity' => ['required', 'numeric', 'min:0'],
            'notes' => ['required', 'string', 'min:2', 'max:250'],
        ])) {
            Response::validationError($v->errors());
        }

        $productId = (int) $data['product_id'];
        $product = Database::fetchOne('SELECT id, name, sku, purchase_cost FROM products WHERE id = ? AND deleted_at IS NULL', [$productId]);
        if ($product === null) {
            Response::error('Product not found.', 404);
        }

        $current = (float) (Database::fetchColumn('SELECT available_quantity FROM inventory WHERE product_id = ?', [$productId]) ?: 0);
        $target = round((float) $data['new_quantity'], 3);
        $delta = round($target - $current, 3);

        $result = InventoryService::applyMovement(
            $productId,
            'adjustment',
            $delta,
            (float) $product['purchase_cost'],
            'manual_adjustment',
            null,
            trim((string) $data['notes']),
            $request->userId()
        );

        AuditService::log($request->userId(), 'inventory.adjusted', 'product', $productId, "Adjusted {$product['name']} stock from {$result['before']} to {$result['after']}", null, $result, $request);
        Response::ok($result, 'Stock adjusted successfully.');
    }

    public static function exportReport(Request $request): void
    {
        $format = strtolower((string) $request->query('format', 'csv'));
        $rows = Database::fetchAll(
            'SELECT p.sku, p.name, c.name AS category_name, p.unit,
                    COALESCE(inv.available_quantity, 0) AS qty, p.min_stock_level,
                    p.purchase_cost, p.selling_price
             FROM products p
             INNER JOIN categories c ON c.id = p.category_id
             LEFT JOIN inventory inv ON inv.product_id = p.id
             WHERE p.deleted_at IS NULL
             ORDER BY c.name ASC, p.name ASC'
        );

        $headers = ['SKU', 'Product', 'Category', 'Unit', 'Qty', 'Min Level', 'Cost', 'Price', 'Stock Value'];
        $dataRows = [];
        foreach ($rows as $r) {
            $qty = round((float) $r['qty'], 3);
            $cost = Money::round2((float) $r['purchase_cost']);
            $dataRows[] = [
                $r['sku'],
                $r['name'],
                $r['category_name'],
                $r['unit'],
                $qty,
                round((float) $r['min_stock_level'], 3),
                number_format($cost, 2, '.', ''),
                number_format(Money::round2((float) $r['selling_price']), 2, '.', ''),
                number_format(Money::round2($qty * $cost), 2, '.', ''),
            ];
        }

        if ($format === 'pdf') {
            $bakery = (string) (Database::fetchColumn('SELECT bakery_name FROM business_settings WHERE id = 1') ?: 'Hearth & Crumb Bakery');
            $pdf = PdfGenerator::reportPdf('Product-wise Stock Valuation Report', ['Generated: ' . date('Y-m-d H:i')], $headers, $dataRows, $bakery);
            Response::pdf('stock-report-' . date('Y-m-d') . '.pdf', $pdf);
        }

        $csv = CsvExporter::generate($headers, $dataRows);
        Response::csv('stock-report-' . date('Y-m-d') . '.csv', $csv);
    }

    private static function handleManualMove(Request $request, string $type): void
    {
        $data = $request->all();
        $v = new Validator();
        if (!$v->validate($data, [
            'product_id' => ['required', 'integer'],
            'quantity' => ['required', 'numeric', 'min:0.001'],
            'unit_cost' => ['nullable', 'numeric', 'min:0'],
            'notes' => ['nullable', 'string', 'max:250'],
        ])) {
            Response::validationError($v->errors());
        }

        $productId = (int) $data['product_id'];
        $product = Database::fetchOne('SELECT id, name, sku, purchase_cost FROM products WHERE id = ? AND deleted_at IS NULL', [$productId]);
        if ($product === null) {
            Response::error('Product not found.', 404);
        }

        $qty = round((float) $data['quantity'], 3);
        $delta = $type === 'stock_in' ? $qty : -$qty;
        $cost = isset($data['unit_cost']) && $data['unit_cost'] !== ''
            ? Money::round2((float) $data['unit_cost'])
            : Money::round2((float) $product['purchase_cost']);
        $notes = trim((string) ($data['notes'] ?? ($type === 'stock_in' ? 'Manual stock-in entry' : 'Manual stock-out entry')));

        try {
            $result = InventoryService::applyMovement($productId, $type, $delta, $cost, 'manual_' . $type, null, $notes, $request->userId());
        } catch (RuntimeException $e) {
            Response::error($e->getMessage(), 422);
        }

        AuditService::log($request->userId(), "inventory.{$type}", 'product', $productId, "{$type} {$qty} for {$product['name']}", null, $result, $request);
        Response::ok($result, $type === 'stock_in' ? 'Stock added successfully.' : 'Stock deducted successfully.');
    }
}
