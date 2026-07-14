# Como outras pessoas usam o sistema

O Horyzon Security **já foi feito para vários usuários**. O fluxo é:

1. Pessoa acessa o site na Hostinger e cria conta
2. Você (admin) libera o acesso em `/admin`
3. A pessoa faz login e vê o painel de câmeras

O site de login fica na nuvem. As câmeras rodam no **seu PC**. Por isso o PC precisa ficar ligado e **acessível pela internet**.

---

## Passo a passo (recomendado — Cloudflare Tunnel)

Não precisa abrir porta no roteador. Funciona mesmo com CGNAT (Vivo, Claro, etc.).

### 1. No seu PC (Windows)

Execute e **deixe a janela aberta**:

```
iniciar_acesso_publico.bat
```

Na primeira vez, o script instala o `cloudflared` automaticamente.

Quando aparecer a **URL pública** (ex.: `https://xxxx.trycloudflare.com`), copie.

### 2. Na Hostinger

Edite `config.php` no painel de arquivos (`public_html/config.php`):

```php
$cameraIpRemoto = 'https://virginia-forming-stress-beginners.trycloudflare.com';
```

Salve o arquivo.

### 3. Teste

- No celular (4G): abra a URL do túnel + `/api/health`  
  Ex.: `https://xxxx.trycloudflare.com/api/health` → deve retornar `{"ok":true}`
- Acesse o site Hostinger, faça login e entre no dashboard

### 4. Liberar usuários

- Login admin: `admin` / `admin123` (troque a senha depois)
- Em **Gerenciamento de Usuários**, clique em **Liberar** para cada cadastro

---

## URL fixa (não muda ao reiniciar o PC)

Para produção com muitos usuários, use um domínio no Cloudflare:

```bat
cloudflared tunnel login
cloudflared tunnel create horyzon-camera
cloudflared tunnel route dns horyzon-camera camera.seudominio.com
```

Copie `tools/cloudflare-config.example.yml` para `tools/cloudflare-config.yml`, ajuste o hostname e rode `iniciar_acesso_publico.bat`.

No `config.php` da Hostinger:

```php
$cameraIpRemoto = 'https://camera.seudominio.com';
```

---

## Alternativa: IP público + port forwarding

Só use se o teste no celular (4G) funcionar:

```
http://SEU-IP-PUBLICO:5000/api/health
```

No roteador: porta externa **5000** → IP interno **192.168.1.8** porta **5000** (TCP).

---

## Checklist para uso por outras pessoas

- [ ] `iniciar_acesso_publico.bat` rodando no PC
- [ ] PC ligado e conectado à internet
- [ ] `config.php` na Hostinger com a URL pública correta
- [ ] Teste `/api/health` funcionando pelo celular (4G)
- [ ] Usuários cadastrados e liberados no painel admin
