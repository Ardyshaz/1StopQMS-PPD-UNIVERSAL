import QRCode from 'qrcode';
import { createCounterCard } from './display-counter.js';
import { preventDuplicateSubmission } from './ticket-submission.js';
import { createPoller, fetchJson, consumeCalls, shouldResumeCursor } from './live-polling.js';
import { createAudioGate, createAnnouncementQueue, playAudio, playTones, speakLocal, announceCall } from './announcement-queue.js';
import { initAdminTabs } from './admin-tabs.js';
import { initCounterLive } from './counter-live.js';
import { initVisitorStatus } from './visitor-status.js';

document.querySelectorAll('[data-ticket-submission]').forEach((form) => preventDuplicateSubmission(form));

document.querySelectorAll('[data-copy-link]').forEach((button) => {
    button.addEventListener('click', async () => {
        const url = button.dataset.copyLink;
        if (!url) return;
        const original = button.textContent;
        try {
            await navigator.clipboard.writeText(url);
            button.textContent = '✓ Pautan Disalin';
        } catch {
            button.textContent = 'Salin secara manual';
        }
        window.setTimeout(() => { button.textContent = original; }, 2200);
    });
});

const adminKpiRoot = document.querySelector('[data-admin-stats-url]');
if (adminKpiRoot) {
    const statsUrl = adminKpiRoot.dataset.adminStatsUrl;
    const statsPoller = createPoller(async (signal) => {
        const data = await fetchJson(statsUrl, { signal });
        if (!data?.stats) return;
        const setVal = (key, val) => {
            const node = adminKpiRoot.querySelector(`[data-kpi="${key}"]`);
            if (node) node.textContent = String(val);
        };
        setVal('total', data.stats.total ?? 0);
        setVal('completed', data.stats.completed ?? 0);
        setVal('waiting', data.stats.waiting ?? 0);
        setVal('average_wait', data.stats.average_wait ? `${Math.round(data.stats.average_wait)} min` : '0 min');
    }, { interval: 10000 });
    statsPoller.start();
    window.addEventListener('pagehide', () => statsPoller.stop());
    window.addEventListener('pageshow', (event) => { if (event.persisted) statsPoller.start(); });
}

const localDates = document.querySelectorAll('[data-local-date]');
const localTimes = document.querySelectorAll('[data-local-time]');
if (localDates.length && localTimes.length) {
    const refreshLocalClock = () => {
        const now = new Date();
        const date = new Intl.DateTimeFormat('ms-MY', {
            timeZone: 'Asia/Kuala_Lumpur',
            weekday: 'long',
            day: 'numeric',
            month: 'long',
            year: 'numeric',
        }).format(now);
        const time = new Intl.DateTimeFormat('en-US', {
            timeZone: 'Asia/Kuala_Lumpur',
            hour: 'numeric',
            minute: '2-digit',
            second: '2-digit',
            hour12: true,
        }).format(now);
        localDates.forEach((element) => { element.textContent = date; });
        localTimes.forEach((element) => { element.textContent = time; });
    };
    refreshLocalClock();
    window.setInterval(refreshLocalClock, 1000);
}

const qrCanvas = document.querySelector('[data-qr-url]');
if (qrCanvas) {
    QRCode.toCanvas(qrCanvas, qrCanvas.dataset.qrUrl, { width: 280, margin: 2, errorCorrectionLevel: 'Q' });
}

const statusPage = document.querySelector('[data-status-page]');
if (statusPage) {
    initVisitorStatus(statusPage);
}

const previewViewport = document.querySelector('[data-tv-preview-viewport]');
const previewFrame = document.querySelector('[data-tv-preview-frame]');
if (previewViewport && previewFrame) {
    const resizePreview = () => {
        const scale = Math.min(0.5, previewViewport.clientWidth / 1280);
        previewFrame.style.transform = `scale(${scale})`;
        previewViewport.style.height = `${720 * scale}px`;
    };
    new ResizeObserver(resizePreview).observe(previewViewport);
    resizePreview();
}

const materialType = document.querySelector('[data-material-type]');
if (materialType) {
    const fileSection = document.querySelector('[data-material-file]');
    const fileInput = document.querySelector('#material_file');
    const bodySection = document.querySelector('[data-material-body]');
    const bodyInput = document.querySelector('#material_body');
    const durationSection = document.querySelector('[data-material-duration]');
    const mediaOptions = document.querySelector('[data-material-media-options]');
    const imageOptions = document.querySelector('[data-material-image-options]');
    const videoOptions = document.querySelector('[data-material-video-options]');
    const syncMaterialForm = () => {
        const type = materialType.value;
        const isAnnouncement = type === 'announcement';
        const isVideo = type === 'video';
        const isImage = type === 'image';
        const isPdf = type === 'pdf';
        fileSection.hidden = isAnnouncement;
        fileInput.required = !isAnnouncement;
        fileInput.accept = isVideo ? '.mp4,.webm' : isImage ? '.jpg,.jpeg,.png,.webp,.gif' : '.pdf';
        bodySection.hidden = !isAnnouncement;
        bodyInput.required = isAnnouncement;
        durationSection.hidden = false;
        if (mediaOptions) mediaOptions.hidden = !(isVideo || isImage);
        if (imageOptions) imageOptions.hidden = !isImage;
        if (videoOptions) videoOptions.hidden = !isVideo;
    };
    materialType.addEventListener('change', syncMaterialForm);
    syncMaterialForm();
}

