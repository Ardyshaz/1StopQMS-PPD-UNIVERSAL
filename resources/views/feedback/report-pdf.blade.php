<!doctype html>
<html lang="ms" translate="no" class="notranslate">
<head>
    <meta charset="utf-8">
    <meta name="google" content="notranslate">
    <meta name="viewport" content="width=900">
    <title>Laporan Kepuasan Pelanggan (CSAT) — {{ config('qms.org_short_name') }}</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Outfit:wght@700;800;900&family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    @vite(['resources/css/app.css'])
</head>
<body class="report-body">
@php
    $periodText = $filters['preset'] === 'all'
        ? 'Semua Masa'
        : ($filters['from'] === $filters['to']
            ? \Illuminate\Support\Carbon::parse($filters['from'])->locale('ms')->translatedFormat('j F Y')
            : \Illuminate\Support\Carbon::parse($filters['from'])->locale('ms')->translatedFormat('j F Y').' – '.\Illuminate\Support\Carbon::parse($filters['to'])->locale('ms')->translatedFormat('j F Y'));
@endphp

<div class="report-toolbar">
    <a class="button secondary btn-sm" href="{{ $backUrl ?? route('feedback.dashboard') }}">← Kembali ke Penilaian</a>
    <div class="row row-tight">
        <button class="button btn-sm" type="button" onclick="window.print()">🖨️ Simpan / Cetak PDF (A4)</button>
    </div>
</div>

