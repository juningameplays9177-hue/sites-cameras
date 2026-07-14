#!/usr/bin/env python3
"""
Agente no PC — inicia IA CAMERA + tunel quando o usuario faz login no site.
"""
from __future__ import annotations

import json
import os
import re
import subprocess
import threading
import time
import urllib.request
from http.server import BaseHTTPRequestHandler, ThreadingHTTPServer
from pathlib import Path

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
PUBLIC_BAT = ROOT / "iniciar_acesso_publico.bat"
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


def detect_tunnel_url() -> str | None:
    if TUNNEL_FILE.is_file():
        url = TUNNEL_FILE.read_text(encoding="utf-8", errors="ignore").strip()
        if url.startswith("http"):
            return url.rstrip("/")

    if TUNNEL_LOG.is_file():
        match = TUNNEL_RE.search(TUNNEL_LOG.read_text(encoding="utf-8", errors="ignore"))
        if match:
            url = match.group(0).rstrip("/")
            TUNNEL_FILE.write_text(url, encoding="utf-8")
            return url
    return None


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


def start_camera_tunnel() -> None:
    if not CLOUDFLARED.is_file():
        log("cloudflared nao instalado")
        return
    if detect_tunnel_url():
        return

    start_tunnel_watcher()
    log_file = str(TUNNEL_LOG)
    if CF_CONFIG.is_file():
        cmd = f'"{CLOUDFLARED}" tunnel --config "{CF_CONFIG}" run 2> "{log_file}"'
    else:
        cmd = f'"{CLOUDFLARED}" tunnel --url http://127.0.0.1:{CAMERA_PORT} 2> "{log_file}"'

    subprocess.Popen(
        ["cmd", "/c", "start", "", "/MIN", cmd],
        cwd=str(ROOT),
        creationflags=subprocess.CREATE_NO_WINDOW,
    )
    log("Tunel Cloudflare iniciado")


def ensure_on_login(timeout: int = 90) -> dict:
    tunnel_url = detect_tunnel_url()
    if camera_health():
        if not tunnel_url:
            start_camera_tunnel()
            tunnel_url = wait_tunnel_url(25)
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
        "tunnel_url": detect_tunnel_url(),
    }


def wait_tunnel_url(timeout: int) -> str | None:
    deadline = time.time() + timeout
    while time.time() < deadline:
        url = detect_tunnel_url()
        if url:
            return url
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
            self._json(
                200,
                {
                    "ok": True,
                    "agent": True,
                    "camera_online": camera_health(),
                    "tunnel_url": detect_tunnel_url(),
                },
            )
            return
        if path == "/tunnel-url":
            url = detect_tunnel_url()
            if url:
                self._json(200, {"ok": True, "url": url})
            else:
                self._json(404, {"ok": False, "code": "not_found"})
            return
        self._json(404, {"ok": False, "error": "Rota nao encontrada."})

    def do_POST(self) -> None:
        path = self.path.rstrip("/")
        if path not in ("/start", "/login"):
            self._json(404, {"ok": False, "error": "Rota nao encontrada."})
            return
        token = self.headers.get("X-Horyzon-Token", "")
        if token != SECRET:
            self._json(401, {"ok": False, "error": "Token invalido."})
            return

        started = trigger_login_background()
        tunnel_url = detect_tunnel_url()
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
    log(f"Agente v2 na porta {AGENT_PORT}")
    server = ThreadingHTTPServer(("127.0.0.1", AGENT_PORT), AgentHandler)
    try:
        server.serve_forever()
    except KeyboardInterrupt:
        log("Agente encerrado")
        server.shutdown()


if __name__ == "__main__":
    main()
