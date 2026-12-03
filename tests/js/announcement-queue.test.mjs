import test from 'node:test';
import assert from 'node:assert/strict';
import { announceCall, createAudioGate, createAnnouncementQueue, playAudio, playTones, speakLocal } from '../../resources/js/announcement-queue.js';

const flush = async () => { for (let i = 0; i < 8; i++) await Promise.resolve(); };
const deferred = () => { let resolve; const promise = new Promise((done) => { resolve = done; }); return { promise, resolve }; };
class Timers {
    jobs = new Map(); id = 0;
    setTimeout = (fn, delay) => { const id = ++this.id; this.jobs.set(id, { fn, delay }); return id; };
    clearTimeout = (id) => this.jobs.delete(id);
    fire() { for (const [id, job] of [...this.jobs]) { this.jobs.delete(id); job.fn(); } }
}

test('simultaneous A/B calls wait for long chime and speech completion', async () => {
    const log = [], chime = deferred(), speech = deferred();
    const queue = createAnnouncementQueue({ canPlay: () => true });
    for (const counter of ['A', 'B']) queue.enqueue(() => announceCall({
        canPlay: () => true, voiceEnabled: true,
        chime: async () => { log.push(counter + ':chime'); if (counter === 'A') await chime.promise; },
        local: async () => { log.push(counter + ':speech'); if (counter === 'A') await speech.promise; },
    }));
    await flush(); assert.deepEqual(log, ['A:chime']);
    chime.resolve(); await flush(); assert.deepEqual(log, ['A:chime', 'A:speech']);
    speech.resolve(); await queue.idle(); assert.deepEqual(log, ['A:chime', 'A:speech', 'B:chime', 'B:speech']);
});

test('failed provider falls back and queue continues after failed audio', async () => {
    const log = [];
    const queue = createAnnouncementQueue({ canPlay: () => true, onError: () => log.push('error') });
    queue.enqueue(() => announceCall({ canPlay: () => true, voiceEnabled: true, chime: async () => log.push('chime'), cloud: async () => { throw Error('provider'); }, local: async () => log.push('local'), onFallback: () => log.push('fallback') }));
    queue.enqueue(async () => { throw Error('audio'); }); queue.enqueue(async () => log.push('next'));
    await queue.idle(); assert.deepEqual(log, ['chime', 'fallback', 'local', 'error', 'next']);
});

test('preview and inactive audio gates cannot create audio or speak, even when invoked directly', async () => {
    const forbidden = () => { throw Error('Audio created while silent'); };
    const preview = createAudioGate(true), real = createAudioGate(false);
    assert.equal(preview.activate(), false);
    for (const { canPlay } of [preview, real]) {
        const queue = createAnnouncementQueue({ canPlay });
        assert.equal(queue.enqueue(forbidden), false);
        await playAudio('/voice', { canPlay, AudioClass: forbidden });
        await playTones({ createOscillator: forbidden }, 'harmonic', canPlay);
        await speakLocal('text', { canPlay, speech: { speak: forbidden }, Utterance: forbidden });
        await announceCall({ canPlay, voiceEnabled: true, chime: forbidden, cloud: forbidden, local: forbidden });
    }
    assert.equal(real.activate(), true);
    assert.equal(real.canPlay(), true);
    assert.equal(preview.canPlay(), false);
});

test('activation accepts only subsequent jobs and permission changes suppress pending jobs', async () => {
    let active = false; const log = [], first = deferred();
    const queue = createAnnouncementQueue({ canPlay: () => active });
    assert.equal(queue.enqueue(async () => log.push('old')), false);
    active = true; queue.enqueue(async () => { log.push('first'); await first.promise; }); queue.enqueue(async () => log.push('pending'));
    await flush(); active = false; first.resolve(); await queue.idle(); assert.deepEqual(log, ['first']);
});

test('audio promise waits for ended, pauses on failure and has a bounded timeout', async () => {
    const timers = new Timers(); let audio;
    class Audio { constructor() { audio = this; } play() { return Promise.resolve(); } pause() { this.paused = true; } }
    let ended = false; const playing = playAudio('/chime', { canPlay: () => true, AudioClass: Audio, timers }).then(() => { ended = true; });
    await flush(); assert.equal(ended, false); audio.onended(); await playing; assert.equal(timers.jobs.size, 0);
    const timed = playAudio('/speech', { canPlay: () => true, AudioClass: Audio, timers });
    const rejection = assert.rejects(timed, /timed out/); timers.fire(); await rejection; assert.equal(audio.paused, true);
    class Broken extends Audio { play() { return Promise.reject(Error('blocked')); } }
    await assert.rejects(playAudio('/speech', { canPlay: () => true, AudioClass: Broken, timers }), /blocked/); assert.equal(audio.paused, true);
});

test('local speech waits for end and does not cancel valid queued utterances', async () => {
    const timers = new Timers(); let spoken, cancelled = 0;
    class Utterance { constructor(text) { this.text = text; } }
    const speech = { speak: (utterance) => { spoken = utterance; }, cancel: () => cancelled++ };
    const playing = speakLocal('Nombor A', { canPlay: () => true, speech, Utterance, timers });
    assert.equal(spoken.lang, 'ms-MY'); assert.equal(cancelled, 0); spoken.onend(); await playing;
    assert.equal(cancelled, 0); assert.equal(timers.jobs.size, 0);
    const stuck = speakLocal('Stuck', { canPlay: () => true, speech, Utterance, timers });
    const rejection = assert.rejects(stuck, /timed out/); timers.fire(); await rejection; assert.equal(cancelled, 1);
});

test('tones wait for all oscillators and suspended chimes cannot stall the queue', async () => {
    const timers = new Timers(), oscillators = [];
    const context = { currentTime: 0, destination: {}, createGain: () => ({ gain: { setValueAtTime() {}, exponentialRampToValueAtTime() {} }, connect() {}, disconnect() {} }), createOscillator: () => {
        const oscillator = { frequency: { setValueAtTime() {} }, connect() {}, disconnect() {}, start() {}, stop() {} }; oscillators.push(oscillator); return oscillator;
    } };
    let finished = false; const tones = playTones(context, 'harmonic', () => true, timers).then(() => { finished = true; });
    oscillators[0].onended(); await flush(); assert.equal(finished, false);
    oscillators[1].onended(); await tones; assert.equal(timers.jobs.size, 0);
    const suspended = playTones(context, 'single', () => true, timers); const rejection = assert.rejects(suspended, /Chime timed out/); timers.fire(); await rejection;
});
