<?php
declare(strict_types=1);

use App\Core\Database;
use App\Core\Env;

$backendRoot = dirname(__DIR__);

// Simple PSR-4 autoloader for App\*
spl_autoload_register(function (string $class) use ($backendRoot): void {
    $prefix = 'App\\';
    if (!str_starts_with($class, $prefix)) {
        return;
    }
    $relative = str_replace('\\', '/', substr($class, strlen($prefix)));
    $file = $backendRoot . '/src/' . $relative . '.php';
    if (is_file($file)) {
        require_once $file;
    }
});

Env::load($backendRoot . '/.env');

$appConfig = require $backendRoot . '/config/app.php';
$dbConfig = require $backendRoot . '/config/database.php';

date_default_timezone_set((string) ($appConfig['timezone'] ?? 'Asia/Kolkata'));

Database::init($dbConfig);
