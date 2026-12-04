<?php
/**
 * JUSTI NUMBER ONE ERP — bring an EXISTING database up to the current schema.
 *
 * Reads database/schema.mysql.sql and:
 *   - creates any missing tables (CREATE TABLE IF NOT EXISTS),
 *   - adds any missing columns to existing tables (ALTER TABLE ... ADD COLUMN).
 * It never drops a table, drops a column or deletes rows. Safe to run repeatedly.
 *
 * CLI:   php install/upgrade_schema_missing.php
 * Web:   only when a bootstrap file defines OPENING_MIGRATION_WEB (token guarded).
 */
if (PHP_SAPI !== 'cli' && !defined('OPENING_MIGRATION_WEB')) {
    http_response_code(403);
    exit('CLI only');
}

$root = dirname(__DIR__);
$configPath = $root . '/config/config.php';
if (!file_exists($configPath)) {
    fwrite(STDERR, "config/config.php missing — run the installer first.\n");
    exit(1);
}
$config = require $configPath;
$db = $config['db'] ?? [];
$driver = $db['driver'] ?? 'mysql';

$schemaFile = $root . '/database/schema.mysql.sql';
if (!file_exists($schemaFile)) {
    fwrite(STDERR, "database/schema.mysql.sql not found.\n");
    exit(1);
}
$sql = file_get_contents($schemaFile);

// Offline parser check: php install/upgrade_schema_missing.php with SCHEMA_PARSE_ONLY=1
if (getenv('SCHEMA_PARSE_ONLY')) {
    $parsed = parse_mysql_schema($sql);
    echo count($parsed) . " tables parsed\n";
    foreach ($parsed as $t => $info) {
        echo $t . ': ' . count($info['columns']) . " columns\n";
    }
    exit(0);
}

if ($driver !== 'mysql') {
    fwrite(STDERR, "This upgrade is for MySQL/MariaDB installations only (driver={$driver}).\n");
    exit(1);
}

$pdo = new PDO(
    "mysql:host={$db['host']};port={$db['port']};dbname={$db['name']};charset={$db['charset']}",
    $db['user'],
    $db['pass'],
    [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]
);

/**
 * Parse the MySQL schema into [table => ['sql' => full CREATE statement, 'columns' => [name => definition]]].
 */
function parse_mysql_schema(string $sql): array {
    $tables = [];
    $lines = preg_split("/\r\n|\n|\r/", $sql);
    $current = null;
    $buffer = [];
    $columns = [];

    foreach ($lines as $line) {
        if ($current === null) {
            if (preg_match('/^\s*CREATE TABLE(?:\s+IF NOT EXISTS)?\s+`?([A-Za-z0-9_]+)`?\s*\(/i', $line, $m)) {
                $current = $m[1];
                $buffer = [$line];
                $columns = [];
            }
            continue;
        }

        $buffer[] = $line;
        $trim = trim($line);

        if (preg_match('/^\)\s*(?:ENGINE|;)/i', $trim)) {
            $tables[$current] = ['sql' => implode("\n", $buffer), 'columns' => $columns];
            $current = null;
            $buffer = [];
            $columns = [];
            continue;
        }

        // Skip index / constraint definitions.
        if (preg_match('/^(CONSTRAINT|INDEX|KEY|PRIMARY|UNIQUE|FULLTEXT|SPATIAL|CHECK|FOREIGN)\b/i', $trim)) {
            continue;
        }

        // Column definition: `name` TYPE ... or name TYPE ...
        if (preg_match('/^`?([A-Za-z0-9_]+)`?\s+([A-Za-z]+(?:\s+UNSIGNED)?(?:\([^)]*\))?)(.*)$/i', $trim, $cm)) {
            $col = $cm[1];
            $def = trim($cm[2] . $cm[3]);
            $def = rtrim($def, ',');
            $def = preg_replace('/\s*--.*$/', '', $def);
            $def = preg_replace('/\bAUTO_INCREMENT\b/i', '', $def);
            $def = preg_replace('/\bPRIMARY\s+KEY\b/i', '', $def);
            $def = preg_replace('/\bUNIQUE\b/i', '', $def);
            $def = trim(preg_replace('/\s+/', ' ', (string)$def));
            $columns[$col] = $def;
        }
    }

    return $tables;
}

/** Remove foreign-key CONSTRAINT lines so a table can still be created if a referenced table differs. */
function strip_foreign_keys(string $statement): string {
    $lines = preg_split("/\r\n|\n|\r/", $statement);
    $out = [];
    foreach ($lines as $line) {
        if (preg_match('/^\s*CONSTRAINT\b/i', $line)) {
            continue;
        }
        $out[] = $line;
    }
    // Fix a trailing comma before the closing parenthesis.
    $result = implode("\n", $out);
    return preg_replace('/,\s*\)\s*ENGINE/i', "\n) ENGINE", $result);
}

$parsed = parse_mysql_schema($sql);
$existingTables = array_column($pdo->query('SHOW TABLES')->fetchAll(PDO::FETCH_NUM), 0);
$existingTables = array_map('strval', $existingTables);

$created = 0;
$addedColumns = 0;
$errors = [];

foreach ($parsed as $table => $info) {
    if (!in_array($table, $existingTables, true)) {
        try {
            $pdo->exec($info['sql']);
            $created++;
            echo "created table {$table}\n";
            continue;
        } catch (Throwable $e) {
            // Retry without foreign keys (keeps the table usable even if a referenced table differs).
            try {
                $pdo->exec(strip_foreign_keys($info['sql']));
                $created++;
                echo "created table {$table} (without foreign keys)\n";
                continue;
            } catch (Throwable $e2) {
                $errors[] = "create {$table}: " . $e2->getMessage();
                echo "FAILED create {$table}: " . $e2->getMessage() . "\n";
                continue;
            }
        }
    }

    // Existing table: add missing columns only.
    $liveColumns = array_column($pdo->query("SHOW COLUMNS FROM `{$table}`")->fetchAll(PDO::FETCH_ASSOC), 'Field');
    foreach ($info['columns'] as $col => $def) {
        if (in_array($col, $liveColumns, true) || $def === '') {
            continue;
        }
        try {
            $pdo->exec("ALTER TABLE `{$table}` ADD COLUMN `{$col}` {$def}");
            $addedColumns++;
            echo "added column {$table}.{$col}\n";
        } catch (Throwable $e) {
            // A too-strict definition should never abort the whole upgrade.
            $errors[] = "alter {$table}.{$col}: " . $e->getMessage();
            echo "FAILED alter {$table}.{$col}: " . $e->getMessage() . "\n";
        }
    }
}

echo "schema upgrade: created {$created} tables, added {$addedColumns} columns, "
    . count($errors) . " problem(s). Existing data was not modified.\n";
