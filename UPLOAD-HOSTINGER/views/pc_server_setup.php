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
      <button type="button" class="btn btn-ghost" onclick="hzLogout()">Sair</button>
    </div>
  </div>
</div>
<script>
(function () {
  const PC_AGENT = 'http://127.0.0.1:8765';
  const PC_AGENT_TOKEN = 'horyzon-agent-2026';
  let attempts = 0;
  const maxAttempts = 45;

  async function callLocalAgent(path, method, timeoutMs) {
    method = method || 'GET';
    timeoutMs = timeoutMs || 8000;
    const controller = new AbortController();
    const timer = setTimeout(function () { controller.abort(); }, timeoutMs);
    try {
      const res = await fetch(PC_AGENT + path, {
        method: method,
        mode: 'cors',
        signal: controller.signal,
        headers: method === 'POST'
          ? { 'X-Horyzon-Token': PC_AGENT_TOKEN, 'Content-Type': 'application/json' }
          : {},
      });
      return await res.json();
    } catch (e) {
      return null;
    } finally {
      clearTimeout(timer);
    }
  }

  async function tryDetectTunnelFromAgent() {
    const data = await callLocalAgent('/tunnel-url', 'GET', 4000);
    if (data && data.ok && data.url) return data.url;
    const health = await callLocalAgent('/health', 'GET', 4000);
    if (health && health.tunnel_url) return health.tunnel_url;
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

  window.hzLogout = async function () {
    try {
      await fetch('/api/auth/logout', {
        method: 'POST',
        credentials: 'include',
        headers: { 'Content-Type': 'application/json' },
        body: '{}',
      });
    } catch (e) { /* ignore */ }
    window.location.href = '/login';
  };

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
      err.textContent = 'Execute sincronizar-hostinger.bat no PC e pressione F5.';
      err.classList.remove('hidden');
      retry.style.display = 'inline-flex';
      return;
    }

    setTimeout(startAuto, 4000);
  }

  startAuto();
})();
</script>
<?php
$content = ob_get_clean();
require __DIR__ . '/layout.php';
