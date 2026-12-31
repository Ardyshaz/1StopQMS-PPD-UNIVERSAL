<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('ticket_feedbacks', function (Blueprint $table): void {
            $table->text('tags')->nullable()->after('comment');
            $table->string('review_status', 20)->default('new')->index()->after('feedback_date');
            $table->string('admin_note', 500)->nullable()->after('review_status');
            $table->foreignId('reviewed_by')->nullable()->after('admin_note')->constrained('users')->nullOnDelete();
            $table->timestamp('reviewed_at')->nullable()->after('reviewed_by');
            $table->timestamp('archived_at')->nullable()->index()->after('reviewed_at');
        });
    }

    public function down(): void
    {
        Schema::table('ticket_feedbacks', function (Blueprint $table): void {
            $table->dropIndex(['review_status']);
            $table->dropIndex(['archived_at']);
            $table->dropConstrainedForeignId('reviewed_by');
            $table->dropColumn([
                'tags',
                'review_status',
                'admin_note',
                'reviewed_at',
                'archived_at',
            ]);
        });
    }
};
