<?php
declare(strict_types=1);

namespace App\Middleware;

use App\Core\Request;
use App\Core\Response;
use App\Services\AuthService;

final class CsrfMiddleware
{
    public static function handle(Request $request): void
    {
        $method = $request->method();
        if (in_array($method, ['GET', 'HEAD', 'OPTIONS'], true)) {
            return;
        }

        $expected = AuthService::csrfToken();
        $provided = $request->header('x-csrf-token', '');
        if ($provided === '') {
            $bodyToken = $request->input('_csrf');
            if (is_string($bodyToken)) {
                $provided = $bodyToken;
            }
        }

        if ($provided === '' || !hash_equals($expected, $provided)) {
            Response::error('Security token missing or expired. Please refresh and try again.', 403);
        }
    }
}
