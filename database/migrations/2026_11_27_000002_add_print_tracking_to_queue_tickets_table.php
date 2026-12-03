<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('queue_tickets', function (Blueprint $table): void {
            $table->string('print_status')->default('PENDING')->index();
            $table->unsignedInteger('print_attempts')->default(0);
            $table->text('print_error')->nullable();
            $table->timestamp('printed_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('queue_tickets', function (Blueprint $table): void {
            $table->dropIndex(['print_status']);
            $table->dropColumn(['print_status', 'print_attempts', 'print_error', 'printed_at']);
        });
    }
};
