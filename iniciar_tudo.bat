@echo off
chcp 65001 >nul
title Horyzon — Iniciar tudo no PC
cd /d "%~dp0"
echo.
echo  Iniciando agente local (porta 8765)...
call iniciar_agente_silencioso.bat
timeout /t 2 /nobreak >nul
echo.
echo  Pronto! Agora acesse o site na Hostinger e faca login.
echo  Mantenha este PC ligado.
echo.
pause
