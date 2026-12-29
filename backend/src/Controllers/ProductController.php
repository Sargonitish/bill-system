<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Database;
use App\Core\FileUploader;
use App\Core\Money;
use App\Core\Request;
use App\Core\Response;
use App\Core\Validator;
use App\Services\AuditService;
use RuntimeException;

final class ProductController
{
    private const UNITS = 'piece,kg,gram,packet,box,litre';

    public static function index(Request $request): void
    {
        $where = ['p.deleted_at IS NULL'];
        $params = [];

        $search = trim((string) $request->query('search', ''));
        if ($search !== '') {
            $where[] = '(LOWER(p.name) LIKE LOWER(?) OR LOWER(p.sku) LIKE LOWER(?) OR LOWER(c.name) LIKE LOWER(?))';
            $like = '%' . $search . '%';
            $params[] = $like;
            $params[] = $like;
            $params[] = $like;
        }

        $categoryId = (int) $request->query('category_id', 0);
        if ($categoryId > 0) {
            $where[] = 'p.category_id = ?';
            $params[] = $categoryId;
        }

        $status = trim((string) $request->query('status', ''));
        if (in_array($status, ['active', 'inactive'], true)) {
            $where[] = 'p.status = ?';
            $params[] = $status;
        }

        $stockFilter = trim((string) $request->query('stock_status', ''));
        if ($stockFilter === 'out') {
            $where[] = 'COALESCE(inv.available_quantity, 0) <= 0';
        } elseif ($stockFilter === 'low') {
            $where[] = 'COALESCE(inv.available_quantity, 0) > 0 AND COALESCE(inv.available_quantity, 0) <= p.min_stock_level';
        } elseif ($stockFilter === 'in') {
            $where[] = 'COALESCE(inv.available_quantity, 0) > p.min_stock_level';
        }

        $rows = Database::fetchAll(
            'SELECT p.*, c.name AS category_name, COALESCE(inv.available_quantity, 0) AS available_quantity,
                    (SELECT pi.image_path FROM product_images pi WHERE pi.product_id = p.id ORDER BY pi.is_primary DESC, pi.sort_order ASC, pi.id ASC LIMIT 1) AS primary_image
             FROM products p
             INNER JOIN categories c ON c.id = p.category_id
             LEFT JOIN inventory inv ON inv.product_id = p.id
             WHERE ' . implode(' AND ', $where) . '
             ORDER BY p.created_at DESC, p.id DESC',
            $params
        );

        foreach ($rows as &$r) {
            $r = self::formatRow($r);
        }

        Response::ok($rows);
    }

    public static function show(Request $request): void
    {
        $id = (int) $request->param('id');
        $product = Database::fetchOne(
            'SELECT p.*, c.name AS category_name, COALESCE(inv.available_quantity, 0) AS available_quantity
             FROM products p
             INNER JOIN categories c ON c.id = p.category_id
             LEFT JOIN inventory inv ON inv.product_id = p.id
             WHERE p.id = ? AND p.deleted_at IS NULL',
            [$id]
        );
        if ($product === null) {
            Response::error('Product not found.', 404);
        }

        $images = Database::fetchAll(
            'SELECT id, product_id, image_path, alt_text, is_primary, sort_order FROM product_images WHERE product_id = ? ORDER BY is_primary DESC, sort_order ASC, id ASC',
            [$id]
        );
        foreach ($images as &$img) {
            $img['id'] = (int) $img['id'];
            $img['is_primary'] = (bool) $img['is_primary'];
        }

        $formatted = self::formatRow($product);
        $formatted['images'] = $images;
        $formatted['primary_image'] = $images[0]['image_path'] ?? null;
        Response::ok($formatted);
    }

