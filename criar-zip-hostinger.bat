@echo off
title Horyzon - Criar ZIP para Hostinger
set "SRC=%~dp0ENVIAR-PARA-HOSTINGER"
set "ZIP=%~dp0horyzon-site.zip"
del "%ZIP%" 2>nul
powershell -NoProfile -Command "Compress-Archive -Path '%SRC%\*' -DestinationPath '%ZIP%' -Force"
explorer /select,"%ZIP%"
echo.
echo  1. hPanel -^> Websites -^> seu site -^> Gerenciador de arquivos
echo  2. Entre em public_html
echo  3. Envie horyzon-site.zip
echo  4. Extrair AQUI e substituir arquivos
echo  5. Teste: .../HOSTINGER-OK.txt
echo.
pause
