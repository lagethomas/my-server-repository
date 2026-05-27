# Queue System Standard (Background Tasks)

Todas as notificações externas (E-mail, WhatsApp) e tarefas pesadas devem obrigatoriamente passar pelo sistema de filas para garantir a escalabilidade e a resiliência do SaaS.

## 1. Estrutura da Tabela (`cp_queue`)
- **type**: `email` ou `whatsapp`.
- **payload**: JSON contendo todos os dados necessários (to, subject, body, phone, message).
- **status**: `pending` (aguardando), `processing` (em curso), `completed` (sucesso), `failed` (erro fatal).
- **attempts**: Contador de tentativas realizadas.
- **max_attempts**: Limite de tentativas (padrão: 3).

## 2. Como agendar uma tarefa
Sempre utilize o helper `Queue`. Nunca insira diretamente no banco para manter a consistência.

```php
// E-mail
Queue::email($to, $subject, $body, $companyId);

// WhatsApp
Queue::whatsapp($phone, $message, $companyId);

// Genérico (para futuras implementações)
Queue::push('custom_type', $data, $companyId);
```

## 3. O Worker
O processamento é feito via CLI pelo script `scripts/worker.php`.
- O worker deve ser chamado pelo cron mestre: `php scripts/master.php --task=worker`.
- Ele processa em lotes (ex: 50 itens por vez).
- Ele atualiza o `processed_at` e incrementa `attempts`.

## 4. Tratamento de Erros
- Se um disparo falhar e ainda houver tentativas disponíveis, o status volta para `pending` para ser reprocessado no próximo ciclo.
- Se atingir o `max_attempts`, o status muda para `failed` e o `error_message` deve ser preenchido para depuração.

## 5. Visualização (Admin/Company)
- Os itens da fila são visíveis no módulo de **Mensagens > Fila de Saída**.
- O usuário pode cancelar itens que ainda estão com status `pending`.
