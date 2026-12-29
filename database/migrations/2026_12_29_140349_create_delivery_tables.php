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
        // What an agent hands to a customer, and the money owed for it.
        Schema::create('deliveries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('agent_id')->constrained()->restrictOnDelete();
            $table->foreignId('customer_id')->constrained()->restrictOnDelete();
            $table->string('status', 20);
            $table->timestamp('delivered_at')->index();
            $table->date('expected_payment_date');
            $table->string('note', 500)->nullable();
            // The lines at their copied prices, to add up without them.
            $table->decimal('estimated_value', 14, 2);
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->timestamp('collected_at')->nullable();
            // The last request to cancel or write off, and the decision on it.
            $table->string('request_type', 20)->nullable();
            $table->string('request_reason', 1000)->nullable();
            $table->timestamp('requested_at')->nullable();
            // An agency may have several accounts: not always who delivered.
            $table->foreignId('requested_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->string('decision', 20)->nullable();
            $table->string('decision_reason', 1000)->nullable();
            $table->foreignId('decided_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamp('decided_at')->nullable();
            $table->foreignId('on_behalf_of_id')->nullable()->constrained('users')->restrictOnDelete();

            $table->index(['status', 'expected_payment_date']);
            $table->index(['agent_id', 'expected_payment_date']);
        });

        Schema::create('delivery_lines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('delivery_id')->constrained()->restrictOnDelete();
            $table->foreignId('batch_id')->constrained()->restrictOnDelete();
            $table->integer('quantity');
            $table->decimal('unit_price', 12, 2);

            $table->unique(['delivery_id', 'batch_id']);
        });

        // Opened by referring a debt. The rest of the file comes with BE-51.
        Schema::create('disputes', function (Blueprint $table) {
            $table->id();
            $table->string('title', 255);
            $table->foreignId('delivery_id')->nullable()->constrained()->restrictOnDelete();
            $table->foreignId('customer_id')->nullable()->constrained()->restrictOnDelete();
            $table->string('status', 20)->index();
            $table->string('description', 1000)->nullable();
            $table->foreignId('opened_by')->constrained('users')->restrictOnDelete();
            $table->timestamp('created_at');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('disputes');
        Schema::dropIfExists('delivery_lines');
        Schema::dropIfExists('deliveries');
    }
};