<article class="report-sheet">
    <header class="report-header">
        <img src="{{ asset('images/ppdku-crest-cropped.png') }}" alt="Jata Malaysia" class="report-crest">
        <div class="report-header-copy">
            <div class="report-ministry">{{ mb_strtoupper(config('qms.org_ministry')) }}</div>
            <h1 class="report-org">{{ mb_strtoupper(config('qms.org_name')) }}</h1>
            <p class="report-doc-title">LAPORAN INDEKS KEPUASAN PELANGGAN (CSAT) — SISTEM GILIRAN DIGITAL 1STOP QMS</p>
        </div>
        <div class="report-meta-box">
            <div><span>Tempoh</span><strong>{{ $periodText }}</strong></div>
            <div><span>Skop Kaunter</span><strong>{{ $filters['counter'] ? 'Kaunter '.$filters['counter'] : 'Semua Kaunter' }}</strong></div>
            <div><span>Dijana Pada</span><strong>{{ $generatedAt }}</strong></div>
        </div>
    </header>

    <section class="report-kpi-grid">
        <div class="report-kpi">
            <span class="report-kpi-label">Jumlah Penilaian</span>
            <strong class="report-kpi-val tabular-num">{{ $summary['total'] }}</strong>
            <small>
                @if($summary['response_rate'] !== null)
                    Kadar respon {{ $summary['response_rate'] }}% ({{ $summary['completed_tickets'] }} selesai)
                @else
                    {{ $summary['completed_tickets'] }} tiket selesai
                @endif
            </small>
        </div>
        <div class="report-kpi is-amber">
            <span class="report-kpi-label">Skor Purata</span>
            <strong class="report-kpi-val tabular-num">{{ $summary['avg_rating'] !== null ? number_format($summary['avg_rating'], 2).' / 5.00' : '—' }}</strong>
            <small>Skala 1 – 5 Emoji</small>
        </div>
        <div class="report-kpi is-green">
            <span class="report-kpi-label">Indeks CSAT (4 – 5)</span>
            <strong class="report-kpi-val tabular-num">{{ $summary['csat_rate'] !== null ? $summary['csat_rate'].'%' : '—' }}</strong>
            <small>{{ $summary['satisfied_count'] }} daripada {{ $summary['total'] }} puas hati</small>
        </div>
        <div class="report-kpi is-blue">
            <span class="report-kpi-label">Sumber &amp; Skor Rendah</span>
            <strong class="report-kpi-val tabular-num">{{ $summary['ticket_qr_count'] }} / {{ $summary['counter_qr_count'] }}</strong>
            <small>QR Tiket / Meja · {{ $summary['low_count'] }} skor 1–2</small>
        </div>
    </section>

    <section class="report-charts-grid">
        <div class="report-card">
            <h2>1. Taburan Skor Penilaian (1 – 5)</h2>
            <table class="report-table">
                <thead>
                    <tr>
                        <th>Tahap</th>
                        <th style="text-align:right">Bilangan</th>
                        <th style="text-align:right">Peratus</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach($summary['distribution'] as $row)
                        <tr>
                            <td>{{ $row['emoji'] }} {{ $row['score'] }} — {{ $row['label'] }}</td>
                            <td class="tabular-num" style="text-align:right"><strong>{{ $row['count'] }}</strong></td>
                            <td class="tabular-num" style="text-align:right">{{ $row['share'] }}%</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>

        <div class="report-card">
            <h2>2. Prestasi CSAT Mengikut Kaunter</h2>
            <table class="report-table">
                <thead>
                    <tr>
                        <th>Kaunter</th>
                        <th style="text-align:right">Bil.</th>
                        <th style="text-align:right">Purata</th>
                        <th style="text-align:right">CSAT %</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach($summary['by_counter'] as $c)
                        <tr>
                            <td><strong>Kaunter {{ $c['code'] }}</strong> — {{ $c['name'] }}</td>
                            <td class="tabular-num" style="text-align:right">{{ $c['count'] }}</td>
                            <td class="tabular-num" style="text-align:right">{{ $c['avg_rating'] !== null ? number_format($c['avg_rating'], 2) : '—' }}</td>
                            <td class="tabular-num" style="text-align:right">{{ $c['csat_rate'] !== null ? $c['csat_rate'].'%' : '—' }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>

            @if(count($summary['top_tags']) > 0)
                <div style="margin-top:10px;font-size:.76rem;color:#334155">
                    <strong>Tag Terbanyak:</strong>
                    {{ collect($summary['top_tags'])->map(fn ($t) => $t['tag'].' ('.$t['count'].')')->implode(', ') }}
                </div>
            @endif
        </div>
    </section>

    <section class="report-card">
        <h2>3. Ulasan Terkini &amp; Maklum Balas Perlu Perhatian</h2>
        @if($recentComments->isEmpty())
            <p style="margin:4px 0 0;font-size:.8rem;color:#64748b">Tiada ulasan bertulis atau skor rendah direkodkan dalam tempoh ini.</p>
        @else
            <table class="report-table">
                <thead>
                    <tr>
                        <th>Tarikh</th>
                        <th>Kaunter</th>
                        <th>Skor</th>
                        <th>Tag &amp; Ulasan</th>
                        <th>Status</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach($recentComments as $fb)
                        @php $meta = $scale[$fb->rating] ?? ['emoji' => '⭐', 'label' => '']; @endphp
                        <tr>
                            <td class="tabular-num" style="white-space:nowrap">{{ $fb->feedback_date }}</td>
                            <td style="white-space:nowrap">Kaunter {{ $fb->counter_code }}@if($fb->ticket) (#{{ $fb->ticket->ticket_no }})@endif</td>
                            <td style="white-space:nowrap">{{ $meta['emoji'] }} {{ $fb->rating }}/5</td>
                            <td>
                                @if(is_array($fb->tags) && count($fb->tags) > 0)
                                    <strong>[{{ implode(', ', $fb->tags) }}]</strong>
                                @endif
                                {{ $fb->comment ?: '—' }}
                                @if($fb->admin_note)
                                    <div style="font-size:.72rem;color:#475569"><em>Tindakan: {{ $fb->admin_note }}</em></div>
                                @endif
                            </td>
                            <td style="white-space:nowrap">{{ $reviewStatuses[$fb->review_status] ?? $fb->review_status }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        @endif
    </section>

    <section class="report-summary-box">
        <h2>4. Ringkasan Eksekutif CSAT</h2>
        <p>
            @if($summary['total'] > 0)
                Sepanjang tempoh <strong>{{ $periodText }}</strong>, sebanyak <strong>{{ $summary['total'] }} maklum balas pelanggan</strong> telah diterima
                ({{ $summary['ticket_qr_count'] }} melalui QR tiket dan {{ $summary['counter_qr_count'] }} melalui standee meja kaunter) dengan purata skor
                <strong>{{ number_format($summary['avg_rating'], 2) }} / 5.00</strong> dan indeks kepuasan (CSAT) sebanyak <strong>{{ $summary['csat_rate'] }}%</strong>.
                @if($summary['low_count'] > 0)
                    Sebanyak <strong>{{ $summary['low_count'] }} penilaian skor rendah (1–2)</strong> direkodkan untuk semakan dan penambahbaikan operasi kaunter.
                @else
                    Tiada penilaian skor rendah (1–2) direkodkan dalam tempoh ini.
                @endif
            @else
                Belum ada penilaian pelanggan direkodkan bagi tempoh <strong>{{ $periodText }}</strong>.
            @endif
        </p>
    </section>

    <footer class="report-signoff">
        <div>
            <div class="sign-line"></div>
            <strong>Disediakan oleh</strong>
            <span>Pentadbir / Urus Setia 1Stop QMS</span>
        </div>
        <div>
            <div class="sign-line"></div>
            <strong>Disahkan oleh</strong>
            <span>Pegawai Pendidikan Daerah / Ketua Unit</span>
        </div>
    </footer>

    <div class="report-colophon">
        Laporan ini dijana secara automatik daripada Sistem Giliran Digital 1Stop QMS · {{ config('qms.org_name') }} · {{ $generatedAt }}
    </div>
</article>
</body>
</html>
