<?php
$pageTitle = 'Login — Horyzon Security';
$bodyClass = 'auth-page';
ob_start();
?>
<div class="auth-container">
  <div class="auth-card">
    <div class="brand">
      <div class="brand-icon">
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
          <path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/>
        </svg>
      </div>
      <h1>Horyzon Security</h1>
      <p>Sistema de controle de acesso</p>
    </div>

    <form id="loginForm" class="auth-form">
      <div class="form-group">
        <label for="username">Usuário</label>
        <input type="text" id="username" name="username" placeholder="seu_usuario" required autocomplete="username">
      </div>
      <div class="form-group">
        <label for="password">Senha</label>
        <input type="password" id="password" name="password" placeholder="••••••••" required autocomplete="current-password">
      </div>
      <div id="loginError" class="alert alert-error hidden"></div>
      <button type="submit" class="btn btn-primary btn-block" id="loginBtn">
        <span class="btn-text">Entrar</span>
        <span class="btn-loader hidden"></span>
      </button>
    </form>

    <p class="auth-footer">
      Não tem conta? <a href="/register">Criar conta</a>
    </p>
  </div>
  <div class="auth-bg-grid"></div>
</div>
<?php
$content = ob_get_clean();
$extraScripts = '<script src="/static/js/auth.js"></script><script>initLogin();</script>';
require __DIR__ . '/layout.php';
