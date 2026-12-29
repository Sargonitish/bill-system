<?php
declare(strict_types=1);

namespace App\Core;

use RuntimeException;

final class FileUploader
{
    private const ALLOWED_EXTENSIONS = ['jpg', 'jpeg', 'png', 'webp'];
    private const ALLOWED_MIMES = [
        'image/jpeg' => 'jpg',
        'image/png' => 'png',
        'image/webp' => 'webp',
    ];

    /**
     * @param array<string, mixed> $file
     */
    public static function uploadImage(array $file, string $subdir, string $baseUploadDir, int $maxBytes = 5242880): string
    {
        if (!isset($file['error']) || is_array($file['error'])) {
            throw new RuntimeException('Invalid upload payload.');
        }

        $error = (int) $file['error'];
        if ($error !== UPLOAD_ERR_OK) {
            throw new RuntimeException('File upload failed with error code ' . $error . '.');
        }

        $size = (int) ($file['size'] ?? 0);
        if ($size <= 0 || $size > $maxBytes) {
            $mb = round($maxBytes / 1048576, 1);
            throw new RuntimeException("Image must be between 1 byte and {$mb} MB.");
        }

        $tmpPath = (string) ($file['tmp_name'] ?? '');
        if ($tmpPath === '' || (!is_uploaded_file($tmpPath) && !is_file($tmpPath))) {
            throw new RuntimeException('Uploaded temporary file could not be verified.');
        }

        $origName = (string) ($file['name'] ?? '');
        $ext = strtolower(pathinfo($origName, PATHINFO_EXTENSION));
        if (!in_array($ext, self::ALLOWED_EXTENSIONS, true)) {
            throw new RuntimeException('Only JPG, JPEG, PNG, and WebP images are allowed.');
        }

        $finfo = new \finfo(FILEINFO_MIME_TYPE);
        $mime = (string) $finfo->file($tmpPath);
        if (!array_key_exists($mime, self::ALLOWED_MIMES)) {
            throw new RuntimeException('Uploaded file MIME type is not a permitted image format.');
        }

        $imgInfo = @getimagesize($tmpPath);
        if ($imgInfo === false) {
            throw new RuntimeException('Uploaded file is not a valid image.');
        }

        $safeSubdir = preg_replace('/[^a-z0-9_-]/i', '', $subdir) ?: 'general';
        $targetDir = rtrim($baseUploadDir, '/\\') . '/' . $safeSubdir;
        if (!is_dir($targetDir)) {
            mkdir($targetDir, 0775, true);
        }

        $canonicalExt = self::ALLOWED_MIMES[$mime];
        $filename = date('Ymd_His') . '_' . bin2hex(random_bytes(8)) . '.' . $canonicalExt;
        $targetPath = $targetDir . '/' . $filename;

        $moved = is_uploaded_file($tmpPath)
            ? move_uploaded_file($tmpPath, $targetPath)
            : copy($tmpPath, $targetPath);

        if (!$moved) {
            throw new RuntimeException('Failed to store uploaded image on disk.');
        }

        return '/uploads/' . $safeSubdir . '/' . $filename;
    }

    public static function ensureUploadProtection(string $baseUploadDir): void
    {
        if (!is_dir($baseUploadDir)) {
            mkdir($baseUploadDir, 0775, true);
        }
        $htaccess = rtrim($baseUploadDir, '/\\') . '/.htaccess';
        if (!is_file($htaccess)) {
            $rules = "Options -Indexes\n<FilesMatch \"\\.(php|phtml|php5|php7|php8|phar|pl|py|cgi|sh)$\">\n    Require all denied\n</FilesMatch>\n";
            file_put_contents($htaccess, $rules);
        }
    }
}
