@echo off
setlocal
set "ROOT=%~dp0"
set "BAT=%ROOT%horyzon-autostart.bat"
set "TASK=HoryzonSecurity"

echo.
echo  HORYZON - Inicio automatico no login do Windows
echo.

if not exist "%BAT%" (
    echo  ERRO: horyzon-autostart.bat nao encontrado.
    pause
    exit /b 1
)

schtasks /query /tn "%TASK%" >nul 2>&1
if %errorlevel%==0 (
    echo  Removendo tarefa antiga...
    schtasks /delete /tn "%TASK%" /f >nul
)

echo  Criando tarefa agendada (login + 30s)...
schtasks /create /tn "%TASK%" /tr "\"%BAT%\"" /sc onlogon /delay 0000:30 /rl limited /f
if errorlevel 1 (
    echo  AVISO: sem permissao para Agendador de Tarefas.
    echo  Usando apenas pasta Inicializar do Windows...
)

set "STARTUP=%APPDATA%\Microsoft\Windows\Start Menu\Programs\Startup"
echo  Copiando atalho para pasta Inicializar...
powershell -NoProfile -Command "$s = New-Object -ComObject WScript.Shell; $l = $s.CreateShortcut('%STARTUP%\Horyzon Security.lnk'); $l.TargetPath = '%BAT%'; $l.WorkingDirectory = '%ROOT%'; $l.WindowStyle = 7; $l.Save()"

echo.
echo  OK! O Horyzon vai iniciar automaticamente no login.
echo  Atalho em: %STARTUP%
echo  Para testar agora: horyzon-autostart.bat
echo.
pause
