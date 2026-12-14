[CmdletBinding()]
param(
    [string]$ConfigPath = ''
)

$ErrorActionPreference = 'Stop'
Add-Type -AssemblyName System.Drawing
$scriptDir = if ($PSScriptRoot) { $PSScriptRoot } elseif ($MyInvocation.MyCommand.Path) { Split-Path -Parent $MyInvocation.MyCommand.Path } else { (Get-Location).Path }
if ([string]::IsNullOrWhiteSpace($ConfigPath)) {
    $ConfigPath = Join-Path $scriptDir 'config.json'
}

function Write-ConnectorLog {
    param([string]$Message)
    $stamp = Get-Date -Format 'yyyy-MM-dd HH:mm:ss'
    Write-Host "[$stamp] $Message"
}

function Read-ConnectorConfig {
    param([string]$Path)
    if (-not (Test-Path -LiteralPath $Path)) {
        throw "config.json tidak ditemui: $Path"
    }

    $value = Get-Content -LiteralPath $Path -Raw | ConvertFrom-Json
    foreach ($required in @('QmsUrl', 'DeviceToken', 'PrinterName', 'ListenAddress', 'ListenPort')) {
        if ([string]::IsNullOrWhiteSpace([string]$value.$required)) {
            throw "config.json tidak mempunyai nilai $required."
        }
    }
    if ($value.DeviceToken -like 'PASTE_*') {
        throw 'Masukkan token peranti sebenar dalam config.json sebelum memulakan connector.'
    }

    return $value
}

$config = Read-ConnectorConfig -Path $ConfigPath
$baseUrl = $config.QmsUrl.TrimEnd('/')
$listenerPrefix = "http://$($config.ListenAddress):$($config.ListenPort)/"
$publicDirectory = Join-Path $scriptDir 'public'
$templatePath = Join-Path $scriptDir 'receipt-template.json'

function Get-DefaultReceiptTemplate {
    return [ordered]@{
        paperPreset    = '58mm'
        paperWidthMm   = 58
        paperHeightMm  = 95
        marginMm       = 2
        fontFamily     = 'Arial'
        headerFontSize = 9
        titleFontSize  = 10
        numberFontSize = 34
        bodyFontSize   = 8
        alignment      = 'center'
        headerLine1    = 'PEJABAT PENDIDIKAN DAERAH'
        headerLine2    = 'CONTOH'
        ticketLabel    = 'NOMBOR GILIRAN'
        footerLine1    = 'Sila tunggu nombor anda dipanggil.'
        footerLine2    = 'Terima kasih.'
        showServiceType = $false
        showDateTime   = $true
        showDividers   = $true
        showLogo       = $true
        logoSizeMm     = 16
        logoDataUrl    = ''
        printerName    = ''
    }
}

function Get-WindowsPrinters {
    $list = @()
    $mapStatus = {
        param($rawStatus)
        $s = [string]$rawStatus
        if ($s -match 'Offline') { return @{ label = 'Luar Talian'; online = $false } }
        if ($s -match 'PaperOut') { return @{ label = 'Kertas Habis'; online = $false } }
        if ($s -match 'PaperJam') { return @{ label = 'Kertas Sangkut'; online = $false } }
        if ($s -match 'Error|DoorOpen|NoToner') { return @{ label = "Ralat ($s)"; online = $false } }
        if ($s -match 'Printing|Busy|Processing') { return @{ label = 'Sedang Mencetak'; online = $true } }
        if ($s -match 'Paused') { return @{ label = 'Dijeda (Paused)'; online = $false } }
        return @{ label = 'Sedia'; online = $true }
    }
    try {
        if (Get-Command Get-Printer -ErrorAction SilentlyContinue) {
            foreach ($p in (Get-Printer -ErrorAction Stop)) {
                $st = & $mapStatus $p.PrinterStatus
                $list += [ordered]@{
                    name   = [string]$p.Name
                    port   = [string]$p.PortName
                    driver = [string]$p.DriverName
                    status = $st.label
                    online = $st.online
                }
            }
        }
    } catch {
        # Fallback to System.Drawing installed printer list below.
    }
    if ($list.Count -eq 0) {
        foreach ($name in [System.Drawing.Printing.PrinterSettings]::InstalledPrinters) {
            $ps = New-Object System.Drawing.Printing.PrinterSettings
            $ps.PrinterName = [string]$name
            $list += [ordered]@{
                name   = [string]$name
                port   = ''
                driver = ''
                status = if ($ps.IsValid) { 'Sedia' } else { 'Tidak Sah' }
                online = [bool]$ps.IsValid
            }
        }
    }
    return $list
}

