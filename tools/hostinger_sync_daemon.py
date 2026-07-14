#!/usr/bin/env python3
"""Daemon em segundo plano: mantém URL do túnel sincronizada na Hostinger."""
from __future__ import annotations

import sys
import time
from pathlib import Path

sys.path.insert(0, str(Path(__file__).resolve().parent))
from tunnel_utils import (  # noqa: E402
    push_to_hostinger,
    read_tunnel,
    read_tunnel_raw,
    read_username,
    save_tunnel,
    tunnel_is_alive,
)

ROOT = Path(__file__).resolve().parent.parent
LOG = ROOT / "data" / "sync_daemon.log"
INTERVAL = 30


def log(msg: str) -> None:
    LOG.parent.mkdir(parents=True, exist_ok=True)
    line = f"[{time.strftime('%Y-%m-%d %H:%M:%S')}] {msg}\n"
    with LOG.open("a", encoding="utf-8") as f:
        f.write(line)


def main() -> None:
    username = read_username()
    last_url = ""
    log(f"Daemon iniciado (usuario={username})")

    while True:
        try:
            url = read_tunnel(require_alive=False)
            if url and tunnel_is_alive(url):
                save_tunnel(url)
                if url != last_url:
                    result = push_to_hostinger(username, url)
                    if result.get("ok"):
                        log(f"Sync OK: {url}")
                        last_url = url
                    else:
                        log(f"Sync falhou: {result}")
            elif read_tunnel_raw():
                log("Tunel expirado detectado — aguardando novo...")
                last_url = ""
        except Exception as exc:
            log(f"ERRO: {exc}")

        time.sleep(INTERVAL)


if __name__ == "__main__":
    main()
