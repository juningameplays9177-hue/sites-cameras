<?php
$pageTitle = 'Sistema de Câmeras Offline — Horyzon Security';
$bodyClass = 'status-page';
$displayName = htmlspecialchars($user['full_name'] ?: $user['username'], ENT_QUOTES, 'UTF-8');
$err = htmlspecialchars($error ?? 'Erro desconhecido', ENT_QUOTES, 'UTF-8');
$api = htmlspecialchars($camera_api ?? '', ENT_QUOTES, 'UTF-8');
ob_start();
?>
<div class="status-container">
  <div class="status-card blocked">
    <div class="status-icon">
      <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
        <circle cx="12" cy="12" r="10"/>
        <line x1="12" y1="8" x2="12" y2="12"/>
        <line x1="12" y1="16" x2="12.01" y2="16"/>
      </svg>
    </div>
    <h1>Sistema de Câmeras Offline</h1>
    <p>O servidor IA CAMERA não está respondendo em:</p>
    <p><code><?= $api ?></code></p>
    <p style="margin-top:12px;color:var(--text-secondary);font-size:0.9rem;"><?= $err ?></p>
    <p style="margin-top:16px;color:var(--text-secondary);">
      O sistema tentou conectar ao IA CAMERA. Verifique se o servidor está ligado 24 horas no PC
      (<code>iniciar_acesso_publico.bat</code> ou <code>instalar_inicio_automatico.bat</code>).
      Aguarde até 1 minuto e clique em <strong>Tentar novamente</strong>.
    </p>
    <div class="status-actions">
      <button class="btn btn-primary" onclick="location.reload()">Tentar novamente</button>
      <?php if (!empty($user['is_admin'])): ?>
      <a href="/admin" class="btn btn-secondary">Voltar ao Admin</a>
      <?php endif; ?>
      <button class="btn btn-ghost" onclick="logout()">Sair</button>
    </div>
  </div>
</div>
<?php
$content = ob_get_clean();
$extraScripts = '<script src="/static/js/auth.js"></script>';
require __DIR__ . '/layout.php';
