{{-- TAB 5: SEJARAH GILIRAN HARI INI --}}
@php
    $historyRoute = $historyRoute ?? route('admin');
    $exportRoute = $exportRoute ?? route('admin.history.export', request()->only(['date', 'basis', 'counter', 'service', 'status', 'ticket']));
    $readOnly = $readOnly ?? false;
@endphp
<div class="admin-tab-pane {{ $activeSection === 'ticket-history' ? 'is-active' : '' }}" data-admin-tab-pane="ticket-history" id="admin-panel-ticket-history" role="tabpanel" aria-labelledby="admin-tab-ticket-history">
    <section class="card stack">
        <div class="row row-between">
            <div>
                <h2 class="section-heading">Sejarah giliran</h2>
                <p class="muted section-sub">Statistik kekal untuk hari operasi semasa. Sejarah boleh ditapis mengikut hari operasi atau tarikh tiket asal.</p>
            </div>
            <div class="row row-tight">
                <span class="badge badge-info">{{ $tickets->total() }} Rekod Tiket</span>
                <a class="button secondary btn-sm" href="{{ $exportRoute }}">⬇ Muat Turun CSV</a>
            </div>
        </div>

        <form method="get" action="{{ $historyRoute }}#ticket-history" class="filter-grid control-box-gray">
            <input type="hidden" name="section" value="ticket-history">
            <label>Tarikh <input type="date" name="date" value="{{ $historyFilters['date'] ?? today()->toDateString() }}"></label>
            <label>Asas tarikh <select name="basis">@foreach(['queue_date' => 'Hari operasi (termasuk dibawa)', 'business_date' => 'Tarikh tiket asal'] as $value => $label)<option value="{{ $value }}" @selected(($historyFilters['basis'] ?? 'queue_date') === $value)>{{ $label }}</option>@endforeach</select></label>
            <label>Kaunter <select name="counter"><option value="">Semua</option>@foreach($counters as $counter)<option value="{{ $counter->code }}" @selected(($historyFilters['counter'] ?? '') === $counter->code)>{{ $counter->code }} — {{ $counter->name }}</option>@endforeach</select></label>
            <label>Status <select name="status"><option value="">Semua</option>@foreach(['WAITING','CALLED','SERVING','COMPLETED','SKIPPED','CANCELLED'] as $status)<option @selected(($historyFilters['status'] ?? '') === $status)>{{ $status }}</option>@endforeach</select></label>
            <label>Nombor Tiket <input type="search" name="ticket" maxlength="32" value="{{ $historyFilters['ticket'] ?? '' }}" placeholder="cth: 1087"></label>
            <label>Urusan <input name="service" maxlength="60" value="{{ $historyFilters['service'] ?? '' }}" placeholder="Nama urusan tepat"></label>
            <div class="filter-submit">
                <button type="submit" class="button wide">Tapis Sejarah</button>
            </div>
        </form>

        {{ $tickets->links() }}

        <div class="table-wrap table-scroll-sticky">
            <table class="table">
                <thead>
                    <tr>
                        <th>Nombor</th>
                        <th>Kaunter</th>
                        <th>Urusan</th>
                        <th>Status</th>
                        <th>Masa Daftar</th>
                        @unless($readOnly)
                            <th class="text-right">Tindakan</th>
                        @endunless
                    </tr>
                </thead>
                <tbody>
                    @forelse($tickets as $ticket)
                        <tr>
                            <td><strong class="table-ticket-no tabular-num">{{ $ticket->ticket_no }}</strong></td>
                            <td><span class="badge badge-info">Kaunter {{ $ticket->counter_code }}</span></td>
                            <td>{{ $ticket->service_type }}</td>
                            <td>
                                @if($ticket->status === 'COMPLETED')
                                    <span class="badge badge-success">Selesai</span>
                                @elseif($ticket->status === 'CALLED')
                                    <span class="badge badge-warning">Dipanggil</span>
                                @elseif($ticket->status === 'SERVING')
                                    <span class="badge badge-info">Dilayan</span>
                                @elseif($ticket->status === 'WAITING')
                                    <span class="badge badge-neutral">Menunggu</span>
                                @elseif($ticket->status === 'SKIPPED')
                                    <span class="badge badge-muted">Dilangkau</span>
                                @elseif($ticket->status === 'CANCELLED')
                                    <span class="badge badge-danger">Dibatalkan</span>
                                @else
                                    <span class="badge">{{ $ticket->status }}</span>
                                @endif
                            </td>
                            <td class="tabular-num">
                                {{ $ticket->created_at->format('H:i') }}
                                @if($ticket->business_date < $ticket->queue_date)<small class="muted">Dibawa dari {{ $ticket->business_date }}</small>@endif
                            </td>
                            @unless($readOnly)
                                <td class="text-right">
                                    @if(in_array($ticket->status, ['WAITING', 'CALLED']))
                                        <div class="row row-end-inline row-xs">
                                            <form method="post" action="{{ route('admin.ticket.skip', $ticket) }}">
                                                @csrf
                                                @include('counter.ticket-snapshot', ['displayed' => $ticket])
                                                <button class="button secondary btn-xs" type="submit">Langkau</button>
                                            </form>
                                            <form method="post" action="{{ route('admin.ticket.cancel', $ticket) }}" onsubmit="return confirm('Batal tiket ini?')">
                                                @csrf
                                                @include('counter.ticket-snapshot', ['displayed' => $ticket])
                                                <button class="button danger btn-xs" type="submit">Batal</button>
                                            </form>
                                        </div>
                                    @else
                                        <span class="muted">—</span>
                                    @endif
                                </td>
                            @endunless
                        </tr>
                    @empty
                        <tr>
                            <td colspan="{{ $readOnly ? 5 : 6 }}" class="table-empty muted">Tiada tiket hari ini.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        @unless($readOnly)
            <details class="bulk-cancel-drawer">
                <summary>⚠️ Operasi Tutup Hari / Batal Kelompok (Tindakan Pentadbir)</summary>
                <form method="post" action="{{ route('admin.tickets.bulk-cancel') }}" class="stack control-box-gray bulk-cancel-form" onsubmit="return confirm('Sahkan pembatalan kelompok bagi semua tiket menunggu/dipanggil yang dipilih?')">
                    @csrf
                    <p class="muted field-help">Membatalkan tiket berstatus <strong>WAITING</strong> dan <strong>CALLED</strong> hari ini melalui aliran kerja QMS dengan rekod audit penuh. Rekod tidak dipadam dan jujukan nombor tidak diubah secara manual.</p>
                    <div class="filter-grid">
                        <label>Kaunter
                            <select name="counter">
                                <option value="">Semua Kaunter</option>
                                @foreach($counters as $counter)
                                    <option value="{{ $counter->code }}">Kaunter {{ $counter->code }} — {{ $counter->name }}</option>
                                @endforeach
                            </select>
                        </label>
                        <label>Sebab Pembatalan <span class="req">*</span>
                            <input name="reason" required minlength="3" maxlength="200" placeholder="cth: Penutupan operasi harian / bersihkan tiket ujian UAT">
                        </label>
                        <label>Pengesahan (Taip BATAL) <span class="req">*</span>
                            <input name="confirm_text" required pattern="BATAL" placeholder="BATAL" autocomplete="off">
                        </label>
                        <div class="filter-submit">
                            <button type="submit" class="button danger wide">Batal Kelompok</button>
                        </div>
                    </div>
                </form>
            </details>
        @endunless
    </section>
</div>
