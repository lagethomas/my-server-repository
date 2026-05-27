<?php
declare(strict_types=1);

namespace App\Modules\Auth\Controllers;

use App\Core\Controller;
use App\Core\Response;
use App\Modules\Auth\Services\AuthService;

final class AuthController extends Controller
{
    private AuthService $authService;

    public function __construct()
    {
        parent::__construct();
        $this->authService = new AuthService();
    }

    public function login(): void
    {
        if (\Auth::isLoggedIn()) {
            header('Location: index.php');
            exit;
        }

        if ($this->request->method() === 'POST') {
            $this->handleLoginSubmit();
            return;
        }

        $recaptcha = $this->authService->getRecaptchaConfig();
        $csrfToken = \CSRF::generateToken();
        $error = (string)$this->request->query('error', '');

        require \APP_ROOT . '/src/Modules/Auth/Views/login.php';
    }

    public function logout(): void
    {
        $userId = $_SESSION['user_id'] ?? null;
        if ($userId !== null) {
            \Logger::log('auth_logout', 'User logged out', ['user_id' => (int)$userId]);
        }

        \Auth::logout();
    }

    private function handleLoginSubmit(): void
    {
        $isAjax = strtolower((string)$this->request->server('HTTP_X_REQUESTED_WITH', '')) === 'xmlhttprequest';
        $csrfToken = (string)$this->request->post('csrf_token', '');

        if (!\CSRF::verifyToken($csrfToken)) {
            $this->respondError('Erro de segurança: Token CSRF inválido.', $isAjax);
            return;
        }

        $identity = trim((string)$this->request->post('email', ''));
        $password = (string)$this->request->post('password', '');

        if ($identity === '' || $password === '') {
            $this->respondError('Preencha todos os campos.', $isAjax);
            return;
        }

        $recaptcha = $this->authService->getRecaptchaConfig();
        $recaptchaToken = (string)$this->request->post('recaptcha_token', '');
        $remoteIp = (string)$this->request->server('REMOTE_ADDR', '0.0.0.0');
        $recaptchaResult = $this->authService->verifyRecaptcha($recaptcha, $recaptchaToken, $remoteIp, $identity);

        if (!(bool)$recaptchaResult['ok']) {
            $this->respondError((string)$recaptchaResult['message'], $isAjax);
            return;
        }

        $user = $this->authService->attemptLogin($identity, $password);
        if ($user === null) {
            \Logger::log('auth_login_failed', 'Invalid credentials', ['identity' => $identity]);
            $this->respondError('Credenciais inválidas.', $isAjax);
            return;
        }

        session_regenerate_id(true);
        \Auth::login($user);

        \Logger::log('auth_login_success', 'User authenticated', [
            'user_id' => (int)$user['id'],
            'role' => (string)$user['role'],
        ]);

        if ($isAjax) {
            Response::json([
                'success' => true,
                'message' => 'Login bem sucedido! Redirecionando...',
                'redirect' => 'index.php',
            ]);
        }

        header('Location: index.php');
        exit;
    }

    private function respondError(string $message, bool $isAjax): void
    {
        if ($isAjax) {
            Response::json(['success' => false, 'message' => $message], 422);
        }

        header('Location: login.php?error=' . urlencode($message));
        exit;
    }
}
