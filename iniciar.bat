@echo off
set PHP_DIR=C:\Users\junin\AppData\Local\Microsoft\WinGet\Packages\PHP.PHP.8.3_Microsoft.Winget.Source_8wekyb3d8bbwe
set PATH=%PHP_DIR%;%PATH%
cd /d "%~dp0"
echo.
echo  Horyzon Security: http://127.0.0.1:8080
echo  Pressione Ctrl+C para parar
echo.
"%PHP_DIR%\php.exe" -c "%PHP_DIR%\php.ini" -S 127.0.0.1:8080 router.php
