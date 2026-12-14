<div class="card stack section-spacer">
    <div>
        <h3 class="section-heading">Daftar Kaunter Baharu</h3>
        <p class="muted section-sub">Tambah kaunter perkhidmatan baharu bersama tetapan warna, turutan paparan TV dan penerimaan tiket.</p>
    </div>
    <form class="stack counter-config-form" method="post" action="{{ route('admin.counters.store') }}">
        @csrf
        <div class="grid2">
            <div>
                <label for="new_counter_code">Kod Kaunter</label>
                <input id="new_counter_code" name="code" value="{{ $formOld('admin.counters.store', 'code', '') }}" required maxlength="5" placeholder="C">
            </div>
            <div>
                <label for="new_counter_name">Nama Kaunter</label>
                <input id="new_counter_name" name="name" value="{{ $formOld('admin.counters.store', 'name', '') }}" required maxlength="100" placeholder="cth: Pentadbiran &amp; Kewangan">
            </div>
            <div>
                <label for="new_counter_service">Kategori Utama Perkhidmatan</label>
                <input id="new_counter_service" name="service_type" value="{{ $formOld('admin.counters.store', 'service_type', '') }}" required maxlength="100" placeholder="cth: Pentadbiran">
            </div>
            <div>
                <label for="new_counter_staff">Pegawai Bertugas</label>
                <input id="new_counter_staff" name="staff_name" value="{{ $formOld('admin.counters.store', 'staff_name', '') }}" maxlength="100" placeholder="Nama pegawai bertugas">
            </div>
            <div>
                <label for="new_counter_status">Status Operasi</label>
                <select id="new_counter_status" name="status">
                    <option value="OPEN" @selected($formOld('admin.counters.store', 'status', 'OPEN') === 'OPEN')>Beroperasi</option>
                    <option value="PAUSED" @selected($formOld('admin.counters.store', 'status', 'OPEN') === 'PAUSED')>Sedang Rehat</option>
                    <option value="CLOSED" @selected($formOld('admin.counters.store', 'status', 'OPEN') === 'CLOSED')>Ditutup</option>
                </select>
            </div>
            <div>
                <label for="new_counter_color">Tema Warna</label>
                <select id="new_counter_color" name="color_theme">
                    <option value="blue" @selected($formOld('admin.counters.store', 'color_theme', 'indigo') === 'blue')>Biru Korporat</option>
                    <option value="emerald" @selected($formOld('admin.counters.store', 'color_theme', 'indigo') === 'emerald')>Hijau Zamrud</option>
                    <option value="indigo" @selected($formOld('admin.counters.store', 'color_theme', 'indigo') === 'indigo')>Indigo / Ungu</option>
                    <option value="amber" @selected($formOld('admin.counters.store', 'color_theme', 'indigo') === 'amber')>Kuning Amber</option>
                    <option value="rose" @selected($formOld('admin.counters.store', 'color_theme', 'indigo') === 'rose')>Merah Rose</option>
                    <option value="cyan" @selected($formOld('admin.counters.store', 'color_theme', 'indigo') === 'cyan')>Sian / Teal</option>
                </select>
            </div>
            <div>
                <label for="new_counter_order">Turutan Paparan</label>
                <input id="new_counter_order" name="display_order" type="number" min="1" max="99" value="{{ $formOld('admin.counters.store', 'display_order', min(99, ($counters->max('display_order') ?? 0) + 1)) }}" required>
            </div>
            <div class="counter-create-flags">
                <span class="counter-flags-label">Tetapan Awal</span>
                <div class="check-group">
                    @foreach(['accepting_tickets' => 'Terima Tiket Baharu', 'tv_visible' => 'Paparkan pada TV'] as $flag => $label)
                        <label class="check-row"><input type="hidden" name="{{ $flag }}" value="0"><input type="checkbox" name="{{ $flag }}" value="1" @checked($formOld('admin.counters.store', $flag, true))> <span>{{ $label }}</span></label>
                    @endforeach
                </div>
            </div>
        </div>
        <input type="hidden" name="is_active" value="1">
        <div class="counter-create-actions">
            <button class="button" type="submit">Daftar Kaunter</button>
        </div>
    </form>
</div>
