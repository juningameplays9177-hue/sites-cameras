#!/usr/bin/env python3
"""
Agente no PC — inicia IA CAMERA + tunel quando o usuario faz login no site.
"""
from __future__ import annotations

import json
import os
import re
import subprocess
import sys
import threading
import time
import urllib.request
from http.server import BaseHTTPRequestHandler, ThreadingHTTPServer
from pathlib import Path

sys.path.insert(0, str(Path(__file__).resolve().parent))
from tunnel_utils import (  # noqa: E402
    clear_tunnel_cache,
    push_to_hostinger,
    read_tunnel,
    read_tunnel_raw,
    read_username,
    save_tunnel,
    save_username,
    tunnel_is_alive,
)

ROOT = Path(__file__).resolve().parent.parent
DATA = ROOT / "data"
LOG = DATA / "pc_agent.log"
LOCK = DATA / "pc_agent_start.lock"
BAT_LOCK = DATA / "pc_server_bat.lock"
TUNNEL_FILE = DATA / "tunnel_url.txt"
TUNNEL_LOG = DATA / "tunnel_err.log"
WATCH_PS1 = ROOT / "tools" / "watch-tunnel-url.ps1"

IA_DIR = Path(os.environ.get("HORYZON_IA_DIR", r"C:\Users\junin\Desktop\IA CAMERA"))
IA_EXE = IA_DIR / "dist" / "main" / "main.exe"
IA_SCRIPT = IA_DIR / "dashboard.py"
PUBLIC_BAT = ROOT / "iniciar_camera_e_tunnel.bat"
TUNNEL_BAT = ROOT / "iniciar_tunnel.bat"
CLOUDFLARED = ROOT / "bin" / "cloudflared.exe"
CF_CONFIG = ROOT / "tools" / "cloudflare-config.yml"

CAMERA_PORT = 5000
AGENT_PORT = 8765
SECRET = os.environ.get("HORYZON_AGENT_SECRET", "horyzon-agent-2026")
TUNNEL_RE = re.compile(r"https://[a-z0-9-]+\.trycloudflare\.com", re.I)
_login_thread: threading.Thread | None = None


def log(msg: str) -> None:
    DATA.mkdir(parents=True, exist_ok=True)
    line = f"[{time.strftime('%Y-%m-%d %H:%M:%S')}] {msg}\n"
    with LOG.open("a", encoding="utf-8") as f:
        f.write(line)


def camera_health() -> bool:
    try:
        with urllib.request.urlopen(f"http://127.0.0.1:{CAMERA_PORT}/api/health", timeout=3) as r:
            data = json.loads(r.read().decode())
            return bool(data.get("ok"))
    except Exception:
        return False


def is_recent_lock(path: Path, seconds: int = 30) -> bool:
    if not path.exists():
        return False
    age = time.time() - path.stat().st_mtime
    if age > 120:
        path.unlink(missing_ok=True)
        return False
    return age < seconds


def detect_tunnel_url(require_alive: bool = True) -> str | None:
    url = read_tunnel(require_alive=require_alive)
    if url:
        return url
    if require_alive:
        raw = read_tunnel_raw()
        if raw and not tunnel_is_alive(raw):
            log(f"Tunel expirado removido: {raw}")
            clear_tunnel_cache()
    return None


def restart_tunnel() -> None:
    clear_tunnel_cache()
    try:
        subprocess.run(
            ["taskkill", "/IM", "cloudflared.exe", "/F"],
            capture_output=True,
            creationflags=subprocess.CREATE_NO_WINDOW,
        )
    except Exception:
        pass
    tunnel_bat = ROOT / "iniciar_tunnel.bat"
    if tunnel_bat.is_file():
        subprocess.Popen(
            ["cmd", "/c", str(tunnel_bat)],
            cwd=str(ROOT),
            creationflags=subprocess.CREATE_NO_WINDOW,
        )
        log("iniciar_tunnel.bat disparado")
    else:
        start_camera_tunnel()
    log("Tunel reiniciado (URL antiga expirada)")


def launch_public_bat(force: bool = False) -> bool:
    if not PUBLIC_BAT.is_file():
        log(f"BAT nao encontrado: {PUBLIC_BAT}")
        return False
    if force and BAT_LOCK.exists():
        BAT_LOCK.unlink(missing_ok=True)
    if is_recent_lock(BAT_LOCK, 30):
        return True
    DATA.mkdir(parents=True, exist_ok=True)
    BAT_LOCK.touch()
    try:
        subprocess.Popen(
            ["cmd", "/c", "start", "", "/MIN", str(PUBLIC_BAT)],
            cwd=str(ROOT),
            creationflags=subprocess.CREATE_NO_WINDOW,
        )
        log("iniciar_acesso_publico.bat disparado")
        return True
    except Exception as exc:
        log(f"ERRO ao iniciar BAT: {exc}")
        return False


