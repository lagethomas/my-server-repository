# ✨ Padrão de Animações e Entrada (Cards)

O sistema utiliza micro-interações e animações de entrada para criar um efeito "premium" e dinâmico. O padrão principal é o **animate-up staggered entrance**.

## 1. Animação de Entrada (.animate-up)

Todos os cards de estatísticas, containers de módulos e tabelas principais devem entrar com um leve movimento ascendente e fade-in.

### 1.1 Classes CSS
- `.animate-up`: Classe base que ativa a animação.
- `.staggered-[N]`: (Opcional) Classes de atraso para efeito cascata.

### 1.2 Exemplo de Implementação (HTML)
```html
<div class="card animate-up">
    <!-- Conteúdo do Card -->
</div>

<!-- Grid com Efeito Cascata (Staggered) -->
<div class="stats-grid">
    <div class="card animate-up" style="--delay: 0.1s"> ... </div>
    <div class="card animate-up" style="--delay: 0.2s"> ... </div>
    <div class="card animate-up" style="--delay: 0.3s"> ... </div>
</div>
```

## 2. Definição no CSS (utilities.css)

A animação deve ser suave e usar curvas de Bezier modernas.

```css
@keyframes fadeInUp {
    from {
        opacity: 0;
        transform: translateY(20px);
    }
    to {
        opacity: 1;
        transform: translateY(0);
    }
}

.animate-up {
    animation: fadeInUp 0.6s cubic-bezier(0.16, 1, 0.3, 1) forwards;
    opacity: 0; /* Começa invisível */
    animation-delay: var(--delay, 0s);
}
```

## 3. Micro-interações (Hover)

Cards interativos (links ou botões) devem ter um feedback visual ao passar o mouse.

- **Escala**: `transform: translateY(-4px) scale(1.01);`
- **Sombra**: `box-shadow: var(--card-hover-shadow);`
- **Transição**: `transition: all 0.3s ease;`

## 4. Quando usar?

1.  **Dashboards**: Em todos os cards de resumo e KPIs.
2.  **Módulos**: No container principal ao carregar a página.
3.  **Modais**: A entrada do modal deve ser distinta, mas seguir a suavidade do sistema.
4.  **Listagens**: Linhas de tabela podem ter entrada staggered se a performance permitir.

---
*Referência: 00_CORE_CONSTRUCTION_STANDARD.md*
