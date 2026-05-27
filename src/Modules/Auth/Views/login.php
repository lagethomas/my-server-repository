<?php
declare(strict_types=1);

$title = 'Repositório - Login';
?>
<!DOCTYPE html>
<html lang="pt-br">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo htmlspecialchars($title, ENT_QUOTES, 'UTF-8'); ?></title>
    <link rel="stylesheet" href="<?php echo htmlspecialchars(\App\Core\Controller::asset('assets/css/style.css'), ENT_QUOTES, 'UTF-8'); ?>">
    <link rel="stylesheet" href="<?php echo htmlspecialchars(\App\Core\Controller::asset('assets/css/modules/auth-login.css'), ENT_QUOTES, 'UTF-8'); ?>">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <?php if (($recaptcha['enabled'] ?? false) && !empty($recaptcha['site_key'])): ?>
        <?php if (($recaptcha['version'] ?? 'v2') === 'v3'): ?>
            <script src="https://www.google.com/recaptcha/api.js?render=<?php echo htmlspecialchars((string)$recaptcha['site_key'], ENT_QUOTES, 'UTF-8'); ?>"></script>
        <?php else: ?>
            <script src="https://www.google.com/recaptcha/api.js" async defer></script>
        <?php endif; ?>
    <?php endif; ?>
</head>
<body class="auth-page">
    <main class="auth-shell">
        <section class="auth-card animate-up">
            <header class="auth-header">
                <div class="auth-logo-box">
                    <i class="fas fa-box-open"></i>
                </div>
                <h1 class="auth-title">Meu Repositório</h1>
                <p class="auth-subtitle">Entre com suas credenciais para acessar o painel.</p>
            </header>

            <?php if (!empty($error)): ?>
                <div class="auth-alert" role="alert"><?php echo htmlspecialchars((string)$error, ENT_QUOTES, 'UTF-8'); ?></div>
            <?php endif; ?>

            <form id="loginForm" method="post" action="login.php" class="auth-form ajax-form">
                <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars((string)$csrfToken, ENT_QUOTES, 'UTF-8'); ?>">
                <input type="hidden" name="recaptcha_token" id="recaptcha_token" value="">

                <div class="floating-group">
                    <input type="text" id="email" name="email" class="form-control" placeholder=" " autocomplete="username" required>
                    <label class="floating-label" for="email">Usuário ou E-mail</label>
                </div>

                <div class="floating-group password-group">
                    <input type="password" id="password" name="password" class="form-control" placeholder=" " autocomplete="current-password" required>
                    <label class="floating-label" for="password">Senha</label>
                    <button type="button" id="togglePassword" class="btn-password-toggle" aria-label="Mostrar ou ocultar senha">
                        <i class="fas fa-eye"></i>
                    </button>
                </div>

                <?php if (($recaptcha['enabled'] ?? false) && (($recaptcha['version'] ?? 'v2') === 'v2') && !empty($recaptcha['site_key'])): ?>
                    <div class="recaptcha-slot">
                        <div class="g-recaptcha" data-sitekey="<?php echo htmlspecialchars((string)$recaptcha['site_key'], ENT_QUOTES, 'UTF-8'); ?>"></div>
                    </div>
                <?php endif; ?>

                <button type="submit" id="btnLogin" class="btn btn-primary auth-submit-btn">
                    <span class="btn-label">Acessar Painel</span>
                    <i class="fas fa-arrow-right"></i>
                </button>
            </form>
        </section>
    </main>

    <script>
        window.AUTH_RECAPTCHA = <?php echo json_encode([
            'enabled' => (bool)($recaptcha['enabled'] ?? false),
            'version' => (string)($recaptcha['version'] ?? 'v2'),
            'siteKey' => (string)($recaptcha['site_key'] ?? ''),
        ]); ?>;
    </script>
    <script src="<?php echo htmlspecialchars(\App\Core\Controller::asset('assets/js/script.js'), ENT_QUOTES, 'UTF-8'); ?>"></script>
    <script src="<?php echo htmlspecialchars(\App\Core\Controller::asset('assets/js/modules/auth-login.js'), ENT_QUOTES, 'UTF-8'); ?>"></script>
</body>
</html>
