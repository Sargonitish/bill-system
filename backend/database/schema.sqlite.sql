-- Hearth & Crumb Bakery Billing & Management System
-- SQLite 3 Normalized Schema (21 tables, matches MySQL schema 1:1)

PRAGMA foreign_keys = ON;

CREATE TABLE IF NOT EXISTS roles (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    name TEXT NOT NULL UNIQUE,
    label TEXT NOT NULL,
    permissions_json TEXT NULL,
    created_at TEXT NOT NULL DEFAULT (datetime('now', 'localtime')),
    updated_at TEXT NOT NULL DEFAULT (datetime('now', 'localtime'))
);

CREATE TABLE IF NOT EXISTS users (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    role_id INTEGER NOT NULL,
    full_name TEXT NOT NULL,
    email TEXT NOT NULL UNIQUE,
    phone TEXT NULL,
    password_hash TEXT NOT NULL,
    is_active INTEGER NOT NULL DEFAULT 1,
    can_view_all_bills INTEGER NOT NULL DEFAULT 0,
    last_login_at TEXT NULL,
    created_at TEXT NOT NULL DEFAULT (datetime('now', 'localtime')),
    updated_at TEXT NOT NULL DEFAULT (datetime('now', 'localtime')),
    FOREIGN KEY (role_id) REFERENCES roles(id) ON UPDATE CASCADE ON DELETE RESTRICT
);
CREATE INDEX IF NOT EXISTS idx_users_role ON users(role_id);

CREATE TABLE IF NOT EXISTS categories (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    name TEXT NOT NULL,
    slug TEXT NOT NULL UNIQUE,
    description TEXT NULL,
    image_path TEXT NULL,
    sort_order INTEGER NOT NULL DEFAULT 0,
    is_active INTEGER NOT NULL DEFAULT 1,
    created_at TEXT NOT NULL DEFAULT (datetime('now', 'localtime')),
    updated_at TEXT NOT NULL DEFAULT (datetime('now', 'localtime'))
);
CREATE INDEX IF NOT EXISTS idx_categories_active_order ON categories(is_active, sort_order);

CREATE TABLE IF NOT EXISTS products (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    sku TEXT NOT NULL UNIQUE,
    category_id INTEGER NOT NULL,
    name TEXT NOT NULL,
    slug TEXT NOT NULL UNIQUE,
    description TEXT NULL,
    selling_price REAL NOT NULL DEFAULT 0.00,
    purchase_cost REAL NOT NULL DEFAULT 0.00,
    unit TEXT NOT NULL DEFAULT 'piece' CHECK (unit IN ('piece','kg','gram','packet','box','litre')),
    min_stock_level REAL NOT NULL DEFAULT 5.000,
    status TEXT NOT NULL DEFAULT 'active' CHECK (status IN ('active','inactive')),
    is_available INTEGER NOT NULL DEFAULT 1,
    is_featured INTEGER NOT NULL DEFAULT 0,
    is_popular INTEGER NOT NULL DEFAULT 0,
    deleted_at TEXT NULL,
    created_at TEXT NOT NULL DEFAULT (datetime('now', 'localtime')),
    updated_at TEXT NOT NULL DEFAULT (datetime('now', 'localtime')),
    FOREIGN KEY (category_id) REFERENCES categories(id) ON UPDATE CASCADE ON DELETE RESTRICT
);
CREATE INDEX IF NOT EXISTS idx_products_category ON products(category_id);
CREATE INDEX IF NOT EXISTS idx_products_status ON products(status, is_available, deleted_at);

CREATE TABLE IF NOT EXISTS product_images (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    product_id INTEGER NOT NULL,
    image_path TEXT NOT NULL,
    alt_text TEXT NULL,
    is_primary INTEGER NOT NULL DEFAULT 0,
    sort_order INTEGER NOT NULL DEFAULT 0,
    created_at TEXT NOT NULL DEFAULT (datetime('now', 'localtime')),
    FOREIGN KEY (product_id) REFERENCES products(id) ON UPDATE CASCADE ON DELETE CASCADE
);
CREATE INDEX IF NOT EXISTS idx_product_images_product ON product_images(product_id, is_primary);

