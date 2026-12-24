@echo off
set "STARTUP=%APPDATA%\Microsoft\Windows\Start Menu\Programs\Startup"
if exist "%STARTUP%\WMS-Server.lnk" del /f /q "%STARTUP%\WMS-Server.lnk"
call "%~dp0stop-wms.bat"
echo WMS auto-start removed.