function Resolve-ActivePrinterName {
    param($Template = $null, [string]$OverrideName = '')
    if (-not [string]::IsNullOrWhiteSpace($OverrideName)) { return $OverrideName.Trim() }
    $tpl = if ($null -ne $Template) { $Template } else { Get-ReceiptTemplate }
    if (-not [string]::IsNullOrWhiteSpace([string]$tpl.printerName)) { return ([string]$tpl.printerName).Trim() }
    return [string]$config.PrinterName
}

function ConvertTo-SafeReceiptTemplate {
    param($InputObj)
    $d = Get-DefaultReceiptTemplate
    if ($null -eq $InputObj) { return $d }

    $pickNum = {
        param([string]$Key, [int]$Min, [int]$Max)
        $raw = $InputObj.$Key
        if ($null -eq $raw -or [string]::IsNullOrWhiteSpace([string]$raw)) { return $d[$Key] }
        $n = [int]$raw
        return [Math]::Min($Max, [Math]::Max($Min, $n))
    }
    $pickText = {
        param([string]$Key, [int]$MaxLen)
        $raw = $InputObj.$Key
        if ($null -eq $raw) { return [string]$d[$Key] }
        $s = ([string]$raw).Trim()
        if ($s.Length -gt $MaxLen) { return $s.Substring(0, $MaxLen) }
        return $s
    }
    $pickBool = {
        param([string]$Key)
        $raw = $InputObj.$Key
        if ($null -eq $raw) { return [bool]$d[$Key] }
        return [bool]$raw
    }

    $allowedFonts = @('Arial', 'Segoe UI', 'Calibri', 'Tahoma', 'Consolas')
    $font = [string]$InputObj.fontFamily
    if ($font -notin $allowedFonts) { $font = $d.fontFamily }

    $align = [string]$InputObj.alignment
    if ($align -notin @('center', 'left')) { $align = $d.alignment }

    $preset = [string]$InputObj.paperPreset
    if ($preset -notin @('58mm', '72mm', '80mm', 'custom')) { $preset = $d.paperPreset }

    return [ordered]@{
        paperPreset     = $preset
        paperWidthMm    = & $pickNum 'paperWidthMm' 44 85
        paperHeightMm   = & $pickNum 'paperHeightMm' 65 200
        marginMm        = & $pickNum 'marginMm' 0 10
        fontFamily      = $font
        headerFontSize  = & $pickNum 'headerFontSize' 7 16
        titleFontSize   = & $pickNum 'titleFontSize' 8 18
        numberFontSize  = & $pickNum 'numberFontSize' 22 52
        bodyFontSize    = & $pickNum 'bodyFontSize' 7 14
        alignment       = $align
        headerLine1     = & $pickText 'headerLine1' 60
        headerLine2     = & $pickText 'headerLine2' 60
        ticketLabel     = & $pickText 'ticketLabel' 40
        footerLine1     = & $pickText 'footerLine1' 120
        footerLine2     = & $pickText 'footerLine2' 120
        showServiceType = & $pickBool 'showServiceType'
        showDateTime    = & $pickBool 'showDateTime'
        showDividers    = & $pickBool 'showDividers'
        showLogo        = & $pickBool 'showLogo'
        logoSizeMm      = & $pickNum 'logoSizeMm' 8 40
        logoDataUrl     = $(
            $rawLogo = [string]$InputObj.logoDataUrl
            if ($rawLogo -match '^data:image/(png|jpeg|jpg);base64,[A-Za-z0-9+/=]+$' -and $rawLogo.Length -le 450000) { $rawLogo } else { '' }
        )
        printerName     = & $pickText 'printerName' 120
    }
}

