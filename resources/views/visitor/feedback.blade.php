@extends('layouts.app')
@section('title', 'Penilaian Perkhidmatan — 1Stop QMS')
@section('shell-class', 'narrow')
@section('content')
@php
    $submittedScore = session('feedback_submitted');
    $quickTags = $surveySettings['quick_tags'] ?? \App\Models\TicketFeedback::defaultTags();
    $oldTags = is_array(old('tags')) ? old('tags') : [];
@endphp
<div class="card ticket-pass stack">
    <div class="ticket-pass-head">
        <div class="eyebrow text-info">Penilaian Kepuasan Pelanggan · {{ config('qms.org_short_name') }}</div>
        <h1 class="section-heading" style="font-size:1.5rem;margin-top:4px">
            @if($selectedCounter)
                Kaunter {{ $selectedCounter->code }} — {{ $selectedCounter->name }}
            @else
                Nilai Perkhidmatan Kaunter Kami
            @endif
        </h1>
        @if($selectedCounter?->staff_name)
            <p class="muted field-help">👤 Pegawai Bertugas: <strong>{{ $selectedCounter->staff_name }}</strong></p>
        @endif
    </div>

    @if($submittedScore)
        <div class="feedback-done">
            <div class="feedback-done-emoji" aria-hidden="true">{{ $scale[(int) $submittedScore]['emoji'] ?? '😍' }}</div>
            <strong>Terima kasih atas maklum balas anda!</strong>
            <p class="muted">Penilaian anda ({{ $submittedScore }}/5 · {{ $scale[(int) $submittedScore]['label'] ?? '' }}) sangat dihargai untuk menambah baik mutu perkhidmatan {{ config('qms.org_name') }}.</p>
            <div style="margin-top:12px">
                <a class="button secondary btn-sm" href="{{ $selectedCounter ? route('feedback.show', $selectedCounter->code) : route('feedback.show') }}">Beri Penilaian Lain</a>
            </div>
        </div>
    @elseif(! ($isEnabled ?? true))
        <div class="feedback-done">
            <div class="feedback-done-emoji" aria-hidden="true">⏸️</div>
            <strong>Penilaian Ditutup Buat Sementara</strong>
            <p class="muted">Saluran penilaian meja kaunter sedang ditutup oleh pentadbir buat masa ini. Terima kasih kerana mengunjungi {{ config('qms.org_name') }}.</p>
        </div>
    @elseif(! ($isOpen ?? true))
        <div class="feedback-done">
            <div class="feedback-done-emoji" aria-hidden="true">🕒</div>
            <strong>Di Luar Waktu Operasi Pejabat</strong>
            <p class="muted">Penilaian kaunter hanya dibuka pada hari bekerja ({{ $operatingWindowText ?? 'Isnin – Jumaat, 7:30 PG – 5:30 PTG' }}). Terima kasih kerana mengunjungi {{ config('qms.org_name') }}.</p>
        </div>
    @else
        <form class="stack" method="post" action="{{ route('feedback.store') }}">
            @csrf
            <input type="hidden" name="_ft" value="{{ $formToken ?? '' }}">
            <div class="hp-field" aria-hidden="true">
                <label for="feedback_website">Website</label>
                <input id="feedback_website" name="website" type="text" tabindex="-1" autocomplete="off">
            </div>
            @if($selectedCounter)
                <input type="hidden" name="counter_code" value="{{ $selectedCounter->code }}">
            @else
                <div>
                    <label for="feedback_counter">Pilih Kaunter yang Dikunjungi <span class="req">*</span></label>
                    <select id="feedback_counter" name="counter_code" required>
                        @foreach($counters as $c)
                            <option value="{{ $c->code }}" @selected(old('counter_code') === $c->code)>Kaunter {{ $c->code }} — {{ $c->name }}</option>
                        @endforeach
                    </select>
                </div>
            @endif

            <div>
                <label class="feedback-prompt-label">{{ $surveySettings['prompt_title'] ?? 'Bagaimanakah tahap kepuasan anda terhadap layanan kami?' }} <span class="req">*</span></label>
                <div class="emoji-scale" role="radiogroup" aria-label="Skala penilaian 1 hingga 5">
                    @foreach($scale as $score => $item)
                        <label class="emoji-option">
                            <input type="radio" name="rating" value="{{ $score }}" @checked((int) old('rating') === $score) required>
                            <span class="emoji-face" aria-hidden="true">{{ $item['emoji'] }}</span>
                            <span class="emoji-score">{{ $score }}</span>
                            <span class="emoji-label">{{ $item['label'] }}</span>
                        </label>
                    @endforeach
                </div>
            </div>

            @if(count($quickTags) > 0)
                <div>
                    <div class="muted field-help" style="margin-bottom:6px">Pilih sebab pantas (pilihan — sentuh 1 atau lebih):</div>
                    <div class="feedback-quick-tags">
                        @foreach($quickTags as $tag)
                            <label class="feedback-tag-option">
                                <input type="checkbox" name="tags[]" value="{{ $tag }}" @checked(in_array($tag, $oldTags, true))>
                                <span>{{ $tag }}</span>
                            </label>
                        @endforeach
                    </div>
                </div>
            @endif

            <div>
                <label for="feedback_comment">Ulasan / Cadangan (pilihan)</label>
                <textarea id="feedback_comment" name="comment" rows="2" maxlength="300" placeholder="cth: Urusan cepat, staf mesra dan membantu">{{ old('comment') }}</textarea>
            </div>

            <button type="submit" class="button wide">Hantar Penilaian</button>
        </form>
    @endif
</div>
@endsection
