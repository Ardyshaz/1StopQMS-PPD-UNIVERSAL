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
        Schema::table('counters', function (Blueprint $table) {
            $table->string('staff_name')->nullable()->after('name');
            $table->string('status')->default('OPEN')->after('service_type');
            $table->string('status_note')->nullable()->after('status');
            $table->text('services_handled')->nullable()->after('status_note');
            $table->boolean('is_active')->default(true)->after('services_handled');
            $table->string('color_theme')->default('blue')->after('is_active');
            $table->integer('display_order')->default(1)->after('color_theme');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('counters', function (Blueprint $table) {
            $table->dropColumn([
                'staff_name',
                'status',
                'status_note',
                'services_handled',
                'is_active',
                'color_theme',
                'display_order',
            ]);
        });
    }
};
