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
        // Given once, and never changed.
        Schema::table('daily_reports', function (Blueprint $table) {
            $table->string('rating_score', 3)->nullable();
            $table->string('rating_comment', 1000)->nullable();
            $table->foreignId('rated_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamp('rated_at')->nullable();
            $table->boolean('rated_within_work_hours')->nullable();

            $table->index(['rated_at', 'received_at']);
        });

        // The attendance list goes by day across all representatives.
        Schema::table('attendance_sessions', function (Blueprint $table) {
            $table->index('work_date');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('attendance_sessions', function (Blueprint $table) {
            $table->dropIndex(['work_date']);
        });

        Schema::table('daily_reports', function (Blueprint $table) {
            $table->dropIndex(['rated_at', 'received_at']);
            $table->dropConstrainedForeignId('rated_by');
            $table->dropColumn(['rating_score', 'rating_comment', 'rated_at', 'rated_within_work_hours']);
        });
    }
};
