@echo off
title WMS — Wages Management System (Standalone Server)
powershell -NoProfile -ExecutionPolicy Bypass -File "%~dp0start-wms.ps1" %*
pause
