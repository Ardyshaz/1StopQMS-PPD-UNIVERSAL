@extends('layouts.app')
@section('title', 'Penilaian & Kepuasan Pelanggan (CSAT) — 1Stop QMS')
@section('content')
@php
    $queryParams = request()->query();
    $periodText = $filters['preset'] === 'all'
        ? 'Semua Masa'
        : ($filters['from'] === $filters['to']
            ? \Illuminate\Support\Carbon::parse($filters['from'])->locale('ms')->translatedFormat('j F Y')
            : \Illuminate\Support\Carbon::parse($filters['from'])->locale('ms')->translatedFormat('j M Y').' – '.\Illuminate\Support\Carbon::parse($filters['to'])->locale('ms')->translatedFormat('j M Y'));

    $avgEmoji = match (true) {
        $summary['avg_rating'] === null => '—',
        $summary['avg_rating'] >= 4.5 => '😍',
        $summary['avg_rating'] >= 3.8 => '🙂',
        $summary['avg_rating'] >= 2.8 => '😐',
        $summary['avg_rating'] >= 1.8 => '😕',
        default => '😠',
    };

    $presetUrl = fn (string $preset): string => route('feedback.dashboard', array_filter([
        'preset' => $preset,
        'counter' => $filters['counter'],
        'rating' => $filters['rating'],
        'source' => $filters['source'],
        'status' => $filters['status'],
        'comment_only' => $filters['comment_only'] ? '1' : null,
        'q' => $filters['q'],
    ], fn ($v) => $v !== null && $v !== ''));
@endphp

{{-- Executive Header --}}
<div class="admin-hero-header">
    <div class="admin-heading">
        <div class="eyebrow">Kepuasan Pelanggan &amp; Pengurusan Tinjauan · {{ config('qms.org_short_name') }}</div>
        <h1 class="admin-title">Penilaian &amp; Indeks CSAT</h1>
        <p class="muted admin-subtitle">
            Tempoh: <strong>{{ $periodText }}</strong>
            @if($filters['counter']) · Kaunter {{ $filters['counter'] }} @endif
            @if(! $isAdmin) · Paparan baca sahaja untuk petugas kaunter @endif
        </p>
    </div>
    <div class="admin-header-actions">
        <a class="button secondary btn-sm" href="{{ route('feedback.export', $queryParams) }}">⬇ Muat Turun CSV</a>
        <a class="button btn-sm" href="{{ route('feedback.pdf', $queryParams) }}" target="_blank">📄 Laporan PDF CSAT</a>
        @if($isAdmin)
            <span class="admin-role-badge">Administrator</span>
        @else
            <span class="badge badge-neutral">Baca Sahaja</span>
        @endif
    </div>
</div>

