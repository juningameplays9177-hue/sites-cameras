@echo off
setlocal

set "ROOT=%~dp0"
set "IA_DIR=C:\Users\junin\Desktop\IA CAMERA"
set "LOG=%ROOT%data\auto_start.log"

if not exist "%ROOT%data" mkdir "%ROOT%data"
echo [%date% %time%] Inicio automatico 24h >> "%LOG%"

call "%IA_DIR%\tools\parar_servidores.bat" >> "%LOG%" 2>&1

if not exist "%ROOT%bin\cloudflared.exe" (
    powershell -NoProfile -ExecutionPolicy Bypass -File "%ROOT%tools\install-cloudflared.ps1" >> "%LOG%" 2>&1
)

cd /d "%IA_DIR%"
start "" /MIN python dashboard.py
ping 127.0.0.1 -n 9 >nul

echo  Aguardando servidor de cameras...
set /a WAIT=0
:wait_health
powershell -NoProfile -Command "try { $r = Invoke-WebRequest -Uri 'http://127.0.0.1:5000/api/health' -UseBasicParsing -TimeoutSec 2; if ($r.Content -match 'ok') { exit 0 } else { exit 1 } } catch { exit 1 }"
if %errorlevel%==0 goto health_ok
set /a WAIT+=1
if %WAIT% GEQ 45 goto health_fail
ping 127.0.0.1 -n 3 >nul
goto wait_health

:health_fail
echo [%date% %time%] ERRO: servidor nao respondeu >> "%LOG%"
exit /b 1

:health_ok
call "%ROOT%iniciar_tunnel.bat"
echo [%date% %time%] IA CAMERA + tunel iniciados (24h) >> "%LOG%"
