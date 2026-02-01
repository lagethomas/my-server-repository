<?php
/**
 * Database connection using PDO
 */
require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/error_handler.php';

$host = DB_HOST;
$db   = DB_NAME;
$user = DB_USER;
$pass = DB_PASS;
$charset = 'utf8mb4';

$dsn = "mysql:host=$host;dbname=$db;charset=$charset";
$options = [
    PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    PDO::ATTR_EMULATE_PREPARES   => false,
];

try {
     $pdo = new PDO($dsn, $user, $pass, $options);
     
     // Auto-migration for new columns
     try {
         // Check if column exists
         $stmt = $pdo->query("SHOW COLUMNS FROM users LIKE 'client_license_id'");
         if (!$stmt->fetch()) {
             $pdo->exec("ALTER TABLE users ADD COLUMN client_license_id INT DEFAULT NULL");
         }
     } catch (\Exception $e) {
         // Silently ignore failures
     }
} catch (\PDOException $e) {
     // Log the error to a file or system logger
     error_log("Database Connection Error: " . $e->getMessage());
     // Show a generic message to the user
     die("Erro ao conectar ao banco de dados. Por favor, tente novamente mais tarde.");
}