    public static function store(Request $request): void
    {
        $data = $request->all();
        $v = new Validator();
        if (!$v->validate($data, [
            'name' => ['required', 'string', 'min:2', 'max:150'],
            'category_id' => ['required', 'integer'],
            'selling_price' => ['required', 'numeric', 'min:0'],
            'purchase_cost' => ['nullable', 'numeric', 'min:0'],
            'unit' => ['required', 'in:' . self::UNITS],
            'min_stock_level' => ['nullable', 'numeric', 'min:0'],
            'initial_quantity' => ['nullable', 'numeric', 'min:0'],
            'status' => ['nullable', 'in:active,inactive'],
            'sku' => ['nullable', 'string', 'max:40'],
            'description' => ['nullable', 'string', 'max:1500'],
        ])) {
            Response::validationError($v->errors());
        }

        $cat = Database::fetchOne('SELECT id FROM categories WHERE id = ?', [(int) $data['category_id']]);
        if ($cat === null) {
            Response::validationError(['category_id' => 'Selected category does not exist.']);
        }

        $sku = trim((string) ($data['sku'] ?? ''));
        if ($sku === '') {
            $sku = self::generateSku((string) $data['name']);
        } elseif (Database::fetchOne('SELECT id FROM products WHERE LOWER(sku) = LOWER(?)', [$sku]) !== null) {
            Response::validationError(['sku' => 'SKU is already in use by another product.']);
        }

        $slug = self::uniqueSlug(Validator::slugify((string) $data['name']));
        $sellingPrice = Money::round2((float) $data['selling_price']);
        $purchaseCost = Money::round2((float) ($data['purchase_cost'] ?? 0));
        $initialQty = round((float) ($data['initial_quantity'] ?? 0), 3);
        $minStock = round((float) ($data['min_stock_level'] ?? 5), 3);
        $status = (string) ($data['status'] ?? 'active');
        $isAvailable = isset($data['is_available']) ? ((int) (bool) $data['is_available']) : 1;
        $isFeatured = isset($data['is_featured']) ? ((int) (bool) $data['is_featured']) : 0;
        $isPopular = isset($data['is_popular']) ? ((int) (bool) $data['is_popular']) : 0;
        $imagePath = trim((string) ($data['image_path'] ?? ''));

        $productId = Database::transaction(function () use (
            $sku, $data, $slug, $sellingPrice, $purchaseCost, $minStock, $status,
            $isAvailable, $isFeatured, $isPopular, $initialQty, $imagePath, $request
        ): int {
            $now = Database::nowExpr();
            Database::execute(
                'INSERT INTO products (
                    sku, category_id, name, slug, description, selling_price, purchase_cost,
                    unit, min_stock_level, status, is_available, is_featured, is_popular, created_at, updated_at
                ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
                [
                    $sku,
                    (int) $data['category_id'],
                    trim((string) $data['name']),
                    $slug,
                    trim((string) ($data['description'] ?? '')),
                    $sellingPrice,
                    $purchaseCost,
                    (string) $data['unit'],
                    $minStock,
                    $status,
                    $isAvailable,
                    $isFeatured,
                    $isPopular,
                    $now,
                    $now,
                ]
            );
            $pid = Database::lastInsertId();

            Database::execute(
                'INSERT INTO inventory (product_id, available_quantity, updated_at) VALUES (?, ?, ?)',
                [$pid, $initialQty, $now]
            );

            if ($initialQty > 0) {
                Database::execute(
                    'INSERT INTO inventory_transactions (product_id, type, quantity_change, quantity_before, quantity_after, unit_cost, reference_type, notes, created_by, created_at)
                     VALUES (?, ?, ?, 0, ?, ?, ?, ?, ?, ?)',
                    [$pid, 'stock_in', $initialQty, $initialQty, $purchaseCost, 'initial_stock', 'Initial stock on product creation', $request->userId(), $now]
                );
            }

            if ($imagePath !== '') {
                Database::execute(
                    'INSERT INTO product_images (product_id, image_path, alt_text, is_primary, sort_order, created_at)
                     VALUES (?, ?, ?, 1, 1, ?)',
                    [$pid, $imagePath, trim((string) $data['name']), $now]
                );
            }

            AuditService::log($request->userId(), 'product.created', 'product', $pid, "Created product {$data['name']} ({$sku})", null, [
                'sku' => $sku,
                'selling_price' => $sellingPrice,
                'initial_quantity' => $initialQty,
            ], $request);

            return $pid;
        });

        $created = Database::fetchOne(
            'SELECT p.*, c.name AS category_name, COALESCE(inv.available_quantity, 0) AS available_quantity,
                    (SELECT pi.image_path FROM product_images pi WHERE pi.product_id = p.id ORDER BY pi.is_primary DESC LIMIT 1) AS primary_image
             FROM products p
             INNER JOIN categories c ON c.id = p.category_id
             LEFT JOIN inventory inv ON inv.product_id = p.id
             WHERE p.id = ?',
            [$productId]
        );
        Response::created($created !== null ? self::formatRow($created) : null, 'Product added successfully.');
    }

