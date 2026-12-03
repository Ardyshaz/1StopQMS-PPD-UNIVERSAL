@extends('layouts.app')
@section('title', 'Admin & Panel Kawalan TV — 1Stop QMS')
@section('content')
@php
    $formOld = fn ($form, $field, $default = null) => old('_feedback_form') === $form ? old($field, $default) : $default;
    $activeSection = session('feedback_section', request('section') === 'ticket-history' ? 'ticket-history' : 'tv-control');
    $formSettings = $displaySettings;
    foreach (['ticker_text', 'chime_sound', 'voice_enabled', 'voice_engine', 'voice_id', 'google_voice', 'azure_voice'] as $field) {
        $formSettings[$field] = $formOld('admin.display.settings', $field, $displaySettings[$field]);
    }
@endphp
@if($errors->any() || session('error'))<span hidden data-feedback-section="{{ $activeSection }}"></span>@endif

{{-- Control Center Navigation Tabs (pinned right under top menu) --}}
<div class="admin-tab-bar" role="tablist" aria-label="Bahagian pentadbiran">
    <button type="button" class="admin-tab-btn {{ $activeSection === 'tv-control' ? 'is-active' : '' }}" data-admin-tab-btn="tv-control" id="admin-tab-tv-control" role="tab" aria-controls="admin-panel-tv-control" aria-selected="{{ $activeSection === 'tv-control' ? 'true' : 'false' }}" tabindex="{{ $activeSection === 'tv-control' ? '0' : '-1' }}">
        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" aria-hidden="true"><rect x="2" y="7" width="20" height="15" rx="2" ry="2"></rect><polyline points="17 2 12 7 7 2"></polyline></svg>
        Panel Kawalan TV
    </button>
    <button type="button" class="admin-tab-btn {{ $activeSection === 'tv-materials' ? 'is-active' : '' }}" data-admin-tab-btn="tv-materials" id="admin-tab-tv-materials" role="tab" aria-controls="admin-panel-tv-materials" aria-selected="{{ $activeSection === 'tv-materials' ? 'true' : 'false' }}" tabindex="{{ $activeSection === 'tv-materials' ? '0' : '-1' }}">
        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" aria-hidden="true"><rect x="2" y="2" width="20" height="20" rx="2.18" ry="2.18"></rect><line x1="7" y1="2" x2="7" y2="22"></line><line x1="17" y1="2" x2="17" y2="22"></line><line x1="2" y1="12" x2="22" y2="12"></line></svg>
        Bahan Paparan TV
    </button>
    <button type="button" class="admin-tab-btn {{ $activeSection === 'voice-scripts' ? 'is-active' : '' }}" data-admin-tab-btn="voice-scripts" id="admin-tab-voice-scripts" role="tab" aria-controls="admin-panel-voice-scripts" aria-selected="{{ $activeSection === 'voice-scripts' ? 'true' : 'false' }}" tabindex="{{ $activeSection === 'voice-scripts' ? '0' : '-1' }}">
        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" aria-hidden="true"><path d="M12 1a3 3 0 0 0-3 3v8a3 3 0 0 0 6 0V4a3 3 0 0 0-3-3z"></path><path d="M19 10v2a7 7 0 0 1-14 0v-2"></path><line x1="12" y1="19" x2="12" y2="23"></line><line x1="8" y1="23" x2="16" y2="23"></line></svg>
        Skrip Suara AI
    </button>
    <button type="button" class="admin-tab-btn {{ $activeSection === 'counter-management' ? 'is-active' : '' }}" data-admin-tab-btn="counter-management" id="admin-tab-counter-management" role="tab" aria-controls="admin-panel-counter-management" aria-selected="{{ $activeSection === 'counter-management' ? 'true' : 'false' }}" tabindex="{{ $activeSection === 'counter-management' ? '0' : '-1' }}">
        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" aria-hidden="true"><path d="M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"></path><circle cx="9" cy="7" r="4"></circle><path d="M23 21v-2a4 4 0 0 0-3-3.87"></path><path d="M16 3.13a4 4 0 0 1 0 7.75"></path></svg>
        Pengurusan Kaunter
    </button>
    <button type="button" class="admin-tab-btn {{ $activeSection === 'qr-tickets' ? 'is-active' : '' }}" data-admin-tab-btn="qr-tickets" id="admin-tab-qr-tickets" role="tab" aria-controls="admin-panel-qr-tickets" aria-selected="{{ $activeSection === 'qr-tickets' ? 'true' : 'false' }}" tabindex="{{ $activeSection === 'qr-tickets' ? '0' : '-1' }}">
        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" aria-hidden="true"><rect x="3" y="3" width="7" height="7"></rect><rect x="14" y="3" width="7" height="7"></rect><rect x="14" y="14" width="7" height="7"></rect><rect x="3" y="14" width="7" height="7"></rect></svg>
        QR Check-In &amp; Tiket
    </button>
    <button type="button" class="admin-tab-btn {{ $activeSection === 'counter-stats' ? 'is-active' : '' }}" data-admin-tab-btn="counter-stats" id="admin-tab-counter-stats" role="tab" aria-controls="admin-panel-counter-stats" aria-selected="{{ $activeSection === 'counter-stats' ? 'true' : 'false' }}" tabindex="{{ $activeSection === 'counter-stats' ? '0' : '-1' }}">
        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" aria-hidden="true"><line x1="18" y1="20" x2="18" y2="10"></line><line x1="12" y1="20" x2="12" y2="4"></line><line x1="6" y1="20" x2="6" y2="14"></line></svg>
        Prestasi Kaunter
    </button>
    <button type="button" class="admin-tab-btn {{ $activeSection === 'ticket-history' ? 'is-active' : '' }}" data-admin-tab-btn="ticket-history" id="admin-tab-ticket-history" role="tab" aria-controls="admin-panel-ticket-history" aria-selected="{{ $activeSection === 'ticket-history' ? 'true' : 'false' }}" tabindex="{{ $activeSection === 'ticket-history' ? '0' : '-1' }}">
        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" aria-hidden="true"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"></path><polyline points="14 2 14 8 20 8"></polyline><line x1="16" y1="13" x2="8" y2="13"></line><line x1="16" y1="17" x2="8" y2="17"></line></svg>
        Sejarah Giliran
    </button>
