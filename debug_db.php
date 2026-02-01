<?php
error_reporting(E_ALL);
ini_set('display_errors', 1);
require_once 'includes/db.php';
echo "Conexão com o banco OK!<br>";

// Test query to see if tables exist
try {
    $tables = $pdo->query("SHOW TABLES")->fetchAll(PDO::FETCH_COLUMN);
    echo "Tabelas encontradas:<br>";
    print_r($tables);
} catch (Exception $e) {
    echo "Erro ao listar tabelas: " . $e->getMessage();
}
