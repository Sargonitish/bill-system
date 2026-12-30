import React, { useState } from 'react';
import { Link, NavLink, Navigate, Outlet, useLocation, useNavigate } from 'react-router-dom';
import {
  BarChart3,
  Boxes,
  Cake,
  ChefHat,
  ExternalLink,
  FolderTree,
  Globe,
  LayoutDashboard,
  LogOut,
  Menu,
  Package,
  Receipt,
  Settings,
  ShoppingCart,
  Users,
  Wallet,
  X,
} from 'lucide-react';
import { useAuth } from '../../context/AuthContext';
import { useSiteConfig } from '../../context/SiteConfigContext';

interface NavItem {
  to: string;
  label: string;
  icon: React.ComponentType<{ className?: string }>;
  adminOnly?: boolean;
}

const NAV_ITEMS: NavItem[] = [
  { to: '/admin/dashboard', label: 'Overview', icon: LayoutDashboard, adminOnly: true },
  { to: '/admin/pos', label: 'POS Billing', icon: ShoppingCart },
  { to: '/admin/cake-orders', label: 'Cake Orders', icon: Cake },
  { to: '/admin/invoices', label: 'Invoices', icon: Receipt },
  { to: '/admin/products', label: 'Products', icon: Package, adminOnly: true },
  { to: '/admin/categories', label: 'Categories', icon: FolderTree, adminOnly: true },
  { to: '/admin/inventory', label: 'Inventory', icon: Boxes, adminOnly: true },
  { to: '/admin/expenses', label: 'Expenses', icon: Wallet, adminOnly: true },
  { to: '/admin/reports', label: 'Sales & Reports', icon: BarChart3, adminOnly: true },
  { to: '/admin/cms', label: 'Website CMS', icon: Globe, adminOnly: true },
  { to: '/admin/staff', label: 'Staff & Roles', icon: Users, adminOnly: true },
  { to: '/admin/settings', label: 'Settings', icon: Settings, adminOnly: true },
];

export function ProtectedRoute({ adminOnly = false }: { adminOnly?: boolean }) {
  const { user, loading } = useAuth();
  const location = useLocation();

  if (loading) {
    return (
      <div className="flex min-h-screen items-center justify-center bg-canvas text-sm text-muted">
        Loading workspace...
      </div>
    );
  }
  if (!user) {
    return <Navigate to="/admin/login" state={{ from: location.pathname }} replace />;
  }
  if (adminOnly && user.role_name !== 'super_admin') {
    return <Navigate to="/admin/pos" replace />;
  }
  return <Outlet />;
}

