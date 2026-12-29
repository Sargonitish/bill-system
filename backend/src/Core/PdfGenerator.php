<?php
declare(strict_types=1);

namespace App\Core;

/**
 * Pure PHP PDF 1.4 generator with Helvetica / Helvetica-Bold fonts.
 * Produces valid A4 invoices and tabular reports with zero external dependencies.
 */
final class PdfGenerator
{
    private const PAGE_WIDTH = 595.28;  // A4 pt
    private const PAGE_HEIGHT = 841.89; // A4 pt
    private const MARGIN_X = 36.0;
    private const MARGIN_TOP = 42.0;
    private const MARGIN_BOTTOM = 42.0;

    /**
     * @param array<string, mixed> $invoice
     * @param array<int, array<string, mixed>> $items
     * @param array<string, mixed> $business
     */
    public static function invoicePdf(array $invoice, array $items, array $business): string
    {
        $lines = [];
        $bakeryName = self::cleanText((string) ($business['bakery_name'] ?? 'Hearth & Crumb Bakery'));
        $address = self::cleanText((string) ($business['address'] ?? ''));
        $phone = self::cleanText((string) ($business['phone'] ?? ''));
        $email = self::cleanText((string) ($business['email'] ?? ''));
        $gstin = self::cleanText((string) ($business['gstin'] ?? ''));
        $invNo = self::cleanText((string) ($invoice['invoice_number'] ?? ''));
        $status = strtoupper((string) ($invoice['status'] ?? 'completed'));

        $ops = [];
        $y = self::PAGE_HEIGHT - self::MARGIN_TOP;

        // Top accent bar
        $ops[] = '0.651 0.239 0.059 rg';
        $ops[] = sprintf('%.2f %.2f %.2f %.2f re f', self::MARGIN_X, $y - 4, self::PAGE_WIDTH - 2 * self::MARGIN_X, 4);
        $y -= 24;

        // Header left: bakery identity
        $ops[] = '0.122 0.090 0.071 rg';
        $ops[] = self::textOp('F2', 18, self::MARGIN_X, $y, $bakeryName);
        $ops[] = self::textOp('F2', 15, self::PAGE_WIDTH - self::MARGIN_X - 140, $y, 'TAX INVOICE');
        $y -= 15;

        $ops[] = '0.353 0.275 0.220 rg';
        if ($address !== '') {
            foreach (self::wrapText($address, 54) as $addrLine) {
                $ops[] = self::textOp('F1', 9, self::MARGIN_X, $y, $addrLine);
                $y -= 12;
            }
        }
        $contact = trim(implode(' | ', array_filter([$phone !== '' ? 'Ph: ' . $phone : '', $email])));
        if ($contact !== '') {
            $ops[] = self::textOp('F1', 9, self::MARGIN_X, $y, $contact);
            $y -= 12;
        }
        if ($gstin !== '' && (int) ($business['show_gstin_on_receipt'] ?? 1) === 1) {
            $ops[] = self::textOp('F1', 9, self::MARGIN_X, $y, 'GSTIN: ' . $gstin);
            $y -= 12;
        }

        // Meta box on right
        $metaY = self::PAGE_HEIGHT - self::MARGIN_TOP - 40;
        $metaX = self::PAGE_WIDTH - self::MARGIN_X - 175;
        $ops[] = '0.122 0.090 0.071 rg';
        $ops[] = self::textOp('F2', 9, $metaX, $metaY, 'Invoice No: ' . $invNo);
        $ops[] = self::textOp('F1', 9, $metaX, $metaY - 12, 'Date: ' . self::cleanText((string) ($invoice['created_at'] ?? '')));
        $ops[] = self::textOp('F1', 9, $metaX, $metaY - 24, 'Payment: ' . strtoupper((string) ($invoice['payment_method'] ?? '')));
        $ops[] = self::textOp('F1', 9, $metaX, $metaY - 36, 'Status: ' . $status);
        if ((int) ($business['show_cashier_on_receipt'] ?? 1) === 1 && !empty($invoice['cashier_name'])) {
            $ops[] = self::textOp('F1', 9, $metaX, $metaY - 48, 'Cashier: ' . self::cleanText((string) $invoice['cashier_name']));
        }

        $y = min($y, $metaY - 62) - 8;

        // Customer strip
        $customer = self::cleanText((string) ($invoice['customer_name'] ?? 'Walk-in Customer'));
        $custPhone = self::cleanText((string) ($invoice['customer_phone'] ?? ''));
        $ops[] = '0.961 0.937 0.898 rg';
        $ops[] = sprintf('%.2f %.2f %.2f %.2f re f', self::MARGIN_X, $y - 22, self::PAGE_WIDTH - 2 * self::MARGIN_X, 24);
        $ops[] = '0.122 0.090 0.071 rg';
        $custLabel = 'Billed To: ' . ($customer !== '' ? $customer : 'Walk-in Customer') . ($custPhone !== '' ? ' | Phone: ' . $custPhone : '');
        $ops[] = self::textOp('F1', 9, self::MARGIN_X + 10, $y - 13, $custLabel);
        $y -= 38;

        // Table header
        $cols = [
            ['label' => '#', 'x' => self::MARGIN_X + 6, 'w' => 24, 'align' => 'left'],
            ['label' => 'Item Description', 'x' => self::MARGIN_X + 30, 'w' => 225, 'align' => 'left'],
            ['label' => 'Qty', 'x' => self::MARGIN_X + 260, 'w' => 58, 'align' => 'right'],
            ['label' => 'Unit', 'x' => self::MARGIN_X + 324, 'w' => 45, 'align' => 'left'],
            ['label' => 'Rate', 'x' => self::MARGIN_X + 372, 'w' => 70, 'align' => 'right'],
            ['label' => 'Amount', 'x' => self::MARGIN_X + 448, 'w' => 70, 'align' => 'right'],
        ];

        $ops[] = '0.176 0.118 0.086 rg';
        $ops[] = sprintf('%.2f %.2f %.2f %.2f re f', self::MARGIN_X, $y - 18, self::PAGE_WIDTH - 2 * self::MARGIN_X, 22);
        $ops[] = '1 1 1 rg';
        foreach ($cols as $c) {
            $ops[] = self::textOp('F2', 8.5, $c['x'], $y - 10, $c['label']);
        }
        $y -= 30;

        $ops[] = '0.122 0.090 0.071 rg';
        $idx = 1;
        foreach ($items as $item) {
            if ($y < self::MARGIN_BOTTOM + 120) {
                break;
            }
            $name = self::cleanText((string) ($item['product_name_snapshot'] ?? $item['name'] ?? 'Item'));
            $qty = rtrim(rtrim(number_format((float) ($item['quantity'] ?? 0), 3, '.', ''), '0'), '.');
            $unit = self::cleanText((string) ($item['unit_snapshot'] ?? $item['unit'] ?? 'pc'));
            $rate = Money::formatAsciiInr((float) ($item['unit_price'] ?? 0));
            $total = Money::formatAsciiInr((float) ($item['line_total'] ?? 0));

            $ops[] = self::textOp('F1', 8.5, $cols[0]['x'], $y, (string) $idx);
            $ops[] = self::textOp('F1', 8.5, $cols[1]['x'], $y, self::truncate($name, 42));
            $ops[] = self::textOp('F1', 8.5, $cols[2]['x'], $y, $qty);
            $ops[] = self::textOp('F1', 8.5, $cols[3]['x'], $y, $unit);
            $ops[] = self::textOp('F1', 8.5, $cols[4]['x'], $y, $rate);
            $ops[] = self::textOp('F1', 8.5, $cols[5]['x'], $y, $total);

            $ops[] = '0.886 0.847 0.796 RG 0.5 w';
            $ops[] = sprintf('%.2f %.2f m %.2f %.2f l S', self::MARGIN_X, $y - 6, self::PAGE_WIDTH - self::MARGIN_X, $y - 6);
            $y -= 18;
            $idx++;
        }

        // Totals box
        $y -= 10;
        $totXLabel = self::PAGE_WIDTH - self::MARGIN_X - 190;
        $totXVal = self::PAGE_WIDTH - self::MARGIN_X - 82;

        $summaryRows = [
            ['Subtotal', Money::formatAsciiInr((float) ($invoice['subtotal'] ?? 0)), false],
        ];
        if ((float) ($invoice['discount_amount'] ?? 0) > 0) {
            $summaryRows[] = ['Discount', '- ' . Money::formatAsciiInr((float) $invoice['discount_amount']), false];
        }
        $taxLabel = self::cleanText((string) ($business['tax_label'] ?? 'GST'));
        $taxRate = (float) ($invoice['tax_rate'] ?? 0);
        if ((float) ($invoice['tax_amount'] ?? 0) > 0 || $taxRate > 0) {
            $suffix = ((int) ($invoice['tax_inclusive'] ?? 0) === 1) ? ' (incl.)' : '';
            $summaryRows[] = ["{$taxLabel} ({$taxRate}%){$suffix}", Money::formatAsciiInr((float) ($invoice['tax_amount'] ?? 0)), false];
        }
        $summaryRows[] = ['Grand Total', Money::formatAsciiInr((float) ($invoice['grand_total'] ?? 0)), true];
        if ((string) ($invoice['payment_method'] ?? '') === 'cash' && (float) ($invoice['cash_received'] ?? 0) > 0) {
            $summaryRows[] = ['Cash Received', Money::formatAsciiInr((float) $invoice['cash_received']), false];
            $summaryRows[] = ['Change Returned', Money::formatAsciiInr((float) ($invoice['change_due'] ?? 0)), false];
        }

        foreach ($summaryRows as [$label, $val, $isBold]) {
            if ($isBold) {
                $ops[] = '0.961 0.937 0.898 rg';
                $ops[] = sprintf('%.2f %.2f %.2f %.2f re f', $totXLabel - 8, $y - 6, 198, 20);
                $ops[] = '0.122 0.090 0.071 rg';
                $ops[] = self::textOp('F2', 10, $totXLabel, $y, $label);
                $ops[] = self::textOp('F2', 10, $totXVal, $y, $val);
                $y -= 22;
            } else {
                $ops[] = '0.353 0.275 0.220 rg';
                $ops[] = self::textOp('F1', 9, $totXLabel, $y, $label);
                $ops[] = '0.122 0.090 0.071 rg';
                $ops[] = self::textOp('F1', 9, $totXVal, $y, $val);
                $y -= 16;
            }
        }

        if (!empty($invoice['cancel_reason'])) {
            $y -= 8;
            $ops[] = '0.706 0.137 0.094 rg';
            $ops[] = self::textOp('F2', 9, self::MARGIN_X, $y, 'Status Note: ' . $status . ' | Reason: ' . self::cleanText((string) $invoice['cancel_reason']));
        }

        // Footer message
        $footer = self::cleanText((string) ($business['receipt_footer_text'] ?? 'Thank you for visiting Hearth & Crumb Bakery.'));
        $ops[] = '0.353 0.275 0.220 rg';
        $ops[] = self::textOp('F1', 8.5, self::MARGIN_X, self::MARGIN_BOTTOM + 12, $footer);
        $ops[] = self::textOp('F1', 7.5, self::MARGIN_X, self::MARGIN_BOTTOM, 'This is a computer-generated invoice.');

        return self::buildPdf([implode("\n", $ops)]);
    }

