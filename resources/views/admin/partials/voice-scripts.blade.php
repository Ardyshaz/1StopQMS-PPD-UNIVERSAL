{{-- TAB: SKRIP SUARA AI (PRESET ANNOUNCEMENT SCRIPTS) --}}
<div class="admin-tab-pane {{ $activeSection === 'voice-scripts' ? 'is-active' : '' }}" data-admin-tab-pane="voice-scripts" id="admin-panel-voice-scripts" role="tabpanel" aria-labelledby="admin-tab-voice-scripts">
    <section class="card stack">
        <div class="row row-between">
            <div>
                <h2 class="section-heading">Ayat / Skrip Suara AI (Bahasa Melayu)</h2>
                <p class="muted section-sub">Ayat-ayat standard yang kerap digunakan. Klik <strong>Uji</strong> untuk mendengar melalui suara AI semasa. Ayat panggilan giliran dijana secara automatik.</p>
            </div>
            <span class="badge badge-info">Panduan Skrip</span>
        </div>

        <div class="control-box-gray stack-sm">
            <div class="eyebrow">Ayat Panggilan Giliran Automatik (dijana sistem)</div>
            <div class="grid2">
                <div class="script-sample-card">
                    <div class="muted field-help">Format Panggilan</div>
                    <div class="script-sample-text">"Nombor A, kosong kosong satu, sila ke kaunter A."</div>
                    <div class="muted field-help">Digit disebut satu per satu: 0 = kosong, 1 = satu, … 9 = sembilan.</div>
                </div>
                <div class="script-sample-card">
                    <div class="muted field-help">Contoh Sebenar</div>
                    <div class="script-sample-text">Nombor B, satu dua tiga, sila ke kaunter B.</div>
                    <div class="muted field-help">Untuk tiket B-123.</div>
                </div>
            </div>
        </div>

        <div class="stack-sm">
            <div class="eyebrow">Ayat Makluman Standard (untuk rujukan &amp; ujian suara)</div>
            <div class="stack-sm" data-voice-scripts>
                @foreach([
                    'Waktu rehat' => 'Perhatian. Kaunter akan berehat sebentar dari pukul satu tengah hari hingga dua petang. Sila tunggu sebentar. Terima kasih.',
                    'Dokumen' => 'Sila pastikan anda membawa dokumen pengenalan diri serta salinan yang berkaitan sebelum tiba ke kaunter. Terima kasih.',
                    'Alu-aluan pagi' => 'Selamat datang ke '.config('qms.org_name').'. Sila imbas kod QR untuk mengambil nombor giliran anda. Terima kasih.',
                    'Alu-aluan umum' => 'Selamat datang. Sila ambil nombor giliran dan duduk sementara menunggu nombor anda dipanggil.',
                    'Penutup hari' => 'Makluman. Kaunter akan ditutup sebentar lagi. Sila berurusan dengan segera. Terima kasih.',
                    'Kecemasan' => 'Perhatian. Sila berikan laluan kepada petugas dan ikut arahan keselamatan. Terima kasih.',
                ] as $label => $script)
                    <div class="material-row card script-item-card">
                        <div class="flex-1 min-w-0">
                            <span class="badge badge-info">{{ $label }}</span>
                            <p class="script-item-body">{{ $script }}</p>
                        </div>
                        <div class="row row-tight">
                            <button type="button" class="button secondary btn-xs" data-test-script="{{ $script }}">▶ Uji</button>
                            <button type="button" class="button secondary btn-xs" data-copy-script="{{ $script }}">Salin</button>
                        </div>
                    </div>
                @endforeach
            </div>
        </div>
    </section>
</div>
