<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Database;
use App\Core\Request;
use App\Core\Response;
use App\Core\Validator;
use App\Services\AuditService;
use App\Services\AuthService;

final class AuthController
{
    public static function csrf(Request $request): void
    {
        Response::ok([
            'csrf_token' => AuthService::csrfToken(),
        ]);
    }

    public static function login(Request $request): void
    {
        $v = new Validator();
        $data = $request->all();
        if (!$v->validate($data, [
            'email' => ['required', 'email'],
            'password' => ['required', 'string', 'min:4'],
        ])) {
            Response::validationError($v->errors());
        }

        $email = strtolower(trim((string) $data['email']));
        $password = (string) $data['password'];
        $ip = $request->ip();

        $appConfig = require dirname(__DIR__, 2) . '/config/app.php';
        $limit = AuthService::checkRateLimit(
            $email,
            $ip,
            (int) ($appConfig['login_max_attempts'] ?? 5),
            (int) ($appConfig['login_lock_minutes'] ?? 15)
        );
        if ($limit['blocked']) {
            Response::error(
                'Too many failed sign-in attempts. Please wait before trying again.',
                429,
                null,
                ['Retry-After' => (string) $limit['retry_after']]
            );
        }

        $user = AuthService::attemptLogin($email, $password);
        if ($user === null) {
            AuthService::recordAttempt($email, $ip, false);
            AuditService::log(null, 'auth.login_failed', 'auth', $email, "Failed sign-in attempt for {$email}", null, null, $request);
            Response::error('Invalid email or password, or account is inactive.', 401);
        }

        AuthService::clearFailedAttempts($email, $ip);
        AuthService::recordAttempt($email, $ip, true);
        AuditService::log((int) $user['id'], 'auth.login', 'user', (int) $user['id'], "User {$user['full_name']} signed in", null, null, $request);

        Response::ok([
            'user' => $user,
            'csrf_token' => AuthService::csrfToken(),
        ], 'Signed in successfully.');
    }

    public static function logout(Request $request): void
    {
        $user = AuthService::currentUser();
        if ($user !== null) {
            AuditService::log((int) $user['id'], 'auth.logout', 'user', (int) $user['id'], "User {$user['full_name']} signed out", null, null, $request);
        }
        AuthService::logout();
        Response::ok(null, 'Signed out successfully.');
    }

    public static function me(Request $request): void
    {
        $user = AuthService::currentUser();
        Response::ok([
            'user' => $user,
            'csrf_token' => AuthService::csrfToken(),
        ]);
    }

    public static function changePassword(Request $request): void
    {
        $user = $request->user();
        if ($user === null) {
            Response::error('Authentication required.', 401);
        }

        $v = new Validator();
        $data = $request->all();
        if (!$v->validate($data, [
            'current_password' => ['required', 'string'],
            'new_password' => ['required', 'string', 'min:8', 'max:100'],
            'confirm_password' => ['required', 'string'],
        ])) {
            Response::validationError($v->errors());
        }

        if ($data['new_password'] !== $data['confirm_password']) {
            Response::validationError(['confirm_password' => 'New password and confirmation do not match.']);
        }

        $row = Database::fetchOne('SELECT password_hash FROM users WHERE id = ?', [(int) $user['id']]);
        if ($row === null || !password_verify((string) $data['current_password'], (string) $row['password_hash'])) {
            Response::validationError(['current_password' => 'Current password is incorrect.']);
        }

        $newHash = AuthService::hashPassword((string) $data['new_password']);
        Database::execute(
            'UPDATE users SET password_hash = ?, updated_at = ? WHERE id = ?',
            [$newHash, Database::nowExpr(), (int) $user['id']]
        );
        AuditService::log((int) $user['id'], 'auth.password_changed', 'user', (int) $user['id'], "User {$user['full_name']} changed password", null, null, $request);

        Response::ok(null, 'Password updated successfully.');
    }
}
