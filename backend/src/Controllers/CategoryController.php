<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Database;
use App\Core\Request;
use App\Core\Response;
use App\Core\Validator;
use App\Services\AuditService;

final class CategoryController
{
    public static function index(Request $request): void
    {
        $rows = Database::fetchAll(
            'SELECT c.*, (SELECT COUNT(*) FROM products p WHERE p.category_id = c.id AND p.deleted_at IS NULL) AS product_count
             FROM categories c
             ORDER BY c.sort_order ASC, c.name ASC'
        );
        foreach ($rows as &$r) {
            $r['id'] = (int) $r['id'];
            $r['sort_order'] = (int) $r['sort_order'];
            $r['is_active'] = (bool) $r['is_active'];
            $r['product_count'] = (int) $r['product_count'];
        }
        Response::ok($rows);
    }

    public static function store(Request $request): void
    {
        $data = $request->all();
        $v = new Validator();
        if (!$v->validate($data, [
            'name' => ['required', 'string', 'min:2', 'max:100'],
            'description' => ['nullable', 'string', 'max:500'],
            'sort_order' => ['nullable', 'integer'],
        ])) {
            Response::validationError($v->errors());
        }

        $baseSlug = Validator::slugify((string) $data['name']);
        $slug = self::uniqueSlug($baseSlug);
        $isActive = isset($data['is_active']) ? ((int) (bool) $data['is_active']) : 1;

        Database::execute(
            'INSERT INTO categories (name, slug, description, image_path, sort_order, is_active, created_at, updated_at)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?)',
            [
                trim((string) $data['name']),
                $slug,
                trim((string) ($data['description'] ?? '')),
                ($data['image_path'] ?? '') !== '' ? trim((string) $data['image_path']) : null,
                (int) ($data['sort_order'] ?? 0),
                $isActive,
                Database::nowExpr(),
                Database::nowExpr(),
            ]
        );
        $id = Database::lastInsertId();
        $row = Database::fetchOne('SELECT * FROM categories WHERE id = ?', [$id]);
        AuditService::log($request->userId(), 'category.created', 'category', $id, "Created category {$data['name']}", null, $row, $request);
        Response::created($row, 'Category created successfully.');
    }

    public static function update(Request $request): void
    {
        $id = (int) $request->param('id');
        $existing = Database::fetchOne('SELECT * FROM categories WHERE id = ?', [$id]);
        if ($existing === null) {
            Response::error('Category not found.', 404);
        }

        $data = $request->all();
        $v = new Validator();
        if (!$v->validate($data, [
            'name' => ['required', 'string', 'min:2', 'max:100'],
            'description' => ['nullable', 'string', 'max:500'],
            'sort_order' => ['nullable', 'integer'],
        ])) {
            Response::validationError($v->errors());
        }

        $slug = $existing['slug'];
        if (strtolower(trim((string) $data['name'])) !== strtolower((string) $existing['name'])) {
            $slug = self::uniqueSlug(Validator::slugify((string) $data['name']), $id);
        }

        $isActive = isset($data['is_active']) ? ((int) (bool) $data['is_active']) : (int) $existing['is_active'];
        $imagePath = array_key_exists('image_path', $data)
            ? (($data['image_path'] ?? '') !== '' ? trim((string) $data['image_path']) : null)
            : $existing['image_path'];

        Database::execute(
            'UPDATE categories SET name = ?, slug = ?, description = ?, image_path = ?, sort_order = ?, is_active = ?, updated_at = ? WHERE id = ?',
            [
                trim((string) $data['name']),
                $slug,
                trim((string) ($data['description'] ?? '')),
                $imagePath,
                (int) ($data['sort_order'] ?? $existing['sort_order']),
                $isActive,
                Database::nowExpr(),
                $id,
            ]
        );
        $updated = Database::fetchOne('SELECT * FROM categories WHERE id = ?', [$id]);
        AuditService::log($request->userId(), 'category.updated', 'category', $id, "Updated category {$data['name']}", $existing, $updated, $request);
        Response::ok($updated, 'Category updated successfully.');
    }

    public static function destroy(Request $request): void
    {
        $id = (int) $request->param('id');
        $existing = Database::fetchOne('SELECT * FROM categories WHERE id = ?', [$id]);
        if ($existing === null) {
            Response::error('Category not found.', 404);
        }

        $count = (int) Database::fetchColumn('SELECT COUNT(*) FROM products WHERE category_id = ? AND deleted_at IS NULL', [$id]);
        if ($count > 0) {
            Response::error("Cannot delete category while {$count} active product(s) belong to it.", 409);
        }

        // If soft-deleted products reference it, deactivate instead of deleting FK target
        $anyCount = (int) Database::fetchColumn('SELECT COUNT(*) FROM products WHERE category_id = ?', [$id]);
        if ($anyCount > 0) {
            Database::execute('UPDATE categories SET is_active = 0, updated_at = ? WHERE id = ?', [Database::nowExpr(), $id]);
            AuditService::log($request->userId(), 'category.deactivated', 'category', $id, "Deactivated category {$existing['name']} (historical products attached)", $existing, null, $request);
            Response::ok(null, 'Category deactivated because archived products reference it.');
        }

        Database::execute('DELETE FROM categories WHERE id = ?', [$id]);
        AuditService::log($request->userId(), 'category.deleted', 'category', $id, "Deleted category {$existing['name']}", $existing, null, $request);
        Response::ok(null, 'Category deleted successfully.');
    }

    private static function uniqueSlug(string $base, ?int $ignoreId = null): string
    {
        $slug = $base;
        $n = 2;
        while (true) {
            $sql = $ignoreId !== null
                ? 'SELECT id FROM categories WHERE slug = ? AND id != ?'
                : 'SELECT id FROM categories WHERE slug = ?';
            $params = $ignoreId !== null ? [$slug, $ignoreId] : [$slug];
            if (Database::fetchOne($sql, $params) === null) {
                return $slug;
            }
            $slug = $base . '-' . $n++;
        }
    }
}
