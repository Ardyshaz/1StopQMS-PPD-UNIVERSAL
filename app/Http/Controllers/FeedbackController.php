<?php

namespace App\Http\Controllers;

use App\Models\Counter;
use App\Models\QueueTicket;
use App\Models\TicketFeedback;
use App\Services\CounterCatalogue;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Crypt;
use Illuminate\View\View;

class FeedbackController extends Controller
{
    private const COOLDOWN_SECONDS = 600;

    private function isOperatingHours(): bool
    {
        $now = now('Asia/Kuala_Lumpur');
        if ($now->isWeekend()) {
            return false;
        }
        $minutes = ($now->hour * 60) + $now->minute;

        return $minutes >= (7 * 60 + 30) && $minutes <= (17 * 60 + 30);
    }

    public function show(Request $request, CounterCatalogue $catalogue, ?string $counter = null): Response
    {
        $counters = $catalogue->query()->where('is_active', true)->get();
        $selectedCounter = $counter !== null
            ? $counters->firstWhere('code', strtoupper(trim($counter)))
            : null;

        if ($counter !== null && $selectedCounter === null) {
            abort(404);
        }

        $isOpen = $request->user()?->isAdmin() || $this->isOperatingHours();

        return response()->view('visitor.feedback', [
            'counters' => $counters,
            'selectedCounter' => $selectedCounter,
            'scale' => TicketFeedback::scale(),
            'isOpen' => $isOpen,
            'formToken' => Crypt::encryptString((string) now()->timestamp),
        ])->header('X-Robots-Tag', 'noindex, nofollow');
    }

    public function storePublic(Request $request): RedirectResponse|JsonResponse
    {
        // Layer 1: Honeypot trap (bots fill hidden field; drop silently without saving)
        if ($request->filled('website')) {
            return $request->expectsJson()
                ? response()->json(['ok' => true])
                : back()->with('feedback_submitted', 5);
        }

        // Layer 2: Operating hours gate (7:30 AM - 5:30 PM Mon-Fri MYT; admins may test anytime)
        if (! $request->user()?->isAdmin() && ! $this->isOperatingHours()) {
            $msg = 'Penilaian kaunter hanya dibuka pada waktu operasi pejabat (Isnin – Jumaat, 7:30 PG – 5:30 PTG).';

            return $request->expectsJson()
                ? response()->json(['message' => $msg], 422)
                : back()->with('error', $msg);
        }

        // Layer 3: Required encrypted form render token + minimum human submission time (>= 1s)
        if (! $request->filled('_ft')) {
            $msg = 'Sesi borang tamat. Sila muat semula halaman.';

            return $request->expectsJson()
                ? response()->json(['message' => $msg], 422)
                : back()->with('error', $msg);
        }

        try {
            $issuedAt = (int) Crypt::decryptString((string) $request->input('_ft'));
            if (now()->timestamp - $issuedAt < 1) {
                return $request->expectsJson()
                    ? response()->json(['ok' => true])
                    : back()->with('feedback_submitted', 5);
            }
        } catch (\Throwable) {
            $msg = 'Sesi borang tamat. Sila muat semula halaman.';

            return $request->expectsJson()
                ? response()->json(['message' => $msg], 422)
                : back()->with('error', $msg);
        }

        // Layer 4: Per-session 10-minute cooldown (admins exempt for testing)
        $lastAt = (int) $request->session()->get('feedback_last_submitted_at', 0);
        if (! $request->user()?->isAdmin() && $lastAt > 0 && (now()->timestamp - $lastAt) < self::COOLDOWN_SECONDS) {
            $msg = 'Anda baru sahaja menghantar penilaian. Sila cuba lagi selepas 10 minit.';

            return $request->expectsJson()
                ? response()->json(['message' => $msg], 429)
                : back()->with('error', $msg);
        }

        $data = $request->validate([
            'counter_code' => ['required', 'string', 'exists:counters,code'],
            'rating' => ['required', 'integer', 'min:1', 'max:5'],
            'comment' => ['nullable', 'string', 'max:300'],
        ]);

        $counter = Counter::query()->find($data['counter_code']);
        if (! $request->user()?->isAdmin() && ($counter === null || ! $counter->is_active || $counter->status === 'CLOSED')) {
            $msg = 'Kaunter ini sedang ditutup buat masa ini.';

            return $request->expectsJson()
                ? response()->json(['message' => $msg], 422)
                : back()->with('error', $msg);
        }

        $feedback = TicketFeedback::query()->create([
            'queue_ticket_id' => null,
            'counter_code' => $data['counter_code'],
            'rating' => (int) $data['rating'],
            'comment' => isset($data['comment']) && trim($data['comment']) !== '' ? trim($data['comment']) : null,
            'source' => 'counter_qr',
            'feedback_date' => today()->toDateString(),
        ]);

        $request->session()->put('feedback_last_submitted_at', now()->timestamp);

        if ($request->expectsJson()) {
            return response()->json(['ok' => true, 'rating' => $feedback->rating]);
        }

        return back()->with('feedback_submitted', $feedback->rating);
    }

