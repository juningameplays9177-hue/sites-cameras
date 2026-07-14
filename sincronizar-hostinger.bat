@echo off
chcp 65001 >nul
title Horyzon — Sincronizar PC com Hostinger
cd /d "%~dp0"

echo.
echo  [1/3] Agente local...
call iniciar_agente_silencioso.bat
timeout /t 2 /nobreak >nul

echo  [2/3] Servidor de cameras + tunel...
if not exist "data\tunnel_url.txt" (
  start "" /MIN cmd /c "%~dp0iniciar_camera_e_tunnel.bat"
  echo  Aguardando tunel (ate 90s)...
  set /a W=0
  :wait_tunnel
  if exist "data\tunnel_url.txt" goto have_tunnel
  set /a W+=1
  if %W% GEQ 45 goto no_tunnel
  timeout /t 2 /nobreak >nul
  goto wait_tunnel
  :no_tunnel
  echo  AVISO: tunel ainda nao detectado. Continuando...
)
:have_tunnel

echo  [3/3] Enviando URL ativa para Hostinger...
python "%~dp0tools\sync_url_hostinger.py" teste
if errorlevel 1 (
  echo.
  echo  Tunel expirado ou inacessivel. Reiniciando...
  python -c "import urllib.request,json; urllib.request.urlopen(urllib.request.Request('http://127.0.0.1:8765/restart-tunnel',data=b'{}',headers={'X-Horyzon-Token':'horyzon-agent-2026','Content-Type':'application/json'},method='POST'),timeout=50)" 2>nul
  timeout /t 45 /nobreak >nul
  python "%~dp0tools\sync_url_hostinger.py" teste
)

echo.
echo  Pronto! Agora faca login no site.
start "" "https://whitesmoke-koala-591025.hostingersite.com/login"
pause
