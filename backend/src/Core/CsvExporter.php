<?php
declare(strict_types=1);

namespace App\Core;

final class CsvExporter
{
    /**
     * @param array<int, string> $headers
     * @param array<int, array<int, scalar|null>> $rows
     */
    public static function generate(array $headers, array $rows): string
    {
        $handle = fopen('php://temp', 'r+');
        if ($handle === false) {
            return '';
        }

        // UTF-8 BOM for Microsoft Excel compatibility
        fwrite($handle, "\xEF\xBB\xBF");
        fputcsv($handle, $headers, ',', '"', '');

        foreach ($rows as $row) {
            $sanitized = [];
            foreach ($row as $cell) {
                $str = $cell === null ? '' : (string) $cell;
                // Mitigate CSV formula injection
                if ($str !== '' && in_array($str[0], ['=', '+', '-', '@', "\t", "\r"], true)) {
                    if (!is_numeric($str)) {
                        $str = "'" . $str;
                    }
                }
                $sanitized[] = $str;
            }
            fputcsv($handle, $sanitized, ',', '"', '');
        }

        rewind($handle);
        $content = stream_get_contents($handle);
        fclose($handle);
        return $content === false ? '' : $content;
    }
}
