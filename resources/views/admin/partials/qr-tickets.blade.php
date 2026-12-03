{{-- TAB 3: QR CHECK-IN FIZIKAL & TIKET KECEMASAN --}}
<div class="admin-tab-pane {{ $activeSection === 'qr-tickets' ? 'is-active' : '' }}" data-admin-tab-pane="qr-tickets" id="admin-panel-qr-tickets" role="tabpanel" aria-labelledby="admin-tab-qr-tickets">
    <section class="grid2">
        <div class="card stack">
            <div class="row row-between">
                <h2 class="section-heading">QR check-in fizikal</h2>
                @if($activeToken)
                    <span class="badge badge-success">Sesi Hari Ini Aktif</span>
                @else
                    <span class="badge badge-neutral">Belum Ada Sesi</span>
                @endif
            </div>
            <p class="muted section-sub">Jana satu sesi untuk hari ini. QR ini boleh digunakan oleh pelawat yang hadir secara fizikal sehingga tamat hari ini.</p>
            @if($activeToken)
                <p class="notice">Sesi aktif hingga {{ $activeToken->expires_at->subSecond()->locale('ms')->translatedFormat('g:i A, j F Y') }}.</p>
            @else
                <div><span class="badge badge-neutral">Belum ada sesi aktif untuk hari ini.</span></div>
            @endif
            <div class="row row-tight">
                <form method="post" action="{{ route('admin.token') }}">
                    @csrf
                    <button class="button" type="submit">JANA SESI HARI INI</button>
                </form>
                @if($activeUrl)
                    <a class="button secondary" href="{{ route('admin.qr.poster') }}" target="_blank">🖨️ Cetak Poster QR (A4)</a>
                @endif
            </div>
            @if($qrWarning)<p class="notice" role="status">{{ $qrWarning }}</p>@endif
            <p class="muted field-help">Pemilikan token QR sahaja tidak membuktikan kehadiran fizikal. Jangan kongsi QR di luar lokasi.</p>
            @if($activeUrl)
                <div class="qr-preview-box stack">
                    <canvas data-qr-url="{{ $activeUrl }}" aria-label="QR check-in fizikal" class="qr-canvas"></canvas>
                    <a class="qr-url-link" href="{{ $activeUrl }}">{{ $activeUrl }}</a>
                    <p class="muted field-help">Pautkan paparan tablet atau cetak kod QR ini di pintu masuk pejabat.</p>
                </div>
            @endif
            <p class="muted field-help">Menjana sesi baharu membatalkan QR sebelumnya. QR tamat pada tengah malam dan sesi baharu perlu dijana untuk hari berikutnya.</p>
        </div>

        <div class="card stack">
            <div>
                <h2 class="section-heading">Tiket kecemasan</h2>
                <p class="muted section-sub">Untuk kegunaan staf sahaja jika QR fizikal tidak tersedia.</p>
            </div>
            <form class="stack" method="post" action="{{ route('admin.ticket') }}">
                @csrf
                <div>
                    <label for="counter">Kaunter</label>
                    <select id="counter" name="counter">
                        @foreach($counters as $c)
                            <option value="{{ $c->code }}" @disabled(!$c->is_active || !$c->accepting_tickets || $c->status !== 'OPEN') @selected($formOld('admin.ticket', 'counter') === $c->code)>Kaunter {{ $c->code }} — {{ $c->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label for="service_type">Urusan</label>
                    <select id="service_type" name="service_type">
                        @foreach($services as $service)
                            <option value="{{ $service }}" @selected($formOld('admin.ticket', 'service_type') === $service)>{{ $service }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <button class="button secondary" type="submit">Cipta tiket kecemasan</button>
                </div>
            </form>
            @if($newStatusUrl)
                <div class="notice stack-xs">
                    <strong>Tiket Berjaya Dijana</strong>
                    <p style="margin:0">Pautan status tiket: <a class="qr-url-link" href="{{ $newStatusUrl }}">{{ $newStatusUrl }}</a></p>
                </div>
            @endif
        </div>
    </section>
</div>
