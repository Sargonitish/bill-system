<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Database;
use App\Core\FileUploader;
use App\Core\Request;
use App\Core\Response;
use App\Core\Validator;
use App\Services\AuditService;
use RuntimeException;

final class CmsController
{
    public static function upload(Request $request): void
    {
        $file = $request->file('image');
        if ($file === null) {
            Response::validationError(['image' => 'Please choose an image file.']);
        }
        $folder = trim((string) ($_POST['folder'] ?? 'cms'));
        if (!in_array($folder, ['cms', 'banners', 'gallery', 'offers', 'branding', 'categories', 'products'], true)) {
            $folder = 'cms';
        }
        $appConfig = require dirname(__DIR__, 2) . '/config/app.php';
        try {
            $path = FileUploader::uploadImage($file, $folder, (string) $appConfig['upload_dir'], (int) $appConfig['upload_max_bytes']);
        } catch (RuntimeException $e) {
            Response::error($e->getMessage(), 422);
        }

        AuditService::log($request->userId(), 'cms.upload', 'media', $folder, "Uploaded image to {$folder}", null, ['path' => $path], $request);
        Response::created(['image_path' => $path], 'Image uploaded.');
    }

    public static function getSettings(Request $request): void
    {
        $row = Database::fetchOne('SELECT * FROM website_settings WHERE id = 1') ?: [];
        $row['why_choose_us'] = json_decode((string) ($row['why_choose_us_json'] ?? '[]'), true) ?: [];
        $row['social_links'] = json_decode((string) ($row['social_links_json'] ?? '[]'), true) ?: [];
        unset($row['why_choose_us_json'], $row['social_links_json']);
        Response::ok($row);
    }

    public static function updateSettings(Request $request): void
    {
        $data = $request->all();
        $v = new Validator();
        if (!$v->validate($data, [
            'site_title' => ['required', 'string', 'min:2', 'max:180'],
            'hero_title' => ['required', 'string', 'min:2', 'max:200'],
        ])) {
            Response::validationError($v->errors());
        }

        $existing = Database::fetchOne('SELECT * FROM website_settings WHERE id = 1') ?: [];
        $whyJson = isset($data['why_choose_us']) && is_array($data['why_choose_us'])
            ? json_encode($data['why_choose_us'], JSON_UNESCAPED_UNICODE)
            : ($existing['why_choose_us_json'] ?? '[]');
        $socialJson = isset($data['social_links']) && is_array($data['social_links'])
            ? json_encode($data['social_links'], JSON_UNESCAPED_UNICODE)
            : ($existing['social_links_json'] ?? '[]');

        Database::execute(
            'UPDATE website_settings SET
                site_title = ?, meta_description = ?, hero_badge = ?, hero_title = ?, hero_subtitle = ?,
                hero_cta_label = ?, hero_cta_link = ?, hero_image_path = ?,
                about_title = ?, about_summary = ?, about_story = ?, about_mission = ?, about_image_path = ?,
                why_choose_us_json = ?, contact_email = ?, contact_phone = ?, contact_whatsapp = ?,
                map_embed_url = ?, social_links_json = ?, footer_about = ?, footer_copyright = ?,
                privacy_policy_html = ?, terms_conditions_html = ?, updated_at = ?
             WHERE id = 1',
            [
                trim((string) $data['site_title']),
                trim((string) ($data['meta_description'] ?? '')),
                trim((string) ($data['hero_badge'] ?? '')),
                trim((string) $data['hero_title']),
                trim((string) ($data['hero_subtitle'] ?? '')),
                trim((string) ($data['hero_cta_label'] ?? '')),
                trim((string) ($data['hero_cta_link'] ?? '/products')),
                ($data['hero_image_path'] ?? '') !== '' ? trim((string) $data['hero_image_path']) : ($existing['hero_image_path'] ?? null),
                trim((string) ($data['about_title'] ?? '')),
                trim((string) ($data['about_summary'] ?? '')),
                trim((string) ($data['about_story'] ?? '')),
                trim((string) ($data['about_mission'] ?? '')),
                ($data['about_image_path'] ?? '') !== '' ? trim((string) $data['about_image_path']) : ($existing['about_image_path'] ?? null),
                $whyJson,
                trim((string) ($data['contact_email'] ?? '')),
                trim((string) ($data['contact_phone'] ?? '')),
                trim((string) ($data['contact_whatsapp'] ?? '')),
                trim((string) ($data['map_embed_url'] ?? '')),
                $socialJson,
                trim((string) ($data['footer_about'] ?? '')),
                trim((string) ($data['footer_copyright'] ?? '')),
                (string) ($data['privacy_policy_html'] ?? ($existing['privacy_policy_html'] ?? '')),
                (string) ($data['terms_conditions_html'] ?? ($existing['terms_conditions_html'] ?? '')),
                Database::nowExpr(),
            ]
        );

        AuditService::log($request->userId(), 'cms.settings_updated', 'website_settings', 1, 'Updated public website settings and content', null, ['site_title' => $data['site_title']], $request);
        self::getSettings($request);
    }

