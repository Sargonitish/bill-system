<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Database;
use App\Core\FileUploader;
use App\Core\Money;
use App\Core\Request;
use App\Core\Response;
use App\Core\Validator;
use App\Services\AuditService;
use RuntimeException;

final class CakeOrderController
{
    private const STATUSES = 'pending,confirmed,baking,decorating,ready,delivered,cancelled';
    private const PAY_METHODS = 'cash,upi,card,other';

    public static function index(Request $request): void
    {
        $where = ['1=1'];
        $params = [];

        $status = trim((string) $request->query('status', ''));
        if ($status !== '' && in_array($status, explode(',', self::STATUSES), true)) {
            $where[] = 'co.status = ?';
            $params[] = $status;
        }

        $pickupDate = trim((string) $request->query('pickup_date', ''));
        if ($pickupDate !== '') {
            $where[] = 'co.pickup_date = ?';
            $params[] = $pickupDate;
        }

        $search = trim((string) $request->query('search', ''));
        if ($search !== '') {
            $where[] = '(LOWER(co.order_number) LIKE LOWER(?) OR LOWER(co.customer_name) LIKE LOWER(?) OR LOWER(co.customer_phone) LIKE LOWER(?) OR LOWER(co.flavor) LIKE LOWER(?))';
            $like = '%' . $search . '%';
            array_push($params, $like, $like, $like, $like);
        }

        $rows = Database::fetchAll(
            'SELECT co.*, u.full_name AS created_by_name
             FROM cake_orders co
             LEFT JOIN users u ON u.id = co.created_by
             WHERE ' . implode(' AND ', $where) . '
             ORDER BY co.pickup_date ASC, co.pickup_time ASC, co.id DESC
             LIMIT 300',
            $params
        );

        foreach ($rows as &$r) {
            $r = self::formatRow($r);
        }
        Response::ok($rows);
    }

    public static function schedule(Request $request): void
    {
        $today = date('Y-m-d');
        $tomorrow = date('Y-m-d', strtotime('+1 day'));

        $rows = Database::fetchAll(
            "SELECT co.*, u.full_name AS created_by_name
             FROM cake_orders co
             LEFT JOIN users u ON u.id = co.created_by
             WHERE co.status NOT IN ('cancelled')
             ORDER BY co.pickup_date ASC, co.pickup_time ASC"
        );

        $todayOrders = [];
        $tomorrowOrders = [];
        $upcomingOrders = [];
        $counts = [
            'pending' => 0,
            'confirmed' => 0,
            'baking' => 0,
            'decorating' => 0,
            'ready' => 0,
            'delivered' => 0,
        ];
        $pendingBalance = 0.0;

        foreach ($rows as $raw) {
            $r = self::formatRow($raw);
            $st = (string) $r['status'];
            if (isset($counts[$st])) {
                $counts[$st]++;
            }
            if ($st !== 'delivered' && $st !== 'cancelled') {
                $pendingBalance += (float) $r['balance_due'];
            }
            if ($r['pickup_date'] === $today) {
                $todayOrders[] = $r;
            } elseif ($r['pickup_date'] === $tomorrow) {
                $tomorrowOrders[] = $r;
            } elseif ($r['pickup_date'] > $tomorrow && $st !== 'delivered') {
                $upcomingOrders[] = $r;
            }
        }

        Response::ok([
            'today_date' => $today,
            'tomorrow_date' => $tomorrow,
            'today' => $todayOrders,
            'tomorrow' => $tomorrowOrders,
            'upcoming' => $upcomingOrders,
            'counts' => $counts,
            'pending_balance_due' => Money::round2($pendingBalance),
        ]);
    }

