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

  async function tryStart() {
    attempts++;
    const msg = document.getElementById('startMsg');
    const timer = document.getElementById('startTimer');
    const retry = document.getElementById('retryBtn');
    retry.style.display = 'none';
    msg.textContent = 'Iniciando IA CAMERA no seu PC...';

    await callLocalAgent('/login', 'POST');
    try {
      await fetch('/api/pc-server/on-login', {
        method: 'POST',
        credentials: 'include',
        headers: { 'Content-Type': 'application/json' },
        body: '{}',
      });
    } catch (e) { /* continua */ }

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

    msg.textContent = 'Seu PC ainda está iniciando...';
    timer.innerHTML = `
      <strong>Tentativa ${attempts}/${maxAttempts}</strong><br><br>
      O <code>iniciar_acesso_publico.bat</code> foi aberto automaticamente.<br>
      A URL do Cloudflare é detectada sozinha — não precisa colar nada.<br><br>
      <span style="font-size:0.85rem;color:var(--text-muted)">Servidor: <code><?= htmlspecialchars($camera_api ?? '') ?></code></span>
    `;

    if (attempts >= maxAttempts) {
      retry.style.display = 'inline-flex';
      return;
    }
    setTimeout(tryStart, 5000);
  }

  tryStart();
</script>
<?php
$content = ob_get_clean();
require __DIR__ . '/layout.php';