    public static function update(Request $request): void
    {
        $id = (int) $request->param('id');
        $existing = Database::fetchOne('SELECT * FROM products WHERE id = ? AND deleted_at IS NULL', [$id]);
        if ($existing === null) {
            Response::error('Product not found.', 404);
        }

        $data = $request->all();
        $v = new Validator();
        if (!$v->validate($data, [
            'name' => ['required', 'string', 'min:2', 'max:150'],
            'category_id' => ['required', 'integer'],
            'selling_price' => ['required', 'numeric', 'min:0'],
            'purchase_cost' => ['nullable', 'numeric', 'min:0'],
            'unit' => ['required', 'in:' . self::UNITS],
            'min_stock_level' => ['nullable', 'numeric', 'min:0'],
            'status' => ['nullable', 'in:active,inactive'],
            'sku' => ['nullable', 'string', 'max:40'],
            'description' => ['nullable', 'string', 'max:1500'],
        ])) {
            Response::validationError($v->errors());
        }

        $sku = trim((string) ($data['sku'] ?? $existing['sku']));
        if (strtolower($sku) !== strtolower((string) $existing['sku'])) {
            if (Database::fetchOne('SELECT id FROM products WHERE LOWER(sku) = LOWER(?) AND id != ?', [$sku, $id]) !== null) {
                Response::validationError(['sku' => 'SKU is already in use by another product.']);
            }
        }

        $slug = (string) $existing['slug'];
        if (strtolower(trim((string) $data['name'])) !== strtolower((string) $existing['name'])) {
            $slug = self::uniqueSlug(Validator::slugify((string) $data['name']), $id);
        }

        $sellingPrice = Money::round2((float) $data['selling_price']);
        $purchaseCost = Money::round2((float) ($data['purchase_cost'] ?? $existing['purchase_cost']));
        $minStock = round((float) ($data['min_stock_level'] ?? $existing['min_stock_level']), 3);
        $status = (string) ($data['status'] ?? $existing['status']);
        $isAvailable = isset($data['is_available']) ? ((int) (bool) $data['is_available']) : (int) $existing['is_available'];
        $isFeatured = isset($data['is_featured']) ? ((int) (bool) $data['is_featured']) : (int) $existing['is_featured'];
        $isPopular = isset($data['is_popular']) ? ((int) (bool) $data['is_popular']) : (int) $existing['is_popular'];

        Database::execute(
            'UPDATE products SET
                sku = ?, category_id = ?, name = ?, slug = ?, description = ?,
                selling_price = ?, purchase_cost = ?, unit = ?, min_stock_level = ?,
                status = ?, is_available = ?, is_featured = ?, is_popular = ?, updated_at = ?
             WHERE id = ?',
            [
                $sku,
                (int) $data['category_id'],
                trim((string) $data['name']),
                $slug,
                trim((string) ($data['description'] ?? '')),
                $sellingPrice,
                $purchaseCost,
                (string) $data['unit'],
                $minStock,
                $status,
                $isAvailable,
                $isFeatured,
                $isPopular,
                Database::nowExpr(),
                $id,
            ]
        );

        $updated = Database::fetchOne(
            'SELECT p.*, c.name AS category_name, COALESCE(inv.available_quantity, 0) AS available_quantity,
                    (SELECT pi.image_path FROM product_images pi WHERE pi.product_id = p.id ORDER BY pi.is_primary DESC LIMIT 1) AS primary_image
             FROM products p
             INNER JOIN categories c ON c.id = p.category_id
             LEFT JOIN inventory inv ON inv.product_id = p.id
             WHERE p.id = ?',
            [$id]
        );

        AuditService::log($request->userId(), 'product.updated', 'product', $id, "Updated product {$data['name']} (price {$sellingPrice})", [
            'selling_price' => $existing['selling_price'],
            'status' => $existing['status'],
        ], [
            'selling_price' => $sellingPrice,
            'status' => $status,
        ], $request);

        Response::ok($updated !== null ? self::formatRow($updated) : null, 'Product updated successfully.');
    }

