export interface User {
  id: number;
  role_id: number;
  full_name: string;
  email: string;
  phone: string | null;
  is_active: boolean;
  can_view_all_bills: boolean;
  role_name: 'super_admin' | 'cashier';
  role_label: string;
  last_login_at?: string | null;
  created_at?: string;
}

export interface OpeningHour {
  day: string;
  open: string;
  close: string;
  closed: boolean;
}

export interface PaymentMethodConfig {
  key: 'cash' | 'upi' | 'card' | 'other';
  label: string;
  enabled: boolean;
}

export interface BusinessSettings {
  bakery_name: string;
  logo_path: string | null;
  address: string;
  phone: string;
  email: string;
  gstin?: string;
  currency_code: string;
  currency_symbol: string;
  tax_enabled?: boolean;
  tax_label?: string;
  tax_rate?: number;
  tax_inclusive?: boolean;
  invoice_prefix?: string;
  invoice_include_year?: boolean;
  invoice_next_number?: number;
  invoice_padding?: number;
  default_receipt_format?: '80mm' | 'a4';
  receipt_header_text?: string;
  receipt_footer_text?: string;
  show_gstin_on_receipt?: boolean;
  show_cashier_on_receipt?: boolean;
  payment_methods?: PaymentMethodConfig[];
  opening_hours?: OpeningHour[];
  db_driver?: string;
}

export interface WhyChooseUsItem {
  title: string;
  description: string;
  icon: string;
}

export interface SocialLinkItem {
  platform: string;
  label: string;
  url: string;
}

export interface WebsiteSettings {
  site_title: string;
  meta_description: string;
  hero_badge: string;
  hero_title: string;
  hero_subtitle: string;
  hero_cta_label: string;
  hero_cta_link: string;
  hero_image_path: string | null;
  about_title: string;
  about_summary: string;
  about_story: string;
  about_mission: string;
  about_image_path: string | null;
  why_choose_us: WhyChooseUsItem[];
  contact_email: string;
  contact_phone: string;
  contact_whatsapp: string;
  map_embed_url: string;
  social_links: SocialLinkItem[];
  footer_about: string;
  footer_copyright: string;
  privacy_policy_html: string;
  terms_conditions_html: string;
}

export interface WebsiteSection {
  id: number;
  section_key: string;
  title: string;
  subtitle: string;
  section_type: string;
  content: Record<string, unknown>;
  sort_order: number;
  is_enabled: boolean;
  is_system: boolean;
}

export interface WebsiteBanner {
  id: number;
  title: string;
  subtitle: string;
  image_path: string;
  link_url: string;
  cta_label: string;
  placement: string;
  sort_order: number;
  is_active: boolean;
}

export interface GalleryItem {
  id: number;
  title: string;
  caption: string;
  category_tag: string;
  image_path: string;
  sort_order: number;
  is_active?: boolean;
}

export interface OfferItem {
  id: number;
  title: string;
  slug: string;
  badge_text: string;
  description: string;
  discount_label: string;
  banner_image_path: string | null;
  starts_at: string | null;
  ends_at: string | null;
  is_active: boolean;
  is_featured: boolean;
}

export interface Category {
  id: number;
  name: string;
  slug: string;
  description: string;
  image_path: string | null;
  sort_order: number;
  is_active: boolean;
  product_count?: number;
}

export interface Product {
  id: number;
  sku: string;
  category_id: number;
  category_name: string;
  category_slug?: string;
  name: string;
  slug: string;
  description: string;
  selling_price: number;
  purchase_cost?: number;
  unit: 'piece' | 'kg' | 'gram' | 'packet' | 'box' | 'litre';
  available_quantity?: number;
  min_stock_level?: number;
  stock_state?: 'in_stock' | 'low_stock' | 'out_of_stock';
  availability_status?: 'in_stock' | 'low_stock' | 'out_of_stock';
  status?: 'active' | 'inactive';
  is_available: boolean;
  is_featured: boolean;
  is_popular: boolean;
  primary_image: string | null;
  images?: Array<{ id: number; image_path: string; alt_text: string; is_primary: boolean }>;
  created_at?: string;
}

export interface InvoiceItem {
  id: number;
  invoice_id: number;
  product_id: number;
  product_name_snapshot: string;
  sku_snapshot: string;
  unit_snapshot: string;
  quantity: number;
  unit_price: number;
  purchase_cost: number;
  item_discount: number;
  line_total: number;
}

export interface Invoice {
  id: number;
  invoice_number: string;
  cashier_id: number;
  cashier_name: string;
  customer_name: string;
  customer_phone: string | null;
  subtotal: number;
  discount_type: 'none' | 'flat' | 'percent';
  discount_value: number;
  discount_amount: number;
  tax_rate: number;
  tax_inclusive: boolean;
  tax_amount: number;
  grand_total: number;
  payment_method: 'cash' | 'upi' | 'card' | 'other';
  cash_received: number;
  change_due: number;
  status: 'completed' | 'cancelled' | 'refunded';
  cancel_reason: string | null;
  cancelled_by_name?: string | null;
  cancelled_at?: string | null;
  notes: string | null;
  item_count?: number;
  created_at: string;
  items?: InvoiceItem[];
}

export interface PublicSitePayload {
  business: BusinessSettings;
  website: WebsiteSettings;
  sections: WebsiteSection[];
  banners: WebsiteBanner[];
  categories: Category[];
  featured_products: Product[];
  popular_products: Product[];
  offers: OfferItem[];
  gallery: GalleryItem[];
}
