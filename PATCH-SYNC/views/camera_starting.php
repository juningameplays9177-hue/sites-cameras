<?php
$pageTitle = 'Conectando ao seu PC — Horyzon Security';
$bodyClass = 'status-page';
$autoStart = !empty($auto_start);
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
    <h1>Conectando ao seu PC</h1>
    <p id="startMsg">Iniciando servidor automaticamente...</p>
    <p style="color:var(--text-secondary);font-size:0.9rem;margin-top:8px;" id="startTimer"></p>
    <div id="agentHelp" class="alert alert-error hidden" style="margin-top:16px;text-align:left;font-size:0.88rem;line-height:1.6;">
      Se esta tela nao mudar, no seu PC execute <code>sincronizar-hostinger.bat</code> e depois atualize (F5).
    </div>
    <div class="status-actions">
      <button class="btn btn-primary" id="retryBtn" onclick="tryStart()" style="display:none">Tentar novamente</button>
      <button class="btn btn-ghost" onclick="logout()">Sair</button>
    </div>
  </div>
</div>
<script src="/static/js/auth.js"></script>
<script>
  let attempts = 0;
  const maxAttempts = 40;

  function showAgentHelp(html) {
    const el = document.getElementById('agentHelp');
    el.innerHTML = html;
    el.classList.remove('hidden');
  }

  async function tryStart() {
    attempts++;
    const msg = document.getElementById('startMsg');
    const timer = document.getElementById('startTimer');
    const retry = document.getElementById('retryBtn');
    const help = document.getElementById('agentHelp');
    retry.style.display = 'none';
    help.classList.add('hidden');

    const status = await agentStatus();
    if (!status.online) {
      msg.textContent = 'Agente local não encontrado';
      timer.innerHTML = `<strong>Tentativa ${attempts}/${maxAttempts}</strong>`;
      showAgentHelp(
        'No seu PC, execute <strong>uma vez</strong>:<br>' +
        '<code>iniciar_agente_silencioso.bat</code><br><br>' +
        'Depois atualize esta página (F5) e faça login de novo.<br>' +
        'O agente fica na porta <code>8765</code> no seu computador.'
      );
      if (attempts >= 3) retry.style.display = 'inline-flex';
      if (attempts < maxAttempts) setTimeout(tryStart, 5000);
      return;
    }

    msg.textContent = 'Iniciando IA CAMERA no seu PC...';
    await triggerLocalPcServer();
    await syncTunnelUrlToSite();

    try {
      const health = await fetch('/api/camera/health', { credentials: 'include' });
      const h = await health.json();
      if (h.ok) {
        msg.textContent = 'Conectado! Abrindo painel...';
        window.location.href = '/dashboard';
        return;
      }
      if (h.code === 'terms_required') {
        window.location.href = '/camera/terms';
        return;
      }
    } catch (e) { /* offline */ }

    const tunnel = await syncTunnelUrlToSite();
    msg.textContent = status.camera ? 'Câmera online — aguardando túnel...' : 'Seu PC ainda está iniciando...';
    timer.innerHTML = `
      <strong>Tentativa ${attempts}/${maxAttempts}</strong><br><br>
      Agente: <span style="color:#22c55e">OK</span> |
      Câmera: ${status.camera ? '<span style="color:#22c55e">OK</span>' : 'iniciando...'}<br>
      ${tunnel ? `Túnel: <code>${tunnel}</code>` : 'Túnel: detectando...'}<br><br>
      <span style="font-size:0.85rem;color:var(--text-muted)">Servidor: <code><?= htmlspecialchars($camera_api ?? 'aguardando URL') ?></code></span>
    `;

    if (attempts >= maxAttempts) {
      showAgentHelp(
        'Se travar aqui, abra manualmente no PC:<br>' +
        '<code>iniciar_acesso_publico.bat</code> e mantenha aberto.'
      );
      retry.style.display = 'inline-flex';
      return;
    }
    setTimeout(tryStart, 5000);
  }

  tryStart();
</script>
<noscript>
  <p style="color:#ef4444;text-align:center;margin-top:12px;">
    JavaScript desativado. Execute <code>sincronizar-hostinger.bat</code> no seu PC.
  </p>
</noscript>
<?php
$content = ob_get_clean();
require __DIR__ . '/layout.php';
