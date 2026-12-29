# Starts Hearth & Crumb Bakery Backend (PHP 8.3+) and Frontend (Vite React)
$root = Split-Path -Parent $PSScriptRoot
$phpIni = Join-Path $root "backend\php.ini"
$backendPublic = Join-Path $root "backend\public"
$backendRouter = Join-Path $root "backend\public\router.php"
$frontendDir = Join-Path $root "frontend"

Write-Host "Ensuring database is migrated and seeded..."
php -c $phpIni (Join-Path $root "backend\database\migrate.php")
php -c $phpIni (Join-Path $root "backend\database\seed.php")

Write-Host "Starting PHP API server on http://127.0.0.1:8000 ..."
Start-Process -FilePath "php" -ArgumentList @("-c", $phpIni, "-S", "127.0.0.1:8000", "-t", $backendPublic, $backendRouter) -WorkingDirectory $root

Write-Host "Starting React Vite frontend on http://127.0.0.1:5173 ..."
Set-Location $frontendDir
pnpm run dev
