{{-- TAB 2: PENGURUSAN BAHAN PAPARAN TV --}}
<div class="admin-tab-pane {{ $activeSection === 'tv-materials' ? 'is-active' : '' }}" data-admin-tab-pane="tv-materials" id="admin-panel-tv-materials" role="tabpanel" aria-labelledby="admin-tab-tv-materials">
    <section class="card stack" id="display-materials" data-material-manager>
        <div class="row row-between">
            <div>
                <h2 class="section-heading">Pengurusan bahan paparan TV</h2>
                <p class="muted section-sub">Tambah gambar, video, PDF, kod QR atau hebahan teks. Apabila panel diaktifkan, bahan aktif dipaparkan bergilir di sebelah nombor kaunter.</p>
            </div>
            <span class="badge badge-info">{{ $materials->count() }} Bahan Tersimpan</span>
        </div>

        @php
            $mediaPanelOn = (bool) ($displaySettings['media_panel_enabled'] ?? false);
            $activeMaterialCount = $materials->where('is_active', true)->count();
        @endphp
        {{-- Global Enable/Disable: switches /display between queue-only and queue + media layout --}}
        <div class="media-mode-card {{ $mediaPanelOn ? 'is-on' : 'is-off' }}" data-media-mode-card>
            <div class="media-mode-info">
                <div class="media-mode-icon" aria-hidden="true">
                    <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="2" y="4" width="20" height="13" rx="2"></rect><path d="M8 21h8M12 17v4"></path><path d="M10 8.5v5l4-2.5z"></path></svg>
                </div>
                <div class="min-w-0">
                    <div class="row row-tight">
                        <strong class="media-mode-title">Panel Bahan Paparan di Skrin TV</strong>
                        <span class="badge {{ $mediaPanelOn ? 'badge-success' : 'badge-neutral' }}">{{ $mediaPanelOn ? '● DIAKTIFKAN' : '○ DINYAHAKTIFKAN' }}</span>
                    </div>
                    <p class="muted media-mode-desc">
                        @if($mediaPanelOn)
                            Skrin TV memaparkan <strong>giliran + ruangan bahan media</strong> ({{ $activeMaterialCount }} bahan aktif bergilir).
                        @else
                            Skrin TV memaparkan <strong>papan giliran penuh</strong> sahaja. Aktifkan untuk membuka ruangan gambar, video, PDF, QR atau hebahan.
                        @endif
                    </p>
                    @if($mediaPanelOn && $activeMaterialCount === 0)
                        <p class="media-mode-warn">⚠ Tiada bahan aktif. Ruangan media di TV akan menunjukkan mesej kosong sehingga bahan ditambah atau diaktifkan.</p>
                    @endif
                </div>
            </div>
            <div class="media-mode-actions">
                <a class="button secondary btn-sm" href="{{ route('display') }}" target="_blank" rel="noopener">Buka Paparan TV ↗</a>
                <form method="post" action="{{ route('admin.display-materials.panel') }}">
                    @csrf
                    <input type="hidden" name="enabled" value="{{ $mediaPanelOn ? '0' : '1' }}">
                    <button class="media-switch {{ $mediaPanelOn ? 'is-on' : '' }}" type="submit" role="switch" aria-checked="{{ $mediaPanelOn ? 'true' : 'false' }}" title="{{ $mediaPanelOn ? 'Nyahaktifkan panel bahan di TV' : 'Aktifkan panel bahan di TV' }}">
                        <span class="media-switch-track"><span class="media-switch-thumb"></span></span>
                        <span class="media-switch-label">{{ $mediaPanelOn ? 'Enabled' : 'Disabled' }}</span>
                    </button>
                </form>
            </div>
        </div>

        {{-- Upload Form --}}
        <form class="stack control-box-gray" method="post" action="{{ route('admin.display-materials.store') }}" enctype="multipart/form-data">
            @csrf
            <div class="eyebrow text-info">Muat Naik Bahan Baharu</div>
            <div class="grid2">
                <div>
                    <label for="material_type">Jenis bahan</label>
                    <select id="material_type" name="type" data-material-type required>
                        <option value="image" @selected($formOld('admin.display-materials.store', 'type', 'image') === 'image')>Gambar / poster / iklan</option>
                        <option value="video" @selected($formOld('admin.display-materials.store', 'type', 'image') === 'video')>Video korporat (.mp4, .webm)</option>
                        <option value="pdf" @selected($formOld('admin.display-materials.store', 'type', 'image') === 'pdf')>Dokumen PDF</option>
                        <option value="qr" @selected($formOld('admin.display-materials.store', 'type', 'image') === 'qr')>Kod QR (pautan / URL)</option>
                        <option value="announcement" @selected($formOld('admin.display-materials.store', 'type', 'image') === 'announcement')>Hebahan teks korporat</option>
                    </select>
                </div>
                <div>
                    <label for="material_category">Kategori (pilihan)</label>
                    <input id="material_category" name="category" value="{{ $formOld('admin.display-materials.store', 'category', '') }}" maxlength="50" placeholder="cth: Pengumuman, Hebahan, Video Korporat">
                </div>
            </div>
            <div class="grid2">
                <div>
                    <label for="material_title">Tajuk bahan</label>
                    <input id="material_title" name="title" value="{{ $formOld('admin.display-materials.store', 'title', '') }}" maxlength="120" placeholder="Contoh: Ucapan Tahniah {{ config('qms.org_short_name') }}" required>
                </div>
                <div data-material-duration>
                    <label for="duration_seconds">Tempoh tayangan pada TV (saat)</label>
                    <input id="duration_seconds" name="duration_seconds" type="number" min="5" max="120" value="{{ $formOld('admin.display-materials.store', 'duration_seconds', 12) }}" required>
                </div>
            </div>
            <div data-material-file>
                <label for="material_file">Fail media (Imej/Video/PDF maks {{ round($mediaUploadLimitKb / 1024, 2) }} MB)</label>
                <div class="upload-dropzone" data-file-dropzone>
                    <input id="material_file" class="upload-dropzone-input" name="file" type="file" accept=".jpg,.jpeg,.png,.webp,.gif,.mp4,.webm,.pdf" required>
                    <div class="upload-dropzone-prompt" data-file-prompt>
                        <div class="upload-dropzone-icon" aria-hidden="true">
                            <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"></path><polyline points="17 8 12 3 7 8"></polyline><line x1="12" y1="3" x2="12" y2="15"></line></svg>
                        </div>
                        <div>
                            <strong>Seret &amp; lepas fail di sini</strong> atau <span class="upload-dropzone-link">pilih fail</span>
                            <div class="muted upload-dropzone-hint">JPG, PNG, WebP, GIF, MP4, WebM atau PDF · Maks {{ round($mediaUploadLimitKb / 1024, 2) }} MB</div>
                        </div>
                    </div>
                    <div class="upload-dropzone-preview" data-file-preview hidden></div>
                </div>
                <small class="muted">Had keseluruhan permintaan PHP: {{ ini_get('post_max_size') }} (termasuk fail dan medan borang).</small>
            </div>
            <div data-material-body hidden>
                <label for="material_body">Kandungan Teks Hebahan</label>
                <textarea id="material_body" name="body" rows="4" maxlength="800" placeholder="Tulis pengumuman atau maklumat ringkas untuk dipaparkan pada skrin TV.">{{ $formOld('admin.display-materials.store', 'body', '') }}</textarea>
            </div>
            <div data-material-qr hidden>
                <label for="material_qr_url">Pautan untuk kod QR (URL)</label>
                <input id="material_qr_url" name="body" type="url" maxlength="800" inputmode="url" placeholder="https://contoh.moe.gov.my/borang" value="{{ $formOld('admin.display-materials.store', 'body', '') }}" disabled>
                <small class="muted">Kod QR dijana automatik pada TV. Pengunjung imbas dengan telefon untuk membuka pautan. Tajuk bahan dipaparkan di bawah kod QR.</small>
            </div>
            <div class="grid2" data-material-media-options hidden>
                <div data-material-image-options hidden>
                    <label for="image_fit">Saiz Gambar (Object Fit)</label>
                    <select id="image_fit" name="image_fit">
                        <option value="contain" @selected((string) $formOld('admin.display-materials.store', 'image_fit', 'contain') === 'contain')>Muat penuh (Contain)</option>
                        <option value="cover" @selected((string) $formOld('admin.display-materials.store', 'image_fit', 'contain') === 'cover')>Isi penuh (Cover - crop)</option>
                    </select>
                </div>
                <div data-material-video-options hidden>
                    <label for="material_loop">Gelung Video (Loop)</label>
                    <select id="material_loop" name="loop">
                        <option value="1" @selected((string) $formOld('admin.display-materials.store', 'loop', '1') === '1')>Loop berterusan</option>
                        <option value="0" @selected((string) $formOld('admin.display-materials.store', 'loop', '1') === '0')>Main sekali sahaja</option>
                    </select>
                    <label for="material_muted">Bunyi Video</label>
                    <select id="material_muted" name="muted">
                        <option value="1" @selected((string) $formOld('admin.display-materials.store', 'muted', '1') === '1')>Senyap (tanpa bunyi)</option>
                        <option value="0" @selected((string) $formOld('admin.display-materials.store', 'muted', '1') === '0')>Dengan bunyi</option>
                    </select>
                </div>
            </div>
            <div>
                <button class="button" type="submit">Tambah bahan paparan</button>
            </div>
        </form>

        {{-- Saved Materials List --}}
        <div class="stack-sm">
            <h3 class="section-heading">Senarai Bahan Paparan TV ({{ $materials->count() }})</h3>
            @forelse($materials as $material)
                @php
                    $materialType = ['image' => 'Gambar / Poster', 'video' => 'Video', 'pdf' => 'Dokumen PDF', 'announcement' => 'Hebahan Teks', 'qr' => 'Kod QR'][$material->type] ?? $material->type;
                    $thumbUrl = in_array($material->type, ['image','video','pdf'], true) && $material->file_path ? route('admin.display-materials.file', $material) : null;
                @endphp
                <article class="card material-row material-item-card">
                    <div class="material-thumb">
                        @if($material->type === 'image' && $thumbUrl)
                            <img src="{{ $thumbUrl }}" alt="{{ $material->title }}" loading="lazy">
                        @elseif($material->type === 'video' && $thumbUrl)
                            <video src="{{ $thumbUrl }}" preload="metadata" muted playsinline></video>
                        @elseif($material->type === 'pdf' && $thumbUrl)
                            <div class="material-thumb-pdf">PDF</div>
                        @elseif($material->type === 'qr')
                            <div class="material-thumb-text">QR</div>
                        @else
                            <div class="material-thumb-text">Aa</div>
                        @endif
                    </div>
                    <div class="flex-1 min-w-0">
                        <div class="row row-tight material-badges">
                            <span class="badge badge-neutral">{{ $materialType }}</span>
                            @if($material->category)
                                <span class="badge badge-info">{{ $material->category }}</span>
                            @endif
                            @if($material->is_active)
                                <span class="badge badge-success">● Aktif di TV</span>
                            @else
                                <span class="badge badge-danger">○ Tidak Aktif</span>
                            @endif
                        </div>
                        <strong class="material-title">{{ $material->title }}</strong>
                        @if($material->type === 'announcement')
                            <p class="muted material-body-preview">{{ $material->body }}</p>
                        @elseif($material->type === 'qr')
                            <p class="muted material-body-preview">🔗 {{ $material->body }}</p>
                        @endif
                        <p class="muted material-meta">
                            Tempoh: {{ $material->duration_seconds }}s
                            @if($material->type === 'video') · {{ $material->loop ? 'Loop' : 'Sekali' }} · {{ $material->muted ? 'Senyap' : 'Bunyi' }} @endif
                            @if($material->type === 'image') · {{ $material->image_fit === 'cover' ? 'Isi penuh' : 'Muat penuh' }} @endif
                        </p>

                        {{-- Inline Edit Form (toggle) --}}
                        <details @if(session('feedback_form') === 'admin.display-materials.update:'.$material->id && ($errors->any() || session('error'))) open @endif class="material-edit">
                            <summary class="button secondary btn-xs">✏️ Edit</summary>
                            <form class="stack control-box-gray material-edit-form" method="post" action="{{ route('admin.display-materials.update', $material) }}" enctype="multipart/form-data">
                                @csrf @method('PUT')
                                <div class="grid2">
                                    <div>
                                        <label for="edit_type_{{ $material->id }}">Jenis</label>
                                        <select id="edit_type_{{ $material->id }}" name="type">
                                            <option value="image" @selected($formOld('admin.display-materials.update:'.$material->id, 'type', $material->type) === 'image')>Gambar</option>
                                            <option value="video" @selected($formOld('admin.display-materials.update:'.$material->id, 'type', $material->type) === 'video')>Video</option>
                                            <option value="pdf" @selected($formOld('admin.display-materials.update:'.$material->id, 'type', $material->type) === 'pdf')>PDF</option>
                                            <option value="qr" @selected($formOld('admin.display-materials.update:'.$material->id, 'type', $material->type) === 'qr')>Kod QR</option>
                                            <option value="announcement" @selected($formOld('admin.display-materials.update:'.$material->id, 'type', $material->type) === 'announcement')>Hebahan Teks</option>
                                        </select>
                                    </div>
                                    <div>
                                        <label for="edit_category_{{ $material->id }}">Kategori</label>
                                        <input id="edit_category_{{ $material->id }}" name="category" maxlength="50" value="{{ $formOld('admin.display-materials.update:'.$material->id, 'category', $material->category) }}">
                                    </div>
                                </div>
                                <div>
                                    <label for="edit_title_{{ $material->id }}">Tajuk</label>
                                    <input id="edit_title_{{ $material->id }}" name="title" maxlength="120" value="{{ $formOld('admin.display-materials.update:'.$material->id, 'title', $material->title) }}" required>
                                </div>
                                @if($formOld('admin.display-materials.update:'.$material->id, 'type', $material->type) === 'announcement')
                                    <div>
                                        <label for="edit_body_{{ $material->id }}">Kandungan Teks</label>
                                        <textarea id="edit_body_{{ $material->id }}" name="body" rows="3" maxlength="800">{{ $formOld('admin.display-materials.update:'.$material->id, 'body', $material->body) }}</textarea>
                                    </div>
                                @elseif($formOld('admin.display-materials.update:'.$material->id, 'type', $material->type) === 'qr')
                                    <div>
                                        <label for="edit_body_{{ $material->id }}">Pautan QR (URL)</label>
                                        <input id="edit_body_{{ $material->id }}" name="body" type="url" maxlength="800" value="{{ $formOld('admin.display-materials.update:'.$material->id, 'body', $material->body) }}" required>
                                    </div>
                                @endif
                                <div>
                                    <label for="edit_duration_{{ $material->id }}">Tempoh (saat)</label>
                                    <input id="edit_duration_{{ $material->id }}" name="duration_seconds" type="number" min="5" max="120" value="{{ $formOld('admin.display-materials.update:'.$material->id, 'duration_seconds', $material->duration_seconds) }}" required>
                                </div>
                                <div>
                                    <label for="edit_file_{{ $material->id }}">Ganti fail (pilihan, maks {{ round($mediaUploadLimitKb / 1024, 2) }} MB)</label>
                                    <input id="edit_file_{{ $material->id }}" name="file" type="file">
                                </div>
                                @if($formOld('admin.display-materials.update:'.$material->id, 'type', $material->type) === 'video')
                                    <div class="grid2">
                                        <div>
                                            <label for="edit_loop_{{ $material->id }}">Loop</label>
                                            <select id="edit_loop_{{ $material->id }}" name="loop">
                                                <option value="1" @selected($formOld('admin.display-materials.update:'.$material->id, 'loop', $material->loop))>Loop</option>
                                                <option value="0" @selected(!$formOld('admin.display-materials.update:'.$material->id, 'loop', $material->loop))>Sekali</option>
                                            </select>
                                        </div>
                                        <div>
                                            <label for="edit_muted_{{ $material->id }}">Bunyi</label>
                                            <select id="edit_muted_{{ $material->id }}" name="muted">
                                                <option value="1" @selected($formOld('admin.display-materials.update:'.$material->id, 'muted', $material->muted))>Senyap</option>
                                                <option value="0" @selected(!$formOld('admin.display-materials.update:'.$material->id, 'muted', $material->muted))>Bunyi</option>
                                            </select>
                                        </div>
                                    </div>
                                @endif
                                @if($formOld('admin.display-materials.update:'.$material->id, 'type', $material->type) === 'image')
                                    <div>
                                        <label for="edit_fit_{{ $material->id }}">Saiz Gambar</label>
                                        <select id="edit_fit_{{ $material->id }}" name="image_fit">
                                            <option value="contain" @selected($formOld('admin.display-materials.update:'.$material->id, 'image_fit', $material->image_fit) === 'contain')>Muat penuh (Contain)</option>
                                            <option value="cover" @selected($formOld('admin.display-materials.update:'.$material->id, 'image_fit', $material->image_fit) === 'cover')>Isi penuh (Cover)</option>
                                        </select>
                                    </div>
                                @endif
                                <div>
                                    <button class="button btn-sm" type="submit">Simpan Perubahan</button>
                                </div>
                            </form>
                        </details>
                    </div>
                    <div class="row row-tight material-actions">
                        <div class="row row-xs">
                            <form method="post" action="{{ route('admin.display-materials.reorder', $material) }}">
                                @csrf
                                <input type="hidden" name="direction" value="up">
                                <button class="button secondary btn-xs" type="submit" title="Gerak ke atas" {{ $loop->first ? 'disabled' : '' }}>▲</button>
                            </form>
                            <form method="post" action="{{ route('admin.display-materials.reorder', $material) }}">
                                @csrf
                                <input type="hidden" name="direction" value="down">
                                <button class="button secondary btn-xs" type="submit" title="Gerak ke bawah" {{ $loop->last ? 'disabled' : '' }}>▼</button>
                            </form>
                        </div>

                        <form method="post" action="{{ route('admin.display-materials.toggle', $material) }}">
                            @csrf @method('PATCH')
                            <button class="button secondary btn-sm" type="submit">
                                {{ $material->is_active ? 'Nyahaktifkan' : 'Aktifkan' }}
                            </button>
                        </form>

                        <form method="post" action="{{ route('admin.display-materials.destroy', $material) }}" onsubmit="return confirm('Padam bahan paparan ini?')">
                            @csrf @method('DELETE')
                            <button class="button danger btn-sm" type="submit">Padam</button>
                        </form>
                    </div>
                </article>
            @empty
                <div class="control-box-gray empty-box">
                    <p class="muted">Belum ada bahan paparan. Tambah bahan di atas untuk dipaparkan pada skrin TV.</p>
                </div>
            @endforelse
        </div>
    </section>
</div>
