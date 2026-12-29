<?php
declare(strict_types=1);

namespace App\Middleware;

use App\Core\Request;
use App\Core\Response;
use App\Services\AuthService;

final class AuthMiddleware
{
    public static function handle(Request $request): void
    {
        $user = AuthService::currentUser();
        if ($user === null) {
            Response::error('Authentication required. Please sign in.', 401);
        }
        $request->setUser($user);
    }
}
