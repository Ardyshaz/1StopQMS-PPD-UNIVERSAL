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
        Schema::create('daily_sequences', function (Blueprint $table) {
            $table->string('counter_code')->primary();
            $table->foreign('counter_code')->references('code')->on('counters')->cascadeOnDelete();
            $table->date('business_date');
            $table->unsignedInteger('last_number')->default(0);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('daily_sequences');
    }
};
