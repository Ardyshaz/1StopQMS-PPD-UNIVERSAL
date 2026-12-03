<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('queue_tickets', function (Blueprint $table): void {
            $table->date('queue_date')->nullable();
            $table->unsignedInteger('version')->default(0);
            $table->index(['counter_code', 'queue_date', 'status']);
        });
        DB::table('queue_tickets')->update(['queue_date' => DB::raw('business_date')]);
        Schema::table('queue_events', function (Blueprint $table): void {
            $table->json('metadata')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('queue_events', fn (Blueprint $table) => $table->dropColumn('metadata'));
        Schema::table('queue_tickets', function (Blueprint $table): void {
            $table->dropIndex(['counter_code', 'queue_date', 'status']);
            $table->dropColumn(['queue_date', 'version']);
        });
    }
};
