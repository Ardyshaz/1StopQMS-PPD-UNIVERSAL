@extends('layouts.app')
@section('title', 'Log masuk staf — 1Stop QMS')
@section('shell-class', 'narrow')
@section('content')
<div class="card auth-card stack">
    <div class="auth-crest-wrap">
        <img src="{{ asset('images/ppdku-crest-cropped.png') }}" alt="Jata Malaysia" class="auth-crest">
    </div>
    <div class="stack auth-copy">
        <div class="eyebrow">{{ config('qms.org_name') }}</div>
        <h1>Log masuk staf</h1>
        <p class="muted">Gunakan akaun Google Workspace MOE yang telah diluluskan oleh pentadbir QMS.</p>
    </div>
    <form method="post" action="{{ route('login.submit') }}" class="auth-form">
        @csrf
        <button class="button wide auth-submit" type="submit">
            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" aria-hidden="true"><path d="M15 3h4a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2h-4"/><polyline points="10 17 15 12 10 7"/><line x1="15" y1="12" x2="3" y2="12"/></svg>
            <span>Log masuk menggunakan akaun MOE</span>
        </button>
    </form>
    <p class="auth-footnote muted">Akses terhad kepada pentadbir dan petugas kaunter yang berdaftar sahaja.</p>
</div>
@endsection
