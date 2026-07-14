<?php
$pageTitle = 'Painel de Câmeras — Horyzon Security';
$bodyClass = 'app-page';
$displayName = htmlspecialchars($user['full_name'] ?: $user['username'], ENT_QUOTES, 'UTF-8');
$isAdmin = !empty($user['is_admin']);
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
    <span class="badge badge-live" id="serverStatus"><span class="pulse"></span> Conectando...</span>
  </div>
  <div class="header-right">
    <?php if ($isAdmin): ?>
    <a href="/admin" class="btn btn-secondary btn-sm">Admin</a>
    <?php endif; ?>
    <span class="user-name"><?= $displayName ?></span>
    <button class="btn btn-ghost btn-sm" onclick="logout()">Sair</button>
  </div>
</header>

<main class="app-main">
  <div class="page-header">
    <h1>Monitoramento de Câmeras</h1>
    <p>Sistema integrado ao site — funciona direto na Hostinger, sem abrir programas no seu PC</p>
  </div>

  <div class="stats-grid">
    <div class="stat-card stat-warning">
      <span class="stat-value" id="statPendente">—</span>
      <span class="stat-label">Pendentes</span>
    </div>
    <div class="stat-card stat-danger">
      <span class="stat-value" id="statFurto">—</span>
      <span class="stat-label">Furtos</span>
    </div>
    <div class="stat-card stat-success">
      <span class="stat-value" id="statFalso">—</span>
      <span class="stat-label">Falsos alarmes</span>
    </div>
    <div class="stat-card">
      <span class="stat-value" id="statTaxa">—</span>
      <span class="stat-label">Taxa de resolução</span>
    </div>
  </div>

  <div class="dashboard-grid">
    <div class="panel">
      <div class="panel-header">
        <h2>Câmeras ao vivo</h2>
        <button class="btn btn-secondary btn-sm" onclick="loadCameras()">Atualizar</button>
      </div>
      <div class="cameras-grid" id="camerasGrid">
        <p class="loading-text">Carregando câmeras...</p>
      </div>
    </div>

    <div class="panel">
      <div class="panel-header">
        <h2>Eventos</h2>
        <div class="filter-tabs">
          <button class="tab active" data-status="pendente">Pendentes</button>
          <button class="tab" data-status="furto">Furtos</button>
          <button class="tab" data-status="falso_alarme">Falsos</button>
          <button class="tab" data-status="all">Todos</button>
        </div>
      </div>
      <div class="events-list" id="eventsList">
        <p class="loading-text">Carregando eventos...</p>
      </div>
    </div>
  </div>
</main>

<div class="modal hidden" id="eventModal">
  <div class="modal-backdrop" onclick="closeEventModal()"></div>
  <div class="modal-content">
    <button class="modal-close" onclick="closeEventModal()">&times;</button>
    <div id="modalBody"></div>
  </div>
</div>
<?php
$content = ob_get_clean();
$extraScripts = '<script src="/static/js/auth.js"></script><script src="/static/js/dashboard.js"></script>';
require __DIR__ . '/layout.php';
