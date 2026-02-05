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

         // Ensure invoices table exists
         $pdo->exec("CREATE TABLE IF NOT EXISTS `invoices` (
           `id` int(11) NOT NULL AUTO_INCREMENT,
           `user_id` int(11) NOT NULL,
           `amount` decimal(10,2) NOT NULL,
           `status` enum('pending', 'paid', 'cancelled', 'expired') DEFAULT 'pending',
           `type` enum('single', 'recurring') DEFAULT 'single',
           `due_date` date NOT NULL,
           `paid_at` datetime DEFAULT NULL,
           `created_at` timestamp DEFAULT CURRENT_TIMESTAMP,
           `updated_at` timestamp DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
           PRIMARY KEY (`id`),
           KEY `user_id` (`user_id`),
           KEY `status` (`status`)
         ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;");
     } catch (\Exception $e) {
         // Silently ignore failures
     }

     // Load Mercado Pago Token from DB or ENV
     if (!defined('MP_ACCESS_TOKEN')) {
         $mp_token = get_env_var('MP_ACCESS_TOKEN', '');
         if (empty($mp_token)) {
             try {
                 $stmt = $pdo->prepare("SELECT setting_value FROM settings WHERE setting_key = 'mp_access_token'");
                 $stmt->execute();
                 $mp_token = trim($stmt->fetchColumn() ?: '');
             } catch (\Exception $e) {}
         }
         define('MP_ACCESS_TOKEN', $mp_token);
     }

} catch (\PDOException $e) {
     // Log the error to a file or system logger
     error_log("Database Connection Error: " . $e->getMessage());
     // Show a generic message to the user
     die("Erro ao conectar ao banco de dados. Por favor, tente novamente mais tarde.");
}
