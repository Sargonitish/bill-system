<?php
declare(strict_types=1);

use App\Core\Database;
use App\Core\Env;

require_once dirname(__DIR__) . '/src/bootstrap.php';

$driver = Database::driver();
$schemaFile = $driver === 'mysql'
    ? __DIR__ . '/schema.mysql.sql'
    : __DIR__ . '/schema.sqlite.sql';

if (!is_file($schemaFile)) {
    fwrite(STDERR, "Schema file missing: {$schemaFile}\n");
    exit(1);
}

$sql = (string) file_get_contents($schemaFile);
$pdo = Database::pdo();

// Split statements safely (no triggers or routines in schema)
$statements = array_filter(array_map('trim', explode(';', $sql)), function (string $stmt): bool {
    // Strip leading comments
    $cleaned = (string) preg_replace('/^\s*--.*$/m', '', $stmt);
    return trim($cleaned) !== '';
});

$executed = 0;
foreach ($statements as $statement) {
    $pdo->exec($statement);
    $executed++;
}

if ($driver === 'sqlite') {
    $tableCount = (int) Database::fetchColumn("SELECT COUNT(*) FROM sqlite_master WHERE type='table' AND name NOT LIKE 'sqlite_%'");
} else {
    $dbName = Env::get('DB_NAME', 'bakery_billing');
    $tableCount = (int) Database::fetchColumn('SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = ?', [$dbName]);
}

echo "Migration complete ({$driver}): executed {$executed} statements, {$tableCount} tables present.\n";
