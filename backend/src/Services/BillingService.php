<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use App\Core\Money;
use App\Core\Request;
use RuntimeException;

final class BillingService
{
    /**
     * Create an invoice atomically inside a single database transaction.
     * All monetary values are computed exclusively on the backend from DB product prices.
     *
     * @param array<string, mixed> $payload
     * @return array<string, mixed>
     */
    public static function checkout(array $payload, int $cashierId, ?Request $request = null): array
    {
        $items = $payload['items'] ?? [];
        if (!is_array($items) || count($items) === 0) {
            throw new RuntimeException('Add at least one product to the bill.');
        }

        $paymentMethod = (string) ($payload['payment_method'] ?? 'cash');
        if (!in_array($paymentMethod, ['cash', 'upi', 'card', 'other'], true)) {
            throw new RuntimeException('Invalid payment method.');
        }

        $discountType = (string) ($payload['discount_type'] ?? 'none');
        if (!in_array($discountType, ['none', 'flat', 'percent'], true)) {
            $discountType = 'none';
        }
        $discountValue = max(0.0, (float) ($payload['discount_value'] ?? 0));
        $customerName = trim((string) ($payload['customer_name'] ?? ''));
        $customerPhone = trim((string) ($payload['customer_phone'] ?? ''));
        $notes = trim((string) ($payload['notes'] ?? ''));
        $paymentRef = trim((string) ($payload['payment_reference'] ?? ''));
        $cashReceivedInput = (float) ($payload['cash_received'] ?? 0);

        return Database::transaction(function () use (
            $items, $paymentMethod, $discountType, $discountValue,
            $customerName, $customerPhone, $notes, $paymentRef, $cashReceivedInput,
            $cashierId, $request
        ): array {
            // Merge duplicate product lines safely
            $merged = [];
            foreach ($items as $line) {
                $pid = (int) ($line['product_id'] ?? 0);
                $qty = round((float) ($line['quantity'] ?? 0), 3);
                $itemDisc = max(0.0, (float) ($line['item_discount'] ?? 0));
                if ($pid <= 0 || $qty <= 0) {
                    throw new RuntimeException('Invalid item or quantity in cart.');
                }
                if (!isset($merged[$pid])) {
                    $merged[$pid] = ['qty' => 0.0, 'item_discount' => 0.0];
                }
                $merged[$pid]['qty'] = round($merged[$pid]['qty'] + $qty, 3);
                $merged[$pid]['item_discount'] = Money::round2($merged[$pid]['item_discount'] + $itemDisc);
            }

            // Load business settings for tax & invoice numbering
            $settings = Database::fetchOne('SELECT * FROM business_settings WHERE id = 1');
            if ($settings === null) {
                throw new RuntimeException('Business settings are missing.');
            }

            $taxEnabled = (bool) $settings['tax_enabled'];
            $taxRate = (float) $settings['tax_rate'];
            $taxInclusive = (bool) $settings['tax_inclusive'];

            // Validate each product, snapshot prices, and compute subtotal in paise
            $subtotalPaise = 0;
            $resolvedLines = [];

            foreach ($merged as $pid => $meta) {
                $product = Database::fetchOne(
                    'SELECT p.id, p.sku, p.name, p.unit, p.selling_price, p.purchase_cost, p.status, p.is_available,
                            COALESCE(inv.available_quantity, 0) AS available_quantity
                     FROM products p
                     LEFT JOIN inventory inv ON inv.product_id = p.id
                     WHERE p.id = ? AND p.deleted_at IS NULL',
                    [$pid]
                );

                if ($product === null || $product['status'] !== 'active') {
                    throw new RuntimeException("Product #{$pid} is unavailable or inactive.");
                }
                if ((int) $product['is_available'] !== 1) {
                    throw new RuntimeException("{$product['name']} is currently marked unavailable.");
                }
                $available = round((float) $product['available_quantity'], 3);
                if ($available < $meta['qty']) {
                    throw new RuntimeException("Insufficient stock for {$product['name']}. Available: {$available} {$product['unit']}.");
                }

                $unitPrice = Money::round2((float) $product['selling_price']);
                $purchaseCost = Money::round2((float) $product['purchase_cost']);
                $linePaise = Money::lineTotalPaise($unitPrice, $meta['qty'], $meta['item_discount']);
                $subtotalPaise += $linePaise;

                $resolvedLines[] = [
                    'product_id' => (int) $product['id'],
                    'name' => (string) $product['name'],
                    'sku' => (string) $product['sku'],
                    'unit' => (string) $product['unit'],
                    'quantity' => $meta['qty'],
                    'unit_price' => $unitPrice,
                    'purchase_cost' => $purchaseCost,
                    'item_discount' => $meta['item_discount'],
                    'line_total' => Money::fromPaise($linePaise),
                ];
            }

            $totals = Money::computeInvoiceTotals(
                $subtotalPaise,
                $discountType,
                $discountValue,
                $taxEnabled,
                $taxRate,
                $taxInclusive,
                $paymentMethod === 'cash' ? $cashReceivedInput : 0.0
            );

            if ($paymentMethod === 'cash') {
                if ($cashReceivedInput < $totals['grand_total']) {
                    throw new RuntimeException(
                        sprintf('Cash received (%.2f) is less than grand total (%.2f).', $cashReceivedInput, $totals['grand_total'])
                    );
                }
                $cashReceived = Money::round2($cashReceivedInput);
                $changeDue = Money::round2($cashReceived - $totals['grand_total']);
            } else {
                $cashReceived = $totals['grand_total'];
                $changeDue = 0.0;
            }

            // Generate unique sequential invoice number atomically
            $prefix = trim((string) ($settings['invoice_prefix'] ?? 'HCB')) ?: 'HCB';
            $includeYear = (int) ($settings['invoice_include_year'] ?? 1) === 1;
            $nextNum = (int) ($settings['invoice_next_number'] ?? 1);
            $padding = max(3, min(8, (int) ($settings['invoice_padding'] ?? 4)));

            $invoiceNumber = $includeYear
                ? sprintf('%s-%s-%s', $prefix, date('Y'), str_pad((string) $nextNum, $padding, '0', STR_PAD_LEFT))
                : sprintf('%s-%s', $prefix, str_pad((string) $nextNum, $padding, '0', STR_PAD_LEFT));

            while (Database::fetchOne('SELECT id FROM invoices WHERE invoice_number = ?', [$invoiceNumber]) !== null) {
                $nextNum++;
                $invoiceNumber = $includeYear
                    ? sprintf('%s-%s-%s', $prefix, date('Y'), str_pad((string) $nextNum, $padding, '0', STR_PAD_LEFT))
                    : sprintf('%s-%s', $prefix, str_pad((string) $nextNum, $padding, '0', STR_PAD_LEFT));
            }

            Database::execute(
                'UPDATE business_settings SET invoice_next_number = ?, updated_at = ? WHERE id = 1',
                [$nextNum + 1, Database::nowExpr()]
            );

            $now = Database::nowExpr();
            Database::execute(
                'INSERT INTO invoices (
                    invoice_number, cashier_id, customer_name, customer_phone,
                    subtotal, discount_type, discount_value, discount_amount,
                    tax_rate, tax_inclusive, tax_amount, grand_total,
                    payment_method, cash_received, change_due, status, notes, created_at
                ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
                [
                    $invoiceNumber,
                    $cashierId,
                    $customerName !== '' ? $customerName : 'Walk-in Customer',
                    $customerPhone !== '' ? $customerPhone : null,
                    $totals['subtotal'],
                    $discountType,
                    $discountValue,
                    $totals['discount_amount'],
                    $taxEnabled ? $taxRate : 0.0,
                    $taxInclusive ? 1 : 0,
                    $totals['tax_amount'],
                    $totals['grand_total'],
                    $paymentMethod,
                    $cashReceived,
                    $changeDue,
                    'completed',
                    $notes !== '' ? $notes : null,
                    $now,
                ]
            );
            $invoiceId = Database::lastInsertId();

            foreach ($resolvedLines as $line) {
                Database::execute(
                    'INSERT INTO invoice_items (
                        invoice_id, product_id, product_name_snapshot, sku_snapshot, unit_snapshot,
                        quantity, unit_price, purchase_cost, item_discount, line_total, created_at
                    ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
                    [
                        $invoiceId,
                        $line['product_id'],
                        $line['name'],
                        $line['sku'],
                        $line['unit'],
                        $line['quantity'],
                        $line['unit_price'],
                        $line['purchase_cost'],
                        $line['item_discount'],
                        $line['line_total'],
                        $now,
                    ]
                );

                // Deduct inventory inside the same transaction
                InventoryService::applyMovement(
                    $line['product_id'],
                    'sale',
                    -$line['quantity'],
                    $line['purchase_cost'],
                    'invoice',
                    $invoiceId,
                    "Sold via invoice {$invoiceNumber}",
                    $cashierId
                );
            }

            Database::execute(
                'INSERT INTO payments (invoice_id, method, amount, reference_number, status, received_at, created_by)
                 VALUES (?, ?, ?, ?, ?, ?, ?)',
                [
                    $invoiceId,
                    $paymentMethod,
                    $totals['grand_total'],
                    $paymentRef !== '' ? $paymentRef : null,
                    'paid',
                    $now,
                    $cashierId,
                ]
            );

            AuditService::log(
                $cashierId,
                'invoice.created',
                'invoice',
                $invoiceId,
                "Generated bill {$invoiceNumber} for {$totals['grand_total']} ({$paymentMethod})",
                null,
                ['invoice_number' => $invoiceNumber, 'grand_total' => $totals['grand_total'], 'items' => count($resolvedLines)],
                $request
            );

            return self::getInvoiceDetail($invoiceId);
        });
    }

