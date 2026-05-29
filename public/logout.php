<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/src/Bootstrap/app.php';

$controller = new \App\Modules\Auth\Controllers\AuthController();
$controller->logout();
