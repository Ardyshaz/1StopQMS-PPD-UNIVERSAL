<?php

namespace App\Services;

use App\Models\Counter;
use App\Models\QueueTicket;

class WaitingEstimate
{
    public function forTicket(QueueTicket $ticket, int $ahead, ?QueueTicket $current, Counter $counter): array
    {
        $result = ['range' => null, 'samples' => 0, 'reason' => null];
        if ($ticket->status !== 'WAITING') {
            return $result;
        }
        if (! $counter->is_active || $counter->status !== 'OPEN') {
            $result['reason'] = 'Anggaran ditangguh: kaunter '.($counter->is_active ? $counter->statusLabel() : 'Tidak aktif').'.';

            return $result;
        }
        $durations = QueueTicket::query()->where('counter_code', $ticket->counter_code)
            ->where('status', 'COMPLETED')->whereNotNull('serving_at')
            ->where('completed_at', '>=', now()->subDays(7))->whereColumn('completed_at', '>', 'serving_at')
            ->orderByDesc('completed_at')->limit(50)->get(['serving_at', 'completed_at'])
            ->map(fn (QueueTicket $finished): float => $finished->serving_at->diffInMinutes($finished->completed_at))
            ->sort()->values();
        $result['samples'] = $durations->count();
        if ($durations->count() < 3) {
            $result['reason'] = 'Data tempoh perkhidmatan belum mencukupi (minimum 3 urusan selesai dalam 7 hari).';

            return $result;
        }
        $low = max(1.0, $durations[(int) floor(($durations->count() - 1) * .25)]);
        $high = max($low, $durations[(int) ceil(($durations->count() - 1) * .75)]);
        $progress = $current?->status === 'SERVING' && $current->serving_at
            ? max(0, $current->serving_at->diffInMinutes(now())) : 0;
        $remainingLow = $current ? max(0, $low - $progress) : 0;
        // An overdue active service still needs time; avoid promising zero remaining time.
        $remainingHigh = $current ? max(1, $high - $progress) : 0;
        $result['range'] = [(int) floor($ahead * $low + $remainingLow), (int) ceil($ahead * $high + $remainingHigh)];

        return $result;
    }
}
