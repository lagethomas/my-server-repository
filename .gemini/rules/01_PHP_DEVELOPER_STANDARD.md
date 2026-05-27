# Regras de Construção de Módulos e Sistemas (Sistemática Core)

> [!IMPORTANT]
> Esta regra detalha a implementação técnica do [00_CORE_CONSTRUCTION_STANDARD.md](00_CORE_CONSTRUCTION_STANDARD.md). Em caso de divergência, o Master Blueprint prevalece.

## 1. Arquitetura e Padrões de Código
- **Strict Mode**: Todo arquivo PHP deve começar com `declare(strict_types=1);`.
- **Tipagem**: Tipagem obrigatória em todos os argumentos de funções/métodos e retornos.
- **AJAX-First**: 100% das ações de CRUD devem ser via AJAX/Fetch API. É proibido o refresh de página para salvar, editar ou excluir.
- **Estrutura de Pastas**:
  - `src/Modules/{Modulo}/Controllers/`: Classes estendendo `App\Core\Controller`.
  - `src/Modules/{Modulo}/Views/`: Arquivos PHP de visualização.
  - `includes/repositories/`: Abstração de dados global (Repositórios).
- **Versionamento**: Use semver and avoid asset caching with `App\Core\Controller::asset()`.
- **Timing & Feedback**: Após ações AJAX bem-sucedidas que exibem toasts, use SEMPRE um delay padrão de 3000ms para reload.
  Exemplo: `setTimeout(() => window.location.reload(), 3000);`
- **Migrações**: Todas as migrações de tabela **DEVEM** ser adicionadas ao arquivo `/public/migration/migrar.php`. Adicione um novo item ao array `$migrations` seguindo o padrão:
  ```php
  $migrations = [
      N => [
          'title' => 'Descrição da migração',
          'force_check' => "SHOW COLUMNS FROM tabela LIKE 'coluna'",
          'sql' => [
              "ALTER TABLE tabela ...",
              "ALTER TABLE tabela ..."
          ]
      ],
  ];
  ```

## 2. Segurança (Pilar Fundamental)
- **SQL**: Uso EXCLUSIVO de PDO with Prepared Statements. Jamais interpole variáveis diretamente em strings SQL.
- **XSS**: Use `htmlspecialchars()` ou helpers equivalentes em todas as saídas HTML.
- **CSRF**: Tokens CSRF são obrigatórios em todos os formulários e requisições que alterem dados. O sistema possui um interceptor JS que injeta o token automaticamente.
- **Criptografia**: 
  - Senhas: Use sempre `PASSWORD_ARGON2ID`.
  - Dados sensíveis: AES-256.
- **Logs**: Registre ações críticas via `\Logger::log('acao', 'mensagem')`, respeitando a flag `security_enable_logs`.

### 2.1 Controle de Acesso e Proibição de Ações
- **Visibilidade e Estado (Frontend)**: Todo botão ou ação que for proibida para o perfil do usuário atual (baseado em permissões ou regras de negócio) **DEVE** ser desabilitado visualmente. O botão deve receber o atributo `disabled`, opacidade reduzida e o cursor `no-drop`. 
- **Validação Cruzada (Backend)**: É **OBRIGATÓRIO** replicar todas as validações de permissão no Backend (Controllers). A desabilitação visual no Frontend serve apenas para UX; a segurança real deve ser garantida no servidor, impedindo o processamento caso o usuário manipule o script ou envie requisições manuais.

### 2.2 Auditoria de Módulos e Logs Globais
- **Registro de Submits**: Toda ação de submit (inclusão, alteração ou exclusão) de módulos existentes ou novos módulos **DEVE** registrar entradas nos Logs Globais para auditoria completa. É proibido qualquer operação crítica que não gere log.
- **Logs de Auditoria**: Utilize `\Logger::log('modulo_action', 'detalhes_completos')` para registrar todas as operações, incluindo:
  - Módulo afetado
  - Usuário que realizou a ação
  - Timestamp preciso
  - Dados modificados (em formato JSON para rastreabilidade)
  - Resultado da operação (sucesso/falha)
