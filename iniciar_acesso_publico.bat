@echo off
setlocal

set "ROOT=%~dp0"
set "IA_DIR=C:\Users\junin\Desktop\IA CAMERA"
set "CLOUDFLARED=%ROOT%bin\cloudflared.exe"

echo.
echo  HORYZON - Iniciando (servidor 24 horas)
echo.

call "%IA_DIR%\tools\parar_servidores.bat"

if not exist "%CLOUDFLARED%" (
    powershell -NoProfile -ExecutionPolicy Bypass -File "%ROOT%tools\install-cloudflared.ps1"
)

echo  [1/2] Iniciando servidor de cameras...
call "%ROOT%iniciar_camera_e_tunnel.bat"

echo  [2/2] Pronto!
echo  Mantenha o PC ligado. O tunel reinicia sozinho se cair.
echo.
pause
