@echo off
title PPDKU Kiosk Connector
cd /d "%~dp0"
echo Memulakan PPDKU Kiosk Connector...
powershell.exe -NoProfile -ExecutionPolicy Bypass -File "%~dp0Start-PPDKUKioskConnector.ps1"
if errorlevel 1 (
    echo.
    echo Connector berhenti dengan ralat. Sila semak mesej di atas.
    pause
)
