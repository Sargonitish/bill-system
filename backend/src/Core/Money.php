<?php
declare(strict_types=1);

namespace App\Core;

/**
 * Exact integer-paise monetary arithmetic helper.
 * Prevents floating-point rounding drift in billing and tax calculation.
 */
final class Money
{
    public static function toPaise(float|int|string $amount): int
    {
        return (int) round(((float) $amount) * 100, 0, PHP_ROUND_HALF_UP);
    }

    public static function fromPaise(int $paise): float
    {
        return round($paise / 100, 2);
    }

    public static function round2(float|int|string $amount): float
    {
        return self::fromPaise(self::toPaise($amount));
    }

    public static function lineTotalPaise(float $unitPrice, float $quantity, float $itemDiscount = 0.0): int
    {
        $gross = (int) round(self::toPaise($unitPrice) * $quantity, 0, PHP_ROUND_HALF_UP);
        $disc = max(0, self::toPaise($itemDiscount));
        return max(0, $gross - $disc);
    }

    /**
     * @return array{
     *   subtotal: float,
     *   discount_amount: float,
     *   taxable_amount: float,
     *   tax_amount: float,
     *   grand_total: float,
     *   change_due: float
     * }
     */
    public static function computeInvoiceTotals(
        int $subtotalPaise,
        string $discountType,
        float $discountValue,
        bool $taxEnabled,
        float $taxRate,
        bool $taxInclusive,
        float $cashReceived
    ): array {
        $subtotalPaise = max(0, $subtotalPaise);
        $discountPaise = 0;

        if ($discountType === 'flat' && $discountValue > 0) {
            $discountPaise = min($subtotalPaise, self::toPaise($discountValue));
        } elseif ($discountType === 'percent' && $discountValue > 0) {
            $pct = min(100.0, max(0.0, $discountValue));
            $discountPaise = (int) round($subtotalPaise * ($pct / 100.0), 0, PHP_ROUND_HALF_UP);
            $discountPaise = min($subtotalPaise, $discountPaise);
        }

        $afterDiscountPaise = max(0, $subtotalPaise - $discountPaise);
        $effectiveRate = $taxEnabled ? max(0.0, $taxRate) : 0.0;

        if ($effectiveRate <= 0.0) {
            $taxPaise = 0;
            $taxablePaise = $afterDiscountPaise;
            $grandTotalPaise = $afterDiscountPaise;
        } elseif ($taxInclusive) {
            $taxablePaise = (int) round($afterDiscountPaise / (1.0 + ($effectiveRate / 100.0)), 0, PHP_ROUND_HALF_UP);
            $taxPaise = $afterDiscountPaise - $taxablePaise;
            $grandTotalPaise = $afterDiscountPaise;
        } else {
            $taxablePaise = $afterDiscountPaise;
            $taxPaise = (int) round($afterDiscountPaise * ($effectiveRate / 100.0), 0, PHP_ROUND_HALF_UP);
            $grandTotalPaise = $afterDiscountPaise + $taxPaise;
        }

        $receivedPaise = max(0, self::toPaise($cashReceived));
        $changePaise = max(0, $receivedPaise - $grandTotalPaise);

        return [
            'subtotal' => self::fromPaise($subtotalPaise),
            'discount_amount' => self::fromPaise($discountPaise),
            'taxable_amount' => self::fromPaise($taxablePaise),
            'tax_amount' => self::fromPaise($taxPaise),
            'grand_total' => self::fromPaise($grandTotalPaise),
            'change_due' => self::fromPaise($changePaise),
        ];
    }

    public static function formatAsciiInr(float $amount): string
    {
        return 'Rs. ' . number_format($amount, 2, '.', ',');
    }
}
