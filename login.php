<?php
require_once 'includes/db.php';
require_once 'includes/auth.php';
require_once 'includes/csrf.php';

if (Auth::isLoggedIn()) {
    header('Location: index.php');
    exit;
}

// Fetch settings for reCAPTCHA
$stmt_settings = $pdo->query("SELECT setting_key, setting_value FROM settings WHERE setting_key LIKE 'recaptcha_%'");
$settings_raw = [];
while ($row = $stmt_settings->fetch()) {
    $settings_raw[$row['setting_key']] = $row['setting_value'];
}

$recaptcha_enabled = ($settings_raw['recaptcha_enabled'] ?? '0') === '1';
$recaptcha_version = $settings_raw['recaptcha_version'] ?? 'v2';
$recaptcha_site_key = $settings_raw['recaptcha_site_key'] ?? '';
$recaptcha_secret_key = $settings_raw['recaptcha_secret_key'] ?? '';
$recaptcha_score_min = (float)($settings_raw['recaptcha_score'] ?? '0.5');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $is_ajax = !empty($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) == 'xmlhttprequest';
    
    $csrf_token = $_POST['csrf_token'] ?? '';
    if (!CSRF::verifyToken($csrf_token)) {
        if ($is_ajax) {
            echo json_encode(['success' => false, 'message' => 'Erro de segurança: Token CSRF inválido.']);
            exit;
        }
        die('Erro de segurança: Token CSRF inválido.');
    }

    // Verify reCAPTCHA if enabled
    if ($recaptcha_enabled && !empty($recaptcha_secret_key)) {
        $recaptcha_token = $_POST['recaptcha_token'] ?? '';
        if (empty($recaptcha_token)) {
            if ($is_ajax) {
                echo json_encode(['success' => false, 'message' => 'Por favor, complete o reCAPTCHA.']);
                exit;
            }
        } else {
            // Verify with Google
            $verify_url = 'https://www.google.com/recaptcha/api/siteverify';
            $data = [
                'secret' => $recaptcha_secret_key,
                'response' => $recaptcha_token,
                'remoteip' => $_SERVER['REMOTE_ADDR']
            ];

            $options = [
                'http' => [
                    'header'  => "Content-type: application/x-www-form-urlencoded\r\n",
                    'method'  => 'POST',
                    'content' => http_build_query($data)
                ]
            ];
            $context  = stream_context_create($options);
            $response = file_get_contents($verify_url, false, $context);
            $response_data = json_decode($response, true);

            if (!$response_data['success']) {
                if ($is_ajax) {
                    echo json_encode(['success' => false, 'message' => 'Falha na verificação do reCAPTCHA.']);
                    exit;
                }
            }

            // If v3, check score
            if ($recaptcha_version === 'v3' && isset($response_data['score'])) {
                if ($response_data['score'] < $recaptcha_score_min) {
                    error_log("Login reCAPTCHA v3 blocked: Score " . $response_data['score'] . " is lower than threshold " . $recaptcha_score_min . " for user " . ($_POST['email'] ?? 'unknown'));
                    if ($is_ajax) {
                        echo json_encode(['success' => false, 'message' => 'Acesso negado: Atividade suspeita detectada. (Score: ' . $response_data['score'] . ')']);
                        exit;
                    }
                }
            }
        }
    }

    $login_identity = $_POST['email'] ?? ''; 
    $password = $_POST['password'] ?? '';

    if ($login_identity && $password) {
        $stmt = $pdo->prepare('SELECT * FROM users WHERE email = ? OR username = ?');
        $stmt->execute([$login_identity, $login_identity]);
        $user = $stmt->fetch();

        if ($user && password_verify($password, $user['password'])) {
            session_regenerate_id(true);
            Auth::login($user);
            
            if ($is_ajax) {
                echo json_encode(['success' => true, 'message' => 'Login bem sucedido! Redirecionando...']);
                exit;
            }
            header('Location: index.php');
            exit;
        } else {
            if ($is_ajax) {
                echo json_encode(['success' => false, 'message' => 'Credenciais inválidas.']);
                exit;
            }
            $error = 'Credenciais inválidas.';
        }
    } else {
        if ($is_ajax) {
            echo json_encode(['success' => false, 'message' => 'Preencha todos os campos.']);
            exit;
        }
        $error = 'Preencha todos os campos.';
    }
}