    /**
     * @param array<int, string> $headers
     * @param array<int, array<int, scalar|null>> $rows
     * @param array<int, string> $metaLines
     */
    public static function reportPdf(string $title, array $metaLines, array $headers, array $rows, string $bakeryName = 'Hearth & Crumb Bakery'): string
    {
        $pages = [];
        $usableWidth = self::PAGE_WIDTH - 2 * self::MARGIN_X;
        $colCount = max(1, count($headers));
        $colW = $usableWidth / $colCount;
        $charLimit = max(8, (int) floor(($colW - 6) / 4.4));

        $rowIndex = 0;
        $totalRows = count($rows);
        $pageNum = 1;

        do {
            $ops = [];
            $y = self::PAGE_HEIGHT - self::MARGIN_TOP;

            $ops[] = '0.651 0.239 0.059 rg';
            $ops[] = sprintf('%.2f %.2f %.2f %.2f re f', self::MARGIN_X, $y - 3, $usableWidth, 3);
            $y -= 20;

            $ops[] = '0.122 0.090 0.071 rg';
            $ops[] = self::textOp('F2', 14, self::MARGIN_X, $y, self::cleanText($bakeryName));
            $y -= 16;
            $ops[] = self::textOp('F2', 11, self::MARGIN_X, $y, self::cleanText($title));
            $y -= 14;

            $ops[] = '0.353 0.275 0.220 rg';
            foreach ($metaLines as $m) {
                $ops[] = self::textOp('F1', 8.5, self::MARGIN_X, $y, self::cleanText($m));
                $y -= 11;
            }
            $y -= 8;

            // Table header
            $ops[] = '0.176 0.118 0.086 rg';
            $ops[] = sprintf('%.2f %.2f %.2f %.2f re f', self::MARGIN_X, $y - 16, $usableWidth, 19);
            $ops[] = '1 1 1 rg';
            foreach ($headers as $ci => $h) {
                $ops[] = self::textOp('F2', 7.5, self::MARGIN_X + ($ci * $colW) + 4, $y - 9, self::truncate(self::cleanText($h), $charLimit));
            }
            $y -= 26;

            $ops[] = '0.122 0.090 0.071 rg';
            while ($rowIndex < $totalRows && $y > self::MARGIN_BOTTOM + 24) {
                $row = $rows[$rowIndex];
                if ($rowIndex % 2 === 1) {
                    $ops[] = '0.976 0.961 0.933 rg';
                    $ops[] = sprintf('%.2f %.2f %.2f %.2f re f', self::MARGIN_X, $y - 4, $usableWidth, 14);
                    $ops[] = '0.122 0.090 0.071 rg';
                }
                foreach ($headers as $ci => $_h) {
                    $val = self::cleanText((string) ($row[$ci] ?? ''));
                    $ops[] = self::textOp('F1', 7.5, self::MARGIN_X + ($ci * $colW) + 4, $y, self::truncate($val, $charLimit));
                }
                $y -= 14;
                $rowIndex++;
            }

            if ($totalRows === 0) {
                $ops[] = '0.353 0.275 0.220 rg';
                $ops[] = self::textOp('F1', 9, self::MARGIN_X + 6, $y, 'No records found for the selected period.');
            }

            $ops[] = '0.45 0.38 0.33 rg';
            $ops[] = self::textOp('F1', 7.5, self::MARGIN_X, self::MARGIN_BOTTOM, 'Generated on ' . date('Y-m-d H:i') . ' | Page ' . $pageNum);

            $pages[] = implode("\n", $ops);
            $pageNum++;
        } while ($rowIndex < $totalRows && $pageNum <= 25);

        return self::buildPdf($pages);
    }

