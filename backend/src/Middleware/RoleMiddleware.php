<?php
declare(strict_types=1);

namespace App\Middleware;

use App\Core\Request;
use App\Core\Response;

final class RoleMiddleware
{
    /** @param array<int, string> $allowedRoles */
    public static function requireRoles(array $allowedRoles): callable
    {
        return function (Request $request) use ($allowedRoles): void {
            $user = $request->user();
            if ($user === null) {
                Response::error('Authentication required.', 401);
            }
            $role = (string) ($user['role_name'] ?? '');
            if (!in_array($role, $allowedRoles, true)) {
                Response::error('You do not have permission to access this resource.', 403);
            }
        };
    }

    public static function superAdmin(): callable
    {
        return self::requireRoles(['super_admin']);
    }

    public static function staff(): callable
    {
        return self::requireRoles(['super_admin', 'cashier']);
    }
}
