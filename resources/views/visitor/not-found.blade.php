@extends('layouts.app')
@section('title', 'Tiket Tidak Ditemui — 1Stop QMS')
@section('shell-class', 'narrow')
@section('content')
<div class="card state-card stack">
    <div class="state-card-icon state-icon-danger" aria-hidden="true">
        <svg width="28" height="28" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><circle cx="12" cy="12" r="10"/><line x1="15" y1="9" x2="9" y2="15"/><line x1="9" y1="9" x2="15" y2="15"/></svg>
    </div>
    <h1>Pautan tiket tidak sah</h1>
    <p class="muted">Pautan ini mungkin salah atau tidak lagi tersedia.</p>
    <div><a class="button secondary" href="{{ route('home') }}">Kembali ke laman utama</a></div>
</div>
@endsection
