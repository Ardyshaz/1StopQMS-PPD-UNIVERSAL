<?php

namespace App\Http\Controllers;

use App\Models\Counter;
use App\Models\QueueTicket;
use App\Services\QueueService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class CounterController extends Controller
{
    private function guard(Request $request, string $counter): void
    {
        abort_unless($request->user()->canOperate($counter), 403);
    }

    public function show(Request $request, string $counter, QueueService $queues): View
    {
        $this->guard($request, $counter);
        $model = Counter::query()->findOrFail($counter);
        $transferTargets = Counter::query()
            ->where('code', '!=', $counter)
            ->where('is_active', true)
            ->orderBy('display_order')
            ->orderBy('code')
            ->get();

        return view('counter.show', [
            'counter' => $model,
            'current' => $queues->current($counter),
            'waiting' => $queues->waiting($counter, 50),
            'waitingCount' => $queues->waitingCount($counter),
            'skipped' => $queues->skipped($counter, 15),
            'transferTargets' => $transferTargets,
        ]);
    }

    public function next(Request $request, string $counter, QueueService $queues): RedirectResponse|JsonResponse
    {
        $this->guard($request, $counter);
        $data = $this->ticketSnapshot($request);
        $queues->next($counter, $request->user()->id, (int) $data['ticket_id'], $data['expected_status'], (int) $data['expected_version']);

        if ($request->expectsJson()) {
            return response()->json([
                'ok' => true,
                'message' => 'Nombor seterusnya telah dipanggil.',
                'state' => $this->statePayload($counter, $queues),
            ])->header('Cache-Control', 'no-store');
        }

        return back()->with('success', 'Nombor seterusnya telah dipanggil.');
    }

    public function state(Request $request, string $counter, QueueService $queues): JsonResponse
    {
        $this->guard($request, $counter);

        return response()->json($this->statePayload($counter, $queues))->header('Cache-Control', 'no-store');
    }

    public function action(Request $request, string $counter, string $action, QueueService $queues): RedirectResponse|JsonResponse
    {
        $this->guard($request, $counter);
        $data = $this->ticketSnapshot($request);
        $ticket = QueueTicket::query()->findOrFail($data['ticket_id']);
        $queues->act($ticket, $action, $request->user()->id, $data['expected_status'], (int) $data['expected_version'], $counter);

        if ($request->expectsJson()) {
            return response()->json([
                'ok' => true,
                'message' => 'Status nombor telah dikemas kini.',
                'state' => $this->statePayload($counter, $queues),
            ])->header('Cache-Control', 'no-store');
        }

        return back()->with('success', 'Status nombor telah dikemas kini.');
    }

    public function status(Request $request, string $counter, QueueService $queues): RedirectResponse|JsonResponse
    {
        $this->guard($request, $counter);
        $data = $request->validate([
            'status' => ['required', 'in:OPEN,PAUSED,CLOSED'],
            'status_note' => ['nullable', 'string', 'max:255'],
        ]);
        $c = Counter::query()->findOrFail($counter);
        $c->update([
            'status' => $data['status'],
            'status_note' => $data['status_note'] ?? ($data['status'] === 'OPEN' ? null : $c->status_note),
        ]);

        if ($request->expectsJson()) {
            return response()->json([
                'ok' => true,
                'message' => 'Status kaunter dikemas kini kepada '.$c->statusLabel().'.',
                'state' => $this->statePayload($counter, $queues),
            ])->header('Cache-Control', 'no-store');
        }

        return back()->with('success', 'Status kaunter dikemas kini kepada '.$c->statusLabel().'.');
    }

    public function completeAndNext(Request $request, string $counter, QueueService $queues): RedirectResponse|JsonResponse
    {
        $this->guard($request, $counter);
        $data = $this->ticketSnapshot($request);
        $ticket = QueueTicket::query()->findOrFail($data['ticket_id']);
        $result = $queues->completeAndNext($ticket, $request->user()->id, $data['expected_status'], (int) $data['expected_version'], $counter);
        $message = $result['next']
            ? 'Urusan selesai. Nombor seterusnya '.$result['next']->ticket_no.' telah dipanggil.'
            : 'Urusan selesai. Tiada lagi nombor menunggu.';

        if ($request->expectsJson()) {
            return response()->json([
                'ok' => true,
                'message' => $message,
                'state' => $this->statePayload($counter, $queues),
            ])->header('Cache-Control', 'no-store');
        }

        return back()->with('success', $message);
    }

    public function transfer(Request $request, string $counter, QueueService $queues): RedirectResponse|JsonResponse
    {
        $this->guard($request, $counter);
        $data = $this->ticketSnapshot($request) + $request->validate([
            'target_counter' => ['required', 'string', 'exists:counters,code'],
        ]);
        $ticket = QueueTicket::query()->findOrFail($data['ticket_id']);
        $moved = $queues->transfer($ticket, $data['target_counter'], $request->user()->id, $data['expected_status'], (int) $data['expected_version'], $counter);
        $message = 'Nombor '.$moved->ticket_no.' dipindahkan ke Kaunter '.$moved->counter_code.'.';

        if ($request->expectsJson()) {
            return response()->json([
                'ok' => true,
                'message' => $message,
                'state' => $this->statePayload($counter, $queues),
            ])->header('Cache-Control', 'no-store');
        }

        return back()->with('success', $message);
    }

    public function recallSkipped(Request $request, string $counter, QueueService $queues): RedirectResponse|JsonResponse
    {
        $this->guard($request, $counter);
        $data = $request->validate([
            'ticket_id' => ['required', 'integer', 'min:1'],
            'expected_version' => ['required', 'integer', 'min:0'],
        ]);
        $ticket = QueueTicket::query()->findOrFail($data['ticket_id']);
        $recalled = $queues->recallSkipped($ticket, $request->user()->id, (int) $data['expected_version'], $counter);
        $message = 'Nombor dilangkau '.$recalled->ticket_no.' telah dipanggil semula.';

        if ($request->expectsJson()) {
            return response()->json([
                'ok' => true,
                'message' => $message,
                'state' => $this->statePayload($counter, $queues),
            ])->header('Cache-Control', 'no-store');
        }

        return back()->with('success', $message);
    }

    public function clearWaiting(Request $request, string $counter, QueueService $queues): RedirectResponse|JsonResponse
    {
        $this->guard($request, $counter);
        $count = $queues->clearWaiting($counter, $request->user()->id, 'Kosongkan senarai menunggu oleh petugas kaunter');
        $message = $count > 0
            ? "{$count} nombor menunggu di Kaunter {$counter} telah dibatalkan."
            : 'Tiada nombor menunggu untuk dikosongkan.';

        if ($request->expectsJson()) {
            return response()->json([
                'ok' => true,
                'message' => $message,
                'state' => $this->statePayload($counter, $queues),
            ])->header('Cache-Control', 'no-store');
        }

        return back()->with('success', $message);
    }

    private function statePayload(string $counter, QueueService $queues): array
    {
        $current = $queues->current($counter);
        $waiting = $queues->waiting($counter, 50);
        $skipped = $queues->skipped($counter, 15);
        $fields = ['id', 'ticket_no', 'service_type', 'status', 'version', 'business_date'];

        return [
            'counter' => Counter::query()->findOrFail($counter)->only(['code', 'name', 'staff_name', 'status', 'status_note', 'is_active', 'accepting_tickets', 'tv_visible', 'services_handled']),
            'current' => $current ? $current->only($fields) + [
                'called_at' => $current->called_at?->toIso8601String(),
                'serving_at' => $current->serving_at?->toIso8601String(),
            ] : null,
            'waiting' => $waiting->map(fn (QueueTicket $ticket): array => $ticket->only($fields) + ['time' => $ticket->created_at->format('h:i A')])->values(),
            'skipped' => $skipped->map(fn (QueueTicket $ticket): array => $ticket->only($fields) + ['time' => ($ticket->skipped_at ?? $ticket->updated_at)?->format('h:i A')])->values(),
            'waiting_count' => $queues->waitingCount($counter),
            'waiting_limit' => 50,
            'business_day' => today()->toDateString(),
        ];
    }

    private function ticketSnapshot(Request $request): array
    {
        return $request->validate([
            'ticket_id' => ['required', 'integer', 'min:1'],
            'expected_status' => ['required', 'in:WAITING,CALLED,SERVING'],
            'expected_version' => ['required', 'integer', 'min:0'],
        ]);
    }
}
