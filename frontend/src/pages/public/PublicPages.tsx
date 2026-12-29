import React, { useEffect, useState } from 'react';
import { Link, useSearchParams } from 'react-router-dom';
import { Clock, Mail, MapPin, Phone, Search, Tag } from 'lucide-react';
import { api, ApiError } from '../../lib/api';
import type { Category, GalleryItem, OfferItem, Product } from '../../lib/types';
import { useSiteConfig } from '../../context/SiteConfigContext';
import { useToast } from '../../context/ToastContext';
import { formatCurrency } from '../../lib/format';
import { Badge, Card, EmptyState, Modal } from '../../components/ui/Primitives';
import { Button } from '../../components/ui/Button';
import { Input, Textarea } from '../../components/ui/Input';

export function AboutPage() {
  const { site } = useSiteConfig();
  if (!site) return null;
  const { website, business } = site;

  return (
    <div className="mx-auto max-w-5xl space-y-10 px-4 py-12 sm:px-6">
      <div className="space-y-3">
        <Badge tone="primary">Our Story</Badge>
        <h1 className="font-display text-4xl font-bold text-ink">{website.about_title || `About ${business.bakery_name}`}</h1>
        <p className="max-w-3xl text-lg text-muted">{website.about_summary}</p>
      </div>

      {website.about_image_path && (
        <img
          src={website.about_image_path}
          alt={business.bakery_name}
          className="aspect-[16/9] w-full rounded-2xl border border-line object-cover"
        />
      )}

      <div className="grid grid-cols-1 gap-8 md:grid-cols-12">
        <div className="space-y-4 md:col-span-8">
          <h2 className="font-display text-2xl font-bold text-ink">Craft &amp; Ingredients</h2>
          <p className="whitespace-pre-line text-base leading-relaxed text-ink">{website.about_story}</p>
        </div>
        <Card className="p-6 md:col-span-4">
          <h3 className="font-display text-xl font-semibold text-ink">Our Mission</h3>
          <p className="mt-2 text-sm leading-relaxed text-muted">{website.about_mission}</p>
          <div className="mt-6">
            <Link to="/products">
              <Button className="w-full">Browse Today&apos;s Menu</Button>
            </Link>
          </div>
        </Card>
      </div>
    </div>
  );
}

