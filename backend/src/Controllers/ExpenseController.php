<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Database;
use App\Core\Money;
use App\Core\Request;
use App\Core\Response;
use App\Core\Validator;
use App\Services\AuditService;

final class ExpenseController
{
    public static function categories(Request $request): void
    {
        $rows = Database::fetchAll(
            'SELECT ec.*, (SELECT COALESCE(SUM(e.amount), 0) FROM expenses e WHERE e.expense_category_id = ec.id AND e.deleted_at IS NULL) AS total_spent
             FROM expense_categories ec
             ORDER BY ec.name ASC'
        );
        foreach ($rows as &$r) {
            $r['id'] = (int) $r['id'];
            $r['is_active'] = (bool) $r['is_active'];
            $r['total_spent'] = Money::round2((float) $r['total_spent']);
        }
        Response::ok($rows);
    }

    public static function storeCategory(Request $request): void
    {
        $data = $request->all();
        $v = new Validator();
        if (!$v->validate($data, [
            'name' => ['required', 'string', 'min:2', 'max:100'],
            'description' => ['nullable', 'string', 'max:250'],
        ])) {
            Response::validationError($v->errors());
        }

        if (Database::fetchOne('SELECT id FROM expense_categories WHERE LOWER(name) = LOWER(?)', [trim((string) $data['name'])]) !== null) {
            Response::validationError(['name' => 'Expense category already exists.']);
        }

        Database::execute(
            'INSERT INTO expense_categories (name, description, is_active, created_at, updated_at) VALUES (?, ?, 1, ?, ?)',
            [trim((string) $data['name']), trim((string) ($data['description'] ?? '')), Database::nowExpr(), Database::nowExpr()]
        );
        $id = Database::lastInsertId();
        $row = Database::fetchOne('SELECT * FROM expense_categories WHERE id = ?', [$id]);
        AuditService::log($request->userId(), 'expense_category.created', 'expense_category', $id, "Created expense category {$data['name']}", null, $row, $request);
        Response::created($row, 'Expense category created.');
    }

    public static function updateCategory(Request $request): void
    {
        $id = (int) $request->param('id');
        $existing = Database::fetchOne('SELECT * FROM expense_categories WHERE id = ?', [$id]);
        if ($existing === null) {
            Response::error('Expense category not found.', 404);
        }

        $data = $request->all();
        $v = new Validator();
        if (!$v->validate($data, [
            'name' => ['required', 'string', 'min:2', 'max:100'],
            'description' => ['nullable', 'string', 'max:250'],
        ])) {
            Response::validationError($v->errors());
        }

        Database::execute(
            'UPDATE expense_categories SET name = ?, description = ?, is_active = ?, updated_at = ? WHERE id = ?',
            [
                trim((string) $data['name']),
                trim((string) ($data['description'] ?? '')),
                isset($data['is_active']) ? (int) (bool) $data['is_active'] : (int) $existing['is_active'],
                Database::nowExpr(),
                $id,
            ]
        );
        $updated = Database::fetchOne('SELECT * FROM expense_categories WHERE id = ?', [$id]);
        Response::ok($updated, 'Expense category updated.');
    }

    public static function destroyCategory(Request $request): void
    {
        $id = (int) $request->param('id');
        $cnt = (int) Database::fetchColumn('SELECT COUNT(*) FROM expenses WHERE expense_category_id = ? AND deleted_at IS NULL', [$id]);
        if ($cnt > 0) {
            Response::error('Cannot delete category with existing expense records.', 409);
        }
        Database::execute('DELETE FROM expense_categories WHERE id = ?', [$id]);
        Response::ok(null, 'Expense category deleted.');
    }

    public static function index(Request $request): void
    {
        $where = ['e.deleted_at IS NULL'];
        $params = [];

        $from = trim((string) $request->query('from', ''));
        $to = trim((string) $request->query('to', ''));
        if ($from !== '') {
            $where[] = 'e.expense_date >= ?';
            $params[] = $from;
        }
        if ($to !== '') {
            $where[] = 'e.expense_date <= ?';
            $params[] = $to;
        }

        $catId = (int) $request->query('category_id', 0);
        if ($catId > 0) {
            $where[] = 'e.expense_category_id = ?';
            $params[] = $catId;
        }

        $search = trim((string) $request->query('search', ''));
        if ($search !== '') {
            $where[] = '(LOWER(e.name) LIKE LOWER(?) OR LOWER(COALESCE(e.description, \'\')) LIKE LOWER(?))';
            $params[] = '%' . $search . '%';
            $params[] = '%' . $search . '%';
        }

        $rows = Database::fetchAll(
            'SELECT e.*, ec.name AS category_name, u.full_name AS created_by_name
             FROM expenses e
             INNER JOIN expense_categories ec ON ec.id = e.expense_category_id
             LEFT JOIN users u ON u.id = e.created_by
             WHERE ' . implode(' AND ', $where) . '
             ORDER BY e.expense_date DESC, e.id DESC',
            $params
        );

        $total = 0.0;
        foreach ($rows as &$r) {
            $r['id'] = (int) $r['id'];
            $r['expense_category_id'] = (int) $r['expense_category_id'];
            $r['amount'] = Money::round2((float) $r['amount']);
            $total += $r['amount'];
        }

        // Net profit summary matching date range
        $salesWhere = ["status = 'completed'"];
        $salesParams = [];
        $dateExpr = Database::dateOnly('created_at');
        if ($from !== '') {
            $salesWhere[] = "{$dateExpr} >= ?";
            $salesParams[] = $from;
        }
        if ($to !== '') {
            $salesWhere[] = "{$dateExpr} <= ?";
            $salesParams[] = $to;
        }

        $revenue = (float) Database::fetchColumn(
            'SELECT COALESCE(SUM(subtotal - discount_amount), 0) FROM invoices WHERE ' . implode(' AND ', $salesWhere),
            $salesParams
        );
        $cogs = (float) Database::fetchColumn(
            'SELECT COALESCE(SUM(ii.quantity * ii.purchase_cost), 0)
             FROM invoice_items ii INNER JOIN invoices i ON i.id = ii.invoice_id
             WHERE ' . str_replace('status', 'i.status', str_replace($dateExpr, Database::dateOnly('i.created_at'), implode(' AND ', $salesWhere))),
            $salesParams
        );

        $grossProfit = Money::round2($revenue - $cogs);
        $netProfit = Money::round2($grossProfit - $total);

        Response::ok([
            'items' => $rows,
            'summary' => [
                'total_expenses' => Money::round2($total),
                'count' => count($rows),
                'net_sales_revenue' => Money::round2($revenue),
                'cogs' => Money::round2($cogs),
                'gross_profit' => $grossProfit,
                'estimated_net_profit' => $netProfit,
            ],
        ]);
    }

