<?php

namespace Database\Seeders;

use App\Services\CounterCatalogue;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        app(CounterCatalogue::class)->initialize();
        // Accounts require explicit provisioning with hidden password prompts.
    }
}
