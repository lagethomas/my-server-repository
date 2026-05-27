<?php
declare(strict_types=1);

namespace App\Modules\Auth\Services;

final class AuthService
{
    private \SettingsRepository $settingsRepository;
    private \UserRepository $userRepository;

    public function __construct()
    {
        $this->settingsRepository = new \SettingsRepository();
        $this->userRepository = new \UserRepository();
    }

    public function getRecaptchaConfig(): array
    {
        $enabled = $this->settingsRepository->getValue('recaptcha_enabled', '0') === '1';

        return [
            'enabled' => $enabled,
            'version' => $this->settingsRepository->getValue('recaptcha_version', 'v2'),
            'site_key' => $this->settingsRepository->getValue('recaptcha_site_key', ''),
            'secret_key' => $this->settingsRepository->getValue('recaptcha_secret_key', ''),
            'score_min' => (float)$this->settingsRepository->getValue('recaptcha_score', '0.5'),
        ];
    }

    public function verifyRecaptcha(array $config, string $token, string $remoteIp, string $identity): array
    {
        if (!(bool)$config['enabled'] || (string)$config['secret_key'] === '') {
            return ['ok' => true, 'message' => ''];
        }

        if ($token === '') {
            return ['ok' => false, 'message' => 'Por favor, complete o reCAPTCHA.'];
        }

        $verifyUrl = 'https://www.google.com/recaptcha/api/siteverify';
        $data = [
            'secret' => (string)$config['secret_key'],
            'response' => $token,
            'remoteip' => $remoteIp,
        ];

        $options = [
            'http' => [
                'header' => "Content-type: application/x-www-form-urlencoded\r\n",
                'method' => 'POST',
                'content' => http_build_query($data),
                'timeout' => 10,
            ],
        ];

        $context = stream_context_create($options);
        $response = @file_get_contents($verifyUrl, false, $context);
        $responseData = is_string($response) ? json_decode($response, true) : null;

        if (!is_array($responseData) || !($responseData['success'] ?? false)) {
            return ['ok' => false, 'message' => 'Falha na verificação do reCAPTCHA.'];
        }

        if ((string)$config['version'] === 'v3' && isset($responseData['score'])) {
            $score = (float)$responseData['score'];
            if ($score < (float)$config['score_min']) {
                \Logger::log('auth_recaptcha_block', 'Login blocked by reCAPTCHA score', [
                    'identity' => $identity,
                    'score' => $score,
                    'threshold' => (float)$config['score_min'],
                ]);
                return ['ok' => false, 'message' => 'Acesso negado: Atividade suspeita detectada.'];
            }
        }

        return ['ok' => true, 'message' => ''];
    }

    public function attemptLogin(string $identity, string $password): ?array
    {
        $user = $this->userRepository->findByLoginIdentity($identity);
        if ($user === null) {
            return null;
        }

        if (!password_verify($password, (string)$user['password'])) {
            return null;
        }

        return $user;
    }
}
