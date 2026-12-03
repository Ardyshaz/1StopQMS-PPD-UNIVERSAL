@echo off
title PPDKU Kiosk — Chrome Full Screen
set "CHROME=%ProgramFiles%\Google\Chrome\Application\chrome.exe"
if not exist "%CHROME%" set "CHROME=%ProgramFiles(x86)%\Google\Chrome\Application\chrome.exe"
if not exist "%CHROME%" set "CHROME=%LocalAppData%\Google\Chrome\Application\chrome.exe"

if not exist "%CHROME%" (
    echo Google Chrome tidak ditemui. Membuka dalam pelayar lalai...
    start "" "http://127.0.0.1:17883/"
    exit /b 0
)

start "" "%CHROME%" --kiosk --no-first-run --disable-pinch --overscroll-history-navigation=0 --disable-session-crashed-bubble --disable-translate --disable-features=Translate,TranslateUI "http://127.0.0.1:17883/"
