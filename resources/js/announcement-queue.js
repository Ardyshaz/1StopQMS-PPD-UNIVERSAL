export function createAudioGate(preview) {
    let active = false;
    return {
        canPlay: () => active && !preview,
        activate() { if (preview) return false; active = true; return true; },
    };
}

export function createAnnouncementQueue({ canPlay, onError = () => {}, maxPending = 100 }) {
    const pending = [];
    let running = null;
    const drain = async () => {
        while (pending.length) {
            const job = pending.shift();
            if (!canPlay()) continue;
            try { await job(); } catch (error) { onError(error); }
        }
        running = null;
    };
    return {
        enqueue(job) {
            if (!canPlay() || pending.length >= maxPending) return false;
            pending.push(job);
            if (!running) running = Promise.resolve().then(drain);
            return true;
        },
        async idle() { while (running) await running; },
    };
}

export function playAudio(url, { canPlay, AudioClass = globalThis.Audio, timeout = 120000, maxWait = null, timers = globalThis }) {
    if (!canPlay()) return Promise.resolve();
    return new Promise((resolve, reject) => {
        const audio = new AudioClass(url);
        let settled = false;
        let waitTimer = null;
        const finish = (error) => {
            if (settled) return;
            settled = true;
            timers.clearTimeout(deadline);
            if (waitTimer !== null) timers.clearTimeout(waitTimer);
            audio.onended = audio.onerror = null;
            if (error) { audio.pause(); reject(error); } else resolve();
        };
        const deadline = timers.setTimeout(() => finish(new Error('Audio timed out')), timeout);
        if (maxWait !== null && maxWait > 0) {
            waitTimer = timers.setTimeout(() => finish(), maxWait);
        }
        audio.onended = () => finish();
        audio.onerror = () => finish(new Error('Audio unavailable'));
        try { Promise.resolve(audio.play()).catch(finish); } catch (error) { finish(error); }
    });
}

export function playTones(context, mode, canPlay, timers = globalThis) {
    if (!canPlay() || !context || mode === 'mute') return Promise.resolve();
    const tones = mode === 'single' ? [[880, 0, 0.35]] : [[587.33, 0, 0.30], [880, 0.16, 0.45]];
    return Promise.all(tones.map(([frequency, offset, duration]) => new Promise((resolve, reject) => {
        const oscillator = context.createOscillator();
        const gain = context.createGain();
        oscillator.type = 'sine';
        oscillator.frequency.setValueAtTime(frequency, context.currentTime + offset);
        gain.gain.setValueAtTime(0.18, context.currentTime + offset);
        gain.gain.exponentialRampToValueAtTime(0.001, context.currentTime + offset + duration);
        oscillator.connect(gain);
        gain.connect(context.destination);
        let settled = false;
        const finish = (error) => {
            if (settled) return;
            settled = true;
            timers.clearTimeout(deadline);
            oscillator.onended = null;
            oscillator.disconnect();
            gain.disconnect();
            if (error) reject(error); else resolve();
        };
        const deadline = timers.setTimeout(() => {
            try { oscillator.stop(); } catch { /* Already stopped. */ }
            finish(new Error('Chime timed out'));
        }, 5000);
        oscillator.onended = () => finish();
        oscillator.start(context.currentTime + offset);
        oscillator.stop(context.currentTime + offset + duration);
    })));
}

function pickBestMalayVoice(speech) {
    if (typeof speech?.getVoices !== 'function') return null;
    const voices = speech.getVoices() || [];
    if (!voices.length) return null;
    const score = (v) => {
        const lang = String(v.lang || '').toLowerCase();
        const name = String(v.name || '').toLowerCase();
        let s = 0;
        if (lang === 'ms-my' || lang === 'ms_my') s += 100;
        else if (lang.startsWith('ms')) s += 80;
        else if (lang.startsWith('id')) s += 40;
        else return -1;
        if (name.includes('yasmin')) s += 50;
        else if (name.includes('osman')) s += 45;
        if (name.includes('natural') || name.includes('neural')) s += 40;
        if (name.includes('online') || name.includes('google')) s += 30;
        return s;
    };
    let best = null;
    let bestScore = -1;
    for (const v of voices) {
        const s = score(v);
        if (s > bestScore) { bestScore = s; best = v; }
    }
    return best;
}

export function speakLocal(text, { canPlay, speech = globalThis.speechSynthesis, Utterance = globalThis.SpeechSynthesisUtterance, timers = globalThis }) {
    if (!canPlay()) return Promise.resolve();
    if (!speech || !Utterance) return Promise.reject(new Error('Local speech unavailable'));
    return new Promise((resolve, reject) => {
        const utterance = new Utterance(text);
        utterance.lang = 'ms-MY';
        utterance.rate = 0.94;
        const bestVoice = pickBestMalayVoice(speech);
        if (bestVoice) utterance.voice = bestVoice;
        let settled = false;
        const finish = (error) => {
            if (settled) return;
            settled = true;
            timers.clearTimeout(deadline);
            utterance.onend = utterance.onerror = null;
            if (error) reject(error); else resolve();
        };
        const deadline = timers.setTimeout(() => {
            // Only cancel a stuck owned utterance. Valid queued jobs have not started.
            speech.cancel();
            finish(new Error('Speech timed out'));
        }, 120000);
        utterance.onend = () => finish();
        utterance.onerror = () => finish(new Error('Speech failed'));
        try { speech.speak(utterance); } catch (error) { finish(error); }
    });
}

export async function announceCall({ chime, cloud, local, voiceEnabled, canPlay, onFallback = () => {} }) {
    if (!canPlay()) return;
    try { await chime(); } catch (error) { onFallback(error); }
    if (!canPlay() || !voiceEnabled) return;
    if (cloud) {
        try { await cloud(); return; } catch (error) { onFallback(error); }
    }
    if (canPlay()) await local();
}