    // --- Homepage Sections ---
    public static function listSections(Request $request): void
    {
        $rows = Database::fetchAll('SELECT * FROM website_sections ORDER BY sort_order ASC, id ASC');
        foreach ($rows as &$r) {
            $r['id'] = (int) $r['id'];
            $r['sort_order'] = (int) $r['sort_order'];
            $r['is_enabled'] = (bool) $r['is_enabled'];
            $r['is_system'] = (bool) $r['is_system'];
            $r['content'] = json_decode((string) ($r['content_json'] ?? '{}'), true) ?: [];
            unset($r['content_json']);
        }
        Response::ok($rows);
    }

    public static function storeSection(Request $request): void
    {
        $data = $request->all();
        $v = new Validator();
        if (!$v->validate($data, [
            'title' => ['required', 'string', 'min:2', 'max:180'],
            'subtitle' => ['nullable', 'string', 'max:255'],
        ])) {
            Response::validationError($v->errors());
        }

        $key = 'custom_' . Validator::slugify((string) $data['title']) . '_' . substr(bin2hex(random_bytes(2)), 0, 4);
        $maxOrder = (int) Database::fetchColumn('SELECT COALESCE(MAX(sort_order), 0) FROM website_sections');
        $content = isset($data['content']) && is_array($data['content']) ? $data['content'] : ['body' => (string) ($data['body'] ?? '')];

        Database::execute(
            'INSERT INTO website_sections (section_key, title, subtitle, section_type, content_json, sort_order, is_enabled, is_system, created_at, updated_at)
             VALUES (?, ?, ?, ?, ?, ?, ?, 0, ?, ?)',
            [
                $key,
                trim((string) $data['title']),
                trim((string) ($data['subtitle'] ?? '')),
                'custom',
                json_encode($content, JSON_UNESCAPED_UNICODE),
                (int) ($data['sort_order'] ?? ($maxOrder + 1)),
                isset($data['is_enabled']) ? (int) (bool) $data['is_enabled'] : 1,
                Database::nowExpr(),
                Database::nowExpr(),
            ]
        );
        $id = Database::lastInsertId();
        AuditService::log($request->userId(), 'cms.section_created', 'website_section', $id, "Added homepage section {$data['title']}", null, null, $request);
        $row = Database::fetchOne('SELECT * FROM website_sections WHERE id = ?', [$id]);
        Response::created($row, 'Homepage section added.');
    }

