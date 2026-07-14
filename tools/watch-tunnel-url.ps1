# Monitora log do cloudflared e grava URL em data/tunnel_url.txt
$ErrorActionPreference = "SilentlyContinue"
$root = Split-Path -Parent $PSScriptRoot
$tunnelFile = Join-Path $root "data\tunnel_url.txt"
$logFile = Join-Path $root "data\tunnel_err.log"
$dataDir = Join-Path $root "data"

if (-not (Test-Path $dataDir)) {
    New-Item -ItemType Directory -Path $dataDir | Out-Null
}

while ($true) {
    if (Test-Path $logFile) {
        $match = Select-String -Path $logFile -Pattern 'https://[a-z0-9-]+\.trycloudflare\.com' -AllMatches | Select-Object -Last 1
        if ($match) {
            $url = $match.Matches[0].Value.Trim()
            $current = ""
            if (Test-Path $tunnelFile) {
                $current = (Get-Content $tunnelFile -Raw).Trim()
            }
            if ($url -ne $current) {
                Set-Content -Path $tunnelFile -Value $url -Encoding UTF8 -NoNewline
            }
        }
    }
    Start-Sleep -Seconds 3
}
