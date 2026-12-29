<?php
declare(strict_types=1);

namespace App\Middleware;

use App\Core\Request;

final class CorsMiddleware
{
    public static function handle(string $allowedOriginsRaw): void
    {
        $origin = $_SERVER['HTTP_ORIGIN'] ?? '';
        if ($origin === '') {
            return;
        }

        $allowed = array_filter(array_map('trim', explode(',', $allowedOriginsRaw)));
        $match = in_array($origin, $allowed, true)
            || str_starts_with($origin, 'http://localhost:')
            || str_starts_with($origin, 'http://127.0.0.1:');

        if ($match) {
            header('Access-Control-Allow-Origin: ' . $origin);
            header('Access-Control-Allow-Credentials: true');
            header('Access-Control-Allow-Headers: Content-Type, X-CSRF-Token, X-Requested-With, Accept');
            header('Access-Control-Allow-Methods: GET, POST, PUT, PATCH, DELETE, OPTIONS');
            header('Vary: Origin');
        }

        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'OPTIONS') {
            http_response_code(204);
            exit;
        }
    }
}