CREATE TABLE IF NOT EXISTS inventory (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    product_id INTEGER NOT NULL UNIQUE,
    available_quantity REAL NOT NULL DEFAULT 0.000,
    updated_at TEXT NOT NULL DEFAULT (datetime('now', 'localtime')),
    FOREIGN KEY (product_id) REFERENCES products(id) ON UPDATE CASCADE ON DELETE CASCADE
);

CREATE TABLE IF NOT EXISTS inventory_transactions (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    product_id INTEGER NOT NULL,
    type TEXT NOT NULL CHECK (type IN ('stock_in','stock_out','adjustment','sale','sale_return')),
    quantity_change REAL NOT NULL,
    quantity_before REAL NOT NULL,
    quantity_after REAL NOT NULL,
    unit_cost REAL NULL,
    reference_type TEXT NULL,
    reference_id INTEGER NULL,
    notes TEXT NULL,
    created_by INTEGER NULL,
    created_at TEXT NOT NULL DEFAULT (datetime('now', 'localtime')),
    FOREIGN KEY (product_id) REFERENCES products(id) ON UPDATE CASCADE ON DELETE RESTRICT,
    FOREIGN KEY (created_by) REFERENCES users(id) ON UPDATE CASCADE ON DELETE SET NULL
);
CREATE INDEX IF NOT EXISTS idx_inv_tx_product_date ON inventory_transactions(product_id, created_at);
CREATE INDEX IF NOT EXISTS idx_inv_tx_type ON inventory_transactions(type);

CREATE TABLE IF NOT EXISTS invoices (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    invoice_number TEXT NOT NULL UNIQUE,
    cashier_id INTEGER NOT NULL,
    customer_name TEXT NULL,
    customer_phone TEXT NULL,
    subtotal REAL NOT NULL DEFAULT 0.00,
    discount_type TEXT NOT NULL DEFAULT 'none' CHECK (discount_type IN ('none','flat','percent')),
    discount_value REAL NOT NULL DEFAULT 0.00,
    discount_amount REAL NOT NULL DEFAULT 0.00,
    tax_rate REAL NOT NULL DEFAULT 0.00,
    tax_inclusive INTEGER NOT NULL DEFAULT 0,
    tax_amount REAL NOT NULL DEFAULT 0.00,
    grand_total REAL NOT NULL DEFAULT 0.00,
    payment_method TEXT NOT NULL DEFAULT 'cash' CHECK (payment_method IN ('cash','upi','card','other')),
    cash_received REAL NOT NULL DEFAULT 0.00,
    change_due REAL NOT NULL DEFAULT 0.00,
    status TEXT NOT NULL DEFAULT 'completed' CHECK (status IN ('completed','cancelled','refunded')),
    cancel_reason TEXT NULL,
    cancelled_by INTEGER NULL,
    cancelled_at TEXT NULL,
    notes TEXT NULL,
    created_at TEXT NOT NULL DEFAULT (datetime('now', 'localtime')),
    FOREIGN KEY (cashier_id) REFERENCES users(id) ON UPDATE CASCADE ON DELETE RESTRICT,
    FOREIGN KEY (cancelled_by) REFERENCES users(id) ON UPDATE CASCADE ON DELETE SET NULL
);
CREATE INDEX IF NOT EXISTS idx_invoices_date_status ON invoices(created_at, status);
CREATE INDEX IF NOT EXISTS idx_invoices_cashier ON invoices(cashier_id);
CREATE INDEX IF NOT EXISTS idx_invoices_payment ON invoices(payment_method);

