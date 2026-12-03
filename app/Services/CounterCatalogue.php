<?php

namespace App\Services;

use App\Models\Counter;
use App\Models\DailySequence;
use App\Models\QueueTicket;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class CounterCatalogue
{
    public function query(): Builder
    {
        return Counter::query()->orderBy('display_order')->orderBy('code');
    }

    public function services(): array
    {
        return ['Pertukaran Murid', 'Penempatan Murid', 'Pendaftaran Sekolah', 'Lain-lain'];
    }

    public function ticketRules(): array
    {
        // Preserve visitor support for custom service descriptions.
        return ['counter' => ['required', 'string', 'exists:counters,code'], 'service_type' => ['required', 'string', 'max:60']];
    }

    public function normalizeCode(string $code): string
    {
        return strtoupper(trim($code));
    }

    public function initialize(): void
    {
        DB::transaction(function (): void {
            $this->lockForInitialization();
            foreach (['A' => 'Sekolah Rendah', 'B' => 'Sekolah Menengah'] as $code => $name) {
                Counter::query()->firstOrCreate(['code' => $code], [
                    'name' => $name, 'service_type' => $name, 'status' => 'OPEN', 'is_active' => true,
                    'color_theme' => $code === 'A' ? 'blue' : 'emerald', 'display_order' => $code === 'A' ? 1 : 2,
                ]);
            }
            foreach ($this->query()->get() as $counter) {
                $this->ensureSequence($counter->code);
            }
        }, 5);
    }

    public function create(array $attributes): Counter
    {
        $attributes['code'] = $this->normalizeCode($attributes['code']);
        try {
            return DB::transaction(function () use ($attributes): Counter {
                $counter = Counter::query()->create($attributes);
                $this->ensureSequence($counter->code);

                return $counter;
            }, 5);
        } catch (UniqueConstraintViolationException $e) {
            throw ValidationException::withMessages(['code' => 'Kod kaunter sudah digunakan.']);
        }
    }

    private function ensureSequence(string $code): void
    {
        // Existing numbering is never reset. Missing rows resume today's issued numbers.
        DailySequence::query()->firstOrCreate(['counter_code' => $code], [
            'business_date' => today()->toDateString(),
            'last_number' => (int) QueueTicket::query()->where('counter_code', $code)
                ->where('business_date', today()->toDateString())->max('sequence_number'),
        ]);
    }

    public function lockForInitialization(): void
    {
        if (DB::connection()->getDriverName() === 'sqlite') {
            // Acquire the writer before provisioning reads, including on PHP 8.3.
            DB::table('counters')->whereRaw('1 = 0')->update(['code' => DB::raw('code')]);
        }
    }
}
