<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Database;
use App\Core\Money;
use App\Core\Request;
use App\Core\Response;

final class PublicSiteController
{
    public static function site(Request $request): void
    {
        $website = Database::fetchOne('SELECT * FROM website_settings WHERE id = 1') ?: [];
        $business = Database::fetchOne(
            'SELECT bakery_name, logo_path, address, phone, email, currency_code, currency_symbol, opening_hours_json
             FROM business_settings WHERE id = 1'
        ) ?: [];

        $website['why_choose_us'] = json_decode((string) ($website['why_choose_us_json'] ?? '[]'), true) ?: [];
        $website['social_links'] = json_decode((string) ($website['social_links_json'] ?? '[]'), true) ?: [];
        unset($website['why_choose_us_json'], $website['social_links_json']);

        $business['opening_hours'] = json_decode((string) ($business['opening_hours_json'] ?? '[]'), true) ?: [];
        unset($business['opening_hours_json']);

        $sections = Database::fetchAll(
            'SELECT id, section_key, title, subtitle, section_type, content_json, sort_order, is_enabled, is_system
             FROM website_sections
             WHERE is_enabled = 1
             ORDER BY sort_order ASC, id ASC'
        );
        foreach ($sections as &$s) {
            $s['id'] = (int) $s['id'];
            $s['sort_order'] = (int) $s['sort_order'];
            $s['is_enabled'] = (bool) $s['is_enabled'];
            $s['is_system'] = (bool) $s['is_system'];
            $s['content'] = json_decode((string) ($s['content_json'] ?? '{}'), true) ?: [];
            unset($s['content_json']);
        }

        $banners = Database::fetchAll(
            'SELECT id, title, subtitle, image_path, link_url, cta_label, placement, sort_order
             FROM website_banners WHERE is_active = 1 ORDER BY sort_order ASC, id ASC'
        );
        $categories = Database::fetchAll(
            'SELECT c.id, c.name, c.slug, c.description, c.image_path, c.sort_order,
                    (SELECT COUNT(*) FROM products p WHERE p.category_id = c.id AND p.deleted_at IS NULL AND p.status = \'active\') AS product_count
             FROM categories c WHERE c.is_active = 1 ORDER BY c.sort_order ASC, c.name ASC'
        );

        $featured = self::queryPublicProducts('AND p.is_featured = 1', [], 6);
        $popular = self::queryPublicProducts('AND p.is_popular = 1', [], 8);

        $today = date('Y-m-d');
        $offers = Database::fetchAll(
            'SELECT * FROM offers
             WHERE is_active = 1 AND (starts_at IS NULL OR starts_at = \'\' OR starts_at <= ?) AND (ends_at IS NULL OR ends_at = \'\' OR ends_at >= ?)
             ORDER BY is_featured DESC, id DESC',
            [$today, $today]
        );
        $gallery = Database::fetchAll(
            'SELECT id, title, caption, category_tag, image_path, sort_order
             FROM website_gallery WHERE is_active = 1 ORDER BY sort_order ASC, id DESC'
        );

        Response::ok([
            'business' => $business,
            'website' => $website,
            'sections' => $sections,
            'banners' => $banners,
            'categories' => $categories,
            'featured_products' => $featured,
            'popular_products' => $popular,
            'offers' => $offers,
            'gallery' => $gallery,
        ]);
    }

    public static function products(Request $request): void
    {
        $extraWhere = '';
        $params = [];

        $search = trim((string) $request->query('search', ''));
        if ($search !== '') {
            $extraWhere .= ' AND (LOWER(p.name) LIKE LOWER(?) OR LOWER(COALESCE(p.description, \'\')) LIKE LOWER(?))';
            $params[] = '%' . $search . '%';
            $params[] = '%' . $search . '%';
        }

        $categorySlug = trim((string) $request->query('category', ''));
        if ($categorySlug !== '') {
            $extraWhere .= ' AND c.slug = ?';
            $params[] = $categorySlug;
        }

        $availability = trim((string) $request->query('availability', ''));
        if ($availability === 'in_stock') {
            $extraWhere .= ' AND p.is_available = 1 AND COALESCE(inv.available_quantity, 0) > 0';
        }

        $items = self::queryPublicProducts($extraWhere, $params, 200);
        Response::ok($items);
    }

    public static function productBySlug(Request $request): void
    {
        $slug = trim($request->param('slug'));
        $items = self::queryPublicProducts('AND p.slug = ?', [$slug], 1);
        if (empty($items)) {
            Response::error('Product not found.', 404);
        }
        $product = $items[0];
        $product['images'] = Database::fetchAll(
            'SELECT id, image_path, alt_text, is_primary FROM product_images WHERE product_id = ? ORDER BY is_primary DESC, sort_order ASC',
            [$product['id']]
        );
        Response::ok($product);
    }

    public static function categories(Request $request): void
    {
        $rows = Database::fetchAll(
            'SELECT c.id, c.name, c.slug, c.description, c.image_path, c.sort_order,
                    (SELECT COUNT(*) FROM products p WHERE p.category_id = c.id AND p.deleted_at IS NULL AND p.status = \'active\') AS product_count
             FROM categories c WHERE c.is_active = 1 ORDER BY c.sort_order ASC, c.name ASC'
        );
        Response::ok($rows);
    }

    public static function offers(Request $request): void
    {
        $today = date('Y-m-d');
        $rows = Database::fetchAll(
            'SELECT * FROM offers
             WHERE is_active = 1 AND (starts_at IS NULL OR starts_at = \'\' OR starts_at <= ?) AND (ends_at IS NULL OR ends_at = \'\' OR ends_at >= ?)
             ORDER BY is_featured DESC, id DESC',
            [$today, $today]
        );
        Response::ok($rows);
    }

    public static function gallery(Request $request): void
    {
        $rows = Database::fetchAll(
            'SELECT id, title, caption, category_tag, image_path, sort_order
             FROM website_gallery WHERE is_active = 1 ORDER BY sort_order ASC, id DESC'
        );
        Response::ok($rows);
    }

    /**
     * @param array<int, mixed> $params
     * @return array<int, array<string, mixed>>
     */
    private static function queryPublicProducts(string $extraWhere, array $params, int $limit): array
    {
        $rows = Database::fetchAll(
            "SELECT p.id, p.sku, p.category_id, c.name AS category_name, c.slug AS category_slug,
                    p.name, p.slug, p.description, p.selling_price, p.unit, p.min_stock_level,
                    p.is_available, p.is_featured, p.is_popular,
                    COALESCE(inv.available_quantity, 0) AS available_quantity,
                    (SELECT pi.image_path FROM product_images pi WHERE pi.product_id = p.id ORDER BY pi.is_primary DESC, pi.sort_order ASC, pi.id ASC LIMIT 1) AS primary_image
             FROM products p
             INNER JOIN categories c ON c.id = p.category_id
             LEFT JOIN inventory inv ON inv.product_id = p.id
             WHERE p.deleted_at IS NULL AND p.status = 'active' AND c.is_active = 1 {$extraWhere}
             ORDER BY p.is_featured DESC, p.is_popular DESC, p.name ASC
             LIMIT {$limit}",
            $params
        );

        foreach ($rows as &$r) {
            $qty = round((float) $r['available_quantity'], 3);
            $min = round((float) $r['min_stock_level'], 3);
            $avail = (bool) $r['is_available'] && $qty > 0;
            $r['id'] = (int) $r['id'];
            $r['category_id'] = (int) $r['category_id'];
            $r['selling_price'] = Money::round2((float) $r['selling_price']);
            $r['is_available'] = $avail;
            $r['is_featured'] = (bool) $r['is_featured'];
            $r['is_popular'] = (bool) $r['is_popular'];
            $r['availability_status'] = !$avail ? 'out_of_stock' : ($qty <= $min ? 'low_stock' : 'in_stock');
            unset($r['available_quantity'], $r['min_stock_level']);
        }

        return $rows;
    }
}
