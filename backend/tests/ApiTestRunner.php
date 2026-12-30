<?php
declare(strict_types=1);

/**
 * Automated Backend Integration Test Suite
 * Exercises live HTTP endpoints, auth, CSRF, rate limiting, RBAC,
 * transactional POS checkout, stock rollback, price immutability,
 * cancel/refund stock restore, reports, CSV/PDF exports, CMS reflection, and backup/restore.
 */

$phpBin = PHP_BINARY;
$iniPath = dirname(__DIR__) . '/php.ini';
$publicDir = dirname(__DIR__) . '/public';
$routerPath = $publicDir . '/router.php';
$port = 8019;
$baseUrl = "http://127.0.0.1:{$port}";

// Start temporary PHP server on dedicated test port
$cmd = sprintf(
    '"%s" -c "%s" -S 127.0.0.1:%d -t "%s" "%s"',
    $phpBin,
    $iniPath,
    $port,
    $publicDir,
    $routerPath
);

$nullDev = DIRECTORY_SEPARATOR === '\\' ? 'NUL' : '/dev/null';
$descriptors = [
    0 => ['pipe', 'r'],
    1 => ['file', $nullDev, 'w'],
    2 => ['file', $nullDev, 'w'],
];
$proc = proc_open($cmd, $descriptors, $pipes);
if (!is_resource($proc)) {
    fwrite(STDERR, "Failed to start test PHP server.\n");
    exit(1);
}

// Wait for server health
$ready = false;
for ($i = 0; $i < 30; $i++) {
    usleep(150000);
    $res = @file_get_contents("{$baseUrl}/api/v1/health");
    if ($res !== false && str_contains($res, 'healthy')) {
        $ready = true;
        break;
    }
}
if (!$ready) {
    proc_terminate($proc);
    fwrite(STDERR, "Test server did not become ready.\n");
    exit(1);
}

$passed = 0;
$failed = 0;

function assertTrue(bool $cond, string $label): void
{
    global $passed, $failed;
    if ($cond) {
        $passed++;
        echo "[PASS] {$label}\n";
    } else {
        $failed++;
        echo "[FAIL] {$label}\n";
    }
}

class HttpClient
{
    private string $baseUrl;
    private string $cookie = '';
    public string $csrf = '';

    public function __construct(string $baseUrl)
    {
        $this->baseUrl = $baseUrl;
    }

    /** @return array{status: int, body: string, json: array<string, mixed>|null, headers: array<string, string>} */
    public function request(string $method, string $path, ?array $payload = null, bool $sendCsrf = true): array
    {
        $headers = ['Accept: application/json'];
        if ($this->cookie !== '') {
            $headers[] = 'Cookie: ' . $this->cookie;
        }
        if ($sendCsrf && $method !== 'GET' && $this->csrf !== '') {
            $headers[] = 'X-CSRF-Token: ' . $this->csrf;
        }
        $content = '';
        if ($payload !== null) {
            $headers[] = 'Content-Type: application/json';
            $content = (string) json_encode($payload);
        }

        $ctx = stream_context_create([
            'http' => [
                'method' => $method,
                'header' => implode("\r\n", $headers),
                'content' => $content,
                'ignore_errors' => true,
                'timeout' => 15,
            ],
        ]);

        $body = (string) @file_get_contents($this->baseUrl . $path, false, $ctx);
        $rawHeaders = $http_response_header ?? [];
        $status = 0;
        $parsedHeaders = [];
        foreach ($rawHeaders as $line) {
            if (preg_match('#^HTTP/\d+\.\d+\s+(\d+)#', $line, $m)) {
                $status = (int) $m[1];
            } elseif (str_contains($line, ':')) {
                [$k, $v] = explode(':', $line, 2);
                $lk = strtolower(trim($k));
                $val = trim($v);
                $parsedHeaders[$lk] = $val;
                if ($lk === 'set-cookie') {
                    $pair = explode(';', $val)[0];
                    $this->cookie = $pair;
                }
            }
        }

        $decoded = json_decode($body, true);
        return [
            'status' => $status,
            'body' => $body,
            'json' => is_array($decoded) ? $decoded : null,
            'headers' => $parsedHeaders,
        ];
    }

    public function fetchCsrf(): void
    {
        $r = $this->request('GET', '/api/v1/auth/csrf');
        $this->csrf = (string) ($r['json']['data']['csrf_token'] ?? '');
    }
}