def start_camera() -> bool:
    if is_recent_lock(LOCK, 30):
        return False
    LOCK.touch()

    if IA_EXE.is_file():
        cwd = str(IA_EXE.parent)
        cmd = ["cmd", "/c", "start", "", "/MIN", str(IA_EXE)]
    elif IA_SCRIPT.is_file():
        cwd = str(IA_DIR)
        cmd = ["cmd", "/c", "start", "", "/MIN", "python", str(IA_SCRIPT)]
    else:
        log(f"ERRO: IA CAMERA nao encontrado em {IA_DIR}")
        return False

    try:
        subprocess.Popen(cmd, cwd=cwd, creationflags=subprocess.CREATE_NO_WINDOW)
        log("IA CAMERA iniciado")
        return True
    except Exception as exc:
        log(f"ERRO ao iniciar IA CAMERA: {exc}")
        return False


def start_tunnel_watcher() -> None:
    if WATCH_PS1.is_file():
        subprocess.Popen(
            [
                "powershell",
                "-NoProfile",
                "-ExecutionPolicy",
                "Bypass",
                "-WindowStyle",
                "Hidden",
                "-File",
                str(WATCH_PS1),
            ],
            cwd=str(ROOT),
            creationflags=subprocess.CREATE_NO_WINDOW,
        )


def sync_tunnel_to_hostinger(url: str | None = None) -> bool:
    url = url or detect_tunnel_url(require_alive=True)
    if not url:
        return False
    username = read_username()
    try:
        result = push_to_hostinger(username, url)
        if result.get("ok"):
            log(f"URL sincronizada na Hostinger para {username}")
            return True
        log(f"Sync Hostinger falhou: {result}")
    except Exception as exc:
        log(f"ERRO sync Hostinger: {exc}")
    return False


def start_camera_tunnel() -> None:
    if TUNNEL_BAT.is_file():
        subprocess.Popen(
            ["cmd", "/c", str(TUNNEL_BAT)],
            cwd=str(ROOT),
            creationflags=subprocess.CREATE_NO_WINDOW,
        )
        log("iniciar_tunnel.bat disparado")
        return
    if not CLOUDFLARED.is_file():
        log("cloudflared nao instalado")
        return
    alive = detect_tunnel_url(require_alive=True)
    if alive:
        return
    start_tunnel_watcher()
    subprocess.Popen(
        ["cmd", "/c", str(ROOT / "run_tunnel.bat")],
        cwd=str(ROOT),
        creationflags=subprocess.CREATE_NO_WINDOW,
    )
    log("run_tunnel.bat disparado")


def ensure_on_login(timeout: int = 90) -> dict:
    tunnel_url = detect_tunnel_url(require_alive=True)
    if camera_health():
        if not tunnel_url:
            start_camera_tunnel()
            tunnel_url = wait_tunnel_url(25)
        if tunnel_url:
            sync_tunnel_to_hostinger(tunnel_url)
        return {
            "ok": True,
            "started": False,
            "message": "IA CAMERA ja estava online.",
            "tunnel_url": tunnel_url,
        }

    launch_public_bat(force=True)
    start_camera()

    deadline = time.time() + timeout
    while time.time() < deadline:
        if camera_health():
            start_camera_tunnel()
            tunnel_url = wait_tunnel_url(30)
            if tunnel_url:
                sync_tunnel_to_hostinger(tunnel_url)
            return {
                "ok": True,
                "started": True,
                "message": "Servidor iniciado no login.",
                "tunnel_url": tunnel_url,
            }
        time.sleep(2)

    return {
        "ok": False,
        "started": True,
        "code": "starting",
        "message": "IA CAMERA ainda carregando.",
        "tunnel_url": detect_tunnel_url(require_alive=False),
    }


def wait_tunnel_url(timeout: int) -> str | None:
    deadline = time.time() + timeout
    while time.time() < deadline:
        url = detect_tunnel_url(require_alive=True)
        if url:
            save_tunnel(url)
            return url
        raw = read_tunnel_raw()
        if raw:
            save_tunnel(raw)
        time.sleep(2)
    return None


def trigger_login_background() -> bool:
    global _login_thread
    if _login_thread and _login_thread.is_alive():
        return False

    def worker() -> None:
        try:
            ensure_on_login(timeout=90)
        except Exception as exc:
            log(f"ERRO login background: {exc}")

    _login_thread = threading.Thread(target=worker, daemon=True)
    _login_thread.start()
    log("Login em segundo plano iniciado")
    return True


