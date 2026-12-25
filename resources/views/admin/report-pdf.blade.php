<!doctype html>
<html lang="ms" translate="no" class="notranslate">
<head>
    <meta charset="utf-8">
    <meta name="google" content="notranslate">
    <meta name="viewport" content="width=900">
    <title>Laporan Prestasi Giliran — {{ config('qms.org_short_name') }} ({{ $analytics['filters']['from'] }}@if($analytics['filters']['from'] !== $analytics['filters']['to']) hingga {{ $analytics['filters']['to'] }}@endif)</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Outfit:wght@700;800;900&family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    @vite(['resources/css/app.css'])
</head>
<body class="report-body">
@php
    $f = $analytics['filters'];
    $s = $analytics['summary'];
    $statuses = $analytics['statuses'];
    $hourly = $analytics['hourly'];
    $daily = $analytics['daily'] ?? [];
    $byCounter = $analytics['counters'];
    $byService = $analytics['services'];
    $fb = $analytics['feedback'] ?? ['count' => 0, 'avg_rating' => null, 'csat_rate' => null, 'distribution' => []];
    $reportTitle = $f['period_title'] ?? 'LAPORAN ANALISIS PRESTASI SISTEM GILIRAN DIGITAL (1STOP QMS)';
    $periodText = $f['from'] === $f['to']
        ? \Illuminate\Support\Carbon::parse($f['from'])->locale('ms')->translatedFormat('j F Y')
        : \Illuminate\Support\Carbon::parse($f['from'])->locale('ms')->translatedFormat('j F Y') . ' – ' . \Illuminate\Support\Carbon::parse($f['to'])->locale('ms')->translatedFormat('j F Y');
    $circumference = 2 * pi() * 54;
    $offset = 0;
    $maxHour = max(1, collect($hourly)->max('count') ?? 1);
    $maxDay = max(1, collect($daily)->max('total') ?? 1);
    $hasDaily = count($daily) > 1;
@endphp

<div class="report-toolbar">
    <a class="button secondary btn-sm" href="{{ $backUrl ?? route('admin').'#counter-stats' }}">{{ $backLabel ?? '← Kembali ke Admin' }}</a>
    <div class="row row-tight">
        <button class="button btn-sm" type="button" onclick="window.print()">🖨️ Simpan / Cetak PDF (A4)</button>
    </div>
</div>

