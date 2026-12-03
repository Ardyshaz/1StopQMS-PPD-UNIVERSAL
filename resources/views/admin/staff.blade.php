@extends('layouts.app')
@section('title', 'Urus Akses Petugas — 1Stop QMS')
@section('content')
<div class="staff-access-page stack">
    <div class="staff-access-header">
        <div><h1>Urus Akses Petugas</h1><p class="muted">Hanya e-mel MOE yang diluluskan boleh log masuk. Tetapkan seorang petugas kepada satu kaunter pada satu masa.</p></div>
        <a class="button secondary" href="{{ route('admin') }}">Kembali ke admin</a>
    </div>

    <section class="card staff-create-card">
        <div><h2>Tambah Petugas</h2><p class="muted">Akses hanya diaktifkan untuk e-mel MOE yang anda luluskan.</p></div>
        <form method="post" action="{{ route('admin.staff.store') }}" class="staff-create-form">@csrf
            <div><label for="name">Nama</label><input id="name" name="name" required value="{{ old('name') }}"></div>
            <div><label for="email">E-mel MOE</label><input id="email" name="email" type="email" required value="{{ old('email') }}"></div>
            <input type="hidden" name="role" value="counter">
            <div><label for="counter_code">Kaunter</label><select id="counter_code" name="counter_code" required>@foreach($counters as $counter)<option value="{{ $counter->code }}" @selected(old('counter_code') === $counter->code)>{{ $counter->code }} — {{ $counter->name }}</option>@endforeach</select></div>
            <div class="staff-create-action"><button class="button" type="submit">Tambah akses petugas</button></div>
        </form>
    </section>

    <section class="staff-directory">
        <div class="staff-directory-heading"><div><h2>Akses Semasa</h2><p class="muted">Semak kaunter, status kelulusan dan pautan Google Workspace setiap petugas.</p></div><span class="staff-count">{{ $staff->count() }} pengguna</span></div>
        <div class="staff-card-grid">@foreach($staff as $user)
            <article class="staff-access-card">
                <div class="staff-card-top">
                    <div class="staff-identity"><span class="staff-avatar" aria-hidden="true">{{ mb_strtoupper(mb_substr($user->name, 0, 1)) }}</span><div><h3>{{ $user->name }}</h3><a href="mailto:{{ $user->email }}">{{ $user->email }}</a></div></div>
                    <span class="staff-role {{ $user->isAdmin() ? 'is-admin' : '' }}">{{ $user->isAdmin() ? 'Pentadbir' : 'Petugas kaunter' }}</span>
                </div>
                <dl class="staff-details"><div><dt>Kaunter</dt><dd>{{ $user->counter_code ? 'Kaunter '.$user->counter_code : 'Semua kaunter' }}</dd></div><div><dt>Status</dt><dd><span class="staff-status {{ $user->workspace_access_enabled ? 'is-enabled' : 'is-disabled' }}">{{ $user->workspace_access_enabled ? ($user->google_sub ? 'Aktif dan dipautkan' : 'Menunggu log masuk pertama') : 'Tidak aktif' }}</span></dd></div></dl>
                @if(! $user->isAdmin())<details class="staff-edit"><summary>Kemas kini akses</summary><form method="post" action="{{ route('admin.staff.update', $user) }}" class="stack">@csrf @method('PUT')
                        <div><label>Nama<input name="name" required value="{{ $user->name }}"></label></div>
                        <div><label>E-mel MOE<input name="email" type="email" required value="{{ $user->email }}"></label></div>
                        <input type="hidden" name="role" value="counter">
                        <div><label>Kaunter<select name="counter_code" required>@foreach($counters as $counter)<option value="{{ $counter->code }}" @selected($user->counter_code === $counter->code)>{{ $counter->code }} — {{ $counter->name }}</option>@endforeach</select></label></div>
                        <label class="staff-permission"><input name="workspace_access_enabled" type="checkbox" value="1" @checked($user->workspace_access_enabled)> Benarkan log masuk</label>
                        <button class="button" type="submit">Simpan</button>
                    </form></details>@else <p class="staff-admin-note">Pentadbir kekal diluluskan.</p>@endif
            </article>
        @endforeach</div>
    </section>
</div>
@endsection
