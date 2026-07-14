# Deploy Horyzon para Hostinger via FTP (contorna 403 do navegador)
param(
    [string]$ConfigPath = "$PSScriptRoot\ftp-config.json"
)

$ErrorActionPreference = 'Stop'

if (-not (Test-Path $ConfigPath)) {
    @"
{
  "host": "ftp.hostinger.com",
  "user": "SEU_USUARIO_FTP",
  "password": "SUA_SENHA_FTP",
  "remotePath": "/public_html",
  "port": 21
}
"@ | Set-Content -Path "$PSScriptRoot\ftp-config.example.json" -Encoding UTF8
    Write-Host ""
    Write-Host "Crie o arquivo ftp-config.json com seus dados FTP do hPanel." -ForegroundColor Yellow
    Write-Host "Modelo: ftp-config.example.json" -ForegroundColor Yellow
    Write-Host "hPanel -> Arquivos -> Contas FTP -> Criar conta" -ForegroundColor Cyan
    exit 1
}

$cfg = Get-Content $ConfigPath -Raw | ConvertFrom-Json
$src = Join-Path $PSScriptRoot 'ENVIAR-PARA-HOSTINGER'
if (-not (Test-Path $src)) { throw "Pasta ENVIAR-PARA-HOSTINGER nao encontrada" }

$skip = @('instalar.php', 'ftp-config.json', 'ftp-config.example.json', 'SE-403-LEIA-ISTO.txt', 'teste-upload.txt')
$files = Get-ChildItem $src -Recurse -File | Where-Object { $_.Name -notin $skip }

function Upload-FtpFile {
    param($LocalFile, $RemotePath, $Cfg)
    $uri = "ftp://$($Cfg.host):$($Cfg.port)$RemotePath"
    $req = [System.Net.FtpWebRequest]::Create($uri)
    $req.Method = [System.Net.WebRequestMethods+Ftp]::UploadFile
    $req.Credentials = New-Object System.Net.NetworkCredential($Cfg.user, $Cfg.password)
    $req.UseBinary = $true
    $req.UsePassive = $true
    $bytes = [System.IO.File]::ReadAllBytes($LocalFile)
    $req.ContentLength = $bytes.Length
    $stream = $req.GetRequestStream()
    $stream.Write($bytes, 0, $bytes.Length)
    $stream.Close()
    $resp = $req.GetResponse()
    $resp.Close()
}

function Ensure-FtpDir {
    param($RemoteDir, $Cfg)
    $uri = "ftp://$($Cfg.host):$($Cfg.port)$RemoteDir"
    try {
        $req = [System.Net.FtpWebRequest]::Create($uri)
        $req.Method = [System.Net.WebRequestMethods+Ftp]::MakeDirectory
        $req.Credentials = New-Object System.Net.NetworkCredential($Cfg.user, $Cfg.password)
        $req.UsePassive = $true
        $resp = $req.GetResponse()
        $resp.Close()
    } catch { }
}

$base = $cfg.remotePath.TrimEnd('/')
Write-Host "Conectando FTP $($cfg.host) ..." -ForegroundColor Cyan
Write-Host "Enviando $($files.Count) arquivos para $base" -ForegroundColor Cyan

$ok = 0
foreach ($f in $files) {
    $rel = $f.FullName.Substring($src.Length).TrimStart('\').Replace('\', '/')
    $remote = "$base/$rel"
    $remoteDir = ($remote -replace '/[^/]+$', '')
    if ($remoteDir) {
        $parts = $remoteDir.Trim('/').Split('/')
        $build = ''
        foreach ($p in $parts) {
            if (-not $p) { continue }
            $build += "/$p"
            Ensure-FtpDir $build $cfg
        }
    }
    Upload-FtpFile $f.FullName $remote $cfg
    $ok++
    Write-Host "  OK $rel"
}

Write-Host ""
Write-Host "Deploy concluido: $ok arquivos." -ForegroundColor Green
Write-Host "Teste: https://whitesmoke-koala-591025.hostingersite.com/versao.php" -ForegroundColor Green