- **Auditoria Obrigatória**: Todas as requisições de submit passam pelo interceptor global que valida e registra automaticamente no sistema de Logs Globais antes de qualquer processamento.

## 3. Gestão de Mídias e Imagens
- **Formato**: Conversão automática obrigatória para **WebP**.
- **Otimização**: Exclua o arquivo original após a conversão para WebP.
- **Limpeza**: Ao excluir um registro ou substituir uma imagem, o arquivo físico anterior **DEVE** ser removido do servidor imediatamente.

## 4. UI/UX Premium & CSS Architecture

> [!CAUTION]
> **PROIBIÇÃO DE VALORES HARDCODED E ESTILOS AD-HOC**:
> 1. É terminantemente PROIBIDO o uso de estilos inline (`style="..."`) ou tags `<style>` nas views.
> 2. É terminantemente PROIBIDO o uso de cores hexadecimais (`#FFF`), RGB ou nomes de cores (ex: `red`) dentro dos arquivos CSS de **Componentes** ou **Módulos**. 
> 3. Todo e qualquer valor de cor, espaçamento ou borda **DEVE** utilizar os **Design Tokens** (Variáveis CSS) definidos no `style.css`.

### 4.1 Arquitetura CSS e Design Tokens
A arquitetura é dividida em três níveis. A falha em seguir esta hierarquia resultará em rejeição do código:

1. **Tokens Core (`style.css`)**: Único local onde valores hexadecimais são definidos no `:root`. Define cores semânticas, raios de borda e transições.
2. **Componentes Globais (`assets/css/components/`)**: **OBRIGATÓRIO** para qualquer elemento de UI reutilizável. Se você criar um novo tipo de elemento (ex: um novo estilo de lista, widget ou controle), você **DEVE** criar um arquivo `.css` específico nesta pasta. NUNCA defina estilos de componentes dentro de arquivos de módulos.
3. **Módulos Específicos (`assets/css/modules/`)**: Reservado estritamente para o **layout** da página e posicionamento de elementos únicos que não se repetem no sistema.

**Regra de Ouro**: Se o elemento pode ser usado em mais de uma página, ele é um **Componente** e deve estar em `assets/css/components/`.

**Tokens Semânticos Obrigatórios:**
- **Cores**: `var(--primary)`, `var(--success)`, `var(--danger)`, `var(--warning)`, `var(--info)`.
- **Transparências**: Use sempre `rgba(var(--primary-rgb), 0.1)` (padrão `-rgb` para todos os tokens).
- **Superfícies**: `var(--bg-card)`, `var(--bg-surface)`, `var(--glass-bg)`, `var(--glass-border)`.
- **Bordas**: `var(--radius-lg)` (cards), `var(--radius-md)` (inputs/buttons).

**Referência de Componentes Existentes (Use e Estenda):**
- **Buttons**: `buttons.css` (Centraliza TODOS os botões).
- **Cards**: `cards.css` (Containers e Widgets).
- **Forms**: `forms.css` (Inputs, Floating Labels, Grids).
- **Tables**: `tables.css` (Grids de dados).
- **Badges**: `badges.css` (Status e Etiquetas).
- **Toasts**: `toasts.css` (Notificações).
- **Switches**: `switches.css` (Toggles).
- **Popups**: `popups.css` (Modais e Overlays).
- **Demais**: `tabs.css`, `pagination.css`, `accordion.css`, `selectable-cards.css`, `alerts.css`, `sidebar.css`, `uploads.css`, `notifications.css`.

### 4.2 Estrutura de Página (Layout Master)
É **OBRIGATÓRIO** o uso do componente `page_header` para consistência visual. Todas as ações primárias da página devem ser passadas através do array `actions` do componente para garantir o alinhamento correto à direita.

