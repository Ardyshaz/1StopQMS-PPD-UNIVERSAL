<?php

namespace App\Services;

use App\Models\CheckinToken;
use App\Models\Counter;
use App\Models\DailySequence;
use App\Models\QueueEvent;
use App\Models\QueueTicket;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class QueueService
{
    private const OUTSTANDING = ['WAITING', 'CALLED', 'SERVING'];

    private function lockCounter(string $counterCode): Counter
    {
        // On PHP 8.3 Laravel starts a deferred SQLite transaction despite
        // transaction_mode. Acquire its writer lock before reading state.
        // Use the query builder so this no-op does not touch updated_at.
        if (DB::connection()->getDriverName() === 'sqlite') {
            DB::table('counters')->where('code', $counterCode)->update(['code' => $counterCode]);
        }

        return Counter::query()->whereKey($counterCode)->lockForUpdate()->firstOrFail();
    }

    private function operator(int $userId, string $counterCode): User
    {
        $user = User::query()->whereKey($userId)->firstOrFail();
        abort_unless($user->canOperate($counterCode), 403);

        return $user;
    }

    private function requireOpen(Counter $counter): void
    {
        if (! $counter->is_active || $counter->status !== 'OPEN') {
            throw ValidationException::withMessages(['counter' => 'Kaunter ini tidak menerima nombor atau panggilan baharu. Sila pilih kaunter yang sedang beroperasi.']);
        }
    }

    private function carryForwardLocked(string $counterCode, string $day): void
    {
        $tickets = QueueTicket::query()->where('counter_code', $counterCode)
            ->whereIn('status', self::OUTSTANDING)
            ->where(fn (Builder $query) => $query->where('queue_date', '<', $day)->orWhereNull('queue_date'))
            ->orderBy('id')->lockForUpdate()->get();
        foreach ($tickets as $ticket) {
            $previousDay = $ticket->queue_date ?? $ticket->business_date;
            $ticket->update(['queue_date' => $day, 'version' => $ticket->version + 1]);
            $this->event($ticket, 'ticket_carried_forward', null, [
                'reason' => 'unfinished_at_business_day_boundary',
                'from_queue_date' => $previousDay,
                'to_queue_date' => $day,
                'preserved_status' => $ticket->status,
            ]);
        }
    }

    public function rollBusinessDay(?string $counterCode = null): void
    {
        $day = today()->toDateString();
        $codes = QueueTicket::query()->whereIn('status', self::OUTSTANDING)
            ->where(fn (Builder $query) => $query->where('queue_date', '<', $day)->orWhereNull('queue_date'))
            ->when($counterCode !== null, fn (Builder $query) => $query->where('counter_code', $counterCode))
            ->distinct()->pluck('counter_code');
        foreach ($codes as $code) {
            DB::transaction(function () use ($code): void {
                $this->lockCounter($code);
                $this->carryForwardLocked($code, today()->toDateString());
            }, 5);
        }
    }

    public function dayQuery(?string $counterCode = null, ?string $day = null): Builder
    {
        return QueueTicket::query()->where('queue_date', $day ?? today()->toDateString())
            ->when($counterCode !== null, fn (Builder $query) => $query->where('counter_code', $counterCode));
    }

    private function orderedWaiting(string $counterCode, ?string $day = null): Builder
    {
        return $this->dayQuery($counterCode, $day)->where('status', 'WAITING')
            ->orderBy('business_date')->orderBy('sequence_number')->orderBy('id');
    }

    private function currentQuery(string $counterCode, ?string $day = null): Builder
    {
        return $this->dayQuery($counterCode, $day)->whereIn('status', ['CALLED', 'SERVING'])
            ->orderBy('business_date')->orderBy('sequence_number')->orderBy('id');
    }

    public function createTicket(string $counterCode, string $serviceType, string $visitorToken, ?int $userId = null, ?int $checkinTokenId = null, ?array $eventMetadata = null): QueueTicket
    {
        return DB::transaction(function () use ($counterCode, $serviceType, $visitorToken, $userId, $checkinTokenId, $eventMetadata): QueueTicket {
            $counter = $this->lockCounter($counterCode);
            if ($userId !== null) {
                abort_unless($this->operator($userId, $counterCode)->isAdmin(), 403);
            }
            $visitorHash = hash('sha256', $visitorToken);
            $existing = QueueTicket::query()->where('visitor_token_hash', $visitorHash)->lockForUpdate()->first();
            if ($existing !== null) {
                if ($existing->counter_code !== $counterCode || $existing->service_type !== $serviceType || $existing->checkin_token_id !== $checkinTokenId) {
                    throw ValidationException::withMessages(['submission_key' => 'Permintaan ini telah digunakan untuk urusan lain. Sila semak tiket asal.']);
                }

                // Retry remains valid after closure/QR expiry. The existing
                // unique visitor_token_hash provides database protection.
                return $existing;
            }
            $this->requireOpen($counter);
            if (! $counter->accepting_tickets) {
                throw ValidationException::withMessages(['counter' => 'Kaunter ini tidak menerima tiket baharu. Giliran sedia ada diteruskan.']);
            }
            $day = today()->toDateString();
            $this->carryForwardLocked($counterCode, $day);
            if ($checkinTokenId !== null) {
                $checkinToken = CheckinToken::query()->whereKey($checkinTokenId)->lockForUpdate()->first();
                if ($checkinToken === null || ! $checkinToken->isActive()) {
                    throw ValidationException::withMessages(['checkin' => 'Sesi check-in telah tamat. Sila imbas QR baharu.']);
                }
                $checkinToken->increment('use_count', 1, ['last_used_at' => now()]);
            }
            $sequence = DailySequence::query()->whereKey($counterCode)->lockForUpdate()->firstOrFail();
            if ($sequence->business_date !== $day) {
                $sequence->business_date = $day;
                $sequence->last_number = 0;
            }
            // Avoid issuing a number still held by carried outstanding work.
            $activeNumber = $this->dayQuery($counterCode, $day)->whereIn('status', self::OUTSTANDING)->max('sequence_number') ?? 0;
            $sequence->last_number = max($sequence->last_number, $activeNumber) + 1;
            $sequence->save();
            $ticket = QueueTicket::query()->create([
                'ticket_no' => $this->ticketNumber($counterCode, $sequence->last_number),
                'counter_code' => $counterCode,
                'service_type' => $serviceType,
                'status' => 'WAITING',
                'visitor_token_hash' => $visitorHash,
                'checkin_token_id' => $checkinTokenId,
                'sequence_number' => $sequence->last_number,
                'business_date' => $day,
                'queue_date' => $day,
            ]);
            $this->event($ticket, 'ticket_created', $userId, $eventMetadata);

            return $ticket->fresh();
        }, 5);
    }

    /**
     * Kaunter awal mengikut format pencetak fizikal: SR 1001… dan SM 2001… .
     * Kaunter tambahan mengekalkan format kod asal supaya tiada nombor yang
     * mengelirukan apabila katalog kaunter berkembang.
     */
    private function ticketNumber(string $counterCode, int $sequence): string
    {
        $prefix = match ($counterCode) {
            'A' => '1',
            'B' => '2',
            default => null,
        };

        return $prefix === null
            ? $counterCode.'-'.str_pad((string) $sequence, 3, '0', STR_PAD_LEFT)
            : $prefix.str_pad((string) $sequence, 3, '0', STR_PAD_LEFT);
    }

    private function expected(QueueTicket $ticket, string $counterCode, string $status, int $version, string $day): void
    {
        if ($ticket->counter_code !== $counterCode || $ticket->queue_date !== $day
            || $ticket->status !== $status || $ticket->version !== $version) {
            throw ValidationException::withMessages(['queue' => 'Paparan giliran telah berubah. Muat semula halaman sebelum meneruskan.']);
        }
    }

    public function next(string $counterCode, int $userId, int $ticketId, string $expectedStatus, int $expectedVersion): QueueTicket
    {
        return DB::transaction(function () use ($counterCode, $userId, $ticketId, $expectedStatus, $expectedVersion): QueueTicket {
            $counter = $this->lockCounter($counterCode);
            $this->operator($userId, $counterCode);
            $this->requireOpen($counter);
            $day = today()->toDateString();
            $this->carryForwardLocked($counterCode, $day);
            if ($this->currentQuery($counterCode, $day)->lockForUpdate()->first() !== null) {
                throw ValidationException::withMessages(['queue' => 'Selesaikan atau langkau nombor semasa sebelum memanggil nombor seterusnya.']);
            }
            $ticket = $this->orderedWaiting($counterCode, $day)->lockForUpdate()->first();
            if ($ticket === null || $ticket->id !== $ticketId) {
                throw ValidationException::withMessages(['queue' => 'Senarai menunggu telah berubah. Muat semula halaman.']);
            }
            $this->expected($ticket, $counterCode, $expectedStatus, $expectedVersion, $day);
            $ticket->update(['status' => 'CALLED', 'called_at' => now(), 'version' => $ticket->version + 1]);
            $this->event($ticket, 'ticket_called', $userId);

            return $ticket->fresh();
        }, 5);
    }

    public function act(QueueTicket $displayed, string $action, int $userId, string $expectedStatus, int $expectedVersion, ?string $counterCode = null): QueueTicket
    {
        $counterCode ??= $displayed->counter_code;

        return DB::transaction(function () use ($displayed, $action, $userId, $expectedStatus, $expectedVersion, $counterCode): QueueTicket {
            $counter = $this->lockCounter($counterCode);
            $operator = $this->operator($userId, $counterCode);
            $day = today()->toDateString();
            $this->carryForwardLocked($counterCode, $day);
            $ticket = QueueTicket::query()->whereKey($displayed->id)->lockForUpdate()->firstOrFail();
            $this->expected($ticket, $counterCode, $expectedStatus, $expectedVersion, $day);
            $map = [
                'recall' => ['CALLED', 'CALLED', 'ticket_recalled', 'called_at'],
                'serving' => ['CALLED', 'SERVING', 'ticket_serving', 'serving_at'],
                'complete' => ['CALLED|SERVING', 'COMPLETED', 'ticket_completed', 'completed_at'],
                'skip' => ['WAITING|CALLED|SERVING', 'SKIPPED', 'ticket_skipped', 'skipped_at'],
            ];
            if (! isset($map[$action])) {
                throw ValidationException::withMessages(['queue' => 'Tindakan tidak sah.']);
            }
            [$from, $to, $event, $timestamp] = $map[$action];
            if (! in_array($ticket->status, explode('|', $from), true)) {
                throw ValidationException::withMessages(['queue' => 'Status nombor ini tidak membenarkan tindakan tersebut.']);
            }
            if (! $operator->isAdmin() || $action !== 'skip') {
                if ($this->currentQuery($counterCode, $day)->lockForUpdate()->first()?->id !== $ticket->id) {
                    throw ValidationException::withMessages(['queue' => 'Nombor yang dipaparkan bukan lagi nombor semasa. Muat semula halaman.']);
                }
            }
            if (in_array($action, ['recall', 'serving'], true)) {
                $this->requireOpen($counter);
            }
            // Existing work may be completed/skipped after closure or pause.
            $changes = ['status' => $to, 'version' => $ticket->version + 1];
            if ($action === 'complete' && $ticket->serving_at === null) {
                $changes['serving_at'] = $ticket->called_at ?? now();
            }
            if ($action !== 'recall' || $ticket->called_at === null) {
                $changes[$timestamp] = now();
            }
            $ticket->update($changes);
            $this->event($ticket, $event, $userId);

            return $ticket->fresh();
        }, 5);
    }

    public function current(string $counterCode): ?QueueTicket
    {
        $this->rollBusinessDay($counterCode);

        return $this->currentQuery($counterCode)->first();
    }

    public function waiting(string $counterCode, ?int $limit = null): Collection
    {
        $this->rollBusinessDay($counterCode);

        return $this->orderedWaiting($counterCode)->when($limit !== null, fn ($query) => $query->limit(max(1, $limit)))->get();
    }

    public function skipped(string $counterCode, int $limit = 15): Collection
    {
        $this->rollBusinessDay($counterCode);

        return $this->dayQuery($counterCode)
            ->where('status', 'SKIPPED')
            ->orderByDesc('skipped_at')
            ->orderByDesc('id')
            ->limit(max(1, $limit))
            ->get();
    }

    public function completeAndNext(QueueTicket $displayed, int $userId, string $expectedStatus, int $expectedVersion, string $counterCode): array
    {
        return DB::transaction(function () use ($displayed, $userId, $expectedStatus, $expectedVersion, $counterCode): array {
            $counter = $this->lockCounter($counterCode);
            $this->operator($userId, $counterCode);
            $day = today()->toDateString();
            $this->carryForwardLocked($counterCode, $day);
            $ticket = QueueTicket::query()->whereKey($displayed->id)->lockForUpdate()->firstOrFail();
            $this->expected($ticket, $counterCode, $expectedStatus, $expectedVersion, $day);
            if (! in_array($ticket->status, ['CALLED', 'SERVING'], true)) {
                throw ValidationException::withMessages(['queue' => 'Hanya nombor yang sedang dipanggil atau dilayan boleh diselesaikan.']);
            }
            if ($this->currentQuery($counterCode, $day)->lockForUpdate()->first()?->id !== $ticket->id) {
                throw ValidationException::withMessages(['queue' => 'Nombor yang dipaparkan bukan lagi nombor semasa. Muat semula halaman.']);
            }
            $ticket->update([
                'status' => 'COMPLETED',
                'serving_at' => $ticket->serving_at ?? $ticket->called_at ?? now(),
                'completed_at' => now(),
                'version' => $ticket->version + 1,
            ]);
            $this->event($ticket, 'ticket_completed', $userId);

            $next = null;
            if ($counter->is_active && $counter->status === 'OPEN') {
                $candidate = $this->orderedWaiting($counterCode, $day)->lockForUpdate()->first();
                if ($candidate !== null) {
                    $candidate->update(['status' => 'CALLED', 'called_at' => now(), 'version' => $candidate->version + 1]);
                    $this->event($candidate, 'ticket_called', $userId);
                    $next = $candidate->fresh();
                }
            }

            return ['completed' => $ticket->fresh(), 'next' => $next];
        }, 5);
    }

    public function transfer(QueueTicket $displayed, string $targetCounterCode, int $userId, string $expectedStatus, int $expectedVersion, string $counterCode): QueueTicket
    {
        if ($targetCounterCode === $counterCode) {
            throw ValidationException::withMessages(['target_counter' => 'Sila pilih kaunter destinasi yang berbeza.']);
        }

        return DB::transaction(function () use ($displayed, $targetCounterCode, $userId, $expectedStatus, $expectedVersion, $counterCode): QueueTicket {
            $codes = [$counterCode, $targetCounterCode];
            sort($codes);
            foreach ($codes as $code) {
                $this->lockCounter($code);
            }
            $this->operator($userId, $counterCode);
            $target = Counter::query()->whereKey($targetCounterCode)->firstOrFail();
            $this->requireOpen($target);
            if (! $target->accepting_tickets) {
                throw ValidationException::withMessages(['target_counter' => 'Kaunter destinasi tidak menerima tiket baharu buat masa ini.']);
            }
            $day = today()->toDateString();
            $this->carryForwardLocked($counterCode, $day);
            $this->carryForwardLocked($targetCounterCode, $day);
            $ticket = QueueTicket::query()->whereKey($displayed->id)->lockForUpdate()->firstOrFail();
            $this->expected($ticket, $counterCode, $expectedStatus, $expectedVersion, $day);
            if (! in_array($ticket->status, ['CALLED', 'SERVING'], true)) {
                throw ValidationException::withMessages(['queue' => 'Hanya nombor aktif boleh dipindahkan ke kaunter lain.']);
            }
            if ($this->currentQuery($counterCode, $day)->lockForUpdate()->first()?->id !== $ticket->id) {
                throw ValidationException::withMessages(['queue' => 'Nombor yang dipaparkan bukan lagi nombor semasa. Muat semula halaman.']);
            }
            // Allocate a collision-free sequence_number on the target counter while
            // preserving the visitor's printed ticket_no so they still recognize it on TV.
            $targetSeq = DailySequence::query()->whereKey($targetCounterCode)->lockForUpdate()->firstOrFail();
            if ($targetSeq->business_date !== $day) {
                $targetSeq->business_date = $day;
                $targetSeq->last_number = 0;
            }
            $sameDateMax = QueueTicket::query()
                ->where('counter_code', $targetCounterCode)
                ->where('business_date', $ticket->business_date)
                ->max('sequence_number') ?? 0;
            if ($ticket->business_date === $day) {
                $newSequence = max($targetSeq->last_number, $sameDateMax) + 1;
                $targetSeq->last_number = $newSequence;
                $targetSeq->save();
            } else {
                $newSequence = $sameDateMax + 1;
            }
            $ticket->update([
                'counter_code' => $targetCounterCode,
                'sequence_number' => $newSequence,
                'status' => 'WAITING',
                'called_at' => null,
                'serving_at' => null,
                'version' => $ticket->version + 1,
            ]);
            $this->event($ticket, 'ticket_transferred', $userId, [
                'from_counter' => $counterCode,
                'to_counter' => $targetCounterCode,
            ]);

            return $ticket->fresh();
        }, 5);
    }

    public function recallSkipped(QueueTicket $displayed, int $userId, int $expectedVersion, string $counterCode): QueueTicket
    {
        return DB::transaction(function () use ($displayed, $userId, $expectedVersion, $counterCode): QueueTicket {
            $counter = $this->lockCounter($counterCode);
            $this->operator($userId, $counterCode);
            $this->requireOpen($counter);
            $day = today()->toDateString();
            $this->carryForwardLocked($counterCode, $day);
            if ($this->currentQuery($counterCode, $day)->lockForUpdate()->first() !== null) {
                throw ValidationException::withMessages(['queue' => 'Selesaikan atau langkau nombor semasa sebelum memanggil semula tiket yang dilangkau.']);
            }
            $ticket = QueueTicket::query()->whereKey($displayed->id)->lockForUpdate()->firstOrFail();
            $this->expected($ticket, $counterCode, 'SKIPPED', $expectedVersion, $day);
            $ticket->update([
                'status' => 'CALLED',
                'called_at' => now(),
                'skipped_at' => null,
                'version' => $ticket->version + 1,
            ]);
            $this->event($ticket, 'ticket_recalled', $userId, ['from_status' => 'SKIPPED']);

            return $ticket->fresh();
        }, 5);
    }

    public function bulkCancel(int $userId, string $reason, ?string $counterCode = null, array $statuses = ['WAITING', 'CALLED']): int
    {
        $admin = User::query()->whereKey($userId)->firstOrFail();
        abort_unless($admin->isAdmin(), 403);
        $allowedStatuses = array_values(array_intersect($statuses, ['WAITING', 'CALLED', 'SERVING']));
        if ($allowedStatuses === []) {
            throw ValidationException::withMessages(['statuses' => 'Pilih sekurang-kurangnya satu status tiket untuk dibatalkan.']);
        }
        $this->rollBusinessDay($counterCode);
        $day = today()->toDateString();
        $codes = $counterCode !== null
            ? [$counterCode]
            : Counter::query()->orderBy('code')->pluck('code')->all();
        $cancelled = 0;

        foreach ($codes as $code) {
            $cancelled += DB::transaction(function () use ($code, $day, $allowedStatuses, $userId, $reason): int {
                $this->lockCounter($code);
                $tickets = $this->dayQuery($code, $day)
                    ->whereIn('status', $allowedStatuses)
                    ->orderBy('id')
                    ->lockForUpdate()
                    ->get();
                foreach ($tickets as $ticket) {
                    $ticket->update([
                        'status' => 'CANCELLED',
                        'cancelled_at' => now(),
                        'version' => $ticket->version + 1,
                    ]);
                    $this->event($ticket, 'ticket_cancelled', $userId, [
                        'bulk' => true,
                        'reason' => $reason,
                    ]);
                }

                return $tickets->count();
            }, 5);
        }

        return $cancelled;
    }

    public function clearWaiting(string $counterCode, int $userId, string $reason = 'Tutup operasi kaunter'): int
    {
        return DB::transaction(function () use ($counterCode, $userId, $reason): int {
            $this->lockCounter($counterCode);
            $this->operator($userId, $counterCode);
            $day = today()->toDateString();
            $this->carryForwardLocked($counterCode, $day);
            $tickets = $this->dayQuery($counterCode, $day)
                ->where('status', 'WAITING')
                ->orderBy('id')
                ->lockForUpdate()
                ->get();
            foreach ($tickets as $ticket) {
                $ticket->update([
                    'status' => 'CANCELLED',
                    'cancelled_at' => now(),
                    'version' => $ticket->version + 1,
                ]);
                $this->event($ticket, 'ticket_cancelled', $userId, [
                    'bulk' => true,
                    'scope' => 'counter_clear_waiting',
                    'reason' => $reason,
                ]);
            }

            return $tickets->count();
        }, 5);
    }

    public function waitingCount(string $counterCode): int
    {
        return $this->orderedWaiting($counterCode)->count();
    }

    public function waitingAhead(QueueTicket $ticket): int
    {
        if ($ticket->status !== 'WAITING') {
            return 0;
        }

        return $this->orderedWaiting($ticket->counter_code)->where(function (Builder $query) use ($ticket): void {
            $query->where('business_date', '<', $ticket->business_date)
                ->orWhere(fn ($sameDay) => $sameDay->where('business_date', $ticket->business_date)
                    ->where(fn ($position) => $position->where('sequence_number', '<', $ticket->sequence_number)
                        ->orWhere(fn ($sameNumber) => $sameNumber->where('sequence_number', $ticket->sequence_number)->where('id', '<', $ticket->id))));
        })->count();
    }

    public function cancel(QueueTicket $displayed, int $userId, string $expectedStatus, int $expectedVersion): QueueTicket
    {
        return DB::transaction(function () use ($displayed, $userId, $expectedStatus, $expectedVersion): QueueTicket {
            $this->lockCounter($displayed->counter_code);
            abort_unless($this->operator($userId, $displayed->counter_code)->isAdmin(), 403);
            $day = today()->toDateString();
            $this->carryForwardLocked($displayed->counter_code, $day);
            $ticket = QueueTicket::query()->whereKey($displayed->id)->lockForUpdate()->firstOrFail();
            $this->expected($ticket, $displayed->counter_code, $expectedStatus, $expectedVersion, $day);
            if (! in_array($ticket->status, ['WAITING', 'CALLED'], true)) {
                throw ValidationException::withMessages(['queue' => 'Nombor ini tidak boleh dibatalkan sekarang.']);
            }
            $ticket->update(['status' => 'CANCELLED', 'cancelled_at' => now(), 'version' => $ticket->version + 1]);
            $this->event($ticket, 'ticket_cancelled', $userId);

            return $ticket->fresh();
        }, 5);
    }

    public function event(QueueTicket $ticket, string $eventType, ?int $userId, ?array $metadata = null): QueueEvent
    {
        return QueueEvent::query()->create([
            'queue_ticket_id' => $ticket->id, 'event_type' => $eventType,
            'user_id' => $userId, 'created_at' => now(), 'metadata' => $metadata,
        ]);
    }
}
