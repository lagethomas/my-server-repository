<?php
declare(strict_types=1);

namespace App\Core;

final class Router
{
    private string $appRoot;

    public function __construct(string $appRoot)
    {
        $this->appRoot = rtrim($appRoot, '/');
    }

    public function dispatch(string $requestUri): void
    {
        $path = (string)parse_url($requestUri, PHP_URL_PATH);
        if ($path === '') {
            $path = '/';
        }

        if ($path === '/' || $path === '/index.php') {
            $controller = new \App\Modules\Panel\Controllers\PageController();
            $controller->renderPath('root/index');
            return;
        }

        if ($path === '/login.php') {
            $controller = new \App\Modules\Auth\Controllers\AuthController();
            $controller->login();
            return;
        }

        if ($path === '/logout.php') {
            $controller = new \App\Modules\Auth\Controllers\AuthController();
            $controller->logout();
            return;
        }

        if ($this->isAllowedPanelPath($path)) {
            $candidates = [
                $this->appRoot . $path,
                $this->appRoot . '/public' . $path,
            ];

            foreach ($candidates as $candidate) {
                if (is_file($candidate) && $this->isInsideAppRoot($candidate)) {
                    $this->includeScript($candidate);
                    return;
                }
            }
        }

        Response::text('404 Not Found', 404);
    }

    private function isAllowedPanelPath(string $path): bool
    {
        if (strpos($path, '..') !== false) {
            return false;
        }

        if (!preg_match('#^/(public/app|public/admin|public/api|app|admin|api|wp-json)/[a-zA-Z0-9_./-]+$#', $path)) {
            return false;
        }

        return str_ends_with($path, '.php');
    }

    private function isInsideAppRoot(string $file): bool
    {
        $real = realpath($file);
        return is_string($real) && strpos($real, $this->appRoot . '/') === 0;
    }

    private function includeScript(string $scriptPath): void
    {
        global $pdo;

        $oldCwd = getcwd();
        $scriptDir = dirname($scriptPath);

        if ($scriptDir !== '' && is_dir($scriptDir)) {
            chdir($scriptDir);
        }

        require $scriptPath;

        if (is_string($oldCwd) && is_dir($oldCwd)) {
            chdir($oldCwd);
        }
    }
}
