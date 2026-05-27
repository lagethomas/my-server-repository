<?php
declare(strict_types=1);

namespace App\Modules\Panel\Controllers;

use App\Core\Controller;
use App\Core\Response;

final class PageController extends Controller
{
    public function renderPath(string $relativePath): void
    {
        $normalized = trim(str_replace('\\', '/', $relativePath), '/');
        if ($normalized === '' || !preg_match('#^[a-zA-Z0-9_\-/]+$#', $normalized)) {
            Response::text('404 Not Found', 404);
        }

        $file = APP_ROOT . '/src/Modules/Panel/Views/' . $normalized . '.php';
        if (!is_file($file)) {
            Response::text('404 Not Found', 404);
        }

        global $pdo;

        $oldCwd = getcwd();
        $scriptDir = dirname($file);
        if ($scriptDir !== '' && is_dir($scriptDir)) {
            chdir($scriptDir);
        }

        require $file;

        if (is_string($oldCwd) && is_dir($oldCwd)) {
            chdir($oldCwd);
        }
    }
}
