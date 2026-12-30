<?php
declare(strict_types=1);

use App\Core\Database;
use App\Core\FileUploader;
use App\Core\Money;

require_once dirname(__DIR__) . '/src/bootstrap.php';

$appConfig = require dirname(__DIR__) . '/config/app.php';
FileUploader::ensureUploadProtection((string) $appConfig['upload_dir']);

$existingAdmin = Database::fetchOne('SELECT id FROM users WHERE email = ?', ['admin@hearthandcrumb.in']);
if ($existingAdmin !== null) {
    // Ensure v2 sample cake orders exist if upgrading an already-seeded database
    $cakeCount = (int) Database::fetchColumn('SELECT COUNT(*) FROM cake_orders');
    if ($cakeCount === 0) {
        $adminId = (int) $existingAdmin['id'];
        $yr = date('Y');
        $today = date('Y-m-d');
        $tomorrow = date('Y-m-d', strtotime('+1 day'));
        $nextWeek = date('Y-m-d', strtotime('+3 days'));
        $sampleCakes = [
            ["CK-{$yr}-0001", 'Ananya Rao', '+91 98451 22310', 'ananya@example.com', 'Belgian Dark Chocolate Truffle', 1.5, 0, 1, 'Happy 30th Birthday Aarav!', 'Semi-naked ganache finish with fresh berries on top.', $today, '17:30', 'pickup', null, 1950.00, 1000.00, 950.00, 'upi', 'decorating', 'counter'],
            ["CK-{$yr}-0002", 'Karthik Shetty', '+91 98802 55412', 'karthik@example.com', 'Red Velvet Cream Cheese', 1.0, 1, 1, 'Happy Anniversary Mom & Dad', 'Classic cream cheese rosettes with red velvet crumb border.', $today, '19:00', 'pickup', null, 1400.00, 1400.00, 0.00, 'card', 'ready', 'counter'],
            ["CK-{$yr}-0003", 'Divya Menon', '+91 97410 88219', 'divya@example.com', 'Vanilla Bean & Fresh Strawberry', 2.0, 1, 2, 'Happy Birthday Mira', 'Two-tier pastel cream buttercream with gold leaf accents.', $tomorrow, '15:00', 'delivery', '18 HAL 2nd Stage, Indiranagar, Bengaluru', 2900.00, 1500.00, 1400.00, 'upi', 'confirmed', 'counter'],
            ["CK-{$yr}-0004", 'Rohan Kulkarni', '+91 99001 33490', 'rohan.k@example.com', 'Salted Caramel Hazelnut Crunch', 1.0, 0, 1, 'Congrats on the New Home!', 'Requested via website form; awaiting counter confirmation.', $nextWeek, '18:00', 'pickup', null, 1550.00, 0.00, 1550.00, null, 'pending', 'website'],
        ];
        foreach ($sampleCakes as $c) {
            Database::execute(
                'INSERT INTO cake_orders (
                    order_number, customer_name, customer_phone, customer_email, flavor, weight_kg, eggless, tiers,
                    message_on_cake, design_notes, pickup_date, pickup_time, delivery_type, delivery_address,
                    total_amount, advance_paid, balance_due, advance_payment_method, status, source, created_by
                ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
                array_merge($c, [$adminId])
            );
        }
        echo "Seeded 4 sample custom cake orders.\n";
    }
    echo "Database already seeded (admin@hearthandcrumb.in exists). Skipping base seed.\n";
    exit(0);
}

