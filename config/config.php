<?php
/**
 * Application Configuration Loader
 * Loads environment variables from .env and defines constants
 */

// Function to load .env
if (!function_exists('loadEnv')) {
    function loadEnv($path) {
        if (!file_exists($path)) return false;
        $lines = file($path, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
        foreach ($lines as $line) {
            $line = trim($line);
            if (empty($line) || $line[0] === '#') continue;
            if (strpos($line, '=') === false) continue;
            list($name, $value) = explode('=', $line, 2);
            $name = trim($name);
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

// Load .env file
loadEnv(__DIR__ . '/.env');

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
if (!defined('DB_NAME')) define('DB_NAME', get_env_var('DB_NAME', 'php_core'));
if (!defined('DB_USER')) define('DB_USER', get_env_var('DB_USER', 'root'));
if (!defined('DB_PASS')) define('DB_PASS', get_env_var('DB_PASS', ''));

// Define Application Constants
if (!defined('APP_AUTHOR')) define('APP_AUTHOR', get_env_var('APP_AUTHOR', 'Seu Nome'));
if (!defined('APP_TIMEZONE')) define('APP_TIMEZONE', get_env_var('APP_TIMEZONE', 'America/Sao_Paulo'));
if (!defined('APP_VERSION')) define('APP_VERSION', '5.32.1');

// Set Timezone
if (defined('APP_TIMEZONE')) {
    date_default_timezone_set(APP_TIMEZONE);
}
