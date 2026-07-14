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
      O sistema inicia sozinho no PC. Se travar, execute <code>instalar-inicio-automatico.bat</code> uma vez.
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

  async function callLocalAgent(path, method, timeoutMs, body) {
    method = method || 'GET';
    timeoutMs = timeoutMs || 8000;
    const controller = new AbortController();
    const timer = setTimeout(function () { controller.abort(); }, timeoutMs);
    try {
      const opts = {
        method: method,
        mode: 'cors',
        signal: controller.signal,
        headers: method === 'POST'
          ? { 'X-Horyzon-Token': PC_AGENT_TOKEN, 'Content-Type': 'application/json' }
          : {},
      };
      if (body && method === 'POST') opts.body = JSON.stringify(body);
      const res = await fetch(PC_AGENT + path, opts);
      return await res.json();
    } catch (e) {
      return null;
    } finally {
      clearTimeout(timer);
    }
  }

  async function tunnelIsAlive(url) {
    if (!url) return false;
    try {
      const controller = new AbortController();
      const timer = setTimeout(function () { controller.abort(); }, 8000);
      const res = await fetch(url.replace(/\/$/, '') + '/api/health', {
        mode: 'cors',
        signal: controller.signal,
      });
      clearTimeout(timer);
      const data = await res.json();
      return !!(data && data.ok);
    } catch (e) {
      return false;
    }
  }

  async function agentSync(username) {
    const result = await callLocalAgent('/sync', 'POST', 15000, { username: username || '' });
    if (result && (result.ok || result.synced)) return result;
    await callLocalAgent('/login', 'POST', 8000, { username: username || '' });
    return null;
  }

  async function agentRestartTunnel() {
    let result = await callLocalAgent('/restart-tunnel', 'POST', 45000, {});
    if (result && result.ok) return result;
    await callLocalAgent('/login', 'POST', 8000, {});
    return null;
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
    if (url && !(await tunnelIsAlive(url))) {
      await agentRestartTunnel();
      await new Promise(function (r) { setTimeout(r, 15000); });
      const again = await callLocalAgent('/tunnel-url', 'GET', 5000);
      if (again && again.ok && again.url) url = again.url;
      else {
        const st = await agentStatus();
        if (st.tunnel) url = st.tunnel;
      }
    }
    if (!url) {
      try {
        const detect = await fetch('/api/pc-server/detect-tunnel', { credentials: 'include' });
        const data = await detect.json();
        if (data.ok && data.url) url = data.url;
      } catch (e) { /* ignore */ }
    }
    if (url && !(await tunnelIsAlive(url))) {
      return null;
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
        'No seu PC execute uma vez:<br><code>instalar-inicio-automatico.bat</code><br><br>' +
        'Ou manualmente:<br><code>horyzon-autostart.bat</code><br><br>Depois pressione F5.'
      );
      if (attempts >= 3) retry.style.display = 'inline-flex';
      if (attempts < maxAttempts) setTimeout(tryStart, 5000);
      return;
    }

    msg.textContent = 'Iniciando IA CAMERA no seu PC...';
    const me = await fetch('/api/auth/me', { credentials: 'include' }).then(function (r) { return r.json(); }).catch(function () { return null; });
    const username = (me && me.user && me.user.username) ? me.user.username : '';
    await callLocalAgent('/login', 'POST', 5000, { username: username });
    await syncTunnelUrlToSite();
    await agentSync(username);

    let healthData = null;
    try {
      const health = await fetch('/api/camera/health', { credentials: 'include' });
      healthData = await health.json();
      if (healthData.ok) {
        msg.textContent = 'Conectado! Abrindo painel...';
        window.location.href = '/dashboard';
        return;
      }
      if (healthData.code === 'terms_required') {
        window.location.href = '/camera/terms';
        return;
      }
    } catch (e) { /* offline */ }

    if (healthData && (healthData.code === 'tunnel_expired' || healthData.code === 'tunnel_unreachable')) {
      if (attempts === 3 || attempts === 8 || attempts === 15) {
        msg.textContent = 'Túnel expirado — reiniciando automaticamente...';
        await agentRestartTunnel();
        await agentSync(username);
        await syncTunnelUrlToSite();
      }
    }

    const tunnel = await syncTunnelUrlToSite();
    msg.textContent = status.camera ? 'Câmera online — aguardando túnel...' : 'Seu PC ainda está iniciando...';
    timer.innerHTML =
      '<strong>Tentativa ' + attempts + '/' + maxAttempts + '</strong><br><br>' +
      'Agente: <span style="color:#22c55e">OK</span> | ' +
      'Câmera: ' + (status.camera ? '<span style="color:#22c55e">OK</span>' : 'iniciando...') + '<br>' +
      (tunnel ? 'Túnel: <code>' + tunnel + '</code><br>' : 'Túnel: detectando...<br>') +
      '<span style="font-size:0.85rem;color:var(--text-muted)">Servidor: <code><?= htmlspecialchars($camera_api ?? 'aguardando URL') ?></code></span>';

    if (attempts >= maxAttempts) {
      showAgentHelp('Execute <code>horyzon-autostart.bat</code> no PC e pressione F5.');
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