CREATE TABLE IF NOT EXISTS invoice_items (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    invoice_id INTEGER NOT NULL,
    product_id INTEGER NOT NULL,
    product_name_snapshot TEXT NOT NULL,
    sku_snapshot TEXT NOT NULL,
    unit_snapshot TEXT NOT NULL,
    quantity REAL NOT NULL,
    unit_price REAL NOT NULL,
    purchase_cost REAL NOT NULL DEFAULT 0.00,
    item_discount REAL NOT NULL DEFAULT 0.00,
    line_total REAL NOT NULL,
    created_at TEXT NOT NULL DEFAULT (datetime('now', 'localtime')),
    FOREIGN KEY (invoice_id) REFERENCES invoices(id) ON UPDATE CASCADE ON DELETE RESTRICT,
    FOREIGN KEY (product_id) REFERENCES products(id) ON UPDATE CASCADE ON DELETE RESTRICT
);
CREATE INDEX IF NOT EXISTS idx_inv_items_invoice ON invoice_items(invoice_id);
CREATE INDEX IF NOT EXISTS idx_inv_items_product ON invoice_items(product_id);

CREATE TABLE IF NOT EXISTS payments (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    invoice_id INTEGER NOT NULL,
    method TEXT NOT NULL CHECK (method IN ('cash','upi','card','other')),
    amount REAL NOT NULL,
    reference_number TEXT NULL,
    status TEXT NOT NULL DEFAULT 'paid' CHECK (status IN ('paid','refunded')),
    received_at TEXT NOT NULL DEFAULT (datetime('now', 'localtime')),
    created_by INTEGER NULL,
    FOREIGN KEY (invoice_id) REFERENCES invoices(id) ON UPDATE CASCADE ON DELETE RESTRICT,
    FOREIGN KEY (created_by) REFERENCES users(id) ON UPDATE CASCADE ON DELETE SET NULL
);
CREATE INDEX IF NOT EXISTS idx_payments_invoice ON payments(invoice_id);
CREATE INDEX IF NOT EXISTS idx_payments_method_date ON payments(method, received_at);

CREATE TABLE IF NOT EXISTS expense_categories (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    name TEXT NOT NULL UNIQUE,
    description TEXT NULL,
    is_active INTEGER NOT NULL DEFAULT 1,
    created_at TEXT NOT NULL DEFAULT (datetime('now', 'localtime')),
    updated_at TEXT NOT NULL DEFAULT (datetime('now', 'localtime'))
);

CREATE TABLE IF NOT EXISTS expenses (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    expense_category_id INTEGER NOT NULL,
    name TEXT NOT NULL,
    amount REAL NOT NULL,
    expense_date TEXT NOT NULL,
    description TEXT NULL,
    created_by INTEGER NULL,
    deleted_at TEXT NULL,
    created_at TEXT NOT NULL DEFAULT (datetime('now', 'localtime')),
    updated_at TEXT NOT NULL DEFAULT (datetime('now', 'localtime')),
    FOREIGN KEY (expense_category_id) REFERENCES expense_categories(id) ON UPDATE CASCADE ON DELETE RESTRICT,
    FOREIGN KEY (created_by) REFERENCES users(id) ON UPDATE CASCADE ON DELETE SET NULL
);
CREATE INDEX IF NOT EXISTS idx_expenses_date ON expenses(expense_date, deleted_at);
CREATE INDEX IF NOT EXISTS idx_expenses_category ON expenses(expense_category_id);

CREATE TABLE IF NOT EXISTS website_settings (
    id INTEGER PRIMARY KEY,
    site_title TEXT NOT NULL,
    meta_description TEXT NULL,
    hero_badge TEXT NULL,
    hero_title TEXT NOT NULL,
    hero_subtitle TEXT NULL,
    hero_cta_label TEXT NULL,
    hero_cta_link TEXT NULL,
    hero_image_path TEXT NULL,
    about_title TEXT NULL,
    about_summary TEXT NULL,
    about_story TEXT NULL,
    about_mission TEXT NULL,
    about_image_path TEXT NULL,
    why_choose_us_json TEXT NULL,
    contact_email TEXT NULL,
    contact_phone TEXT NULL,
    contact_whatsapp TEXT NULL,
    map_embed_url TEXT NULL,
    social_links_json TEXT NULL,
    footer_about TEXT NULL,
    footer_copyright TEXT NULL,
    privacy_policy_html TEXT NULL,
    terms_conditions_html TEXT NULL,
    updated_at TEXT NOT NULL DEFAULT (datetime('now', 'localtime'))
);

