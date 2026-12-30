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
        Schema::table('investigations', function (Blueprint $table) {
            $table->text('description')->nullable()->after('title');
            $table->timestamp('status_changed_at')->nullable()->after('status');
            $table->foreignId('status_changed_by')->nullable()->after('status_changed_at')->constrained('users')->restrictOnDelete();
            $table->string('classification', 30)->nullable()->after('status_changed_by');
            $table->text('proposed_action')->nullable()->after('classification');
            $table->string('close_reason', 1000)->nullable()->after('proposed_action');
            $table->text('decision_text')->nullable()->after('close_reason');
            $table->foreignId('decided_by')->nullable()->after('decision_text')->constrained('users')->restrictOnDelete();
            $table->timestamp('decided_at')->nullable()->after('decided_by');
        });

        // The files that flags opened are still where they began.
        DB::table('investigations')->update(['status_changed_at' => DB::raw('created_at'), 'status_changed_by' => DB::raw('opened_by')]);

        Schema::table('investigations', function (Blueprint $table) {
            $table->timestamp('status_changed_at')->nullable(false)->change();
            $table->unsignedBigInteger('status_changed_by')->nullable(false)->change();
        });

        Schema::create('investigation_stages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('investigation_id')->constrained()->restrictOnDelete();
            $table->unsignedTinyInteger('stage');
            $table->text('summary');
            $table->json('fields')->nullable();
            $table->foreignId('done_by')->constrained('users')->restrictOnDelete();
            $table->timestamp('done_at');

            // A stage is completed once.
            $table->unique(['investigation_id', 'stage']);
        });

        Schema::create('investigation_stage_attachments', function (Blueprint $table) {
            $table->foreignId('investigation_stage_id')->constrained()->restrictOnDelete();
            $table->foreignUuid('upload_id')->unique()->constrained()->restrictOnDelete();

            $table->primary(['investigation_stage_id', 'upload_id']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('investigation_stage_attachments');
        Schema::dropIfExists('investigation_stages');
        Schema::table('investigations', function (Blueprint $table) {
            $table->dropConstrainedForeignId('status_changed_by');
            $table->dropConstrainedForeignId('decided_by');
            $table->dropColumn(['description', 'status_changed_at', 'classification', 'proposed_action', 'close_reason', 'decision_text', 'decided_at']);
        });
    }
};
