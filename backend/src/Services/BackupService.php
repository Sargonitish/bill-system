<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use RuntimeException;

final class BackupService
{
    /** @return array{filename: string, size: int, created_at: string, driver: string} */
    public static function createBackup(string $backupDir, array $dbConfig): array
    {
        if (!is_dir($backupDir)) {
            mkdir($backupDir, 0775, true);
        }

        $driver = Database::driver();
        $stamp = date('Ymd_His');

        if ($driver === 'sqlite') {
            $source = (string) $dbConfig['sqlite']['path'];
            if (!is_file($source)) {
                throw new RuntimeException('SQLite database file not found.');
            }
            $filename = "bakery_backup_{$stamp}.sqlite";
            $target = rtrim($backupDir, '/\\') . '/' . $filename;
            // Non-blocking passive checkpoint so snapshot succeeds even while another process reads
            Database::pdo()->exec('PRAGMA wal_checkpoint(PASSIVE);');
            if (!@copy($source, $target)) {
                throw new RuntimeException('Failed to create SQLite backup snapshot.');
            }
            return [
                'filename' => $filename,
                'size' => (int) filesize($target),
                'created_at' => date('Y-m-d H:i:s'),
                'driver' => 'sqlite',
            ];
        }

        // Pure PHP SQL dump for MySQL (zero external mysqldump requirement)
        $filename = "bakery_backup_{$stamp}.sql";
        $target = rtrim($backupDir, '/\\') . '/' . $filename;
        $sqlOut = "-- Hearth & Crumb Bakery MySQL Backup ({$stamp})\nSET FOREIGN_KEY_CHECKS = 0;\n\n";
        $tables = Database::fetchAll('SHOW TABLES');
        foreach ($tables as $tRow) {
            $table = (string) array_values($tRow)[0];
            $rows = Database::fetchAll("SELECT * FROM `{$table}`");
            $sqlOut .= "TRUNCATE TABLE `{$table}`;\n";
            foreach ($rows as $row) {
                $cols = implode('`, `', array_keys($row));
                $vals = array_map(fn($v): string => $v === null ? 'NULL' : Database::pdo()->quote((string) $v), array_values($row));
                $sqlOut .= "INSERT INTO `{$table}` (`{$cols}`) VALUES (" . implode(', ', $vals) . ");\n";
            }
            $sqlOut .= "\n";
        }
        $sqlOut .= "SET FOREIGN_KEY_CHECKS = 1;\n";
        file_put_contents($target, $sqlOut);

        return [
            'filename' => $filename,
            'size' => (int) filesize($target),
            'created_at' => date('Y-m-d H:i:s'),
            'driver' => 'mysql',
        ];
    }

    /** @return array<int, array{filename: string, size: int, created_at: string}> */
    public static function listBackups(string $backupDir): array
    {
        if (!is_dir($backupDir)) {
            return [];
        }
        $files = scandir($backupDir) ?: [];
        $list = [];
        foreach ($files as $f) {
            if ($f === '.' || $f === '..' || $f === '.gitkeep') {
                continue;
            }
            if (!preg_match('/\.(sqlite|sql)$/i', $f)) {
                continue;
            }
            $full = rtrim($backupDir, '/\\') . '/' . $f;
            if (is_file($full)) {
                $list[] = [
                    'filename' => $f,
                    'size' => (int) filesize($full),
                    'created_at' => date('Y-m-d H:i:s', (int) filemtime($full)),
                ];
            }
        }
        usort($list, fn(array $a, array $b): int => strcmp($b['created_at'], $a['created_at']));
        return $list;
    }

    public static function restoreBackup(string $filename, string $backupDir, array $dbConfig): void
    {
        $safe = basename($filename);
        if ($safe !== $filename || !preg_match('/^[a-zA-Z0-9._-]+\.(sqlite|sql)$/', $safe)) {
            throw new RuntimeException('Invalid backup filename.');
        }

        $source = rtrim($backupDir, '/\\') . '/' . $safe;
        if (!is_file($source)) {
            throw new RuntimeException('Backup file not found.');
        }

        $driver = Database::driver();
        if ($driver === 'sqlite') {
            if (!str_ends_with(strtolower($safe), '.sqlite')) {
                throw new RuntimeException('Selected backup is not a SQLite snapshot.');
            }
            $header = (string) file_get_contents($source, false, null, 0, 16);
            if (!str_starts_with($header, 'SQLite format 3')) {
                throw new RuntimeException('Backup file is not a valid SQLite database.');
            }
            $dest = (string) $dbConfig['sqlite']['path'];
            // Close active PDO connection before replacing file on Windows
            Database::reset();
            if (is_file($dest . '-wal')) {
                @unlink($dest . '-wal');
            }
            if (is_file($dest . '-shm')) {
                @unlink($dest . '-shm');
            }
            if (!copy($source, $dest)) {
                Database::init($dbConfig);
                throw new RuntimeException('Could not restore SQLite database file.');
            }
            Database::init($dbConfig);
            return;
        }

        if (!str_ends_with(strtolower($safe), '.sql')) {
            throw new RuntimeException('Selected backup is not a MySQL SQL file.');
        }
        $sql = (string) file_get_contents($source);
        $pdo = Database::pdo();
        $pdo->exec('SET FOREIGN_KEY_CHECKS = 0');
        foreach (array_filter(array_map('trim', explode(";\n", $sql))) as $stmt) {
            if ($stmt !== '' && !str_starts_with($stmt, '--')) {
                $pdo->exec($stmt);
            }
        }
        $pdo->exec('SET FOREIGN_KEY_CHECKS = 1');
    }
}
