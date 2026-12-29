<?php
declare(strict_types=1);

namespace App\Core;

final class Response
{
    public static function sendSecurityHeaders(): void
    {
        if (headers_sent()) {
            return;
        }
        header('X-Content-Type-Options: nosniff');
        header('X-Frame-Options: DENY');
        header('Referrer-Policy: strict-origin-when-cross-origin');
        header('Permissions-Policy: camera=(), microphone=(), geolocation=()');
    }

    /** @param mixed $data
     *  @param array<string, mixed> $meta
     */
    public static function ok(mixed $data = null, string $message = 'OK', array $meta = [], int $status = 200): never
    {
        self::json([
            'success' => true,
            'message' => $message,
            'data' => $data,
            'meta' => empty($meta) ? null : $meta,
        ], $status);
    }

    public static function created(mixed $data = null, string $message = 'Created successfully'): never
    {
        self::ok($data, $message, [], 201);
    }

    /** @param array<string, string>|null $errors */
    public static function error(string $message, int $status = 400, ?array $errors = null, array $extraHeaders = []): never
    {
        foreach ($extraHeaders as $name => $val) {
            header("{$name}: {$val}");
        }
        $payload = [
            'success' => false,
            'message' => $message,
        ];
        if ($errors !== null) {
            $payload['errors'] = $errors;
        }
        self::json($payload, $status);
    }

    /** @param array<string, string> $errors */
    public static function validationError(array $errors, string $message = 'Please fix the highlighted fields.'): never
    {
        self::error($message, 422, $errors);
    }

    /** @param array<string, mixed> $payload */
    public static function json(array $payload, int $status = 200): never
    {
        if (!headers_sent()) {
            self::sendSecurityHeaders();
            http_response_code($status);
            header('Content-Type: application/json; charset=utf-8');
        }
        echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        exit;
    }

    public static function csv(string $filename, string $content): never
    {
        $safe = preg_replace('/[^a-zA-Z0-9._-]/', '_', $filename) ?: 'report.csv';
        self::sendSecurityHeaders();
        http_response_code(200);
        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename="' . $safe . '"');
        header('Content-Length: ' . strlen($content));
        echo $content;
        exit;
    }

    public static function pdf(string $filename, string $binary, bool $inline = false): never
    {
        $safe = preg_replace('/[^a-zA-Z0-9._-]/', '_', $filename) ?: 'document.pdf';
        $disposition = $inline ? 'inline' : 'attachment';
        self::sendSecurityHeaders();
        http_response_code(200);
        header('Content-Type: application/pdf');
        header('Content-Disposition: ' . $disposition . '; filename="' . $safe . '"');
        header('Content-Length: ' . strlen($binary));
        echo $binary;
        exit;
    }

    public static function fileDownload(string $filePath, string $downloadName, string $mime = 'application/octet-stream'): never
    {
        if (!is_file($filePath)) {
            self::error('File not found.', 404);
        }
        $safe = preg_replace('/[^a-zA-Z0-9._-]/', '_', $downloadName) ?: 'download.bin';
        self::sendSecurityHeaders();
        http_response_code(200);
        header('Content-Type: ' . $mime);
        header('Content-Disposition: attachment; filename="' . $safe . '"');
        header('Content-Length: ' . (string) filesize($filePath));
        readfile($filePath);
        exit;
    }
}
