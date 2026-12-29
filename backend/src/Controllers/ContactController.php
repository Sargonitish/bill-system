<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Database;
use App\Core\Request;
use App\Core\Response;
use App\Core\Validator;
use App\Services\AuditService;

final class ContactController
{
    public static function submit(Request $request): void
    {
        $data = $request->all();
        $v = new Validator();
        if (!$v->validate($data, [
            'sender_name' => ['required', 'string', 'min:2', 'max:120'],
            'sender_email' => ['required', 'email', 'max:160'],
            'sender_phone' => ['nullable', 'string', 'max:40'],
            'subject' => ['nullable', 'string', 'max:180'],
            'message' => ['required', 'string', 'min:5', 'max:2000'],
        ])) {
            Response::validationError($v->errors());
        }

        Database::execute(
            'INSERT INTO contact_messages (sender_name, sender_email, sender_phone, subject, message, is_read, created_at)
             VALUES (?, ?, ?, ?, ?, 0, ?)',
            [
                trim((string) $data['sender_name']),
                trim((string) $data['sender_email']),
                trim((string) ($data['sender_phone'] ?? '')),
                trim((string) ($data['subject'] ?? 'General Bakery Inquiry')),
                trim((string) $data['message']),
                Database::nowExpr(),
            ]
        );
        $id = Database::lastInsertId();
        Response::created(['id' => $id], 'Thank you. Your message has been sent to the bakery team.');
    }

    public static function index(Request $request): void
    {
        $rows = Database::fetchAll('SELECT * FROM contact_messages ORDER BY is_read ASC, created_at DESC LIMIT 200');
        foreach ($rows as &$r) {
            $r['id'] = (int) $r['id'];
            $r['is_read'] = (bool) $r['is_read'];
        }
        Response::ok($rows);
    }

    public static function markRead(Request $request): void
    {
        $id = (int) $request->param('id');
        $isRead = isset($request->all()['is_read']) ? (int) (bool) $request->all()['is_read'] : 1;
        Database::execute('UPDATE contact_messages SET is_read = ? WHERE id = ?', [$isRead, $id]);
        Response::ok(null, 'Inquiry status updated.');
    }

    public static function destroy(Request $request): void
    {
        $id = (int) $request->param('id');
        Database::execute('DELETE FROM contact_messages WHERE id = ?', [$id]);
        AuditService::log($request->userId(), 'contact.deleted', 'contact_message', $id, "Deleted inquiry #{$id}", null, null, $request);
        Response::ok(null, 'Inquiry deleted.');
    }
}