const display = document.querySelector('[data-display]');
if (display) {
    const previewMode = display.dataset.displayPreview === 'true';
    let announcementActive = false;
    let lastCallId = null;
    let audioContext = null;
    let audioEnabled = false;
    const enableAudio = document.querySelector('[data-enable-audio]');
    const announcement = document.querySelector('[data-announcement]');
    const mediaStage = document.querySelector('[data-media-stage]');
    const mediaCaption = document.querySelector('[data-media-caption]');
    let mediaItems = [];
    let mediaFingerprint = '';
    let mediaIndex = 0;
    let mediaTimer = null;
    let currentVideo = null;
    let pdfCleanup = null;
    const countersNode = document.querySelector('[data-counters]');
    let counterFingerprint = '';
    const advanceMedia = () => {
        if (!mediaItems.length) return;
        mediaIndex = (mediaIndex + 1) % mediaItems.length;
        renderMedia();
    };
    const loadPdfJs = () => {
        return new Promise((resolve, reject) => {
            if (window.pdfjsLib) return resolve(window.pdfjsLib);
            const script = document.createElement('script');
            script.src = '/vendor/pdfjs/pdf.min.js';
            script.onload = () => {
                if (window.pdfjsLib) {
                    window.pdfjsLib.GlobalWorkerOptions.workerSrc = '/vendor/pdfjs/pdf.worker.min.js';
                    resolve(window.pdfjsLib);
                } else {
                    reject(new Error('pdf.js gagal dimuat.'));
                }
            };
            script.onerror = () => reject(new Error('pdf.js gagal dimuat.'));
            document.head.appendChild(script);
        });
    };

    const renderPdf = async (item) => {
        const wrap = document.createElement('div');
        wrap.className = 'display-pdf-wrap';
        const canvas = document.createElement('canvas');
        canvas.className = 'display-pdf-canvas';
        const hint = document.createElement('div');
        hint.className = 'display-pdf-hint';
        wrap.append(canvas, hint);
        mediaStage.append(wrap);

        let pageNum = 1;
        let flipTimer = null;
        let disposed = false;

        const renderPage = (pdfDoc, num) => {
            return pdfDoc.getPage(num).then((page) => {
                if (disposed) return;
                const stageWidth = wrap.clientWidth || 640;
                const stageHeight = wrap.clientHeight || 360;
                const viewport = page.getViewport({ scale: 1 });
                const scale = Math.min(stageWidth / viewport.width, stageHeight / viewport.height);
                const scaled = page.getViewport({ scale });
                canvas.width = scaled.width;
                canvas.height = scaled.height;
                canvas.style.width = Math.floor(scaled.width) + 'px';
                canvas.style.height = Math.floor(scaled.height) + 'px';
                return page.render({ canvasContext: canvas.getContext('2d'), viewport: scaled }).promise;
            }).catch(() => {});
        };

        pdfCleanup = () => { disposed = true; if (flipTimer) window.clearInterval(flipTimer); };

        try {
            const pdfjsLib = await loadPdfJs();
            const doc = await pdfjsLib.getDocument(item.url).promise;
            const pageCount = doc.numPages;
            await renderPage(doc, pageNum);
            hint.textContent = pageCount > 1 ? `Halaman ${pageNum} / ${pageCount}` : '';

            if (pageCount > 1 && item.duration_seconds > 0) {
                flipTimer = window.setInterval(() => {
                    if (disposed) return;
                    pageNum = pageNum >= pageCount ? 1 : pageNum + 1;
                    renderPage(doc, pageNum);
                    hint.textContent = `Halaman ${pageNum} / ${pageCount}`;
                }, item.duration_seconds * 1000);
            }
            mediaTimer = window.setTimeout(advanceMedia, item.duration_seconds * pageCount * 1000);
        } catch (e) {
            const fallback = document.createElement('p');
            fallback.className = 'muted';
            fallback.textContent = item.title;
            mediaStage.replaceChildren(fallback);
            mediaTimer = window.setTimeout(advanceMedia, item.duration_seconds * 1000);
        }
    };
    const renderMedia = () => {
        if (mediaTimer) window.clearTimeout(mediaTimer);
        mediaTimer = null;
        currentVideo = null;
        if (pdfCleanup) { pdfCleanup(); pdfCleanup = null; }
        mediaStage.replaceChildren();
        if (!mediaItems.length) {
            mediaCaption.textContent = '';
            const empty = document.createElement('p');
            empty.className = 'muted';
            empty.textContent = 'Belum ada bahan aktif. Admin boleh tambah gambar, video atau hebahan teks.';
            mediaStage.append(empty);
            return;
        }

        const item = mediaItems[mediaIndex % mediaItems.length];
        const catLabel = item.category ? ` · ${item.category}` : '';
        mediaCaption.textContent = `${item.title}${catLabel}  ·  ${mediaIndex + 1} / ${mediaItems.length}`;
        if (item.type === 'announcement') {
            const text = document.createElement('p');
            text.className = 'display-announcement-text';
            text.textContent = item.body;
            mediaStage.append(text);
            mediaTimer = window.setTimeout(advanceMedia, item.duration_seconds * 1000);
        } else if (item.type === 'image') {
            const image = document.createElement('img');
            image.src = item.url;
            image.alt = item.title;
            image.style.objectFit = item.image_fit === 'cover' ? 'cover' : 'contain';
            mediaStage.append(image);
            mediaTimer = window.setTimeout(advanceMedia, item.duration_seconds * 1000);
        } else if (item.type === 'pdf') {
            renderPdf(item);
        } else if (item.type === 'video') {
            const video = document.createElement('video');
            video.src = item.url;
            video.title = item.title;
            video.autoplay = true;
            video.controls = false;
            video.playsInline = true;
            video.loop = item.loop !== false;
            video.dataset.allowAudio = String(item.muted === false);
            video.muted = previewMode || !audioEnabled || announcementActive || item.muted !== false;
            if (video.loop) {
                mediaTimer = window.setTimeout(advanceMedia, item.duration_seconds * 1000);
            } else {
                video.addEventListener('ended', advanceMedia, { once: true });
            }
            video.addEventListener('error', advanceMedia, { once: true });
            mediaStage.append(video);
            currentVideo = video;
            video.play().catch(() => {
                video.muted = true;
                video.play().catch(() => {});
            });
        }
    };
    const refreshMedia = async (signal) => {
        const payload = await fetchJson('/display/media', { signal });
        if (!Array.isArray(payload.materials)) throw new Error('Invalid media state');
        const nextItems = payload.materials || [];
        const nextFingerprint = JSON.stringify(nextItems);
        if (nextFingerprint !== mediaFingerprint) {
            mediaFingerprint = nextFingerprint;
            mediaItems = nextItems;
            mediaIndex = 0;
            renderMedia();
        }
    };
    let currentSettings = { chime_sound: 'doorbell', voice_enabled: true, voice_engine: 'local' };
    const audioGate = createAudioGate(previewMode);
    const canPlay = audioGate.canPlay;
    const audioFeedback = document.querySelector('[data-audio-feedback]');
    const reportAudioError = () => { if (audioFeedback) audioFeedback.textContent = 'Semak audio paparan'; };
    const audioQueue = createAnnouncementQueue({ canPlay, onError: reportAudioError });
    const enqueueAudio = (job) => audioQueue.enqueue(async () => {
        announcementActive = true;
        if (currentVideo) currentVideo.muted = true;
        try { await job(); } finally {
            announcementActive = false;
            if (currentVideo) currentVideo.muted = !canPlay() || currentVideo.dataset.allowAudio !== 'true';
        }
    });
    const cloudVoice = async (event) => {
        if (!canPlay()) return;
        const controller = new AbortController();
        const deadline = window.setTimeout(() => controller.abort(), 90000);
        try {
            const data = await fetchJson('/display/voice?event_id=' + encodeURIComponent(event.id) + '&ticket=' + encodeURIComponent(event.ticket_no) + '&counter=' + encodeURIComponent(event.counter_code), { signal: controller.signal });
            if (typeof data.url !== 'string') throw new Error('Voice URL missing');
            await playAudio(data.url, { canPlay });
        } finally { window.clearTimeout(deadline); }
    };
    const spotlight = document.querySelector('[data-call-spotlight]');
    const spotlightNumber = document.querySelector('[data-spotlight-number]');
    const spotlightCounter = document.querySelector('[data-spotlight-counter]');
    const recentList = document.querySelector('[data-recent-calls-list]');
    let spotlightTimer = null;
    let recentFingerprint = '';
    const recentCalls = [];

    const renderRecentCalls = (items) => {
        if (!recentList) return;
        if (!items.length) {
            const empty = document.createElement('p');
            empty.className = 'muted display-recent-empty';
            empty.textContent = 'Belum ada panggilan hari ini.';
            recentList.replaceChildren(empty);
            return;
        }
        recentList.replaceChildren(...items.map((item, idx) => {
            const row = document.createElement('div');
            row.className = `recent-call-row${idx === 0 ? ' is-latest' : ''}`;
            const num = document.createElement('strong');
            num.className = 'recent-call-num';
            num.textContent = item.ticket_no;
            const meta = document.createElement('div');
            meta.className = 'recent-call-meta';
            const badge = document.createElement('span');
            badge.className = 'recent-call-counter';
            badge.textContent = `KAUNTER ${item.counter_code}`;
            const time = document.createElement('span');
            time.className = 'recent-call-time';
            time.textContent = item.time || '';
            meta.append(badge, time);
            row.append(num, meta);
            return row;
        }));
    };

    const showSpotlight = (event) => {
        if (!spotlight || !spotlightNumber || !spotlightCounter) return;
        spotlightNumber.textContent = event.ticket_no;
        spotlightCounter.textContent = `SILA KE KAUNTER ${event.counter_code}`;
        spotlight.hidden = false;
        spotlight.classList.remove('is-visible');
        void spotlight.offsetWidth;
        spotlight.classList.add('is-visible');
        if (spotlightTimer) window.clearTimeout(spotlightTimer);
        spotlightTimer = window.setTimeout(() => {
            spotlight.classList.remove('is-visible');
            spotlight.hidden = true;
        }, 4800);
    };

    const recordRecentCall = (event) => {
        if (!recentList) return;
        const key = `${event.ticket_no}|${event.counter_code}`;
        const existingIdx = recentCalls.findIndex((item) => `${item.ticket_no}|${item.counter_code}` === key);
        if (existingIdx !== -1) recentCalls.splice(existingIdx, 1);
        const nowTime = new Intl.DateTimeFormat('en-US', { timeZone: 'Asia/Kuala_Lumpur', hour: 'numeric', minute: '2-digit', hour12: true }).format(new Date());
        recentCalls.unshift({ ticket_no: event.ticket_no, counter_code: event.counter_code, time: nowTime });
        if (recentCalls.length > 8) recentCalls.pop();
        recentFingerprint = JSON.stringify(recentCalls);
        renderRecentCalls(recentCalls);
    };

    const sayCall = (event) => {
        announcement.textContent = 'NO SEKARANG : ' + event.ticket_no + '  ·  KAUNTER ' + event.counter_code;
        showSpotlight(event);
        recordRecentCall(event);
        const card = Array.from(countersNode.children).find((node) => node.dataset.counter === String(event.counter_code));
        if (card) { card.classList.remove('call-arrival'); void card.offsetWidth; card.classList.add('call-arrival'); }
        const settings = { ...currentSettings };
        const hasHyphen = String(event.ticket_no).includes('-');
        const rawDigits = hasHyphen ? String(event.ticket_no).split('-')[1] : String(event.ticket_no);
        const digits = (rawDigits || '').split('').map((digit) => ({ 0: 'kosong', 1: 'satu', 2: 'dua', 3: 'tiga', 4: 'empat', 5: 'lima', 6: 'enam', 7: 'tujuh', 8: 'lapan', 9: 'sembilan' })[digit] || digit).join(' ');
        const localPhrase = hasHyphen
            ? 'Nombor ' + event.counter_code + ', ' + digits + ', sila ke Kaunter ' + event.counter_code + '.'
            : 'Nombor ' + digits + ', sila ke Kaunter ' + event.counter_code + '.';
        enqueueAudio(() => announceCall({
            canPlay,
            voiceEnabled: settings.voice_enabled !== false && settings.voice_enabled !== '0',
            chime: () => settings.chime_sound === 'custom' && settings.custom_audio_url
                ? playAudio(settings.custom_audio_url, { canPlay, maxWait: 1000 })
                : settings.chime_sound === 'doorbell'
                    ? playAudio('/audio/ding-dong.mp3', { canPlay, maxWait: 1000 }).catch(() => playTones(audioContext, 'harmonic', canPlay))
                    : playTones(audioContext, settings.chime_sound, canPlay).then(() => new Promise((r) => window.setTimeout(r, 350))),
            cloud: ['ai', 'google', 'azure'].includes(settings.voice_engine) ? () => cloudVoice(event) : null,
            local: () => speakLocal(localPhrase, { canPlay }),
            onFallback: reportAudioError,
        }));
    };
    if (previewMode && enableAudio) { enableAudio.disabled = true; enableAudio.hidden = true; }
    const activateDisplayAudio = async (withFeedback = true) => {
        if (previewMode || audioEnabled) return;
        if (enableAudio) enableAudio.disabled = true;
        try {
            const AudioContextClass = window.AudioContext || window.webkitAudioContext;
            if (AudioContextClass) { audioContext ??= new AudioContextClass(); await audioContext.resume(); }
            if (audioContext && audioContext.state === 'suspended') {
                throw new Error('AudioContext suspended');
            }
            audioEnabled = audioGate.activate();
            if (currentVideo) currentVideo.play().catch(() => {});
            if (enableAudio) enableAudio.textContent = 'Audio aktif';
            if (withFeedback) {
                enqueueAudio(() => speakLocal('Audio paparan diaktifkan.', { canPlay }));
                document.documentElement.requestFullscreen?.().catch(() => {});
            }
        } catch {
            if (enableAudio) {
                enableAudio.disabled = false;
                if (withFeedback) enableAudio.textContent = 'Cuba aktifkan audio semula';
            }
        }
    };
    enableAudio?.addEventListener('click', () => activateDisplayAudio(true));
    if (!previewMode && new URLSearchParams(window.location.search).get('autostart') === '1') {
        activateDisplayAudio(false);
    }
    const connection = document.querySelector('[data-display-connection]');
    let lastSuccess = null;
    let nextMediaRefresh = 0;
    const poller = createPoller(async (signal) => {
        const state = await fetchJson('/display/state', { signal });
        if (!state.counters || Array.isArray(state.counters) || !Number.isSafeInteger(state.latest_call_id)) throw new Error('Invalid display state');
        const nextFingerprint = JSON.stringify(state.counters);
        if (nextFingerprint !== counterFingerprint) {
            countersNode.replaceChildren(...Object.entries(state.counters).map(([code, info]) => createCounterCard(code, info)));
            countersNode.setAttribute('data-count', String(Object.keys(state.counters).length));
            counterFingerprint = nextFingerprint;
        }
        if (state.settings) {
            currentSettings = state.settings;
            const tickerTrack = document.querySelector('[data-ticker-track]');
            if (tickerTrack) tickerTrack.textContent = state.settings.ticker_text || '';
            const flashBar = document.querySelector('[data-flash-bar]');
            const flashText = document.querySelector('[data-flash-text]');
            if (flashBar && flashText) {
                flashText.textContent = state.settings.flash_message || '';
                flashBar.classList.toggle('is-active', !!state.settings.flash_active && !!state.settings.flash_message);
            }
        }
        if (Array.isArray(state.recent_calls)) {
            const nextRecent = JSON.stringify(state.recent_calls);
            if (nextRecent !== recentFingerprint) {
                recentCalls.splice(0, recentCalls.length, ...state.recent_calls);
                recentFingerprint = nextRecent;
                renderRecentCalls(recentCalls);
                if (recentCalls[0] && announcement) {
                    announcement.textContent = 'NO SEKARANG : ' + recentCalls[0].ticket_no + '  ·  KAUNTER ' + recentCalls[0].counter_code;
                }
            }
        }
        if (shouldResumeCursor(lastCallId, lastSuccess)) {
            // First load / long disconnect resumes current state without replaying old calls.
            lastCallId = Math.max(lastCallId ?? 0, state.latest_call_id);
        } else {
            const calls = await fetchJson('/display/calls?after=' + lastCallId, { signal });
            if (!Array.isArray(calls.events)) throw new Error('Invalid calls');
            const consumed = consumeCalls(lastCallId, calls.events);
            lastCallId = Math.max(consumed.cursor, Number.isSafeInteger(calls.cursor) ? calls.cursor : 0);
            for (const event of consumed.events) sayCall(event);
        }
        if (mediaStage && Date.now() >= nextMediaRefresh) { await refreshMedia(signal); nextMediaRefresh = Date.now() + 5000; }
    }, { onState: (status) => {
        if (status.state === 'connected') lastSuccess = status.lastSuccess;
        if (connection) {
            connection.dataset.state = status.state;
            if (status.state === 'connected' || (status.state === 'updating' && status.lastSuccess)) {
                connection.textContent = '● LANGSUNG';
            } else if (status.state === 'connecting') {
                connection.textContent = 'MENYAMBUNG…';
            } else {
                connection.textContent = '✕ TERPUTUS';
            }
        }
    } });
    poller.start();
    window.addEventListener('online', () => poller.refresh());
    window.addEventListener('pagehide', () => poller.stop());
    window.addEventListener('pageshow', (event) => { if (event.persisted) { lastCallId = null; poller.start(); } });

}

