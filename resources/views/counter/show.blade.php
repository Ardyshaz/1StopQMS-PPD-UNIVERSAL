@extends('layouts.app')
@section('title', 'Kaunter '.$counter->code.' — 1Stop QMS')
@section('content')
<div data-counter-live data-state-url="{{ route('kaunter.state', $counter->code) }}" class="counter-workspace">

<div class="counter-header">
    <div>
        <div class="eyebrow">Portal Operasi Petugas Kaunter</div>
        <h1 class="counter-heading">Kaunter {{ $counter->code }} · <span data-counter-name>{{ strtoupper($counter->name) }}</span></h1>
        <p data-counter-officer-row @if(!$counter->staff_name) hidden @endif class="muted counter-officer-line">
            Pegawai Bertugas: <strong data-counter-officer>{{ $counter->staff_name }}</strong>
        </p>
    </div>
    <div class="counter-header-actions">
        <span data-counter-status-badge class="status-pill {{ !$counter->is_active || $counter->status === 'CLOSED' ? 'status-closed' : ($counter->status === 'PAUSED' ? 'status-paused' : 'status-open') }}">{{ $counter->is_active ? $counter->statusLabel() : 'Ditutup' }}</span>

        @if(auth()->user()->isAdmin())
            <a class="button secondary btn-sm" href="{{ route('admin') }}">Kembali ke Admin</a>
        @endif
    </div>
</div>

{{-- Quick Status & Connection Bar for Counter Officer --}}
<div class="counter-live-bar" aria-live="polite">
    <p class="counter-connection" data-counter-connection role="status">Menyambung status kaunter…</p>
    <p class="counter-intake" data-counter-intake>{{ $counter->accepting_tickets ? 'Menerima tiket baharu' : 'Tiket baharu dihentikan; habiskan giliran sedia ada.' }}</p>
</div>

<div class="counter-status-bar">
    <div class="counter-status-summary">
        <strong>Status Kaunter Semasa:</strong>
        <span data-counter-status-label>{{ $counter->is_active ? $counter->statusLabel() : 'Ditutup' }}</span>
        <span class="muted" data-counter-status-note>{{ $counter->status_note }}</span>
    </div>
    <div class="counter-status-controls">
        <form method="post" action="{{ route('kaunter.status', $counter->code) }}" data-counter-status-action="OPEN" @if($counter->status === 'OPEN') hidden @endif>
            @csrf
            <input type="hidden" name="status" value="OPEN">
            <button type="submit" class="button btn-sm btn-success">Buka Semula Kaunter</button>
        </form>
        <form method="post" action="{{ route('kaunter.status', $counter->code) }}" data-counter-status-action="PAUSED" class="counter-pause-form" @if($counter->status !== 'OPEN') hidden @endif>
            @csrf
            <input type="hidden" name="status" value="PAUSED">
            <select name="status_note" aria-label="Sebab rehat" class="counter-pause-select">
                <option value="Waktu Rehat Pegawai">Waktu Rehat Pegawai</option>
                <option value="Rehat Tengah Hari (1:00 PM - 2:00 PM)">Rehat Tengah Hari (1–2 PM)</option>
                <option value="Waktu Solat">Waktu Solat</option>
                <option value="Urusan Rasmi Sebentar">Urusan Rasmi Sebentar</option>
            </select>
            <button type="submit" class="button secondary btn-sm">Masuk Mod Rehat</button>
        </form>
        <form method="post" action="{{ route('kaunter.status', $counter->code) }}" data-counter-status-action="CLOSED" @if($counter->status !== 'OPEN') hidden @endif>
            @csrf
            <input type="hidden" name="status" value="CLOSED">
            <input type="hidden" name="status_note" value="Kaunter Ditutup">
            <button type="submit" class="button secondary btn-sm btn-danger-text" onclick="return confirm('Tutup kaunter ini sekarang?')">Tutup Kaunter</button>
        </form>
    </div>
</div>

