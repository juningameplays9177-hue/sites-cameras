# sites-cameras

Sistema **Horyzon Security** — site PHP de login + controle de câmeras com modo **PC servidor** (cada usuário usa o próprio PC via túnel Cloudflare).

**Linguagem:** PHP 8+ | MySQL | Python (agente PC) | HTML/CSS/JavaScript

## Funcionalidades

- Login e cadastro de usuários
- Painel administrativo (liberar/bloquear acesso)
- Verificação de permissão antes de acessar câmeras
- Dashboard completo do IA CAMERA após login

## Requisitos

- PHP 8.0 ou superior
- Extensões: `pdo_mysql`, `curl`, `json`, `mbstring`
- **MySQL 5.7+** ou **MariaDB** (banco criado no painel Hostinger)
- Apache com `mod_rewrite` (ou Nginx equivalente)
- Servidor IA CAMERA rodando na porta 5000

## Instalação local

```bash
cd horyzon-security
php -S localhost:8080
```

Acesse: **http://localhost:8080**

> Para URLs amigáveis (`/login`, `/dashboard`), use Apache com o `.htaccess` incluído.

## Instalação na Hostinger

1. Escolha **Site PHP/HTML personalizado**
2. Envie todos os arquivos para `public_html`
3. Edite `config.php` com o IP da API de câmeras
4. Garanta que a pasta `data/` tenha permissão de escrita (755)

## Configuração

Edite `config.php` (já pré-configurado para Hostinger + Cloudflare Tunnel):

```php
$siteUrl = 'https://whitesmoke-koala-591025.hostingersite.com';
$cameraIpRemoto = 'https://SUA-URL.trycloudflare.com';
$modoPublico = true;
```

Veja `DEPLOY-HOSTINGER.txt` para enviar o config ao servidor.

### Hostinger — passo a passo MySQL

1. No painel Hostinger: **Bancos de dados MySQL** → criar banco e usuário
2. Abra **phpMyAdmin** → importe `install.sql` (opcional; o site também cria a tabela automaticamente)
3. Copie host, nome do banco, usuário e senha para `config.php`
4. Envie os arquivos do site para `public_html`

## Credenciais de teste

| Perfil | Usuário | Senha |
|--------|---------|-------|
| Admin | `admin` | `admin123` |
| Usuário | `teste` | `teste123` |

## Estrutura

```
horyzon-security/
├── index.php          ← roteador principal
├── config.php         ← configurações
├── .htaccess          ← URLs amigáveis (Apache)
├── lib/
│   ├── bootstrap.php
│   ├── Database.php
│   └── CameraProxy.php
├── views/             ← páginas PHP
├── static/            ← CSS e JavaScript
└── install.sql        ← schema MySQL (importar no phpMyAdmin)
```

## Fluxo

1. Usuário se cadastra → aguarda liberação
2. Admin libera em `/admin`
3. Usuário faz login → entra no sistema completo de câmeras
4. Admin pode bloquear a qualquer momento
