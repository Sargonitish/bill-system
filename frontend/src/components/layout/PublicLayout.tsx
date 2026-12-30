import React, { useState } from 'react';
import { Link, NavLink, Outlet } from 'react-router-dom';
import { ChefHat, Clock, Lock, Mail, MapPin, Menu, Phone, X } from 'lucide-react';
import { useSiteConfig } from '../../context/SiteConfigContext';

const PUBLIC_NAV = [
  { to: '/', label: 'Home' },
  { to: '/products', label: 'Products' },
  { to: '/custom-cakes', label: 'Custom Cakes' },
  { to: '/categories', label: 'Categories' },
  { to: '/offers', label: 'Offers' },
  { to: '/gallery', label: 'Gallery' },
  { to: '/about', label: 'About Us' },
  { to: '/contact', label: 'Contact' },
];

export function PublicLayout() {
  const { site } = useSiteConfig();
  const [menuOpen, setMenuOpen] = useState(false);

  const bakeryName = site?.business?.bakery_name || 'Hearth & Crumb Bakery';
  const logoPath = site?.business?.logo_path;
  const socialLinks = site?.website?.social_links || [];

  return (
    <div className="flex min-h-screen flex-col bg-canvas text-ink">
      <header className="sticky top-0 z-30 border-b border-line bg-surface/95 backdrop-blur">
        <div className="mx-auto flex max-w-6xl items-center justify-between gap-4 px-4 py-3.5 sm:px-6">
          <Link to="/" className="flex items-center gap-2.5">
            {logoPath ? (
              <img src={logoPath} alt={bakeryName} className="h-9 w-9 rounded-lg object-cover border border-line" />
            ) : (
              <span className="flex h-9 w-9 items-center justify-center rounded-lg bg-primary text-[var(--action-primary-text)]">
                <ChefHat className="h-5 w-5" aria-hidden="true" />
              </span>
            )}
            <span className="font-display text-lg font-bold tracking-tight text-ink">{bakeryName}</span>
          </Link>

          <nav className="hidden items-center gap-1 md:flex" aria-label="Main Navigation">
            {PUBLIC_NAV.map((item) => (
              <NavLink
                key={item.to}
                to={item.to}
                end={item.to === '/'}
                className={({ isActive }) =>
                  `rounded-md px-3 py-2 text-sm font-medium transition ${
                    isActive ? 'bg-primary-tint text-primary' : 'text-ink hover:bg-subtle'
                  }`
                }
              >
                {item.label}
              </NavLink>
            ))}
          </nav>

          <div className="flex items-center gap-2">
            <Link
              to="/admin/login"
              className="inline-flex min-h-9 items-center gap-1.5 rounded-md border border-line bg-surface px-3 py-1.5 text-xs font-semibold text-ink transition hover:bg-subtle"
            >
              <Lock className="h-3.5 w-3.5 text-primary" aria-hidden="true" />
              <span>Staff Portal</span>
            </Link>
            <button
              type="button"
              onClick={() => setMenuOpen(!menuOpen)}
              aria-label="Toggle menu"
              className="rounded-md border border-line p-2 text-ink md:hidden"
            >
              {menuOpen ? <X className="h-5 w-5" aria-hidden="true" /> : <Menu className="h-5 w-5" aria-hidden="true" />}
            </button>
          </div>
        </div>

        {menuOpen && (
          <nav className="border-t border-line bg-surface px-4 py-3 md:hidden" aria-label="Mobile Navigation">
            <div className="flex flex-col gap-1">
              {PUBLIC_NAV.map((item) => (
                <NavLink
                  key={item.to}
                  to={item.to}
                  end={item.to === '/'}
                  onClick={() => setMenuOpen(false)}
                  className={({ isActive }) =>
                    `rounded-md px-3 py-2 text-sm font-medium ${
                      isActive ? 'bg-primary-tint text-primary' : 'text-ink hover:bg-subtle'
                    }`
                  }
                >
                  {item.label}
                </NavLink>
              ))}
            </div>
          </nav>
        )}
      </header>

      <main className="flex-1">
        <Outlet />
      </main>

      <footer className="mt-16 border-t border-line bg-[var(--bg-inverse)] text-[var(--text-inverse)]">
        <div className="mx-auto grid max-w-6xl grid-cols-1 gap-10 px-4 py-12 sm:grid-cols-2 sm:px-6 lg:grid-cols-4">
          <div className="space-y-3">
            <div className="flex items-center gap-2.5">
              <span className="flex h-8 w-8 items-center justify-center rounded-lg bg-primary text-[var(--action-primary-text)]">
                <ChefHat className="h-4 w-4" aria-hidden="true" />
              </span>
              <span className="font-display text-base font-bold">{bakeryName}</span>
            </div>
            <p className="text-xs leading-relaxed text-[var(--text-inverse-muted)]">
              {site?.website?.footer_about || 'Fresh artisan breads, pastries, and celebration cakes baked daily.'}
            </p>
          </div>

          <div>
            <h3 className="text-xs font-semibold uppercase tracking-wider text-[var(--text-inverse-muted)]">Explore</h3>
            <ul className="mt-3 space-y-2 text-sm">
              {PUBLIC_NAV.map((item) => (
                <li key={item.to}>
                  <Link to={item.to} className="text-[var(--text-inverse-muted)] transition hover:text-[var(--text-inverse)]">
                    {item.label}
                  </Link>
                </li>
              ))}
            </ul>
          </div>

          <div>
            <h3 className="text-xs font-semibold uppercase tracking-wider text-[var(--text-inverse-muted)]">Visit &amp; Contact</h3>
            <ul className="mt-3 space-y-2.5 text-xs text-[var(--text-inverse-muted)]">
              {site?.business?.address && (
                <li className="flex items-start gap-2">
                  <MapPin className="mt-0.5 h-4 w-4 shrink-0 text-primary" aria-hidden="true" />
                  <span>{site.business.address}</span>
                </li>
              )}
              {(site?.website?.contact_phone || site?.business?.phone) && (
                <li className="flex items-center gap-2">
                  <Phone className="h-4 w-4 shrink-0 text-primary" aria-hidden="true" />
                  <span>{site?.website?.contact_phone || site?.business?.phone}</span>
                </li>
              )}
              {(site?.website?.contact_email || site?.business?.email) && (
                <li className="flex items-center gap-2">
                  <Mail className="h-4 w-4 shrink-0 text-primary" aria-hidden="true" />
                  <span>{site?.website?.contact_email || site?.business?.email}</span>
                </li>
              )}
            </ul>
          </div>

          <div>
            <h3 className="text-xs font-semibold uppercase tracking-wider text-[var(--text-inverse-muted)]">Connect &amp; Legal</h3>
            <div className="mt-3 flex flex-wrap gap-2">
              {socialLinks.map((s) => (
                <a
                  key={s.platform + s.url}
                  href={s.url}
                  target="_blank"
                  rel="noreferrer"
                  className="rounded-md border border-white/15 px-3 py-1.5 text-xs font-medium text-[var(--text-inverse)] transition hover:bg-white/10"
                >
                  {s.label}
                </a>
              ))}
            </div>
            <div className="mt-5 flex flex-col gap-1.5 text-xs text-[var(--text-inverse-muted)]">
              <Link to="/privacy-policy" className="hover:text-[var(--text-inverse)]">Privacy Policy</Link>
              <Link to="/terms-and-conditions" className="hover:text-[var(--text-inverse)]">Terms &amp; Conditions</Link>
              <Link to="/admin/login" className="hover:text-[var(--text-inverse)]">Super Admin &amp; POS Login</Link>
            </div>
          </div>
        </div>

        <div className="border-t border-white/10 px-4 py-4 text-center text-xs text-[var(--text-inverse-muted)]">
          {site?.website?.footer_copyright || `Copyright ${new Date().getFullYear()} ${bakeryName}. All rights reserved.`}
        </div>
      </footer>
    </div>
  );
}
