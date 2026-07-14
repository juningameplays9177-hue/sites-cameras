@echo off
setlocal
set "ROOT=%~dp0"
set "IA_DIR=C:\Users\junin\Desktop\IA CAMERA"

if not exist "%ROOT%data" mkdir "%ROOT%data"

powershell -NoProfile -Command "try { $r = Invoke-WebRequest -Uri 'http://127.0.0.1:5000/api/health' -UseBasicParsing -TimeoutSec 2; if ($r.Content -match 'ok') { exit 0 } else { exit 1 } } catch { exit 1 }"
if %errorlevel%==0 goto camera_ok

cd /d "%IA_DIR%"
start "" /MIN python dashboard.py

set /a WAIT=0
:wait_cam
powershell -NoProfile -Command "try { $r = Invoke-WebRequest -Uri 'http://127.0.0.1:5000/api/health' -UseBasicParsing -TimeoutSec 2; if ($r.Content -match 'ok') { exit 0 } else { exit 1 } } catch { exit 1 }"
if %errorlevel%==0 goto camera_ok
set /a WAIT+=1
if %WAIT% GEQ 45 exit /b 1
ping 127.0.0.1 -n 3 >nul
goto wait_cam

:camera_ok
call "%ROOT%iniciar_tunnel.bat"
