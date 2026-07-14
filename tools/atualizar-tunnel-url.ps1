# Atualiza config.php com a URL do tunel Cloudflare (le do log ou tunnel_url.txt)
$ErrorActionPreference = "Stop"
$root = Split-Path -Parent $PSScriptRoot
$configFile = Join-Path $root "config.php"
$tunnelFile = Join-Path $root "data\tunnel_url.txt"
$logFile = Join-Path $root "data\tunnel_err.log"

$url = $null
if (Test-Path $tunnelFile) {
    $url = (Get-Content $tunnelFile -Raw).Trim()
}
if (-not $url -and (Test-Path $logFile)) {
    $match = Select-String -Path $logFile -Pattern 'https://[a-z0-9-]+\.trycloudflare\.com' -AllMatches | Select-Object -Last 1
    if ($match) { $url = $match.Matches[0].Value }
}
if (-not $url) {
    Write-Host "URL do tunel nao encontrada. Rode iniciar_acesso_publico.bat primeiro."
    exit 1
}

Set-Content -Path $tunnelFile -Value $url -Encoding UTF8 -NoNewline
$content = Get-Content $configFile -Raw -Encoding UTF8
$content = $content -replace "\$cameraIpRemoto\s*=\s*'[^']*';", "`$cameraIpRemoto = '$url';"
Set-Content -Path $configFile -Value $content -Encoding UTF8 -NoNewline

Write-Host "config.php atualizado:"
Write-Host "  cameraIpRemoto = '$url'"
Write-Host ""
Write-Host "Envie config.php para public_html na Hostinger."
