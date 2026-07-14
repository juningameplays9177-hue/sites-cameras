@echo off
title Instalar inicio automatico - Horyzon + IA CAMERA (24h)
echo.
echo  Configura inicio AUTOMATICO ao ligar o Windows:
echo  - Servidor IA CAMERA (porta 5000) — 24 horas
echo  - Tunel Cloudflare (acesso publico)
echo.
echo  Execute UMA VEZ como Administrador.
echo.

set "ROOT=%~dp0"
set "BAT=%ROOT%iniciar_automatico.bat"
set "TASK=HoryzonAcessoPublico"

if not exist "%BAT%" (
    echo ERRO: iniciar_automatico.bat nao encontrado.
    pause
    exit /b 1
)

schtasks /Delete /TN "%TASK%" /F >nul 2>&1

schtasks /Create /TN "%TASK%" /SC ONLOGON /RL HIGHEST /F /TR "\"%BAT%\""

if errorlevel 1 (
    echo ERRO. Clique com botao direito ^> Executar como administrador.
    pause
    exit /b 1
)

echo.
echo  PRONTO! Ao ligar o PC, IA CAMERA + tunel iniciam sozinhos (24h).
echo.
echo  Iniciando agora...
call "%BAT%"
echo.
echo  Verifique o log: data\auto_start.log
echo.
pause