$csrf_token = CSRF::generateToken();
?>
<!DOCTYPE html>
<html lang="pt-br">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Repositório - Login</title>
    <link rel="stylesheet" href="assets/css/style.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    
    <?php if ($recaptcha_enabled && !empty($recaptcha_site_key)): ?>
        <?php if ($recaptcha_version === 'v3'): ?>
            <script src="https://www.google.com/recaptcha/api.js?render=<?php echo $recaptcha_site_key; ?>"></script>
        <?php else: ?>
            <script src="https://www.google.com/recaptcha/api.js" async defer></script>
        <?php endif; ?>
    <?php endif; ?>

    <style>
        :root {
            --wam-primary: #6366f1;
            --wam-primary-dark: #4f46e5;
            --wam-dark: #0f172a;
            --wam-text: #1e293b;
            --wam-text-light: #64748b;
            --wam-white: #ffffff;
            --wam-bg: #0f172a;
            --wam-shadow: 0 25px 50px -12px rgba(0, 0, 0, 0.5);
            --wam-radius: 16px;
        }

        body {
            background: linear-gradient(135deg, #0f172a 0%, #1e293b 100%);
            display: flex;
            align-items: center;
            justify-content: center;
            min-height: 100vh;
            margin: 0;
            font-family: 'Inter', system-ui, -apple-system, sans-serif;
            padding: 20px;
        }

        .wam-form-card {
            background: var(--wam-white);
            padding: 40px;
            border-radius: var(--wam-radius);
            box-shadow: var(--wam-shadow);
            width: 100%;
            max-width: 420px;
            animation: wamFadeIn 0.6s ease-out;
        }

        @keyframes wamFadeIn {
            from { opacity: 0; transform: translateY(20px); }
            to { opacity: 1; transform: translateY(0); }
        }

        .login-logo {
            text-align: center;
            font-size: 32px;
            font-weight: 800;
            color: var(--wam-primary);
            margin-bottom: 35px;
            letter-spacing: -1px;
        }
        .login-logo i { margin-right: 10px; }

        .wam-input-group {
            position: relative;
            margin-bottom: 25px;
        }

        .wam-input-group i {
            position: absolute;
            left: 15px;
            top: 50%;
            transform: translateY(-50%);
            color: var(--wam-text-light);
            transition: all 0.3s;
            z-index: 2;
        }

        .wam-input-group input {
            width: 100%;
            padding: 15px 15px 15px 45px;
            border: 1px solid #e2e8f0;
            border-radius: 10px;
            font-size: 15px;
            color: var(--wam-text);
            background: #f8fafc;
            transition: all 0.3s cubic-bezier(0.4, 0, 0.2, 1);
            outline: none;
            box-sizing: border-box;
        }

        .wam-input-group label {
            position: absolute;
            left: 45px;
            top: 50%;
            transform: translateY(-50%);
            color: var(--wam-text-light);
            pointer-events: none;
            transition: all 0.2s ease;
            font-size: 15px;
            z-index: 2;
            background: transparent;
            padding: 0 4px;
        }

        .wam-input-group input:focus + label,
        .wam-input-group input:not(:placeholder-shown) + label {
            top: 0;
            font-size: 12px;
            font-weight: 700;
            color: var(--wam-primary);
            background: #fff;
            transform: translateY(-50%);
            left: 40px;
        }

        .wam-input-group input:focus {
            border-color: var(--wam-primary);
            background: var(--wam-white);
            box-shadow: 0 0 0 4px rgba(99, 102, 241, 0.1);
        }

        .wam-input-group input:focus ~ i {
            color: var(--wam-primary);
        }

        .wam-toggle-pw {
            position: absolute;
            right: 15px !important;
            left: auto !important;
            cursor: pointer;
            z-index: 3 !important;
        }

        .wam-submit-btn {
            width: 100%;
            padding: 15px;
            border: none;
            border-radius: 10px;
            background: linear-gradient(135deg, var(--wam-primary), var(--wam-primary-dark));
            color: var(--wam-white);
            font-size: 16px;
            font-weight: 700;
            cursor: pointer;
            display: flex;
            justify-content: center;
            align-items: center;
            gap: 10px;
            transition: all 0.4s cubic-bezier(0.23, 1, 0.32, 1);
            box-shadow: 0 4px 6px -1px rgba(99, 102, 241, 0.4);
            position: relative;
            overflow: hidden;
            margin-top: 20px;
        }

        .wam-submit-btn i {
            transition: transform 0.3s ease;
        }

        .wam-submit-btn:hover {
            transform: translateY(-3px);
            box-shadow: 0 12px 20px -5px rgba(99, 102, 241, 0.5);
        }

        .wam-submit-btn:hover i:not(.fa-spinner) {
            transform: translateX(5px);
        }

        .wam-submit-btn::after {
            content: '';
            position: absolute;
            top: 0;
            left: -100%;
            width: 100%;
            height: 100%;
            background: linear-gradient(90deg, transparent, rgba(255, 255, 255, 0.2), transparent);
            transition: 0.5s;
        }

        .wam-submit-btn:hover::after {
            left: 100%;
        }

        .wam-submit-btn:disabled {
            opacity: 0.8;
            cursor: not-allowed;
            transform: none !important;
        }

        /* Loading Spinner */
        .wam-spin {
            animation: wamSpin 1s linear infinite;
        }

        @keyframes wamSpin {
            from { transform: rotate(0deg); }
            to { transform: rotate(360deg); }
        }

        #domain-suggestions {
            display: none;
            position: absolute;
            top: 100%;
            left: 0;
            right: 0;
            background: white;
            border: 1px solid #e2e8f0;
            border-radius: 8px;
            box-shadow: 0 10px 15px -3px rgba(0, 0, 0, 0.1);
            z-index: 1000;
            max-height: 200px;
            overflow-y: auto;
            margin-top: 5px;
        }

        .suggestion-item {
            padding: 10px 15px;
            cursor: pointer;
            font-size: 14px;
            transition: background 0.2s;
        }

        .suggestion-item:hover {
            background: #f8fafc;
        }

        /* reCAPTCHA specific styling */
        .wam-recaptcha-container {
            margin: 20px 0;
            display: flex;
            justify-content: center;
        }
        
        .wam-v3-badge {
            background: #f8fafc;
            padding: 10px 15px;
            border-radius: 8px;
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 10px;
            font-size: 12px;
            color: #64748b;
            margin-top: 15px;
            border: 1px solid #e2e8f0;
        }
        .wam-v3-badge i { color: #4285f4; font-size: 14px; }

        /* Notifications style for login page */
        #notification-container {
            position: fixed !important;
            top: 30px;
            right: 30px;
            z-index: 999999;
            display: flex;
            flex-direction: column;
            gap: 15px;
            pointer-events: none;
            width: max-content;
            height: max-content;
            max-width: 400px;
            margin: 0;
            padding: 0;
        }
        .wam-notification {
            background: white;
            padding: 18px 25px;
            border-radius: 12px;
            box-shadow: 0 20px 25px -5px rgba(0, 0, 0, .1);
            display: flex;
            align-items: center;
            gap: 15px;
            min-width: 320px;
            transform: translateX(120%);
            transition: all .5s cubic-bezier(.68, -.55, .27, 1.55);
            border-left: 6px solid #e2e8f0;
            pointer-events: auto;
        }
        .wam-notification.show { transform: translateX(0); }
        .wam-notification.success { border-left-color: #10b981; }
        .wam-notification.error { border-left-color: #ef4444; }
        .wam-notification i { font-size: 20px; }
        .wam-notification.success i { color: #10b981; }
        .wam-notification.error i { color: #ef4444; }
        .notification-message { font-size: 14px; font-weight: 600; color: #1e293b; }
    </style>
</head>
<body>
    <div class="wam-form-card">
        <div class="login-logo">
            <i class="fas fa-server"></i> REPO
        </div>
        
        <form id="loginForm" method="POST">
            <input type="hidden" name="csrf_token" value="<?php echo $csrf_token; ?>">
            <input type="hidden" name="recaptcha_token" id="recaptcha_token">
            
            <div class="wam-input-group">
                <i class="fas fa-envelope"></i>
                <input type="text" name="email" id="emailInput" required autofocus placeholder=" " autocomplete="off">
                <label for="emailInput">E-mail ou Usuário</label>
                <div id="domain-suggestions"></div>
                
                <?php
                try {
                    $s_stmt = $pdo->query("SELECT setting_value FROM settings WHERE setting_key = 'login_autocomplete_domains'");
                    $domains_str = $s_stmt->fetchColumn();
                } catch (Exception $e) { $domains_str = ''; }
                $domains_list = array_values(array_filter(array_map('trim', explode(',', $domains_str))));
                ?>
            </div>

            <div class="wam-input-group">
                <i class="fas fa-lock"></i>
                <input type="password" name="password" id="passwordInput" required placeholder=" ">
                <label for="passwordInput">Sua Senha</label>
                <i class="fas fa-eye wam-toggle-pw" id="togglePassword"></i>
            </div>

            <?php if ($recaptcha_enabled && !empty($recaptcha_site_key)): ?>
                <?php if ($recaptcha_version === 'v3'): ?>
                    <div class="wam-v3-badge">
                        <i class="fab fa-google"></i>
                        <span>Protegido por reCAPTCHA v3</span>
                    </div>
                <?php else: ?>
                    <div class="wam-recaptcha-container">
                        <div class="g-recaptcha" data-sitekey="<?php echo $recaptcha_site_key; ?>"></div>
                    </div>
                <?php endif; ?>
            <?php endif; ?>

            <button type="submit" id="submitBtn" class="wam-submit-btn">
                <span id="btnText">Acessar Painel</span>
                <i id="btnIcon" class="fas fa-arrow-right"></i>
            </button>
        </form>
    </div>

    <script>
    function wamShowNotification(type, message) {
        let container = document.getElementById('notification-container');
        if (!container) {
            container = document.createElement('div');
            container.id = 'notification-container';
            document.body.appendChild(container);
        }
        
        const notification = document.createElement('div');
        notification.className = `wam-notification ${type}`;
        
        const icons = {
            success: 'fa-check-circle',
            error: 'fa-exclamation-circle'
        };
        
        notification.innerHTML = `
            <div class="notification-icon"><i class="fas ${icons[type] || 'fa-info-circle'}"></i></div>
            <div class="notification-message">${message}</div>
        `;
        container.appendChild(notification);
        
        setTimeout(() => notification.classList.add('show'), 10);
        
        setTimeout(() => { 
            notification.classList.remove('show'); 
            setTimeout(() => notification.remove(), 300);
        }, 5000);
    }

    document.addEventListener('DOMContentLoaded', function() {
        const loginForm = document.getElementById('loginForm');
        const submitBtn = document.getElementById('submitBtn');
        const btnText = document.getElementById('btnText');
        const btnIcon = document.getElementById('btnIcon');
        const emailInput = document.getElementById('emailInput');
        const suggestionsBox = document.getElementById('domain-suggestions');
        const domains = <?php echo json_encode($domains_list); ?>;

        // Check for expiration notice
        if (urlParams.get('expired') === '1') {
            setTimeout(() => wamShowNotification('warning', 'Acesso Parcial: Sua assinatura expirou. O menu estará limitado até a regularização do pagamento.'), 200);
        }

        loginForm.addEventListener('submit', async function(e) {
            e.preventDefault();
            
            // Loading state
            submitBtn.disabled = true;
            btnText.innerText = 'Processando...';
            btnIcon.className = 'fas fa-spinner wam-spin';

            const formData = new FormData(this);

            <?php if ($recaptcha_enabled && !empty($recaptcha_site_key)): ?>
                <?php if ($recaptcha_version === 'v3'): ?>
                    try {
                        const token = await grecaptcha.execute('<?php echo $recaptcha_site_key; ?>', {action: 'login'});
                        formData.set('recaptcha_token', token);
                    } catch (err) {
                        console.error('reCAPTCHA error:', err);
                    }
                <?php else: ?>
                    const v2Token = grecaptcha.getResponse();
                    if (!v2Token) {
                        wamShowNotification('error', 'Por favor, complete o reCAPTCHA.');
                        resetBtn();
                        return;
                    }
                    formData.set('recaptcha_token', v2Token);
                <?php endif; ?>
            <?php endif; ?>
            
            try {
                const response = await fetch('login.php', {
                    method: 'POST',
                    body: formData,
                    headers: { 'X-Requested-With': 'XMLHttpRequest' }
                });
                
                const result = await response.json();
                
                if (result.success) {
                    wamShowNotification('success', result.message);
                    setTimeout(() => {
                        window.location.href = 'index.php';
                    }, 1500);
                } else {
                    wamShowNotification('error', result.message);
                    resetBtn();
                    <?php if ($recaptcha_enabled && $recaptcha_version === 'v2'): ?>
                        grecaptcha.reset();
                    <?php endif; ?>
                }
            } catch (error) {
                console.error('Login error:', error);
                wamShowNotification('error', 'Erro ao processar login. Tente novamente.');
                resetBtn();
            }
        });

        function resetBtn() {
            submitBtn.disabled = false;
            btnText.innerText = 'Acessar Painel';
            btnIcon.className = 'fas fa-arrow-right';
        }

        // Email suggestions logic
        emailInput.addEventListener('input', function() {
            const value = this.value;
            const atIndex = value.indexOf('@');
            if (atIndex !== -1) {
                const prefix = value.substring(0, atIndex);
                const domainPart = value.substring(atIndex);
                if (domains.length > 0) {
                    const filtered = domains.filter(d => {
                        const dFull = d.startsWith('@') ? d : '@' + d;
                        return dFull.toLowerCase().startsWith(domainPart.toLowerCase());
                    });
                    if (filtered.length > 0) {
                        suggestionsBox.innerHTML = '';
                        filtered.forEach(d => {
                            const dFull = d.startsWith('@') ? d : '@' + d;
                            const div = document.createElement('div');
                            div.className = 'suggestion-item';
                            div.innerHTML = `<span style="color: #64748b;">${prefix}</span><strong>${dFull}</strong>`;
                            div.addEventListener('click', function() {
                                emailInput.value = prefix + dFull;
                                suggestionsBox.style.display = 'none';
                                emailInput.focus();
                                emailInput.dispatchEvent(new Event('input'));
                            });
                            suggestionsBox.appendChild(div);
                        });
                        suggestionsBox.style.display = 'block';
                    } else {
                        suggestionsBox.style.display = 'none';
                    }
                }
            } else {
                suggestionsBox.style.display = 'none';
            }
        });

        document.addEventListener('click', function(e) {
            if (!emailInput.contains(e.target) && !suggestionsBox.contains(e.target)) {
                suggestionsBox.style.display = 'none';
            }
        });

        // Toggle Password Visibility
        const togglePassword = document.getElementById('togglePassword');
        const passwordInput = document.getElementById('passwordInput');

        togglePassword.addEventListener('click', function() {
            const type = passwordInput.getAttribute('type') === 'password' ? 'text' : 'password';
            passwordInput.setAttribute('type', type);
            
            // Toggle icon
            this.classList.toggle('fa-eye');
            this.classList.toggle('fa-eye-slash');
        });
    });
    </script>
</body>
</html>
