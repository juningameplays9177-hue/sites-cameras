const SYSTEM_API = "/api/system";

function cleanError(message) {
  const msg = String(message || "");
  if (msg.includes("<html") || msg.includes("403 Forbidden") || msg.includes("openresty")) {
    return "Erro 403 — Hostinger bloqueou a requisição. Desative ModSecurity no hPanel ou reenvie os arquivos.";
  }
  return msg.length > 200 ? msg.slice(0, 200) + "…" : msg;
}

async function cameraGet(path) {
  const res = await fetch(`${SYSTEM_API}/${path}`, { credentials: "include" });
  if (!res.ok) {
    const text = await res.text().catch(() => "");
    let errMsg = `Erro ${res.status}`;
    try {
      const err = JSON.parse(text);
      errMsg = err.error || errMsg;
    } catch {
      errMsg = cleanError(text) || errMsg;
    }
    throw new Error(errMsg);
  }
  return res.json();
}


async function cameraPost(path, body) {

  const res = await fetch(`${SYSTEM_API}/${path}`, {

    method: "POST",

    headers: { "Content-Type": "application/json" },

    credentials: "include",

    body: JSON.stringify(body),

  });

  if (!res.ok) {

    const err = await res.json().catch(() => ({}));

    throw new Error(err.error || `Erro ${res.status}`);

  }

  return res.json();

}



let currentStatus = "pendente";

let pollInterval = null;



document.addEventListener("DOMContentLoaded", () => {

  initTabs();

  loadAll();

  pollInterval = setInterval(loadAll, 8000);

});



function initTabs() {

  document.querySelectorAll(".filter-tabs .tab").forEach((tab) => {

    tab.addEventListener("click", () => {

      document.querySelectorAll(".filter-tabs .tab").forEach((t) => t.classList.remove("active"));

      tab.classList.add("active");

      currentStatus = tab.dataset.status;

      loadEvents();

    });

  });

}



async function loadAll() {

  await Promise.allSettled([checkHealth(), loadStats(), loadCameras(), loadEvents()]);

}



async function checkHealth() {

  const el = document.getElementById("serverStatus");

  try {

    const data = await cameraGet("health");

    if (data.ok) {

      const online = data.cameras_online ?? 0;

      const total = data.cameras_total ?? 0;

      el.className = "badge badge-live";

      el.innerHTML = `<span class="pulse"></span> ${online}/${total} câmeras online`;

    } else {

      throw new Error("offline");

    }

  } catch {

    el.className = "badge badge-live offline";

    el.innerHTML = '<span class="pulse"></span> Sistema offline';

  }

}



async function loadStats() {

  try {

    const stats = await cameraGet("stats");

    document.getElementById("statPendente").textContent = stats.pendente ?? "—";

    document.getElementById("statFurto").textContent = stats.furto ?? "—";

    document.getElementById("statFalso").textContent = stats.falso_alarme ?? "—";

    const taxa = stats.taxa_acerto != null ? `${(stats.taxa_acerto * 100).toFixed(1)}%` : "—";

    document.getElementById("statTaxa").textContent = taxa;

  } catch {

    /* stats unavailable */

  }

}



async function loadCameras() {

  const grid = document.getElementById("camerasGrid");

  try {

    const data = await cameraGet("cameras");

    const cameras = data.cameras || [];

    if (!cameras.length) {

      grid.innerHTML = `

        <p class="empty-text">

          Nenhuma câmera configurada.<br><br>

          O administrador deve cadastrar câmeras IP no painel Admin

          (URL pública de snapshot ou MJPEG).

        </p>`;

      return;

    }

    grid.innerHTML = cameras.map((cam) => {

      const snapUrl = `${cam.snapshot_url}?t=${Date.now()}`;

      const feed = cam.connected && cam.enabled

        ? `<img class="camera-feed" src="${snapUrl}" alt="${esc(cam.name)}" onerror="this.style.display='none'">`

        : `<div class="camera-feed" style="display:flex;align-items:center;justify-content:center;color:var(--text-muted);font-size:0.85rem;">Sem sinal</div>`;

      return `

      <div class="camera-card">

        ${feed}

        <div class="camera-info">

          <span class="camera-name">${esc(cam.name)}</span>

          <span class="camera-status ${cam.connected ? "online" : "offline"}">

            <span style="width:6px;height:6px;border-radius:50%;background:currentColor;"></span>

            ${esc(cam.status || (cam.connected ? "Online" : "Offline"))}

          </span>

        </div>

      </div>`;

    }).join("");

  } catch (e) {

    grid.innerHTML = `<p class="empty-text">Erro ao carregar câmeras: ${esc(e.message)}</p>`;

  }

}



