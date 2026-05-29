<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/src/Bootstrap/app.php';

$router = new \App\Core\Router(\APP_ROOT);
$router->dispatch($_SERVER['REQUEST_URI'] ?? '/');