{{-- Filter Bar & Quick Presets --}}
<section class="card stack csat-filter-card">
    <div class="row row-tight analytics-presets-bar">
        <span class="eyebrow-xs muted">TEMPOH PANTAS:</span>
        @foreach(['today' => 'Hari Ini', 'this_week' => 'Minggu Ini', 'last_week' => 'Minggu Lepas', 'month' => 'Bulan Ini', 'last_month' => 'Bulan Lepas', 'all' => 'Semua Masa'] as $pKey => $pLabel)
            <a class="chip-btn {{ $filters['preset'] === $pKey ? 'is-active' : '' }}" href="{{ $presetUrl($pKey) }}">{{ $pLabel }}</a>
        @endforeach
        @if($isAdmin && $summary['archived_count'] > 0)
            <a class="chip-btn {{ $filters['status'] === 'archived' ? 'is-active' : '' }}" style="margin-left:auto" href="{{ route('feedback.dashboard', ['preset' => 'all', 'status' => 'archived']) }}">
                Arkib / Ujian ({{ $summary['archived_count'] }})
            </a>
        @endif
    </div>

    <form method="get" action="{{ route('feedback.dashboard') }}" class="csat-filter-grid control-box-gray">
        <label>Dari Tarikh
            <input type="date" name="from" value="{{ $filters['from'] }}">
        </label>
        <label>Hingga Tarikh
            <input type="date" name="to" value="{{ $filters['to'] }}">
        </label>
        <label>Kaunter
            <select name="counter">
                <option value="">Semua Kaunter</option>
                @foreach($counters as $c)
                    <option value="{{ $c->code }}" @selected($filters['counter'] === $c->code)>Kaunter {{ $c->code }} — {{ $c->name }}</option>
                @endforeach
            </select>
        </label>
        <label>Skor
            <select name="rating">
                <option value="">Semua Skor</option>
                <option value="satisfied" @selected($filters['rating'] === 'satisfied')>Puas Hati (4 – 5)</option>
                <option value="neutral" @selected($filters['rating'] === 'neutral')>Sederhana (3)</option>
                <option value="low" @selected($filters['rating'] === 'low')>Perlu Perhatian (1 – 2)</option>
                @foreach(array_reverse($scale, true) as $score => $meta)
                    <option value="{{ $score }}" @selected($filters['rating'] === (string) $score)>{{ $meta['emoji'] }} {{ $score }} — {{ $meta['label'] }}</option>
                @endforeach
            </select>
        </label>
        <label>Sumber QR
            <select name="source">
                <option value="">Semua Sumber</option>
                <option value="ticket_qr" @selected($filters['source'] === 'ticket_qr')>QR Tiket Kiosk/Giliran</option>
                <option value="counter_qr" @selected($filters['source'] === 'counter_qr')>QR Standee Meja Kaunter</option>
            </select>
        </label>
        <label>Status Semakan
            <select name="status">
                <option value="">Semua Status Aktif</option>
                @foreach($reviewStatuses as $sKey => $sLabel)
                    <option value="{{ $sKey }}" @selected($filters['status'] === $sKey)>{{ $sLabel }}</option>
                @endforeach
                @if($isAdmin)
                    <option value="archived" @selected($filters['status'] === 'archived')>Diarkib / Ujian</option>
                @endif
            </select>
        </label>
        <label>Carian (Ulasan / No. Tiket / Tag)
            <input type="search" name="q" value="{{ $filters['q'] }}" placeholder="cth: 1001, mesra, lama...">
        </label>
        <div class="csat-filter-actions">
            <label class="csat-check-inline">
                <input type="checkbox" name="comment_only" value="1" @checked($filters['comment_only'])>
                <span>Ada ulasan sahaja</span>
            </label>
            <div class="row row-tight">
                <button type="submit" class="button btn-sm">Tapis</button>
                <a class="button secondary btn-sm" href="{{ route('feedback.dashboard') }}">Reset</a>
            </div>
        </div>
    </form>
</section>