async function loadEvents() {

  const list = document.getElementById("eventsList");

  try {

    const data = await cameraGet(`events?status=${currentStatus}`);

    const events = data.events || [];

    if (!events.length) {

      list.innerHTML = '<p class="empty-text">Nenhum evento encontrado.</p>';

      return;

    }

    list.innerHTML = events.map((ev) => renderEventCard(ev)).join("");

  } catch (e) {

    list.innerHTML = `<p class="empty-text">Erro ao carregar eventos: ${esc(e.message)}</p>`;

  }

}



function renderEventCard(ev) {

  const time = new Date(ev.created_at * 1000).toLocaleString("pt-BR");

  const reasons = (ev.reasons || []).slice(0, 2).join(" · ");

  const thumb = ev.snapshot_url ? `${ev.snapshot_url}?t=${Date.now()}` : "";

  const isPending = ev.status === "pendente";



  return `

    <div class="event-card" onclick="openEventModal(${ev.id})">

      ${thumb ? `<img class="event-thumb" src="${thumb}" alt="Snapshot">` : '<div class="event-thumb"></div>'}

      <div class="event-info">

        <div class="event-camera">${esc(ev.camera_name || ev.camera_id)}</div>

        <div class="event-time">${time} · <span class="status-badge status-${ev.status === "furto" ? "blocked" : ev.status === "pendente" ? "pending" : "approved"}">${ev.status}</span></div>

        <div class="event-reasons">${esc(reasons)}</div>

        <div class="event-score">Score: ${(ev.final_score || 0).toFixed(2)}</div>

      </div>

      ${isPending ? `

        <div class="event-actions" onclick="event.stopPropagation()">

          <button class="btn btn-danger btn-sm" onclick="sendFeedback(${ev.id}, true)">Furto</button>

          <button class="btn btn-secondary btn-sm" onclick="sendFeedback(${ev.id}, false)">Falso alarme</button>

        </div>

      ` : ""}

    </div>

  `;

}



async function openEventModal(eventId) {

  try {

    const data = await cameraGet("events?status=all");

    const ev = (data.events || []).find((e) => e.id === eventId);

    if (!ev) return;



    const time = new Date(ev.created_at * 1000).toLocaleString("pt-BR");

    const reasons = (ev.reasons || []).map((r) => `<li>${esc(r)}</li>`).join("");

    const snap = ev.snapshot_url ? `${ev.snapshot_url}?t=${Date.now()}` : "";



    document.getElementById("modalBody").innerHTML = `

      <h2 style="margin-bottom:12px;">Evento #${ev.id} — ${esc(ev.camera_name)}</h2>

      <p style="color:var(--text-secondary);margin-bottom:16px;">${time}</p>

      ${snap ? `<img class="modal-media" src="${snap}" alt="Snapshot">` : ""}

      <ul style="margin:12px 0;padding-left:20px;color:var(--text-secondary);">${reasons}</ul>

      <p>Score: <strong>${(ev.final_score || 0).toFixed(2)}</strong> · Status: <strong>${ev.status}</strong></p>

      ${ev.status === "pendente" ? `

        <div class="modal-actions">

          <button class="btn btn-danger" onclick="sendFeedback(${ev.id}, true); closeEventModal();">Confirmar furto</button>

          <button class="btn btn-secondary" onclick="sendFeedback(${ev.id}, false); closeEventModal();">Falso alarme</button>

        </div>

      ` : ""}

    `;

    document.getElementById("eventModal").classList.remove("hidden");

  } catch (e) {

    alert("Erro ao abrir evento: " + e.message);

  }

}



function closeEventModal() {

  document.getElementById("eventModal").classList.add("hidden");

}



async function sendFeedback(eventId, isTheft) {

  try {

    await cameraPost(`events/${eventId}/feedback`, { is_theft: isTheft });

    await loadAll();

  } catch (e) {

    alert("Erro ao enviar feedback: " + e.message);

  }

}



function esc(str) {

  const d = document.createElement("div");

  d.textContent = str || "";

  return d.innerHTML;

}



window.addEventListener("beforeunload", () => {

  if (pollInterval) clearInterval(pollInterval);

});