class AgentHandler(BaseHTTPRequestHandler):
    server_version = "HoryzonPCAgent/2.0"

    def log_message(self, fmt: str, *args) -> None:
        log(f"{self.address_string()} {fmt % args}")

    def _cors(self) -> None:
        self.send_header("Access-Control-Allow-Origin", "*")
        self.send_header("Access-Control-Allow-Methods", "GET, POST, OPTIONS")
        self.send_header("Access-Control-Allow-Headers", "Content-Type, X-Horyzon-Token")
        self.send_header("Access-Control-Allow-Private-Network", "true")

    def do_OPTIONS(self) -> None:
        self.send_response(204)
        self._cors()
        self.end_headers()

    def _json(self, code: int, payload: dict) -> None:
        body = json.dumps(payload, ensure_ascii=False).encode("utf-8")
        self.send_response(code)
        self.send_header("Content-Type", "application/json; charset=utf-8")
        self._cors()
        self.send_header("Content-Length", str(len(body)))
        self.end_headers()
        self.wfile.write(body)

    def do_GET(self) -> None:
        path = self.path.rstrip("/")
        if path == "/health":
            tunnel = detect_tunnel_url(require_alive=True)
            stale = read_tunnel_raw() if not tunnel else None
            self._json(
                200,
                {
                    "ok": True,
                    "agent": True,
                    "version": 3,
                    "camera_online": camera_health(),
                    "tunnel_url": tunnel,
                    "tunnel_stale": stale,
                    "tunnel_alive": tunnel is not None,
                },
            )
            return
        if path == "/tunnel-url":
            url = detect_tunnel_url(require_alive=True)
            if url:
                self._json(200, {"ok": True, "url": url, "alive": True})
            else:
                stale = read_tunnel_raw()
                self._json(
                    404,
                    {
                        "ok": False,
                        "code": "not_found" if not stale else "tunnel_expired",
                        "stale_url": stale,
                    },
                )
            return
        self._json(404, {"ok": False, "error": "Rota nao encontrada."})

    def _read_json_body(self) -> dict:
        length = int(self.headers.get("Content-Length", "0") or "0")
        if length <= 0:
            return {}
        try:
            raw = self.rfile.read(length)
            data = json.loads(raw.decode("utf-8"))
            return data if isinstance(data, dict) else {}
        except Exception:
            return {}

    def do_POST(self) -> None:
        path = self.path.rstrip("/")
        if path == "/restart-tunnel":
            token = self.headers.get("X-Horyzon-Token", "")
            if token != SECRET:
                self._json(401, {"ok": False, "error": "Token invalido."})
                return
            restart_tunnel()
            tunnel_url = wait_tunnel_url(40)
            if tunnel_url:
                sync_tunnel_to_hostinger(tunnel_url)
            self._json(
                202,
                {
                    "ok": True,
                    "message": "Tunel reiniciado.",
                    "tunnel_url": tunnel_url,
                    "tunnel_alive": tunnel_url is not None,
                },
            )
            return

        if path not in ("/start", "/login", "/sync"):
            self._json(404, {"ok": False, "error": "Rota nao encontrada."})
            return
        token = self.headers.get("X-Horyzon-Token", "")
        if token != SECRET:
            self._json(401, {"ok": False, "error": "Token invalido."})
            return

        body = self._read_json_body()
        username = str(body.get("username", "")).strip().lower()
        if username:
            save_username(username)

        if path == "/sync":
            tunnel_url = detect_tunnel_url(require_alive=True)
            if not tunnel_url and read_tunnel_raw():
                restart_tunnel()
                tunnel_url = wait_tunnel_url(35)
            synced = sync_tunnel_to_hostinger(tunnel_url) if tunnel_url else False
            self._json(
                200 if synced else 202,
                {
                    "ok": synced or tunnel_url is not None,
                    "synced": synced,
                    "tunnel_url": tunnel_url,
                    "camera_online": camera_health(),
                },
            )
            return

        stale = read_tunnel_raw()
        if stale and not tunnel_is_alive(stale):
            restart_tunnel()

        started = trigger_login_background()
        tunnel_url = detect_tunnel_url(require_alive=False)
        self._json(
            202,
            {
                "ok": True,
                "started": started,
                "message": "Servidor iniciando no seu PC.",
                "tunnel_url": tunnel_url,
                "camera_online": camera_health(),
            },
        )


def main() -> None:
    DATA.mkdir(parents=True, exist_ok=True)
    stale = read_tunnel_raw()
    if stale and not tunnel_is_alive(stale):
        log(f"Tunel expirado na inicializacao: {stale}")
        clear_tunnel_cache()
    log(f"Agente v2 na porta {AGENT_PORT}")
    server = ThreadingHTTPServer(("127.0.0.1", AGENT_PORT), AgentHandler)
    try:
        server.serve_forever()
    except KeyboardInterrupt:
        log("Agente encerrado")
        server.shutdown()


if __name__ == "__main__":
    main()
