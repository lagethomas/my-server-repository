# 📱 Regra de Integração — Evolution API (WhatsApp)

> [!IMPORTANT]
> Esta regra segue as diretrizes de integração definidas no [00_CORE_CONSTRUCTION_STANDARD.md](00_CORE_CONSTRUCTION_STANDARD.md).

---

## 🗂️ Onde Criar a Integração

**SEMPRE** crie a integração no menu **Integrações** (`/integrations`), adicionando uma **nova aba** na navegação existente:

```php
// routes/web.php — sem nova rota de página necessária, usa o tab system
// src/Modules/Integrations/Views/index.php
<a href="?tab=whatsapp" class="nav-link-tab <?php echo $active_tab === 'whatsapp' ? 'active' : ''; ?>">
    <i data-lucide="message-circle" class="icon-sm"></i> WhatsApp (Evolution API)
</a>
```

O controller deve processar a aba via `?tab=` na query string, nunca criando uma nova rota de página separada.

---

## 🏗️ Estrutura de Arquivos Criados

```
includes/
  helpers/
    EvolutionApi.php          ← Helper estático com toda a lógica de API

src/Modules/Integrations/
  Controllers/
    IntegrationsController.php  ← save(), testWhatsapp(), webhook()

routes/
  web.php                       ← Rotas POST para save, test e webhook

scripts/
  cron_invoices.php             ← Disparo automatizado via cron diário

public/migration/
  migrar.php                    ← Migrations para suporte à API
```

---

## ⚙️ Configurações no Banco de Dados

As configurações são armazenadas na tabela `cp_settings`.

### Tabela `cp_settings`
- `setting_key`: Chave da configuração.
- `setting_value`: Valor da configuração.
- **Índice Único**: `setting_key`.

### Chaves Utilizadas
| Chave                  | Valor Exemplo                     | Descrição                          |
|------------------------|------------------------------------|------------------------------------|
| `evolution_api_url`    | `https://evo.meuserver.com`        | URL base da instância Evolution    |
| `evolution_api_key`    | `mySecretApiKey123`                | Chave de autenticação (apikey)     |
| `evolution_instance`   | `minha-instancia`                  | Nome da instância criada no painel |
| `evolution_enabled`    | `1`                                | `1` = ativo, `0` = desativado      |

---

## 🔧 O Helper — `EvolutionApi.php`

Toda a comunicação com a API deve passar por este helper estático.

```php
// Verificar se está ativo
if (!EvolutionApi::isEnabled()) { return; }

// Enviar mensagem de texto
$result = EvolutionApi::sendText('5511999998888', 'Sua mensagem aqui');
```

### 🔑 Regras do Helper

1. **`loadSettings()`** — Busca as configurações na tabela `cp_settings`.
2. **`isEnabled()`** — Valida se a integração está ativa e configurada.
3. **`sendText(string $phone, string $message)`** — Realiza o disparo usando as credenciais configuradas.
4. **Sanitização automática**: O número é limpo com `preg_replace('/\D/', '', $phone)` antes do envio.
5. **Código de país automático**: Se o número não começar com `55`, ele é prefixado automaticamente.

---

## 📞 Formato do Telefone

- **Salvar no banco**: Sempre salvar **somente dígitos**, sem máscara. Usar `preg_replace('/\D/', '', $phone)` nos controllers antes de persistir.
- **Formato esperado**: DDD + número (`12992106218`).
- **A EvolutionApi adiciona o `55` automaticamente** se o número não começar com ele.

---

## 🌐 Webhook (Comunicação Bidirecional)

Configure a URL de webhook na Evolution API: `https://seu-dominio.com/api/webhooks/evolution`.

### 📋 Regra de Interface do Webhook
- **Campo de Leitura**: Exibir a URL de webhook em um campo `readonly`.
- **Botão de Cópia**: Adicionar um botão de ação com o ícone `copy` para facilitar a cópia da URL pelo usuário.
- **Dica de Uso**: Incluir um texto auxiliar explicando que esta URL deve ser registrada na instância da Evolution API.

No controller de Webhook, registre o recebimento para auditoria:
```php
public function webhook(): void {
    $payload = json_decode(file_get_contents('php://input'), true) ?? [];
    \Logger::log('evolution_webhook', json_encode($payload));
    http_response_code(200);
}
```

---

## 🤖 Cron de Notificações — `cron_invoices.php`