export function PublicProductsPage() {
  const { site } = useSiteConfig();
  const [searchParams, setSearchParams] = useSearchParams();
  const [products, setProducts] = useState<Product[]>([]);
  const [loading, setLoading] = useState(true);
  const [search, setSearch] = useState('');
  const [detail, setDetail] = useState<Product | null>(null);

  const activeCategory = searchParams.get('category') || '';
  const categories: Category[] = site?.categories || [];
  const sym = site?.business?.currency_symbol || '₹';

  useEffect(() => {
    setLoading(true);
    const qs = new URLSearchParams();
    if (activeCategory) qs.set('category', activeCategory);
    if (search.trim()) qs.set('search', search.trim());
    api
      .get<Product[]>(`/public/products${qs.toString() ? `?${qs.toString()}` : ''}`)
      .then(setProducts)
      .finally(() => setLoading(false));
  }, [activeCategory, search]);

  return (
    <div className="mx-auto max-w-6xl space-y-8 px-4 py-12 sm:px-6">
      <div>
        <h1 className="font-display text-4xl font-bold text-ink">Fresh Bakery Menu</h1>
        <p className="mt-2 text-sm text-muted">
          Live counter catalog and availability. Visit our bakery shop to pick up fresh loaves, pastries, and cakes.
        </p>
      </div>

      <Card className="p-4">
        <div className="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
          <div className="relative flex-1">
            <Search className="pointer-events-none absolute top-3 left-3 h-4 w-4 text-muted" aria-hidden="true" />
            <input
              type="search"
              value={search}
              onChange={(e) => setSearch(e.target.value)}
              placeholder="Search breads, cakes, croissants, cookies..."
              className="min-h-10 w-full rounded-md border border-line bg-surface py-2 pr-3 pl-9 text-sm text-ink"
            />
          </div>
          <div className="flex flex-wrap gap-1.5">
            <button
              type="button"
              onClick={() => setSearchParams({})}
              className={`rounded-full border px-3 py-1.5 text-xs font-semibold ${
                !activeCategory
                  ? 'border-primary bg-primary text-[var(--action-primary-text)]'
                  : 'border-line bg-surface text-ink hover:bg-subtle'
              }`}
            >
              All
            </button>
            {categories.map((c) => (
              <button
                key={c.id}
                type="button"
                onClick={() => setSearchParams({ category: c.slug })}
                className={`rounded-full border px-3 py-1.5 text-xs font-semibold ${
                  activeCategory === c.slug
                    ? 'border-primary bg-primary text-[var(--action-primary-text)]'
                    : 'border-line bg-surface text-ink hover:bg-subtle'
                }`}
              >
                {c.name}
              </button>
            ))}
          </div>
        </div>
      </Card>

      {loading ? (
        <div className="py-16 text-center text-sm text-muted">Loading menu...</div>
      ) : products.length === 0 ? (
        <EmptyState title="No bakery items match your search" description="Try another keyword or browse all categories." />
      ) : (
        <div className="grid grid-cols-1 gap-6 sm:grid-cols-2 lg:grid-cols-3">
          {products.map((p) => (
            <Card key={p.id} className="flex flex-col overflow-hidden">
              <button type="button" onClick={() => setDetail(p)} className="text-left">
                <div className="relative aspect-[4/3] bg-subtle">
                  {p.primary_image && <img src={p.primary_image} alt={p.name} className="h-full w-full object-cover" />}
                  <div className="absolute top-3 left-3">
                    <Badge
                      tone={
                        p.availability_status === 'out_of_stock'
                          ? 'danger'
                          : p.availability_status === 'low_stock'
                            ? 'warning'
                            : 'success'
                      }
                    >
                      {p.availability_status === 'out_of_stock'
                        ? 'Sold Out'
                        : p.availability_status === 'low_stock'
                          ? 'Few Left'
                          : 'Available'}
                    </Badge>
                  </div>
                </div>
              </button>
              <div className="flex flex-1 flex-col p-4">
                <div className="text-xs font-medium text-muted">{p.category_name}</div>
                <h2 className="mt-1 font-display text-lg font-semibold text-ink">{p.name}</h2>
                <p className="mt-1.5 flex-1 text-xs leading-relaxed text-muted">{p.description}</p>
                <div className="mt-4 flex items-center justify-between border-t border-line pt-3">
                  <span className="text-base font-bold tabular-nums text-primary">
                    {formatCurrency(p.selling_price, sym)}
                  </span>
                  <span className="text-xs text-muted">per {p.unit}</span>
                </div>
              </div>
            </Card>
          ))}
        </div>
      )}

      <Modal open={Boolean(detail)} onClose={() => setDetail(null)} title={detail?.name || ''} subtitle={detail?.category_name}>
        {detail && (
          <div className="space-y-4">
            {detail.primary_image && (
              <img src={detail.primary_image} alt={detail.name} className="aspect-[16/10] w-full rounded-xl object-cover" />
            )}
            <p className="text-sm leading-relaxed text-ink">{detail.description}</p>
            <div className="flex items-center justify-between rounded-lg bg-canvas p-4">
              <div>
                <div className="text-xs text-muted">In-Store Price</div>
                <div className="text-xl font-bold tabular-nums text-primary">
                  {formatCurrency(detail.selling_price, sym)} <span className="text-xs font-normal text-muted">/ {detail.unit}</span>
                </div>
              </div>
              <Badge tone={detail.availability_status === 'out_of_stock' ? 'danger' : 'success'}>
                {detail.availability_status === 'out_of_stock' ? 'Currently Sold Out' : 'Available at Counter'}
              </Badge>
            </div>
          </div>
        )}
      </Modal>
    </div>
  );
}

export function PublicCategoriesPage() {
  const { site } = useSiteConfig();
  const categories = site?.categories || [];

  return (
    <div className="mx-auto max-w-6xl space-y-8 px-4 py-12 sm:px-6">
      <div>
        <h1 className="font-display text-4xl font-bold text-ink">Product Categories</h1>
        <p className="mt-2 text-sm text-muted">Explore every station of our bakehouse from slow-fermented loaves to celebration cakes.</p>
      </div>
      <div className="grid grid-cols-1 gap-6 sm:grid-cols-2 lg:grid-cols-3">
        {categories.map((cat) => (
          <Link key={cat.id} to={`/products?category=${cat.slug}`}>
            <Card className="group h-full overflow-hidden transition hover:border-primary">
              {cat.image_path && (
                <img src={cat.image_path} alt={cat.name} className="aspect-[16/10] w-full object-cover" />
              )}
              <div className="p-5">
                <div className="flex items-center justify-between">
                  <h2 className="font-display text-xl font-semibold text-ink group-hover:text-primary">{cat.name}</h2>
                  <Badge tone="primary">{cat.product_count ?? 0} items</Badge>
                </div>
                <p className="mt-2 text-sm text-muted">{cat.description}</p>
              </div>
            </Card>
          </Link>
        ))}
      </div>
    </div>
  );
}