function Get-ReceiptTemplate {
    if (Test-Path -LiteralPath $templatePath) {
        try {
            $parsed = Get-Content -LiteralPath $templatePath -Raw -Encoding UTF8 | ConvertFrom-Json
            return ConvertTo-SafeReceiptTemplate -InputObj $parsed
        } catch {
            Write-ConnectorLog "Gagal baca receipt-template.json, guna tetapan lalai: $($_.Exception.Message)"
        }
    }
    return Get-DefaultReceiptTemplate
}

function Save-ReceiptTemplate {
    param($InputObj)
    $safe = ConvertTo-SafeReceiptTemplate -InputObj $InputObj
    $json = $safe | ConvertTo-Json -Depth 4
    [IO.File]::WriteAllText($templatePath, $json, [Text.UTF8Encoding]::new($false))
    return $safe
}

function Write-JsonResponse {
    param($Context, [int]$StatusCode, $Body)
    $bytes = [Text.Encoding]::UTF8.GetBytes(($Body | ConvertTo-Json -Depth 8 -Compress))
    $Context.Response.StatusCode = $StatusCode
    $Context.Response.ContentType = 'application/json; charset=utf-8'
    $Context.Response.ContentEncoding = [Text.Encoding]::UTF8
    $Context.Response.ContentLength64 = $bytes.Length
    $Context.Response.OutputStream.Write($bytes, 0, $bytes.Length)
    $Context.Response.Close()
}

function Write-StaticResponse {
    param($Context, [string]$Path, [string]$ContentType)
    $bytes = [IO.File]::ReadAllBytes($Path)
    $Context.Response.StatusCode = 200
    $Context.Response.ContentType = $ContentType
    $Context.Response.Headers['Cache-Control'] = 'no-store'
    $Context.Response.ContentLength64 = $bytes.Length
    $Context.Response.OutputStream.Write($bytes, 0, $bytes.Length)
    $Context.Response.Close()
}

function Get-RequestJson {
    param($Request)
    $reader = New-Object IO.StreamReader($Request.InputStream, $Request.ContentEncoding)
    try {
        $raw = $reader.ReadToEnd()
        if ([string]::IsNullOrWhiteSpace($raw)) { throw 'Badan permintaan kosong.' }
        return $raw | ConvertFrom-Json
    } finally {
        $reader.Dispose()
    }
}

function Invoke-QmsRequest {
    param([string]$Method, [string]$Path, $Body = $null)
    $headers = @{ 'X-QMS-Kiosk-Token' = [string]$config.DeviceToken; Accept = 'application/json' }
    $params = @{ Uri = "$baseUrl$Path"; Method = $Method; Headers = $headers; TimeoutSec = 20; ErrorAction = 'Stop' }
    if ($null -ne $Body) {
        $params.ContentType = 'application/json'
        $params.Body = $Body | ConvertTo-Json -Depth 8 -Compress
    }
    return Invoke-RestMethod @params
}

function Get-TicketFromQms {
    param([int]$TicketId)
    return (Invoke-QmsRequest -Method 'GET' -Path "/api/kiosk/tickets/$TicketId").ticket
}

function Report-PrintResult {
    param([int]$TicketId, [bool]$Printed, [string]$ErrorMessage = '')
    $status = if ($Printed) { 'PRINTED' } else { 'FAILED' }
    $body = @{ status = $status }
    if (-not $Printed) { $body.error = $ErrorMessage.Substring(0, [Math]::Min(500, $ErrorMessage.Length)) }
    try {
        Invoke-QmsRequest -Method 'POST' -Path "/api/kiosk/tickets/$TicketId/print-result" -Body $body | Out-Null
    } catch {
        # Ticket remains in QMS. Do not hide a print outcome merely because reporting failed.
        Write-ConnectorLog "Tidak dapat lapor status cetakan tiket ${TicketId}: $($_.Exception.Message)"
    }
}