O cron processa faturas pendentes.

### Fluxo de Processamento
1. **Busca Faturas**: Seleciona faturas `pending` dentro do prazo de notificação.
2. **Verificação**: Verifica se o WhatsApp está ativo (`EvolutionApi::isEnabled()`).
3. **Processamento**:
   a. Envia e-mail e WhatsApp para cada fatura.
   b. Marca como notificado.

---

## 🖥️ Interface e Controller

### `IntegrationsController.php`
- **`index()`**: Carrega as settings globais.
- **`save()`**: Salva as configurações.

### Switch Component
Sempre use o `.switch-container` para toggles de ativação:
```html
<div class="switch-container mb-5">
    <div>
        <span class="switch-label">Ativar notificações por WhatsApp</span>
        <span class="text-muted small">Lembretes enviados via WhatsApp.</span>
    </div>
    <label class="switch">
        <input type="checkbox" name="evolution_enabled" value="1" <?php echo $evoEnabled ? 'checked' : ''; ?>>
        <span class="slider"></span>
    </label>
</div>
```

---

## ✉️ Módulo de Mensagens e Logs de Comunicação
Toda integração de comunicação (WhatsApp/E-mail) **DEVE** ser acompanhada pela criação ou atualização do módulo **Mensagens** (`/app/messages`). Este módulo serve como a central de transparência para o usuário final.

### 📋 Requisitos do Módulo:
1. **Centralização**: Renomeie módulos antigos de "E-mails" para "Mensagens" para englobar todos os canais.
2. **Filtragem Exclusiva**: O módulo **NÃO DEVE** mostrar logs gerais do sistema. Ele deve filtrar a consulta para exibir apenas registros onde a ação comece com "WhatsApp" ou "Email" (Sucesso e Erro).
3. **Histórico Unificado**: A view deve permitir filtrar por canal (WhatsApp/E-mail) e status (Sucesso/Falha) dentro desse conjunto restrito.
4. **Limpeza de Dados**: Implemente obrigatoriamente um botão "Limpar Histórico" que remova apenas logs de comunicação.

---

## 📝 Padronização de Logs (Audit Trail)
Para que o filtro de mensagens funcione corretamente, os logs disparados pelos helpers ou controllers **DEVEM** seguir esta nomenclatura rigorosa:

- **WhatsApp com sucesso**: `\Logger::log('WhatsApp Sent', "Número: $phone | Conteúdo: $resumo");`
- **WhatsApp com erro**: `\Logger::log('WhatsApp Error', "Número: $phone | Erro: $motivo");`
- **E-mail com sucesso**: `\Logger::log('Email Sent', "Destino: $email | Assunto: $subject");`
- **E-mail com erro**: `\Logger::log('Email Error', "Destino: $email | Erro: $motivo");`

> [!IMPORTANT]
> O uso exato das strings `WhatsApp Sent`, `WhatsApp Error`, etc., é fundamental para que o sistema de filtros do módulo de Mensagens consiga identificar o canal e o status automaticamente.

---

## 🔗 Links e Experiência do Cliente
Mensagens automatizadas enviadas via WhatsApp **DEVEM** incluir um link direto para a ação necessária.

- **Link de Login**: Sempre use o formato `SITE_URL/login`.
- **Link de Orçamento**: Use `SITE_URL/estimate/view/{hash}` ou `SITE_URL/v/{hash}`.
- **Formatação**: Utilize a sintaxe markdown do WhatsApp (ex: `*negrito*`, `_itálico_`, `🔗` ícones).

---

## 🔒 Segurança

- A API Key deve ser sempre mascarada com `type="password"`.
- CSRF Token obrigatório em todas as requisições de salvamento e teste.

---

## ✅ Checklist para Integração Perfeita

- [ ] **Módulo Mensagens**: Canal "WhatsApp" adicionado ao filtro e sidebar renomeada.
- [ ] **Logs Padronizados**: Uso rigoroso de `WhatsApp Sent` / `WhatsApp Error` no `Logger`.
- [ ] **Limpar Histórico**: Botão e lógica de exclusão de logs de comunicação implementados.
- [ ] **Helper Estático**: `EvolutionApi.php` sanitizando números.
- [ ] **Componentes UI**: Uso de `.switch` para ativação e campos mascarados para API Keys.
- [ ] **Testes**: Botão "Testar Conexão" na aba de integração enviando mensagem real para o administrador.
