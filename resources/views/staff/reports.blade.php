@extends('layouts.app')
@section('title', 'Laporan & Sejarah Giliran — 1Stop QMS')
@section('content')
@php
    $activeSection = request('section') === 'ticket-history' ? 'ticket-history' : 'counter-stats';
@endphp

{{-- Navigation Tabs pinned under topbar --}}
<div class="admin-tab-bar" role="tablist" aria-label="Bahagian laporan petugas">
    <button type="button" class="admin-tab-btn {{ $activeSection === 'counter-stats' ? 'is-active' : '' }}" data-admin-tab-btn="counter-stats" id="admin-tab-counter-stats" role="tab" aria-controls="admin-panel-counter-stats" aria-selected="{{ $activeSection === 'counter-stats' ? 'true' : 'false' }}" tabindex="{{ $activeSection === 'counter-stats' ? '0' : '-1' }}">
        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" aria-hidden="true"><line x1="18" y1="20" x2="18" y2="10"></line><line x1="12" y1="20" x2="12" y2="4"></line><line x1="6" y1="20" x2="6" y2="14"></line></svg>
        Prestasi Kaunter
    </button>
    <button type="button" class="admin-tab-btn {{ $activeSection === 'ticket-history' ? 'is-active' : '' }}" data-admin-tab-btn="ticket-history" id="admin-tab-ticket-history" role="tab" aria-controls="admin-panel-ticket-history" aria-selected="{{ $activeSection === 'ticket-history' ? 'true' : 'false' }}" tabindex="{{ $activeSection === 'ticket-history' ? '0' : '-1' }}">
        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" aria-hidden="true"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"></path><polyline points="14 2 14 8 20 8"></polyline><line x1="16" y1="13" x2="8" y2="13"></line><line x1="16" y1="17" x2="8" y2="17"></line></svg>
        Sejarah Giliran
    </button>
</div>

<div class="admin-hero-header">
    <div class="admin-heading">
        <div class="eyebrow">Laporan Operasi · {{ config('qms.org_short_name') }}</div>
        <h1 class="admin-title">Prestasi &amp; Sejarah Giliran</h1>
        <p class="muted admin-subtitle">
            Paparan baca sahaja untuk petugas kaunter · Hari ini <time data-local-date>{{ now()->locale('ms')->translatedFormat('l, j F Y') }}</time>
        </p>
    </div>
    <div class="admin-header-actions">
        @if(auth()->user()->counter_code)
            <a class="button" href="{{ route('kaunter.show', auth()->user()->counter_code) }}">← Kembali ke Kaunter {{ auth()->user()->counter_code }}</a>
        @endif
        <a class="button secondary" href="{{ route('display') }}" target="_blank">Buka Paparan TV</a>
    </div>
</div>

@include('admin.partials.counter-stats', [
    'analyticsUrl' => route('staff.reports.analytics'),
    'analyticsCsvUrl' => route('staff.reports.analytics.export'),
    'reportPdfUrl' => route('staff.reports.pdf'),
    'readOnly' => true,
])

@include('admin.partials.ticket-history', [
    'historyRoute' => route('staff.reports'),
    'exportRoute' => route('staff.reports.export', request()->only(['date', 'basis', 'counter', 'service', 'status', 'ticket'])),
    'readOnly' => true,
])
@endsection
