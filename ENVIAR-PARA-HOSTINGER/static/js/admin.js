document.addEventListener("DOMContentLoaded", () => {

  loadUsers();

  checkCameraHealth();

  if (document.getElementById("camerasBody")) {

    loadCameras();

  }

});



async function loadUsers() {

  const tbody = document.getElementById("usersBody");

  try {

    const data = await fetch("/api/admin/users", { credentials: "include" }).then((r) => r.json());

    if (!data.ok) throw new Error(data.error);



    const stats = data.stats;

    document.getElementById("statTotal").textContent = stats.total;

    document.getElementById("statApproved").textContent = stats.approved;

    document.getElementById("statPending").textContent = stats.pending;

    document.getElementById("statBlocked").textContent = stats.blocked;



    if (!data.users.length) {

      tbody.innerHTML = '<tr><td colspan="6" class="loading-cell">Nenhum usuário cadastrado.</td></tr>';

      return;

    }



    tbody.innerHTML = data.users.map((u) => {

      const status = u.is_admin

        ? '<span class="status-badge status-admin">Admin</span>'

        : u.is_blocked

          ? '<span class="status-badge status-blocked">Bloqueado</span>'

          : u.is_approved

            ? '<span class="status-badge status-approved">Liberado</span>'

            : '<span class="status-badge status-pending">Aguardando</span>';



      const date = new Date(u.created_at).toLocaleDateString("pt-BR");



      let actions = "";

      if (!u.is_admin) {

        if (u.is_blocked) {

          actions = `

            <button class="btn btn-success btn-sm" onclick="unblockUser(${u.id})">Desbloquear</button>

            <button class="btn btn-danger btn-sm" onclick="deleteUser(${u.id}, '${esc(u.username)}')">Excluir</button>

          `;

        } else if (u.is_approved) {

          actions = `

            <button class="btn btn-danger btn-sm" onclick="blockUser(${u.id})">Bloquear</button>

            <button class="btn btn-danger btn-sm" onclick="deleteUser(${u.id}, '${esc(u.username)}')">Excluir</button>

          `;

        } else {

          actions = `

            <button class="btn btn-success btn-sm" onclick="approveUser(${u.id})">Liberar</button>

            <button class="btn btn-danger btn-sm" onclick="blockUser(${u.id})">Bloquear</button>

            <button class="btn btn-danger btn-sm" onclick="deleteUser(${u.id}, '${esc(u.username)}')">Excluir</button>

          `;

        }

      }



      return `

        <tr>

          <td><strong>${esc(u.username)}</strong></td>

          <td>${esc(u.email)}</td>

          <td>${esc(u.full_name || "—")}</td>

          <td>${status}</td>

          <td>${date}</td>

          <td><div class="action-btns">${actions || "—"}</div></td>

        </tr>

      `;

    }).join("");

  } catch (e) {

    tbody.innerHTML = `<tr><td colspan="6" class="loading-cell">Erro: ${esc(e.message)}</td></tr>`;

  }

}



async function loadCameras() {

  const tbody = document.getElementById("camerasBody");

  if (!tbody) return;

  try {

    const data = await fetch("/api/admin/cameras", { credentials: "include" }).then((r) => r.json());

    if (!data.ok) throw new Error(data.error);



    if (!data.cameras.length) {

      tbody.innerHTML = '<tr><td colspan="5" class="loading-cell">Nenhuma câmera. Clique em "+ Nova câmera".</td></tr>';

      return;

    }



    tbody.innerHTML = data.cameras.map((c) => `

      <tr>

        <td><code>${esc(c.camera_id)}</code></td>

        <td>${esc(c.name)}</td>

        <td style="max-width:220px;overflow:hidden;text-overflow:ellipsis;white-space:nowrap;" title="${esc(c.stream_url)}">${esc(c.stream_url)}</td>

        <td>${c.enabled ? (c.is_online ? '<span class="status-badge status-approved">Online</span>' : '<span class="status-badge status-pending">Offline</span>') : '<span class="status-badge status-blocked">Desativada</span>'}</td>

        <td><div class="action-btns">

          <button class="btn btn-secondary btn-sm" onclick="editCamera('${esc(c.camera_id)}')">Editar</button>

          <button class="btn btn-danger btn-sm" onclick="deleteCamera('${esc(c.camera_id)}')">Excluir</button>

        </div></td>

      </tr>

    `).join("");

  } catch (e) {

    tbody.innerHTML = `<tr><td colspan="5" class="loading-cell">Erro: ${esc(e.message)}</td></tr>`;

  }

}



