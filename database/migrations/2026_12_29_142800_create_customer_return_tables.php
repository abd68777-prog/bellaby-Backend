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
        // Kept on the line, so that reading it with its lock tells what is left
        // to return.
        Schema::table('delivery_lines', function (Blueprint $table) {
            $table->integer('returned_accepted')->default(0);
            $table->integer('returned_pending')->default(0);
        });

        // What a customer handed back from a delivery.
        Schema::create('customer_returns', function (Blueprint $table) {
            $table->id();
            $table->foreignId('delivery_line_id')->constrained()->restrictOnDelete();
            $table->integer('quantity');
            $table->foreignId('reason_id')->constrained('list_entries')->restrictOnDelete();
            $table->string('note', 1000)->nullable();
            $table->string('status', 20)->index();
            $table->string('responsibility', 20)->nullable();
            $table->string('decision_reason', 1000)->nullable();
            $table->foreignId('decided_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamp('decided_at')->nullable();
            $table->foreignId('on_behalf_of_id')->nullable()->constrained('users')->restrictOnDelete();
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->timestamp('created_at')->index();
        });

        // A photo belongs to one return.
        Schema::create('customer_return_attachments', function (Blueprint $table) {
            $table->foreignId('customer_return_id')->constrained()->restrictOnDelete();
            $table->foreignUuid('upload_id')->unique()->constrained()->restrictOnDelete();

            $table->primary(['customer_return_id', 'upload_id']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('customer_return_attachments');
        Schema::dropIfExists('customer_returns');
        Schema::table('delivery_lines', function (Blueprint $table) {
            $table->dropColumn(['returned_accepted', 'returned_pending']);
        });
    }
};
