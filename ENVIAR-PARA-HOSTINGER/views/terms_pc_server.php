<?php
$pageTitle = 'Termos — Servidor no seu PC';
$bodyClass = 'status-page';
$displayName = htmlspecialchars($user['full_name'] ?: $user['username'], ENT_QUOTES, 'UTF-8');
ob_start();
?>
<div class="status-container" style="max-width:560px;">
  <div class="status-card pending" style="text-align:left;padding:36px 32px;">
    <div class="status-icon" style="margin:0 auto 20px;">
      <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
        <rect x="2" y="3" width="20" height="14" rx="2"/>
        <line x1="8" y1="21" x2="16" y2="21"/>
        <line x1="12" y1="17" x2="12" y2="21"/>
      </svg>
    </div>
    <h1 style="text-align:center;margin-bottom:8px;">Seu PC será o servidor</h1>
    <p style="text-align:center;color:var(--text-secondary);margin-bottom:24px;">
      Olá, <strong><?= $displayName ?></strong> — leia antes de conectar às câmeras.
    </p>

    <div style="background:var(--bg-secondary);border:1px solid var(--border);border-radius:8px;padding:18px;font-size:0.88rem;line-height:1.75;color:var(--text-secondary);margin-bottom:20px;">
      <p>Ao continuar, você concorda que:</p>
      <ul style="margin:12px 0 0 18px;">
        <li>O <strong>seu computador</strong> será o servidor das câmeras (software IA CAMERA).</li>
        <li>O PC precisa estar <strong>ligado</strong> enquanto você ou outras pessoas usarem o sistema.</li>
        <li>O sistema inicia <code>iniciar_acesso_publico.bat</code> <strong>automaticamente</strong> no seu PC — você não precisa colar URL do Cloudflare.</li>
        <li>O site na Hostinger apenas faz login e conecta ao <strong>seu</strong> servidor — não hospeda as câmeras.</li>
        <li>Você é responsável por manter o software atualizado e a conexão estável.</li>
      </ul>
    </div>

    <label style="display:flex;align-items:flex-start;gap:10px;cursor:pointer;margin-bottom:20px;font-size:0.9rem;color:var(--text-secondary);">
      <input type="checkbox" id="acceptTerms" style="margin-top:4px;width:18px;height:18px;accent-color:var(--accent);">
      <span>Li e aceito que <strong>meu PC será o servidor de câmeras</strong> do Horyzon Security.</span>
    </label>

    <div id="termsError" class="alert alert-error hidden" style="margin-bottom:16px;"></div>

    <div class="status-actions" style="margin-top:8px;">
      <button type="button" class="btn btn-primary" id="acceptBtn" onclick="acceptTerms()">Aceitar e continuar</button>
      <button type="button" class="btn btn-ghost" onclick="logout()">Recusar e sair</button>
    </div>
  </div>
</div>
<script src="/static/js/auth.js"></script>
<script>
  async function acceptTerms() {
    const err = document.getElementById('termsError');
    err.classList.add('hidden');
    if (!document.getElementById('acceptTerms').checked) {
      err.textContent = 'Marque a caixa para aceitar os termos.';
      err.classList.remove('hidden');
      return;
    }
    const btn = document.getElementById('acceptBtn');
    btn.disabled = true;
    btn.textContent = 'Salvando...';
    try {
      const res = await fetch('/api/auth/accept-pc-server-terms', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        credentials: 'include',
        body: JSON.stringify({ accept: true }),
      });
      const data = await res.json();
      if (!data.ok) throw new Error(data.error || 'Erro ao salvar');
      window.location.href = data.redirect || '/camera/setup';
    } catch (e) {
      err.textContent = e.message;
      err.classList.remove('hidden');
      btn.disabled = false;
      btn.textContent = 'Aceitar e continuar';
    }
  }
</script>
<?php
$content = ob_get_clean();
require __DIR__ . '/layout.php';
