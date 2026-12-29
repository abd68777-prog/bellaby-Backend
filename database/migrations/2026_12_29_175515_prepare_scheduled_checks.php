<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('flags', function (Blueprint $table) {
            // The day an absence is about, so that a person takes one for each.
            $table->string('occurrence', 10)->default('')->after('ref_id');
            $table->unique(['ref_type', 'ref_id', 'type', 'occurrence']);
            $table->dropUnique(['ref_type', 'ref_id', 'type']);
        });

        // What the scheduled checks look for every hour.
        Schema::table('visits', function (Blueprint $table) {
            $table->index(['ended_at', 'started_at']);
            $table->index(['photo_status', 'received_at']);
        });

        Schema::table('attendance_sessions', function (Blueprint $table) {
            $table->index(['ended_at', 'work_date']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('attendance_sessions', function (Blueprint $table) {
            $table->dropIndex(['ended_at', 'work_date']);
        });

        Schema::table('visits', function (Blueprint $table) {
            $table->dropIndex(['ended_at', 'started_at']);
            $table->dropIndex(['photo_status', 'received_at']);
        });

        // A flag about a person means nothing without its day.
        DB::table('flags')->where('ref_type', 'user')->delete();

        Schema::table('flags', function (Blueprint $table) {
            $table->unique(['ref_type', 'ref_id', 'type']);
            $table->dropUnique(['ref_type', 'ref_id', 'type', 'occurrence']);
            $table->dropColumn('occurrence');
        });
    }
};
