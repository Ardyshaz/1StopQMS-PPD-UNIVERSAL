<?php

namespace Database\Seeders;

use App\Models\Counter;
use App\Services\CounterCatalogue;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class DemoSeeder extends Seeder
{
    public function run(): void
    {
        if (! app()->environment(['local', 'testing'])) {
            throw new RuntimeException('Demo seed hanya dibenarkan dalam persekitaran local/testing yang kosong.');
        }
        DB::transaction(function (): void {
            $catalogue = app(CounterCatalogue::class);
            $catalogue->lockForInitialization();
            foreach (['users', 'counters', 'daily_sequences', 'queue_tickets', 'queue_events', 'checkin_tokens', 'display_materials', 'system_settings'] as $table) {
                if (DB::table($table)->exists()) {
                    throw new RuntimeException('Demo seed ditolak: pangkalan data mengandungi data sedia ada.');
                }
            }
            $catalogue->initialize();
            Counter::query()->whereKey('A')->update(['staff_name' => 'Petugas Demo Rendah']);
            Counter::query()->whereKey('B')->update(['staff_name' => 'Petugas Demo Menengah']);
            // No demo passwords/accounts. Provision explicitly using the secure commands.
        }, 5);
    }
}
