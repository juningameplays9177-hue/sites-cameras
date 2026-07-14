<?php

$pageTitle = 'Painel Admin — Horyzon Security';

$bodyClass = 'app-page';

$displayName = htmlspecialchars($user['full_name'] ?: $user['username'], ENT_QUOTES, 'UTF-8');

$nativeMode = is_native_camera_mode();
$pcServerMode = is_pc_server_mode();

ob_start();

?>

<header class="app-header">

  <div class="header-left">

    <div class="brand-mini">

      <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">

        <path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/>

      </svg>

      <span>Horyzon Security</span>

    </div>

    <span class="badge badge-admin">Administrador</span>

  </div>

  <div class="header-right">

    <a href="/dashboard" class="btn btn-primary btn-sm">Sistema de Câmeras</a>

    <span class="user-name"><?= $displayName ?></span>

    <button class="btn btn-ghost btn-sm" onclick="logout()">Sair</button>

  </div>

</header>



<main class="app-main">

  <div class="page-header">

    <h1>Painel Administrativo</h1>

    <p>Gerencie usuários e câmeras do sistema integrado ao site</p>

  </div>



  <div class="panel" style="margin-bottom:24px;border-color:#3b82f6;">

    <div class="panel-header">

      <h2><?= $pcServerMode ? 'Modo PC do usuário' : ($nativeMode ? 'Sistema na Hostinger' : 'Modo legado') ?></h2>

    </div>

    <div style="padding:20px 24px;color:var(--text-secondary);font-size:0.9rem;line-height:1.7;">

      <?php if ($pcServerMode): ?>

      <p><strong>Modo ativo:</strong> cada usuário usa o <strong>próprio PC</strong> como servidor de câmeras.</p>

      <p><strong>1.</strong> Ao acessar as câmeras, o usuário aceita termos informando que o PC dele será o servidor.</p>

      <p><strong>2.</strong> Ele executa <code>iniciar_acesso_publico.bat</code> no PC e cadastra a URL do túnel.</p>

      <p><strong>3.</strong> Libere usuários abaixo — eles acessam <code><?= htmlspecialchars(app_config()['site_url'] ?? '') ?></code></p>

      <?php elseif ($nativeMode): ?>

      <p><strong>Modo ativo:</strong> sistema nativo na Hostinger — <strong>não precisa abrir nada no seu computador</strong>.</p>

      <p><strong>1.</strong> Cadastre câmeras IP abaixo (URL pública de snapshot, ex.: IP Webcam, câmera Wi-Fi com DDNS).</p>

      <p><strong>2.</strong> Libere usuários na tabela abaixo.</p>

      <p><strong>3.</strong> Eles acessam <code><?= htmlspecialchars(app_config()['site_url'] ?? '') ?></code> e veem as câmeras ao vivo.</p>

      <?php else: ?>

      <p><strong>Modo external:</strong> proxy para IA CAMERA no PC (legado).</p>

      <?php endif; ?>

    </div>

  </div>



  <?php if ($nativeMode): ?>

  <div class="panel" style="margin-bottom:24px;">

    <div class="panel-header">

      <h2>Câmeras cadastradas</h2>

      <button class="btn btn-primary btn-sm" onclick="showCameraForm()">+ Nova câmera</button>

    </div>

    <div id="cameraFormWrap" class="hidden" style="padding:20px 24px;border-bottom:1px solid var(--border);">

      <h3 style="margin-bottom:16px;font-size:1rem;" id="cameraFormTitle">Nova câmera</h3>

      <form id="cameraForm" onsubmit="saveCamera(event)" style="display:grid;gap:12px;max-width:560px;">

        <input type="hidden" id="camEditId" value="">

        <label>ID (ex: cam1) <input class="form-input" id="camId" required pattern="[a-z0-9_-]{2,50}" placeholder="cam1"></label>

        <label>Nome <input class="form-input" id="camName" required placeholder="Entrada principal"></label>

        <label>Local <input class="form-input" id="camLocation" placeholder="Portaria"></label>

        <label>URL do snapshot/MJPEG <input class="form-input" id="camUrl" required placeholder="http://IP:8080/shot.jpg"></label>

        <label style="display:flex;align-items:center;gap:8px;"><input type="checkbox" id="camEnabled" checked> Ativa</label>

        <div style="display:flex;gap:10px;">

          <button type="submit" class="btn btn-primary btn-sm">Salvar</button>

          <button type="button" class="btn btn-ghost btn-sm" onclick="hideCameraForm()">Cancelar</button>

        </div>

      </form>

    </div>

    <div class="table-wrap">

      <table class="data-table">

        <thead>

          <tr>

            <th>ID</th>

            <th>Nome</th>

            <th>URL</th>

            <th>Status</th>

            <th>Ações</th>

          </tr>

        </thead>

        <tbody id="camerasBody">

          <tr><td colspan="5" class="loading-cell">Carregando...</td></tr>

        </tbody>

      </table>

    </div>

  </div>

  <?php endif; ?>



  <div class="stats-grid" id="statsGrid">

    <div class="stat-card">

      <span class="stat-value" id="statTotal">—</span>

      <span class="stat-label">Total de usuários</span>

    </div>

    <div class="stat-card stat-success">

      <span class="stat-value" id="statApproved">—</span>

      <span class="stat-label">Liberados</span>

    </div>

    <div class="stat-card stat-warning">

      <span class="stat-value" id="statPending">—</span>

      <span class="stat-label">Aguardando</span>

    </div>

    <div class="stat-card stat-danger">

      <span class="stat-value" id="statBlocked">—</span>

      <span class="stat-label">Bloqueados</span>

    </div>

  </div>



  <div class="panel">

    <div class="panel-header">

      <h2>Usuários cadastrados</h2>

      <button class="btn btn-secondary btn-sm" onclick="loadUsers()">Atualizar</button>

    </div>

    <div class="table-wrap">

      <table class="data-table" id="usersTable">

        <thead>

          <tr>

            <th>Usuário</th>

            <th>E-mail</th>

            <th>Nome</th>

            <th>Status</th>

            <th>Cadastro</th>

            <th>Ações</th>

          </tr>

        </thead>

        <tbody id="usersBody">

          <tr><td colspan="6" class="loading-cell">Carregando...</td></tr>

        </tbody>

      </table>

    </div>

  </div>



  <div class="panel">

    <div class="panel-header">

      <h2>Status do sistema</h2>

      <button class="btn btn-secondary btn-sm" onclick="checkCameraHealth()">Verificar</button>

    </div>

    <div id="cameraHealth" class="health-status">

      <span class="health-dot unknown"></span>

      <span>Verificando...</span>

    </div>

  </div>

</main>

<?php

$content = ob_get_clean();

$extraScripts = '<script src="/static/js/auth.js"></script><script src="/static/js/admin.js"></script>';

require __DIR__ . '/layout.php';

