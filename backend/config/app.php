<?php
declare(strict_types=1);

use App\Core\Env;

return [
    'env' => Env::get('APP_ENV', 'production'),
    'debug' => Env::bool('APP_DEBUG', false),
    'url' => rtrim(Env::get('APP_URL', 'http://127.0.0.1:8000'), '/'),
    'cors_origin' => Env::get('CORS_ORIGIN', 'http://localhost:5173'),
    'session_name' => Env::get('SESSION_NAME', 'hcb_session'),
    'session_secure' => Env::bool('SESSION_SECURE', false),
    'upload_max_bytes' => (int) Env::get('UPLOAD_MAX_BYTES', '5242880'),
    'upload_dir' => dirname(__DIR__) . '/public/uploads',
    'storage_dir' => dirname(__DIR__) . '/storage',
    'backup_dir' => dirname(__DIR__) . '/storage/backups',
    'session_dir' => dirname(__DIR__) . '/storage/sessions',
    'timezone' => 'Asia/Kolkata',
    'login_max_attempts' => 5,
    'login_lock_minutes' => 15,
];
