<?php

namespace App\Http\Controllers;

use App\Models\CheckinToken;
use App\Models\Counter;
use App\Models\QueueTicket;
use App\Models\TicketFeedback;
use App\Services\CheckinService;
use App\Services\CounterCatalogue;
use App\Services\QueueService;
use App\Services\WaitingEstimate;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class VisitorController extends Controller
{
    public function home(CounterCatalogue $catalogue, QueueService $queues): View
    {
        $queues->rollBusinessDay();
        $counters = $catalogue->query()->where('is_active', true)->get();
        $waitingCounts = $queues->dayQuery()->where('status', 'WAITING')
            ->selectRaw('counter_code, COUNT(*) as total')
            ->groupBy('counter_code')
            ->pluck('total', 'counter_code');

        return view('visitor.home', ['counters' => $counters, 'waitingCounts' => $waitingCounts]);
    }

    public function checkin(Request $request, string $token, CheckinService $checkins, CounterCatalogue $catalogue, QueueService $queues): Response|View
    {
        $checkinRecord = $checkins->findActive($token);
        if ($checkinRecord === null) {
            return response()->view('visitor.expired', [], 410);
        }

        $queues->rollBusinessDay();
        $counters = $catalogue->query()
            ->where('is_active', true)
            ->get();
        $waitingCounts = $queues->dayQuery()->where('status', 'WAITING')
            ->selectRaw('counter_code, COUNT(*) as total')
            ->groupBy('counter_code')
            ->pluck('total', 'counter_code');

        $sessionKey = 'checkin_submission.'.$checkinRecord->id;
        $submissionKey = $request->session()->get($sessionKey);
        if ($submissionKey === null) {
            $submissionKey = Crypt::encryptString(json_encode([
                'visitor_token' => Str::random(64),
                'checkin_id' => $checkinRecord->id,
                'checkin_hash' => hash('sha256', $token),
            ], JSON_THROW_ON_ERROR));
            $request->session()->put($sessionKey, $submissionKey);
        }

        return view('visitor.checkin', [
            'token' => $token,
            'counters' => $counters,
            'waitingCounts' => $waitingCounts,
            'services' => $catalogue->services(),
            'submissionKey' => $submissionKey,
        ]);
    }

    public function create(Request $request, string $token, QueueService $queues, CounterCatalogue $catalogue): RedirectResponse|Response
    {
        $checkinRecord = CheckinToken::query()->where('token_hash', hash('sha256', $token))->first();
        if ($checkinRecord === null || (! $checkinRecord->isActive() && ! $request->filled('submission_key'))) {
            return response()->view('visitor.expired', [], 410);
        }

        $data = $request->validate($catalogue->ticketRules() + [
            'submission_key' => ['required', 'string', 'max:2048'],
        ]);
        try {
            $submission = json_decode(Crypt::decryptString($data['submission_key']), true, 512, JSON_THROW_ON_ERROR);
        } catch (DecryptException|\JsonException $e) {
            throw ValidationException::withMessages(['submission_key' => 'Permintaan tidak sah. Sila imbas QR semula.']);
        }
        if (! is_array($submission) || ($submission['checkin_id'] ?? null) !== $checkinRecord->id
            || ! is_string($submission['checkin_hash'] ?? null)
            || ! hash_equals(hash('sha256', $token), $submission['checkin_hash'])
            || ! is_string($submission['visitor_token'] ?? null)
            || strlen($submission['visitor_token']) !== 64 || ! ctype_alnum($submission['visitor_token'])) {
            throw ValidationException::withMessages(['submission_key' => 'Permintaan tidak sah. Sila imbas QR semula.']);
        }
        $visitorToken = $submission['visitor_token'];
        $ticket = $queues->createTicket($data['counter'], $data['service_type'], $visitorToken, null, $checkinRecord->id);
        $sessionKey = 'checkin_submission.'.$checkinRecord->id;
        if ($request->session()->get($sessionKey) === $data['submission_key']) {
            $request->session()->forget($sessionKey);
        }

        return redirect()->route('queue.status', $visitorToken, 303);
    }

    public function status(Request $request, string $token): View|Response
    {
        $ticket = QueueTicket::query()->where('visitor_token_hash', hash('sha256', $token))->first();
        if ($ticket === null) {
            return response()->view('visitor.not-found', [], 404);
        }

        return view('visitor.status', $this->statusData($ticket) + [
            'token' => $token,
            'scale' => TicketFeedback::scale(),
            'surveySettings' => TicketFeedback::surveySettings(),
        ]);
    }

    public function state(string $token): JsonResponse
    {
        $ticket = QueueTicket::query()->where('visitor_token_hash', hash('sha256', $token))->firstOrFail();
        $data = $this->statusData($ticket);

        return response()->json([
            'ticket' => $data['ticket']->only(['ticket_no', 'counter_code', 'service_type', 'status', 'business_date', 'queue_date']),
            'current' => $data['current']?->ticket_no, 'ahead' => $data['ahead'],
            'estimate' => $data['estimate'], 'counter_status' => $data['counterStatus'],
            'rated' => $data['feedback'] !== null,
            'rating' => $data['feedback']?->rating,
        ])->header('Cache-Control', 'no-store');
    }

    private function statusData(QueueTicket $ticket): array
    {
        $queues = app(QueueService::class);
        $queues->rollBusinessDay($ticket->counter_code);
        $ticket->refresh();
        $current = $queues->current($ticket->counter_code);
        $ahead = $queues->waitingAhead($ticket);
        $counter = Counter::findOrFail($ticket->counter_code);

        return [
            'ticket' => $ticket, 'current' => $current, 'ahead' => $ahead,
            'counterStatus' => $counter->is_active ? $counter->statusLabel() : 'Tidak aktif',
            'estimate' => app(WaitingEstimate::class)->forTicket($ticket, $ahead, $current, $counter),
            'feedback' => TicketFeedback::query()->where('queue_ticket_id', $ticket->id)->first(),
        ];
    }
}
