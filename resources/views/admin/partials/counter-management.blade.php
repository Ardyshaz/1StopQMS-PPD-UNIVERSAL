{{-- TAB: PENGURUSAN KAUNTER & TETAPAN PEGAWAI BERTUGAS --}}
<div class="admin-tab-pane {{ $activeSection === 'counter-management' ? 'is-active' : '' }}" data-admin-tab-pane="counter-management" id="admin-panel-counter-management" role="tabpanel" aria-labelledby="admin-tab-counter-management">
    {{-- Header Banner --}}
    <div class="card section-banner">
        <div class="row row-between">
            <div>
                <div class="eyebrow text-info">MODUL PENGURUSAN KAUNTER &amp; PEGAWAI BERTUGAS</div>
                <h2 class="section-heading">Pengurusan Kaunter Perkhidmatan &amp; Paparan TV</h2>
                <p class="muted section-sub">
                    Kemas kini maklumat semua kaunter termasuk nama pegawai bertugas, kategori urusan, status operasi (Buka / Rehat / Tutup), dan kawalan paparan skrin TV.
                </p>
            </div>
            <a class="button secondary btn-sm" href="{{ route('display') }}" target="_blank">
                📺 Lihat di Paparan TV ↗
            </a>
        </div>
    </div>

    {{-- 1. Ringkasan Status & Operasi Langsung Kaunter --}}
    <div class="counter-mgmt-overview-grid">
        @foreach($counters as $c)
            <div class="counter-mgmt-card" style="border-top:4px solid {{ $c->themeColor() }}">
                <div class="counter-mgmt-header">
                    <div class="row row-tight">
                        <span class="badge badge-dark">KAUNTER {{ $c->code }}</span>
                        <strong class="counter-mgmt-title">{{ $c->name }}</strong>
                    </div>
                    <div>
                        @if($c->status === 'OPEN')
                            <span class="status-pill status-open">● Beroperasi</span>
                        @elseif($c->status === 'PAUSED')
                            <span class="status-pill status-paused">⏸ Sedang Rehat</span>
                        @else
                            <span class="status-pill status-closed">✕ Ditutup</span>
                        @endif
                    </div>
                </div>

                <div class="counter-mgmt-body">
                    <table class="counter-info-table">
                        <tr>
                            <td>👤 Pegawai Bertugas</td>
                            <td><strong>{{ $c->staff_name ?: 'Belum ditetapkan' }}</strong></td>
                        </tr>
                        <tr>
                            <td>💼 Kategori Khidmat</td>
                            <td>{{ $c->service_type }}</td>
                        </tr>
                        <tr>
                            <td>📋 Urusan Dikendalikan</td>
                            <td><span class="muted">{{ $c->services_handled ?: 'Semua urusan berkaitan' }}</span></td>
                        </tr>
                        <tr>
                            <td>📌 Nota Status Semasa</td>
                            <td>
                                @if($c->status_note)
                                    <span class="status-note-chip">{{ $c->status_note }}</span>
                                @else
                                    <span class="muted">—</span>
                                @endif
                            </td>
                        </tr>
                        <tr>
                            <td>📺 Paparan di TV</td>
                            <td>
                                @if($c->tv_visible)
                                    <span class="badge badge-info">Aktif di Skrin TV</span>
                                @else
                                    <span class="badge badge-danger">Disembunyikan</span>
                                @endif
                            </td>
                        </tr>
                        <tr>
                            <td>Tiket Baharu</td>
                            <td>{{ $c->accepting_tickets ? 'Diterima jika kaunter beroperasi' : 'Dihentikan; giliran sedia ada diteruskan' }}</td>
                        </tr>
                        <tr>
                            <td>👥 Giliran Menunggu</td>
                            <td>
                                <strong class="text-info">{{ $counterStats[$c->code]['waiting'] ?? 0 }} orang</strong>
                                <span class="muted">({{ $counterStats[$c->code]['total'] ?? 0 }} tiket hari ini)</span>
                            </td>
                        </tr>
                    </table>

                    <div class="counter-link-box">
                        <div class="min-w-0">
                            <div class="eyebrow-xs muted">Pautan Portal Petugas:</div>
                            <code class="counter-link-code">{{ route('kaunter.show', $c->code) }}</code>
                        </div>
                        <a href="{{ route('kaunter.show', $c->code) }}" target="_blank" class="button secondary btn-xs">
                            Buka Kaunter ↗
                        </a>
                    </div>
                </div>

                {{-- Fast Status Toggles & Quick Recall --}}
                <div class="counter-mgmt-footer">
                    <div class="counter-quick-status-group">
                        <span class="muted field-help">Tukar Status:</span>
                        @if($c->status !== 'OPEN')
                            <form method="post" action="{{ route('admin.counters.status', $c->code) }}" class="inline-form">
                                @csrf
                                <input type="hidden" name="status" value="OPEN">
                                <button type="submit" class="button btn-xs btn-success" title="Buka semula kaunter">▶ Buka</button>
                            </form>
                        @endif
                        @if($c->status !== 'PAUSED')
                            <form method="post" action="{{ route('admin.counters.status', $c->code) }}" class="inline-form">
                                @csrf
                                <input type="hidden" name="status" value="PAUSED">
                                <input type="hidden" name="status_note" value="Waktu Rehat Pegawai">
                                <button type="submit" class="button secondary btn-xs" title="Tukar ke mod rehat sementara">⏸ Rehat</button>
                            </form>
                        @endif
                        @if($c->status !== 'CLOSED')
                            <form method="post" action="{{ route('admin.counters.status', $c->code) }}" class="inline-form">
                                @csrf
                                <input type="hidden" name="status" value="CLOSED">
                                <input type="hidden" name="status_note" value="Kaunter Ditutup">
                                <button type="submit" class="button secondary btn-xs btn-danger-text" title="Tutup operasi kaunter" onclick="return confirm('Tutup Kaunter {{ $c->code }}?')">✕ Tutup</button>
                            </form>
                        @endif
                    </div>

                    <form method="post" action="{{ route('admin.display.recall') }}" class="inline-form">
                        @csrf
                        <input type="hidden" name="_section" value="counter-management">
                        <input type="hidden" name="counter" value="{{ $c->code }}">
                        @include('counter.ticket-snapshot', ['displayed' => $currentTickets->get($c->code)])
                        <button @disabled($currentTickets->get($c->code)?->status !== 'CALLED' || !$counters->firstWhere('code', $c->code)?->is_active || $counters->firstWhere('code', $c->code)?->status !== 'OPEN') type="submit" class="button secondary btn-xs" title="Ulang panggil giliran terkini kaunter ini">
                            📢 Panggil Semula {{ $currentTickets->get($c->code)?->ticket_no ?? '—' }}
                        </button>
                    </form>
                </div>
            </div>
        @endforeach
    </div>

    {{-- 2. Borang Konfigurasi & Tetapan Lengkap Kaunter --}}
    <div class="stack section-spacer">
        <div class="section-divider-head">
            <h3 class="section-heading">Kemaskini &amp; Konfigurasi Terperinci Kaunter</h3>
            <p class="muted section-sub">Ubah suai nama kaunter, nama pegawai yang bertugas, perkhidmatan yang dikendalikan, serta nota status yang dipaparkan pada skrin TV dan portal kaunter.</p>
        </div>

        <div class="grid2 counter-config-grid">
            @foreach($counters as $counter)
                <div class="card stack counter-config-card" style="border-top:3px solid {{ $counter->themeColor() }}">
                    <div class="row row-between">
                        <div class="row row-tight">
                            <span class="badge badge-dark">KAUNTER {{ $counter->code }}</span>
                            <h3 class="section-heading">{{ $counter->name }}</h3>
                        </div>
                        <a href="{{ route('kaunter.show', $counter->code) }}" target="_blank" class="button secondary btn-xs">Portal Kaunter ↗</a>
                    </div>

                    <form class="stack counter-config-form" method="post" action="{{ route('admin.counters.update', $counter->code) }}">
                        @csrf
                        <div class="grid2">
                            <div>
                                <label for="name_{{ $counter->code }}">Nama Kaunter / Tajuk Khidmat <span class="req">*</span></label>
                                <input type="text" id="name_{{ $counter->code }}" name="name" value="{{ $formOld('admin.counters.update:'.$counter->code, 'name', $counter->name) }}" required placeholder="cth: Sekolah Rendah">
                            </div>
                            <div>
                                <label for="staff_name_{{ $counter->code }}">Nama Pegawai Bertugas</label>
                                <input type="text" id="staff_name_{{ $counter->code }}" name="staff_name" value="{{ $formOld('admin.counters.update:'.$counter->code, 'staff_name', $counter->staff_name) }}" placeholder="cth: Pn. Nurul Huda binti Ismail">
                            </div>
                        </div>

                        <div class="grid2">
                            <div>
                                <label for="service_type_{{ $counter->code }}">Kategori Utama Perkhidmatan <span class="req">*</span></label>
                                <input type="text" id="service_type_{{ $counter->code }}" name="service_type" value="{{ $formOld('admin.counters.update:'.$counter->code, 'service_type', $counter->service_type) }}" required placeholder="cth: Sekolah Rendah">
                            </div>
                            <div>
                                <label for="status_{{ $counter->code }}">Status Operasi Kaunter <span class="req">*</span></label>
                                <select id="status_{{ $counter->code }}" name="status">
                                    <option value="OPEN" @selected($formOld('admin.counters.update:'.$counter->code, 'status', $counter->status) === 'OPEN')>🟢 Beroperasi (Aktif &amp; Sedia)</option>
                                    <option value="PAUSED" @selected($formOld('admin.counters.update:'.$counter->code, 'status', $counter->status) === 'PAUSED')>🟡 Sedang Rehat (Rehat Sementara)</option>
                                    <option value="CLOSED" @selected($formOld('admin.counters.update:'.$counter->code, 'status', $counter->status) === 'CLOSED')>🔴 Ditutup (Tutup Operasi)</option>
                                </select>
                            </div>
                        </div>

                        <div>
                            <label for="status_note_{{ $counter->code }}">Mesej / Nota Status Tambahan (Ditunjukkan jika rehat/tutup)</label>
                            <input type="text" id="status_note_{{ $counter->code }}" name="status_note" value="{{ $formOld('admin.counters.update:'.$counter->code, 'status_note', $counter->status_note) }}" placeholder="cth: Waktu Rehat 1:00 PM - 2:00 PM atau Kaunter 1Stop Rendah">
                        </div>

                        <div>
                            <label for="services_handled_{{ $counter->code }}">Perincian Urusan yang Dikendalikan di Kaunter</label>
                            <textarea id="services_handled_{{ $counter->code }}" name="services_handled" rows="2" placeholder="cth: Pertukaran Murid Rendah, Pendaftaran Tahun 1, Rayuan Penempatan Rendah">{{ $formOld('admin.counters.update:'.$counter->code, 'services_handled', $counter->services_handled) }}</textarea>
                            <small class="muted">Perincian urusan ini memudahkan rujukan pelawat dan dipaparkan pada portal kaunter.</small>
                        </div>

                        <div class="grid2">
                            <div>
                                <label for="color_theme_{{ $counter->code }}">Tema Warna Aksen</label>
                                <select id="color_theme_{{ $counter->code }}" name="color_theme">
                                    <option value="blue" @selected($formOld('admin.counters.update:'.$counter->code, 'color_theme', $counter->color_theme) === 'blue')>Biru Korporat</option>
                                    <option value="emerald" @selected($formOld('admin.counters.update:'.$counter->code, 'color_theme', $counter->color_theme) === 'emerald')>Hijau Zamrud</option>
                                    <option value="indigo" @selected($formOld('admin.counters.update:'.$counter->code, 'color_theme', $counter->color_theme) === 'indigo')>Indigo / Ungu</option>
                                    <option value="amber" @selected($formOld('admin.counters.update:'.$counter->code, 'color_theme', $counter->color_theme) === 'amber')>Kuning Amber</option>
                                    <option value="rose" @selected($formOld('admin.counters.update:'.$counter->code, 'color_theme', $counter->color_theme) === 'rose')>Merah Rose</option>
                                    <option value="cyan" @selected($formOld('admin.counters.update:'.$counter->code, 'color_theme', $counter->color_theme) === 'cyan')>Sian / Teal</option>
                                </select>
                            </div>
                            <div>
                                <label for="display_order_{{ $counter->code }}">Susunan Paparan di TV</label>
                                <input type="number" id="display_order_{{ $counter->code }}" name="display_order" value="{{ $formOld('admin.counters.update:'.$counter->code, 'display_order', $counter->display_order) }}" min="1" max="99" required>
                            </div>
                        </div>

                        <div class="toggle-card">
                            <label class="toggle-card-label">
                                <input type="hidden" name="is_active" value="0">
                                <input type="checkbox" name="is_active" value="1" @checked($formOld('admin.counters.update:'.$counter->code, 'is_active', $counter->is_active))>
                                <div>
                                    <strong class="sub-strong">Aktifkan Operasi Kaunter</strong>
                                    <p class="muted field-help">Nyahaktifkan operasi menghalang panggilan baharu. Gunakan kawalan penerimaan untuk menghabiskan barisan sedia ada.</p>
                                </div>
                            </label>
                        </div>

                        <div class="check-group">
                            @foreach(['accepting_tickets' => 'Terima Tiket Baharu', 'tv_visible' => 'Paparkan pada TV'] as $flag => $label)
                                <label class="check-row"><input type="hidden" name="{{ $flag }}" value="0"><input type="checkbox" name="{{ $flag }}" value="1" @checked($formOld('admin.counters.update:'.$counter->code, $flag, $counter->{$flag}))> <span>{{ $label }}</span></label>
                            @endforeach
                        </div>
                        <p class="muted field-help">Hentikan tiket baharu sambil kekalkan operasi untuk menyelesaikan giliran. Paparan TV tidak mengubah operasi.</p>

                        <button class="button wide" type="submit">
                            Simpan Tetapan Kaunter {{ $counter->code }}
                        </button>
                    </form>
                </div>
            @endforeach
        </div>
    </div>

    @include('counter.create')

    {{-- 3. Direktori Akses Pantas & Log Masuk Petugas --}}
    <div class="card stack section-spacer">
        <div class="row row-between">
            <div>
                <h3 class="section-heading">Direktori Pautan Pantas &amp; Log Masuk Petugas</h3>
                <p class="muted section-sub">Panduan pautan capaian langsung dan akaun log masuk petugas bagi setiap kaunter operasi di pejabat.</p>
            </div>
            <span class="badge badge-info">Akses Petugas</span>
        </div>

        <div class="table-wrap counter-dir-wrap">
            <table class="table counter-dir-table">
                <thead>
                    <tr>
                        <th>Kaunter</th>
                        <th>Pegawai Bertugas</th>
                        <th>URL Skrin Operasi</th>
                        <th>Akaun Log Masuk Staf</th>
                        <th>Status</th>
                        <th class="text-right">Tindakan</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach($counters as $counter)
                        @php
                            $counterUrl = route('kaunter.show', $counter->code);
                            $counterUrlShort = preg_replace('#^https?://#', '', $counterUrl);
                        @endphp
                        <tr>
                            <td data-label="Kaunter" class="dir-col-counter">
                                <strong class="table-ticket-no">Kaunter {{ $counter->code }}</strong>
                                <div class="muted field-help">{{ $counter->name }}</div>
                            </td>
                            <td data-label="Pegawai Bertugas" class="dir-col-staff">
                                <strong>{{ $counter->staff_name ?: 'Belum ditetapkan' }}</strong>
                            </td>
                            <td data-label="URL Skrin Operasi" class="dir-col-url">
                                <a href="{{ $counterUrl }}" target="_blank" class="table-link dir-url-link" title="{{ $counterUrl }}">
                                    {{ $counterUrlShort }} ↗
                                </a>
                            </td>
                            <td data-label="Akaun Staf" class="dir-col-email">
                                @forelse($counter->users->where('role', 'counter') as $user)
                                    <div class="dir-email-item"><strong>{{ $user->email }}</strong></div>
                                @empty
                                    <span class="muted">Belum ada akaun petugas</span>
                                @endforelse
                            </td>
                            <td data-label="Status" class="dir-col-status">
                                @if($counter->status === 'OPEN')
                                    <span class="status-pill status-open">● Beroperasi</span>
                                @elseif($counter->status === 'PAUSED')
                                    <span class="status-pill status-paused">⏸ Sedang Rehat</span>
                                @else
                                    <span class="status-pill status-closed">✕ Ditutup</span>
                                @endif
                            </td>
                            <td data-label="Tindakan" class="text-right dir-col-action">
                                <a href="{{ $counterUrl }}" target="_blank" class="button btn-xs dir-portal-btn">
                                    Buka Portal ↗
                                </a>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </div>
</div>
