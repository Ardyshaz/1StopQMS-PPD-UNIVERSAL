<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('counters', function (Blueprint $table): void {
            $table->boolean('accepting_tickets')->default(true);
            $table->boolean('tv_visible')->default(true);
        });
        // Preserve previously disabled intake and the administrator's visibility choice.
        DB::table('counters')->update([
            'accepting_tickets' => DB::raw('is_active'), 'tv_visible' => DB::raw('is_active'),
        ]);
        Schema::table('queue_tickets', function (Blueprint $table): void {
            $table->index(['queue_date', 'status'], 'tickets_day_status');
            $table->index(['counter_code', 'status', 'completed_at'], 'tickets_recent_service');
        });
    }

    public function down(): void
    {
        Schema::table('queue_tickets', function (Blueprint $table): void {
            $table->dropIndex('tickets_day_status');
            $table->dropIndex('tickets_recent_service');
        });
        Schema::table('counters', fn (Blueprint $table) => $table->dropColumn(['accepting_tickets', 'tv_visible']));
    }
};
