@echo off
setlocal
set "ROOT=%~dp0"
if not exist "%ROOT%data" mkdir "%ROOT%data"

for /f "tokens=5" %%P in ('netstat -ano ^| findstr ":8765" ^| findstr "LISTENING"') do (
    taskkill /PID %%P /F >nul 2>&1
)

start "" /MIN python "%ROOT%tools\pc_agent.py"