CREATE TABLE IF NOT EXISTS website_sections (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    section_key TEXT NOT NULL UNIQUE,
    title TEXT NOT NULL,
    subtitle TEXT NULL,
    section_type TEXT NOT NULL DEFAULT 'custom',
    content_json TEXT NULL,
    sort_order INTEGER NOT NULL DEFAULT 0,
    is_enabled INTEGER NOT NULL DEFAULT 1,
    is_system INTEGER NOT NULL DEFAULT 0,
    created_at TEXT NOT NULL DEFAULT (datetime('now', 'localtime')),
    updated_at TEXT NOT NULL DEFAULT (datetime('now', 'localtime'))
);
CREATE INDEX IF NOT EXISTS idx_ws_order ON website_sections(is_enabled, sort_order);

CREATE TABLE IF NOT EXISTS website_banners (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    title TEXT NOT NULL,
    subtitle TEXT NULL,
    image_path TEXT NOT NULL,
    link_url TEXT NULL,
    cta_label TEXT NULL,
    placement TEXT NOT NULL DEFAULT 'hero',
    sort_order INTEGER NOT NULL DEFAULT 0,
    is_active INTEGER NOT NULL DEFAULT 1,
    created_at TEXT NOT NULL DEFAULT (datetime('now', 'localtime')),
    updated_at TEXT NOT NULL DEFAULT (datetime('now', 'localtime'))
);

CREATE TABLE IF NOT EXISTS website_gallery (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    title TEXT NOT NULL,
    caption TEXT NULL,
    category_tag TEXT NULL,
    image_path TEXT NOT NULL,
    sort_order INTEGER NOT NULL DEFAULT 0,
    is_active INTEGER NOT NULL DEFAULT 1,
    created_at TEXT NOT NULL DEFAULT (datetime('now', 'localtime')),
    updated_at TEXT NOT NULL DEFAULT (datetime('now', 'localtime'))
);

CREATE TABLE IF NOT EXISTS offers (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    title TEXT NOT NULL,
    slug TEXT NOT NULL UNIQUE,
    badge_text TEXT NULL,
    description TEXT NULL,
    discount_label TEXT NULL,
    banner_image_path TEXT NULL,
    starts_at TEXT NULL,
    ends_at TEXT NULL,
    is_active INTEGER NOT NULL DEFAULT 1,
    is_featured INTEGER NOT NULL DEFAULT 0,
    created_at TEXT NOT NULL DEFAULT (datetime('now', 'localtime')),
    updated_at TEXT NOT NULL DEFAULT (datetime('now', 'localtime'))
);

CREATE TABLE IF NOT EXISTS business_settings (
    id INTEGER PRIMARY KEY,
    bakery_name TEXT NOT NULL,
    logo_path TEXT NULL,
    address TEXT NULL,
    phone TEXT NULL,
    email TEXT NULL,
    gstin TEXT NULL,
    currency_code TEXT NOT NULL DEFAULT 'INR',
    currency_symbol TEXT NOT NULL DEFAULT '₹',
    tax_enabled INTEGER NOT NULL DEFAULT 1,
    tax_label TEXT NOT NULL DEFAULT 'GST',
    tax_rate REAL NOT NULL DEFAULT 5.00,
    tax_inclusive INTEGER NOT NULL DEFAULT 0,
    invoice_prefix TEXT NOT NULL DEFAULT 'HCB',
    invoice_include_year INTEGER NOT NULL DEFAULT 1,
    invoice_next_number INTEGER NOT NULL DEFAULT 1,
    invoice_padding INTEGER NOT NULL DEFAULT 4,
    default_receipt_format TEXT NOT NULL DEFAULT '80mm' CHECK (default_receipt_format IN ('80mm','a4')),
    receipt_header_text TEXT NULL,
    receipt_footer_text TEXT NULL,
    show_gstin_on_receipt INTEGER NOT NULL DEFAULT 1,
    show_cashier_on_receipt INTEGER NOT NULL DEFAULT 1,
    payment_methods_json TEXT NULL,
    opening_hours_json TEXT NULL,
    updated_at TEXT NOT NULL DEFAULT (datetime('now', 'localtime'))
);

