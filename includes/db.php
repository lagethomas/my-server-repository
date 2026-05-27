<?php
declare(strict_types=1);
/**
 * Database connection using PDO
 */
require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/error_handler.php';

$host = DB_HOST;
$port = DB_PORT;
$db   = DB_NAME;
$user = DB_USER;
$pass = DB_PASS;
$charset = DB_CHARSET;

$dsn = "mysql:host=$host;port=$port;dbname=$db;charset=$charset";
$options = [
    PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    PDO::ATTR_EMULATE_PREPARES   => false,
];

try {
     $pdo = new PDO($dsn, $user, $pass, $options);

} catch (\PDOException $e) {
     // Log the error to a file or system logger
     error_log("Database Connection Error: " . $e->getMessage());
     // Show a generic message to the user
     die("Erro ao conectar ao banco de dados. Por favor, tente novamente mais tarde.");
}