```php
<?php 
\App\Core\View::component('page_header', [
    'title' => 'Título do Módulo',
    'subtitle' => 'Descrição curta da funcionalidade.',
    'icon' => 'package', // Nome do ícone Lucide
    'actions' => [
        [
            'label' => 'Ação Principal',
            'onclick' => 'minhaFuncao()',
            'icon' => 'plus',
            'class' => 'btn-primary'
        ]
    ]
]);
?>

<div class="card p-5"> <!-- p-5 é o padding padrão para cards de conteúdo -->
    <div class="table-responsive">
        <table class="premium-table"> ... </table>
    </div>
</div>
```

### 4.3 Floating Labels
O input deve ter `placeholder=" "` e a label deve vir **APÓS** o input para o efeito de flutuação funcionar.
```html
<div class="floating-group">
    <input type="text" name="nome" class="form-control" placeholder=" " required>
    <label class="floating-label">Nome Completo</label>
</div>
```

### 4.4 Popups e Modais
Para a criação de janelas modais dinâmicas, gerenciamento de rodapés fixos e tamanhos padronizados, siga o **[05_POPUPS_STANDARD.md](05_POPUPS_STANDARD.md)**.

### 4.5 Autocomplete e Busca Premium
Para implementação de campos de busca com sugestões em tempo real, siga o **[03_AUTOCOMPLETE_STANDARD.md](03_AUTOCOMPLETE_STANDARD.md)**.

### 4.6 Tabelas e Paginação
Para a criação de tabelas com ordenação, filtros e paginação padronizada, siga o **[02_TABLES_PAGINATION_STANDARD.md](02_TABLES_PAGINATION_STANDARD.md)**.

### 4.8 Botão de Cópia em Inputs (Copy to Clipboard)
Sempre que uma informação em um input (especialmente campos `readonly`) precisar ser copiada para a área de transferência, utilize o padrão de botão interno. Este componente está disponível globalmente através da classe `.btn-copy-inline`.

**Estrutura de Implementação:**
1.  **Container**: O input deve estar dentro de uma `div` com a classe `relative`.
2.  **Input**: Deve possuir um padding à direita (ex: `style="padding-right: 45px;"`) para não sobrepor o botão.
3.  **Botão**: Utilize a classe `btn-copy-inline` com um ícone Lucide `copy`.
4.  **Ação**: Chame `UI.copyToClipboard('valor')`.

```html
</div>
```

### 4.9 Edição Inline Premium
Sempre que for necessário editar um valor diretamente em uma listagem (sem abrir modal), utilize o padrão de **Edição Inline**. Este modelo garante agilidade e mantém a estética premium.

**Padrão de Implementação:**
1.  **Estrutura HTML**:
    - **Wrapper**: `.invoice-value-edit-wrapper` (Flexbox com gap).
    - **Display**: Um `<span>` com classes de hover e borda pontilhada.
    - **Edit Mode**: Uma `div.hidden` contendo o input e os botões de ação delicados.
    - **Input**: Utilize `.premium-input-inline` e uma classe de largura específica (ex: `.invoice-edit-input`).
    - **Botões**: Utilize `.btn-inline-save` (ícone `check`) e `.btn-inline-cancel` (ícone `x`).

```html
<div class="invoice-value-edit-wrapper">
    <span id="display-{id}" class="cursor-pointer border-b border-dotted border-muted hover:border-primary transition-colors font-bold text-primary" 
          onclick="editMode({id})">
        R$ 100,00
    </span>
    <div id="edit-container-{id}" class="hidden items-center gap-1">
        <input type="text" id="input-{id}" value="100,00" class="premium-input-inline invoice-edit-input mask-money">
        <button class="btn-inline-save" onclick="saveData({id})"><i data-lucide="check" class="icon-xs"></i></button>
        <button class="btn-inline-cancel" onclick="cancelEdit({id})"><i data-lucide="x" class="icon-xs"></i></button>
    </div>
</div>
```

