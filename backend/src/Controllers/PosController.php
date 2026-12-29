<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Database;
use App\Core\Money;
use App\Core\Request;
use App\Core\Response;
use App\Services\BillingService;
use RuntimeException;

final class PosController
{
    public static function catalog(Request $request): void
    {
        $search = trim((string) $request->query('search', ''));
        $categoryId = (int) $request->query('category_id', 0);

        $where = ['p.deleted_at IS NULL', "p.status = 'active'"];
        $params = [];

        if ($search !== '') {
            $where[] = '(LOWER(p.name) LIKE LOWER(?) OR LOWER(p.sku) LIKE LOWER(?))';
            $params[] = '%' . $search . '%';
            $params[] = '%' . $search . '%';
        }
        if ($categoryId > 0) {
            $where[] = 'p.category_id = ?';
            $params[] = $categoryId;
        }

        $products = Database::fetchAll(
            'SELECT p.id, p.sku, p.category_id, c.name AS category_name, p.name, p.selling_price, p.unit,
                    p.min_stock_level, p.is_available, COALESCE(inv.available_quantity, 0) AS available_quantity,
                    (SELECT pi.image_path FROM product_images pi WHERE pi.product_id = p.id ORDER BY pi.is_primary DESC LIMIT 1) AS primary_image
             FROM products p
             INNER JOIN categories c ON c.id = p.category_id
             LEFT JOIN inventory inv ON inv.product_id = p.id
             WHERE ' . implode(' AND ', $where) . '
             ORDER BY p.is_popular DESC, p.name ASC',
            $params
        );

        foreach ($products as &$p) {
            $qty = round((float) $p['available_quantity'], 3);
            $p['id'] = (int) $p['id'];
            $p['category_id'] = (int) $p['category_id'];
            $p['selling_price'] = Money::round2((float) $p['selling_price']);
            $p['available_quantity'] = $qty;
            $p['is_available'] = (bool) $p['is_available'] && $qty > 0;
        }

        $categories = Database::fetchAll('SELECT id, name, slug FROM categories WHERE is_active = 1 ORDER BY sort_order ASC, name ASC');
        $settings = Database::fetchOne(
            'SELECT bakery_name, logo_path, address, phone, email, gstin, currency_code, currency_symbol,
                    tax_enabled, tax_label, tax_rate, tax_inclusive, default_receipt_format,
                    receipt_header_text, receipt_footer_text, show_gstin_on_receipt, show_cashier_on_receipt,
                    payment_methods_json
             FROM business_settings WHERE id = 1'
        );

        if ($settings !== null) {
            $settings['tax_enabled'] = (bool) $settings['tax_enabled'];
            $settings['tax_inclusive'] = (bool) $settings['tax_inclusive'];
            $settings['tax_rate'] = (float) $settings['tax_rate'];
            $settings['show_gstin_on_receipt'] = (bool) $settings['show_gstin_on_receipt'];
            $settings['show_cashier_on_receipt'] = (bool) $settings['show_cashier_on_receipt'];
            $settings['payment_methods'] = json_decode((string) ($settings['payment_methods_json'] ?? '[]'), true) ?: [];
            unset($settings['payment_methods_json']);
        }

        Response::ok([
            'products' => $products,
            'categories' => $categories,
            'settings' => $settings,
        ]);
    }

    public static function checkout(Request $request): void
    {
        $userId = $request->userId();
        if ($userId === null) {
            Response::error('Authentication required.', 401);
        }

        try {
            $invoice = BillingService::checkout($request->all(), $userId, $request);
        } catch (RuntimeException $e) {
            Response::error($e->getMessage(), 422);
        }

        Response::created($invoice, "Invoice {$invoice['invoice_number']} generated.");
    }
}
