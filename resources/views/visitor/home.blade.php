@extends('layouts.app')
@section('title', '1Stop QMS — Selamat Datang')
@section('shell-class', 'narrow')
@section('content')
<div class="card visitor-home-card stack">
    <div class="visitor-home-crest">
        <img src="{{ asset('images/ppdku-crest-cropped.png') }}" alt="Jata Malaysia">
    </div>
    <div class="stack visitor-home-copy">
        <div class="eyebrow">{{ config('qms.org_name') }}</div>
        <h1>1STOP <span class="text-primary">QMS</span></h1>
        <p class="muted">Untuk mengambil nombor giliran, sila hadir ke pejabat dan imbas QR check-in yang dipaparkan di lokasi.</p>
    </div>

    <div class="grid2 visitor-counter-grid">
        @forelse($counters as $counter)
            @php
                $theme = in_array($counter->color_theme, ['blue','emerald','indigo','amber','rose','cyan'], true) ? $counter->color_theme : 'blue';
            @endphp
            <div class="visitor-counter-tile counter-theme-{{ $theme }}">
                <span class="visitor-counter-badge">{{ $counter->code }}</span>
                <div class="visitor-counter-body">
                    <div class="eyebrow">Kaunter {{ $counter->code }}</div>
                    <h2>{{ $counter->name }}</h2>
                    @if($counter->service_type && mb_strtolower(trim($counter->service_type)) !== mb_strtolower(trim($counter->name)))
                        <p class="muted">{{ $counter->service_type }}</p>
                    @endif
                    <div class="visitor-wait-chip">
                        <span class="badge badge-neutral tabular-num">Menunggu: {{ (int) ($waitingCounts[$counter->code] ?? 0) }} orang</span>
                    </div>
                </div>
            </div>
        @empty
            <p class="muted">Tiada kaunter aktif buat masa ini.</p>
        @endforelse
    </div>

    <div class="visitor-home-footer">
        <span class="badge badge-info">Status tiket sedia ada boleh disemak dari mana-mana.</span>
        <a class="button secondary" href="{{ route('display') }}">
            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" aria-hidden="true"><rect x="2" y="7" width="20" height="15" rx="2" ry="2"/><polyline points="17 2 12 7 7 2"/></svg>
            <span>Lihat paparan TV</span>
        </a>
    </div>
</div>
@endsection
