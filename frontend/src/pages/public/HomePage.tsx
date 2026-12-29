import React from 'react';
import { Link } from 'react-router-dom';
import { ArrowRight, Clock, Flame, Mail, MapPin, Phone, ShieldCheck, Tag, Wheat } from 'lucide-react';
import { useSiteConfig } from '../../context/SiteConfigContext';
import { formatCurrency } from '../../lib/format';
import type { Product, WebsiteSection } from '../../lib/types';
import { Badge, Card } from '../../components/ui/Primitives';
import { Button } from '../../components/ui/Button';

function AvailabilityBadge({ status }: { status?: string }) {
  if (status === 'out_of_stock') return <Badge tone="danger">Sold Out</Badge>;
  if (status === 'low_stock') return <Badge tone="warning">Few Left</Badge>;
  return <Badge tone="success">Fresh in Stock</Badge>;
}

function ProductCard({ product, symbol }: { product: Product; symbol: string }) {
  return (
    <Card className="group flex flex-col overflow-hidden transition hover:border-line-strong">
      <div className="relative aspect-[4/3] overflow-hidden bg-subtle">
        {product.primary_image && (
          <img
            src={product.primary_image}
            alt={product.name}
            className="h-full w-full object-cover transition duration-300 group-hover:scale-[1.03]"
          />
        )}
        <div className="absolute top-3 left-3">
          <AvailabilityBadge status={product.availability_status} />
        </div>
      </div>
      <div className="flex flex-1 flex-col p-4">
        <div className="text-xs font-medium text-muted">{product.category_name}</div>
        <h3 className="mt-1 font-display text-lg font-semibold text-ink">{product.name}</h3>
        <p className="mt-1.5 line-clamp-2 flex-1 text-xs leading-relaxed text-muted">{product.description}</p>
        <div className="mt-4 flex items-baseline justify-between border-t border-line pt-3">
          <span className="text-base font-bold tabular-nums text-primary">
            {formatCurrency(product.selling_price, symbol)}
          </span>
          <span className="text-xs text-muted">per {product.unit}</span>
        </div>
      </div>
    </Card>
  );
}

const ICON_MAP: Record<string, React.ComponentType<{ className?: string }>> = {
  clock: Clock,
  wheat: Wheat,
  flame: Flame,
  shield: ShieldCheck,
};

