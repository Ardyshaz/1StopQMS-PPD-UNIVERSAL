{{-- TAB 4: PRESTASI KAUNTER & ANALISIS INFOGRAFIK --}}
@php
    $analyticsUrl = $analyticsUrl ?? route('admin.analytics');
    $reportPdfUrl = $reportPdfUrl ?? route('admin.report.pdf');
    $readOnly = $readOnly ?? false;
@endphp
<div class="admin-tab-pane {{ $activeSection === 'counter-stats' ? 'is-active' : '' }}" data-admin-tab-pane="counter-stats" id="admin-panel-counter-stats" role="tabpanel" aria-labelledby="admin-tab-counter-stats">

    {{-- Interactive Date Search & PDF Report Toolbar --}}
    <section class="card stack analytics-studio" data-analytics-studio data-analytics-url="{{ $analyticsUrl }}" data-report-url="{{ $reportPdfUrl }}">
        <div class="row row-between">
            <div>
                <div class="eyebrow text-info">Analisis Visual &amp; Laporan Eksekutif</div>
                <h2 class="section-heading">Infografik Prestasi Giliran</h2>
                <p class="muted section-sub">Carian mengikut tarikh atau julat tarikh untuk analisis graf, carta pai, dan muat turun laporan PDF rasmi {{ config('qms.org_short_name') }}.</p>
            </div>
            <div class="row row-tight">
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

        <div class="row row-tight">
            <span class="eyebrow-xs muted">PILIHAN PANTAS:</span>
            <button type="button" class="chip-btn" data-analytics-preset="today">Hari Ini</button>
            <button type="button" class="chip-btn" data-analytics-preset="7d">7 Hari Terakhir</button>
            <button type="button" class="chip-btn" data-analytics-preset="month">Bulan Ini</button>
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
                    <h3 class="section-heading">Beban Mengikut Jam (08:00 – 17:00)</h3>
                    <span class="badge badge-info" data-an-hourly-peak>Puncak: —</span>
                </div>
                <div class="bar-chart-wrap" data-an-hourly></div>
            </div>
        </div>

        {{-- Counter Comparison & Service Share --}}
        <div class="grid2">
            <div class="chart-card stack-sm">
                <h3 class="section-heading">Perbandingan Prestasi Kaunter</h3>
                <div class="stack-sm" data-an-counters></div>
            </div>
            <div class="chart-card stack-sm">
                <h3 class="section-heading">Pecahan Mengikut Urusan</h3>
                <div class="stack-sm" data-an-services></div>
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