{{-- 4 Executive CSAT KPI Cards --}}
<div class="admin-kpi-grid section-spacer">
    <div class="kpi-card">
        <div class="kpi-icon-wrap kpi-amber" aria-hidden="true"><span style="font-size:1.35rem;line-height:1">{{ $avgEmoji }}</span></div>
        <div>
            <div class="kpi-label">Skor Purata CSAT</div>
            <div class="kpi-val tabular-num">{{ $summary['avg_rating'] !== null ? number_format($summary['avg_rating'], 2).' / 5.0' : '—' }}</div>
            <div class="muted field-help">{{ $summary['with_comment_count'] }} dengan ulasan bertulis</div>
        </div>
    </div>
    <div class="kpi-card">
        <div class="kpi-icon-wrap kpi-green" aria-hidden="true">
            <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><path d="M22 11.08V12a10 10 0 1 1-5.93-9.14"></path><polyline points="22 4 12 14.01 9 11.01"></polyline></svg>
        </div>
        <div>
            <div class="kpi-label">Indeks Puas Hati (4 – 5)</div>
            <div class="kpi-val tabular-num text-success">{{ $summary['csat_rate'] !== null ? $summary['csat_rate'].'%' : '—' }}</div>
            <div class="muted field-help">{{ $summary['satisfied_count'] }} daripada {{ $summary['total'] }} responden</div>
        </div>
    </div>
    <div class="kpi-card">
        <div class="kpi-icon-wrap kpi-blue" aria-hidden="true">
            <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><path d="M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"></path><circle cx="9" cy="7" r="4"></circle><path d="M23 21v-2a4 4 0 0 0-3-3.87"></path><path d="M16 3.13a4 4 0 0 1 0 7.75"></path></svg>
        </div>
        <div>
            <div class="kpi-label">Jumlah Responden &amp; Kadar</div>
            <div class="kpi-val tabular-num text-info">{{ $summary['total'] }}</div>
            <div class="muted field-help">
                @if($summary['response_rate'] !== null)
                    Kadar respon {{ $summary['response_rate'] }}% ({{ $summary['completed_tickets'] }} tiket selesai)
                @else
                    {{ $summary['completed_tickets'] }} tiket selesai dalam tempoh
                @endif
            </div>
        </div>
    </div>
    <div class="kpi-card">
        <div class="kpi-icon-wrap kpi-slate" aria-hidden="true">
            <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><rect x="3" y="3" width="7" height="7"></rect><rect x="14" y="3" width="7" height="7"></rect><rect x="14" y="14" width="7" height="7"></rect><rect x="3" y="14" width="7" height="7"></rect></svg>
        </div>
        <div>
            <div class="kpi-label">Sumber &amp; Perlu Perhatian</div>
            <div class="kpi-val kpi-val-compact tabular-num">
                {{ $summary['ticket_qr_count'] }} <small class="muted" style="font-size:.75rem;font-weight:700">Tiket</small> · {{ $summary['counter_qr_count'] }} <small class="muted" style="font-size:.75rem;font-weight:700">Meja</small>
            </div>
            <div class="field-help {{ $summary['unreviewed_low_count'] > 0 ? 'text-danger' : 'muted' }}">
                @if($summary['unreviewed_low_count'] > 0)
                    ⚠ {{ $summary['unreviewed_low_count'] }} skor rendah (1–2) belum disemak
                @else
                    {{ $summary['low_count'] }} skor rendah (1–2) dalam tempoh
                @endif
            </div>
        </div>
    </div>
</div>

