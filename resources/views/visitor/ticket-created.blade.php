@extends('layouts.app')
@section('title', 'Nombor Giliran — 1Stop QMS')
@section('shell-class', 'narrow')
@section('content')
<div class="card ticket-pass stack">
    <div class="ticket-pass-head">
        <span class="badge badge-success">Tiket Berjaya Dijana</span>
        <div class="eyebrow">NOMBOR ANDA</div>
        <div class="big-number">{{ $ticket->ticket_no }}</div>
        <p class="ticket-pass-meta">{{ $ticket->service_type }} · <strong>Kaunter {{ $ticket->counter_code }}</strong></p>
    </div>

    <div class="ticket-divider" aria-hidden="true"></div>

    <p class="muted" style="margin:0">Simpan pautan sulit status giliran anda untuk semakan kemudian.</p>
    <a class="button wide checkin-submit" href="{{ route('queue.status', $visitorToken) }}">LIHAT STATUS GILIRAN</a>
    <div class="ticket-share-wrap">
        <div class="ticket-share-link">{{ route('queue.status', $visitorToken) }}</div>
        <button type="button" class="button secondary btn-sm" data-copy-link="{{ route('queue.status', $visitorToken) }}">Salin Pautan</button>
    </div>
</div>
@endsection