2.  **Comportamento JavaScript (AJAX-First)**:
    - Ao ativar o modo edição, chame `lucide.createIcons()` e `UI.initMasks()`.
    - O salvamento deve ser via `fetch`.
    - **PROIBIDO REFRESH**: Após o sucesso, atualize o `innerText` do span de exibição e alterne a visibilidade das divs.

3.  **Auditoria e Segurança**:
    - O Controller **DEVE** validar permissões.
    - Registre a alteração via `\Logger::log()`, incluindo os dados antigos e novos em formato JSON.

## 5. Escalas de Design e Tipografia
- **Corpo do Texto**: 14px padrão.
- **Labels/Muted**: 12px (`.small` ou `.font-xs`).
- **Títulos**: H2 (24px), H3 (18px).
- **Ícones (Lucide)**:
  - Padrão (Tabelas/Botões): 16px.
  - Pequenos (Accents): 14px (`.icon-sm`).
  - Grandes (Headers): 20px ou 24px (`.icon-md` ou `.icon-lg`).
- **Bordas**: 20px ou 24px para cards; 12px para inputs e botões.

## 6. Feedback e Interação
- **Toasts**: Todo feedback de salvamento/edição **DEVE** usar `window.notify(msg, type)`.
- **Confirmação**: Use `await window.confirmAction()` para exclusões.
- **Sombras**: Use `var(--card-shadow)` para estado normal e `var(--card-hover-shadow)` para hover em cards interativos.

## 7. Scripts e Comportamento (JS)
- **AJAX Centralizado**: Utilize `UI.request()` ou a classe `.ajax-form`.
- **Atualização Dinâmica**: Após sucesso AJAX, prefira atualizar o elemento (ou disparar evento `ajaxSuccess`) em vez de recarregar a página inteira.
- **Inicialização**: Sempre execute `lucide.createIcons()` e `UI.initMasks()` após carregar conteúdo via AJAX.

## 8. Regras de Negócio e Permissões
- **Segurança**: Validação de `Auth::requireAdmin()` ou similar no topo de cada método de Controller para proteger ações sensíveis.
- **Isolamento**: Todo o sistema opera em um único domínio de dados.
- **Permissões**: Controle de acesso baseado no perfil do usuário (ex: Admin, Operador).
- **Respostas**: Padrão JSON `{success: true, message: "...", data: []}`.
- **Consistência**: Garanta que as regras de negócio sejam aplicadas de forma uniforme em todos os módulos.

## 10. Geração Automática de Dados
Sempre que o sistema exigir a criação de um código único (ex: Cupons, SKUs, IDs de rastreio), a interface **DEVE** seguir estas diretrizes:
- **Preenchimento Automático**: O campo deve ser preenchido automaticamente ao abrir o formulário de criação.
- **Regeneração Manual**: Deve ser fornecido um botão de "shuffle" ou "refresh" dentro do próprio input para que o usuário possa gerar um novo código sem fechar o modal.
- **Formatação**: Códigos devem ser gerados em caixa alta (`uppercase`) e sem caracteres especiais ambíguos para facilitar a leitura.

## 9. Performance e Otimização
- **Redis**: Cache obrigatório para configurações globais.
- **Versioning**: Todo asset deve passar por `Controller::asset()` para controle de cache.
- **Máscaras de Entrada**: É OBRIGATÓRIO aplicar máscaras de entrada (`UI.initMasks()`) em todos os campos de:
  - Dinheiro/Moeda: `.mask-money`
  - Documentos (CPF/CNPJ): `.mask-document`
  - RG: `.mask-rg`
  - Telefone: `.mask-phone`
  - CEP: `.mask-zip`

---
*Nota: A estética deve ser sempre "Modern Premium". Evite cores básicas; utilize as variáveis do tema e garanta que o design pareça vivo e responsivo. **LEMBRE-SE: CSS inline ou tags <style> são PROIBIDOS. Tudo deve ser via classes CSS.***
