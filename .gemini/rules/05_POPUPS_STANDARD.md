# 🪟 Padrão de Popups e Modais

Este padrão define a criação e manipulação de janelas modais (popups) no sistema, utilizando a biblioteca core `UI.js` e o estilo `popups.css`.

## 1. Chamada do Modal (JavaScript)

Os modais não devem estar fixos no HTML da página. Eles são gerados dinamicamente via JavaScript para garantir leveza e reuso.

```javascript
UI.showModal(
    'Título do Modal', 
    htmlContent, 
    'md' // Tamanhos: 'sm', 'md', 'lg', 'xl', 'full'
);
```

## 2. Estrutura de Conteúdo (HTML)

O conteúdo enviado para o modal deve seguir uma estrutura que permita o scroll no corpo e mantenha o rodapé fixo.

### 2.1 Formulário em Modal (Padrão CRUD)
```html
<form id="form-modulo" action="/api/save" method="POST" class="ajax-form">
    <!-- Body do Modal (Onde ocorre o scroll) -->
    <div class="modal-body">
        <div class="form-grid-2">
            <!-- Floating Labels aqui -->
        </div>
    </div>

    <!-- Footer Fixo (Obrigatório para ações) -->
    <div class="modal-footer">
        <button type="button" class="btn-secondary" onclick="UI.closeModal()">
            Cancelar
        </button>
        <button type="submit" class="btn-primary">
            <i data-lucide="save"></i> Salvar Alterações
        </button>
    </div>
</form>
```

## 3. Tamanhos e Dimensões

- **`sm` (Small)**: 400px - Ideal para confirmações simples ou inputs únicos.
- **`md` (Medium)**: 600px - Padrão para a maioria dos formulários.
- **`lg` (Large)**: 800px - Para formulários complexos ou grids pequenos.
- **`xl` (Extra Large)**: 1140px - Para listagens internas ou dashboards detalhados.
- **`full`**: Tela cheia com margens reduzidas.

## 4. Comportamento e UX

1.  **Fechamento**: Modais podem ser fechados clicando no `x`, no overlay (opcional) ou via `UI.closeModal()`.
2.  **Foco**: Ao abrir, o primeiro input do formulário deve receber foco automaticamente.
3.  **Ícones**: Sempre utilize Lucide Icons nos títulos e botões de ação.
4.  **Feedback**: Após o sucesso de um formulário AJAX dentro do modal, o modal deve ser fechado automaticamente ANTES do reload/notificação.

## 5. CSS e Estilização (`popups.css`)

- **Glassmorphism**: O container do modal utiliza `.glass-modal`.
- **Animação**: Entrada suave via `scale` e `opacity`.
- **Footer**: A classe `.modal-footer` possui uma borda superior sutil e background translúcido.

---
*Referência: 00_CORE_CONSTRUCTION_STANDARD.md*
