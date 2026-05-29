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
├── public/         # Entrada pública, APIs e wrappers de rota
│   └── assets/      # Arquivos estáticos servidos pelo webroot
├── src/            # Core MVC e módulos do sistema
│   ├── Bootstrap/   # Inicialização da aplicação
│   ├── Core/       # Núcleo (Request/Response/Router/Controller)
│   └── Modules/
│       ├── Auth/    # Módulo de autenticação
│       ├── Repository/ # Módulo da API de repositório
│       └── Panel/   # Módulo de páginas do painel (Views + Controllers)
├── config/         # Configurações e SQL inicial
├── includes/       # Lógica compartilhada e repositórios globais
├── logs/           # Arquivos de log do sistema
├── .env            # Variáveis de ambiente (raiz do projeto)
└── uploads/        # Arquivos de plugins e artefatos
```

## 🚀 Como Iniciar

1. Clone ou baixe estes arquivos.
2. Configure as credenciais do banco de dados no arquivo `.env` na raiz.
3. Importe o esquema inicial em `config/databases/database.sql` para o seu MySQL.
4. Defina o document root para `public/` no servidor web.
5. Comece novos módulos em `src/Modules/` seguindo o padrão MVC.

## 🛠️ Tecnologias

- PHP 7.4+
- MySQL / MariaDB
- Font Awesome (Icones)
- Google Fonts (Inter)
- CSS Vanilla (Customizado)

---

Desenvolvido para ser a base sólida de qualquer projeto PHP.
