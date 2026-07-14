<?php
$pageTitle = 'Iniciando servidor — Horyzon Security';
$bodyClass = 'status-page';
$displayName = htmlspecialchars($user['full_name'] ?: $user['username'], ENT_QUOTES, 'UTF-8');
ob_start();
?>
<div class="status-container" style="max-width:560px;">
  <div class="status-card pending" style="text-align:center;padding:36px 32px;">
    <div class="status-icon" style="margin:0 auto 20px;">
      <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
        <circle cx="12" cy="12" r="10"/>
        <polyline points="12 6 12 12 16 14"/>
      </svg>
    </div>
    <h1 style="margin-bottom:8px;">Iniciando seu PC</h1>
    <p style="color:var(--text-secondary);margin-bottom:8px;">
      Olá, <strong><?= $displayName ?></strong>
    </p>
    <p id="setupMsg" style="color:var(--text-secondary);font-size:0.92rem;line-height:1.7;">
      Abrindo o servidor de câmeras automaticamente...
    </p>
    <p id="setupDetail" style="margin-top:16px;font-size:0.85rem;color:var(--text-muted);line-height:1.6;"></p>
    <div id="setupError" class="alert alert-error hidden" style="margin-top:16px;text-align:left;"></div>
    <div class="status-actions" style="margin-top:24px;">
      <button type="button" class="btn btn-primary" id="retryBtn" onclick="startAuto()" style="display:none">Tentar novamente</button>
      <button type="button" class="btn btn-ghost" onclick="logout()">Sair</button>
    </div>
  </div>
</div>
<script src="/static/js/auth.js"></script>
<script>
  let attempts = 0;
  const maxAttempts = 45;

  async function tryDetectTunnelFromAgent() {
    try {
      const res = await fetch('http://127.0.0.1:8765/tunnel-url', { cache: 'no-store' });
      const data = await res.json();
      if (data.ok && data.url) return data.url;
    } catch (e) { /* agent offline */ }
    return null;
  }

  async function saveDetectedUrl(url) {
    const res = await fetch('/api/user/pc-server-url', {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' },
      credentials: 'include',
      body: JSON.stringify({ url }),
    });
    const data = await res.json();
    return data.ok ? data.url : null;
  }

  async function startAuto() {
    attempts++;
    const msg = document.getElementById('setupMsg');
    const detail = document.getElementById('setupDetail');
    const err = document.getElementById('setupError');
    const retry = document.getElementById('retryBtn');
    err.classList.add('hidden');
    retry.style.display = 'none';

    msg.textContent = 'Iniciando IA CAMERA e túnel Cloudflare no seu PC...';
    detail.textContent = `Etapa ${attempts}/${maxAttempts} — não feche esta página.`;

    try {
      await triggerLocalPcServer();
      await callLocalAgent('/login', 'POST', 5000);
      await fetch('/api/pc-server/auto-start', {
        method: 'POST',
        credentials: 'include',
        headers: { 'Content-Type': 'application/json' },
        body: '{}',
      });
    } catch (e) { /* continua polling */ }

    let url = await tryDetectTunnelFromAgent();
    if (!url) {
      const status = await agentStatus();
      if (status.tunnel) url = status.tunnel;
    }
    if (!url) {
      try {
        const detect = await fetch('/api/pc-server/detect-tunnel', { credentials: 'include' });
        const data = await detect.json();
        if (data.ok && data.url) url = data.url;
      } catch (e) { /* continua */ }
    }

    if (url) {
      msg.textContent = 'Túnel detectado! Conectando...';
      detail.textContent = url;
      const saved = await saveDetectedUrl(url);
      if (saved) {
        window.location.href = '/dashboard';
        return;
      }
    }

    try {
      const health = await fetch('/api/camera/health', { credentials: 'include' });
      const h = await health.json();
      if (h.ok) {
        msg.textContent = 'Servidor online! Abrindo painel...';
        window.location.href = '/dashboard';
        return;
      }
    } catch (e) { /* offline */ }

    msg.textContent = 'Aguardando seu PC ficar pronto...';
    detail.innerHTML = `
      O sistema está iniciando <code>iniciar_acesso_publico.bat</code> automaticamente.<br>
      Isso pode levar até 2 minutos na primeira vez.
    `;

    if (attempts >= maxAttempts) {
      err.textContent = 'Não foi possível detectar o servidor. Verifique se o Python e o IA CAMERA estão instalados.';
      err.classList.remove('hidden');
      retry.style.display = 'inline-flex';
      return;
    }

    setTimeout(startAuto, 4000);
  }

  startAuto();
</script>
<?php
$content = ob_get_clean();
require __DIR__ . '/layout.php';
