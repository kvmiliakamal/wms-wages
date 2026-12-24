@echo off
set "STARTUP=%APPDATA%\Microsoft\Windows\Start Menu\Programs\Startup"
powershell -NoProfile -ExecutionPolicy Bypass -Command "$ws = New-Object -ComObject WScript.Shell; $sc = $ws.CreateShortcut('%STARTUP%\WMS-Server.lnk'); $sc.TargetPath = 'wscript.exe'; $sc.Arguments = '\"%~dp0start-wms-background.vbs\"'; $sc.WorkingDirectory = '%~dp0'; $sc.Save()"
wscript.exe "%~dp0start-wms-background.vbs"
echo.
echo WMS is now running silently in the background and will start automatically when Windows boots!
echo Open http://127.0.0.1:8000 on this PC (no terminal window needed).
echo.
pause
