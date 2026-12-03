$ErrorActionPreference = 'Stop'
$taskName = 'PPDKU-QMS-Kiosk-Connector'
$scriptDir = if ($PSScriptRoot) { $PSScriptRoot } elseif ($MyInvocation.MyCommand.Path) { Split-Path -Parent $MyInvocation.MyCommand.Path } else { (Get-Location).Path }
$scriptPath = Join-Path $scriptDir 'Start-PPDKUKioskConnector.ps1'

if (-not (Test-Path -LiteralPath $scriptPath)) {
    throw "Fail connector tidak ditemui: $scriptPath"
}

$action = New-ScheduledTaskAction `
    -Execute 'powershell.exe' `
    -Argument "-NoProfile -WindowStyle Hidden -ExecutionPolicy Bypass -File `"$scriptPath`"" `
    -WorkingDirectory $scriptDir

$currentUser = [System.Security.Principal.WindowsIdentity]::GetCurrent().Name
$trigger = New-ScheduledTaskTrigger -AtLogOn -User $currentUser
$principal = New-ScheduledTaskPrincipal -UserId $currentUser -LogonType Interactive -RunLevel Limited

$settings = New-ScheduledTaskSettingsSet `
    -AllowStartIfOnBatteries `
    -DontStopIfGoingOnBatteries `
    -ExecutionTimeLimit (New-TimeSpan -Seconds 0) `
    -RestartCount 3 `
    -RestartInterval (New-TimeSpan -Minutes 1) `
    -MultipleInstances IgnoreNew

Register-ScheduledTask `
    -TaskName $taskName `
    -Action $action `
    -Trigger $trigger `
    -Principal $principal `
    -Settings $settings `
    -Description 'Menjalankan PPDKU CloudQMS Kiosk Connector secara automatik di latar belakang semasa log masuk.' `
    -Force | Out-Null

Start-ScheduledTask -TaskName $taskName
Start-Sleep -Seconds 2

try {
    $health = Invoke-RestMethod -Uri 'http://127.0.0.1:17883/health' -TimeoutSec 5
    Write-Host "BERJAYA: Tugas latar belakang '$taskName' dipasang dan sedang berjalan." -ForegroundColor Green
    Write-Host "Pencetak aktif: $($health.printer) ($($health.printerStatus))" -ForegroundColor Cyan
} catch {
    Write-Host "Tugas '$taskName' telah dipasang untuk auto-mula semasa log masuk." -ForegroundColor Yellow
    Write-Host "Nota: Connector belum bertindak balas di 127.0.0.1:17883 — semak config.json anda." -ForegroundColor Yellow
}
