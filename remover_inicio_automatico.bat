@echo off
schtasks /Delete /TN "HoryzonAcessoPublico" /F >nul 2>&1
schtasks /Delete /TN "HoryzonAgentePC" /F >nul 2>&1
schtasks /Delete /TN "HoryzonIACamera" /F >nul 2>&1
echo Tarefas de inicio automatico removidas.
pause