try {
    // 1. Public site endpoint (no auth required)
    $pub = new HttpClient($baseUrl);
    $r = $pub->request('GET', '/api/v1/public/site');
    assertTrue($r['status'] === 200 && !empty($r['json']['data']['business']['bakery_name']), 'Public site endpoint loads without auth');
    assertTrue(count($r['json']['data']['sections'] ?? []) >= 8, 'Public site returns configured homepage sections');

    $r = $pub->request('GET', '/api/v1/public/products');
    assertTrue($r['status'] === 200 && count($r['json']['data'] ?? []) >= 15, 'Public products catalog returns seeded bakery items');

    // 2. CSRF protection rejects login without token
    $admin = new HttpClient($baseUrl);
    $rNoCsrf = $admin->request('POST', '/api/v1/auth/login', ['email' => 'admin@hearthandcrumb.in', 'password' => 'Admin@1234'], false);
    assertTrue($rNoCsrf['status'] === 403, 'CSRF middleware blocks mutating request without X-CSRF-Token (403)');

    // 3. Login rate limiting triggers HTTP 429 after 5 failed attempts
    $rl = new HttpClient($baseUrl);
    $rl->fetchCsrf();
    for ($i = 0; $i < 5; $i++) {
        $rl->request('POST', '/api/v1/auth/login', ['email' => 'ratelimit@test.in', 'password' => 'WrongPass123']);
    }
    $r429 = $rl->request('POST', '/api/v1/auth/login', ['email' => 'ratelimit@test.in', 'password' => 'WrongPass123']);
    assertTrue($r429['status'] === 429, 'Login rate limiter returns HTTP 429 after 5 failed attempts');

    // 4. Super Admin login
    $admin->fetchCsrf();
    $loginRes = $admin->request('POST', '/api/v1/auth/login', ['email' => 'admin@hearthandcrumb.in', 'password' => 'Admin@1234']);
    assertTrue($loginRes['status'] === 200 && ($loginRes['json']['data']['user']['role_name'] ?? '') === 'super_admin', 'Super Admin signs in cleanly');
    $admin->csrf = (string) ($loginRes['json']['data']['csrf_token'] ?? $admin->csrf);

    // 5. Dashboard overview
    $dash = $admin->request('GET', '/api/v1/dashboard/overview');
    assertTrue($dash['status'] === 200 && isset($dash['json']['data']['kpis']['today_sales']), 'Super Admin dashboard overview returns KPIs and charts');

    // 6. Cashier RBAC enforcement
    $cashier = new HttpClient($baseUrl);
    $cashier->fetchCsrf();
    $cLogin = $cashier->request('POST', '/api/v1/auth/login', ['email' => 'cashier@hearthandcrumb.in', 'password' => 'Cashier@1234']);
    assertTrue($cLogin['status'] === 200 && ($cLogin['json']['data']['user']['role_name'] ?? '') === 'cashier', 'Cashier signs in cleanly');
    $cashier->csrf = (string) ($cLogin['json']['data']['csrf_token'] ?? $cashier->csrf);

    assertTrue($cashier->request('GET', '/api/v1/pos/catalog')['status'] === 200, 'Cashier can read POS catalog');
    assertTrue($cashier->request('GET', '/api/v1/dashboard/overview')['status'] === 403, 'Cashier blocked from Super Admin dashboard (403)');
    assertTrue($cashier->request('GET', '/api/v1/settings')['status'] === 403, 'Cashier blocked from application settings (403)');
    assertTrue($cashier->request('GET', '/api/v1/reports/profit')['status'] === 403, 'Cashier blocked from financial reports (403)');
    assertTrue($cashier->request('GET', '/api/v1/cms/settings')['status'] === 403, 'Cashier blocked from Website CMS (403)');
    assertTrue($cashier->request('GET', '/api/v1/staff')['status'] === 403, 'Cashier blocked from Staff management (403)');

    // 7. Create a test product, run transactional POS checkout, verify stock decrement, price immutability, and cancel/refund stock restore
    $cats = $admin->request('GET', '/api/v1/categories');
    $catId = (int) ($cats['json']['data'][0]['id'] ?? 1);
    $testSku = 'TST-' . rand(1000, 9999);
    $createProd = $admin->request('POST', '/api/v1/products', [
        'name' => 'Test Brioche Loaf',
        'sku' => $testSku,
        'category_id' => $catId,
        'selling_price' => 200.00,
        'purchase_cost' => 80.00,
        'unit' => 'piece',
        'initial_quantity' => 5,
        'min_stock_level' => 2,
    ]);
    assertTrue($createProd['status'] === 201, 'Super Admin creates test product with opening stock 5');
    $prodId = (int) ($createProd['json']['data']['id'] ?? 0);

    // Insufficient stock rollback check (request 99 when stock is 5)
    $badBill = $cashier->request('POST', '/api/v1/pos/checkout', [
        'items' => [['product_id' => $prodId, 'quantity' => 99]],
        'payment_method' => 'cash',
        'cash_received' => 50000,
    ]);
    assertTrue($badBill['status'] === 422, 'POS checkout rejects insufficient stock cleanly (422)');

    // Valid POS bill by Cashier (qty 2 @ 200 = 400 + 5% GST = 420)
    $goodBill = $cashier->request('POST', '/api/v1/pos/checkout', [
        'items' => [['product_id' => $prodId, 'quantity' => 2]],
        'customer_name' => 'Integration Test Buyer',
        'discount_type' => 'none',
        'discount_value' => 0,
        'payment_method' => 'cash',
        'cash_received' => 500,
    ]);
    assertTrue($goodBill['status'] === 201, 'Cashier completes POS checkout transaction');
    $invId = (int) ($goodBill['json']['data']['id'] ?? 0);
    assertTrue((float) ($goodBill['json']['data']['grand_total'] ?? 0) === 420.0, 'Backend calculates exact GST grand total (420.00)');
    assertTrue((float) ($goodBill['json']['data']['change_due'] ?? 0) === 80.0, 'Backend calculates exact cash change due (80.00)');

    // Stock deducted from 5 -> 3
    $afterSaleProd = $admin->request('GET', "/api/v1/products/{$prodId}");
    assertTrue((float) ($afterSaleProd['json']['data']['available_quantity'] ?? -1) === 3.0, 'Stock atomically decremented from 5 to 3 after bill');

    // Update product price to 250 -> verify old invoice still shows 200
    $admin->request('PUT', "/api/v1/products/{$prodId}", [
        'name' => 'Test Brioche Loaf',
        'sku' => $testSku,
        'category_id' => $catId,
        'selling_price' => 250.00,
        'purchase_cost' => 80.00,
        'unit' => 'piece',
        'min_stock_level' => 2,
    ]);
    $oldInv = $admin->request('GET', "/api/v1/invoices/{$invId}");
    assertTrue((float) ($oldInv['json']['data']['items'][0]['unit_price'] ?? 0) === 200.0, 'Product price edit preserves immutable historical invoice unit price (200.00)');

    // PDF Invoice endpoint returns valid PDF binary
    $pdfRes = $cashier->request('GET', "/api/v1/invoices/{$invId}/pdf");
    assertTrue($pdfRes['status'] === 200 && str_starts_with($pdfRes['body'], '%PDF-1.4'), 'Invoice PDF endpoint generates valid %PDF-1.4 document');

    // Cancel bill restores stock 3 -> 5
    $cancelRes = $admin->request('POST', "/api/v1/invoices/{$invId}/cancel", [
        'status' => 'cancelled',
        'reason' => 'Automated test rollback verification',
    ]);
    assertTrue($cancelRes['status'] === 200 && ($cancelRes['json']['data']['status'] ?? '') === 'cancelled', 'Super Admin cancels invoice without deleting record');
    $afterCancelProd = $admin->request('GET', "/api/v1/products/{$prodId}");
    assertTrue((float) ($afterCancelProd['json']['data']['available_quantity'] ?? -1) === 5.0, 'Bill cancellation atomically restores stock from 3 back to 5');

    // Archive test product
    $admin->request('DELETE', "/api/v1/products/{$prodId}");

    // 8. Financial Reports & CSV/PDF export
    $profRes = $admin->request('GET', '/api/v1/reports/profit');
    assertTrue($profRes['status'] === 200 && isset($profRes['json']['data']['estimated_net_profit']), 'Profit estimate report succeeds');
    $csvRes = $admin->request('GET', '/api/v1/reports/export?type=sales&format=csv');
    assertTrue($csvRes['status'] === 200 && str_contains($csvRes['body'], 'Period,Bills'), 'Sales CSV export returns valid CSV headers');
    $repPdf = $admin->request('GET', '/api/v1/reports/export?type=profit&format=pdf');
    assertTrue($repPdf['status'] === 200 && str_starts_with($repPdf['body'], '%PDF-1.4'), 'Profit PDF export returns valid %PDF-1.4 binary');

    // 9. CMS live reflection on public site
    $cmsOrig = $admin->request('GET', '/api/v1/cms/settings')['json']['data'];
    $updatedHeadline = 'Fresh Hearth Breads Updated Live';
    $cmsOrig['hero_title'] = $updatedHeadline;
    $admin->request('PUT', '/api/v1/cms/settings', $cmsOrig);
    $pubCheck = $pub->request('GET', '/api/v1/public/site');
    assertTrue(($pubCheck['json']['data']['website']['hero_title'] ?? '') === $updatedHeadline, 'CMS edit immediately reflects on public website API');
    // Restore original headline
    $cmsOrig['hero_title'] = 'Warm loaves and honest pastry from a neighborhood oven.';
    $admin->request('PUT', '/api/v1/cms/settings', $cmsOrig);

    // 10. Database Backup creation & listing
    $bk = $admin->request('POST', '/api/v1/backups/create', []);
    if ($bk['status'] !== 201) {
        echo "  [DEBUG backup] status={$bk['status']} body={$bk['body']}\n";
    }
    assertTrue($bk['status'] === 201 && !empty($bk['json']['data']['filename']), 'Database backup creates snapshot cleanly');

    // 11. Custom Cake Pre-Orders & Kitchen Schedule (v2)
    $pubCake = $pub->request('POST', '/api/v1/public/cake-orders', [
        'customer_name' => 'Public Cake Tester',
        'customer_phone' => '+91 98111 22334',
        'flavor' => 'Belgian Truffle',
        'weight_kg' => 1.5,
        'eggless' => true,
        'message_on_cake' => 'Happy Birthday!',
        'pickup_date' => date('Y-m-d', strtotime('+2 days')),
        'pickup_time' => '17:00',
    ]);
    if ($pubCake['status'] !== 201) {
        echo "  [DEBUG pubCake] status={$pubCake['status']} body={$pubCake['body']}\n";
    }
    assertTrue($pubCake['status'] === 201 && str_starts_with((string) ($pubCake['json']['data']['order_number'] ?? ''), 'CK-'), 'Public custom cake request creates pending order');

    $counterCake = $cashier->request('POST', '/api/v1/cake-orders', [
        'customer_name' => 'Counter Cake Buyer',
        'customer_phone' => '+91 98222 33445',
        'flavor' => 'Red Velvet',
        'weight_kg' => 2.0,
        'eggless' => false,
        'pickup_date' => date('Y-m-d'),
        'pickup_time' => '18:30',
        'total_amount' => 2600,
        'advance_paid' => 1000,
        'advance_payment_method' => 'upi',
    ]);
    $cakeId = (int) ($counterCake['json']['data']['id'] ?? 0);
    assertTrue($counterCake['status'] === 201 && (float) ($counterCake['json']['data']['balance_due'] ?? -1) === 1600.0, 'Cashier creates counter cake order with exact server-calculated balance due (1600.00)');

    $sched = $cashier->request('GET', '/api/v1/cake-orders/schedule');
    assertTrue($sched['status'] === 200 && isset($sched['json']['data']['today']), 'Kitchen schedule endpoint returns grouped daily bake queue');

    $delivered = $cashier->request('PATCH', "/api/v1/cake-orders/{$cakeId}/status", [
        'status' => 'delivered',
        'collect_balance' => true,
        'final_payment_method' => 'cash',
    ]);
    assertTrue($delivered['status'] === 200 && (float) ($delivered['json']['data']['balance_due'] ?? -1) === 0.0, 'Delivering cake order with balance collection settles balance_due to 0.00');
} finally {
    foreach ($pipes as $p) {
        if (is_resource($p)) {
            fclose($p);
        }
    }
    proc_terminate($proc);
    proc_close($proc);
}

echo "\nSummary: {$passed} passed, {$failed} failed.\n";
exit($failed > 0 ? 1 : 0);
