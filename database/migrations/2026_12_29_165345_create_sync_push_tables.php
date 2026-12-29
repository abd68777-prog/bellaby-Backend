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
        // One push of the app. A record made while the phone's clock was off
        // points at it, and so does the flag about the clock.
        Schema::create('sync_batches', function (Blueprint $table) {
            $table->id();
            $table->foreignId('rep_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('device_id')->nullable()->constrained()->restrictOnDelete();
            $table->string('app_version', 20);
            $table->timestamp('device_time');
            $table->timestamp('received_at');
            // Positive: the phone is ahead. Null within the allowed difference.
            $table->integer('skew_minutes')->nullable();
        });

        // What monitoring looks into. Its screens come with BE-39.
        Schema::create('flags', function (Blueprint $table) {
            $table->id();
            $table->string('type', 30);
            $table->string('status', 20);
            $table->foreignId('subject_user_id')->constrained('users')->restrictOnDelete();
            $table->string('ref_type', 30);
            $table->unsignedBigInteger('ref_id');
            $table->json('details');
            $table->timestamp('due_at')->nullable();
            $table->foreignId('closed_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamp('closed_at')->nullable();
            $table->string('note', 2000)->nullable();
            $table->timestamps();

            $table->unique(['ref_type', 'ref_id', 'type']);
            $table->index(['status', 'due_at']);
            $table->index(['subject_user_id', 'status']);
        });

        Schema::table('visits', function (Blueprint $table) {
            $table->decimal('start_lat', 10, 7)->nullable();
            $table->decimal('start_lng', 10, 7)->nullable();
            $table->decimal('start_accuracy_m', 8, 2)->nullable();
            $table->boolean('start_is_mock')->default(false);
            $table->decimal('end_lat', 10, 7)->nullable();
            $table->decimal('end_lng', 10, 7)->nullable();
            $table->decimal('end_accuracy_m', 8, 2)->nullable();
            $table->boolean('end_is_mock')->nullable();
            $table->string('end_source', 20)->nullable();
            // From the start to the point, and the range in force then.
            $table->decimal('distance_m', 10, 1)->nullable();
            $table->unsignedInteger('range_m_used')->nullable();
            $table->string('photo_status', 10)->default('NONE');
            $table->timestamp('received_at')->nullable();
            $table->string('met_person', 150)->nullable();
            $table->string('interest_level', 10)->nullable();
            $table->string('custom_outcome', 500)->nullable();
            $table->string('objections', 1000)->nullable();
            $table->string('notes', 2000)->nullable();
            $table->foreignId('sync_batch_id')->nullable()->constrained()->restrictOnDelete();
        });

        Schema::create('visit_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('visit_id')->constrained()->restrictOnDelete();
            $table->foreignId('item_id')->constrained()->restrictOnDelete();
            $table->foreignId('batch_id')->constrained()->restrictOnDelete();
            $table->unsignedInteger('quantity');
            // Both copied when the visit ends and the stock leaves the bag.
            $table->decimal('unit_cost', 12, 2)->nullable();
            $table->boolean('after_suspension')->default(false);

            $table->unique(['visit_id', 'batch_id']);
        });

        Schema::create('visit_discussed_items', function (Blueprint $table) {
            $table->foreignId('visit_id')->constrained()->cascadeOnDelete();
            $table->foreignId('item_id')->constrained()->restrictOnDelete();

            $table->primary(['visit_id', 'item_id']);
        });

        Schema::table('daily_reports', function (Blueprint $table) {
            $table->foreignId('sync_batch_id')->nullable()->constrained()->restrictOnDelete();
        });

        // Added by the app now, and by the web with BE-35.
        Schema::create('daily_report_notes', function (Blueprint $table) {
            $table->id();
            $table->uuid('client_uuid')->nullable()->unique();
            $table->foreignId('daily_report_id')->constrained()->restrictOnDelete();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->string('text', 2000);
            $table->timestamp('created_at');
        });

        // Its screens come with BE-36.
        Schema::create('market_intel', function (Blueprint $table) {
            $table->id();
            $table->uuid('client_uuid')->unique();
            $table->foreignId('rep_id')->constrained('users')->restrictOnDelete();
            $table->string('type', 30);
            $table->json('fields');
            $table->timestamp('reported_at');
            $table->timestamp('received_at');

            $table->index(['type', 'reported_at']);
        });

        // Confirmations the app sent for a transfer cancelled meanwhile.
        Schema::create('rejected_receipts', function (Blueprint $table) {
            $table->id();
            $table->uuid('client_uuid')->unique();
            $table->foreignId('transfer_id')->constrained()->restrictOnDelete();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->timestamp('attempted_at');
            $table->timestamp('received_at');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('rejected_receipts');
        Schema::dropIfExists('market_intel');
        Schema::dropIfExists('daily_report_notes');

        Schema::table('daily_reports', function (Blueprint $table) {
            $table->dropConstrainedForeignId('sync_batch_id');
        });

        Schema::dropIfExists('visit_discussed_items');
        Schema::dropIfExists('visit_items');

        Schema::table('visits', function (Blueprint $table) {
            $table->dropConstrainedForeignId('sync_batch_id');
            $table->dropColumn([
                'start_lat', 'start_lng', 'start_accuracy_m', 'start_is_mock', 'end_lat', 'end_lng', 'end_accuracy_m', 'end_is_mock',
                'end_source', 'distance_m', 'range_m_used', 'photo_status', 'received_at', 'met_person', 'interest_level', 'custom_outcome',
                'objections', 'notes',
            ]);
        });

        Schema::dropIfExists('flags');
        Schema::dropIfExists('sync_batches');
    }
};
