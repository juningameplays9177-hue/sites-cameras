@echo off
setlocal
set "ROOT=%~dp0"

taskkill /IM cloudflared.exe /F >nul 2>&1
ping 127.0.0.1 -n 2 >nul

start "" /MIN powershell -NoProfile -ExecutionPolicy Bypass -File "%ROOT%tools\watch-tunnel-url.ps1"
start "" /MIN cmd /c "%ROOT%run_tunnel.bat"
