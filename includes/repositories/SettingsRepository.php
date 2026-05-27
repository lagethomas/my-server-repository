<?php
declare(strict_types=1);

final class SettingsRepository
{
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
