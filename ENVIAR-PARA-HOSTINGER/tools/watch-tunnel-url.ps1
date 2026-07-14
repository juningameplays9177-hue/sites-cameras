# Monitora log do cloudflared e grava URL em data/tunnel_url.txt
$ErrorActionPreference = "SilentlyContinue"
$root = Split-Path -Parent $PSScriptRoot
$tunnelFile = Join-Path $root "data\tunnel_url.txt"
$logFile = Join-Path $root "data\tunnel_err.log"
$dataDir = Join-Path $root "data"

if (-not (Test-Path $dataDir)) {
    New-Item -ItemType Directory -Path $dataDir | Out-Null
}

$deadline = (Get-Date).AddMinutes(3)
while ((Get-Date) -lt $deadline) {
    if (Test-Path $logFile) {
        $match = Select-String -Path $logFile -Pattern 'https://[a-z0-9-]+\.trycloudflare\.com' -AllMatches | Select-Object -Last 1
        if ($match) {
            $url = $match.Matches[0].Value.Trim()
            Set-Content -Path $tunnelFile -Value $url -Encoding UTF8 -NoNewline
            exit 0
        }
    }
    Start-Sleep -Seconds 2
}

exit 1
