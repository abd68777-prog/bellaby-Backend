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
        // What the app's home and sync read. The sync's push (BE-37) writes it;
        // the attendance and daily report screens (BE-35) add the rest.
        Schema::create('attendance_sessions', function (Blueprint $table) {
            $table->id();
            $table->uuid('client_uuid')->unique();
            $table->foreignId('rep_id')->constrained('users')->restrictOnDelete();
            $table->date('work_date');
            $table->unsignedSmallInteger('planned_visits');
            $table->timestamp('started_at');
            $table->decimal('start_lat', 10, 7);
            $table->decimal('start_lng', 10, 7);
            $table->decimal('start_accuracy_m', 8, 2);
            $table->boolean('start_is_mock')->default(false);
            $table->timestamp('ended_at')->nullable();
            $table->decimal('end_lat', 10, 7)->nullable();
            $table->decimal('end_lng', 10, 7)->nullable();
            $table->decimal('end_accuracy_m', 8, 2)->nullable();
            $table->boolean('end_is_mock')->nullable();
            $table->string('close_source', 10)->nullable();
            $table->boolean('is_holiday')->default(false);
            $table->timestamps();

            $table->index(['rep_id', 'work_date']);
            $table->index(['rep_id', 'ended_at']);
        });

        Schema::create('daily_reports', function (Blueprint $table) {
            $table->id();
            $table->uuid('client_uuid')->unique();
            $table->foreignId('attendance_session_id')->unique()->constrained()->restrictOnDelete();
            $table->text('top_result');
            $table->text('top_problem');
            $table->text('next_day_plan');
            $table->timestamp('submitted_at_device');
            $table->timestamp('received_at');
            $table->timestamps();
        });

        Schema::table('visits', function (Blueprint $table) {
            $table->foreignId('attendance_session_id')->nullable()->constrained()->restrictOnDelete();
            $table->boolean('met')->nullable();
            $table->foreignId('purpose_id')->nullable()->constrained('list_entries')->restrictOnDelete();
            $table->foreignId('outcome_id')->nullable()->constrained('list_entries')->restrictOnDelete();
            $table->foreignId('not_met_reason_id')->nullable()->constrained('list_entries')->restrictOnDelete();
            $table->date('follow_up_date')->nullable();

            $table->index(['rep_id', 'follow_up_date']);
        });

        Schema::table('users', function (Blueprint $table) {
            // When the governorates last changed: the app then downloads everything again.
            $table->timestamp('scope_changed_at')->nullable();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('scope_changed_at');
        });

        Schema::table('visits', function (Blueprint $table) {
            $table->dropIndex(['rep_id', 'follow_up_date']);

            foreach (['attendance_session_id', 'purpose_id', 'outcome_id', 'not_met_reason_id'] as $column) {
                $table->dropConstrainedForeignId($column);
            }

            $table->dropColumn(['met', 'follow_up_date']);
        });

        Schema::dropIfExists('daily_reports');
        Schema::dropIfExists('attendance_sessions');
    }
};
