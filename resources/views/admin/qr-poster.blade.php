<!doctype html>
<html lang="ms" translate="no" class="notranslate">
<head>
    <meta charset="utf-8">
    <meta name="google" content="notranslate">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Poster QR Check-In — 1Stop QMS | {{ config('qms.org_short_name') }}</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Outfit:wght@700;800;900&family=Plus+Jakarta+Sans:wght@500;600;700;800&display=swap" rel="stylesheet">
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="poster-body poster-size-a4">
    <div class="poster-toolbar">
        <a class="button secondary btn-sm" href="{{ route('admin') }}#qr-tickets">← Kembali ke Admin</a>
        <div class="poster-size-switch" role="group" aria-label="Pilih saiz cetakan">
            <button type="button" class="chip-btn" data-poster-size="a6" aria-pressed="false">A6 (105×148mm)</button>
            <button type="button" class="chip-btn is-active" data-poster-size="a4" aria-pressed="true">A4 (Penuh)</button>
        </div>
        <button class="button btn-sm" type="button" data-poster-print-btn onclick="window.print()">🖨️ Cetak A4</button>
    </div>

    <main class="poster-sheet">
        <img src="{{ asset('images/ppdku-crest-cropped.png') }}" alt="Jata Malaysia" class="poster-crest">
        <div class="poster-org">{{ mb_strtoupper(config('qms.org_name')) }}</div>
        <h1 class="poster-title">AMBIL NOMBOR GILIRAN</h1>
        <p class="poster-sub">Imbas kod QR di bawah menggunakan kamera telefon pintar anda untuk mengambil nombor giliran secara digital.</p>

        @if($activeUrl)
            <div class="poster-qr-frame">
                <canvas data-qr-url="{{ $activeUrl }}" aria-label="Kod QR check-in fizikal" class="poster-qr-canvas"></canvas>
            </div>
            <p class="poster-url">{{ $activeUrl }}</p>
            @if($activeToken)
                <p class="poster-validity">Sah sehingga {{ $activeToken->expires_at->subSecond()->locale('ms')->translatedFormat('g:i A, j F Y') }}</p>
            @endif
        @else
            <div class="poster-empty">
                <p>Tiada sesi QR aktif untuk hari ini. Sila jana sesi di panel pentadbiran terlebih dahulu.</p>
            </div>
        @endif

        <ol class="poster-steps">
            <li>Imbas kod QR menggunakan kamera telefon</li>
            <li>Pilih kaunter dan urusan anda</li>
            <li>Pantau giliran secara langsung pada telefon dan paparan TV</li>
        </ol>
        <div class="poster-footer">1STOP QMS · SISTEM PENGURUSAN GILIRAN DIGITAL</div>
    </main>

    <p class="poster-cut-hint" data-poster-a6-note hidden>✂️ Cetak pada kertas A4 (Skala 100%) dan gunting ikut garisan putus-putus (105 × 148 mm) untuk standee A6.</p>
</body>
</html>