function Print-Ticket {
    param($Ticket, $TemplateOverride = $null, [string]$PrinterNameOverride = '')
    $tpl = if ($null -ne $TemplateOverride) { ConvertTo-SafeReceiptTemplate -InputObj $TemplateOverride } else { Get-ReceiptTemplate }
    $targetPrinter = Resolve-ActivePrinterName -Template $tpl -OverrideName $PrinterNameOverride
    $printer = New-Object System.Drawing.Printing.PrinterSettings
    $printer.PrinterName = $targetPrinter
    if (-not $printer.IsValid) {
        throw "Printer Windows '$targetPrinter' tidak tersedia."
    }
    $widthHundredths = [int][Math]::Round(($tpl.paperWidthMm / 25.4) * 100)
    $heightHundredths = [int][Math]::Round(($tpl.paperHeightMm / 25.4) * 100)
    $marginHundredths = [int][Math]::Round(($tpl.marginMm / 25.4) * 100)

    $document = New-Object System.Drawing.Printing.PrintDocument
    $document.PrinterSettings = $printer
    $document.DocumentName = "PPDKU Ticket $($Ticket.ticket_no)"
    # Send one explicit portrait receipt page sized to the selected paper width/height
    # so the driver does not split/cut one ticket into multiple jobs.
    $document.DefaultPageSettings.PaperSize = New-Object System.Drawing.Printing.PaperSize("PPDKU Queue $($tpl.paperWidthMm)mm", $widthHundredths, $heightHundredths)
    $document.DefaultPageSettings.Margins = New-Object System.Drawing.Printing.Margins($marginHundredths, $marginHundredths, $marginHundredths, $marginHundredths)
    $document.DefaultPageSettings.Landscape = $false
    $document.OriginAtMargins = $true
    $printTicket = $Ticket
    $printTpl = $tpl
    $printPage = {
        param($sender, $event)
        $graphics = $event.Graphics
        $width = [float]$event.MarginBounds.Width
        $format = New-Object System.Drawing.StringFormat
        $format.Alignment = if ($printTpl.alignment -eq 'left') { [System.Drawing.StringAlignment]::Near } else { [System.Drawing.StringAlignment]::Center }
        $format.Trimming = [System.Drawing.StringTrimming]::Word

        $drawLine = {
            param([string]$Text, $Font, [float]$Y, [float]$Gap = 3)
            if ([string]::IsNullOrWhiteSpace($Text)) { return $Y }
            $measured = $graphics.MeasureString($Text, $Font, [int][Math]::Max(40, $width), $format)
            $rect = New-Object System.Drawing.RectangleF(0, $Y, $width, ($measured.Height + 2))
            $graphics.DrawString($Text, $Font, [System.Drawing.Brushes]::Black, $rect, $format)
            return $Y + $measured.Height + $Gap
        }
        $drawDivider = {
            param([float]$Y)
            if (-not $printTpl.showDividers) { return $Y }
            $pen = New-Object System.Drawing.Pen([System.Drawing.Color]::Black, 1)
            $pen.DashStyle = [System.Drawing.Drawing2D.DashStyle]::Dash
            try {
                $graphics.DrawLine($pen, 2, $Y + 2, [Math]::Max(10, $width - 2), $Y + 2)
            } finally {
                $pen.Dispose()
            }
            return $Y + 7
        }

        $headerFont = New-Object System.Drawing.Font([string]$printTpl.fontFamily, [float]$printTpl.headerFontSize, [System.Drawing.FontStyle]::Bold)
        $titleFont = New-Object System.Drawing.Font([string]$printTpl.fontFamily, [float]$printTpl.titleFontSize, [System.Drawing.FontStyle]::Bold)
        $numberFont = New-Object System.Drawing.Font([string]$printTpl.fontFamily, [float]$printTpl.numberFontSize, [System.Drawing.FontStyle]::Bold)
        $bodyFont = New-Object System.Drawing.Font([string]$printTpl.fontFamily, [float]$printTpl.bodyFontSize, [System.Drawing.FontStyle]::Regular)
        $boldFont = New-Object System.Drawing.Font([string]$printTpl.fontFamily, [float]$printTpl.headerFontSize, [System.Drawing.FontStyle]::Bold)
        $logoImage = $null
        $logoStream = $null
        try {
            $y = [float]4
            if ($printTpl.showLogo) {
                try {
                    if (-not [string]::IsNullOrWhiteSpace([string]$printTpl.logoDataUrl) -and ([string]$printTpl.logoDataUrl) -match '^data:image/(png|jpeg|jpg);base64,(.+)$') {
                        $logoBytes = [Convert]::FromBase64String($Matches[2])
                        $logoStream = New-Object System.IO.MemoryStream(, $logoBytes)
                        $logoImage = [System.Drawing.Image]::FromStream($logoStream)
                    } else {
                        $defaultLogoPath = Join-Path $publicDirectory 'logo.png'
                        if (Test-Path -LiteralPath $defaultLogoPath) {
                            $logoBytes = [IO.File]::ReadAllBytes($defaultLogoPath)
                            $logoStream = New-Object System.IO.MemoryStream(, $logoBytes)
                            $logoImage = [System.Drawing.Image]::FromStream($logoStream)
                        }
                    }
                    if ($null -ne $logoImage -and $logoImage.Height -gt 0) {
                        $targetH = [float][Math]::Round(($printTpl.logoSizeMm / 25.4) * 100)
                        $aspect = [float]$logoImage.Width / [float]$logoImage.Height
                        $targetW = $targetH * $aspect
                        if ($targetW -gt $width) {
                            $targetW = $width
                            $targetH = $targetW / $aspect
                        }
                        $logoX = if ($printTpl.alignment -eq 'left') { [float]0 } else { [float][Math]::Max(0, ($width - $targetW) / 2) }
                        $graphics.DrawImage($logoImage, $logoX, $y, $targetW, $targetH)
                        $y += $targetH + 4
                    }
                } catch {
                    # Do not fail ticket print if logo decode fails.
                }
            }
            $y = & $drawLine ([string]$printTpl.headerLine1) $headerFont $y 2
            $y = & $drawLine ([string]$printTpl.headerLine2) $headerFont $y 4
            $y = & $drawDivider $y
            $y = & $drawLine ([string]$printTpl.ticketLabel) $titleFont $y 2
            $y = & $drawLine ([string]$printTicket.ticket_no) $numberFont $y 2
            $y = & $drawLine ("Kaunter $($printTicket.counter_code) - $($printTicket.counter_name)") $boldFont $y 2
            if ($printTpl.showServiceType -and -not [string]::IsNullOrWhiteSpace([string]$printTicket.service_type)) {
                $y = & $drawLine ([string]$printTicket.service_type) $bodyFont $y 2
            }
            if ($printTpl.showDateTime) {
                $issued = [DateTimeOffset]::Parse([string]$printTicket.issued_at).ToLocalTime().ToString('dd/MM/yyyy hh:mm tt')
                $y = & $drawLine $issued $bodyFont $y 4
            }
            $y = & $drawDivider $y
            $y = & $drawLine ([string]$printTpl.footerLine1) $bodyFont $y 2
            $y = & $drawLine ([string]$printTpl.footerLine2) $bodyFont $y 2
            $event.HasMorePages = $false
        } finally {
            if ($null -ne $logoImage) { $logoImage.Dispose() }
            if ($null -ne $logoStream) { $logoStream.Dispose() }
            $format.Dispose(); $headerFont.Dispose(); $titleFont.Dispose(); $numberFont.Dispose(); $bodyFont.Dispose(); $boldFont.Dispose()
        }
    }.GetNewClosure()
    $document.add_PrintPage($printPage)
    try {
        $document.Print()
    } finally {
        $document.Dispose()
    }
}

