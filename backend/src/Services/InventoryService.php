<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use RuntimeException;

final class InventoryService
{
    /**
     * Adjust stock atomically (must be called inside or wraps a transaction).
     * @return array{before: float, after: float, change: float}
     */
    public static function applyMovement(
        int $productId,
        string $type,
        float $quantityDelta,
        ?float $unitCost,
        ?string $referenceType,
        ?int $referenceId,
        string $notes,
        ?int $userId,
        bool $allowNegative = false
    ): array {
        return Database::transaction(function () use (
            $productId, $type, $quantityDelta, $unitCost, $referenceType, $referenceId, $notes, $userId, $allowNegative
        ): array {
            $row = Database::fetchOne('SELECT id, available_quantity FROM inventory WHERE product_id = ?', [$productId]);
            if ($row === null) {
                Database::execute(
                    'INSERT INTO inventory (product_id, available_quantity, updated_at) VALUES (?, 0, ?)',
                    [$productId, Database::nowExpr()]
                );
                $before = 0.0;
            } else {
                $before = round((float) $row['available_quantity'], 3);
            }

            $after = round($before + $quantityDelta, 3);
            if (!$allowNegative && $after < 0) {
                $prod = Database::fetchOne('SELECT name, unit FROM products WHERE id = ?', [$productId]);
                $pname = (string) ($prod['name'] ?? "Product #{$productId}");
                $unit = (string) ($prod['unit'] ?? '');
                throw new RuntimeException("Insufficient stock for {$pname}. Available: {$before} {$unit}.");
            }

            $now = Database::nowExpr();
            Database::execute(
                'UPDATE inventory SET available_quantity = ?, updated_at = ? WHERE product_id = ?',
                [$after, $now, $productId]
            );

            Database::execute(
                'INSERT INTO inventory_transactions (
                    product_id, type, quantity_change, quantity_before, quantity_after,
                    unit_cost, reference_type, reference_id, notes, created_by, created_at
                ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
                [
                    $productId,
                    $type,
                    round($quantityDelta, 3),
                    $before,
                    $after,
                    $unitCost,
                    $referenceType,
                    $referenceId,
                    mb_substr($notes, 0, 250),
                    $userId,
                    $now,
                ]
            );

            return ['before' => $before, 'after' => $after, 'change' => round($quantityDelta, 3)];
        });
    }
}
