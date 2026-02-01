# PHP Core Boilerplate

Este é um projeto base (boilerplate) em PHP puro para novos sistemas. Ele fornece uma estrutura organizada e funcionalidades fundamentais prontas para uso.

## 📌 Funcionalidades Core

- **Autenticação de Usuários**: Sistema de login, sessões e controle de acesso (admin/user).
- **Conexão com Banco de Dados**: Utiliza PDO para segurança contra SQL injection.
- **Segurança**: Proteção CSRF em todos os formulários.
- **Configuração via .env**: Variáveis de ambiente isoladas.
- **Layout Responsivo**: Barra lateral, cabeçalho e rodapé modernos e limpos.
- **Manipulação de Logs**: Tratamento de erros e exceções com gravação em arquivos.
- **Utilitários de Backup**: Funções para backup e restauração do banco de dados.

## 📁 Estrutura de Pastas

```
├── admin/          # Páginas administrativas (ex: usuários)
├── api/            # Endpoints da aplicação
├── app/            # Páginas da aplicação logada
├── assets/         # Arquivos estáticos (css, js, imagens)
├── config/         # Configurações e SQL inicial
├── includes/       # Lógica compartilhada, classes e funções
├── logs/           # Arquivos de log do sistema
├── index.php       # Página inicial (Hub)
├── login.php       # Página de login
└── logout.php      # Finalização de sessão
```

## 🚀 Como Iniciar

1. Clone ou baixe estes arquivos.
2. Configure as credenciais do banco de dados no arquivo `config/.env`.
3. Importe o esquema inicial em `config/databases/database.sql` para o seu MySQL.
4. Comece a criar suas páginas dentro de `app/` ou `api/`.

## 🛠️ Tecnologias

- PHP 7.4+
- MySQL / MariaDB
- Font Awesome (Icones)
- Google Fonts (Inter)
- CSS Vanilla (Customizado)

---

Desenvolvido para ser a base sólida de qualquer projeto PHP.
