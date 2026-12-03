<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('queue_tickets', function (Blueprint $table) {
            $table->id();
            $table->string('ticket_no');
            $table->string('counter_code');
            $table->foreign('counter_code')->references('code')->on('counters');
            $table->string('service_type');
            $table->string('status')->default('WAITING')->index();
            $table->string('visitor_token_hash', 64)->unique();
            $table->foreignId('checkin_token_id')->nullable()->constrained('checkin_tokens')->nullOnDelete();
            $table->unsignedInteger('sequence_number');
            $table->date('business_date');
            $table->timestamp('called_at')->nullable();
            $table->timestamp('serving_at')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->timestamp('skipped_at')->nullable();
            $table->timestamp('cancelled_at')->nullable();
            $table->timestamps();
            $table->unique(['counter_code', 'business_date', 'sequence_number']);
            $table->index(['counter_code', 'status', 'created_at']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('queue_tickets');
    }
};