<p class="notice counter-ajax-feedback" data-counter-feedback role="status" hidden></p>

<div class="counter-cockpit">
    <section class="card counter-panel">
        @php($canCall = $counter->is_active && $counter->status === 'OPEN')
        <div class="counter-stage-head">
            <div class="eyebrow" data-current-label>SEKARANG DIPANGGIL</div>
            <div class="big-number" data-current-number>{{ $current?->ticket_no ?? '—' }}</div>
            <div class="row row-tight counter-stage-meta">
                <p class="counter-service-pill muted" data-current-service>{{ $current?->service_type ?? 'Belum ada nombor aktif' }}</p>
                <span class="badge badge-info tabular-num" data-current-timer data-since="{{ $current?->status === 'SERVING' ? $current->serving_at?->toIso8601String() : $current?->called_at?->toIso8601String() }}" @if(!$current) hidden @endif>00:00</span>
                <span class="badge badge-warning tabular-num counter-queue-pill">Menunggu: <strong data-waiting-count-inline>{{ $waitingCount }}</strong> orang</span>
            </div>
        </div>
        <p class="counter-workflow-guidance" data-counter-workflow role="status">{{ $current ? 'Nombor sedang dipanggil & dilayan. Klik Selesai apabila urusan tamat, atau Ulang Panggilan jika pelanggan belum tiba.' : 'Panggil nombor teratas apabila anda bersedia.' }}</p>
        <p data-current-carry class="notice" @if(!$current || $current->business_date >= today()->toDateString()) hidden @endif>Giliran dari {{ $current?->business_date }} dibawa ke hari ini. Perkhidmatan diteruskan.</p>

        <div class="counter-actions-wrap">
            <form method="post" data-queue-action="next" action="{{ route('kaunter.next', $counter->code) }}" @if($current) hidden @endif>@csrf
                @include('counter.ticket-snapshot', ['displayed' => $waiting->first()])
                <button class="button wide counter-primary-cta" type="submit" @disabled($current !== null || !$canCall || $waiting->isEmpty())>PANGGIL NOMBOR SETERUSNYA {{ $waiting->first()?->ticket_no }}</button>
            </form>
            <div class="counter-action-grid">
                <form method="post" data-queue-action="complete-next" action="{{ route('kaunter.complete-next', $counter->code) }}" @if(!$current || !$canCall || $waiting->isEmpty()) hidden @endif>@csrf @include('counter.ticket-snapshot', ['displayed' => $current])<button class="button wide btn-success" type="submit" @disabled(!$current || !$canCall || $waiting->isEmpty())>SELESAI &amp; PANGGIL SETERUSNYA</button></form>
                <form method="post" data-queue-action="complete" action="{{ route('kaunter.action', [$counter->code, 'complete']) }}" @if(!$current) hidden @endif>@csrf @include('counter.ticket-snapshot', ['displayed' => $current])<button class="button wide {{ $waiting->isEmpty() ? 'btn-success' : 'secondary' }}" type="submit" @disabled(!$current)>SELESAI URUSAN</button></form>
                <form method="post" data-queue-action="recall" action="{{ route('kaunter.action', [$counter->code, 'recall']) }}" @if(!$current || $current->status !== 'CALLED') hidden @endif>@csrf @include('counter.ticket-snapshot', ['displayed' => $current])<button class="button secondary wide" type="submit" @disabled(!$current || $current->status !== 'CALLED' || !$canCall)>ULANG PANGGILAN</button></form>
                <form method="post" data-queue-action="skip" action="{{ route('kaunter.action', [$counter->code, 'skip']) }}" @if(!$current) hidden @endif>@csrf @include('counter.ticket-snapshot', ['displayed' => $current])<button class="button danger wide" type="submit" @disabled(!$current) onclick="return confirm('Langkau nombor {{ $current?->ticket_no }}? Tindakan ini tidak boleh dibatalkan.')">LANGKAU</button></form>
            </div>
            @if($transferTargets->isNotEmpty())
                <form method="post" data-queue-action="transfer" action="{{ route('kaunter.transfer', $counter->code) }}" class="counter-transfer-bar" @if(!$current) hidden @endif>
                    @csrf
                    @include('counter.ticket-snapshot', ['displayed' => $current])
                    <label for="transfer_target" class="sr-only">Pindah ke kaunter</label>
                    <select id="transfer_target" name="target_counter" class="counter-pause-select" required>
                        @foreach($transferTargets as $target)
                            <option value="{{ $target->code }}">Pindah ke Kaunter {{ $target->code }} — {{ $target->name }}</option>
                        @endforeach
                    </select>
                    <button class="button secondary btn-sm" type="submit" @disabled(!$current)>⇄ Pindah Kaunter</button>
                </form>
            @endif
            <div class="counter-shortcuts muted" aria-label="Pintasan papan kekunci">
                <span><kbd>N</kbd> Panggil</span>
                <span><kbd>R</kbd> Ulang</span>
                <span><kbd>C</kbd> Selesai</span>
            </div>
        </div>
    </section>

    <section class="card counter-queue-card">
        <div class="counter-queue-head">
            <div>
                <h2>Senarai Menunggu</h2>
                <small class="muted" data-services-handled>{{ $counter->services_handled ? 'Urusan: '.$counter->services_handled : '' }}</small>
            </div>
            <span class="badge badge-info" data-waiting-count>{{ $waitingCount }}</span>
        </div>
        <p data-waiting-empty @if($waiting->isNotEmpty()) hidden @endif class="muted counter-queue-empty">Tiada nombor menunggu dalam barisan buat masa ini.</p>
        <p class="muted counter-queue-note">Paparan dihadkan kepada 50 tiket terawal; jumlah termasuk semua tiket menunggu.</p>
        <ol data-waiting-list class="counter-waiting-list">
            @foreach($waiting as $ticket)
                <li>
                    <strong>{{ $ticket->ticket_no }}</strong>
                    @if($ticket->business_date < today()->toDateString()) <small class="muted">(dibawa dari {{ $ticket->business_date }})</small> @endif
                    <span class="muted"> — {{ $ticket->service_type }}</span>
                    <span class="badge badge-neutral counter-waiting-time">{{ $ticket->created_at->format('h:i A') }}</span>
                </li>
            @endforeach
        </ol>

        <form method="post" action="{{ route('kaunter.clear-waiting', $counter->code) }}" data-clear-waiting-form @if($waiting->isEmpty()) hidden @endif onsubmit="return confirm('Kosongkan dan batalkan semua nombor yang sedang menunggu di Kaunter {{ $counter->code }}? Tindakan ini direkodkan dalam audit.')">
            @csrf
            <button type="submit" class="button secondary wide btn-sm btn-danger-text">✕ Kosongkan Semua Sedang Menunggu</button>
        </form>

        <details class="counter-skipped-drawer" data-skipped-drawer @if($skipped->isEmpty()) hidden @endif>
            <summary>Dilangkau Hari Ini (<span data-skipped-count>{{ $skipped->count() }}</span>)</summary>
            <ul class="counter-skipped-list" data-skipped-list data-recall-url="{{ route('kaunter.recall-skipped', $counter->code) }}">
                @foreach($skipped as $st)
                    <li>
                        <div>
                            <strong>{{ $st->ticket_no }}</strong>
                            <span class="muted"> — {{ $st->service_type }}</span>
                        </div>
                        <form method="post" action="{{ route('kaunter.recall-skipped', $counter->code) }}" data-recall-skipped-form>
                            @csrf
                            <input type="hidden" name="ticket_id" value="{{ $st->id }}">
                            <input type="hidden" name="expected_version" value="{{ $st->version }}">
                            <button type="submit" class="button secondary btn-xs" @disabled($current !== null || !$canCall)>Panggil Semula</button>
                        </form>
                    </li>
                @endforeach
            </ul>
        </details>
    </section>
</div>
</div>
@endsection