function Issue-And-Print {
    param($Payload)
    if ($Payload.counter -notin @('A', 'B') -or [string]$Payload.request_id -notmatch '^[a-f0-9]{64}$') {
        throw 'Permintaan kiosk tidak sah.'
    }
    $ticket = (Invoke-QmsRequest -Method 'POST' -Path '/api/kiosk/tickets' -Body @{ counter = [string]$Payload.counter; request_id = [string]$Payload.request_id }).ticket
    try {
        Print-Ticket -Ticket $ticket
        Report-PrintResult -TicketId ([int]$ticket.id) -Printed $true
        return @{ ticket = $ticket; printed = $true }
    } catch {
        $message = $_.Exception.Message
        Report-PrintResult -TicketId ([int]$ticket.id) -Printed $false -ErrorMessage $message
        return @{ ticket = $ticket; printed = $false; error = $message }
    }
}

if (-not (Test-Path -LiteralPath $publicDirectory)) { throw "Folder public connector tidak ditemui: $publicDirectory" }
$listener = New-Object System.Net.HttpListener
$listener.Prefixes.Add($listenerPrefix)
$listener.Start()
Write-ConnectorLog "PPDKU Kiosk Connector berjalan di $listenerPrefix menggunakan printer '$($config.PrinterName)'."

