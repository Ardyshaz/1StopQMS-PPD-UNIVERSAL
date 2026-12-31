@extends('layouts.app')
@section('title', 'Status '.$ticket->ticket_no.' — 1Stop QMS')
@section('shell-class', 'narrow')
@section('content')
@php
    $statusClass = match($ticket->status) {
        'CALLED' => 'badge-warning',
        'SERVING' => 'badge-info',
        'COMPLETED' => 'badge-success',
        'SKIPPED' => 'badge-neutral',
        'CANCELLED' => 'badge-danger',
        default => 'badge-info',
    };
    $isTerminal = in_array($ticket->status, ['COMPLETED', 'SKIPPED', 'CANCELLED'], true);
    $ticketSurveyEnabled = ($surveySettings['ticket_enabled'] ?? true);
    $canRate = $ticketSurveyEnabled && in_array($ticket->status, ['CALLED', 'SERVING', 'COMPLETED'], true);
    $ratedScore = $feedback?->rating ?? session('feedback_submitted');
    $quickTags = $surveySettings['quick_tags'] ?? \App\Models\TicketFeedback::defaultTags();
@endphp
<div class="card ticket-pass stack" data-status-page data-ticket-status="{{ $ticket->status }}" data-state-url="{{ route('queue.state', $token) }}">
    <div data-status-called @if($ticket->status !== 'CALLED') hidden @endif class="ticket-called-banner" role="alert">
        NOMBOR ANDA DIPANGGIL — SILA KE KAUNTER {{ $ticket->counter_code }}
    </div>

    <div class="ticket-pass-head">
        <div class="eyebrow">Nombor Anda</div>
        <div class="big-number">{{ $ticket->ticket_no }}</div>
        <p class="ticket-pass-meta">{{ $ticket->service_type }} · <strong>Kaunter {{ $ticket->counter_code }}</strong></p>
        <div>
            <span data-ticket-state class="badge {{ $statusClass }}">
                @if($ticket->status === 'WAITING') Menunggu
                @elseif($ticket->status === 'CALLED') Dipanggil
                @elseif($ticket->status === 'SERVING') Sedang Dilayan
                @elseif($ticket->status === 'COMPLETED') Selesai
                @elseif($ticket->status === 'SKIPPED') Dilangkau
                @elseif($ticket->status === 'CANCELLED') Dibatalkan
                @else {{ $ticket->status }} @endif
            </span>
        </div>
    </div>

    <p data-status-carry @if($ticket->business_date >= $ticket->queue_date) hidden @endif class="notice">
        Giliran asal {{ $ticket->business_date }} dibawa ke {{ $ticket->queue_date }} tanpa menukar nombor atau status perkhidmatan.
    </p>

    <div class="ticket-divider" aria-hidden="true"></div>

    <div class="stack" data-status-live-section @if($isTerminal) hidden @endif>
        <div class="grid2 ticket-metrics">
            <div class="ticket-metric-tile">
                <div class="eyebrow">Sedang dilayan</div>
                <strong class="ticket-metric-val" data-status-current>{{ $current?->ticket_no ?? '—' }}</strong>
            </div>
            <div class="ticket-metric-tile">
                <div class="eyebrow">Di hadapan anda</div>
                <strong class="ticket-metric-val" data-status-ahead>{{ $ahead }}</strong>
            </div>
        </div>

        <div class="ticket-info-strip">
            <p class="ticket-counter-line">Status kaunter: <strong data-status-counter>{{ $counterStatus }}</strong></p>
            <p class="ticket-estimate" data-status-estimate>@if($ticket->status === 'WAITING')@if($estimate['range'] !== null) Anggaran menunggu: {{ $estimate['range'][0] }}–{{ $estimate['range'][1] }} minit. Anggaran boleh berubah. @else {{ $estimate['reason'] }} @endif @endif</p>
        </div>

        <div class="row row-tight ticket-actions-row">
            <button type="button" class="button secondary btn-sm" data-alert-toggle aria-pressed="false">🔔 Aktifkan Bunyi &amp; Getar</button>
            <button type="button" class="button secondary btn-sm" data-copy-link="{{ route('queue.status', $token) }}">Salin Pautan</button>
        </div>
    </div>

    <div class="feedback-locked-hint" data-feedback-locked @unless($ticketSurveyEnabled && $ticket->status === 'WAITING' && !$ratedScore) hidden @endunless>
        <span aria-hidden="true">🔒</span>
        <span>Penilaian perkhidmatan (1 – 5 emoji) akan dibuka secara automatik sebaik giliran anda dipanggil atau selesai dilayan.</span>
    </div>

    {{-- 1-5 Emoji Customer Satisfaction Rating (unlocked once CALLED / SERVING / COMPLETED) --}}
    @if($ticketSurveyEnabled || $ratedScore)
    <section class="feedback-card stack-sm" data-feedback-card @unless($canRate || $ratedScore) hidden @endunless>
        @if($ratedScore)
            <div class="feedback-done">
                <div class="feedback-done-emoji" aria-hidden="true">{{ $scale[(int) $ratedScore]['emoji'] ?? '😍' }}</div>
                <strong>Terima kasih atas penilaian anda!</strong>
                <p class="muted field-help">Maklum balas anda ({{ $ratedScore }}/5 · {{ $scale[(int) $ratedScore]['label'] ?? '' }}) telah direkodkan untuk Kaunter {{ $ticket->counter_code }}.</p>
            </div>
        @else
            <div class="feedback-head">
                <div class="eyebrow text-info">Penilaian Perkhidmatan</div>
                <strong>{{ $surveySettings['prompt_title'] ?? 'Bagaimanakah layanan di Kaunter '.$ticket->counter_code.'?' }}</strong>
                <p class="muted field-help">Kaunter {{ $ticket->counter_code }} · Sentuh satu emoji di bawah (skala 1 – 5).</p>
            </div>
            <form class="stack-sm" method="post" action="{{ route('queue.feedback', $token) }}" data-emoji-rating-form>
                @csrf
                <div class="emoji-scale" role="radiogroup" aria-label="Skala penilaian 1 hingga 5">
                    @foreach($scale as $score => $item)
                        <label class="emoji-option">
                            <input type="radio" name="rating" value="{{ $score }}" required>
                            <span class="emoji-face" aria-hidden="true">{{ $item['emoji'] }}</span>
                            <span class="emoji-score">{{ $score }}</span>
                            <span class="emoji-label">{{ $item['label'] }}</span>
                        </label>
                    @endforeach
                </div>
                @if(count($quickTags) > 0)
                    <div class="feedback-quick-tags">
                        @foreach($quickTags as $tag)
                            <label class="feedback-tag-option">
                                <input type="checkbox" name="tags[]" value="{{ $tag }}">
                                <span>{{ $tag }}</span>
                            </label>
                        @endforeach
                    </div>
                @endif
                <div>
                    <label for="ticket_feedback_comment" class="muted field-help">Ulasan ringkas (pilihan)</label>
                    <input id="ticket_feedback_comment" name="comment" maxlength="300" placeholder="cth: Layanan pantas dan mesra">
                </div>
                <button type="submit" class="button wide">Hantar Penilaian</button>
            </form>
        @endif
    </section>
    @endif

    <p data-status-connection class="ticket-connection muted" role="status">
        @if($ticket->status === 'COMPLETED')
            Urusan giliran telah selesai.
        @elseif($isTerminal)
            Status giliran telah tamat.
        @else
            Status dikemas kini secara automatik setiap 5 saat.
        @endif
    </p>
</div>
@endsection
