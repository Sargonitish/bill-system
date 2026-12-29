<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Database;
use App\Core\Request;
use App\Core\Response;
use App\Core\Validator;
use App\Services\AuditService;
use App\Services\AuthService;

final class StaffController
{
    public static function index(Request $request): void
    {
        $rows = Database::fetchAll(
            'SELECT u.id, u.role_id, u.full_name, u.email, u.phone, u.is_active, u.can_view_all_bills, u.last_login_at, u.created_at,
                    r.name AS role_name, r.label AS role_label
             FROM users u
             INNER JOIN roles r ON r.id = u.role_id
             ORDER BY u.id ASC'
        );
        foreach ($rows as &$r) {
            $r['id'] = (int) $r['id'];
            $r['role_id'] = (int) $r['role_id'];
            $r['is_active'] = (bool) $r['is_active'];
            $r['can_view_all_bills'] = (bool) $r['can_view_all_bills'];
        }
        Response::ok($rows);
    }

    public static function store(Request $request): void
    {
        $data = $request->all();
        $v = new Validator();
        if (!$v->validate($data, [
            'full_name' => ['required', 'string', 'min:2', 'max:120'],
            'email' => ['required', 'email', 'max:160'],
            'phone' => ['nullable', 'string', 'max:30'],
            'role' => ['required', 'in:super_admin,cashier'],
            'password' => ['required', 'string', 'min:8', 'max:100'],
        ])) {
            Response::validationError($v->errors());
        }

        $email = strtolower(trim((string) $data['email']));
        if (Database::fetchOne('SELECT id FROM users WHERE LOWER(email) = LOWER(?)', [$email]) !== null) {
            Response::validationError(['email' => 'An account with this email already exists.']);
        }

        $roleRow = Database::fetchOne('SELECT id FROM roles WHERE name = ?', [(string) $data['role']]);
        if ($roleRow === null) {
            Response::error('Role configuration missing.', 500);
        }

        $now = Database::nowExpr();
        Database::execute(
            'INSERT INTO users (role_id, full_name, email, phone, password_hash, is_active, can_view_all_bills, created_at, updated_at)
             VALUES (?, ?, ?, ?, ?, 1, ?, ?, ?)',
            [
                (int) $roleRow['id'],
                trim((string) $data['full_name']),
                $email,
                trim((string) ($data['phone'] ?? '')),
                AuthService::hashPassword((string) $data['password']),
                isset($data['can_view_all_bills']) ? (int) (bool) $data['can_view_all_bills'] : ($data['role'] === 'super_admin' ? 1 : 0),
                $now,
                $now,
            ]
        );
        $id = Database::lastInsertId();
        AuditService::log($request->userId(), 'staff.created', 'user', $id, "Created {$data['role']} account for {$data['full_name']}", null, ['email' => $email, 'role' => $data['role']], $request);

        $created = Database::fetchOne(
            'SELECT u.id, u.role_id, u.full_name, u.email, u.phone, u.is_active, u.can_view_all_bills, u.created_at, r.name AS role_name, r.label AS role_label
             FROM users u INNER JOIN roles r ON r.id = u.role_id WHERE u.id = ?',
            [$id]
        );
        Response::created($created, 'Staff account created.');
    }

