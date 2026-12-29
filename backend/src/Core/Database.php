<?php
declare(strict_types=1);

namespace App\Core;

use PDO;
use RuntimeException;
use Throwable;

final class Database
{
    private static ?PDO $pdo = null;
    private static string $driver = 'sqlite';

    /** @param array<string, mixed> $config */
    public static function init(array $config): void
    {
        $driver = strtolower((string) ($config['driver'] ?? 'sqlite'));
        self::$driver = $driver;

        if ($driver === 'mysql') {
            $mysql = $config['mysql'];
            $dsn = sprintf(
                'mysql:host=%s;port=%d;dbname=%s;charset=%s',
                $mysql['host'],
                (int) $mysql['port'],
                $mysql['database'],
                $mysql['charset'] ?? 'utf8mb4'
            );
            $options = [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES => false,
                PDO::MYSQL_ATTR_INIT_COMMAND => "SET time_zone = '+05:30'",
            ];
            if (!empty($mysql['ssl'])) {
                $ca = (string) ($mysql['ssl_ca'] ?? '/etc/ssl/certs/ca-certificates.crt');
                if ($ca !== '' && is_file($ca)) {
                    $options[PDO::MYSQL_ATTR_SSL_CA] = $ca;
                }
                $options[PDO::MYSQL_ATTR_SSL_VERIFY_SERVER_CERT] = false;
            }
            $pdo = new PDO($dsn, (string) $mysql['username'], (string) $mysql['password'], $options);
            self::$pdo = $pdo;
            return;
        }

        if ($driver === 'sqlite') {
            $path = (string) $config['sqlite']['path'];
            $dir = dirname($path);
            if (!is_dir($dir)) {
                mkdir($dir, 0775, true);
            }
            $pdo = new PDO('sqlite:' . $path, null, null, [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES => false,
            ]);
            $pdo->exec('PRAGMA foreign_keys = ON;');
            $pdo->exec('PRAGMA journal_mode = WAL;');
            $pdo->exec('PRAGMA busy_timeout = 5000;');
            self::$pdo = $pdo;
            return;
        }

        throw new RuntimeException('Unsupported database driver: ' . $driver);
    }

    public static function pdo(): PDO
    {
        if (self::$pdo === null) {
            throw new RuntimeException('Database not initialized.');
        }
        return self::$pdo;
    }

    public static function reset(): void
    {
        self::$pdo = null;
    }

    public static function driver(): string
    {
        return self::$driver;
    }

    public static function isMysql(): bool
    {
        return self::$driver === 'mysql';
    }

    /** @param array<int|string, mixed> $params
     *  @return array<int, array<string, mixed>>
     */
    public static function fetchAll(string $sql, array $params = []): array
    {
        $stmt = self::pdo()->prepare($sql);
        $stmt->execute($params);
        $rows = $stmt->fetchAll();
        return is_array($rows) ? $rows : [];
    }

    /** @param array<int|string, mixed> $params
     *  @return array<string, mixed>|null
     */
    public static function fetchOne(string $sql, array $params = []): ?array
    {
        $stmt = self::pdo()->prepare($sql);
        $stmt->execute($params);
        $row = $stmt->fetch();
        return is_array($row) ? $row : null;
    }

    /** @param array<int|string, mixed> $params */
    public static function fetchColumn(string $sql, array $params = []): mixed
    {
        $stmt = self::pdo()->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchColumn();
    }

    /** @param array<int|string, mixed> $params */
    public static function execute(string $sql, array $params = []): int
    {
        $stmt = self::pdo()->prepare($sql);
        $stmt->execute($params);
        return $stmt->rowCount();
    }

    public static function lastInsertId(): int
    {
        return (int) self::pdo()->lastInsertId();
    }

    /** @template T
     *  @param callable(): T $callback
     *  @return T
     */
    public static function transaction(callable $callback): mixed
    {
        $pdo = self::pdo();
        $started = !$pdo->inTransaction();
        if ($started) {
            $pdo->beginTransaction();
        }
        try {
            $result = $callback();
            if ($started && $pdo->inTransaction()) {
                $pdo->commit();
            }
            return $result;
        } catch (Throwable $e) {
            if ($started && $pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }
    }

    public static function nowExpr(): string
    {
        return date('Y-m-d H:i:s');
    }

    public static function dateFormatMonth(string $column): string
    {
        return self::isMysql()
            ? "DATE_FORMAT({$column}, '%Y-%m')"
            : "strftime('%Y-%m', {$column})";
    }

    public static function dateFormatYear(string $column): string
    {
        return self::isMysql()
            ? "DATE_FORMAT({$column}, '%Y')"
            : "strftime('%Y', {$column})";
    }

    public static function dateFormatWeek(string $column): string
    {
        return self::isMysql()
            ? "DATE_FORMAT({$column}, '%x-W%v')"
            : "strftime('%Y-W%W', {$column})";
    }

    public static function dateOnly(string $column): string
    {
        return self::isMysql()
            ? "DATE({$column})"
            : "substr({$column}, 1, 10)";
    }
}