    /**
     * Cancel or refund an invoice without deleting it, restoring inventory atomically.
     * @return array<string, mixed>
     */
    public static function cancelOrRefund(int $invoiceId, string $newStatus, string $reason, int $adminId, ?Request $request = null): array
    {
        if (!in_array($newStatus, ['cancelled', 'refunded'], true)) {
            throw new RuntimeException('Status must be cancelled or refunded.');
        }
        $reason = trim($reason);
        if ($reason === '') {
            throw new RuntimeException('Please provide a reason for cancelling or refunding this bill.');
        }

        return Database::transaction(function () use ($invoiceId, $newStatus, $reason, $adminId, $request): array {
            $invoice = Database::fetchOne('SELECT * FROM invoices WHERE id = ?', [$invoiceId]);
            if ($invoice === null) {
                throw new RuntimeException('Invoice not found.');
            }
            if ($invoice['status'] !== 'completed') {
                throw new RuntimeException("Invoice {$invoice['invoice_number']} is already {$invoice['status']}.");
            }

            $now = Database::nowExpr();
            Database::execute(
                'UPDATE invoices SET status = ?, cancel_reason = ?, cancelled_by = ?, cancelled_at = ? WHERE id = ?',
                [$newStatus, mb_substr($reason, 0, 250), $adminId, $now, $invoiceId]
            );
            Database::execute(
                'UPDATE payments SET status = ? WHERE invoice_id = ?',
                ['refunded', $invoiceId]
            );

            $items = Database::fetchAll('SELECT * FROM invoice_items WHERE invoice_id = ?', [$invoiceId]);
            foreach ($items as $item) {
                InventoryService::applyMovement(
                    (int) $item['product_id'],
                    'sale_return',
                    (float) $item['quantity'],
                    (float) $item['purchase_cost'],
                    'invoice_' . $newStatus,
                    $invoiceId,
                    ucfirst($newStatus) . " bill {$invoice['invoice_number']}: {$reason}",
                    $adminId
                );
            }

            AuditService::log(
                $adminId,
                'invoice.' . $newStatus,
                'invoice',
                $invoiceId,
                ucfirst($newStatus) . " invoice {$invoice['invoice_number']} and restored stock",
                ['status' => 'completed'],
                ['status' => $newStatus, 'reason' => $reason],
                $request
            );

            return self::getInvoiceDetail($invoiceId);
        });
    }