function showCameraForm(camera) {

  document.getElementById("cameraFormWrap").classList.remove("hidden");

  document.getElementById("cameraFormTitle").textContent = camera ? "Editar câmera" : "Nova câmera";

  document.getElementById("camEditId").value = camera ? camera.camera_id : "";

  document.getElementById("camId").value = camera ? camera.camera_id : "";

  document.getElementById("camId").disabled = !!camera;

  document.getElementById("camName").value = camera ? camera.name : "";

  document.getElementById("camLocation").value = camera ? camera.location || "" : "";

  document.getElementById("camUrl").value = camera ? camera.stream_url : "";

  document.getElementById("camEnabled").checked = camera ? !!camera.enabled : true;

}



function hideCameraForm() {

  document.getElementById("cameraFormWrap").classList.add("hidden");

}



function editCamera(id) {
  fetch("/api/admin/cameras", { credentials: "include" })
    .then((r) => r.json())
    .then((data) => {
      if (!data.ok) throw new Error(data.error);
      const camera = data.cameras.find((c) => c.camera_id === id);
      if (camera) showCameraForm(camera);
    })
    .catch((e) => alert("Erro: " + e.message));
}



async function saveCamera(e) {

  e.preventDefault();

  const editId = document.getElementById("camEditId").value;

  const payload = {

    camera_id: document.getElementById("camId").value.trim(),

    name: document.getElementById("camName").value.trim(),

    location: document.getElementById("camLocation").value.trim(),

    stream_url: document.getElementById("camUrl").value.trim(),

    stream_type: "snapshot",

    enabled: document.getElementById("camEnabled").checked,

  };



  try {

    const url = editId ? `/api/admin/cameras/${encodeURIComponent(editId)}` : "/api/admin/cameras";

    const method = editId ? "PUT" : "POST";

    const res = await fetch(url, {

      method,

      headers: { "Content-Type": "application/json" },

      credentials: "include",

      body: JSON.stringify(payload),

    });

    const data = await res.json();

    if (!data.ok) throw new Error(data.error);

    hideCameraForm();

    loadCameras();

    checkCameraHealth();

  } catch (err) {

    alert("Erro: " + err.message);

  }

}



async function deleteCamera(id) {

  if (!confirm(`Excluir câmera "${id}"?`)) return;

  try {

    const res = await fetch(`/api/admin/cameras/${encodeURIComponent(id)}`, {

      method: "DELETE",

      credentials: "include",

    });

    const data = await res.json();

    if (!data.ok) throw new Error(data.error);

    loadCameras();

  } catch (err) {

    alert("Erro: " + err.message);

  }

}



async function approveUser(id) {

  await adminAction(`/api/admin/users/${id}/approve`, "Usuário liberado com sucesso!");

}



async function blockUser(id) {

  if (!confirm("Bloquear este usuário? Ele não poderá acessar o sistema.")) return;

  await adminAction(`/api/admin/users/${id}/block`, "Usuário bloqueado.");

}



async function unblockUser(id) {

  await adminAction(`/api/admin/users/${id}/unblock`, "Usuário desbloqueado. Libere o acesso para permitir uso.");

}



async function deleteUser(id, username) {

  if (!confirm(`Excluir permanentemente o usuário "${username}"?`)) return;

  try {

    const res = await fetch(`/api/admin/users/${id}`, {

      method: "DELETE",

      credentials: "include",

    });

    const data = await res.json();

    if (!data.ok) throw new Error(data.error);

    loadUsers();

  } catch (e) {

    alert("Erro: " + e.message);

  }

}



async function adminAction(url, successMsg) {

  try {

    const res = await fetch(url, {

      method: "POST",

      credentials: "include",

    });

    const data = await res.json();

    if (!data.ok) throw new Error(data.error);

    loadUsers();

  } catch (e) {

    alert("Erro: " + e.message);

  }

}



async function checkCameraHealth() {

  const el = document.getElementById("cameraHealth");

  try {

    const res = await fetch("/api/system/health", { credentials: "include" });

    const data = await res.json();

    if (data.ok) {

      el.innerHTML = `<span class="health-dot online"></span><span>Sistema online — ${data.cameras_online}/${data.cameras_total} câmeras ativas</span>`;

    } else {

      throw new Error("offline");

    }

  } catch {

    el.innerHTML = '<span class="health-dot offline"></span><span>Sistema offline ou sem câmeras configuradas</span>';

  }

}



function esc(str) {

  const d = document.createElement("div");

  d.textContent = str || "";

  return d.innerHTML;

}