export function HomePage() {
  const { site, loading } = useSiteConfig();

  if (loading || !site) {
    return <div className="py-20 text-center text-sm text-muted">Warming up the oven...</div>;
  }

  const { business, website, sections, categories, featured_products, popular_products, offers, gallery } = site;
  const sym = business.currency_symbol || '₹';

  const renderSection = (sec: WebsiteSection) => {
    switch (sec.section_type) {
      case 'hero':
        return (
          <section key={sec.id} className="border-b border-line bg-surface">
            <div className="mx-auto grid max-w-6xl grid-cols-1 items-center gap-10 px-4 py-12 sm:px-6 lg:grid-cols-12 lg:py-20">
              <div className="space-y-5 lg:col-span-6">
                {website.hero_badge && <Badge tone="primary">{website.hero_badge}</Badge>}
                <h1 className="font-display text-4xl leading-[1.08] font-bold text-ink sm:text-5xl">
                  {website.hero_title}
                </h1>
                <p className="max-w-xl text-base leading-relaxed text-muted">{website.hero_subtitle}</p>
                <div className="flex flex-wrap items-center gap-3 pt-2">
                  <Link to={website.hero_cta_link || '/products'}>
                    <Button size="lg">
                      <span>{website.hero_cta_label || 'Explore Menu'}</span>
                      <ArrowRight className="h-4 w-4" aria-hidden="true" />
                    </Button>
                  </Link>
                  <Link to="/offers">
                    <Button variant="secondary" size="lg">Today&apos;s Offers</Button>
                  </Link>
                </div>
              </div>
              <div className="lg:col-span-6">
                <div className="overflow-hidden rounded-2xl border border-line bg-subtle shadow-md">
                  {website.hero_image_path && (
                    <img
                      src={website.hero_image_path}
                      alt={business.bakery_name}
                      className="aspect-[16/11] w-full object-cover"
                    />
                  )}
                </div>
              </div>
            </div>
          </section>
        );

      case 'featured_products':
        if (featured_products.length === 0) return null;
        return (
          <section key={sec.id} className="mx-auto max-w-6xl px-4 py-14 sm:px-6">
            <div className="flex flex-wrap items-end justify-between gap-4">
              <div>
                <h2 className="font-display text-3xl font-bold text-ink">{sec.title}</h2>
                {sec.subtitle && <p className="mt-1 text-sm text-muted">{sec.subtitle}</p>}
              </div>
              <Link to="/products" className="inline-flex items-center gap-1 text-sm font-semibold text-primary hover:underline">
                <span>Browse All Products</span>
                <ArrowRight className="h-4 w-4" aria-hidden="true" />
              </Link>
            </div>
            {/* Asymmetric lead spotlight + grid */}
            <div className="mt-8 grid grid-cols-1 gap-6 lg:grid-cols-12">
              <div className="lg:col-span-5">
                <ProductCard product={featured_products[0]} symbol={sym} />
              </div>
              <div className="grid grid-cols-1 gap-6 sm:grid-cols-2 lg:col-span-7">
                {featured_products.slice(1, 5).map((p) => (
                  <ProductCard key={p.id} product={p} symbol={sym} />
                ))}
              </div>
            </div>
          </section>
        );

      case 'categories':
        return (
          <section key={sec.id} className="border-y border-line bg-surface py-14">
            <div className="mx-auto max-w-6xl px-4 sm:px-6">
              <div className="flex flex-wrap items-end justify-between gap-4">
                <div>
                  <h2 className="font-display text-3xl font-bold text-ink">{sec.title}</h2>
                  {sec.subtitle && <p className="mt-1 text-sm text-muted">{sec.subtitle}</p>}
                </div>
                <Link to="/categories" className="text-sm font-semibold text-primary hover:underline">
                  All Categories
                </Link>
              </div>
              <div className="mt-8 grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-3">
                {categories.map((cat) => (
                  <Link
                    key={cat.id}
                    to={`/products?category=${cat.slug}`}
                    className="group flex items-center gap-4 rounded-xl border border-line bg-canvas p-3.5 transition hover:border-primary"
                  >
                    {cat.image_path && (
                      <img src={cat.image_path} alt={cat.name} className="h-20 w-20 shrink-0 rounded-lg object-cover border border-line" />
                    )}
                    <div className="min-w-0">
                      <h3 className="font-display text-lg font-semibold text-ink group-hover:text-primary">{cat.name}</h3>
                      <p className="mt-0.5 line-clamp-2 text-xs text-muted">{cat.description}</p>
                      <div className="mt-1.5 text-xs font-semibold text-primary">{cat.product_count ?? 0} items</div>
                    </div>
                  </Link>
                ))}
              </div>
            </div>
          </section>
        );

      case 'popular_products':
        if (popular_products.length === 0) return null;
        return (
          <section key={sec.id} className="mx-auto max-w-6xl px-4 py-14 sm:px-6">
            <div className="flex flex-wrap items-end justify-between gap-4">
              <div>
                <h2 className="font-display text-3xl font-bold text-ink">{sec.title}</h2>
                {sec.subtitle && <p className="mt-1 text-sm text-muted">{sec.subtitle}</p>}
              </div>
            </div>
            <div className="mt-8 grid grid-cols-1 gap-6 sm:grid-cols-2 lg:grid-cols-3">
              {popular_products.slice(0, 6).map((p) => (
                <ProductCard key={p.id} product={p} symbol={sym} />
              ))}
            </div>
          </section>
        );

      case 'offers':
        if (offers.length === 0) return null;
        return (
          <section key={sec.id} className="mx-auto max-w-6xl px-4 py-10 sm:px-6">
            <div className="rounded-2xl border border-line bg-[var(--bg-inverse)] p-6 text-[var(--text-inverse)] sm:p-10">
              <div className="flex flex-wrap items-end justify-between gap-4">
                <div>
                  <Badge tone="primary">Counter Specials</Badge>
                  <h2 className="mt-3 font-display text-3xl font-bold">{sec.title}</h2>
                  {sec.subtitle && <p className="mt-1 text-sm text-[var(--text-inverse-muted)]">{sec.subtitle}</p>}
                </div>
                <Link to="/offers" className="text-sm font-semibold text-[var(--text-inverse)] underline underline-offset-4">
                  See All Offers
                </Link>
              </div>
              <div className="mt-8 grid grid-cols-1 gap-4 md:grid-cols-2">
                {offers.slice(0, 4).map((o) => (
                  <div key={o.id} className="rounded-xl border border-white/15 bg-white/5 p-5">
                    <div className="flex items-center justify-between gap-2">
                      <span className="inline-flex items-center gap-1.5 text-xs font-semibold text-primary-tint">
                        <Tag className="h-3.5 w-3.5" aria-hidden="true" />
                        {o.badge_text || 'Special'}
                      </span>
                      {o.discount_label && <span className="text-xs font-bold">{o.discount_label}</span>}
                    </div>
                    <h3 className="mt-2 font-display text-xl font-semibold">{o.title}</h3>
                    <p className="mt-1.5 text-sm text-[var(--text-inverse-muted)]">{o.description}</p>
                  </div>
                ))}
              </div>
            </div>
          </section>
        );

      case 'about':
        return (
          <section key={sec.id} className="mx-auto max-w-6xl px-4 py-14 sm:px-6">
            <div className="grid grid-cols-1 items-center gap-10 lg:grid-cols-12">
              <div className="lg:col-span-5">
                {website.about_image_path && (
                  <img
                    src={website.about_image_path}
                    alt={website.about_title}
                    className="aspect-[4/3] w-full rounded-2xl border border-line object-cover"
                  />
                )}
              </div>
              <div className="space-y-4 lg:col-span-7">
                <h2 className="font-display text-3xl font-bold text-ink">{website.about_title || sec.title}</h2>
                <p className="text-base font-medium text-ink">{website.about_summary}</p>
                <p className="text-sm leading-relaxed text-muted">{website.about_story}</p>
                <Link to="/about">
                  <Button variant="secondary" className="mt-2">Read Our Story</Button>
                </Link>
              </div>
            </div>
          </section>
        );

      case 'why_choose_us':
        return (
          <section key={sec.id} className="border-y border-line bg-surface py-14">
            <div className="mx-auto max-w-6xl px-4 sm:px-6">
              <h2 className="font-display text-3xl font-bold text-ink">{sec.title}</h2>
              {sec.subtitle && <p className="mt-1 text-sm text-muted">{sec.subtitle}</p>}
              <div className="mt-8 grid grid-cols-1 gap-5 sm:grid-cols-2 lg:grid-cols-4">
                {(website.why_choose_us || []).map((item, i) => {
                  const Icon = ICON_MAP[item.icon] || Wheat;
                  return (
                    <Card key={i} className="bg-canvas p-5">
                      <span className="flex h-10 w-10 items-center justify-center rounded-lg bg-primary-tint text-primary">
                        <Icon className="h-5 w-5" aria-hidden="true" />
                      </span>
                      <h3 className="mt-4 font-display text-lg font-semibold text-ink">{item.title}</h3>
                      <p className="mt-1.5 text-xs leading-relaxed text-muted">{item.description}</p>
                    </Card>
                  );
                })}
              </div>
            </div>
          </section>
        );

      case 'gallery':
        if (gallery.length === 0) return null;
        return (
          <section key={sec.id} className="mx-auto max-w-6xl px-4 py-14 sm:px-6">
            <div className="flex flex-wrap items-end justify-between gap-4">
              <div>
                <h2 className="font-display text-3xl font-bold text-ink">{sec.title}</h2>
                {sec.subtitle && <p className="mt-1 text-sm text-muted">{sec.subtitle}</p>}
              </div>
              <Link to="/gallery" className="text-sm font-semibold text-primary hover:underline">
                Full Gallery
              </Link>
            </div>
            <div className="mt-8 grid grid-cols-2 gap-4 lg:grid-cols-3">
              {gallery.slice(0, 6).map((g) => (
                <figure key={g.id} className="overflow-hidden rounded-xl border border-line bg-surface">
                  <img src={g.image_path} alt={g.title} className="aspect-[4/3] w-full object-cover" />
                  <figcaption className="p-3">
                    <div className="text-sm font-semibold text-ink">{g.title}</div>
                    {g.caption && <div className="text-xs text-muted">{g.caption}</div>}
                  </figcaption>
                </figure>
              ))}
            </div>
          </section>
        );

      case 'contact':
      case 'hours':
        if (sec.section_type === 'hours' && sections.some((s) => s.section_type === 'contact')) {
          return null; // Rendered cleanly alongside Contact below
        }
        return (
          <section key={sec.id} className="mx-auto max-w-6xl px-4 py-12 sm:px-6">
            <div className="grid grid-cols-1 gap-6 lg:grid-cols-12">
              <Card className="p-6 lg:col-span-6">
                <h2 className="font-display text-2xl font-bold text-ink">Visit {business.bakery_name}</h2>
                <p className="mt-1 text-sm text-muted">Stop by for warm loaves, morning coffee, or custom cake bookings.</p>
                <div className="mt-5 space-y-3 text-sm text-ink">
                  <div className="flex items-start gap-2.5">
                    <MapPin className="mt-0.5 h-4 w-4 shrink-0 text-primary" aria-hidden="true" />
                    <span>{business.address}</span>
                  </div>
                  <div className="flex items-center gap-2.5">
                    <Phone className="h-4 w-4 shrink-0 text-primary" aria-hidden="true" />
                    <span>{website.contact_phone || business.phone}</span>
                  </div>
                  <div className="flex items-center gap-2.5">
                    <Mail className="h-4 w-4 shrink-0 text-primary" aria-hidden="true" />
                    <span>{website.contact_email || business.email}</span>
                  </div>
                </div>
                <div className="mt-6">
                  <Link to="/contact">
                    <Button>Send Us a Message</Button>
                  </Link>
                </div>
              </Card>

              <Card className="p-6 lg:col-span-6">
                <div className="flex items-center gap-2">
                  <Clock className="h-5 w-5 text-primary" aria-hidden="true" />
                  <h2 className="font-display text-2xl font-bold text-ink">Opening Hours</h2>
                </div>
                <div className="mt-4 divide-y divide-line text-sm">
                  {(business.opening_hours || []).map((h) => (
                    <div key={h.day} className="flex items-center justify-between py-2">
                      <span className="font-medium text-ink">{h.day}</span>
                      <span className="tabular-nums text-muted">
                        {h.closed ? 'Closed' : `${h.open} - ${h.close}`}
                      </span>
                    </div>
                  ))}
                </div>
              </Card>
            </div>
          </section>
        );

      default:
        return (
          <section key={sec.id} className="mx-auto max-w-6xl px-4 py-12 sm:px-6">
            <Card className="p-6 sm:p-8">
              <h2 className="font-display text-2xl font-bold text-ink">{sec.title}</h2>
              {sec.subtitle && <p className="mt-1 text-sm text-muted">{sec.subtitle}</p>}
              {typeof sec.content?.body === 'string' && sec.content.body && (
                <p className="mt-4 whitespace-pre-line text-sm leading-relaxed text-ink">{sec.content.body}</p>
              )}
            </Card>
          </section>
        );
    }
  };

  return <div>{sections.map(renderSection)}</div>;
}
