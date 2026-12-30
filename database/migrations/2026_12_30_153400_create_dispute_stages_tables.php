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
        Schema::table('disputes', function (Blueprint $table) {
            $table->text('description')->nullable()->change();
            $table->string('source', 10)->nullable()->after('customer_id');
            $table->timestamp('status_changed_at')->nullable()->after('status');
            $table->foreignId('status_changed_by')->nullable()->after('status_changed_at')->constrained('users')->restrictOnDelete();
            $table->string('risk_level', 10)->nullable()->after('description');
            $table->decimal('risk_value', 12, 2)->nullable()->after('risk_level');
            $table->text('recommendation')->nullable()->after('risk_value');
            $table->timestamp('recommended_at')->nullable()->after('recommendation');
            $table->string('decision_type', 30)->nullable()->after('recommended_at');
            $table->text('decision_text')->nullable()->after('decision_type');
            $table->string('decision_reason', 1000)->nullable()->after('decision_text');
            $table->foreignId('decided_by')->nullable()->after('decision_reason')->constrained('users')->restrictOnDelete();
            $table->timestamp('decided_at')->nullable()->after('decided_by');
            $table->string('close_reason', 1000)->nullable()->after('decided_at');
            $table->timestamp('closed_at')->nullable()->index()->after('close_reason');
            $table->index('created_at');
        });

        // Until now only referring a debt opened one, and nothing moved it.
        DB::table('disputes')->update(['source' => 'REFERRAL', 'status_changed_at' => DB::raw('created_at'), 'status_changed_by' => DB::raw('opened_by')]);

        Schema::table('disputes', function (Blueprint $table) {
            $table->string('source', 10)->nullable(false)->change();
            $table->timestamp('status_changed_at')->nullable(false)->change();
            $table->unsignedBigInteger('status_changed_by')->nullable(false)->change();
        });

        Schema::create('dispute_stages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('dispute_id')->constrained()->restrictOnDelete();
            $table->unsignedTinyInteger('stage');
            $table->text('summary');
            $table->foreignId('done_by')->constrained('users')->restrictOnDelete();
            $table->timestamp('done_at');

            // A stage is completed once.
            $table->unique(['dispute_id', 'stage']);
        });

        Schema::create('dispute_stage_attachments', function (Blueprint $table) {
            $table->foreignId('dispute_stage_id')->constrained()->restrictOnDelete();
            $table->foreignUuid('upload_id')->unique()->constrained()->restrictOnDelete();

            $table->primary(['dispute_stage_id', 'upload_id']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('dispute_stage_attachments');
        Schema::dropIfExists('dispute_stages');
        Schema::table('disputes', function (Blueprint $table) {
            $table->dropConstrainedForeignId('status_changed_by');
            $table->dropConstrainedForeignId('decided_by');
            $table->dropIndex(['created_at']);
            $table->dropColumn([
                'source', 'status_changed_at', 'risk_level', 'risk_value', 'recommendation', 'recommended_at',
                'decision_type', 'decision_text', 'decision_reason', 'decided_at', 'close_reason', 'closed_at',
            ]);
            // `description` stays as wide: a longer one would not fit back.
        });
    }
};