Database::transaction(function (): void {
    // 1. Roles
    Database::execute(
        'INSERT INTO roles (name, label, permissions_json) VALUES (?, ?, ?)',
        ['super_admin', 'Super Admin', json_encode(['*'])]
    );
    $superAdminRoleId = Database::lastInsertId();

    Database::execute(
        'INSERT INTO roles (name, label, permissions_json) VALUES (?, ?, ?)',
        ['cashier', 'Cashier', json_encode(['pos.create', 'products.read', 'invoices.print', 'invoices.read_own'])]
    );
    $cashierRoleId = Database::lastInsertId();

    // 2. Users (Argon2id with bcrypt fallback)
    $algo = defined('PASSWORD_ARGON2ID') ? PASSWORD_ARGON2ID : PASSWORD_BCRYPT;
    $adminHash = password_hash('Admin@1234', $algo);
    $cashierHash = password_hash('Cashier@1234', $algo);

    Database::execute(
        'INSERT INTO users (role_id, full_name, email, phone, password_hash, is_active, can_view_all_bills) VALUES (?, ?, ?, ?, ?, 1, 1)',
        [$superAdminRoleId, 'Meera Nair', 'admin@hearthandcrumb.in', '+91 98201 44510', $adminHash]
    );
    $adminId = Database::lastInsertId();

    Database::execute(
        'INSERT INTO users (role_id, full_name, email, phone, password_hash, is_active, can_view_all_bills) VALUES (?, ?, ?, ?, ?, 1, 0)',
        [$cashierRoleId, 'Rohan Verma', 'cashier@hearthandcrumb.in', '+91 98201 44522', $cashierHash]
    );
    $cashierId = Database::lastInsertId();

    // 3. Business Settings
    $openingHours = [
        ['day' => 'Monday', 'open' => '07:30', 'close' => '21:30', 'closed' => false],
        ['day' => 'Tuesday', 'open' => '07:30', 'close' => '21:30', 'closed' => false],
        ['day' => 'Wednesday', 'open' => '07:30', 'close' => '21:30', 'closed' => false],
        ['day' => 'Thursday', 'open' => '07:30', 'close' => '21:30', 'closed' => false],
        ['day' => 'Friday', 'open' => '07:30', 'close' => '22:00', 'closed' => false],
        ['day' => 'Saturday', 'open' => '08:00', 'close' => '22:30', 'closed' => false],
        ['day' => 'Sunday', 'open' => '08:00', 'close' => '21:00', 'closed' => false],
    ];
    $paymentMethods = [
        ['key' => 'cash', 'label' => 'Cash', 'enabled' => true],
        ['key' => 'upi', 'label' => 'UPI', 'enabled' => true],
        ['key' => 'card', 'label' => 'Card', 'enabled' => true],
        ['key' => 'other', 'label' => 'Other', 'enabled' => true],
    ];

    Database::execute(
        'INSERT INTO business_settings (
            id, bakery_name, logo_path, address, phone, email, gstin,
            currency_code, currency_symbol, tax_enabled, tax_label, tax_rate, tax_inclusive,
            invoice_prefix, invoice_include_year, invoice_next_number, invoice_padding,
            default_receipt_format, receipt_header_text, receipt_footer_text,
            show_gstin_on_receipt, show_cashier_on_receipt, payment_methods_json, opening_hours_json
        ) VALUES (1, ?, ?, ?, ?, ?, ?, ?, ?, 1, ?, 5.00, 0, ?, 1, 17, 4, ?, ?, ?, 1, 1, ?, ?)',
        [
            'Hearth & Crumb Bakery',
            null,
            '42 Indiranagar 100 Feet Road, Bengaluru, Karnataka 560038',
            '+91 80 4123 7890',
            'hello@hearthandcrumb.in',
            '29AABCH1234F1Z5',
            'INR',
            '₹',
            'GST',
            'HCB',
            '80mm',
            'Baked fresh every morning with stone-milled flour.',
            'Thank you for visiting Hearth & Crumb. Keep fresh bread in linen.',
            json_encode($paymentMethods),
            json_encode($openingHours),
        ]
    );

    // 4. Website Settings
    $whyChooseUs = [
        ['title' => 'Slow-Fermented Craft', 'description' => 'Every sourdough loaf rests for 36 hours before entering our stone deck oven.', 'icon' => 'clock'],
        ['title' => 'Honest Ingredients', 'description' => 'Cultured butter, single-origin couverture chocolate, and regional stone-milled grains.', 'icon' => 'wheat'],
        ['title' => 'Baked Through the Day', 'description' => 'Small morning, noon, and evening batches so the counter stays crisp and warm.', 'icon' => 'flame'],
        ['title' => 'Zero Shortcuts', 'description' => 'No artificial improvers, palm oil, or premixes in our breads, cakes, or pastries.', 'icon' => 'shield'],
    ];
    $socialLinks = [
        ['platform' => 'instagram', 'label' => 'Instagram', 'url' => 'https://instagram.com/hearthandcrumb'],
        ['platform' => 'facebook', 'label' => 'Facebook', 'url' => 'https://facebook.com/hearthandcrumb'],
        ['platform' => 'whatsapp', 'label' => 'WhatsApp', 'url' => 'https://wa.me/918041237890'],
    ];
    $privacyHtml = '<p>Hearth &amp; Crumb Bakery collects contact details solely to respond to bakery inquiries submitted through our website contact form.</p><p>We do not sell, rent, or share customer phone numbers or email addresses with third-party marketers. In-store billing records are retained solely for statutory accounting and warranty purposes.</p><p>To request correction or removal of an inquiry message, email hello@hearthandcrumb.in.</p>';
    $termsHtml = '<p>All menu prices listed on this website are indicative in-store prices in INR and exclude applicable GST unless stated otherwise. Product availability updates live from our bakery counter.</p><p>Custom cake bookings require 48 hours advance notice at the shop counter or by telephone. Special seasonal offers apply only during the published validity dates and cannot be combined unless specified.</p>';

    Database::execute(
        'INSERT INTO website_settings (
            id, site_title, meta_description, hero_badge, hero_title, hero_subtitle,
            hero_cta_label, hero_cta_link, hero_image_path,
            about_title, about_summary, about_story, about_mission, about_image_path,
            why_choose_us_json, contact_email, contact_phone, contact_whatsapp, map_embed_url,
            social_links_json, footer_about, footer_copyright, privacy_policy_html, terms_conditions_html
        ) VALUES (1, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
        [
            'Hearth & Crumb Bakery | Artisan Breads, Cakes & Pastries',
            'Freshly baked sourdough breads, celebration cakes, butter croissants, and hand-roasted coffee in Indiranagar, Bengaluru.',
            'Baked fresh daily from 7:30 AM',
            'Warm loaves and honest pastry from a neighborhood oven.',
            'Slow-fermented sourdough, cultured-butter viennoiserie, and small-batch celebration cakes crafted daily in Indiranagar.',
            'Explore Today\'s Bake',
            '/products',
            '/uploads/seed/hero-bakery.jpg',
            'Grain, patience, and an open deck oven',
            'Founded in 2019 as a four-table neighborhood bakehouse, Hearth & Crumb brings classical lamination and long-fermentation bread craft to daily family tables.',
            'Our bakers arrive at 4:00 AM every morning to shape naturally leavened country loaves, fold laminated pastry dough with cultured butter, and whisk small-batch ganache. Every loaf leaves the oven crisp, blistered, and unhurried. We publish live availability directly from our shop counter so you can see what is cooling on the racks before you walk over.',
            'To make honest, additive-free baking a dependable everyday ritual for our neighborhood.',
            '/uploads/seed/about-baker.jpg',
            json_encode($whyChooseUs),
            'hello@hearthandcrumb.in',
            '+91 80 4123 7890',
            '+91 98201 44510',
            'https://maps.google.com/?q=Indiranagar+100+Feet+Road+Bengaluru',
            json_encode($socialLinks),
            'Neighborhood artisan bakehouse serving slow-fermented breads, layered cakes, and crisp morning pastries since 2019.',
            'Copyright 2026 Hearth & Crumb Bakery. All rights reserved.',
            $privacyHtml,
            $termsHtml,
        ]
    );

    // 5. Homepage Sections (all 10 core sections)
    $sections = [
        ['hero', 'Hero Showcase', 'Baked fresh daily from 7:30 AM', 'hero', ['layout' => 'split'], 1, 1, 1],
        ['featured_products', 'Featured Today', 'Small-batch favorites pulled straight from our morning racks.', 'featured_products', ['limit' => 5], 2, 1, 1],
        ['categories', 'Browse by Craft', 'Six distinct kitchen stations under one warm roof.', 'categories', ['limit' => 6], 3, 1, 1],
        ['popular_products', 'Popular Counter Picks', 'The loaves, pastries, and bakes our regulars ask for first.', 'popular_products', ['limit' => 6], 4, 1, 1],
        ['offers', 'Seasonal Offers', 'Limited-run bake bundles and weekday counter specials.', 'offers', ['limit' => 4], 5, 1, 1],
        ['about', 'About Hearth & Crumb', 'Craft rooted in patience, flour quality, and warmth.', 'about', [], 6, 1, 1],
        ['why_choose_us', 'Why Choose Us', 'What separates a real bakehouse loaf from mass production.', 'why_choose_us', [], 7, 1, 1],
        ['gallery', 'From the Bakehouse', 'Quiet snapshots of our oven deck, display case, and cooling racks.', 'gallery', ['limit' => 6], 8, 1, 1],
        ['contact', 'Visit the Bakery', 'Find us on 100 Feet Road, Indiranagar.', 'contact', [], 9, 1, 1],
        ['hours', 'Opening Hours', 'Fresh batches at 7:30 AM, 12:30 PM, and 4:30 PM.', 'hours', [], 10, 1, 1],
    ];
    foreach ($sections as [$key, $title, $subtitle, $type, $content, $order, $enabled, $sys]) {
        Database::execute(
            'INSERT INTO website_sections (section_key, title, subtitle, section_type, content_json, sort_order, is_enabled, is_system) VALUES (?, ?, ?, ?, ?, ?, ?, ?)',
            [$key, $title, $subtitle, $type, json_encode($content), $order, $enabled, $sys]
        );
    }

    // 6. Banners & Gallery
    Database::execute(
        'INSERT INTO website_banners (title, subtitle, image_path, link_url, cta_label, placement, sort_order, is_active) VALUES (?, ?, ?, ?, ?, ?, 1, 1)',
        ['Morning Sourdough Drop', 'Fresh country boules and baguettes out at 8:00 AM daily.', '/uploads/seed/hero-bakery.jpg', '/products', 'Browse Breads', 'hero']
    );
    Database::execute(
        'INSERT INTO website_banners (title, subtitle, image_path, link_url, cta_label, placement, sort_order, is_active) VALUES (?, ?, ?, ?, ?, ?, 2, 1)',
        ['Weekend Pastry Box', 'Pick any 6 viennoiserie items and save 15% all weekend.', '/uploads/seed/cat-breads.jpg', '/offers', 'See Offers', 'promo']
    );

    $galleryItems = [
        ['Sunlit Counter', 'Morning loaves arranged before opening bell.', 'Interior', '/uploads/seed/hero-bakery.jpg', 1],
        ['Baker at the Bench', 'Shaping slow-fermented sourdough boules by hand.', 'Craft', '/uploads/seed/about-baker.jpg', 2],
        ['Scored Country Sourdough', 'Blistered crust from 36-hour cold fermentation.', 'Breads', '/uploads/seed/cat-breads.jpg', 3],
        ['Belgian Truffle Cakes', 'Rich ganache cakes finished with fresh berries.', 'Cakes', '/uploads/seed/cat-cakes.jpg', 4],
        ['Morning Viennoiserie', 'Cultured-butter croissants and almond danishes.', 'Pastries', '/uploads/seed/cat-pastries.jpg', 5],
        ['Small-Batch Cookies', 'Dark chocolate chip and pistachio shortbread.', 'Cookies', '/uploads/seed/cat-cookies.jpg', 6],
    ];
    foreach ($galleryItems as [$title, $caption, $tag, $img, $order]) {
        Database::execute(
            'INSERT INTO website_gallery (title, caption, category_tag, image_path, sort_order, is_active) VALUES (?, ?, ?, ?, ?, 1)',
            [$title, $caption, $tag, $img, $order]
        );
    }

    // 7. Offers
    $offers = [
        ['Weekend Croissant Box', 'weekend-croissant-box', 'Save 15%', 'Mix and match any six butter croissants, pain au chocolat, or almond danishes every Saturday and Sunday.', '15% off box of 6', '/uploads/seed/hero-bakery.jpg', date('Y-m-01'), date('Y-m-d', strtotime('+60 days')), 1, 1],
        ['Early Bird Loaf & Coffee', 'early-bird-loaf-coffee', 'Morning Special', 'Pair any country sourdough loaf with a cappuccino between 7:30 AM and 10:00 AM on weekdays.', 'Rs. 60 combo saving', '/uploads/seed/cat-breads.jpg', date('Y-m-01'), date('Y-m-d', strtotime('+45 days')), 1, 1],
        ['Birthday Cake Pre-Order', 'birthday-cake-preorder', 'Free Message Plaque', 'Reserve a 1 kg truffle or red velvet celebration cake 48 hours ahead and enjoy a complimentary chocolate plaque.', 'Free plaque + candle pack', '/uploads/seed/hero-bakery.jpg', date('Y-m-01'), date('Y-m-d', strtotime('+90 days')), 1, 0],
        ['Evening Bread Hour', 'evening-bread-hour', 'After 7 PM', 'Take home remaining daily sandwich loaves and baguettes at 20% off during our final hour.', '20% off daily loaves', '/uploads/seed/cat-breads.jpg', date('Y-m-01'), date('Y-m-d', strtotime('+30 days')), 1, 0],
    ];
    foreach ($offers as [$title, $slug, $badge, $desc, $discLabel, $img, $start, $end, $active, $featured]) {
        Database::execute(
            'INSERT INTO offers (title, slug, badge_text, description, discount_label, banner_image_path, starts_at, ends_at, is_active, is_featured) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
            [$title, $slug, $badge, $desc, $discLabel, $img, $start, $end, $active, $featured]
        );
    }

    // 8. Categories (6 categories)
    $catData = [
        ['Artisan Breads', 'artisan-breads', 'Slow-fermented sourdough, baguettes, and seeded sandwich loaves.', '/uploads/seed/cat-breads.jpg', 1],
        ['Celebration Cakes', 'celebration-cakes', 'Layered dark chocolate, berry, and classic sponge cakes.', '/uploads/seed/cat-cakes.jpg', 2],
        ['Pastries & Viennoiserie', 'pastries-viennoiserie', 'Cultured-butter croissants, danishes, and flaky tea cakes.', '/uploads/seed/cat-pastries.jpg', 3],
        ['Cookies & Biscuits', 'cookies-biscuits', 'Chunky chocolate chip cookies, shortbread, and crisp rusks.', '/uploads/seed/cat-cookies.jpg', 4],
        ['Savories & Puffs', 'savories-puffs', 'Oven-baked herb focaccia, vegetable puffs, and cheese straws.', '/uploads/seed/cat-pastries.jpg', 5],
        ['Coffee & Drinks', 'coffee-drinks', 'Fresh espresso drinks, iced cold brew, and bottled milk.', '/uploads/seed/hero-bakery.jpg', 6],
    ];
    $catIds = [];
    foreach ($catData as [$name, $slug, $desc, $img, $order]) {
        Database::execute(
            'INSERT INTO categories (name, slug, description, image_path, sort_order, is_active) VALUES (?, ?, ?, ?, ?, 1)',
            [$name, $slug, $desc, $img, $order]
        );
        $catIds[$slug] = Database::lastInsertId();
    }

    // 9. Products (18 items across all 6 units: piece, kg, gram, packet, box, litre)
    $products = [
        ['BRD-001', 'artisan-breads', 'Country Sourdough Boule', 'country-sourdough-boule', 'Naturally leavened whole-wheat and stone-milled white boule with blistered crust.', 280.00, 110.00, 'piece', 18, 6, 1, 1, 1, '/uploads/seed/cat-breads.jpg'],
        ['BRD-002', 'artisan-breads', 'French Crusty Baguette', 'french-crusty-baguette', 'Traditional crisp baguette with open honeycomb crumb.', 140.00, 52.00, 'piece', 14, 5, 1, 0, 1, '/uploads/seed/cat-breads.jpg'],
        ['BRD-003', 'artisan-breads', 'Multigrain Sandwich Loaf', 'multigrain-sandwich-loaf', 'Soft daily loaf topped with flax, sunflower, and pumpkin seeds.', 180.00, 74.00, 'piece', 4, 6, 1, 0, 0, '/uploads/seed/cat-breads.jpg'],
        ['BRD-004', 'artisan-breads', 'Garlic Rosemary Focaccia', 'garlic-rosemary-focaccia', 'Olive-oil dimpled slab bread finished with sea salt and fresh herbs.', 220.00, 88.00, 'piece', 10, 4, 1, 1, 0, '/uploads/seed/cat-breads.jpg'],
        ['CAK-001', 'celebration-cakes', 'Belgian Truffle Cake', 'belgian-truffle-cake', '70% dark chocolate ganache layered with moist cocoa sponge.', 1250.00, 580.00, 'kg', 6, 2, 1, 1, 1, '/uploads/seed/cat-cakes.jpg'],
        ['CAK-002', 'celebration-cakes', 'Red Velvet Cream Cheese Cake', 'red-velvet-cake', 'Velvety cocoa sponge filled with whipped mascarpone and cream cheese.', 1350.00, 620.00, 'kg', 3, 2, 1, 0, 1, '/uploads/seed/cat-cakes.jpg'],
        ['CAK-003', 'celebration-cakes', 'Seasonal Berry Almond Tart', 'seasonal-berry-almond-tart', 'Frangipane tart crowned with fresh macerated berries.', 420.00, 185.00, 'piece', 0, 3, 0, 0, 0, '/uploads/seed/cat-cakes.jpg'],
        ['PST-001', 'pastries-viennoiserie', 'Classic Butter Croissant', 'classic-butter-croissant', 'Three-day laminated croissant made with cultured French butter.', 135.00, 50.00, 'piece', 24, 8, 1, 1, 1, '/uploads/seed/cat-pastries.jpg'],
        ['PST-002', 'pastries-viennoiserie', 'Pain au Chocolat', 'pain-au-chocolat', 'Flaky pastry wrapped around twin dark chocolate batons.', 165.00, 64.00, 'piece', 16, 6, 1, 0, 1, '/uploads/seed/cat-pastries.jpg'],
        ['PST-003', 'pastries-viennoiserie', 'Cinnamon Cardamom Roll', 'cinnamon-cardamom-roll', 'Soft brioche spiral glazed with vanilla bean icing.', 150.00, 55.00, 'piece', 5, 6, 1, 0, 0, '/uploads/seed/cat-pastries.jpg'],
        ['PST-004', 'pastries-viennoiserie', 'Assorted Pastry Box (6 Pc)', 'assorted-pastry-box', 'Curated box of croissants, danishes, and tea cakes.', 760.00, 310.00, 'box', 9, 3, 1, 1, 0, '/uploads/seed/cat-pastries.jpg'],
        ['CKY-001', 'cookies-biscuits', 'Sea Salt Choco Chip Cookies', 'sea-salt-choco-chip-cookies', 'Pack of crisp-edge, chewy-center dark chocolate cookies.', 240.00, 95.00, 'packet', 22, 6, 1, 0, 1, '/uploads/seed/cat-cookies.jpg'],
        ['CKY-002', 'cookies-biscuits', 'Roasted Pistachio Shortbread', 'pistachio-shortbread', 'Buttery bite-sized biscuits sold by weight.', 180.00, 72.00, 'gram', 1500, 400, 1, 0, 0, '/uploads/seed/cat-cookies.jpg'],
        ['CKY-003', 'cookies-biscuits', 'Cardamom Tea Rusk Pack', 'cardamom-tea-rusk', 'Double-baked golden rusks lightly spiced with green cardamom.', 160.00, 62.00, 'packet', 20, 5, 1, 0, 0, '/uploads/seed/cat-cookies.jpg'],
        ['SAV-001', 'savories-puffs', 'Flaky Vegetable Puff', 'flaky-vegetable-puff', 'Golden puff pastry filled with spiced seasonal vegetables.', 65.00, 24.00, 'piece', 28, 10, 1, 0, 1, '/uploads/seed/cat-pastries.jpg'],
        ['SAV-002', 'savories-puffs', 'Aged Cheddar Cheese Straws', 'aged-cheddar-cheese-straws', 'Twisted laminated pastry sticks baked crisp with cheddar.', 210.00, 82.00, 'box', 12, 4, 1, 0, 0, '/uploads/seed/cat-pastries.jpg'],
        ['BEV-001', 'coffee-drinks', 'Artisan Cappuccino', 'artisan-cappuccino', 'Double ristretto pulled over velvety micro-foamed milk.', 190.00, 58.00, 'piece', 50, 10, 1, 0, 1, '/uploads/seed/hero-bakery.jpg'],
        ['BEV-002', 'coffee-drinks', 'Cold Brew Coffee Bottle', 'cold-brew-bottle', '18-hour steeped Chikmagalur Arabica cold brew.', 480.00, 175.00, 'litre', 10, 3, 1, 0, 0, '/uploads/seed/hero-bakery.jpg'],
    ];

    $productRows = [];
    foreach ($products as [$sku, $catSlug, $name, $slug, $desc, $price, $cost, $unit, $qty, $minStock, $avail, $featured, $popular, $img]) {
        Database::execute(
            'INSERT INTO products (sku, category_id, name, slug, description, selling_price, purchase_cost, unit, min_stock_level, status, is_available, is_featured, is_popular)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
            [$sku, $catIds[$catSlug], $name, $slug, $desc, $price, $cost, $unit, $minStock, 'active', $avail, $featured, $popular]
        );
        $pid = Database::lastInsertId();
        Database::execute(
            'INSERT INTO product_images (product_id, image_path, alt_text, is_primary, sort_order) VALUES (?, ?, ?, 1, 1)',
            [$pid, $img, $name]
        );
        Database::execute(
            'INSERT INTO inventory (product_id, available_quantity) VALUES (?, ?)',
            [$pid, $qty]
        );
        if ($qty > 0) {
            Database::execute(
                'INSERT INTO inventory_transactions (product_id, type, quantity_change, quantity_before, quantity_after, unit_cost, reference_type, notes, created_by, created_at)
                 VALUES (?, ?, ?, 0, ?, ?, ?, ?, ?, ?)',
                [$pid, 'stock_in', $qty, $qty, $cost, 'opening_stock', 'Opening bakery inventory balance', $adminId, date('Y-m-d H:i:s', strtotime('-30 days'))]
            );
        }
        $productRows[$sku] = ['id' => $pid, 'name' => $name, 'price' => $price, 'cost' => $cost, 'unit' => $unit, 'sku' => $sku];
    }

    // 10. Expense Categories & Expenses (12 records)
    $expCats = [
        ['Raw Materials', 'Flour, butter, sugar, chocolate, yeast, dairy, and produce.'],
        ['Electricity', 'Oven deck power, refrigeration, and lighting bills.'],
        ['Employee Salaries', 'Monthly baker, kitchen helper, and cashier payroll.'],
        ['Shop Rent', 'Monthly retail bakery lease payment.'],
        ['Packaging Materials', 'Cake boxes, kraft bags, parchment, and stickers.'],
        ['Transportation', 'Ingredient delivery and local errand fuel costs.'],
        ['Other Expenses', 'Maintenance, cleaning supplies, and miscellaneous items.'],
    ];
    $expCatIds = [];
    foreach ($expCats as [$name, $desc]) {
        Database::execute('INSERT INTO expense_categories (name, description, is_active) VALUES (?, ?, 1)', [$name, $desc]);
        $expCatIds[$name] = Database::lastInsertId();
    }

    $expenses = [
        ['Raw Materials', 'Stone-Milled Flour & Grain Order', 18400.00, 1, 'Monthly organic flour sacks from mill'],
        ['Raw Materials', 'Cultured Butter & Dairy Supply', 14200.00, 3, 'Weekly butter, cream, and milk invoice'],
        ['Raw Materials', 'Belgian Couverture Chocolate', 9800.00, 6, '5 kg dark couverture blocks'],
        ['Packaging Materials', 'Kraft Bread Bags & Cake Boxes', 4650.00, 8, '1000 bags and 150 cake boxes'],
        ['Electricity', 'Commercial Deck Oven Electricity', 12900.00, 10, 'Monthly BESCOM utility bill'],
        ['Shop Rent', 'Indiranagar Storefront Rent', 42000.00, 12, 'Monthly premises rent'],
        ['Employee Salaries', 'Kitchen & Counter Staff Payroll', 58000.00, 14, 'Monthly staff salaries'],
        ['Transportation', 'Morning Delivery Van Fuel', 3200.00, 5, 'Diesel refill and tolls'],
        ['Other Expenses', 'Sanitation & Food-Safe Gloves', 1950.00, 2, 'Kitchen hygiene restock'],
        ['Raw Materials', 'Fresh Berries & Seasonal Fruit', 3850.00, 0, 'Today morning market purchase'],
        ['Packaging Materials', 'Thermal Receipt Paper Rolls', 880.00, 4, 'Pack of 20 rolls for 80mm printer'],
        ['Other Expenses', 'Mixer Blade Servicing', 1600.00, 18, 'Preventive dough mixer maintenance'],
    ];
    foreach ($expenses as [$cat, $name, $amt, $daysAgo, $desc]) {
        $dt = date('Y-m-d', strtotime("-{$daysAgo} days"));
        Database::execute(
            'INSERT INTO expenses (expense_category_id, name, amount, expense_date, description, created_by) VALUES (?, ?, ?, ?, ?, ?)',
            [$expCatIds[$cat], $name, $amt, $dt, $desc, $adminId]
        );
    }

    // 11. Historical Invoices (16 realistic bills spanning the last 25 days including today)
    $sampleBills = [
        [0, 'cash', [['BRD-001', 2], ['PST-001', 4], ['BEV-001', 2]], 'none', 0, 'Ananya Rao', $cashierId],
        [0, 'upi', [['CAK-001', 1], ['PST-004', 1]], 'flat', 50, 'Karthik Shetty', $cashierId],
        [0, 'card', [['BRD-002', 2], ['SAV-001', 4], ['CKY-001', 1]], 'none', 0, 'Walk-in Customer', $adminId],
        [1, 'upi', [['BRD-001', 3], ['PST-002', 3]], 'percent', 5, 'Divya Menon', $cashierId],
        [2, 'cash', [['CAK-002', 1], ['SAV-002', 2]], 'none', 0, 'Suresh Kumar', $cashierId],
        [3, 'card', [['PST-004', 2], ['BEV-002', 1]], 'flat', 100, 'Priya Iyer', $adminId],
        [4, 'upi', [['BRD-004', 2], ['CKY-001', 2], ['SAV-001', 3]], 'none', 0, 'Walk-in Customer', $cashierId],
        [5, 'cash', [['BRD-001', 2], ['PST-001', 5], ['CKY-003', 2]], 'none', 0, 'Arjun Reddy', $cashierId],
        [6, 'upi', [['CAK-001', 1], ['PST-003', 4]], 'percent', 10, 'Neha Sharma', $adminId],
        [8, 'card', [['BRD-002', 3], ['BRD-004', 2], ['BEV-001', 3]], 'none', 0, 'Walk-in Customer', $cashierId],
        [10, 'cash', [['SAV-001', 6], ['PST-001', 4], ['CKY-001', 2]], 'none', 0, 'Vikram Joshi', $cashierId],
        [12, 'upi', [['CAK-001', 1.5], ['SAV-002', 1]], 'flat', 120, 'Meenakshi Nair', $adminId],
        [14, 'other', [['PST-004', 3], ['BEV-002', 2]], 'percent', 5, 'Corporate Pantry Order', $adminId],
        [16, 'cash', [['BRD-001', 4], ['BRD-003', 2], ['PST-002', 4]], 'none', 0, 'Walk-in Customer', $cashierId],
        [19, 'upi', [['CAK-002', 1], ['PST-001', 6]], 'none', 0, 'Ritu Kapoor', $cashierId],
        [22, 'card', [['BRD-004', 3], ['CKY-003', 3], ['BEV-001', 2]], 'none', 0, 'Deepak Verma', $adminId],
    ];

    $year = date('Y');
    $seq = 1;
    foreach ($sampleBills as [$daysAgo, $method, $lineItems, $discType, $discVal, $customer, $userId]) {
        $hour = 9 + (($seq * 2) % 10);
        $min = ($seq * 13) % 60;
        $ts = date('Y-m-d', strtotime("-{$daysAgo} days")) . sprintf(' %02d:%02d:00', $hour, $min);
        $invNo = sprintf('HCB-%s-%04d', $year, $seq);

        $subtotalPaise = 0;
        $resolved = [];
        foreach ($lineItems as [$sku, $qty]) {
            $p = $productRows[$sku];
            $linePaise = Money::lineTotalPaise((float) $p['price'], (float) $qty, 0.0);
            $subtotalPaise += $linePaise;
            $resolved[] = ['p' => $p, 'qty' => (float) $qty, 'line_total' => Money::fromPaise($linePaise)];
        }

        $calc = Money::computeInvoiceTotals($subtotalPaise, $discType, (float) $discVal, true, 5.0, false, 0.0);
        $cashReceived = $method === 'cash' ? ceil($calc['grand_total'] / 100) * 100 : $calc['grand_total'];
        $changeDue = $method === 'cash' ? Money::round2($cashReceived - $calc['grand_total']) : 0.0;

        Database::execute(
            'INSERT INTO invoices (
                invoice_number, cashier_id, customer_name, subtotal, discount_type, discount_value, discount_amount,
                tax_rate, tax_inclusive, tax_amount, grand_total, payment_method, cash_received, change_due,
                status, created_at
            ) VALUES (?, ?, ?, ?, ?, ?, ?, 5.00, 0, ?, ?, ?, ?, ?, ?, ?)',
            [
                $invNo, $userId, $customer, $calc['subtotal'], $discType, $discVal, $calc['discount_amount'],
                $calc['tax_amount'], $calc['grand_total'], $method, $cashReceived, $changeDue, 'completed', $ts,
            ]
        );
        $invId = Database::lastInsertId();

        foreach ($resolved as $entry) {
            $p = $entry['p'];
            Database::execute(
                'INSERT INTO invoice_items (
                    invoice_id, product_id, product_name_snapshot, sku_snapshot, unit_snapshot,
                    quantity, unit_price, purchase_cost, item_discount, line_total, created_at
                ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, 0, ?, ?)',
                [$invId, $p['id'], $p['name'], $p['sku'], $p['unit'], $entry['qty'], $p['price'], $p['cost'], $entry['line_total'], $ts]
            );
        }

        Database::execute(
            'INSERT INTO payments (invoice_id, method, amount, reference_number, status, received_at, created_by) VALUES (?, ?, ?, ?, ?, ?, ?)',
            [$invId, $method, $calc['grand_total'], $method === 'upi' ? 'UPI' . rand(100000, 999999) : null, 'paid', $ts, $userId]
        );

        $seq++;
    }

    // 12. Sample contact message & initial audit log
    Database::execute(
        'INSERT INTO contact_messages (sender_name, sender_email, sender_phone, subject, message, is_read) VALUES (?, ?, ?, ?, ?, 0)',
        ['Kavita Deshmukh', 'kavita@example.com', '+91 98450 11223', 'Custom Anniversary Cake Inquiry', 'Hello, do you take custom 2 kg dark chocolate ganache cake orders for next Saturday afternoon?']
    );

    Database::execute(
        'INSERT INTO audit_logs (user_id, action, entity_type, entity_id, summary, ip_address) VALUES (?, ?, ?, ?, ?, ?)',
        [$adminId, 'system.seed', 'system', '1', 'Initial bakery database seeded with Hearth & Crumb catalog and sample records.', '127.0.0.1']
    );
});

echo "Seed complete: Hearth & Crumb Bakery data populated.\n";
echo "Super Admin: admin@hearthandcrumb.in / Admin@1234\n";
echo "Cashier:     cashier@hearthandcrumb.in / Cashier@1234\n";
