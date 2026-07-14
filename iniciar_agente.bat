@echo off
chcp 65001 >nul
title Horyzon — Agente do PC (cameras sob demanda)
setlocal

set "ROOT=%~dp0"
set "CLOUDFLARED=%ROOT%bin\cloudflared.exe"
set "AGENT_CONFIG=%ROOT%tools\cloudflare-agent-config.yml"

echo.
echo  HORYZON — Agente leve no PC
echo  As cameras NAO ficam ligadas 24h.
echo  Elas iniciam quando alguem acessa o site.
echo.

if not exist "%CLOUDFLARED%" (
    powershell -NoProfile -ExecutionPolicy Bypass -File "%ROOT%tools\install-cloudflared.ps1"
)

echo  [1/2] Iniciando agente (porta 8765)...
start "" /MIN python "%ROOT%tools\pc_agent.py"
timeout /t 2 /nobreak >nul

echo  [2/2] Tunel Cloudflare para o agente...
echo  Mantenha esta janela ABERTA enquanto o PC estiver ligado.
echo.
if exist "%AGENT_CONFIG%" (
    "%CLOUDFLARED%" tunnel --config "%AGENT_CONFIG%" run
) else (
    echo  Copie a URL https://....trycloudflare.com abaixo
    echo  e cole em config.php na Hostinger:
    echo    $pcAgentUrl = 'URL_AQUI';
    echo.
    "%CLOUDFLARED%" tunnel --url http://127.0.0.1:8765
)
pause
