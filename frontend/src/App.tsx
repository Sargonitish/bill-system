import React from 'react';
import { BrowserRouter, Navigate, Route, Routes } from 'react-router-dom';
import { AuthProvider } from './context/AuthContext';
import { SiteConfigProvider } from './context/SiteConfigContext';
import { ToastProvider } from './context/ToastContext';
import { PublicLayout } from './components/layout/PublicLayout';
import { AdminLayout, ProtectedRoute } from './components/layout/AdminLayout';
import { HomePage } from './pages/public/HomePage';
import { CustomCakesPage } from './pages/public/CustomCakesPage';
import {
  AboutPage,
  ContactPage,
  LegalPage,
  PublicCategoriesPage,
  PublicGalleryPage,
  PublicOffersPage,
  PublicProductsPage,
} from './pages/public/PublicPages';
import { LoginPage } from './pages/admin/LoginPage';
import { DashboardPage } from './pages/admin/DashboardPage';
import { PosPage } from './pages/admin/PosPage';
import { CakeOrdersPage } from './pages/admin/CakeOrdersPage';
import { InvoicesPage } from './pages/admin/InvoicesPage';
import { ProductsPage } from './pages/admin/ProductsPage';
import { CategoriesPage } from './pages/admin/CategoriesPage';
import { InventoryPage } from './pages/admin/InventoryPage';
import { ExpensesPage } from './pages/admin/ExpensesPage';
import { ReportsPage } from './pages/admin/ReportsPage';
import { CmsPage } from './pages/admin/CmsPage';
import { StaffPage } from './pages/admin/StaffPage';
import { SettingsPage } from './pages/admin/SettingsPage';

export default function App() {
  return (
    <BrowserRouter>
      <ToastProvider>
        <AuthProvider>
          <SiteConfigProvider>
            <Routes>
              {/* Main Public Bakery Website */}
              <Route element={<PublicLayout />}>
                <Route path="/" element={<HomePage />} />
                <Route path="/about" element={<AboutPage />} />
                <Route path="/products" element={<PublicProductsPage />} />
                <Route path="/custom-cakes" element={<CustomCakesPage />} />
                <Route path="/categories" element={<PublicCategoriesPage />} />
                <Route path="/offers" element={<PublicOffersPage />} />
                <Route path="/gallery" element={<PublicGalleryPage />} />
                <Route path="/contact" element={<ContactPage />} />
                <Route path="/privacy-policy" element={<LegalPage type="privacy" />} />
                <Route path="/terms-and-conditions" element={<LegalPage type="terms" />} />
              </Route>

              {/* Staff Login */}
              <Route path="/admin/login" element={<LoginPage />} />

              {/* Authenticated Staff (Cashier + Super Admin) */}
              <Route element={<ProtectedRoute />}>
                <Route path="/admin" element={<AdminLayout />}>
                  <Route index element={<Navigate to="/admin/pos" replace />} />
                  <Route path="pos" element={<PosPage />} />
                  <Route path="cake-orders" element={<CakeOrdersPage />} />
                  <Route path="invoices" element={<InvoicesPage />} />

                  {/* Super Admin Only */}
                  <Route element={<ProtectedRoute adminOnly />}>
                    <Route path="dashboard" element={<DashboardPage />} />
                    <Route path="products" element={<ProductsPage />} />
                    <Route path="categories" element={<CategoriesPage />} />
                    <Route path="inventory" element={<InventoryPage />} />
                    <Route path="expenses" element={<ExpensesPage />} />
                    <Route path="reports" element={<ReportsPage />} />
                    <Route path="cms" element={<CmsPage />} />
                    <Route path="staff" element={<StaffPage />} />
                    <Route path="settings" element={<SettingsPage />} />
                  </Route>
                </Route>
              </Route>

              <Route path="*" element={<Navigate to="/" replace />} />
            </Routes>
          </SiteConfigProvider>
        </AuthProvider>
      </ToastProvider>
    </BrowserRouter>
  );
}
