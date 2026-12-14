<?php

namespace App\Http\Controllers;

use App\Models\Counter;
use App\Models\QueueTicket;
use App\Services\QueueService;
use App\Services\VisitorUrl;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class KioskConnectorController extends Controller
{
    public function counters(QueueService $queues): JsonResponse
    {
        $queues->rollBusinessDay();
        $counters = Counter::query()
            ->whereIn('code', ['A', 'B'])
            ->orderBy('display_order')
            ->get()
            ->mapWithKeys(function (Counter $counter) use ($queues): array {
                $status = $counter->status ?? 'OPEN';
                $available = (bool) $counter->is_active && (bool) $counter->accepting_tickets && $status === 'OPEN';

                return [$counter->code => [
                    'code' => $counter->code,
                    'name' => $counter->name,
                    'status' => $status,
                    'status_label' => $counter->statusLabel(),
                    'status_note' => $counter->status_note,
                    'available' => $available,
                    'waiting_count' => $queues->waitingCount($counter->code),
                ]];
            });

        return response()->json(['counters' => (object) $counters->all()])
            ->header('Cache-Control', 'no-store');
    }

    public function issue(Request $request, QueueService $queues): JsonResponse
    {
        $data = $request->validate([
            'counter' => ['required', Rule::in(['A', 'B'])],
            'request_id' => ['required', 'string', 'regex:/^[a-f0-9]{64}$/'],
        ]);
        $counter = Counter::query()->findOrFail($data['counter']);
        $status = $counter->status ?? 'OPEN';
        if (! $counter->is_active || ! $counter->accepting_tickets || $status !== 'OPEN') {
            $reason = $status === 'PAUSED'
                ? 'Kaunter '.$counter->code.' sedang rehat'.($counter->status_note ? ' ('.$counter->status_note.')' : '').'.'
                : 'Kaunter '.$counter->code.' ditutup buat masa ini.';

            return response()->json(['message' => $reason], 422);
        }
        $visitorToken = hash_hmac('sha256', 'surface-kiosk:'.$data['request_id'], (string) config('app.key'));
        $ticket = $queues->createTicket(
            $counter->code,
            $counter->service_type,
            $visitorToken,
            null,
            null,
            ['source' => 'surface_usb_kiosk', 'request_id' => $data['request_id']]
        );

        $statusUrl = route('queue.status', $visitorToken);
        try {
            $statusUrl = app(VisitorUrl::class)->status($visitorToken);
        } catch (\InvalidArgumentException) {
            // Fallback to current app route URL when VISITOR_BASE_URL is not configured.
        }

        return response()->json(['ticket' => $this->ticketPayload($ticket, $statusUrl)]);
    }

    public function show(QueueTicket $ticket): JsonResponse
    {
        return response()->json(['ticket' => $this->ticketPayload($ticket)]);
    }

    public function printResult(Request $request, QueueTicket $ticket, QueueService $queues): JsonResponse
    {
        $data = $request->validate([
            'status' => ['required', Rule::in(['PRINTED', 'FAILED'])],
            'error' => ['nullable', 'string', 'max:500'],
        ]);
        $changes = [
            'print_status' => $data['status'],
            'print_attempts' => $ticket->print_attempts + 1,
            'print_error' => $data['status'] === 'FAILED' ? ($data['error'] ?? 'Cetakan gagal.') : null,
            'printed_at' => $data['status'] === 'PRINTED' ? now() : null,
        ];
        $ticket->update($changes);
        $queues->event($ticket->fresh(), $data['status'] === 'PRINTED' ? 'ticket_printed' : 'ticket_print_failed', null, [
            'source' => 'surface_usb_kiosk',
            'attempt' => $ticket->print_attempts,
            'error' => $changes['print_error'],
        ]);

        return response()->json(['ticket' => $this->ticketPayload($ticket->fresh())]);
    }

    /** @return array<string, mixed> */
    private function ticketPayload(QueueTicket $ticket, ?string $statusUrl = null): array
    {
        $counter = $ticket->counter()->firstOrFail();

        return [
            'id' => $ticket->id,
            'ticket_no' => $ticket->ticket_no,
            'counter_code' => $ticket->counter_code,
            'counter_name' => $counter->name,
            'service_type' => $ticket->service_type,
            'issued_at' => $ticket->created_at?->toIso8601String(),
            'print_status' => $ticket->print_status,
            'status_url' => $statusUrl,
        ];
    }
}