CREATE TABLE IF NOT EXISTS audit_logs (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    user_id INTEGER NULL,
    action TEXT NOT NULL,
    entity_type TEXT NOT NULL,
    entity_id TEXT NULL,
    summary TEXT NOT NULL,
    old_values_json TEXT NULL,
    new_values_json TEXT NULL,
    ip_address TEXT NULL,
    user_agent TEXT NULL,
    created_at TEXT NOT NULL DEFAULT (datetime('now', 'localtime')),
    FOREIGN KEY (user_id) REFERENCES users(id) ON UPDATE CASCADE ON DELETE SET NULL
);
CREATE INDEX IF NOT EXISTS idx_audit_user_date ON audit_logs(user_id, created_at);
CREATE INDEX IF NOT EXISTS idx_audit_entity ON audit_logs(entity_type, entity_id);

CREATE TABLE IF NOT EXISTS login_attempts (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    email TEXT NOT NULL,
    ip_address TEXT NOT NULL,
    attempted_at TEXT NOT NULL DEFAULT (datetime('now', 'localtime')),
    succeeded INTEGER NOT NULL DEFAULT 0
);
CREATE INDEX IF NOT EXISTS idx_login_attempts_lookup ON login_attempts(email, ip_address, attempted_at);

CREATE TABLE IF NOT EXISTS contact_messages (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    sender_name TEXT NOT NULL,
    sender_email TEXT NOT NULL,
    sender_phone TEXT NULL,
    subject TEXT NULL,
    message TEXT NOT NULL,
    is_read INTEGER NOT NULL DEFAULT 0,
    created_at TEXT NOT NULL DEFAULT (datetime('now', 'localtime'))
);
CREATE INDEX IF NOT EXISTS idx_contact_messages_read ON contact_messages(is_read, created_at);

CREATE TABLE IF NOT EXISTS cake_orders (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    order_number TEXT NOT NULL UNIQUE,
    customer_name TEXT NOT NULL,
    customer_phone TEXT NOT NULL,
    customer_email TEXT NULL,
    flavor TEXT NOT NULL,
    weight_kg REAL NOT NULL DEFAULT 1.00,
    eggless INTEGER NOT NULL DEFAULT 0,
    tiers INTEGER NOT NULL DEFAULT 1,
    message_on_cake TEXT NULL,
    design_notes TEXT NULL,
    reference_image_path TEXT NULL,
    pickup_date TEXT NOT NULL,
    pickup_time TEXT NOT NULL DEFAULT '16:00',
    delivery_type TEXT NOT NULL DEFAULT 'pickup' CHECK (delivery_type IN ('pickup','delivery')),
    delivery_address TEXT NULL,
    total_amount REAL NOT NULL DEFAULT 0.00,
    advance_paid REAL NOT NULL DEFAULT 0.00,
    balance_due REAL NOT NULL DEFAULT 0.00,
    advance_payment_method TEXT NULL CHECK (advance_payment_method IS NULL OR advance_payment_method IN ('cash','upi','card','other')),
    final_payment_method TEXT NULL CHECK (final_payment_method IS NULL OR final_payment_method IN ('cash','upi','card','other')),
    status TEXT NOT NULL DEFAULT 'pending' CHECK (status IN ('pending','confirmed','baking','decorating','ready','delivered','cancelled')),
    source TEXT NOT NULL DEFAULT 'counter' CHECK (source IN ('counter','website')),
    created_by INTEGER NULL,
    created_at TEXT NOT NULL DEFAULT (datetime('now', 'localtime')),
    updated_at TEXT NOT NULL DEFAULT (datetime('now', 'localtime')),
    FOREIGN KEY (created_by) REFERENCES users(id) ON UPDATE CASCADE ON DELETE SET NULL
);
CREATE INDEX IF NOT EXISTS idx_cake_orders_pickup ON cake_orders(pickup_date, status);
CREATE INDEX IF NOT EXISTS idx_cake_orders_status ON cake_orders(status, created_at);