    public static function patchStatus(Request $request): void
    {
        $id = (int) $request->param('id');
        $existing = Database::fetchOne('SELECT * FROM products WHERE id = ? AND deleted_at IS NULL', [$id]);
        if ($existing === null) {
            Response::error('Product not found.', 404);
        }

        $data = $request->all();
        $fields = [];
        $params = [];

        if (isset($data['status']) && in_array($data['status'], ['active', 'inactive'], true)) {
            $fields[] = 'status = ?';
            $params[] = $data['status'];
        }
        if (array_key_exists('is_available', $data)) {
            $fields[] = 'is_available = ?';
            $params[] = (int) (bool) $data['is_available'];
        }
        if (array_key_exists('is_featured', $data)) {
            $fields[] = 'is_featured = ?';
            $params[] = (int) (bool) $data['is_featured'];
        }
        if (array_key_exists('is_popular', $data)) {
            $fields[] = 'is_popular = ?';
            $params[] = (int) (bool) $data['is_popular'];
        }

        if (empty($fields)) {
            Response::error('No status fields provided.', 400);
        }

        $fields[] = 'updated_at = ?';
        $params[] = Database::nowExpr();
        $params[] = $id;

        Database::execute('UPDATE products SET ' . implode(', ', $fields) . ' WHERE id = ?', $params);
        AuditService::log($request->userId(), 'product.status_updated', 'product', $id, "Updated flags for {$existing['name']}", null, $data, $request);

        $updated = Database::fetchOne(
            'SELECT p.*, c.name AS category_name, COALESCE(inv.available_quantity, 0) AS available_quantity,
                    (SELECT pi.image_path FROM product_images pi WHERE pi.product_id = p.id ORDER BY pi.is_primary DESC LIMIT 1) AS primary_image
             FROM products p
             INNER JOIN categories c ON c.id = p.category_id
             LEFT JOIN inventory inv ON inv.product_id = p.id
             WHERE p.id = ?',
            [$id]
        );
        Response::ok($updated !== null ? self::formatRow($updated) : null, 'Product status updated.');
    }

    public static function destroy(Request $request): void
    {
        $id = (int) $request->param('id');
        $existing = Database::fetchOne('SELECT * FROM products WHERE id = ? AND deleted_at IS NULL', [$id]);
        if ($existing === null) {
            Response::error('Product not found.', 404);
        }

        // Soft delete preserves historical invoice/inventory integrity
        Database::execute(
            'UPDATE products SET deleted_at = ?, status = ?, is_available = 0, updated_at = ? WHERE id = ?',
            [Database::nowExpr(), 'inactive', Database::nowExpr(), $id]
        );
        AuditService::log($request->userId(), 'product.deleted', 'product', $id, "Archived product {$existing['name']} ({$existing['sku']})", $existing, null, $request);
        Response::ok(null, 'Product removed from catalog.');
    }

    public static function uploadImage(Request $request): void
    {
        $id = (int) $request->param('id');
        $existing = Database::fetchOne('SELECT id, name FROM products WHERE id = ? AND deleted_at IS NULL', [$id]);
        if ($existing === null) {
            Response::error('Product not found.', 404);
        }

        $file = $request->file('image');
        if ($file === null) {
            Response::validationError(['image' => 'Please select an image file to upload.']);
        }

        $appConfig = require dirname(__DIR__, 2) . '/config/app.php';
        try {
            $imagePath = FileUploader::uploadImage($file, 'products', (string) $appConfig['upload_dir'], (int) $appConfig['upload_max_bytes']);
        } catch (RuntimeException $e) {
            Response::error($e->getMessage(), 422);
        }

        $isPrimary = isset($_POST['is_primary']) ? (int) (bool) $_POST['is_primary'] : 0;
        $hasPrimary = (int) Database::fetchColumn('SELECT COUNT(*) FROM product_images WHERE product_id = ? AND is_primary = 1', [$id]);
        if ($hasPrimary === 0) {
            $isPrimary = 1;
        }
        if ($isPrimary === 1) {
            Database::execute('UPDATE product_images SET is_primary = 0 WHERE product_id = ?', [$id]);
        }

        Database::execute(
            'INSERT INTO product_images (product_id, image_path, alt_text, is_primary, sort_order, created_at) VALUES (?, ?, ?, ?, 0, ?)',
            [$id, $imagePath, trim((string) ($_POST['alt_text'] ?? $existing['name'])), $isPrimary, Database::nowExpr()]
        );
        $imageId = Database::lastInsertId();
        AuditService::log($request->userId(), 'product.image_uploaded', 'product', $id, "Uploaded image for {$existing['name']}", null, ['image_path' => $imagePath], $request);

        Response::created([
            'id' => $imageId,
            'product_id' => $id,
            'image_path' => $imagePath,
            'is_primary' => (bool) $isPrimary,
        ], 'Product image uploaded.');
    }