export function AdminLayout() {
  const { user, logout } = useAuth();
  const { site } = useSiteConfig();
  const navigate = useNavigate();
  const [sidebarOpen, setSidebarOpen] = useState(false);

  const isSuperAdmin = user?.role_name === 'super_admin';
  const visibleItems = NAV_ITEMS.filter((item) => !item.adminOnly || isSuperAdmin);
  const bakeryName = site?.business?.bakery_name || 'Hearth & Crumb Bakery';

  const handleLogout = async () => {
    await logout();
    navigate('/admin/login');
  };

  return (
    <div className="flex min-h-screen bg-canvas text-ink">
      {sidebarOpen && (
        <div
          className="no-print fixed inset-0 z-30 bg-inverse/50 lg:hidden"
          onClick={() => setSidebarOpen(false)}
        />
      )}

      <aside
        className={`no-print fixed inset-y-0 left-0 z-40 flex w-64 flex-col bg-[var(--bg-sidebar)] text-[var(--text-inverse)] transition-transform lg:static lg:translate-x-0 ${
          sidebarOpen ? 'translate-x-0' : '-translate-x-full'
        }`}
      >
        <div className="flex items-center justify-between border-b border-white/10 px-4 py-4">
          <Link to={isSuperAdmin ? '/admin/dashboard' : '/admin/pos'} className="flex items-center gap-2.5">
            <span className="flex h-9 w-9 items-center justify-center rounded-lg bg-primary text-[var(--action-primary-text)]">
              <ChefHat className="h-5 w-5" aria-hidden="true" />
            </span>
            <div className="min-w-0">
              <div className="truncate font-display text-sm font-semibold">{bakeryName}</div>
              <div className="text-[11px] text-[var(--text-inverse-muted)]">
                {isSuperAdmin ? 'Super Admin' : 'Cashier POS'}
              </div>
            </div>
          </Link>
          <button
            type="button"
            onClick={() => setSidebarOpen(false)}
            aria-label="Close navigation menu"
            className="rounded p-1 text-[var(--text-inverse-muted)] hover:bg-white/10 lg:hidden"
          >
            <X className="h-5 w-5" aria-hidden="true" />
          </button>
        </div>

        <nav className="flex-1 space-y-1 overflow-y-auto px-3 py-4" aria-label="Admin Navigation">
          {visibleItems.map((item) => {
            const Icon = item.icon;
            return (
              <NavLink
                key={item.to}
                to={item.to}
                onClick={() => setSidebarOpen(false)}
                className={({ isActive }) =>
                  `flex items-center gap-3 rounded-lg px-3 py-2.5 text-sm font-medium transition ${
                    isActive
                      ? 'bg-primary text-[var(--action-primary-text)]'
                      : 'text-[var(--text-inverse-muted)] hover:bg-[var(--bg-sidebar-hover)] hover:text-[var(--text-inverse)]'
                  }`
                }
              >
                <Icon className="h-4 w-4 shrink-0" aria-hidden="true" />
                <span>{item.label}</span>
              </NavLink>
            );
          })}
        </nav>

        <div className="space-y-2 border-t border-white/10 p-3">
          <Link
            to="/"
            target="_blank"
            rel="noreferrer"
            className="flex items-center justify-between rounded-lg px-3 py-2 text-xs font-medium text-[var(--text-inverse-muted)] transition hover:bg-[var(--bg-sidebar-hover)] hover:text-[var(--text-inverse)]"
          >
            <span>View Public Website</span>
            <ExternalLink className="h-3.5 w-3.5" aria-hidden="true" />
          </Link>
          <div className="rounded-lg bg-white/5 px-3 py-2">
            <div className="truncate text-xs font-semibold">{user?.full_name}</div>
            <div className="truncate text-[11px] text-[var(--text-inverse-muted)]">{user?.email}</div>
          </div>
          <button
            type="button"
            onClick={handleLogout}
            className="flex w-full items-center gap-2 rounded-lg px-3 py-2 text-xs font-medium text-[var(--text-inverse-muted)] transition hover:bg-[var(--bg-sidebar-hover)] hover:text-[var(--text-inverse)]"
          >
            <LogOut className="h-4 w-4" aria-hidden="true" />
            <span>Sign Out</span>
          </button>
        </div>
      </aside>

      <div className="flex min-w-0 flex-1 flex-col">
        <header className="no-print sticky top-0 z-20 flex items-center justify-between border-b border-line bg-surface/95 px-4 py-3 backdrop-blur lg:hidden">
          <button
            type="button"
            onClick={() => setSidebarOpen(true)}
            aria-label="Open navigation menu"
            className="rounded-md border border-line p-2 text-ink hover:bg-subtle"
          >
            <Menu className="h-5 w-5" aria-hidden="true" />
          </button>
          <span className="font-display text-sm font-semibold text-ink">{bakeryName}</span>
          <Link to="/admin/pos" className="rounded-md bg-primary px-3 py-1.5 text-xs font-semibold text-[var(--action-primary-text)]">
            POS
          </Link>
        </header>

        <main className="flex-1 p-4 sm:p-6">
          <Outlet />
        </main>
      </div>
    </div>
  );
}