    public static function updateSection(Request $request): void
    {
        $id = (int) $request->param('id');
        $existing = Database::fetchOne('SELECT * FROM website_sections WHERE id = ?', [$id]);
        if ($existing === null) {
            Response::error('Section not found.', 404);
        }

        $data = $request->all();
        $title = trim((string) ($data['title'] ?? $existing['title']));
        $subtitle = trim((string) ($data['subtitle'] ?? $existing['subtitle']));
        $sortOrder = isset($data['sort_order']) ? (int) $data['sort_order'] : (int) $existing['sort_order'];
        $isEnabled = array_key_exists('is_enabled', $data) ? (int) (bool) $data['is_enabled'] : (int) $existing['is_enabled'];
        $contentJson = isset($data['content']) && is_array($data['content'])
            ? json_encode($data['content'], JSON_UNESCAPED_UNICODE)
            : $existing['content_json'];

        Database::execute(
            'UPDATE website_sections SET title = ?, subtitle = ?, content_json = ?, sort_order = ?, is_enabled = ?, updated_at = ? WHERE id = ?',
            [$title, $subtitle, $contentJson, $sortOrder, $isEnabled, Database::nowExpr(), $id]
        );
        AuditService::log($request->userId(), 'cms.section_updated', 'website_section', $id, "Updated section {$title}", null, ['is_enabled' => (bool) $isEnabled], $request);
        $updated = Database::fetchOne('SELECT * FROM website_sections WHERE id = ?', [$id]);
        if ($updated !== null) {
            $updated['is_enabled'] = (bool) $updated['is_enabled'];
            $updated['is_system'] = (bool) $updated['is_system'];
            $updated['content'] = json_decode((string) ($updated['content_json'] ?? '{}'), true) ?: [];
            unset($updated['content_json']);
        }
        Response::ok($updated, 'Homepage section updated.');
    }

    public static function destroySection(Request $request): void
    {
        $id = (int) $request->param('id');
        $existing = Database::fetchOne('SELECT * FROM website_sections WHERE id = ?', [$id]);
        if ($existing === null) {
            Response::error('Section not found.', 404);
        }
        if ((int) $existing['is_system'] === 1) {
            Response::error('Core system sections cannot be deleted. Disable the section instead.', 409);
        }
        Database::execute('DELETE FROM website_sections WHERE id = ?', [$id]);
        AuditService::log($request->userId(), 'cms.section_deleted', 'website_section', $id, "Deleted custom section {$existing['title']}", $existing, null, $request);
        Response::ok(null, 'Custom section deleted.');
    }

    public static function reorderSections(Request $request): void
    {
        $ids = $request->input('ordered_ids', []);
        if (!is_array($ids)) {
            Response::validationError(['ordered_ids' => 'Provide an ordered list of section IDs.']);
        }
        Database::transaction(function () use ($ids): void {
            $order = 1;
            foreach ($ids as $id) {
                Database::execute('UPDATE website_sections SET sort_order = ?, updated_at = ? WHERE id = ?', [$order++, Database::nowExpr(), (int) $id]);
            }
        });
        AuditService::log($request->userId(), 'cms.sections_reordered', 'website_section', null, 'Reordered homepage sections', null, ['ordered_ids' => $ids], $request);
        self::listSections($request);
    }

    // --- Banners ---
    public static function listBanners(Request $request): void
    {
        $rows = Database::fetchAll('SELECT * FROM website_banners ORDER BY sort_order ASC, id DESC');
        foreach ($rows as &$r) {
            $r['id'] = (int) $r['id'];
            $r['is_active'] = (bool) $r['is_active'];
        }
        Response::ok($rows);
    }

    public static function storeBanner(Request $request): void
    {
        $data = $request->all();
        $v = new Validator();
        if (!$v->validate($data, [
            'title' => ['required', 'string', 'min:2', 'max:180'],
            'image_path' => ['required', 'string'],
        ])) {
            Response::validationError($v->errors());
        }
        Database::execute(
            'INSERT INTO website_banners (title, subtitle, image_path, link_url, cta_label, placement, sort_order, is_active, created_at, updated_at)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
            [
                trim((string) $data['title']),
                trim((string) ($data['subtitle'] ?? '')),
                trim((string) $data['image_path']),
                trim((string) ($data['link_url'] ?? '/products')),
                trim((string) ($data['cta_label'] ?? 'Learn More')),
                trim((string) ($data['placement'] ?? 'hero')),
                (int) ($data['sort_order'] ?? 0),
                isset($data['is_active']) ? (int) (bool) $data['is_active'] : 1,
                Database::nowExpr(),
                Database::nowExpr(),
            ]
        );
        $id = Database::lastInsertId();
        Response::created(Database::fetchOne('SELECT * FROM website_banners WHERE id = ?', [$id]), 'Banner created.');
    }

