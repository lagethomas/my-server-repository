<?php
declare(strict_types=1);
/**
 * Application Configuration Loader
 * Loads environment variables from .env and defines constants
 */

// Function to load .env
if (!function_exists('loadEnv')) {
    function loadEnv(string $path): bool {
        if (!file_exists($path)) return false;
        $lines = file($path, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
        foreach ($lines as $line) {
            $line = trim($line);
            if (empty($line) || $line[0] === '#') continue;
            if (strpos($line, '=') === false) continue;
            list($name, $value) = explode('=', $line, 2);
            $name = trim($name);

            $value = trim($value);
            // Remove inline comments from unquoted values.
            if ($value !== '' && $value[0] !== '"' && $value[0] !== '\'' && strpos($value, '#') !== false) {
                $parts = explode('#', $value, 2);
                $value = rtrim($parts[0]);
            }

            $value = trim(trim($value), '"\'');
            if (function_exists('putenv')) {
                putenv("$name=$value");
            }
            $_ENV[$name] = $value;
            $_SERVER[$name] = $value;
        }
        return true;
    }
}

// Root .env is authoritative; legacy config/.env is only a fallback.
$rootEnvLoaded = loadEnv(dirname(__DIR__) . '/.env');
if (!$rootEnvLoaded) {
    loadEnv(__DIR__ . '/.env');
}

// Helper to get environment variable safely
if (!function_exists('get_env_var')) {
    function get_env_var($name, $default = null) {
        if (isset($_ENV[$name])) return $_ENV[$name];
        if (isset($_SERVER[$name])) return $_SERVER[$name];
        $val = getenv($name);
        return ($val !== false) ? $val : $default;
    }
}

// Define Database Constants
if (!defined('DB_HOST')) define('DB_HOST', get_env_var('DB_HOST', 'localhost'));
if (!defined('DB_PORT')) define('DB_PORT', get_env_var('DB_PORT', '3306'));
if (!defined('DB_NAME')) define('DB_NAME', get_env_var('DB_NAME', 'php_core'));
if (!defined('DB_USER')) define('DB_USER', get_env_var('DB_USER', 'root'));
if (!defined('DB_PASS')) define('DB_PASS', get_env_var('DB_PASS', ''));
if (!defined('DB_CHARSET')) define('DB_CHARSET', get_env_var('DB_CHARSET', 'utf8mb4'));

if (!defined('SYSTEM_VERSION')) define('SYSTEM_VERSION', get_env_var('SYSTEM_VERSION', '5.32.1'));

// Define Application Constants
if (!defined('APP_AUTHOR')) define('APP_AUTHOR', get_env_var('APP_AUTHOR', 'Seu Nome'));
if (!defined('APP_TIMEZONE')) define('APP_TIMEZONE', get_env_var('APP_TIMEZONE', 'America/Sao_Paulo'));
if (!defined('APP_VERSION')) define('APP_VERSION', SYSTEM_VERSION);

// --- BASE URL DETECTION ---
$protocol = 'http';
if (isset($_SERVER['HTTPS']) && ($_SERVER['HTTPS'] === 'on' || $_SERVER['HTTPS'] === 1)) {
    $protocol = 'https';
} elseif (isset($_SERVER['HTTP_X_FORWARDED_PROTO']) && $_SERVER['HTTP_X_FORWARDED_PROTO'] === 'https') {
    $protocol = 'https';
}

$host = $_SERVER['HTTP_HOST'] ?? 'localhost';
$base_url = $protocol . "://" . $host;

// Calculate base path from config.php location relative to document root
// This is more reliable than SCRIPT_NAME which depends on the request
$config_dir = str_replace('\\', '/', __DIR__);
$doc_root = str_replace('\\', '/', $_SERVER['DOCUMENT_ROOT'] ?? '');
$base_path = '';

if (!empty($doc_root) && strpos($config_dir, $doc_root) === 0) {
    $base_path = substr($config_dir, strlen($doc_root));
    // Remove /config from the end
    $base_path = str_replace('/config', '', $base_path);
} else {
    // Fallback to script name logic if document root is not helpful
    $script_name = $_SERVER['SCRIPT_NAME'] ?? '';
    if (strpos($script_name, '/admin/') !== false) {
        $base_path = str_replace('/admin/' . basename($script_name), '', $script_name);
    } elseif (strpos($script_name, '/app/') !== false) {
        $base_path = str_replace('/app/' . basename($script_name), '', $script_name);
    } elseif (strpos($script_name, '/api/') !== false) {
        $base_path = str_replace('/api/' . basename($script_name), '', $script_name);
    } else {
        $base_path = dirname($script_name);
    }
}
$base_path = rtrim(str_replace('\\', '/', $base_path), '/');

if (!defined('SITE_URL')) define('SITE_URL', $base_url . $base_path);

// Set Timezone
if (defined('APP_TIMEZONE')) {
    date_default_timezone_set(APP_TIMEZONE);
}