{{-- Visual Distribution & Counter Comparison --}}
<section class="grid2 section-spacer">
    <div class="card stack-sm">
        <div class="row row-between">
            <div>
                <h2 class="section-heading">Taburan Skor Emoji (1 – 5)</h2>
                <small class="muted">Pecahan maklum balas aktif dalam tempoh dipilih</small>
            </div>
            <span class="badge badge-neutral">{{ $summary['total'] }} penilaian</span>
        </div>
        <div class="stack-xs">
            @foreach($summary['distribution'] as $row)
                <div class="feedback-dist-row">
                    <span class="feedback-dist-emoji" aria-hidden="true">{{ $row['emoji'] }}</span>
                    <span class="feedback-dist-label">{{ $row['score'] }} · {{ $row['label'] }}</span>
                    <div class="feedback-dist-track" aria-hidden="true">
                        <div class="feedback-dist-fill {{ $row['score'] <= 2 ? 'is-low' : ($row['score'] === 3 ? 'is-mid' : '') }}" style="width:{{ $row['share'] }}%"></div>
                    </div>
                    <strong class="feedback-dist-count tabular-num">{{ $row['count'] }} <span class="muted">({{ $row['share'] }}%)</span></strong>
                </div>
            @endforeach
        </div>

        @if(count($summary['top_tags']) > 0)
            <div class="csat-tags-summary">
                <div class="eyebrow-xs muted" style="margin-bottom:6px">TAG PALING KERAP DIPILIH PELAWAT</div>
                <div class="row row-tight" style="flex-wrap:wrap">
                    @foreach($summary['top_tags'] as $t)
                        <span class="csat-tag-pill">{{ $t['tag'] }} <strong>{{ $t['count'] }}</strong></span>
                    @endforeach
                </div>
            </div>
        @endif
    </div>

    <div class="card stack-sm">
        <div class="row row-between">
            <div>
                <h2 class="section-heading">CSAT Mengikut Kaunter</h2>
                <small class="muted">Perbandingan purata skor &amp; kadar puas hati</small>
            </div>
        </div>
        <div class="stack-xs">
            @foreach($summary['by_counter'] as $c)
                <div class="csat-counter-card" style="border-left:4px solid {{ $c['color'] }}">
                    <div class="row row-between">
                        <div>
                            <strong>Kaunter {{ $c['code'] }} — {{ $c['name'] }}</strong>
                            @if($c['staff_name'])<div class="muted field-help">👤 {{ $c['staff_name'] }}</div>@endif
                        </div>
                        <div style="text-align:right">
                            <strong class="tabular-num" style="font-size:1.05rem">{{ $c['avg_rating'] !== null ? number_format($c['avg_rating'], 2).' / 5' : '—' }}</strong>
                            <div class="muted field-help">{{ $c['count'] }} rekod @if($c['csat_rate'] !== null)· {{ $c['csat_rate'] }}% CSAT @endif</div>
                        </div>
                    </div>
                    @if($c['low_count'] > 0)
                        <div class="field-help text-danger" style="margin-top:4px">{{ $c['low_count'] }} penilaian skor 1–2</div>
                    @endif
                </div>
            @endforeach
        </div>

        @if(count($summary['daily']) > 1)
            @php $maxDayCnt = max(1, collect($summary['daily'])->max('count') ?? 1); @endphp
            <div class="csat-daily-strip">
                <div class="eyebrow-xs muted" style="margin-bottom:6px">TREND HARIAN TERKINI (JUMLAH &amp; PURATA)</div>
                <div class="csat-daily-bars">
                    @foreach($summary['daily'] as $d)
                        @php $pct = max(10, round(($d['count'] / $maxDayCnt) * 100)); @endphp
                        <div class="csat-daily-col" title="{{ $d['label'] }}: {{ $d['count'] }} penilaian · Purata {{ number_format($d['avg'], 2) }}/5 ({{ $d['csat'] }}% CSAT)">
                            <span class="csat-daily-val tabular-num">{{ $d['count'] }}</span>
                            <div class="csat-daily-bar-track">
                                <div class="csat-daily-bar-fill {{ $d['avg'] < 3.5 ? 'is-warn' : '' }}" style="height:{{ $pct }}%"></div>
                            </div>
                            <span class="csat-daily-lbl">{{ $d['short'] }}</span>
                        </div>
                    @endforeach
                </div>
            </div>
        @endif
    </div>
</section>

