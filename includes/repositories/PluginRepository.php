<?php
declare(strict_types=1);

final class PluginRepository
{
    public function findPublishedNotDeletedOrderedByVersion(): array
    {
        global $pdo;

        $stmt = $pdo->query("SELECT * FROM plugins WHERE status = 'publish' AND deleted_at IS NULL ORDER BY version DESC");
        return $stmt->fetchAll() ?: [];
    }

    public function findPublishedById(int $pluginId): ?array
    {
        global $pdo;

        $stmt = $pdo->prepare("SELECT * FROM plugins WHERE id = ? AND status = 'publish'");
        $stmt->execute([$pluginId]);
        $plugin = $stmt->fetch();

        return $plugin ?: null;
    }

    public function incrementDownloadStats(int $pluginId): void
    {
        global $pdo;

        $stmt = $pdo->prepare('UPDATE plugins SET download_count = download_count + 1, last_activity = CURRENT_TIMESTAMP WHERE id = ?');
        $stmt->execute([$pluginId]);
    }
}
