<?php
/**
 * Error Handler and Logger
 */

// Enable error reporting
error_reporting(E_ALL);
// Disable error display in production (adjust based on environment if needed)
ini_set('display_errors', 0);
ini_set('log_errors', 1);
ini_set('error_log', dirname(__DIR__) . '/logs/error.log');

// Custom error handler
function customErrorHandler($errno, $errstr, $errfile, $errline) {
    if (!(error_reporting() & $errno)) {
        return false;
    }
    
    $logFile = dirname(__DIR__) . '/logs/error.log';
    $timestamp = date('Y-m-d H:i:s');
    $message = "[$timestamp] Error [$errno]: $errstr in $errfile on line $errline\n";
    
    // Ensure logs directory exists
    $logsDir = dirname(__DIR__) . '/logs';
    if (!is_dir($logsDir)) {
        mkdir($logsDir, 0755, true);
    }
    
    error_log($message, 3, $logFile);
    return true;
}

// Custom exception handler
function customExceptionHandler($exception) {
    $logFile = dirname(__DIR__) . '/logs/error.log';
    $timestamp = date('Y-m-d H:i:s');
    $message = "[$timestamp] Exception: " . $exception->getMessage() . " in " . $exception->getFile() . " on line " . $exception->getLine() . "\n";
    $message .= "Stack trace:\n" . $exception->getTraceAsString() . "\n\n";
    
    error_log($message, 3, $logFile);
    
    if (!ini_get('display_errors')) {
        http_response_code(500);
        echo "<h1>Erro do Sistema</h1>";
        echo "<p>Ocorreu um erro interno. Por favor, contate o administrador.</p>";
        echo "<div style='background: #f8d7da; color: #721c24; padding: 15px; border: 1px solid #f5c6cb; border-radius: 4px; font-family: monospace;'>";
        echo "<strong>Exception:</strong> " . $exception->getMessage() . "<br>";
        echo "<strong>File:</strong> " . $exception->getFile() . " on line " . $exception->getLine();
        echo "</div>";
    }
}

// Set handlers
set_error_handler('customErrorHandler');
set_exception_handler('customExceptionHandler');

/**
 * Function to log custom messages to app.log
 */
function logMessage($message, $level = 'INFO') {
    $logFile = dirname(__DIR__) . '/logs/app.log';
    $timestamp = date('Y-m-d H:i:s');
    $logMessage = "[$timestamp] [$level] $message\n";
    
    $logsDir = dirname(__DIR__) . '/logs';
    if (!is_dir($logsDir)) {
        mkdir($logsDir, 0755, true);
    }
    
    error_log($logMessage, 3, $logFile);
}
