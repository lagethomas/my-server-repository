# 🎨 UI/UX & Design Standard: Modern Premium Aesthetics

> Este documento detalha os padrões de interface e design do **System-Core**. Toda a camada visual deve ser coesa, luxuosa e responsiva.

---

## 1. Arquitetura CSS e Design Tokens

> [!CAUTION]
> **PROIBIÇÃO DE VALORES HARDCODED**:
> 1. Proibido estilos inline (`style="..."`) ou tags `<style>` nas views.
> 2. Proibido cores hexadecimais, RGB ou nomes de cores nos arquivos CSS de componentes/módulos.
> 3. Tudo deve usar **Design Tokens** (Variáveis CSS) do `style.css`.

### 1.1 Hierarquia de Estilos
1. **Tokens Core (`style.css`)**: Definição de cores semânticas (`--primary`, `--success`, etc).
2. **Componentes Globais (`assets/css/components/`)**: Elementos reutilizáveis (botões, cards, inputs).
3. **Módulos Específicos (`assets/css/modules/`)**: Layout e posicionamento único.

---

## 2. Componentes e Formulários Premium

### 2.1 Floating Labels e Inputs
Obrigatório para todos os forms. O input deve ter `placeholder=" "` e a label vir **APÓS** o input.
```html
<div class="floating-group">
    <input type="text" name="nome" class="form-control" placeholder=" " required>
    <label class="floating-label">Nome Completo</label>
</div>
```

### 2.2 Modais e Edição Inline
- **Modais**: Devem ter `.modal-footer` fixa para botões de ação.
- **Edição Inline**: Preferencial para listagens rápidas para evitar refresh.

---

## 3. Escalas e Tipografia
- **Textos**: 14px (Corpo), 12px (Muted/Small).
- **Títulos**: 24px (H2), 18px (H3).
- **Ícones**: Lucide (16px padrão).
- **Bordas**: 20px-24px para cards; 12px para controles.

---

## 4. Micro-interações e Animações

### 4.1 Animações de Entrada (Entrance)
Todo `.card` principal de um módulo deve possuir uma animação de entrada suave para reforçar a estética premium.
- **Efeito**: Fade-in com deslocamento vertical positivo (de baixo para cima).
- **CSS Standard**:
```css
.card {
    animation: fadeInUp 0.5s ease backwards;
}

@keyframes fadeInUp {
    0% { opacity: 0; transform: translateY(20px); }
    100% { opacity: 1; transform: translateY(0); }
}
```

---

## 5. Feedback e JS
- **Feedback**: Toasts via `window.notify()` e confirmações via `window.confirmAction()`.
- **AJAX Success**: Após sucesso, atualize o DOM ou dispare eventos, evite o reload global da página.
- **Re-init**: Execute `lucide.createIcons()` e `UI.initMasks()` após injeções dinâmicas de HTML.

---
*Nota: A estética deve ser sempre "Modern Premium". Consulte o [00_CORE_CONSTRUCTION_STANDARD.md](00_CORE_CONSTRUCTION_STANDARD.md) para os princípios fundamentais.*
