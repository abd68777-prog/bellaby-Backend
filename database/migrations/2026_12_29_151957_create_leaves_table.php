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
        // The days an employee asks to be away. Agents are not employees.
        Schema::create('leaves', function (Blueprint $table) {
            $table->id();
            // Set for a request that the app made.
            $table->uuid('client_uuid')->nullable()->unique();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            // The manager at the time of the request.
            $table->foreignId('approver_id')->constrained('users')->restrictOnDelete();
            $table->date('from_date');
            $table->date('to_date');
            $table->string('reason', 1000)->nullable();
            $table->string('status', 20);
            $table->foreignId('decided_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamp('decided_at')->nullable();
            $table->string('decision_reason', 1000)->nullable();
            $table->foreignId('on_behalf_of_id')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamp('cancelled_at')->nullable();
            $table->timestamp('created_at')->index();

            $table->index(['user_id', 'from_date']);
            $table->index(['approver_id', 'status']);
            $table->index(['status', 'from_date']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('leaves');
    }
};
