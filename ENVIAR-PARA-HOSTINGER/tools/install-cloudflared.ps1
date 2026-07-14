# Instala cloudflared para expor o servidor IA CAMERA na internet (sem abrir porta no roteador)
$ErrorActionPreference = "Stop"
$toolsDir = Split-Path -Parent $PSScriptRoot
$binDir = Join-Path $toolsDir "bin"
$exe = Join-Path $binDir "cloudflared.exe"

if (Test-Path $exe) {
    Write-Host "cloudflared ja instalado: $exe"
    & $exe --version
    exit 0
}

New-Item -ItemType Directory -Force -Path $binDir | Out-Null

Write-Host "Baixando cloudflared..."
$url = "https://github.com/cloudflare/cloudflared/releases/latest/download/cloudflared-windows-amd64.exe"
Invoke-WebRequest -Uri $url -OutFile $exe -UseBasicParsing

Write-Host "Instalado em: $exe"
& $exe --version
