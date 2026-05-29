<?php
declare(strict_types=1);

require_once dirname(__DIR__, 3) . '/src/Bootstrap/app.php';

$controller = new \App\Modules\Repository\Controllers\RepositoryApiController();
$controller->handle();
