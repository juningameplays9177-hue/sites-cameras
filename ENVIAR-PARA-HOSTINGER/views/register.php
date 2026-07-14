<?php
$pageTitle = 'Cadastro — Horyzon Security';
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
      <h1>Criar Conta</h1>
      <p>Registre-se para solicitar acesso</p>
    </div>

    <form id="registerForm" class="auth-form">
      <div class="form-group">
        <label for="full_name">Nome completo</label>
        <input type="text" id="full_name" name="full_name" placeholder="Seu nome" required>
      </div>
      <div class="form-group">
        <label for="username">Usuário</label>
        <input type="text" id="username" name="username" placeholder="seu_usuario" required autocomplete="username">
      </div>
      <div class="form-group">
        <label for="email">E-mail</label>
        <input type="email" id="email" name="email" placeholder="email@exemplo.com" required autocomplete="email">
      </div>
      <div class="form-group">
        <label for="password">Senha</label>
        <input type="password" id="password" name="password" placeholder="Mínimo 6 caracteres" required autocomplete="new-password">
      </div>
      <div class="form-group">
        <label for="confirm_password">Confirmar senha</label>
        <input type="password" id="confirm_password" name="confirm_password" placeholder="Repita a senha" required>
      </div>
      <div id="registerError" class="alert alert-error hidden"></div>
      <div id="registerSuccess" class="alert alert-success hidden"></div>
      <button type="submit" class="btn btn-primary btn-block" id="registerBtn">
        <span class="btn-text">Cadastrar</span>
        <span class="btn-loader hidden"></span>
      </button>
    </form>

    <p class="auth-footer">
      Já tem conta? <a href="/login">Fazer login</a>
    </p>
  </div>
  <div class="auth-bg-grid"></div>
</div>
<?php
$content = ob_get_clean();
$extraScripts = '<script src="/static/js/auth.js"></script><script>initRegister();</script>';
require __DIR__ . '/layout.php';
