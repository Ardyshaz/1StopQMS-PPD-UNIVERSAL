<!doctype html>
<html lang="ms" translate="no" class="notranslate">
<head>
    <meta charset="utf-8">
    <meta name="google" content="notranslate">
    <meta name="viewport" content="width=device-width,initial-scale=1">
    <title>Paparan Giliran — 1Stop QMS | {{ config('qms.org_short_name') }}</title>
    @vite(['resources/css/app.css','resources/js/app.js'])
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Outfit:wght@500;700;800;900&family=Plus+Jakarta+Sans:wght@400;500;600;700;800;900&display=swap" rel="stylesheet">
</head>
<body class="display-wrap{{ request()->boolean('preview') ? ' display-preview' : '' }}{{ request()->boolean('lite') ? ' display-lite' : '' }}" data-display data-display-preview="{{ request()->boolean('preview') ? 'true' : 'false' }}">

{{-- ═══ Ambient luxury background lighting & grid ═══ --}}
<div class="display-bg-effects" aria-hidden="true">
    <div class="display-bg-orb display-bg-orb-1"></div>
    <div class="display-bg-orb display-bg-orb-2"></div>
    <div class="display-bg-orb display-bg-orb-3"></div>
    <div class="display-bg-grid"></div>
</div>

{{-- ═══ Executive Broadcast Header ═══ --}}
<header class="display-brand">
    <div class="display-brand-left">
        <div class="display-crest-wrap">
            <img class="display-crest" src="{{ asset('images/ppdku-crest-cropped.png') }}" alt="Jata Malaysia">
        </div>
        <div class="display-brand-copy">
            <div class="brand-title-row">
                <h1>1STOP <span class="brand-accent">QMS</span></h1>
            </div>
            <p class="brand-sub">{{ mb_strtoupper(config('qms.org_name')) }}</p>
        </div>
    </div>

    <div class="display-broadcast-status">
        <div class="live-status-pill live-now-pill">
            <span class="display-live-dot"></span>
            <span data-announcement aria-live="polite" class="display-live-text display-now-blink">NO SEKARANG : —</span>
        </div>
    </div>

    <div class="display-header-right">
        <div class="display-clock">
            <div class="display-clock-item">
                <span class="display-clock-label">TARIKH</span>
                <time data-local-date class="display-clock-date">{{ now()->locale('ms')->translatedFormat('l, j F Y') }}</time>
            </div>
            <div class="display-clock-divider"></div>
            <div class="display-clock-item">
                <span class="display-clock-label">WAKTU</span>
                <time data-local-time class="display-clock-time">{{ now()->format('g:i:s A') }}</time>
            </div>
        </div>
        <button class="display-audio-btn" type="button" data-enable-audio title="Aktifkan audio &amp; skrin penuh">
            <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><polygon points="11 5 6 9 2 9 2 15 6 15 11 19 11 5"></polygon><path d="M19.07 4.93a10 10 0 0 1 0 14.14M15.54 8.46a5 5 0 0 1 0 7.07"></path></svg>
            <span>Audio &amp; Skrin Penuh</span>
        </button>
    </div>
</header>

{{-- ═══ Flash Announcement Banner (Controlled from Admin) ═══ --}}
<div class="display-flash-bar{{ ($settings['flash_active'] ?? false) && !empty($settings['flash_message']) ? ' is-active' : '' }}" data-flash-bar>
    <div class="flash-pill">
        <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><path d="M10.29 3.86L1.82 18a2 2 0 0 0 1.71 3h16.94a2 2 0 0 0 1.71-3L13.71 3.86a2 2 0 0 0-3.42 0z"></path><line x1="12" y1="9" x2="12" y2="13"></line><line x1="12" y1="17" x2="12.01" y2="17"></line></svg>
        <span>PENGUMUMAN KHAS</span>
    </div>
    <div class="flash-content" data-flash-text>{{ $settings['flash_message'] ?? '' }}</div>
</div>

{{-- ═══ Main TV Stage (Full-Screen Queue + Dedicated Recent Calls Sidebar) ═══ --}}
<main class="display-main display-main-queue-only{{ ($settings['media_panel_enabled'] ?? false) ? ' is-media-on' : '' }}" data-display-main>
    {{-- Main Left: Full-Screen Live Counters --}}
    <div class="display-queue-panel">
        <div class="display-queue" data-counters>
            <section class="display-counter">Menyambung…</section>
        </div>
    </div>

    {{-- Centre: Rotating media materials (enabled from Admin › Bahan Paparan TV) --}}
    <section class="display-media-panel" data-media-panel aria-label="Bahan paparan" @unless($settings['media_panel_enabled'] ?? false) hidden @endunless>
        <div class="display-media-header">
            <div class="media-header-left">
                <span class="media-header-dot"></span>
                <h2>Info &amp; Hebahan</h2>
            </div>
            <div class="display-media-caption" data-media-caption></div>
        </div>
        <div class="display-media-stage" data-media-stage>
            <p class="muted">Memuatkan bahan paparan…</p>
        </div>
        <div class="display-media-progress" aria-hidden="true"><span data-media-progress></span></div>
    </section>

    {{-- Right Sidebar: Previously Called Numbers --}}
    <aside class="display-recent-panel" data-recent-calls aria-label="Panggilan terkini">
        <div class="display-recent-header">
            <span class="media-header-dot"></span>
            <h2>Panggilan Terkini</h2>
        </div>
        <div class="display-recent-list" data-recent-calls-list>
            <p class="muted display-recent-empty">Belum ada panggilan hari ini.</p>
        </div>
    </aside>

    {{-- Active Call Spotlight Overlay --}}
    <div class="display-call-spotlight" data-call-spotlight hidden aria-live="assertive">
        <div class="spotlight-kicker">PANGGILAN AKTIF</div>
        <div class="spotlight-number" data-spotlight-number>—</div>
        <div class="spotlight-counter" data-spotlight-counter>SILA KE KAUNTER</div>
    </div>
</main>

{{-- ═══ Continuous Broadcast Ticker Bar ═══ --}}
<footer class="display-ticker">
    <div class="display-ticker-badge">
        <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><path d="M11 5L6 9H2v6h4l5 4V5z"></path><path d="M19.07 4.93a10 10 0 0 1 0 14.14M15.54 8.46a5 5 0 0 1 0 7.07"></path></svg>
        <span>MAKLUMAN</span>
    </div>
    <div class="display-ticker-track">
        <span data-ticker-track>{{ $settings['ticker_text'] ?? ('Sila tunggu sehingga nombor giliran anda dipanggil di kaunter yang berkenaan. Terima kasih kerana menggunakan perkhidmatan '.config('qms.org_name').'.') }}</span>
    </div>
    <div class="display-ticker-brand">
        <span data-display-connection role="status">LANGSUNG</span>
        <small data-audio-feedback role="status"></small>
    </div>
</footer>

@unless(request()->boolean('preview'))
<script>
    document.addEventListener('DOMContentLoaded', () => {
        document.documentElement.requestFullscreen?.().catch(() => {});
    });
</script>
@endunless
</body>
</html>
