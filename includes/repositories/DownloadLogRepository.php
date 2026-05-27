<?php
declare(strict_types=1);

final class DownloadLogRepository
{
    public function insert(int $pluginId, string $tokenSecret, string $siteUrl, string $ipAddress, string $userAgent): void
    {
        global $pdo;

        $stmt = $pdo->prepare(
            'INSERT INTO download_logs (plugin_id, token_secret, site_url, ip_address, user_agent)
             VALUES (?, ?, ?, ?, ?)'
        );

        $stmt->execute([$pluginId, $tokenSecret, $siteUrl, $ipAddress, $userAgent]);
    }
}
