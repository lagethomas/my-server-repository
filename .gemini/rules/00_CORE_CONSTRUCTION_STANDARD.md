# 🏛️ Core System: Master Blueprint (Single Tenant)

> Este é o documento mestre de diretrizes técnicas e estéticas do **System-Core**. Ele consolida as regras de arquitetura, segurança e interface, servindo como ponto de entrada para todas as normas específicas do sistema.

---

## 📚 Índice de Regras Especializadas

Para implementações específicas, consulte as regras detalhadas abaixo:

1.  **[Core Construction](00_CORE_CONSTRUCTION_STANDARD.md)**: Princípios fundamentais, arquitetura backend e segurança (Este arquivo).
2.  **[PHP Developer Standard](01_PHP_DEVELOPER_STANDARD.md)**: Padrões de código PHP, AJAX-First e estrutura de pastas.
3.  **[Tables & Pagination](02_TABLES_PAGINATION_STANDARD.md)**: Padrão para listagens, ordenação e paginação.
4.  **[Autocomplete & Search](03_AUTOCOMPLETE_STANDARD.md)**: Implementação de campos de busca em tempo real.
5.  **[Card Animations](04_CARD_ANIMATIONS_STANDARD.md)**: Micro-interações e animações de entrada (Animate-Up).
6.  **[Popups & Modals](05_POPUPS_STANDARD.md)**: Padrão para janelas modais dinâmicas.
7.  **[Login & Forms](06_LOGIN_FORM_STANDARD.md)**: Padrões para formulários de login e autenticação.
8.  **[Evolution API](07_EVOLUTION_API_STANDARD.md)**: Integração com APIs de mensageria.

---

## 1. Princípios Fundamentais (Os 3 Pilares)

1.  **AJAX-First & Zero Refresh**: Nenhuma ação de escrita (Create, Update, Delete) deve recarregar a página. Feedback instantâneo é obrigatório.
2.  **Modern Premium Aesthetics**: Uso obrigatório de Design Tokens, Glassmorphism e micro-animações.
3.  **Component Architecture**: Uso obrigatório de componentes reutilizáveis (`page_header`, `stat_card`) para garantir consistência estrutural.

---

## 2. Checklist de Entrega (Definição de Pronto)

Antes de considerar uma tarefa concluída, valide:
1. [ ] **Arquitetura**: O código é `strict_types=1` e CRUD é 100% AJAX?
2. [ ] **Segurança**: Há validação de permissões e token CSRF?
3. [ ] **Layout Master**: O cabeçalho utiliza o componente `page_header` com ações alinhadas à direita?
4. [ ] **Design**: Foram usados apenas Design Tokens (variáveis CSS)?
5. [ ] **Componentes**: Seguiu as regras específicas de [Tabelas](02_TABLES_PAGINATION_STANDARD.md), [Autocomplete](03_AUTOCOMPLETE_STANDARD.md) e [Popups](05_POPUPS_STANDARD.md)?
6. [ ] **UX**: As animações de entrada [Animate-Up](04_CARD_ANIMATIONS_STANDARD.md) foram aplicadas?
7. [ ] **Logs**: A ação gera entrada na auditoria do sistema via `\Logger`?

---
*Assinado: System-Core Engineering Team*