export function PublicOffersPage() {
  const [offers, setOffers] = useState<OfferItem[]>([]);
  const [loading, setLoading] = useState(true);

  useEffect(() => {
    api.get<OfferItem[]>('/public/offers').then(setOffers).finally(() => setLoading(false));
  }, []);

  return (
    <div className="mx-auto max-w-5xl space-y-8 px-4 py-12 sm:px-6">
      <div>
        <h1 className="font-display text-4xl font-bold text-ink">Offers &amp; Discounts</h1>
        <p className="mt-2 text-sm text-muted">Current in-store bake bundles, morning pairings, and seasonal specials.</p>
      </div>
      {loading ? (
        <div className="py-12 text-center text-sm text-muted">Loading offers...</div>
      ) : offers.length === 0 ? (
        <EmptyState title="No active offers today" description="Check back soon for our weekend pastry boxes and seasonal promotions." />
      ) : (
        <div className="grid grid-cols-1 gap-6 md:grid-cols-2">
          {offers.map((o) => (
            <Card key={o.id} className="overflow-hidden">
              {o.banner_image_path && <img src={o.banner_image_path} alt={o.title} className="aspect-[16/9] w-full object-cover" />}
              <div className="p-5">
                <div className="flex items-center justify-between gap-2">
                  <Badge tone="primary">
                    <Tag className="h-3 w-3" aria-hidden="true" />
                    {o.badge_text || 'Offer'}
                  </Badge>
                  {o.discount_label && <span className="text-xs font-bold text-ink">{o.discount_label}</span>}
                </div>
                <h2 className="mt-3 font-display text-2xl font-semibold text-ink">{o.title}</h2>
                <p className="mt-2 text-sm leading-relaxed text-muted">{o.description}</p>
                {(o.starts_at || o.ends_at) && (
                  <div className="mt-4 border-t border-line pt-3 text-xs text-muted">
                    Valid: {o.starts_at || 'Now'} to {o.ends_at || 'Until stocks last'}
                  </div>
                )}
              </div>
            </Card>
          ))}
        </div>
      )}
    </div>
  );
}

export function PublicGalleryPage() {
  const [items, setItems] = useState<GalleryItem[]>([]);
  const [activeTag, setActiveTag] = useState('All');
  const [lightbox, setLightbox] = useState<GalleryItem | null>(null);

  useEffect(() => {
    api.get<GalleryItem[]>('/public/gallery').then(setItems);
  }, []);

  const tags = ['All', ...Array.from(new Set(items.map((i) => i.category_tag).filter(Boolean)))];
  const filtered = activeTag === 'All' ? items : items.filter((i) => i.category_tag === activeTag);

  return (
    <div className="mx-auto max-w-6xl space-y-8 px-4 py-12 sm:px-6">
      <div className="flex flex-wrap items-end justify-between gap-4">
        <div>
          <h1 className="font-display text-4xl font-bold text-ink">Bakery Gallery</h1>
          <p className="mt-2 text-sm text-muted">Snapshots from our stone deck ovens, lamination bench, and morning display counter.</p>
        </div>
        <div className="flex flex-wrap gap-1.5">
          {tags.map((tag) => (
            <button
              key={tag}
              type="button"
              onClick={() => setActiveTag(tag)}
              className={`rounded-full border px-3 py-1.5 text-xs font-semibold ${
                activeTag === tag
                  ? 'border-primary bg-primary text-[var(--action-primary-text)]'
                  : 'border-line bg-surface text-ink hover:bg-subtle'
              }`}
            >
              {tag}
            </button>
          ))}
        </div>
      </div>

      <div className="grid grid-cols-1 gap-5 sm:grid-cols-2 lg:grid-cols-3">
        {filtered.map((item) => (
          <button
            key={item.id}
            type="button"
            onClick={() => setLightbox(item)}
            className="overflow-hidden rounded-xl border border-line bg-surface text-left transition hover:border-primary"
          >
            <img src={item.image_path} alt={item.title} className="aspect-[4/3] w-full object-cover" />
            <div className="p-3.5">
              <div className="font-display text-base font-semibold text-ink">{item.title}</div>
              {item.caption && <div className="mt-0.5 text-xs text-muted">{item.caption}</div>}
            </div>
          </button>
        ))}
      </div>

      <Modal open={Boolean(lightbox)} onClose={() => setLightbox(null)} title={lightbox?.title || ''} size="lg">
        {lightbox && (
          <div className="space-y-3">
            <img src={lightbox.image_path} alt={lightbox.title} className="w-full rounded-lg object-cover" />
            {lightbox.caption && <p className="text-sm text-muted">{lightbox.caption}</p>}
          </div>
        )}
      </Modal>
    </div>
  );
}