// Admin TV ticker quick presets
document.querySelectorAll('[data-ticker-preset]').forEach((btn) => {
    btn.addEventListener('click', () => {
        const input = document.querySelector('#ticker_text');
        if (input && btn.dataset.tickerPreset) {
            input.value = btn.dataset.tickerPreset;
            input.focus();
        }
    });
});

initAdminTabs();
initCounterLive();
document.querySelector('[data-validation-feedback]')?.focus();

// Admin audio samples share a queue; display/preview pages cannot run these controls.
const initAudioTester = () => {
    if (display) return;
    const canPlay = () => !display;
    const queue = createAnnouncementQueue({
        canPlay,
        onError: (err) => alert((err && err.message) ? `Gagal memainkan audio: ${err.message}` : 'Gagal memainkan audio. Semak sambungan dan tetapan suara.'),
    });
    let context = null;
    const sample = 'Nombor A, kosong kosong satu, sila ke Kaunter A.';
    const enqueue = (button, job) => {
        if (button.disabled) return;
        button.disabled = true;
        if (!queue.enqueue(async () => { try { await job(); } finally { button.disabled = false; } })) button.disabled = false;
    };
    const chime = async () => {
        const mode = document.querySelector('#chime_sound')?.value || 'doorbell';
        if (mode === 'doorbell') {
            return playAudio('/audio/ding-dong.mp3', { canPlay, maxWait: 1000 });
        }
        if (mode === 'custom') {
            const url = document.querySelector('[data-test-custom-audio]')?.dataset.audioUrl;
            if (!url) throw new Error('Custom chime missing');
            return playAudio(url, { canPlay, maxWait: 1000 });
        }
        if (mode === 'mute') return;
        const AudioCtx = window.AudioContext || window.webkitAudioContext;
        if (!context && AudioCtx) context = new AudioCtx();
        if (!context) throw new Error('Chime unavailable');
        if (context.state === 'suspended') await context.resume();
        return playTones(context, mode, canPlay);
    };
    const local = (text = sample) => speakLocal(text, { canPlay });
    const cloud = async (text) => {
        const controller = new AbortController();
        const timeout = window.setTimeout(() => controller.abort(), 90000);
        try {
            const response = await fetch('/display/voice/text', {
                method: 'POST', signal: controller.signal,
                headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content || '' },
                body: JSON.stringify({ text }),
            });
            if (!response.ok) {
                const errData = await response.json().catch(() => ({}));
                throw new Error(errData.message || `Pelayan suara AI tidak tersedia (HTTP ${response.status}).`);
            }
            const data = await response.json();
            if (typeof data.url !== 'string') throw new Error('Respons URL suara tidak sah.');
            await playAudio(data.url, { canPlay });
        } finally { window.clearTimeout(timeout); }
    };
    document.querySelectorAll('[data-test-chime]').forEach((button) => button.addEventListener('click', () => enqueue(button, chime)));
    document.querySelectorAll('[data-test-custom-audio]').forEach((button) => button.addEventListener('click', () => enqueue(button, () => playAudio(button.dataset.audioUrl, { canPlay }))));
    document.querySelectorAll('[data-test-voice]').forEach((button) => button.addEventListener('click', () => enqueue(button, () => local())));
    document.querySelectorAll('[data-test-full-call]').forEach((button) => button.addEventListener('click', () => {
        const engine = document.querySelector('[data-voice-engine]')?.value || 'local';
        enqueue(button, () => announceCall({
            canPlay, chime, local,
            cloud: engine === 'local' ? null : () => cloud(sample),
            voiceEnabled: document.querySelector('#voice_enabled')?.value !== '0',
            onFallback: () => {},
        }));
    }));
    document.querySelectorAll('[data-test-ai-voice], [data-test-script]').forEach((button) => button.addEventListener('click', () => {
        const engine = document.querySelector('[data-voice-engine]')?.value || 'local';
        const text = button.dataset.testScript || sample;
        enqueue(button, () => engine === 'local' ? local(text) : cloud(text));
    }));
};
initAudioTester();

