<!doctype html>
<html lang="ms" translate="no" class="notranslate">
<head>
    <meta charset="utf-8">
    <meta name="google" content="notranslate">
    <meta name="viewport" content="width=device-width,initial-scale=1">
    <title>Standee QR Penilaian — {{ $counter ? 'Kaunter '.$counter->code : 'Semua Kaunter' }} | {{ config('qms.org_short_name') }}</title>
    @vite(['resources/css/app.css','resources/js/app.js'])
</head>
<body class="poster-body">
    <div class="poster-toolbar">
        <a class="button secondary" href="{{ route('admin') }}#qr-tickets">← Kembali ke Admin</a>
        <button class="button" type="button" onclick="window.print()">🖨️ Cetak Standee QR</button>
    </div>

    <main class="poster-sheet">
        <img class="poster-crest" src="{{ asset('images/ppdku-crest-cropped.png') }}" alt="Jata Malaysia">
        <div class="poster-org">{{ mb_strtoupper(config('qms.org_name')) }}</div>
        <h1 class="poster-title">Nilai Perkhidmatan Kami</h1>
        <p class="poster-sub">
            @if($counter)
                <strong>Kaunter {{ $counter->code }} — {{ $counter->name }}</strong><br>
            @endif
            Imbas kod QR di bawah dengan kamera telefon anda dan sentuh satu emoji untuk berkongsi tahap kepuasan anda.
        </p>

        <div class="poster-qr-frame">
            <canvas data-qr-url="{{ $targetUrl }}" data-qr-size="260" aria-label="Kod QR penilaian kepuasan" class="poster-qr-canvas"></canvas>
        </div>

        <div style="display:flex;gap:14px;font-size:2rem;line-height:1" aria-hidden="true">
            @foreach($scale as $item)
                <span title="{{ $item['label'] }}">{{ $item['emoji'] }}</span>
            @endforeach
        </div>

        <p class="poster-url">{{ $targetUrl }}</p>
        <p class="poster-validity">Skala 1 – 5 Emoji · Masa kurang 5 saat · Tanpa log masuk</p>

        <div class="poster-footer">1STOP QMS · {{ mb_strtoupper(config('qms.org_short_name')) }}</div>
    </main>
</body>
</html>
