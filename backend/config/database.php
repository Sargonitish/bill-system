<?php
declare(strict_types=1);

use App\Core\Env;

$backendRoot = dirname(__DIR__);
$sqliteRel = Env::get('DB_SQLITE_PATH', 'storage/database.sqlite');
$sqlitePath = str_starts_with($sqliteRel, '/') || preg_match('/^[A-Za-z]:[\\\\\/]/', $sqliteRel)
    ? $sqliteRel
    : $backendRoot . '/' . ltrim($sqliteRel, '/\\');

return [
    'driver' => strtolower(Env::get('DB_DRIVER', 'sqlite')),
    'sqlite' => [
        'path' => $sqlitePath,
    ],
    'mysql' => [
        'host' => Env::get('DB_HOST', '127.0.0.1'),
        'port' => (int) Env::get('DB_PORT', '3306'),
        'database' => Env::get('DB_NAME', 'bakery_billing'),
        'username' => Env::get('DB_USER', 'root'),
        'password' => Env::get('DB_PASS', ''),
        'charset' => Env::get('DB_CHARSET', 'utf8mb4'),
        'ssl' => Env::bool('DB_SSL', false),
        'ssl_ca' => Env::get('DB_SSL_CA', '/etc/ssl/certs/ca-certificates.crt'),
    ],
];
