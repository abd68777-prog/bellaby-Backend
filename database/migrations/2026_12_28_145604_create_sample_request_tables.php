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
        // What the scientific office asks to be sent to a representative.
        Schema::create('sample_requests', function (Blueprint $table) {
            $table->id();
            $table->foreignId('rep_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('requested_by')->constrained('users')->restrictOnDelete();
            $table->string('status', 20)->index();
            $table->string('reason', 1000);
            $table->string('reject_reason', 1000)->nullable();
            $table->string('cancel_reason', 1000)->nullable();
            $table->foreignId('decided_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamp('decided_at')->nullable();
            $table->timestamp('created_at')->index();
        });

        Schema::create('sample_request_lines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('sample_request_id')->constrained()->restrictOnDelete();
            $table->foreignId('item_id')->constrained()->restrictOnDelete();
            $table->integer('requested_quantity');
            // Null until the request is dispatched.
            $table->integer('dispatched_quantity')->nullable();

            $table->unique(['sample_request_id', 'item_id']);
        });

        Schema::table('transfers', function (Blueprint $table) {
            $table->foreign('sample_request_id')->references('id')->on('sample_requests')->restrictOnDelete();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('transfers', function (Blueprint $table) {
            $table->dropForeign(['sample_request_id']);
        });

        Schema::dropIfExists('sample_request_lines');
        Schema::dropIfExists('sample_requests');
    }
};
