(function () {
    const form = document.getElementById('loginForm');
    const toggle = document.getElementById('togglePassword');
    const password = document.getElementById('password');
    const btnLogin = document.getElementById('btnLogin');
    const tokenInput = document.getElementById('recaptcha_token');

    if (toggle && password) {
        toggle.addEventListener('click', function () {
            const isPassword = password.type === 'password';
            password.type = isPassword ? 'text' : 'password';
            const icon = toggle.querySelector('i');
            if (icon) {
                icon.className = isPassword ? 'fas fa-eye-slash' : 'fas fa-eye';
            }
        });
    }

    async function maybeGenerateRecaptchaV3() {
        if (!window.AUTH_RECAPTCHA || !window.AUTH_RECAPTCHA.enabled) {
            return true;
        }

        if (window.AUTH_RECAPTCHA.version !== 'v3') {
            return true;
        }

        if (typeof grecaptcha === 'undefined' || !window.AUTH_RECAPTCHA.siteKey) {
            window.showError('reCAPTCHA não inicializado.');
            return false;
        }

        try {
            const token = await grecaptcha.execute(window.AUTH_RECAPTCHA.siteKey, { action: 'login' });
            if (tokenInput) {
                tokenInput.value = token;
            }
            return true;
        } catch (e) {
            window.showError('Falha ao validar reCAPTCHA.');
            return false;
        }
    }

    if (!form) {
        return;
    }

    form.addEventListener('submit', async function (event) {
        event.preventDefault();

        const canContinue = await maybeGenerateRecaptchaV3();
        if (!canContinue) {
            return;
        }

        btnLogin.disabled = true;

        const originalHtml = btnLogin.innerHTML;
        btnLogin.innerHTML = '<i class="fas fa-spinner fa-spin"></i><span class="btn-label">Autenticando...</span>';

        try {
            const response = await fetch(form.action, {
                method: 'POST',
                headers: {
                    'X-Requested-With': 'XMLHttpRequest'
                },
                body: new FormData(form)
            });

            const data = await response.json();

            if (!response.ok || !data.success) {
                window.showError(data.message || 'Não foi possível autenticar.');
                return;
            }

            window.showSuccess(data.message || 'Login realizado com sucesso.');
            setTimeout(function () {
                window.location.href = data.redirect || 'index.php';
            }, 800);
         } catch (error) {
             window.showError('Erro de conexão ao autenticar.');
         } finally {
             btnLogin.disabled = false;
             btnLogin.innerHTML = originalHtml;
         }
     });
 })();
