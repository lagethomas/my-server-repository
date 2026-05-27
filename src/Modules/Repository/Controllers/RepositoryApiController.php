<?php
declare(strict_types=1);

namespace App\Modules\Repository\Controllers;

use App\Core\Controller;
use App\Core\Response;
use App\Modules\Repository\Services\RepositoryAccessService;

final class RepositoryApiController extends Controller
{
    private \TokenRepository $tokenRepository;
    private \PluginRepository $pluginRepository;
    private \SettingsRepository $settingsRepository;
    private RepositoryAccessService $accessService;

    public function __construct()
    {
        parent::__construct();
        $this->tokenRepository = new \TokenRepository();
        $this->pluginRepository = new \PluginRepository();
        $this->settingsRepository = new \SettingsRepository();
        $this->accessService = new RepositoryAccessService();
    }

    public function handle(): void
    {
        $apiTokenSecret = (string)$this->request->query('token', '');
        $clientLicenseSecret = $this->request->query('client_token');
        $requestingSiteUrl = (string)($this->request->query('requesting_site_url', '') ?: $this->request->server('HTTP_REFERER', ''));
        $userAgent = (string)$this->request->server('HTTP_USER_AGENT', '');
        $acceptHeader = (string)$this->request->server('HTTP_ACCEPT', '');

        if ($this->accessService->isDirectBrowserAccess($userAgent, $acceptHeader)) {
            Response::html('<h1>Acesso Direto Bloqueado</h1><p>Este endpoint e exclusivo para atualizacoes via API.</p>', 403);
        }

        if ($apiTokenSecret === '') {
            Response::json(['error' => 'API Token required'], 403);
        }

        $token = $this->tokenRepository->findActiveBySecret($apiTokenSecret);
        if ($token === null) {
            Response::json(['error' => 'Invalid or inactive API Token'], 403);
        }

        if (!empty($token['expires_at'])) {
            header('X-MRP-Token-Expires: ' . $token['expires_at']);
        }

        if ($this->accessService->isExpired($token['expires_at'] ?? null)) {
            Response::json(['error' => 'API Token Expired'], 403);
        }

        if (!$this->accessService->isDomainAllowed($token['allowed_domains'] ?? null, $requestingSiteUrl)) {
            Response::json(['error' => 'Domain not authorized for this token'], 403);
        }

        $connectionLimit = (int)($token['connection_limit'] ?? 0);
        if ($connectionLimit > 0) {
            $currentSites = $this->tokenRepository->countConnectedSites((int)$token['id']);
            $isConnected = $this->tokenRepository->isSiteConnected((int)$token['id'], $requestingSiteUrl);

            if (!$isConnected && $currentSites >= $connectionLimit) {
                Response::json([
                    'error' => 'Connection Limit Exceeded',
                    'message' => "Maximum active sites reached ({$currentSites}/{$connectionLimit}) for this token.",
                ], 403);
            }
        }

        $this->tokenRepository->upsertConnectedSite((int)$token['id'], $requestingSiteUrl);

        $limiter = new \MRS_Limiter();
        $allPlugins = $this->pluginRepository->findPublishedNotDeletedOrderedByVersion();
        $filteredPlugins = [];

        $https = (string)$this->request->server('HTTPS', '');
        $protocol = $https === 'on' ? 'https' : 'http';
        $host = (string)$this->request->server('HTTP_HOST', 'localhost');
        $downloadBase = $protocol . '://' . $host . '/api/v1/download.php';

        foreach ($allPlugins as $plugin) {
            if (!$this->accessService->canListPluginByToken($token, $plugin)) {
                continue;
            }

            $isPublicPlugin = strpos((string)($plugin['allowed_tokens'] ?? ''), '*') !== false;
            if (!$isPublicPlugin && !(bool)$token['is_master']) {
                $canAccessPrivate = $this->accessService->canAccessPrivatePlugin(
                    $token,
                    $plugin,
                    $apiTokenSecret,
                    $clientLicenseSecret
                );
                if (!$canAccessPrivate) {
                    continue;
                }
            }

            $slug = (string)$plugin['slug'];
            if (isset($filteredPlugins[$slug])) {
                $existingVersion = (string)$filteredPlugins[$slug]['meta']['mtf_versao'];
                if (version_compare((string)$plugin['version'], $existingVersion, '<=')) {
                    continue;
                }
            }

            $limitInfo = $limiter->get_limit_info((int)$plugin['id'], $apiTokenSecret, $requestingSiteUrl);
            $visibility = $isPublicPlugin ? 'publico' : 'privado';

            $query = [
                'token' => $apiTokenSecret,
                'plugin_id' => (int)$plugin['id'],
                'requesting_site_url' => $requestingSiteUrl,
            ];
            if (is_string($clientLicenseSecret) && $clientLicenseSecret !== '') {
                $query['client_token'] = $clientLicenseSecret;
            }

            $filteredPlugins[$slug] = [
                'id' => (int)$plugin['id'],
                'slug' => (string)$plugin['slug'],
                'author' => (string)$plugin['author_id'],
                'title' => [
                    'rendered' => (string)$plugin['name'],
                ],
                'visibility' => $visibility,
                'meta' => [
                    'mtf_versao' => (string)$plugin['version'],
                    'mtf_url' => $downloadBase . '?' . http_build_query($query),
                    'author_name' => (string)($plugin['author_name'] ?? ''),
                    'author_url' => (string)($plugin['author_url'] ?? ''),
                ],
                'download_limits' => [
                    'plugin_site_used' => (int)$limitInfo['plugin_site']['used'],
                    'plugin_site_limit' => (int)$limitInfo['plugin_site']['limit'],
                    'plugin_site_remaining' => (int)$limitInfo['plugin_site']['remaining'],
                    'token_used' => (int)$limitInfo['token']['used'],
                    'token_limit' => (int)$limitInfo['token']['limit'],
                    'token_remaining' => (int)$limitInfo['token']['remaining'],
                    'can_download' => (bool)($limitInfo['plugin_site']['remaining'] > 0 && $limitInfo['token']['remaining'] > 0),
                ],
            ];
        }

        $repositoryName = $this->settingsRepository->getValue('repository_name', 'Plugin Repository');

        \Logger::log('repository_list', 'Repository list generated', [
            'token_id' => (int)$token['id'],
            'plugins_count' => count($filteredPlugins),
            'requesting_site_url' => $requestingSiteUrl,
        ]);

        Response::json([
            'repository_name' => $repositoryName,
            'token_name' => (string)$token['name'],
            'expires_at' => $token['expires_at'],
            'plugins' => array_values($filteredPlugins),
        ]);
    }
}
