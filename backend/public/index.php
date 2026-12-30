<?php
declare(strict_types=1);

use App\Controllers\AuthController;
use App\Controllers\CakeOrderController;
use App\Controllers\CategoryController;
use App\Controllers\CmsController;
use App\Controllers\ContactController;
use App\Controllers\DashboardController;
use App\Controllers\ExpenseController;
use App\Controllers\InventoryController;
use App\Controllers\InvoiceController;
use App\Controllers\PosController;
use App\Controllers\ProductController;
use App\Controllers\PublicSiteController;
use App\Controllers\ReportController;
use App\Controllers\SettingsController;
use App\Controllers\StaffController;
use App\Core\Request;
use App\Core\Response;
use App\Core\Router;
use App\Middleware\AuthMiddleware;
use App\Middleware\CorsMiddleware;
use App\Middleware\CsrfMiddleware;
use App\Middleware\RoleMiddleware;
use App\Services\AuthService;

require_once dirname(__DIR__) . '/src/bootstrap.php';

$appConfig = require dirname(__DIR__) . '/config/app.php';

set_exception_handler(function (Throwable $e) use ($appConfig): void {
    error_log('[BakeryAPI] ' . $e->getMessage() . ' in ' . $e->getFile() . ':' . $e->getLine());
    $msg = !empty($appConfig['debug']) ? $e->getMessage() : 'An unexpected server error occurred.';
    Response::error($msg, 500);
});

CorsMiddleware::handle((string) ($appConfig['cors_origin'] ?? 'http://localhost:5173'));
AuthService::startSession($appConfig);

$request = Request::capture();
$router = new Router();

$auth = [AuthMiddleware::class, 'handle'];
$csrf = [CsrfMiddleware::class, 'handle'];
$adminOnly = [$auth, RoleMiddleware::superAdmin()];
$adminMutate = [$auth, RoleMiddleware::superAdmin(), $csrf];
$staffRead = [$auth, RoleMiddleware::staff()];
$staffMutate = [$auth, RoleMiddleware::staff(), $csrf];

// Health check
$router->get('/api/v1/health', fn(Request $req) => Response::ok(['status' => 'healthy', 'timestamp' => date('c')]));

// Authentication
$router->get('/api/v1/auth/csrf', [AuthController::class, 'csrf']);
$router->post('/api/v1/auth/login', [AuthController::class, 'login'], [$csrf]);
$router->post('/api/v1/auth/logout', [AuthController::class, 'logout'], [$csrf]);
$router->get('/api/v1/auth/me', [AuthController::class, 'me']);
$router->post('/api/v1/auth/change-password', [AuthController::class, 'changePassword'], $staffMutate);

// Public Storefront (no authentication required)
$router->get('/api/v1/public/site', [PublicSiteController::class, 'site']);
$router->get('/api/v1/public/products', [PublicSiteController::class, 'products']);
$router->get('/api/v1/public/products/{slug}', [PublicSiteController::class, 'productBySlug']);
$router->get('/api/v1/public/categories', [PublicSiteController::class, 'categories']);
$router->get('/api/v1/public/offers', [PublicSiteController::class, 'offers']);
$router->get('/api/v1/public/gallery', [PublicSiteController::class, 'gallery']);
$router->post('/api/v1/public/contact', [ContactController::class, 'submit']);
$router->post('/api/v1/public/cake-orders', [CakeOrderController::class, 'publicRequest']);

// Custom Cake Pre-Orders & Kitchen Schedule (Super Admin & Cashier)
$router->get('/api/v1/cake-orders', [CakeOrderController::class, 'index'], $staffRead);
$router->get('/api/v1/cake-orders/schedule', [CakeOrderController::class, 'schedule'], $staffRead);
$router->post('/api/v1/cake-orders', [CakeOrderController::class, 'store'], $staffMutate);
$router->post('/api/v1/cake-orders/upload', [CakeOrderController::class, 'uploadReference'], $staffMutate);
$router->put('/api/v1/cake-orders/{id}', [CakeOrderController::class, 'update'], $staffMutate);
$router->patch('/api/v1/cake-orders/{id}/status', [CakeOrderController::class, 'updateStatus'], $staffMutate);

