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
        // The suspension that stands, if any. The history is in `recall_events`.
        Schema::table('batches', function (Blueprint $table) {
            $table->timestamp('suspended_at')->nullable()->after('status');
            $table->foreignId('suspended_by')->nullable()->after('suspended_at')->constrained('users')->restrictOnDelete();
            $table->string('suspended_reason', 1000)->nullable()->after('suspended_by');
        });

        Schema::create('recall_events', function (Blueprint $table) {
            $table->id();
            $table->string('type', 20);
            $table->foreignId('batch_id')->constrained()->restrictOnDelete();
            $table->string('reason', 1000);
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->foreignId('on_behalf_of_id')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamp('occurred_at')->index();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('recall_events');

        Schema::table('batches', function (Blueprint $table) {
            $table->dropConstrainedForeignId('suspended_by');
            $table->dropColumn(['suspended_at', 'suspended_reason']);
        });
    }
};
