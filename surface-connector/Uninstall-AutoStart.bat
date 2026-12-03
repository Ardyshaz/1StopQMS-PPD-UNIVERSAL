@echo off
title Nyahpasang Auto-Mula PPDKU Kiosk Connector
echo Menghentikan dan membuang tugas latar belakang PPDKU-QMS-Kiosk-Connector...
powershell.exe -NoProfile -ExecutionPolicy Bypass -Command "Stop-ScheduledTask -TaskName 'PPDKU-QMS-Kiosk-Connector' -ErrorAction SilentlyContinue; Unregister-ScheduledTask -TaskName 'PPDKU-QMS-Kiosk-Connector' -Confirm:$false -ErrorAction SilentlyContinue; Write-Host 'Selesai dinyahpasang.' -ForegroundColor Green"
echo.
pause
