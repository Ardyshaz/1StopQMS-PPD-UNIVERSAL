<!doctype html>
<html lang="ms" translate="no" class="notranslate">
<head>
    <meta charset="utf-8">
    <meta name="google" content="notranslate">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>@yield('title', '1Stop QMS')</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Outfit:wght@600;700;800;900&family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body>
@if (!request()->routeIs('display'))
<header class="app-topbar">
    <div class="shell app-topbar-inner">
        <a href="{{ route('home') }}" class="app-brand">
            <img src="{{ asset('images/ppdku-crest-cropped.png') }}" alt="Jata Malaysia">
            <span class="app-brand-copy">
                <span class="app-brand-name">1STOP <strong>QMS</strong></span>
                <span class="app-brand-org">{{ config('qms.org_short_name') }}</span>
            </span>
        </a>
        <nav class="app-nav" aria-label="Navigasi utama">
            <a href="{{ route('display') }}" class="app-nav-link {{ request()->routeIs('display') ? 'is-current' : '' }}">Paparan TV</a>
            @auth
                @if (auth()->user()->isAdmin())
                    <a href="{{ route('admin') }}" class="app-nav-link {{ request()->routeIs('admin') ? 'is-current' : '' }}">Admin</a>
                    <a href="{{ route('feedback.dashboard') }}" class="app-nav-link {{ request()->routeIs('feedback.dashboard', 'feedback.pdf') ? 'is-current' : '' }}">Penilaian</a>
                    <a href="{{ route('admin.staff.index') }}" class="app-nav-link {{ request()->routeIs('admin.staff.*') ? 'is-current' : '' }}">Petugas</a>
                @elseif (auth()->user()->counter_code)
                    <a href="{{ route('kaunter.show', auth()->user()->counter_code) }}" class="app-nav-link {{ request()->routeIs('kaunter.*') ? 'is-current' : '' }}">Kaunter {{ auth()->user()->counter_code }}</a>
                    <a href="{{ route('staff.reports') }}" class="app-nav-link {{ request()->routeIs('staff.reports*') ? 'is-current' : '' }}">Laporan &amp; Sejarah</a>
                    <a href="{{ route('feedback.dashboard') }}" class="app-nav-link {{ request()->routeIs('feedback.dashboard', 'feedback.pdf') ? 'is-current' : '' }}">Penilaian</a>
                @else
                    <a href="{{ route('staff.reports') }}" class="app-nav-link {{ request()->routeIs('staff.reports*') ? 'is-current' : '' }}">Laporan &amp; Sejarah</a>
                    <a href="{{ route('feedback.dashboard') }}" class="app-nav-link {{ request()->routeIs('feedback.dashboard', 'feedback.pdf') ? 'is-current' : '' }}">Penilaian</a>
                @endif
                <span class="app-nav-divider" aria-hidden="true"></span>
                <span class="app-user">{{ auth()->user()->name }}</span>
                <form method="post" action="{{ route('logout') }}">@csrf<button class="button secondary app-logout" type="submit">Log keluar</button></form>
            @else
                <a href="{{ route('login') }}" class="app-nav-link {{ request()->routeIs('login') ? 'is-current' : '' }}">Log masuk staf</a>
            @endauth
        </nav>
    </div>
</header>
@endif
<main class="shell @yield('shell-class')">
    @if (session('success')) <p class="notice">{{ session('success') }}</p> @endif
    @if (session('error')) <p class="error" role="alert">{{ session('error') }}</p> @endif
    @if ($errors->any())
        @php
            $fieldLabels = ['name' => 'Nama Kaunter', 'code' => 'Kod Kaunter', 'staff_name' => 'Pegawai Bertugas', 'service_type' => 'Urusan', 'status' => 'Status Operasi', 'status_note' => 'Nota Status', 'services_handled' => 'Urusan Kaunter', 'is_active' => 'Status Aktif', 'color_theme' => 'Tema Warna', 'display_order' => 'Susunan Paparan di TV', 'type' => 'Jenis bahan', 'title' => 'Tajuk bahan', 'category' => 'Kategori', 'body' => 'Kandungan Teks', 'duration_seconds' => 'Tempoh tayangan', 'file' => 'Fail media', 'loop' => 'Gelung Video', 'muted' => 'Bunyi Video', 'image_fit' => 'Saiz Gambar', 'ticker_text' => 'Teks Makluman Bergerak', 'chime_sound' => 'Mod Chime Loceng TV', 'voice_enabled' => 'Status Suara', 'voice_engine' => 'Enjin Suara', 'voice_id' => 'Suara ElevenLabs', 'google_voice' => 'Suara Google', 'azure_voice' => 'Suara Azure', 'flash_message' => 'Teks Pengumuman Khas', 'flash_active' => 'Status Siaran', 'counter' => 'Kaunter', 'queue' => 'Giliran', 'ticket_id' => 'Nombor giliran', 'expected_status' => 'Status giliran', 'expected_version' => 'Giliran yang dipaparkan', 'email' => 'E-mel MOE', 'counter_code' => 'Kaunter petugas'];
        @endphp
        <div class="error" role="alert" tabindex="-1" data-validation-feedback>
            @foreach ($errors->messages() as $field => $messages)
                @foreach($messages as $error)<div><strong>{{ $fieldLabels[$field] ?? $field }}:</strong> {{ $error }}</div>@endforeach
            @endforeach
        </div>
    @endif
    @yield('content')
</main>
</body>
</html>
