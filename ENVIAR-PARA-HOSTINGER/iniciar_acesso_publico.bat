@echo off
chcp 65001 >nul
title Horyzon — Acesso publico (IA CAMERA + Tunnel 24h)
setlocal

set "ROOT=%~dp0"
set "IA_DIR=C:\Users\junin\Desktop\IA CAMERA"
set "CLOUDFLARED=%ROOT%bin\cloudflared.exe"

echo.
echo  HORYZON — Iniciando (servidor 24 horas)
echo.

call "%IA_DIR%\tools\parar_servidores.bat"

if not exist "%CLOUDFLARED%" (
    powershell -NoProfile -ExecutionPolicy Bypass -File "%ROOT%tools\install-cloudflared.ps1"
)

echo  [1/3] Iniciando servidor de cameras (python dashboard.py)...
cd /d "%IA_DIR%"
start "" /MIN python dashboard.py

echo  [2/3] Aguardando servidor...
set /a WAIT=0
:wait_health
powershell -NoProfile -Command "try { $r = Invoke-WebRequest -Uri 'http://127.0.0.1:5000/api/health' -UseBasicParsing -TimeoutSec 2; if ($r.Content -match 'ok') { exit 0 } else { exit 1 } } catch { exit 1 }"
if %errorlevel%==0 goto health_ok
set /a WAIT+=1
if %WAIT% GEQ 45 (
    echo  ERRO: servidor nao respondeu.
    pause
    exit /b 1
)
timeout /t 2 /nobreak >nul
goto wait_health

:health_ok
echo  Servidor OK.
echo  [3/3] Tunel Cloudflare...
echo  Mantenha esta janela ABERTA (sistema 24 horas).
echo.
if not exist "%ROOT%data" mkdir "%ROOT%data"
start "" /MIN powershell -NoProfile -ExecutionPolicy Bypass -File "%ROOT%tools\watch-tunnel-url.ps1"
if exist "%ROOT%tools\cloudflare-config.yml" (
    "%CLOUDFLARED%" tunnel --config "%ROOT%tools\cloudflare-config.yml" run 2> "%ROOT%data\tunnel_err.log"
) else (
    "%CLOUDFLARED%" tunnel --url http://127.0.0.1:5000 2> "%ROOT%data\tunnel_err.log"
)
pause
