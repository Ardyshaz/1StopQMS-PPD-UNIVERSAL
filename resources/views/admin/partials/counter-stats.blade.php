{{-- TAB 4: PRESTASI KAUNTER & ANALISIS INFOGRAFIK --}}
@php
    $analyticsUrl = $analyticsUrl ?? route('admin.analytics');
    $analyticsCsvUrl = $analyticsCsvUrl ?? route('admin.analytics.export');
    $reportPdfUrl = $reportPdfUrl ?? route('admin.report.pdf');
    $readOnly = $readOnly ?? false;
@endphp
<div class="admin-tab-pane {{ $activeSection === 'counter-stats' ? 'is-active' : '' }}" data-admin-tab-pane="counter-stats" id="admin-panel-counter-stats" role="tabpanel" aria-labelledby="admin-tab-counter-stats">

    {{-- Interactive Date Search & PDF Report Toolbar --}}
    <section class="card stack analytics-studio" data-analytics-studio data-analytics-url="{{ $analyticsUrl }}" data-analytics-csv-url="{{ $analyticsCsvUrl }}" data-report-url="{{ $reportPdfUrl }}">
        <div class="row row-between">
            <div>
                <div class="eyebrow text-info">Analisis Visual &amp; Laporan Eksekutif</div>
                <h2 class="section-heading">Infografik Prestasi Giliran</h2>
                <p class="muted section-sub">Laporan harian, mingguan, bulanan atau julat tarikh tersuai — lengkap dengan graf, carta pai, CSV dan PDF rasmi {{ config('qms.org_short_name') }}.</p>
            </div>
            <div class="row row-tight">
                <a class="button secondary btn-sm" href="{{ $analyticsCsvUrl }}?from={{ today()->toDateString() }}&amp;to={{ today()->toDateString() }}" data-report-csv-link>
                    ⬇ Muat Turun CSV
                </a>
                <a class="button btn-sm" href="{{ $reportPdfUrl }}?from={{ today()->toDateString() }}&amp;to={{ today()->toDateString() }}" target="_blank" data-report-pdf-link>
                    📄 Muat Turun Laporan PDF
                </a>
            </div>
        </div>

        <form class="filter-grid control-box-gray" data-analytics-form>
            <label>Dari Tarikh
                <input type="date" name="from" value="{{ today()->toDateString() }}" data-analytics-from>
            </label>
            <label>Hingga Tarikh
                <input type="date" name="to" value="{{ today()->toDateString() }}" data-analytics-to>
            </label>
            <label>Kaunter
                <select name="counter" data-analytics-counter>
                    <option value="">Semua Kaunter</option>
                    @foreach($counters as $counter)
                        <option value="{{ $counter->code }}">Kaunter {{ $counter->code }} — {{ $counter->name }}</option>
                    @endforeach
                </select>
            </label>
            <div class="filter-submit">
                <button type="submit" class="button wide">Analisis</button>
            </div>
        </form>

        <div class="row row-tight analytics-presets-bar">
            <span class="eyebrow-xs muted">PILIHAN PANTAS:</span>
            <button type="button" class="chip-btn is-active" data-analytics-preset="today">Hari Ini</button>
            <button type="button" class="chip-btn" data-analytics-preset="this_week">Minggu Ini</button>
            <button type="button" class="chip-btn" data-analytics-preset="last_week">Minggu Lepas</button>
            <button type="button" class="chip-btn" data-analytics-preset="month">Bulan Ini</button>
            <button type="button" class="chip-btn" data-analytics-preset="last_month">Bulan Lepas</button>
            <label class="analytics-month-picker" title="Pilih mana-mana bulan untuk laporan bulanan penuh">
                <span class="eyebrow-xs muted">Pilih Bulan:</span>
                <input type="month" value="{{ today()->format('Y-m') }}" data-analytics-month aria-label="Pilih bulan laporan">
            </label>
            <span class="muted field-help" data-analytics-status style="margin-left:auto"></span>
        </div>

        {{-- Infographic KPI Row --}}
        <div class="analytics-kpi-row">
            <div class="analytics-kpi-tile">
                <span class="eyebrow-xs muted">Jumlah Tiket</span>
                <strong class="analytics-kpi-num tabular-num" data-an-kpi="total">{{ $stats['total'] }}</strong>
                <small class="muted" data-an-kpi="period">Hari ini</small>
            </div>
            <div class="analytics-kpi-tile">
                <span class="eyebrow-xs muted">Kadar Selesai</span>
                <strong class="analytics-kpi-num tabular-num text-success" data-an-kpi="completion_rate">{{ $stats['total'] > 0 ? round(($stats['completed'] / $stats['total']) * 100, 1) : 0 }}%</strong>
                <small class="muted" data-an-kpi="completed_sub">{{ $stats['completed'] }} selesai</small>
            </div>
            <div class="analytics-kpi-tile">
                <span class="eyebrow-xs muted">Purata Menunggu / Servis</span>
                <strong class="analytics-kpi-num tabular-num text-info" data-an-kpi="avg_wait">{{ $stats['average_wait'] ? round($stats['average_wait'], 1) . ' min' : '—' }}</strong>
                <small class="muted" data-an-kpi="avg_service">Servis: {{ $stats['average_service'] ? round($stats['average_service'], 1) . ' min' : '—' }}</small>
            </div>
            <div class="analytics-kpi-tile">
                <span class="eyebrow-xs muted">Waktu Puncak</span>
                <strong class="analytics-kpi-num tabular-num" data-an-kpi="peak_hour">—</strong>
                <small class="muted" data-an-kpi="peak_count">0 tiket</small>
            </div>
        </div>

        {{-- Interactive SVG Charts Grid --}}
        <div class="grid2 analytics-charts-grid">
            <div class="chart-card">
                <div class="row row-between">
                    <h3 class="section-heading">Taburan Status (Carta Pai)</h3>
                    <span class="badge badge-neutral" data-an-donut-total>{{ $stats['total'] }} tiket</span>
                </div>
                <div class="donut-layout">
                    <div class="donut-wrap" data-an-donut></div>
                    <ul class="donut-legend" data-an-donut-legend></ul>
                </div>
            </div>

            <div class="chart-card">
                <div class="row row-between">
                    <h3 class="section-heading">Beban Mengikut Jam (8:00 AM – 5:00 PM)</h3>
                    <span class="badge badge-info" data-an-hourly-peak>Puncak: —</span>
                </div>
                <div class="bar-chart-wrap" data-an-hourly></div>
            </div>
        </div>

        {{-- Multi-Day Daily Trend (Shown automatically for Weekly / Monthly / Range views) --}}
        <div class="chart-card" data-an-daily-card hidden>
            <div class="row row-between">
                <div>
                    <h3 class="section-heading">Trend Giliran Harian</h3>
                    <small class="muted" data-an-daily-meta>Purata — tiket / hari operasi</small>
                </div>
                <span class="badge badge-info" data-an-daily-peak>Hari Puncak: —</span>
            </div>
            <div class="bar-chart-wrap" data-an-daily></div>
            <div class="chart-axis-footer">
                <span class="muted" data-an-daily-axis>Paksi X: Tarikh</span>
                <div class="an-mini-legend" aria-label="Petunjuk warna graf trend harian">
                    <span><i style="background:#0d5d91"></i>Hari beroperasi</span>
                    <span><i style="background:#d97706"></i>Hari puncak</span>
                    <span><i style="background:#e2e8f0;border:1px solid #cbd5e1"></i>Tiada giliran / cuti</span>
                </div>
            </div>
        </div>

        {{-- Counter Comparison & Service Share --}}
        <div class="grid2">
            <div class="chart-card stack-sm">
                <div class="row row-between">
                    <div>
                        <h3 class="section-heading">Perbandingan Prestasi Kaunter</h3>
                        <small class="muted">Klik kad kaunter untuk tapis paparan analitik</small>
                    </div>
                    <div class="an-mini-legend" aria-label="Petunjuk warna status">
                        <span><i style="background:#16a34a"></i>Selesai</span>
                        <span><i style="background:#0284c7"></i>Aktif</span>
                        <span><i style="background:#94a3b8"></i>Langkau</span>
                        <span><i style="background:#ef4444"></i>Batal</span>
                    </div>
                </div>
                <div class="an-counter-list" data-an-counters></div>
            </div>
            <div class="chart-card stack-sm">
                <div class="row row-between">
                    <div>
                        <h3 class="section-heading">Pecahan Mengikut Urusan</h3>
                        <small class="muted">Komposisi beban &amp; kadar penyelesaian</small>
                    </div>
                    <span class="badge badge-neutral" data-an-services-count>—</span>
                </div>
                <div class="an-service-wrap" data-an-services></div>
            </div>
        </div>

        {{-- Customer Satisfaction (1-5 Emoji Feedback) --}}
        <div class="chart-card stack-sm" data-an-feedback-card>
            <div class="row row-between">
                <div>
                    <h3 class="section-heading">Kepuasan Pelanggan (Skala 1 – 5 Emoji)</h3>
                    <small class="muted" data-an-feedback-meta>Belum ada penilaian dalam tempoh ini.</small>
                </div>
                <div class="row row-tight">
                    <span class="badge badge-success" data-an-feedback-badge>— / 5.0</span>
                    <a class="button secondary btn-xs" href="{{ route('feedback.dashboard') }}">Buka Penilaian CSAT →</a>
                </div>
            </div>
            <div class="grid2" data-an-feedback-body>
                <div class="stack-xs" data-an-feedback-dist></div>
                <div class="stack-xs" data-an-feedback-recent></div>
            </div>
        </div>
    </section>

    {{-- Live Counter Quick-Open Cards (Today) --}}
    <section class="grid2 section-spacer">
        @foreach($counters as $counter)
            @php $code = $counter->code; @endphp
            <div class="card stack" style="border-top:4px solid {{ $counter->themeColor() }}">
                <div class="row row-between">
                    <div>
                        <div class="eyebrow" style="color:{{ $counter->themeColor() }}">KAUNTER {{ $code }}</div>
                        <h2 class="section-heading">{{ $counter->name }}</h2>
                        @if($counter->staff_name)
                            <div class="muted field-help">👤 {{ $counter->staff_name }}</div>
                        @endif
                    </div>
                    @if(! $readOnly || auth()->user()->isAdmin() || auth()->user()->counter_code === $code)
                        <a class="button btn-sm" href="{{ route('kaunter.show', $code) }}">
                            Buka kaunter {{ $code }}
                        </a>
                    @endif
                </div>

                <div class="stack-xs">
                    <div class="stat-row">
                        <span class="muted">Jumlah Hari Ini</span>
                        <strong class="tabular-num">{{ $counterStats[$code]['total'] ?? 0 }}</strong>
                    </div>
                    <div class="stat-row">
                        <span class="muted">Sedang Menunggu</span>
                        <strong class="tabular-num text-info">{{ $counterStats[$code]['waiting'] ?? 0 }}</strong>
                    </div>
                    <div class="stat-row">
                        <span class="muted">Selesai Berkhidmat</span>
                        <strong class="tabular-num text-success">{{ $counterStats[$code]['completed'] ?? 0 }}</strong>
                    </div>
                    <div class="stat-row">
                        <span class="muted">Dilangkau</span>
                        <strong class="tabular-num muted">{{ $counterStats[$code]['skipped'] ?? 0 }}</strong>
                    </div>
                </div>
            </div>
        @endforeach
    </section>
</div>