    /** @param array<int, string> $pageStreams */
    private static function buildPdf(array $pageStreams): string
    {
        $objects = [];
        $objCount = 0;

        $addObj = function (string $body) use (&$objects, &$objCount): int {
            $objCount++;
            $objects[$objCount] = $body;
            return $objCount;
        };

        $catalogId = $addObj('');
        $pagesId = $addObj('');
        $font1Id = $addObj('<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica >>');
        $font2Id = $addObj('<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica-Bold >>');

        $pageIds = [];
        foreach ($pageStreams as $stream) {
            $contentId = $addObj("<< /Length " . strlen($stream) . " >>\nstream\n{$stream}\nendstream");
            $pageId = $addObj(sprintf(
                '<< /Type /Page /Parent %d 0 R /MediaBox [0 0 %.2f %.2f] /Resources << /Font << /F1 %d 0 R /F2 %d 0 R >> >> /Contents %d 0 R >>',
                $pagesId,
                self::PAGE_WIDTH,
                self::PAGE_HEIGHT,
                $font1Id,
                $font2Id,
                $contentId
            ));
            $pageIds[] = $pageId;
        }

        $kids = implode(' ', array_map(fn(int $id): string => "{$id} 0 R", $pageIds));
        $objects[$pagesId] = "<< /Type /Pages /Kids [ {$kids} ] /Count " . count($pageIds) . " >>";
        $objects[$catalogId] = "<< /Type /Catalog /Pages {$pagesId} 0 R >>";

        $pdf = "%PDF-1.4\n";
        $offsets = [];
        for ($i = 1; $i <= $objCount; $i++) {
            $offsets[$i] = strlen($pdf);
            $pdf .= "{$i} 0 obj\n{$objects[$i]}\nendobj\n";
        }

        $xrefOffset = strlen($pdf);
        $pdf .= "xref\n0 " . ($objCount + 1) . "\n";
        $pdf .= "0000000000 65535 f \n";
        for ($i = 1; $i <= $objCount; $i++) {
            $pdf .= sprintf("%010d 00000 n \n", $offsets[$i]);
        }

        $pdf .= "trailer\n<< /Size " . ($objCount + 1) . " /Root {$catalogId} 0 R >>\n";
        $pdf .= "startxref\n{$xrefOffset}\n%%EOF";

        return $pdf;
    }

    private static function textOp(string $font, float $size, float $x, float $y, string $text): string
    {
        $escaped = str_replace(['\\', '(', ')'], ['\\\\', '\\(', '\\)'], $text);
        return sprintf('BT /%s %.2f Tf %.2f %.2f Td (%s) Tj ET', $font, $size, $x, $y, $escaped);
    }

    private static function cleanText(string $text): string
    {
        $text = str_replace(['₹', '—', '–', '•', '’', '‘', '“', '”'], ['Rs. ', ': ', ': ', '-', "'", "'", '"', '"'], $text);
        $clean = @iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $text);
        $result = $clean === false ? $text : $clean;
        return (string) preg_replace('/[^\x20-\x7E]/', ' ', $result);
    }

    private static function truncate(string $text, int $max): string
    {
        if (strlen($text) <= $max) {
            return $text;
        }
        return substr($text, 0, max(0, $max - 3)) . '...';
    }

    /** @return array<int, string> */
    private static function wrapText(string $text, int $maxChars): array
    {
        $wrapped = wordwrap($text, $maxChars, "\n", true);
        return explode("\n", $wrapped);
    }
}
