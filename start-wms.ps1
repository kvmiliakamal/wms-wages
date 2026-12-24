param(
    [int]$Port = 8000
)

$ErrorActionPreference = 'Stop'
$root = Split-Path -Parent $MyInvocation.MyCommand.Path
Set-Location $root

# Locate PHP executable without needing XAMPP Apache/MySQL services
$php = (Get-Command php -ErrorAction SilentlyContinue | Select-Object -ExpandProperty Source -First 1)
if (-not $php) {
    foreach ($candidate in @('C:\php\php.exe', 'C:\Program Files\PHP\php.exe', 'C:\xampp\php\php.exe')) {
        if (Test-Path $candidate) { $php = $candidate; break }
    }
}
if (-not $php) {
    Write-Host 'PHP was not found. Install PHP 8.2+ (e.g. winget install PHP.PHP) and run again.' -ForegroundColor Red
    exit 1
}

# Ensure SQLite database exists when using standalone SQLite mode
$dbFile = Join-Path $root 'database\database.sqlite'
if (-not (Test-Path $dbFile)) {
    New-Item -ItemType File -Path $dbFile -Force | Out-Null
}

Write-Host 'Checking database migrations...' -ForegroundColor Cyan
& $php artisan migrate --force

# Detect LAN IPv4 address for mobile phone access on the same Wi-Fi
$lanIp = Get-NetIPAddress -AddressFamily IPv4 -ErrorAction SilentlyContinue |
    Where-Object {
        $_.IPAddress -notlike '127.*' -and
        $_.IPAddress -notlike '169.254.*' -and
        $_.InterfaceAlias -notmatch 'vEthernet|Loopback|Virtual|WSL|Bluetooth'
    } |
    Sort-Object InterfaceMetric |
    Select-Object -ExpandProperty IPAddress -First 1

Write-Host ''
Write-Host '==========================================================' -ForegroundColor Green
Write-Host '  WMS - Wages Management System (No XAMPP Required)' -ForegroundColor Green
Write-Host '==========================================================' -ForegroundColor Green
Write-Host ("  This PC:       http://127.0.0.1:{0}" -f $Port)
if ($lanIp) {
    Write-Host ("  Mobile (WiFi): http://{0}:{1}" -f $lanIp, $Port) -ForegroundColor Yellow
    Write-Host ("  Mobile API:    http://{0}:{1}/api/v1" -f $lanIp, $Port) -ForegroundColor Yellow
} else {
    Write-Host ("  Mobile (WiFi): http://<YOUR-PC-IP>:{0}" -f $Port) -ForegroundColor Yellow
}
Write-Host ''
Write-Host '  Tip: On your phone browser, open the Mobile URL and tap' -ForegroundColor Gray
Write-Host '       "Add to Home Screen" to use WMS like a mobile app.' -ForegroundColor Gray
Write-Host '  Press Ctrl+C to stop the server.' -ForegroundColor Gray
Write-Host '==========================================================' -ForegroundColor Green
Write-Host ''

& $php artisan serve --host=0.0.0.0 --port=$Port
