<?php
$pageTitle = 'Aguardando Liberação — Horyzon Security';
$bodyClass = 'status-page';
$displayName = htmlspecialchars($user['full_name'] ?: $user['username'], ENT_QUOTES, 'UTF-8');
ob_start();
?>
<div class="status-container">
  <div class="status-card pending">
    <div class="status-icon">
      <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
        <circle cx="12" cy="12" r="10"/>
        <polyline points="12 6 12 12 16 14"/>
      </svg>
    </div>
    <h1>Aguardando Liberação</h1>
    <p>Olá, <strong><?= $displayName ?></strong>! Sua conta foi criada com sucesso.</p>
    <p>O administrador precisa liberar seu acesso antes que você possa usar o sistema de câmeras.</p>
    <div class="status-actions">
      <button class="btn btn-secondary" onclick="location.reload()">Verificar status</button>
      <button class="btn btn-ghost" onclick="logout()">Sair</button>
    </div>
  </div>
</div>
<?php
$content = ob_get_clean();
$extraScripts = '<script src="/static/js/auth.js"></script>';
require __DIR__ . '/layout.php';
