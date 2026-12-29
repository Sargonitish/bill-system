<?php
declare(strict_types=1);

/**
 * Router script for PHP built-in development server.
 * Run: php -c backend/php.ini -S 127.0.0.1:8000 -t backend/public backend/public/router.php
 */

$uri = (string) (parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/');
$publicDir = __DIR__;

// Block direct execution of scripts under /uploads
if (str_starts_with($uri, '/uploads/') && preg_match('/\.(php|phtml|phar|pl|py|sh|cgi)$/i', $uri) === 1) {
    http_response_code(403);
    header('Content-Type: application/json');
    echo json_encode(['success' => false, 'message' => 'Forbidden']);
    exit;
}

// Serve static uploaded files directly
$filePath = realpath($publicDir . $uri);
$uploadsRoot = realpath($publicDir . '/uploads');
if ($filePath !== false && $uploadsRoot !== false && str_starts_with($filePath, $uploadsRoot) && is_file($filePath)) {
    $ext = strtolower(pathinfo($filePath, PATHINFO_EXTENSION));
    $mimeMap = [
        'jpg' => 'image/jpeg',
        'jpeg' => 'image/jpeg',
        'png' => 'image/png',
        'webp' => 'image/webp',
        'svg' => 'image/svg+xml',
        'gif' => 'image/gif',
    ];
    header('Content-Type: ' . ($mimeMap[$ext] ?? 'application/octet-stream'));
    header('X-Content-Type-Options: nosniff');
    header('Cache-Control: public, max-age=86400');
    readfile($filePath);
    exit;
}

require __DIR__ . '/index.php';