    public static function store(Request $request): void
    {
        $data = $request->all();
        $v = new Validator();
        if (!$v->validate($data, [
            'customer_name' => ['required', 'string', 'min:2', 'max:120'],
            'customer_phone' => ['required', 'string', 'min:7', 'max:40'],
            'customer_email' => ['nullable', 'email', 'max:160'],
            'flavor' => ['required', 'string', 'min:2', 'max:120'],
            'weight_kg' => ['required', 'numeric', 'min:0.25', 'max:25'],
            'tiers' => ['nullable', 'integer', 'min:1', 'max:5'],
            'pickup_date' => ['required', 'date'],
            'pickup_time' => ['required', 'string', 'max:20'],
            'delivery_type' => ['nullable', 'in:pickup,delivery'],
            'total_amount' => ['required', 'numeric', 'min:0'],
            'advance_paid' => ['nullable', 'numeric', 'min:0'],
            'advance_payment_method' => ['nullable', 'in:' . self::PAY_METHODS],
            'status' => ['nullable', 'in:' . self::STATUSES],
        ])) {
            Response::validationError($v->errors());
        }

        $total = Money::round2((float) $data['total_amount']);
        $advance = min($total, Money::round2((float) ($data['advance_paid'] ?? 0)));
        $balance = Money::round2(max(0.0, $total - $advance));
        $advMethod = $advance > 0 ? (string) ($data['advance_payment_method'] ?? 'cash') : null;
        $status = (string) ($data['status'] ?? ($advance > 0 ? 'confirmed' : 'pending'));
        $orderNo = self::generateOrderNumber();
        $now = Database::nowExpr();

        Database::execute(
            'INSERT INTO cake_orders (
                order_number, customer_name, customer_phone, customer_email,
                flavor, weight_kg, eggless, tiers, message_on_cake, design_notes, reference_image_path,
                pickup_date, pickup_time, delivery_type, delivery_address,
                total_amount, advance_paid, balance_due, advance_payment_method,
                status, source, created_by, created_at, updated_at
            ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
            [
                $orderNo,
                trim((string) $data['customer_name']),
                trim((string) $data['customer_phone']),
                trim((string) ($data['customer_email'] ?? '')) ?: null,
                trim((string) $data['flavor']),
                round((float) $data['weight_kg'], 2),
                !empty($data['eggless']) ? 1 : 0,
                (int) ($data['tiers'] ?? 1),
                trim((string) ($data['message_on_cake'] ?? '')) ?: null,
                trim((string) ($data['design_notes'] ?? '')) ?: null,
                trim((string) ($data['reference_image_path'] ?? '')) ?: null,
                (string) $data['pickup_date'],
                trim((string) $data['pickup_time']),
                (string) ($data['delivery_type'] ?? 'pickup'),
                trim((string) ($data['delivery_address'] ?? '')) ?: null,
                $total,
                $advance,
                $balance,
                $advMethod,
                $status,
                'counter',
                $request->userId(),
                $now,
                $now,
            ]
        );
        $id = Database::lastInsertId();
        $created = Database::fetchOne('SELECT * FROM cake_orders WHERE id = ?', [$id]);
        AuditService::log($request->userId(), 'cake_order.created', 'cake_order', $id, "Created cake order {$orderNo} for {$data['customer_name']}", null, ['total' => $total, 'advance' => $advance], $request);
        Response::created($created !== null ? self::formatRow($created) : null, "Cake order {$orderNo} created.");
    }

