# Sidebar Dropdown & Submenu Standard

Este documento especifica o padrão para criação de menus suspensos (dropdowns) na barra lateral, garantindo consistência visual, animações suaves e indicação clara do estado ativo.

## 1. Estrutura HTML (Blade/PHP)

O menu deve ser estruturado usando uma lista (`<ul>`) onde o item pai contém o link de gatilho e uma lista secundária para o submenu.

```html
<!-- Exemplo de item com Submenu -->
<li class="<?= $is_active_parent ? 'active submenu-open' : '' ?>">
    <a href="javascript:void(0)" class="has-submenu" onclick="this.parentElement.classList.toggle('submenu-open')">
        <i data-lucide="icon-name"></i> 
        <span>Nome do Menu</span>
        <i data-lucide="chevron-down" class="submenu-arrow"></i>
    </a>
    <ul class="submenu">
        <li class="<?= $current_page === 'subpage-1' ? 'active' : '' ?>">
            <a href="/app/module/subpage-1">Subitem 1</a>
        </li>
        <li class="<?= $current_page === 'subpage-2' ? 'active' : '' ?>">
            <a href="/app/module/subpage-2">Subitem 2</a>
        </li>
    </ul>
</li>
```

## 2. Lógica de Ativação (CSS)

### 2.1. O Indicador "Dot" (Ponto)
Quando um subitem está ativo, ele deve exibir um pequeno ponto (`dot`) à esquerda do texto para diferenciá-lo do menu pai (que usa uma barra lateral).

```css
/* Localização do Dot no Submenu Ativo */
.sidebar-nav ul .submenu li.active::after {
    content: '';
    position: absolute;
    left: 28px;                  /* Alinhamento horizontal */
    top: 50%;                    /* Centralização vertical */
    transform: translateY(-50%);
    width: 4px;                  /* Tamanho do ponto */
    height: 4px;
    background: var(--primary);  /* Cor base do sistema */
    border-radius: 50%;          /* Torna circular */
}
```

### 2.2. Animação de Abertura
A abertura do submenu deve ser suave, utilizando `max-height` e `transition`.

```css
.sidebar-nav ul .submenu {
    list-style: none;
    padding: 0;
    max-height: 0;
    overflow: hidden;
    transition: all 0.4s cubic-bezier(0.4, 0, 0.2, 1);
    background: rgba(0, 0, 0, 0.1); /* Fundo levemente escurecido */
}

.sidebar-nav ul li.submenu-open .submenu {
    max-height: 500px; /* Valor alto o suficiente para o conteúdo */
    padding: 4px 0;
}
```

## 3. Comportamento Esperado

1.  **Interação**: Ao clicar no menu pai, a classe `.submenu-open` deve ser alternada (toggle) via JavaScript/Inline.
2.  **Persistência**: Se o usuário estiver em uma subpágina, o menu pai correspondente deve nascer com a classe `.submenu-open` e `.active` via backend.
3.  **Hierarquia Visual**:
    *   **Menu Pai Ativo**: Barra vertical de 4px à esquerda.
    *   **Submenu Ativo**: Ponto circular de 4px à esquerda e texto com `font-weight: 700`.
    *   **Seta**: O ícone `chevron-down` deve rotacionar 180 graus quando o menu estiver aberto.

## 4. Cores e Tokens
Sempre utilize as variáveis CSS globais:
*   `var(--primary)`: Para o ponto e estados ativos.
*   `var(--text-muted)`: Para itens inativos do submenu.
*   `rgba(var(--primary-rgb), 0.1)`: Para o background do item pai quando ativo.
