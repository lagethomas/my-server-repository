<?php
declare(strict_types=1);

namespace App\Modules\Repository\Controllers;

use App\Core\Controller;
use App\Core\Response;
use App\Modules\Repository\Services\RepositoryAccessService;

final class DownloadApiController extends Controller
{
    private \TokenRepository $tokenRepository;
    private \PluginRepository $pluginRepository;
    private \DownloadLogRepository $downloadLogRepository;
    private RepositoryAccessService $accessService;

    public function __construct()
    {
        parent::__construct();
        $this->tokenRepository = new \TokenRepository();
        $this->pluginRepository = new \PluginRepository();
        $this->downloadLogRepository = new \DownloadLogRepository();
        $this->accessService = new RepositoryAccessService();
    }

    public function handle(): void
    {
        $apiTokenSecret = (string)$this->request->query('token', '');
        $clientTokenSecret = $this->request->query('client_token');
        $pluginId = (int)($this->request->query('plugin_id', '0') ?? '0');
        $requestingSiteUrl = (string)($this->request->query('requesting_site_url', '') ?: $this->request->server('HTTP_REFERER', ''));

        if ($apiTokenSecret === '' || $pluginId <= 0) {
            Response::text('Bad Request', 400);
        }

        $token = $this->tokenRepository->findActiveBySecret($apiTokenSecret);
        if ($token === null) {
            Response::text('Access denied: Invalid or inactive API Token', 403);
        }

        if ($this->accessService->isExpired($token['expires_at'] ?? null)) {
            Response::text('Access denied: API token expired.', 403);
        }

        if (!$this->accessService->isDomainAllowed($token['allowed_domains'] ?? null, $requestingSiteUrl)) {
            $requestingHost = parse_url($requestingSiteUrl, PHP_URL_HOST);
            $host = is_string($requestingHost) && $requestingHost !== '' ? $requestingHost : 'unknown';
            Response::text('Access denied: Domain ' . $host . ' not authorized for this token.', 403);
        }

        $plugin = $this->pluginRepository->findPublishedById($pluginId);
        if ($plugin === null) {
            Response::text('Plugin not found or unavailable.', 404);
        }

        if (!$this->accessService->canDownloadPlugin($token, $plugin, $pluginId, $apiTokenSecret, $clientTokenSecret)) {
            Response::text("Access denied: You don't have permission to download this plugin.", 403);
        }

        $limiter = new \MRS_Limiter();
        $limitCheck = $limiter->check_limit($pluginId, $apiTokenSecret, $requestingSiteUrl);
        if (!(bool)$limitCheck['allowed']) {
            http_response_code(429);
            header('X-Block-Reason: ' . (string)($limitCheck['type'] ?? 'limit'));
            echo (string)($limitCheck['reason'] ?? 'Rate limit exceeded');
            exit;
        }

        $limiter->record_download($pluginId, $apiTokenSecret, $requestingSiteUrl);

        $licenseUsed = $this->resolveLicenseToIncrement($token, $apiTokenSecret, $clientTokenSecret, $plugin);
        if ($licenseUsed !== null) {
            global $pdo;
            $stmt = $pdo->prepare('UPDATE client_licenses SET usage_count = usage_count + 1 WHERE secret = ?');
            $stmt->execute([$licenseUsed]);
        }

        $this->tokenRepository->incrementUsageById((int)$token['id']);
        $this->pluginRepository->incrementDownloadStats($pluginId);

        $ipAddress = (string)$this->request->server('REMOTE_ADDR', '0.0.0.0');
        $userAgent = (string)$this->request->server('HTTP_USER_AGENT', '');
        $this->downloadLogRepository->insert($pluginId, $apiTokenSecret, $requestingSiteUrl, $ipAddress, $userAgent);

        \Logger::log('repository_download', 'Plugin download authorized', [
            'token_id' => (int)$token['id'],
            'plugin_id' => $pluginId,
            'site_url' => $requestingSiteUrl,
        ]);

        $fullPath = \APP_ROOT . '/' . ltrim((string)$plugin['file_path'], '/');
        Response::downloadZip($fullPath);
    }

    private function resolveLicenseToIncrement(array $token, string $apiTokenSecret, ?string $clientTokenSecret, array $plugin): ?string
    {
        global $pdo;

        $licenseToIncrement = null;

        if (is_string($clientTokenSecret) && trim($clientTokenSecret) !== '') {
            $candidate = trim($clientTokenSecret);
            $check = $pdo->prepare('SELECT secret FROM client_licenses WHERE secret = ?');
            $check->execute([$candidate]);
            $found = $check->fetchColumn();
            if (is_string($found) && $found !== '') {
                $licenseToIncrement = $found;
            }
        }

        if ($licenseToIncrement === null) {
            $allowedSecrets = $this->accessService->parseAllowedSecrets((string)($plugin['allowed_tokens'] ?? ''));

            if (in_array($apiTokenSecret, $allowedSecrets, true)) {
                $check = $pdo->prepare('SELECT secret FROM client_licenses WHERE secret = ?');
                $check->execute([$apiTokenSecret]);
                $found = $check->fetchColumn();
                if (is_string($found) && $found !== '') {
                    $licenseToIncrement = $found;
                }
            }
        }

        return $licenseToIncrement;
    }
}
