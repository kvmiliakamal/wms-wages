@echo off
powershell -NoProfile -ExecutionPolicy Bypass -Command "$pidFile='%~dp0storage\logs\wms-server.pid'; if (Test-Path $pidFile) { $p = Get-Content $pidFile; Stop-Process -Id $p -Force -ErrorAction SilentlyContinue; Remove-Item $pidFile -Force }; Get-NetTCPConnection -LocalPort 8000 -State Listen -ErrorAction SilentlyContinue | ForEach-Object { Stop-Process -Id $_.OwningProcess -Force -ErrorAction SilentlyContinue }; Write-Host 'WMS background server stopped.' -ForegroundColor Yellow"
pause