<article class="report-sheet">
    {{-- Official Organization Letterhead --}}
    <header class="report-header">
        <img src="{{ asset('images/ppdku-crest-cropped.png') }}" alt="Jata Malaysia" class="report-crest">
        <div class="report-header-copy">
            <div class="report-ministry">{{ mb_strtoupper(config('qms.org_ministry')) }}</div>
            <h1 class="report-org">{{ mb_strtoupper(config('qms.org_name')) }}</h1>
            <p class="report-doc-title">{{ $reportTitle }}</p>
        </div>
        <div class="report-meta-box">
            <div><span>Tempoh</span><strong>{{ $periodText }}</strong></div>
            <div><span>Skop Kaunter</span><strong>{{ $f['counter'] ? 'Kaunter '.$f['counter'] : 'Semua Kaunter' }}</strong></div>
            <div><span>Dijana Pada</span><strong>{{ $generatedAt }}</strong></div>
        </div>
    </header>

    {{-- Executive KPI Cards --}}
    <section class="report-kpi-grid">
        <div class="report-kpi">
            <span class="report-kpi-label">Jumlah Tiket</span>
            <strong class="report-kpi-val tabular-num">{{ $s['total'] }}</strong>
            <small>@if($hasDaily){{ $s['operating_days'] ?? 0 }} hari · Purata {{ $s['avg_per_day'] ?? 0 }}/hari @else Keseluruhan tempoh @endif</small>
        </div>
        <div class="report-kpi is-green">
            <span class="report-kpi-label">Selesai Berkhidmat</span>
            <strong class="report-kpi-val tabular-num">{{ $s['completed'] }}</strong>
            <small>Kadar selesai {{ $s['completion_rate'] }}%</small>
        </div>
        <div class="report-kpi is-blue">
            <span class="report-kpi-label">Purata Menunggu</span>
            <strong class="report-kpi-val tabular-num">{{ $s['avg_wait'] !== null ? $s['avg_wait'].' min' : '—' }}</strong>
            <small>Servis: {{ $s['avg_service'] !== null ? $s['avg_service'].' min' : '—' }}</small>
        </div>
        <div class="report-kpi is-amber">
            <span class="report-kpi-label">Waktu Puncak</span>
            <strong class="report-kpi-val tabular-num">{{ $s['peak_hour'] ?? '—' }}</strong>
            <small>{{ $s['peak_count'] }} tiket pada jam puncak</small>
        </div>
    </section>

    {{-- Vector SVG Charts Row --}}
    <section class="report-charts-grid">
        <div class="report-card">
            <h2>1. Taburan Status Giliran</h2>
            <div class="report-donut-wrap">
                <svg viewBox="0 0 140 140" class="report-donut-svg" aria-label="Carta pai status giliran">
                    <circle cx="70" cy="70" r="54" fill="none" stroke="#e2e8f0" stroke-width="18" />
                    @if($s['total'] > 0)
                        @foreach($statuses as $st)
                            @if($st['count'] > 0)
                                @php
                                    $seg = ($st['count'] / $s['total']) * $circumference;
                                @endphp
                                <circle cx="70" cy="70" r="54" fill="none"
                                    stroke="{{ $st['color'] }}" stroke-width="18"
                                    stroke-dasharray="{{ number_format($seg, 2, '.', '') }} {{ number_format($circumference, 2, '.', '') }}"
                                    stroke-dashoffset="-{{ number_format($offset, 2, '.', '') }}"
                                    transform="rotate(-90 70 70)" />
                                @php $offset += $seg; @endphp
                            @endif
                        @endforeach
                    @endif
                    <text x="70" y="67" text-anchor="middle" font-size="22" font-weight="900" fill="#0b2545">{{ $s['total'] }}</text>
                    <text x="70" y="83" text-anchor="middle" font-size="9" font-weight="700" fill="#64748b">TIKET</text>
                </svg>
                <ul class="report-legend">
                    @foreach($statuses as $st)
                        @php $pct = $s['total'] > 0 ? round(($st['count'] / $s['total']) * 100, 1) : 0; @endphp
                        <li>
                            <span class="legend-dot" style="background:{{ $st['color'] }}"></span>
                            <span class="legend-name">{{ $st['label'] }}</span>
                            <strong class="tabular-num">{{ $st['count'] }} ({{ $pct }}%)</strong>
                        </li>
                    @endforeach
                </ul>
            </div>
        </div>

        <div class="report-card">
            <h2>2. Beban Giliran Mengikut Jam (8:00 AM – 5:00 PM)</h2>
            <svg viewBox="0 0 420 175" class="report-bar-svg" aria-label="Graf beban giliran mengikut jam">
                <line x1="26" y1="142" x2="408" y2="142" stroke="#cbd5e1" stroke-width="1" />
                @foreach($hourly as $idx => $bar)
                    @php
                        $barW = 26;
                        $gap = 12;
                        $x = 32 + $idx * ($barW + $gap);
                        $barH = $bar['count'] > 0 ? max(4, round(($bar['count'] / $maxHour) * 110)) : 0;
                        $y = 142 - $barH;
                        $isPeak = $bar['count'] > 0 && $bar['count'] === $s['peak_count'];
                        $fill = $isPeak ? '#d97706' : '#0d5d91';
                    @endphp
                    @if($barH > 0)
                        <rect x="{{ $x }}" y="{{ $y }}" width="{{ $barW }}" height="{{ $barH }}" rx="4" fill="{{ $fill }}" />
                        <text x="{{ $x + ($barW / 2) }}" y="{{ $y - 5 }}" text-anchor="middle" font-size="10" font-weight="800" fill="{{ $fill }}">{{ $bar['count'] }}</text>
                    @else
                        <rect x="{{ $x }}" y="140" width="{{ $barW }}" height="2" fill="#e2e8f0" />
                    @endif
                    <text x="{{ $x + ($barW / 2) }}" y="158" text-anchor="middle" font-size="8.5" font-weight="700" fill="#475569">{{ $bar['short'] ?? $bar['label'] }}</text>
                @endforeach
            </svg>
        </div>
    </section>

    {{-- Multi-Day Daily Trend (Weekly / Monthly / Date Range) --}}
    @if($hasDaily)
        @php
            $dCount = count($daily);
            $dSvgW = max(680, $dCount * 22 + 44);
            $dBarW = max(10, min(36, (int) floor(($dSvgW - 44) / $dCount) - 5));
            $dGap = max(4, (int) floor(($dSvgW - 44 - $dBarW * $dCount) / max(1, $dCount - 1)));
            $dValSize = $dCount > 20 ? 8 : 9;
        @endphp
        <section class="report-card">
            <div class="row row-between report-daily-head" style="margin-bottom:6px">
                <h2 style="margin:0">Trend Giliran Harian ({{ $s['operating_days'] ?? 0 }} Hari Beroperasi · Purata {{ $s['avg_per_day'] ?? 0 }} Tiket/Hari)</h2>
                @if(!empty($s['peak_day_label']) && ($s['peak_day_count'] ?? 0) > 0)
                    <span class="badge badge-warning">Hari Puncak: {{ $s['peak_day_label'] }} ({{ $s['peak_day_count'] }})</span>
                @endif
            </div>
            <svg viewBox="0 0 {{ $dSvgW }} 138" class="report-bar-svg report-daily-svg" aria-label="Graf trend giliran harian">
                <line x1="20" y1="110" x2="{{ $dSvgW - 20 }}" y2="110" stroke="#cbd5e1" stroke-width="1" />
                @foreach($daily as $idx => $day)
                    @php
                        $dx = 22 + $idx * ($dBarW + $dGap);
                        $dh = $day['total'] > 0 ? max(4, (int) round(($day['total'] / $maxDay) * 86)) : 0;
                        $dy = 110 - $dh;
                        $isDayPeak = $day['total'] > 0 && $day['total'] === ($s['peak_day_count'] ?? 0);
                        $dFill = $isDayPeak ? '#d97706' : '#0d5d91';
                        $isCrossMonthShort = str_contains((string) $day['short'], '/');
                        $dLbl = $dCount <= 10
                            ? $day['label']
                            : ($dCount <= 31
                                ? ($isCrossMonthShort && $dCount > 18
                                    ? ($idx % 2 === 0 || $idx === $dCount - 1 || str_starts_with((string) $day['short'], '1/') ? $day['short'] : '')
                                    : $day['short'])
                                : ($idx % 2 === 0 ? $day['label'] : ''));
                    @endphp
                    @if($dh > 0)
                        <rect x="{{ $dx }}" y="{{ $dy }}" width="{{ $dBarW }}" height="{{ $dh }}" rx="3" fill="{{ $dFill }}" />
                        <text x="{{ $dx + ($dBarW / 2) }}" y="{{ $dy - 4 }}" text-anchor="middle" font-size="{{ $dValSize }}" font-weight="800" fill="{{ $dFill }}">{{ $day['total'] }}</text>
                    @else
                        <rect x="{{ $dx }}" y="108" width="{{ $dBarW }}" height="2" fill="#e2e8f0" />
                    @endif
                    @if($dLbl !== '')
                        <text x="{{ $dx + ($dBarW / 2) }}" y="126" text-anchor="middle" font-size="8.5" font-weight="700" fill="#475569">{{ $dLbl }}</text>
                    @endif
                @endforeach
            </svg>
            <div class="report-chart-footer">
                <span class="report-axis-caption">{{ $f['daily_axis_label'] ?? 'Paksi X: Tarikh' }}</span>
                <div class="report-chart-legend" aria-label="Petunjuk warna graf trend harian">
                    <span><i style="background:#0d5d91"></i>Hari beroperasi</span>
                    <span><i style="background:#d97706"></i>Hari puncak</span>
                    <span><i class="is-idle"></i>Tiada giliran / cuti</span>
                </div>
            </div>
        </section>
    @endif

    {{-- Counter Performance Table --}}
    <section class="report-card">
        <h2>3. Ringkasan Prestasi Mengikut Kaunter</h2>
        <table class="report-table">
            <thead>
                <tr>
                    <th>Kaunter</th>
                    <th class="num">Jumlah</th>
                    <th class="num">Selesai</th>
                    <th class="num">Dilangkau</th>
                    <th class="num">Batal</th>
                    <th class="num">Kadar Selesai</th>
                    <th class="num">Purata Tunggu</th>
                    <th class="num">Purata Servis</th>
                </tr>
            </thead>
            <tbody>
                @forelse($byCounter as $c)
                    <tr>
                        <td><strong>Kaunter {{ $c['code'] }}</strong> — {{ $c['name'] }}</td>
                        <td class="num">{{ $c['total'] }}</td>
                        <td class="num">{{ $c['completed'] }}</td>
                        <td class="num">{{ $c['skipped'] }}</td>
                        <td class="num">{{ $c['cancelled'] }}</td>
                        <td class="num"><strong>{{ $c['completion_rate'] }}%</strong></td>
                        <td class="num">{{ $c['avg_wait'] !== null ? $c['avg_wait'].' min' : '—' }}</td>
                        <td class="num">{{ $c['avg_service'] !== null ? $c['avg_service'].' min' : '—' }}</td>
                    </tr>
                @empty
                    <tr><td colspan="8" class="muted" style="text-align:center">Tiada rekod kaunter.</td></tr>
                @endforelse
            </tbody>
        </table>
    </section>

    {{-- Service Type Breakdown + Executive Summary --}}
    <section class="report-charts-grid">
        <div class="report-card">
            <h2>4. Pecahan Mengikut Jenis Urusan</h2>
            <table class="report-table">
                <thead>
                    <tr>
                        <th>Urusan</th>
                        <th class="num">Jumlah</th>
                        <th class="num">Selesai</th>
                        <th class="num">Peratus</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($byService as $srv)
                        <tr>
                            <td>{{ $srv['service'] }}</td>
                            <td class="num">{{ $srv['total'] }}</td>
                            <td class="num">{{ $srv['completed'] }}</td>
                            <td class="num"><strong>{{ $srv['share'] }}%</strong></td>
                        </tr>
                    @empty
                        <tr><td colspan="4" class="muted" style="text-align:center">Tiada rekod urusan dalam tempoh ini.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        <div class="report-card report-summary-box">
            <h2>5. Ringkasan Eksekutif</h2>
            <ul class="report-highlights">
                <li>Sebanyak <strong>{{ $s['total'] }} tiket</strong> telah direkodkan sepanjang tempoh <strong>{{ $periodText }}</strong>.</li>
                <li>Kadar penyelesaian perkhidmatan mencapai <strong>{{ $s['completion_rate'] }}%</strong> ({{ $s['completed'] }} selesai, {{ $s['skipped'] }} dilangkau, {{ $s['cancelled'] }} dibatalkan).</li>
                @if($hasDaily && !empty($s['peak_day_label']) && ($s['peak_day_count'] ?? 0) > 0)
                    <li>Purata beban ialah <strong>{{ $s['avg_per_day'] }} tiket/hari</strong> merentas {{ $s['operating_days'] }} hari beroperasi, dengan hari tertinggi pada <strong>{{ $s['peak_day_label'] }}</strong> ({{ $s['peak_day_count'] }} tiket).</li>
                @endif
                @if($s['peak_hour'])
                    <li>Waktu puncak operasi direkodkan pada jam <strong>{{ $s['peak_hour'] }}</strong> dengan <strong>{{ $s['peak_count'] }} tiket</strong>.</li>
                @endif
                @if($s['avg_wait'] !== null)
                    <li>Purata masa menunggu pelanggan ialah <strong>{{ $s['avg_wait'] }} minit</strong>@if($s['avg_service'] !== null) dengan purata tempoh layanan <strong>{{ $s['avg_service'] }} minit</strong>@endif.</li>
                @endif
                @if(($fb['count'] ?? 0) > 0)
                    <li>Penilaian kepuasan pelanggan mencapai purata <strong>{{ number_format((float) $fb['avg_rating'], 2) }} / 5.00</strong> ({{ $fb['csat_rate'] }}% berpuas hati daripada {{ $fb['count'] }} maklum balas).</li>
                @endif
            </ul>
        </div>
    </section>

    {{-- Official Sign-off Footer --}}
    <footer class="report-signoff">
        <div class="sign-col">
            <div class="sign-label">Disediakan oleh:</div>
            <div class="sign-line"></div>
            <strong>{{ $generatedBy }}</strong>
            <span>{{ $signoffRole ?? ('Pentadbir 1Stop QMS · '.config('qms.org_short_name')) }}</span>
        </div>
        <div class="sign-col">
            <div class="sign-label">Disemak / Disahkan oleh:</div>
            <div class="sign-line"></div>
            <strong>Pegawai Pendidikan Daerah / Ketua Unit</strong>
            <span>{{ config('qms.org_name') }}</span>
        </div>
    </footer>

    @php
        $reportHost = request()->getHost() ?: (parse_url((string) config('app.url'), PHP_URL_HOST) ?: 'localhost');
    @endphp
    <div class="report-colophon">
        <span>Laporan ini dijana secara automatik daripada Sistem Giliran Digital 1Stop QMS (<strong>{{ $reportHost }}</strong>).</span>
        <span>Dokumen Rasmi Janaan Sistem</span>
    </div>
</article>
</body>
</html>
