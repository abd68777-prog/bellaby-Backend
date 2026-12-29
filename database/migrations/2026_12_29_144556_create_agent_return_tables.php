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
        // What an agent sends back to a warehouse.
        Schema::create('agent_returns', function (Blueprint $table) {
            $table->id();
            $table->foreignId('agent_id')->constrained()->restrictOnDelete();
            // Chosen when it is approved.
            $table->foreignId('to_location_id')->nullable()->constrained('locations')->restrictOnDelete();
            $table->string('status', 20)->index();
            $table->foreignId('reason_id')->constrained('list_entries')->restrictOnDelete();
            $table->string('note', 1000)->nullable();
            $table->boolean('created_on_behalf_of_agent')->default(false);
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->timestamp('created_at')->index();
            $table->foreignId('decided_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamp('decided_at')->nullable();
            $table->string('decision_reason', 1000)->nullable();
            $table->foreignId('on_behalf_of_id')->nullable()->constrained('users')->restrictOnDelete();
            $table->foreignId('received_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamp('received_at')->nullable();
        });

        Schema::create('agent_return_lines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('agent_return_id')->constrained()->restrictOnDelete();
            $table->foreignId('batch_id')->constrained()->restrictOnDelete();
            $table->integer('quantity');
            // What arrived, once received.
            $table->integer('received_quantity')->nullable();

            $table->unique(['agent_return_id', 'batch_id']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('agent_return_lines');
        Schema::dropIfExists('agent_returns');
    }
};
