<?php
/**
 * Emula a rota do WordPress para o updater
 */
$path = dirname(dirname(dirname(dirname(dirname(__FILE__))))) . '/api/v1/repository.php';

if (file_exists($path)) {
    require_once $path;
} else {
    header('Content-Type: application/json');
    http_response_code(500);
    echo json_encode([
        'error' => 'API source not found', 
        'debug_path' => $path,
        'current_dir' => dirname(__FILE__)
    ]);
}