    public function storeForTicket(Request $request, string $token): RedirectResponse|JsonResponse
    {
        $ticket = QueueTicket::query()->where('visitor_token_hash', hash('sha256', $token))->firstOrFail();

        if (! in_array($ticket->status, ['CALLED', 'SERVING', 'COMPLETED'], true)) {
            $msg = 'Penilaian dibuka sebaik sahaja giliran anda dipanggil atau selesai dilayan.';
            if ($request->expectsJson()) {
                return response()->json(['message' => $msg], 422);
            }

            return back()->with('error', $msg);
        }

        $data = $request->validate([
            'rating' => ['required', 'integer', 'min:1', 'max:5'],
            'comment' => ['nullable', 'string', 'max:300'],
        ]);

        $existing = TicketFeedback::query()->where('queue_ticket_id', $ticket->id)->first();
        if ($existing !== null) {
            if ($request->expectsJson()) {
                return response()->json(['ok' => true, 'already_rated' => true, 'rating' => $existing->rating]);
            }

            return back()->with('feedback_submitted', $existing->rating);
        }

        $feedback = TicketFeedback::query()->create([
            'queue_ticket_id' => $ticket->id,
            'counter_code' => $ticket->counter_code,
            'rating' => (int) $data['rating'],
            'comment' => isset($data['comment']) && trim($data['comment']) !== '' ? trim($data['comment']) : null,
            'source' => 'ticket_qr',
            'feedback_date' => $ticket->queue_date ?: today()->toDateString(),
        ]);

        if ($request->expectsJson()) {
            return response()->json(['ok' => true, 'rating' => $feedback->rating]);
        }

        return back()->with('feedback_submitted', $feedback->rating);
    }

    public function poster(Request $request, CounterCatalogue $catalogue, ?string $counter = null): View
    {
        abort_unless($request->user()?->isAdmin(), 403);

        $counters = $catalogue->query()->get();
        $selectedCounter = $counter !== null
            ? $counters->firstWhere('code', strtoupper(trim($counter)))
            : null;
        if ($counter !== null && $selectedCounter === null) {
            abort(404);
        }

        $targetUrl = $selectedCounter
            ? route('feedback.show', $selectedCounter->code)
            : route('feedback.show');
        try {
            $visitorUrl = app(\App\Services\VisitorUrl::class);
            $targetUrl = $visitorUrl->feedback($selectedCounter?->code);
        } catch (\InvalidArgumentException) {
            // Fallback to current app route URL when VISITOR_BASE_URL is not configured.
        }

        return view('admin.feedback-qr-poster', [
            'counter' => $selectedCounter,
            'targetUrl' => $targetUrl,
            'scale' => TicketFeedback::scale(),
        ]);
    }
}
