@echo off
setlocal
cd /d "%~dp0"
set "LOG=%~dp0data\tunnel_err.log"
if not exist "%~dp0data" mkdir "%~dp0data"

:loop
echo [%date% %time%] Iniciando cloudflared >> "%LOG%"
"%~dp0bin\cloudflared.exe" tunnel --url http://127.0.0.1:5000 >> "%LOG%" 2>&1
echo [%date% %time%] cloudflared encerrou, reiniciando em 5s >> "%LOG%"
ping 127.0.0.1 -n 6 >nul
goto loop
