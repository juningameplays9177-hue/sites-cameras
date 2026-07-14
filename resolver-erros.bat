@echo off
chcp 65001 >nul
title Horyzon — Resolver erros
cd /d "%~dp0"

echo.
echo  [1/4] Sincronizando arquivos para deploy...
powershell -NoProfile -Command ^
  "$r='%CD%'; $d='$r\ENVIAR-PARA-HOSTINGER';" ^
  "Copy-Item '$r\index.php','$r\config.php','$r\router.php','$r\check.php','$r\.htaccess' $d -Force -EA SilentlyContinue;" ^
  "Copy-Item '$r\lib','$r\views','$r\static','$r\tools' $d -Recurse -Force;" ^
  "if (Test-Path '$r\versao.php') { Copy-Item '$r\versao.php' $d -Force }"

echo  [2/4] Iniciando agente local (porta 8765)...
call iniciar_agente_silencioso.bat

echo  [3/4] Tentando deploy FTP (se ftp-config.json existir)...
if exist "ftp-config.json" (
  powershell -NoProfile -ExecutionPolicy Bypass -File "%~dp0deploy-ftp.ps1"
) else (
  echo.
  echo  FTP nao configurado. Crie ftp-config.json com dados do hPanel.
  echo  Modelo: ftp-config.example.json
  echo.
)

echo  [4/4] Abrindo site LOCAL (funciona sem Hostinger)...
start "" "http://127.0.0.1:8080/login"
start "Horyzon Local" cmd /k "%~dp0iniciar.bat"

echo.
echo  Pronto. Login local: teste / teste123
echo  Para corrigir o site online: configure FTP e rode este .bat de novo.
pause
