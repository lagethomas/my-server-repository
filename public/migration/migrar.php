<?php
declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/src/Bootstrap/app.php';

$token = $_GET['token'] ?? '';
$expected = defined('DB_MIGRATION_TOKEN')
    ? (string)DB_MIGRATION_TOKEN
    : (function_exists('get_env_var') ? (string)get_env_var('DB_MIGRATION_TOKEN', '') : '');

if ($expected === '' || !hash_equals($expected, (string)$token)) {
    http_response_code(403);
    header('Content-Type: text/plain; charset=UTF-8');
    echo 'Unauthorized migration request.';
    exit;
}

$migrations = [
    1 => [
        'title' => 'Create audit logs table',
        'sql' => [
            "CREATE TABLE IF NOT EXISTS audit_logs (
                id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                action VARCHAR(100) NOT NULL,
                message TEXT NOT NULL,
                context_json LONGTEXT NULL,
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4"
        ]
    ],
    2 => [
        'title' => 'Remove SaaS artifacts (invoices and Mercado Pago settings)',
        'sql' => [
            "DROP TABLE IF EXISTS invoices",
            "DELETE FROM settings WHERE setting_key IN ('mp_access_token')"
        ]
    ],
    3 => [
        'title' => 'Remove Mercado Pago setting leftovers',
        'sql' => [
            "DELETE FROM settings WHERE setting_key = 'mp_access_token'"
        ]
    ],
    4 => [
        'title' => 'Remove user client inheritance column',
        'sql' => [
            "ALTER TABLE users DROP COLUMN IF EXISTS client_license_id"
        ]
    ],
];

header('Content-Type: text/plain; charset=UTF-8');
echo "Running migrations...\n\n";

/** @var PDO $pdo */
global $pdo;

foreach ($migrations as $id => $migration) {
    $title = (string)$migration['title'];
    $sqlList = is_array($migration['sql']) ? $migration['sql'] : [];

    try {
        foreach ($sqlList as $sql) {
            $pdo->exec((string)$sql);
        }

        echo "[OK][$id] $title\n";
    } catch (Throwable $e) {
        echo "[ERROR][$id] $title => " . $e->getMessage() . "\n";
    }
}

echo "\nDone.\n";
