#!/usr/bin/env python3
"""Utilitários compartilhados para túnel Cloudflare e sync Hostinger."""
from __future__ import annotations

import json
import re
import urllib.request
from pathlib import Path

ROOT = Path(__file__).resolve().parent.parent
TUNNEL_FILE = ROOT / "data" / "tunnel_url.txt"
TUNNEL_LOG = ROOT / "data" / "tunnel_err.log"
USERNAME_FILE = ROOT / "data" / "pc_username.txt"
SITE = "https://whitesmoke-koala-591025.hostingersite.com"
TUNNEL_RE = re.compile(r"https://[a-z0-9-]+\.trycloudflare\.com", re.I)
SECRET = "hzs_sync_" + __import__("hashlib").sha256(b"horyzon-whitesmoke-2026").hexdigest()[:24]


def tunnel_is_alive(url: str, timeout: int = 8) -> bool:
    if not url or not url.startswith("http"):
        return False
    try:
        req = urllib.request.Request(
            f"{url.rstrip('/')}/api/health",
            headers={"User-Agent": "HoryzonTunnelCheck/1.0"},
        )
        with urllib.request.urlopen(req, timeout=timeout) as resp:
            data = json.loads(resp.read().decode("utf-8", errors="ignore"))
            return bool(data.get("ok"))
    except Exception:
        return False


def read_tunnel_raw() -> str | None:
    if TUNNEL_FILE.is_file():
        url = TUNNEL_FILE.read_text(encoding="utf-8", errors="ignore").strip()
        if url.startswith("http"):
            return url.rstrip("/")
    if TUNNEL_LOG.is_file():
        matches = TUNNEL_RE.findall(TUNNEL_LOG.read_text(encoding="utf-8", errors="ignore"))
        if matches:
            return matches[-1].rstrip("/")
    return None


def clear_tunnel_cache() -> None:
    if TUNNEL_FILE.is_file():
        TUNNEL_FILE.unlink(missing_ok=True)


def read_tunnel(require_alive: bool = True) -> str | None:
    url = read_tunnel_raw()
    if not url:
        return None
    if require_alive and not tunnel_is_alive(url):
        clear_tunnel_cache()
        url = read_tunnel_raw()
        if not url or not tunnel_is_alive(url):
            return None
    if url and TUNNEL_FILE.parent.exists():
        TUNNEL_FILE.write_text(url, encoding="utf-8")
    return url


def save_tunnel(url: str) -> None:
    TUNNEL_FILE.parent.mkdir(parents=True, exist_ok=True)
    TUNNEL_FILE.write_text(url.rstrip("/"), encoding="utf-8")


def read_username(default: str = "teste") -> str:
    if USERNAME_FILE.is_file():
        name = USERNAME_FILE.read_text(encoding="utf-8", errors="ignore").strip().lower()
        if name:
            return name
    return default


def save_username(username: str) -> None:
    USERNAME_FILE.parent.mkdir(parents=True, exist_ok=True)
    USERNAME_FILE.write_text(username.strip().lower(), encoding="utf-8")


def push_to_hostinger(username: str, url: str, timeout: int = 20) -> dict:
    payload = json.dumps(
        {"username": username, "url": url.rstrip("/"), "secret": SECRET}
    ).encode("utf-8")
    req = urllib.request.Request(
        f"{SITE}/api/pc-server/push-url",
        data=payload,
        headers={"Content-Type": "application/json"},
        method="POST",
    )
    with urllib.request.urlopen(req, timeout=timeout) as resp:
        return json.loads(resp.read().decode("utf-8"))
