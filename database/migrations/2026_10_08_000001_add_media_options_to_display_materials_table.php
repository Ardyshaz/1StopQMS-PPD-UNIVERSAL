<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('display_materials', function (Blueprint $table): void {
            $table->string('category', 50)->nullable()->after('type');
            $table->boolean('loop')->default(true)->after('duration_seconds');
            $table->boolean('muted')->default(true)->after('loop');
            $table->string('image_fit', 20)->default('contain')->after('muted');
        });
    }

    public function down(): void
    {
        Schema::table('display_materials', function (Blueprint $table): void {
            $table->dropColumn(['category', 'loop', 'muted', 'image_fit']);
        });
    }
};