{{-- Feedback Inbox Table --}}
<section class="card stack section-spacer">
    <div class="row row-between">
        <div>
            <div class="eyebrow text-info">Peti Masuk Maklum Balas Pelawat</div>
            <h2 class="section-heading">
                @if($filters['status'] === 'archived')
                    Rekod Diarkib / Ujian ({{ $items->total() }})
                @else
                    Senarai Penilaian ({{ $items->total() }})
                @endif
            </h2>
            <p class="muted section-sub">
                Paparan setiap penilaian daripada QR tiket unik dan standee meja kaunter lengkap dengan korelasi masa menunggu &amp; servis.
            </p>
        </div>
        @if($filters['rating'] !== 'low' && $summary['low_count'] > 0)
            <a class="button secondary btn-sm" href="{{ route('feedback.dashboard', array_merge($queryParams, ['rating' => 'low'])) }}">
                Tapis Skor Rendah ({{ $summary['low_count'] }})
            </a>
        @endif
    </div>

    @if($items->isEmpty())
        <div class="csat-empty-box">
            <div style="font-size:2rem" aria-hidden="true">📋</div>
            <strong>Belum ada penilaian bagi tapisan ini.</strong>
            <p class="muted" style="max-width:520px;margin:4px auto 0">
                @if($summary['total'] === 0 && $filters['status'] !== 'archived')
                    Sebaik sahaja standee QR diletakkan di meja kaunter atau pelawat mengimbas QR tiket selepas dipanggil/selesai, semua maklum balas akan muncul secara langsung di sini.
                @else
                    Cuba ubah julat tarikh atau klik <em>Reset</em> untuk melihat semua rekod penilaian.
                @endif
            </p>
        </div>
    @else
        <div class="table-wrap">
            <table class="table csat-inbox-table">
                <thead>
                    <tr>
                        <th>Tarikh &amp; Masa</th>
                        <th>Kaunter &amp; Sumber</th>
                        <th>Penilaian</th>
                        <th>Korelasi Tiket</th>
                        <th>Tag &amp; Ulasan Pelawat</th>
                        <th>Status Semakan</th>
                        @if($isAdmin)
                            <th>Tindakan Admin</th>
                        @endif
                    </tr>
                </thead>
                <tbody>
                    @foreach($items as $fb)
                        @php
                            $meta = $scale[$fb->rating] ?? ['emoji' => '⭐', 'label' => (string) $fb->rating];
                            $ticket = $fb->ticket;
                            $waitMin = null;
                            $serviceMin = null;
                            if ($ticket) {
                                if ($ticket->created_at && $ticket->called_at) {
                                    $w = (int) round($ticket->created_at->diffInSeconds($ticket->called_at, false) / 60);
                                    if ($w >= 0 && $w <= 480) {
                                        $waitMin = $w;
                                    }
                                }
                                $sStart = $ticket->serving_at ?? $ticket->called_at;
                                if ($sStart && $ticket->completed_at) {
                                    $sv = (int) round($sStart->diffInSeconds($ticket->completed_at, false) / 60);
                                    if ($sv >= 0 && $sv <= 240) {
                                        $serviceMin = $sv;
                                    }
                                }
                            }
                            $statusBadge = match ($fb->review_status) {
                                'actioned' => 'badge-success',
                                'reviewed' => 'badge-info',
                                default => $fb->rating <= 2 ? 'badge-danger' : 'badge-neutral',
                            };
                        @endphp
                        <tr class="{{ $fb->rating <= 2 && $fb->archived_at === null ? 'csat-row-low' : '' }}">
                            <td class="tabular-num" style="white-space:nowrap">
                                <strong>{{ $fb->feedback_date }}</strong>
                                <div class="muted field-help">{{ $fb->created_at?->timezone('Asia/Kuala_Lumpur')->format('g:i A') }}</div>
                            </td>
                            <td style="white-space:nowrap">
                                <span class="badge badge-dark">Kaunter {{ $fb->counter_code }}</span>
                                <div class="field-help" style="margin-top:4px">
                                    @if($fb->source === 'ticket_qr')
                                        <span class="badge badge-info">QR Tiket</span>
                                    @else
                                        <span class="badge badge-neutral">QR Meja</span>
                                    @endif
                                </div>
                            </td>
                            <td style="white-space:nowrap">
                                <div class="csat-rating-cell">
                                    <span class="csat-rating-emoji" aria-hidden="true">{{ $meta['emoji'] }}</span>
                                    <div>
                                        <strong class="tabular-num">{{ $fb->rating }}/5</strong>
                                        <div class="muted field-help">{{ $meta['label'] }}</div>
                                    </div>
                                </div>
                            </td>
                            <td>
                                @if($ticket)
                                    <strong class="tabular-num">#{{ $ticket->ticket_no }}</strong>
                                    <div class="muted field-help">{{ $ticket->service_type }}</div>
                                    @if($waitMin !== null || $serviceMin !== null)
                                        <div class="muted field-help tabular-num">
                                            @if($waitMin !== null) Tunggu {{ $waitMin }}m @endif
                                            @if($waitMin !== null && $serviceMin !== null) · @endif
                                            @if($serviceMin !== null) Servis {{ $serviceMin }}m @endif
                                        </div>
                                    @endif
                                @else
                                    <span class="muted field-help">Tanpa tiket (Standee)</span>
                                @endif
                            </td>
                            <td style="min-width:210px">
                                @if(is_array($fb->tags) && count($fb->tags) > 0)
                                    <div class="row row-tight" style="flex-wrap:wrap;margin-bottom:4px">
                                        @foreach($fb->tags as $tag)
                                            <span class="csat-tag-chip">{{ $tag }}</span>
                                        @endforeach
                                    </div>
                                @endif
                                @if($fb->comment)
                                    <div class="csat-comment-text">{{ $fb->comment }}</div>
                                @elseif(! is_array($fb->tags) || count($fb->tags) === 0)
                                    <span class="muted field-help">— Tiada ulasan —</span>
                                @endif
                            </td>
                            <td>
                                @if($fb->archived_at)
                                    <span class="badge badge-warning">Diarkib</span>
                                @else
                                    <span class="badge {{ $statusBadge }}">{{ $reviewStatuses[$fb->review_status] ?? $fb->review_status }}</span>
                                @endif
                                @if($fb->admin_note)
                                    <div class="muted field-help" style="margin-top:4px;max-width:200px">Nota: {{ $fb->admin_note }}</div>
                                @endif
                                @if($fb->reviewer && $fb->reviewed_at)
                                    <div class="muted field-help" style="font-size:.7rem">{{ $fb->reviewer->name }} · {{ $fb->reviewed_at->timezone('Asia/Kuala_Lumpur')->format('j/n g:i A') }}</div>
                                @endif
                            </td>
                            @if($isAdmin)
                                <td>
                                    <div class="stack-xs">
                                        <details class="csat-review-details">
                                            <summary class="button secondary btn-xs">Semak / Nota</summary>
                                            <form method="post" action="{{ route('feedback.review', $fb) }}" class="csat-review-form stack-xs">
                                                @csrf
                                                @method('PATCH')
                                                <select name="review_status" aria-label="Status semakan">
                                                    @foreach($reviewStatuses as $sKey => $sLabel)
                                                        <option value="{{ $sKey }}" @selected($fb->review_status === $sKey)>{{ $sLabel }}</option>
                                                    @endforeach
                                                </select>
                                                <textarea name="admin_note" rows="2" maxlength="500" placeholder="Nota susulan dalaman (pilihan)">{{ $fb->admin_note }}</textarea>
                                                <button type="submit" class="button btn-xs">Simpan</button>
                                            </form>
                                        </details>
                                        <form method="post" action="{{ route('feedback.archive', $fb) }}">
                                            @csrf
                                            @method('PATCH')
                                            <button type="submit" class="button secondary btn-xs" style="width:100%">
                                                {{ $fb->archived_at ? 'Pulihkan' : 'Arkib / Ujian' }}
                                            </button>
                                        </form>
                                    </div>
                                </td>
                            @endif
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>

        @if($items->hasPages())
            <div class="row row-between" style="margin-top:8px">
                <span class="muted field-help">Paparan {{ $items->firstItem() }}–{{ $items->lastItem() }} daripada {{ $items->total() }} rekod</span>
                <div class="row row-tight">
                    @if($items->onFirstPage())
                        <span class="button secondary btn-xs" style="opacity:.45;pointer-events:none">← Sebelum</span>
                    @else
                        <a class="button secondary btn-xs" href="{{ $items->previousPageUrl() }}">← Sebelum</a>
                    @endif
                    @if($items->hasMorePages())
                        <a class="button secondary btn-xs" href="{{ $items->nextPageUrl() }}">Seterusnya →</a>
                    @else
                        <span class="button secondary btn-xs" style="opacity:.45;pointer-events:none">Seterusnya →</span>
                    @endif
                </div>
            </div>
        @endif
    @endif
