{{-- TAB 1: PANEL KAWALAN TV --}}
<div class="admin-tab-pane {{ $activeSection === 'tv-control' ? 'is-active' : '' }}" data-admin-tab-pane="tv-control" id="admin-panel-tv-control" role="tabpanel" aria-labelledby="admin-tab-tv-control">
    <div class="grid2 grid-align-start">
        {{-- Live TV Preview & Fast Actions --}}
        <div class="card stack tv-preview-card">
            <div class="row row-between">
                <div>
                    <h2 class="section-heading">Pratonton langsung paparan TV</h2>
                    <p class="muted section-sub">Paparan kaunter dan bahan hebahan dikemas kini secara automatik. Audio dimatikan dalam pratonton ini.</p>
                </div>
                <span class="badge badge-success">● Live 100vh</span>
            </div>

            <div class="tv-preview-viewport tv-preview-elevated" data-tv-preview-viewport>
                <iframe class="tv-preview-frame" data-tv-preview-frame src="{{ route('display', ['preview' => 1]) }}" title="Pratonton langsung paparan TV" loading="lazy"></iframe>
            </div>

            <div class="control-box-gray stack-sm">
                <div class="eyebrow">Kawalan Pantas Paparan TV</div>
                <div class="row row-tight">
                    <a class="button btn-sm" href="{{ route('display') }}" target="_blank">
                        Buka TV Skrin Penuh
                    </a>
                    @foreach($counters as $counter)
                        <form method="post" action="{{ route('admin.display.recall') }}" class="inline-form">
                            @csrf
                            <input type="hidden" name="counter" value="{{ $counter->code }}">
                            @include('counter.ticket-snapshot', ['displayed' => $currentTickets->get($counter->code)])
                            <button @disabled($currentTickets->get($counter->code)?->status !== 'CALLED' || !$counter->is_active || $counter->status !== 'OPEN') class="button secondary btn-sm" type="submit" title="Panggil semula tiket terkini Kaunter {{ $counter->code }}">
                                🔔 Panggil Semula Kaunter {{ $counter->code }} {{ $currentTickets->get($counter->code)?->ticket_no ?? '—' }}
                            </button>
                        </form>
                    @endforeach
                </div>
            </div>
        </div>

        {{-- TV Display Settings & Ticker Control --}}
        <div class="stack">
            {{-- Flash Alert Announcement Card --}}
            <div class="card stack card-accent-warning">
                <div class="row row-between">
                    <div>
                        <div class="eyebrow text-warning">Hebahan Segera</div>
                        <h2 class="section-heading">Pengumuman Khas Segera (Flash Banner)</h2>
                    </div>
                    @if($displaySettings['flash_active'])
                        <span class="badge badge-warning">AKTIF DI TV</span>
                    @else
                        <span class="badge badge-neutral">TIDAK AKTIF</span>
                    @endif
                </div>
                <p class="muted section-sub">
                    Paparkan banner pengumuman kecemasan atau makluman segera berlatar belakang amber di bahagian atas TV.
                </p>

                <form class="stack" method="post" action="{{ route('admin.display.flash') }}">
                    @csrf
                    <div>
                        <label for="flash_message">Teks Pengumuman Khas</label>
                        <textarea id="flash_message" name="flash_message" rows="2" maxlength="300" placeholder="Contoh: Kaunter rehat tengah hari bermula 1:00 PM hingga 2:00 PM.">{{ $formOld('admin.display.flash', 'flash_message', $displaySettings['flash_message']) }}</textarea>
                    </div>
                    <div class="row row-between row-end">
                        <div class="flex-1">
                            <label for="flash_active">Status Siaran</label>
                            <select id="flash_active" name="flash_active">
                                <option value="0" {{ ! $formOld('admin.display.flash', 'flash_active', $displaySettings['flash_active']) ? 'selected' : '' }}>Padam / Nyahaktifkan Banner</option>
                                <option value="1" {{ $formOld('admin.display.flash', 'flash_active', $displaySettings['flash_active']) ? 'selected' : '' }}>Aktifkan Siaran di TV</option>
                            </select>
                        </div>
                        <button class="button btn-warning" type="submit">Kemas Kini Banner</button>
                    </div>
                </form>
            </div>

            {{-- Running Ticker & Audio Configuration --}}
            <div class="card stack">
                <div>
                    <div class="eyebrow text-info">Konfigurasi Siaran</div>
                    <h2 class="section-heading">Teks Makluman Bergerak &amp; Audio TV</h2>
                    <p class="muted section-sub">Kemas kini mesej pita bergerak (ticker) di bahagian bawah TV dan tetapan audio seruan.</p>
                </div>

                <form class="stack" method="post" action="{{ route('admin.display.settings') }}">
                    @csrf
                    <div>
                        <label for="ticker_text">Teks Makluman Bergerak (Running Ticker)</label>
                        <textarea id="ticker_text" name="ticker_text" rows="3" maxlength="500" required>{{ $formSettings['ticker_text'] }}</textarea>
                    </div>

                    {{-- Quick Preset Buttons --}}
                    <div class="stack-xs">
                        <span class="eyebrow-xs muted">PILIHAN PANTAS TEKS:</span>
                        <div class="row row-tight">
                            <button type="button" class="chip-btn" data-ticker-preset="Waktu Urusan Pejabat: Isnin hingga Jumaat, 8:00 Pagi - 5:00 Petang. Kaunter rehat pada jam 1:00 Petang - 2:00 Petang.">
                                + Waktu Pejabat
                            </button>
                            <button type="button" class="chip-btn" data-ticker-preset="Sila pastikan anda menyediakan dokumen pengenalan diri yang sah serta salinan berkaitan sebelum ke kaunter giliran.">
                                + Peringatan Dokumen
                            </button>
                            <button type="button" class="chip-btn" data-ticker-preset="Sila tunggu sehingga nombor giliran anda dipanggil di kaunter yang berkenaan. Terima kasih kerana menggunakan perkhidmatan {{ config('qms.org_name') }}.">
                                + Standard Greeting
                            </button>
                        </div>
                    </div>

                    <div class="grid2">
                        <div>
                            <div class="field-head">
                                <label for="chime_sound">Mod Chime Loceng TV</label>
                                <button type="button" data-test-chime class="chip-btn chip-btn-success" title="Mainkan sampel loceng terpilih">
                                    ▶ Dengar Bunyi Loceng
                                </button>
                            </div>
                            <select id="chime_sound" name="chime_sound">
                                <option value="doorbell" {{ $formSettings['chime_sound'] === 'doorbell' ? 'selected' : '' }}>Loceng Ding-Dong Rasmi (Lalai)</option>
                                <option value="harmonic" {{ $formSettings['chime_sound'] === 'harmonic' ? 'selected' : '' }}>Harmoni 2-Nada (Executive Broadcast)</option>
                                <option value="single" {{ $formSettings['chime_sound'] === 'single' ? 'selected' : '' }}>Nada Tunggal (Chime Standard)</option>
                                <option value="custom" {{ $formSettings['chime_sound'] === 'custom' ? 'selected' : '' }} {{ ! $formSettings['custom_audio_url'] ? 'disabled' : '' }}>
                                    Fail Audio Tersuai {{ $formSettings['custom_audio_name'] ? '('.$formSettings['custom_audio_name'].')' : '(Perlu muat naik dahulu)' }}
                                </option>
                                <option value="mute" {{ $formSettings['chime_sound'] === 'mute' ? 'selected' : '' }}>Senyap (Tiada Loceng)</option>
                            </select>
                        </div>
                        <div>
                            <div class="field-head">
                                <label for="voice_enabled">Suara Sebutan Nombor (Malay TTS)</label>
                                <button type="button" data-test-voice class="chip-btn chip-btn-success" title="Mainkan sampel sebutan suara">
                                    ▶ Dengar Contoh Suara
                                </button>
                            </div>
                            <select id="voice_enabled" name="voice_enabled">
                                <option value="1" {{ $formSettings['voice_enabled'] ? 'selected' : '' }}>Aktif (Sebut Nombor &amp; Kaunter)</option>
                                <option value="0" {{ ! $formSettings['voice_enabled'] ? 'selected' : '' }}>Nyahaktif (Loceng Sahaja)</option>
                            </select>
                        </div>
                    </div>

                    {{-- AI Voice Engine (Azure / Google / ElevenLabs) --}}
                    <div class="control-box-gray stack-sm">
                        <div class="row row-between">
                            <div class="row row-tight">
                                <span class="emoji-icon" aria-hidden="true">🤖</span>
                                <div>
                                    <strong class="sub-strong">Enjin Suara AI (Bahasa Melayu Neural)</strong>
                                    <p class="muted field-help">Suara neural lebih natural berbanding suara pelayar. Azure Speech percuma sehingga 0.5 juta aksara/bulan, tanpa watermark.</p>
                                </div>
                            </div>
                            @if(in_array($formSettings['voice_engine'], ['ai', 'google', 'azure'], true))
                                <span class="badge badge-success">AI Aktif</span>
                            @endif
                        </div>
                        <div class="grid2">
                            <div>
                                <label for="voice_engine">Enjin Suara</label>
                                <select id="voice_engine" name="voice_engine" data-voice-engine>
                                    <option value="local" {{ $formSettings['voice_engine'] === 'local' ? 'selected' : '' }}>Suara Pelayar (Web Speech, percuma)</option>
                                    <option value="azure" {{ $formSettings['voice_engine'] === 'azure' ? 'selected' : '' }}>Azure Speech (Neural ms-MY, free tier besar)</option>
                                    <option value="google" {{ $formSettings['voice_engine'] === 'google' ? 'selected' : '' }}>Google Cloud TTS (Neural, free tier besar)</option>
                                    <option value="ai" {{ $formSettings['voice_engine'] === 'ai' ? 'selected' : '' }}>ElevenLabs (Neural, berkualiti tinggi)</option>
                                </select>
                            </div>
                            <div data-voice-id-field {{ $formSettings['voice_engine'] === 'ai' ? '' : 'hidden' }}>
                                <label for="voice_id">Voice ID ElevenLabs (suara Bahasa Melayu)</label>
                                <input type="text" id="voice_id" name="voice_id" value="{{ $formSettings['voice_id'] ?? '' }}" placeholder="cth: pNInz6obpgDQGcFmaJgB">
                                <small class="muted">Biarkan kosong untuk guna <code>ELEVENLABS_DEFAULT_VOICE_ID</code> dalam .env</small>
                            </div>
                            <div data-google-voice-field {{ $formSettings['voice_engine'] === 'google' ? '' : 'hidden' }}>
                                <label for="google_voice">Suara Google (ms-MY)</label>
                                <select id="google_voice" name="google_voice">
                                    <option value="" @selected(empty($formSettings['google_voice']))>Guna tetapan persekitaran</option>
                                    @foreach(['ms-MY-Wavenet-A' => 'Wavenet A (Perempuan)', 'ms-MY-Wavenet-B' => 'Wavenet B (Lelaki)', 'ms-MY-Wavenet-C' => 'Wavenet C (Perempuan)', 'ms-MY-Wavenet-D' => 'Wavenet D (Lelaki)', 'ms-MY-Standard-A' => 'Standard A (Perempuan)', 'ms-MY-Standard-B' => 'Standard B (Lelaki)'] as $voiceValue => $voiceLabel)
                                        <option value="{{ $voiceValue }}" @selected(($formSettings['google_voice'] ?? '') === $voiceValue)>{{ $voiceLabel }}</option>
                                    @endforeach
                                </select>
                                <small class="muted">Biarkan untuk guna <code>GOOGLE_TTS_VOICE</code> dalam .env</small>
                            </div>
                            <div data-azure-voice-field {{ $formSettings['voice_engine'] === 'azure' ? '' : 'hidden' }}>
                                <label for="azure_voice">Suara Azure (ms-MY)</label>
                                <select id="azure_voice" name="azure_voice">
                                    <option value="" @selected(empty($formSettings['azure_voice']))>Guna tetapan persekitaran</option>
                                    @foreach(['ms-MY-YasminNeural' => 'Yasmin (Perempuan)', 'ms-MY-OsmanNeural' => 'Osman (Lelaki)'] as $voiceValue => $voiceLabel)
                                        <option value="{{ $voiceValue }}" @selected(($formSettings['azure_voice'] ?? '') === $voiceValue)>{{ $voiceLabel }}</option>
                                    @endforeach
                                </select>
                                <small class="muted">Biarkan untuk guna <code>AZURE_SPEECH_VOICE</code> dalam .env</small>
                            </div>
                        </div>
                        <div>
                            <button type="button" data-test-ai-voice class="button secondary btn-sm" title="Uji suara AI dengan nombor contoh">
                                ▶ Uji Suara AI
                            </button>
                        </div>
                    </div>

                    {{-- Dedicated Live Audio Preview Tester --}}
                    <div class="audio-tester-box">
                        <div class="row row-tight">
                            <span class="emoji-icon" aria-hidden="true">🔊</span>
                            <div>
                                <strong class="audio-tester-title">Uji Sampel Audio Secara Langsung</strong>
                                <span class="audio-tester-sub">Klik butang untuk mendengar gabungan loceng &amp; suara sebenar seperti di TV.</span>
                            </div>
                        </div>
                        <div class="row row-tight">
                            <button type="button" data-test-chime class="button secondary btn-sm audio-tester-secondary">
                                🔔 Mainkan Loceng
                            </button>
                            <button type="button" data-test-full-call class="button btn-sm btn-success">
                                🗣️ Dengar Panggilan Lengkap
                            </button>
                        </div>
                    </div>

                    <div>
                        <button class="button" type="submit">Simpan Tetapan Paparan TV</button>
                    </div>
                </form>

                {{-- Custom Audio File Management Box --}}
                <div class="control-box-gray stack-sm">
                    <div class="row row-between">
                        <div class="row row-tight">
                            <span class="emoji-icon" aria-hidden="true">📁</span>
                            <div>
                                <strong class="sub-strong">Fail Audio Tersuai (Custom Chime / Audio Jingle)</strong>
                                <p class="muted field-help">Muat naik fail rakaman nada loceng khas format .mp3, .wav, .ogg, atau .m4a (Maks 10 MB).</p>
                            </div>
                        </div>
                        @if($displaySettings['custom_audio_url'])
                            <span class="badge badge-success">Audio Tersedia</span>
                        @else
                            <span class="badge badge-neutral">Tiada Fail</span>
                        @endif
                    </div>

                    @if($displaySettings['custom_audio_url'])
                        <div class="audio-file-row">
                            <div class="row row-tight">
                                <span aria-hidden="true">🎵</span>
                                <div>
                                    <strong class="sub-strong">{{ $displaySettings['custom_audio_name'] }}</strong>
                                    <span class="muted field-help">Digunakan apabila Mod Chime dipilih sebagai "Fail Audio Tersuai"</span>
                                </div>
                            </div>
                            <div class="row row-tight">
                                <button type="button" class="button secondary btn-sm" data-test-custom-audio data-audio-url="{{ $displaySettings['custom_audio_url'] }}">
                                    ▶ Mainkan Audio Ini
                                </button>
                                <form method="post" action="{{ route('admin.display.audio.delete') }}" onsubmit="return confirm('Padam fail audio tersuai ini?')">
                                    @csrf
                                    <button class="button danger btn-sm" type="submit">Padam</button>
                                </form>
                            </div>
                        </div>
                    @endif

                    <form method="post" action="{{ route('admin.display.audio.upload') }}" enctype="multipart/form-data" class="row row-end row-tight">
                        @csrf
                        <div class="flex-1 min-w-240">
                            <label for="audio_file">
                                {{ $displaySettings['custom_audio_url'] ? 'Tukar / Muat naik fail baharu' : 'Pilih fail audio dari komputer anda' }}
                            </label>
                            <input id="audio_file" name="audio_file" type="file" accept=".mp3,.wav,.ogg,.m4a,.aac" required class="file-input-compact">
                        </div>
                        <button class="button secondary btn-sm" type="submit">
                            📤 Muat Naik Audio Khas
                        </button>
                    </form>
                </div>
            </div>
        </div>
    </div>
</div>
