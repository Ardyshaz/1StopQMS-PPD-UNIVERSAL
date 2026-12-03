@extends('layouts.app')
@section('title', 'Pilih Urusan — 1Stop QMS')
@section('shell-class', 'narrow')
@section('content')
<div class="checkin-wrap" style="margin-top:24px">
    <div class="checkin-hero">
        <img src="{{ asset('images/ppdku-crest-cropped.png') }}" alt="Jata Malaysia" class="checkin-crest">
        <div>
            <div class="eyebrow">1STOP QMS</div>
            <h1 style="margin:0">Selamat Datang</h1>
            <p style="margin:4px 0 0">Terima kasih kerana hadir. Sila pilih kaunter dan urusan anda.</p>
        </div>
        <div class="checkin-clock">
            <div class="checkin-clock-date"><time data-local-date>{{ now()->locale('ms')->translatedFormat('j F Y') }}</time></div>
            <div class="checkin-clock-time"><time data-local-time>{{ now()->format('g:i A') }}</time></div>
        </div>
    </div>

    <form class="stack" method="post" action="{{ route('checkin.create', $token) }}" data-ticket-submission>
        @csrf
        <input type="hidden" name="submission_key" value="{{ $submissionKey }}">

        <fieldset class="checkin-counters">
            <legend>Pilih Kaunter</legend>
            @forelse($counters as $counter)
                @php
                    $theme = in_array($counter->color_theme, ['blue','emerald','indigo','amber','rose','cyan'], true) ? $counter->color_theme : 'blue';
                    $isClosed = ! $counter->is_active || ! $counter->accepting_tickets || $counter->status !== 'OPEN';
                @endphp
                <label class="checkin-counter-card counter-theme-{{ $theme }} {{ $isClosed ? 'is-closed' : '' }}">
                    <input type="radio" name="counter" value="{{ $counter->code }}" {{ $isClosed ? 'disabled' : '' }} {{ old('counter', $counters->first(fn ($item) => $item->is_active && $item->accepting_tickets && $item->status === 'OPEN')?->code) === $counter->code ? 'checked' : '' }} required>
                    <span class="checkin-counter-chip">{{ $counter->code }}</span>
                    <span class="checkin-counter-info">
                        <span class="checkin-counter-name">{{ $counter->name }}</span>
                        <span class="checkin-counter-service">
                            @if($counter->service_type && mb_strtolower(trim($counter->service_type)) !== mb_strtolower(trim($counter->name)))
                                {{ $counter->service_type }} · 
                            @endif
                            Menunggu: {{ (int) ($waitingCounts[$counter->code] ?? 0) }} orang
                        </span>
                    </span>
                    <span class="checkin-counter-status">
                        @if($counter->status === 'CLOSED' || !$counter->is_active)
                            <span class="status-pill status-closed">Ditutup</span>
                        @elseif($counter->status === 'PAUSED')
                            <span class="status-pill status-paused">Rehat</span>
                        @elseif(!$counter->accepting_tickets)
                            <span class="status-pill status-paused">Tiket baharu dihentikan</span>
                        @else
                            <span class="status-pill status-open">Beroperasi</span>
                        @endif
                    </span>
                </label>
            @empty
                <p class="muted">Tiada kaunter aktif buat masa ini.</p>
            @endforelse
        </fieldset>

        <div class="checkin-service">
            <label for="service_type">Urusan Anda</label>
            <select id="service_type" name="service_type" required>
                @foreach($services as $service)
                    <option value="{{ $service }}" @selected(old('service_type') === $service)>{{ $service }}</option>
                @endforeach
            </select>
        </div>

        <button class="button wide checkin-submit" type="submit" @disabled(!$counters->contains(fn ($item) => $item->is_active && $item->status === 'OPEN'))>
            <span>AMBIL NOMBOR GILIRAN</span>
        </button>
    </form>
</div>
@endsection
