# Padrão de Construção: Formulário de Login Premium

> [!IMPORTANT]
> Esta regra é uma extensão do [00_CORE_CONSTRUCTION_STANDARD.md](00_CORE_CONSTRUCTION_STANDARD.md). Siga sempre o Master Blueprint como prioridade absoluta.

## 1. Estrutura Base do Layout (HTML)

O formulário de login deve ser envolvido em um wrapper que ocupa toda a tela, com um fundo de imagem e um overlay de gradiente.

```html
<body class="auth-wrapper">
    <!-- Imagem de Fundo Opcional -->
    <img src="URL_DA_IMAGEM" class="auth-bg-img" alt="Background">
    
    <!-- Overlay para garantir legibilidade -->
    <div class="auth-overlay"></div>

    <!-- Card de Login -->
    <div class="auth-card glassmorphism">
        <div class="auth-header">
            <div class="auth-logo-box">
                <!-- Logo ou Ícone Lucide -->
                <i data-lucide="shield-check" class="icon-lg"></i>
            </div>
            <h2 class="auth-title">NOME_DO_SISTEMA</h2>
            <p class="auth-subtitle">Bem-vindo(a)! Identifique-se para acessar.</p>
        </div>

        <form method="POST" action="/login" id="loginForm" class="auth-form">
            <!-- Floating Group: Usuário -->
            <div class="floating-group">
                <input type="text" name="username" class="form-control" placeholder=" " required autofocus>
                <label class="floating-label">Usuário de Acesso</label>
            </div>

            <!-- Floating Group: Senha com Toggle -->
            <div class="floating-group mt-4">
                <div class="password-toggle-wrapper">
                    <input type="password" name="password" id="password" class="form-control" placeholder=" " required>
                    <label class="floating-label">Sua Senha</label>
                    <div class="floating-actions">
                        <button type="button" class="btn-password-toggle" onclick="UI.togglePassword(this, 'password')">
                            <i data-lucide="eye"></i>
                        </button>
                    </div>
                </div>
            </div>

            <!-- Botão de Ação -->
            <button type="submit" class="btn-primary btn-block btn-auth-submit" id="btnLogin">
                <span class="btn-text">ACESSAR PAINEL</span>
                <i data-lucide="arrow-right" class="icon-sm"></i>
            </button>
        </form>
    </div>
</body>
```

## 2. Especificações de Estilo (CSS)

As classes abaixo devem ser implementadas para atingir o visual premium e o efeito de desfoque (Glassmorphism).

### 2.1 Glassmorphism e Card
```css
.glassmorphism {
    background: rgba(15, 17, 21, 0.45) !important;
    backdrop-filter: blur(12px) saturate(180%);
    -webkit-backdrop-filter: blur(12px) saturate(180%);
    border: 1px solid rgba(255, 255, 255, 0.1) !important;
    box-shadow: 0 8px 32px 0 rgba(0, 0, 0, 0.37);
}

.auth-card {
    width: 100%;
    max-width: 420px;
    padding: 45px;
    border-radius: 24px;
    position: relative;
    z-index: 10;
}
```

### 2.2 Floating Labels (Obrigatório)
O input deve possuir `placeholder=" "` para que o estado `:placeholder-shown` funcione corretamente.
```css
.floating-group {
    position: relative;
    margin-bottom: 25px;
}

.floating-label {
    position: absolute;
    top: 50%;
    left: 15px;
    transform: translateY(-50%);
    color: var(--text-muted);
    transition: all 0.2s ease;
    pointer-events: none;
    font-size: 14px;
}

.form-control:focus ~ .floating-label,
.form-control:not(:placeholder-shown) ~ .floating-label {
    top: 0;
    font-size: 11px;
    color: var(--primary);
    background: var(--bg-card); /* Cobre a borda do input */
    padding: 0 5px;
}
```

### 2.3 Cores e Tipografia
- **Título**: `var(--primary)`, `font-weight: 800`, `font-size: 24px`.
- **Botão Principal**: `.btn-primary` com gradiente ou cor sólida do tema, `font-weight: 700`, `letter-spacing: 1px`.
- **Background Overlay**: Gradiente radial do centro (claro) para as bordas (escuro).

## 3. Comportamento e Scripts (JS)

### 3.1 Toggle de Senha
Utilize o utilitário `UI.togglePassword` para alternar a visibilidade da senha.
```javascript
UI.togglePassword = function(btn, inputId) {
    const input = document.getElementById(inputId);
    const icon = btn.querySelector('i');
    if (input.type === 'password') {
        input.type = 'text';
        icon.setAttribute('data-lucide', 'eye-off');
    } else {
        input.type = 'password';
        icon.setAttribute('data-lucide', 'eye');
    }
    lucide.createIcons();
};
```

### 3.2 Feedback de Carregamento
Ao submeter o formulário, o botão deve entrar em estado de loading.
```javascript
document.getElementById('loginForm').addEventListener('submit', function(e) {
    const btn = document.getElementById('btnLogin');
    btn.disabled = true;
    btn.innerHTML = '<i data-lucide="loader-2" class="animate-spin icon-sm"></i> Autenticando...';
    lucide.createIcons();
});
```

## 4. Checklist de Qualidade
- [ ] O card possui o efeito de desfoque (`backdrop-filter`).
- [ ] Os ícones são Lucide e escalonados (`icon-sm`, `icon-lg`).
- [ ] O input de senha possui o botão de alternar visibilidade.
- [ ] O título e o botão utilizam as variáveis de cor do tema (`--primary`).
- [ ] A animação de `spin` é aplicada ao ícone de carregamento no login.