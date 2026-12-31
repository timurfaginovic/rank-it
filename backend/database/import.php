<?php

if (PHP_SAPI !== 'cli') {
    exit('Run this script from the command line.');
}

require_once __DIR__ . '/../dao/Database.php';

$schemaOnly = in_array('--schema-only', $argv, true);

try {
    $connection = Database::getConnection();
    if (!$schemaOnly && $connection->query('SELECT DATABASE()')->fetchColumn() !== 'rank_it') {
        throw new RuntimeException('Import is restricted to rank_it.');
    }
    $tables = $connection->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN);
    sort($tables);
    if ($schemaOnly && $tables === ['attempt_items', 'attempts', 'challenge_items', 'challenges', 'users']) {
        echo "Rank It schema already exists.\n";
        exit(0);
    }
    if ($tables) {
        throw new RuntimeException('The database is not empty. Import refused; existing data was preserved.');
    }

    $sql = file_get_contents(__DIR__ . '/rank_it.sql');
    if ($sql === false) {
        throw new RuntimeException('Could not read rank_it.sql.');
    }
    // The configured database already exists; the SQL export also supports manual creation.
    $sql = preg_replace('/\ACREATE DATABASE[^;]+;\s*USE rank_it;\s*/', '', $sql, 1);
    if ($schemaOnly) {
        $schemaEnd = strpos($sql, 'START TRANSACTION;');
        if ($schemaEnd === false) {
            throw new RuntimeException('Could not locate the end of the Rank It schema in rank_it.sql.');
        }
        $sql = substr($sql, 0, $schemaEnd);
    }
    $connection->exec($sql);
    echo $schemaOnly ? "Imported the Rank It schema.\n" : "PASS: imported schema and sample data into rank_it.\n";
} catch (Throwable $error) {
    if (isset($connection) && $connection->inTransaction()) {
        $connection->rollBack();
    }
    $message = $error instanceof PDOException
        ? 'MySQL import failed (code ' . ($error->errorInfo[1] ?? 0) . '). Inspect the database before retrying; DDL cannot be rolled back.'
        : $error->getMessage();
    fwrite(STDERR, $message . PHP_EOL);
    exit(1);
}