    /** @return array<string, mixed> */
    public static function getInvoiceDetail(int $invoiceId): array
    {
        $invoice = Database::fetchOne(
            'SELECT i.*, u.full_name AS cashier_name, cb.full_name AS cancelled_by_name
             FROM invoices i
             INNER JOIN users u ON u.id = i.cashier_id
             LEFT JOIN users cb ON cb.id = i.cancelled_by
             WHERE i.id = ?',
            [$invoiceId]
        );
        if ($invoice === null) {
            throw new RuntimeException('Invoice not found.');
        }

        $items = Database::fetchAll(
            'SELECT * FROM invoice_items WHERE invoice_id = ? ORDER BY id ASC',
            [$invoiceId]
        );
        $payments = Database::fetchAll(
            'SELECT * FROM payments WHERE invoice_id = ? ORDER BY id ASC',
            [$invoiceId]
        );

        $invoice['id'] = (int) $invoice['id'];
        $invoice['cashier_id'] = (int) $invoice['cashier_id'];
        $invoice['subtotal'] = Money::round2((float) $invoice['subtotal']);
        $invoice['discount_value'] = Money::round2((float) $invoice['discount_value']);
        $invoice['discount_amount'] = Money::round2((float) $invoice['discount_amount']);
        $invoice['tax_rate'] = (float) $invoice['tax_rate'];
        $invoice['tax_inclusive'] = (bool) $invoice['tax_inclusive'];
        $invoice['tax_amount'] = Money::round2((float) $invoice['tax_amount']);
        $invoice['grand_total'] = Money::round2((float) $invoice['grand_total']);
        $invoice['cash_received'] = Money::round2((float) $invoice['cash_received']);
        $invoice['change_due'] = Money::round2((float) $invoice['change_due']);
        $invoice['items'] = $items;
        $invoice['payments'] = $payments;

        return $invoice;
    }
}
