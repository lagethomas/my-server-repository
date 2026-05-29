<?php
declare(strict_types=1);

if (!class_exists('Logger')) {
    final class Logger
    {
        public static function log(string $action, string $message, array $context = []): void
        {
            global $pdo;

            // Honors the security flag when present; defaults to enabled.
            $enabled = true;
            if (isset($pdo) && $pdo instanceof PDO) {
                try {
                    $stmt = $pdo->prepare("SELECT setting_value FROM settings WHERE setting_key = 'security_enable_logs' LIMIT 1");
                    $stmt->execute();
                    $value = $stmt->fetchColumn();
                    if (is_string($value) && $value !== '') {
                        $enabled = in_array(strtolower($value), ['1', 'true', 'yes', 'on'], true);
                    }
                } catch (Throwable $e) {
                    $enabled = true;
                }
            }

            if (!$enabled) {
                return;
            }

            \App\Core\Logger::log($action, $message, $context);
        }
    }
}
