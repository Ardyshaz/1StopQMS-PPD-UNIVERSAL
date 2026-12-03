@extends('layouts.app')
@section('title', 'Status '.$ticket->ticket_no.' — 1Stop QMS')
@section('shell-class', 'narrow')
@section('content')
@php
    $statusClass = match($ticket->status) {
        'CALLED' => 'badge-warning',
        'SERVING' => 'badge-info',
        'COMPLETED' => 'badge-success',
        'CANCELLED' => 'badge-danger',
        default => 'badge-info',
    };
@endphp
<div class="card ticket-pass stack" data-status-page data-state-url="{{ route('queue.state', $token) }}">
    <div data-status-called @if($ticket->status !== 'CALLED') hidden @endif class="ticket-called-banner" role="alert">
        NOMBOR ANDA DIPANGGIL — SILA KE KAUNTER {{ $ticket->counter_code }}
    </div>

    <div class="ticket-pass-head">
        <div class="eyebrow">Nombor Anda</div>
        <div class="big-number">{{ $ticket->ticket_no }}</div>
        <p class="ticket-pass-meta">{{ $ticket->service_type }} · <strong>Kaunter {{ $ticket->counter_code }}</strong></p>
        <div>
            <span data-ticket-state class="badge {{ $statusClass }}">
                @if($ticket->status === 'WAITING') Menunggu
                @elseif($ticket->status === 'CALLED') Dipanggil
                @elseif($ticket->status === 'SERVING') Sedang Dilayan
                @elseif($ticket->status === 'COMPLETED') Selesai
                @elseif($ticket->status === 'SKIPPED') Dilangkau
                @elseif($ticket->status === 'CANCELLED') Dibatalkan
                @else {{ $ticket->status }} @endif
            </span>
        </div>
    </div>

    <p data-status-carry @if($ticket->business_date >= $ticket->queue_date) hidden @endif class="notice">
        Giliran asal {{ $ticket->business_date }} dibawa ke {{ $ticket->queue_date }} tanpa menukar nombor atau status perkhidmatan.
    </p>

    <div class="ticket-divider" aria-hidden="true"></div>

    <div class="grid2 ticket-metrics">
        <div class="ticket-metric-tile">
            <div class="eyebrow">Sedang dilayan</div>
            <strong class="ticket-metric-val" data-status-current>{{ $current?->ticket_no ?? '—' }}</strong>
        </div>
        <div class="ticket-metric-tile">
            <div class="eyebrow">Di hadapan anda</div>
            <strong class="ticket-metric-val" data-status-ahead>{{ $ahead }}</strong>
        </div>
    </div>

    <div class="ticket-info-strip">
        <p class="ticket-counter-line">Status kaunter: <strong data-status-counter>{{ $counterStatus }}</strong></p>
        <p class="ticket-estimate" data-status-estimate>@if($ticket->status === 'WAITING')@if($estimate['range'] !== null) Anggaran menunggu: {{ $estimate['range'][0] }}–{{ $estimate['range'][1] }} minit. Anggaran boleh berubah. @else {{ $estimate['reason'] }} @endif @endif</p>
    </div>

    <div class="row row-tight ticket-actions-row">
        <button type="button" class="button secondary btn-sm" data-alert-toggle aria-pressed="false">🔔 Aktifkan Bunyi &amp; Getar</button>
        <button type="button" class="button secondary btn-sm" data-copy-link="{{ route('queue.status', $token) }}">Salin Pautan</button>
    </div>

    <p data-status-connection class="ticket-connection muted" role="status">Status dikemas kini secara automatik setiap 5 saat.</p>
</div>
@endsection