    public static function deleteImage(Request $request): void
    {
        $productId = (int) $request->param('id');
        $imageId = (int) $request->param('imageId');

        $img = Database::fetchOne('SELECT * FROM product_images WHERE id = ? AND product_id = ?', [$imageId, $productId]);
        if ($img === null) {
            Response::error('Image not found.', 404);
        }

        Database::execute('DELETE FROM product_images WHERE id = ?', [$imageId]);
        if ((int) $img['is_primary'] === 1) {
            $next = Database::fetchOne('SELECT id FROM product_images WHERE product_id = ? ORDER BY id ASC LIMIT 1', [$productId]);
            if ($next !== null) {
                Database::execute('UPDATE product_images SET is_primary = 1 WHERE id = ?', [(int) $next['id']]);
            }
        }

        // Remove non-seed file from disk
        $rel = (string) $img['image_path'];
        if (str_starts_with($rel, '/uploads/products/')) {
            $full = dirname(__DIR__, 2) . '/public' . $rel;
            if (is_file($full)) {
                @unlink($full);
            }
        }

        AuditService::log($request->userId(), 'product.image_deleted', 'product', $productId, "Removed image #{$imageId}", $img, null, $request);
        Response::ok(null, 'Product image deleted.');
    }

    /** @param array<string, mixed> $row
     *  @return array<string, mixed>
     */
    private static function formatRow(array $row): array
    {
        $qty = (float) ($row['available_quantity'] ?? 0);
        $min = (float) ($row['min_stock_level'] ?? 0);
        $stockState = $qty <= 0 ? 'out_of_stock' : ($qty <= $min ? 'low_stock' : 'in_stock');

        return [
            'id' => (int) $row['id'],
            'sku' => (string) $row['sku'],
            'category_id' => (int) $row['category_id'],
            'category_name' => (string) ($row['category_name'] ?? ''),
            'name' => (string) $row['name'],
            'slug' => (string) $row['slug'],
            'description' => (string) ($row['description'] ?? ''),
            'selling_price' => Money::round2((float) $row['selling_price']),
            'purchase_cost' => Money::round2((float) $row['purchase_cost']),
            'unit' => (string) $row['unit'],
            'available_quantity' => round($qty, 3),
            'min_stock_level' => round($min, 3),
            'stock_state' => $stockState,
            'status' => (string) $row['status'],
            'is_available' => (bool) $row['is_available'],
            'is_featured' => (bool) $row['is_featured'],
            'is_popular' => (bool) $row['is_popular'],
            'primary_image' => $row['primary_image'] ?? null,
            'created_at' => (string) $row['created_at'],
            'updated_at' => (string) $row['updated_at'],
        ];
    }

    private static function generateSku(string $name): string
    {
        $prefix = strtoupper(substr((string) preg_replace('/[^A-Za-z]/', '', $name), 0, 3));
        if (strlen($prefix) < 3) {
            $prefix = str_pad($prefix, 3, 'X');
        }
        for ($i = 1; $i <= 999; $i++) {
            $candidate = sprintf('%s-%03d', $prefix, rand(100, 999));
            if (Database::fetchOne('SELECT id FROM products WHERE sku = ?', [$candidate]) === null) {
                return $candidate;
            }
        }
        return $prefix . '-' . strtoupper(bin2hex(random_bytes(3)));
    }

    private static function uniqueSlug(string $base, ?int $ignoreId = null): string
    {
        $slug = $base;
        $n = 2;
        while (true) {
            $sql = $ignoreId !== null
                ? 'SELECT id FROM products WHERE slug = ? AND id != ?'
                : 'SELECT id FROM products WHERE slug = ?';
            $params = $ignoreId !== null ? [$slug, $ignoreId] : [$slug];
            if (Database::fetchOne($sql, $params) === null) {
                return $slug;
            }
            $slug = $base . '-' . $n++;
        }
    }
}