// Copy script to clipboard
document.querySelectorAll('[data-copy-script]').forEach((btn) => {
    btn.addEventListener('click', async () => {
        const text = btn.dataset.copyScript;
        try {
            await navigator.clipboard.writeText(text);
            btn.textContent = 'Disalin!';
            window.setTimeout(() => { btn.textContent = 'Salin'; }, 1500);
        } catch (e) {
            window.prompt('Salin ayat ini:', text);
        }
    });
});

// Toggle voice ID field based on engine selection
document.querySelectorAll('[data-voice-engine]').forEach((select) => {
    const toggle = () => {
        const idField = document.querySelector('[data-voice-id-field]');
        const googleField = document.querySelector('[data-google-voice-field]');
        const azureField = document.querySelector('[data-azure-voice-field]');
        if (idField) idField.hidden = select.value !== 'ai';
        if (googleField) googleField.hidden = select.value !== 'google';
        if (azureField) azureField.hidden = select.value !== 'azure';
    };
    select.addEventListener('change', toggle);
    toggle();
});

// Interactive Admin Infographic Analytics (#counter-stats)
const initAdminAnalytics = () => {
    const studio = document.querySelector('[data-analytics-studio]');
    if (!studio) return;

    const apiUrl = studio.dataset.analyticsUrl;
    const reportUrl = studio.dataset.reportUrl;
    const form = studio.querySelector('[data-analytics-form]');
    const fromInput = studio.querySelector('[data-analytics-from]');
    const toInput = studio.querySelector('[data-analytics-to]');
    const counterInput = studio.querySelector('[data-analytics-counter]');
    const pdfLink = studio.querySelector('[data-report-pdf-link]');
    const statusEl = studio.querySelector('[data-analytics-status]');

    const esc = (v) => String(v ?? '').replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
    const pad2 = (n) => String(n).padStart(2, '0');
    const toIsoDate = (d) => `${d.getFullYear()}-${pad2(d.getMonth() + 1)}-${pad2(d.getDate())}`;

    const setKpi = (key, text) => {
        const el = studio.querySelector(`[data-an-kpi="${key}"]`);
        if (el) el.textContent = text;
    };

    const syncPdfLink = () => {
        if (!pdfLink || !reportUrl) return;
        const params = new URLSearchParams();
        if (fromInput?.value) params.set('from', fromInput.value);
        if (toInput?.value) params.set('to', toInput.value);
        if (counterInput?.value) params.set('counter', counterInput.value);
        pdfLink.href = `${reportUrl}?${params.toString()}`;
    };

    const renderDonut = (statuses, total) => {
        const wrap = studio.querySelector('[data-an-donut]');
        const legend = studio.querySelector('[data-an-donut-legend]');
        const totalBadge = studio.querySelector('[data-an-donut-total]');
        if (totalBadge) totalBadge.textContent = `${total} tiket`;
        if (!wrap || !legend) return;

        const r = 60;
        const cx = 80;
        const cy = 80;
        const circ = 2 * Math.PI * r;
        let offset = 0;

        const segments = total > 0
            ? statuses.filter((s) => s.count > 0).map((s) => {
                const len = (s.count / total) * circ;
                const pct = ((s.count / total) * 100).toFixed(1);
                const seg = `<circle cx="${cx}" cy="${cy}" r="${r}" fill="none" stroke="${esc(s.color)}" stroke-width="22" stroke-dasharray="${len.toFixed(2)} ${(circ - len).toFixed(2)}" stroke-dashoffset="${(-offset).toFixed(2)}" transform="rotate(-90 ${cx} ${cy})"><title>${esc(s.label)}: ${s.count} (${pct}%)</title></circle>`;
                offset += len;
                return seg;
            }).join('')
            : '';

        wrap.innerHTML = `<svg viewBox="0 0 160 160" width="160" height="160" role="img" aria-label="Carta pai status giliran">
            <circle cx="${cx}" cy="${cy}" r="${r}" fill="none" stroke="#e2e8f0" stroke-width="22"></circle>
            ${segments}
            <text x="${cx}" y="76" text-anchor="middle" font-size="24" font-weight="800" fill="#0f172a">${total}</text>
            <text x="${cx}" y="95" text-anchor="middle" font-size="11" font-weight="600" fill="#64748b">TIKET</text>
        </svg>`;

        legend.innerHTML = statuses.map((s) => {
            const pct = total > 0 ? ((s.count / total) * 100).toFixed(1) : '0.0';
            return `<li>
                <span class="legend-dot" style="background:${esc(s.color)}"></span>
                <span class="legend-label">${esc(s.label)}</span>
                <strong class="tabular-num">${s.count}</strong>
                <span class="muted tabular-num">(${pct}%)</span>
            </li>`;
        }).join('');
    };

    const renderHourly = (hourly, peakHour, peakCount) => {
        const wrap = studio.querySelector('[data-an-hourly]');
        const peakBadge = studio.querySelector('[data-an-hourly-peak]');
        if (peakBadge) peakBadge.textContent = peakCount > 0 ? `Puncak: ${peakHour} (${peakCount})` : 'Puncak: —';
        if (!wrap) return;

        const maxVal = Math.max(1, ...hourly.map((h) => h.count));
        const w = 440;
        const h = 185;
        const padL = 24;
        const padB = 28;
        const padT = 22;
        const chartH = h - padB - padT;
        const slotW = (w - padL - 12) / Math.max(1, hourly.length);
        const barW = Math.max(14, slotW * 0.58);

        const bars = hourly.map((item, idx) => {
            const bh = item.count > 0 ? Math.max(4, (item.count / maxVal) * chartH) : 2;
            const x = padL + idx * slotW + (slotW - barW) / 2;
            const y = padT + (chartH - bh);
            const isPeak = item.count > 0 && item.count === peakCount;
            const fill = isPeak ? '#0f4c81' : (item.count > 0 ? '#38bdf8' : '#e2e8f0');
            return `<g>
                <rect x="${x.toFixed(1)}" y="${y.toFixed(1)}" width="${barW.toFixed(1)}" height="${bh.toFixed(1)}" rx="5" fill="${fill}">
                    <title>${esc(item.label)}: ${item.count} tiket</title>
                </rect>
                ${item.count > 0 ? `<text x="${(x + barW / 2).toFixed(1)}" y="${(y - 5).toFixed(1)}" text-anchor="middle" font-size="11" font-weight="700" fill="#0f172a">${item.count}</text>` : ''}
                <text x="${(x + barW / 2).toFixed(1)}" y="${h - 8}" text-anchor="middle" font-size="10" font-weight="600" fill="#64748b">${esc(item.label.slice(0, 2))}</text>
            </g>`;
        }).join('');

        wrap.innerHTML = `<svg viewBox="0 0 ${w} ${h}" width="100%" height="185" role="img" aria-label="Graf bar beban giliran mengikut jam">
            <line x1="${padL}" y1="${padT + chartH}" x2="${w - 8}" y2="${padT + chartH}" stroke="#cbd5e1" stroke-width="1"></line>
            ${bars}
        </svg>`;
    };

    const renderCounters = (counters) => {
        const el = studio.querySelector('[data-an-counters]');
        if (!el) return;
        if (!counters.length) {
            el.innerHTML = '<p class="muted field-help">Tiada data kaunter dalam julat tarikh dipilih.</p>';
            return;
        }
        const maxTotal = Math.max(1, ...counters.map((c) => c.total));
        el.innerHTML = counters.map((c) => {
            const width = Math.round((c.total / maxTotal) * 100);
            const waitText = c.avg_wait !== null ? `${c.avg_wait} min` : '—';
            return `<div class="progress-item">
                <div class="progress-meta">
                    <span><strong>Kaunter ${esc(c.code)}</strong> · ${esc(c.name)}</span>
                    <span class="tabular-num"><strong>${c.total}</strong> tiket · ${c.completion_rate}% selesai · tunggu ${waitText}</span>
                </div>
                <div class="progress-track">
                    <div class="progress-fill" style="width:${width}%;background:${esc(c.color || '#0f4c81')}"></div>
                </div>
            </div>`;
        }).join('');
    };

    const renderServices = (services) => {
        const el = studio.querySelector('[data-an-services]');
        if (!el) return;
        if (!services.length) {
            el.innerHTML = '<p class="muted field-help">Tiada rekod urusan dalam julat tarikh dipilih.</p>';
            return;
        }
        const palette = ['#0f4c81', '#0d9488', '#4f46e5', '#d97706', '#e11d48', '#0284c7'];
        el.innerHTML = services.map((s, idx) => {
            const color = palette[idx % palette.length];
            return `<div class="progress-item">
                <div class="progress-meta">
                    <span><strong>${esc(s.service)}</strong></span>
                    <span class="tabular-num"><strong>${s.total}</strong> tiket (${s.share}%) · ${s.completed} selesai</span>
                </div>
                <div class="progress-track">
                    <div class="progress-fill" style="width:${Math.max(2, Math.round(s.share))}%;background:${color}"></div>
                </div>
            </div>`;
        }).join('');
    };

    const loadAnalytics = async () => {
        syncPdfLink();
        if (!apiUrl) return;
        if (statusEl) statusEl.textContent = 'Memuatkan analisis...';
        try {
            const params = new URLSearchParams();
            if (fromInput?.value) params.set('from', fromInput.value);
            if (toInput?.value) params.set('to', toInput.value);
            if (counterInput?.value) params.set('counter', counterInput.value);
            const res = await fetch(`${apiUrl}?${params.toString()}`, {
                headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
            });
            if (!res.ok) throw new Error(`HTTP ${res.status}`);
            const data = await res.json();
            const s = data.summary || {};

            setKpi('total', String(s.total ?? 0));
            setKpi('period', data.filters?.from === data.filters?.to ? (data.filters?.from || 'Hari ini') : `${data.filters?.from} → ${data.filters?.to}`);
            setKpi('completion_rate', `${s.completion_rate ?? 0}%`);
            setKpi('completed_sub', `${s.completed ?? 0} selesai · ${s.skipped ?? 0} langkau`);
            setKpi('avg_wait', s.avg_wait !== null && s.avg_wait !== undefined ? `${s.avg_wait} min` : '—');
            setKpi('avg_service', `Servis: ${s.avg_service !== null && s.avg_service !== undefined ? `${s.avg_service} min` : '—'}`);
            setKpi('peak_hour', s.peak_hour || '—');
            setKpi('peak_count', `${s.peak_count ?? 0} tiket`);

            renderDonut(data.statuses || [], s.total ?? 0);
            renderHourly(data.hourly || [], s.peak_hour, s.peak_count ?? 0);
            renderCounters(data.counters || []);
            renderServices(data.services || []);
            if (statusEl) statusEl.textContent = `Dikemas kini · ${s.total ?? 0} rekod dianalisis`;
        } catch (err) {
            if (statusEl) statusEl.textContent = 'Gagal memuatkan analisis. Sila cuba lagi.';
        }
    };

    form?.addEventListener('submit', (e) => {
        e.preventDefault();
        loadAnalytics();
    });
    counterInput?.addEventListener('change', loadAnalytics);

    studio.querySelectorAll('[data-analytics-preset]').forEach((btn) => {
        btn.addEventListener('click', () => {
            const now = new Date();
            const todayStr = toIsoDate(now);
            const mode = btn.dataset.analyticsPreset;
            if (mode === 'today') {
                if (fromInput) fromInput.value = todayStr;
                if (toInput) toInput.value = todayStr;
            } else if (mode === '7d') {
                const start = new Date(now);
                start.setDate(now.getDate() - 6);
                if (fromInput) fromInput.value = toIsoDate(start);
                if (toInput) toInput.value = todayStr;
            } else if (mode === 'month') {
                const start = new Date(now.getFullYear(), now.getMonth(), 1);
                if (fromInput) fromInput.value = toIsoDate(start);
                if (toInput) toInput.value = todayStr;
            }
            loadAnalytics();
        });
    });

    loadAnalytics();
};
initAdminAnalytics();
