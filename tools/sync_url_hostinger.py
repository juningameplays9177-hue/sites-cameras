#!/usr/bin/env python3
"""Envia URL do túnel do PC para a Hostinger (sem depender do navegador)."""
from __future__ import annotations

import sys
from pathlib import Path

sys.path.insert(0, str(Path(__file__).resolve().parent))
from tunnel_utils import push_to_hostinger, read_tunnel, read_username, tunnel_is_alive


def main() -> int:
    username = (sys.argv[1] if len(sys.argv) > 1 else read_username()).lower().strip()
    url = read_tunnel(require_alive=True)
    if not url:
        print("ERRO: Túnel não encontrado ou expirado. Rode horyzon-autostart.bat")
        return 1
    if not tunnel_is_alive(url):
        print(f"ERRO: Túnel inacessível: {url}")
        return 1
    print(f"Túnel ativo: {url}")
    try:
        result = push_to_hostinger(username, url)
    except Exception as exc:
        print(f"ERRO ao enviar para Hostinger: {exc}")
        return 1
    if result.get("ok"):
        print(f"OK! URL salva para usuário '{username}'.")
        print("Acesse: https://whitesmoke-koala-591025.hostingersite.com/login")
        return 0
    print("ERRO:", result.get("error", result))
    return 1


if __name__ == "__main__":
    raise SystemExit(main())