</div>

{{-- Executive Admin Header --}}
<div class="admin-hero-header">
    <div class="admin-heading">
        <div class="eyebrow">Pentadbiran 1Stop QMS · {{ config('qms.org_short_name') }}</div>
        <h1 class="admin-title">Selamat datang, Admin</h1>
        <p class="muted admin-subtitle">
            Hari ini <time data-local-date>{{ now()->locale('ms')->translatedFormat('l, j F Y') }}</time>
            <span aria-hidden="true"> · </span>
            Masa <time data-local-time>{{ now()->format('g:i A') }}</time>
        </p>
    </div>
    <div class="admin-header-actions">
        <a class="button" href="{{ route('display') }}" target="_blank" title="Buka paparan TV dalam tab baharu">
            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" aria-hidden="true"><rect x="2" y="7" width="20" height="15" rx="2" ry="2"></rect><polyline points="17 2 12 7 7 2"></polyline></svg>
            <span>Buka Paparan TV</span>
        </a>
        <button class="button secondary" type="button" data-admin-tab-jump="tv-materials">Urus bahan paparan TV</button>
        <a class="button secondary" href="{{ route('admin.staff.index') }}">Urus akses petugas</a>
        <span class="admin-role-badge">Administrator</span>
    </div>
</div>

{{-- Operational KPI Summary Cards --}}
<div class="admin-kpi-grid" data-admin-stats-url="{{ route('admin.stats') }}">
    <div class="kpi-card">
        <div class="kpi-icon-wrap kpi-amber" aria-hidden="true">
            <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><rect x="3" y="5" width="18" height="14" rx="2"></rect><path d="M7 15h4M15 15h2M7 9h10"></path></svg>
        </div>
        <div>
            <div class="kpi-label">Jumlah Giliran Hari Ini (termasuk dibawa)</div>
            <div class="kpi-val tabular-num" data-kpi="total">{{ $stats['total'] }}</div>
        </div>
    </div>
    <div class="kpi-card">
        <div class="kpi-icon-wrap kpi-green" aria-hidden="true">
            <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><path d="M22 11.08V12a10 10 0 1 1-5.93-9.14"></path><polyline points="22 4 12 14.01 9 11.01"></polyline></svg>
        </div>
        <div>
            <div class="kpi-label">Selesai Berkhidmat</div>
            <div class="kpi-val tabular-num text-success" data-kpi="completed">{{ $stats['completed'] }}</div>
        </div>
    </div>
    <div class="kpi-card">
        <div class="kpi-icon-wrap kpi-blue" aria-hidden="true">
            <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><circle cx="12" cy="12" r="10"></circle><polyline points="12 6 12 12 16 14"></polyline></svg>
        </div>
        <div>
            <div class="kpi-label">Sedang Menunggu</div>
            <div class="kpi-val tabular-num text-info" data-kpi="waiting">{{ $stats['waiting'] }}</div>
        </div>
    </div>
    <div class="kpi-card">
        <div class="kpi-icon-wrap kpi-slate" aria-hidden="true">
            <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><circle cx="12" cy="12" r="10"></circle><polyline points="12 6 12 12 14 10"></polyline></svg>
        </div>
        <div>
            <div class="kpi-label">Purata Masa Menunggu</div>
            <div class="kpi-val kpi-val-compact tabular-num" data-kpi="average_wait">{{ $stats['average_wait'] ? round($stats['average_wait']) . ' min' : '0 min' }}</div>
        </div>
    </div>
</div>

@include('admin.partials.tv-control')
@include('admin.partials.tv-materials')
@include('admin.partials.counter-management')
@include('admin.partials.qr-tickets')
@include('admin.partials.counter-stats')
@include('admin.partials.ticket-history')
@include('admin.partials.voice-scripts')

@endsection
