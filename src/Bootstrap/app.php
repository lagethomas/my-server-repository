<?php
declare(strict_types=1);

if (!defined('APP_ROOT')) {
    define('APP_ROOT', dirname(__DIR__, 2));
}

require_once APP_ROOT . '/config/config.php';
require_once APP_ROOT . '/includes/error_handler.php';
require_once APP_ROOT . '/includes/db.php';
require_once APP_ROOT . '/includes/auth.php';
require_once APP_ROOT . '/includes/csrf.php';

spl_autoload_register(static function (string $class): void {
    $prefix = 'App\\';
    if (strpos($class, $prefix) !== 0) {
        return;
    }

    $relative = substr($class, strlen($prefix));
    $file = APP_ROOT . '/src/' . str_replace('\\', '/', $relative) . '.php';

    if (is_file($file)) {
        require_once $file;
    }
});

require_once APP_ROOT . '/includes/class-mrs-limiter.php';
require_once APP_ROOT . '/includes/logger.php';
require_once APP_ROOT . '/includes/repositories/TokenRepository.php';
require_once APP_ROOT . '/includes/repositories/PluginRepository.php';
require_once APP_ROOT . '/includes/repositories/SettingsRepository.php';
require_once APP_ROOT . '/includes/repositories/DownloadLogRepository.php';
require_once APP_ROOT . '/includes/repositories/UserRepository.php';

if (!defined('ASSET_VERSION')) {
    define('ASSET_VERSION', \SettingsRepository::getAssetVersion());
}
