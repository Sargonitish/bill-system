<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Database;
use App\Core\Request;
use App\Core\Response;
use App\Core\Validator;
use App\Services\AuditService;
use App\Services\BackupService;
use RuntimeException;

final class SettingsController
{
    public static function show(Request $request): void
    {
        $row = Database::fetchOne('SELECT * FROM business_settings WHERE id = 1');
        if ($row === null) {
            Response::error('Business settings not initialized.', 500);
        }

        $row['tax_enabled'] = (bool) $row['tax_enabled'];
        $row['tax_rate'] = (float) $row['tax_rate'];
        $row['tax_inclusive'] = (bool) $row['tax_inclusive'];
        $row['invoice_include_year'] = (bool) $row['invoice_include_year'];
        $row['invoice_next_number'] = (int) $row['invoice_next_number'];
        $row['invoice_padding'] = (int) $row['invoice_padding'];
        $row['show_gstin_on_receipt'] = (bool) $row['show_gstin_on_receipt'];
        $row['show_cashier_on_receipt'] = (bool) $row['show_cashier_on_receipt'];
        $row['payment_methods'] = json_decode((string) ($row['payment_methods_json'] ?? '[]'), true) ?: [];
        $row['opening_hours'] = json_decode((string) ($row['opening_hours_json'] ?? '[]'), true) ?: [];
        $row['db_driver'] = Database::driver();
        unset($row['payment_methods_json'], $row['opening_hours_json']);

        Response::ok($row);
    }

    public static function update(Request $request): void
    {
        $data = $request->all();
        $v = new Validator();
        if (!$v->validate($data, [
            'bakery_name' => ['required', 'string', 'min:2', 'max:150'],
            'currency_code' => ['required', 'string', 'min:2', 'max:10'],
            'currency_symbol' => ['required', 'string', 'min:1', 'max:10'],
            'tax_rate' => ['required', 'numeric', 'min:0', 'max:50'],
            'invoice_prefix' => ['required', 'string', 'min:1', 'max:20'],
            'invoice_next_number' => ['required', 'integer', 'min:1'],
            'default_receipt_format' => ['required', 'in:80mm,a4'],
        ])) {
            Response::validationError($v->errors());
        }

        $existing = Database::fetchOne('SELECT * FROM business_settings WHERE id = 1') ?: [];
        $payJson = isset($data['payment_methods']) && is_array($data['payment_methods'])
            ? json_encode($data['payment_methods'], JSON_UNESCAPED_UNICODE)
            : ($existing['payment_methods_json'] ?? '[]');
        $hoursJson = isset($data['opening_hours']) && is_array($data['opening_hours'])
            ? json_encode($data['opening_hours'], JSON_UNESCAPED_UNICODE)
            : ($existing['opening_hours_json'] ?? '[]');

        Database::execute(
            'UPDATE business_settings SET
                bakery_name = ?, logo_path = ?, address = ?, phone = ?, email = ?, gstin = ?,
                currency_code = ?, currency_symbol = ?, tax_enabled = ?, tax_label = ?, tax_rate = ?, tax_inclusive = ?,
                invoice_prefix = ?, invoice_include_year = ?, invoice_next_number = ?, invoice_padding = ?,
                default_receipt_format = ?, receipt_header_text = ?, receipt_footer_text = ?,
                show_gstin_on_receipt = ?, show_cashier_on_receipt = ?,
                payment_methods_json = ?, opening_hours_json = ?, updated_at = ?
             WHERE id = 1',
            [
                trim((string) $data['bakery_name']),
                array_key_exists('logo_path', $data) ? (($data['logo_path'] ?? '') !== '' ? trim((string) $data['logo_path']) : null) : ($existing['logo_path'] ?? null),
                trim((string) ($data['address'] ?? '')),
                trim((string) ($data['phone'] ?? '')),
                trim((string) ($data['email'] ?? '')),
                trim((string) ($data['gstin'] ?? '')),
                strtoupper(trim((string) $data['currency_code'])),
                trim((string) $data['currency_symbol']),
                isset($data['tax_enabled']) ? (int) (bool) $data['tax_enabled'] : 1,
                trim((string) ($data['tax_label'] ?? 'GST')),
                round((float) $data['tax_rate'], 2),
                isset($data['tax_inclusive']) ? (int) (bool) $data['tax_inclusive'] : 0,
                strtoupper(trim((string) $data['invoice_prefix'])),
                isset($data['invoice_include_year']) ? (int) (bool) $data['invoice_include_year'] : 1,
                (int) $data['invoice_next_number'],
                max(3, min(8, (int) ($data['invoice_padding'] ?? 4))),
                (string) $data['default_receipt_format'],
                trim((string) ($data['receipt_header_text'] ?? '')),
                trim((string) ($data['receipt_footer_text'] ?? '')),
                isset($data['show_gstin_on_receipt']) ? (int) (bool) $data['show_gstin_on_receipt'] : 1,
                isset($data['show_cashier_on_receipt']) ? (int) (bool) $data['show_cashier_on_receipt'] : 1,
                $payJson,
                $hoursJson,
                Database::nowExpr(),
            ]
        );

        AuditService::log($request->userId(), 'settings.updated', 'business_settings', 1, 'Updated bakery business settings', null, ['bakery_name' => $data['bakery_name']], $request);
        self::show($request);
    }