try {
    while ($listener.IsListening) {
        $context = $listener.GetContext()
        try {
            $path = $context.Request.Url.AbsolutePath
            if ($context.Request.HttpMethod -eq 'GET' -and ($path -eq '/' -or $path -eq '/index.html')) {
                Write-StaticResponse -Context $context -Path (Join-Path $publicDirectory 'index.html') -ContentType 'text/html; charset=utf-8'
                continue
            }
            if ($context.Request.HttpMethod -eq 'GET' -and $path -eq '/app.css') {
                Write-StaticResponse -Context $context -Path (Join-Path $publicDirectory 'app.css') -ContentType 'text/css; charset=utf-8'
                continue
            }
            if ($context.Request.HttpMethod -eq 'GET' -and $path -eq '/app.js') {
                Write-StaticResponse -Context $context -Path (Join-Path $publicDirectory 'app.js') -ContentType 'application/javascript; charset=utf-8'
                continue
            }
            if ($context.Request.HttpMethod -eq 'GET' -and ($path -eq '/designer' -or $path -eq '/designer.html')) {
                Write-StaticResponse -Context $context -Path (Join-Path $publicDirectory 'designer.html') -ContentType 'text/html; charset=utf-8'
                continue
            }
            if ($context.Request.HttpMethod -eq 'GET' -and $path -eq '/designer.css') {
                Write-StaticResponse -Context $context -Path (Join-Path $publicDirectory 'designer.css') -ContentType 'text/css; charset=utf-8'
                continue
            }
            if ($context.Request.HttpMethod -eq 'GET' -and $path -eq '/designer.js') {
                Write-StaticResponse -Context $context -Path (Join-Path $publicDirectory 'designer.js') -ContentType 'application/javascript; charset=utf-8'
                continue
            }
            if ($context.Request.HttpMethod -eq 'GET' -and $path -eq '/logo.png') {
                Write-StaticResponse -Context $context -Path (Join-Path $publicDirectory 'logo.png') -ContentType 'image/png'
                continue
            }
            if ($context.Request.HttpMethod -eq 'GET' -and $path -eq '/health') {
                $activePrinter = Resolve-ActivePrinterName
                $printers = @(Get-WindowsPrinters)
                $matched = $printers | Where-Object { $_.name -eq $activePrinter } | Select-Object -First 1
                Write-JsonResponse -Context $context -StatusCode 200 -Body @{
                    ok            = $true
                    printer       = $activePrinter
                    printerOnline = if ($null -ne $matched) { [bool]$matched.online } else { $false }
                    printerStatus = if ($null -ne $matched) { [string]$matched.status } else { 'Tidak Ditemui' }
                }
                continue
            }
            if ($context.Request.HttpMethod -eq 'GET' -and $path -eq '/printers') {
                Write-JsonResponse -Context $context -StatusCode 200 -Body @{
                    active   = Resolve-ActivePrinterName
                    printers = @(Get-WindowsPrinters)
                }
                continue
            }
            if ($context.Request.HttpMethod -eq 'GET' -and $path -eq '/counters') {
                $countersResp = Invoke-QmsRequest -Method 'GET' -Path '/api/kiosk/counters'
                Write-JsonResponse -Context $context -StatusCode 200 -Body $countersResp
                continue
            }
            if ($context.Request.HttpMethod -eq 'GET' -and $path -eq '/receipt-template') {
                $tpl = Get-ReceiptTemplate
                Write-JsonResponse -Context $context -StatusCode 200 -Body @{
                    template = $tpl
                    defaults = Get-DefaultReceiptTemplate
                    printer  = Resolve-ActivePrinterName -Template $tpl
                    printers = @(Get-WindowsPrinters)
                }
                continue
            }
            if ($context.Request.HttpMethod -eq 'POST' -and $path -eq '/receipt-template') {
                $payload = Get-RequestJson -Request $context.Request
                $saved = Save-ReceiptTemplate -InputObj $payload
                $activePrinter = Resolve-ActivePrinterName -Template $saved
                Write-ConnectorLog "Templat resit dikemas kini ($($saved.paperWidthMm)mm x $($saved.paperHeightMm)mm, font $($saved.fontFamily), pencetak '$activePrinter')."
                Write-JsonResponse -Context $context -StatusCode 200 -Body @{ ok = $true; template = $saved; printer = $activePrinter }
                continue
            }
            if ($context.Request.HttpMethod -eq 'POST' -and $path -eq '/test-print') {
                $payload = Get-RequestJson -Request $context.Request
                $sampleTicket = [pscustomobject]@{
                    ticket_no    = if ($payload.sampleTicketNo) { [string]$payload.sampleTicketNo } else { '1001' }
                    counter_code = if ($payload.sampleCounterCode) { [string]$payload.sampleCounterCode } else { 'A' }
                    counter_name = if ($payload.sampleCounterName) { [string]$payload.sampleCounterName } else { 'Sekolah Rendah' }
                    service_type = if ($payload.sampleServiceType) { [string]$payload.sampleServiceType } else { 'Sekolah Rendah' }
                    issued_at    = (Get-Date).ToString('o')
                }
                $tplOverride = if ($payload.template) { $payload.template } else { $null }
                $printerOverride = if ($payload.printerName) { [string]$payload.printerName } else { '' }
                $usedPrinter = Resolve-ActivePrinterName -Template $tplOverride -OverrideName $printerOverride
                Print-Ticket -Ticket $sampleTicket -TemplateOverride $tplOverride -PrinterNameOverride $printerOverride
                Write-ConnectorLog "Cetakan ujian resit berjaya dihantar ke '$usedPrinter' (tanpa tiket QMS)."
                Write-JsonResponse -Context $context -StatusCode 200 -Body @{ ok = $true; printed = $true; printer = $usedPrinter }
                continue
            }
            if ($context.Request.HttpMethod -eq 'POST' -and $path -eq '/issue') {
                $result = Issue-And-Print -Payload (Get-RequestJson -Request $context.Request)
                Write-JsonResponse -Context $context -StatusCode $(if ($result.printed) { 201 } else { 502 }) -Body $result
                continue
            }
            if ($context.Request.HttpMethod -eq 'POST' -and $path -eq '/reprint') {
                $payload = Get-RequestJson -Request $context.Request
                $ticketId = [int]$payload.ticket_id
                if ($ticketId -lt 1) { throw 'ticket_id tidak sah.' }
                $ticket = Get-TicketFromQms -TicketId $ticketId
                try {
                    Print-Ticket -Ticket $ticket
                    Report-PrintResult -TicketId $ticketId -Printed $true
                    Write-JsonResponse -Context $context -StatusCode 200 -Body @{ ticket = $ticket; printed = $true }
                } catch {
                    $message = $_.Exception.Message
                    Report-PrintResult -TicketId $ticketId -Printed $false -ErrorMessage $message
                    Write-JsonResponse -Context $context -StatusCode 502 -Body @{ ticket = $ticket; printed = $false; error = $message }
                }
                continue
            }
            Write-JsonResponse -Context $context -StatusCode 404 -Body @{ error = 'Tidak dijumpai.' }
        } catch {
            Write-ConnectorLog "Ralat permintaan: $($_.Exception.Message)"
            if ($context.Response.OutputStream.CanWrite) {
                Write-JsonResponse -Context $context -StatusCode 502 -Body @{ error = 'Tidak dapat menghubungi QMS atau pencetak. Sila maklumkan petugas.' }
            }
        }
    }
} finally {
    if ($listener.IsListening) { $listener.Stop() }
    $listener.Close()
}