// Dashboard (Super Admin)
$router->get('/api/v1/dashboard/overview', [DashboardController::class, 'overview'], $adminOnly);

// Categories
$router->get('/api/v1/categories', [CategoryController::class, 'index'], $staffRead);
$router->post('/api/v1/categories', [CategoryController::class, 'store'], $adminMutate);
$router->put('/api/v1/categories/{id}', [CategoryController::class, 'update'], $adminMutate);
$router->delete('/api/v1/categories/{id}', [CategoryController::class, 'destroy'], $adminMutate);

// Products
$router->get('/api/v1/products', [ProductController::class, 'index'], $staffRead);
$router->get('/api/v1/products/{id}', [ProductController::class, 'show'], $staffRead);
$router->post('/api/v1/products', [ProductController::class, 'store'], $adminMutate);
$router->put('/api/v1/products/{id}', [ProductController::class, 'update'], $adminMutate);
$router->patch('/api/v1/products/{id}/status', [ProductController::class, 'patchStatus'], $adminMutate);
$router->delete('/api/v1/products/{id}', [ProductController::class, 'destroy'], $adminMutate);
$router->post('/api/v1/products/{id}/images', [ProductController::class, 'uploadImage'], $adminMutate);
$router->delete('/api/v1/products/{id}/images/{imageId}', [ProductController::class, 'deleteImage'], $adminMutate);

// POS & Invoices
$router->get('/api/v1/pos/catalog', [PosController::class, 'catalog'], $staffRead);
$router->post('/api/v1/pos/checkout', [PosController::class, 'checkout'], $staffMutate);
$router->get('/api/v1/invoices', [InvoiceController::class, 'index'], $staffRead);
$router->get('/api/v1/invoices/{id}', [InvoiceController::class, 'show'], $staffRead);
$router->post('/api/v1/invoices/{id}/cancel', [InvoiceController::class, 'cancel'], $adminMutate);
$router->get('/api/v1/invoices/{id}/pdf', [InvoiceController::class, 'pdf'], $staffRead);

// Inventory (Super Admin)
$router->get('/api/v1/inventory', [InventoryController::class, 'index'], $adminOnly);
$router->get('/api/v1/inventory/alerts', [InventoryController::class, 'alerts'], $adminOnly);
$router->get('/api/v1/inventory/transactions', [InventoryController::class, 'transactions'], $adminOnly);
$router->post('/api/v1/inventory/stock-in', [InventoryController::class, 'stockIn'], $adminMutate);
$router->post('/api/v1/inventory/stock-out', [InventoryController::class, 'stockOut'], $adminMutate);
$router->post('/api/v1/inventory/adjust', [InventoryController::class, 'adjust'], $adminMutate);
$router->get('/api/v1/inventory/report/export', [InventoryController::class, 'exportReport'], $adminOnly);

// Expenses (Super Admin)
$router->get('/api/v1/expense-categories', [ExpenseController::class, 'categories'], $adminOnly);
$router->post('/api/v1/expense-categories', [ExpenseController::class, 'storeCategory'], $adminMutate);
$router->put('/api/v1/expense-categories/{id}', [ExpenseController::class, 'updateCategory'], $adminMutate);
$router->delete('/api/v1/expense-categories/{id}', [ExpenseController::class, 'destroyCategory'], $adminMutate);
$router->get('/api/v1/expenses', [ExpenseController::class, 'index'], $adminOnly);
$router->post('/api/v1/expenses', [ExpenseController::class, 'store'], $adminMutate);
$router->put('/api/v1/expenses/{id}', [ExpenseController::class, 'update'], $adminMutate);
$router->delete('/api/v1/expenses/{id}', [ExpenseController::class, 'destroy'], $adminMutate);

// Financial Reports (Super Admin)
$router->get('/api/v1/reports/sales', [ReportController::class, 'sales'], $adminOnly);
$router->get('/api/v1/reports/products', [ReportController::class, 'products'], $adminOnly);
$router->get('/api/v1/reports/categories', [ReportController::class, 'categories'], $adminOnly);
$router->get('/api/v1/reports/payments', [ReportController::class, 'payments'], $adminOnly);
$router->get('/api/v1/reports/discounts', [ReportController::class, 'discounts'], $adminOnly);
$router->get('/api/v1/reports/expenses', [ReportController::class, 'expenses'], $adminOnly);
$router->get('/api/v1/reports/profit', [ReportController::class, 'profit'], $adminOnly);
$router->get('/api/v1/reports/export', [ReportController::class, 'export'], $adminOnly);