    public static function auditLogs(Request $request): void
    {
        $where = ['1=1'];
        $params = [];

        $action = trim((string) $request->query('action', ''));
        if ($action !== '') {
            $where[] = 'LOWER(a.action) LIKE LOWER(?)';
            $params[] = '%' . $action . '%';
        }
        $entity = trim((string) $request->query('entity_type', ''));
        if ($entity !== '') {
            $where[] = 'a.entity_type = ?';
            $params[] = $entity;
        }

        $rows = Database::fetchAll(
            'SELECT a.*, u.full_name AS user_name, u.email AS user_email
             FROM audit_logs a
             LEFT JOIN users u ON u.id = a.user_id
             WHERE ' . implode(' AND ', $where) . '
             ORDER BY a.created_at DESC, a.id DESC
             LIMIT 250',
            $params
        );
        Response::ok($rows);
    }

    public static function listBackups(Request $request): void
    {
        $appConfig = require dirname(__DIR__, 2) . '/config/app.php';
        Response::ok([
            'driver' => Database::driver(),
            'backups' => BackupService::listBackups((string) $appConfig['backup_dir']),
        ]);
    }

    public static function createBackup(Request $request): void
    {
        $appConfig = require dirname(__DIR__, 2) . '/config/app.php';
        $dbConfig = require dirname(__DIR__, 2) . '/config/database.php';
        try {
            $meta = BackupService::createBackup((string) $appConfig['backup_dir'], $dbConfig);
        } catch (RuntimeException $e) {
            Response::error($e->getMessage(), 500);
        }
        AuditService::log($request->userId(), 'backup.created', 'backup', $meta['filename'], "Created database backup {$meta['filename']}", null, $meta, $request);
        Response::created($meta, 'Database backup created.');
    }

    public static function downloadBackup(Request $request): void
    {
        $filename = basename($request->param('filename'));
        $appConfig = require dirname(__DIR__, 2) . '/config/app.php';
        $path = rtrim((string) $appConfig['backup_dir'], '/\\') . '/' . $filename;
        Response::fileDownload($path, $filename);
    }

    public static function restoreBackup(Request $request): void
    {
        $filename = trim((string) $request->input('filename', ''));
        if ($filename === '') {
            Response::validationError(['filename' => 'Please select a backup file to restore.']);
        }
        $appConfig = require dirname(__DIR__, 2) . '/config/app.php';
        $dbConfig = require dirname(__DIR__, 2) . '/config/database.php';
        try {
            BackupService::restoreBackup($filename, (string) $appConfig['backup_dir'], $dbConfig);
        } catch (RuntimeException $e) {
            Response::error($e->getMessage(), 422);
        }
        AuditService::log($request->userId(), 'backup.restored', 'backup', $filename, "Restored database from {$filename}", null, null, $request);
        Response::ok(null, "Database restored from {$filename}.");
    }
}