export function ContactPage() {
  const { site } = useSiteConfig();
  const { notify } = useToast();
  const [name, setName] = useState('');
  const [email, setEmail] = useState('');
  const [phone, setPhone] = useState('');
  const [subject, setSubject] = useState('');
  const [message, setMessage] = useState('');
  const [submitting, setSubmitting] = useState(false);
  const [sent, setSent] = useState(false);

  const handleSubmit = async (e: React.FormEvent) => {
    e.preventDefault();
    setSubmitting(true);
    try {
      await api.post('/public/contact', {
        sender_name: name,
        sender_email: email,
        sender_phone: phone,
        subject,
        message,
      });
      setSent(true);
      setName('');
      setEmail('');
      setPhone('');
      setSubject('');
      setMessage('');
      notify('Your message has been received.');
    } catch (err) {
      notify(err instanceof ApiError ? err.message : 'Unable to send message.', 'error');
    } finally {
      setSubmitting(false);
    }
  };

  return (
    <div className="mx-auto max-w-6xl space-y-8 px-4 py-12 sm:px-6">
      <div>
        <h1 className="font-display text-4xl font-bold text-ink">Contact Us</h1>
        <p className="mt-2 text-sm text-muted">Questions about custom celebration cakes, bulk pastry boxes, or daily availability?</p>
      </div>

      <div className="grid grid-cols-1 gap-8 lg:grid-cols-12">
        <Card className="p-6 lg:col-span-7">
          <h2 className="font-display text-2xl font-semibold text-ink">Send a Message</h2>
          {sent ? (
            <div className="mt-4 rounded-lg border border-line bg-success-bg p-4 text-sm font-medium text-success-text">
              Thank you for writing to us. Our bakery team will reply shortly.
            </div>
          ) : (
            <form onSubmit={handleSubmit} className="mt-5 space-y-4">
              <div className="grid grid-cols-1 gap-4 sm:grid-cols-2">
                <Input label="Your Name" required value={name} onChange={(e) => setName(e.target.value)} />
                <Input label="Email Address" type="email" required value={email} onChange={(e) => setEmail(e.target.value)} />
              </div>
              <div className="grid grid-cols-1 gap-4 sm:grid-cols-2">
                <Input label="Phone (optional)" value={phone} onChange={(e) => setPhone(e.target.value)} />
                <Input label="Subject" value={subject} onChange={(e) => setSubject(e.target.value)} placeholder="e.g., Custom Cake Inquiry" />
              </div>
              <Textarea label="Message" required rows={4} value={message} onChange={(e) => setMessage(e.target.value)} />
              <Button type="submit" loading={submitting} size="lg">Send Message</Button>
            </form>
          )}
        </Card>

        <div className="space-y-6 lg:col-span-5">
          <Card className="space-y-3 p-6 text-sm">
            <h2 className="font-display text-xl font-semibold text-ink">Shop Details</h2>
            <div className="flex items-start gap-2.5 text-muted">
              <MapPin className="mt-0.5 h-4 w-4 shrink-0 text-primary" aria-hidden="true" />
              <span>{site?.business?.address}</span>
            </div>
            <div className="flex items-center gap-2.5 text-muted">
              <Phone className="h-4 w-4 shrink-0 text-primary" aria-hidden="true" />
              <span>{site?.website?.contact_phone || site?.business?.phone}</span>
            </div>
            <div className="flex items-center gap-2.5 text-muted">
              <Mail className="h-4 w-4 shrink-0 text-primary" aria-hidden="true" />
              <span>{site?.website?.contact_email || site?.business?.email}</span>
            </div>
          </Card>

          <Card className="p-6">
            <div className="flex items-center gap-2">
              <Clock className="h-4 w-4 text-primary" aria-hidden="true" />
              <h2 className="font-display text-xl font-semibold text-ink">Opening Hours</h2>
            </div>
            <div className="mt-3 divide-y divide-line text-xs">
              {(site?.business?.opening_hours || []).map((h) => (
                <div key={h.day} className="flex justify-between py-2">
                  <span className="font-medium text-ink">{h.day}</span>
                  <span className="tabular-nums text-muted">{h.closed ? 'Closed' : `${h.open} - ${h.close}`}</span>
                </div>
              ))}
            </div>
          </Card>
        </div>
      </div>
    </div>
  );
}

export function LegalPage({ type }: { type: 'privacy' | 'terms' }) {
  const { site } = useSiteConfig();
  const title = type === 'privacy' ? 'Privacy Policy' : 'Terms & Conditions';
  const html =
    type === 'privacy'
      ? site?.website?.privacy_policy_html || ''
      : site?.website?.terms_conditions_html || '';

  return (
    <div className="mx-auto max-w-3xl space-y-6 px-4 py-12 sm:px-6">
      <h1 className="font-display text-4xl font-bold text-ink">{title}</h1>
      <Card className="space-y-4 p-6 text-sm leading-relaxed text-ink">
        <div className="space-y-3" dangerouslySetInnerHTML={{ __html: html }} />
      </Card>
    </div>
  );
}
