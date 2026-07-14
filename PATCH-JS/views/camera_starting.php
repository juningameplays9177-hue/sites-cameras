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
    <div id="agentHelp" class="alert alert-error" style="margin-top:16px;text-align:left;font-size:0.88rem;line-height:1.6;">
      Se travar aqui, no PC execute <code>sincronizar-hostinger.bat</code> e pressione F5.
    </div>
    <div class="status-actions">
      <button class="btn btn-primary" id="retryBtn" onclick="tryStart()" style="display:none">Tentar novamente</button>
      <button class="btn btn-ghost" onclick="hzLogout()">Sair</button>
    </div>
  </div>
</div>
<script>
(function () {
  const PC_AGENT = 'http://127.0.0.1:8765';
  const PC_AGENT_TOKEN = 'horyzon-agent-2026';
  let attempts = 0;
  const maxAttempts = 40;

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

  async function agentStatus() {
    const health = await callLocalAgent('/health', 'GET', 4000);
    if (!health || !health.ok) {
      return { online: false, camera: false, tunnel: null };
    }
    return {
      online: true,
      camera: !!health.camera_online,
      tunnel: health.tunnel_url || null,
    };
  }

  async function syncTunnelUrlToSite() {
    let url = null;
    const agent = await callLocalAgent('/tunnel-url', 'GET', 4000);
    if (agent && agent.ok && agent.url) url = agent.url;
    if (!url) {
      const status = await agentStatus();
      if (status.tunnel) url = status.tunnel;
    }
    if (!url) {
      try {
        const detect = await fetch('/api/pc-server/detect-tunnel', { credentials: 'include' });
        const data = await detect.json();
        if (data.ok && data.url) url = data.url;
      } catch (e) { /* ignore */ }
    }
    if (url) {
      try {
        const res = await fetch('/api/user/pc-server-url', {
          method: 'POST',
          credentials: 'include',
          headers: { 'Content-Type': 'application/json' },
          body: JSON.stringify({ url: url }),
        });
        const saved = await res.json();
        if (saved && saved.ok) return saved.url || url;
      } catch (e) { /* ignore */ }
    }
    return url;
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

  function showAgentHelp(html) {
    const el = document.getElementById('agentHelp');
    el.innerHTML = html;
    el.classList.remove('hidden');
  }

  window.tryStart = async function () {
    attempts++;
    const msg = document.getElementById('startMsg');
    const timer = document.getElementById('startTimer');
    const retry = document.getElementById('retryBtn');
    retry.style.display = 'none';

    const status = await agentStatus();
    if (!status.online) {
      msg.textContent = 'Agente local não encontrado';
      timer.innerHTML = '<strong>Tentativa ' + attempts + '/' + maxAttempts + '</strong>';
      showAgentHelp(
        'No seu PC execute:<br><code>iniciar_agente_silencioso.bat</code><br>' +
        'ou <code>sincronizar-hostinger.bat</code><br><br>Depois pressione F5.'
      );
      if (attempts >= 3) retry.style.display = 'inline-flex';
      if (attempts < maxAttempts) setTimeout(tryStart, 5000);
      return;
    }

    msg.textContent = 'Iniciando IA CAMERA no seu PC...';
    await callLocalAgent('/login', 'POST', 5000);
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
    timer.innerHTML =
      '<strong>Tentativa ' + attempts + '/' + maxAttempts + '</strong><br><br>' +
      'Agente: <span style="color:#22c55e">OK</span> | ' +
      'Câmera: ' + (status.camera ? '<span style="color:#22c55e">OK</span>' : 'iniciando...') + '<br>' +
      (tunnel ? 'Túnel: <code>' + tunnel + '</code><br>' : 'Túnel: detectando...<br>') +
      '<span style="font-size:0.85rem;color:var(--text-muted)">Servidor: <code><?= htmlspecialchars($camera_api ?? 'aguardando URL') ?></code></span>';

    if (attempts >= maxAttempts) {
      showAgentHelp('Execute <code>sincronizar-hostinger.bat</code> no PC e pressione F5.');
      retry.style.display = 'inline-flex';
      return;
    }
    setTimeout(tryStart, 5000);
  };

  tryStart();
})();
</script>
<?php
$content = ob_get_clean();
require __DIR__ . '/layout.php';
