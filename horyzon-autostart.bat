@echo off
setlocal
set "ROOT=%~dp0"
cd /d "%ROOT%"

if not exist "%ROOT%data" mkdir "%ROOT%data"
echo [%date% %time%] Horyzon autostart >> "%ROOT%data\auto_start.log"

echo  [1/4] Agente local...
call "%ROOT%iniciar_agente_silencioso.bat"
ping 127.0.0.1 -n 4 >nul

echo  [2/4] IA CAMERA + tunel Cloudflare...
start "" /MIN cmd /c "%ROOT%iniciar_camera_e_tunnel.bat"
ping 127.0.0.1 -n 15 >nul

echo  [3/4] Sincronizacao automatica com Hostinger...
start "" /MIN python "%ROOT%tools\hostinger_sync_daemon.py"

echo  [4/4] Aguardando tunel ativo (ate 2 min)...
set /a W=0
:wait_tunnel
python -c "import sys; sys.path.insert(0, r'%ROOT%tools'); from tunnel_utils import read_tunnel; u=read_tunnel(True); sys.exit(0 if u else 1)" >nul 2>&1
if %errorlevel%==0 goto sync_now
set /a W+=1
if %W% GEQ 60 goto sync_now
ping 127.0.0.1 -n 3 >nul
goto wait_tunnel

:sync_now
python "%ROOT%tools\sync_url_hostinger.py" >> "%ROOT%data\auto_start.log" 2>&1
echo [%date% %time%] Autostart concluido >> "%ROOT%data\auto_start.log"
