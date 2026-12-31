<?php

require_once __DIR__ . '/env.php';

function get_database_connection(): PDO
{
    static $pdo = null;

    if ($pdo instanceof PDO) {
        return $pdo;
    }

    $host = env('DB_HOST', '127.0.0.1') ?: '127.0.0.1';
    $port = env('DB_PORT', '3306') ?: '3306';
    $database = env('DB_NAME', 'zypp_camera_house') ?: 'zypp_camera_house';
    $username = env('DB_USER', 'root') ?: 'root';
    $password = env('DB_PASS', '') ?: '';

    $dsn = sprintf('mysql:host=%s;port=%s;dbname=%s;charset=utf8mb4', $host, $port, $database);

    $pdo = new PDO(
        $dsn,
        $username,
        $password,
        [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
        ]
    );

    $pdo->exec("SET NAMES utf8mb4 COLLATE utf8mb4_general_ci");
    $pdo->exec("SET collation_connection = 'utf8mb4_general_ci'");

    return $pdo;
}

function database_column_exists(string $table, string $column): bool
{
    static $cache = [];
    $key = $table . '.' . $column;

    if (array_key_exists($key, $cache)) {
        return $cache[$key];
    }

    $pdo = get_database_connection();
    $statement = $pdo->prepare(
        'SELECT 1
         FROM information_schema.COLUMNS
         WHERE TABLE_SCHEMA = DATABASE()
           AND TABLE_NAME = :table_name
           AND COLUMN_NAME = :column_name
         LIMIT 1'
    );
    $statement->execute([
        ':table_name' => $table,
        ':column_name' => $column,
    ]);

    return $cache[$key] = (bool) $statement->fetchColumn();
}

function database_find_foreign_key_constraints(string $table, string $column, string $referencedTable): array
{
    $pdo = get_database_connection();
    $statement = $pdo->prepare(
        'SELECT DISTINCT CONSTRAINT_NAME
         FROM information_schema.KEY_COLUMN_USAGE
         WHERE TABLE_SCHEMA = DATABASE()
           AND TABLE_NAME = :table_name
           AND COLUMN_NAME = :column_name
           AND REFERENCED_TABLE_NAME = :referenced_table'
    );
    $statement->execute([
        ':table_name' => $table,
        ':column_name' => $column,
        ':referenced_table' => $referencedTable,
    ]);

    return array_values(array_filter(
        array_map('strval', $statement->fetchAll(PDO::FETCH_COLUMN) ?: []),
        static fn (string $name): bool => $name !== ''
    ));
}

function order_items_ensure_product_snapshot_support(): void
{
    static $ensured = false;

    if ($ensured) {
        return;
    }

    $pdo = get_database_connection();

    if (!database_column_exists('order_items', 'product_name')) {
        $pdo->exec(
            'ALTER TABLE order_items
             ADD COLUMN product_name VARCHAR(200) DEFAULT NULL AFTER product_id'
        );
    }

    $pdo->exec(
        'UPDATE order_items oi
         LEFT JOIN products p ON p.product_id = oi.product_id
         SET oi.product_name = COALESCE(NULLIF(oi.product_name, ""), p.name, CONCAT("Deleted Product #", oi.product_id))
         WHERE oi.product_name IS NULL OR oi.product_name = ""'
    );

    foreach (database_find_foreign_key_constraints('order_items', 'product_id', 'products') as $constraintName) {
        $pdo->exec('ALTER TABLE order_items DROP FOREIGN KEY `' . str_replace('`', '``', $constraintName) . '`');
    }

    $ensured = true;
}
