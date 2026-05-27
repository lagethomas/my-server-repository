# 🔍 Autocomplete & Search Standard

Este padrão define a implementação de campos de busca com sugestões em tempo real (autocomplete), garantindo uma experiência fluida e integrada ao design "Modern Premium".

## 1. Estrutura Visual (Frontend)

O campo de autocomplete deve sempre utilizar **Floating Labels** e um portal de sugestões absoluto para evitar quebras de layout.

### 1.1 HTML Básico (Seleção Simples ou Múltipla)
```html
<div class="floating-group full">
    <!-- Container para Badges (Opcional: Apenas para seleção múltipla) -->
    <div id="search-results-badges" class="flex flex-wrap gap-2 mb-3"></div>
    
    <div class="relative">
        <input type="text" 
               class="form-control" 
               id="autocomplete-input" 
               placeholder=" " 
               autocomplete="off"
               oninput="UI.handleAutocomplete(this, 'results-portal', 'results-hidden-storage')">
        <label class="floating-label">Buscar [Entidade] (Nome, CPF ou Email)</label>
        
        <!-- Portal de Sugestões: Deve ser absoluto e ter z-index alto -->
        <div id="results-portal" class="search-suggestions-portal d-none"></div>
    </div>
    
    <!-- Inputs ocultos para armazenar os IDs selecionados -->
    <div id="results-hidden-storage"></div>
</div>
```

## 2. Comportamento JavaScript (Core)

A lógica deve ser assíncrona (AJAX) e possuir um pequeno delay (debounce) para evitar excesso de requisições.

### 2.1 Funções Recomendadas
```javascript
UI.handleAutocomplete = function(input, portalId, storageId) {
    const query = input.value;
    const portal = document.getElementById(portalId);
    
    if (query.length < 3) {
        portal.classList.add('d-none');
        return;
    }

    // Debounce manual ou via Helper
    clearTimeout(input.searchTimer);
    input.searchTimer = setTimeout(async () => {
        const response = await fetch(`${SITE_URL}/api/search?q=${query}`);
        const data = await response.json();
        
        if (data.length > 0) {
            portal.innerHTML = data.map(item => `
                <div class="suggestion-item" onclick="UI.selectItem('${item.id}', '${item.name}', '${storageId}', '${portalId}')">
                    <div class="item-info">
                        <strong>${item.name}</strong>
                        <span>${item.detail}</span>
                    </div>
                    <i data-lucide="plus" class="icon-sm"></i>
                </div>
            `).join('');
            portal.classList.remove('d-none');
            lucide.createIcons();
        } else {
            portal.classList.add('d-none');
        }
    }, 300);
};
```

## 3. Padrão de Design (CSS)

As sugestões devem seguir o estilo **Glassmorphism** e possuir feedback visual ao passar o mouse.

- **Portal**: `.search-suggestions-portal` (Absolute, Width 100%, Max-height com scroll).
- **Item**: `.suggestion-item` (Flexbox, Padding equilibrado, Transition no hover).
- **Badges**: Use o componente `.badge-premium` com botão de remoção para seleções múltiplas.

## 4. Regras de Backend (Controller/Repository)

1.  **Segurança**: Sempre sanitize a query de entrada.
2.  **Performance**: Limite os resultados a no máximo 10 itens (`LIMIT 10`).
3.  **Flexibilidade**: Busque em múltiplos campos usando `OR` (ex: Nome OR Email OR Documento).
4.  **Resposta**: Retorne sempre um JSON estruturado: `[{id: 1, name: "João", detail: "joao@email.com"}]`.

---
*Referência: 00_CORE_CONSTRUCTION_STANDARD.md*