    public static function update(Request $request): void
    {
        $id = (int) $request->param('id');
        $existing = Database::fetchOne(
            'SELECT u.*, r.name AS role_name FROM users u INNER JOIN roles r ON r.id = u.role_id WHERE u.id = ?',
            [$id]
        );
        if ($existing === null) {
            Response::error('Staff member not found.', 404);
        }

        $data = $request->all();
        $v = new Validator();
        if (!$v->validate($data, [
            'full_name' => ['required', 'string', 'min:2', 'max:120'],
            'email' => ['required', 'email', 'max:160'],
            'phone' => ['nullable', 'string', 'max:30'],
            'role' => ['required', 'in:super_admin,cashier'],
        ])) {
            Response::validationError($v->errors());
        }

        $email = strtolower(trim((string) $data['email']));
        if (Database::fetchOne('SELECT id FROM users WHERE LOWER(email) = LOWER(?) AND id != ?', [$email, $id]) !== null) {
            Response::validationError(['email' => 'Email is already assigned to another account.']);
        }

        // Prevent demoting the last active super admin
        if ($existing['role_name'] === 'super_admin' && $data['role'] !== 'super_admin') {
            $activeAdmins = (int) Database::fetchColumn(
                "SELECT COUNT(*) FROM users u INNER JOIN roles r ON r.id = u.role_id WHERE r.name = 'super_admin' AND u.is_active = 1 AND u.id != ?",
                [$id]
            );
            if ($activeAdmins === 0) {
                Response::error('At least one active Super Admin account must remain.', 409);
            }
        }

        $roleRow = Database::fetchOne('SELECT id FROM roles WHERE name = ?', [(string) $data['role']]);
        Database::execute(
            'UPDATE users SET role_id = ?, full_name = ?, email = ?, phone = ?, can_view_all_bills = ?, updated_at = ? WHERE id = ?',
            [
                (int) ($roleRow['id'] ?? $existing['role_id']),
                trim((string) $data['full_name']),
                $email,
                trim((string) ($data['phone'] ?? '')),
                array_key_exists('can_view_all_bills', $data) ? (int) (bool) $data['can_view_all_bills'] : (int) $existing['can_view_all_bills'],
                Database::nowExpr(),
                $id,
            ]
        );
        AuditService::log($request->userId(), 'staff.updated', 'user', $id, "Updated staff account {$data['full_name']}", null, ['role' => $data['role']], $request);
        Response::ok(null, 'Staff account updated.');
    }

    public static function toggleActive(Request $request): void
    {
        $id = (int) $request->param('id');
        if ($id === $request->userId()) {
            Response::error('You cannot deactivate your own active account.', 409);
        }
        $existing = Database::fetchOne(
            'SELECT u.*, r.name AS role_name FROM users u INNER JOIN roles r ON r.id = u.role_id WHERE u.id = ?',
            [$id]
        );
        if ($existing === null) {
            Response::error('Staff member not found.', 404);
        }

        $nextActive = (int) $existing['is_active'] === 1 ? 0 : 1;
        if ($nextActive === 0 && $existing['role_name'] === 'super_admin') {
            $otherAdmins = (int) Database::fetchColumn(
                "SELECT COUNT(*) FROM users u INNER JOIN roles r ON r.id = u.role_id WHERE r.name = 'super_admin' AND u.is_active = 1 AND u.id != ?",
                [$id]
            );
            if ($otherAdmins === 0) {
                Response::error('At least one active Super Admin must remain.', 409);
            }
        }

        Database::execute('UPDATE users SET is_active = ?, updated_at = ? WHERE id = ?', [$nextActive, Database::nowExpr(), $id]);
        AuditService::log($request->userId(), $nextActive === 1 ? 'staff.activated' : 'staff.deactivated', 'user', $id, ($nextActive === 1 ? 'Activated' : 'Deactivated') . " {$existing['full_name']}", null, ['is_active' => (bool) $nextActive], $request);
        Response::ok(['is_active' => (bool) $nextActive], $nextActive === 1 ? 'Account activated.' : 'Account deactivated.');
    }

    public static function resetPassword(Request $request): void
    {
        $id = (int) $request->param('id');
        $existing = Database::fetchOne('SELECT id, full_name FROM users WHERE id = ?', [$id]);
        if ($existing === null) {
            Response::error('Staff member not found.', 404);
        }

        $data = $request->all();
        $v = new Validator();
        if (!$v->validate($data, ['new_password' => ['required', 'string', 'min:8', 'max:100']])) {
            Response::validationError($v->errors());
        }

        Database::execute(
            'UPDATE users SET password_hash = ?, updated_at = ? WHERE id = ?',
            [AuthService::hashPassword((string) $data['new_password']), Database::nowExpr(), $id]
        );
        AuditService::log($request->userId(), 'staff.password_reset', 'user', $id, "Reset password for {$existing['full_name']}", null, null, $request);
        Response::ok(null, 'Password reset successfully.');
    }
}
