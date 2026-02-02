<?php
require_once 'includes/db.php';
require_once 'includes/auth.php';
require_once 'includes/csrf.php';

if (Auth::isLoggedIn()) {
    header('Location: index.php');
    exit;
}

$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $csrf_token = $_POST['csrf_token'] ?? '';
    if (!CSRF::verifyToken($csrf_token)) {
        die('Erro de segurança: Token CSRF inválido.');
    }

    $login_identity = $_POST['email'] ?? ''; // Can be email or username
    $password = $_POST['password'] ?? '';

    if ($login_identity && $password) {
        $stmt = $pdo->prepare('SELECT * FROM users WHERE email = ? OR username = ?');
        $stmt->execute([$login_identity, $login_identity]);
        $user = $stmt->fetch();

        if ($user && password_verify($password, $user['password'])) {
            session_regenerate_id(true);
            Auth::login($user);
            header('Location: index.php');
            exit;
        } else {
            $error = 'Credenciais inválidas.';
        }
    } else {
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
    <style>
        body {
            background: linear-gradient(135deg, #0f172a 0%, #1e293b 100%);
            display: flex;
            align-items: center;
            justify-content: center;
            height: 100vh;
        }
        .login-box {
            background: white;
            padding: 40px;
            border-radius: 16px;
            box-shadow: 0 25px 50px -12px rgba(0, 0, 0, 0.5);
            width: 100%;
            max-width: 400px;
        }
        .login-logo {
            text-align: center;
            font-size: 32px;
            font-weight: 800;
            color: var(--primary);
            margin-bottom: 30px;
            letter-spacing: -1px;
        }
        .login-logo i { margin-right: 10px; }
        .wam-input-group label { color: #64748b; font-size: 13px; margin-bottom: 5px; }
    </style>
</head>
<body>
    <div class="login-box">
        <div class="login-logo">
            <i class="fas fa-server"></i> REPO
        </div>
        
        <?php if ($error): ?>
            <div style="background: #fef2f2; color: #ef4444; padding: 12px; border-radius: 8px; font-size: 14px; margin-bottom: 20px; border: 1px solid #fee2e2; text-align: center;">
                <?php echo $error; ?>
            </div>
        <?php endif; ?>

        <form method="POST">
            <input type="hidden" name="csrf_token" value="<?php echo $csrf_token; ?>">
            
            <div class="wam-input-group" style="position: relative;">
                <label>E-mail ou Usuário</label>
                <input type="text" name="email" id="emailInput" required autofocus placeholder="email@exemplo.com ou usuario" autocomplete="off">
                <div id="domain-suggestions" style="display: none; position: absolute; top: 100%; left: 0; right: 0; background: white; border: 1px solid #e2e8f0; border-radius: 8px; box-shadow: 0 4px 12px rgba(0,0,0,0.1); z-index: 1000; max-height: 200px; overflow-y: auto; margin-top: 5px;"></div>
                
                <?php
                try {
                    $s_stmt = $pdo->query("SELECT setting_value FROM settings WHERE setting_key = 'login_autocomplete_domains'");
                    $domains_str = $s_stmt->fetchColumn();
                } catch (Exception $e) { $domains_str = ''; }
                $domains_json = json_encode(array_values(array_filter(array_map('trim', explode(',', $domains_str)))));
                ?>
                <script>
                document.addEventListener('DOMContentLoaded', function() {
                    const emailInput = document.getElementById('emailInput');
                    const suggestionsBox = document.getElementById('domain-suggestions');
                    const domains = <?php echo $domains_json; ?>;

                    emailInput.addEventListener('input', function() {
                        const value = this.value;
                        const atIndex = value.indexOf('@');

                        if (atIndex !== -1) {
                            const prefix = value.substring(0, atIndex);
                            const domainPart = value.substring(atIndex); // includes @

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
                                        div.style.padding = '10px 15px';
                                        div.style.cursor = 'pointer';
                                        div.style.fontSize = '14px';
                                        div.innerHTML = `<span style="color: #64748b;">${prefix}</span><strong>${dFull}</strong>`;
                                        div.addEventListener('click', function() {
                                            emailInput.value = prefix + dFull;
                                            suggestionsBox.style.display = 'none';
                                            emailInput.focus();
                                        });
                                        div.addEventListener('mouseenter', () => div.style.background = '#f8fafc');
                                        div.addEventListener('mouseleave', () => div.style.background = 'white');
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
                });
                </script>
            </div>

            <div class="wam-input-group">
                <label>Sua Senha</label>
                <input type="password" name="password" required placeholder="••••••••">
            </div>

            <button type="submit" class="wam-submit-btn w-100 mt-2">
                Acessar Painel <i class="fas fa-arrow-right ml-1"></i>
            </button>
        </form>
    </div>
</body>
</html>