    public static function updateBanner(Request $request): void
    {
        $id = (int) $request->param('id');
        $existing = Database::fetchOne('SELECT * FROM website_banners WHERE id = ?', [$id]);
        if ($existing === null) {
            Response::error('Banner not found.', 404);
        }
        $data = $request->all();
        Database::execute(
            'UPDATE website_banners SET title = ?, subtitle = ?, image_path = ?, link_url = ?, cta_label = ?, placement = ?, sort_order = ?, is_active = ?, updated_at = ? WHERE id = ?',
            [
                trim((string) ($data['title'] ?? $existing['title'])),
                trim((string) ($data['subtitle'] ?? $existing['subtitle'])),
                trim((string) ($data['image_path'] ?? $existing['image_path'])),
                trim((string) ($data['link_url'] ?? $existing['link_url'])),
                trim((string) ($data['cta_label'] ?? $existing['cta_label'])),
                trim((string) ($data['placement'] ?? $existing['placement'])),
                (int) ($data['sort_order'] ?? $existing['sort_order']),
                array_key_exists('is_active', $data) ? (int) (bool) $data['is_active'] : (int) $existing['is_active'],
                Database::nowExpr(),
                $id,
            ]
        );
        Response::ok(Database::fetchOne('SELECT * FROM website_banners WHERE id = ?', [$id]), 'Banner updated.');
    }

    public static function destroyBanner(Request $request): void
    {
        $id = (int) $request->param('id');
        Database::execute('DELETE FROM website_banners WHERE id = ?', [$id]);
        Response::ok(null, 'Banner deleted.');
    }

    // --- Gallery ---
    public static function listGallery(Request $request): void
    {
        $rows = Database::fetchAll('SELECT * FROM website_gallery ORDER BY sort_order ASC, id DESC');
        foreach ($rows as &$r) {
            $r['id'] = (int) $r['id'];
            $r['is_active'] = (bool) $r['is_active'];
        }
        Response::ok($rows);
    }

    public static function storeGallery(Request $request): void
    {
        $data = $request->all();
        $v = new Validator();
        if (!$v->validate($data, [
            'title' => ['required', 'string', 'min:2', 'max:150'],
            'image_path' => ['required', 'string'],
        ])) {
            Response::validationError($v->errors());
        }
        Database::execute(
            'INSERT INTO website_gallery (title, caption, category_tag, image_path, sort_order, is_active, created_at, updated_at)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?)',
            [
                trim((string) $data['title']),
                trim((string) ($data['caption'] ?? '')),
                trim((string) ($data['category_tag'] ?? 'Bakehouse')),
                trim((string) $data['image_path']),
                (int) ($data['sort_order'] ?? 0),
                isset($data['is_active']) ? (int) (bool) $data['is_active'] : 1,
                Database::nowExpr(),
                Database::nowExpr(),
            ]
        );
        $id = Database::lastInsertId();
        Response::created(Database::fetchOne('SELECT * FROM website_gallery WHERE id = ?', [$id]), 'Gallery photo added.');
    }

    public static function destroyGallery(Request $request): void
    {
        $id = (int) $request->param('id');
        Database::execute('DELETE FROM website_gallery WHERE id = ?', [$id]);
        Response::ok(null, 'Gallery photo removed.');
    }

    // --- Offers ---
    public static function listOffers(Request $request): void
    {
        $rows = Database::fetchAll('SELECT * FROM offers ORDER BY is_featured DESC, id DESC');
        foreach ($rows as &$r) {
            $r['id'] = (int) $r['id'];
            $r['is_active'] = (bool) $r['is_active'];
            $r['is_featured'] = (bool) $r['is_featured'];
        }
        Response::ok($rows);
    }

