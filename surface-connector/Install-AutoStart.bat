@echo off
title Pasang Auto-Mula PPDKU Kiosk Connector
cd /d "%~dp0"
echo Memasang PPDKU Kiosk Connector sebagai tugas latar belakang (auto-mula semasa log masuk)...
powershell.exe -NoProfile -ExecutionPolicy Bypass -File "%~dp0Install-AutoStart.ps1"
echo.
pause
