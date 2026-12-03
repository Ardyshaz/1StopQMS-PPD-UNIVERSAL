@extends('layouts.app')
@section('title', 'Sesi Tamat — 1Stop QMS')
@section('shell-class', 'narrow')
@section('content')
<div class="card state-card stack">
    <div class="state-card-icon state-icon-warning" aria-hidden="true">
        <svg width="28" height="28" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><circle cx="12" cy="12" r="10"/><polyline points="12 6 12 12 16 14"/></svg>
    </div>
    <h1>Sesi check-in telah tamat</h1>
    <p class="muted">Sila imbas QR baharu yang dipaparkan di pejabat.</p>
    <div><a class="button secondary" href="{{ route('home') }}">Kembali</a></div>
</div>
@endsection
