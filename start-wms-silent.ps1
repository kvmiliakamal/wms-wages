param(
    [int]$Port = 8000
)

$ErrorActionPreference = 'Stop'
$root = Split-Path -Parent $MyInvocation.MyCommand.Path
Set-Location $root

# Skip starting a duplicate instance if port 8000 is already listening on 0.0.0.0
$existing = Get-NetTCPConnection -LocalPort $Port -State Listen -ErrorAction SilentlyContinue |
    Where-Object { $_.LocalAddress -eq '0.0.0.0' -or $_.LocalAddress -eq '::' }
if ($existing) { exit 0 }

$php = (Get-Command php -ErrorAction SilentlyContinue | Select-Object -ExpandProperty Source -First 1)
if (-not $php) {
    foreach ($candidate in @('C:\php\php.exe', 'C:\Program Files\PHP\php.exe', 'C:\xampp\php\php.exe')) {
        if (Test-Path $candidate) { $php = $candidate; break }
    }
}
if (-not $php) { exit 1 }

$dbFile = Join-Path $root 'database\database.sqlite'
if (-not (Test-Path $dbFile)) { New-Item -ItemType File -Path $dbFile -Force | Out-Null }

& $php artisan migrate --force | Out-Null

$pidFile = Join-Path $root 'storage\logs\wms-server.pid'
$proc = Start-Process -FilePath $php `
    -ArgumentList '-S', "0.0.0.0:$Port", '-t', 'public', 'server.php' `
    -WorkingDirectory $root `
    -WindowStyle Hidden `
    -PassThru

Set-Content -Path $pidFile -Value $proc.Id -Encoding ASCII