    public static function store(Request $request): void
    {
        $data = $request->all();
        $v = new Validator();
        if (!$v->validate($data, [
            'name' => ['required', 'string', 'min:2', 'max:160'],
            'expense_category_id' => ['required', 'integer'],
            'amount' => ['required', 'numeric', 'min:0.01'],
            'expense_date' => ['required', 'date'],
            'description' => ['nullable', 'string', 'max:1000'],
        ])) {
            Response::validationError($v->errors());
        }

        $cat = Database::fetchOne('SELECT id, name FROM expense_categories WHERE id = ?', [(int) $data['expense_category_id']]);
        if ($cat === null) {
            Response::validationError(['expense_category_id' => 'Invalid expense category.']);
        }

        $amt = Money::round2((float) $data['amount']);
        $now = Database::nowExpr();
        Database::execute(
            'INSERT INTO expenses (expense_category_id, name, amount, expense_date, description, created_by, created_at, updated_at)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?)',
            [
                (int) $data['expense_category_id'],
                trim((string) $data['name']),
                $amt,
                (string) $data['expense_date'],
                trim((string) ($data['description'] ?? '')),
                $request->userId(),
                $now,
                $now,
            ]
        );
        $id = Database::lastInsertId();
        $created = Database::fetchOne(
            'SELECT e.*, ec.name AS category_name FROM expenses e INNER JOIN expense_categories ec ON ec.id = e.expense_category_id WHERE e.id = ?',
            [$id]
        );
        AuditService::log($request->userId(), 'expense.created', 'expense', $id, "Recorded expense {$data['name']} ({$amt})", null, $created, $request);
        Response::created($created, 'Expense recorded.');
    }

    public static function update(Request $request): void
    {
        $id = (int) $request->param('id');
        $existing = Database::fetchOne('SELECT * FROM expenses WHERE id = ? AND deleted_at IS NULL', [$id]);
        if ($existing === null) {
            Response::error('Expense record not found.', 404);
        }

        $data = $request->all();
        $v = new Validator();
        if (!$v->validate($data, [
            'name' => ['required', 'string', 'min:2', 'max:160'],
            'expense_category_id' => ['required', 'integer'],
            'amount' => ['required', 'numeric', 'min:0.01'],
            'expense_date' => ['required', 'date'],
            'description' => ['nullable', 'string', 'max:1000'],
        ])) {
            Response::validationError($v->errors());
        }

        $amt = Money::round2((float) $data['amount']);
        Database::execute(
            'UPDATE expenses SET expense_category_id = ?, name = ?, amount = ?, expense_date = ?, description = ?, updated_at = ? WHERE id = ?',
            [
                (int) $data['expense_category_id'],
                trim((string) $data['name']),
                $amt,
                (string) $data['expense_date'],
                trim((string) ($data['description'] ?? '')),
                Database::nowExpr(),
                $id,
            ]
        );
        $updated = Database::fetchOne(
            'SELECT e.*, ec.name AS category_name FROM expenses e INNER JOIN expense_categories ec ON ec.id = e.expense_category_id WHERE e.id = ?',
            [$id]
        );
        AuditService::log($request->userId(), 'expense.updated', 'expense', $id, "Updated expense {$data['name']}", $existing, $updated, $request);
        Response::ok($updated, 'Expense updated.');
    }

    public static function destroy(Request $request): void
    {
        $id = (int) $request->param('id');
        $existing = Database::fetchOne('SELECT * FROM expenses WHERE id = ? AND deleted_at IS NULL', [$id]);
        if ($existing === null) {
            Response::error('Expense record not found.', 404);
        }
        Database::execute('UPDATE expenses SET deleted_at = ?, updated_at = ? WHERE id = ?', [Database::nowExpr(), Database::nowExpr(), $id]);
        AuditService::log($request->userId(), 'expense.deleted', 'expense', $id, "Archived expense {$existing['name']}", $existing, null, $request);
        Response::ok(null, 'Expense removed.');
    }
}
