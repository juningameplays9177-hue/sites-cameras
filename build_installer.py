#!/usr/bin/env python3
import base64
import json
import os
import zlib

ROOT = os.path.join(os.path.dirname(__file__), "ENVIAR-PARA-HOSTINGER")
SKIP = {"LEIA-ME.txt", "HOSTINGER-OK.txt", "instalar.php", "build_installer.py"}

files = {}
for dirpath, _, filenames in os.walk(ROOT):
    for fn in filenames:
        if fn in SKIP:
            continue
        full = os.path.join(dirpath, fn)
        rel = os.path.relpath(full, ROOT).replace("\\", "/")
        with open(full, "rb") as f:
            files[rel] = base64.b64encode(f.read()).decode("ascii")

payload = base64.b64encode(
    zlib.compress(json.dumps(files).encode("utf-8"), 9)
).decode("ascii")

installer = f"""<?php
/**
 * INSTALADOR HORYZON — acesse UMA VEZ:
 * https://whitesmoke-koala-591025.hostingersite.com/instalar.php?senha=admin123
 * Depois APAGUE este arquivo.
 */
header('Content-Type: text/html; charset=utf-8');
if (($_GET['senha'] ?? '') !== 'admin123') {{
    http_response_code(403);
    echo '<h1>Acesso negado</h1><p>Use: instalar.php?senha=admin123</p>';
    exit;
}}
$payload = '{payload}';
$raw = @gzuncompress(base64_decode($payload));
$data = json_decode($raw, true);
if (!is_array($data)) {{
    die('<h1>Erro</h1><p>Falha ao decodificar pacote.</p>');
}}
$root = __DIR__;
$ok = 0;
foreach ($data as $path => $b64) {{
    $full = $root . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $path);
    $dir = dirname($full);
    if (!is_dir($dir)) {{
        mkdir($dir, 0755, true);
    }}
    file_put_contents($full, base64_decode($b64));
    $ok++;
}}
echo '<!DOCTYPE html><html><head><meta charset="utf-8"><title>Instalado</title></head><body style="font-family:sans-serif;padding:40px;background:#0a0e17;color:#f1f5f9">';
echo '<h1>✅ Horyzon instalado!</h1>';
echo '<p><strong>' . $ok . '</strong> arquivos atualizados na pasta: ' . htmlspecialchars($root) . '</p>';
echo '<p><a href="/versao.php" style="color:#3b82f6">Testar versao.php</a> &nbsp;|&nbsp; <a href="/login" style="color:#3b82f6">Ir ao Login</a></p>';
echo '<p style="color:#ef4444;margin-top:24px"><strong>IMPORTANTE: apague instalar.php agora pelo Gerenciador de arquivos!</strong></p>';
echo '</body></html>';
"""

out = os.path.join(ROOT, "instalar.php")
with open(out, "w", encoding="utf-8", newline="\n") as f:
    f.write(installer)

print(f"OK: {out}")
print(f"Tamanho: {os.path.getsize(out):,} bytes")
