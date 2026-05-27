<?php
declare(strict_types=1);

namespace App\Core;

final class Logger
{
    public static function log(string $action, string $message, array $context = []): void
    {
        $line = [
            'time' => date('Y-m-d H:i:s'),
            'action' => $action,
            'message' => $message,
            'context' => $context,
        ];

        $logDir = \APP_ROOT . '/logs';
        if (!is_dir($logDir)) {
            mkdir($logDir, 0755, true);
        }

        error_log(json_encode($line, JSON_UNESCAPED_UNICODE) . PHP_EOL, 3, $logDir . '/app.log');
    }
}
