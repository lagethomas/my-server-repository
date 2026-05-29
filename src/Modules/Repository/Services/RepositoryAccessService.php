<?php
declare(strict_types=1);

namespace App\Modules\Repository\Services;

final class RepositoryAccessService
{
    public function isDirectBrowserAccess(string $userAgent, string $acceptHeader): bool
    {
        return $userAgent !== ''
            && stripos($userAgent, 'Mozilla') !== false
            && stripos($acceptHeader, 'text/html') !== false;
    }

    public function parseCsvList(?string $raw): array
    {
        if (!is_string($raw) || trim($raw) === '') {
            return [];
        }

        $parts = array_map('trim', explode(',', $raw));
        return array_values(array_filter($parts, static fn (string $item): bool => $item !== ''));
    }

    public function parseAllowedSecrets(?string $raw): array
    {
        if (!is_string($raw) || trim($raw) === '') {
            return [];
        }

        $normalized = str_replace([',', ' ', ';', "\r\n", "\n", "\r"], '|', $raw);
        $parts = array_map('trim', explode('|', $normalized));

        return array_values(array_filter($parts, static fn (string $item): bool => $item !== ''));
    }

    public function isDomainAllowed(?string $allowedDomainsRaw, string $requestingSiteUrl): bool
    {
        if (!is_string($allowedDomainsRaw) || $allowedDomainsRaw === '' || $allowedDomainsRaw === '*') {
            return true;
        }

        $requestingHost = parse_url($requestingSiteUrl, PHP_URL_HOST);
        if (!is_string($requestingHost) || $requestingHost === '') {
            return false;
        }

        $allowed = $this->parseCsvList($allowedDomainsRaw);
        foreach ($allowed as $domain) {
            if ($domain === '*') {
                return true;
            }

            if (strpos($domain, '*.') === 0) {
                $base = substr($domain, 2);
                if ($base !== '' && substr($requestingHost, -strlen($base)) === $base) {
                    return true;
                }
                continue;
            }

            if (strpos($requestingHost, $domain) !== false) {
                return true;
            }
        }

        return false;
    }

    public function canListPluginByToken(array $token, array $plugin): bool
    {
        $pluginId = (string)$plugin['id'];
        $adminPlugins = $this->parseCsvList($token['admin_plugins'] ?? '');
        $allowedPlugins = $this->parseCsvList($token['allowed_plugins'] ?? '');

        if (in_array($pluginId, $adminPlugins, true) || in_array($pluginId, $allowedPlugins, true)) {
            return true;
        }

        if (in_array('*', $allowedPlugins, true) && (int)$plugin['author_id'] === (int)$token['user_id']) {
            return true;
        }

        return (bool)($token['is_master'] ?? false);
    }

    public function canAccessPrivatePlugin(array $token, array $plugin, string $apiTokenSecret, ?string $clientTokenSecret): bool
    {
        $allowedSecrets = $this->parseAllowedSecrets($plugin['allowed_tokens'] ?? '');
        if (in_array('*', $allowedSecrets, true)) {
            return true;
        }

        if ($clientTokenSecret !== null && $clientTokenSecret !== '' && in_array($clientTokenSecret, $allowedSecrets, true)) {
            return true;
        }

        if (in_array($apiTokenSecret, $allowedSecrets, true)) {
            return true;
        }

        return false;
    }

    public function canDownloadPlugin(array $token, array $plugin, int $pluginId, string $apiTokenSecret, ?string $clientTokenSecret): bool
    {
        if ($this->canAccessPrivatePlugin($token, $plugin, $apiTokenSecret, $clientTokenSecret)) {
            return true;
        }

        $allowedPlugins = $this->parseCsvList($token['allowed_plugins'] ?? '');
        if (in_array((string)$pluginId, $allowedPlugins, true)) {
            return true;
        }

        if (in_array('*', $allowedPlugins, true) && (int)$token['user_id'] === (int)$plugin['author_id']) {
            return true;
        }

        $adminPlugins = $this->parseCsvList($token['admin_plugins'] ?? '');
        if (in_array((string)$pluginId, $adminPlugins, true)) {
            return true;
        }

        return (bool)($token['is_master'] ?? false);
    }

    public function isExpired(?string $dateTime): bool
    {
        if (!is_string($dateTime) || trim($dateTime) === '') {
            return false;
        }

        $timestamp = strtotime($dateTime);
        return $timestamp !== false && $timestamp < time();
    }
}
