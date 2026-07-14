const API = {
  async post(url, body) {
    const res = await fetch(url, {
      method: "POST",
      headers: { "Content-Type": "application/json" },
      credentials: "include",
      body: JSON.stringify(body),
    });
    return res.json();
  },

  async get(url) {
    const res = await fetch(url, { credentials: "include" });
    return res.json();
  },
};

const PC_AGENT = "http://127.0.0.1:8765";
const PC_AGENT_TOKEN = "horyzon-agent-2026";

async function callLocalAgent(path, method = "GET", timeoutMs = 8000) {
  const controller = new AbortController();
  const timer = setTimeout(() => controller.abort(), timeoutMs);
  try {
    const res = await fetch(`${PC_AGENT}${path}`, {
      method,
      mode: "cors",
      signal: controller.signal,
      headers:
        method === "POST"
          ? { "X-Horyzon-Token": PC_AGENT_TOKEN, "Content-Type": "application/json" }
          : {},
    });
    return await res.json();
  } catch {
    return null;
  } finally {
    clearTimeout(timer);
  }
}

async function agentStatus() {
  const health = await callLocalAgent("/health", "GET", 4000);
  if (!health?.ok) {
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

  const agent = await callLocalAgent("/tunnel-url", "GET", 4000);
  if (agent?.ok && agent.url) url = agent.url;

  if (!url) {
    const status = await agentStatus();
    if (status.tunnel) url = status.tunnel;
  }

  if (!url) {
    try {
      const detect = await fetch("/api/pc-server/detect-tunnel", { credentials: "include" });
      const data = await detect.json();
      if (data.ok && data.url) url = data.url;
    } catch { /* ignore */ }
  }

  if (url) {
    try {
      const saved = await API.post("/api/user/pc-server-url", { url });
      if (saved?.ok) return saved.url || url;
    } catch { /* ignore */ }
  }

  return url;
}

async function triggerLocalPcServer() {
  return callLocalAgent("/login", "POST", 5000);
}

async function bootstrapPcServerOnLogin(btn) {
  const btnText = btn?.querySelector(".btn-text");
  if (btnText) btnText.textContent = "Iniciando servidor no seu PC...";

  const status = await agentStatus();
  if (!status.online) {
    if (btnText) btnText.textContent = "Agente offline — abra iniciar_agente_silencioso.bat";
    return false;
  }

  await triggerLocalPcServer();

  for (let i = 0; i < 30; i++) {
    await triggerLocalPcServer();
    const url = await syncTunnelUrlToSite();
    if (url) return true;

    try {
      const health = await fetch("/api/camera/health", { credentials: "include" });
      const h = await health.json();
      if (h.ok) return true;
      if (h.code === "terms_required") return true;
    } catch { /* ignore */ }

    await new Promise((r) => setTimeout(r, 2000));
  }

  return false;
}

function setLoading(btn, loading) {
  const text = btn.querySelector(".btn-text");
  const loader = btn.querySelector(".btn-loader");
  if (text) text.classList.toggle("hidden", loading);
  if (loader) loader.classList.toggle("hidden", !loading);
  btn.disabled = loading;
}

function showAlert(el, message, type = "error") {
  el.textContent = message;
  el.className = `alert alert-${type}`;
  el.classList.remove("hidden");
}

function hideAlert(el) {
  el.classList.add("hidden");
}

async function logout() {
  await API.post("/api/auth/logout", {});
  window.location.href = "/login";
}

function initLogin() {
  const form = document.getElementById("loginForm");
  const errorEl = document.getElementById("loginError");
  const btn = document.getElementById("loginBtn");

  form.addEventListener("submit", async (e) => {
    e.preventDefault();
    hideAlert(errorEl);
    setLoading(btn, true);
    const btnText = btn.querySelector(".btn-text");
    if (btnText) btnText.textContent = "Entrando...";

    try {
      const data = await API.post("/api/auth/login", {
        username: form.username.value,
        password: form.password.value,
      });

      if (data.ok) {
        if (data.pc_server) {
          await bootstrapPcServerOnLogin(btn);
        }
        window.location.href = data.redirect;
      } else {
        showAlert(errorEl, data.error || "Erro ao fazer login.");
      }
    } catch {
      showAlert(errorEl, "Erro de conexão. Tente novamente.");
    } finally {
      setLoading(btn, false);
    }
  });
}

function initRegister() {
  const form = document.getElementById("registerForm");
  const errorEl = document.getElementById("registerError");
  const successEl = document.getElementById("registerSuccess");
  const btn = document.getElementById("registerBtn");

  form.addEventListener("submit", async (e) => {
    e.preventDefault();
    hideAlert(errorEl);
    hideAlert(successEl);

    if (form.password.value !== form.confirm_password.value) {
      showAlert(errorEl, "As senhas não coincidem.");
      return;
    }

    setLoading(btn, true);

    try {
      const data = await API.post("/api/auth/register", {
        username: form.username.value,
        email: form.email.value,
        password: form.password.value,
        full_name: form.full_name.value,
      });

      if (data.ok) {
        showAlert(successEl, data.message, "success");
        form.reset();
        setTimeout(() => { window.location.href = "/login"; }, 2500);
      } else {
        showAlert(errorEl, data.error || "Erro ao cadastrar.");
      }
    } catch {
      showAlert(errorEl, "Erro de conexão. Tente novamente.");
    } finally {
      setLoading(btn, false);
    }
  });
}
