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
        // Goods entering a warehouse. Never removed: a wrong one is reversed.
        Schema::create('stock_receipts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('location_id')->constrained()->restrictOnDelete();
            $table->string('note', 500)->nullable();
            $table->date('received_on');
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->timestamp('received_at')->index();
            $table->timestamp('reversed_at')->nullable()->index();
            $table->foreignId('reversed_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->string('reverse_reason', 1000)->nullable();
        });

        Schema::create('stock_receipt_lines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('stock_receipt_id')->constrained()->restrictOnDelete();
            $table->foreignId('batch_id')->constrained()->restrictOnDelete();
            $table->integer('quantity');
            // False when the quantity was added to a batch that was there.
            $table->boolean('batch_created');
            $table->foreignId('stock_movement_id')->constrained()->restrictOnDelete();

            $table->unique(['stock_receipt_id', 'batch_id']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('stock_receipt_lines');
        Schema::dropIfExists('stock_receipts');
    }
};
