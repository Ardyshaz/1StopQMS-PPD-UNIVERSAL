<!doctype html>
<html lang="ms" translate="no" class="notranslate">
<head>
    <meta charset="utf-8">
    <meta name="google" content="notranslate">
    <meta name="viewport" content="width=device-width,initial-scale=1">
    <title>Standee QR Penilaian — {{ $counter ? 'Kaunter '.$counter->code : 'Semua Kaunter' }} | {{ config('qms.org_short_name') }}</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Outfit:wght@700;800;900&family=Plus+Jakarta+Sans:wght@500;600;700;800&display=swap" rel="stylesheet">
    @vite(['resources/css/app.css','resources/js/app.js'])
</head>
<body class="poster-body poster-size-a6">
    <div class="poster-toolbar">
        <a class="button secondary btn-sm" href="{{ route('admin') }}#qr-tickets">← Kembali ke Admin</a>
        <div class="poster-size-switch" role="group" aria-label="Pilih saiz cetakan">
            <button type="button" class="chip-btn is-active" data-poster-size="a6" aria-pressed="true">A6 (105×148mm)</button>
            <button type="button" class="chip-btn" data-poster-size="a4" aria-pressed="false">A4 (Penuh)</button>
        </div>
        <button class="button btn-sm" type="button" data-poster-print-btn onclick="window.print()">🖨️ Cetak A6</button>
    </div>

    <main class="poster-sheet" style="--poster-accent:{{ $counter?->themeColor() ?? '#0d5d91' }}">
        <img class="poster-crest" src="{{ asset('images/ppdku-crest-cropped.png') }}" alt="Jata Malaysia">
        <div class="poster-org">{{ mb_strtoupper(config('qms.org_name')) }}</div>
        <h1 class="poster-title">Nilai Perkhidmatan Kami</h1>
        @if($counter)
            <div class="poster-counter-pill">KAUNTER {{ $counter->code }} · {{ mb_strtoupper($counter->name) }}</div>
        @endif
        <p class="poster-sub">Imbas kod QR &amp; sentuh satu emoji untuk nilai layanan kami.</p>

        <div class="poster-qr-frame">
            <canvas data-qr-url="{{ $targetUrl }}" data-qr-size="260" aria-label="Kod QR penilaian kepuasan" class="poster-qr-canvas"></canvas>
        </div>

        <div class="poster-emojis" aria-hidden="true">
            @foreach($scale as $item)
                <span title="{{ $item['label'] }}">{{ $item['emoji'] }}</span>
            @endforeach
        </div>

        <p class="poster-url">{{ $targetUrl }}</p>
        <p class="poster-validity">Skala 1 – 5 Emoji · Masa kurang 5 saat · Tanpa log masuk</p>

        <div class="poster-footer">1STOP QMS · {{ mb_strtoupper(config('qms.org_short_name')) }}</div>
    </main>

    <p class="poster-cut-hint" data-poster-a6-note>✂️ Cetak pada kertas A4 (Skala 100%) dan gunting ikut garisan putus-putus (105 × 148 mm) untuk standee A6.</p>
</body>
</html>
