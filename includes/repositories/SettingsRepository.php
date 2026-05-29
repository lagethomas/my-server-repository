<?php
declare(strict_types=1);

final class SettingsRepository
{
    public static function getAssetVersion(): string
    {
        static $cached = null;

        if (is_string($cached) && $cached !== '') {
            return $cached;
        }

        $default = defined('SYSTEM_VERSION') ? (string)SYSTEM_VERSION : '1.0.0';

        try {
            global $pdo;

            if (!isset($pdo) || !$pdo instanceof PDO) {
                $cached = $default;
                return $cached;
            }

            $stmt = $pdo->prepare("SELECT setting_value FROM settings WHERE setting_key = 'asset_version' LIMIT 1");
            $stmt->execute();
            $value = $stmt->fetchColumn();

            if (is_string($value) && trim($value) !== '') {
                $cached = trim($value);
                return $cached;
            }
        } catch (\Throwable $e) {
            // Fall back to SYSTEM_VERSION when settings table is unavailable.
        }

        $cached = $default;
        return $cached;
    }

    public function getValue(string $key, string $default = ''): string
    {
        global $pdo;

        $stmt = $pdo->prepare('SELECT setting_value FROM settings WHERE setting_key = ?');
        $stmt->execute([$key]);
        $value = $stmt->fetchColumn();

        if (!is_string($value) || $value === '') {
            return $default;
        }

        return $value;
    }

    public function getGlobalLimits(): array
    {
        global $pdo;

        $stmt = $pdo->query("SELECT setting_key, setting_value FROM settings WHERE setting_key LIKE 'global_limit_%'");
        $rows = $stmt->fetchAll(PDO::FETCH_KEY_PAIR);
        return is_array($rows) ? $rows : [];
    }
}
