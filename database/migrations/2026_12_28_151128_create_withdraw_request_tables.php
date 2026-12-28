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
        // Samples taken back from a representative. Their balance changes only
        // when they hand them over.
        Schema::create('withdraw_requests', function (Blueprint $table) {
            $table->id();
            $table->foreignId('rep_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('to_location_id')->constrained('locations')->restrictOnDelete();
            $table->string('status', 20)->index();
            $table->string('reason', 1000);
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->timestamp('created_at')->index();
            $table->foreignId('confirmed_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamp('confirmed_at')->nullable();
            $table->boolean('confirmed_on_behalf')->default(false);
            $table->foreignId('cancelled_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamp('cancelled_at')->nullable();
            $table->string('cancel_reason', 1000)->nullable();
        });

        Schema::create('withdraw_request_lines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('withdraw_request_id')->constrained()->restrictOnDelete();
            $table->foreignId('batch_id')->constrained()->restrictOnDelete();
            $table->integer('requested_quantity');
            // Null until handed over.
            $table->integer('actual_quantity')->nullable();

            $table->unique(['withdraw_request_id', 'batch_id']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('withdraw_request_lines');
        Schema::dropIfExists('withdraw_requests');
    }
};
