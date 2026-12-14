<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ticket_feedbacks', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('queue_ticket_id')->nullable()->unique()->constrained('queue_tickets')->nullOnDelete();
            $table->string('counter_code', 10)->index();
            $table->unsignedTinyInteger('rating');
            $table->string('comment', 300)->nullable();
            $table->string('source', 20)->default('counter_qr');
            $table->string('feedback_date', 10)->index();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ticket_feedbacks');
    }
};