// Website CMS (Super Admin)
$router->post('/api/v1/uploads', [CmsController::class, 'upload'], $adminMutate);
$router->get('/api/v1/cms/settings', [CmsController::class, 'getSettings'], $adminOnly);
$router->put('/api/v1/cms/settings', [CmsController::class, 'updateSettings'], $adminMutate);
$router->get('/api/v1/cms/sections', [CmsController::class, 'listSections'], $adminOnly);
$router->post('/api/v1/cms/sections', [CmsController::class, 'storeSection'], $adminMutate);
$router->put('/api/v1/cms/sections/{id}', [CmsController::class, 'updateSection'], $adminMutate);
$router->delete('/api/v1/cms/sections/{id}', [CmsController::class, 'destroySection'], $adminMutate);
$router->patch('/api/v1/cms/sections/reorder', [CmsController::class, 'reorderSections'], $adminMutate);
$router->get('/api/v1/cms/banners', [CmsController::class, 'listBanners'], $adminOnly);
$router->post('/api/v1/cms/banners', [CmsController::class, 'storeBanner'], $adminMutate);
$router->put('/api/v1/cms/banners/{id}', [CmsController::class, 'updateBanner'], $adminMutate);
$router->delete('/api/v1/cms/banners/{id}', [CmsController::class, 'destroyBanner'], $adminMutate);
$router->get('/api/v1/cms/gallery', [CmsController::class, 'listGallery'], $adminOnly);
$router->post('/api/v1/cms/gallery', [CmsController::class, 'storeGallery'], $adminMutate);
$router->delete('/api/v1/cms/gallery/{id}', [CmsController::class, 'destroyGallery'], $adminMutate);
$router->get('/api/v1/cms/offers', [CmsController::class, 'listOffers'], $adminOnly);
$router->post('/api/v1/cms/offers', [CmsController::class, 'storeOffer'], $adminMutate);
$router->put('/api/v1/cms/offers/{id}', [CmsController::class, 'updateOffer'], $adminMutate);
$router->delete('/api/v1/cms/offers/{id}', [CmsController::class, 'destroyOffer'], $adminMutate);
$router->get('/api/v1/cms/contact-messages', [ContactController::class, 'index'], $adminOnly);
$router->patch('/api/v1/cms/contact-messages/{id}', [ContactController::class, 'markRead'], $adminMutate);
$router->delete('/api/v1/cms/contact-messages/{id}', [ContactController::class, 'destroy'], $adminMutate);

// Staff Management (Super Admin)
$router->get('/api/v1/staff', [StaffController::class, 'index'], $adminOnly);
$router->post('/api/v1/staff', [StaffController::class, 'store'], $adminMutate);
$router->put('/api/v1/staff/{id}', [StaffController::class, 'update'], $adminMutate);
$router->patch('/api/v1/staff/{id}/toggle-active', [StaffController::class, 'toggleActive'], $adminMutate);
$router->post('/api/v1/staff/{id}/reset-password', [StaffController::class, 'resetPassword'], $adminMutate);

// Settings, Audit Logs & Backups (Super Admin)
$router->get('/api/v1/settings', [SettingsController::class, 'show'], $adminOnly);
$router->put('/api/v1/settings', [SettingsController::class, 'update'], $adminMutate);
$router->get('/api/v1/audit-logs', [SettingsController::class, 'auditLogs'], $adminOnly);
$router->get('/api/v1/backups', [SettingsController::class, 'listBackups'], $adminOnly);
$router->post('/api/v1/backups/create', [SettingsController::class, 'createBackup'], $adminMutate);
$router->get('/api/v1/backups/{filename}/download', [SettingsController::class, 'downloadBackup'], $adminOnly);
$router->post('/api/v1/backups/restore', [SettingsController::class, 'restoreBackup'], $adminMutate);

$router->dispatch($request);
