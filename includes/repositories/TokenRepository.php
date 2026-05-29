<?php
declare(strict_types=1);

final class TokenRepository
{
    public function findActiveBySecret(string $secret): ?array
    {
        global $pdo;

        $stmt = $pdo->prepare("SELECT t.* FROM api_tokens t WHERE t.secret = ? AND t.status = 'active'");
        $stmt->execute([$secret]);
        $token = $stmt->fetch();

        return $token ?: null;
    }

    public function countConnectedSites(int $tokenId): int
    {
        global $pdo;

        $stmt = $pdo->prepare('SELECT COUNT(*) FROM connected_sites WHERE token_id = ?');
        $stmt->execute([$tokenId]);
        return (int)$stmt->fetchColumn();
    }

    public function isSiteConnected(int $tokenId, string $siteUrl): bool
    {
        global $pdo;

        $stmt = $pdo->prepare('SELECT id FROM connected_sites WHERE token_id = ? AND site_url = ?');
        $stmt->execute([$tokenId, $siteUrl]);
        return (bool)$stmt->fetch();
    }

    public function upsertConnectedSite(int $tokenId, string $siteUrl): void
    {
        global $pdo;

        $host = parse_url($siteUrl, PHP_URL_HOST);
        $siteHost = is_string($host) && $host !== '' ? $host : $siteUrl;

        $stmt = $pdo->prepare(
            'INSERT INTO connected_sites (token_id, site_url, site_host, last_access)
             VALUES (?, ?, ?, NOW())
             ON DUPLICATE KEY UPDATE last_access = NOW()'
        );
        $stmt->execute([$tokenId, $siteUrl, $siteHost]);
    }

    public function incrementUsageById(int $tokenId): void
    {
        global $pdo;

        $stmt = $pdo->prepare('UPDATE api_tokens SET usage_count = usage_count + 1 WHERE id = ?');
        $stmt->execute([$tokenId]);
    }
}