    public static function storeOffer(Request $request): void
    {
        $data = $request->all();
        $v = new Validator();
        if (!$v->validate($data, [
            'title' => ['required', 'string', 'min:2', 'max:160'],
            'description' => ['required', 'string', 'min:4', 'max:1000'],
        ])) {
            Response::validationError($v->errors());
        }
        $slug = Validator::slugify((string) $data['title']) . '-' . substr(bin2hex(random_bytes(2)), 0, 4);
        Database::execute(
            'INSERT INTO offers (title, slug, badge_text, description, discount_label, banner_image_path, starts_at, ends_at, is_active, is_featured, created_at, updated_at)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
            [
                trim((string) $data['title']),
                $slug,
                trim((string) ($data['badge_text'] ?? 'Special Offer')),
                trim((string) $data['description']),
                trim((string) ($data['discount_label'] ?? '')),
                ($data['banner_image_path'] ?? '') !== '' ? trim((string) $data['banner_image_path']) : null,
                ($data['starts_at'] ?? '') !== '' ? trim((string) $data['starts_at']) : null,
                ($data['ends_at'] ?? '') !== '' ? trim((string) $data['ends_at']) : null,
                isset($data['is_active']) ? (int) (bool) $data['is_active'] : 1,
                isset($data['is_featured']) ? (int) (bool) $data['is_featured'] : 0,
                Database::nowExpr(),
                Database::nowExpr(),
            ]
        );
        $id = Database::lastInsertId();
        AuditService::log($request->userId(), 'cms.offer_created', 'offer', $id, "Created offer {$data['title']}", null, null, $request);
        Response::created(Database::fetchOne('SELECT * FROM offers WHERE id = ?', [$id]), 'Offer created.');
    }

    public static function updateOffer(Request $request): void
    {
        $id = (int) $request->param('id');
        $existing = Database::fetchOne('SELECT * FROM offers WHERE id = ?', [$id]);
        if ($existing === null) {
            Response::error('Offer not found.', 404);
        }
        $data = $request->all();
        Database::execute(
            'UPDATE offers SET title = ?, badge_text = ?, description = ?, discount_label = ?, banner_image_path = ?, starts_at = ?, ends_at = ?, is_active = ?, is_featured = ?, updated_at = ? WHERE id = ?',
            [
                trim((string) ($data['title'] ?? $existing['title'])),
                trim((string) ($data['badge_text'] ?? $existing['badge_text'])),
                trim((string) ($data['description'] ?? $existing['description'])),
                trim((string) ($data['discount_label'] ?? $existing['discount_label'])),
                array_key_exists('banner_image_path', $data) ? (($data['banner_image_path'] ?? '') !== '' ? trim((string) $data['banner_image_path']) : null) : $existing['banner_image_path'],
                array_key_exists('starts_at', $data) ? (($data['starts_at'] ?? '') !== '' ? trim((string) $data['starts_at']) : null) : $existing['starts_at'],
                array_key_exists('ends_at', $data) ? (($data['ends_at'] ?? '') !== '' ? trim((string) $data['ends_at']) : null) : $existing['ends_at'],
                array_key_exists('is_active', $data) ? (int) (bool) $data['is_active'] : (int) $existing['is_active'],
                array_key_exists('is_featured', $data) ? (int) (bool) $data['is_featured'] : (int) $existing['is_featured'],
                Database::nowExpr(),
                $id,
            ]
        );
        Response::ok(Database::fetchOne('SELECT * FROM offers WHERE id = ?', [$id]), 'Offer updated.');
    }

    public static function destroyOffer(Request $request): void
    {
        $id = (int) $request->param('id');
        Database::execute('DELETE FROM offers WHERE id = ?', [$id]);
        Response::ok(null, 'Offer deleted.');
    }
}