    public static function publicRequest(Request $request): void
    {
        $data = $request->all();
        $v = new Validator();
        if (!$v->validate($data, [
            'customer_name' => ['required', 'string', 'min:2', 'max:120'],
            'customer_phone' => ['required', 'string', 'min:7', 'max:40'],
            'customer_email' => ['nullable', 'email', 'max:160'],
            'flavor' => ['required', 'string', 'min:2', 'max:120'],
            'weight_kg' => ['required', 'numeric', 'min:0.5', 'max:15'],
            'pickup_date' => ['required', 'date'],
            'pickup_time' => ['required', 'string', 'max:20'],
        ])) {
            Response::validationError($v->errors());
        }

        $orderNo = self::generateOrderNumber();
        $now = Database::nowExpr();

        Database::execute(
            'INSERT INTO cake_orders (
                order_number, customer_name, customer_phone, customer_email,
                flavor, weight_kg, eggless, tiers, message_on_cake, design_notes,
                pickup_date, pickup_time, delivery_type, delivery_address,
                total_amount, advance_paid, balance_due, status, source, created_at, updated_at
            ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 0, 0, 0, ?, ?, ?, ?)',
            [
                $orderNo,
                trim((string) $data['customer_name']),
                trim((string) $data['customer_phone']),
                trim((string) ($data['customer_email'] ?? '')) ?: null,
                trim((string) $data['flavor']),
                round((float) $data['weight_kg'], 2),
                !empty($data['eggless']) ? 1 : 0,
                max(1, min(5, (int) ($data['tiers'] ?? 1))),
                trim((string) ($data['message_on_cake'] ?? '')) ?: null,
                trim((string) ($data['design_notes'] ?? '')) ?: null,
                (string) $data['pickup_date'],
                trim((string) $data['pickup_time']),
                in_array(($data['delivery_type'] ?? 'pickup'), ['pickup', 'delivery'], true) ? (string) ($data['delivery_type'] ?? 'pickup') : 'pickup',
                trim((string) ($data['delivery_address'] ?? '')) ?: null,
                'pending',
                'website',
                $now,
                $now,
            ]
        );
        $id = Database::lastInsertId();
        Response::created(['id' => $id, 'order_number' => $orderNo], "Custom cake request {$orderNo} submitted. Our bakery team will confirm pricing and deposit shortly.");
    }

    public static function update(Request $request): void
    {
        $id = (int) $request->param('id');
        $existing = Database::fetchOne('SELECT * FROM cake_orders WHERE id = ?', [$id]);
        if ($existing === null) {
            Response::error('Cake order not found.', 404);
        }

        $data = $request->all();
        $v = new Validator();
        if (!$v->validate($data, [
            'customer_name' => ['required', 'string', 'min:2', 'max:120'],
            'customer_phone' => ['required', 'string', 'min:7', 'max:40'],
            'flavor' => ['required', 'string', 'min:2', 'max:120'],
            'weight_kg' => ['required', 'numeric', 'min:0.25', 'max:25'],
            'pickup_date' => ['required', 'date'],
            'pickup_time' => ['required', 'string', 'max:20'],
            'total_amount' => ['required', 'numeric', 'min:0'],
            'advance_paid' => ['nullable', 'numeric', 'min:0'],
        ])) {
            Response::validationError($v->errors());
        }

        $total = Money::round2((float) $data['total_amount']);
        $advance = min($total, Money::round2((float) ($data['advance_paid'] ?? $existing['advance_paid'])));
        $balance = $existing['status'] === 'delivered' && !empty($existing['final_payment_method'])
            ? 0.0
            : Money::round2(max(0.0, $total - $advance));

        Database::execute(
            'UPDATE cake_orders SET
                customer_name = ?, customer_phone = ?, customer_email = ?,
                flavor = ?, weight_kg = ?, eggless = ?, tiers = ?,
                message_on_cake = ?, design_notes = ?, reference_image_path = ?,
                pickup_date = ?, pickup_time = ?, delivery_type = ?, delivery_address = ?,
                total_amount = ?, advance_paid = ?, balance_due = ?, advance_payment_method = ?,
                updated_at = ?
             WHERE id = ?',
            [
                trim((string) $data['customer_name']),
                trim((string) $data['customer_phone']),
                trim((string) ($data['customer_email'] ?? '')) ?: null,
                trim((string) $data['flavor']),
                round((float) $data['weight_kg'], 2),
                !empty($data['eggless']) ? 1 : 0,
                (int) ($data['tiers'] ?? $existing['tiers']),
                trim((string) ($data['message_on_cake'] ?? '')) ?: null,
                trim((string) ($data['design_notes'] ?? '')) ?: null,
                array_key_exists('reference_image_path', $data) ? (trim((string) $data['reference_image_path']) ?: null) : $existing['reference_image_path'],
                (string) $data['pickup_date'],
                trim((string) $data['pickup_time']),
                (string) ($data['delivery_type'] ?? $existing['delivery_type']),
                trim((string) ($data['delivery_address'] ?? '')) ?: null,
                $total,
                $advance,
                $balance,
                $advance > 0 ? (string) ($data['advance_payment_method'] ?? $existing['advance_payment_method'] ?? 'cash') : null,
                Database::nowExpr(),
                $id,
            ]
        );
        $updated = Database::fetchOne('SELECT * FROM cake_orders WHERE id = ?', [$id]);
        AuditService::log($request->userId(), 'cake_order.updated', 'cake_order', $id, "Updated cake order {$existing['order_number']}", null, ['total' => $total, 'advance' => $advance], $request);
        Response::ok($updated !== null ? self::formatRow($updated) : null, 'Cake order updated.');
    }

    public static function updateStatus(Request $request): void
    {
        $id = (int) $request->param('id');
        $existing = Database::fetchOne('SELECT * FROM cake_orders WHERE id = ?', [$id]);
        if ($existing === null) {
            Response::error('Cake order not found.', 404);
        }

        $data = $request->all();
        $status = (string) ($data['status'] ?? '');
        if (!in_array($status, explode(',', self::STATUSES), true)) {
            Response::validationError(['status' => 'Invalid kitchen status.']);
        }

        $balanceDue = Money::round2((float) $existing['balance_due']);
        $finalMethod = $existing['final_payment_method'];
        if ($status === 'delivered' && !empty($data['collect_balance'])) {
            $pm = (string) ($data['final_payment_method'] ?? 'cash');
            if (in_array($pm, explode(',', self::PAY_METHODS), true)) {
                $finalMethod = $pm;
                $balanceDue = 0.0;
            }
        }

        Database::execute(
            'UPDATE cake_orders SET status = ?, balance_due = ?, final_payment_method = ?, updated_at = ? WHERE id = ?',
            [$status, $balanceDue, $finalMethod, Database::nowExpr(), $id]
        );
        AuditService::log($request->userId(), 'cake_order.status_updated', 'cake_order', $id, "Cake order {$existing['order_number']} moved to {$status}", ['status' => $existing['status']], ['status' => $status, 'balance_due' => $balanceDue], $request);

        $updated = Database::fetchOne('SELECT * FROM cake_orders WHERE id = ?', [$id]);
        Response::ok($updated !== null ? self::formatRow($updated) : null, "Order status updated to {$status}.");
    }

    public static function uploadReference(Request $request): void
    {
        $file = $request->file('image');
        if ($file === null) {
            Response::validationError(['image' => 'Please choose a reference image.']);
        }
        $appConfig = require dirname(__DIR__, 2) . '/config/app.php';
        try {
            $path = FileUploader::uploadImage($file, 'cake-orders', (string) $appConfig['upload_dir'], (int) $appConfig['upload_max_bytes']);
        } catch (RuntimeException $e) {
            Response::error($e->getMessage(), 422);
        }
        Response::created(['image_path' => $path], 'Reference image uploaded.');
    }

    private static function generateOrderNumber(): string
    {
        $year = date('Y');
        $prefix = "CK-{$year}-";
        $count = (int) Database::fetchColumn('SELECT COUNT(*) FROM cake_orders WHERE order_number LIKE ?', [$prefix . '%']);
        $seq = $count + 1;
        while (true) {
            $candidate = sprintf('%s%04d', $prefix, $seq);
            if (Database::fetchOne('SELECT id FROM cake_orders WHERE order_number = ?', [$candidate]) === null) {
                return $candidate;
            }
            $seq++;
        }
    }

    /** @param array<string, mixed> $r
     *  @return array<string, mixed>
     */
    private static function formatRow(array $r): array
    {
        return [
            'id' => (int) $r['id'],
            'order_number' => (string) $r['order_number'],
            'customer_name' => (string) $r['customer_name'],
            'customer_phone' => (string) $r['customer_phone'],
            'customer_email' => $r['customer_email'] ?? null,
            'flavor' => (string) $r['flavor'],
            'weight_kg' => round((float) $r['weight_kg'], 2),
            'eggless' => (bool) $r['eggless'],
            'tiers' => (int) $r['tiers'],
            'message_on_cake' => $r['message_on_cake'] ?? '',
            'design_notes' => $r['design_notes'] ?? '',
            'reference_image_path' => $r['reference_image_path'] ?? null,
            'pickup_date' => (string) $r['pickup_date'],
            'pickup_time' => (string) $r['pickup_time'],
            'delivery_type' => (string) $r['delivery_type'],
            'delivery_address' => $r['delivery_address'] ?? '',
            'total_amount' => Money::round2((float) $r['total_amount']),
            'advance_paid' => Money::round2((float) $r['advance_paid']),
            'balance_due' => Money::round2((float) $r['balance_due']),
            'advance_payment_method' => $r['advance_payment_method'] ?? null,
            'final_payment_method' => $r['final_payment_method'] ?? null,
            'status' => (string) $r['status'],
            'source' => (string) $r['source'],
            'created_by_name' => $r['created_by_name'] ?? null,
            'created_at' => (string) $r['created_at'],
        ];
    }
}