</section>

{{-- Admin-Only Survey Management & QR Standee Hub --}}
@if($isAdmin)
    <section class="grid2 section-spacer">
        <div class="card stack">
            <div>
                <div class="eyebrow text-info">Pengurusan Tinjauan (Admin)</div>
                <h2 class="section-heading">Tetapan Borang Penilaian</h2>
                <p class="muted section-sub">Kawal pengaktifan saluran penilaian, waktu operasi, soalan tinjauan dan senarai tag pantas 1-tap tanpa ubah kod.</p>
            </div>
            <form method="post" action="{{ route('feedback.settings') }}" class="stack">
                @csrf
                <div class="stack-xs">
                    <label class="csat-check-inline">
                        <input type="checkbox" name="public_enabled" value="1" @checked(old('public_enabled', $surveySettings['public_enabled']))>
                        <span><strong>Aktifkan penilaian Standee QR Meja Kaunter</strong> (<code>/nilai</code>)</span>
                    </label>
                    <label class="csat-check-inline">
                        <input type="checkbox" name="ticket_enabled" value="1" @checked(old('ticket_enabled', $surveySettings['ticket_enabled']))>
                        <span><strong>Aktifkan penilaian QR Tiket Pelawat</strong> (<code>/queue/{token}</code>)</span>
                    </label>
                    <label class="csat-check-inline">
                        <input type="checkbox" name="allow_weekends" value="1" @checked(old('allow_weekends', $surveySettings['allow_weekends']))>
                        <span>Benarkan penilaian meja kaunter pada hujung minggu (Sabtu/Ahad)</span>
                    </label>
                </div>

                <div>
                    <label for="survey_prompt_title">Soalan Utama Penilaian</label>
                    <input id="survey_prompt_title" name="prompt_title" maxlength="160" required value="{{ old('prompt_title', $surveySettings['prompt_title']) }}">
                </div>

                <div class="grid2">
                    <div>
                        <label for="survey_operating_start">Waktu Mula Operasi (MYT)</label>
                        <input id="survey_operating_start" type="time" name="operating_start" required value="{{ old('operating_start', $surveySettings['operating_start']) }}">
                    </div>
                    <div>
                        <label for="survey_operating_end">Waktu Tamat Operasi (MYT)</label>
                        <input id="survey_operating_end" type="time" name="operating_end" required value="{{ old('operating_end', $surveySettings['operating_end']) }}">
                    </div>
                </div>

                <div>
                    <label for="survey_quick_tags">Tag Ulasan Pantas 1-Tap (satu baris bagi setiap tag, maks 12)</label>
                    <textarea id="survey_quick_tags" name="quick_tags" rows="5" maxlength="600">{{ old('quick_tags', $surveySettings['quick_tags_text']) }}</textarea>
                    <p class="muted field-help">Pelawat boleh klik tag ini di telefon tanpa perlu menaip ulasan panjang.</p>
                </div>

                <div>
                    <button type="submit" class="button">Simpan Tetapan Tinjauan</button>
                </div>
            </form>
        </div>

        <div class="card stack">
            <div class="row row-between">
                <div>
                    <div class="eyebrow text-info">Standee Meja Kaunter (A6 &amp; A4)</div>
                    <h2 class="section-heading">Pusat QR Penilaian</h2>
                    <p class="muted section-sub">Cetak dan letakkan di meja kaunter supaya pelawat mudah mengimbas selepas urusan selesai.</p>
                </div>
                <a class="button secondary btn-sm" href="{{ route('admin.feedback.poster') }}" target="_blank">🖨️ Standee Umum</a>
            </div>

            <div class="stack-sm">
                @foreach($counters as $c)
                    @php $fbUrl = $feedbackQrLinks[$c->code] ?? route('feedback.show', $c->code); @endphp
                    <div class="csat-qr-row" style="border-left:4px solid {{ $c->themeColor() }}">
                        <div>
                            <strong>Kaunter {{ $c->code }} — {{ $c->name }}</strong>
                            <div class="muted field-help"><a href="{{ $fbUrl }}" target="_blank" class="qr-url-link">{{ $fbUrl }}</a></div>
                        </div>
                        <div class="row row-tight">
                            <button type="button" class="button secondary btn-xs" data-copy-link="{{ $fbUrl }}">Salin</button>
                            <a class="button btn-xs" href="{{ route('admin.feedback.poster', $c->code) }}" target="_blank">🖨️ Cetak A6/A4</a>
                        </div>
                    </div>
                @endforeach
            </div>

            <div class="notice stack-xs">
                <strong>Tip Pengujian Sebelum Pasang Standee:</strong>
                <p style="margin:0">Sebagai Admin, anda boleh imbas pautan <code>/nilai/A</code> atau <code>/nilai/B</code> pada bila-bila masa untuk menguji borang, kemudian klik butang <strong>Arkib / Ujian</strong> pada rekod ujian tersebut agar statistik rasmi kekal bersih.</p>
            </div>
        </div>
    </section>
@endif
@endsection
