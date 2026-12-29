# Hearth & Crumb Bakery Billing & Management System

A complete, production-ready Bakery Billing and Management System featuring a live CMS-driven **Main Public Website** and a secure role-based **Super Admin & Cashier Dashboard** with fast POS billing, 80mm thermal and A4 invoice printing, PDF invoice generation, atomic inventory tracking, expense management, financial reports, audit logging, and database backup/restore.

## Architecture

- **Frontend (`frontend/`)**: React 19, TypeScript, Vite, Tailwind CSS v4, React Router, Lucide Icons, single 3-tier DTCG design token system (`src/tokens/tokens.json` -> `src/styles/tokens.css`).
- **Backend (`backend/`)**: Modular PHP 8.3+ REST API (zero Composer dependency), prepared PDO queries, Argon2id password hashing, HttpOnly SameSite sessions, CSRF protection, DB-backed login rate limiting, pure PHP PDF 1.4 generator, and RFC 4180 CSV exporter.
- **Database (`backend/database/`)**: 21 normalized relational tables with identical schemas for **MySQL 8.0+** (`schema.mysql.sql`) and **SQLite 3** (`schema.sqlite.sql`). Defaults to SQLite for zero-config local startup and switches to MySQL 8+ via `backend/.env`.

## Quick Start (Local Development)

1. **Migrate and seed the database**:
   ```powershell
   php -c backend\php.ini backend\database\migrate.php
   php -c backend\php.ini backend\database\seed.php
   ```

2. **Install frontend packages**:
   ```powershell
   pnpm --dir frontend install --config.dangerouslyAllowAllBuilds=true
   ```

3. **Run both servers**:
   ```powershell
   .\scripts\start-dev.ps1
   ```
   - Public Website: `http://127.0.0.1:5173`
   - Staff & Admin Portal: `http://127.0.0.1:5173/admin/login`
   - PHP REST API: `http://127.0.0.1:8000/api/v1/health`

## Default Starter Accounts

- **Super Admin**: `admin@hearthandcrumb.in` / `Admin@1234`
- **Cashier (POS only)**: `cashier@hearthandcrumb.in` / `Cashier@1234`

Rotate both passwords under **Settings -> Change Password** and **Staff & Roles** before shop deployment.

## Switching to MySQL 8.0+ (Production)

1. Create a MySQL database (`bakery_billing`) with `utf8mb4_unicode_ci`.
2. Update `backend/.env`:
   ```env
   DB_DRIVER=mysql
   DB_HOST=127.0.0.1
   DB_PORT=3306
   DB_NAME=bakery_billing
   DB_USER=your_mysql_user
   DB_PASS=your_mysql_password
   SESSION_SECURE=true
   ```
3. Run migrations and initial seed:
   ```powershell
   php -c backend\php.ini backend\database\migrate.php
   php -c backend\php.ini backend\database\seed.php
   ```
4. Build the frontend (`pnpm --dir frontend run build`) and serve `frontend/dist/` behind Nginx or Apache with `/api` and `/uploads` proxied to `backend/public/index.php`.

## Running Automated Tests

```powershell
php -c backend\php.ini backend\tests\ApiTestRunner.php
pnpm --dir frontend run build
```
